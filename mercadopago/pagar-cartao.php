<?php
// mercadopago/pagar-cartao.php
declare(strict_types=1);

require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

function json_out(int $status, array $payload): void {
  http_response_code($status);
  echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

try {
  $in = json_decode(file_get_contents('php://input'), true) ?? [];

  // Campos obrigatórios
  $venda_id   = (int)($in['venda_id'] ?? 0);
$venda_tipo = $in['venda_tipo'] ?? 'semcupom';
if (!in_array($venda_tipo, ['cupom','semcupom'], true)) {
  throw new RuntimeException('venda_tipo inválido.');
}
  $amount     = (float)($in['transaction_amount'] ?? 0);
  $payer_email = trim((string)($in['payer']['email'] ?? ''));

  $token        = trim((string)($in['token'] ?? ''));
  $installments = (int)($in['installments'] ?? 1);
  $pm_id        = trim((string)($in['payment_method_id'] ?? ''));
  $issuer_id    = $in['issuer_id'] ?? null;

  if ($venda_id <= 0 || $amount <= 0 || !$token || !$pm_id) {
    throw new RuntimeException('Parâmetros inválidos para pagamento com cartão.');
  }
  if ($payer_email === '') {
    // e-mail é obrigatório para MP
    $payer_email = 'guest@example.com';
  }

  // Opcional: defina uma data de expiração curta para o pagamento (evita ficar "pendente" por muito tempo)
  $exp = (new DateTimeImmutable('+30 minutes'))
            ->setTimezone(new DateTimeZone('America/Sao_Paulo'))
            ->format('Y-m-d\TH:i:s.000-03:00');

  // Payload do cartão
  $payload = [
    'transaction_amount' => $amount,
    'description'        => "Pedido #{$venda_id}",
    'payment_method_id'  => $pm_id,             // ex.: visa, mastercard
    'token'              => $token,             // token gerado pelo Brick
    'installments'       => max(1, $installments),
    'issuer_id'          => $issuer_id ?: null, // pode ser null
    'payer'              => ['email' => $payer_email],
    'binary_mode'        => true,               // rejeita imediatamente se houver risco/erro
    'capture'            => true,               // captura imediata
    'external_reference' => "{$venda_tipo}:{$venda_id}",
    'metadata'           => ['venda_tipo'=>$venda_tipo,'venda_id'=>$venda_id],
    'notification_url'   => MP_NOTIFICATION_URL,
  ];

  // Idempotência por venda + valor (impede cobranças duplicadas em reenvio)
  $idemKey = hash('sha256', "card-{$venda_tipo}-{$venda_id}-{$amount}");

  // Cria o pagamento Cartão
  $p = mp_api('POST', '/v1/payments', $payload, $idemKey);

  // Persistir campos do MP na venda
  salvarCamposMP($pdo, $venda_tipo, $venda_id, [
    'mp_payment_id'          => $p['id'] ?? null,
    'mp_payment_method'      => $p['payment_method']['id'] ?? ($pm_id ?: 'credit_card'),
    'mp_payment_type'        => $p['payment_type_id'] ?? 'credit_card',
    'mp_installments'        => $p['installments'] ?? $installments,
    'mp_status'              => $p['status'] ?? null,             // approved/in_process/rejected
    'mp_status_detail'       => $p['status_detail'] ?? null,
    'mp_net_received_amount' => $p['transaction_details']['net_received_amount'] ?? null
  ]);

  // Atualiza status interno
  $status = $p['status'] ?? 'in_process';
  if ($status === 'approved') {
    atualizarVendaLocal($pdo, $venda_tipo, $venda_id, 'aprovado');
  } elseif ($status === 'rejected') {
    atualizarVendaLocal($pdo, $venda_tipo, $venda_id, 'rejeitado', $p['status_detail'] ?? null);
  } else {
    atualizarVendaLocal($pdo, $venda_tipo, $venda_id, 'pendente');
  }

  // === Limpar carrinho se o pagamento foi aprovado ===
  if ($status === 'approved') {
    // 1) pegar user_id da venda
    $tabela = tabelaVendas($venda_tipo); // vendas_cupom | vendas_semcupon
    $stU = $pdo->prepare("SELECT user_id FROM {$tabela} WHERE id = ? LIMIT 1");
    $stU->execute([$venda_id]);
    $uid = (int)($stU->fetchColumn() ?: 0);

    if ($uid > 0) {
      // 2) achar carrinho do usuário (mais recente/aberto)
      $stC = $pdo->prepare("SELECT id FROM carrinhos WHERE user_id = ? ORDER BY id DESC LIMIT 1");
      $stC->execute([$uid]);
      $cartId = (int)($stC->fetchColumn() ?: 0);

      if ($cartId > 0) {
        // 3) esvaziar itens e zerar frete
        $pdo->prepare("DELETE FROM carrinho_itens WHERE carrinho_id = ?")->execute([$cartId]);
        $pdo->prepare("
          UPDATE carrinhos
             SET frete_cep=NULL,
                 frete_valor=0,
                 frete_servico=NULL,
                 frete_service_id=NULL,
                 frete_cotacoes=NULL
           WHERE id = ?
        ")->execute([$cartId]);
      }
    }

    // 4) best-effort: limpar sessão (se existir)
    if (session_status() === PHP_SESSION_ACTIVE) {
      unset($_SESSION['carrinho'], $_SESSION['frete']);
    }
  }
  // === /limpar carrinho ===

  // Resposta ao front
  json_out(200, [
    'id'                 => $p['id'] ?? null,
    'status'             => $status,
    'status_detail'      => $p['status_detail'] ?? null,
    'installments'       => $p['installments'] ?? $installments,
    'statement_descriptor'=> $p['statement_descriptor'] ?? null
  ]);

} catch (Throwable $e) {
  json_out(500, ['error'=>$e->getMessage()]);
}

// === helpers locais (mantidos iguais aos do PIX) ===
function tabelaVendas(string $venda_tipo): string {
  return ($venda_tipo === 'cupom') ? 'vendas_cupom' : 'vendas_semcupon';
}

function salvarCamposMP(PDO $pdo, string $venda_tipo, int $venda_id, array $campos): void {
  $tabela = tabelaVendas($venda_tipo);
  $permitidas = [
    'mp_payment_id','mp_payment_method','mp_payment_type','mp_installments',
    'mp_status','mp_status_detail','mp_net_received_amount'
  ];
  $set = [];
  $params = [':id' => $venda_id];
  foreach ($permitidas as $k) {
    if (array_key_exists($k, $campos)) {
      $set[] = "$k = :$k";
      $params[":$k"] = $campos[$k];
    }
  }
  if (!$set) return;
  $sql = "UPDATE {$tabela} SET ".implode(', ', $set)." WHERE id = :id";
  $st  = $pdo->prepare($sql);
  $st->execute($params);
}


function atualizarVendaLocal(PDO $pdo, string $venda_tipo, int $id, string $status, ?string $motivo = null): void {
  $tabela = tabelaVendas($venda_tipo);
  if ($status === 'aprovado') {
    $sql = "UPDATE {$tabela}
               SET status='aprovado',
                   data_aprovacao = COALESCE(data_aprovacao, NOW()),
                   data_rejeicao  = NULL,
                   motivo_rejeicao= NULL
             WHERE id=:id";
    $st = $pdo->prepare($sql);
    $st->execute([':id'=>$id]);

  } elseif ($status === 'rejeitado') {
    $sql = "UPDATE {$tabela}
               SET status='rejeitado',
                   data_rejeicao = NOW(),
                   motivo_rejeicao = :motivo
             WHERE id=:id";
    $st = $pdo->prepare($sql);
    $st->execute([':id'=>$id, ':motivo'=>$motivo]);

  } else {
    $sql = "UPDATE {$tabela}
               SET status='pendente'
             WHERE id=:id";
    $st = $pdo->prepare($sql);
    $st->execute([':id'=>$id]);
  }
}


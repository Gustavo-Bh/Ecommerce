<?php
// mercadopago/pagar-pix.php
declare(strict_types=1);

require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

function json_out(int $status, array $payload): void {
  http_response_code($status);
  echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

try {
  $in = json_decode(file_get_contents('php://input'), true) ?? [];

  $amount      = (float)($in['transaction_amount'] ?? 0);
  $payer_email = $in['payer']['email'] ?? null;
  $venda_tipo  = $in['venda_tipo'] ?? 'semcupom';
  $venda_id    = (int)($in['venda_id'] ?? 0);

  if (!$amount || !$payer_email || !$venda_id) {
    json_out(422, ['error' => 'Parâmetros obrigatórios ausentes']);
  }
  if (!filter_var($payer_email, FILTER_VALIDATE_EMAIL)) {
    json_out(422, ['error' => 'E-mail do pagador inválido']);
  }

  // Expira o QR em 30 minutos (fuso São Paulo)
  $exp = (new DateTime('+30 minutes', new DateTimeZone('America/Sao_Paulo')))
    ->format('Y-m-d\TH:i:s.000-03:00');

  $payload = [
    'transaction_amount' => $amount,
    'description'        => "Pedido #{$venda_id}",
    'payment_method_id'  => 'pix',
    'payer'              => ['email' => $payer_email],
    'date_of_expiration' => $exp,
    'external_reference' => "{$venda_tipo}:{$venda_id}",
    'metadata'           => ['venda_tipo' => $venda_tipo, 'venda_id' => $venda_id],
    'notification_url'   => MP_NOTIFICATION_URL,
  ];

  // Idempotência por venda + valor (se mudar o valor, gera um QR novo)
  $idemKey = hash('sha256', "pix-{$venda_tipo}-{$venda_id}-{$amount}");

  // Cria o pagamento PIX
  $p = mp_api('POST', '/v1/payments', $payload, $idemKey);

  // >>> NOVO: salvar campos do MP na venda <<<
salvarCamposMP($pdo, $venda_tipo, $venda_id, [
  'mp_payment_id'          => $p['id'] ?? null,                       // bigint
  'payment_id'             => isset($p['id']) ? (string)$p['id'] : null, // varchar
  'mp_payment_method'      => $p['payment_method_id'] ?? 'pix',
  'mp_payment_type'        => $p['payment_type_id'] ?? 'pix',
  'mp_installments'        => null,
  'mp_status'              => $p['status'] ?? null,
  'mp_status_detail'       => $p['status_detail'] ?? null,
  'mp_net_received_amount' => $p['transaction_details']['net_received_amount'] ?? null
]);


  $status = $p['status'] ?? 'pending';

  if ($status === 'approved') {
    atualizarVenda($pdo, $venda_tipo, $venda_id, 'aprovado');
  } elseif ($status === 'rejected') {
    atualizarVenda($pdo, $venda_tipo, $venda_id, 'rejeitado', $p['status_detail'] ?? null);
  } else {
    atualizarVenda($pdo, $venda_tipo, $venda_id, 'pendente');
  }

  // Limpa carrinho se já veio aprovado (raro no PIX, mas ok)
  if ($status === 'approved') {
    $tabela = tabelaVendas($venda_tipo);
    $stU = $pdo->prepare("SELECT user_id FROM {$tabela} WHERE id = ? LIMIT 1");
    $stU->execute([$venda_id]);
    $uid = (int)($stU->fetchColumn() ?: 0);

    if ($uid > 0) {
      $stC = $pdo->prepare("SELECT id FROM carrinhos WHERE user_id = ? ORDER BY id DESC LIMIT 1");
      $stC->execute([$uid]);
      $cartId = (int)($stC->fetchColumn() ?: 0);

      if ($cartId > 0) {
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

    if (session_status() === PHP_SESSION_ACTIVE) {
      unset($_SESSION['carrinho'], $_SESSION['frete']);
    }
  }

  // Dados do QR para o front
  $tx = $p['point_of_interaction']['transaction_data'] ?? [];
  json_out(200, [
    'id'              => $p['id'] ?? null,
    'status'          => $status,
    'status_detail'   => $p['status_detail'] ?? null,
    'date_expiration' => $p['date_of_expiration'] ?? $exp,
    'qr_code'         => $tx['qr_code'] ?? null,
    'qr_code_base64'  => $tx['qr_code_base64'] ?? null,
    'ticket_url'      => $tx['ticket_url'] ?? null,
  ]);

} catch (Throwable $e) {
  json_out(500, ['error' => $e->getMessage()]);
}

/* ================= Helpers BD (mesmos do pagar-cartao) ================= */

function tabelaVendas(string $venda_tipo): string {
  return ($venda_tipo === 'cupom') ? 'vendas_cupom' : 'vendas_semcupon';
}

function salvarCamposMP(PDO $pdo, string $venda_tipo, int $venda_id, array $campos): void {
  $tabela = tabelaVendas($venda_tipo);

  // allowlist de colunas pra evitar SQL injection por chave
  $allowed = [
    'mp_payment_id',
    'payment_id',
    'mp_payment_method',
    'mp_payment_type',
    'mp_installments',
    'mp_status',
    'mp_status_detail',
    'mp_net_received_amount',
  ];

  $set = [];
  $vals = [];

  foreach ($allowed as $col) {
    if (array_key_exists($col, $campos)) {
      $set[] = "{$col} = ?";
      $vals[] = $campos[$col];
    }
  }

  if (!$set) return;

  $vals[] = $venda_id;

  $sql = "UPDATE {$tabela} SET " . implode(', ', $set) . " WHERE id = ? LIMIT 1";
  $st = $pdo->prepare($sql);
  $st->execute($vals);
}


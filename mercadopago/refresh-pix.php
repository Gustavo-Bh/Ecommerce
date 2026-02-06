<?php
// mercadopago/refresh-pix.php
declare(strict_types=1);

require __DIR__ . '/config.php';
require __DIR__ . '/mp_update_venda.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(int $status, array $payload): void {
  http_response_code($status);
  echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

$venda_tipo = $_GET['venda_tipo'] ?? 'semcupom';
$venda_id   = (int)($_GET['venda_id'] ?? 0);

if (!$venda_id || !in_array($venda_tipo, ['semcupom','cupom'], true)) {
  json_out(422, ['error' => 'Parâmetros inválidos']);
}

$tabela = ($venda_tipo === 'cupom') ? 'vendas_cupom' : 'vendas_semcupon';

// 1) pega mp_payment_id da venda
$st = $pdo->prepare("SELECT mp_payment_id FROM {$tabela} WHERE id = ? LIMIT 1");
$st->execute([$venda_id]);
$mp_payment_id = (int)($st->fetchColumn() ?: 0);

if ($mp_payment_id <= 0) {
  json_out(200, [
    'ok' => true,
    'updated' => false,
    'reason' => 'mp_payment_id não encontrado na venda'
  ]);
}

// 2) consulta no Mercado Pago e aplica na venda
$pay = mp_fetch_payment($mp_payment_id, (string)$MERCADO_PAGO_ACCESS_TOKEN);
if (!$pay) {
  json_out(200, [
    'ok' => false,
    'updated' => false,
    'reason' => 'Falha ao consultar pagamento no Mercado Pago'
  ]);
}

mp_apply_payment_to_sale($pay, $pdo);

// 3) retorna status atualizado
$st = $pdo->prepare("
  SELECT
    status,
    mp_status,
    mp_status_detail,
    mp_payment_id,
    data_aprovacao,
    data_rejeicao
  FROM {$tabela}
  WHERE id = ?
  LIMIT 1
");
$st->execute([$venda_id]);
$row = $st->fetch(PDO::FETCH_ASSOC);

json_out(200, [
  'ok' => true,
  'updated' => true,
  'sale' => $row ?: null
]);

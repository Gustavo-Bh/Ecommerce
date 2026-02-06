<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function json_out(int $status, array $payload): void {
  http_response_code($status);
  echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

$venda_tipo = (string)($_GET['venda_tipo'] ?? 'semcupom');
$venda_id   = (int)($_GET['venda_id'] ?? 0);

if (!$venda_id) {
  json_out(422, ['error' => 'venda_id obrigatório']);
}

$tabela = ($venda_tipo === 'cupom') ? 'vendas_cupom' : 'vendas_semcupon';

$st = $pdo->prepare("
  SELECT id,
         status,
         mp_status,
         mp_status_detail,
         payment_id,
         mp_payment_id,
         updated_at
    FROM {$tabela}
   WHERE id = ?
   LIMIT 1
");
$st->execute([$venda_id]);
$row = $st->fetch(PDO::FETCH_ASSOC);

if (!$row) {
  json_out(404, ['error' => 'venda não encontrada']);
}

json_out(200, [
  'venda_id'         => (int)$row['id'],
  'status_pedido'    => $row['status'] ?? null,
  'mp_status'        => $row['mp_status'] ?? null,
  'mp_status_detail' => $row['mp_status_detail'] ?? null,
  'payment_id'       => $row['payment_id'] ?? null,
  'mp_payment_id'    => $row['mp_payment_id'] ?? null,
  'updated_at'       => $row['updated_at'] ?? null,
]);

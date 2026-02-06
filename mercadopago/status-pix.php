<?php
require __DIR__ . '/config.php';
header('Content-Type: application/json; charset=utf-8');

$venda_tipo = $_GET['venda_tipo'] ?? 'semcupom';
$venda_id   = (int)($_GET['venda_id'] ?? 0);

$tabela = ($venda_tipo === 'cupom') ? 'vendas_cupom' : 'vendas_semcupon';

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

echo json_encode(
  $row ?: ['status'=>null,'mp_status'=>null],
  JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);

<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../mercadopago/config.php';
require_once __DIR__ . '/../mercadopago/mp_update_venda.php';
$debug = (string)($_GET['debug'] ?? '') === '1';

$token = (string)($_GET['token'] ?? '');
$paymentId = (int)($_GET['payment_id'] ?? 0);

if ($token === '') {
  echo json_encode(['ok'=>false,'error'=>'missing_token','status'=>'pendente']);
  exit;
}

function findOrderByToken(PDO $pdo, string $token): ?array {
  // 1) semcupom
  $st = $pdo->prepare("SELECT 'semcupom' AS tipo, id, status, mp_status, mp_payment_id
                         FROM vendas_semcupon
                        WHERE order_token = :t
                        LIMIT 1");
  $st->execute([':t' => $token]);
  $r = $st->fetch(PDO::FETCH_ASSOC);
  if ($r) return $r;

  // 2) cupom
  $st = $pdo->prepare("SELECT 'cupom' AS tipo, id, status, mp_status, mp_payment_id
                         FROM vendas_cupom
                        WHERE order_token = :t
                        LIMIT 1");
  $st->execute([':t' => $token]);
  $r = $st->fetch(PDO::FETCH_ASSOC);

  return $r ?: null;
}

try {
  $order = findOrderByToken($pdo, $token);
  if (!$order) {
    echo json_encode(['ok'=>true,'found'=>false,'status'=>'pendente']);
    exit;
  }

  // ✅ agora sim faz sentido puxar do banco se não veio no GET
  if ($paymentId <= 0 && !empty($order['mp_payment_id'])) {
    $paymentId = (int)$order['mp_payment_id'];
  }

  $tipo   = (string)$order['tipo'];
  $vendaId = (int)$order['id'];

  $statusDb = (string)($order['status'] ?? '');
  $mpStatus = (string)($order['mp_status'] ?? '');

  $final = in_array($statusDb, ['aprovado','rejeitado'], true)
        || in_array($mpStatus,  ['approved','rejected'], true);

  if (!$final && $paymentId > 0) {
    $tokenMP = '';
    if (defined('MERCADO_PAGO_ACCESS_TOKEN')) {
      $tokenMP = (string)MERCADO_PAGO_ACCESS_TOKEN;
    } elseif (isset($MERCADO_PAGO_ACCESS_TOKEN)) {
      $tokenMP = (string)$MERCADO_PAGO_ACCESS_TOKEN;
    }

    if ($tokenMP !== '') {
      $pay = mp_fetch_payment($paymentId, $tokenMP);

      if ($pay) {
        if (empty($pay['external_reference'])) {
          $pay['external_reference'] = $tipo . ':' . $vendaId;
        }
        $pay['id'] = $paymentId;

        mp_apply_payment_to_sale($pay, $pdo);

        $order = findOrderByToken($pdo, $token) ?: $order;
        $statusDb = (string)($order['status'] ?? $statusDb);
        $mpStatus = (string)($order['mp_status'] ?? $mpStatus);
      }
    }
  }

  $norm = 'pendente';
  if ($statusDb === 'aprovado' || $mpStatus === 'approved') $norm = 'aprovado';
  if ($statusDb === 'rejeitado' || $mpStatus === 'rejected') $norm = 'rejeitado';
  $final = ($norm !== 'pendente');


$out = [
  'ok' => true,
  'found' => true,
  'status' => $norm,
  'final' => $final,
  'poll_ms' => 3000,
  'mp_status' => $mpStatus,
  'venda_tipo' => $tipo,
  'venda_id' => $vendaId,
];

if ($debug) {
  $out['diag'] = [
    'token' => $token,
    'payment_id_used' => $paymentId,
    'status_db' => $statusDb,
    'mp_status_db' => $mpStatus,
  ];
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
exit;


} catch (Throwable $e) {
  error_log('[checkout/status] '.$e->getMessage());
  $out = ['ok'=>false,'error'=>'server_error','status'=>'pendente'];
  if ($debug) $out['message'] = $e->getMessage();
  echo json_encode($out, JSON_UNESCAPED_UNICODE);
  exit;
}


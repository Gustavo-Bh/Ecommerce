<?php
declare(strict_types=1);

// Logs de PHP (fatal/parse etc)
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/php_error.log');

register_shutdown_function(function () {
  $e = error_get_last();
  if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
    $line = date('c') . " FATAL: {$e['message']} in {$e['file']}:{$e['line']}\n";
    @file_put_contents(__DIR__ . '/php_error.log', $line, FILE_APPEND);
  }
});

header('Content-Type: text/plain; charset=utf-8');

$LOG_FILE = __DIR__ . '/webhook.log';

function wh_log(string $msg): void {
  global $LOG_FILE;
  $line = date('c') . ' ' . $msg . PHP_EOL;
  if (@file_put_contents($LOG_FILE, $line, FILE_APPEND) === false) {
    error_log($line);
  }
}

try {
  // includes dentro do try (pra não virar 500)
  foreach (['/config.php', '/mp_update_venda.php'] as $f) {
    $p = __DIR__ . $f;
    if (!is_file($p)) {
      wh_log("FATAL include missing: {$p}");
      http_response_code(200);
      echo "missing include";
      exit;
    }
    require_once $p;
  }

  wh_log("HIT method=" . ($_SERVER['REQUEST_METHOD'] ?? '') . " GET=" . json_encode($_GET));

  $raw = file_get_contents('php://input') ?: '';
  wh_log("RAW=" . ($raw !== '' ? substr($raw, 0, 2000) : '[empty]'));

  $event = $raw !== '' ? json_decode($raw, true) : null;
  wh_log("EVENT type=" . ($event['type'] ?? '') . " action=" . ($event['action'] ?? '') . " topic=" . ($_GET['topic'] ?? ''));


  $paymentId = null;

  // Webhook novo: { data: { id: "..." } }
  if (is_array($event) && isset($event['data']['id'])) {
    $paymentId = (int)$event['data']['id'];
  }

  // IPN antigo: ?id=...&topic=payment(s)
  if (!$paymentId && isset($_GET['id'])) {
    $topic = (string)($_GET['topic'] ?? '');
    if ($topic === 'payment' || $topic === 'payments') {
      $paymentId = (int)$_GET['id'];
    }
  }

  // fallback: ?data_id=...
  if (!$paymentId && isset($_GET['data_id'])) {
    $paymentId = (int)$_GET['data_id'];
  }

  wh_log("paymentId=" . (string)$paymentId);

  if (!$paymentId) {
    http_response_code(200);
    echo "no payment id";
    exit;
  }

  // token
  $token = null;
  if (defined('MERCADO_PAGO_ACCESS_TOKEN')) {
    $token = (string) MERCADO_PAGO_ACCESS_TOKEN;
  } elseif (isset($MERCADO_PAGO_ACCESS_TOKEN)) {
    $token = (string) $MERCADO_PAGO_ACCESS_TOKEN;
  }

  if (!$token) {
    wh_log("ERROR: access token missing");
    http_response_code(200);
    echo "token missing";
    exit;
  }

  $pay = mp_fetch_payment($paymentId, $token);
  if (!$pay) {
    wh_log("payment fetch failed id={$paymentId}");
    http_response_code(200);
    echo "payment not found";
    exit;
  }
  wh_log("FETCHED status=" . ($pay['status'] ?? '') . " ext=" . ($pay['external_reference'] ?? '') . " meta=" . json_encode($pay['metadata'] ?? []));


  // garante que $pdo existe
  if (!isset($pdo)) {
    wh_log("ERROR: \$pdo missing (config.php didn't set it)");
    http_response_code(200);
    echo "pdo missing";
    exit;
  }

  mp_apply_payment_to_sale($pay, $pdo);

  $st  = (string)($pay['status'] ?? '');
  $ext = (string)($pay['external_reference'] ?? '');
  wh_log("APPLIED status={$st} external_reference={$ext}");

  http_response_code(200);
  echo "ok";
  exit;

 } catch (Throwable $e) {
  wh_log("EX: " . get_class($e) . " | " . $e->getMessage() . " | file=" . $e->getFile() . " line=" . $e->getLine());
  http_response_code(200);
  echo "error";
  exit;
}


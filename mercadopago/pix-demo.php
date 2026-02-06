<?php
// pix_demo.php — página simples para gerar um PIX e mostrar QR (TEST/PROD)
declare(strict_types=1);

require __DIR__ . '/config.php';

// validação do valor
$vl = filter_input(INPUT_GET, 'vl', FILTER_VALIDATE_FLOAT);
if ($vl === false || $vl === null) { die('vl não pode ser vazio e tem que ser numérico'); }
if ($vl < 1 || $vl > 100) { die('valor deve ser entre 1 e 100'); } // (era &&, tem que ser ||)

// se quiser vincular à sua venda/classe Payment, descomente:
// require_once '../class/Conn.class.php';
// require_once '../class/Payment.class.php';
// $payment = new Payment(1);
// $externalRef = (string)$payment->addPayment($vl);
$externalRef = 'demo-' . time();

$isTest = (strpos(MP_ACCESS_TOKEN, 'TEST-') === 0);

// payer: em TEST, sem e-mail para evitar "payer email forbidden"
$payer = [
  'identification' => ['type' => 'CPF', 'number' => '12345678909']
];

// payload mínimo aceito pelo /v1/payments para PIX
$payload = [
  'transaction_amount' => round($vl, 2),
  'payment_method_id'  => 'pix',
  'payer'              => $payer,
   'date_of_expiration' => $exp,
  'external_reference' => $externalRef,
  'notification_url'   => MP_NOTIFICATION_URL, // do seu config.php
 
];

// idempotência baseada no payload (evita 400 quando exp muda)
$idemKey = hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES));

try {
  $p  = mp_api('POST', '/v1/payments', $payload, $idemKey);
  $tx = $p['point_of_interaction']['transaction_data'] ?? [];

  $valorBR = number_format($vl, 2, ',', '.');
  $qr      = $tx['qr_code']        ?? null;
  $imgB64  = $tx['qr_code_base64'] ?? null;
  $ticket  = $tx['ticket_url']     ?? null;

  echo "<h3>R\$ {$valorBR} — #".htmlspecialchars($externalRef)."</h3>";
  if ($imgB64) echo "<img src='data:image/png;base64,".htmlspecialchars($imgB64)."' width='220'><br>";
  if ($qr)     echo "<textarea rows='6' cols='60'>".htmlspecialchars($qr)."</textarea><br>";
  if ($ticket) echo "<a href='".htmlspecialchars($ticket)."' target='_blank'>Link externo</a>";

} catch (Throwable $e) {
  http_response_code(500);
  echo "Erro ao criar pagamento: ".htmlspecialchars($e->getMessage());
}

<?php
// mercadopago/config.php
// Requisitos: PHP 7.2+ com cURL habilitado
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

// ===== Conexão com o banco (usa o $pdo do seu config) =====
require_once __DIR__ . '/../config/database.php'; // <- seu arquivo
const MP_NOTIFICATION_URL = 'https://amoramora.com.br/mercadopago/webhook.php';


// se você já tem outro nome, faça o alias:
if (!defined('MERCADO_PAGO_ACCESS_TOKEN')) {
  define('MERCADO_PAGO_ACCESS_TOKEN', 'APP_USR-3220672236101697-091513-447f4a2efe2f5dcd582c77a5e5b84020-194484818');
}


if (!isset($pdo) || !($pdo instanceof PDO)) {
  throw new RuntimeException('Falha ao obter $pdo do ../config/database.php');
}
$pdo->exec("SET NAMES utf8mb4");
try { $pdo->exec("SET time_zone = '-03:00'"); } catch (Throwable $e) {}

 const MP_ACCESS_TOKEN    = 'APP_USR-3220672236101697-091513-447f4a2efe2f5dcd582c77a5e5b84020-194484818';
//const MP_ACCESS_TOKEN    = 'TEST-3220672236101697-091513-a326dcbf4d3bcb60dbbe8df96663a721-194484818';
 const MP_PUBLIC_KEY      = 'APP_USR-72f67442-bdc8-4d48-b242-9b575c4da82c';
//const MP_PUBLIC_KEY      = 'TEST-fc67bada-77b6-47ba-8305-1d9cacf42d92';
const MP_WEBHOOK_SECRET  = '6ab1d7cbcd5d4a79d8258f56ad06eaee5746e075a65b035745b9b67b8f698fe1';
const MP_NOTIFICATION_URL = 'https://amoramora.com.br/mercadopago/webhook.php';

const MP_API_BASE = 'https://api.mercadopago.com';
if (!defined('MERCADO_PAGO_ACCESS_TOKEN')) {
  define('MERCADO_PAGO_ACCESS_TOKEN', MP_ACCESS_TOKEN);
}

// ===== Helper HTTP para a API do Mercado Pago =====
function mp_api(string $method, string $path, ?array $payload = null, ?string $idemKey = null): array {
  $ch = curl_init(MP_API_BASE . $path);
  $headers = [
    'Authorization: Bearer ' . MP_ACCESS_TOKEN,
    'Content-Type: application/json',
  ];
  if ($idemKey) $headers[] = 'X-Idempotency-Key: ' . $idemKey;

  curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST  => strtoupper($method),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => $headers,
    CURLOPT_TIMEOUT        => 30,
  ]);
  if (!is_null($payload)) {
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
  }

  $resp = curl_exec($ch);
  $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err  = curl_error($ch);
  curl_close($ch);

  if ($resp === false) throw new RuntimeException("cURL error: $err");
  $json = json_decode($resp, true) ?: [];
  if ($http >= 400) {
    $msg = $json['message'] ?? ($json['error'] ?? 'Erro desconhecido');
    throw new RuntimeException("MP API $http: $msg");
  }
  return $json;
}

function mp_fetch_payment(int $paymentId, string $accessToken): ?array {
  $url = MP_API_BASE . "/v1/payments/{$paymentId}";

  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
      "Authorization: Bearer {$accessToken}",
      "Content-Type: application/json",
    ],
    CURLOPT_TIMEOUT => 30,
  ]);

  $resp = curl_exec($ch);
  $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  $err  = curl_error($ch);
  curl_close($ch);

  if ($resp === false) {
    throw new RuntimeException("cURL error: $err");
  }

  $json = json_decode($resp, true);

  // pagamento não existe
  if ($http === 404) return null;

  // outros erros
  if ($http >= 400) {
    $msg = is_array($json) ? ($json['message'] ?? ($json['error'] ?? 'Erro desconhecido')) : 'Erro desconhecido';
    throw new RuntimeException("MP API $http: $msg");
  }

  return is_array($json) ? $json : null;
}


// ===== Atualiza status da venda nas suas tabelas =====
// $tipo: 'semcupom' | 'cupom'
function atualizarVenda(PDO $pdo, string $tipo, int $id, string $status, ?string $motivo = null): void {
  $tabela = ($tipo === 'cupom') ? 'vendas_cupom' : 'vendas_semcupon';

  if ($status === 'aprovado') {
    $sql = "UPDATE {$tabela}
              SET status='aprovado',
                  data_aprovacao = COALESCE(data_aprovacao, NOW()),   -- grava se ainda não houver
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


<?php
declare(strict_types=1);

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

/**
 * Envia push para TODOS os admins.
 * $payload: ['title'=>..., 'body'=>..., 'icon'=>..., 'url'=>...]
 * $vapid:   pode ser ['VAPID'=>[...]] ou somente [ ... ] (normalizamos).
 *
 * @return array{total:int, ok:int, fail:int, removed:int, logs:string[]}
 */
function push_to_all_admins(PDO $pdo, array $payload, array $vapid): array {
  // --- OpenSSL no Windows (evita "Unable to create the local key")
  if (
    (PHP_SAPI !== 'cli' || stripos(PHP_OS_FAMILY ?? php_uname('s'), 'Windows') !== false)
    && !getenv('OPENSSL_CONF')
  ) {
    // tente os dois caminhos comuns do XAMPP
    @putenv('OPENSSL_CONF=C:\xampp\apache\bin\openssl.cnf');
    if (!is_file('C:\xampp\apache\bin\openssl.cnf')) {
      @putenv('OPENSSL_CONF=C:\xampp\php\extras\openssl\openssl.cnf');
    }
  }

  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

  $out = ['total'=>0, 'ok'=>0, 'fail'=>0, 'removed'=>0, 'logs'=>[]];

  // --- Busque inscrições com SQL tolerante ao seu banco
  $candidatos = [
    // a) original, mais restritivo
    "SELECT s.endpoint, s.p256dh, s.auth
     FROM admin_push_subscriptions s
     JOIN administradores a ON a.id = s.admin_id
     WHERE a.ativo = 1",
    // b) join sem filtro 'ativo'
    "SELECT s.endpoint, s.p256dh, s.auth
     FROM admin_push_subscriptions s
     JOIN administradores a ON a.id = s.admin_id",
    // c) sem join (mais compatível)
    "SELECT endpoint, p256dh, auth
     FROM admin_push_subscriptions",
  ];

  $subs = [];
  foreach ($candidatos as $sql) {
    try {
      $tmp = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
      if (!empty($tmp)) { $subs = $tmp; break; }
    } catch (\Throwable $e) {
      $out['logs'][] = '[INFO] fallback SQL: '.$e->getMessage();
      // tenta o próximo
    }
  }

  $out['total'] = count($subs);
  if ($out['total'] === 0) {
    $out['logs'][] = '[INFO] nenhuma inscrição encontrada';
    return $out;
  }

  // --- Normaliza VAPID
  $vapidConfig = isset($vapid['VAPID']) ? $vapid : ['VAPID' => $vapid];

  // --- Monta JSON do payload exatamente como o sw.js espera
  $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);

  $webPush = new WebPush($vapidConfig);
  $opts    = ['TTL' => 60, 'urgency' => 'normal'];

  foreach ($subs as $r) {
    $webPush->queueNotification(
      Subscription::create([
        'endpoint' => $r['endpoint'],
        'keys'     => ['p256dh' => $r['p256dh'], 'auth' => $r['auth']],
      ]),
      $jsonPayload,
      $opts
    );
  }

  // --- Envia UMA vez (sem flush aninhado)
  foreach ($webPush->flush() as $report) {
    $endpoint = (string)$report->getRequest()->getUri();
    if ($report->isSuccess()) {
      $out['ok']++;
      // $out['logs'][] = '[OK] '.$endpoint;
    } else {
      $out['fail']++;
      $reason = $report->getReason();
      $out['logs'][] = "[FAIL] $endpoint — $reason";

      // 404/410 -> remove endpoint inválido
      if (strpos($reason, '404') !== false || strpos($reason, '410') !== false) {
        $del = $pdo->prepare('DELETE FROM admin_push_subscriptions WHERE endpoint=?');
        $del->execute([$endpoint]);
        $out['removed']++;
      }
    }
  }

  return $out;
}

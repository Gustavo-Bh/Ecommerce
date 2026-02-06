<?php
declare(strict_types=1);

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

/**
 * Envia push para um usuário específico ($userId), usando o mesmo VAPID.
 * $payload: ['title'=>..., 'body'=>..., 'icon'=>..., 'url'=>...]
 * @return array{total:int, ok:int, fail:int, removed:int, logs:string[]}
 */
function push_to_user(PDO $pdo, int $userId, array $payload, array $vapid): array {
  // Normaliza VAPID (igual ao admin)
  $vapidConfig = isset($vapid['VAPID']) ? $vapid : ['VAPID' => $vapid];

  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $out = ['total'=>0, 'ok'=>0, 'fail'=>0, 'removed'=>0, 'logs'=>[]];

  // Busca inscrições do usuário
  $subs = $pdo->prepare("SELECT endpoint, p256dh, auth FROM user_push_subscriptions WHERE user_id = :uid");
  $subs->execute([':uid'=>$userId]);
  $subs = $subs->fetchAll(PDO::FETCH_ASSOC);

  $out['total'] = count($subs);
  if ($out['total'] === 0) { $out['logs'][] = '[INFO] usuário sem inscrição'; return $out; }

  $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
  $webPush = new WebPush($vapidConfig);
  $opts = ['TTL'=>60, 'urgency'=>'normal'];

  foreach ($subs as $r) {
    $webPush->queueNotification(
      Subscription::create([
        'endpoint' => $r['endpoint'],
        'keys'     => ['p256dh'=>$r['p256dh'], 'auth'=>$r['auth']],
      ]),
      $json,
      $opts
    );
  }

  foreach ($webPush->flush() as $report) {
    $endpoint = (string)$report->getRequest()->getUri();
    if ($report->isSuccess()) {
      $out['ok']++;   $out['logs'][] = "[OK]  $endpoint";
    } else {
      $out['fail']++; $reason = $report->getReason();
      $out['logs'][] = "[FAIL] $endpoint — $reason";
      if (strpos($reason,'404')!==false || strpos($reason,'410')!==false) {
        $del = $pdo->prepare('DELETE FROM user_push_subscriptions WHERE endpoint=?');
        $del->execute([$endpoint]);
        $out['removed']++;
      }
    }
  }
  return $out;
}

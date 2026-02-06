<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';   // garante sessão
require __DIR__ . '/config/database.php'; // $pdo
header('Content-Type: application/json; charset=utf-8');

iniciarSessao();
if (empty($_SESSION['user_id'])) {
  http_response_code(401);
  echo json_encode(['ok'=>false, 'error'=>'auth_required']);
  exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!$data || empty($data['endpoint']) || empty($data['keys']['p256dh']) || empty($data['keys']['auth'])) {
  http_response_code(400);
  echo json_encode(['ok'=>false, 'error'=>'invalid_subscription']);
  exit;
}

$pdo->prepare("
  INSERT INTO user_push_subscriptions (user_id, endpoint, p256dh, auth)
  VALUES (:uid, :endpoint, :p256dh, :auth)
  ON DUPLICATE KEY UPDATE p256dh=VALUES(p256dh), auth=VALUES(auth), user_id=VALUES(user_id)
")->execute([
  ':uid'      => (int)$_SESSION['user_id'],
  ':endpoint' => $data['endpoint'],
  ':p256dh'   => $data['keys']['p256dh'],
  ':auth'     => $data['keys']['auth'],
]);

echo json_encode(['ok'=>true]);

<?php
// /admin/save-subscription.php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['error'=>'Método não permitido']); exit;
}

// DEBUG: veja a sessão que está chegando
// Remova depois de funcionar
// error_log('save-subscription SESSION: '.json_encode($_SESSION));

$adminId = $_SESSION['admin_id'] ?? null;
$adminOK = !empty($_SESSION['admin_logado']);
if (!$adminId || !$adminOK) {
  http_response_code(401);
  echo json_encode(['error'=>'admin não autenticado', 'sess'=>$_SESSION]); exit;
}

require_once __DIR__ . '/../config/database.php';
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Cria tabela se não existir
$pdo->exec("
  CREATE TABLE IF NOT EXISTS admin_push_subscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    endpoint TEXT NOT NULL,
    p256dh VARCHAR(255) NOT NULL,
    auth   VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_endpoint (endpoint(255)),
    INDEX idx_admin (admin_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Lê o body
$raw = file_get_contents('php://input');
if (!$raw) { http_response_code(400); echo json_encode(['error'=>'Corpo vazio']); exit; }

$sub = json_decode($raw, true);
if (!is_array($sub)) { http_response_code(400); echo json_encode(['error'=>'JSON inválido']); exit; }

$endpoint = $sub['endpoint'] ?? '';
$keys     = $sub['keys'] ?? [];
$p256dh   = $keys['p256dh'] ?? '';
$auth     = $keys['auth'] ?? '';
if ($endpoint==='' || $p256dh==='' || $auth==='') {
  http_response_code(400); echo json_encode(['error'=>'Inscrição incompleta']); exit;
}

// Upsert por endpoint
$sel = $pdo->prepare('SELECT id FROM admin_push_subscriptions WHERE endpoint=? LIMIT 1');
$sel->execute([$endpoint]);
if ($sel->fetchColumn()) {
  $upd = $pdo->prepare('UPDATE admin_push_subscriptions SET admin_id=?, p256dh=?, auth=? WHERE endpoint=?');
  $upd->execute([$adminId, $p256dh, $auth, $endpoint]);
  echo json_encode(['ok'=>true, 'updated'=>true]); exit;
}

$ins = $pdo->prepare('INSERT INTO admin_push_subscriptions (admin_id, endpoint, p256dh, auth) VALUES (?,?,?,?)');
$ins->execute([$adminId, $endpoint, $p256dh, $auth]);

echo json_encode(['ok'=>true, 'created'=>true]);

<?php
declare(strict_types=1);
session_start();

require_once __DIR__ . '/includes/auth.php'; // ou '../includes/auth.php' se este arquivo estiver em /auth/

if (!isset($_SESSION['user_id'])) {
  http_response_code(401);
  exit('Não autenticado');
}

$telefone = trim($_POST['telefone'] ?? '');
if ($telefone === '') {
  header('Location: /?err=telefone');
  exit;
}

$clean = preg_replace('/[^\d]/', '', $telefone);
if (strlen($clean) < 10 || strlen($clean) > 13) {
  header('Location: /?err=telefone_invalido');
  exit;
}

if (!isset($pdo)) {
  http_response_code(500);
  exit('Conexão de banco indisponível');
}

try {
  $stmt = $pdo->prepare("UPDATE usuarios SET telefone = ?, telefone_verificado = 0 WHERE id = ?");
  $stmt->execute([$clean, (int)$_SESSION['user_id']]);
  unset($_SESSION['needs_phone']);
  header('Location: ./index.php');
  exit;
} catch (Throwable $e) {
  // opcional: error_log($e->getMessage());
  header('Location: /?err=telefone_save');
  exit;
}

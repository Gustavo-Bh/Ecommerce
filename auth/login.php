<?php
declare(strict_types=1);

// Raiz do projeto (um nível acima de /auth)
$ROOT = dirname(__DIR__);

// IMPORTS (ordem: DB -> functions -> auth -> cart)
require_once $ROOT . '/config/database.php';     // $pdo
require_once $ROOT . '/includes/functions.php';  // iniciarSessao()
require_once $ROOT . '/includes/auth.php';       // autenticarEmailSenha(), loginUser(), etc.
require_once $ROOT . '/includes/cart.php';       // cart_merge_guest_into_user()

iniciarSessao();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Método não permitido');
}

// Entrada
$email = trim((string)($_POST['email'] ?? ''));
$senha = (string)($_POST['senha'] ?? '');

// (opcional) validação básica
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $senha === '') {
  http_response_code(400);
  exit('Dados inválidos');
}

// === 1) Autenticação ===========================================
$userId = autenticarEmailSenha($email, $senha);
if (!$userId) {
  http_response_code(401);
  exit('E-mail ou senha inválidos');
}

// === 2) Captura o SID do convidado (antes de trocar a sessão) ===
// tenta sessão -> cookie -> session_id()
$oldSid = $_SESSION['guest_sid'] ?? ($_COOKIE['guest_sid'] ?? session_id());

// (opcional, recomendado) segurança contra fixation
if (session_status() === PHP_SESSION_ACTIVE) {
  session_regenerate_id(true);
}

// Cria a sessão do usuário
loginUser((int)$userId); // importante: não precisa regenerar de novo dentro desta função
$_SESSION['ask_push'] = 1;

// === 3) Fusão do carrinho: convidado (oldSid) -> usuário ========
try {
  cart_merge_guest_into_user($pdo, (int)$userId, $oldSid);
} catch (Throwable $e) {
  // log opcional
}

// === 4) Exigir telefone se não cadastrado ======================
try {
  $st = $pdo->prepare('SELECT telefone FROM usuarios WHERE id = ?');
  $st->execute([(int)$userId]);
  if (empty($st->fetchColumn())) {
    $_SESSION['needs_phone'] = true;
  }
} catch (Throwable $e) {
  // log opcional
}

// === 5) Redirect inteligente ====================================
// respeita subpasta (ex.: /LoginAmorAmora)
$base = rtrim(str_replace('\\','/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
if ($base === '/' || $base === '\\' || $base === '') { $base = ''; }

$next = $_SESSION['after_login_redirect'] ?? null;
unset($_SESSION['after_login_redirect']);

if (is_string($next) && $next !== '') {
  // evita header injection básico
  $next = '/' . ltrim($next, "/ \t\n\r\0\x0B");
  header('Location: ' . $base . $next);
  exit;
}

// fallback: vai para o carrinho indicando que houve merge
header('Location: ' . $base . '/carrinho.php?merged=1');
exit;

<?php
declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '1');        // em produção, pode virar '0'
ini_set('display_startup_errors', '1');
ini_set('log_errors', '1');
// $ROOT = pasta raiz do projeto (um nível acima de /auth)
$ROOT = dirname(__DIR__);

// IMPORTS (ordem importa: DB -> functions -> auth -> cart)
require_once $ROOT . '/config/database.php';     // $pdo
require_once $ROOT . '/includes/functions.php';  // iniciarSessao()
require_once $ROOT . '/includes/auth.php';       // GOOGLE_CLIENT_ID, loginUser(), etc.
require_once $ROOT . '/includes/cart.php';       // cart_merge_guest_into_user()

iniciarSessao();
app_log('Google Sign-In START');
app_log('Antes do regenerate: session_id=' . session_id());

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Método não permitido');
}

// Credencial enviada pelo Google Identity Services
$idToken = trim($_POST['credential'] ?? '');
if ($idToken === '') {
  http_response_code(400);
  exit('Sem credential');
}

// Verifica id_token no endpoint oficial
$url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
$ch  = curl_init($url);
curl_setopt_array($ch, [
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT        => 10,
  CURLOPT_SSL_VERIFYPEER => true,
  CURLOPT_SSL_VERIFYHOST => 2,
]);
$res  = curl_exec($ch);
$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

if ($code !== 200 || !$res) {
  http_response_code(401);
  exit('Token inválido');
}

$data = json_decode($res, true) ?: [];

// Confere o público (aud)
if (($data['aud'] ?? '') !== (string)GOOGLE_CLIENT_ID) {
  http_response_code(401);
  exit('aud inválido');
}

// Campos do token
$sub   = $data['sub']      ?? null; // ID único Google
$email = $data['email']    ?? null;
$nome  = $data['name']     ?? 'Usuário';
$foto  = $data['picture']  ?? null;

if (!$sub || !$email) {
  http_response_code(401);
  exit('Token sem dados obrigatórios');
}

$email = mb_strtolower(trim($email));

// Upsert do usuário
$pdo->beginTransaction();
try {
  $st = $pdo->prepare('SELECT id FROM usuarios WHERE google_sub = ? LIMIT 1');
  $st->execute([$sub]);
  $userId = $st->fetchColumn();

  if (!$userId) {
    $st = $pdo->prepare('SELECT id FROM usuarios WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $userId = $st->fetchColumn();

    if ($userId) {
      $upd = $pdo->prepare('UPDATE usuarios SET google_sub = ?, email_verificado = 1, avatar_url = ? WHERE id = ?');
      $upd->execute([$sub, $foto, (int)$userId]);
    } else {
      $ins = $pdo->prepare('
        INSERT INTO usuarios (nome, email, senha_hash, google_sub, avatar_url, email_verificado, criado_em)
        VALUES (:nome, :email, NULL, :sub, :foto, 1, NOW())
      ');
      $ins->execute([
        ':nome' => $nome,
        ':email'=> $email,
        ':sub'  => $sub,
        ':foto' => $foto,
      ]);
      $userId = (int)$pdo->lastInsertId();
    }
  }

  $pdo->commit();
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  http_response_code(500);
  exit('Falha ao registrar usuário');
}

// 1) Capture o SID do convidado **de 3 fontes** (sessão -> cookie -> session_id)
$oldSid = $_SESSION['guest_sid'] ?? ($_COOKIE['guest_sid'] ?? session_id());
app_log('Peguei oldSid=' . $oldSid . ' (antes do regenerate)');

// 2) Regenera **apenas uma vez** aqui (evite regenerar dentro de loginUser)
if (session_status() === PHP_SESSION_ACTIVE) {
  session_regenerate_id(true);
}
app_log('Depois do regenerate: newSid=' . session_id());

// 3) Loga o usuário (sem regenerar de novo dentro da função)
loginUser((int)$userId);
$_SESSION['ask_push'] = 1; 
app_log('Logado userId='.(int)$userId);

// 4) Mescla carrinho do convidado -> usuário usando o oldSid
try {
  cart_merge_guest_into_user($pdo, (int)$userId, $oldSid);
  // (opcional) invalidar cookie guest_sid para evitar reuso futuro:
  // if (isset($_COOKIE['guest_sid'])) { setcookie('guest_sid','', ['expires'=>time()-3600, 'path'=>'/']); }
} catch (Throwable $e) {
  app_log('merge erro: '.$e->getMessage());
}

// 5) Solicitar telefone se ainda não houver
try {
  $stmt = $pdo->prepare('SELECT telefone FROM usuarios WHERE id = ?');
  $stmt->execute([(int)$userId]);
  if (empty($stmt->fetchColumn())) {
    $_SESSION['needs_phone'] = true;
  }
} catch (Throwable $e) {
  // log opcional
}

// 6) Redirect
$next = $_SESSION['after_login_redirect'] ?? null;
unset($_SESSION['after_login_redirect']);

$base = rtrim(str_replace('\\','/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
if ($base === '/' || $base === '\\' || $base === '') { $base = ''; }

if (is_string($next) && $next !== '') {
  $next = '/' . ltrim($next, "/ \t\n\r\0\x0B");
  header('Location: ' . $base . $next);
  exit;
}

header('Location: ' . $base . '/carrinho.php?merged=1');
exit;

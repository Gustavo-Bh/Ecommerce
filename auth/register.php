<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';   // se usar $pdo aqui
require_once __DIR__ . '/../includes/functions.php';// <-- traz iniciarSessao()
require_once __DIR__ . '/../includes/auth.php';

iniciarSessao(); // agora existe


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: /');
  exit;
}

// ---------- Dados de entrada ----------
$nome      = trim($_POST['nome']    ?? '');
$emailRaw  = trim($_POST['email']   ?? '');
$email     = strtolower($emailRaw);               // normaliza para checagem/insert
$senha     = (string)($_POST['senha'] ?? '');
$telefone  = trim($_POST['telefone'] ?? '');
$tel_clean = preg_replace('/\D+/', '', $telefone);

// ---------- Helper p/ voltar ao modal com erro ----------
function back_with_error(string $msg, array $old = []): void {
  $_SESSION['auth_error'] = $msg;       // mensagem que o modal mostrará
  $_SESSION['auth_tab']   = 'register'; // abre direto na aba de cadastro
  $_SESSION['auth_old']   = $old;       // repopular campos

  $base = rtrim(str_replace('\\','/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
  if ($base === '/' || $base === '\\' || $base === '') { $base = ''; }
  header('Location: ' . $base . '/#entrar');
  exit;
}

// ---------- Validações ----------
if (mb_strlen($nome) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($senha) < 6) {
  back_with_error(
    'Preencha todos os campos corretamente (nome com 3+ letras e senha com 6+ caracteres).',
    ['nome'=>$nome,'email'=>$emailRaw,'telefone'=>$telefone]
  );
}

if (strlen($tel_clean) < 10 || strlen($tel_clean) > 13) {
  back_with_error(
    'Telefone inválido. Use o formato (DDD) 9XXXX-XXXX.',
    ['nome'=>$nome,'email'=>$emailRaw,'telefone'=>$telefone]
  );
}

// ---------- E-mail duplicado ----------
global $pdo;
$st = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? LIMIT 1");
$st->execute([$email]);
if ($st->fetchColumn()) {
  back_with_error(
    'Este e-mail já está cadastrado. Faça login ou recupere a senha.',
    ['nome'=>$nome,'email'=>$emailRaw,'telefone'=>$telefone]
  );
}

// ---------- Cria usuário (com try/catch por segurança) ----------
try {
  // garanta que criarUsuario faz password_hash e aceita telefone
  $id = criarUsuario($nome, $email, $senha, $tel_clean);
} catch (Throwable $e) {
  // Em caso de UNIQUE violation ou outra corrida:
  back_with_error(
    'Este e-mail já está cadastrado. Faça login ou recupere a senha.',
    ['nome'=>$nome,'email'=>$emailRaw,'telefone'=>$telefone]
  );
}

// ---------- Login e redireciona ----------
loginUser((int)$id);
$_SESSION['ask_push'] = 1;
unset($_SESSION['auth_error'], $_SESSION['auth_tab'], $_SESSION['auth_old']);

$base = rtrim(str_replace('\\','/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
if ($base === '/' || $base === '\\' || $base === '') { $base = ''; }
header('Location: ' . $base . '/');
exit;

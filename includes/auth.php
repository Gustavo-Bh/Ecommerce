<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php'; // $pdo
require_once __DIR__ . '/../includes/functions.php';

/* =========================
   CONFIG GOOGLE (OAuth)
========================= */
const GOOGLE_CLIENT_ID     = '857242812305-acfql4g3ouugiksm8m2fn0hj4m8pcmcn.apps.googleusercontent.com';
const GOOGLE_CLIENT_SECRET = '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';
const GOOGLE_REDIRECT_URI  = 'https://amoramora.com.br/includes/auth/google-signin.php';

/* =========================
   SESSÃO
========================= */
function ensureSessao(): void {
  if (session_status() !== PHP_SESSION_ACTIVE) {
    iniciarSessao(); // sua função central
  }
}

/* =========================
   USUÁRIO ATUAL
========================= */
function usuarioAtual(): ?array {
  ensureSessao();
  if (empty($_SESSION['user_id'])) return null;

  global $pdo;
  $st = $pdo->prepare("
    SELECT *
      FROM usuarios
     WHERE id = ?
       AND ativo = 1
     LIMIT 1
  ");
  $st->execute([(int)$_SESSION['user_id']]);
  return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/* =========================
   CRIAR USUÁRIO
========================= */
function criarUsuario(
  string $nome,
  string $email,
  ?string $senha = null,
  ?string $googleSub = null,
  ?string $avatar = null
): int {
  global $pdo;

  $hash = $senha ? password_hash($senha, PASSWORD_DEFAULT) : null;

  $st = $pdo->prepare("
    INSERT INTO usuarios
      (nome, email, senha_hash, google_sub, avatar_url, email_verificado)
    VALUES
      (?, LOWER(?), ?, ?, ?, ?)
  ");

  $st->execute([
    $nome,
    $email,
    $hash,
    $googleSub,
    $avatar,
    $googleSub ? 1 : 0
  ]);

  return (int)$pdo->lastInsertId();
}

/* =========================
   AUTENTICAÇÃO
========================= */
function autenticarEmailSenha(string $email, string $senha): ?int {
  global $pdo;

  $st = $pdo->prepare("
    SELECT id, senha_hash
      FROM usuarios
     WHERE email = LOWER(?)
       AND ativo = 1
     LIMIT 1
  ");
  $st->execute([$email]);
  $u = $st->fetch(PDO::FETCH_ASSOC);

  if (!$u || empty($u['senha_hash'])) {
    return null;
  }

  return password_verify($senha, $u['senha_hash'])
    ? (int)$u['id']
    : null;
}

/* ==========================================================
   LOGIN SEGURO (COMPATÍVEL COM SEU BD ATUAL)
========================================================== */
function loginUser(int $userId, ?string $oldSessionId = null): void {
  ensureSessao();
  global $pdo;

  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

  $oldSid = $oldSessionId ?: session_id();

  /* 1️⃣ Regenera session_id */
  session_regenerate_id(true);
  $_SESSION['user_id'] = $userId;

  /* 2️⃣ Atualiza último login */
  $pdo->prepare("
    UPDATE usuarios
       SET ultimo_login = NOW()
     WHERE id = ?
  ")->execute([$userId]);

  /* 3️⃣ Garante carrinho aberto do usuário */
  $st = $pdo->prepare("
    SELECT id
      FROM carrinhos
     WHERE user_id = ?
       AND status = 'aberto'
     LIMIT 1
  ");
  $st->execute([$userId]);
  $userCartId = $st->fetchColumn();

  if (!$userCartId) {
    $pdo->prepare("
      INSERT INTO carrinhos (user_id, status)
      VALUES (?, 'aberto')
    ")->execute([$userId]);
    $userCartId = (int)$pdo->lastInsertId();
  }

  /* 4️⃣ Merge carrinho guest → usuário (SE EXISTIR) */
  if (!empty($oldSid)) {
    $st = $pdo->prepare("
      SELECT id
        FROM carrinhos
       WHERE session_id = ?
         AND status = 'aberto'
       LIMIT 1
    ");
    $st->execute([$oldSid]);
    $guestCartId = $st->fetchColumn();

    if ($guestCartId) {
      // move itens (ignora duplicados)
      $pdo->prepare("
        INSERT INTO carrinho_itens
          (carrinho_id, produto_id, modificacao_id, tamanho, quantidade, preco_unitario)
        SELECT
          ?, produto_id, modificacao_id, tamanho, quantidade, preco_unitario
        FROM carrinho_itens
        WHERE carrinho_id = ?
        ON DUPLICATE KEY UPDATE
          quantidade = quantidade + VALUES(quantidade)
      ")->execute([$userCartId, $guestCartId]);

      // fecha carrinho guest
      $pdo->prepare("
        UPDATE carrinhos
           SET status = 'fechado'
         WHERE id = ?
      ")->execute([$guestCartId]);
    }
  }

  /* 5️⃣ Limpa carrinho legado de sessão */
  $_SESSION['carrinho'] = [];

  /* 6️⃣ Reidrata sessão a partir do BD */
  reidratarSessaoDoBanco($pdo);
}

/* =========================
   LOGOUT
========================= */
function logoutUser(): void {
  ensureSessao();

  $_SESSION = [];

  if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(
      session_name(),
      '',
      time() - 42000,
      $p['path'],
      $p['domain'],
      $p['secure'],
      $p['httponly']
    );
  }

  session_destroy();

  // remove cookies auxiliares
  foreach (['remember', 'remember_token', 'auth_token', 'g_state'] as $c) {
    setcookie($c, '', time() - 3600, '/');
  }

  session_start();
  session_regenerate_id(true);
  $_SESSION = [];
}

/* =========================
   SESSION ID
========================= */
function getSessionId(): string {
  ensureSessao();
  return session_id();
}

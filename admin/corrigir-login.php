<?php
declare(strict_types=1);
session_start();

// Caminhos: este arquivo fica em /admin/
require_once __DIR__ . '/../config/database.php';

// mensagens de feedback
$success = '';
$error   = '';

function random_password(int $len = 10): string {
  $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789@#$%';
  $out = '';
  for ($i = 0; $i < $len; $i++) {
    $out .= $chars[random_int(0, strlen($chars)-1)];
  }
  return $out;
}

// Processa POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $acao     = $_POST['acao']    ?? '';
  $email    = trim((string)($_POST['email']   ?? ''));
  $usuario  = trim((string)($_POST['usuario'] ?? ''));

  try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    if ($acao === 'lembrar') {
      if ($email === '') {
        $error = 'Informe o e-mail para localizar seu usuário.';
      } else {
        $st = $pdo->prepare("SELECT usuario FROM administradores WHERE email = :email AND ativo = 1 LIMIT 1");
        $st->execute([':email' => $email]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
          $success = 'Seu usuário é: <strong>' . htmlspecialchars($row['usuario']) . '</strong>.';
        } else {
          $error = 'Nenhum administrador ativo encontrado para este e-mail.';
        }
      }
    } elseif ($acao === 'reset') {
      // Aceita usuário OU e-mail (prioriza usuário, se ambos vierem)
      if ($usuario === '' && $email === '') {
        $error = 'Informe o usuário ou o e-mail para redefinir a senha.';
      } else {
        if ($usuario !== '') {
          $st = $pdo->prepare("SELECT id, usuario, email FROM administradores WHERE usuario = :usuario AND ativo = 1 LIMIT 1");
          $st->execute([':usuario' => $usuario]);
        } else {
          $st = $pdo->prepare("SELECT id, usuario, email FROM administradores WHERE email = :email AND ativo = 1 LIMIT 1");
          $st->execute([':email' => $email]);
        }
        $adm = $st->fetch(PDO::FETCH_ASSOC);

        if (!$adm) {
          $error = 'Administrador não encontrado ou inativo.';
        } else {
          $tempPass = random_password(10);
          $hash     = password_hash($tempPass, PASSWORD_DEFAULT);

          $up = $pdo->prepare("UPDATE administradores SET senha = :senha WHERE id = :id");
          $up->execute([':senha' => $hash, ':id' => $adm['id']]);

          // Tenta enviar e-mail (opcional)
          $emailDestino = $adm['email'] ?: '';
          $enviado = false;
          if (filter_var($emailDestino, FILTER_VALIDATE_EMAIL)) {
            $assunto = 'AmoraAmora - Nova senha temporária (Área Administrativa)';
            $mensagem = "Olá, {$adm['usuario']}!\n\n"
                      . "Conforme solicitado, aqui está sua senha temporária:\n\n"
                      . "Usuário: {$adm['usuario']}\n"
                      . "Senha temporária: {$tempPass}\n\n"
                      . "Recomendamos alterar a senha após o primeiro login (Menu > Perfil/Conta).\n\n"
                      . "— Equipe AmoraAmora";
            // Ajuste o remetente conforme seu servidor
            $headers = 'From: no-reply@amoraamora.com.br' . "\r\n"
                     . 'Reply-To: no-reply@amoraamora.com.br' . "\r\n"
                     . 'X-Mailer: PHP/' . phpversion();
            $enviado = @mail($emailDestino, $assunto, $mensagem, $headers);
          }

          if ($enviado) {
            $success = 'Senha temporária gerada e enviada para o e-mail cadastrado.';
          } else {
            // Exibe na tela como fallback
            $success = 'Senha temporária gerada com sucesso.<br>'
                     . 'Usuário: <strong>' . htmlspecialchars($adm['usuario']) . '</strong><br>'
                     . 'Senha temporária: <strong>' . htmlspecialchars($tempPass) . '</strong><br>'
                     . '<small>Recomendamos alterar a senha após o login.</small>';
          }
        }
      }
    } else {
      $error = 'Ação inválida.';
    }
  } catch (Throwable $e) {
    // Você pode logar: error_log('[corrigir-login] '.$e->getMessage());
    $error = 'Ocorreu um erro ao processar sua solicitação.';
  }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Problemas com login? • AmoraAmora</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Ícones do Bootstrap para o botão Voltar -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

  <style>
    :root { --purple:#6a0dad; --dark:#4a0072; }
    body{
      min-height:100vh; display:flex; align-items:center; justify-content:center;
      background:linear-gradient(135deg, var(--dark), var(--purple));
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", "Liberation Sans", sans-serif;
    }
    .card{
      width:100%; max-width:560px; border:0; border-radius:16px;
      box-shadow:0 20px 40px rgba(0,0,0,.25);
    }
    .btn-primary{ background:var(--purple); border-color:var(--purple); }
    .btn-primary:hover{ background:var(--dark); border-color:var(--dark); }
    a.link-light { text-decoration:none; }
    .form-text.small { font-size:.85rem; }
  </style>
</head>
<body>
  <div class="card p-3 p-md-4">
    <div class="card-body">
      <!-- Botão Voltar (topo) -->
      <button type="button" class="btn btn-outline-secondary btn-sm mb-3" onclick="goBack()">
        <i class="bi bi-arrow-left"></i> Voltar
      </button>

      <h1 class="h4 mb-1 text-center">Problemas com o login?</h1>
      <p class="text-center text-muted mb-4">Recupere seu usuário ou gere uma senha temporária.</p>

      <?php if ($success): ?>
        <div class="alert alert-success" role="alert">
          <?= $success ?>
        </div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-danger" role="alert">
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>

      <ul class="nav nav-pills mb-3 justify-content-center" id="pills-tab" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active" id="pills-lembrar-tab" data-bs-toggle="pill" data-bs-target="#pills-lembrar" type="button" role="tab">Lembrar usuário</button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="pills-reset-tab" data-bs-toggle="pill" data-bs-target="#pills-reset" type="button" role="tab">Redefinir senha</button>
        </li>
      </ul>

      <div class="tab-content" id="pills-tabContent">
        <!-- Lembrar usuário -->
        <div class="tab-pane fade show active" id="pills-lembrar" role="tabpanel">
          <form method="post" class="mt-3">
            <input type="hidden" name="acao" value="lembrar">
            <div class="mb-3">
              <label for="email1" class="form-label">E-mail cadastrado</label>
              <input type="email" class="form-control" id="email1" name="email" placeholder="voce@exemplo.com" required>
              <div class="form-text small">Usaremos este e-mail para localizar seu usuário ativo.</div>
            </div>
            <button type="submit" class="btn btn-primary w-100">Mostrar meu usuário</button>
          </form>
        </div>

        <!-- Redefinir senha -->
        <div class="tab-pane fade" id="pills-reset" role="tabpanel">
          <form method="post" class="mt-3">
            <input type="hidden" name="acao" value="reset">
            <div class="mb-3">
              <label for="usuario" class="form-label">Usuário (opcional)</label>
              <input type="text" class="form-control" id="usuario" name="usuario" placeholder="Ex.: admin">
              <div class="form-text small">Se não lembrar, deixe em branco e preencha o e-mail abaixo.</div>
            </div>
            <div class="mb-3">
              <label for="email2" class="form-label">E-mail (opcional)</label>
              <input type="email" class="form-control" id="email2" name="email" placeholder="voce@exemplo.com">
              <div class="form-text small">Usaremos o usuário ou o e-mail (o que for informado) para localizar sua conta.</div>
            </div>
            <button type="submit" class="btn btn-primary w-100">Gerar senha temporária</button>
            <div class="form-text small mt-2">A senha temporária será exibida na tela. Se o e-mail estiver configurado, enviaremos uma cópia para você.</div>
          </form>
        </div>
      </div>

      <hr class="my-4">
      <div class="d-flex justify-content-between">
        <a class="link-light" href="index.php"><i class="bi bi-box-arrow-in-left me-1"></i> Voltar ao login</a>
        <a class="link-light" href="../index.php">Ir para o site</a>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Volta para a página anterior se for do mesmo domínio; caso contrário, volta ao login
    function goBack() {
      try {
        const ref = document.referrer;
        if (ref && new URL(ref).origin === location.origin) {
          history.back();
        } else {
          window.location.href = 'index.php';
        }
      } catch (e) {
        window.location.href = 'index.php';
      }
    }
  </script>
</body>
</html>

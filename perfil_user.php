<?php
declare(strict_types=1);

ini_set('display_errors','1'); error_reporting(E_ALL);

require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/functions.php';
iniciarSessao();

// exige usuário logado
if (!function_exists('usuarioAtual')) {
  require_once __DIR__ . '/includes/auth.php'; // <- corrigido caminho
}
$u = usuarioAtual();
if (!$u) { header('Location: login.php?next=perfil_user.php'); exit; }
// Garante que temos os dados atuais do banco (inclui telefone)
$st = $pdo->prepare('SELECT nome, email, telefone FROM usuarios WHERE id = ? LIMIT 1');
$st->execute([(int)$u['id']]);
$dbUser = $st->fetch(PDO::FETCH_ASSOC);
if ($dbUser) {
  // mescla no $u (prioriza o que veio do banco)
  $u = array_merge($u, $dbUser);
}


// CSRF básico
if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
$CSRF = $_SESSION['csrf'];

$erro = '';
$ok   = (isset($_GET['ok']) && $_GET['ok']=='1');

// se veio POST, processa
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['_csrf'] ?? '')) {
      throw new RuntimeException('Sessão expirada. Recarregue a página.');
    }

    $nome = trim($_POST['nome'] ?? '');
    $tel  = trim($_POST['telefone'] ?? '');

    // normaliza telefone (só dígitos)
    $tel_digits = preg_replace('/\D+/', '', $tel);

    // validações mínimas
    if ($nome === '') {
      throw new InvalidArgumentException('Informe seu nome.');
    }
    if ($tel_digits === '' || !preg_match('/^\d{10,11}$/', $tel_digits)) {
      throw new InvalidArgumentException('Informe um telefone válido com DDD (10 ou 11 dígitos).');
    }

    // troca de senha (opcional)
    $senha_atual = (string)($_POST['senha_atual'] ?? '');
    $senha_nova  = (string)($_POST['senha_nova']  ?? '');
    $senha_conf  = (string)($_POST['senha_conf']  ?? '');
    $setSenha    = false;
    $senha_hash  = null;

    if ($senha_nova !== '' || $senha_conf !== '' || $senha_atual !== '') {
      if ($senha_nova === '' || $senha_conf === '' || $senha_atual === '') {
        throw new InvalidArgumentException('Para trocar a senha, preencha todos os campos de senha.');
      }
      if ($senha_nova !== $senha_conf) {
        throw new InvalidArgumentException('A confirmação da nova senha não confere.');
      }
      // carrega hash atual
      $st = $pdo->prepare('SELECT senha FROM usuarios WHERE id = :id LIMIT 1');
      $st->execute([':id'=>(int)$u['id']]);
      $hashAtual = (string)$st->fetchColumn();
      if ($hashAtual && !password_verify($senha_atual, $hashAtual)) {
        throw new InvalidArgumentException('Senha atual incorreta.');
      }
      $setSenha   = true;
      $senha_hash = password_hash($senha_nova, PASSWORD_DEFAULT);
    }

    // Atualiza (NÃO altera e-mail)
    $sql = 'UPDATE usuarios SET nome = :nome, telefone = :tel'
         . ($setSenha ? ', senha = :senha' : '')
         . ' WHERE id = :id';
    $st  = $pdo->prepare($sql);
    $st->bindValue(':nome', $nome);
    $st->bindValue(':tel',  $tel_digits);
    if ($setSenha) { $st->bindValue(':senha', $senha_hash); }
    $st->bindValue(':id', (int)$u['id'], PDO::PARAM_INT);
    $st->execute();

    // atualiza sessão
    if (function_exists('reidratarSessaoDoBanco')) {
      reidratarSessaoDoBanco($pdo);
      $u = usuarioAtual();
    } else {
      // fallback simples
      $_SESSION['user']['nome']     = $nome;
      $_SESSION['user']['telefone'] = $tel_digits;
      $u = $_SESSION['user'];
    }

    header('Location: perfil_user.php?ok=1'); exit;

  } catch (Throwable $e) {
    $erro = $e->getMessage();
  }
}

// formata telefone para exibição
$fone_fmt = '';
$d = preg_replace('/\D+/', '', (string)($u['telefone'] ?? ''));
if ($d !== '') {
  if (strlen($d) === 11) {
    $fone_fmt = sprintf('(%s) %s-%s', substr($d,0,2), substr($d,2,5), substr($d,7,4));
  } elseif (strlen($d) === 10) {
    $fone_fmt = sprintf('(%s) %s-%s', substr($d,0,2), substr($d,2,4), substr($d,6,4));
  } else { $fone_fmt = $d; }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Editar perfil</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{ background:#f8f9fb; }
  .card{ border:1px solid #eef; border-radius:16px; box-shadow:0 10px 30px rgba(0,0,0,.05); }
  .form-label{ font-weight:600; }
  #saveToast { border-radius: 12px; }
  #saveToast .toast-body { display:flex; align-items:center; gap:.6rem; }
  .checkmark { width: 22px; height: 22px; border-radius: 50%; display:inline-block; position:relative; background:#198754; }
  .checkmark:after { content:''; position:absolute; left:6px; top:10px; width:6px; height:12px; border:2px solid #fff; border-top:0; border-left:0; transform: rotate(45deg) scale(0); transform-origin: left top; animation: cm-in .45s ease-out forwards .15s; }
  @keyframes cm-in { to { transform: rotate(45deg) scale(1);} }
</style>
</head>
<body class="py-4" data-save-ok="<?= $ok ? '1' : '0' ?>">

<div class="container" style="max-width:720px;">
  <div class="d-flex align-items-center gap-2 mb-3">
    <a href="index.php" class="text-dark d-inline-flex align-items-center justify-content-center" aria-label="Voltar para a página inicial" style="width:34px;height:34px;border-radius:50%;text-decoration:none;">
      <i class="fa-solid fa-arrow-left" style="font-size:1.1rem;"></i>
    </a>
    <h1 class="h5 m-0">Editar meus dados</h1>
  </div>

  <?php if ($ok): ?>
    <div class="alert alert-success">Dados atualizados com sucesso.</div>
  <?php endif; ?>
  <?php if ($erro): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($erro) ?></div>
  <?php endif; ?>

  <div class="card p-4">
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= htmlspecialchars($CSRF) ?>">

      <div class="mb-3">
        <label class="form-label">Nome completo</label>
        <input type="text" name="nome" class="form-control" required
               value="<?= htmlspecialchars($u['nome'] ?? '') ?>">
      </div>

      <!-- REMOVIDO campo de e-mail -->

      <div class="mb-3">
        <label class="form-label">Telefone (WhatsApp)</label>
        <input type="tel" name="telefone" class="form-control br-phone" maxlength="16"
               placeholder="(31) 9XXXX-XXXX"
               value="<?= htmlspecialchars($fone_fmt) ?>">
        <div class="form-text">Apenas números serão salvos (DDD + número).</div>
      </div>

      <hr class="my-4">

      <h2 class="h5 mb-3">Trocar senha (opcional)</h2>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Senha atual</label>
          <input type="password" name="senha_atual" class="form-control" autocomplete="current-password">
        </div>
        <div class="col-md-6"></div>
        <div class="col-md-6">
          <label class="form-label">Nova senha</label>
          <input type="password" name="senha_nova" class="form-control" autocomplete="new-password" minlength="6">
        </div>
        <div class="col-md-6">
          <label class="form-label">Confirmar nova senha</label>
          <input type="password" name="senha_conf" class="form-control" autocomplete="new-password" minlength="6">
        </div>
      </div>

      <div class="d-flex gap-2 mt-4">
        <a class="btn btn-outline-secondary" href="index.php">Cancelar</a>
        <button class="btn btn-primary" type="submit">Salvar alterações</button>
      </div>
    </form>
  </div>
</div>
</body>
</html>
<script>
// máscara BR simples com parênteses e traço
(function () {
  function fmt(raw) {
    const d = raw.replace(/\D/g,'').slice(0,11);
    if (!d) return '';
    if (d.length <= 2) return `(${d}`;
    if (d.length <= 6) return `(${d.slice(0,2)}) ${d.slice(2)}`;
    if (d.length <= 10) return `(${d.slice(0,2)}) ${d.slice(2,6)}-${d.slice(6)}`;
    return `(${d.slice(0,2)}) ${d.slice(2,3)}${d.slice(3,7)}-${d.slice(7,11)}`;
  }
  function apply(el){ el.value = fmt(el.value); }
  function init(ctx=document){
    ctx.querySelectorAll('input.br-phone[name="telefone"]').forEach(el=>{
      apply(el);
      el.addEventListener('input', ()=>apply(el));
      el.addEventListener('paste', (e)=>{ e.preventDefault(); el.value = fmt((e.clipboardData||window.clipboardData).getData('text')); });
    });
  }
  document.addEventListener('DOMContentLoaded', init);
})();
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const ok = document.body.getAttribute('data-save-ok') === '1';
  if (ok) {
    const toastEl = document.getElementById('saveToast');
    if (toastEl) {
      const t = new bootstrap.Toast(toastEl, { delay: 2800 });
      t.show();
    }
  }
});
</script>

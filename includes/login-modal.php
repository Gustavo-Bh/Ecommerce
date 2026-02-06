<?php
// como login-modal.php já está em /includes, precisamos voltar 1 nível
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/auth.php'; // este sim continua em /includes

iniciarSessao();
$u = usuarioAtual();
$needsPhone = !empty($_SESSION['needs_phone']);
?>


<style>
    /* garante que nada acima do botão coma o toque */
.g_id_signin{
  position: relative;
  z-index: 2147483647;     /* acima de tudo */
  pointer-events: auto !important;
}

/* alguns navegadores “perdem” o click dentro do iframe */
.g_id_signin iframe{
  pointer-events: auto !important;
}

/* se houver pseudo-elementos decorativos passando por cima */
.auth-divider::before, .auth-divider::after{
  pointer-events: none;
}

.auth-modal-backdrop{
  position:fixed; inset:0; background:rgba(0,0,0,.45);
  display:none; align-items:center; justify-content:center;
  z-index:9999;
  /* ALTERAÇÃO: o backdrop precisa receber eventos para detectar “clique fora” */
  pointer-events:auto;
}

.auth-modal{
  background:#fff; width:100%; max-width:520px; border-radius:14px; overflow:hidden;
  box-shadow:0 20px 60px rgba(0,0,0,.25);
  font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial;
  /* GARANTE: só o cartão recebe o toque e fica acima do clickcatcher */
  pointer-events:auto;
  position:relative; z-index:1;
}



  .auth-head{padding:18px 20px; border-bottom:1px solid #eee; display:flex; gap:8px; align-items:center; justify-content:space-between}
  .auth-tabs{display:flex; gap:6px}
  .auth-tab{padding:8px 12px; border-radius:8px; cursor:pointer; user-select:none; font-weight:600; color:#666}
  .auth-tab.active{background:#111; color:#fff}
  .auth-body{padding:18px 20px}
  .auth-row{display:flex; gap:10px; margin-bottom:10px}
  .auth-input{width:100%; padding:10px 12px; border:1px solid #ddd; border-radius:8px; font-size:15px}
  .auth-btn{width:100%; padding:12px 14px; border:none; border-radius:10px; font-weight:700; cursor:pointer}
  .auth-btn.primary{background:#111; color:#fff}
  .auth-divider{display:flex; align-items:center; gap:10px; margin:14px 0; color:#888; font-size:13px}
  .auth-divider::before,.auth-divider::after{content:""; flex:1; height:1px; background:#eee}
  .auth-actions{display:flex; gap:10px; margin-top:10px}
  .auth-ghost{background:#f5f5f5;color:#111}
  .auth-close{background:none;border:none;font-size:20px;line-height:1;cursor:pointer;color:#666}
  .g_id_signin{display:flex; justify-content:center}
  @media (max-width:560px){ .auth-body{padding:16px} }
  /* GARANTE que o modal está acima de tudo */
.auth-modal{ z-index: 2147483647; }             /* acima de qualquer coisa */
.auth-modal-backdrop{ z-index: 2147483646; }

/* Derruba tudo que é barra fixa abaixo do modal */
.navbar, .navbar * , .checkout-bar, .checkout-bar * {
  z-index: 1000 !important; /* bem abaixo do modal */
}

/* Se tiver overlay de menu mobile (offcanvas/collapse), derrube também */
.navbar .navbar-collapse,
.navbar .navbar-collapse.show {
  z-index: 1000 !important;
}

/* modal acima de tudo */
.auth-modal{ z-index: 2147483647; }
.auth-modal-backdrop{ z-index: 2147483646; }

/* garante que o botão do Google receba o toque */
.g_id_signin{
  position: relative;
  z-index: 2147483647;
  pointer-events: auto !important;
}
.g_id_signin iframe{ pointer-events: auto !important; }

/* nada decorativo por cima do clique */
.auth-divider::before, .auth-divider::after{ pointer-events: none; }


</style>




<div class="auth-modal-backdrop" id="authBackdrop" aria-hidden="true">


  <div class="auth-modal" role="dialog" aria-modal="true" aria-labelledby="authTitle">
    <div class="auth-head">
      <div class="auth-tabs">
        <div class="auth-tab active" data-tab="login">Entrar</div>
        <div class="auth-tab" data-tab="register">Criar conta</div>
      </div>
      <button class="auth-close" id="fecharAuth" aria-label="Fechar">×</button>
    </div>

    <div class="auth-body">
      <!-- Form Entrar -->
      <form id="formLogin" class="auth-form" method="post" action="<?= $basePath ?>/auth/login.php" autocomplete="on">
        <div class="auth-row">
          <input class="auth-input" type="email"   name="email" placeholder="Seu e-mail" required>
        </div>
        <div class="auth-row">
          <input class="auth-input" type="password" name="senha" placeholder="Sua senha" minlength="6" required>
        </div>
        <button class="auth-btn primary" type="submit">Entrar</button>
        <div class="auth-divider">ou</div>
        <!-- Carrega a lib do Google uma única vez na página -->
<script src="https://accounts.google.com/gsi/client" async defer></script>

<!-- Config do Google: usa callback (sem data-login_uri) -->
<div id="g_id_onload"
     data-client_id="<?= htmlspecialchars(GOOGLE_CLIENT_ID, ENT_QUOTES, 'UTF-8') ?>"
     data-callback="handleCredentialResponse"
     data-auto_select="false"
     data-itp_support="true">
</div>

        <!-- Botão Google -->
        <div class="g_id_signin"
             data-type="standard"
             data-shape="rectangular"
             data-size="large"
             data-theme="outline"
             data-text="signin_with"></div>
      
      </form>
        

      <!-- Form Cadastrar -->
      <form id="formRegister" class="auth-form" method="post" action="<?= $basePath ?>/auth/register.php" style="display:none" autocomplete="on">
        <?php
$authErr = $_SESSION['auth_error'] ?? '';
$authOld = $_SESSION['auth_old']   ?? [];
?>
<div id="regError" class="alert alert-danger" role="alert" style="<?= $authErr ? '' : 'display:none' ?>">
  <?= htmlspecialchars($authErr) ?>
</div>

       <div class="auth-row">
  <input class="auth-input" type="text" name="nome"
         placeholder="Seu nome completo" required minlength="3" autocomplete="name"
         value="<?= htmlspecialchars(($authOld['nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="auth-row">
  <input class="auth-input" type="email" name="email"
         placeholder="Seu e-mail" required autocomplete="email"
         value="<?= htmlspecialchars(($authOld['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
</div>

<div class="auth-row">
 <input id="telefone" class="auth-input br-phone" name="telefone" type="tel"
       required placeholder="(DD) 9XXXX-XXXX"
       pattern="^\(?\d{2}\)?\s?\d{4,5}-?\d{4}$"
       inputmode="tel" maxlength="16"
       value="<?= htmlspecialchars(($authOld['telefone'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

</div>

        <small>Usaremos para verificação e suporte.</small>
        <div class="auth-row">
         <input class="auth-input" type="password" name="senha"
       placeholder="Crie uma senha (mín. 6)" required minlength="6" autocomplete="new-password">
        </div>
        <button class="auth-btn primary" type="submit">Criar conta</button>
       
      </form>

      <div class="auth-actions">
        <button class="auth-btn auth-ghost" id="depoisAuth" type="button">Continuar depois</button>
      </div>
    </div>
  </div>
</div>

<script>
(function(){
  const backdrop = document.getElementById('authBackdrop');


  const triggers = document.querySelectorAll('.abrirModalAuth, #abrirModalAuth');
  const fechar   = document.getElementById('fecharAuth');
  const depois   = document.getElementById('depoisAuth');
  const tabs     = document.querySelectorAll('.auth-tab');
  const formLogin = document.getElementById('formLogin');
  const formReg   = document.getElementById('formRegister');

  function show(){ backdrop.style.display='flex'; backdrop.setAttribute('aria-hidden','false'); document.body.style.overflow='hidden'; }
  function hide(){ backdrop.style.display='none';  backdrop.setAttribute('aria-hidden','true');  document.body.style.overflow=''; }

  // Alterna abas
  tabs.forEach(t => t.addEventListener('click', () => {
    tabs.forEach(x => x.classList.remove('active'));
    t.classList.add('active');
    const tab = t.getAttribute('data-tab');
    if (tab === 'login'){ formLogin.style.display='block'; formReg.style.display='none'; }
    else { formLogin.style.display='none'; formReg.style.display='block'; }
  }));

  // Abre pelo link do topo
  triggers.forEach(btn => btn.addEventListener('click', (e)=>{ e.preventDefault(); show(); }));

  // Fecha / “depois”
  if (fechar) fechar.addEventListener('click', hide);
  if (depois) depois.addEventListener('click', ()=>{ 
    const until = Date.now() + 7*24*60*60*1000;
    localStorage.setItem('authModalHideUntil', String(until));
    hide();
  });

  <?php if (!$u): ?>
  document.addEventListener('DOMContentLoaded', () => {
    try {
      const until = parseInt(localStorage.getItem('authModalHideUntil')||'0', 10);
      if (Date.now() < until) return;
    } catch(e) {}
    if (location.hash === '#entrar') { show(); return; }
  });
  <?php endif; ?>

  // Fecha ao clicar fora (na camada clickcatcher)
backdrop.addEventListener('click', (e) => {
  if (e.target === backdrop) hide();
});

})();
</script>

<!-- Modal para capturar telefone -->
<?php if ($needsPhone): ?>
<div id="phoneModal" style="position:fixed; inset:0; background:rgba(0,0,0,.6); z-index:99999; display:block;">
  <div style="max-width:420px; margin:8vh auto; background:#fff; padding:24px; border-radius:12px;">
    <h3 style="margin-top:0">Adicione seu telefone</h3>
    <p>Usaremos para segurança da conta e contato. É obrigatório para continuar.</p>
    <form id="phoneForm" method="POST" action="<?= $basePath ?>/save-phone.php">
      <input name="telefone" type="tel" required
       class="br-phone"
       placeholder="(XX) 9XXXX-XXXX"
       pattern="^\(?\d{2}\)?\s?9\d{4}-?\d{4}$"
       inputmode="tel"
       maxlength="16"
       style="width:100%; padding:12px; margin:8px 0; font-size:16px;">

      <button type="submit" style="padding:12px 16px; font-size:16px;">Confirmar</button>
    </form>
  </div>
</div>
<?php endif; ?>
<script>
document.addEventListener('click', function(e){
  const el = document.elementFromPoint(e.clientX, e.clientY);
  if (!el) return;
  console.log('Topo no toque:', el, ' path:', e.composedPath && e.composedPath());
}, {capture:true});
</script>
<?php if (!empty($_SESSION['auth_error'])): ?>
<script>
(function(){
  const backdrop  = document.getElementById('authBackdrop');
  const formLogin = document.getElementById('formLogin');
  const formReg   = document.getElementById('formRegister');
  const tabs      = document.querySelectorAll('.auth-tab');

  function show(){ backdrop.style.display='flex'; backdrop.setAttribute('aria-hidden','false'); document.body.style.overflow='hidden'; }

  show();
  if (formLogin && formReg){
    formLogin.style.display = 'none';
    formReg.style.display   = 'block';
  }
  tabs.forEach(t => t.classList.toggle('active', t.dataset.tab === 'register'));
})();
</script>
<?php endif; ?>

<?php
// limpa para não reaparecer em próximos loads
unset($_SESSION['auth_error'], $_SESSION['auth_tab'], $_SESSION['auth_old']);
?>

<script>
// máscara BR: (99) 9999-9999 ou (99) 9 9999-9999 (11 dígitos)
(function () {
  function formatBRPhone(raw) {
    const d = raw.replace(/\D/g, '').slice(0, 11); // só dígitos, máx 11
    if (d.length <= 2) return d;                         // "12"
    if (d.length <= 6) return `(${d.slice(0,2)}) ${d.slice(2)}`; // "(12) 3456"
    if (d.length <= 10) return `(${d.slice(0,2)}) ${d.slice(2,6)}-${d.slice(6)}`; // "(12) 3456-7890"
    // 11 dígitos: "(12) 93456-7890"
    return `(${d.slice(0,2)}) ${d.slice(2,3)}${d.slice(3,7)}-${d.slice(7,11)}`;
  }

  function applyMask(el) {
    const prev = el.value;
    const masked = formatBRPhone(prev);
    if (masked !== prev) el.value = masked;
  }

  function onInput(e){ applyMask(e.target); }
  function onPaste(e){
    e.preventDefault();
    const text = (e.clipboardData || window.clipboardData).getData('text');
    e.target.value = formatBRPhone(text);
  }
  function onKeyDown(e){
    // impede letras/sinais (permite números, backspace, delete, setas, tab, home/end)
    const allowed = ['Backspace','Delete','ArrowLeft','ArrowRight','Tab','Home','End'];
    if (allowed.includes(e.key)) return;
    if (/^\d$/.test(e.key)) return; // dígito
    // permite Ctrl/Meta combos (copiar/colar etc.)
    if (e.ctrlKey || e.metaKey) return;
    e.preventDefault();
  }

  function initMasking(root=document) {
    root.querySelectorAll('input.br-phone[name="telefone"]').forEach(el => {
      // inicializa
      applyMask(el);
      // listeners
      el.addEventListener('input', onInput);
      el.addEventListener('paste', onPaste);
      el.addEventListener('keydown', onKeyDown);
    });
  }

  // roda após carregar a página
  document.addEventListener('DOMContentLoaded', () => {
    initMasking();
  });

  // se o seu modal abre dinamicamente, garanta que a máscara pegue quando ele aparecer
  // (o seu show() já é chamado; reforçamos aqui para inputs que surjam depois)
  const backdrop = document.getElementById('authBackdrop');
  if (backdrop) {
    const observer = new MutationObserver(() => initMasking(backdrop));
    observer.observe(backdrop, { childList:true, subtree:true });
  }
})();
</script>
<script>
async function handleCredentialResponse(resp){
  try{
    const r = await fetch('<?= $basePath ?>/auth/google-signin.php', {
      method: 'POST',
      headers: {'Content-Type':'application/x-www-form-urlencoded'},
      body: new URLSearchParams({ credential: resp.credential }).toString(),
      credentials: 'include' // ESSENCIAL para levar/trazer cookies da sessão
    });

    if (r.redirected) { window.location = r.url; return; }
    if (r.ok)         { window.location = '<?= $basePath ?>/carrinho.php?merged=1'; return; }
    alert('Falha no login Google: ' + r.status);
  } catch (err){
    console.error(err);
    alert('Erro de rede no login Google.');
  }
}
</script>
<script>
(function(){
  let warmed = false;
  async function sessionWarmup(){
    if (warmed) return;
    warmed = true;
    try {
      await fetch('<?= $basePath ?>/auth/session-warmup.php', { credentials: 'include' });
    } catch(e) { /* silencioso */ }
  }

  // já existe sua IIFE; vamos só “enganchar” nela:
  document.addEventListener('DOMContentLoaded', sessionWarmup);

  // intercepta a função show() que você já definiu acima
  const _show = window.showAuthModal;
})();
</script>
<script>
window.handleCredentialResponse = async function(resp){
  try{
    const r = await fetch('<?= $basePath ?>/auth/google-signin.php', {
      method: 'POST',
      headers: {'Content-Type':'application/x-www-form-urlencoded'},
      body: new URLSearchParams({ credential: resp.credential }).toString(),
      credentials: 'include' // ESSENCIAL
    });
    if (r.redirected) { window.location = r.url; return; }
    if (r.ok)         { window.location = '<?= $basePath ?>/carrinho.php?merged=1'; return; }
    alert('Falha no login Google: ' + r.status);
  } catch (err){
    console.error(err);
    alert('Erro de rede no login Google.');
  }
};

// Warmup da sessão: garante PHPSESSID + guest_sid antes do clique
(function(){
  let warmed = false;
  async function sessionWarmup(){
    if (warmed) return;
    warmed = true;
    try {
      await fetch('<?= $basePath ?>/auth/session-warmup.php', { credentials: 'include' });
    } catch(e) {}
  }

  // já aquece quando a página carregar
  document.addEventListener('DOMContentLoaded', sessionWarmup);

  // também aquece ao abrir o modal: injete a chamada dentro do seu show()
  const backdrop = document.getElementById('authBackdrop');
  const oldShow = (function(){
    // pega a função show existente do seu escopo (vamos reusar seu código)
    return function(){
      backdrop.style.display='flex';
      backdrop.setAttribute('aria-hidden','false');
      document.body.style.overflow='hidden';
      sessionWarmup(); // <-- aquece aqui também
    };
  })();

  // Se você já tem a função show() definida acima, apenas adicione `sessionWarmup();` lá.
})();
</script>

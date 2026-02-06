<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/cart.php';
require_once 'includes/auth.php';

iniciarSessao();
$askPush = !empty($_SESSION['ask_push']);
unset($_SESSION['ask_push']); // não ficar pedindo sempre

// guarda contexto
$isAdminScope = str_contains($_SERVER['REQUEST_URI'] ?? '', '/admin/');
$logged       = !empty($u); // $u = usuarioAtual() já calculado abaixo

// base path e homepage
$is_homepage = basename($_SERVER['PHP_SELF']) === 'index.php';
$basePath = rtrim(str_replace('\\','/', dirname($_SERVER['SCRIPT_NAME'])), '/');
if ($basePath === '/' || $basePath === '\\' || $basePath === '') { $basePath = ''; }

// usuário
$u = $u ?? usuarioAtual();

// ⚠️ ANTES de qualquer saída: resolva o carrinho e a contagem
try {
  $cartInit  = cart_get_or_create($pdo, $u['id'] ?? null);
  $countInit = cart_count_items($pdo, (int)$cartInit['id']);
} catch (Throwable $e) {
  $countInit = 0;
}

// (o resto: normalização do telefone etc.)
$fone = '';
if (!empty($u)) {
  if (empty($u['telefone']) && isset($pdo) && !empty($u['id'])) {
    $st = $pdo->prepare('SELECT telefone FROM usuarios WHERE id = :id LIMIT 1');
    $st->execute([':id' => (int)$u['id']]);
    $u['telefone'] = $st->fetchColumn() ?: '';
  }
  $raw = (string)($u['telefone'] ?? '');
  if ($raw !== '') {
    $d = preg_replace('/\D+/', '', $raw);
    if (strlen($d) === 11)      { $fone = sprintf('(%s) %s-%s', substr($d,0,2), substr($d,2,5), substr($d,7,4)); }
    elseif (strlen($d) === 10)  { $fone = sprintf('(%s) %s-%s', substr($d,0,2), substr($d,2,4), substr($d,6,4)); }
    else                        { $fone = $raw; }
  }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>amorAmora | Joalheria de Luxo</title>
    <!-- Bootstrap CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500;600;700&family=Montserrat:wght@200;300;400;500;600&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Locomotive Scroll -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/locomotive-scroll@4.1.4/dist/locomotive-scroll.min.css">
    <!-- Custom CSS -->
    <?php require_once 'includes/enhanced-styles.php'; ?>

    <style>
        :root {
            --purple: #6a0dad;
            --light-purple: #9b59b6;
            --dark-purple: #4a0072;
            --gold: #d4af37;
            --light-gold: #f8f0dd;
            --black: #000000;
            --white: #ffffff;
            --off-white: #f9f9f9;
            --light-gray: #f2f2f2;
            --medium-gray: #e0e0e0;
            --dark-gray: #333333;
            --text-color: #1a1a1a;
            --transition: all 0.4s cubic-bezier(0.165, 0.84, 0.44, 1);
        }

        /* Base Styles */
        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Montserrat', sans-serif;
            font-weight: 300;
            color: var(--text-color);
            background-color: var(--white);
            overflow-x: hidden;
            line-height: 1.8;
            letter-spacing: 0.01em;
        }

        h1,
        h2,
        h3,
        h4,
        h5,
        h6 {
            font-family: 'Cormorant Garamond', serif;
            font-weight: 400;
            letter-spacing: 0.02em;
            line-height: 1.3;
        }
        

        p {
            font-weight: 300;
        }

        a {
            text-decoration: none;
            color: inherit;
            transition: var(--transition);
        }

        img {
            max-width: 100%;
        }

        .text-purple {
            color: var(--purple);
        }

        .bg-light-gray {
            background-color: var(--light-gray);
        }

        /* Cursor */
        .custom-cursor {
            position: fixed;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background-color: var(--purple);
            pointer-events: none;
            z-index: 9999;
            transform: translate(-50%, -50%);
            transition: width 0.3s, height 0.3s, background-color 0.3s;
            mix-blend-mode: difference;
        }

        .custom-cursor.expand {
            width: 40px;
            height: 40px;
            background-color: rgba(106, 13, 173, 0.2);
            border: 1px solid var(--purple);
        }

        /* Navbar */
        .navbar {
            padding: 25px 0;
            transition: var(--transition);
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            background-color: transparent;
            
        }

        .navbar.scrolled {
            padding: 15px 0;
            background-color: rgba(255, 255, 255, 0.95);
            box-shadow: 0 5px 30px rgba(0, 0, 0, 0.05);
        }

        .navbar.scrolled .navbar-brand,
        .navbar.scrolled .nav-link {
            color: var(--text-color);
        }

        .navbar-brand {
            font-family: 'Cormorant Garamond', serif;
            font-weight: 500;
            font-size: 28px;
            
            letter-spacing: 1px;
        }

        .navbar-nav .nav-link {
            font-family: 'Montserrat', sans-serif;
            font-weight: 400;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 2px;
           
            margin: 0 15px;
            padding: 8px 0;
            position: relative;
        }
        
/* cor padrão (páginas internas) */
.navbar-brand,
.navbar-nav .nav-link {
  color: var(--text-color);
}

/* só na home (index.php) */
body[data-is-home="1"] .navbar .navbar-brand,
body[data-is-home="1"] .navbar .nav-link {
  color: #fff !important;
}
/* padrão: herda cor escura */
.navbar i,
.navbar .fa, .navbar .fas, .navbar .far, .navbar .fab,
.navbar .bi,
.navbar svg {
  color: var(--text-color);
  fill: currentColor;
}

/* home ONLY: branco sempre */
body[data-is-home="1"] .navbar i,
body[data-is-home="1"] .navbar .fa,
body[data-is-home="1"] .navbar .fas,
body[data-is-home="1"] .navbar .far,
body[data-is-home="1"] .navbar .fab,
body[data-is-home="1"] .navbar .bi,
body[data-is-home="1"] .navbar svg {
  color: #fff !important;
  fill: #fff !important;
}

/* se .scrolled aparecer na home por qualquer razão, mantém branco */
body[data-is-home="1"] .navbar.scrolled {
  background-color: #000 !important;
}
body[data-is-home="1"] .navbar.scrolled .navbar-brand,
body[data-is-home="1"] .navbar.scrolled .nav-link,
body[data-is-home="1"] .navbar.scrolled i,
body[data-is-home="1"] .navbar.scrolled svg {
  color: #fff !important;
  fill: #fff !important;
}
/* ícone do hambúrguer e borda, só na home */
body[data-is-home="1"] .navbar .navbar-toggler {
  border-color: rgba(255,255,255,.3);
}
body[data-is-home="1"] .navbar .navbar-toggler-icon {
  filter: invert(1) grayscale(1);
}

/* menu aberto no mobile: fundo preto e links brancos só na home */
@media (max-width: 991.98px){
  body[data-is-home="1"] .navbar .navbar-collapse{
    background:#000 !important;
    border-bottom-color: rgba(255,255,255,.12) !important;
  }
  body[data-is-home="1"] .navbar .nav-link{
    color:#fff !important;
  }
}

        .navbar-nav .nav-link::after {
            content: '';
            position: absolute;
            width: 0;
            height: 1px;
            bottom: 5px;
            left: 0;
            background-color: currentColor;
            transition: var(--transition);
        }

        .navbar-nav .nav-link:hover::after {
            width: 100%;
        }

        .cart-count {
            position: absolute;
            top: -5px;
            right: -8px;
            background-color: var(--purple);
            color: var(--white);
            font-size: 10px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        @media (max-width: 991.98px){
  body[data-is-home="1"] .navbar .navbar-collapse{
    background:#000 !important;
    border-bottom-color: rgba(255,255,255,.12) !important;
  }
  body[data-is-home="1"] .navbar .nav-link{
    color:#fff !important;
  }
}

    </style>
    <?php 
    // Permitir a inclusão de estilos adicionais específicos da página
    if (isset($page_specific_styles)) {
        echo $page_specific_styles;
    }
    ?>
    <?php
// constrói a URL absoluta do handler de login do Google
$origin = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http')
        . '://' . $_SERVER['HTTP_HOST'];
// AJUSTE o caminho do arquivo que processa o callback do Google
$googleSigninUri = $origin . $basePath . '/auth/google-signin.php';
?>
<!-- Google Identity Services (carregar UMA vez) -->
<script src="https://accounts.google.com/gsi/client" async defer></script>

<!-- Configuração global do GIS (UMA vez) -->
<div id="g_id_onload"
     data-client_id="<?= htmlspecialchars(GOOGLE_CLIENT_ID) ?>"
     data-context="signin"
     data-ux_mode="redirect"
     data-login_uri="<?= htmlspecialchars($googleSigninUri) ?>"
     data-itp_support="true"
     data-auto_prompt="false"></div>
     <?php
$page = $page ?? basename($_SERVER['PHP_SELF']); // se a página não definiu $page
if ($page !== 'historico.php') {
  echo '<script src="'.$basePath.'/assets/js/modal.js" defer></script>';
}
?>


</head>
<?php
$bodyClasses = trim('page-'.($page ?? '').' '.(!$is_homepage ? 'has-fixed-nav' : ''));
?>
<?php
$showMaintenanceBanner = true; // mude pra false quando quiser remover
?>

<body
  class="<?= $bodyClasses ?>"
  data-is-home="<?= $is_homepage ? '1' : '0' ?>"
  <?= (isset($use_scroll_container) && $use_scroll_container) ? 'data-scroll-container' : '' ?>
>
    <?php if (!empty($showMaintenanceBanner)): ?>
  <div class="maintenance-bar" role="status" aria-live="polite">
    EM MANUTENÇÃO
  </div>
<?php endif; ?>



    <!-- Custom Cursor -->
    <div class="custom-cursor"></div>

    <!-- Navigation -->
   <nav class="navbar navbar-expand-lg fixed-top
    <?= $is_homepage ? 'navbar-dark bg-black' : 'scrolled' ?>">

  <div class="container">

    <!-- LOGO -->
    <a class="navbar-brand" href="<?= $basePath ?>/index.php">
      amor<span class="text-purple">A</span>mora
    </a>
    

    <!-- AÇÕES À DIREITA (MOBILE): HAMBÚRGUER + PERFIL -->
    <div class="d-flex align-items-center ms-auto d-lg-none">
      <!-- Hambúrguer -->
      <button id="mainToggler" class="navbar-toggler" type="button" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
  <span class="toggler-lines" aria-hidden="true">
    <span></span><span></span><span></span>
  </span>
</button>



      <!-- Perfil (mobile) -->
      <?php if (!empty($u)): ?>
      <div class="ms-2 position-relative">
        <button class="btn p-0 <?= $is_homepage ? 'text-white' : 'text-dark' ?>" id="profileToggleSm" aria-expanded="false"
        style="width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;">
  <i class="fas fa-user-circle" style="font-size:22px;line-height:1;"></i>
</button>


        <div class="profile-dropdown" id="profileDropdownSm" aria-hidden="true">
          <div class="px-3 py-2 border-bottom d-flex align-items-center gap-2">
            <img src="<?= htmlspecialchars($u['avatar_url'] ?? '') ?: ($basePath . '/assets/img/avatar-default.svg') ?>"
                 class="rounded-circle" style="width:40px;height:40px;object-fit:cover;" alt="">
            <div>
              <div class="fw-semibold"><?= htmlspecialchars($u['nome']) ?></div>
              <div class="text-muted small"><?= htmlspecialchars($u['email']) ?></div>
              <?php if (!empty($fone)): ?>
                <div class="text-muted small"><i class="fa-solid fa-phone me-1"></i><?= htmlspecialchars($fone) ?></div>
              <?php endif; ?>
            </div>
          </div>
          <a class="dropdown-item" href="<?= $basePath ?>/historico.php">
            <i class="fas fa-clock-rotate-left me-2"></i> Compras
          </a>
          <div class="dropdown-divider my-1"></div>
          <a class="dropdown-item text-secondary" href="<?= $basePath ?>/perfil_user.php">
            <i class="fas fa-circle-exclamation me-2 text-secondary"></i> Dados incorretos?
          </a>
          <div class="dropdown-divider my-1"></div>
          <a class="dropdown-item" href="<?= $basePath ?>/auth/logout.php">
            <i class="fas fa-sign-out-alt me-2"></i> Sair
          </a>
        </div>
      </div>
      <?php else: ?>
   <a class="btn p-0 ms-2 <?= $is_homepage ? 'text-white' : 'text-dark' ?> abrirModalAuth" 
   href="#"
   aria-label="Entrar"
   style="width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;">
  <i class="fas fa-user-circle" style="font-size:22px;"></i>
</a>





      <?php endif; ?>
    </div>
    <!-- /AÇÕES MOBILE -->

    <!-- MENU (collapse) -->
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item"><a class="nav-link" href="<?= $basePath ?>/index.php#home">Início</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= $basePath ?>/catalogo.php">Catálogo</a></li>
        <li class="nav-item"><a class="nav-link" href="<?= $basePath ?>/seja-revendedor.php">Afiliados</a></li>
        <li class="nav-item">
          <?php
try {
  // sessão já foi iniciada no topo; só usa $u
  $cart = cart_get_or_create($pdo, $u['id'] ?? null);
  $countInit = cart_count_items($pdo, (int)$cart['id']);
} catch (Throwable $e) {
  $countInit = 0;
}
?>
<a href="<?= $basePath ?>/carrinho.php"
   class="nav-link position-relative"
   style="display:inline-flex; align-items:center;">
  CARRINHO
  <span id="cart-badge" class="cart-count"><?= (int)$countInit ?></span>
</a>


        </li>

                    <li class="nav-item">
                      <a href="<?= $basePath ?>/area-restrita.php" class="nav-link" aria-label="Área restrita">
                        <i class="fas fa-lock"></i>
                      </a>
                    </li>
            
                    <!-- PERFIL (DESKTOP) -->
                    <?php if (!empty($u)): ?>
                    <li class="nav-item dropdown profile-menu d-none d-lg-block">
                      <button class="nav-link d-flex align-items-center gap-2" id="profileToggle" type="button" aria-expanded="false">
                        <i class="fas fa-user-circle" style="font-size:28px; line-height:1;"></i>
                        <span class="d-none d-lg-inline"><?= htmlspecialchars(explode(' ', $u['nome'])[0]) ?></span>
                        <i class="fas fa-chevron-down small ms-1"></i>
                      </button>
            
                      <div class="profile-dropdown" id="profileDropdown" aria-hidden="true">
                        <div class="px-3 py-2 border-bottom d-flex align-items-center gap-2">
                          <img src="<?= htmlspecialchars($u['avatar_url'] ?? '') ?: ($basePath . '/assets/img/avatar-default.svg') ?>"
                               class="rounded-circle" style="width:40px;height:40px;object-fit:cover;" alt="">
                          <div>
                            <div class="fw-semibold"><?= htmlspecialchars($u['nome']) ?></div>
                            <div class="text-muted small"><?= htmlspecialchars($u['email']) ?></div>
                            <?php if (!empty($fone)): ?>
                              <div class="text-muted small mt-1"><i class="fa-solid fa-phone me-1"></i><?= htmlspecialchars($fone) ?></div>
                            <?php endif; ?>
                          </div>
                        </div>
            
                        <a class="dropdown-item" href="<?= $basePath ?>/historico.php">
                          <i class="fas fa-clock-rotate-left me-2"></i> Compras
                        </a>
                        <div class="dropdown-divider my-1"></div>
                        <a class="dropdown-item text-secondary" href="<?= $basePath ?>/perfil_user.php">
                          <i class="fas fa-circle-exclamation me-2 text-secondary"></i> Dados incorretos?
                        </a>
                        <div class="dropdown-divider my-1"></div>
                        <a class="dropdown-item" href="<?= $basePath ?>/auth/logout.php">
                          <i class="fas fa-sign-out-alt me-2"></i> Sair
                        </a>
                      </div>
                    </li>
                    <?php else: ?>
                    <li class="nav-item d-none d-lg-block">
              <a class="nav-link abrirModalAuth" href="#">
                <i class="fas fa-user-circle me-1"></i> Entrar
              </a>
            </li>
        <?php endif; ?>
      </ul>
    </div>
    <!-- /MENU -->

  </div>
  
</nav>
<?php if (!$isAdminScope && $logged): ?>
<div id="push-softask" style="display:none;position:fixed;inset:auto 12px 12px 12px;z-index:4000;
background:#111;color:#fff;border:1px solid rgba(255,255,255,.15);border-radius:14px;padding:14px;
box-shadow:0 10px 28px rgba(0,0,0,.25);">
  <div style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap">
    <div style="display:flex;gap:10px;align-items:center">
      <i class="fa-regular fa-bell"></i>
      <div>
        <div style="font-weight:600">Quer receber atualizações?</div>
        <div style="opacity:.85;font-size:.92rem">Avisaremos quando seu pedido for aprovado ou tiver retirada agendada.</div>
      </div>
    </div>
    <div style="display:flex;gap:8px">
      <button id="push-not-now" class="btn btn-light btn-sm" style="border-radius:10px">Agora não</button>
      <button id="push-enable"  class="btn btn-primary btn-sm" style="border-radius:10px">Ativar notificações</button>
    </div>
  </div>
</div>
<?php endif; ?>

<?php include_once __DIR__ . '/login-modal.php'; ?>


<style>
  .profile-menu { position: relative; }
  .profile-dropdown {
    position: absolute; right: 0; top: 100%;
    min-width: 260px; background: #fff; border: 1px solid rgba(0,0,0,.08);
    border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,.08);
    display: none; overflow: hidden; z-index: 1050;
  }
  .profile-dropdown.show { display: block; }
  .profile-dropdown .dropdown-item { padding: 10px 14px; display: block; text-decoration: none; color: #333; }
  .profile-dropdown .dropdown-item:hover { background: #f6f6f6; }
   

  :root{ --nav-h: 0px; }             /* sem padding por padrão (home) */
@media (min-width: 992px){ :root{ --nav-h: 0px; } }

body.has-fixed-nav{ padding-top: var(--nav-h); }  /* só quando a classe existir */
body.has-fixed-nav [id]{ scroll-margin-top: calc(var(--nav-h) + 8px); }

/* (opcional) garante que o menu colapsado fique SOBRE o conteúdo no mobile */
@media (max-width: 991.98px){
  .navbar .navbar-collapse{
    position:absolute; top:100%; left:0; right:0;
    background:#fff; z-index:1101; padding:.75rem 1rem; border-bottom:1px solid #eee;
  }
  .navbar .nav-link{ color:#111 !important; }
}

  

/* === Home (index.php) - Header black when menu aberto === */
body[data-is-home="1"] .navbar.nav-open-black{
  background-color:#000 !important;
  box-shadow:none !important;
}
body[data-is-home="1"] .navbar.nav-open-black .navbar-brand,
body[data-is-home="1"] .navbar.nav-open-black .nav-link{
  color:#fff !important;
}
/* hamburguer icon white */
body[data-is-home="1"] .navbar.nav-open-black .navbar-toggler{
  border-color: rgba(255,255,255,.25);
}
body[data-is-home="1"] .navbar.nav-open-black .navbar-toggler-icon{
  filter: invert(1) grayscale(100%);
}
/* collapse menu background black on mobile */
@media (max-width: 991.98px){
  body[data-is-home="1"] .navbar.nav-open-black .navbar-collapse{
    background:#000 !important;
    border-bottom-color: rgba(255,255,255,.1) !important;
  }
  body[data-is-home="1"] .navbar.nav-open-black .nav-link{ color:#fff !important; }
}
/* Botão base */
.navbar .navbar-toggler{
  width: 44px; height: 38px;
  display: inline-flex; align-items: center; justify-content: center;
  border-width: 1px;
  border-radius: .375rem;
  transition: box-shadow .2s ease;
}

/* As três barrinhas */
.navbar .toggler-lines{
  position: relative; width: 22px; height: 16px; display: inline-block;
}
.navbar .toggler-lines > span{
  position: absolute; left: 0; right: 0; height: 2px;
  background: currentColor; border-radius: 2px;
  transform-origin: center; transition: transform .25s ease, opacity .2s ease, top .25s ease, bottom .25s ease;
}
.navbar .toggler-lines > span:nth-child(1){ top: 0; }
.navbar .toggler-lines > span:nth-child(2){ top: 7px; }
.navbar .toggler-lines > span:nth-child(3){ bottom: 0; }

/* Estado ABERTO -> vira X */
.navbar .navbar-toggler.is-open .toggler-lines > span:nth-child(1){
  top: 7px; transform: rotate(45deg);
}
.navbar .navbar-toggler.is-open .toggler-lines > span:nth-child(2){
  opacity: 0;
}
.navbar .navbar-toggler.is-open .toggler-lines > span:nth-child(3){
  bottom: auto; top: 7px; transform: rotate(-45deg);
}

/* Cores: páginas internas → cor padrão; HOME → branco */
.navbar .navbar-toggler{ color: var(--text-color); }
body[data-is-home="1"] .navbar .navbar-toggler{
  color: #fff; border-color: rgba(255,255,255,.35);
}

/* Quando o menu mobile estiver aberto na HOME, mantenha fundo preto e links brancos */
body[data-is-home="1"] .navbar.nav-open-black{
  background:#000 !important; box-shadow:none !important;
}
@media (max-width: 991.98px){
  body[data-is-home="1"] .navbar.nav-open-black .navbar-collapse{
    background:#000 !important; border-bottom-color: rgba(255,255,255,.12) !important;
  }
  body[data-is-home="1"] .navbar.nav-open-black .nav-link{
    color:#fff !important;
  }
}

/* IMPORTANTE: remova filtros antigos no ícone padrão, se ainda tiver em algum lugar */
.navbar .navbar-toggler-icon{ filter:none !important; background:none !important; }
/* Alturas “fixas” por breakpoint (ajuste se necessário) */
:root { --nav-h: 64px; }               /* mobile default */
@media (min-width: 992px){
  :root { --nav-h: 72px; }             /* desktop */
}

/* Reserva o espaço desde o primeiro paint */
body.has-fixed-nav { padding-top: var(--nav-h); }

/* Garante que a navbar tenha pelo menos essa altura */
.navbar { min-height: var(--nav-h); }


</style>



<!-- Bootstrap bundle (se ainda não tiver nesta página) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const navbarToggler = document.getElementById('mainToggler');
  const navbarCollapse = document.getElementById('navbarNav');
  const navbar = document.querySelector('.navbar');
  const isHome = document.body.dataset.isHome === '1';

  if (!navbarToggler || !navbarCollapse) return;

  // Instância única SEM auto-toggle
  const bsCollapse = new bootstrap.Collapse(navbarCollapse, { toggle: false });

  // Toggle manual (um único comando por clique)
navbarToggler.addEventListener('click', function (e) {
  e.preventDefault();
  e.stopPropagation();
  const open = navbarCollapse.classList.contains('show');
  open ? bsCollapse.hide() : bsCollapse.show();
});


  // Sincroniza o estado visual
  navbarCollapse.addEventListener('show.bs.collapse', function () {
    navbarToggler.classList.add('is-open');
    if (isHome) {
      navbar.classList.add('nav-open-black');
      document.body.classList.add('has-fixed-nav');
    }
  });

  navbarCollapse.addEventListener('hide.bs.collapse', function () {
    navbarToggler.classList.remove('is-open');
    if (isHome) {
      navbar.classList.remove('nav-open-black');
      document.body.classList.remove('has-fixed-nav');
    }
  });

  // Fechar ao clicar em link no mobile
  navbarCollapse.addEventListener('click', function (e) {
    if (e.target.classList.contains('nav-link') && window.innerWidth < 992) {
      bsCollapse.hide();
    }
  });
});
</script>


<style>
/* Estilos para a animação do hamburger */
.navbar-toggler {
    border: none;
    background: transparent;
    padding: 8px;
    cursor: pointer;
    transition: all 0.3s ease;
}

.navbar-toggler:focus {
    outline: none;
    box-shadow: 0 0 0 2px rgba(106, 13, 173, 0.25);
}

.toggler-lines {
    display: block;
    position: relative;
    width: 24px;
    height: 18px;
}

.toggler-lines span {
    display: block;
    position: absolute;
    height: 2px;
    width: 100%;
    background: currentColor;
    border-radius: 2px;
    opacity: 1;
    left: 0;
    transform: rotate(0deg);
    transition: all 0.3s ease;
}

.toggler-lines span:nth-child(1) {
    top: 0px;
}

.toggler-lines span:nth-child(2) {
    top: 8px;
}

.toggler-lines span:nth-child(3) {
    top: 16px;
}

/* Estado aberto - transforma em X */
.navbar-toggler.is-open .toggler-lines span:nth-child(1) {
    top: 8px;
    transform: rotate(45deg);
}

.navbar-toggler.is-open .toggler-lines span:nth-child(2) {
    opacity: 0;
}

.navbar-toggler.is-open .toggler-lines span:nth-child(3) {
    top: 8px;
    transform: rotate(-45deg);
}

/* Transição suave para o menu collapse */
.navbar-collapse {
    transition: all 0.3s ease;
}

/* Para a homepage - fundo preto quando menu aberto */
body[data-is-home="1"] .navbar.nav-open-black {
    background-color: #000 !important;
}

/* Garantir que o menu fique sobre o conteúdo no mobile */
@media (max-width: 991.98px) {
    .navbar-collapse {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        z-index: 1001;
    }
    
    .navbar-collapse:not(.show) {
        display: none;
    }
    
    .navbar-collapse.show {
        display: block;
    }
}
:root{
    --maint-h: 52px;
  }

  .maintenance-bar{
    position: fixed;
    top: 0; left: 0; right: 0;
    height: var(--maint-h);
    z-index: 2001;
    background: #000;
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;

    font-family: 'Montserrat', sans-serif;
    font-weight: 600;
    letter-spacing: .22em;
    text-transform: uppercase;
    font-size: 20px;
    line-height: 1;
  }

  @media (max-width: 576px){
    :root{ --maint-h: 46px; }
    .maintenance-bar{ font-size: 16px; letter-spacing: .18em; }
  }

  /* Empurra a navbar pra baixo (ela é fixed) */
  .navbar{ top: var(--maint-h) !important; }

  /* Reserva espaço pra faixa (sempre) */
  body{ padding-top: var(--maint-h); }

  /* Nas páginas com has-fixed-nav, soma navbar + faixa */
  body.has-fixed-nav{ padding-top: calc(var(--maint-h) + var(--nav-h)); }

  body.has-fixed-nav [id]{
    scroll-margin-top: calc(var(--maint-h) + var(--nav-h) + 8px);
  }
  body:not(.has-fixed-nav) [id]{
    scroll-margin-top: calc(var(--maint-h) + 8px);
  }
</style><script>
const CART_COUNT_URL = "<?= $basePath ?>/cart_count.php";
async function refreshCartBadge() {
  try {
    const r = await fetch(CART_COUNT_URL, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });

    if (!r.ok) return;
    const j = await r.json();
    if (!j.ok) return;
    const el = document.getElementById('cart-badge');
    if (el) el.textContent = j.count;
  } catch (e) {
    // silencioso
  }
}

// Atualiza ao carregar a página
document.addEventListener('DOMContentLoaded', refreshCartBadge);

// Convenção: toda ação que muda o carrinho dispara este evento
document.addEventListener('cart:changed', refreshCartBadge);
</script>

<script>
(function () {
  // Função global para abrir o modal de login
  window.openLoginModal = function (next) {
    try {
      const modalEl = document.getElementById('authBackdrop');
      if (!modalEl) {
        // Fallback: redireciona para página de login
window.location.href = '<?= $basePath ?>/login.php?next=' + encodeURIComponent(next || '<?= $basePath ?>/carrinho.php');
        return;
      }

      // Injeta o "next" em quaisquer inputs escondidos do formulário do modal
      const nextInputs = modalEl.querySelectorAll('input[name="next"]');
      nextInputs.forEach(function (input) {
        input.value = next || '<?= $basePath ?>/carrinho.php';

      });

      // Mostra o modal
      modalEl.style.display = 'flex';
      modalEl.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
    } catch (e) {
      console.error('Erro ao abrir modal:', e);
      // Fallback
     window.location.href = '<?= $basePath ?>/login.php?next=' + encodeURIComponent(next || '<?= $basePath ?>/carrinho.php');

    }
  };

  // Fechar modal
  window.closeLoginModal = function () {
    const modalEl = document.getElementById('authBackdrop');
    if (modalEl) {
      modalEl.style.display = 'none';
      modalEl.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
    }
  };

  // Delegação de eventos para elementos com a classe abrirModalAuth
  document.addEventListener('click', function (e) {
    const trigger = e.target.closest('.abrirModalAuth');
    if (!trigger) return;
    
    e.preventDefault();
    e.stopImmediatePropagation();
    
    const next = trigger.getAttribute('data-next') || '<?= $basePath ?>/carrinho.php';

    window.openLoginModal(next);
  });

  // Event listeners para fechar o modal
  document.addEventListener('DOMContentLoaded', function() {
    const fecharBtn = document.getElementById('fecharAuth');
    const depoisBtn = document.getElementById('depoisAuth');
    const backdrop = document.getElementById('authBackdrop');

    if (fecharBtn) {
      fecharBtn.addEventListener('click', window.closeLoginModal);
    }

    if (depoisBtn) {
      depoisBtn.addEventListener('click', window.closeLoginModal);
    }

    if (backdrop) {
      backdrop.addEventListener('click', function(e) {
        if (e.target === backdrop) {
          window.closeLoginModal();
        }
      });
    }

    // Fechar com ESC
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') {
        window.closeLoginModal();
      }
    });
  });

})();
</script>

<script>
(function(){
  const tDesk = document.getElementById('profileToggle');     // desktop
  const dDesk = document.getElementById('profileDropdown');   // desktop
  const tMob  = document.getElementById('profileToggleSm');   // mobile
  const dMob  = document.getElementById('profileDropdownSm'); // mobile

  // Abre/fecha dropdown de forma independente
  function toggle(dropBtn, dropMenu){
    if (!dropBtn || !dropMenu) return;
    // evita que o clique “borbulhe” e feche logo em seguida
    dropBtn.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const isOpen = dropMenu.classList.toggle('show');
      dropBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

      // fecha o outro dropdown, se estiver aberto
      if (dropMenu === dDesk && dMob) { dMob.classList.remove('show'); }
      if (dropMenu === dMob  && dDesk){ dDesk.classList.remove('show'); }
    });
  }

  toggle(tDesk, dDesk);
  toggle(tMob,  dMob);

  // Clique fora: fecha ambos
  document.addEventListener('click', (e) => {
    const inside = (el) => el && el.contains(e.target);
    if (dDesk && !inside(dDesk) && !inside(tDesk)) { dDesk.classList.remove('show'); tDesk?.setAttribute('aria-expanded','false'); }
    if (dMob  && !inside(dMob ) && !inside(tMob )) { dMob .classList.remove('show'); tMob ?.setAttribute('aria-expanded','false'); }
  });

  // Acessibilidade: ESC fecha
  document.addEventListener('keydown', (e)=>{
    if (e.key === 'Escape'){
      dDesk?.classList.remove('show'); tDesk?.setAttribute('aria-expanded','false');
      dMob ?.classList.remove('show'); tMob ?.setAttribute('aria-expanded','false');
    }
  });
})();
</script>

<script>
(function(){
  const nav   = document.querySelector('.navbar');
  const isHome= document.body.dataset.isHome === '1';
  const col   = document.getElementById('navbarNav');

  function setPad(){
    if (!nav) return;
    if (document.body.classList.contains('has-fixed-nav')) {
      const h = nav.offsetHeight || 0;
      document.documentElement.style.setProperty('--nav-h', h + 'px');
    } else {
      document.documentElement.style.setProperty('--nav-h', '0px');
    }
  }

  window.addEventListener('load', setPad);
  window.addEventListener('resize', setPad);

  if (col){
    col.addEventListener('shown.bs.collapse', () => {
      if (isHome) document.body.classList.add('has-fixed-nav'); // aplica padding só enquanto o menu abre
      setPad();
    });
    col.addEventListener('hidden.bs.collapse', () => {
      if (isHome) document.body.classList.remove('has-fixed-nav'); // remove quando fechar
      setPad();
    });
  }
})();
</script>
<?php if (!$isAdminScope && $logged): ?>
<script>
(function(){
  const ASK_PUSH      = <?php echo $askPush ? 'true' : 'false'; ?>;
  const VAPID_PUBLIC  = 'BNHupN3ZWkX1pRbWmmFbHmKeJr_exfkirkUIJUi6Iq8XAVihBahsCwARFLDBt6xo5tlWUkvYDqrlhbobq_wHa6s';
  const supported     = 'Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window;
  const alreadyDone   = localStorage.getItem('pushDone') === '1';

  if (!supported) return;

  // Se já está concedido, só garante inscrição e não mostra banner
  if (Notification.permission === 'granted') { ensureSubscribed().catch(console.error); return; }

  // Mostra banner só quando:
  // - houve login/registro agora (ASK_PUSH)
  // - ainda não perguntamos nesta máquina (alreadyDone = false)
  // - a permissão ainda é "default"
  document.addEventListener('DOMContentLoaded', () => {
    if (!ASK_PUSH || alreadyDone || Notification.permission !== 'default') return;
    const bar   = document.getElementById('push-softask');
    const okBtn = document.getElementById('push-enable');
    const noBtn = document.getElementById('push-not-now');
    if (!bar || !okBtn || !noBtn) return;

    bar.style.display = 'block';

    noBtn.onclick = () => { bar.style.display = 'none'; localStorage.setItem('pushDone','1'); };

    okBtn.onclick = async () => {
      try {
        const perm = await Notification.requestPermission(); // gesto do usuário
        if (perm !== 'granted') { bar.style.display = 'none'; localStorage.setItem('pushDone','1'); return; }
        await ensureSubscribed();
        localStorage.setItem('pushDone','1');
      } catch (e) { console.error('push subscribe error', e); }
      bar.style.display = 'none';
    };
  });

  async function ensureSubscribed(){
    // /sw.js precisa existir NA RAIZ do site público
    const reg = await navigator.serviceWorker.register('/sw.js');
    let sub = await reg.pushManager.getSubscription();
    if (!sub) {
      sub = await reg.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(VAPID_PUBLIC)
      });
    }
    // salva no servidor (precisa do /save-user-subscription.php)
    const r = await fetch('/save-user-subscription.php', {
      method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(sub)
    });
    if (!r.ok) throw new Error('Falha ao salvar inscrição: ' + (await r.text()).slice(0,120));
  }

  function urlBase64ToUint8Array(base64){
    const padding = '='.repeat((4 - base64.length % 4) % 4);
    const base64Clean = (base64 + padding).replace(/-/g,'+').replace(/_/g,'/');
    const raw = atob(base64Clean); const out = new Uint8Array(raw.length);
    for (let i=0;i<raw.length;i++) out[i] = raw.charCodeAt(i);
    return out;
  }
})();
</script>
<?php endif; ?>
<script>
/* ===== Manager: garante só UM aberto por vez ===== */
(function () {
  const LAYERS = {
    menu: {
      isOpen: () => document.getElementById('navbarNav')?.classList.contains('show'),
      close:  () => {
        const el = document.getElementById('navbarNav');
        if (!el) return;
        const inst = bootstrap.Collapse.getOrCreateInstance(el, { toggle:false });
        inst.hide();
      }
    },
    profileDesktop: {
      isOpen: () => document.getElementById('profileDropdown')?.classList.contains('show'),
      close:  () => {
        const dd = document.getElementById('profileDropdown');
        const bt = document.getElementById('profileToggle');
        if (dd) dd.classList.remove('show');
        if (bt) bt.setAttribute('aria-expanded','false');
      }
    },
    profileMobile: {
      isOpen: () => document.getElementById('profileDropdownSm')?.classList.contains('show'),
      close:  () => {
        const dd = document.getElementById('profileDropdownSm');
        const bt = document.getElementById('profileToggleSm');
        if (dd) dd.classList.remove('show');
        if (bt) bt.setAttribute('aria-expanded','false');
      }
    },
    authModal: {
      isOpen: () => {
        const el = document.getElementById('authBackdrop');
        return el && getComputedStyle(el).display !== 'none';
      },
      close:  () => { try { window.closeLoginModal && window.closeLoginModal(); } catch {} }
    }
  };

  function closeAll(exceptKey) {
    for (const [k, v] of Object.entries(LAYERS)) {
      if (k === exceptKey) continue;
      if (v.isOpen()) v.close();
    }
  }

  /* 1) MENU MOBILE: ao abrir, fecha os outros */
  const col = document.getElementById('navbarNav');
  if (col) {
    col.addEventListener('show.bs.collapse', () => closeAll('menu'));
  }

  /* 2) DROPDOWN PERFIL (DESKTOP): ao abrir, fecha os outros */
  const pBtn  = document.getElementById('profileToggle');
  const pDrop = document.getElementById('profileDropdown');
  if (pBtn && pDrop) {
    pBtn.addEventListener('click', (e) => {
      // Vai abrir?
      const willOpen = !pDrop.classList.contains('show');
      if (willOpen) closeAll('profileDesktop');
      // (o seu código que já alterna "show" continua funcionando)
    }, { capture: true }); // executa antes do seu handler
  }

  /* 3) DROPDOWN PERFIL (MOBILE): ao abrir, fecha os outros */
  const pmBtn  = document.getElementById('profileToggleSm');
  const pmDrop = document.getElementById('profileDropdownSm');
  if (pmBtn && pmDrop) {
    pmBtn.addEventListener('click', (e) => {
      const willOpen = !pmDrop.classList.contains('show');
      if (willOpen) closeAll('profileMobile');
    }, { capture: true });
  }

  /* 4) MODAL DE LOGIN: ao abrir, fecha os outros */
  const _openLogin = window.openLoginModal;
  window.openLoginModal = function(next) {
    closeAll('authModal');
    return _openLogin ? _openLogin(next) : undefined;
  };

  /* 5) Clique fora / ESC: fecha tudo */
  document.addEventListener('click',   () => closeAll());
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeAll(); });
})();
</script>




 <?php 


// ===== topo do header.php =====

// Permite que páginas forcem a seção ativa antes do include (ex.: $navActive='produtos')
if (!isset($navActive)) {
  $script = basename(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH));

  // Mapeia nomes de arquivos -> seção única
  $navActive = match ($script) {
    // Produtos
    'produtos.php', 'produto-form.php', 'produto-excluir.php', 'produto-salvar.php' => 'produtos',

    // Estoque
    'estoque.php', 'estoque-mov.php' => 'estoque',

    // Pedidos
    'pedidos.php', 'pedido-form.php', 'pedido-detalhes.php' => 'pedidos',

    // Revendedores (Cupons)
    'cupons.php', 'cupom-form.php', 'cupom-vendas.php', 'cupom-dashboard.php' => 'revendedores',

    // Vendas Revendedores (Dashboard)
    'revendedores-dashboard.php' => 'vendas-revendedores',

    // Dashboard
    'dashboard.php', 'index.php' => 'dashboard',

    default => '', // nenhuma ativa
};
}



// Iniciar sessão se ainda não estiver iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Verificar autenticação
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../../config/database.php';

// Verificar se o usuário está logado
verificarAutenticacao();

// Obter informações do usuário logado
$usuario_id = $_SESSION['admin_usuario_id'];
$stmt = $pdo->prepare("SELECT * FROM administradores WHERE id = :id");
$stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
$stmt->execute();
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

// Obter contadores para notificações
$stmt = $pdo->prepare("SELECT COUNT(*) FROM pedidos WHERE status = 'pendente'");
$stmt->execute();
$pedidos_pendentes = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM vendas_cupom WHERE status = 'pendente'");
$stmt->execute();
$vendas_pendentes = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM saques WHERE status = 'pendente'");
$stmt->execute();
$saques_pendentes = $stmt->fetchColumn();

// Verificar produtos com estoque baixo
$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM produto_modificacoes 
    WHERE quantidade_estoque <= 5 AND quantidade_estoque > 0
");
$stmt->execute();
$estoque_baixo = $stmt->fetchColumn();

// Obter página atual
$pagina_atual = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel Administrativo - AmoraAmora</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #7952b3;
            --primary-light: #9a74d2;
            --primary-dark: #5a3d82;
            --secondary-color: #f8f9fa;
            --text-color: #212529;
            --text-muted: #6c757d;
            --border-color: #dee2e6;
            --success-color: #28a745;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --info-color: #17a2b8;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #f5f5f9;
            color: var(--text-color);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        /* Sidebar */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100%;
            width: 250px;
            background-color: #fff;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            z-index: 1000;
            transition: all 0.3s ease;
            overflow-y: auto;
        }
        
        .sidebar-collapsed {
            width: 70px;
        }
        
        .sidebar-header {
            padding: 1.5rem 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid var(--border-color);
        }
        
        .sidebar-logo {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary-color);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .sidebar-toggle {
            background: none;
            border: none;
            color: var(--text-muted);
            cursor: pointer;
            font-size: 1.25rem;
            padding: 0;
            transition: color 0.2s ease;
        }
        
        .sidebar-toggle:hover {
            color: var(--primary-color);
        }
        
        .sidebar-menu {
            padding: 1rem 0;
            list-style: none;
            margin: 0;
        }
        
        .sidebar-menu-item {
            margin-bottom: 0.25rem;
        }
        
        .sidebar-menu-link {
            display: flex;
            align-items: center;
            padding: 0.75rem 1rem;
            color: var(--text-color);
            text-decoration: none;
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
            gap: 0.75rem;
            position: relative;
        }
        
        .sidebar-menu-link:hover {
            background-color: rgba(121, 82, 179, 0.05);
            color: var(--primary-color);
        }
        
        .sidebar-menu-link.active {
            background-color: rgba(121, 82, 179, 0.1);
            color: var(--primary-color);
            border-left-color: var(--primary-color);
            font-weight: 500;
        }
        
        .sidebar-menu-icon {
            font-size: 1.25rem;
            width: 1.5rem;
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .sidebar-menu-text {
            transition: opacity 0.3s ease;
            white-space: nowrap;
            overflow: hidden;
        }
        
        .sidebar-collapsed .sidebar-menu-text {
            opacity: 0;
            width: 0;
        }
        
        .sidebar-collapsed .sidebar-logo-text {
            display: none;
        }
        
        .sidebar-badge {
            position: absolute;
            right: 1rem;
            background-color: var(--danger-color);
            color: white;
            font-size: 0.7rem;
            font-weight: 600;
            padding: 0.15rem 0.4rem;
            border-radius: 0.5rem;
            transition: all 0.3s ease;
        }
        
        .sidebar-collapsed .sidebar-badge {
            right: 0.5rem;
            top: 0.5rem;
        }
        
        .sidebar-divider {
            height: 1px;
            background-color: var(--border-color);
            margin: 1rem 1rem;
        }
        
        /* Main Content */
        .main-content {
            margin-left: 250px;
            padding: 1rem;
            flex: 1;
            transition: all 0.3s ease;
        }
        
        .main-content-expanded {
            margin-left: 70px;
        }
        
        /* Top Navbar */
        .top-navbar {
            background-color: #fff;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            padding: 0.75rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 2rem;
            border-radius: 0.5rem;
        }
        
        .navbar-breadcrumb {
            display: flex;
            align-items: center;
        }
        
        .navbar-breadcrumb h1 {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0;
        }
        
        .navbar-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .navbar-action-btn {
            background: none;
            border: none;
            color: var(--text-muted);
            font-size: 1.25rem;
            cursor: pointer;
            transition: color 0.2s ease;
            position: relative;
        }
        
        .navbar-action-btn:hover {
            color: var(--primary-color);
        }
        
        .navbar-badge {
            position: absolute;
            top: -5px;
            right: -5px;
            background-color: var(--danger-color);
            color: white;
            font-size: 0.7rem;
            font-weight: 600;
            padding: 0.15rem 0.4rem;
            border-radius: 0.5rem;
        }
        
        .navbar-user {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            cursor: pointer;
        }
        
        .navbar-user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary-light);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 1.25rem;
        }
        
        .navbar-user-info {
            display: flex;
            flex-direction: column;
        }
        
        .navbar-user-name {
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        .navbar-user-role {
            font-size: 0.8rem;
            color: var(--text-muted);
        }
        
        /* Page Header */
        .page-header {
            margin-bottom: 1.5rem;
        }
        
        .page-header h1 {
            font-size: 1.75rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        
        .breadcrumb {
            margin-bottom: 0;
        }
        
        /* Cards */
        .card {
            border: none;
            border-radius: 0.5rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            margin-bottom: 1.5rem;
        }
        
        .card-header {
            background-color: #fff;
            border-bottom: 1px solid var(--border-color);
            padding: 1rem 1.25rem;
            font-weight: 600;
        }
        
        /* Buttons */
        .btn-purple {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
            color: white;
        }
        
        .btn-purple:hover {
            background-color: var(--primary-dark);
            border-color: var(--primary-dark);
            color: white;
        }
        
        .btn-outline-purple {
            border-color: var(--primary-color);
            color: var(--primary-color);
        }
        
        .btn-outline-purple:hover {
            background-color: var(--primary-color);
            color: white;
        }
        
        /* Utilities */
        .bg-light-purple {
            background-color: rgba(121, 82, 179, 0.1);
        }
        
        .text-purple {
            color: var(--primary-color);
        }
        
        /* Responsive */
        @media (max-width: 991.98px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.show {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
            
            .main-content-expanded {
                margin-left: 0;
            }
            
            .mobile-sidebar-toggle {
                display: block;
            }
        }
        /* Adicione isso na seção Responsive do seu CSS */
.mobile-sidebar-toggle {
    display: none;
}

@media (max-width: 991.98px) {
    .mobile-sidebar-toggle {
        display: block;
    }
    
    .sidebar {
        transform: translateX(-100%);
        width: 280px;
    }
    
    .sidebar.show {
        transform: translateX(0);
    }
    
    .main-content {
        margin-left: 0;
        width: 100%;
    }
    
    .main-content-expanded {
        margin-left: 0;
    }
}
/* Garante que o botão da navbar fique clicável acima de qualquer conteúdo */
/* z-index padrão para sticky/top no Bootstrap é ~1020 */
.top-navbar{
  position: sticky;
  top: 0;
  z-index: 1020;   /* ↓ em vez de 1100 */
}


/* Sidebar mantém 1000, navbar 1100; o backdrop fica entre ambos */
.sidebar{
  z-index: 1040 !important;   /* ↓ em vez de 1065 */
}

/* Backdrop da sidebar no mobile */
.sidebar-backdrop{
  position: fixed; inset: 0; 
  background: rgba(0,0,0,.35);
  opacity: 0; pointer-events: none;
  transition: opacity .2s ease;
  z-index: 1050; /* entre navbar (1100) e sidebar (1000) para captar o clique fora */
}
.sidebar-backdrop.show{
  opacity: 1; pointer-events: auto;
}

/* Evita qualquer elemento “invasor” capturar clique na área do topo */
.top-navbar, .navbar-breadcrumb, .mobile-sidebar-toggle{
  pointer-events: auto;
}
/* Backdrop nunca aparece no desktop */
@media (min-width: 992px){
  .sidebar-backdrop{
    display: none !important;
    opacity: 0 !important;
    pointer-events: none !important;
  }
  /* Backdrops do Bootstrap não interceptam cliques no desktop */
  .modal-backdrop,
  .offcanvas-backdrop{
    pointer-events: none !important;
  }
}
/* Garante que o botão da SIDEBAR esteja acima de tudo */
.sidebar-header,
.sidebar-toggle,
.sidebar-header .fa-bars{
  position: relative;
  z-index: 2001;           /* acima de navbar(1100), backdrop(1050) e do conteúdo */
  pointer-events: auto !important;
}

/* Conteúdo não “passa por cima” da barra lateral */
.main-content{
  position: relative;
  z-index: 0;
}

/* Backdrops do Bootstrap não bloqueiam clique no desktop */
@media (min-width: 992px){
  .modal-backdrop,
  .offcanvas-backdrop{
    pointer-events: none !important;
  }
}


/* Eleva a sidebar acima de qualquer backdrop do Bootstrap (1050) */
.sidebar{ 
  z-index: 1065 !important; /* > 1050 (modal-backdrop) e > 1045 (offcanvas) */
}

/* Garante que o botão da sidebar fique top da pilha */
.sidebar-header,
.sidebar-toggle,
.sidebar-header .fa-bars{
  position: relative;
  z-index: 2001 !important;
  pointer-events: auto !important;
}

/* Se algum backdrop do Bootstrap “sobrar”, não bloqueia clique no desktop */
@media (min-width: 992px){
  .modal-backdrop,
  .offcanvas-backdrop{
    pointer-events: none !important;
  }
}
/* === STACK ABSOLUTO (DESKTOP) === */
@media (min-width: 992px){
  /* Sidebar e botão por cima de QUALQUER overlay */
  .sidebar{ z-index: 2147482000 !important; }        /* maior que qualquer backdrop/modal */
  .sidebar-header,
  .sidebar-toggle,
  .sidebar-header .fa-bars{ 
    position: relative; 
    z-index: 2147483000 !important; 
    pointer-events: auto !important;
  }

  /* Qualquer backdrop não intercepta clique no desktop */
  .sidebar-backdrop,
  .modal-backdrop,
  .offcanvas-backdrop{
    pointer-events: none !important;
    opacity: 0 !important;
  }

  /* Garante que nada do conteúdo cubra a área da esquerda */
  .main-content, .top-navbar, .container-fluid, body > *{
    z-index: auto;                /* evita empilhar acima da sidebar */
  }
}
/* === PRIORIDADE NO MOBILE (<=991.98px) === */
@media (max-width: 991.98px){
  /* Sidebar acima do backdrop */
  .sidebar{ 
    z-index: 1060 !important;   /* maior que 1050 do backdrop */
  }
  .sidebar-backdrop{
    z-index: 1050 !important;   /* cobre o conteúdo, mas fica abaixo da sidebar */
    display: block;             /* garante que apareça quando .show */
  }
  /* Botão de abrir no topo continua clicável */
  .mobile-sidebar-toggle{
    position: relative;
    z-index: 1100;              /* acima do backdrop */
    pointer-events: auto;
  }
}
/* ===== FIXES ESPECÍFICOS PARA MOBILE ===== */
@media (max-width: 991.98px){
  /* Sidebar acima do backdrop; largura cheia no mobile mesmo se estiver "collapsed" */
  .sidebar{ z-index: 1060 !important; width: 280px; transform: translateX(-100%); }
  .sidebar.show{ transform: translateX(0); }

  /* Se o desktop deixou .sidebar-collapsed, no mobile ignoramos */
  .sidebar.sidebar-collapsed{ width: 280px !important; }

  /* Backdrop cobre o conteúdo, mas fica abaixo da sidebar */
  .sidebar-backdrop{
    z-index: 1050 !important;
    display: block; /* aparece quando ganha .show */
  }

  /* Botão hambúrguer no topo sempre clicável */
  .mobile-sidebar-toggle{
    position: relative; z-index: 1100; pointer-events: auto;
  }
}

/* Travar scroll quando a sidebar móvel estiver aberta */
html.no-scroll, body.no-scroll { overflow: hidden !important; height: 100% !important; }


    </style>
</head>
<body>
  <!-- Sidebar -->
<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <a href="dashboard.php" class="sidebar-logo">
            <i class="fas fa-gem text-purple"></i>
            <span class="sidebar-logo-text">amorAmora</span>
        </a>
        <button class="sidebar-toggle" id="sidebarToggle" type="button">
              <i class="fas fa-bars"></i>
        </button>

    </div>
    
    <!-- CORREÇÃO: Adicionar ul e corrigir a estrutura -->
   <ul class="sidebar-menu">
    <li class="sidebar-menu-item">
        <a href="dashboard.php"
           class="sidebar-menu-link <?= $navActive === 'dashboard' ? 'active' : '' ?>"
           <?= $navActive === 'dashboard' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-menu-icon"><i class="fas fa-tachometer-alt"></i></span>
            <span class="sidebar-menu-text">Dashboard</span>
        </a>
    </li>

    <li class="sidebar-menu-item">
        <a href="pedidos.php"
           class="sidebar-menu-link <?= $navActive === 'pedidos' ? 'active' : '' ?>"
           <?= $navActive === 'pedidos' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-menu-icon"><i class="fas fa-shopping-cart"></i></span>
            <span class="sidebar-menu-text">Pedidos</span>
            <?php if ($pedidos_pendentes > 0): ?>
                <span class="sidebar-badge"><?= $pedidos_pendentes ?></span>
            <?php endif; ?>
        </a>
    </li>

    <li class="sidebar-menu-item">
        <a href="produtos.php"
           class="sidebar-menu-link <?= $navActive === 'produtos' ? 'active' : '' ?>"
           <?= $navActive === 'produtos' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-menu-icon"><i class="fas fa-box"></i></span>
            <span class="sidebar-menu-text">Produtos</span>
        </a>
    </li>

    <li class="sidebar-menu-item">
        <a href="estoque.php"
           class="sidebar-menu-link <?= $navActive === 'estoque' ? 'active' : '' ?>"
           <?= $navActive === 'estoque' ? 'aria-current="page"' : '' ?>>
            <span class="sidebar-menu-icon"><i class="fas fa-warehouse"></i></span>
            <span class="sidebar-menu-text">Estoque</span>
        </a>
    </li>

   <li class="sidebar-menu-item">
    <a href="cupons.php" 
       class="sidebar-menu-link <?= $navActive === 'revendedores' ? 'active' : '' ?>"
       <?= $navActive === 'revendedores' ? 'aria-current="page"' : '' ?>>
        <span class="sidebar-menu-icon"><i class="fas fa-ticket-alt"></i></span>
        <span class="sidebar-menu-text">Revendedores</span>
    </a>
</li>

<li class="sidebar-menu-item">
    <a href="revendedores-dashboard.php" 
       class="sidebar-menu-link <?= $navActive === 'vendas-revendedores' ? 'active' : '' ?>"
       <?= $navActive === 'vendas-revendedores' ? 'aria-current="page"' : '' ?>>
        <span class="sidebar-menu-icon"><i class="fas fa-chart-line"></i></span>
        <span class="sidebar-menu-text">Vendas Revendedores</span>
    </a>
</li>
</ul> <!-- Fechamento da ul -->

<div class="sidebar-divider"></div> <!-- Divider fora da ul -->

<ul class="sidebar-menu"> <!-- Nova ul para os itens abaixo do divider -->
    <li class="sidebar-menu-item">
        <a href="logout.php" class="sidebar-menu-link">
            <span class="sidebar-menu-icon"><i class="fas fa-sign-out-alt"></i></span>
            <span class="sidebar-menu-text">Sair</span>
        </a>
    </li>
</ul>
</div>
    <!-- Main Content -->
    <div class="main-content" id="mainContent">
        <!-- Top Navbar -->
        <div class="top-navbar">
            <div class="navbar-breadcrumb">
               <button class="navbar-action-btn mobile-sidebar-toggle d-md-none me-3" 
        id="mobileSidebarToggle" type="button" aria-expanded="false" aria-controls="sidebar">
  <i class="fas fa-bars"></i>
</button>
                <h1>Painel Administrativo</h1>
            </div>
            
            <div class="navbar-actions">

                
                <div class="navbar-user dropdown">
                    <div class="navbar-user-avatar" data-bs-toggle="dropdown" aria-expanded="false">
                        <?php echo substr($usuario['nome'], 0, 1); ?>
                    </div>
                    <div class="dropdown-menu dropdown-menu-end">
                        <div class="px-4 py-3">
                            <span class="d-block fw-bold"><?php echo $usuario['nome']; ?></span>
                            <span class="d-block text-muted small"><?php echo $usuario['email']; ?></span>
                        </div>
                        <div class="dropdown-divider"></div>
                        
                        <a class="dropdown-item" href="logout.php">
                            <i class="fas fa-sign-out-alt me-2"></i> Sair
                        </a>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Page Content -->
        <div class="container-fluid">
        <!-- Seu conteúdo da página aqui -->
        
        <!-- Bootstrap JS -->
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
        
        <!-- Custom JavaScript para o menu hamburguer -->
        <script>

       
document.addEventListener('DOMContentLoaded', function() {
  if (window.__sidebarInit__) return;
  window.__sidebarInit__ = true;

  const sidebar = document.getElementById('sidebar');
  const sidebarToggle = document.getElementById('sidebarToggle');
  const mobileSidebarToggle = document.getElementById('mobileSidebarToggle');
  const mainContent = document.getElementById('mainContent');

  // cria/garante backdrop mobile da sidebar
  let backdrop = document.querySelector('.sidebar-backdrop');
  if (!backdrop) {
    backdrop = document.createElement('div');
    backdrop.className = 'sidebar-backdrop';
    document.body.appendChild(backdrop);
  }

  // (NOVO) Se não há modal/offcanvas aberto, elimine backdrops do Bootstrap sobressalentes
  const hasOpenModal = !!document.querySelector('.modal.show, .offcanvas.show');
  if (!hasOpenModal) {
    document.querySelectorAll('.modal-backdrop, .offcanvas-backdrop').forEach(el => el.remove());
  }

  // Higieniza estado no desktop
  if (window.innerWidth >= 992) {
    backdrop.classList.remove('show');
    document.body.style.overflow = '';
  }

  // helpers (mesmos que você já tinha)
  // === MOBILE: abrir/fechar off-canvas com suporte a touch ===
const openMobile = (e) => {
  if (window.innerWidth >= 992) return;
  e?.preventDefault?.(); e?.stopPropagation?.();

  // Se veio "colapsada" do desktop, desfaz para o mobile
  sidebar.classList.remove('sidebar-collapsed');

  sidebar.classList.add('show');
  backdrop.classList.add('show');
  mobileSidebarToggle?.setAttribute('aria-expanded', 'true');

  // trava scroll (usa classe para funcionar em iOS também)
  document.documentElement.classList.add('no-scroll');
  document.body.classList.add('no-scroll');
};

const closeMobile = (e) => {
  e?.preventDefault?.(); e?.stopPropagation?.();

  sidebar.classList.remove('show');
  backdrop.classList.remove('show');
  mobileSidebarToggle?.setAttribute('aria-expanded', 'false');

  document.documentElement.classList.remove('no-scroll');
  document.body.classList.remove('no-scroll');
};

const toggleMobile = (e) => {
  if (window.innerWidth >= 992) return;
  (sidebar.classList.contains('show') ? closeMobile : openMobile)(e);
};

// Botão hambúrguer do mobile: click + touchstart
if (mobileSidebarToggle) {
  ['click','touchstart'].forEach(evt => {
    mobileSidebarToggle.addEventListener(evt, toggleMobile, { passive: false });
  });
}

// Backdrop fecha (click + touchstart)
['click','touchstart'].forEach(evt => {
  backdrop.addEventListener(evt, closeMobile, { passive: false });
});

// ESC fecha a sidebar no mobile
document.addEventListener('keydown', (ev) => {
  if (window.innerWidth < 992 && ev.key === 'Escape' && sidebar.classList.contains('show')) {
    closeMobile(ev);
  }
});

// Ao mudar para desktop, limpa estado
window.addEventListener('resize', () => {
  if (window.innerWidth >= 992) {
    closeMobile();
    // mantém seu comportamento atual de desktop conforme seu código existente
  }
});

  // Desktop: colapsar/expandir
  // Desktop: colapsar/expandir (captura antes de qualquer overlay)
// Botão dentro da própria SIDEBAR
if (sidebarToggle) {
  const handleSidebarButton = (e) => {
    e.preventDefault();
    e.stopPropagation();

    if (window.innerWidth < 992) {
      // MOBILE: abre/fecha off-canvas
      toggleMobile(e);          // se estiver aberta, fecha; se não, abre
    } else {
      // DESKTOP: colapsar/expandir largura
      sidebar.classList.toggle('sidebar-collapsed');
      mainContent?.classList.toggle('main-content-expanded');
    }
  };

  // um único listener é suficiente (não duplique!)
  sidebarToggle.addEventListener('click', handleSidebarButton, { capture: true });
}



  // Mobile: abrir/fechar off-canvas
  if (mobileSidebarToggle) {
    mobileSidebarToggle.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      toggleMobile();
    });
  }

  // Clique fora (backdrop) fecha no mobile
  backdrop.addEventListener('click', closeMobile);

  // Links da sidebar fecham no mobile
  document.querySelectorAll('.sidebar-menu-link').forEach(link => {
    link.addEventListener('click', function() {
      if (window.innerWidth < 992) closeMobile();
    });
  });

  // Resize: limpa estado
  window.addEventListener('resize', () => {
    if (window.innerWidth >= 992) {
      closeMobile();
      if (!sidebar.classList.contains('sidebar-collapsed')) {
        mainContent?.classList.remove('main-content-expanded');
      }
    }
  });
});
</script>

    </body>
</html>
<?php
require_once '../config/database.php';
require_once 'includes/auth.php';

// Verificar autenticação
verificarAutenticacao();

// Obter dados do revendedor
$stmt = $pdo->prepare("SELECT * FROM cupons WHERE id = :id");
$stmt->bindParam(':id', $_SESSION['revendedor_id'], PDO::PARAM_INT);
$stmt->execute();
$revendedor = $stmt->fetch(PDO::FETCH_ASSOC);
$nome = $revendedor['nome_do_dono'];
$first = mb_substr($nome, 0, 1, 'UTF-8');
$last  = mb_substr($nome, mb_strlen($nome, 'UTF-8') - 1, 1, 'UTF-8');
$avatarLetters = mb_strtoupper($first . $last, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>amorAmora - Área do Revendedor</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Montserrat:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --purple: #6a0dad;
            --light-purple: #9b59b6;
            --dark-purple: #4a0072;
            --gold: #d4af37;
            --black: #000000;
            --white: #ffffff;
        }

        body {
            font-family: 'Montserrat', sans-serif;
            background-color: #f8f9fa;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Sidebar */
        .sidebar {
            background-color: var(--dark-purple);
            color: var(--white);
            width: 250px;
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s ease;
            z-index: 1000;
        }

        .sidebar-header {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .sidebar-header h3 {
            font-family: 'Playfair Display', serif;
            margin-bottom: 0;
            font-size: 24px;
        }

        .sidebar-header span {
            color: var(--gold);
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .sidebar-menu ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar-menu li {
            margin-bottom: 5px;
        }

        .sidebar-menu a {
            display: block;
            padding: 12px 20px;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }

        .sidebar-menu a:hover,
        .sidebar-menu a.active {
            background-color: rgba(255, 255, 255, 0.1);
            color: var(--white);
            border-left-color: var(--gold);
        }

        .sidebar-menu i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }

        /* Content */
        .content-wrapper {
            margin-left: 250px;
            flex: 1;
            padding: 20px;
            transition: all 0.3s ease;
        }

        /* Navbar */
        .top-navbar {
            background-color: var(--white);
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
            padding: 15px 20px;
            margin-bottom: 20px;
            border-radius: 5px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .menu-toggle {
            display: none;
            background: none;
            border: none;
            color: var(--dark-purple);
            font-size: 20px;
            cursor: pointer;
        }

        .user-dropdown .dropdown-toggle {
            background: none;
            border: none;
            color: var(--dark-purple);
            display: flex;
            align-items: center;
        }

        .user-dropdown .dropdown-toggle::after {
            display: none;
        }

        .user-dropdown .dropdown-toggle img {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            margin-right: 10px;
        }

        .user-dropdown .dropdown-menu {
            min-width: 200px;
            padding: 10px;
        }

        .user-dropdown .dropdown-item {
            padding: 8px 15px;
            border-radius: 5px;
            transition: all 0.2s ease;
        }

        .user-dropdown .dropdown-item:hover {
            background-color: rgba(106, 13, 173, 0.1);
        }

        .user-dropdown .dropdown-item i {
            margin-right: 10px;
            width: 20px;
            text-align: center;
        }

        /* Page Header */
        .page-header {
            margin-bottom: 20px;
        }

        .page-header h1 {
            font-family: 'Playfair Display', serif;
            font-size: 28px;
            margin-bottom: 10px;
        }

        .breadcrumb {
            background-color: transparent;
            padding: 0;
            margin-bottom: 0;
        }

        .breadcrumb-item a {
            color: var(--purple);
            text-decoration: none;
        }

        /* Cards */
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
        }

        .card-header {
            background-color: var(--white);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 15px 20px;
            border-top-left-radius: 10px !important;
            border-top-right-radius: 10px !important;
        }

        .card-header h5 {
            margin-bottom: 0;
            font-weight: 600;
        }

        .card-body {
            padding: 20px;
        }

        /* Stats Cards */
        .stats-card {
            transition: all 0.3s ease;
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .stats-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 15px;
        }

        .stats-title {
            font-size: 14px;
            color: #6c757d;
            margin-bottom: 10px;
        }

        .stats-value {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 0;
        }

        .stats-trend {
            font-size: 12px;
            margin-top: 5px;
        }

        /* Buttons */
        .btn-purple {
            background-color: var(--purple);
            color: var(--white);
            border: none;
            transition: all 0.3s ease;
        }

        .btn-purple:hover {
            background-color: var(--dark-purple);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(106, 13, 173, 0.3);
        }

        .btn-outline-purple {
            color: var(--purple);
            border-color: var(--purple);
            background-color: transparent;
            transition: all 0.3s ease;
        }

        .btn-outline-purple:hover {
            background-color: var(--purple);
            color: var(--white);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(106, 13, 173, 0.3);
        }

        /* Text Colors */
        .text-purple {
            color: var(--purple) !important;
        }

        /* Responsive */
        @media (max-width: 991px) {
            .sidebar {
                left: -250px;
            }

            .content-wrapper {
                margin-left: 0;
            }

            .menu-toggle {
                display: block;
            }

            .sidebar.active {
                left: 0;
            }

            .content-wrapper.active {
                margin-left: 250px;
            }
        }

        @media (max-width: 767px) {
            .content-wrapper.active {
                margin-left: 0;
                position: relative;
                left: 250px;
            }
        }

        .avatar-placeholder {
            width: 36px;
            height: 36px;
            background-color: var(--light-purple);
            color: var(--white);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-family: 'Montserrat', sans-serif;
            font-size: 14px;
            text-transform: uppercase;
            margin-right: 10px;
        }
    </style>
</head>

<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <h3>amor<span>A</span>mora</h3>
            <p class="text-white-50 small mb-0">Área do Revendedor</p>
        </div>
        <div class="sidebar-menu">
            <ul>
                <li>
                    <a href="dashboard.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? 'active' : ''; ?>">
                        <i class="fas fa-tachometer-alt"></i> Dashboard
                    </a>
                </li>
                <li>
                    <a href="vendas.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'vendas.php' ? 'active' : ''; ?>">
                        <i class="fas fa-shopping-cart"></i> Minhas Vendas
                    </a>
                </li>
                <li>
                    <a href="saques.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'saques.php' ? 'active' : ''; ?>">
                        <i class="fas fa-money-bill-wave"></i> Solicitar Saque
                    </a>
                </li>
                <li>
                    <a href="perfil.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'perfil.php' ? 'active' : ''; ?>">
                        <i class="fas fa-user"></i> Meu Perfil
                    </a>
                </li>
                <li>
                <a href="logout.php" class="<?php echo basename($_SERVER['PHP_SELF']) == 'logout.php' ? 'active' : ''; ?>">
                <i class="fas fa-sign-out-alt"></i> Sair
                </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Content Wrapper -->
    <div class="content-wrapper">
        <!-- Top Navbar -->
        <div class="top-navbar">
            <button class="menu-toggle" id="menuToggle">
                <i class="fas fa-bars"></i>
            </button>
            <div class="user-dropdown dropdown">
                <button class="dropdown-toggle" type="button" id="userDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="avatar-placeholder">
                        <?= $avatarLetters ?>
                    </div>

                    <span><?php echo $revendedor['nome_do_dono']; ?></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                    <li><a class="dropdown-item" href="perfil.php"><i class="fas fa-user"></i> Meu Perfil</a></li>
                    <li>
                        <hr class="dropdown-divider">
                    </li>
                </ul>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
<?php
// admin/login.php

require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

session_start();
ini_set('display_errors', 1);
error_reporting(E_ALL);

$usuario = trim($_POST['usuario'] ?? '');
$senha   = $_POST['senha'] ?? '';

if ($usuario === '' || $senha === '') {
    header('Location: index.php?erro=campos_vazios');
    exit;
}

try {
    $stmt = $pdo->prepare("SELECT id, usuario, senha, nome FROM administradores WHERE usuario = :usuario AND ativo = 1");
    $stmt->execute(['usuario' => $usuario]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($admin && password_verify($senha, $admin['senha'])) {
        // Sucesso
        $_SESSION['admin_usuario_id'] = $admin['id'];
        $_SESSION['admin_usuario']    = $admin['usuario'];
        $_SESSION['admin_nome']       = $admin['nome'];

        // >>> ADIÇÕES IMPORTANTES para o Web Push:
        $_SESSION['admin_logado'] = true;              // +
        $_SESSION['admin_id']     = (int)$admin['id']; // + usado por save-subscription.php

        // Atualiza último acesso
        $upd = $pdo->prepare("UPDATE administradores SET ultimo_acesso = NOW() WHERE id = :id");
        $upd->execute(['id' => $admin['id']]);

        header('Location: dashboard.php');
        exit;
    }

    // Falha de credenciais
    header('Location: index.php?erro=credenciais');
    exit;

} catch (PDOException $e) {
    header('Location: index.php?erro=database');
    exit;
}

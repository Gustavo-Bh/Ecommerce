<?php
// admin/includes/auth.php

// Iniciar sessão se ainda não estiver iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Verifica se o usuário está autenticado.
 * Se não estiver, redireciona para a página de login.
 */
function verificarAutenticacao() {
    if (empty($_SESSION['admin_usuario_id'])) {
        header('Location: index.php?erro=sessao');
        exit;
    }
}

/**
 * Faz logout do usuário e redireciona para a página de login.
 */
function logout() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    // Limpa todas as variáveis de sessão
    $_SESSION = [];
    session_destroy();
    header('Location: index.php');
    exit;
}

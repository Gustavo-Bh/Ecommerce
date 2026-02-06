<?php
// Iniciar sessão se ainda não estiver iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

/**
 * Verifica se o revendedor está autenticado
 * Se não estiver, redireciona para a página de login
 */
function verificarAutenticacao() {
    if (!isset($_SESSION['revendedor_logado']) || $_SESSION['revendedor_logado'] !== true) {
        // Redirecionar para a página de login
        header('Location: index.php?erro=sessao');
        exit;
    }
}

/**
 * Faz logout do revendedor
 */
function logoutRevendedor() {
    // Iniciar sessão se ainda não estiver iniciada
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    
    // Limpar todas as variáveis de sessão
    $_SESSION = array();
    
    // Destruir a sessão
    session_destroy();
}
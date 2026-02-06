<?php
require_once 'includes/auth.php';

// Fazer logout
logout();

// Redirecionar para a página de login
header('Location: index.php');
exit;
?>

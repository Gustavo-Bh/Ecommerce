<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
iniciarSessao();

// Verificar se o endereço existe na sessão
$endereco_existe = isset($_SESSION['endereco']) && !empty($_SESSION['endereco']);

// Retornar como JSON
header('Content-Type: application/json');
echo json_encode(['endereco_existe' => $endereco_existe]);
?>

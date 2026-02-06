<?php
require_once '../config/database.php';
require_once '../includes/functions.php';
iniciarSessao();

// Calcular a quantidade total de itens no carrinho
$count = 0;
if (isset($_SESSION['carrinho']) && !empty($_SESSION['carrinho'])) {
    foreach ($_SESSION['carrinho'] as $item) {
        $count += $item['quantidade'];
    }
}

// Retornar como JSON
header('Content-Type: application/json');
echo json_encode(['count' => $count]);
?>

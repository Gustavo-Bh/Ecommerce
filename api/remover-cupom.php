<?php
session_start();

// Verificar se a requisição é POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não permitido']);
    exit;
}

// Remover cupom da sessão
$_SESSION['cupom'] = null;

// Retornar sucesso
echo json_encode(['sucesso' => true]);

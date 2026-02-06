<?php
session_start();

// Verificar se a requisição é POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não permitido']);
    exit;
}

// Obter dados da requisição
$data = json_decode(file_get_contents('php://input'), true);
$frete = isset($data['frete']) ? $data['frete'] : null;
$endereco = isset($data['endereco']) ? $data['endereco'] : null;

// Validar dados
if (!$frete || !isset($frete['valor']) || !isset($frete['prazo']) || !$endereco) {
    echo json_encode(['erro' => 'Dados de frete inválidos']);
    exit;
}

// Garantir que o endereço tenha todos os campos necessários
if (!isset($endereco['logradouro']) || !isset($endereco['bairro']) || 
    !isset($endereco['localidade']) || !isset($endereco['uf']) || !isset($endereco['cep'])) {
    echo json_encode(['erro' => 'Endereço incompleto']);
    exit;
}

// Validar número do endereço (obrigatório)
if (!isset($endereco['numero']) || trim($endereco['numero']) === '') {
    echo json_encode(['erro' => 'Número do endereço é obrigatório']);
    exit;
}

// Garantir que o complemento existe (mesmo que vazio)
if (!isset($endereco['complemento'])) {
    $endereco['complemento'] = '';
}

// Armazenar frete na sessão com todos os campos do endereço
$_SESSION['frete'] = [
    'valor' => $frete['valor'],
    'prazo' => $frete['prazo'],
    'regiao' => $frete['regiao'],
    'endereco' => $endereco
];

// Retornar sucesso
echo json_encode(['sucesso' => true]);
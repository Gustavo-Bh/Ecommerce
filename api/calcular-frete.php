<?php
require_once '../config/database.php';

// Verificar se a requisição é POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não permitido']);
    exit;
}

// Obter dados da requisição
$data = json_decode(file_get_contents('php://input'), true);
$cep = isset($data['cep']) ? preg_replace('/[^0-9]/', '', $data['cep']) : '';

// Validar CEP
if (strlen($cep) !== 8) {
    echo json_encode(['erro' => 'CEP inválido']);
    exit;
}

// Consultar CEP na API ViaCEP
$url = "https://viacep.com.br/ws/{$cep}/json/";
$response = file_get_contents($url);
$endereco = json_decode($response, true);

if (isset($endereco['erro'])) {
    echo json_encode(['erro' => 'CEP não encontrado']);
    exit;
}

// Calcular frete com base na região
$regiao = obterRegiaoPorUF($endereco['uf']);
$valor_frete = calcularValorFrete($regiao, $data['peso_total']);
$prazo_entrega = calcularPrazoEntrega($regiao);

// Retornar resultado
echo json_encode([
    'sucesso' => true,
    'endereco' => $endereco,
    'frete' => [
        'valor' => $valor_frete,
        'prazo' => $prazo_entrega,
        'regiao' => $regiao
    ]
]);

/**
 * Obtém a região com base na UF
 */
function obterRegiaoPorUF($uf) {
    $regioes = [
        'norte' => ['AC', 'AM', 'AP', 'PA', 'RO', 'RR', 'TO'],
        'nordeste' => ['AL', 'BA', 'CE', 'MA', 'PB', 'PE', 'PI', 'RN', 'SE'],
        'centro_oeste' => ['DF', 'GO', 'MT', 'MS'],
        'sudeste' => ['ES', 'MG', 'RJ', 'SP'],
        'sul' => ['PR', 'RS', 'SC']
    ];
    
    foreach ($regioes as $regiao => $ufs) {
        if (in_array($uf, $ufs)) {
            return $regiao;
        }
    }
    
    return 'outra';
}

/**
 * Calcula o valor do frete com base na região e peso
 */
function calcularValorFrete($regiao, $peso_total) {
    // Valores base por região
    $valores_base = [
        'sudeste' => 15.00,
        'sul' => 18.00,
        'centro_oeste' => 20.00,
        'nordeste' => 25.00,
        'norte' => 30.00,
        'outra' => 35.00
    ];
    
    // Valor base da região ou padrão se não encontrado
    $valor_base = isset($valores_base[$regiao]) ? $valores_base[$regiao] : $valores_base['outra'];
    
    // Adicionar valor por peso (R$ 1,00 a cada 100g)
    $valor_peso = ($peso_total / 100) * 1.00;
    
    return $valor_base + $valor_peso;
}

/**
 * Calcula o prazo de entrega com base na região
 */
function calcularPrazoEntrega($regiao) {
    $prazos = [
        'sudeste' => 3,
        'sul' => 4,
        'centro_oeste' => 5,
        'nordeste' => 6,
        'norte' => 8,
        'outra' => 10
    ];
    
    return isset($prazos[$regiao]) ? $prazos[$regiao] : $prazos['outra'];
}

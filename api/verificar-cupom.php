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
$codigo = isset($data['codigo']) ? trim($data['codigo']) : '';
$valor_total = isset($data['valor_total']) ? floatval($data['valor_total']) : 0;

// Validar código
if (empty($codigo)) {
    echo json_encode(['erro' => 'Código de cupom inválido']);
    exit;
}

try {
    // Buscar cupom no banco de dados
    $stmt = $pdo->prepare("
        SELECT * FROM Cupons 
        WHERE codigo = :codigo 
        AND ativo = 1 
        AND (data_validade IS NULL OR data_validade >= CURDATE())
    ");
    $stmt->bindParam(':codigo', $codigo);
    $stmt->execute();
    $cupom = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$cupom) {
        echo json_encode(['erro' => 'Cupom inválido ou expirado']);
        exit;
    }
    
    // Verificar valor mínimo
    if ($cupom['valor_minimo'] && $valor_total < $cupom['valor_minimo']) {
        echo json_encode(['erro' => 'Valor mínimo para este cupom é R$ ' . number_format($cupom['valor_minimo'], 2, ',', '.')]);
        exit;
    }
    
    // Calcular valor do desconto
    $valor_desconto = 0;
    
    if ($cupom['tipo'] === 'percentual') {
        $valor_desconto = $valor_total * ($cupom['valor'] / 100);
        
        // Limitar ao valor máximo de desconto, se definido
        if ($cupom['valor_maximo'] && $valor_desconto > $cupom['valor_maximo']) {
            $valor_desconto = $cupom['valor_maximo'];
        }
    } else {
        $valor_desconto = $cupom['valor'];
        
        // Não permitir desconto maior que o valor total
        if ($valor_desconto > $valor_total) {
            $valor_desconto = $valor_total;
        }
    }
    
    // Retornar resultado
    echo json_encode([
        'sucesso' => true,
        'cupom' => [
            'id' => $cupom['id'],
            'codigo' => $cupom['codigo'],
            'tipo' => $cupom['tipo'],
            'valor' => $cupom['valor'],
            'descricao' => $cupom['descricao'],
            'valor_desconto' => $valor_desconto
        ]
    ]);
    
} catch (Exception $e) {
    echo json_encode(['erro' => 'Erro ao verificar cupom: ' . $e->getMessage()]);
}

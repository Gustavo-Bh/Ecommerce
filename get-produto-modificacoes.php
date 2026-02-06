<?php
require_once 'config/database.php';

// Obter ID do produto
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id <= 0) {
    http_response_code(400); // Bad Request
    echo json_encode(['erro' => 'ID de produto inválido']);
    exit;
}

try {
    // Buscar dados do produto
    $stmt = $pdo->prepare("
        SELECT p.*, COUNT(pi.id) as total_imagens 
        FROM Produtos p
        LEFT JOIN Produto_Imagens pi ON p.id = pi.produto_id
        WHERE p.id = :id
        GROUP BY p.id
    ");
    $stmt->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $produto = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$produto) {
        http_response_code(404); // Not Found
        echo json_encode(['erro' => 'Produto não encontrado']);
        exit;
    }
    
    // Buscar imagens do produto
    $stmt_imagens = $pdo->prepare("
        SELECT * FROM Produto_Imagens 
        WHERE produto_id = :produto_id 
        ORDER BY ordem ASC
    ");
    $stmt_imagens->bindParam(':produto_id', $id, PDO::PARAM_INT);
    $stmt_imagens->execute();
    $imagens = $stmt_imagens->fetchAll(PDO::FETCH_ASSOC);
    
    // Buscar modificações do produto
    $stmt_modificacoes = $pdo->prepare("
        SELECT * FROM Produto_Modificacoes 
        WHERE produto_id = :produto_id
    ");
    $stmt_modificacoes->bindParam(':produto_id', $id, PDO::PARAM_INT);
    $stmt_modificacoes->execute();
    $modificacoes = $stmt_modificacoes->fetchAll(PDO::FETCH_ASSOC);
    
    // Responder com os dados
    echo json_encode([
        'produto' => $produto,
        'imagens' => $imagens,
        'modificacoes' => $modificacoes
    ]);
    
} catch (Exception $e) {
    http_response_code(500); // Internal Server Error
    echo json_encode([
        'erro' => 'Erro ao buscar dados do produto',
        'mensagem' => $e->getMessage()
    ]);
}
?>

<?php
require_once 'config/database.php';

// Verificar se é uma requisição POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(['erro' => 'Método não permitido']);
    exit;
}

// Obter dados do corpo da requisição
$json = file_get_contents('php://input');
$dados = json_decode($json, true);

if (!$dados || !isset($dados['itens']) || !is_array($dados['itens'])) {
    http_response_code(400); // Bad Request
    echo json_encode(['erro' => 'Dados inválidos']);
    exit;
}

try {
    // Iniciar transação
    $pdo->beginTransaction();
    
    // Registrar o pedido
    $stmt = $pdo->prepare("
        INSERT INTO Pedidos (data_pedido, status, total) 
        VALUES (NOW(), 'Pendente', 0)
    ");
    $stmt->execute();
    
    $pedido_id = $pdo->lastInsertId();
    $total_pedido = 0;
    
    // Processar cada item do pedido
    foreach ($dados['itens'] as $item) {
        $produto_id = $item['produto_id'];
        $modificacao_id = $item['modificacao_id'];
        $quantidade = $item['quantidade'];
        
        // Verificar se há estoque suficiente
        $stmt = $pdo->prepare("
            SELECT quantidade_estoque FROM Produto_Modificacoes 
            WHERE id = :modificacao_id
        ");
        $stmt->bindParam(':modificacao_id', $modificacao_id, PDO::PARAM_INT);
        $stmt->execute();
        $modificacao = $stmt->fetch();
        
        if (!$modificacao || $modificacao['quantidade_estoque'] < $quantidade) {
            throw new Exception("Estoque insuficiente para um dos produtos");
        }
        
        // Obter preço do produto
        $stmt = $pdo->prepare("SELECT preco FROM Produtos WHERE id = :produto_id");
        $stmt->bindParam(':produto_id', $produto_id, PDO::PARAM_INT);
        $stmt->execute();
        $produto = $stmt->fetch();
        
        if (!$produto) {
            throw new Exception("Produto não encontrado");
        }
        
        $preco_unitario = $produto['preco'];
        $subtotal = $preco_unitario * $quantidade;
        $total_pedido += $subtotal;
        
        // Registrar item do pedido
        $stmt = $pdo->prepare("
            INSERT INTO Pedido_Itens (pedido_id, produto_id, modificacao_id, quantidade, preco_unitario, subtotal) 
            VALUES (:pedido_id, :produto_id, :modificacao_id, :quantidade, :preco_unitario, :subtotal)
        ");
        $stmt->bindParam(':pedido_id', $pedido_id, PDO::PARAM_INT);
        $stmt->bindParam(':produto_id', $produto_id, PDO::PARAM_INT);
        $stmt->bindParam(':modificacao_id', $modificacao_id, PDO::PARAM_INT);
        $stmt->bindParam(':quantidade', $quantidade, PDO::PARAM_INT);
        $stmt->bindParam(':preco_unitario', $preco_unitario, PDO::PARAM_STR);
        $stmt->bindParam(':subtotal', $subtotal, PDO::PARAM_STR);
        $stmt->execute();
        
        // Atualizar estoque
        $novo_estoque = $modificacao['quantidade_estoque'] - $quantidade;
        $stmt = $pdo->prepare("
            UPDATE Produto_Modificacoes 
            SET quantidade_estoque = :novo_estoque 
            WHERE id = :modificacao_id
        ");
        $stmt->bindParam(':novo_estoque', $novo_estoque, PDO::PARAM_INT);
        $stmt->bindParam(':modificacao_id', $modificacao_id, PDO::PARAM_INT);
        $stmt->execute();
    }
    
    // Atualizar o total do pedido
    $stmt = $pdo->prepare("UPDATE Pedidos SET total = :total WHERE id = :id");
    $stmt->bindParam(':total', $total_pedido, PDO::PARAM_STR);
    $stmt->bindParam(':id', $pedido_id, PDO::PARAM_INT);
    $stmt->execute();
    
    // Confirmar transação
    $pdo->commit();
    
    // Responder com sucesso
    echo json_encode([
        'sucesso' => true,
        'pedido_id' => $pedido_id,
        'mensagem' => 'Pedido registrado com sucesso'
    ]);
    
} catch (Exception $e) {
    // Reverter transação em caso de erro
    $pdo->rollBack();
    
    http_response_code(500); // Internal Server Error
    echo json_encode([
        'erro' => 'Erro ao processar o pedido',
        'mensagem' => $e->getMessage()
    ]);
}
?>

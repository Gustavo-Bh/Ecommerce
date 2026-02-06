<?php
require_once '../config/database.php';

// Verificar se a requisição é POST e contém dados JSON
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Obter dados do corpo da requisição
    $json_data = file_get_contents('php://input');
    $data = json_decode($json_data, true);
    
    // Verificar se os dados necessários foram fornecidos
    if (isset($data['cupom_id']) && isset($data['valor_venda'])) {
        $cupom_id = intval($data['cupom_id']);
        $valor_venda = floatval($data['valor_venda']);
        $detalhes = isset($data['detalhes']) ? $data['detalhes'] : 'Venda online';
        
        try {
            // Iniciar transação
            $pdo->beginTransaction();
            
            // Verificar se o cupom existe
            $stmt = $pdo->prepare("SELECT * FROM Cupons WHERE id = :id");
            $stmt->bindParam(':id', $cupom_id, PDO::PARAM_INT);
            $stmt->execute();
            $cupom = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$cupom) {
                throw new Exception("Cupom não encontrado.");
            }
            
            // Inserir venda com status pendente
            $stmt = $pdo->prepare("
                INSERT INTO Vendas_Cupom (cupom_id, valor_venda, detalhes, status) 
                VALUES (:cupom_id, :valor_venda, :detalhes, 'pendente')
            ");
            $stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
            $stmt->bindParam(':valor_venda', $valor_venda, PDO::PARAM_STR);
            $stmt->bindParam(':detalhes', $detalhes, PDO::PARAM_STR);
            $stmt->execute();
            
            // Confirmar transação
            $pdo->commit();
            
            // Responder com sucesso
            http_response_code(200);
            echo json_encode(['sucesso' => true, 'mensagem' => 'Venda registrada com sucesso.']);
            
        } catch (Exception $e) {
            // Reverter transação em caso de erro
            $pdo->rollBack();
            
            // Responder com erro
            http_response_code(500);
            echo json_encode(['erro' => $e->getMessage()]);
        }
    } else {
        // Responder com erro de dados incompletos
        http_response_code(400);
        echo json_encode(['erro' => 'Dados incompletos. Forneça cupom_id e valor_venda.']);
    }
} else {
    // Responder com erro de método não permitido
    http_response_code(405);
    echo json_encode(['erro' => 'Método não permitido. Use POST.']);
}
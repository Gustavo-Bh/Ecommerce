<?php
require_once '../config/database.php';
require_once '../includes/functions.php';

// Verificar se o ID do produto foi fornecido
$produto_id = isset($_GET['produto_id']) ? intval($_GET['produto_id']) : 0;

if ($produto_id <= 0) {
    echo json_encode([]);
    exit;
}

try {
    // Buscar modificações do produto
    $stmt = $pdo->prepare("
        SELECT * FROM Produto_Modificacoes 
        WHERE produto_id = :produto_id
    ");
    $stmt->bindParam(':produto_id', $produto_id, PDO::PARAM_INT);
    $stmt->execute();
    $modificacoes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Retornar como JSON
    header('Content-Type: application/json');
    echo json_encode($modificacoes);
} catch (PDOException $e) {
    // Em caso de erro, retornar array vazio
    header('Content-Type: application/json');
    echo json_encode([]);
}
?>

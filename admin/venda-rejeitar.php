<?php
require_once '../config/database.php';
require_once 'includes/auth.php';

// Verificar autenticação
verificarAutenticacao();

// Verificar se o ID foi fornecido
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: cupons.php');
    exit;
}

$venda_id = intval($_GET['id']);
$redirect = isset($_GET['redirect']) ? $_GET['redirect'] : '';
$revendedor_id = isset($_GET['revendedor_id']) ? intval($_GET['revendedor_id']) : 0;
$motivo = isset($_GET['motivo']) ? trim($_GET['motivo']) : '';

try {
    // Iniciar transação
    $pdo->beginTransaction();
    
    // Buscar dados da venda
    $stmt = $pdo->prepare("SELECT * FROM Vendas_Cupom WHERE id = :id AND status = 'pendente'");
    $stmt->bindParam(':id', $venda_id, PDO::PARAM_INT);
    $stmt->execute();
    $venda = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$venda) {
        throw new Exception("Venda não encontrada ou não está pendente.");
    }
    
    // Buscar dados do cupom
    $stmt = $pdo->prepare("SELECT * FROM Cupons WHERE id = :id");
    $stmt->bindParam(':id', $venda['cupom_id'], PDO::PARAM_INT);
    $stmt->execute();
    $cupom = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$cupom) {
        throw new Exception("Cupom não encontrado.");
    }
    
    // Rejeitar venda
    $stmt = $pdo->prepare("
        UPDATE Vendas_Cupom 
        SET status = 'rejeitado', motivo_rejeicao = :motivo
        WHERE id = :id
    ");
    $stmt->bindParam(':motivo', $motivo, PDO::PARAM_STR);
    $stmt->bindParam(':id', $venda_id, PDO::PARAM_INT);
    $stmt->execute();
    
    // Confirmar transação
    $pdo->commit();
    
    // Registrar log da operação
    $admin_id = $_SESSION['admin_id'] ?? 0;
    $stmt = $pdo->prepare("
        INSERT INTO Logs (admin_id, acao, tabela_afetada, registro_id, detalhes)
        VALUES (:admin_id, 'rejeição', 'Vendas_Cupom', :venda_id, :detalhes)
    ");
    $detalhes = "Rejeição de venda #$venda_id para revendedor {$cupom['nome_do_dono']} (ID: {$cupom['id']})";
    if (!empty($motivo)) {
        $detalhes .= " - Motivo: $motivo";
    }
    $stmt->bindParam(':admin_id', $admin_id, PDO::PARAM_INT);
    $stmt->bindParam(':venda_id', $venda_id, PDO::PARAM_INT);
    $stmt->bindParam(':detalhes', $detalhes, PDO::PARAM_STR);
    $stmt->execute();
    
    // Redirecionar com mensagem de sucesso
    if ($redirect === 'revendedor' && $revendedor_id > 0) {
        header("Location: revendedor-detalhes.php?id=$revendedor_id&sucesso=venda_rejeitada");
    } else {
        header('Location: cupom-vendas.php?id=' . $venda['cupom_id'] . '&sucesso=venda_rejeitada');
    }
    exit;
    
} catch (Exception $e) {
    // Reverter transação em caso de erro
    $pdo->rollBack();
    
    // Registrar erro no log
    error_log("Erro na rejeição da venda #$venda_id: " . $e->getMessage());
    
    // Redirecionar com mensagem de erro
    if ($redirect === 'revendedor' && $revendedor_id > 0) {
        header("Location: revendedor-detalhes.php?id=$revendedor_id&erro=" . urlencode($e->getMessage()));
    } else {
        header('Location: cupom-vendas.php?id=' . $venda['cupom_id'] . '&erro=' . urlencode($e->getMessage()));
    }
    exit;
}

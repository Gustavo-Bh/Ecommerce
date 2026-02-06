<?php
require_once '../config/database.php';
require_once 'includes/auth.php';

verificarAutenticacao();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: cupons.php');
    exit;
}

$id = intval($_GET['id']);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT COUNT(*) AS total FROM Vendas_Cupom WHERE cupom_id = :cupom_id");
    $stmt->bindParam(':cupom_id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $total_vendas = (int)$stmt->fetch(PDO::FETCH_ASSOC)['total'];

    $foi_inativado = false;

    if ($total_vendas > 0) {
        // inativa
        $stmt = $pdo->prepare("UPDATE Cupons SET ativo = 0 WHERE id = :id");
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $foi_inativado = true;
    } else {
        // exclui
        $stmt = $pdo->prepare("DELETE FROM Cupons WHERE id = :id");
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
    }

    $pdo->commit();

    // Redireciona com o flag correto para a lista
    if ($foi_inativado) {
        header('Location: cupons.php?inativado=1');
    } else {
        header('Location: cupons.php?sucesso=exclusao');
    }
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    header('Location: cupons.php?erro=exclusao');
    exit;
}

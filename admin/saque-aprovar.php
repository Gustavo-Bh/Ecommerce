<?php
require_once '../config/database.php';
require_once 'includes/auth.php';
verificarAutenticacao();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: cupons.php');
    exit;
}

$saque_id     = (int)$_GET['id'];
$redirect     = $_GET['redirect']     ?? '';
$revendedor_id= isset($_GET['revendedor_id']) ? (int)$_GET['revendedor_id'] : 0;

try {
    // --- BLOCO TRANSACIONAL: apenas o que precisa de transação ---
    $pdo->beginTransaction();

    // 1) Buscar saque pendente
    $stmt = $pdo->prepare("SELECT * FROM saques WHERE id = :id AND status = 'pendente'");
    $stmt->execute([':id' => $saque_id]);
    $saque = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$saque) {
        throw new Exception('Saque não encontrado ou não está pendente.');
    }

    // 2) Buscar cupom do saque
    $stmt = $pdo->prepare("SELECT * FROM cupons WHERE id = :id");
    $stmt->execute([':id' => $saque['cupom_id']]);
    $cupom = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cupom) {
        throw new Exception('Cupom não encontrado.');
    }

    // 3) Aprovar o saque
    $stmt = $pdo->prepare("
        UPDATE saques 
           SET status = 'aprovado',
               data_processamento = NOW()
         WHERE id = :id
    ");
    $stmt->execute([':id' => $saque_id]);

    // Finaliza a transação com sucesso
    $pdo->commit();

} catch (Throwable $e) {
    // Só dá rollback se ainda houver transação aberta
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Erro na aprovação do saque #$saque_id: " . $e->getMessage());

    // Redireciona com erro
    if ($redirect === 'revendedor' && $revendedor_id > 0) {
        header("Location: revendedor-detalhes.php?id=$revendedor_id&erro=" . urlencode($e->getMessage()));
    } else {
        header('Location: revendedores-dashboard.php?erro=' . urlencode($e->getMessage()));
    }
    exit;
}

// --- FORA DA TRANSAÇÃO: logging e redirect (não pode quebrar a transação já concluída) ---
try {
    $admin_id = $_SESSION['admin_id'] ?? 0;
    $detalhes = "Aprovação de saque #$saque_id para revendedor {$cupom['nome_do_dono']} (ID cupom: {$cupom['id']})";

    $stmt = $pdo->prepare("
        INSERT INTO logs (admin_id, acao, tabela_afetada, registro_id, detalhes)
        VALUES (:admin_id, 'aprovação', 'saques', :registro_id, :detalhes)
    ");
    $stmt->execute([
        ':admin_id'   => $admin_id,
        ':registro_id'=> $saque_id,
        ':detalhes'   => $detalhes,
    ]);
} catch (Throwable $e) {
    // Não interrompe o fluxo por falha de log
    error_log("Falha ao registrar log do saque #$saque_id: " . $e->getMessage());
}

// Redireciona com sucesso
if ($redirect === 'revendedor' && $revendedor_id > 0) {
    header("Location: revendedor-detalhes.php?id=$revendedor_id&sucesso=saque_aprovado");
} else {
    header('Location: revendedores-dashboard.php?sucesso=saque_aprovado');
}
exit;

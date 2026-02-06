<?php
require_once '../config/database.php';
require_once 'includes/auth.php';

// Verificar autenticação
verificarAutenticacao();

// Verificar se o ID foi fornecido e é numérico
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: cupons.php');
    exit;
}

$venda_id       = intval($_GET['id']);
$redirect       = isset($_GET['redirect']) ? $_GET['redirect'] : '';
$revendedor_id  = isset($_GET['revendedor_id']) ? intval($_GET['revendedor_id']) : 0;

try {
    // 1) Inicia a transação
    $pdo->beginTransaction();

    // 2) Busca a venda pendente
    $stmt = $pdo->prepare("
        SELECT * 
          FROM Vendas_Cupom 
         WHERE id = :id 
           AND status = 'pendente'
    ");
    $stmt->bindParam(':id', $venda_id, PDO::PARAM_INT);
    $stmt->execute();
    $venda = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$venda) {
        throw new Exception("Venda não encontrada ou não está pendente.");
    }

    // 3) Busca o cupom
    $stmt = $pdo->prepare("SELECT * FROM Cupons WHERE id = :id");
    $stmt->bindParam(':id', $venda['cupom_id'], PDO::PARAM_INT);
    $stmt->execute();
    $cupom = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cupom) {
        throw new Exception("Cupom não encontrado.");
    }

    // 4) Busca itens da venda e verifica estoque
    $stmt = $pdo->prepare("
        SELECT vi.*, pm.id AS modificacao_id, pm.produto_id, pm.quantidade_estoque
          FROM Vendas_Cupom_Itens vi
          JOIN Produto_Modificacoes pm 
            ON vi.modificacao_id = pm.id
         WHERE vi.venda_cupom_id = :venda_id
    ");
    $stmt->bindParam(':venda_id', $venda_id, PDO::PARAM_INT);
    $stmt->execute();
    $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($itens as $item) {
        if ($item['quantidade'] > $item['quantidade_estoque']) {
            throw new Exception("Estoque insuficiente para o produto ID: {$item['produto_id']}");
        }
    }

    // 5) Atualiza estoque e contador de vendas
    foreach ($itens as $item) {
        if ($item['modificacao_id']) {
            $stmt = $pdo->prepare("
                UPDATE Produto_Modificacoes
                   SET quantidade_estoque = quantidade_estoque - :qtd
                 WHERE id = :mod_id
            ");
            $stmt->bindParam(':qtd',    $item['quantidade'],       PDO::PARAM_INT);
            $stmt->bindParam(':mod_id', $item['modificacao_id'],   PDO::PARAM_INT);
            $stmt->execute();

            if ($stmt->rowCount() === 0) {
                throw new Exception("Falha ao atualizar estoque da modificação ID: {$item['modificacao_id']}");
            }
        }

        $stmt = $pdo->prepare("
            UPDATE Produtos
               SET quantidade_vendas = COALESCE(quantidade_vendas,0) + :qtd
             WHERE id = :prod_id
        ");
        $stmt->bindParam(':qtd',     $item['quantidade'], PDO::PARAM_INT);
        $stmt->bindParam(':prod_id', $item['produto_id'],  PDO::PARAM_INT);
        $stmt->execute();
    }

    // 6) Marca venda como aprovada
    $stmt = $pdo->prepare("
        UPDATE Vendas_Cupom
           SET status = 'aprovado',
               data_aprovacao = NOW()
         WHERE id = :id
    ");
    $stmt->bindParam(':id', $venda_id, PDO::PARAM_INT);
    $stmt->execute();

    // 7) Incrementa contador de vendas do revendedor
    $stmt = $pdo->prepare("
        UPDATE Cupons
           SET quantidade_vendas = COALESCE(quantidade_vendas,0) + 1
         WHERE id = :id
    ");
    $stmt->bindParam(':id', $venda['cupom_id'], PDO::PARAM_INT);
    $stmt->execute();

    // 8) Confirma a transação
    $pdo->commit();

} catch (Exception $e) {
    // Só faz rollback se a transação ainda estiver ativa
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Log do erro
    error_log("Erro na aprovação da venda #{$venda_id}: " . $e->getMessage());

    // Redireciona informando o erro
    if ($redirect === 'revendedor' && $revendedor_id > 0) {
        header("Location: revendedor-detalhes.php?id={$revendedor_id}&erro=" . urlencode($e->getMessage()));
    } else {
        header('Location: cupom-vendas.php?id=' . $venda['cupom_id'] . '&erro=' . urlencode($e->getMessage()));
    }
    exit;
}

// 9) Registra log da operação fora da transação principal
try {
    $admin_id = $_SESSION['admin_id'] ?? 0;
    $detalhes = "Aprovação da venda #{$venda_id} para revendedor {$cupom['nome_do_dono']} (ID: {$cupom['id']})";

    $stmt = $pdo->prepare("
        INSERT INTO Logs (admin_id, acao, tabela_afetada, registro_id, detalhes)
        VALUES (:admin, 'aprovação', 'Vendas_Cupom', :venda_id, :detalhes)
    ");
    $stmt->bindParam(':admin',     $admin_id, PDO::PARAM_INT);
    $stmt->bindParam(':venda_id', $venda_id,  PDO::PARAM_INT);
    $stmt->bindParam(':detalhes',  $detalhes, PDO::PARAM_STR);
    $stmt->execute();
} catch (Exception $logEx) {
    error_log("Erro ao gravar log da venda aprovada #{$venda_id}: " . $logEx->getMessage());
}

// 10) Redireciona com sucesso
if ($redirect === 'revendedor' && $revendedor_id > 0) {
    header("Location: revendedor-detalhes.php?id={$revendedor_id}&sucesso=venda_aprovada");
} else {
    header('Location: cupom-vendas.php?id=' . $venda['cupom_id'] . '&sucesso=venda_aprovada');
}
exit;
?>

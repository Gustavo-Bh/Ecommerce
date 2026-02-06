<?php
require_once '../config/database.php';
require_once 'includes/auth.php';
verificarAutenticacao();

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$id   = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$next = filter_input(INPUT_GET, 'next', FILTER_SANITIZE_URL) ?: 'produtos.php';

if (!$id || $id <= 0) {
    $_SESSION['erro'] = 'ID do produto inválido';
    header('Location: ' . $next);
    exit;
}

try {
    $pdo->beginTransaction();

    // 1) Pega IDs de modificações (variações) do produto
    $stmt = $pdo->prepare("SELECT id FROM produto_modificacoes WHERE produto_id = ?");
    $stmt->execute([$id]);
    $modIds = $stmt->fetchAll(PDO::FETCH_COLUMN); // array de ints

    // 2) Coleta carrinhos que têm esse produto/variações (antes de deletar)
    $params = [$id];
    $where  = "produto_id = ?";
    if (!empty($modIds)) {
        $placeholders = implode(',', array_fill(0, count($modIds), '?'));
        $where .= " OR modificacao_id IN ($placeholders)";
        $params = array_merge($params, $modIds);
    }

    $cartStmt = $pdo->prepare("SELECT DISTINCT carrinho_id FROM carrinho_itens WHERE $where");
    $cartStmt->execute($params);
    $carrinhosAfetados = $cartStmt->fetchAll(PDO::FETCH_COLUMN); // ints

    // 3) Apaga os itens de carrinho do produto/variações
    $delStmt = $pdo->prepare("DELETE FROM carrinho_itens WHERE $where");
    $delStmt->execute($params);

    // 4) Buscar imagens para deletar fisicamente DEPOIS do commit
    $imgStmt = $pdo->prepare("SELECT imagem_url FROM produto_imagens WHERE produto_id = ?");
    $imgStmt->execute([$id]);
    $imagens = $imgStmt->fetchAll(PDO::FETCH_COLUMN);

    // 5) Apaga variações e imagens do produto
    $pdo->prepare("DELETE FROM produto_modificacoes WHERE produto_id = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM produto_imagens      WHERE produto_id = ?")->execute([$id]);

    // 6) Apaga o produto
    $prodStmt = $pdo->prepare("DELETE FROM produtos WHERE id = ?");
    $prodStmt->execute([$id]);
    if ($prodStmt->rowCount() === 0) {
        $pdo->rollBack();
        $_SESSION['erro'] = 'Produto não encontrado';
        header('Location: ' . $next);
        exit;
    }

    // 7) Zera frete dos carrinhos que ficaram vazios (após remover itens)
    if (!empty($carrinhosAfetados)) {
        // Quais de fato ficaram vazios?
        $place = implode(',', array_fill(0, count($carrinhosAfetados), '?'));

        // Busca os que têm 0 itens agora
        $emptyStmt = $pdo->prepare("
            SELECT c.id
              FROM carrinhos c
             WHERE c.id IN ($place)
               AND NOT EXISTS (SELECT 1 FROM carrinho_itens ci WHERE ci.carrinho_id = c.id)
        ");
        $emptyStmt->execute($carrinhosAfetados);
        $carrinhosVazios = $emptyStmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($carrinhosVazios)) {
            $place2 = implode(',', array_fill(0, count($carrinhosVazios), '?'));
            $pdo->prepare("
                UPDATE carrinhos
                   SET frete_cep=NULL,
                       frete_valor=0,
                       frete_servico=NULL,
                       frete_service_id=NULL,
                       frete_cotacoes=NULL
                 WHERE id IN ($place2)
            ")->execute($carrinhosVazios);
        }
    }

    $pdo->commit();

    // 8) Deleta arquivos físicos (fora da transação)
    foreach ($imagens as $imagem_url) {
        if ($imagem_url) {
            $file_path = $_SERVER['DOCUMENT_ROOT'] . $imagem_url;
            if (is_file($file_path)) {
                @unlink($file_path);
            }
        }
    }

    header('Location: ' . $next . '?sucesso=exclusao');
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log("Erro ao excluir produto: " . $e->getMessage());
    $_SESSION['erro'] = 'Erro ao excluir produto: ' . $e->getMessage();
    header('Location: ' . $next . '?erro=exclusao');
    exit;
}

<?php
require_once '../config/database.php';
require_once 'includes/auth.php';
verificarAutenticacao();

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Parâmetros - CORREÇÃO: usar INPUT_POST para produto_id
$id = filter_input(INPUT_POST, 'produto_id', FILTER_VALIDATE_INT);
$next = filter_input(INPUT_POST, 'next', FILTER_SANITIZE_URL) ?: 'estoque.php'; // CORREÇÃO: padrão para estoque

if (!$id || $id <= 0) {
    $_SESSION['erro'] = 'ID do produto inválido';
    header('Location: ' . $next);
    exit;
}

try {
    // Desabilita verificação de chaves estrangeiras temporariamente
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
    
    // 1. Buscar imagens para deletar arquivos físicos depois
    $stmt = $pdo->prepare("SELECT imagem_url FROM produto_imagens WHERE produto_id = ?");
    $stmt->execute([$id]);
    $imagens = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // 2. Deletar modificações
    $stmt = $pdo->prepare("DELETE FROM produto_modificacoes WHERE produto_id = ?");
    $stmt->execute([$id]);
    
    // 3. Deletar imagens
    $stmt = $pdo->prepare("DELETE FROM produto_imagens WHERE produto_id = ?");
    $stmt->execute([$id]);
    
    // 4. Deletar produto
    $stmt = $pdo->prepare("DELETE FROM produtos WHERE id = ?");
    $stmt->execute([$id]);
    
    $rowsAffected = $stmt->rowCount();
    
    // Reativa verificação de chaves estrangeiras
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    
    if ($rowsAffected === 0) {
        $_SESSION['erro'] = 'Produto não encontrado';
        header('Location: ' . $next);
        exit;
    }
    
    // 5. Deletar arquivos físicos
    foreach ($imagens as $imagem_url) {
        if ($imagem_url) {
            $file_path = $_SERVER['DOCUMENT_ROOT'] . $imagem_url;
            if (file_exists($file_path) && is_file($file_path)) {
                @unlink($file_path);
            }
        }
    }
    
    // Sucesso - CORREÇÃO: Redireciona para estoque.php
    header('Location: ' . $next . '?sucesso=exclusao');
    exit;
    
} catch (PDOException $e) {
    // Reativa verificação em caso de erro
    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    
    error_log("Erro ao excluir produto: " . $e->getMessage());
    $_SESSION['erro'] = 'Erro ao excluir produto: ' . $e->getMessage();
    header('Location: ' . $next . '?erro=exclusao');
    exit;
}
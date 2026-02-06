<?php
// checkout/clear_cart.php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

iniciarSessao();

// Verifica se é uma requisição AJAX
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) 
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if (!$isAjax) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ajax_required']);
    exit;
}

try {
    $userId = $_SESSION['user_id'] ?? null;
    
    if (!$userId) {
        // Limpa apenas a sessão se não estiver logado
        unset($_SESSION['carrinho'], $_SESSION['frete']);
        echo json_encode(['ok' => true, 'cleared' => 'session_only']);
        exit;
    }
    
    // Busca o carrinho do usuário
    $stmt = $pdo->prepare("SELECT id FROM carrinhos WHERE user_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $carrinhoId = (int)($stmt->fetchColumn() ?: 0);
    
    if ($carrinhoId > 0) {
        // Limpa itens
        $stmt = $pdo->prepare("DELETE FROM carrinho_itens WHERE carrinho_id = ?");
        $stmt->execute([$carrinhoId]);
        
        // Zera frete
        $stmt = $pdo->prepare("
            UPDATE carrinhos
            SET frete_cep = NULL,
                frete_valor = 0,
                frete_servico = NULL,
                frete_service_id = NULL,
                frete_cotacoes = NULL
            WHERE id = ?
        ");
        $stmt->execute([$carrinhoId]);
    }
    
    // Limpa a sessão também
    unset($_SESSION['carrinho'], $_SESSION['frete']);
    
    echo json_encode(['ok' => true, 'carrinho_id' => $carrinhoId]);
    
} catch (Exception $e) {
    error_log('[CLEAR_CART] Erro: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'server_error']);
}
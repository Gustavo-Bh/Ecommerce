<?php
declare(strict_types=1);

$ROOT = dirname(__DIR__, 2); // /api/cart -> sobe 2 níveis
require_once $ROOT . '/config/database.php';
require_once $ROOT . '/includes/functions.php';

iniciarSessao();

if (!isset($_SESSION['user_id'])) {
  http_response_code(403);
  exit('Usuário não autenticado');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  exit('Método não permitido');
}

$payload = file_get_contents('php://input');
$data = json_decode($payload, true);

if (!is_array($data)) {
  http_response_code(400);
  exit('JSON inválido');
}

$userId = (int)$_SESSION['user_id'];

$pdo->beginTransaction();
try {
  // garante um carrinho aberto para o usuário
  $st = $pdo->prepare("SELECT id FROM carrinhos WHERE user_id = ? AND status = 'aberto' LIMIT 1");
  $st->execute([$userId]);
  $carrinhoId = $st->fetchColumn();

  if (!$carrinhoId) {
    $pdo->prepare("INSERT INTO carrinhos (user_id, status, criado_em) VALUES (?, 'aberto', NOW())")
        ->execute([$userId]);
    $carrinhoId = (int)$pdo->lastInsertId();
  }

  // importa itens (merge por (carrinho_id, modificacao_id))
  $ins = $pdo->prepare("
    INSERT INTO carrinho_itens (carrinho_id, modificacao_id, quantidade, preco_unitario, criado_em, atualizado_em)
    VALUES (?, ?, ?, ?, NOW(), NOW())
    ON DUPLICATE KEY UPDATE quantidade = carrinho_itens.quantidade + VALUES(quantidade)
  ");

  foreach ($data as $item) {
    $modId = (int)($item['modificacao_id'] ?? 0);
    $qtd   = (int)($item['quantidade'] ?? 0);
    $preco = (float)($item['preco_unitario'] ?? 0);

    if ($modId > 0 && $qtd > 0) {
      $ins->execute([$carrinhoId, $modId, $qtd, $preco]);
    }
  }

  $pdo->commit();
  echo 'ok';
} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  http_response_code(500);
  exit('Erro ao importar carrinho');
}

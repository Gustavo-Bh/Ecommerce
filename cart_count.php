<?php
declare(strict_types=1);

require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/auth.php';
require_once __DIR__.'/includes/cart.php';
require_once __DIR__.'/includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

try {
  iniciarSessao();
  $u = usuarioAtual();
  $cart = cart_get_or_create($pdo, $u['id'] ?? null);

  $count = cart_count_items($pdo, (int)$cart['id']);

  echo json_encode(['ok'=>true, 'count'=>$count], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok'=>false, 'error'=>'Falha ao obter contagem'], JSON_UNESCAPED_UNICODE);
}

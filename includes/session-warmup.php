<?php
declare(strict_types=1);
$ROOT = dirname(__DIR__);
require_once $ROOT.'/config/database.php';
require_once $ROOT.'/includes/functions.php';
require_once $ROOT.'/includes/cart.php';

iniciarSessao();
// Garante/Cria o carrinho do convidado e solta o cookie guest_sid
cart_get_or_create($pdo, null);

header('Content-Type: application/json');
echo json_encode([
  'sid'        => session_id(),
  'hasPhpSess' => isset($_COOKIE[session_name()]),
  'guest_sid'  => $_COOKIE['guest_sid'] ?? null,
]);

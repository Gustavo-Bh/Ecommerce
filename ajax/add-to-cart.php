<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once '../includes/functions.php';
iniciarSessao();

require_once '../includes/auth.php';      // se tiver
require_once '../includes/cart.php';      // helpers do carrinho (get_or_create, add_item, list, merge)

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  echo json_encode(['success' => false, 'message' => 'Requisição inválida']); exit;
}

// --- INPUTS ---------------------------------------------------------------
$product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
$quantity   = isset($_POST['quantity'])   ? (int)$_POST['quantity']   : 1;
$material   = isset($_POST['material'])   ? trim((string)$_POST['material']) : 'ouro';
$size       = isset($_POST['size'])       ? trim((string)$_POST['size'])     : 'm';

// Validações básicas
if ($product_id <= 0) {
  echo json_encode(['success' => false, 'message' => 'ID de produto inválido']); exit;
}
if ($quantity <= 0 || $quantity > 10) {
  echo json_encode(['success' => false, 'message' => 'Quantidade inválida']); exit;
}

// --- PRODUTO E PREÇO ------------------------------------------------------
$stm = $pdo->prepare("SELECT id, nome, preco FROM produtos WHERE id = :pid LIMIT 1");
$stm->execute([':pid' => $product_id]);
$produto = $stm->fetch(PDO::FETCH_ASSOC);

if (!$produto) {
  echo json_encode(['success' => false, 'message' => 'Produto não encontrado']); exit;
}

// --- MODIFICAÇÃO (variante) ----------------------------------------------
// Ajuste os nomes das colunas se no seu schema forem diferentes:
// produto_modificacoes(id, produto_id, tamanho, cor, material, ...)
$stm = $pdo->prepare("
  SELECT id FROM produto_modificacoes
  WHERE produto_id = :pid AND LOWER(material) = LOWER(:mat) AND LOWER(tamanho) = LOWER(:tam)
  LIMIT 1
");
$stm->execute([':pid'=>$product_id, ':mat'=>$material, ':tam'=>$size]);
$modificacao_id = (int)$stm->fetchColumn();

if ($modificacao_id <= 0) {
  // Se você preferir criar a modificação “on the fly”, dá pra inserir aqui.
  echo json_encode(['success' => false, 'message' => 'Variação (material/tamanho) não encontrada']); exit;
}

// --- CARRINHO (convidado ou logado) --------------------------------------
$u = function_exists('usuarioAtual') ? usuarioAtual() : null;
$cart = cart_get_or_create($pdo, $u['id'] ?? null);

// --- ADD ITEM -------------------------------------------------------------
$precoUnitario = (float)$produto['preco']; // se quiser preço por variação, mude aqui
cart_add_item($pdo, (int)$cart['id'], $modificacao_id, $quantity, $precoUnitario);

// --- CART COUNT (total de unidades no carrinho atual) ---------------------
$stm = $pdo->prepare("SELECT COALESCE(SUM(quantidade),0) FROM carrinho_itens WHERE carrinho_id = :cid");
$stm->execute([':cid' => (int)$cart['id']]);
$cartCount = (int)$stm->fetchColumn();

// --- RESPOSTA -------------------------------------------------------------
echo json_encode([
  'success'   => true,
  'message'   => 'Produto adicionado ao carrinho',
  'cartCount' => $cartCount,
]);
exit;

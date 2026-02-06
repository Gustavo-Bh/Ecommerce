<?php 

declare(strict_types=1);
require_once __DIR__ . '/config/load_env.php';
loadEnv(__DIR__); 
require_once __DIR__ . '/includes/auth.php';       // garante sessão e $_SESSION['user_id']
require_once __DIR__ . '/includes/functions.php';  // helpers de carrinho
require_once __DIR__ . '/config/database.php';     // $pdo
require_once __DIR__ . '/includes/frete_superfrete.php';
require_once __DIR__ . '/includes/cart.php';
// === HELPERS DE DESCONTO/PREÇO (só definem se ainda não existirem) ===
if (!function_exists('getDescontoAtivo')) {
  function getDescontoAtivo(PDO $pdo): ?array {
    $sql = "SELECT id, nome, percentual
              FROM descontos
             WHERE NOW() BETWEEN data_inicio AND data_fim
             ORDER BY percentual DESC
             LIMIT 1";
    $r = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC);
    return $r ? [
      'id'         => (int)$r['id'],
      'nome'       => (string)$r['nome'],
      'percentual' => (float)$r['percentual'],
    ] : null;
  }
}

if (!function_exists('getPrecoBase')) {
  /** Retorna preço da variação (pm.preco_venda) se houver; senão, p.preco */
  function getPrecoBase(PDO $pdo, int $produto_id, int $modificacao_id = 0): float {
    if ($modificacao_id > 0) {
      $st = $pdo->prepare("
        SELECT COALESCE(pm.preco_venda, p.preco) AS preco
          FROM produto_modificacoes pm
          JOIN produtos p ON p.id = pm.produto_id
         WHERE pm.id = ? LIMIT 1
      ");
      $st->execute([$modificacao_id]);
      $v = $st->fetchColumn();
      if ($v !== false && $v !== null) return (float)$v;
    }
    $st = $pdo->prepare("SELECT preco FROM produtos WHERE id = ? LIMIT 1");
    $st->execute([$produto_id]);
    return (float)($st->fetchColumn() ?: 0);
  }
}

if (!function_exists('aplicarDesc')) {
  function aplicarDesc(float $valor, float $pct): float {
    $v = $valor * (1 - ($pct/100));
    return round(max($v, 0), 2);
  }
}

if (!function_exists('recalcPrecosDoCarrinho')) {
  /** Reaplica o desconto vigente sobre cada item do carrinho */
  function recalcPrecosDoCarrinho(PDO $pdo, int $cartId): void {
    $st = $pdo->prepare("
      SELECT ci.carrinho_id, ci.produto_id, ci.modificacao_id, ci.tamanho, ci.preco_unitario
        FROM carrinho_itens ci
       WHERE ci.carrinho_id = ?
    ");
    $st->execute([$cartId]);
    $linhas = $st->fetchAll(PDO::FETCH_ASSOC);

    $desc = getDescontoAtivo($pdo);
    $pct  = $desc ? (float)$desc['percentual'] : 0.0;

    $upd = $pdo->prepare("
      UPDATE carrinho_itens
         SET preco_unitario = ?
       WHERE carrinho_id=? AND produto_id=? AND modificacao_id=? AND tamanho=?
    ");

    foreach ($linhas as $r) {
      $base  = getPrecoBase($pdo, (int)$r['produto_id'], (int)$r['modificacao_id']);
      $final = $pct > 0 ? aplicarDesc($base, $pct) : $base;
      if ((float)$r['preco_unitario'] !== (float)$final) {
        $upd->execute([
          (float)$final,
          (int)$r['carrinho_id'],
          (int)$r['produto_id'],
          (int)$r['modificacao_id'],
          (string)$r['tamanho']
        ]);
      }
    }
  }
}


iniciarSessao();
// --- Cupom por link ?cupom=, ?r= ou ?F= ---
$codigoLink = $_GET['cupom'] ?? ($_GET['r'] ?? ($_GET['F'] ?? ''));
$codigoLink = trim((string)$codigoLink);
if ($codigoLink !== '') {
  $st = $pdo->prepare("
    SELECT id, codigo
      FROM cupons
     WHERE codigo = ?
       AND ativo = 1
       AND (data_validade IS NULL OR data_validade >= CURDATE())
     LIMIT 1
  ");
  $st->execute([$codigoLink]);
  if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
    $_SESSION['cupom'] = [
      'id'     => (int)$row['id'],
      'codigo' => (string)$row['codigo'],
      'tipo'   => 'revendedor',
      'valor'  => 0.0
    ];
  } else {
    unset($_SESSION['cupom']);
    $_SESSION['erro_cupom'] = 'Cupom inválido ou inativo.';
  }
}

// === Respostas JSON seguras para AJAX e MP ===
// === Respostas JSON seguras para AJAX e MP ===
ini_set('display_errors', '0');       // não vazar notices no output
error_reporting(E_ALL);

function _is_ajax(): bool {
  return isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
         strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

function _json_fail(string $type, array $payload=[]): void {
  if (!empty($_POST['mp_json']) || _is_ajax()) {
    while (ob_get_level() > 0) { ob_end_clean(); } // garante JSON "limpo"
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>false, 'error'=>$type, 'diag'=>$payload], JSON_UNESCAPED_UNICODE);
    exit;
  }
}

set_error_handler(function($sev,$msg,$file,$line){
  _json_fail('php_error', ['severity'=>$sev,'message'=>$msg,'file'=>$file,'line'=>$line]);
  return false;
});
set_exception_handler(function($ex){
  _json_fail('php_exception', [
    'message'=>$ex->getMessage(),'file'=>$ex->getFile(),
    'line'=>$ex->getLine(),'code'=>$ex->getCode()
  ]);
});
register_shutdown_function(function(){
  $e = error_get_last();
  if ($e) _json_fail('shutdown_error', $e);
});


// --- Deep link de cupom: carrinho.php?cupom=CODIGO ou ?r=CODIGO ou ?F=CODIGO ---


// Número oficial da loja no WhatsApp (formato para wa.me: sem +, sem espaços)
$WHATSAPP_LOJA = '553186078574'; // +55 31 8607-8574
function calcularDescontoDoCarrinho(float $subtotal): float {
  $subtotal = (float)$subtotal;

  // % por meta (do maior pro menor)
  if ($subtotal >= 4500.00) $pct = 20;
  elseif ($subtotal >= 3000.00) $pct = 15;
  elseif ($subtotal >= 1500.00) $pct = 10;
  else $pct = 0;

  return round($subtotal * ($pct / 100), 2);
}


// Sempre que o front pedir MP (mp_json=1), não redirecione: responda JSON.
function fail_json_or_redirect(int $code, string $msg)
{
  if (!empty($_POST['mp_json'])) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');

    // Diagnóstico útil no Console
    $diag = [
      'post' => [
        'frete_service_id' => $_POST['frete_service_id'] ?? null,
        'frete_servico'    => $_POST['frete_servico'] ?? null,
        'frete_valor'      => $_POST['frete_valor'] ?? null,
      ],
      'sessao_frete' => [
        'tem'       => !empty($_SESSION['frete']),
        'cep'       => $_SESSION['frete']['cep'] ?? null,
        'escolhido' => $_SESSION['frete']['escolhido']['service_id'] ?? null,
      ],
    ];

    echo json_encode(['ok' => false, 'error' => $msg, 'diag' => $diag], JSON_UNESCAPED_UNICODE);
    exit;
  }
  $_SESSION['erro_pedido'] = $msg;
  header('Location: carrinho.php');
  exit;
}

// === Helper para zerar frete (sessão + DB) ===
function zerarFrete(PDO $pdo, ?int $cartId): void
{
  // Zera sessão
  unset($_SESSION['frete']);

  // Zera no banco (se houver carrinho)
  if (!empty($cartId)) {
    $st = $pdo->prepare("
            UPDATE carrinhos
               SET frete_cep=NULL,
                   frete_valor=0,
                   frete_servico=NULL,
                   frete_service_id=NULL,
                   frete_cotacoes=NULL
             WHERE id=?
        ");
    $st->execute([(int)$cartId]);
  }
}



$u = usuarioAtual();
// ⚠️ Antes de tocar no carrinho, tente mesclar o “guest” no usuário logado
if ($u) {
  $oldSid = $_SESSION['guest_sid'] ?? ($_COOKIE['guest_sid'] ?? null);
  if ($oldSid) {
    try {
      cart_merge_guest_into_user($pdo, (int)$u['id'], $oldSid);
      // (opcional) apagar cookie guest_sid:
      // setcookie('guest_sid','', ['expires'=>time()-3600, 'path'=>'/']);
    } catch (Throwable $e) {
      // log opcional
    }
  }
}

$cart = cart_get_or_create($pdo, $u['id'] ?? null);
if (!empty($cart['id'])) {
  recalcPrecosDoCarrinho($pdo, (int)$cart['id']);
}
// >>> Se o usuário acabou de logar e há frete na sessão (calculado como guest),
//     persiste esse frete no carrinho do usuário **apenas se** o carrinho ainda não tiver frete.
if (!empty($u) && !empty($cart['id']) && !empty($_SESSION['frete'])) {
  // verifica se já tem frete no carrinho do usuário
  $stChk = $pdo->prepare("SELECT frete_valor, frete_servico FROM carrinhos WHERE id=? LIMIT 1");
  $stChk->execute([(int)$cart['id']]);
  $row = $stChk->fetch(PDO::FETCH_ASSOC);
  $jaTemFrete = $row && ((float)$row['frete_valor'] > 0 || !empty($row['frete_servico']));

  if (!$jaTemFrete) {
    $f   = $_SESSION['frete'];
    $esc = (array)($f['escolhido'] ?? []);
    // normaliza preço vindo da sessão
    $priceRaw = (string)($esc['price'] ?? '0');
    $priceRaw = str_replace(['.', ' '], ['', ''], $priceRaw);
    $priceRaw = str_replace(',', '.', $priceRaw);
    $price    = is_numeric($priceRaw) ? (float)$priceRaw : 0.0;

    cart_save_shipping(
      $pdo,
      (int)$cart['id'],
      (string)($f['cep'] ?? ''),
      $price,
      (string)($esc['service_name'] ?? ''),
      (string)($esc['service_id'] ?? ''),
      (array)($f['cotacoes'] ?? [])
    );
  }
}



$isGuest = empty($u);

// 🔒 preserva o cupom da sessão antes de reidratar
$_cupom_preserva = $_SESSION['cupom'] ?? null;



// 🔒 se a reidratação limpou o cupom, restaura
if (!isset($_SESSION['cupom']) && $_cupom_preserva) {
  $_SESSION['cupom'] = $_cupom_preserva;
}

reidratarSessaoDoBanco($pdo);
$userId = $_SESSION['user_id'] ?? null;

function exigirLoginOuJSON(): void
{
  // Se for AJAX/JSON, devolve 401 em JSON; se não, redireciona para login
  $isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (($_POST['mp_json'] ?? '') === '1');

  if (empty($_SESSION['user_id'])) {
    if ($isAjax) {
      http_response_code(401);
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['ok' => false, 'error' => 'auth_required']);
      exit;
    } else {
      // guarda intenção e volta depois do login
      $_SESSION['after_login_redirect'] = 'carrinho.php';
      header('Location: login.php?next=carrinho.php'); // ou abra modal no front (ver JS abaixo)
      exit;
    }
  }
}

$userName  = '';
$userEmail = '';
// guarda escolha de entrega na sessão
if (isset($_POST['tipo_entrega'])) {
  $_SESSION['tipo_entrega'] = $_POST['tipo_entrega'] === 'retirar' ? 'retirar' : 'frete';
}

$tipoEntrega = $_SESSION['tipo_entrega'] ?? 'frete';
if (!$userName) {
  $userName  = trim($_POST['nome']  ?? '');
}
if (!$userEmail) {
  $userEmail = trim($_POST['email'] ?? '');
}


if (!empty($_SESSION['user_id'])) {
  $st = $pdo->prepare("SELECT nome, email FROM usuarios WHERE id=:id LIMIT 1");
  $st->execute([':id' => (int)$_SESSION['user_id']]);
  if ($r = $st->fetch(PDO::FETCH_ASSOC)) {
    $userName  = $r['nome']  ?? '';
    $userEmail = $r['email'] ?? '';
  }
}

// fallback seguro, caso não esteja logado
if (!$userName) {
  $userName  = trim($_POST['nome']  ?? '');
}
if (!$userEmail) {
  $userEmail = trim($_POST['email'] ?? '');
}




// $pdo

// Processar ações do carrinho
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $acao = $_POST['acao'] ?? '';

// identifica chamadas AJAX (ex.: fetch do modal)
  $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';


  
  // ===== AJAX: alterar quantidade por item_id (botões +/- e input) =====
  // Chamado pelo JS com acao = inc_item | dec_item | set_item_qtd
  if (in_array($acao, ['inc_item', 'dec_item', 'set_item_qtd'], true)) {
    $cart = cart_get_or_create($pdo, $_SESSION['user_id'] ?? null);
    $cart_id = (int)$cart['id'];

    $item_id = (int)($_POST['item_id'] ?? 0);
    if ($item_id <= 0) {
      if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'item_id inválido']);
        exit;
      }
      header('Location: carrinho.php');
      exit;
    }

    if ($acao === 'set_item_qtd') {
      $qtd = (int)($_POST['quantidade'] ?? 1);
      if ($qtd < 1) $qtd = 1;

      $st = $pdo->prepare("UPDATE carrinho_itens
                           SET quantidade = ?, atualizado_em = NOW()
                           WHERE id = ? AND carrinho_id = ?");
      $st->execute([$qtd, $item_id, $cart_id]);
    } else {
      $delta = ($acao === 'inc_item') ? 1 : -1;

      $st = $pdo->prepare("UPDATE carrinho_itens
                           SET quantidade = GREATEST(1, quantidade + ?), atualizado_em = NOW()
                           WHERE id = ? AND carrinho_id = ?");
      $st->execute([$delta, $item_id, $cart_id]);
    }

    $st2 = $pdo->prepare("SELECT quantidade FROM carrinho_itens WHERE id = ? AND carrinho_id = ?");
    $st2->execute([$item_id, $cart_id]);
    $newQty = (int)$st2->fetchColumn();

    if ($isAjax) {
      header('Content-Type: application/json; charset=utf-8');
      echo json_encode(['ok' => true, 'item_id' => $item_id, 'quantidade' => $newQty]);
      exit;
    }

    header('Location: carrinho.php');
    exit;
  }

// ❗ Bloqueia ações de checkout se não estiver logado
  if (in_array($acao, ['finalizar_pedido_simples', 'registrar_pedido_whatsapp'], true) || ($_POST['mp_json'] ?? '') === '1') {
    exigirLoginOuJSON();
  }

  // A partir daqui, você já tem a garantia de login nas ações críticas
  $uidCheck = $_SESSION['user_id'] ?? null;
  $emailFinal = null;

  if (!empty($uidCheck)) {
    $stmt = $pdo->prepare('SELECT email FROM usuarios WHERE id = ?');
    $stmt->execute([$uidCheck]);
    $emailFinal = $stmt->fetchColumn() ?: null;
  }

  // Só exige e-mail nas ações críticas:
  if (in_array($acao, ['finalizar_pedido_simples', 'registrar_pedido_whatsapp'], true) || (($_POST['mp_json'] ?? '') === '1')) {
    if (empty($_SESSION['user_id'])) {
      exigirLoginOuJSON();
    }
    if (!$emailFinal) {
      fail_json_or_redirect(400, 'usuario_sem_email');
    }
  }



  if (isset($_POST['acao'])) {
    $acao = $_POST['acao'];

    if ($acao === 'adicionar') {
      $produto_id     = (int)($_POST['produto_id'] ?? 0);
      $quantidade     = max(1, (int)($_POST['quantidade'] ?? 1));
      // 0 = sem variação (NUNCA deixe null aqui)
      $modificacao_id = isset($_POST['modificacao_id']) ? (int)$_POST['modificacao_id'] : 0;
      $tamanho = trim((string)($_POST['tamanho'] ?? '')); // '' = sem tamanho/Único

      if ($modificacao_id < 0) $modificacao_id = 0;

      if ($produto_id <= 0) {
        if ($isAjax) {
          http_response_code(400);
          header('Content-Type: application/json; charset=utf-8');
          echo json_encode(['ok' => false, 'error' => 'produto_invalido']);
          exit;
        }
        $_SESSION['erro_carrinho'] = 'Produto inválido.';
        header('Location: carrinho.php');
        exit;
      }

      // Buscar preço:
      // - se houver variação, prefira o preço da variação (pm.preco) com fallback ao do produto (p.preco)
      // - se não houver, use p.preco
      if ($modificacao_id > 0) {
        $st = $pdo->prepare("
            SELECT COALESCE(pm.preco_venda, p.preco) AS preco
            FROM produto_modificacoes pm
            JOIN produtos p ON p.id = pm.produto_id
            WHERE pm.id = ? LIMIT 1
        ");
        $st->execute([$modificacao_id]);
      } else {
        $st = $pdo->prepare("SELECT preco FROM produtos WHERE id = ? LIMIT 1");
        $st->execute([$produto_id]);
      }

      if (!$st->rowCount()) {
        if ($isAjax) {
          http_response_code(404);
          header('Content-Type: application/json; charset=utf-8');
          echo json_encode(['ok' => false, 'error' => 'preco_nao_encontrado']);
          exit;
        }
        $_SESSION['erro_carrinho'] = 'Produto não encontrado.';
        header('Location: carrinho.php');
        exit;
      }

      $precoUnit = (float)($st->fetchColumn() ?: 0.0);
$precoBase = getPrecoBase($pdo, $produto_id, $modificacao_id);

// 2) desconto ativo (se houver)
$desconto = getDescontoAtivo($pdo);
$pct = $desconto ? (float)$desconto['percentual'] : 0.0;

// 3) unitário final que vai para o carrinho_itens
$precoUnit = $pct > 0 ? aplicarDesc($precoBase, $pct) : $precoBase;
      $u    = $_SESSION['user_id'] ?? null;
      $cart = cart_get_or_create($pdo, $u ? (int)$u : null);

      // IMPORTANTE: usar modificacao_id=0 (sem variação) para bater no índice único
      // DEPOIS
$sql = "INSERT INTO carrinho_itens
          (carrinho_id, produto_id, modificacao_id, tamanho, quantidade, preco_unitario)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE quantidade = quantidade + VALUES(quantidade)";

$ok = $pdo->prepare($sql)->execute([
  (int)$cart['id'], $produto_id, $modificacao_id, $tamanho, $quantidade, $precoUnit
]);


     if ($isAjax) {
  while (ob_get_level() > 0) { ob_end_clean(); } // evita lixo antes do JSON
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode([
    'ok'             => (bool)$ok,
    'produto_id'     => $produto_id,
    'modificacao_id' => $modificacao_id,
    'quantidade'     => $quantidade,
    'diag'           => ['cart_id' => (int)($cart['id'] ?? 0)]
  ], JSON_UNESCAPED_UNICODE);
  exit;
}


      $_SESSION['ok_carrinho'] = $ok ? 'Produto adicionado ao carrinho.' : 'Erro ao adicionar produto ao carrinho.';
      header('Location: carrinho.php');
      exit;
    }
    
    // ====== REMOVER ITEM ======
elseif ($acao === 'remover') {
  $cart = $cart ?? cart_get_or_create($pdo, $_SESSION['user_id'] ?? null);
  $cartId = (int)($cart['id'] ?? 0);

  $item_id       = (int)($_POST['item_id'] ?? 0);
  $produto_id    = (int)($_POST['produto_id'] ?? 0);
  $modificacao_id = isset($_POST['modificacao_id']) ? (int)$_POST['modificacao_id'] : 0;
  $tamanho        = trim((string)($_POST['tamanho'] ?? ''));

  // normaliza igual você fez no adicionar
  if ($modificacao_id < 0) $modificacao_id = 0;

  $ok = false;

  if ($cartId > 0) {
    if ($item_id > 0) {
      $sql = "DELETE FROM carrinho_itens WHERE id=? AND carrinho_id=?";
      $ok  = $pdo->prepare($sql)->execute([$item_id, $cartId]);
    } else {
      $sql = "DELETE FROM carrinho_itens
              WHERE carrinho_id=? AND produto_id=? AND modificacao_id=? AND tamanho=?";
      $ok  = $pdo->prepare($sql)->execute([$cartId, $produto_id, $modificacao_id, $tamanho]);
    }

    // se ficou vazio, zera frete (sessão + DB)
    $st = $pdo->prepare("SELECT COUNT(*) FROM carrinho_itens WHERE carrinho_id=?");
    $st->execute([$cartId]);
    $qtdItens = (int)$st->fetchColumn();

    if ($qtdItens <= 0) {
      if (function_exists('zerarFrete')) {
        zerarFrete($pdo, $cartId);
      }
      unset($_SESSION['frete']);
    }
  }

  if ($isAjax) {
    // recalcula totals
    $rows = cart_list_items($pdo, $cartId);

    $subtotal = 0.0;
    foreach ($rows as $r) {
      $produtoId = (int)$r['produto_id'];
      $modId     = (int)$r['modificacao_id'];
      $qtd       = (int)($r['quantidade'] ?? 1);

      $base = getPrecoBase($pdo, $produtoId, $modId);
      $unit = (isset($r['preco_unitario']) && $r['preco_unitario'] !== null) ? (float)$r['preco_unitario'] : $base;

      $subtotal += ($unit * $qtd);
    }

    $desconto = calcularDescontoDoCarrinho($subtotal);
    $frete    = (float)($_SESSION['frete']['escolhido']['price'] ?? 0);
    $seguro   = $frete > 0 ? round($subtotal * 0.01949, 2) : 0.0;
    $total    = max(0, $subtotal - $desconto) + $frete + $seguro;

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'ok'       => (bool)$ok,
      'subtotal' => round($subtotal, 2),
      'desconto' => round($desconto, 2),
      'seguro'   => round($seguro, 2),
      'frete'    => round($frete, 2),
      'total'    => round($total, 2),
      'itens'    => $qtdItens ?? 0
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }

  $_SESSION['ok_carrinho'] = $ok ? 'Item removido.' : 'Não foi possível remover o item.';
  header('Location: carrinho.php');
  exit;
}


    // ====== ATUALIZAR QUANTIDADE ======
    elseif ($acao === 'atualizar') {
  $cart = $cart ?? cart_get_or_create($pdo, $_SESSION['user_id'] ?? null);

  $produto_id     = (int)($_POST['produto_id'] ?? 0);
  $quantidade     = max(1, (int)($_POST['quantidade'] ?? 1));
  $modificacao_id = isset($_POST['modificacao_id']) ? (int)$_POST['modificacao_id'] : 0;
  $tamanho        = trim((string)($_POST['tamanho'] ?? ''));
  $item_id = (int)($_POST['item_id'] ?? 0);
  if ($item_id > 0) {
  $quantidade = max(1, (int)($_POST['quantidade'] ?? 1));
  $sql = "UPDATE carrinho_itens
            SET quantidade=?, atualizado_em=CURRENT_TIMESTAMP
          WHERE id=? AND carrinho_id=?";
  $ok = $pdo->prepare($sql)->execute([$quantidade, $item_id, (int)$cart['id']]);
} 

if ($item_id > 0) {
  $quantidade = max(1, (int)($_POST['quantidade'] ?? 1));
  $sql = "UPDATE carrinho_itens
            SET quantidade=?, atualizado_em=CURRENT_TIMESTAMP
          WHERE id=? AND carrinho_id=?";
  $ok = $pdo->prepare($sql)->execute([$quantidade, $item_id, (int)$cart['id']]);
} 
  // NORMALIZA (pra bater no DB)
  if ($modificacao_id < 0) $modificacao_id = 0;
  if ($tamanho === null) $tamanho = '';
  // se você normalizou no DB pra '' e 0, isso resolve

  $sql = "UPDATE carrinho_itens
            SET quantidade=?, atualizado_em=CURRENT_TIMESTAMP
          WHERE carrinho_id=? AND produto_id=? AND modificacao_id=? AND tamanho=?";
  $ok = $pdo->prepare($sql)->execute([$quantidade, (int)$cart['id'], $produto_id, $modificacao_id, $tamanho]);

  if ($isAjax) {
    // recalcula tudo pra devolver pro front
   $rows = cart_list_items($pdo, (int)$cart['id']);

$itens_carrinho = [];
$subtotal       = 0.0;
$desconto_auto  = 0.0;

foreach ($rows as $r) {
  $itemId   = (int)($r['item_id'] ?? $r['id'] ?? 0);
  if ($itemId <= 0) continue;

  $produtoId = (int)$r['produto_id'];
  $modId     = (int)$r['modificacao_id'];
  $qtd       = (int)($r['quantidade'] ?? 1);

  $base = getPrecoBase($pdo, $produtoId, $modId);
  $unit = (isset($r['preco_unitario']) && $r['preco_unitario'] !== null) ? (float)$r['preco_unitario'] : $base;

  $desconto_auto += max(0, $base - $unit) * $qtd;
  $linhaSubtotal  = $unit * $qtd;
  $subtotal      += $linhaSubtotal;

  $itens_carrinho[$itemId] = [
    'item_id' => $itemId,
    'produto' => [
      'id'    => $produtoId,
      'nome'  => $r['produto_nome'] ?? 'Produto',
      'preco' => $unit,
    ],
    'modificacao' => [
      'id'       => $modId,
      'tamanho'  => $r['tamanho']  ?? null,
      'cor'      => $r['cor']      ?? null,
      'material' => $r['material'] ?? null,
    ],
    'quantidade' => $qtd,
    'subtotal'   => $linhaSubtotal,
    'imagem'     => $r['imagem_principal'] ?? '/assets/img/placeholder.png',
  ];
}

$desconto_auto = round($desconto_auto, 2);

    $desconto = calcularDescontoDoCarrinho($subtotal);

    $frete = (float)($_SESSION['frete']['escolhido']['price'] ?? 0);
    $seguro = $frete > 0 ? round($subtotal * 0.01949, 2) : 0.0;

    $total = max(0, $subtotal - $desconto) + $frete + $seguro;

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'ok' => (bool)$ok,
      'subtotal' => round($subtotal, 2),
      'desconto' => round($desconto, 2),
      'seguro' => round($seguro, 2),
      'frete' => round($frete, 2),
      'total' => round($total, 2),
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }

  $_SESSION['ok_carrinho'] = $ok ? 'Quantidade atualizada.' : 'Não foi possível atualizar a quantidade.';
  header('Location: carrinho.php');
  exit;
}




    // Aplicar cupom
  
else if ($acao === 'aplicar_cupom') {
  $codigo = trim($_POST['codigo_cupom'] ?? '');

  aplicarCupomRevendedor($pdo, $codigo);

  // 🔒 Força o cupom como "revendedor" e sem desconto financeiro
  $_SESSION['cupom']['tipo']  = 'revendedor';
  $_SESSION['cupom']['valor'] = 0.0;
  $_SESSION['cupom']['codigo'] = $codigo;

  // 🔎 Garante que o ID do cupom está na sessão
  $st = $pdo->prepare("SELECT id FROM cupons WHERE codigo = ? AND ativo = 1 LIMIT 1");
  $st->execute([$codigo]);
  if ($id = $st->fetchColumn()) {
    $_SESSION['cupom']['id'] = (int)$id;
  } else {
    // Cupom inválido/sem cadastro -> remove para não “parecer” aplicado
    unset($_SESSION['cupom']);
    $_SESSION['erro_cupom'] = 'Cupom inválido ou inativo.';
  }

  header('Location: carrinho.php');
  exit;
}



    // Remover cupom
    else if ($acao === 'remover_cupom') {
      if (isset($_SESSION['cupom'])) {
        unset($_SESSION['cupom']);
      }
    }

    // Calcular frete
    else if ($acao === 'calcular_frete') {
      $cep_destino = isset($_POST['cep_destino']) ? preg_replace('/[^0-9]/', '', $_POST['cep_destino']) : '';

      if (!empty($cep_destino)) {
        try {
          // Token e CEP de origem
          $CEP_ORIGEM  = getenv('SUPERFRETE_CEP_ORIGEM') ?: '31035580';
          $SERVICOS    = str_replace(' ', '', (getenv('SUPERFRETE_SERVICES') ?: '1,2'));
// Itens do carrinho para montar o pacote
$rows = cart_list_items($pdo, (int)$cart['id']);
$itensCarrinho = [];
foreach ($rows as $r) {
  $preco = (float)($r['preco_unitario'] ?? $r['preco_catalogo'] ?? 0);
  $qtd   = (int)$r['quantidade'];
  $itensCarrinho[] = [
    'produto'     => ['id' => (int)$r['produto_id'], 'nome' => $r['produto_nome'] ?? 'Produto', 'preco' => $preco],
    'modificacao' => ['id' => (int)$r['modificacao_id'], 'tamanho' => $r['tamanho'] ?? null, 'cor' => $r['cor'] ?? null, 'material' => $r['material'] ?? null],
    'quantidade'  => $qtd,
    'subtotal'    => $preco * $qtd,
  ];
}

// Monta pacote padrão (caixa única a partir dos itens)
$package = montarPacoteAPartirDoCarrinho($itensCarrinho);

// Consulta SuperFrete (a função lê o token do .env) COMENTARIO FRETE TIRAR DESCOMENTAR 
// $cotacoes = superfrete_calcular($CEP_ORIGEM, $cep_destino, $package, $SERVICOS, 0.0);
$cotacoes = [ // FAKE FRETE
  'results' => [
    [
      'service_id'     => 'TEST_PAC',
      'service_name'   => 'PAC',
      'company'        => 'Correios',
      'code'           => 'PAC',
      'price'          => 0.45,
      'delivery_time'  => 5,
    ],
    [
      'service_id'     => 'TEST_SEDEX',
      'service_name'   => 'SEDEX',
      'company'        => 'Correios',
      'code'           => 'SEDEX',
      'price'          => 0.45,
      'delivery_time'  => 2,
    ],
  ],
];

          // 4) Normaliza qualquer formato que a API retornar
          $opcoesRaw = $cotacoes['results'] ?? $cotacoes;
          if (!is_array($opcoesRaw) || empty($opcoesRaw)) {
            throw new RuntimeException('Nenhuma opção de frete disponível para o CEP informado.');
          }

          // Opcional: guarde o bruto para depuração
          $_SESSION['debug_frete_raw'] = $opcoesRaw;

          // Função auxiliar para extrair campo aninhado com fallback
          $g = function (array $a, array $candidates, $default = null) {
            foreach ($candidates as $path) {
              $cur = $a;
              foreach (explode('.', $path) as $k) {
                if (is_array($cur) && array_key_exists($k, $cur)) {
                  $cur = $cur[$k];
                } else {
                  $cur = null;
                  break;
                }
              }
              if ($cur !== null && $cur !== '') return $cur;
            }
            return $default;
          };

          // Normaliza cada opção num formato único
          $opcoesNorm = [];
          foreach ($opcoesRaw as $o) {
            $opcoesNorm[] = [
              'service_id'    => (string)$g($o, ['service_id', 'serviceId', 'id', 'service.id'], ''),
              'service_name'  => (string)$g($o, ['service_name', 'name', 'service.name'], ''),
              'company'       => (string)$g($o, ['company.name', 'company'], ''),
              'code'          => (string)$g($o, ['code', 'service.code'], ''),
              'price'         => (float) $g($o, ['price', 'final_price', 'value', 'amount', 'pricing.price', 'prices.0.price'], 0),
              'delivery_time' => (int)   $g($o, ['delivery_time', 'deadline', 'delivery.days', 'delivery.working_days'], 0),
              // mantém original se precisar depois
              '_raw'          => $o,
            ];
            unset($_SESSION['erro_frete']);
          }


          // 5) Filtra PAC/SEDEX (por nome, por código, e por empresa Correios)
          $opcoesCorreios = array_values(array_filter($opcoesNorm, function ($n) {
            $name = strtoupper($n['service_name'] ?? '');
            $code = strtoupper($n['code'] ?? '');
            $comp = strtoupper($n['company'] ?? '');
            $isPac   = str_contains($name, 'PAC')   || str_contains($code, 'PAC');
            $isSedex = str_contains($name, 'SEDEX') || str_contains($code, 'SEDEX');
            $isCorreios = str_contains($comp, 'CORREIOS') || str_contains($name, 'CORREIOS');
            return ($isPac || $isSedex) || ($isCorreios && ($isPac || $isSedex));
          }));

          // Se ainda assim não achar, NÃO quebre — usa todas as opções
          $listaParaExibir = !empty($opcoesCorreios) ? $opcoesCorreios : $opcoesNorm;

          // 6) Ordena por preço e define padrão
          // 6) Ordena por preço
          usort($listaParaExibir, fn($a, $b) => ($a['price'] <=> $b['price']));

          // 🔹 Preferir SEDEX como padrão, se existir; senão, a mais barata
          // Se já havia uma escolha anterior, tenta preservá-la
          $preferida = null;
          $prevId = (string)($_SESSION['frete']['escolhido']['service_id'] ?? $_SESSION['frete']['service_id'] ?? '');

          // tenta achar a anterior
          if ($prevId !== '' && !empty($listaParaExibir)) {
            foreach ($listaParaExibir as $opt) {
              $cid = (string)($opt['service_id'] ?? '');
              if ($cid === $prevId) {
                $preferida = $opt;
                break;
              }
            }
          }

          // se não tinha anterior, usa sua regra (SEDEX > mais barata)
          if (!$preferida) {
            foreach ($listaParaExibir as $opt) {
              $nm  = strtoupper($opt['service_name'] ?? '');
              $cd  = strtoupper($opt['code'] ?? '');
              if (str_contains($nm, 'SEDEX') || str_contains($cd, 'SEDEX')) {
                $preferida = $opt;
                break;
              }
            }
            if (!$preferida) {
              $preferida = $listaParaExibir[0];
            }
          }


          // Salva na sessão COM escolhido (SEDEX se achou)
          $_SESSION['frete'] = [
            'cep'       => $cep_destino,
            'cotacoes'  => $listaParaExibir,
            'escolhido' => [
              'service_id'    => (string)($preferida['service_id'] ?? ''),
              'service_name'  => (string)($preferida['service_name'] ?? ''),
              'price'         => (float) ($preferida['price'] ?? 0),
              'delivery_time' => (int)   ($preferida['delivery_time'] ?? 0),
            ],
          ];

          // 🔹 Persiste no carrinho também
          $cart = $cart ?? cart_get_or_create($pdo, $_SESSION['user_id'] ?? null);
          cart_save_shipping(
            $pdo,
            (int)$cart['id'],
            $cep_destino,
            (float)($_SESSION['frete']['escolhido']['price'] ?? 0),
            (string)($_SESSION['frete']['escolhido']['service_name'] ?? ''),
            (string)($_SESSION['frete']['escolhido']['service_id'] ?? ''),
            $listaParaExibir
          );



          // (Opcional) Se quiser forçar exibir "PAC" e "SEDEX" exatamente com esses nomes:
          foreach ($_SESSION['frete']['cotacoes'] as &$opt) {
            $n = strtoupper($opt['service_name']);
            if (str_contains($n, 'SEDEX')) $opt['service_name'] = 'SEDEX';
            if (str_contains($n, 'PAC'))   $opt['service_name'] = 'PAC';
          }


          unset($opt);
        } catch (Throwable $e) {
          $msg = strtolower($e->getMessage() ?? '');

          // tenta decodificar JSON embutido na mensagem
          if (strpos($msg, '{') !== false) {
            $start = strpos($msg, '{');
            $json = json_decode(substr($msg, $start), true);
            if (
              isset($json['errors']['destination'][0]) &&
              stripos($json['errors']['destination'][0], 'invalid') !== false
            ) {
              $_SESSION['erro_frete'] = 'CEP inválido. Verifique e tente novamente.';
            } else {
              $_SESSION['erro_frete'] = 'Erro ao calcular frete.';
            }
          } elseif (strpos($msg, 'nenhuma opção de frete') !== false) {
            $_SESSION['erro_frete'] = 'CEP inválido ou não atendido.';
          } elseif (strpos($msg, '400') !== false || strpos($msg, '422') !== false) {
            $_SESSION['erro_frete'] = 'CEP inválido. Verifique e tente novamente.';
          } else {
            $_SESSION['erro_frete'] = 'CEP inválido';
          }

          error_log('[FRETE] Erro SuperFrete: ' . $e->getMessage());
        }
      } else {
        zerarFrete($pdo, (int)($cart['id'] ?? 0));
        $_SESSION['erro_frete'] = 'Informe um CEP válido para calcular o frete.';
      }
    } // fecha else if ($acao === 'calcular_frete')

    // Escolher frete (PAC/SEDEX)
    else if ($acao === 'escolher_frete') {
      $serviceId = (string)($_POST['shipping_option'] ?? '');
      if ($serviceId && !empty($_SESSION['frete']['cotacoes'])) {
        foreach ($_SESSION['frete']['cotacoes'] as $opt) {
          if ((string)$opt['service_id'] === $serviceId) {
            $_SESSION['frete']['escolhido'] = [
              'service_id'   => (string)$opt['service_id'],
              'service_name' => (string)$opt['service_name'],
              'price'        => (float) $opt['price'],
              'delivery_time' => (int)   ($opt['delivery_time'] ?? 0),
            ];
            $esc  = $_SESSION['frete']['escolhido'];
            $cart = $cart ?? cart_get_or_create($pdo, $_SESSION['user_id'] ?? null);
            cart_save_shipping(
              $pdo,
              (int)$cart['id'],
              (string)($_SESSION['frete']['cep'] ?? ''),
              (float)$esc['price'],
              (string)$esc['service_name'],
              (string)$esc['service_id'],
              (array)($_SESSION['frete']['cotacoes'] ?? [])
            );
            break;
          }
        }
      }

      // ⬇️ Acrescente este trecho:
      if (
        isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
      ) {
        http_response_code(204); // No Content para o fetch()
        exit;
      }
    }


    // Finalizar pedido simples
    else if ($acao === 'finalizar_pedido_simples') {
        $complemento = isset($_POST['complemento']) ? trim($_POST['complemento']) : '';


      $nome = isset($_POST['nome']) ? trim($_POST['nome']) : '';
      $numero = isset($_POST['numero']) ? trim($_POST['numero']) : '';



      if (empty($nome) || empty($numero)) {
        $_SESSION['erro_pedido'] = 'Por favor, informe seu nome e o número da casa.';
      } else {
        // Salvar informações na sessão
        $_SESSION['endereco'] = [
  'nome'        => $nome,
  'numero'      => $numero,
  'cep'         => $_SESSION['frete']['cep'] ?? '',
  'telefone'    => '',
  'rua'         => '',
  'bairro'      => '',
  'cidade'      => '',
  'estado'      => '',
  'complemento' => $complemento, // <— AQUI
];


        // Calcular valores
        $rows = cart_list_items($pdo, (int)$cart['id']);
        $itens_carrinho = [];
        foreach ($rows as $r) {
          $preco  = (float)($r['preco_unitario'] ?? $r['preco_catalogo'] ?? 0);
          $qtd    = (int)($r['quantidade'] ?? 0);
          $itemId = (int)($r['item_id'] ?? $r['id'] ?? 0);
          if ($itemId <= 0 || $qtd <= 0) {
            continue;
          }

          $itens_carrinho[$itemId] = [
            'produto' => [
              'id'            => (int)($r['produto_id'] ?? 0),
              'nome'          => $r['produto_nome'] ?? $r['nome'] ?? 'Produto',
              'imagem'        => $r['imagem'] ?? $r['produto_imagem'] ?? null,
              'preco'         => $preco,
              'estoque_atual' => (int)($r['estoque_atual'] ?? 0),
            ],
            'modificacao' => [
              'id'       => (int)($r['modificacao_id'] ?? 0),
              'tamanho'  => $r['tamanho'] ?? null,
              'cor'      => $r['cor'] ?? null,
              'material' => $r['material'] ?? null,
            ],
            'quantidade'     => $qtd,
            'preco_unitario' => $preco,
            'subtotal'       => $preco * $qtd,
          ];
        }
        // Desconto automático: diferença entre preço de catálogo e preço unitário salvo


        $subtotal = array_sum(array_map(fn($i) => $i['subtotal'], $itens_carrinho));
        // ✅ Se carrinho está vazio aqui, garanta zerado (sessão + DB) e CEP vazio
        if (empty($itens_carrinho) || $subtotal <= 0) {
          zerarFrete($pdo, (int)($cart['id'] ?? 0));
          $valor_frete = 0.0;
          $cepAtual    = '';       // garante input vazio
        } else {
          $valor_frete = (float)($_SESSION['frete']['escolhido']['price'] ?? 0);
          // $cepAtual será definido mais adiante a partir da sessão
        }
        // Sempre inicializar $valor_frete
        if (empty($itens_carrinho) || $subtotal <= 0) {
          // Carrinho vazio: zera frete
          unset($_SESSION['frete']);
          $cart = $cart ?? cart_get_or_create($pdo, $_SESSION['user_id'] ?? null);
          if (!empty($cart['id'])) {
            $pdo->prepare("UPDATE carrinhos
                          SET frete_cep=NULL, frete_valor=0, frete_servico=NULL,
                              frete_service_id=NULL, frete_cotacoes=NULL
                        WHERE id=?")->execute([(int)$cart['id']]);
          }
          $valor_frete = 0.0;
        } else {
          // Carrinho com itens: usa o frete escolhido da sessão
          $valor_frete = (float)($_SESSION['frete']['escolhido']['price'] ?? 0);
        }


       // Verificar cupom - revendedor não aplica desconto financeiro
        error_log("=== DEBUG CUPOM PROCESSAMENTO ===");

        $cupom_info  = $_SESSION['cupom'] ?? [];            // sempre array
        $cupom_usado = !empty($cupom_info['id']);           // só verdadeiro se tiver id
        $cupom_id    = $cupom_usado ? (int)$cupom_info['id'] : null;

        // revendedor nunca dá desconto financeiro
        if ($cupom_usado && (($cupom_info['tipo'] ?? '') !== 'revendedor')) {
          $desconto = calcularDescontoDoCarrinho($subtotal);
        } else {
          $desconto = 0.0;
        }

        error_log(sprintf(
          "Cupom usado? %s | tipo=%s | desconto=%.2f",
          $cupom_usado ? 'SIM' : 'NAO',
          $cupom_info['tipo'] ?? '—',
          $desconto
        ));

        // usa o que veio do formulário, mas valida contra as cotações da sessão
        $post_valor   = (float)($_POST['frete_valor'] ?? 0);
        $post_servico = (string)($_POST['frete_servico'] ?? '');
        $post_id      = (string)($_POST['frete_service_id'] ?? '');
        // ======= REGRAS: se é ENTREGA, precisa ter frete calculado e selecionado =======
        $temFreteSessao = !empty($_SESSION['frete']['cep']) && !empty($_SESSION['frete']['cotacoes']);

        if (strtoupper($post_servico) !== 'RETIRAR') {
    if (!$post_id) {
        fail_json_or_redirect(422, 'selecione_opcao_frete');
    }

    $match = null;

    // 1) tenta casar pelo ID com as cotações que estão na sessão
    if ($temFreteSessao) {
        foreach (($_SESSION['frete']['cotacoes'] ?? []) as $opt) {
            if ((string)($opt['service_id'] ?? '') === (string)$post_id) {
                $match = [
                    'price'        => (float)($opt['price'] ?? 0),
                    'service_name' => (string)($opt['service_name'] ?? '')
                ];
                break;
            }
        }
    }

    // 2) sessão sumiu? re-hidrata a partir do carrinho no DB
    if (!$match) {
        $stF = $pdo->prepare("
            SELECT frete_cep, frete_valor, frete_servico, frete_service_id, frete_cotacoes
              FROM carrinhos
             WHERE id = ?
             LIMIT 1
        ");
        $stF->execute([(int)$cart['id']]);
        $rowF = $stF->fetch(PDO::FETCH_ASSOC) ?: [];

        if (!empty($rowF) && (string)($rowF['frete_service_id'] ?? '') === (string)$post_id) {
            $match = [
                'price'        => (float)($rowF['frete_valor'] ?? 0),
                'service_name' => (string)($rowF['frete_servico'] ?? '')
            ];

            // reconstruir sessão para manter tudo consistente
            $_SESSION['frete'] = [
                'cep'       => (string)($rowF['frete_cep'] ?? ''),
                'cotacoes'  => [[
                    'service_id'    => (string)($rowF['frete_service_id'] ?? ''),
                    'service_name'  => $match['service_name'],
                    'price'         => $match['price'],
                    'delivery_time' => 0,
                ]],
                'escolhido' => [
                    'service_id'    => (string)($rowF['frete_service_id'] ?? ''),
                    'service_name'  => $match['service_name'],
                    'price'         => $match['price'],
                    'delivery_time' => 0,
                ],
            ];
        } else {
            // nada compatível: obrigar recálculo
            fail_json_or_redirect(422, 'calc_frete_obrigatorio');
        }
    }

    // 3) aplica valores
    $valor_frete  = (float)$match['price'];
    $nome_servico = (string)$match['service_name'];
    if ($valor_frete <= 0) {
        fail_json_or_redirect(422, 'frete_nao_pode_ser_zero');
    }
} else {
    $valor_frete  = 0.0;
    $nome_servico = 'RETIRAR';
}





        // Seguro do Frete (1,949%) só quando há frete (> 0)
        $seguro_frete = $valor_frete > 0 ? round($subtotal * 0.01949, 2) : 0.00;

        // Total do pedido (números, sem number_format)
        // Desconto já calculado ANTES deste ponto
        $total = round($subtotal - $desconto + $valor_frete + $seguro_frete, 2);


        if ($total <= 0) {
          throw new RuntimeException('Total inválido para pagamento.');
        }


        // Detalhes do pedido para salvar no banco
        $detalhes = "Cliente: {$nome}, Número: {$numero}";
        if ($complemento !== '') {
  $detalhes .= ", Complemento: {$complemento}";
}
        if (isset($_SESSION['frete'])) {
          $detalhes .= ", CEP: {$_SESSION['frete']['cep']}";
        }
        $detalhes .= ", Seguro do Frete: " . formatarPreco($seguro_frete);

// Cupom: sempre inicializa para evitar notice/undefined
$cupom_info  = $_SESSION['cupom'] ?? [];
$cupom_usado = !empty($cupom_info['id']);
$cupom_id    = $cupom_usado ? (int)$cupom_info['id'] : null;

// revendedor não dá desconto financeiro
$desconto = 0.0;
if ($cupom_usado && (($cupom_info['tipo'] ?? '') !== 'revendedor')) {
  $desconto = calcularDescontoDoCarrinho($subtotal);
}
// --- Cupom (resolver ID a partir do código se necessário)
$cupom_info  = $_SESSION['cupom'] ?? [];
$cupom_usado = false;
$cupom_id    = null;

if (!empty($cupom_info)) {
  if (!empty($cupom_info['id'])) {
    $cupom_id = (int)$cupom_info['id'];
    $cupom_usado = true;
  } elseif (!empty($cupom_info['codigo'])) {
    $st = $pdo->prepare("
      SELECT id
        FROM cupons
       WHERE codigo = :codigo
         AND ativo = 1
         AND (data_validade IS NULL OR data_validade >= CURDATE())
       LIMIT 1
    ");
    $st->execute([':codigo' => $cupom_info['codigo']]);
    $rowId = $st->fetchColumn();
    if ($rowId) {
      $cupom_id = (int)$rowId;
      $_SESSION['cupom']['id'] = $cupom_id; // memoriza para os próximos passos
      $cupom_usado = true;
    }
  }

  // Cupom de revendedor nunca dá desconto financeiro
  if (($cupom_info['tipo'] ?? '') === 'revendedor') {
    $desconto = 0.0;
  }
}

// 🔀 Daqui pra frente, a decisão está correta:
if ($cupom_usado) {
  // INSERT em vendas_cupom com :cupom_id
} else {
  // INSERT em vendas_semcupon
}

        try {
          // Iniciar transação
          $pdo->beginTransaction();

          // Salvar venda no banco de dados
          if ($cupom_usado) {
            // Salvar na tabela Vendas_Cupom
            $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
            // gere um token único para esta ordem
            $orderToken = bin2hex(random_bytes(16)); // 32 chars
            $_SESSION['order_token'] = $orderToken;

            $stmt = $pdo->prepare("
  INSERT INTO vendas_cupom
    (user_id, cupom_id, valor_venda, detalhes, status, frete_valor, frete_servico, order_token)
  VALUES
    (:user_id, :cupom_id, :valor_venda, :detalhes, 'pendente', :frete_valor, :frete_servico, :order_token)
");
            $stmt->bindValue(':order_token', $orderToken);

            $stmt->bindValue(':user_id', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':cupom_id', $cupom_id, $cupom_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':valor_venda', $total);
            $stmt->bindValue(':detalhes', $detalhes);
            $stmt->bindValue(':frete_valor', (float)$valor_frete);
            $stmt->bindValue(':frete_servico', (string)$nome_servico);
            $stmt->execute();



            $venda_id = (int)$pdo->lastInsertId();

          $tic = $pdo->prepare("
  INSERT INTO vendas_cupom_itens
    (venda_cupom_id, produto_id, modificacao_id, tamanho, quantidade, preco_unitario)
  VALUES
    (:venda_id, :produto_id, :modificacao_id, :tamanho, :quantidade, :preco_unitario)
");


            foreach ($itens_carrinho as $item) {
              $produtoId = (int)$item['produto']['id'];
              $modId     = (int)($item['modificacao']['id'] ?? 0);
              $size = (string)($item['modificacao']['tamanho'] ?? '');
if ($size === '') {
  $tic->bindValue(':tamanho', null, PDO::PARAM_NULL);   // Único/sem tamanho -> NULL
} else {
  $tic->bindValue(':tamanho', $size, PDO::PARAM_STR);   // ex.: "P", "M", "G"
}

              $qtd       = (int)$item['quantidade'];
              $preco     = (float)$item['produto']['preco'];

              $tic->bindValue(':venda_id',       $venda_id,  PDO::PARAM_INT);
              $tic->bindValue(':produto_id',     $produtoId, PDO::PARAM_INT);
              $tic->bindValue(':quantidade',     $qtd,       PDO::PARAM_INT);
              $tic->bindValue(':preco_unitario', $preco);

             if ($modId > 0) {
  $tic->bindValue(':modificacao_id', $modId, PDO::PARAM_INT);
} 
else {
  $tic->bindValue(':modificacao_id', null, PDO::PARAM_NULL);
}

              $tic->execute();
            }
          } else {
            // Salvar na tabela Vendas_SemCupon
            $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

            $orderToken = bin2hex(random_bytes(16));
            $_SESSION['order_token'] = $orderToken;

            $stmt = $pdo->prepare("
  INSERT INTO vendas_semcupon
    (user_id, valor_venda, detalhes, status, frete_valor, frete_servico, order_token)
  VALUES
    (:user_id, :valor_venda, :detalhes, 'pendente', :frete_valor, :frete_servico, :order_token)
");
            $stmt->bindValue(':order_token', $orderToken);

            $stmt->bindValue(':user_id', $userId, $userId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmt->bindValue(':valor_venda', $total);
            $stmt->bindValue(':detalhes', $detalhes);
            $stmt->bindValue(':frete_valor', (float)$valor_frete);
            $stmt->bindValue(':frete_servico', (string)$nome_servico);
            $stmt->execute();


            $venda_id = (int)$pdo->lastInsertId();

            $sti = $pdo->prepare("
  INSERT INTO vendas_semcupon_itens
    (venda_semcupom_id, produto_id, modificacao_id, quantidade, preco_unitario)
  VALUES
    (:venda_id, :produto_id, :modificacao_id, :quantidade, :preco_unitario)
");

            foreach ($itens_carrinho as $item) {
              $produtoId = (int)$item['produto']['id'];
              $modId     = (int)($item['modificacao']['id'] ?? 0);
              $qtd       = (int)$item['quantidade'];
              $preco     = (float)$item['produto']['preco'];

              $sti->bindValue(':venda_id',       $venda_id,  PDO::PARAM_INT);
              $sti->bindValue(':produto_id',     $produtoId, PDO::PARAM_INT);
              $sti->bindValue(':quantidade',     $qtd,       PDO::PARAM_INT);
              $sti->bindValue(':preco_unitario', $preco);

  if ($modId > 0) {
  $sti->bindValue(':modificacao_id', $modId, PDO::PARAM_INT);
} else {
  $sti->bindValue(':modificacao_id', null, PDO::PARAM_NULL);
}

              $sti->execute();
            }
          }

          // Confirmar transação
          $pdo->commit();
          // === Integração Mercado Pago (retorno JSON para abrir o Brick) ===
          // === Integração Mercado Pago (retorno JSON para abrir o Brick) ===
          // === Integração Mercado Pago (retorno JSON para abrir o Brick) ===
          if (isset($_POST['mp_json']) && $_POST['mp_json'] === '1') {
            header('Content-Type: application/json; charset=utf-8');

            // Garantir que todos os valores sejam numéricos e válidos
            $total_mp = (float)$total; // já está arredondado em 2 casas

            // Validar valor mínimo do Mercado Pago
            if ($total_mp < 0.5) {
              http_response_code(400);
              echo json_encode([
                'ok' => false,
                'error' => 'Valor muito baixo para processamento',
                'total' => $total_mp
              ]);
              exit;
            }

            echo json_encode([
            'ok'          => true,
            'venda_id'    => (int)$venda_id,
            'venda_tipo'  => $cupom_usado ? 'cupom' : 'semcupom',
            'total'       => (float)$total_mp,
            'payer_email' => $userEmail,
            'order_token' => $orderToken,
            'debug'       => [
              'tem_cupom'  => $cupom_usado,
              'tipo_cupom' => $cupom_info['tipo'] ?? 'nenhum',
              'subtotal'   => $subtotal,
              'frete'      => $valor_frete,
              'seguro'     => $seguro_frete,
            ],
          ], JSON_UNESCAPED_UNICODE);
            exit;
          }

          // Construir a mensagem para WhatsApp
          $mensagem = "🛍️ *NOVO PEDIDO* 🛍️\n\n";
          $mensagem .= "*Dados do Cliente:*\n";
          $mensagem .= "Nome: {$nome}\n\n";

          $mensagem .= "*Endereço de Entrega:*\n";
          $mensagem .= "Número: {$numero}\n";
          if (isset($_SESSION['frete'])) {
            $mensagem .= "CEP: {$_SESSION['frete']['cep']}\n\n";
          }

          $mensagem .= "*Itens do Pedido:*\n";
          foreach ($itens_carrinho as $item) {
            $mensagem .= "• {$item['produto']['nome']} x{$item['quantidade']} = " . formatarPreco($item['subtotal']) . "\n";

            if ($item['modificacao']) {
              if (!empty($item['modificacao']['cor'])) {
                $mensagem .= "  - Cor: {$item['modificacao']['cor']}\n";
              }
              if (!empty($item['modificacao']['tamanho'])) {
                $mensagem .= "  - Tamanho: {$item['modificacao']['tamanho']}\n";
              }
            }
          }

          $mensagem .= "\n*Resumo do Pedido:*\n";
          $mensagem .= "Subtotal: " . formatarPreco($subtotal) . "\n";
          $mensagem .= "Seguro do Frete (1,949%): " . formatarPreco($seguro_frete) . "\n";

          if ($desconto > 0 && !empty($cupom_info)) {
            $mensagem .= "Cupom: " . ($cupom_info['codigo'] ?? '') . "\n";
            $mensagem .= "Desconto: -" . formatarPreco($desconto) . "\n";
          }


          if ($valor_frete > 0) {
            $mensagem .= "Frete: " . formatarPreco($valor_frete) . "\n";
          }

          $mensagem .= "*TOTAL: " . formatarPreco($total) . "*\n\n";

          $mensagem .= "ID do Pedido: #" . $venda_id . "\n\n";
          $mensagem .= "Obrigado pela sua compra! 💎";

          // Limpar o carrinho
          $_SESSION['carrinho'] = [];
          // após concluir o pedido (em ambos os fluxos)
          $cart = cart_get_or_create($pdo, $_SESSION['user_id'] ?? null);
          if (!empty($cart['id'])) {
            $pdo->prepare("DELETE FROM carrinho_itens WHERE carrinho_id = ?")->execute([(int)$cart['id']]);
          }


          // Redirecionar para WhatsApp
          $whatsapp_link = 'https://wa.me/' . $WHATSAPP_LOJA . '?text=' . rawurlencode($mensagem);
          header("Location: {$whatsapp_link}");
          exit;
        }  catch (Throwable $e) {
  if ($pdo->inTransaction()) { $pdo->rollBack(); }
  if (!empty($_POST['mp_json'])) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'ok'    => false,
      'error' => 'server_exception',
      'diag'  => [
        'msg'       => $e->getMessage(),
        'file'      => $e->getFile(),
        'line'      => $e->getLine(),
        'code'      => $e->getCode(),
        // útil p/ saber o que estava sendo salvo
        'cupom'     => ['usado'=>$cupom_usado, 'id'=>$cupom_id, 'tipo'=>$cupom_info['tipo'] ?? null],
        'pedido'    => ['subtotal'=>$subtotal, 'frete'=>$valor_frete ?? null, 'total'=>$total ?? null],
      ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
  }
  $_SESSION['erro_pedido'] = 'Erro ao processar pedido.';
}
      }
    }
    // === Registrar pedido e redirecionar para WhatsApp (retirada) ===
  else if ($acao === 'registrar_pedido_whatsapp') {
  try {
    $cartLocal = $cart ?? cart_get_or_create($pdo, $_SESSION['user_id'] ?? null);
    $rows = cart_list_items($pdo, (int)($cartLocal['id'] ?? 0));

    $itens_carrinho = [];
    foreach ($rows as $r) {
      $preco = (float)($r['preco_unitario'] ?? $r['preco_catalogo'] ?? 0);
      $qtd   = (int)$r['quantidade'];
      $itens_carrinho[] = [
        'produto'     => ['id' => (int)$r['produto_id'], 'nome' => $r['produto_nome'] ?? 'Produto', 'preco' => $preco],
        'modificacao' => ['id' => (int)$r['modificacao_id'], 'tamanho' => $r['tamanho'] ?? null, 'cor' => $r['cor'] ?? null, 'material' => $r['material'] ?? null],
        'quantidade'  => $qtd,
        'subtotal'    => $preco * $qtd,
      ];
    }
    if (empty($itens_carrinho)) throw new RuntimeException('Carrinho vazio.');

    $subtotal    = array_sum(array_map(fn($i) => $i['subtotal'], $itens_carrinho));
    $valor_frete = 0.0;
    $total       = max(0, $subtotal);

    // — cupom (resolve id; revendedor não muda preço)
    $cupom_info  = $_SESSION['cupom'] ?? [];
    $cupom_usado = false;
    $cupom_id    = null;
    if (!empty($cupom_info)) {
      if (!empty($cupom_info['id'])) {
        $cupom_id = (int)$cupom_info['id'];
        $cupom_usado = true;
      } elseif (!empty($cupom_info['codigo'])) {
        $st = $pdo->prepare("SELECT id FROM cupons WHERE codigo=:c AND ativo=1 AND (data_validade IS NULL OR data_validade>=CURDATE()) LIMIT 1");
        $st->execute([':c' => $cupom_info['codigo']]);
        if ($id = $st->fetchColumn()) { $cupom_id = (int)$id; $_SESSION['cupom']['id']=$cupom_id; $cupom_usado=true; }
      }
    }

    $userId   = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $detalhes = "Retirada na Loja; Email: " . ($userEmail ?: '—');

    $pdo->beginTransaction();

    if ($cupom_usado) {
      $stmt = $pdo->prepare("
        INSERT INTO vendas_cupom (user_id, cupom_id, valor_venda, detalhes, status, frete_valor, frete_servico)
        VALUES (:user_id, :cupom_id, :valor_venda, :detalhes, 'pendente', 0, 'RETIRAR')
      ");
      $stmt->execute([
        ':user_id'     => $userId,
        ':cupom_id'    => $cupom_id,
        ':valor_venda' => $total,
        ':detalhes'    => $detalhes,
      ]);
      $venda_id = (int)$pdo->lastInsertId();

      $tic = $pdo->prepare("
        INSERT INTO vendas_cupom_itens (venda_cupom_id, produto_id, modificacao_id, tamanho, quantidade, preco_unitario)
        VALUES (:venda_id, :produto_id, :modificacao_id, :tamanho, :quantidade, :preco_unitario)
      ");
      foreach ($itens_carrinho as $item) {
        $tic->bindValue(':venda_id',       $venda_id,  PDO::PARAM_INT);
        $tic->bindValue(':produto_id',     (int)$item['produto']['id'], PDO::PARAM_INT);
        $tic->bindValue(':quantidade',     (int)$item['quantidade'],    PDO::PARAM_INT);
        $tic->bindValue(':preco_unitario', (float)$item['produto']['preco']);
        $modId = (int)($item['modificacao']['id'] ?? 0);
        $tam   = (string)($item['modificacao']['tamanho'] ?? '');
        $modId > 0 ? $tic->bindValue(':modificacao_id', $modId, PDO::PARAM_INT)
                   : $tic->bindValue(':modificacao_id', null,   PDO::PARAM_NULL);
        $tam === '' ? $tic->bindValue(':tamanho', null, PDO::PARAM_NULL)
                    : $tic->bindValue(':tamanho', $tam, PDO::PARAM_STR);
        $tic->execute();
      }
    } else {
      $stmt = $pdo->prepare("
        INSERT INTO vendas_semcupon (user_id, valor_venda, detalhes, status, frete_valor, frete_servico)
        VALUES (:user_id, :valor_venda, :detalhes, 'pendente', 0, 'RETIRAR')
      ");
      $stmt->execute([
        ':user_id'     => $userId,
        ':valor_venda' => $total,
        ':detalhes'    => $detalhes,
      ]);
      $venda_id = (int)$pdo->lastInsertId();

      $sti = $pdo->prepare("
        INSERT INTO vendas_semcupon_itens (venda_semcupom_id, produto_id, modificacao_id, tamanho, quantidade, preco_unitario)
        VALUES (:venda_id, :produto_id, :modificacao_id, :tamanho, :quantidade, :preco_unitario)
      ");
      foreach ($itens_carrinho as $item) {
        $sti->bindValue(':venda_id',       $venda_id,  PDO::PARAM_INT);
        $sti->bindValue(':produto_id',     (int)$item['produto']['id'], PDO::PARAM_INT);
        $sti->bindValue(':quantidade',     (int)$item['quantidade'],    PDO::PARAM_INT);
        $sti->bindValue(':preco_unitario', (float)$item['produto']['preco']);
        $modId = (int)($item['modificacao']['id'] ?? 0);
        $tam   = (string)($item['modificacao']['tamanho'] ?? '');
        $modId > 0 ? $sti->bindValue(':modificacao_id', $modId, PDO::PARAM_INT)
                   : $sti->bindValue(':modificacao_id', null,   PDO::PARAM_NULL);
        $tam === '' ? $sti->bindValue(':tamanho', null, PDO::PARAM_NULL)
                    : $sti->bindValue(':tamanho', $tam, PDO::PARAM_STR);
        $sti->execute();
      }
    }

    $pdo->commit();

   // limpar carrinho
        $_SESSION['carrinho'] = [];
        if (!empty($cartLocal['id'])) {
          $pdo->prepare("DELETE FROM carrinho_itens WHERE carrinho_id = ?")
              ->execute([(int)$cartLocal['id']]);
        }
        
        // 🔹 zera frete (DB + sessão) para não reidratar frete antigo ao voltar
        if (!empty($cartLocal['id'])) {
          if (function_exists('zerarFrete')) {
            zerarFrete($pdo, (int)$cartLocal['id']);
          } else {
            $pdo->prepare("
              UPDATE carrinhos
                 SET frete_cep=NULL,
                     frete_valor=0,
                     frete_servico=NULL,
                     frete_service_id=NULL,
                     frete_cotacoes=NULL
               WHERE id=?
            ")->execute([(int)$cartLocal['id']]);
            unset($_SESSION['frete']);
          }
        }
        
        // ✅ neste fluxo (WhatsApp), o cupom deve sair também
        unset($_SESSION['cupom']);


    // mensagem WA
    $mensagem  = "🛍️ *NOVO PEDIDO* 🛍️\n\n*Retirada na loja*\n";
    $mensagem .= "E-mail: " . ($userEmail ?: '—') . "\n";
    if (!empty($cupom_usado)) $mensagem .= "Revendedor: " . ($cupom_info['codigo'] ?? '') . "\n";
    $mensagem .= "\n*Itens do Pedido:*\n";
    foreach ($itens_carrinho as $item) {
      $mensagem .= "• {$item['produto']['nome']} x{$item['quantidade']} = " . formatarPreco($item['subtotal']) . "\n";
      if ($item['modificacao']) {
        if (!empty($item['modificacao']['cor']))     $mensagem .= "  - Cor: {$item['modificacao']['cor']}\n";
        if (!empty($item['modificacao']['tamanho'])) $mensagem .= "  - Tamanho: {$item['modificacao']['tamanho']}\n";
      }
    }
    $mensagem .= "\n*TOTAL (retirada):* " . formatarPreco($total) . "\n";
    $mensagem .= "ID do Pedido: #{$venda_id}";

    $whatsapp_link = 'https://wa.me/' . $WHATSAPP_LOJA . '?text=' . rawurlencode($mensagem);
    header("Location: {$whatsapp_link}");
    exit;

  } catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['erro_pedido'] = 'Erro ao registrar pedido via WhatsApp: ' . $e->getMessage();
    header('Location: carrinho.php');
    exit;
  }
}



    // Redirecionar para evitar reenvio do formulário
    header('Location: carrinho.php');
    exit;
  }
}

// Obter itens do carrinho vindos do DB (fonte única)
// Usa o carrinho já aberto lá em cima: $cart = cart_get_or_create(...)

$rows = cart_list_items($pdo, (int)$cart['id']);

$itens_carrinho = [];
$subtotal       = 0.0;
$desconto_auto  = 0.0;

foreach ($rows as $r) {
  $itemId = (int)($r['item_id'] ?? $r['id'] ?? 0);
  if ($itemId <= 0) continue;

  $produtoId = (int)$r['produto_id'];
  $modId     = (int)$r['modificacao_id'];
  $qtd       = (int)($r['quantidade'] ?? 1);

  $base = getPrecoBase($pdo, $produtoId, $modId);
  $unit = (isset($r['preco_unitario']) && $r['preco_unitario'] !== null) ? (float)$r['preco_unitario'] : $base;

  $desconto_auto += max(0, $base - $unit) * $qtd;

  $linhaSubtotal = $unit * $qtd;
  $subtotal     += $linhaSubtotal;

  // ✅ chave = ID real do carrinho_itens
  $itens_carrinho[$itemId] = [
    'item_id' => $itemId,
    'produto' => [
      'id'    => $produtoId,
      'nome'  => $r['produto_nome'] ?? 'Produto',
      'preco' => $unit,
    ],
    'modificacao' => [
      'id'       => $modId,
      'tamanho'  => $r['tamanho']  ?? null,
      'cor'      => $r['cor']      ?? null,
      'material' => $r['material'] ?? null,
    ],
    'quantidade' => $qtd,
    'subtotal'   => $linhaSubtotal,
    'imagem'     => $r['imagem_principal'] ?? '/assets/img/placeholder.png',
  ];
}

$desconto_auto = round($desconto_auto, 2);



// Inicializa frete para evitar undefined
if (empty($itens_carrinho) || $subtotal <= 0) {
  unset($_SESSION['frete']);
  $valor_frete = 0.0;
} else {
  $valor_frete = (float)($_SESSION['frete']['escolhido']['price'] ?? 0);
}


// Verificar se há cupom aplicado
$desconto   = calcularDescontoDoCarrinho($subtotal);
$cupom_info = $_SESSION['cupom'] ?? null;





// === Link para "Retirar na loja" via WhatsApp ===
// === Link para "Retirar na loja" via WhatsApp ===
$total_sem_frete = max(0, $subtotal - $desconto);

// tenta reaproveitar número da casa salvo no fluxo de entrega, se existir
$numeroCasa = $_SESSION['endereco']['numero'] ?? '';

// Mensagem COMPLETA e padronizada
$mensagemRetirar  = "🛍️ *Pedido para Retirada na Loja* 🛍️\n\n";
$mensagemRetirar .= "*Cliente:* " . ($userName  ?: '—') . "\n";
$mensagemRetirar .= "*E-mail:* "  . ($userEmail ?: '—') . "\n";
if ($numeroCasa !== '') {
  $mensagemRetirar .= "*Número da casa:* {$numeroCasa}\n";
}
$mensagemRetirar .= "\n*Itens do pedido:*\n";
foreach ($itens_carrinho as $item) {
  $linha = "• {$item['produto']['nome']} x{$item['quantidade']} = " . formatarPreco($item['subtotal']);
  $det = [];
  if (!empty($item['modificacao']['cor']))     $det[] = "Cor: {$item['modificacao']['cor']}";
  if (!empty($item['modificacao']['tamanho'])) $det[] = "Tam: {$item['modificacao']['tamanho']}";
  if (!empty($item['modificacao']['material'])) $det[] = "Mat: {$item['modificacao']['material']}";
  if ($det) $linha .= " (" . implode(' · ', $det) . ")";
  $mensagemRetirar .= $linha . "\n";
}
$mensagemRetirar .= "\n*TOTAL (retirada):* " . formatarPreco($total_sem_frete) . "\n\n";
$mensagemRetirar .= "Poderiam, por favor, me informar *os dias e horários disponíveis* para eu buscar na loja?\nObrigado! 🙏";

// Link padrão (desktop e mobile) usando o número único da loja
$linkWhatsAppRetirar = 'https://wa.me/' . $WHATSAPP_LOJA . '?text=' . rawurlencode($mensagemRetirar);


// Título da página
$titulo_pagina = "Carrinho de Compras";
$cepAtual = $_SESSION['frete']['cep'] ?? '';
// percentual do desconto ativo (promoção da tabela descontos)
$descAtivo = getDescontoAtivo($pdo);
$pctDesconto = $descAtivo ? (float)$descAtivo['percentual'] : 0.0;

// se vier 0.10 em vez de 10
if ($pctDesconto > 0 && $pctDesconto <= 1) $pctDesconto *= 100;

// Incluir cabeçalho
require_once 'includes/header.php';
$total = $subtotal - $desconto + $valor_frete;


// 👉 NOVO: constrói $cotacoes para a UI a partir da sessão
$listaCotacoes = $_SESSION['frete']['cotacoes'] ?? [];
$cotacoes = array_map(function ($o) {
  return [
    'id'      => (string)($o['service_id'] ?? ''),
    'servico' => (string)($o['service_name'] ?? (($o['company'] ?? '') . ' ' . ($o['code'] ?? ''))),
    'prazo'   => isset($o['delivery_time']) && $o['delivery_time'] !== ''
      ? ($o['delivery_time'] . ' dias úteis') : '',
    'valor'   => (float)($o['price'] ?? 0),
  ];
}, $listaCotacoes);
?>

<!-- Estilos específicos para o carrinho -->
<style>
  /* Estilos gerais do carrinho */
  .cart-section {
    padding: 60px 0;
    background-color: #f8f9fa;
    min-height: 80vh;
  }

  .cart-title {
    font-size: 2.5rem;
    font-weight: 800;
    margin-bottom: 1.5rem;
    color: #212529;
    position: relative;
    display: inline-block;
  }

  .cart-title:after {
    content: '';
    position: absolute;
    bottom: -10px;
    left: 0;
    width: 80px;
    height: 4px;
    background: linear-gradient(90deg, #7952b3 0%, #a17fe0 100%);
    border-radius: 2px;
  }

  .cart-container {
    background-color: #fff;
    border-radius: 16px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
    overflow: hidden;
    transition: all 0.3s ease;
  }

  .cart-container:hover {
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
  }

  /* Tabela de itens */
  .cart-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
  }

  .cart-table th {
    background-color: #f8f9fa;
    padding: 18px 20px;
    font-weight: 600;
    color: #495057;
    text-align: left;
    border-bottom: 1px solid #e9ecef;
    font-size: 0.95rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }

  .cart-table td {
    padding: 25px 20px;
    vertical-align: middle;
    border-bottom: 1px solid #e9ecef;
  }

  .cart-table tr:last-child td {
    border-bottom: none;
  }

  .cart-table tr {
    transition: all 0.2s ease;
  }

  .cart-table tr:hover {
    background-color: #f8f9fa;
  }

  .cart-product-img {
    width: 90px;
    height: 90px;
    object-fit: cover;
    border-radius: 12px;
    background-color: #f8f9fa;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    transition: all 0.3s ease;
  }

  .cart-product-img:hover {
    transform: scale(1.05);
  }

  .cart-product-info {
    padding-left: 15px;
  }

  .cart-product-name {
    font-weight: 700;
    font-size: 1.1rem;
    margin-bottom: 8px;
    color: #212529;
  }

  .cart-product-name a {
    color: #212529;
    text-decoration: none;
    transition: color 0.2s;
    position: relative;
    display: inline-block;
  }

  .cart-product-name a:after {
    content: '';
    position: absolute;
    width: 0;
    height: 2px;
    bottom: -2px;
    left: 0;
    background-color: #7952b3;
    transition: width 0.3s ease;
  }

  .cart-product-name a:hover {
    color: #7952b3;
  }

  .cart-product-name a:hover:after {
    width: 100%;
  }

  .cart-product-variant {
    color: #6c757d;
    font-size: 0.9rem;
    margin-bottom: 5px;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
  }

  .cart-product-variant span {
    background-color: #f8f9fa;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.8rem;
    display: inline-flex;
    align-items: center;
  }

  .cart-product-variant span i {
    margin-right: 5px;
    font-size: 0.7rem;
  }

  .cart-product-price {
    font-weight: 700;
    color: #7952b3;
    font-size: 1.1rem;
  }

  .cart-quantity-control {
    display: flex;
    align-items: center;
    max-width: 120px;
    border: 2px solid #e9ecef;
    border-radius: 30px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    transition: all 0.3s ease;
  }

  .cart-quantity-control:hover {
    border-color: #7952b3;
  }

  .cart-quantity-btn {
    width: 36px;
    height: 36px;
    background-color: #f8f9fa;
    border: none;
    color: #495057;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .cart-quantity-btn:hover {
    background-color: #7952b3;
    color: white;
  }

  .cart-quantity-input {
    width: 48px;
    height: 36px;
    border: none;
    text-align: center;
    font-weight: 600;
    color: #212529;
    background-color: white;
  }

  .cart-quantity-input:focus {
    outline: none;
  }

  .cart-subtotal {
    font-weight: 700;
    color: #7952b3;
    font-size: 1.1rem;
  }

  .cart-remove-btn {
    background: none;
    border: none;
    color: #dc3545;
    cursor: pointer;
    transition: all 0.3s;
    font-size: 1.2rem;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .cart-remove-btn:hover {
    background-color: #dc3545;
    color: white;
    transform: rotate(90deg);
  }

  /* Resumo do pedido */
  .order-summary {
    background-color: #fff;
    border-radius: 16px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
    padding: 30px;
    position: sticky;
    top: 20px;
    transition: all 0.3s ease;
  }

  .order-summary:hover {
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
  }

  .order-summary-title {
    font-size: 1.5rem;
    font-weight: 800;
    margin-bottom: 1.8rem;
    color: #212529;
    position: relative;
    display: inline-block;
  }

  .order-summary-title:after {
    content: '';
    position: absolute;
    bottom: -10px;
    left: 0;
    width: 50px;
    height: 3px;
    background: linear-gradient(90deg, #7952b3 0%, #a17fe0 100%);
    border-radius: 2px;
  }

  .order-summary-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid #e9ecef;
  }

  .order-summary-row:last-of-type {
    border-bottom: none;
  }

  .order-summary-label {
    color: #6c757d;
    font-weight: 500;
    font-size: 1rem;
  }

  .order-summary-value {
    font-weight: 700;
    color: #212529;
    font-size: 1rem;
  }

  .order-total-row {
    display: flex;
    justify-content: space-between;
    margin-top: 20px;
    padding-top: 20px;
    border-top: 2px solid #e9ecef;
  }

  .order-total-label {
    font-weight: 800;
    font-size: 1.3rem;
    color: #212529;
  }

  .order-total-value {
    font-weight: 800;
    font-size: 1.3rem;
    color: #7952b3;
    background: linear-gradient(90deg, #7952b3 0%, #a17fe0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
  }

  /* Cupom e frete */
  .coupon-section,
  .shipping-section {
    margin-top: 30px;
    padding-top: 25px;
    border-top: 1px solid #e9ecef;
  }

  .coupon-title,
  .shipping-title {
    font-weight: 700;
    margin-bottom: 15px;
    color: #212529;
    font-size: 1.1rem;
    display: flex;
    align-items: center;
  }

  .coupon-title i,
  .shipping-title i {
    margin-right: 8px;
    color: #7952b3;
  }

  .coupon-form,
  .shipping-form {
    display: flex;
    margin-bottom: 15px;
  }

  .coupon-input,
  .shipping-input {
    flex-grow: 1;
    border: 2px solid #e9ecef;
    border-radius: 30px 0 0 30px;
    padding: 12px 20px;
    font-size: 0.95rem;
    transition: all 0.3s ease;
  }

  .coupon-input:focus,
  .shipping-input:focus {
    outline: none;
    border-color: #7952b3;
    box-shadow: 0 0 0 0.2rem rgba(121, 82, 179, 0.25);
  }

  .coupon-btn,
  .shipping-btn {
    background: linear-gradient(90deg, #7952b3 0%, #a17fe0 100%);
    color: white;
    border: none;
    border-radius: 0 30px 30px 0;
    padding: 12px 25px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .coupon-btn:hover,
  .shipping-btn:hover {
    background: linear-gradient(90deg, #6741a2 0%, #8f6ed5 100%);
    transform: translateX(3px);
  }

  .coupon-applied {
    background-color: #e8f5e9;
    border-left: 4px solid #4caf50;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
  }

  .coupon-applied:hover {
    box-shadow: 0 5px 15px rgba(76, 175, 80, 0.2);
  }

  .coupon-code {
    font-weight: 700;
    color: #2e7d32;
    margin-bottom: 5px;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .coupon-discount {
    color: #388e3c;
    font-size: 0.9rem;
  }

  .coupon-remove {
    color: #e53935;
    background: none;
    border: none;
    padding: 0;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
  }

  .coupon-remove i {
    margin-right: 5px;
  }

  .coupon-remove:hover {
    color: #c62828;
    transform: scale(1.05);
  }

  .shipping-result {
    background-color: #e3f2fd;
    border-left: 4px solid #2196f3;
    border-radius: 8px;
    padding: 15px;
    margin-top: 15px;
    transition: all 0.3s ease;
  }

  .shipping-result:hover {
    box-shadow: 0 5px 15px rgba(33, 150, 243, 0.2);
  }

  .shipping-value {
    font-weight: 700;
    color: #1565c0;
  }

  /* Botões de ação */
  .cart-actions {
    display: flex;
    justify-content: space-between;
    margin-top: 30px;
    padding: 20px;
  }

  .btn-continue-shopping {
    background-color: transparent;
    color: #6c757d;
    border: 2px solid #dee2e6;
    border-radius: 30px;
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
  }

  .btn-continue-shopping i {
    margin-right: 8px;
  }

  .btn-continue-shopping:hover {
    background-color: #f8f9fa;
    color: #495057;
    border-color: #adb5bd;
    transform: translateX(-5px);
  }

  .btn-update-cart {
    background-color: #6c757d;
    color: white;
    border: none;
    border-radius: 30px;
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
  }

  .btn-update-cart i {
    margin-right: 8px;
  }

  .btn-update-cart:hover {
    background-color: #5a6268;
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(108, 117, 125, 0.3);
  }

  .btn-clear-cart {
    background-color: transparent;
    color: #dc3545;
    border: 2px solid #dc3545;
    border-radius: 30px;
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
  }

  .btn-clear-cart i {
    margin-right: 8px;
  }

  .btn-clear-cart:hover {
    background-color: #dc3545;
    color: white;
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(220, 53, 69, 0.3);
  }

  .btn-checkout {
    background: linear-gradient(90deg, #7952b3 0%, #a17fe0 100%);
    color: white;
    border: none;
    border-radius: 30px;
    padding: 16px 30px;
    font-weight: 700;
    font-size: 1.1rem;
    width: 100%;
    margin-top: 25px;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    overflow: hidden;
    z-index: 1;
  }

  .btn-checkout:before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 0;
    height: 100%;
    background: linear-gradient(90deg, #6741a2 0%, #8f6ed5 100%);
    transition: all 0.5s ease;
    z-index: -1;
  }

  .btn-checkout:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 20px rgba(121, 82, 179, 0.3);
  }

  .btn-checkout:hover:before {
    width: 100%;
  }

  .btn-checkout i {
    margin-right: 10px;
    font-size: 1.2rem;
  }

  /* Carrinho vazio */
  .empty-cart {
    text-align: center;
    padding: 80px 0;
  }

  .empty-cart-icon {
    font-size: 6rem;
    color: #dee2e6;
    margin-bottom: 30px;
    animation: float 3s ease-in-out infinite;
  }

  @keyframes float {
    0% {
      transform: translateY(0px);
    }

    50% {
      transform: translateY(-15px);
    }

    100% {
      transform: translateY(0px);
    }
  }

  .empty-cart-title {
    font-size: 2.2rem;
    font-weight: 800;
    color: #343a40;
    margin-bottom: 20px;
  }

  .empty-cart-message {
    font-size: 1.2rem;
    color: #6c757d;
    margin-bottom: 40px;
    max-width: 500px;
    margin-left: auto;
    margin-right: auto;
  }

  .btn-shop-now {
    background: linear-gradient(90deg, #7952b3 0%, #a17fe0 100%);
    color: white;
    border: none;
    border-radius: 30px;
    padding: 15px 35px;
    font-weight: 600;
    font-size: 1.1rem;
    transition: all 0.3s ease;
    display: inline-flex;
    align-items: center;
    position: relative;
    overflow: hidden;
    z-index: 1;
  }

  .btn-shop-now:before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 0;
    height: 100%;
    background: linear-gradient(90deg, #6741a2 0%, #8f6ed5 100%);
    transition: all 0.5s ease;
    z-index: -1;
  }

  .btn-shop-now:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 20px rgba(121, 82, 179, 0.3);
    color: white;
    text-decoration: none;
  }

  .btn-shop-now:hover:before {
    width: 100%;
  }

  .btn-shop-now i {
    margin-right: 10px;
  }

  /* Responsividade */
  @media (max-width: 991.98px) {
    .order-summary {
      margin-top: 30px;
      position: static;
    }
  }

  @media (max-width: 767.98px) {
    .cart-section {
      padding: 40px 0;
    }

    .cart-title {
      font-size: 2rem;
    }

    .cart-table {
      display: block;
      overflow-x: auto;
    }

    .cart-actions {
      flex-direction: column;
      gap: 15px;
    }

    .cart-actions a,
    .cart-actions button,
    .cart-actions form {
      width: 100%;
    }

    .empty-cart-title {
      font-size: 1.8rem;
    }

    .empty-cart-message {
      font-size: 1rem;
    }
  }

  /* Modal simples */
  .simple-modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0, 0, 0, 0.6);
    z-index: 1000;
    overflow: auto;
    backdrop-filter: blur(5px);
    animation: fadeIn 0.3s ease;
  }

  @keyframes fadeIn {
    from {
      opacity: 0;
    }

    to {
      opacity: 1;
    }
  }

  .simple-modal-content {
    background-color: #fff;
    margin: 10% auto;
    padding: 30px;
    border-radius: 16px;
    max-width: 500px;
    box-shadow: 0 15px 50px rgba(0, 0, 0, 0.2);
    transform: translateY(20px);
    animation: slideUp 0.4s ease forwards;
  }

  @keyframes slideUp {
    to {
      transform: translateY(0);
    }
  }

  .simple-modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 25px;
  }

  .simple-modal-title {
    font-size: 1.6rem;
    font-weight: 700;
    color: #212529;
  }

  .simple-modal-close {
    font-size: 1.8rem;
    color: #adb5bd;
    cursor: pointer;
    background: none;
    border: none;
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.3s ease;
  }

  .simple-modal-close:hover {
    color: #212529;
    background-color: #f8f9fa;
    transform: rotate(90deg);
  }

  .simple-modal-body {
    margin-bottom: 25px;
  }

  .simple-modal-footer {
    display: flex;
    justify-content: flex-end;
    gap: 15px;
  }

  .simple-modal-btn {
    padding: 12px 25px;
    border-radius: 30px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .simple-modal-btn-secondary {
    background-color: #f8f9fa;
    color: #495057;
    border: 2px solid #dee2e6;
  }

  .simple-modal-btn-secondary:hover {
    background-color: #e9ecef;
    border-color: #ced4da;
  }

  .simple-modal-btn-primary {
    background: linear-gradient(90deg, #7952b3 0%, #a17fe0 100%);
    color: white;
    border: none;
  }

  .simple-modal-btn-primary:hover {
    background: linear-gradient(90deg, #6741a2 0%, #8f6ed5 100%);
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(121, 82, 179, 0.3);
  }

  .simple-form-group {
    margin-bottom: 20px;
  }

  .simple-form-label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #212529;
  }

  .btn-dados-incorretos {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    padding: 8px 12px;
    border-radius: 8px;
    border: 1px solid #e5e7eb;
    background: #fff;
    color: #6b7280;
    font-weight: 600;
    cursor: pointer;
    transition: background .15s ease, color .15s ease, border-color .15s ease;
  }

  .btn-dados-incorretos:hover {
    background: #f9fafb;
    color: #111827;
    border-color: #d1d5db;
  }

  .simple-form-input {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #dee2e6;
    border-radius: 8px;
    font-size: 1rem;
    transition: all 0.3s ease;
  }

  .simple-form-input:focus {
    outline: none;
    border-color: #7952b3;
    box-shadow: 0 0 0 0.2rem rgba(121, 82, 179, 0.25);
  }

  /* Alertas personalizados */
  .alert {
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 20px;
    border: none;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
  }

  .alert-danger {
    background-color: #ffebee;
    color: #c62828;
    border-left: 4px solid #ef5350;
  }

  .alert-success {
    background-color: #e8f5e9;
    color: #2e7d32;
    border-left: 4px solid #66bb6a;
  }

  /* Animações e efeitos */
  .pulse {
    animation: pulse 2s infinite;
  }

  @keyframes pulse {
    0% {
      transform: scale(1);
    }

    50% {
      transform: scale(1.05);
    }

    100% {
      transform: scale(1);
    }
  }

  /* Estilo para máscara de CEP */
  #cep-input {
    letter-spacing: 1px;
  }

  .btn-whatsapp {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .5rem;
    padding: 12px 16px;
    border-radius: 30px;
    font-weight: 700;
    background-color: #25D366;
    color: #fff;
    text-decoration: none;
    border: 0;
    transition: transform .2s, box-shadow .2s;
  }

  .btn-whatsapp:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(37, 211, 102, .35);
  }

  .lista-frete {
    display: grid;
    gap: .5rem;
  }

  .item-frete {
    display: grid;
    grid-template-columns: auto 1fr auto;
    gap: .5rem;
    align-items: center;
    padding: .75rem 1rem;
    border: 1px solid #eee;
    border-radius: 12px;
    cursor: pointer;
  }

  .item-frete input {
    margin-right: .25rem;
  }

  .frete-nome {
    font-weight: 700;
  }

  .frete-prazo {
    font-size: .85rem;
    color: #6b7280;
  }

  .frete-valor {
    font-weight: 700;
  }

  @media (max-width:480px) {
    .item-frete {
      grid-template-columns: auto 1fr;
      grid-template-areas:
        "radio nome valor" "radio prazo valor";
    }

    .frete-valor {
      justify-self: end;
    }
  }

  /* ===== MOBILE-ONLY CART UI ===== */
  @media (max-width: 576px) {

    /* some a tabela e mostra os cards */
    .cart-container .table-responsive {
      display: none;
    }

    .cart-mobile {
      display: grid;
      gap: .75rem;
      padding: .75rem;
    }

    .cart-card {
      display: grid;
      grid-template-columns: 88px 1fr;
      gap: .75rem;
      background: #fff;
      border: 1px solid #eee;
      border-radius: 12px;
      padding: .75rem;
      box-shadow: 0 4px 14px rgba(0, 0, 0, .05);
    }

    .cart-card img {
      width: 88px;
      height: 88px;
      border-radius: 10px;
      object-fit: cover;
      background: #f7f7f7;
    }

    .cc-name {
      font-weight: 700;
      font-size: .95rem;
      line-height: 1.25;
      margin-bottom: .25rem;
      color: #222;
    }

    .cc-variant {
      font-size: .8rem;
      color: #6b7280;
      margin-bottom: .5rem;
    }

    .cc-line {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: .5rem;
    }

    .cc-price {
      font-weight: 800;
      color: #111;
    }

    .cc-subtotal {
      font-weight: 800;
      color: #111;
    }

    .cc-actions {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-top: .5rem;
    }

    /* stepper compacto */
    .cc-qty {
      display: inline-flex;
      align-items: center;
      border: 1px solid #e5e7eb;
      border-radius: 999px;
      overflow: hidden;
    }

    .cc-qty button {
      width: 34px;
      height: 34px;
      border: 0;
      background: #f8f9fa;
      color: #374151;
    }

    .cc-qty input {
      width: 42px;
      height: 34px;
      border: 0;
      text-align: center;
      font-weight: 600;
    }

    .cc-remove {
      background: none;
      border: 0;
      color: #dc3545;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: .35rem;
    }

    /* barra fixa com total + CTA */
    .checkout-bar {
      position: fixed;
      left: 0;
      right: 0;
      bottom: 0;
      z-index: 1000;
      background: #fff;
      border-top: 1px solid #eee;
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: .6rem .9rem;
      box-shadow: 0 -6px 18px rgba(0, 0, 0, .06);
    }

    .cb-total {
      display: flex;
      flex-direction: column;
      line-height: 1.1;
    }

    .cb-total small {
      color: #6b7280;
      font-weight: 600;
    }

    .cb-total strong {
      font-size: 1.15rem;
    }

    .cb-btn {
      background: #2b8a3e;
      color: #fff;
      border: 0;
      border-radius: 10px;
      padding: .65rem 1rem;
      font-weight: 800;
    }

    /* dar espaço para a barra fixa */
    .cart-section {
      padding-bottom: 84px;
    }
  }

  /* coloca o menu colapsado por cima do conteúdo no mobile */
  @media (max-width: 991.98px) {
    .navbar .navbar-collapse {
      position: absolute;
      top: 100%;
      left: 0;
      right: 0;
      background: #fff;
      z-index: 1101;
      /* acima da checkout-bar (1000) e da navbar (1000) */
      padding: .75rem 1rem;
      border-bottom: 1px solid #eee;
    }

    .navbar .nav-link {
      color: #111 !important;
    }

    /* garante contraste */
  }

  /* link discreto na barra */
  .cb-link {
    background: none;
    border: 0;
    padding: 0;
    margin: 2px 0 0;
    color: #6b7280;
    font-size: .85rem;
    text-decoration: underline;
    align-self: flex-start;
  }

  .cb-link:active {
    opacity: .8;
  }

  /* ===== Bottom Sheet do resumo (mobile) ===== */
  .mobile-summary {
    display: none;
  }

  .mobile-summary.open {
    display: block;
  }

  .ms-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, .4);
    z-index: 1100;
  }

  .ms-panel {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 1101;
    background: #fff;
    border-radius: 16px 16px 0 0;
    box-shadow: 0 -8px 24px rgba(0, 0, 0, .18);
    transform: translateY(100%);
    transition: transform .28s ease;
    padding: 12px 16px 16px;
  }

  .mobile-summary.open .ms-panel {
    transform: translateY(0);
  }

  .ms-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
    padding: 4px 2px 8px;
  }

  .ms-header span {
    font-weight: 800;
    font-size: 1rem;
    color: #111;
  }

  .ms-close {
    width: 36px;
    height: 36px;
    border: 0;
    border-radius: 10px;
    background: #f3f4f6;
    color: #111;
  }

  .ms-list {
    list-style: none;
    padding: 0;
    margin: 8px 0 6px;
  }

  .ms-list li {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px dashed #e5e7eb;
    font-size: .95rem;
  }

  .ms-list li:last-child {
    border-bottom: 0;
  }

  .ms-list .ms-total {
    font-weight: 800;
    font-size: 1.05rem;
  }

  .ms-cta {
    width: 100%;
    margin-top: 10px;
    background: #2b8a3e;
    color: #fff;
    border: 0;
    border-radius: 10px;
    padding: .75rem 1rem;
    font-weight: 800;
  }

  /* frete dentro do resumo mobile */
  .ms-frete-form {
    margin: 10px 0 6px;
  }

  .ms-frete-row {
    display: flex;
    gap: .5rem;
  }

  .ms-frete-input {
    flex: 1;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: .6rem .8rem;
    font-size: .95rem;
  }

  .ms-frete-input:focus {
    outline: none;
    border-color: #a78bfa;
    box-shadow: 0 0 0 .15rem rgba(167, 139, 250, .2);
  }

  .ms-frete-btn {
    white-space: nowrap;
    border: 0;
    border-radius: 10px;
    background: #111827;
    color: #fff;
    padding: .6rem .8rem;
    font-weight: 700;
  }

  .ms-frete-btn:active {
    opacity: .9;
  }

  /* Deixa a barra mais alta e com espaço confortável */
  .checkout-bar {
    padding: .85rem 1rem;
    /* ↑ estava ~.6rem .9rem */
    align-items: flex-start;
    /* para acomodar os botões empilhados */
  }

  /* Empilha os botões ao lado do total */
  .checkout-bar .cb-actions {
    display: flex;
    flex-direction: column;
    gap: .5rem;
    align-items: stretch;
    margin-left: .75rem;
    min-width: 48%;
  }

  /* Botão “Ver resumo” (outline) */
  .cb-btn-outline {
    background: #fff;
    color: #111;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: .65rem 1rem;
    font-weight: 800;
    display: inline-flex;
    justify-content: center;
    align-items: center;
  }

  .cb-btn-outline:active {
    opacity: .9;
  }

  /* Garante que a área do total não quebre feio */
  .cb-total small {
    display: block;
    line-height: 1.1;
  }

  .cb-total strong {
    display: block;
    margin-top: .15rem;
  }

  @media (max-width: 576px) {
    .ms-entrega {
      margin: 8px 0 8px;
      border: 1px solid #ececec;
      border-radius: 12px;
      padding: 10px;
    }

    .ms-entrega legend {
      margin: 0 8px;
      padding: 0 6px;
      font-weight: 800;
      font-size: .9rem;
      color: #111;
    }

    .ms-radio {
      display: flex;
      align-items: center;
      gap: .5rem;
      padding: 8px;
      border-radius: 10px;
      cursor: pointer;
    }

    .ms-radio+.ms-radio {
      margin-top: 4px;
    }

    .ms-radio input[type="radio"] {
      transform: scale(1.1);
    }
  }

  @media (max-width: 576px) {
    .ms-coupon {
      margin: 8px 0 10px;
    }

    .ms-coupon h6 {
      margin: 0 0 6px;
      font-weight: 800;
      font-size: .95rem;
      color: #111;
    }

    .ms-coupon-form {
      display: grid;
      grid-template-columns: 1fr auto;
      gap: .5rem;
    }

    .ms-coupon-input {
      min-width: 0;
      border: 1px solid #e5e7eb;
      border-radius: 10px;
      padding: .55rem .75rem;
      font-size: .95rem;
    }

    .ms-coupon-btn {
      border: 0;
      border-radius: 10px;
      padding: .55rem .8rem;
      font-weight: 700;
      background: #111827;
      color: #fff;
    }

    .ms-coupon-applied {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: .5rem;
      background: #ecfdf5;
      border: 1px solid #a7f3d0;
      border-radius: 10px;
      padding: .5rem .6rem;
    }

    .ms-coupon-applied .code {
      font-weight: 800;
      color: #065f46;
    }

    .ms-coupon-remove {
      border: 0;
      background: transparent;
      color: #ef4444;
      font-size: 1rem;
    }
  }

  /* Bottom Sheet: CEP + botão lado a lado, sem estourar */
  @media (max-width: 576px) {
    .ms-frete-row {
      display: grid;
      grid-template-columns: 1fr auto;
      gap: .5rem;
    }

    .ms-frete-input {
      min-width: 0;
      /* permite encolher sem quebrar */
      padding: .55rem .7rem;
      font-size: .95rem;
    }

    .ms-frete-btn {
      padding: .55rem .7rem;
      /* botão mais compacto */
      font-size: .95rem;
    }
  }

  /* Mesmo ajuste no formulário de frete do resumo "desktop" quando visto no celular */
  @media (max-width: 576px) {
    #box-frete form.row.g-2.align-items-end {
      display: grid;
      grid-template-columns: 1fr auto;
      gap: .5rem;
      align-items: stretch;
    }

    #box-frete #cep-input {
      min-width: 0;
    }

    #box-frete .coupon-btn {
      padding: .55rem .7rem;
    }

    /* reaproveita sua classe do botão */
  }

  @media (max-width: 576px) {
    .ms-coupon-msg {
      margin-top: 6px;
      background: #FEF2F2;
      /* vermelho clarinho */
      color: #991B1B;
      /* texto vermelho escuro */
      border: 1px solid #FCA5A5;
      /* borda suave */
      border-radius: 10px;
      padding: .45rem .55rem;
      font-size: .88rem;
      display: flex;
      align-items: center;
      gap: .5rem;
      line-height: 1.2;
    }

    .ms-coupon-msg i {
      font-size: .95rem;
    }
  }

  .cep-wrapper {
    position: relative;
    width: 100%;
  }

  .cep-wrapper input {
    padding-right: 2.2rem;
    /* abre espaço pro botão */
  }

  .clear-cep-btn {
    position: absolute;
    top: 50%;
    right: .75rem;
    /* sempre colado na borda interna */
    transform: translateY(-50%);
    border: none;
    background: transparent;
    font-size: 1.4rem;
    color: #999;
    cursor: pointer;
    padding: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100%;
  }

  .clear-cep-btn:hover {
    color: #dc3545;
  }

  /* Mobile: diminuir largura/altura do input CEP */
  @media (max-width: 576px) {

    #cep-input,
    #msCep {
      max-width: 170px;
      /* largura menor */
      font-size: 0.9rem;
      /* fonte menor */
      padding: .45rem .7rem;
      /* menos altura interna */
      border-radius: 8px;
    }

    .clear-cep-btn {
      right: .5rem;
      /* acompanha o campo menor */
      font-size: 1.2rem;
      /* proporcional */
    }
  }


  @media (max-width: 576px) {
    .ms-lista-frete {
      display: grid;
      gap: .4rem;
    }

    .ms-lista-frete .item-frete {
      display: flex;
      flex-direction: column;
      gap: .2rem;
      padding: .5rem .65rem;
      /* ↓ altura menor */
      border: 1px solid #e5e7eb;
      border-radius: 8px;
      background: #fff;
      font-size: .85rem;
      cursor: pointer;
      transition: border-color .2s, background .2s;
    }

    .ms-lista-frete .item-frete input[type="radio"] {
      display: none;
    }

    .ms-lista-frete .frete-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      font-weight: 600;
    }

    .ms-lista-frete .frete-nome {
      font-size: .9rem;
      color: #111;
    }

    .ms-lista-frete .frete-valor {
      font-size: .9rem;
      color: #111;
    }

    .ms-lista-frete .frete-prazo {
      font-size: .7rem;
      color: #6b7280;
    }

    /* Selecionado */
    .ms-lista-frete .item-frete:has(input:checked) {
      border-color: #7c3aed;
      background: #f5f3ff;
    }
  }

  @media (max-width: 576px) {
    .ms-panel {
      max-height: 85vh;
      /* ocupa no máx. 85% da tela */
      overflow-y: auto;
      /* ativa rolagem vertical */
      -webkit-overflow-scrolling: touch;
      /* scroll suave no iOS */
    }
  }
  /* ===== Loading do "Calcular frete" (desktop e mobile) ===== */
.coupon-btn.is-loading,
.ms-frete-btn.is-loading {
  position: relative;
  pointer-events: none;
  opacity: .9;
}

.coupon-btn.is-loading::after,
.ms-frete-btn.is-loading::after {
  content: "";
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  width: 18px;
  height: 18px;
  border-radius: 50%;
  border: 2px solid currentColor;  /* usa a cor do texto do botão */
  border-right-color: transparent; /* “abre” um lado p/ efeito spinner */
  animation: spinBtn .7s linear infinite;
}

/* Opcional: esconde o ícone original enquanto carrega (fica só o spinner) */
.coupon-btn.is-loading i,
.ms-frete-btn.is-loading i {
  visibility: hidden;
}

@keyframes spinBtn {
  to { transform: translateY(-50%) rotate(360deg); }
}
/* Altura padrão da navbar (ajuste se a sua for diferente) */
:root { --navbar-h: 64px; }
@media (max-width: 991.98px) { :root { --navbar-h: 56px; } }

/* Aviso de login: gruda abaixo do header e fica sob os dropdowns */
.cart-login-alert.sticky-top{
  top: var(--navbar-h) !important; /* abaixo da navbar */
  z-index: 950 !important;         /* dropdown (1000) e menu mobile (1101) ficam por cima */
}


</style>


<!-- Carrinho Section -->
<section class="cart-section">
  <div class="container">
    <h1 class="cart-title">Seu Carrinho</h1>
   <?php if ($isGuest): ?>
  <div class="alert alert-warning sticky-top cart-login-alert" role="alert">
    Faça login para adicionar produtos ao carrinho. Seus itens atuais ficarão salvos e serão vinculados à sua conta quando você entrar.
  </div>
<?php endif; ?>


    <?php if (!empty($_SESSION['erro_carrinho'])): ?>
      <div class="alert alert-danger mt-3" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i>
        <?= htmlspecialchars($_SESSION['erro_carrinho']) ?>
      </div>
      <?php unset($_SESSION['erro_carrinho']); ?>
    <?php endif; ?>


    <?php if (empty($itens_carrinho)): ?>
      <!-- Carrinho Vazio -->
      <div class="cart-container">
        <div class="empty-cart">
          <div class="empty-cart-icon">
            <i class="fas fa-shopping-cart"></i>
          </div>
          <h2 class="empty-cart-title">Seu carrinho está vazio</h2>
          <p class="empty-cart-message">Parece que você ainda não adicionou nenhum produto ao seu carrinho. Explore nossa loja e encontre produtos incríveis!</p>
          <a href="catalogo.php" class="btn-shop-now">
            <i class="fas fa-store me-2"></i> Ir às Compras
          </a>
        </div>
      </div>
    <?php else: ?>
      <div class="row">
        <!-- Itens do Carrinho -->
        <div class="col-lg-8">
          <div class="cart-container mb-4">
            <div class="table-responsive">
              <table class="cart-table">
                <thead>
                  <tr>
                    <th colspan="2">Produto</th>
                    <th>Preço</th>
                    <th>Quantidade</th>
                    <th>Subtotal</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($itens_carrinho as $item_id => $item): ?>
                    <tr>
                      <td width="100">
                        <img src="<?php echo $item['imagem']; ?>" alt="<?php echo $item['produto']['nome']; ?>" class="cart-product-img">
                      </td>
                      <td>
                        <div class="cart-product-info">
                          <h5 class="cart-product-name">
                            <a href="produto.php?id=<?php echo $item['produto']['id']; ?>"><?php echo $item['produto']['nome']; ?></a>
                          </h5>
                          <?php if ($item['modificacao']): ?>
                            <div class="cart-product-variant">
                              <?php if (!empty($item['modificacao']['cor'])): ?>
                                <span><i class="fas fa-palette"></i> <?php echo $item['modificacao']['cor']; ?></span>
                              <?php endif; ?>
                              <?php if (!empty($item['modificacao']['tamanho'])): ?>
                                <span><i class="fas fa-ruler"></i> <?php echo $item['modificacao']['tamanho']; ?></span>
                              <?php endif; ?>
                              <?php if (!empty($item['modificacao']['material'])): ?>
                                <span><i class="fas fa-layer-group"></i> <?php echo $item['modificacao']['material']; ?></span>
                              <?php endif; ?>
                            </div>
                          <?php endif; ?>
                        </div>
                      </td>
                      <td>
                        <div class="cart-product-price"><?php echo formatarPreco($item['produto']['preco']); ?></div>
                      </td>
                      <td>
                        <form action="carrinho.php" method="post" class="update-quantity-form">
                          <input type="hidden" name="acao" value="atualizar">
                          <input type="hidden" name="produto_id" value="<?= (int)$item['produto']['id'] ?>">
                          <input type="hidden" name="modificacao_id"
                            value="<?= isset($item['modificacao']['id']) ? (int)$item['modificacao']['id'] : 0 ?>">
                            <input type="hidden" name="tamanho"
  value="<?= htmlspecialchars($item['modificacao']['tamanho'] ?? '', ENT_QUOTES, 'UTF-8') ?>">


                          <div class="cart-quantity-control">
                     <button type="button" class="cart-quantity-btn decrease-btn" data-item-id="<?= (int)$item['item_id'] ?>">
  <i class="fas fa-minus"></i>
</button>
                            <input
                              type="number"
                              name="quantidade"
                              value="<?= (int)$item['quantidade'] ?>"
                              min="1"
                              step="1"
                              inputmode="numeric"
                              class="cart-quantity-input"
                              data-item-id="<?= $item_id ?>">
                            
<button type="button" class="cart-quantity-btn increase-btn" data-item-id="<?= (int)$item['item_id'] ?>">
  <i class="fas fa-plus"></i>
</button>

                          </div>
                        </form>
                      </td>
                      <td>
                        <div class="cart-subtotal"><?php echo formatarPreco($item['subtotal']); ?></div>
                      </td>
                      <td>
                       <form action="carrinho.php" method="post" class="remove-item-form">
  <input type="hidden" name="acao" value="remover">
  <input type="hidden" name="item_id" value="<?= (int)($item['item_id'] ?? $item['id'] ?? 0) ?>">

  <button type="submit" class="cart-remove-btn" title="Remover item">
    <i class="fas fa-trash-alt"></i>
  </button>
</form>


                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <!-- ===== MOBILE CARDS ===== -->
            <div class="cart-mobile d-md-none">
              <?php foreach ($itens_carrinho as $item_id => $item): ?>
                <div class="cart-card">
                  <img src="<?= htmlspecialchars($item['imagem']) ?>" alt="<?= htmlspecialchars($item['produto']['nome']) ?>">

                  <div>
                    <div class="cc-name"><?= htmlspecialchars($item['produto']['nome']) ?></div>

                    <?php if ($item['modificacao']): ?>
                      <div class="cc-variant">
                        <?php if (!empty($item['modificacao']['cor'])): ?>Cor: <?= htmlspecialchars($item['modificacao']['cor']) ?> · <?php endif; ?>
                      <?php if (!empty($item['modificacao']['tamanho'])): ?>Tam: <?= htmlspecialchars($item['modificacao']['tamanho']) ?> · <?php endif; ?>
                    <?php if (!empty($item['modificacao']['material'])): ?>Mat: <?= htmlspecialchars($item['modificacao']['material']) ?><?php endif; ?>
                      </div>
                    <?php endif; ?>

                    <div class="cc-line">
                      <span class="cc-price"><?= formatarPreco($item['produto']['preco']) ?></span>
                      <span class="cc-subtotal"><?= formatarPreco($item['subtotal']) ?></span>
                    </div>

                    <div class="cc-actions">
                      <!-- quantidade -->
                      <form action="carrinho.php" method="post" class="d-inline">
                        <input type="hidden" name="acao" value="atualizar">
                        <input type="hidden" name="produto_id" value="<?= (int)$item['produto']['id'] ?>">
                        <input type="hidden" name="modificacao_id"
                          value="<?= isset($item['modificacao']['id']) ? (int)$item['modificacao']['id'] : 0 ?>">
                          <input type="hidden" name="tamanho"
  value="<?= htmlspecialchars($item['modificacao']['tamanho'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                        <div class="cc-qty">
                         <button type="button" class="decrease-btn" data-item-id="<?= (int)$item['item_id'] ?>">
  <i class="fas fa-minus"></i>
</button>
                          <input
                            type="number"
                            name="quantidade"
                            value="<?= (int)$item['quantidade'] ?>"
                            min="1"
                            step="1"
                            inputmode="numeric"
                            class="cart-quantity-input"
                            data-item-id="<?= $item_id ?>">

                          <button type="button" class="increase-btn" data-item-id="<?= (int)$item['item_id'] ?>">
  <i class="fas fa-plus"></i>
</button>
                        </div>
                      </form>

                      <!-- remover -->
                      <form action="carrinho.php" method="post" class="d-inline">
                        <input type="hidden" name="acao" value="remover">
                        <input type="hidden" name="produto_id" value="<?= (int)$item['produto']['id'] ?>">
                        <input type="hidden" name="modificacao_id"
                          value="<?= isset($item['modificacao']['id']) ? (int)$item['modificacao']['id'] : 0 ?>">
                          <input type="hidden" name="tamanho"
  value="<?= htmlspecialchars($item['modificacao']['tamanho'] ?? '', ENT_QUOTES, 'UTF-8') ?>">

                        <button type="submit" class="cc-remove">
                          <i class="fas fa-trash-alt"></i> Excluir
                        </button>
                      </form>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <!-- /MOBILE CARDS -->


            <div class="p-4 cart-actions">
              <a href="catalogo.php" class="btn btn-continue-shopping">
                <i class="fas fa-arrow-left me-2"></i>
                <!-- Desktop -->
                <span class="d-none d-md-inline">Continuar comprando</span>
                <!-- Mobile -->
                <span class="d-inline d-md-none">Ver mais do catálogo</span>
              </a>

              <form action="carrinho.php" method="post" class="d-inline ms-auto">
                <input type="hidden" name="acao" value="limpar">
                <button type="submit" class="btn btn-clear-cart">
                  <i class="fas fa-trash me-2"></i> Limpar Carrinho
                </button>
              </form>
            </div>

          </div>
        </div>
        <?php
        $erroCupom = $_SESSION['erro_cupom'] ?? null; // guarda o erro para ambos os resumos
        ?>

        <!-- Resumo do Pedido -->
        <div class="col-lg-4">
          <div class=" d-none d-md-block">
            <div class="order-summary">
              <h3 class="order-summary-title">Resumo do Pedido</h3>

              <div class="order-summary-row">
                <span>Subtotal</span>
                <span data-role="valor-subtotal" data-raw="<?= number_format($subtotal, 2, '.', '') ?>">
                  <?= formatarPreco($subtotal) ?>
                </span>
              </div>

              <?php $seguro_frete = ($valor_frete ?? 0) > 0 ? round($subtotal * 0.01949, 2) : 0.00; ?>
              <div class="order-summary-row">
                <span>Seguro do Frete (1,95%)</span>
                <span data-role="valor-seguro" data-raw="<?= number_format($seguro_frete, 2, '.', '') ?>">
                  <?= formatarPreco($seguro_frete) ?>
                </span>
              </div>



              <div class="order-summary-row">
                <span>Frete</span>
                <span data-role="valor-frete"><?= formatarPreco($valor_frete ?? 0) ?></span>
              </div>
              <!-- Desconto automático (apenas visual; NÃO entra no cálculo do total) -->
<div class="order-summary-row">
<?php if ($pctDesconto > 0): ?>
  <div class="order-summary-row">
    <span>Desconto</span>
    <span><?= number_format($pctDesconto, 0, ',', '.') ?>%</span>
  </div>
<?php endif; ?>

</div>

<!-- Desconto por cupom (entra no seu JS via data-role) -->
<?php if (($desconto ?? 0) > 0): ?>
  <div class="order-summary-row">
    <span>Desconto Atacado</span>
    <span
      data-role="valor-desconto"
      data-raw="<?= number_format($desconto, 2, '.', '') ?>">
      -<?= formatarPreco($desconto) ?>
    </span>
  </div>
<?php else: ?>
  <!-- mantém o hook do JS mesmo quando 0 -->
  <span data-role="valor-desconto" data-raw="0" style="display:none;"></span>
<?php endif; ?>

              

              <div class="order-summary-row total">
                <span>Total</span>
                <span data-role="valor-total">
                  <?= formatarPreco(($subtotal - ($desconto ?? 0)) + ($valor_frete ?? 0) + $seguro_frete) ?>
                </span>
              </div>



              <!-- <div class="order-total-row">
                            <span class="order-total-label">Total</span>
                            <span class="order-total-value"><?php echo formatarPreco($total); ?></span>
                        </div> -->

              <!-- Cupom de Desconto -->
              <div class="coupon-section">
                <h4 class="coupon-title"><i class="fas fa-ticket-alt"></i> Revendedor</h4>

                <?php if (isset($_SESSION['cupom'])): ?>
                  <div class="coupon-applied">
                    <div class="coupon-code">
                      <span><i class="fas fa-check-circle me-2"></i> <?php echo $cupom_info['codigo']; ?></span>
                      <!-- <form action="carrinho.php" method="post" class="d-inline">
                      <!--  <input type="hidden" name="acao" value="remover_cupom">-->
                      <!--  <button type="submit" class="coupon-remove">-->
                      <!--    <i class="fas fa-times"></i> Remover-->
                      <!--  </button>-->
                      <!--</form> -->
                    </div>
                    <!-- <div class="coupon-discount">
                                        <?php if ($cupom_info['tipo'] === 'percentual'): ?>
                                            Desconto de <?php echo $cupom_info['valor']; ?>% aplicado
                                        <?php else: ?>
                                            Desconto de <?php echo formatarPreco($cupom_info['valor']); ?> aplicado
                                        <?php endif; ?>
                                    </div> -->
                  </div>
                <?php else: ?>
                  <form action="carrinho.php" method="post" class="coupon-form">
                    <input type="hidden" name="acao" value="aplicar_cupom">
                    <input type="text" name="codigo_cupom" class="coupon-input" placeholder="Digite seu cupom" required>
                    <button type="submit" class="coupon-btn">Aplicar</button>
                  </form>

                  <?php if ($erroCupom): ?>
                    <div class="alert alert-danger mt-2" role="alert">
                      <i class="fas fa-exclamation-circle me-2"></i>
                      <?= htmlspecialchars($erroCupom) ?>
                    </div>
                  <?php endif; ?>

                <?php endif; ?>
              </div>
              <!-- Opção de Entrega -->
              <div class="shipping-section" style="margin-bottom: 1rem;">
                <h4 class="shipping-title"><i class="fas fa-box"></i> Opção de Entrega</h4>

                <div class="form-check">
                  <input class="form-check-input" type="radio" name="tipo_entrega" id="entrega_frete"
                    value="frete" checked onclick="toggleEntrega('frete')">
                  <label class="form-check-label" for="entrega_frete">Entrega (frete)</label>
                </div>

                <div class="form-check mt-2">
                  <input class="form-check-input" type="radio" name="tipo_entrega" id="entrega_retirar"
                    value="retirar" onclick="toggleEntrega('retirar')">
                  <label class="form-check-label" for="entrega_retirar">Retirar na loja (WhatsApp)</label>
                </div>
              </div>

              <?php if ($tipoEntrega === 'frete'): ?>
                <div id="box-frete">
                  <h4 class="shipping-title"><i class="fas fa-truck"></i> Entrega (frete)</h4>
                  <form action="carrinho.php" method="post" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="acao" value="calcular_frete">
                    <div class="col-auto">
                      <label for="cep-input" class="form-label mb-0">CEP de entrega</label>
                      <div class="cep-wrapper">
                        <input type="text" class="form-control" id="cep-input" name="cep_destino"
                          placeholder="00000-000" value="<?= htmlspecialchars($cepAtual) ?>"
                          required inputmode="numeric" pattern="\d{5}-?\d{3}">
                        <button type="button" id="clearCepBtn" class="clear-cep-btn">&times;</button>
                      </div>
                    </div>
                    <div class="col-auto">
                      <button type="submit" class="coupon-btn">
                        <i class="fas fa-truck me-1"></i> Calcular frete
                      </button>
                    </div>
                  </form>

                  <?php if (!empty($_SESSION['erro_frete'])): ?>
                    <div class="alert alert-danger py-2 mb-3">
                      <?= htmlspecialchars($_SESSION['erro_frete']); ?>
                    </div>
                  <?php endif; ?>


                  <div class="lista-frete">
                    <?php if (empty($cotacoes)): ?>
                      <p class="text-muted small mb-3">
                        Informe o CEP acima e clique em <em>Calcular frete</em> para ver opções como PAC e SEDEX.
                      </p>
                    <?php else: ?>
                      <?php
                      // ID do serviço escolhido na sessão (se já houver)
                      $chosenId = $_SESSION['frete']['escolhido']['service_id'] ?? null;
                      ?>
                      <?php foreach ($cotacoes as $i => $c): ?>

                        <label class="item-frete" for="opt_frete_<?= $i ?>">
                          <input type="radio"
                            name="shipping_option"
                            id="opt_frete_<?= $i ?>"
                            value="<?= htmlspecialchars($c['id']) ?>"
                            data-id="<?= htmlspecialchars($c['id']) ?>"
                            data-servico="<?= htmlspecialchars($c['servico']) ?>"
                            data-valor="<?= number_format((float)$c['valor'], 2, '.', '') ?>"
                            <?= ($chosenId && (string)$c['id'] === (string)$chosenId) ? 'checked' : '' ?>>

                          <span class="frete-nome"><?= htmlspecialchars($c['servico']) ?></span>
                          <span class="frete-prazo"><?= htmlspecialchars($c['prazo']) ?></span>
                          <span class="frete-valor"><?= formatarPreco($c['valor']) ?></span>
                        </label>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <!-- Retirada na loja -->
              <!-- Retirada na loja -->
              <div id="box-retirar" class="shipping-section" style="display:none">
                <p class="mb-2">Sem cobrança de frete. Clique abaixo para enviar seu pedido pelo WhatsApp e confirmar a retirada.</p>

                <div class="order-summary-row" style="margin-top:.5rem;">
                  <span class="order-summary-label">Total para retirar</span>
                  <span class="order-summary-value"><?= formatarPreco($total_sem_frete); ?></span>
                </div>

                <form action="carrinho.php" method="post" class="d-grid">
                  <input type="hidden" name="acao" value="registrar_pedido_whatsapp">
                  <button type="submit" class="btn-whatsapp w-100">
                    <i class="fab fa-whatsapp me-2"></i> Continuar pelo WhatsApp
                  </button>
                </form>
              </div>

              <?php if (empty($_SESSION['user_id'])): ?>
                <button
                  type="button"
                  class="btn-checkout abrirModalAuth"
                  data-next="carrinho.php">
                  <i class="fas fa-right-to-bracket me-2"></i> Entrar para finalizar
                </button>
              <?php else: ?>
                <button type="button" class="btn-checkout pulse" id="finalizar-compra-btn">
                  <i class="fas fa-shopping-bag"></i> Finalizar Compra
                </button>
              <?php endif; ?>


            </div> <!-- fecha .order-summary -->


            <!-- campos ocultos que irão junto no POST do checkout -->
            <input type="hidden" name="frete_valor" id="frete_valor" value="">
            <input type="hidden" name="frete_servico" id="frete_servico" value="">
            <input type="hidden" name="frete_service_id" id="frete_service_id" value="">

          </div>

        </div>
      </div>


  </div>
<?php endif; ?>
</div>
<!-- ===== MOBILE CHECKOUT BAR ===== -->
<!-- ===== MOBILE CHECKOUT BAR ===== -->
<div class="checkout-bar d-md-none">
  <div class="cb-total">
    <small>Total com frete</small>
    <strong id="cbTotal">
      <?= formatarPreco(($subtotal - ($desconto ?? 0)) + ($valor_frete ?? 0) + round($subtotal * 0.01949, 2)) ?>
    </strong>
  </div>

  <div class="cb-actions">
    <button type="button" class="cb-btn-outline" id="cbResumoBtn">
      <i class="fa-regular fa-file-lines me-1"></i> Ver resumo
    </button>

  </div>
</div>
<!-- Bottom Sheet: Resumo (só mobile) -->
<div class="mobile-summary d-md-none" id="msheet" aria-hidden="true">
  <div class="ms-backdrop" id="msBackdrop"></div>
  <div class="ms-panel" role="dialog" aria-labelledby="msTitle">
    <div class="ms-header">
      <span id="msTitle">Resumo do pedido</span>
      <button class="ms-close" id="msClose" aria-label="Fechar">×</button>
    </div>

    <ul class="ms-list">
      <li><span>Subtotal</span> <strong data-ms="subtotal">—</strong></li>
      <li><span>Desconto</span> <strong data-ms="desconto">—</strong></li>
      <li><span>Frete</span> <strong data-ms="frete">—</strong></li>
      <li><span>Seguro</span> <strong data-ms="seguro">—</strong></li>
      <li class="ms-total"><span>Total</span> <strong data-ms="total">—</strong></li>
    </ul>
    <!-- CUPOM (MOBILE) -->
    <div class="ms-coupon">
      <h6><i class="fas fa-ticket-alt me-1"></i> Revendedor</h6>

      <?php if (isset($_SESSION['cupom'])): ?>
        <div class="ms-coupon-applied">
          <span class="code"><?= htmlspecialchars($cupom_info['codigo'] ?? ($_SESSION['cupom']['codigo'] ?? '')) ?></span>
          <!--<form method="post" class="d-inline">-->
          <!--  <input type="hidden" name="acao" value="remover_cupom">-->
          <!--  <button class="ms-coupon-remove" type="submit" title="Remover cupom">-->
          <!--    <i class="fas fa-times"></i>-->
          <!--  </button>-->
          <!--</form>-->
        </div>
      <?php else: ?>
        <form method="post" class="ms-coupon-form">
          <input type="hidden" name="acao" value="aplicar_cupom">
          <input type="text" name="codigo_cupom" class="ms-coupon-input" placeholder="Seu cupom" required>
          <button class="ms-coupon-btn" type="submit">Aplicar</button>
        </form>
        <?php if ($erroCupom): ?>
          <div class="ms-coupon-msg" role="alert" aria-live="polite">
            <i class="fa-solid fa-circle-exclamation"></i>
            <?= htmlspecialchars($erroCupom) ?>
          </div>
        <?php else: ?>
          <div class="ms-coupon-msg" aria-live="polite" hidden></div>
        <?php endif; ?>



      <?php endif; ?>
    </div>


    <!-- NOVO: escolha de entrega (mobile) -->
    <fieldset class="ms-entrega">
      <legend>Como deseja concluir?</legend>
      <label class="ms-radio">
        <input type="radio" name="ms_tipo_entrega" id="msOptFrete" value="frete" checked>
        <span>Entrega (frete)</span>
      </label>
      <label class="ms-radio">
        <input type="radio" name="ms_tipo_entrega" id="msOptRetirar" value="retirar">
        <span>Retirar na loja (WhatsApp)</span>
      </label>
    </fieldset>

    <!-- FRETE dentro do resumo (já existia; só envolvemos num "box") -->
    <div id="msBoxFrete">
      <form action="carrinho.php" method="post" class="ms-frete-form">

        <input type="hidden" name="acao" value="calcular_frete">
        <div class="ms-frete-row">
          <div class="cep-wrapper" style="position: relative; display: inline-block; width:100%;">
            <input type="text"
              name="cep_destino"
              id="msCep"
              class="ms-frete-input"
              placeholder="CEP (00000-000)"
              inputmode="numeric"
              pattern="\d{5}-?\d{3}"
              value="<?= htmlspecialchars($cepAtual) ?>"
              required>
            <button type="button" id="clearMsCepBtn" class="clear-cep-btn">&times;</button>
          </div>


          <button class="ms-frete-btn" type="submit">
            <i class="fas fa-truck me-1"></i> Calcular frete
          </button>
        </div>
      </form>
      <?php
      $erroFrete = $_SESSION['erro_frete'] ?? null;
      ?>
      <?php if ($erroFrete): ?>
        <div class="ms-frete-msg" role="alert" aria-live="polite">
          <i class="fa-solid fa-circle-exclamation"></i>
          <?= htmlspecialchars($erroFrete) ?>
        </div>
      <?php else: ?>
        <div class="ms-frete-msg" aria-live="polite" hidden></div>
      <?php endif; ?>

      <?php if ($tipoEntrega === 'frete'): ?>
        <div class="ms-lista-frete">
          <?php if (empty($cotacoes)): ?>
            <p class="text-muted small mb-2">
              Informe o CEP acima e clique em <em>Calcular frete</em> para ver opções como PAC e SEDEX.
            </p>
          <?php else: ?>
            <?php
            $chosenId = $_SESSION['frete']['escolhido']['service_id'] ?? null;
            ?>
            <?php foreach ($cotacoes as $i => $c): ?>
              <label class="item-frete" for="ms_frete_<?= $i ?>">
                <input type="radio"
                  name="shipping_option_ms"
                  id="ms_frete_<?= $i ?>"
                  value="<?= htmlspecialchars($c['id']) ?>"
                  data-id="<?= htmlspecialchars($c['id']) ?>"
                  data-servico="<?= htmlspecialchars($c['servico']) ?>"
                  data-valor="<?= number_format((float)$c['valor'], 2, '.', '') ?>"
                  <?= ($chosenId && (string)$c['id'] === (string)$chosenId) ? 'checked' : '' ?>>
                <div class="frete-top">
                  <span class="frete-nome"><?= htmlspecialchars($c['servico']) ?></span>
                  <span class="frete-valor"><?= formatarPreco($c['valor']) ?></span>
                </div>
                <span class="frete-prazo"><?= htmlspecialchars($c['prazo']) ?></span>
              </label>
            <?php endforeach; ?>

          <?php endif; ?>
        </div>
      <?php endif; ?>


      <!-- Mantém o fluxo normal de pagamento -->
      <button class="ms-cta" id="msGoPay">Continuar a compra</button>
    </div>

    <!-- NOVO: RETIRAR na loja (WhatsApp) — só mobile -->
    <div id="msBoxRetirar" style="display:none">
      <p class="mb-2">Clique abaixo para enviar seu pedido pelo WhatsApp e combinar a retirada.</p>
      <form action="carrinho.php" method="post" class="d-grid">
        <input type="hidden" name="acao" value="registrar_pedido_whatsapp">
        <button type="submit" class="btn-whatsapp w-100">
          <i class="fab fa-whatsapp me-2"></i> Continuar pelo WhatsApp
        </button>
      </form>
    </div>


  </div>
</div>

</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>


<!-- Modal Simples -->
<div id="simpleModal" class="simple-modal">
  <div class="simple-modal-content">
    <div class="simple-modal-header">
      <h5 class="simple-modal-title"><i class="fas fa-map-marker-alt me-2"></i> Informações para Entrega</h5>
      <button type="button" class="simple-modal-close" id="closeModal">&times;</button>
    </div>
    <div class="simple-modal-body">
      <form id="simpleForm" action="carrinho.php" method="post">
        <input type="hidden" name="acao" value="finalizar_pedido_simples">

        <div class="simple-form-group">
          <label for="nome" class="simple-form-label">Seu Nome</label>
          <input
            type="text"
            class="simple-form-input simple-form-input--readonly"
            id="nome"
            name="nome"
            value="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>"
            readonly
            required>
        </div>


        <div class="simple-form-group">
          <label for="numero" class="simple-form-label">Número da Casa</label>
          <input type="text" class="simple-form-input" id="numero" name="numero" placeholder="Digite o número da sua residência" required>
        </div>
                <div class="simple-form-group">
          <label for="complemento" class="simple-form-label">Complemento (opcional)</label>
          <input
            type="text"
            class="simple-form-input"
            id="complemento"
            name="complemento"
            placeholder="Apto, bloco, referência"
            value="<?= htmlspecialchars($_SESSION['endereco']['complemento'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="simple-form-group">
          <label for="email" class="simple-form-label">Seu E-mail</label>
          <input
            type="email"
            class="simple-form-input"
            id="email"
            name="email"
            value="<?= htmlspecialchars($userEmail, ENT_QUOTES, 'UTF-8') ?>"
            readonly
            required>
        </div>
        <!-- Botão "Dados incorretos?" -->
        <div class="simple-form-group" style="margin-top:-8px;">
          <button type="button" id="btnDadosIncorretos" class="btn-dados-incorretos">
            <i class="fas fa-circle-exclamation me-1"></i> Dados incorretos?
          </button>
        </div>

      </form>
    </div>

    <div class="simple-modal-footer">
      <button type="button" class="simple-modal-btn simple-modal-btn-secondary" id="cancelModal">Cancelar</button>
      <button type="button" class="simple-modal-btn simple-modal-btn-primary" id="submitForm">
        <i class="fas fa-check me-2"></i> Confirmar
      </button>
    </div>
  </div>
</div>

<!-- Modal Mercado Pago -->
<div id="mpModal" class="simple-modal" aria-hidden="true">
  <div class="simple-modal-content" style="max-width:640px">
    <div class="simple-modal-header">
      <h5 class="simple-modal-title"><i class="fas fa-lock me-2"></i> Pagamento Seguro</h5>
      <button type="button" class="simple-modal-close" id="closeMp">&times;</button>
    </div>
    <div class="simple-modal-body">
      <div id="paymentBrick_container"></div>
      <div id="statusScreenBrick_container" style="display:none;"></div>
    </div>
  </div>
</div>
</section>


<template id="tpl-cart-empty">
  <div class="cart-container">
    <div class="empty-cart">
      <div class="empty-cart-icon">
        <i class="fas fa-shopping-cart"></i>
      </div>
      <h2 class="empty-cart-title">Seu carrinho está vazio</h2>
      <p class="empty-cart-message">
        Parece que você ainda não adicionou nenhum produto ao seu carrinho. 
        Explore nossa loja e encontre produtos incríveis!
      </p>
      <a href="catalogo.php" class="btn-shop-now">
        <i class="fas fa-store me-2"></i> Ir às Compras
      </a>
    </div>
  </div>
</template>
<!-- ⬆⬆ FIM DO TEMPLATE -->


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<!-- SDK Mercado Pago -->
<script src="https://sdk.mercadopago.com/js/v2"></script>



<?php if (isset($_SESSION['erro_pedido'])): ?>
  <div class="alert alert-danger mt-3" role="alert">
    <i class="fas fa-exclamation-circle me-2"></i>
    <?php echo $_SESSION['erro_pedido']; ?>
    <?php unset($_SESSION['erro_pedido']); ?>
  </div>
<?php endif; ?>

<script>
  window.IS_LOGGED = <?= json_encode(!empty($_SESSION['user_id'])) ?>;
  
  // ===== PATCH GLOBAL (fixes) =====
window.orderWatcherStop = window.orderWatcherStop || null;
window.__APPROVED_GUARD = window.__APPROVED_GUARD || false;

// helper seguro: FormData -> URLSearchParams sem perder pares
function fdToUrlParams(fd) {
  return new URLSearchParams([...fd.entries()]);
}

  
  document.addEventListener('DOMContentLoaded', function() {
    // ====== refs do modal de endereço ======
    const modal = document.getElementById('simpleModal');
    const closeBtn = document.getElementById('closeModal');
    const cancelBtn = document.getElementById('cancelModal');
    const submitBtn = document.getElementById('submitForm');
    const finalizarBtn = document.getElementById('finalizar-compra-btn');
    const isLogged = <?= json_encode(!empty($_SESSION['user_id'])) ?>;

    // intercepta clique do “finalizar” e força login se necessário
    if (finalizarBtn) {
      finalizarBtn.addEventListener('click', function(e) {
        if (!isLogged) {
          e.preventDefault();
          // se tiver modal de login:
          if (typeof window.openLoginModal === 'function') {
            window.openLoginModal(); // sua função que já abre o modal
          } else {
            // fallback: vai para a página de login com retorno ao carrinho
            window.location.href = 'login.php?next=carrinho.php';
          }
          return;
        }

        // (continua sua validação de frete, etc., como você já faz)
      }, {
        capture: true
      });
    }


    // ====== modal do MP ======
    const mpModal = document.getElementById('mpModal');
    const closeMp = document.getElementById('closeMp');

    // helpers de modal
    function openModal(el) {
      el.style.display = 'block';
      document.body.style.overflow = 'hidden';
    }

    function closeModal(el) {
      el.style.display = 'none';
      document.body.style.overflow = 'auto';
    }
    // Flag global: aprovado, aguardando fechamento do modal
window.__APPROVED_WAITING_TO_CLEAR = false;

// Renderiza a UI "Seu carrinho está vazio" usando o <template>
function renderEmptyCartUI() {
  const tpl = document.getElementById('tpl-cart-empty');
  const container = document.querySelector('.cart-section .container');
  if (tpl && container) {
    container.innerHTML = '';
    container.appendChild(tpl.content.cloneNode(true));
  }
  document.querySelector('.checkout-bar')?.classList.add('d-none');
  document.querySelector('.order-summary')?.classList.add('d-none');

  const setTxt = (sel, txt) => { const el = document.querySelector(sel); if (el) el.textContent = txt; };
  setTxt('[data-role="valor-subtotal"]', 'R$ 0,00');
  setTxt('[data-role="valor-frete"]',    'R$ 0,00');
  setTxt('[data-role="valor-seguro"]',   'R$ 0,00');
  setTxt('[data-role="valor-total"]',    'R$ 0,00');
}

// Executa a limpeza (server + UI) quando o modal for fechado
async function finalizeApprovedFlow() {
  try { await clearCartNow(); } catch {}
  renderEmptyCartUI();

  // avisa o header pra atualizar a contagem
  document.dispatchEvent(new CustomEvent('cart:changed', {
    detail: { source: 'payment_approved' }
  }));

  // (opcional, caso queira forçar já)
  if (typeof refreshCartBadge === 'function') {
    refreshCartBadge();
  }
}



    // abrir modal de endereço
    if (finalizarBtn) {
      finalizarBtn.addEventListener('click', function() {
        const retirar = document.getElementById('entrega_retirar')?.checked;
        const selFrete = document.querySelector('input[name="shipping_option"]:checked');
        const freteValor = parseFloat(document.getElementById('frete_valor')?.value || '0');

        if (!retirar) {
          if (freteValor <= 0) {
            alert('O frete não pode ser R$ 0,00. Recalcule e escolha uma opção válida (PAC ou SEDEX).');
            return;
          }
          if (!selFrete) {
            alert('Selecione uma opção de entrega (frete) ou Retirar na loja.');
            return;
          }

        }
        openModal(modal);
      });
    }

    // fechar modal de endereço
    [closeBtn, cancelBtn].forEach(btn => {
      if (btn) btn.addEventListener('click', () => closeModal(modal));
    });
    window.addEventListener('click', function(e) {
      if (e.target === modal) closeModal(modal);
      if (e.target === mpModal) closePayment();
    });

    // ====== MP SDK ======
    const mp = new MercadoPago('APP_USR-72f67442-bdc8-4d48-b242-9b575c4da82c', {
      locale: 'pt-BR'
    });
    const bricksBuilder = mp.bricks();
    let paymentController = null,
      statusController = null;
      

    // normaliza número (aceita "1.234,56" e "1234.56")
    const toNumber = (v) => {
      if (typeof v === 'number') return v;
      const s = String(v).replace(/\./g, '').replace(',', '.').replace(/[^\d.]/g, '');
      const n = parseFloat(s);
      return isNaN(n) ? 0 : n;
    };

    // === submit do modal: cria venda (JSON) e abre o Brick ===
    if (submitBtn) {
      submitBtn.addEventListener('click', async function() {
        const form = document.getElementById('simpleForm');
        if (!form.checkValidity()) {
          form.reportValidity();
          return;
        }

        // Validação extra: garantir que o frete está correto
        const freteValor = parseFloat(document.getElementById('frete_valor')?.value || '0');
        const retirar = document.getElementById('entrega_retirar')?.checked;

        if (!retirar && freteValor <= 0) {
          alert('Por favor, calcule e selecione uma opção de frete válida antes de continuar.');
          return;
        }

        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Processando...';
        submitBtn.disabled = true;



try {
  const fd = new FormData(form);
  // garanta chaves únicas
  fd.set('mp_json', '1');

  // pega o frete dos inputs ocultos
  fd.set('frete_valor',   document.getElementById('frete_valor')?.value || '0');
  fd.set('frete_servico', document.getElementById('frete_servico')?.value || '');

  // pega o ID do serviço (desktop OU mobile)
  const selDesk = document.querySelector('input[name="shipping_option"]:checked');
  const selMob  = document.querySelector('input[name="shipping_option_ms"]:checked');
  const sel     = selDesk || selMob;
  fd.set('frete_service_id', sel?.dataset.id || sel?.value || '');

  // ===== LOG PRÉ-POST (carrinho.php)
  const dumpFD = (formData) => {
    const o = {};
    for (const [k, v] of formData.entries()) o[k] = v;
    return o;
  };
  console.groupCollapsed('%c[CHECKOUT] Pré-POST carrinho.php','color:#0aa');
  console.log('URL', 'carrinho.php');
  console.table(dumpFD(fd));
  console.groupEnd();

  const resp = await fetch('carrinho.php', {
    method: 'POST',
    headers: {
      'X-Requested-With': 'XMLHttpRequest',
      'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
    },
    body: fdToUrlParams(fd)

  });

  // ===== LOG RESPOSTA (carrinho.php)
  const raw = await resp.clone().text().catch(()=> '');
  console.groupCollapsed('%c[CHECKOUT] Resposta carrinho.php','color:#0aa');
  console.log('HTTP', resp.status);
  console.log('Raw', raw);
  console.groupEnd();

  if (!resp.ok) throw new Error('Falha ao criar venda');

  const data = JSON.parse(raw || '{}');
  if (!data?.ok) {
    console.error('[CHECKOUT] JSON com erro', data);
    throw new Error(data?.error || 'Falha ao criar venda');
  }

  window.MP_CHECKOUT = {
    total: Number(data.total),
    email: data.payer_email || document.getElementById('email').value || 'sem@email.com',
    vendaId: Number(data.venda_id),
    vendaTipo: data.venda_tipo,
    order_token: data.order_token
  };

  // ===== LOG OBJETO QUE IRÁ PARA O BRICK
  console.groupCollapsed('%c[CHECKOUT] MP_CHECKOUT','color:#0aa');
  console.log(window.MP_CHECKOUT);
  console.groupEnd();

  closeModal(modal);
  openModal(mpModal);
  await renderPaymentBrick();
} catch (e) {
  console.error(e);
  alert('Não foi possível iniciar o pagamento. Tente novamente.');
} finally {
  submitBtn.innerHTML = '<i class="fas fa-check me-2"></i> Confirmar';
  submitBtn.disabled = false;
}



      });
    }

    // === Payment Brick ===
    async function renderPaymentBrick() {
      const el = document.getElementById('paymentBrick_container');
      if (!el) {
        alert('Container do pagamento não encontrado.');
        return;
      }

      const {
        total,
        email
      } = window.MP_CHECKOUT || {};
      const amount = toNumber(total);
      if (!(amount > 0)) {
        alert('Valor do pedido inválido.');
        return;
      }

      if (paymentController) paymentController.unmount();
      if (statusController) statusController.unmount();
      console.log('SDK script tag:',
        document.querySelector('script[src*="sdk.mercadopago.com/js/v2"]')?.src);
      console.log('typeof MercadoPago =', typeof window.MercadoPago);

      paymentController = await bricksBuilder.create('payment', 'paymentBrick_container', {
        initialization: {
          amount,
          payer: {
            email
          }
        },
        // ⬇️ AQUI: paymentMethods precisa estar dentro de "customization"
        customization: {
          paymentMethods: {
            creditCard: 'all', // todas as bandeiras de crédito
            debitCard: 'all', // opcional: débito, se disponível
            bankTransfer: ['pix'], // garante o Pix
            ticket: false, // desliga boleto (opcional)
            atm: false // não usado no BR
          }
        },
        callbacks: {
          onReady: () => {},
          onError: (err) => {
            const detail = (() => {
              try {
                return JSON.stringify(err, Object.getOwnPropertyNames(err));
              } catch {
                try {
                  return JSON.stringify(err);
                } catch {
                  return String(err);
                }
              }
            })();
            console.error('[MP] payment onError:', err);
            alert('Falha ao montar o Payment Brick.\n\nDetalhe: ' + detail);
          },
          onSubmit: ({
            formData
          }) => new Promise(async (resolve, reject) => {
            try {
  const { vendaId, vendaTipo, email: payerEmail, total, order_token } = window.MP_CHECKOUT;
  const isPix = (formData.payment_method_id === 'pix');

  const payerFromForm = formData.payer || {};
  const payer = {
    email: payerEmail,
    identification: payerFromForm.identification ? {
      type:  payerFromForm.identification.type || 'CPF',
      number: String(payerFromForm.identification.number || '').replace(/\D/g, '')
    } : undefined
  };

  const url = isPix ? 'mercadopago/pagar-pix.php' : 'mercadopago/pagar-cartao.php';

  const base = {
    transaction_amount: Number(total),
    venda_id: vendaId,
    venda_tipo: vendaTipo,
    order_token,
    payer
  };

  const body = isPix ? base : {
    ...base,
    token: formData.token,
    installments: formData.installments,
    payment_method_id: formData.payment_method_id,
    issuer_id: formData.issuer_id
  };

  // ===== LOG PRÉ-POST (Mercado Pago)
  console.groupCollapsed(`%c[MP] Pré-POST ${url}`,'color:#7a3');
  console.log('URL', url);
  console.log('Body', body);
  console.groupEnd();

  const res = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body)
  });

  // ===== LOG RESPOSTA (Mercado Pago)
  const raw = await res.clone().text().catch(()=> '');
  console.groupCollapsed(`%c[MP] Resposta ${url}`,'color:#7a3');
  console.log('HTTP', res.status);
  console.log('Raw', raw);
  console.groupEnd();

  if (!res.ok) {
    throw new Error(`HTTP ${res.status} ${raw}`);
  }

  const p = JSON.parse(raw || '{}');
  if (!p?.id) throw new Error(p?.error || 'Resposta inválida do servidor');

  await renderStatusScreen(String(p.id));
  resolve();
} catch (e) {
  console.error(e);
  alert('Erro ao criar pagamento: ' + (e.message || e));
  reject(e);
}

          })

        }
      });

    }

    // === Status Screen Brick ===
    async function renderStatusScreen(paymentId) {
      document.getElementById('paymentBrick_container').style.display = 'none';
      const statusEl = document.getElementById('statusScreenBrick_container');
      statusEl.style.display = 'block';
      statusController = await bricksBuilder.create('statusScreen', 'statusScreenBrick_container', {
        initialization: {
          paymentId
        },
        callbacks: {
          onReady: () => {},
          onError: (e) => {
            console.error(e);
            alert('Erro ao exibir status.');
          }
        }
      });
    const tok = (window.MP_CHECKOUT && window.MP_CHECKOUT.order_token) || '';
  if (tok) {
        // se já tinha watcher anterior, mata
 // mata watcher anterior (se existir)
if (typeof window.orderWatcherStop === 'function') {
  window.orderWatcherStop();
  window.orderWatcherStop = null;
}

window.__APPROVED_GUARD = false;

window.orderWatcherStop = startOrderWatcher(tok, {
  intervalMs: 5000,
  timeoutMs: 10 * 60 * 1000, // 10min

  onApproved: async () => {
    // garante 1x só
    if (window.__APPROVED_GUARD) return;
    window.__APPROVED_GUARD = true;

    // para watcher
    if (typeof window.orderWatcherStop === 'function') {
      window.orderWatcherStop();
      window.orderWatcherStop = null;
    }

    // ====== SEU CÓDIGO EXISTENTE (mantido) ======
    window.__APPROVED_WAITING_TO_CLEAR = false;

    const statusEl = document.getElementById('statusScreenBrick_container');
    if (statusEl) {
      if (!statusEl.querySelector('[data-paid-check="1"]')) {
        const box = document.createElement('div');
        box.setAttribute('data-paid-check', '1');
        box.className = 'alert alert-success';
        box.style.display = 'flex';
        box.style.alignItems = 'center';
        box.style.gap = '12px';
        box.style.padding = '16px';

        box.innerHTML = `
          <div style="
            width:46px;height:46px;border-radius:999px;
            display:flex;align-items:center;justify-content:center;
            background:#22c55e;color:#fff;font-weight:900;font-size:24px;
          ">✓</div>
          <div>
            <div style="font-weight:800;font-size:16px;">Pix confirmado!</div>
            <div style="font-size:13px;opacity:.9;">Carrinho limpo com sucesso.</div>
            <button type="button" id="btnBackToCart" class="btn btn-sm btn-success mt-2">
              Voltar ao carrinho
            </button>
          </div>
        `;
        statusEl.prepend(box);

        setTimeout(() => {
          document.getElementById('btnBackToCart')?.addEventListener('click', () => {
            closePayment();
          });
        }, 0);
      }
    }

    try { await clearCartNow(); } catch {}
    renderEmptyCartUI();

    document.dispatchEvent(new CustomEvent('cart:changed', {
      detail: { source: 'payment_approved' }
    }));
    if (typeof refreshCartBadge === 'function') refreshCartBadge();
  },

  onRejected: (info) => {
    if (typeof window.orderWatcherStop === 'function') {
      window.orderWatcherStop();
      window.orderWatcherStop = null;
    }
    console.warn('Pagamento rejeitado.', info);
  }
});


  let approvedOnce = false;

    startOrderWatcher(tok, {
      intervalMs: 5000,
      timeoutMs: 10 * 60 * 1000, // 10min (Pix pode demorar)
     onApproved: async () => {
  // não deixa o closePayment limpar de novo
  window.__APPROVED_WAITING_TO_CLEAR = false;

  // 1) mostra check na tela (dentro do Status Screen)
  const statusEl = document.getElementById('statusScreenBrick_container');
  if (statusEl) {
    // evita duplicar se o watcher chamar 2x
    if (!statusEl.querySelector('[data-paid-check="1"]')) {
      const box = document.createElement('div');
      box.setAttribute('data-paid-check', '1');
      box.className = 'alert alert-success';
      box.style.display = 'flex';
      box.style.alignItems = 'center';
      box.style.gap = '12px';
      box.style.padding = '16px';

      box.innerHTML = `
        <div style="
          width:46px;height:46px;border-radius:999px;
          display:flex;align-items:center;justify-content:center;
          background:#22c55e;color:#fff;font-weight:900;font-size:24px;
        ">✓</div>
        <div>
          <div style="font-weight:800;font-size:16px;">Pix confirmado!</div>
          <div style="font-size:13px;opacity:.9;">Carrinho limpo com sucesso.</div>
          <button type="button" id="btnBackToCart" class="btn btn-sm btn-success mt-2">
            Voltar ao carrinho
          </button>
        </div>
      `;
      statusEl.prepend(box);

      // botão fecha o modal
      setTimeout(() => {
        document.getElementById('btnBackToCart')?.addEventListener('click', () => {
          closePayment();
        });
      }, 0);
    }
  }

  // 2) limpa no servidor + atualiza UI do carrinho agora
  try { await clearCartNow(); } catch {}
  renderEmptyCartUI();

  // 3) atualiza badge/contagem do header
  document.dispatchEvent(new CustomEvent('cart:changed', {
    detail: { source: 'payment_approved' }
  }));
  if (typeof refreshCartBadge === 'function') refreshCartBadge();
}

,
      onRejected: () => {
        // se quiser notificar rejeição automaticamente
        console.warn('Pagamento rejeitado.');
      }
    });
  }
}
    // === helpers: esvaziar carrinho (chama endpoint) ===
async function clearCartNow() {
  try {
    const res = await fetch('checkout/clear_cart.php', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const j = await res.json().catch(()=>({}));
    return !!j?.ok;
  } catch { return false; }
}

// === polling do status da venda ===
function startOrderWatcher(orderToken, {intervalMs=2500, timeoutMs=120000, onApproved, onRejected} = {}) {
  const t0 = Date.now();
  let timer = null;

  const tick = async () => {
    try {
      const res = await fetch(`checkout/status.php?token=${encodeURIComponent(orderToken)}`, {cache:'no-store'});
      const j = await res.json();
      const s = (j?.status || '').toLowerCase();
      if (s === 'aprovado') { onApproved?.(); return; }
      if (s === 'rejeitado') { onRejected?.(j); return; }
    } catch (e) { /* ignora e tenta de novo */ }

    if ((Date.now() - t0) >= timeoutMs) return; // encerra silenciosamente
    timer = setTimeout(tick, intervalMs);
  };

  tick();
  return () => { if (timer) clearTimeout(timer); };
}


    // fechar modal do MP
    // fechar modal do MP (PATCH: dispara limpeza se já aprovado)
function closePayment() {
  // mata watcher
  if (typeof window.orderWatcherStop === 'function') {
    window.orderWatcherStop();
    window.orderWatcherStop = null;
  }
  window.__APPROVED_GUARD = false;

  if (paymentController) {
    paymentController.unmount();
    paymentController = null;
  }
  if (statusController) {
    statusController.unmount();
    statusController = null;
  }

  document.getElementById('paymentBrick_container').style.display = 'block';
  document.getElementById('statusScreenBrick_container').style.display = 'none';
  closeModal(mpModal);
}


    if (closeMp) closeMp.addEventListener('click', closePayment);
    // Envia o form disparando o evento 'submit' (para o e.preventDefault() funcionar)
    function triggerAjaxSubmit(form) {
      if (!form) return;
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit(); // dispara o submit "de verdade"
      } else {
        // fallback: cria um botão submit temporário e clica nele
        const tmp = document.createElement('button');
        tmp.type = 'submit';
        tmp.style.display = 'none';
        form.appendChild(tmp);
        tmp.click();
        form.removeChild(tmp);
      }
    }

    // ====== (mantém seu JS de carrinho: +/- quantidade e máscara CEP) ======
    // PATCH: persiste quantidade no backend (carrinho_itens) sem depender de reload
    const decreaseBtns = document.querySelectorAll('.decrease-btn');
    const increaseBtns = document.querySelectorAll('.increase-btn');
    const quantityInputs = document.querySelectorAll('.cart-quantity-input');

    // guarda o valor anterior (para rollback em erro)
    quantityInputs.forEach(i => i.setAttribute('data-prev', i.value || '1'));

    function clampQty(v) {
      const n = parseInt(v, 10);
      return (isNaN(n) || n < 1) ? 1 : n;
    }

    async function persistQty(itemId, qty) {
      const res = await fetch('carrinho.php', {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
        },
        body: new URLSearchParams({
          acao: 'set_item_qtd',
          item_id: itemId,
          quantidade: String(qty)
        })
      });

      const raw = await res.text().catch(() => '');
      let data = {};
      try { data = JSON.parse(raw || '{}'); } catch { data = {}; }

      if (!res.ok || !data.ok) {
        throw new Error(data.error || raw || ('HTTP ' + res.status));
      }
      return clampQty(data.quantidade ?? qty);
    }

    decreaseBtns.forEach(btn => btn.addEventListener('click', async function() {
      const itemId = this.getAttribute('data-item-id');
      const input = document.querySelector(`.cart-quantity-input[data-item-id="${itemId}"]`);
      if (!input) return;

      const prev = clampQty(input.value);
      const next = Math.max(1, prev - 1);
      if (next === prev) return;

      input.value = next; // preview imediato
      try {
        const saved = await persistQty(itemId, next);
        input.value = saved;
        input.setAttribute('data-prev', String(saved));
      } catch (e) {
        console.error('Falha ao diminuir quantidade:', e);
        input.value = prev;
      }
    }));

    increaseBtns.forEach(btn => btn.addEventListener('click', async function() {
      const itemId = this.getAttribute('data-item-id');
      const input = document.querySelector(`.cart-quantity-input[data-item-id="${itemId}"]`);
      if (!input) return;

      const prev = clampQty(input.value);
      const next = prev + 1;

      input.value = next; // preview imediato
      try {
        const saved = await persistQty(itemId, next);
        input.value = saved;
        input.setAttribute('data-prev', String(saved));
      } catch (e) {
        console.error('Falha ao aumentar quantidade:', e);
        input.value = prev;
      }
    }));

    quantityInputs.forEach(input => input.addEventListener('change', async function() {
      const itemId = this.getAttribute('data-item-id');
      const prev = clampQty(this.getAttribute('data-prev') || this.value);
      const next = clampQty(this.value);

      this.value = next;
      try {
        const saved = await persistQty(itemId, next);
        this.value = saved;
        this.setAttribute('data-prev', String(saved));
      } catch (e) {
        console.error('Falha ao salvar quantidade:', e);
        this.value = prev;
      }
    }));

    ['cep-input', 'msCep'].forEach(id => {
      const el = document.getElementById(id);
      if (el) {
        el.addEventListener('input', function(e) {
          let v = e.target.value.replace(/\D/g, '');
          if (v.length > 5) v = v.substring(0, 5) + '-' + v.substring(5, 8);
          e.target.value = v;
        });
      }
    });

  });
</script>
<script>
  function moneyBRL(n) {
    return new Intl.NumberFormat('pt-BR', {
      style: 'currency',
      currency: 'BRL'
    }).format(n);
  }

  function aplicarFrete(valor, servico) {
    const freteEl = document.querySelector('[data-role="valor-frete"]');
    const totalEl = document.querySelector('[data-role="valor-total"]');
    const subEl = document.querySelector('[data-role="valor-subtotal"]');
    const descEl = document.querySelector('[data-role="valor-desconto"]');

    const subtotal = parseFloat(subEl?.dataset.raw || '0');
    const desconto = parseFloat(descEl?.dataset.raw || '0');

    // Seguro é sempre 1,949% do subtotal de itens
    const seguro = +(subtotal * 0.01949).toFixed(2);

    const frete = Math.max(0, parseFloat(valor || 0));
    const total = Math.max(0, subtotal - desconto) + frete + seguro;

    if (freteEl) freteEl.textContent = moneyBRL(frete);
    if (totalEl) totalEl.textContent = moneyBRL(total);

    // prepara POST do checkout
    const inValor = document.getElementById('frete_valor');
    const inServ = document.getElementById('frete_servico');
    if (inValor) inValor.value = frete.toFixed(2);
    if (inServ) inServ.value = servico || '';

    const inId = document.getElementById('frete_service_id');
    const marked = document.querySelector('input[name="shipping_option"]:checked')
                || document.querySelector('input[name="shipping_option_ms"]:checked');
    if (inId) inId.value = marked?.dataset.id || marked?.value || '';

  }



  // radios de frete
  document.querySelectorAll('input[name="shipping_option"]').forEach(r => {
    r.addEventListener('change', atualizarFreteDaSelecao);
  });
  // também escuta o grupo MOBILE e aplica da mesma forma
  document.querySelectorAll('input[name="shipping_option_ms"]').forEach(r => {
    r.addEventListener('change', () => {
      const sel = document.querySelector('input[name="shipping_option_ms"]:checked');
      if (!sel) return;
      aplicarFrete(sel.dataset.valor, sel.dataset.servico);
      const inId = document.getElementById('frete_service_id');
      if (inId) inId.value = sel.dataset.id || '';

      // opcional: espelha a escolha no grupo desktop (se existir)
      const desk = document.querySelector(`input[name="shipping_option"][data-id="${sel.dataset.id}"]`);
      if (desk) desk.checked = true;
      persistirEscolhaFrete(sel.value || sel.dataset.id);
    });
  });


  // integração com “Retirar na loja” (se você tiver o toggleEntrega do passo anterior)
  function toggleEntrega(tipo) {
    const freteBox = document.getElementById('box-frete');
    const retirarBox = document.getElementById('box-retirar');
    const finalizarBtn = document.getElementById('finalizar-compra-btn');

    if (tipo === 'retirar') {
      if (freteBox) freteBox.style.display = 'none';
      if (retirarBox) retirarBox.style.display = 'block';
      if (finalizarBtn) finalizarBtn.style.display = 'none'; // esconde o botão checkout
      aplicarFrete(0, 'RETIRAR');
    } else {
      if (freteBox) freteBox.style.display = 'block';
      if (retirarBox) retirarBox.style.display = 'none';
      if (finalizarBtn) finalizarBtn.style.display = ''; // mostra de novo
      const sel = document.querySelector('input[name="shipping_option"]:checked');
      if (sel) {
        atualizarFreteDaSelecao();
      } else {
        // limpa visual e campos ocultos se nada estiver selecionado
        aplicarFrete(0, '');
        const inId = document.getElementById('frete_service_id');
        if (inId) inId.value = '';
      }

    }
  }


  // inicializa valores na carga
  document.addEventListener('DOMContentLoaded', () => {
    // estado inicial
    if (document.getElementById('entrega_retirar')?.checked) {
      toggleEntrega('retirar');
    } else {
      toggleEntrega('frete');
    }

    // quando o usuário trocar a opção
    document.getElementById('entrega_frete')?.addEventListener('click', () => toggleEntrega('frete'));
    // força atualização dos totals/hidden com o radio já marcado (desktop ou mobile)
    let sel = document.querySelector('input[name="shipping_option"]:checked') ||
      document.querySelector('input[name="shipping_option_ms"]:checked');
    if (sel) {
      aplicarFrete(sel.dataset.valor, sel.dataset.servico);
      const inId = document.getElementById('frete_service_id');
      if (inId) inId.value = sel.dataset.id || '';
    }
    document.getElementById('entrega_retirar')?.addEventListener('click', () => toggleEntrega('retirar'));
  });
  async function persistirEscolhaFrete(serviceId) {
    try {
      await fetch('carrinho.php', {
        method: 'POST',
        headers: {
          'X-Requested-With': 'XMLHttpRequest',
          'Content-Type': 'application/x-www-form-urlencoded'
        },
        body: new URLSearchParams({
          acao: 'escolher_frete',
          shipping_option: serviceId
        })
      });
    } catch (e) {
      console.error('Falha ao persistir frete:', e);
    }
  }


  function atualizarFreteDaSelecao() {
    const sel = document.querySelector('input[name="shipping_option"]:checked');
    if (!sel) return;
    aplicarFrete(sel.dataset.valor, sel.dataset.servico);

    const inId = document.getElementById('frete_service_id');
    if (inId) inId.value = sel.dataset.id || '';
    persistirEscolhaFrete(sel.value || sel.dataset.id);
  }
  document.getElementById('btnDadosIncorretos')?.addEventListener('click', function() {
    window.open('perfil_user.php', '_blank');
  });

  // barra fixa (mobile) → aciona o mesmo botão do desktop
  document.getElementById('cbFinalizar')?.addEventListener('click', () => {
    document.getElementById('finalizar-compra-btn')?.click();
  });

  // atualizar total da barra quando o frete muda
  function atualizarBarraTotal() {
    const totalEl = document.querySelector('[data-role="valor-total"]');
    const cb = document.getElementById('cbTotal');
    if (totalEl && cb) cb.textContent = totalEl.textContent;
  }
  // ===== Bottom Sheet (Resumo) =====
  function syncMobileSummary() {
    const get = (sel) => document.querySelector(sel);
    const put = (key, val) => {
      const el = document.querySelector(`[data-ms="${key}"]`);
      if (el) el.textContent = val;
    };
    // expõe para quem chama via window.*
window.syncMobileSummary = syncMobileSummary;


    // lê dos spans já existentes no resumo desktop
    put('subtotal', get('[data-role="valor-subtotal"]')?.textContent || '—');
    put('desconto', get('[data-role="valor-desconto"]')?.textContent || '—');
    put('frete', get('[data-role="valor-frete"]')?.textContent || '—');
    put('seguro', get('[data-role="valor-seguro"]')?.textContent || '—');
    put('total', get('[data-role="valor-total"]')?.textContent || '—');
  }
  <?php unset($_SESSION['erro_cupom']); ?>

    (function initBottomSheet() {
      const sheet = document.getElementById('msheet');
      const openBtn = document.getElementById('cbResumo');
      const openBtn2 = document.getElementById('cbResumoBtn');
      const closeBtns = [document.getElementById('msClose'), document.getElementById('msBackdrop')];
      const goPay = document.getElementById('msGoPay');

      if (!sheet) return;

      const open = () => {
        syncMobileSummary();
        sheet.classList.add('open');
        sheet.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
      };
      window.__msOpen = open;
      const close = () => {
        sheet.classList.remove('open');
        sheet.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
      };

      openBtn?.addEventListener('click', open);
      openBtn2?.addEventListener('click', open);
      closeBtns.forEach(b => b?.addEventListener('click', close));
      goPay?.addEventListener('click', () => {
        if (!window.IS_LOGGED) {
          // fecha o sheet antes
          const sheet = document.getElementById('msheet');
          sheet?.classList.remove('open');
          document.body.style.overflow = '';

          if (typeof window.openLoginModal === 'function') {
            window.openLoginModal();
          } else {
            window.location.href = 'login.php?next=carrinho.php';
          }
          return;
        }
        const retirar = document.getElementById('msOptRetirar')?.checked;
        const freteValor = parseFloat(document.getElementById('frete_valor')?.value || '0');

        if (!retirar && freteValor <= 0) {
          alert('O frete não pode ser R$ 0,00. Recalcule e escolha uma opção válida (PAC ou SEDEX).');
          return;
        }

        close();
        document.getElementById('finalizar-compra-btn')?.click();
      });


      // sempre que o total da barra for atualizado, atualiza também o sheet (se estiver aberto)
      const _atualizarBarraTotal = window.atualizarBarraTotal;
      window.atualizarBarraTotal = function() {
        _atualizarBarraTotal && _atualizarBarraTotal();
        if (sheet.classList.contains('open')) syncMobileSummary();
      };
    })();
  // ===== Mantém o Resumo MOBILE aberto após aplicar cupom / calcular frete =====
  (function persistMobileSheet() {
    const isMobile = () => window.matchMedia('(max-width: 576px)').matches;

    function markToReopen() {
      try {
        sessionStorage.setItem('ms-open', '1');
        // salva qual opção estava ativa (frete/retirar) para reabrir no mesmo estado
        const tipo = document.getElementById('msOptRetirar')?.checked ? 'retirar' : 'frete';
        sessionStorage.setItem('ms-tipo', tipo);
      } catch (e) {}
    }

    // Assina TODOS os forms que disparam reload no contexto do resumo
    function wire() {
      if (!isMobile()) return;

      // 1) Dentro do bottom sheet (mobile): cupom e frete
      document.querySelectorAll('#msheet form').forEach(f => {
        f.addEventListener('submit', markToReopen, {
          once: false
        });
      });

      // 2) Caso o usuário use os forms “desktop” estando em viewport mobile
      const desktopFrete = document.querySelector('#box-frete form');
      if (desktopFrete) desktopFrete.addEventListener('submit', markToReopen, {
        once: false
      });

      const desktopCupom = document.querySelector('.order-summary .coupon-form');
      if (desktopCupom) desktopCupom.addEventListener('submit', markToReopen, {
        once: false
      });
    }

    // Inicializa os listeners (e reanexa se a viewport mudar)
    wire();
    window.addEventListener('resize', wire);

    // Se houve POST e a página recarregou, reabre o resumo automaticamente
    document.addEventListener('DOMContentLoaded', () => {
      if (isMobile() && sessionStorage.getItem('ms-open') === '1') {
        // restaura a opção selecionada (frete/retirar)
        const tipo = sessionStorage.getItem('ms-tipo') || 'frete';
        if (tipo === 'retirar') {
          document.getElementById('msOptRetirar')?.click();
        } else {
          document.getElementById('msOptFrete')?.click();
        }

        // tenta usar a função exposta; se não existir, simula clique no botão
        if (typeof window.__msOpen === 'function') {
          window.__msOpen();
        } else {
          document.getElementById('cbResumoBtn')?.click();
        }

        // limpa os flags (para não reabrir “para sempre”)
        sessionStorage.removeItem('ms-open');
        sessionStorage.removeItem('ms-tipo');
      }
    });
  })();
  // Se houver mensagem de erro de cupom, reabre e rola até o aviso/input
  document.addEventListener('DOMContentLoaded', () => {
    const panel = document.querySelector('#msheet .ms-panel');
    const msg = document.querySelector('#msheet .ms-coupon-msg:not([hidden])');
    const input = document.querySelector('#msheet .ms-coupon-input');

    if (msg) {
      // garante que o resumo está aberto mesmo sem clicar
      if (typeof window.__msOpen === 'function') {
        window.__msOpen();
      } else {
        document.getElementById('cbResumoBtn')?.click();
      }

      // rola levemente para o aviso ficar visível
      setTimeout(() => {
        panel?.scrollTo({
          top: msg.offsetTop - 40,
          behavior: 'smooth'
        });
        input?.focus();
      }, 120);
    }
  });

  // Se houver mensagem de erro de frete, reabre e rola até o aviso
  document.addEventListener('DOMContentLoaded', () => {
    const panel = document.querySelector('#msheet .ms-panel');
    const msg = document.querySelector('#msheet .ms-frete-msg:not([hidden])');
    const cep = document.getElementById('msCep'); // campo CEP no mobile

    if (msg) {
      if (typeof window.__msOpen === 'function') {
        window.__msOpen();
      } else {
        document.getElementById('cbResumoBtn')?.click();
      }

      setTimeout(() => {
        panel?.scrollTo({
          top: msg.offsetTop - 40,
          behavior: 'smooth'
        });
        cep?.focus();
      }, 120);
    }
  });



  // ---- Sincroniza seleção (desktop <-> mobile) ----
  const msOptFrete = document.getElementById('msOptFrete');
  const msOptRetirar = document.getElementById('msOptRetirar');
  const msBoxFrete = document.getElementById('msBoxFrete');
  const msBoxRetirar = document.getElementById('msBoxRetirar');

  function applyMobileEntrega(tipo) {
    // Alterna caixas no bottom sheet
    if (tipo === 'retirar') {
      msBoxFrete.style.display = 'none';
      msBoxRetirar.style.display = 'block';
    } else {
      msBoxFrete.style.display = 'block';
      msBoxRetirar.style.display = 'none';
    }
    // Chama o mesmo controlador do desktop (atualiza totais/visuais)
    toggleEntrega(tipo);
    // Atualiza o resumo mobile (valores) se estiver aberto
    syncMobileSummary();
  }

  // Troca feita no mobile
  msOptFrete?.addEventListener('change', () => {
    if (msOptFrete.checked) applyMobileEntrega('frete');
  });
  msOptRetirar?.addEventListener('change', () => {
    if (msOptRetirar.checked) applyMobileEntrega('retirar');
  });

  // Se o usuário mexer nos radios do desktop enquanto o sheet estiver aberto
  document.getElementById('entrega_frete')?.addEventListener('change', () => {
    if (document.getElementById('msheet')?.classList.contains('open')) {
      msOptFrete.checked = true;
      applyMobileEntrega('frete');
    }
  });
  document.getElementById('entrega_retirar')?.addEventListener('change', () => {
    if (document.getElementById('msheet')?.classList.contains('open')) {
      msOptRetirar.checked = true;
      applyMobileEntrega('retirar');
    }
  });


  // injeta pós-cálculo de frete
  const _aplicarFrete = aplicarFrete;
  aplicarFrete = function(valor, servico) {
    _aplicarFrete(valor, servico);
    atualizarBarraTotal();
  };
  document.addEventListener('DOMContentLoaded', atualizarBarraTotal);
  document.addEventListener('DOMContentLoaded', () => {
    function limparCep(inputId, btnId) {
      const cepInput = document.getElementById(inputId);
      const clearBtn = document.getElementById(btnId);

      if (cepInput && clearBtn) {
        clearBtn.addEventListener('click', async () => {
          // 1. Limpa input
          cepInput.value = '';

          // 2. Zera frete na sessão
          await fetch('carrinho.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded'
            },
            body: new URLSearchParams({
              acao: 'calcular_frete',
              cep_destino: ''
            })
          });

          // 3. Atualiza UI numérica
          aplicarFrete(0, '');
          atualizarBarraTotal();

          // 4. Some com as opções de frete
          document.querySelectorAll('.lista-frete, .ms-lista-frete').forEach(el => {
            el.innerHTML = `
    <p class="text-muted small mb-3">
      Informe o CEP acima e clique em <em>Calcular frete</em> para ver opções como PAC e SEDEX.
    </p>`;
          });
        });
      }
    }


    // Desktop
    limparCep('cep-input', 'clearCepBtn');
    // Mobile
    limparCep('msCep', 'clearMsCepBtn');
  });


  document.addEventListener('DOMContentLoaded', function() {
    // garante que ao recarregar a página o body volte com scroll
    document.body.style.overflow = '';
  });
  document.querySelectorAll('form.update-quantity-form').forEach((form) => {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const fd = new FormData(form);
      // marca como AJAX
      const params = new URLSearchParams(fd);
      try {
        const resp = await fetch(form.action || 'carrinho.php', {
          method: 'POST',
          headers: {
            'X-Requested-With': 'XMLHttpRequest',
            'Content-Type': 'application/x-www-form-urlencoded'
          },
          body: params
        });
        // Atualize só os valores que mudam (subtotal/total) se quiser,
        // mas como você já recalcula tudo client-side para frete/total,
        // muitas vezes dá para não fazer nada aqui.
        // Se preferir, force um recálculo leve do subtotal no DOM.
      } catch (err) {
        console.error('Falha ao atualizar quantidade:', err);
      }
    });
  });
</script>
<script>
  // --- helpers ---
  function parseBRL(txt) {
    // aceita "R$ 1.234,56" ou "1.234,56" etc.
    const s = String(txt).replace(/[^\d,.-]/g, '').replace(/\./g, '').replace(',', '.');
    const n = parseFloat(s);
    return isNaN(n) ? 0 : n;
  }

  function moneyBRL(n) {
    return new Intl.NumberFormat('pt-BR', {
      style: 'currency',
      currency: 'BRL'
    }).format(n);
  }

  function recalcResumo() {
    // soma todos os subtotais da tabela (desktop) e dos cards (mobile) se existirem
    let subtotal = 0;

    // desktop
    document.querySelectorAll('.cart-table tbody tr .cart-subtotal').forEach(el => {
      subtotal += parseBRL(el.textContent);
    });
    // se a tabela não estiver visível (mobile), usa os cards
    if (subtotal === 0) {
      document.querySelectorAll('.cart-mobile .cc-subtotal').forEach(el => {
        subtotal += parseBRL(el.textContent);
      });
    }

    // desconto (já renderizado)
    const descEl = document.querySelector('[data-role="valor-desconto"]');
    const desconto = descEl ? parseFloat(descEl.dataset.raw || '0') : 0;

    // frete (mantém o que está visível)
    const freteEl = document.querySelector('[data-role="valor-frete"]');
    const frete = freteEl ? parseBRL(freteEl.textContent) : 0;

    // seguro 1,949% do subtotal de itens
    const seguro = +(subtotal * 0.01949).toFixed(2);

    // aplica no resumo (desktop)
    const subEl = document.querySelector('[data-role="valor-subtotal"]');
    if (subEl) {
      subEl.dataset.raw = String(subtotal.toFixed(2));
      subEl.textContent = moneyBRL(subtotal);
    }
    const segEl = document.querySelector('[data-role="valor-seguro"]');
    if (segEl) {
      segEl.dataset.raw = String(seguro.toFixed(2));
      segEl.textContent = moneyBRL(seguro);
    }
    const totalEl = document.querySelector('[data-role="valor-total"]');
    if (totalEl) {
      const total = Math.max(0, subtotal - desconto) + frete + seguro;
      totalEl.textContent = moneyBRL(total);
    }

    // atualiza barra mobile + bottom sheet se estiver aberto
    if (typeof window.atualizarBarraTotal === 'function') window.atualizarBarraTotal();
    if (typeof window.__msOpen === 'function') {
      // se o resumo estiver aberto, ele mesmo chama o sync; só garante aqui:
      const sheet = document.getElementById('msheet');
      if (sheet && sheet.classList.contains('open') && typeof window.syncMobileSummary === 'function') {
        window.syncMobileSummary();
      }
    }
  }

  function updateLineSubtotalByQty(form) {
    // atualiza a linha (desktop) usando preço unitário * nova quantidade
    const tr = form.closest('tr');
    if (!tr) return;

    const priceCell = tr.querySelector('td:nth-child(3) .cart-product-price');
    const subCell = tr.querySelector('td:nth-child(5) .cart-subtotal');
    const qtyInput = form.querySelector('input[name="quantidade"]');

    if (!priceCell || !subCell || !qtyInput) return;

    const unit = parseBRL(priceCell.textContent);
    const qty = Math.max(1, parseInt(qtyInput.value || '1', 10));
    subCell.textContent = moneyBRL(unit * qty);
  }

  // remove a linha do DOM e trata vazio
  function removeRowAndMaybeEmpty(row) {
    row.remove();

    const anyRowLeft = document.querySelector('.cart-table tbody tr');
    const anyCard = document.querySelector('.cart-mobile .cart-card');

    if (!anyRowLeft && !anyCard) {
      // carrinho vazio: recarrega para mostrar a UI de carrinho vazio (ou troque por um render parcial)
      window.location.reload();
    }
  }
  function setBtnLoading(btn, on = true) {
  if (!btn) return;
  if (on) {
    btn.classList.add('is-loading');
    btn.disabled = true;
    btn.setAttribute('aria-busy', 'true');
  } else {
    btn.classList.remove('is-loading');
    btn.disabled = false;
    btn.removeAttribute('aria-busy');
  }
}


  // --- Delegação de eventos para TODOS os forms de carrinho ---
  // (atualizar/remover/limpar)
 // --- Delegação de eventos para TODOS os forms de carrinho ---
document.addEventListener('submit', async (ev) => {
  const form = ev.target;
  if (!(form instanceof HTMLFormElement)) return;

  const action = (form.getAttribute('action') || '').split('?')[0];
  if (!/carrinho\.php$/i.test(action)) return;

  const acaoEl = form.querySelector('input[name="acao"]');
  const acao = acaoEl ? String(acaoEl.value || '') : '';

  // Deixa o WhatsApp seguir o fluxo normal (sem AJAX)
  if (acao === 'registrar_pedido_whatsapp') return;

  // Liga o loading no "Calcular frete" (desktop e mobile)
  let _freteBtn = null;
  if (acao === 'calcular_frete') {
    _freteBtn = form.querySelector('.ms-frete-btn, .frete-btn, button[type="submit"]');

    setBtnLoading(_freteBtn, true);
  }

  ev.preventDefault();

  try {
    const fd = new FormData(form);
    const res = await fetch(action || 'carrinho.php', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      body: new URLSearchParams(fd)
    });

    if (!res.ok && res.status !== 204) {
      const txt = await res.text().catch(() => '');
      console.error('Erro no POST do carrinho:', res.status, txt);
    }

    if (acao === 'atualizar') {
      updateLineSubtotalByQty(form);
      recalcResumo();
    } else if (acao === 'remover') {
  // tenta ler JSON de forma robusta (e força número)
  let restante = NaN;
  try {
    const ct = (res.headers.get('content-type') || '').toLowerCase();
    if (ct.includes('application/json')) {
      const j = await res.json();
      restante = Number(j?.restante);
    } else {
      const txt = await res.text();
      restante = Number((JSON.parse(txt || '{}') || {}).restante);
    }
  } catch {}

  // remove a linha/card imediatamente
  form.closest('tr')?.remove();
  form.closest('.cart-card')?.remove();

  // também detecta vazio pelo DOM (seguro para mobile e desktop)
  const emptyDOM =
    !document.querySelector('.cart-table tbody tr') &&
    !document.querySelector('.cart-mobile .cart-card');

  if (Number(restante) === 0 || emptyDOM) {
    // usa sua UI pronta de carrinho vazio (sem reload)
    if (typeof renderEmptyCartUI === 'function') {
      renderEmptyCartUI();
      // garante totais zerados visualmente
      try { aplicarFrete(0, ''); } catch {}
      try { atualizarBarraTotal(); } catch {}
    } else {
      // fallback: recarrega
      window.location.reload();
    }
    return;
  }

  // ainda tem itens: só recalcula
  recalcResumo();
}
 else if (acao === 'limpar' || acao === 'aplicar_cupom' || acao === 'remover_cupom' || acao === 'calcular_frete' || acao === 'escolher_frete') {
      window.location.reload();
    }
  } catch (e) {
    console.error('Falha no fetch do carrinho:', e);
    // Se deu erro, libera o botão para tentar de novo
    if (_freteBtn) setBtnLoading(_freteBtn, false);
  }
});


  // Botões +/– e input já chamam requestSubmit() no seu código.
  // Para dar sensação instantânea, atualiza a linha ANTES do retorno do servidor:
  document.addEventListener('click', (ev) => {
    const btn = ev.target.closest('.increase-btn, .decrease-btn');
    if (!btn) return;
    const form = btn.closest('form');
    if (!form) return;
    // espera o valor do input ser alterado pelo seu handler e faz preview
    setTimeout(() => {
      updateLineSubtotalByQty(form);
      recalcResumo();
    }, 0);
  });
  document.addEventListener('change', (ev) => {
    const input = ev.target;
    if (!(input instanceof HTMLInputElement)) return;
    if (input.name === 'quantidade') {
      const form = input.closest('form');
      if (form) {
        updateLineSubtotalByQty(form);
        recalcResumo();
      }
    }
  });



</script>
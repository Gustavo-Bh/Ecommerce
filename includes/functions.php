<?php
declare(strict_types=1);


/* =========================================================
 * SESSÃO
 * ======================================================= */
function iniciarSessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

    $host = $_SERVER['HTTP_HOST'] ?? '';
    $hasDot = (strpos($host, '.') !== false) && !filter_var($host, FILTER_VALIDATE_IP);
    $domain = $hasDot ? '.' . preg_replace('/^www\./i', '', $host) : '';

    $lifetime = 60 * 60 * 24 * 30;
    $path     = '/';
    $secure   = $isHttps;
    $httponly = true;

    // PHP 7.2: assinatura antiga
    session_set_cookie_params($lifetime, $path, $domain ?: '', $secure, $httponly);

    session_start();
}


/* =========================================================
 * HELPERS DE SCHEMA
 * ======================================================= */
function db_has_table(PDO $pdo, string $table): bool
{
    $st = $pdo->prepare("
        SELECT 1
          FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
         LIMIT 1
    ");
    $st->execute([$table]);
    return (bool)$st->fetchColumn();
}

function db_has_column(PDO $pdo, string $table, string $col): bool
{
    $st = $pdo->prepare("
        SELECT 1
          FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = ?
           AND COLUMN_NAME = ?
         LIMIT 1
    ");
    $st->execute([$table, $col]);
    return (bool)$st->fetchColumn();
}

/* =========================================================
 * DESCONTO
 * ======================================================= */
function getDescontoAtivo(PDO $pdo): ?array
{
    if (!db_has_table($pdo, 'descontos')) return null;

    $st = $pdo->query("
        SELECT id, nome, percentual, data_inicio, data_fim
          FROM descontos
         WHERE NOW() BETWEEN data_inicio AND data_fim
         ORDER BY percentual DESC
         LIMIT 1
    ");
    $r = $st ? $st->fetch(PDO::FETCH_ASSOC) : false;

    return $r ? [
        'id' => (int)$r['id'],
        'nome' => $r['nome'],
        'percentual' => (float)$r['percentual'],
    ] : null;
}

function aplicarDesconto(float $valor, float $percentual): float
{
    return round(max(0, $valor * (1 - $percentual / 100)), 2);
}

/* =========================================================
 * PREÇO
 * ======================================================= */
function getPrecoBaseProduto(PDO $pdo, int $produtoId, int $modificacaoId): float
{
    // tenta pegar preco_venda/preco da modificacao, se existirem
    if (db_has_table($pdo, 'produto_modificacoes')) {
        $cols = [];
        if (db_has_column($pdo, 'produto_modificacoes', 'preco_venda')) $cols[] = 'preco_venda';
        if (db_has_column($pdo, 'produto_modificacoes', 'preco')) $cols[] = 'preco';

        if ($cols) {
            $expr = "COALESCE(" . implode(',', $cols) . ", 0)";
            $st = $pdo->prepare("SELECT $expr FROM produto_modificacoes WHERE id = ? LIMIT 1");
            $st->execute([$modificacaoId]);
            $v = (float)($st->fetchColumn() ?: 0);
            if ($v > 0) return $v;
        }
    }

    // fallback: preco do produto
    if (db_has_table($pdo, 'produtos') && db_has_column($pdo, 'produtos', 'preco')) {
        $st = $pdo->prepare("SELECT COALESCE(preco,0) FROM produtos WHERE id = ? LIMIT 1");
        $st->execute([$produtoId]);
        return (float)($st->fetchColumn() ?: 0);
    }

    return 0.0;
}


/* =========================================================
 * VARIAÇÃO
 * ======================================================= */
function obterVariacao(PDO $pdo, int $modificacaoId): ?array
{
    if (!db_has_table($pdo, 'produto_modificacoes')) return null;

    $hasProdutos = db_has_table($pdo, 'produtos');

    $sql = "
        SELECT pm.*" . ($hasProdutos ? ", p.nome AS produto_nome" : "") . "
          FROM produto_modificacoes pm
          " . ($hasProdutos ? "LEFT JOIN produtos p ON p.id = pm.produto_id" : "") . "
         WHERE pm.id = ?
         LIMIT 1
    ";
    $st = $pdo->prepare($sql);
    $st->execute([$modificacaoId]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/* =========================================================
 * CARRINHO ATIVO (CRÍTICO – COMPATÍVEL COM TRIGGERS)
 * ======================================================= */
function carrinhoAtivoId(PDO $pdo, ?int $userId = null): int
{
    iniciarSessao();

    if (!db_has_table($pdo, 'carrinhos')) {
        throw new RuntimeException('Tabela carrinhos não existe.');
    }

    /* =====================
       USUÁRIO LOGADO
    ===================== */
    if ($userId) {
        $st = $pdo->prepare("
            SELECT id
              FROM carrinhos
             WHERE user_id = ?
               AND status = 'aberto'
             LIMIT 1
        ");
        $st->execute([$userId]);
        $id = $st->fetchColumn();
        if ($id) return (int)$id;

        // único carrinho aberto por usuário (respeita uq_user_um_aberto)
        $pdo->prepare("
            INSERT INTO carrinhos (user_id, status)
            VALUES (?, 'aberto')
        ")->execute([$userId]);

        return (int)$pdo->lastInsertId();
    }

    /* =====================
       CONVIDADO (SESSION_ID OBRIGATÓRIO)
    ===================== */
    $sid = session_id();
    if (!$sid) {
        throw new RuntimeException('Session ID ausente para carrinho convidado.');
    }

    $st = $pdo->prepare("
        SELECT id
          FROM carrinhos
         WHERE session_id = ?
           AND status = 'aberto'
         LIMIT 1
    ");
    $st->execute([$sid]);
    $id = $st->fetchColumn();
    if ($id) return (int)$id;

    // OBRIGATÓRIO passar session_id (trigger exige)
    $pdo->prepare("
        INSERT INTO carrinhos (session_id, status)
        VALUES (?, 'aberto')
    ")->execute([$sid]);

    return (int)$pdo->lastInsertId();
}

/* =========================================================
 * CARRINHO DB
 * ======================================================= */
function adicionarAoCarrinhoDB(PDO $pdo, int $modificacaoId, int $quantidade, ?int $userId = null): void
{
    $quantidade = max(1, $quantidade);

    $cid = carrinhoAtivoId($pdo, $userId);
    $var = obterVariacao($pdo, $modificacaoId);
    if (!$var) throw new RuntimeException('Variação inválida.');

    $produtoId = (int)$var['produto_id'];
    $tamanho   = (string)($var['tamanho'] ?? '');

    // ====== NOVO: valida estoque considerando o que JÁ está no carrinho ======
    $disp = estoque_disponivel_variacao($pdo, $produtoId, $modificacaoId, $tamanho);
    $jaNoCarrinho = carrinho_qtd_item_db($pdo, $cid, $modificacaoId, $tamanho);

    if ($disp <= 0) {
        throw new RuntimeException('Produto/variação sem estoque.');
    }
    if (($jaNoCarrinho + $quantidade) > $disp) {
        throw new RuntimeException("Estoque insuficiente. Disponível: {$disp}. No carrinho: {$jaNoCarrinho}. Tentando adicionar: {$quantidade}.");
    }
    // ====== FIM DO NOVO ======

    $base = getPrecoBaseProduto($pdo, $produtoId, $modificacaoId);
    $desc = getDescontoAtivo($pdo);
    $preco = $desc ? aplicarDesconto($base, $desc['percentual']) : $base;

    $sql = "
        INSERT INTO carrinho_itens
            (carrinho_id, produto_id, modificacao_id, tamanho, quantidade, preco_unitario)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            quantidade = quantidade + VALUES(quantidade),
            preco_unitario = VALUES(preco_unitario)
    ";
    $pdo->prepare($sql)->execute([
        $cid,
        $produtoId,
        $modificacaoId,
        $tamanho,
        $quantidade,
        $preco
    ]);
}

function removerDoCarrinhoDB(PDO $pdo, int $modificacaoId, ?int $userId = null): void
{
    $cid = carrinhoAtivoId($pdo, $userId);
    $pdo->prepare("
        DELETE FROM carrinho_itens
         WHERE carrinho_id = ?
           AND modificacao_id = ?
    ")->execute([$cid, $modificacaoId]);
}

function atualizarQuantidadeCarrinhoDB(PDO $pdo, int $modificacaoId, int $quantidade, ?int $userId = null): void
{
    $cid = carrinhoAtivoId($pdo, $userId);
    $pdo->prepare("
        UPDATE carrinho_itens
           SET quantidade = ?
         WHERE carrinho_id = ?
           AND modificacao_id = ?
    ")->execute([max(1, $quantidade), $cid, $modificacaoId]);
}

function limparCarrinhoDB(PDO $pdo, ?int $userId = null): void
{
    $cid = carrinhoAtivoId($pdo, $userId);
    $pdo->prepare("DELETE FROM carrinho_itens WHERE carrinho_id = ?")->execute([$cid]);
}

/* =========================================================
 * REIDRATAR SESSÃO A PARTIR DO DB
 * ======================================================= */
function reidratarSessaoDoBanco(PDO $pdo): void
{
    iniciarSessao();

    if (!empty($_SESSION['carrinho'])) return;

    $userId = $_SESSION['user_id'] ?? null;
    $cid = carrinhoAtivoId($pdo, $userId ? (int)$userId : null);

    $_SESSION['carrinho'] = [];

    $st = $pdo->prepare("
        SELECT produto_id, modificacao_id, quantidade
          FROM carrinho_itens
         WHERE carrinho_id = ?
    ");
    $st->execute([$cid]);

    while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
        $mid = (int)$r['modificacao_id'];
        $_SESSION['carrinho'][(string)$mid] = [
            'produto_id'     => (int)$r['produto_id'],
            'modificacao_id' => $mid,
            'quantidade'     => (int)$r['quantidade'],
        ];
    }
}



// =====================
// Formatação de moeda BR
// =====================
if (!function_exists('formatarPreco')) {
  function formatarPreco($valor): string
  {
    $v = (float)($valor ?? 0);
    return 'R$ ' . number_format($v, 2, ',', '.');
  }
}

if (!function_exists('moneyBR')) {
  function moneyBR($valor): string
  {
    return formatarPreco($valor);
  }
}
/* =====================
 * LOG SIMPLES (debug)
 * ===================== */
if (!function_exists('app_log')) {
  function app_log(string $msg): void
  {
    // Liga/desliga por constante ou por querystring ?debug=1 (opcional)
    $enabled =
      (defined('APP_DEBUG') && APP_DEBUG === true) ||
      (isset($_GET['debug']) && $_GET['debug'] === '1');

    if (!$enabled) return;

    $file = __DIR__ . '/../logs/app.log'; // /public_html/logs/app.log
    @error_log('[' . date('c') . '] ' . $msg . PHP_EOL, 3, $file);
  }
}



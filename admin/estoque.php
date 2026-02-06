<?php
require_once 'includes/header.php';
require_once '../config/database.php';
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

// --- Filtro opcional por tipo ---
$tipo_filtro = isset($_GET['tipo']) ? trim($_GET['tipo']) : '';

// --- Busca opcional por texto ---
$q = isset($_GET['q']) ? trim($_GET['q']) : '';

// Expressão de relevância (só pesa se tiver busca)
$relevExpr = '0';
if ($q !== '') {
  $relevExpr = "
    (CASE WHEN p.nome    = :q THEN 100 ELSE 0 END) +
    (CASE WHEN p.codigo  = :q THEN  95 ELSE 0 END) +
    (CASE WHEN p.nome   LIKE :q_prefix THEN 60 ELSE 0 END) +
    (CASE WHEN p.codigo LIKE :q_prefix THEN 55 ELSE 0 END) +
    (CASE WHEN p.nome   LIKE :q_any    THEN 40 ELSE 0 END) +
    (CASE WHEN p.codigo LIKE :q_any    THEN 35 ELSE 0 END) +
    (CASE WHEN COALESCE(pm.cor,'')      LIKE :q_any THEN 15 ELSE 0 END) +
    (CASE WHEN COALESCE(pm.tamanho,'')  LIKE :q_any THEN 15 ELSE 0 END) +
    (CASE WHEN COALESCE(pm.material,'') LIKE :q_any THEN 10 ELSE 0 END)
  ";
}

// Tipos para os chips de filtro
$tipos = $pdo->query("SELECT DISTINCT tipo FROM produtos ORDER BY tipo")->fetchAll(PDO::FETCH_COLUMN);

// Query principal
$sql = "
 SELECT
  p.id      AS produto_id,
  p.codigo  AS sku,
  p.nome    AS produto_nome,
  p.tipo,

  -- no seu banco preço/custo só existem em produtos
  p.preco       AS preco_venda_exib,
  p.preco_custo AS preco_custo_exib,

  -- no seu banco estoque é por modificação
  COALESCE(pm.quantidade_estoque, 0) AS estoque_exib,

  NULLIF(TRIM(COALESCE(pm.tamanho,  '')), '')  AS tamanho_exib,
  NULLIF(TRIM(COALESCE(pm.cor,      '')), '')  AS cor_exib,
  NULLIF(TRIM(COALESCE(pm.material, '')), '')  AS material_exib,
  COALESCE(pm.observacoes, '')                  AS observacoes_exib,

  pm.id                 AS mod_id,
  pm.quantidade_estoque AS estoque_var,
  pm.tamanho            AS tamanho_var,
  pm.cor                AS cor_var,
  pm.material           AS material_var,
  pm.observacoes        AS obs_var,

  p.preco               AS preco_venda_padrao,
  p.preco_custo         AS preco_custo_padrao,
  p.observacoes_padrao  AS obs_padrao,

  (
    SELECT pi.imagem_url
      FROM produto_imagens pi
     WHERE pi.produto_id = p.id
     ORDER BY pi.principal DESC, pi.ordem ASC, pi.id ASC
     LIMIT 1
  ) AS imagem_principal,

  ($relevExpr) AS relev
FROM produtos p
LEFT JOIN produto_modificacoes pm
  ON pm.produto_id = p.id
 AND pm.ativo = 1
";


$params = [];

// filtro por tipo (se houver)
if ($tipo_filtro !== '') {
  $sql .= " WHERE p.tipo = :tipo ";
  $params[':tipo'] = $tipo_filtro;
}

// ordenação: por relevância quando houver busca
if ($q !== '') {
  $sql .= " ORDER BY relev DESC, p.nome ASC, p.id ASC, pm.id ASC";
  $params[':q']        = $q;
  $params[':q_prefix'] = $q . '%';
  $params[':q_any']    = '%' . str_replace(' ', '%', $q) . '%';
} else {
  $sql .= " ORDER BY p.nome ASC, p.id ASC, pm.id ASC";
}

$stm = $pdo->prepare($sql);
$stm->execute($params);
$rows = $stm->fetchAll(PDO::FETCH_ASSOC);

// Agrupar por produto
$byProduct = [];
foreach ($rows as $r) {
  $pid = (int)$r['produto_id'];
  if (!isset($byProduct[$pid])) $byProduct[$pid] = ['head'=>$r, 'mods'=>[]];
  $byProduct[$pid]['mods'][] = $r;
}
// Garante que o produto padrão apareça junto das variações
foreach ($byProduct as &$group) {
  $mods = $group['mods'];
  $head = $group['head'];

  // Verifica se já existe uma linha padrão
  $temPadrao = false;
  foreach ($mods as $m) {
    if (empty($m['mod_id'])) { $temPadrao = true; break; }
  }

  // Se só houver variações (nenhuma com mod_id vazio), adiciona o padrão
 if (!$temPadrao) {
  array_unshift($group['mods'], [
    'mod_id' => null,

    // “padrão” no seu schema não tem estoque próprio
    'estoque_exib'      => 0,

    // preço/custo do produto
    'preco_venda_exib'  => (float)($head['preco_venda_padrao'] ?? $head['preco_venda_exib'] ?? 0),
    'preco_custo_exib'  => (float)($head['preco_custo_padrao'] ?? $head['preco_custo_exib'] ?? 0),

    // campos exibidos vazios
    'tamanho_exib'      => '',
    'cor_exib'          => '',
    'material_exib'     => '',
    'observacoes_exib'  => '',

    // campos “var” vazios
    'estoque_var'       => 0,
    'tamanho_var'       => '',
    'cor_var'           => '',
    'material_var'      => '',
    'obs_var'           => '',
  ]);
}


}
unset($group);


// helper…
function badgeTipo(string $tipo): string {
  $t = mb_strtolower(trim($tipo));
  $map = [
    'zirconia' => 'badge-zirconia',
    'zircônia' => 'badge-zirconia',
    'moissanite' => 'badge-moissanite',
    'moissanita' => 'badge-moissanite',
  ];
  return $map[$t] ?? 'badge-default';
}
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h1 class="mb-1">Estoque <?= $tipo_filtro ? '— ' . htmlspecialchars($tipo_filtro) : '' ?></h1>
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
        <li class="breadcrumb-item active" aria-current="page">Estoque</li>
        <?php if ($tipo_filtro): ?>
          <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($tipo_filtro) ?></li>
        <?php endif; ?>
      </ol>
    </nav>
  </div>
  <div>
 <a href="produto-form.php?next=estoque.php" class="btn btn-purple"><i class="fas fa-plus me-2"></i>Novo Produto</a>
  </div>
</div>

<!-- Filtros -->
<div class="card border-0 shadow-sm mb-4">
  <div class="card-body d-flex flex-wrap gap-2 align-items-center">
    <strong class="me-2">Filtrar por tipo:</strong>
    <a class="btn btn-sm <?= $tipo_filtro==='' ? 'btn-purple' : 'btn-outline-secondary' ?>" href="estoque.php">Todos</a>
    <?php foreach ($tipos as $t): ?>
      <a class="btn btn-sm <?= $tipo_filtro===$t ? 'btn-purple' : 'btn-outline-secondary' ?>" href="estoque.php?tipo=<?= urlencode($t) ?>">
        <?= htmlspecialchars($t) ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>
<!-- Busca -->
<form id="buscaForm" method="get" action="estoque.php" class="mb-3">
  <?php if ($tipo_filtro !== ''): ?>
    <input type="hidden" name="tipo" value="<?= htmlspecialchars($tipo_filtro) ?>">
  <?php endif; ?>
  <div class="searchbar">
    <i class="fas fa-search"></i>
    <input
      type="text"
      name="q"
      value="<?= htmlspecialchars($q) ?>"
      placeholder="Buscar por nome, SKU, cor, tamanho, material…"
      autocomplete="off"
      aria-label="Buscar no estoque"
    />
    <?php if ($q !== ''): ?>
      <button type="button" class="clear-btn" aria-label="Limpar busca">&times;</button>
    <?php endif; ?>
  </div>
</form>


<!-- Tabela -->
 <div id="estoque-results">
 <!-- MOBILE: 1 card por PRODUTO -->
<div class="d-md-none" id="estoque-cards">
  <?php if (empty($byProduct)): ?>
    <div class="text-center text-muted py-5">Nenhum item encontrado.</div>
  <?php else: ?>
    <?php foreach ($byProduct as $pid => $group):
      $head = $group['head'];
      $mods = $group['mods'];
      $totalEstoque = 0; foreach ($mods as $m) $totalEstoque += (int)($m['estoque_exib'] ?? 0);
      $badgeClass = badgeTipo($head['tipo']);
      $nome = htmlspecialchars($head['produto_nome']);
      $sku  = htmlspecialchars($head['sku']);
      $tipo = htmlspecialchars($head['tipo']);
      $qtdVariacoes = max(0, count(array_filter($mods, fn($mm)=>!empty($mm['mod_id']))));
      $linhaPadrao = null;
      foreach ($mods as $m) { if (empty($m['mod_id'])) { $linhaPadrao = $m; break; } }
    ?>
      <div class="estoque-card ecp" data-pid="<?= (int)$pid ?>">

        <!-- Cabeçalho do produto -->
        <div class="ecp-head">
          <div class="ecp-title">
            <strong class="ecp-name"><?= $nome ?></strong>
            <span class="badge-pill <?= $badgeClass ?>"><?= $tipo ?></span>
          </div>
          <div class="ecp-meta">
            <span class="sku">SKU: <?= $sku ?></span>
            <span class="dot">•</span>
            <span>Total estoque:
              <span class="badge <?= $totalEstoque>5 ? 'bg-success' : ($totalEstoque>0 ? 'bg-warning text-dark' : 'bg-danger') ?>">
                <?= number_format($totalEstoque, 0, ',', '.') ?>
              </span>
            </span>
            <?php if ($qtdVariacoes): ?>
              <span class="dot">•</span>
              <span class="text-muted"><?= $qtdVariacoes ?> variação<?= $qtdVariacoes>1?'es':'' ?></span>
            <?php endif; ?>
          </div>
        </div>

        <!-- Botões principais -->
        <div class="ecp-actions mb-2">
          <a href="produto-form.php?id=<?= (int)$pid ?>&next=estoque.php" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-edit me-1"></i> Editar
          </a>
          <form action="estoque-excluir.php" method="post" class="d-inline"
                onsubmit="return confirm('Excluir o produto <?= $nome ?> e todas as variações?');">
            <input type="hidden" name="produto_id" value="<?= (int)$pid ?>">
            <input type="hidden" name="next" value="estoque.php">
            <button type="submit" class="btn btn-sm btn-outline-danger">
              <i class="fas fa-trash me-1"></i> Excluir
            </button>
          </form>
        </div>

        <!-- Resumo rápido -->
        <div class="ecp-quick">
          <?php if ($linhaPadrao): ?>
            <span class="pill pill-std">Padrão</span>
            <?php if (!empty($linhaPadrao['tamanho_exib'])): ?>
              <span class="pill">Tamanho: <?= htmlspecialchars($linhaPadrao['tamanho_exib']) ?></span>
            <?php endif; ?>
            <?php if (!empty($linhaPadrao['cor_padrao'])): ?>
              <span class="pill">Cor: <?= htmlspecialchars($linhaPadrao['cor_padrao']) ?></span>
            <?php endif; ?>
            <?php if (!empty($linhaPadrao['material_padrao'])): ?>
              <span class="pill pill-soft">Material: <?= htmlspecialchars($linhaPadrao['material_padrao']) ?></span>
            <?php endif; ?>
            <span class="pill pill-soft">Estoque: <?= number_format((int)($linhaPadrao['estoque_padrao'] ?? 0), 0, ',', '.') ?></span>
          <?php else: ?>
            <span class="pill pill-soft">Sem linha Padrão</span>
          <?php endif; ?>
        </div>

        <!-- Botão toggle -->
        <button class="ecp-toggle" type="button" aria-expanded="false">
          <span class="when-closed"><i class="fas fa-chevron-down me-1"></i> Ver detalhes</span>
          <span class="when-open"><i class="fas fa-chevron-up me-1"></i> Ocultar detalhes</span>
        </button>

        <!-- Detalhes -->
        <div class="ecp-details" hidden>
          <div class="ecp-list">
            <?php foreach ($mods as $m):
              $isPadrao = empty($m['mod_id']);
              $tam     = $isPadrao ? ($m['tamanho_exib']  ?? '') : ($m['tamanho_var']  ?? '');
              $cor     = $isPadrao ? ($m['cor_exib']      ?? '') : ($m['cor_var']      ?? '');
              $mat     = $isPadrao ? ($m['material_exib'] ?? '') : ($m['material_var'] ?? '');
              $estoque = $isPadrao ? (int)($m['estoque_exib'] ?? 0) : (int)($m['estoque_var'] ?? 0);
              $pvenda = (float)($head['preco_venda_padrao'] ?? $head['preco_venda_exib'] ?? 0);
              $pcusto = (float)($head['preco_custo_padrao'] ?? $head['preco_custo_exib'] ?? 0);
              $obs     = $isPadrao ? ($m['obs_padrao'] ?? '') : ($m['obs_var'] ?? '');
            ?>
            <div class="ecp-row <?= $isPadrao?'is-padrao':'' ?>">
              <div class="ecp-row-head">
                <?php if ($isPadrao): ?>
                  <span class="badge-padrao">Padrão</span>
                <?php else: ?>
                  <span class="badge-pill badge-default">Variação #<?= (int)$m['mod_id'] ?></span>
                <?php endif; ?>
                <span class="ecp-money text-success">R$ <?= number_format($pvenda, 2, ',', '.') ?></span>
              </div>

              <div class="ecp-grid">
                <div><span class="ec-label">Tamanho</span><span class="ec-value"><?= $tam ?: '—' ?></span></div>
                <div><span class="ec-label">Cor</span><span class="ec-value"><?= $cor ?: '—' ?></span></div>
                <div><span class="ec-label">Material</span><span class="ec-value"><?= $mat ?: '—' ?></span></div>
                <div><span class="ec-label">Estoque</span><span class="ec-value fw-semibold"><?= number_format($estoque, 0, ',', '.') ?></span></div>
                <div><span class="ec-label">Preço Custo</span><span class="ec-value">R$ <?= number_format($pcusto, 2, ',', '.') ?></span></div>
                <div><span class="ec-label">Preço Venda</span><span class="ec-value">R$ <?= number_format($pvenda, 2, ',', '.') ?></span></div>
              </div>

              <?php if ($obs): ?>
                <div class="ecp-notes"><span class="ec-label">Obs.</span><p><?= nl2br(htmlspecialchars($obs)) ?></p></div>
              <?php endif; ?>

              <!-- Botões Editar / Excluir de cada linha -->
              <div class="ecp-actions mt-2">
                <?php if ($isPadrao): ?>
                  <a href="produto-form.php?id=<?= (int)$pid ?>&next=estoque.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-edit me-1"></i> Editar Padrão
                  </a>
                  <form action="estoque-excluir.php" method="post" class="d-inline"
                        onsubmit="return confirm('Excluir produto <?= $nome ?> e todas as variações?');">
                    <input type="hidden" name="produto_id" value="<?= (int)$pid ?>">
                    <input type="hidden" name="next" value="estoque.php">
                    <button type="submit" class="btn btn-sm btn-outline-danger">
                      <i class="fas fa-trash me-1"></i> Excluir
                    </button>
                  </form>
                <?php else: ?>
                  <a href="produto-form.php?id=<?= (int)$pid ?>&next=estoque.php" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-edit me-1"></i> Editar Variação
                  </a>
                  <form action="variacao-excluir.php" method="post" class="d-inline"
                        onsubmit="return confirm('Excluir a variação <?= htmlspecialchars($tam ?: '—', ENT_QUOTES) ?> / <?= htmlspecialchars($cor ?: '—', ENT_QUOTES) ?> do produto <?= $nome ?>?');">
                    <input type="hidden" name="mod_id" value="<?= (int)$m['mod_id'] ?>">
                    <input type="hidden" name="produto_id" value="<?= (int)$pid ?>">
                    <input type="hidden" name="next" value="estoque.php">
                    <button type="submit" class="btn btn-sm btn-outline-danger">
                      <i class="fas fa-eraser me-1"></i> Excluir
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>




<div class="card border-0 shadow-sm">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-modern align-middle">
        <thead>
          <tr>
            <th class="col-nome">Produto</th>
            <th class="text-center">Tamanho</th>
            <th class="text-center">Cor</th>
            <th class="text-end">Estoque</th>
            <th class="text-end">Preço de Custo</th>
            <th class="text-end">Preço de Venda</th>
            <th class="text-center">Ações</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($byProduct)): ?>
          <tr><td colspan="7" class="text-center text-muted py-5">Nenhum item encontrado.</td></tr>
        <?php else: ?>
         <?php foreach ($byProduct as $pid => $group):
  $head = $group['head'];
  $mods = $group['mods'];
  $totalEstoque = 0;
  foreach ($mods as $m) $totalEstoque += (int)($m['estoque_exib'] ?? 0);


  $nomeJS = htmlspecialchars($head['produto_nome'] ?? '', ENT_QUOTES, 'UTF-8');
  $badgeClass = badgeTipo($head['tipo']);

  // há ao menos uma variação ativa?
  $temVariacoesAtivas = false;
  foreach ($mods as $mm) { if (!empty($mm['mod_id'])) { $temVariacoesAtivas = true; break; } }
?>

  <!-- Cabeçalho do grupo (1 linha, ocupa a largura toda) -->
  <tr class="group-header" data-group="<?= (int)$pid ?>">
    <td colspan="7">
      <div class="gh-left">
     <div class="gh-title">
  <!-- era um <button class="gh-toggle">…</button> -->
  <span class="gh-chevron" aria-hidden="true"><i class="fas fa-chevron-down"></i></span>
  <strong><?= htmlspecialchars($head['produto_nome']) ?></strong>
</div>

        <div class="gh-meta">
          <span class="sku">SKU: <?= htmlspecialchars($head['sku']) ?></span>
          <span class="dot">•</span>
          <span class="tipo badge-pill <?= $badgeClass ?>"><?= htmlspecialchars($head['tipo']) ?></span>
          <span class="dot">•</span>
          <span class="total">Total em estoque:
            <span class="badge <?= $totalEstoque>5 ? 'bg-success' : ($totalEstoque>0 ? 'bg-warning text-dark' : 'bg-danger') ?>">
              <?= number_format($totalEstoque, 0, ',', '.') ?>
            </span>
          </span>
        </div>
      </div>

     <div class="gh-actions">
    <a href="produto-form.php?id=<?= (int)$pid ?>&next=estoque.php<?= $tipo_filtro ? ('?tipo=' . urlencode($tipo_filtro)) : '' ?>" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-edit me-1"></i> Editar
    </a>
    
    <!-- Botão de Excluir Produto Completo (sempre visível) -->
    <form action="estoque-excluir.php" method="post" class="d-inline"
          onsubmit="return confirm('ATENÇÃO: Excluir o produto \'<?= $nomeJS ?>\' e TODAS as suas variações? Esta ação não pode ser desfeita.');">
        <input type="hidden" name="produto_id" value="<?= (int)$pid ?>">
        <input type="hidden" name="next" value="estoque.php<?= $tipo_filtro ? ('?tipo=' . urlencode($tipo_filtro)) : '' ?>">
        <button type="submit" class="btn btn-sm btn-outline-danger" title="Excluir produto completo">
            <i class="fas fa-trash me-1"></i> Excluir
        </button>
    </form>
</div>
    </td>
  </tr>

  <!-- Linhas de variações -->
  <tbody id="grp-<?= (int)$pid ?>" class="group-body">

  <?php foreach ($mods as $m): ?>
  <?php $isPadrao = empty($m['mod_id']); ?>
  <tr class="<?= $isPadrao ? 'is-padrao' : '' ?>">
    <td class="col-nome">
      <span class="var-bullet" aria-hidden="true">↳</span>
      <?php if ($isPadrao): ?>
        <span class="badge badge-padrao">Padrão</span>
      <?php else: ?>
        <span class="text-muted">Variação</span>
      <?php endif; ?>
    </td>

    <!-- Tamanho -->
    <td class="text-center">
      <?php if (!empty($m['tamanho_exib'])): ?>
        <span class="pill <?= $isPadrao ? 'pill-std' : 'pill-soft' ?>">
          <?= htmlspecialchars($m['tamanho_exib']) ?>
        </span>
      <?php else: ?><span class="text-muted">—</span><?php endif; ?>
    </td>

    <!-- Cor -->
    <td class="text-center">
      <?php if (!empty($m['cor_exib'])): ?>
        <span class="pill <?= $isPadrao ? 'pill-std' : '' ?>">
          <?= htmlspecialchars($m['cor_exib']) ?>
        </span>
      <?php else: ?><span class="text-muted">—</span><?php endif; ?>
    </td>

    <!-- Estoque -->
    <td class="text-end fw-semibold">
      <?= number_format((int)($m['estoque_exib'] ?? 0), 0, ',', '.') ?>
    </td>

    <!-- Preço de custo -->
    <td class="text-end">
      R$ <?= number_format((float)($m['preco_custo_exib'] ?? 0), 2, ',', '.') ?>
    </td>

    <!-- Preço de venda -->
    <td class="text-end text-success fw-semibold">
      R$ <?= number_format((float)($m['preco_venda_exib'] ?? 0), 2, ',', '.') ?>
    </td>

    <!-- Ações -->
    <td class="text-center">
      <div class="btn-group btn-group-sm">
        <?php if (!empty($m['mod_id'])): ?>
          <!-- Editar variação -->
          <a href="produto-form.php?id=<?= (int)$pid ?>&next=estoque.php<?= $tipo_filtro ? ('?tipo=' . urlencode($tipo_filtro)) : '' ?>"
             class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-edit me-1"></i> Editar
          </a>

          <!-- Excluir variação -->
          <?php
            $tamTxt = $m['tamanho_var'] ?? $m['tamanho_padrao'] ?? '—';
            $corTxt = $m['cor_var'] ?? $m['cor_padrao'] ?? '—';
          ?>
          <form action="variacao-excluir.php" method="post" class="d-inline"
                onsubmit="return confirm('Excluir a variação <?= htmlspecialchars($tamTxt, ENT_QUOTES) ?> / <?= htmlspecialchars($corTxt, ENT_QUOTES) ?> do produto <?= $nomeJS ?>?');">
            <input type="hidden" name="mod_id" value="<?= (int)$m['mod_id'] ?>">
            <input type="hidden" name="produto_id" value="<?= (int)$pid ?>">
            <input type="hidden" name="next" value="estoque.php<?= $tipo_filtro ? ('?tipo=' . urlencode($tipo_filtro)) : '' ?>">
            <button type="submit" class="btn btn-outline-danger">
              <i class="fas fa-eraser me-1"></i> Excluir
            </button>
          </form>
        <?php else: ?>
          <!-- Linha padrão -->
          <a href="produto-form.php?id=<?= (int)$pid ?>&next=estoque.php<?= $tipo_filtro ? ('?tipo=' . urlencode($tipo_filtro)) : '' ?>"
             class="btn btn-outline-secondary" title="Editar produto">
            <i class="fas fa-edit me-1"></i> Editar produto
          </a>
        <?php endif; ?>
      </div>
    </td>
  </tr>
<?php endforeach; ?>


  </tbody>

  <!-- separador entre grupos -->
  <tr class="group-sep"><td colspan="7"></td></tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</div>

<style>
  /* Etiqueta "Padrão" e destaque da linha */
.badge-padrao{
  display:inline-block; padding:.22rem .55rem; border-radius:999px;
  background:#e9f6ff; color:#075985; font-weight:700; font-size:.78rem;
  border:1px solid #bee3f8;
}
.group-body tr.is-padrao td{
  background: #fbfdff;
}

/* Chip do padrão com mais contraste */
.pill-std{
  background:#eef2ff;
  color:#3730a3;
  border:1px solid #e0e7ff;
}

/* (já existiam) pills “soft” continuam para variações */

  /* Cabeçalho do grupo */
.group-header td {
  background: #f8fafc;
  border: 0;
  padding: .9rem 1rem;
}
.group-header .gh-left { display:flex; flex-direction:column; gap:.25rem; }
.group-header .gh-title { display:flex; align-items:center; gap:.5rem; font-size:1rem; }
.group-header .gh-meta { font-size:.85rem; color:#64748b; }
.group-header .dot { margin:0 .4rem; color:#cbd5e1; }
.group-header .gh-actions { float:right; display:flex; gap:.5rem; }
.group-header .gh-toggle {
  border:0; background:transparent; width:28px; height:28px; border-radius:6px;
}
.group-header .gh-toggle:hover { background:#eef2f7; }
.group-header .gh-toggle i { transition: transform .18s ease; }

/* Corpo (linhas de variações) */
.group-body tr td { border-top: 1px dashed #e5e9f1; }
.var-bullet { opacity:.6; margin-right:.4rem; }

/* Separador entre grupos (linha vazia maior, como no print) */
.table-modern .group-sep td {
  padding:0; border:0; height:16px; background:transparent;
}

/* Opcional: header “sticky” por grupo quando rola a página */
.table-modern .group-header td { position: sticky; top: 0; z-index: 1; }

/* Mantém seus estilos existentes… */

/* Tabela moderna inspirada no seu screenshot */
.table-modern thead th{
  background:#f8fafc;
  font-weight:600;
  border-bottom:2px solid #e9edf5;
  color:#475569;
}
.table-modern tbody tr:not(.group-sep) td{
  border-color:#eef2f6;
}
.table-modern .group-head td{
  background:#fbfcff;
}
.table-modern .group-sep td{
  padding:0; border:0; height:10px; background:transparent;
}

/* Coluna de produto com subtítulos */
.product-cell{ vertical-align: top; min-width:260px; }
.product-title{ font-size:0.98rem; line-height:1.2; }
.product-meta{ font-size:.83rem; color:#64748b; margin-top:2px; }
.product-meta .dot{ margin:0 .4rem; color:#cbd5e1; }
.product-total{ font-size:.83rem; color:#64748b; margin-top:.35rem; }

/* Pills e badges */
.pill{
  display:inline-block; padding:.25rem .5rem; border-radius:999px;
  background:#eef2ff; color:#3730a3; font-weight:500; font-size:.85rem;
}
.pill-soft{
  background:#f1f5f9; color:#0f172a;
}
.badge-pill{
  display:inline-block; padding:.2rem .55rem; border-radius:999px; font-size:.75rem; font-weight:600;
}
.badge-default{ background:#e2e8f0; color:#334155; }
.badge-zirconia{ background:#fff1bf; color:#7a5b00; border:1px solid #fde68a; }
.badge-moissanite{ background:#d1fae5; color:#065f46; border:1px solid #a7f3d0; }

/* Botões */
.btn-purple{background:#7952b3;border-color:#7952b3;color:#fff}
.btn-purple:hover{background:#614092;border-color:#614092;color:#fff}

/* Colunas */
.col-nome{min-width:280px}
/* seta anima/rotaciona conforme o estado */
.gh-toggle i { transition: transform .18s ease; }
.gh-toggle[aria-expanded="false"] i { transform: rotate(-90deg); }

/* quando colapsado (hidden), o navegador já esconde; só garantimos bordas */
.group-body[hidden] tr td { border-top: 0; }
.searchbar{
  position:relative; display:flex; align-items:center; gap:.5rem;
  background:#fff; border:1px solid #e5e7eb; border-radius:999px;
  padding:.55rem .9rem .55rem 2.25rem; box-shadow: 0 1px 2px rgba(0,0,0,.04);
  max-width:520px;
}
.searchbar:focus-within{ border-color:#7952b3; box-shadow:0 0 0 3px rgba(121,82,179,.15); }
.searchbar i{
  position:absolute; left:.85rem; top:50%; transform:translateY(-50%); opacity:.55;
}
.searchbar input{
  border:0; outline:0; width:100%; font-size:.95rem; background:transparent;
}
.searchbar .clear-btn{
  border:0; background:transparent; font-size:1.25rem; line-height:1; padding:.1rem .3rem;
  color:#94a3b8; border-radius:6px;
}
.searchbar .clear-btn:hover{ background:#f1f5f9; color:#475569; }
/* Estilos para os botões de ação no header do grupo */
.gh-actions {
    float: right;
    display: flex;
    gap: .5rem;
    align-items: center;
}

/* Garantir que os formulários dentro do gh-actions não quebrem o layout */
.gh-actions form {
    margin: 0;
    display: inline-block;
}

/* Botões com tamanho consistente */
.gh-actions .btn {
    white-space: nowrap;
}

/* Destaque visual para o botão de excluir */
.gh-actions .btn-outline-danger:hover {
    background-color: #dc3545;
    border-color: #dc3545;
    color: white;
}
/* Só mobile: esconde a tabela, mostra cards */
@media (max-width: 767.98px){
  .table-responsive { display: none; }
  #estoque-cards { display:block; }
}

.estoque-card{
  background:#fff;
  border:1px solid #e5e7eb;
  border-radius:12px;
  padding: .9rem 1rem;
  margin-bottom: .75rem;
  box-shadow: 0 1px 3px rgba(0,0,0,.04);
}
.estoque-card .ec-head{
  margin-bottom:.5rem;
}
.estoque-card .ec-title{
  font-size:1rem; line-height:1.2; color:#111827;
}
.estoque-card .ec-meta{
  font-size:.82rem; color:#64748b; display:flex; flex-wrap:wrap; gap:.35rem;
  align-items:center; margin-top:.2rem;
}
.estoque-card .ec-meta .dot{ color:#cbd5e1; margin:0 .1rem; }
.estoque-card .ec-body{
  display:grid; grid-template-columns: 1fr 1fr; gap:.5rem .75rem; margin:.5rem 0 .75rem;
}
.estoque-card .ec-row{
  display:flex; flex-direction:column; gap:.15rem;
  background:#fafafa; border:1px dashed #e5e7eb; border-radius:8px; padding:.5rem .6rem;
}
.estoque-card .ec-label{ font-size:.75rem; color:#6b7280; }
.estoque-card .ec-value{ font-size:.95rem; color:#111827; }

.estoque-card .ec-actions{ display:flex; gap:.5rem; flex-wrap:wrap; }

/* Total do grupo (opcional) */
.ec-total small{ font-size:.8rem; }

/* Reuso dos seus tokens existentes */
.badge-padrao{
  display:inline-block; padding:.22rem .55rem; border-radius:999px;
  background:#e9f6ff; color:#075985; font-weight:700; font-size:.78rem;
  border:1px solid #bee3f8;
}
.badge-pill{ display:inline-block; padding:.2rem .55rem; border-radius:999px; font-size:.75rem; font-weight:600; }
.badge-default{ background:#e2e8f0; color:#334155; }
.badge-zirconia{ background:#fff1bf; color:#7a5b00; border:1px solid #fde68a; }
.badge-moissanite{ background:#d1fae5; color:#065f46; border:1px solid #a7f3d0; }

/* Mobile: mostra cards, esconde tabela */
@media (max-width: 767.98px){
  .table-responsive { display:none; }
  #estoque-cards { display:block; }
}

.estoque-card{
  background:#fff; border:1px solid #e6e8ee; border-radius:14px;
  padding: .95rem 1rem; margin-bottom:.9rem;
  box-shadow: 0 1px 2px rgba(16,24,40,.04);
}
.ec-head{ margin-bottom:.5rem; }
.ec-title{ display:flex; align-items:center; gap:.5rem; }
.ec-name{ font-size:1.02rem; color:#111827; }
.ec-meta{ display:flex; flex-wrap:wrap; gap:.35rem; align-items:center; color:#64748b; font-size:.82rem; }
.ec-meta .dot{ color:#cbd5e1; margin:0 .15rem; }

/* Variação (pills) */
.ec-variant{ display:flex; flex-wrap:wrap; gap:.4rem; margin:.35rem 0 .6rem; }

/* KPIs */
.ec-kpis{ display:grid; grid-template-columns: 1fr 1fr; gap:.6rem; margin-bottom:.45rem; }
.ec-kpi{ background:#fafbff; border:1px dashed #e6e8ee; border-radius:10px; padding:.55rem .65rem; }
.ec-kpi-label{ color:#6b7280; font-size:.72rem; }
.ec-kpi-value{ font-size:1rem; }

/* Barra de estoque da variação */
.ec-stockbar{ height:8px; background:#f1f5f9; border-radius:999px; overflow:hidden; }
.ec-stockbar-fill{ height:100%; background:#22c55e; }
.ec-stockbar-fill.is-low{ background:#f59e0b; }
.ec-stockbar-fill.is-zero{ background:#ef4444; }
.ec-stockbar-legend{ margin-top:.25rem; color:#94a3b8; font-size:.72rem; }

/* Detalhes (accordion) */
.ec-toggle{
  width:100%; border:1px solid #e6e8ee; background:#fff; color:#475569;
  border-radius:10px; padding:.5rem .7rem; margin-top:.55rem;
  font-weight:500; display:flex; align-items:center; justify-content:center; gap:.35rem;
}
.ec-toggle .when-open{ display:none; }
.ec-toggle[aria-expanded="true"] .when-open{ display:inline; }
.ec-toggle[aria-expanded="true"] .when-closed{ display:none; }

.ec-details{
  margin-top:.6rem; border:1px solid #eef2f7; background:#fcfdff; border-radius:10px; padding:.65rem .75rem;
}
.ec-grid{
  display:grid; grid-template-columns:1fr 1fr; gap:.55rem .75rem;
}
.ec-label{ display:block; font-size:.75rem; color:#6b7280; }
.ec-value{ display:block; font-size:.95rem; color:#0f172a; }
.ec-notes{ grid-column:1 / -1; background:#fff; border:1px dashed #e6e8ee; border-radius:10px; padding:.55rem .65rem; }

/* Ações */
.ec-actions{
  display:flex; gap:.5rem; flex-wrap:wrap; margin-top:.65rem;
}

/* Reaproveita seus estilos existentes */
.pill{
  display:inline-block; padding:.28rem .6rem; border-radius:999px;
  background:#eef2ff; color:#3730a3; font-weight:500; font-size:.85rem; border:1px solid #e0e7ff;
}
.pill-soft{ background:#f8fafc; color:#0f172a; border-color:#eef2f7; }
.pill-std { background:#eef2ff; color:#3730a3; border-color:#e0e7ff; }

.badge-padrao{
  display:inline-block; padding:.22rem .55rem; border-radius:999px;
  background:#e9f6ff; color:#075985; font-weight:700; font-size:.78rem;
  border:1px solid #bee3f8;
}
/* Mobile: cards por produto; esconde tabela */
@media (max-width: 767.98px){
  .table-responsive { display:none; }
  #estoque-cards { display:block; }
}

.estoque-card.ecp{
  background:#fff; border:1px solid #e6e8ee; border-radius:14px;
  padding:.95rem 1rem; margin-bottom:.9rem; box-shadow:0 1px 2px rgba(16,24,40,.04);
}

/* head */
.ecp-head{ margin-bottom:.6rem; }
.ecp-title{ display:flex; align-items:center; gap:.5rem; }
.ecp-name{ font-size:1.02rem; color:#111827; }
.ecp-meta{ display:flex; flex-wrap:wrap; gap:.35rem; align-items:center; color:#64748b; font-size:.82rem; }
.ecp-meta .dot{ color:#cbd5e1; margin:0 .15rem; }

/* resumo padrão */
.ecp-quick{ display:flex; flex-wrap:wrap; gap:.4rem; margin:.25rem 0 .6rem; }

/* toggle */
.ecp-toggle{
  width:100%; border:1px solid #e6e8ee; background:#fff; color:#475569;
  border-radius:10px; padding:.5rem .7rem; font-weight:500;
  display:flex; align-items:center; justify-content:center; gap:.35rem;
}
.ecp-toggle .when-open{ display:none; }
.ecp-toggle[aria-expanded="true"] .when-open{ display:inline; }
.ecp-toggle[aria-expanded="true"] .when-closed{ display:none; }

/* detalhes */
.ecp-details{ margin-top:.6rem; }
.ecp-actions{ display:flex; gap:.5rem; flex-wrap:wrap; margin-top:.65rem; }

/* lista de linhas (padrão + variações) */
.ecp-list{ display:flex; flex-direction:column; gap:.6rem; margin-top:.6rem; }
.ecp-row{
  border:1px solid #eef2f7; background:#fcfdff; border-radius:12px; padding:.65rem .75rem;
}
.ecp-row.is-padrao{ background:#fbfdff; border-color:#e8eefc; }
.ecp-row-head{
  display:flex; align-items:center; justify-content:space-between; gap:.5rem; margin-bottom:.4rem;
}
.ecp-money{ font-weight:700; }

/* grid da linha */
.ecp-grid{
  display:grid; grid-template-columns:1fr 1fr; gap:.55rem .75rem;
}
.ec-label{ display:block; font-size:.75rem; color:#6b7280; }
.ec-value{ display:block; font-size:.95rem; color:#0f172a; }
.ecp-notes{ margin-top:.45rem; background:#fff; border:1px dashed #e6e8ee; border-radius:10px; padding:.55rem .65rem; }

/* pills reaproveitando seus tokens */
.pill{
  display:inline-block; padding:.28rem .6rem; border-radius:999px;
  background:#eef2ff; color:#3730a3; font-weight:500; font-size:.85rem; border:1px solid #e0e7ff;
}
.pill-soft{ background:#f8fafc; color:#0f172a; border-color:#eef2f7; }
.pill-std{ background:#eef2ff; color:#3730a3; border-color:#e0e7ff; }


</style>
<script>
  // ativa o comportamento de expandir/colapsar
  document.addEventListener('click', function (ev) {
    const btn = ev.target.closest('.gh-toggle');
    if (!btn) return;

    const targetId = btn.getAttribute('aria-controls');
    const groupBody = document.getElementById(targetId);
    if (!groupBody) return;

    const isOpen = btn.getAttribute('aria-expanded') === 'true';
    // alterna estado
    btn.setAttribute('aria-expanded', String(!isOpen));

    // preferimos usar o atributo "hidden" (sem CSS extra)
    if (isOpen) {
      groupBody.setAttribute('hidden', '');
    } else {
      groupBody.removeAttribute('hidden');
    }
  });
</script>
<script>
(function(){
  const form   = document.getElementById('buscaForm');
  if (!form) return;
  const input  = form.querySelector('input[name="q"]');
  const clear  = form.querySelector('.clear-btn');
  const target = document.getElementById('estoque-results');

  // evita submits tradicionais
  form.addEventListener('submit', (e) => { e.preventDefault(); doFetch(); });

  // estado e debounce
  let timer = null;
  let lastSent = '';                 // evita requisições iguais
  let ctrl = null;                   // AbortController para cancelar requisição anterior

  function setLoading(is){
    if (!target) return;
    target.classList.toggle('is-loading', !!is);
  }

  async function doFetch(){
    const q = (input?.value || '').trim();
    // não refaz se nada mudou
    if (q === lastSent && !q) return;

    // monta query string preservando outros filtros
    const params = new URLSearchParams(new FormData(form));
    if (input) params.set('q', q);

    // cancela requisição anterior se ainda em voo
    if (ctrl) ctrl.abort();
    ctrl = new AbortController();

    try{
      setLoading(true);
      const url = 'estoque.php?' + params.toString();

      const res = await fetch(url, {
        headers: { 'X-Requested-With': 'fetch' },
        signal: ctrl.signal
      });
      const html = await res.text();

      // parseia e substitui apenas a área de resultados
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const fresh = doc.querySelector('#estoque-results');
      if (fresh && target){
        target.innerHTML = fresh.innerHTML;
      }

      // atualiza a URL (sem recarregar), útil p/ compartilhar/voltar
      history.replaceState({}, '', url);

      lastSent = q;
    } catch(err){
      if (err.name !== 'AbortError') {
        console.error(err);
      }
    } finally{
      setLoading(false);
      // mantém o foco no input após atualizar a UI
      if (input) input.focus({ preventScroll: true });
    }
  }

  // digitação com debounce (não interrompe sua escrita)
  function onInput(){
    if (timer) clearTimeout(timer);
    timer = setTimeout(doFetch, 350);
  }

  if (input){
    input.addEventListener('input', onInput);
    input.addEventListener('keydown', e => {
      if (e.key === 'Enter') { e.preventDefault(); doFetch(); }
    });
  }

  if (clear){
    clear.addEventListener('click', () => {
      if (!input) return;
      input.value = '';
      lastSent = ''; // força refetch
      doFetch();
    });
  }
})();
</script>
<script>
document.addEventListener('click', function(e){
  const t = e.target.closest('.ecp-toggle');
  if(!t) return;
  const expanded = t.getAttribute('aria-expanded') === 'true';
  const details  = t.nextElementSibling;
  t.setAttribute('aria-expanded', String(!expanded));
  if(details){
    if(expanded){ details.setAttribute('hidden',''); }
    else { details.removeAttribute('hidden'); }
  }
});
</script>



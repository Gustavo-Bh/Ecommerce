<?php require_once 'includes/header.php'; ?>
<?php
// Base do app no disco e na URL (funciona em subpasta ex.: /LoginAmorAmora)
$APP_BASE_DIR = rtrim(realpath(__DIR__ . '/..'), '/\\');                  // ...\LoginAmorAmora
$APP_BASE_URL = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/'); // /LoginAmorAmora ou ''

function url_upload(?string $path): string {
  global $APP_BASE_DIR, $APP_BASE_URL;

  $placeholder = ($APP_BASE_URL ?: '') . '/assets/img/placeholder.png'; // ajuste se quiser
  if (!$path) return $placeholder;

  $p = trim($path);

  // URL absoluta (CDN/data:)
  if (preg_match('~^(?:https?://|data:)~i', $p)) return $p;

  // normaliza para começar com "/"
  $p = '/' . ltrim($p, '/');

  // se ainda não tiver o prefixo da app, adiciona
  if ($APP_BASE_URL && strpos($p, $APP_BASE_URL . '/') !== 0) {
    $p = $APP_BASE_URL . $p;
  }

  // === checagem de arquivo físico ===
  // tira o prefixo da app pra mapear pro disco
  $webNoPrefix = $APP_BASE_URL && strpos($p, $APP_BASE_URL . '/') === 0
                 ? substr($p, strlen($APP_BASE_URL))
                 : $p; // já começa com "/"

  $fs = $APP_BASE_DIR . $webNoPrefix;  // ex.: C:\...\LoginAmorAmora\uploads\...
  if (!is_file($fs)) return $placeholder;

  return $p;
}

?>

<?php
// Verificar se há filtro por tipo
$tipo_filtro = isset($_GET['tipo']) ? $_GET['tipo'] : '';

// Construir a consulta SQL com base no filtro, usando subqueries para evitar duplicação de linhas
// Construir a consulta SQL
$sql = "
  SELECT
    p.*,

    -- imagens
    (SELECT COUNT(*)
       FROM produto_imagens pi
      WHERE pi.produto_id = p.id) AS total_imagens,

    (SELECT pi.imagem_url
       FROM produto_imagens pi
      WHERE pi.produto_id = p.id
   ORDER BY pi.ordem
      LIMIT 1) AS imagem_principal,

    -- mods ativas (inclui padrão quando existir)
    COALESCE(pm.mods_ativas, 0) AS mods_ativas,

    -- variações: só conta como variação se tiver 2+ mods
    CASE
      WHEN COALESCE(pm.mods_ativas, 0) > 1 THEN COALESCE(pm.mods_ativas, 0)
      ELSE 0
    END AS total_modificacoes,

    -- estoque total: soma de todas as mods ativas (padrão OU variações)
    COALESCE(pm.estoque_total, 0) AS estoque_total

  FROM produtos p

  LEFT JOIN (
    SELECT produto_id,
           COUNT(*) AS mods_ativas,
           COALESCE(SUM(quantidade_estoque), 0) AS estoque_total
      FROM produto_modificacoes
     WHERE ativo = 1
     GROUP BY produto_id
  ) pm ON pm.produto_id = p.id
";

if (!empty($tipo_filtro)) {
  $sql .= " WHERE p.tipo = :tipo";
}
$sql .= " ORDER BY p.id DESC";




$stmt = $pdo->prepare($sql);
if (!empty($tipo_filtro)) {
    $stmt->bindParam(':tipo', $tipo_filtro, PDO::PARAM_STR);
}
$stmt->execute();
$produtos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obter tipos de produtos para o filtro
$stmt_tipos = $pdo->query("SELECT DISTINCT tipo FROM produtos ORDER BY tipo");
$tipos = $stmt_tipos->fetchAll(PDO::FETCH_ASSOC);

// Função para obter detalhes de estoque por modificação
function obterDetalhesEstoque($pdo, $produto_id) {
   $sql = "SELECT id, tamanho, cor, material, quantidade_estoque
        FROM produto_modificacoes
        WHERE produto_id = :produto_id
          AND ativo = 1
        ORDER BY
          CASE WHEN cor IS NULL OR cor = '' THEN 1 ELSE 0 END,
          cor,
          CASE WHEN tamanho IS NULL OR tamanho = '' THEN 1 ELSE 0 END,
          tamanho";


    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':produto_id', $produto_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


// Função para formatar tamanhos separados por vírgula
function formatarTamanhos($tamanho) {
    if (empty($tamanho)) return '-';
    $tamanhos = array_map('trim', explode(',', $tamanho));
    $html = '';
    foreach ($tamanhos as $t) {
        if (!empty($t)) {
            $html .= '<span class="badge bg-light text-dark me-1 mb-1">' . htmlspecialchars($t) . '</span>';
        }
    }
    return $html ?: '-';
}
// Aceita: "foto.jpg", "aneis/foto.jpg", "uploads/aneis/foto.jpg", "/uploads/aneis/foto.jpg", ou URL completa.
// Corrige também quando o projeto está em subpasta (ex.: /minhaloja).


?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Detalhes do Produto</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>


<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1><?php echo !empty($tipo_filtro) ? "Produtos: " . $tipo_filtro : "Todos os Produtos"; ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active" aria-current="page">Produtos</li>
                <?php if (!empty($tipo_filtro)): ?>
                    <li class="breadcrumb-item active" aria-current="page"><?php echo $tipo_filtro; ?></li>
                <?php endif; ?>
            </ol>
        </nav>
    </div>
    <div>
       <a href="produto-form.php?next=produtos.php" class="btn btn-purple"><i class="fas fa-plus me-2"></i>Novo Produto</a>
    </div>
</div>

<!-- Filtros e Estatísticas -->
<div class="row mb-4">
    <div class="col-md-8">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body">
                <h5 class="card-title mb-3">Filtrar Produtos</h5>
                <div class="d-flex flex-wrap gap-2">
                    <a href="produtos.php" class="btn <?php echo empty($tipo_filtro) ? 'btn-purple' : 'btn-outline-secondary'; ?>">
                        Todos
                    </a>
                    <?php foreach ($tipos as $tipo): ?>
                        <a href="produtos.php?tipo=<?php echo urlencode($tipo['tipo']); ?>" 
                           class="btn <?php echo $tipo_filtro === $tipo['tipo'] ? 'btn-purple' : 'btn-outline-secondary'; ?>">
                            <?php echo $tipo['tipo']; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body text-center">
                <h5 class="card-title">Total de Produtos</h5>
                <div class="display-4 fw-bold text-purple"><?php echo count($produtos); ?></div>
                <p class="text-muted">
                    <?php echo !empty($tipo_filtro) ? "Produtos do tipo: $tipo_filtro" : "Todos os produtos"; ?>
                </p>
            </div>
        </div>
    </div>
</div>

<?php if (isset($_GET['sucesso'])): ?>
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
        <?php 
            $mensagem = '';
            switch ($_GET['sucesso']) {
                case 'cadastro':
                    $mensagem = 'Produto cadastrado com sucesso!';
                    break;
                case 'edicao':
                    $mensagem = 'Produto atualizado com sucesso!';
                    break;
                case 'exclusao':
                    $mensagem = 'Produto excluído com sucesso!';
                    break;
            }
            echo $mensagem;
        ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
<?php require_once 'includes/descontos.php'; ?>
<?php $pctAtivo = desconto_global_ativo($pdo); ?>

<!-- NOVO WRAPPER: coluna no mobile, linha no >= sm -->
<div class="d-flex flex-column flex-sm-row flex-wrap align-items-start align-items-sm-center justify-content-sm-between gap-2 mb-3">
  <div class="d-flex gap-2">
    <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalNovoDesconto">
      <i class="fas fa-percent me-1"></i> Adicionar Desconto
    </button>
    <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalListaDescontos">
      <i class="fas fa-list me-1"></i> Mostrar descontos
    </button>
  </div>

  <?php if ($pctAtivo > 0): ?>
    <span class="badge bg-success px-3 py-2 mt-2 mt-sm-0">
      <i class="fas fa-bullhorn me-1"></i>
      Desconto global ativo: <strong><?= number_format($pctAtivo, 2, ',', '.') ?>%</strong>
    </span>
  <?php else: ?>
    <span class="badge bg-secondary px-3 py-2 mt-2 mt-sm-0">Sem desconto global ativo</span>
  <?php endif; ?>
</div>


<!-- Modal: Novo/Editar Desconto -->
<div class="modal fade" id="modalNovoDesconto" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form class="modal-content" id="formDesconto">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fas fa-percent me-2"></i><span id="mdTitulo">Adicionar Desconto</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="desconto_id" value="">
        <div class="mb-3">
          <label class="form-label">Nome do desconto</label>
          <input type="text" class="form-control" name="nome" id="nome" required>
        </div>
        <div class="mb-3">
          <label class="form-label">Percentual (%)</label>
          <input type="number" step="0.01" min="0" max="100" class="form-control" name="percentual" id="percentual" required>
        </div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label">Início</label>
            <input type="datetime-local" class="form-control" name="data_inicio" id="data_inicio" required>
          </div>
          <div class="col-6">
            <label class="form-label">Fim</label>
            <input type="datetime-local" class="form-control" name="data_fim" id="data_fim" required>
          </div>
        </div>
        <div class="form-text mt-2">Durante o período, o maior desconto ativo é aplicado a todos os produtos e variações.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-success" id="btnSalvarDesconto">Salvar</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Lista de Descontos -->
<div class="modal fade" id="modalListaDescontos" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fas fa-tags me-2"></i>Descontos (ativos e inativos)</h5>
       
      </div>
     <div class="modal-body">
  <!-- Tabela (desktop/tablet) -->
  <div class="table-responsive d-none d-md-block">
    <table class="table table-hover align-middle" id="tblDescontos">
      <thead class="table-light">
        <tr>
          <th>Nome</th>
          <th class="text-end">%</th>
          <th>Início</th>
          <th>Fim</th>
          <th>Status</th>
          <th class="text-end">Ações</th>
        </tr>
      </thead>
      <tbody><!-- JS preenche --></tbody>
    </table>
  </div>

  <!-- Cards (mobile) -->
  <div id="cardsDescontos" class="d-md-none"><!-- JS preenche --></div>

  <div id="listaVazia" class="text-center text-muted d-none mt-2">
    Nenhum desconto cadastrado.
  </div>
</div>

      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
      </div>
    </div>
  </div>
</div>


<!-- Grade de Produtos -->
<div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-4 mb-4">
    <?php if (!empty($produtos)): ?>
        <?php foreach ($produtos as $produto): ?>
            <div class="col">
                <div class="card h-100 product-card border-0 shadow-sm">
                    <div class="position-relative">
                  <?php
$img = trim((string)($produto['imagem_principal'] ?? ''));
$src = $img ? url_upload($img) : '';
?>
<?php if ($src): ?>
  <img src="<?= htmlspecialchars($src) ?>" class="img-fluid product-img" alt="<?= htmlspecialchars($produto['nome']) ?>">
<?php else: ?>
  <div class="no-image-placeholder">
    <i class="fas fa-image fa-3x text-muted"></i>
  </div>
<?php endif; ?>



                       <div class="product-badges">
    <?php if ($produto['estoque_total'] <= 5 && $produto['estoque_total'] > 0): ?>
        <span class="badge bg-warning stock-badge-low">Estoque Baixo</span>
    <?php elseif ($produto['estoque_total'] == 0): ?>
        <span class="badge bg-dark stock-badge-out">Sem Estoque</span>
    <?php endif; ?>
</div>
                    </div>
                    <div class="card-body">
                       
                        <p class="card-text text-muted small mb-2">
                            <i class="fas fa-tag me-1"></i> <?php echo $produto['tipo']; ?>
                            <span class="ms-2 text-secondary">Cód: <?= htmlspecialchars($produto['codigo']) ?></span>
<span class="ms-2 text-secondary">Item: <?= htmlspecialchars($produto['item_no#'] ?? '-') ?></span>

                        </p>
                      <div class="d-flex justify-content-between align-items-center mb-2">
    <h5 class="mb-0 product-title" title="<?= htmlspecialchars($produto['nome']) ?>">
        <?= htmlspecialchars($produto['nome']) ?>
    </h5>
   <div class="stock-info">
    <span class="badge <?=
        $produto['estoque_total'] > 5 ? 'bg-success stock-badge-normal'
        : ($produto['estoque_total'] > 0 ? 'bg-warning text-dark stock-badge-low' : 'bg-danger stock-badge-out'); ?>">
        <i class="fas fa-cubes me-1"></i> <?= (int)$produto['estoque_total']; ?>
    </span>
</div>
</div>

                       <?php
        // BEGIN BLOCO PREÇO (COM DESCONTO)
        $precoVenda = (float)($produto['preco'] ?? 0);
        $precoCusto = (float)($produto['preco_custo'] ?? 0);
        
        // usa o percentual já obtido no topo da página ($pctAtivo)
        $desc = aplicar_desconto($precoVenda, $pctAtivo);
        
        // margens calculadas sempre sobre o preço sem desconto (margem comercial)
        $margemRS   = $precoVenda - $precoCusto;
        $margemPct  = $precoCusto > 0 ? ($margemRS / $precoCusto) * 100 : null;
        ?>
        <div class="small text-muted mb-3">
          Custo: <strong>R$ <?= number_format($precoCusto, 2, ',', '.') ?></strong>
          &nbsp;•&nbsp;
        
          <?php if ($desc['tem_desconto']): ?>
            Venda:
            <span class="text-muted text-decoration-line-through">
              R$ <?= number_format($precoVenda, 2, ',', '.') ?>
            </span>
            <strong class="text-purple ms-1">
              R$ <?= number_format($desc['preco_final'], 2, ',', '.') ?>
            </strong>
            <span class="badge bg-success ms-1">
              -<?= number_format($desc['percentual'], 0) ?>%
            </span>
          <?php else: ?>
            Venda: <strong class="text-purple">R$ <?= number_format($precoVenda, 2, ',', '.') ?></strong>
          <?php endif; ?>
        
          &nbsp;•&nbsp;
          Margem: <strong>R$ <?= number_format($margemRS, 2, ',', '.') ?></strong>
          <?php if ($margemPct !== null): ?>
            (<strong><?= number_format($margemPct, 1, ',', '.') ?>%</strong>)
          <?php endif; ?>
        </div>
        <?php
        // END BLOCO PREÇO (COM DESCONTO)
        ?>
        
        

                        <div class="product-meta mb-3">
                            <div class="d-flex justify-content-between text-muted small">
                                <span><i class="fas fa-images me-1"></i> <?php echo $produto['total_imagens']; ?> imagens</span>
                                <span><i class="fas fa-sliders-h me-1"></i> <?php echo $produto['total_modificacoes']; ?> variações</span>
                            </div>
                        </div>
                        <div class="d-grid gap-2">
                            <button type="button" class="btn btn-outline-primary" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#modalEstoque<?php echo $produto['id']; ?>">
                                <i class="fas fa-eye me-1"></i> Ver Detalhes
                            </button>
                            <div class="btn-group">
                               <a href="produto-form.php?id=<?= $produto['id'] ?>&next=produtos.php" class="btn btn-outline-secondary">Editar</a>
                                
                               <a href="produto-excluir.php?id=<?= (int)$produto['id'] ?>&next=produtos.php"
                                   class="btn btn-outline-danger"
                                   onclick="return confirm('Tem certeza que deseja excluir este produto?')">
                                  <i class="fas fa-trash"></i>
                                </a>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Modal de Detalhes de Estoque -->
            <div class="modal fade" id="modalEstoque<?php echo $produto['id']; ?>" tabindex="-1" aria-labelledby="modalEstoqueLabel<?php echo $produto['id']; ?>" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="modalEstoqueLabel<?php echo $produto['id']; ?>">
                                <i class="fas fa-box-open me-2"></i> <?php echo $produto['nome']; ?>
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <div class="product-details">
                                        <h6 class="text-muted mb-3">Informações do Produto</h6>
                                        <p><strong>ID:</strong> <?php echo $produto['id']; ?></p>
                                        <p><strong>Código:</strong> <?php echo $produto['codigo']; ?></p>
                                        <p><strong>Item No#:</strong> <?= htmlspecialchars($produto['item_no#'] ?? '-') ?></p>
                                        <p><strong>Tipo:</strong> <?php echo $produto['tipo']; ?></p>
                                        <p><strong>Preço:</strong> R$ <?php echo number_format($produto['preco'], 2, ',', '.'); ?></p>
                                        <p><strong>Estoque Total:</strong> <?php echo $produto['estoque_total']; ?> unidades</p>
                                        <p><strong>Preço de custo:</strong> R$ <?= number_format((float)($produto['preco_custo'] ?? 0), 2, ',', '.') ?></p>
                                            <?php
                                            $precoVenda = (float)($produto['preco'] ?? 0);
                                            $precoCusto = (float)($produto['preco_custo'] ?? 0);
                                            $margemRS   = $precoVenda - $precoCusto;
                                            $margemPct  = $precoCusto > 0 ? ($margemRS / $precoCusto) * 100 : null;
                                            ?>
                                            <p><strong>Margem:</strong>
                                              R$ <?= number_format($margemRS, 2, ',', '.') ?>
                                              <?php if ($margemPct !== null): ?>
                                                (<?= number_format($margemPct, 1, ',', '.') ?>%)
                                              <?php endif; ?>
                                            </p>

                                    </div>
                                </div>
                                <div class="col-md-6">
                                         <?php
                                        $img = trim((string)($produto['imagem_principal'] ?? ''));
                                        $src = $img ? url_upload($img) : '';
                                        ?>
                                        <?php if ($src): ?>
                                          <img src="<?= htmlspecialchars($src) ?>" class="img-fluid rounded" alt="<?= htmlspecialchars($produto['nome']) ?>">
                                        <?php else: ?>
                                          <div class="no-image-placeholder-lg d-flex align-items-center justify-content-center bg-light rounded" style="height: 200px;">
                                            <i class="fas fa-image fa-4x text-muted"></i>
                                          </div>
                                        <?php endif; ?>
                                        
                                        
                                        </div>

                            </div>
                             
                            <?php 
                                $modificacoes = obterDetalhesEstoque($pdo, $produto['id']);
                                $temPadrao      = array_key_exists('estoque_padrao', $produto); // coluna existe
                                $estoquePadrao  = (int)($produto['estoque_padrao'] ?? 0);
                                if (!empty($modificacoes)): ?>
                                  <h6 class="border-bottom pb-2 mb-3">Variações e Estoque</h6>
                                
                                  <div class="table-responsive">
                                    <table class="table table-hover table-striped">
                                      <thead class="table-light">
                                        <tr>
                                          <th>ID</th>
                                          <th>Cor</th>
                                          <th>Tamanho</th>
                                          <th>Material</th>
                                          <th class="text-end">Estoque</th>
                                        </tr>
                                      </thead>
                                      <tbody>
                                        <?php if ($temPadrao): ?>
                                          <!-- Linha Padrão -->
                                          <tr class="table-secondary">
                                            <td>—</td>
                                            <td>
                                              <?php if (!empty($produto['cor_padrao'])): ?>
                                                <div class="d-flex align-items-center">
                                                  <div class="color-swatch me-2" style="background-color: <?= htmlspecialchars($produto['cor_padrao']) ?>"></div>
                                                  <?= htmlspecialchars($produto['cor_padrao']) ?>
                                                </div>
                                              <?php else: ?>
                                                <span class="text-muted">-</span>
                                              <?php endif; ?>
                                            </td>
                                            <td>
                                              <?= !empty($produto['tamanho_padrao'])
                                                    ? formatarTamanhos($produto['tamanho_padrao'])
                                                    : '<span class="text-muted">-</span>' ?>
                                            </td>
                                            <td>
                                              <?php if (!empty($produto['material_padrao'])): ?>
                                                <span class="badge bg-light text-dark"><?= htmlspecialchars($produto['material_padrao']) ?></span>
                                              <?php else: ?>
                                                <span class="text-muted">-</span>
                                              <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                              <span class="badge <?= ($estoquePadrao <= 5 ? 'bg-danger' : 'bg-success') ?>" title="Estoque padrão">
                                                <?= $estoquePadrao ?>
                                              </span>
                                             
                                            </td>
                                          </tr>
                                        <?php endif; ?>
                                
                                        <!-- Linhas das variações -->
                                        <?php foreach ($modificacoes as $mod): ?>
                                          <tr>
                                            <td><?= (int)$mod['id'] ?></td>
                                            <td>
                                              <?php if (!empty($mod['cor'])): ?>
                                                <div class="d-flex align-items-center">
                                                  <div class="color-swatch me-2" style="background-color: <?= htmlspecialchars($mod['cor']) ?>"></div>
                                                  <?= htmlspecialchars($mod['cor']) ?>
                                                </div>
                                              <?php else: ?>
                                                <span class="text-muted">-</span>
                                              <?php endif; ?>
                                            </td>
                                            <td><?= formatarTamanhos($mod['tamanho']) ?></td>
                                            <td>
                                              <?php if (!empty($mod['material'])): ?>
                                                <span class="badge bg-light text-dark"><?= htmlspecialchars($mod['material']) ?></span>
                                              <?php else: ?>
                                                <span class="text-muted">-</span>
                                              <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                              <span class="badge <?= ((int)$mod['quantidade_estoque'] <= 5 ? 'bg-danger' : 'bg-success') ?>">
                                                <?= (int)$mod['quantidade_estoque'] ?>
                                              </span>
                                            </td>
                                          </tr>
                                        <?php endforeach; ?>
                                      </tbody>
                                
                                      <tfoot class="table-light">
                                        <?php
                                          // total = estoque_padrao + soma(variações) — casa com estoque_total do SQL
                                          $somaVariacoes = 0;
                                          foreach ($modificacoes as $m) $somaVariacoes += (int)$m['quantidade_estoque'];
                                          $totalTabela = (int)$estoquePadrao + (int)$somaVariacoes; // ou use (int)$produto['estoque_total']
                                        ?>
                                        <tr>
                                          <th colspan="4" class="text-end">Total:</th>
                                          <th class="text-end">
                                            <span class="badge <?= ($totalTabela > 5 ? 'bg-success' : 'bg-danger') ?> fs-6">
                                              <?= $totalTabela ?>
                                            </span>
                                          </th>
                                        </tr>
                                      </tfoot>
                                    </table>
                                  </div>
                                <?php else: ?>
                                  <?php
                                    // SEM variações → renderiza o CARD PADRÃO (como na sua imagem)
                                    $estoque   = (int)($produto['estoque_total'] ?? 0); // aqui reflete o estoque_padrao
                                    $custo     = (float)($produto['preco_custo'] ?? 0);
                                    $venda     = (float)($produto['preco'] ?? 0);
                                    $margemRS  = $venda - $custo;
                                    $margemPct = $custo > 0 ? ($margemRS / $custo) * 100 : null;
                                  ?>
                                  <div class="standard-card shadow-sm border-0">
                                    <div class="standard-card__header d-flex align-items-center justify-content-between">
                                      <div class="d-flex align-items-center gap-3">
                                        <div class="std-avatar"><i class="fas fa-cube"></i></div>
                                        <div>
                                          <div class="std-title">Produto padrão</div>
                                          <div class="std-subtitle text-muted small">Sem variações cadastradas</div>
                                        </div>
                                      </div>
                                      <span class="badge <?= $estoque > 5 ? 'bg-success' : ($estoque > 0 ? 'bg-warning text-dark' : 'bg-danger') ?> px-3 py-2">
                                        <i class="fas fa-boxes me-1"></i><?= $estoque ?> em estoque
                                      </span>
                                    </div>
                                
                                    <div class="standard-card__body">
                                      <div class="row g-3">
                                        <div class="col-12 col-md-4">
                                          <div class="std-label">Cor</div>
                                          <span class="chip"><?= htmlspecialchars($produto['cor_padrao'] ?: '-') ?></span>
                                        </div>
                                        <div class="col-12 col-md-4">
                                          <div class="std-label">Tamanho</div>
                                          <span class="chip"><?= htmlspecialchars($produto['tamanho_padrao'] ?: '-') ?></span>
                                        </div>
                                        <div class="col-12 col-md-4">
                                          <div class="std-label">Material</div>
                                          <span class="chip"><?= htmlspecialchars($produto['material_padrao'] ?: '-') ?></span>
                                        </div>
                                
                                        <div class="col-12"><hr class="my-2"></div>
                                
                                        <div class="col-12 col-lg-4">
                                          <div class="metric">
                                            <div class="metric__label">Preço de custo</div>
                                            <div class="metric__value">R$ <?= number_format($custo, 2, ',', '.') ?></div>
                                          </div>
                                        </div>
                                        <div class="col-12 col-lg-4">
                                          <div class="metric">
                                            <div class="metric__label">Preço de venda</div>
                                            <div class="metric__value text-purple">R$ <?= number_format($venda, 2, ',', '.') ?></div>
                                          </div>
                                        </div>
                                        <div class="col-12 col-lg-4">
                                          <div class="metric">
                                            <div class="metric__label">Margem</div>
                                            <div class="metric__value">
                                              R$ <?= number_format($margemRS, 2, ',', '.') ?>
                                              <?php if ($margemPct !== null): ?>
                                                <span class="metric__badge"><?= number_format($margemPct, 1, ',', '.') ?>%</span>
                                              <?php endif; ?>
                                            </div>
                                          </div>
                                        </div>
                                      </div>
                                    </div>
                                  </div>
                                <?php endif; ?>
                                
                                
                                

                        </div>
                        <div class="modal-footer bg-light">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                            <a href="produto-form.php?id=<?php echo $produto['id']; ?>" class="btn btn-primary">
                                <i class="fas fa-edit me-1"></i> Editar Produto
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="col-12">
            <div class="alert alert-info shadow-sm">
                <i class="fas fa-info-circle me-2"></i>
                Nenhum produto encontrado. <a href="produto-form.php" class="alert-link">Clique aqui</a> para cadastrar um novo produto.
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
    /* Estilos para os cards de produtos */
    .product-card {
        transition: all 0.3s ease;
        overflow: hidden;
    }
    
    .product-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(0,0,0,0.1) !important;
    }
    
   .product-img{
  display:block;
  width:100%;
  height: clamp(220px, 28vw, 380px); /* +alta em telas grandes */
  object-fit: cover;
  transition: transform .5s ease;
}
/* combine o placeholder para ficar do mesmo tamanho */
.no-image-placeholder{ height: clamp(220px, 28vw, 380px); }
    
    .product-card:hover .product-img {
        transform: scale(1.05);
    }
    
    .no-image-placeholder {
        height: 200px;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: #f8f9fa;
    }
    
    .product-badges {
        position: absolute;
        top: 10px;
        right: 10px;
        display: flex;
        flex-direction: column;
        gap: 5px;
    }
    
    .product-title {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 200px;
    }
    
    .price-tag {
        position: relative;
    }
    
    /* Estilos para o modal de detalhes */
    .color-swatch {
        width: 20px;
        height: 20px;
        border-radius: 50%;
        border: 1px solid #dee2e6;
    }
    
    /* Cores personalizadas */
    .text-purple {
        color: #7952b3;
    }
    
    .btn-purple {
        background-color: #7952b3;
        border-color: #7952b3;
        color: white;
    }
    
    .btn-purple:hover {
        background-color: #614092;
        border-color: #614092;
        color: white;
    }
    
    .btn-outline-purple {
        color: #7952b3;
        border-color: #7952b3;
    }
    
    .btn-outline-purple:hover {
        background-color: #7952b3;
        color: white;
    }
    /* Produto padrão — visual caprichado */
.standard-card{
  background: linear-gradient(180deg,#ffffff, #faf9ff);
  border-radius: 16px;
  padding: 14px 16px;
  border: 1px solid #eee;
}

.standard-card__header{ padding: 4px 2px 10px 2px; }

.std-avatar{
  width:42px;height:42px;border-radius:12px;
  display:flex;align-items:center;justify-content:center;
  background: radial-gradient(120% 120% at 10% 10%, #9d7be0 0%, #7952b3 60%, #6a46a5 100%);
  color:#fff; box-shadow: 0 6px 14px rgba(121,82,179,.25);
}

.std-title{ font-weight:700; line-height:1; }
.std-subtitle{ margin-top:2px; }

.standard-card__body{ padding: 8px 2px 6px 2px; }

.std-label{
  font-size:.75rem; letter-spacing:.04em; text-transform:uppercase;
  color:#6c757d; margin-bottom:6px;
}

.chip{
  display:inline-block; padding:.45rem .75rem; border-radius:999px;
  background:#f3f1fb; border:1px solid #ece8fb;
  font-weight:600; color:#4b3b73;
}

.metric{ background:#fff; border:1px solid #f0eef8; border-radius:12px; padding:10px 12px; }
.metric__label{ font-size:.8rem; color:#747a86; margin-bottom:4px; }
.metric__value{ font-weight:700; font-size:1.05rem; }
.metric__badge{
  display:inline-block; margin-left:.4rem; font-size:.8rem; font-weight:700;
  padding:.15rem .5rem; border-radius:999px; background:#eef7f1; color:#1e7e34;
}
/* Badges de estoque maiores e mais destacados */
.stock-badge-low,
.stock-badge-out,
.stock-badge-normal {
    font-size: 0.85rem;
    padding: 0.5rem 0.75rem;
    font-weight: 600;
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
    transition: all 0.3s ease;
}

/* Badge de Estoque Baixo - mais destacado */
.stock-badge-low {
    background: linear-gradient(135deg, #ffc107, #ff8c00) !important;
    color: #000 !important;
    border: 1px solid #ffa000;
    font-size: 0.9rem;
    padding: 0.6rem 0.8rem;
    animation: pulse-warning 2s infinite;
}

/* Badge de Sem Estoque - mais destacado */
.stock-badge-out {
    background: linear-gradient(135deg, #dc3545, #c82333) !important;
    color: white !important;
    border: 1px solid #bd2130;
    font-size: 0.9rem;
    padding: 0.6rem 0.8rem;
    animation: pulse-danger 2s infinite;
}

/* Badge normal também melhorado */
.stock-badge-normal {
    background: linear-gradient(135deg, #198754, #157347) !important;
    color: white !important;
    border: 1px solid #146c43;
    font-size: 0.85rem;
    padding: 0.5rem 0.75rem;
}

/* Animações para chamar atenção */
@keyframes pulse-warning {
    0% { transform: scale(1); }
    50% { transform: scale(1.05); }
    100% { transform: scale(1); }
}

@keyframes pulse-danger {
    0% { transform: scale(1); box-shadow: 0 2px 8px rgba(220, 53, 69, 0.3); }
    50% { transform: scale(1.05); box-shadow: 0 4px 12px rgba(220, 53, 69, 0.5); }
    100% { transform: scale(1); box-shadow: 0 2px 8px rgba(220, 53, 69, 0.3); }
}

/* Efeito hover adicional */
.stock-badge-low:hover,
.stock-badge-out:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}

/* Ajuste de posicionamento para os badges maiores */
.product-badges {
    position: absolute;
    top: 12px;
    right: 12px;
    display: flex;
    flex-direction: column;
    gap: 8px;
    z-index: 10;
}

/* Garantir que os badges fiquem acima da imagem */
.product-card .position-relative {
    position: relative;
    overflow: hidden;
}

/* Melhorar a visibilidade do texto nos badges */
.stock-badge-low .fas,
.stock-badge-out .fas,
.stock-badge-normal .fas {
    font-size: 0.8em;
    margin-right: 4px;
}
/* Cards de descontos (apenas estilização; visibilidade é via classes Bootstrap) */
.discount-card {
  border-radius: 14px;
  border: 1px solid #eee;
  background: linear-gradient(180deg, #fff, #fbfbff);
}

.discount-card.active {
  border-left: 4px solid #198754; /* destaque para "Ativo" */
}

.discount-card .label {
  font-size: .72rem;
  letter-spacing: .04em;
  text-transform: uppercase;
  color: #6c757d;
}

.discount-card .value {
  font-size: .95rem;
}

.discount-chip {
  display: inline-block;
  padding: .35rem .6rem;
  border-radius: 999px;
  border: 1px solid #ece8fb;
  background: #f6f4ff;
  font-weight: 700;
}
/* Backdrop do modal mais escuro e com blur */

/* === BACKDROP MAIS CLARO (override final) === */
.modal-backdrop {
  --bs-backdrop-bg: #000 !important;     /* mantém preto */
  --bs-backdrop-opacity: .35 !important;  /* << ajuste de intensidade */
  backdrop-filter: blur(1px);
  -webkit-backdrop-filter: blur(1px);
}

/* Se existir QUALQUER regra .modal-backdrop.show antiga, este garante o claro */
.modal-backdrop.show{
  background-color: rgba(0,0,0,.35) !important;
  opacity: .35 !important;
}




</style>


<!-- Bootstrap JS (fundamental para o modal funcionar) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const apiURL = 'descontos_api.php';

function fmtPct(v){ return Number(v).toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2}); }
function fmtDt(s){
  if(!s) return '';
  const d = new Date(s.replace(' ', 'T'));
  return d.toLocaleString('pt-BR');
}

function carregarDescontos(){
  fetch(`${apiURL}?acao=listar`)
    .then(r => r.json())
    .then(j => {
      const tb = document.querySelector('#tblDescontos tbody');
      const cardsWrap = document.getElementById('cardsDescontos');
      const vazio = document.getElementById('listaVazia');

      if (tb) tb.innerHTML = '';
      if (cardsWrap) cardsWrap.innerHTML = '';

      if (!j.ok || !j.data || j.data.length === 0){
        vazio.classList.remove('d-none');
        return;
      }
      vazio.classList.add('d-none');

      j.data.forEach(d => {
        // ====== TABELA (desktop/tablet) ======
        if (tb) {
          const tr = document.createElement('tr');
          tr.innerHTML = `
            <td>${d.nome}</td>
            <td class="text-end">${fmtPct(d.percentual)}%</td>
            <td>${fmtDt(d.data_inicio)}</td>
            <td>${fmtDt(d.data_fim)}</td>
            <td>
              ${d.ativo ? '<span class="badge bg-success">Ativo</span>'
                        : '<span class="badge bg-secondary">Inativo</span>'}
            </td>
            <td class="text-end">
              <button class="btn btn-sm btn-outline-primary me-1" onclick='editarDesconto(${JSON.stringify(d)})'>
                <i class="fas fa-edit"></i>
              </button>
              <button class="btn btn-sm btn-outline-danger" onclick="excluirDesconto(${d.id})">
                <i class="fas fa-trash"></i>
              </button>
            </td>`;
          tb.appendChild(tr);
        }

        // ====== CARDS (mobile) ======
        if (cardsWrap) {
          const card = document.createElement('div');
          card.className = `discount-card card shadow-sm mb-3 ${d.ativo ? 'active' : ''}`;
          card.innerHTML = `
            <div class="card-body">
              <div class="d-flex justify-content-between align-items-start mb-2">
                <h6 class="mb-0">${d.nome}</h6>
                <span class="badge ${d.ativo ? 'bg-success' : 'bg-secondary'}">
                  ${d.ativo ? 'Ativo' : 'Inativo'}
                </span>
              </div>

              <div class="row g-2 small text-muted">
                <div class="col-6">
                  <div class="label">Percentual</div>
                  <div class="value">
                    <span class="discount-chip">${fmtPct(d.percentual)}%</span>
                  </div>
                </div>
                <div class="col-6">
                  <div class="label">Início</div>
                  <div class="value fw-semibold">${fmtDt(d.data_inicio)}</div>
                </div>
                <div class="col-6">
                  <div class="label">Fim</div>
                  <div class="value fw-semibold">${fmtDt(d.data_fim)}</div>
                </div>
              </div>

              <div class="d-flex justify-content-end gap-2 mt-3">
                <button class="btn btn-sm btn-outline-primary" onclick='editarDesconto(${JSON.stringify(d)})'>
                  <i class="fas fa-edit me-1"></i>Editar
                </button>
                <button class="btn btn-sm btn-outline-danger" onclick="excluirDesconto(${d.id})">
                  <i class="fas fa-trash me-1"></i>Excluir
                </button>
              </div>
            </div>
          `;
          cardsWrap.appendChild(card);
        }
      });
    })
    .catch(() => alert('Falha ao carregar descontos.'));
}

function editarDesconto(d){
  // preenche os campos
  document.getElementById('mdTitulo').textContent = 'Editar Desconto';
  document.getElementById('desconto_id').value = d.id;
  document.getElementById('nome').value = d.nome;
  document.getElementById('percentual').value = d.percentual;
  const toLocal = s => s ? s.replace(' ', 'T').slice(0,16) : '';
  document.getElementById('data_inicio').value = toLocal(d.data_inicio);
  document.getElementById('data_fim').value = toLocal(d.data_fim);

  const modalListaEl = document.getElementById('modalListaDescontos');
  const modalEditEl  = document.getElementById('modalNovoDesconto');
  const modalEdit    = new bootstrap.Modal(modalEditEl);

  // se a lista estiver aberta, fecha primeiro e só então abre o de edição
  if (modalListaEl.classList.contains('show')) {
    const listaInst = bootstrap.Modal.getInstance(modalListaEl);
    const onHidden = () => {
      modalListaEl.removeEventListener('hidden.bs.modal', onHidden);
      modalEdit.show();
    };
    modalListaEl.addEventListener('hidden.bs.modal', onHidden);
    listaInst.hide();
  } else {
    modalEdit.show();
  }
}

function abrirCriarDesconto(){
  // reset para "novo"
  document.getElementById('mdTitulo').textContent = 'Adicionar Desconto';
  document.getElementById('desconto_id').value = '';
  document.getElementById('nome').value = '';
  document.getElementById('percentual').value = '';
  document.getElementById('data_inicio').value = '';
  document.getElementById('data_fim').value = '';

  const modalListaEl = document.getElementById('modalListaDescontos');
  const modalEditEl  = document.getElementById('modalNovoDesconto');
  const modalEdit    = new bootstrap.Modal(modalEditEl);

  if (modalListaEl.classList.contains('show')) {
    const listaInst = bootstrap.Modal.getInstance(modalListaEl);
    const onHidden = () => {
      modalListaEl.removeEventListener('hidden.bs.modal', onHidden);
      modalEdit.show();
    };
    modalListaEl.addEventListener('hidden.bs.modal', onHidden);
    listaInst.hide();
  } else {
    modalEdit.show();
  }
}


function excluirDesconto(id){
  if(!confirm('Deseja excluir este desconto?')) return;
  const fd = new FormData();
  fd.append('acao','excluir');
  fd.append('id', id);
  fetch(apiURL, { method:'POST', body: fd })
    .then(r=>r.json())
    .then(j=>{
      if(!j.ok) return alert(j.msg || 'Erro ao excluir.');
      carregarDescontos();
      // Atualiza badge de topo recarregando a página (simples)
      location.reload();
    })
    .catch(()=>alert('Erro de rede ao excluir'));
}

document.getElementById('modalListaDescontos')
  .addEventListener('shown.bs.modal', carregarDescontos);

document.getElementById('formDesconto').addEventListener('submit', function(e){
  e.preventDefault();
  const fd = new FormData(this);
  const id = (fd.get('id')||'').trim();
  fd.set('acao', id ? 'atualizar' : 'criar');
  fetch(apiURL, { method:'POST', body: fd })
    .then(r=>r.json())
    .then(j=>{
      if(!j.ok){ alert(j.msg || 'Erro ao salvar.'); return; }
      bootstrap.Modal.getInstance(document.getElementById('modalNovoDesconto')).hide();
      // Recarrega lista + badge topo
      carregarDescontos();
      location.reload();
    })
    .catch(()=>alert('Erro de rede ao salvar'));
});
</script>
<script>
  // Garante que o elemento do modal seja filho direto do <body>,
  // evitando problemas de "stacking context" em containers com transform/overflow.
  document.querySelectorAll('.modal').forEach((el) => {
    el.addEventListener('show.bs.modal', (ev) => {
      document.body.appendChild(ev.currentTarget);
    });
  });
</script>


</body>
</html>
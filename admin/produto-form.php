<?php require_once 'includes/header.php'; ?>
<?php
// Base do app no disco e na URL (funciona em subpasta ex.: /LoginAmorAmora)
$APP_BASE_DIR = rtrim(realpath(__DIR__ . '/..'), '/\\');                  // ...\LoginAmorAmora
$APP_BASE_URL = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/'); // /LoginAmorAmora ou ''

/**
 * Normaliza caminho salvo no banco para URL pública correta e valida no disco.
 */
function url_upload(?string $path): string
{
  global $APP_BASE_DIR, $APP_BASE_URL;

  $placeholder = ($APP_BASE_URL ?: '') . '/uploads';
  if (!$path) return $placeholder;

  $p = trim($path);

  // absoluta (CDN, data:)
  if (preg_match('~^(?:https?://|data:)~i', $p)) return $p;

  $p = '/' . ltrim($p, '/');

  if ($APP_BASE_URL && strpos($p, $APP_BASE_URL . '/') !== 0) {
    $p = $APP_BASE_URL . $p;
  }

  $webNoPrefix = $APP_BASE_URL && strpos($p, $APP_BASE_URL . '/') === 0
    ? substr($p, strlen($APP_BASE_URL))
    : $p;

  $fs = $APP_BASE_DIR . $webNoPrefix;
  if (!is_file($fs)) return $placeholder;

  return $p;
}
?>

<?php
// Verificar se é edição ou cadastro
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$produto = null;
$imagens = [];

// NOVO: padrão e variações vêm de produto_modificacoes + produto_mod_tamanhos
$mods_all = [];
$mod_padrao = null;       // registro "padrão" quando não há variações
$modificacoes = [];       // variações (2+ registros)
$padrao_tamRows = [];     // tamanhos do padrão (produto_mod_tamanhos)
$estoque_padrao_total = 0;

if ($id > 0) {
  // Buscar dados do produto
  $stmt = $pdo->prepare("SELECT * FROM produtos WHERE id = :id");
  $stmt->bindParam(':id', $id, PDO::PARAM_INT);
  $stmt->execute();
  $produto = $stmt->fetch();

  if ($produto) {
    // Buscar imagens do produto
    $stmt_imagens = $pdo->prepare("SELECT * FROM produto_imagens WHERE produto_id = :produto_id ORDER BY ordem ASC");
    $stmt_imagens->bindParam(':produto_id', $id, PDO::PARAM_INT);
    $stmt_imagens->execute();
    $imagens = $stmt_imagens->fetchAll();

    // Buscar modificações do produto (SEM JOIN em produtos, porque colunas padrão foram removidas)
    $stmt_mods = $pdo->prepare("
      SELECT *
      FROM produto_modificacoes
      WHERE produto_id = :produto_id
      ORDER BY id ASC
    ");
    $stmt_mods->execute([':produto_id' => $id]);
    $mods_all = $stmt_mods->fetchAll(PDO::FETCH_ASSOC);

    // Regra:
    // 0 = nada salvo ainda
    // 1 = padrão (sem variações)
    // 2+ = variações
    if (count($mods_all) === 1) {
      $mod_padrao = $mods_all[0];
      $modificacoes = [];
    } elseif (count($mods_all) > 1) {
      $mod_padrao = null;
      $modificacoes = $mods_all;
    }

    // Se tem padrão, pega tamanhos/estoques dele
    if ($mod_padrao) {
      $stmt_padrao = $pdo->prepare("
        SELECT tamanho, estoque
        FROM produto_mod_tamanhos
        WHERE modificacao_id = :mid
        ORDER BY tamanho
      ");
      $stmt_padrao->execute([':mid' => (int)$mod_padrao['id']]);
      $padrao_tamRows = $stmt_padrao->fetchAll(PDO::FETCH_ASSOC);

      foreach ($padrao_tamRows as $r) {
        $estoque_padrao_total += (int)($r['estoque'] ?? 0);
      }
    }
  }
}

// Título da página
$titulo_pagina = $id > 0 ? "Editar Produto" : "Novo Produto";
$next = $_GET['next'] ?? $_POST['next'] ?? null;

// fallback por referer (se next não vier)
if ($next === null && !empty($_SERVER['HTTP_REFERER'])) {
  $ref = basename(parse_url($_SERVER['HTTP_REFERER'], PHP_URL_PATH));
  if (in_array($ref, ['estoque.php', 'produtos.php'], true)) {
    $next = $ref;
  }
}

// fallback final
if ($next === null) $next = 'produtos.php';
?>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h1><?php echo $titulo_pagina; ?></h1>
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
        <li class="breadcrumb-item"><a href="produtos.php">Produtos</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?php echo $titulo_pagina; ?></li>
      </ol>
    </nav>
  </div>
  <div>
    <a href="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary">
      <i class="fas fa-arrow-left me-2"></i> Voltar
    </a>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h5><?php echo $titulo_pagina; ?></h5>
  </div>
  <div class="card-body">
    <?php if (isset($_GET['erro'])): ?>
      <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?php
        $mensagem = '';
        switch ($_GET['erro']) {
          case 'codigo':
            $mensagem = 'O código (SKU) informado já está em uso.';
            break;
          case 'imagem':
            $mensagem = 'Erro ao fazer upload da imagem. Verifique o formato e tamanho.';
            break;
          default:
            $mensagem = 'Ocorreu um erro ao salvar o produto.';
        }
        echo $mensagem;

        if (isset($_GET['debug'])) {
          echo '<hr><small><strong>Detalhes técnicos:</strong> ' . htmlspecialchars($_GET['debug']) . '</small>';
        }
        ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php endif; ?>

    <form action="produto-salvar.php" method="post" enctype="multipart/form-data" id="formProduto">
      <input type="hidden" name="id" value="<?php echo $id; ?>">
      <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">

      <!-- NOVO: id do padrão (quando existir) -->
      <input type="hidden" name="padrao_mod_id" value="<?= $mod_padrao ? (int)$mod_padrao['id'] : '' ?>">

      <!-- SEÇÃO 1: INFORMAÇÕES BÁSICAS -->
      <div class="row mb-4">
        <div class="col-12">
          <h6 class="section-title mb-3">Informações Básicas</h6>
        </div>

        <div class="col-md-8 mb-3">
          <label for="nome" class="form-label">Nome do Produto *</label>
          <input type="text" class="form-control" id="nome" name="nome"
                 value="<?php echo $produto ? $produto['nome'] : ''; ?>" required>
        </div>

        <div class="col-md-4 mb-3">
          <label for="codigo" class="form-label">Código (SKU) *</label>
          <input type="text" class="form-control" id="codigo" name="codigo"
                 value="<?php echo $produto ? $produto['codigo'] : ''; ?>" required>
          <div class="form-text">Identificador único</div>
        </div>

        <div class="col-md-4 mb-3">
          <label for="item_no" class="form-label">Item No#</label>
          <input type="text" class="form-control" id="item_no" name="item_no"
                 value="<?php echo $produto ? ($produto['item_no#'] ?? '') : ''; ?>"
                 placeholder="Ex: ITEM-123">
          <div class="form-text">Identificador interno</div>
        </div>

        <div class="col-md-6 mb-3">
          <label for="tipo" class="form-label">Tipo *</label>
          <select class="form-select" id="tipo" name="tipo" required>
            <option value="">Selecione...</option>
            <option value="Aneis" <?= ($produto && $produto['tipo']=='Aneis') ? 'selected' : '' ?>>Anéis</option>
            <option value="Colares" <?= ($produto && $produto['tipo']=='Colares') ? 'selected' : '' ?>>Colares</option>
            <option value="Pulseiras" <?= ($produto && $produto['tipo']=='Pulseiras') ? 'selected' : '' ?>>Pulseiras</option>
            <option value="Brincos" <?= ($produto && $produto['tipo']=='Brincos') ? 'selected' : '' ?>>Brincos</option>
          </select>
        </div>

        <div class="col-md-6 mb-3">
          <label for="tags" class="form-label">Tags</label>
          <input type="text" class="form-control" id="tags" name="tags"
                 value="<?php echo $produto ? $produto['tags'] : ''; ?>" placeholder="Ex: dourado, presente, delicado">
        </div>

        <div class="col-12 mb-3">
          <label for="descricao" class="form-label">Descrição</label>
          <textarea class="form-control" id="descricao" name="descricao" rows="3"
                    placeholder="Descreva o produto..."><?php echo $produto ? $produto['descricao'] : ''; ?></textarea>
        </div>
      </div>
      <!-- SEÇÃO: PREÇOS DO PRODUTO -->
<div class="row mb-4">
  <div class="col-12">
    <h6 class="section-title mb-3">Preços do Produto</h6>
  </div>

  <div class="col-md-4 mb-3">
    <label class="form-label">Preço de Venda *</label>
    <div class="input-group">
      <span class="input-group-text">R$</span>
      <input type="text"
             class="form-control"
             id="preco"
             name="preco"
             value="<?= $produto ? number_format($produto['preco'], 2, ',', '') : '' ?>"
             required>
    </div>
  </div>

  <div class="col-md-4 mb-3">
    <label class="form-label">Preço de Custo *</label>
    <div class="input-group">
      <span class="input-group-text">R$</span>
      <input type="text"
             class="form-control"
             id="preco_custo"
             name="preco_custo"
             value="<?= $produto ? number_format($produto['preco_custo'], 2, ',', '') : '' ?>">
    </div>
  </div>
</div>


      <!-- SEÇÃO 5: VARAÇÕES -->
     <!-- SEÇÃO 5: VARAÇÕES -->
<div class="row mb-4" id="variacoes">

        <div class="col-12">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="section-title mb-0">Variações do Produto</h6>
            <button type="button" id="adicionar-modificacao" class="btn btn-outline-primary btn-sm">
              <i class="fas fa-plus me-2"></i> Nova Variação
            </button>
          </div>
          <p class="text-muted small">Adicione diferentes combinações de cor, material e tamanhos</p>
        </div>

        <div class="col-12">
          <div id="modificacoes-container" class="variations-container">
            <?php if (!empty($modificacoes)): ?>
              <?php foreach ($modificacoes as $index => $mod): ?>
                <div class="modification-card card mb-3">
                  <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-3">
                      <h6 class="card-title mb-0">Variação #<?= $index + 1 ?></h6>
                      <button type="button" class="btn btn-sm btn-outline-danger remove-modification">
                        <i class="fas fa-times"></i>
                      </button>
                    </div>

                    <input type="hidden" name="modificacao_id[]" value="<?php echo (int)$mod['id']; ?>">

                    <div class="row g-3">
                      <div class="col-md-4">
                        <label class="form-label">Cor</label>
                        <input type="text" class="form-control" name="cor[]"
                               value="<?php echo htmlspecialchars($mod['cor'] ?? ''); ?>" placeholder="Ex: Prata">
                      </div>

                      <div class="col-md-4">
                        <label class="form-label">Material</label>
                        <input type="text" class="form-control" name="material[]"
                               value="<?php echo htmlspecialchars($mod['material'] ?? ''); ?>" placeholder="Ex: Banho ouro">
                      </div>

                      <div class="col-12">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                          <label class="form-label mb-0">Tamanhos e Estoques</label>
                          <button type="button" class="btn btn-sm btn-outline-primary adicionar-tamanho"
                                  data-mod-index="<?php echo $index; ?>">
                            <i class="fas fa-plus me-1"></i> Tamanho
                          </button>
                        </div>

                        <div class="tamanhos-container border rounded p-3 bg-light">
                          <?php
                          $stmt_tam = $pdo->prepare("
                            SELECT tamanho, estoque
                            FROM produto_mod_tamanhos
                            WHERE modificacao_id = :mid
                            ORDER BY tamanho
                          ");
                          $stmt_tam->execute([':mid' => (int)$mod['id']]);
                          $tamRows = $stmt_tam->fetchAll(PDO::FETCH_ASSOC);

                          if (!$tamRows && !empty($mod['tamanho'])) {
                            $tamRows = array_map(function ($t) {
                              return ['tamanho' => trim($t), 'estoque' => 0];
                            }, explode(',', $mod['tamanho']));
                          }
                          if (!$tamRows) $tamRows = [['tamanho' => '', 'estoque' => 0]];

                          foreach ($tamRows as $i => $row):
                          ?>
                            <div class="tamanho-item mb-2 d-flex align-items-center gap-2">
                              <input type="text" class="form-control" style="max-width:200px"
                                    name="tamanho[<?php echo $index; ?>][]"
                                    value="<?php echo htmlspecialchars($row['tamanho'] ?? ''); ?>"
                                    placeholder="Ex: P, M, G...">
                              <input type="number" class="form-control estoque-tamanho" style="max-width:150px"
                                    name="estoque_tamanho[<?php echo $index; ?>][]"
                                    value="<?php echo (int)($row['estoque'] ?? 0); ?>" min="0" step="1"
                                    placeholder="Estoque">
                              <?php if ($i === 0): ?>
                                <button type="button" class="btn btn-sm btn-outline-success adicionar-tamanho"
                                        data-mod-index="<?php echo $index; ?>">
                                  <i class="fas fa-plus"></i>
                                </button>
                              <?php else: ?>
                                <button type="button" class="btn btn-sm btn-outline-danger remover-tamanho">
                                  <i class="fas fa-minus"></i>
                                </button>
                              <?php endif; ?>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      </div>

                      <div class="col-md-3">
                        <label class="form-label">Estoque Total</label>
                        <input type="number" class="form-control total-estoque-var"
                               name="quantidade_estoque[]" value="<?php echo (int)($mod['quantidade_estoque'] ?? 0); ?>"
                               min="0" readonly>
                      </div>

                     
                     

                      <div class="col-md-3">
                        <label class="form-label">Observações</label>
                        <textarea class="form-control" name="observacoes[]" rows="1"
                                  placeholder="Notas..."><?php echo htmlspecialchars($mod['observacoes'] ?? ''); ?></textarea>
                      </div>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <hr>

      <!-- SEÇÃO 4: IMAGENS -->
      <div class="row mb-4">
        <div class="col-12">
          <h6 class="section-title mb-3">Imagens do Produto</h6>
        </div>

        <div class="col-12 mb-3">
          <label for="imagens" class="form-label">Adicionar Novas Imagens/Vídeos</label>
          <input type="file" class="form-control" id="imagens" name="imagens[]" multiple
                 accept="image/*,video/*">
          <div class="form-text">Formatos: JPG, PNG, GIF, WEBP, MP4, WEBM, MOV. Tamanho máximo: 10MB.</div>
        </div>

        <?php if (!empty($imagens)): ?>
          <div class="col-12">
            <label class="form-label">Mídias Atuais</label>
            <div class="image-grid">
              <?php foreach ($imagens as $imagem):
                $url = url_upload($imagem['imagem_url'] ?? '');
                $isVideo = preg_match('~\.(mp4|webm|ogg|mov|m4v)$~i', $url);
              ?>
                <div class="image-thumb" data-id="<?= (int)$imagem['id'] ?>">
                  <button type="button" class="thumb-btn" data-bs-toggle="modal"
                          data-bs-target="#imgPreviewModal" data-src="<?= htmlspecialchars($url) ?>"
                          data-kind="<?= $isVideo ? 'video' : 'image' ?>">
                    <?php if ($isVideo): ?>
                      <video src="<?= htmlspecialchars($url) ?>" muted playsinline preload="metadata"
                            style="width:100%;height:100%;object-fit:cover"></video>
                      <span class="play-badge"><i class="fas fa-play"></i></span>
                    <?php else: ?>
                      <img loading="lazy" src="<?= htmlspecialchars($url) ?>" alt="Mídia do produto">
                    <?php endif; ?>
                  </button>
                  <button type="button" class="remove-image" title="Remover" data-id="<?= (int)$imagem['id'] ?>">
                    <i class="fas fa-times"></i>
                  </button>
                  <input type="hidden" name="imagens_existentes[]" value="<?= (int)$imagem['id'] ?>">
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <hr>

      

      <!-- BOTÕES FINAIS -->
      <div class="d-flex justify-content-end gap-2 pt-3 border-top">
        <button type="button" class="btn btn-outline-secondary"
                onclick="window.location.href='<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>'">
          Cancelar
        </button>
        <button type="submit" class="btn btn-purple">
          <i class="fas fa-save me-2"></i>Salvar Produto
        </button>
      </div>
    </form>
  </div>
</div>

<template id="template-tamanho-padrao">
  <div class="tamanho-padrao-item mb-2 d-flex align-items-center gap-2">
    <input type="text" class="form-control" style="max-width:200px"
      name="tamanho_padrao_itens[]" placeholder="Ex: Único, P, 16...">
    <input type="number" class="form-control estoque-tamanho-padrao" style="max-width:150px"
      name="estoque_padrao_itens[]" value="0" min="0" step="1" placeholder="Estoque">
    <button type="button" class="btn btn-sm btn-outline-danger remover-tamanho-padrao">
      <i class="fas fa-minus"></i>
    </button>
  </div>
</template>

<!-- Template para novas modificações -->
<template id="template-modificacao">
  <div class="modification-card card mb-3">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-start mb-3">
        <h6 class="card-title mb-0">Variação #<span class="variation-number">{index}</span></h6>
        <button type="button" class="btn btn-sm btn-outline-danger remove-modification">
          <i class="fas fa-times"></i>
        </button>
      </div>

      <input type="hidden" name="modificacao_id[]" value="">

      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">Cor</label>
          <input type="text" class="form-control" name="cor[]" placeholder="Ex: Prata">
        </div>

        <div class="col-md-4">
          <label class="form-label">Material</label>
          <input type="text" class="form-control" name="material[]" placeholder="Ex: Banho ouro">
        </div>

        <div class="col-12">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <label class="form-label mb-0">Tamanhos e Estoques</label>
            <button type="button" class="btn btn-sm btn-outline-primary adicionar-tamanho"
                    data-mod-index="{index}">
              <i class="fas fa-plus me-1"></i> Tamanho
            </button>
          </div>

          <div class="tamanhos-container border rounded p-3 bg-light">
            <div class="tamanho-item mb-2 d-flex align-items-center gap-2">
              <input type="text" class="form-control" style="max-width:200px"
                    name="tamanho[{index}][]" placeholder="Ex: P, M, G...">
              <input type="number" class="form-control estoque-tamanho" style="max-width:150px"
                    name="estoque_tamanho[{index}][]" value="0" min="0" step="1" placeholder="Estoque">
              <button type="button" class="btn btn-sm btn-outline-success adicionar-tamanho"
                      data-mod-index="{index}">
                <i class="fas fa-plus"></i>
              </button>
            </div>
          </div>
        </div>

        <div class="col-md-3">
          <label class="form-label">Estoque Total</label>
          <input type="number" class="form-control total-estoque-var"
                 name="quantidade_estoque[]" value="0" min="0" readonly>
        </div>

        <div class="col-md-3">
          <label class="form-label">Preço de Custo</label>
          <div class="input-group">
            <span class="input-group-text">R$</span>
            <input type="text" class="form-control preco-mask" name="preco_custo_mod[]" placeholder="Padrão">
          </div>
        </div>

        <div class="col-md-3">
          <label class="form-label">Preço de Venda</label>
          <div class="input-group">
            <span class="input-group-text">R$</span>
            <input type="text" class="form-control preco-mask" name="preco_venda_mod[]" placeholder="Padrão">
          </div>
        </div>

        <div class="col-md-3">
          <label class="form-label">Observações</label>
          <textarea class="form-control" name="observacoes[]" rows="1" placeholder="Notas..."></textarea>
        </div>
      </div>
    </div>
  </div>
</template>

<template id="template-tamanho">
  <div class="tamanho-item mb-2 d-flex align-items-center gap-2">
    <input type="text" class="form-control" style="max-width:180px"
      name="tamanho[{index}][]" placeholder="Ex: P, M, G, 16, 18...">
    <input type="number" class="form-control estoque-tamanho" style="max-width:160px"
      name="estoque_tamanho[{index}][]" value="0" min="0" step="1" placeholder="Estoque">
    <button type="button" class="btn btn-sm btn-outline-danger remover-tamanho">
      <i class="fas fa-minus"></i>
    </button>
  </div>
</template>

<script>
  document.addEventListener('DOMContentLoaded', function() {
    // Formatação de preço
    // Formatação moeda: aplica em #preco e #preco_custo







    function bindMoneyInput(id) {
      const el = document.getElementById(id);
      if (!el) return;
      el.addEventListener('input', function(e) {
        let v = (e.target.value || '').replace(/\D/g, '');
        if (v === '') {
          e.target.value = '';
          return;
        }
        v = (parseInt(v, 10) / 100).toFixed(2);
        e.target.value = v.replace('.', ',');
      });
    }
    bindMoneyInput('preco');
    bindMoneyInput('preco_custo');


    function bindMoney(el) {
      el.addEventListener('input', function(e) {
        let v = (e.target.value || '').replace(/\D/g, '');
        if (v === '') {
          e.target.value = '';
          return;
        }
        v = (parseInt(v, 10) / 100).toFixed(2);
        e.target.value = v.replace('.', ',');
      });
    }

    function bindAllMoney() {
      document.querySelectorAll('.preco-mask').forEach(el => bindMoney(el));
    }

    // já existente:
    bindMoneyInput('preco');
    bindMoneyInput('preco_custo');
    // novo:
    bindAllMoney();

    // após inserir nova modificação (no handler do template), chame:
    bindAllMoney();


    // Adicionar modificação
// Adicionar modificação - CÓDIGO ATUALIZADO
const btnAdicionarMod = document.getElementById('adicionar-modificacao');
const containerMods = document.getElementById('modificacoes-container');
// Delegação: qualquer mudança em estoque dentro das variações recalcula o total daquela variação
function abrirVariacoes() {
  // Se você tiver tabs do Bootstrap (se existir um tab pra #variacoes, ele abre)
  const tabTrigger =
    document.querySelector('[data-bs-toggle="tab"][data-bs-target="#variacoes"], [data-bs-toggle="tab"][href="#variacoes"]');
  if (tabTrigger && window.bootstrap?.Tab) {
    new bootstrap.Tab(tabTrigger).show();
  }

  // Sempre foca/rola pra seção (não depende de tabs)
  document.getElementById('variacoes')?.scrollIntoView({ behavior: 'auto', block: 'start' });
}

// ao entrar no form, já vai pra variações
abrirVariacoes();

// se NÃO tem nenhuma variação renderizada, cria 1 automaticamente
if (containerMods && containerMods.querySelectorAll('.modification-card').length === 0) {
  btnAdicionarMod?.click();
}

containerMods.addEventListener('input', (e) => {
  if (e.target && e.target.matches('.estoque-tamanho')) {
    const card = e.target.closest('.modification-card');
    if (card) calcularTotalDaVariacao(card);
  }
});

// Se remover/trocar tamanhos, também recalcula
containerMods.addEventListener('click', (e) => {
  if (e.target.closest('.remover-tamanho') || e.target.closest('.adicionar-tamanho')) {
    // aguarda DOM mudar
    setTimeout(() => {
      const card = e.target.closest('.modification-card');
      if (card) {
        bindEventosEstoqueTamanhos(card); // rebind nos inputs novos
        calcularTotalDaVariacao(card);
      }
    }, 10);
  }
});

const templateMod = document.getElementById('template-modificacao').innerHTML;

let modIndex = <?php echo !empty($modificacoes) ? count($modificacoes) : 0; ?>;

btnAdicionarMod.addEventListener('click', function() {
    const nextVariationNumber = containerMods.querySelectorAll('.modification-card').length + 1;
    let newMod = templateMod.replace(/{index}/g, modIndex);
    newMod = newMod.replace('Variação #<span class="variation-number">{index}</span>', `Variação #${nextVariationNumber}`);
    
    containerMods.insertAdjacentHTML('beforeend', newMod);
    modIndex++;

    // Atualizar números das variações
    updateVariationNumbers();
    
    addRemoveModificationEvent();
    addAddSizeEvent();
    addRemoveSizeEvent();
    bindAllMoney();

    const recem = containerMods.lastElementChild;
    bindCalculo(recem);
    calcularTotalDaVariacao(recem);
    bindEventosEstoqueTamanhos(recem);
});

// Função para atualizar os números das variações
function updateVariationNumbers() {
    const cards = containerMods.querySelectorAll('.modification-card');
    cards.forEach((card, index) => {
        const numberElement = card.querySelector('.variation-number');
        if (numberElement) {
            numberElement.textContent = index + 1;
        } else {
            // Fallback: atualizar o texto completo do título
            const titleElement = card.querySelector('.card-title');
            if (titleElement) {
                titleElement.textContent = `Variação #${index + 1}`;
            }
        }
    });
}

// Atualizar a função de remoção para lidar com a nova estrutura
function addRemoveModificationEvent() {
    document.querySelectorAll('.remove-modification').forEach(btn => {
        if (btn.dataset.bound === '1') return;
        btn.dataset.bound = '1';

        btn.addEventListener('click', async function() {
            const modCard = this.closest('.modification-card');
            const idInput = modCard.querySelector('input[name="modificacao_id[]"]');
            const modId = idInput ? parseInt(idInput.value, 10) : 0;

            // Variação ainda não existe no banco (cartão recém adicionado): só remove do DOM
            if (!modId) {
                modCard.remove();
                updateVariationNumbers(); // Atualizar números após remoção
                return;
            }

            if (!confirm('Excluir esta variação do banco de dados?')) return;

            // monta payload
            const formData = new FormData();
            formData.append('mod_id', String(modId));
            formData.append('produto_id', '<?= (int)($id ?? 0) ?>');
            formData.append('ajax', '1');
            formData.append('next', '<?= htmlspecialchars($next, ENT_QUOTES, "UTF-8") ?>');

            // feedback visual
            this.style.pointerEvents = 'none';
            this.style.opacity = '0.5';

            try {
                const resp = await fetch('variacao-excluir.php', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: formData
                });

                const data = await resp.json().catch(() => ({}));
                if (resp.ok && data.ok) {
                    modCard.remove();
                    updateVariationNumbers(); // Atualizar números após remoção
                    console.info('Variação excluída com sucesso.');
                } else {
                    alert((data && data.msg) ? data.msg : 'Falha ao excluir a variação.');
                    this.style.pointerEvents = '';
                    this.style.opacity = '';
                }
            } catch (e) {
                alert('Erro de rede ao excluir a variação.');
                this.style.pointerEvents = '';
                this.style.opacity = '';
            }
        });
    });
}

// Atualizar função para adicionar tamanhos na nova estrutura
function addAddSizeEvent() {
    document.querySelectorAll('.adicionar-tamanho').forEach(btn => {
        if (btn.dataset.bound === '1') return;
        btn.dataset.bound = '1';

        btn.addEventListener('click', function() {
            const modIndex = this.getAttribute('data-mod-index');
            const tamanhoContainer = this.closest('.tamanhos-container');
            const templateTamanho = document.getElementById('template-tamanho').innerHTML;

            const newTamanho = templateTamanho.replace(/{index}/g, modIndex);
            tamanhoContainer.insertAdjacentHTML('beforeend', newTamanho);

            addRemoveSizeEvent();

            const modCard = this.closest('.modification-card');
            bindCalculo(modCard);
            calcularTotalDaVariacao(modCard);
            bindEventosEstoqueTamanhos(modCard);
        });
    });
}

// Atualizar função bindCalculo para nova estrutura
function bindCalculo(modCard) {
    const attach = (el) => {
        if (el.dataset.boundCalc === '1') return;
        el.dataset.boundCalc = '1';
        ['input', 'change', 'blur'].forEach(evt => {
            el.addEventListener(evt, () => calcularTotalDaVariacao(modCard));
        });
    };

    modCard.querySelectorAll('.estoque-tamanho, .tamanhos-container input[type="text"]').forEach(attach);

    modCard.querySelectorAll('.remover-tamanho').forEach(btn => {
        if (btn.dataset.boundCalc === '1') return;
        btn.dataset.boundCalc = '1';
        btn.addEventListener('click', () => {
            setTimeout(() => calcularTotalDaVariacao(modCard), 0);
        });
    });

    calcularTotalDaVariacao(modCard);
}

// Atualizar função calcularTotalDaVariacao para nova estrutura
function calcularTotalDaVariacao(modCard) {
    const itens = modCard.querySelectorAll('.tamanhos-container .tamanho-item .estoque-tamanho');
    let soma = 0;
    itens.forEach(inp => {
        const v = parseInt((inp.value || '0'), 10);
        if (!Number.isNaN(v)) soma += v;
    });
    const totalEl = modCard.querySelector('.total-estoque-var');
    if (totalEl) {
        totalEl.value = soma;
    }
}

// Atualizar função bindCalculoEmTodas para nova estrutura
function bindCalculoEmTodas() {
  document.querySelectorAll('.modification-card').forEach(card => {
    bindCalculo(card);
    bindEventosEstoqueTamanhos(card);
    calcularTotalDaVariacao(card);
  });
}

// Atualizar função bindEventosEstoqueTamanhos para nova estrutura
function bindEventosEstoqueTamanhos(modCard) {
    const tamanhosContainer = modCard.querySelector('.tamanhos-container');
    const inputsEstoque = tamanhosContainer.querySelectorAll('.estoque-tamanho');
    
    inputsEstoque.forEach(input => {
        input.addEventListener('input', () => {
            atualizarEstoqueTotalModificacao(modCard);
        });
    });

    const botoesRemover = tamanhosContainer.querySelectorAll('.remover-tamanho');
    botoesRemover.forEach(botao => {
        botao.addEventListener('click', () => {
            setTimeout(() => {
                atualizarEstoqueTotalModificacao(modCard);
            }, 10);
        });
    });

    const botoesAdicionar = tamanhosContainer.querySelectorAll('.adicionar-tamanho');
    botoesAdicionar.forEach(botao => {
        botao.addEventListener('click', () => {
            setTimeout(() => {
                bindEventosEstoqueTamanhos(modCard);
                atualizarEstoqueTotalModificacao(modCard);
            }, 10);
        });
    });

    atualizarEstoqueTotalModificacao(modCard);
}

// Atualizar função atualizarEstoqueTotalModificacao para nova estrutura
function atualizarEstoqueTotalModificacao(modCard) {
    const tamanhosContainer = modCard.querySelector('.tamanhos-container');
    const inputsEstoque = tamanhosContainer.querySelectorAll('.estoque-tamanho');

    let estoqueTotal = 0;
    inputsEstoque.forEach(input => {
        const valor = parseInt(input.value) || 0;
        estoqueTotal += valor;
    });

    const inputEstoqueTotal = modCard.querySelector('input[name="quantidade_estoque[]"]');
    if (inputEstoqueTotal) {
        inputEstoqueTotal.value = estoqueTotal;
    }
    return estoqueTotal;
}

// Inicializar eventos para modificações existentes
function inicializarEventosEstoqueExistentes() {
    document.querySelectorAll('.modification-card').forEach(modCard => {
        bindEventosEstoqueTamanhos(modCard);
    });
}



    // Inicializar eventos de remoção para modificações existentes
    addRemoveModificationEvent();

    // Inicializar eventos para adicionar tamanhos
    addAddSizeEvent();

    // Inicializar eventos para remover tamanhos
    addRemoveSizeEvent();
    bindCalculoEmTodas();
    addAddPadraoSizeEvent();
    bindPadrao();



    // Remover imagem
    document.querySelectorAll('.remove-image').forEach(btn => {
      btn.addEventListener('click', function() {
        const imageId = this.getAttribute('data-id');
        const imageThumb = this.closest('.image-thumb');

        // Criar um campo oculto para marcar a imagem para exclusão
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'imagens_remover[]';
        input.value = imageId;
        document.getElementById('formProduto').appendChild(input);

        // Remover a visualização da imagem
        imageThumb.remove();
      });
    });
  });

  function calcularTotalDaVariacao(modRow) {
    const itens = modRow.querySelectorAll('.tamanhos-container .tamanho-item .estoque-tamanho');
    let soma = 0;
    itens.forEach(inp => {
      const v = parseInt((inp.value || '0'), 10);
      if (!Number.isNaN(v)) soma += v;
    });
    const totalEl = modRow.querySelector('.total-estoque-var');
    if (totalEl) {
      totalEl.value = soma; // readonly: só exibimos a soma
    }
  }

  function bindCalculo(modRow) {
    const attach = (el) => {
      if (el.dataset.boundCalc === '1') return;
      el.dataset.boundCalc = '1';
      ['input', 'change', 'blur'].forEach(evt => {
        el.addEventListener(evt, () => calcularTotalDaVariacao(modRow));
      });
    };

    // Estoques e (se quiser) o texto do tamanho
    modRow.querySelectorAll('.estoque-tamanho, .tamanhos-container input[type="text"]').forEach(attach);

    // Remoção de tamanho recalcula
    modRow.querySelectorAll('.remover-tamanho').forEach(btn => {
      if (btn.dataset.boundCalc === '1') return;
      btn.dataset.boundCalc = '1';
      btn.addEventListener('click', () => {
        setTimeout(() => calcularTotalDaVariacao(modRow), 0);
      });
    });

    // Soma inicial
    calcularTotalDaVariacao(modRow);
  }


  function bindCalculoEmTodas() {
    document.querySelectorAll('.modification-row').forEach(row => bindCalculo(row));
  }

  function calcularTotalPadrao() {
    const itens = document.querySelectorAll('#padrao-container .estoque-tamanho-padrao');
    let soma = 0;
    itens.forEach(inp => {
      const v = parseInt((inp.value || '0'), 10);
      if (!Number.isNaN(v)) soma += v;
    });
    const totalEl = document.getElementById('estoque_padrao');
    if (totalEl) totalEl.value = soma;
  }

  function syncTamanhoPadraoString() {
    const tInputs = document.querySelectorAll('#padrao-container input[name="tamanho_padrao_itens[]"]');
    const parts = [];
    tInputs.forEach(i => {
      const v = (i.value || '').trim();
      if (v) parts.push(v);
    });
    const str = parts.join(',');
    const tField = document.getElementById('tamanho_padrao');
    if (tField) tField.value = str; // mantém compat com telas antigas
  }

  function bindPadrao() {
    const attach = (el) => {
      if (el.dataset.boundPadrao === '1') return;
      el.dataset.boundPadrao = '1';
      ['input', 'change', 'blur'].forEach(evt => {
        el.addEventListener(evt, () => {
          calcularTotalPadrao();
          syncTamanhoPadraoString();
        });
      });
    };

    document
      .querySelectorAll('#padrao-container .estoque-tamanho-padrao, #padrao-container input[name="tamanho_padrao_itens[]"]')
      .forEach(attach);

    // Remover linha
    document.querySelectorAll('#padrao-container .remover-tamanho-padrao').forEach(btn => {
      if (btn.dataset.boundPadrao === '1') return;
      btn.dataset.boundPadrao = '1';
      btn.addEventListener('click', () => {
        const row = btn.closest('.tamanho-padrao-item');
        if (row) row.remove();
        calcularTotalPadrao();
        syncTamanhoPadraoString();
      });
    });

    // Soma inicial
    calcularTotalPadrao();
    syncTamanhoPadraoString();
  }

  function addAddPadraoSizeEvent() {
    const btn = document.getElementById('adicionar-tamanho-padrao');
    if (!btn || btn.dataset.boundPadrao === '1') return;
    btn.dataset.boundPadrao = '1';
    btn.addEventListener('click', () => {
      const tpl = document.getElementById('template-tamanho-padrao').innerHTML;
      const cont = document.getElementById('padrao-container');
      cont.insertAdjacentHTML('beforeend', tpl);
      bindPadrao(); // reatacha listeners e recalcula
    });
  }

  // Função para calcular e atualizar o estoque total de uma modificação
  function atualizarEstoqueTotalModificacao(modRow) {
    const tamanhosContainer = modRow.querySelector('.tamanhos-container');
    const inputsEstoque = tamanhosContainer.querySelectorAll('.estoque-tamanho');

    let estoqueTotal = 0;

    inputsEstoque.forEach(input => {
      const valor = parseInt(input.value) || 0;
      estoqueTotal += valor;
    });

    // Atualiza o campo de estoque total da modificação
    const inputEstoqueTotal = modRow.querySelector('input[name="quantidade_estoque[]"]');
    if (inputEstoqueTotal) {
      inputEstoqueTotal.value = estoqueTotal;
    }

    return estoqueTotal;
  }

  // Função para atualizar o estoque total quando um tamanho é adicionado/removido/alterado
  function bindEventosEstoqueTamanhos(modRow) {
    const tamanhosContainer = modRow.querySelector('.tamanhos-container');

    // Atualizar quando o valor de estoque mudar
    const inputsEstoque = tamanhosContainer.querySelectorAll('.estoque-tamanho');
    inputsEstoque.forEach(input => {
      input.addEventListener('input', () => {
        atualizarEstoqueTotalModificacao(modRow);
      });
    });

    // Atualizar quando um tamanho for removido
    const botoesRemover = tamanhosContainer.querySelectorAll('.remover-tamanho');
    botoesRemover.forEach(botao => {
      botao.addEventListener('click', () => {
        // Usar setTimeout para garantir que o elemento seja removido primeiro
        setTimeout(() => {
          atualizarEstoqueTotalModificacao(modRow);
        }, 10);
      });
    });

    // Atualizar quando um tamanho for adicionado
    const botoesAdicionar = tamanhosContainer.querySelectorAll('.adicionar-tamanho');
    botoesAdicionar.forEach(botao => {
      botao.addEventListener('click', () => {
        // Usar setTimeout para garantir que o elemento seja adicionado primeiro
        setTimeout(() => {
          // Re-bind eventos nos novos inputs
          bindEventosEstoqueTamanhos(modRow);
          atualizarEstoqueTotalModificacao(modRow);
        }, 10);
      });
    });

    // Calcular estoque total inicial
    atualizarEstoqueTotalModificacao(modRow);
  }
</script>
<style>
  /* Grid de miniaturas */
  .image-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
    gap: 12px;
  }

  /* Cartão da miniatura */
  .image-thumb {
    position: relative;
    aspect-ratio: 1 / 1;
    /* mantém quadrado */
    border-radius: 12px;
    overflow: hidden;
    background: #f5f6f8;
    border: 1px solid #eef0f4;
    box-shadow: 0 2px 8px rgba(0, 0, 0, .04);
  }

  /* Botão que contém a imagem (para abrir modal) */
  .thumb-btn {
    display: block;
    padding: 0;
    border: 0;
    background: transparent;
    width: 100%;
    height: 100%;
  }

  .image-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    /* corta bordas para preencher */
    transition: transform .35s ease;
  }

  .image-thumb:hover img {
    transform: scale(1.06);
  }

  /* Remover */
  .remove-image {
    position: absolute;
    top: 6px;
    right: 6px;
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 50%;
    background: rgba(255, 255, 255, .95);
    color: #d11a2a;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 10px rgba(0, 0, 0, .12);
    cursor: pointer;
  }

  .remove-image:hover {
    background: #fff;
  }

  /* Em telas menores, miniaturas um pouco maiores */
  @media (max-width: 576px) {
    .image-grid {
      grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
      gap: 10px;
    }
  }

  .total-estoque-var[readonly] {
    background: #f8f9fa;
    cursor: not-allowed;
  }

  .image-thumb .play-badge {
    position: absolute;
    left: 8px;
    bottom: 8px;
    background: rgba(0, 0, 0, .65);
    color: #fff;
    border-radius: 999px;
    padding: .25rem .5rem;
    font-size: .8rem;
    display: flex;
    align-items: center;
    gap: .35rem;
  }

  .image-thumb .play-badge i {
    font-size: .8rem;
  }
  /* espaçamento entre grupos e melhor leitura */
.row.g-3 > [class^="col"] .form-label { font-weight: 600; }

/* “cartõezinhos” das variações (opcional) */
.modification-row.shadow-sm { border: 1px solid #eef0f4; border-radius: .5rem; position: relative; }
.modification-row .remove-modification{
  position:absolute; top:.5rem; right:.5rem; cursor:pointer; color:#d11a2a;
}

</style>

<?php require_once 'includes/footer.php'; ?>
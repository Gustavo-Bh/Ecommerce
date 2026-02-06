<?php 
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

require_once 'config/database.php';
require_once 'includes/functions.php';
// ==== POLYFILLS/HELPERS LOCAIS (evitam HTTP 500) ====

// 1) Se o PHP não tiver mbstring habilitada, caímos no strtolower
if (!function_exists('mb_strtolower')) {
  function mb_strtolower($str, $enc = null) { return strtolower($str); }
}

// 2) Se as funções de desconto não existirem no includes/functions.php,
//    definimos versões locais para a página não quebrar.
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

if (!function_exists('aplicarDesc')) {
  function aplicarDesc(float $valor, float $pct): float {
    $v = $valor * (1 - ($pct/100));
    return round(max($v, 0), 2);
  }
}


// Obter ID do produto
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id <= 0) {
    header('Location: catalogo.php');
    exit;
}

// Buscar dados do produto
$stmt = $pdo->prepare("
    SELECT p.*, COUNT(pi.id) as total_imagens 
    FROM produtos p
    LEFT JOIN produto_imagens pi ON p.id = pi.produto_id
    WHERE p.id = :id
    GROUP BY p.id
");


$stmt->bindParam(':id', $id, PDO::PARAM_INT);
$stmt->execute();
$produto = $stmt->fetch();

if (!$produto) {
    header('Location: catalogo.php');
    exit;
}

// Buscar imagens do produto
$stmt_imagens = $pdo->prepare("
    SELECT * FROM produto_imagens 
    WHERE produto_id = :produto_id 
    ORDER BY ordem ASC
");
$stmt_imagens->bindParam(':produto_id', $id, PDO::PARAM_INT);
$stmt_imagens->execute();
$imagens = $stmt_imagens->fetchAll();

// Buscar modificações do produto
$stmt_modificacoes = $pdo->prepare("
    SELECT * FROM produto_modificacoes
    WHERE produto_id = :produto_id AND ativo = 1
");


$stmt_modificacoes->bindParam(':produto_id', $id, PDO::PARAM_INT);
$stmt_modificacoes->execute();
$modificacoes = $stmt_modificacoes->fetchAll();

// ------ COMBOS (cor + tamanho + material) usando SOMENTE tabelas existentes ------
// fontes: produto_modificacoes (+ produto_mod_tamanhos), e preço vem de produtos.preco

$combos = [];

$sqlCombos = "
  SELECT
    pm.id AS modificacao_id,
    NULLIF(TRIM(pm.cor),'') AS cor,
    NULLIF(TRIM(pm.material),'') AS material,
    COALESCE(NULLIF(TRIM(pmt.tamanho),''), NULLIF(TRIM(pm.tamanho),''), '') AS tamanho,
    CASE
      WHEN pmt.id IS NOT NULL THEN GREATEST(COALESCE(pmt.estoque,0),0)
      ELSE GREATEST(COALESCE(pm.quantidade_estoque,0),0)
    END AS estoque,
    p.preco AS preco
  FROM produto_modificacoes pm
  JOIN produtos p ON p.id = pm.produto_id
  LEFT JOIN produto_mod_tamanhos pmt ON pmt.modificacao_id = pm.id
  WHERE pm.produto_id = :pid
    AND pm.ativo = 1
  ORDER BY pm.id ASC, tamanho ASC
";
$st = $pdo->prepare($sqlCombos);
$st->execute([':pid' => $id]);
$combos = $st->fetchAll(PDO::FETCH_ASSOC);

// Se não houver modificações ativas, cria um "Único" (modificacao_id = 0 para bater com carrinho_itens DEFAULT 0)
if (empty($combos)) {
  $combos[] = [
    'modificacao_id' => 0,
    'cor'            => null,
    'material'       => null,
    'tamanho'        => '',
    'estoque'        => null, // sem controle
    'preco'          => (float)$produto['preco'],
  ];
}


/** 3) Fallback legado (apenas se TUDO vier vazio) */
if (empty($combos) && !empty($modificacoes)) {
  foreach ($modificacoes as $mod) {
    $cor      = trim((string)($mod['cor'] ?? '')) ?: null;
    $material = trim((string)($mod['material'] ?? '')) ?: ($produto['material_padrao'] ?? null);
    $tamanhoS = trim((string)($mod['tamanho'] ?? ''));
    $precoVar = isset($mod['preco_venda']) && $mod['preco_venda'] !== null
                  ? (float)$mod['preco_venda'] : (float)$produto['preco'];
    $estoqueVar = (int)($mod['quantidade_estoque'] ?? 0);

    $listaTamanhos = $tamanhoS !== '' ? array_map('trim', explode(',', $tamanhoS)) : [''];
    foreach ($listaTamanhos as $tz) {
      $combos[] = [
        'cor'            => $cor,
        'tamanho'        => $tz, // '' = Único
        'material'       => $material ?: null,
        'estoque'        => max(0, $estoqueVar),
        'preco'          => $precoVar,
        'modificacao_id' => (int)$mod['id'],
      ];
    }
  }
}

  // Padrão legado (sem tabela filha)
  if (!empty($produto)) {
    $tamanhosPadrao = array_filter(array_map('trim', explode(',', (string)($produto['tamanho_padrao'] ?? ''))));
    if (empty($tamanhosPadrao)) { $tamanhosPadrao = ['Único']; }
    foreach ($tamanhosPadrao as $tz) {
      $combos[] = [
        'cor'            => null,
        'tamanho'        => $tz,
        'material'       => ($produto['material_padrao'] ?? null) ?: null,
        'estoque'        => (int)($produto['estoque_padrao'] ?? 0),
        'preco'          => (float)$produto['preco'],
        'modificacao_id' => null,
      ];
    }
  }



// -------- Padrões vindos da URL (igual ao modal com dataset), se desejar --------
// -------- Padrões vindos da URL (opcionais) --------
$def_color    = (isset($_GET['def_color'])    && $_GET['def_color']    !== '') ? trim($_GET['def_color'])    : null;
$def_size     = (isset($_GET['def_size'])     && $_GET['def_size']     !== '') ? trim($_GET['def_size'])     : null;
$def_material = (isset($_GET['def_material']) && $_GET['def_material'] !== '') ? trim($_GET['def_material']) : null;


// Título da página
$titulo_pagina = $produto['nome'];
// -------- Produtos relacionados por TAG (>=1 tag em comum) --------
$relacionados = [];
$tags_raw = (string)($produto['tags'] ?? '');
$tagList = array_values(array_unique(array_filter(array_map('trim', explode(',', $tags_raw)))));

// só busca se o produto tiver tags
if (!empty($tagList)) {
    // normaliza as tags do produto para lower-case
    $tagListLower = array_map(fn($t) => mb_strtolower($t, 'UTF-8'), $tagList);

    // Monta cláusulas OR com normalização de espaços ao redor das vírgulas.
    // A expressão REPLACE(REPLACE(LOWER(p.tags), ', ', ','), ' ,', ',') remove espaços antes/depois da vírgula.
    $ors = [];
    $params = [':idAtual' => $id];
    foreach ($tagListLower as $i => $tg) {
        $ors[] = "CONCAT(',', REPLACE(REPLACE(LOWER(p.tags), ', ', ','), ' ,', ','), ',') LIKE :tg{$i}";
        $params[":tg{$i}"] = "%," . $tg . ",%";
    }

    // Você pode ordenar por relevância simples (quantidade de matches) e depois por vendas/nome
    // Para isso calculo um "match_count" somando os acertos de cada tag.
    $sumParts = [];
    foreach ($tagListLower as $i => $tg) {
        $sumParts[] = " (CONCAT(',', REPLACE(REPLACE(LOWER(p.tags), ', ', ','), ' ,', ','), ',') LIKE :tg{$i}) ";
    }
    $matchCountSQL = implode(' + ', $sumParts);

    $sql = "
        SELECT
            p.*,
            ($matchCountSQL) AS match_count,
            (
                SELECT pi.imagem_url
                FROM produto_imagens pi
                WHERE pi.produto_id = p.id
                ORDER BY pi.ordem ASC
                LIMIT 1
            ) AS imagem_capa
        FROM produtos p
        WHERE p.id <> :idAtual
          AND p.tags IS NOT NULL
          AND (" . implode(" OR ", $ors) . ")
        ORDER BY match_count DESC, p.quantidade_vendas DESC, p.nome ASC
        LIMIT 12
    ";

    $stmt_rel = $pdo->prepare($sql);
    foreach ($params as $k => $v) { $stmt_rel->bindValue($k, $v); }
    $stmt_rel->execute();
    $relacionados = $stmt_rel->fetchAll(PDO::FETCH_ASSOC);
}
// === DESCONTO ATIVO (usa as helpers que já colocamos no carrinho/includes) ===
// Se ainda não tiver em includes/functions.php, pode colar as 2 funçõezinhas lá:
// getDescontoAtivo($pdo) e aplicarDesc($valor, $pct)

$descRow = function_exists('getDescontoAtivo') ? getDescontoAtivo($pdo) : null;
$DESC_PCT  = $descRow ? (float)$descRow['percentual'] : 0.0;
$DESC_NOME = $descRow['nome'] ?? null;

// === Escolher a combinação inicial para precificar a página ===
// Regra: tenta casar (cor,tamanho) vindos da URL/padrão; se não conseguir,
// pega a 1ª com estoque >0; senão a 1ª da lista.
// === Escolher a combinação inicial para precificar a página ===
$comboInicial = null;

// 1) tenta casar os defaults (se vierem na URL)
if ($def_color !== null || $def_size !== null || $def_material !== null) {
  foreach ($combos as $c) {
    $okCor  = ($def_color    === null) || (strcasecmp((string)($c['cor'] ?? ''), (string)$def_color) === 0);
    $okTam  = ($def_size     === null) || (strcasecmp((string)($c['tamanho'] ?? ''), (string)$def_size) === 0);
    $okMat  = ($def_material === null) || (strcasecmp((string)($c['material'] ?? ''), (string)$def_material) === 0);
    if ($okCor && $okTam && $okMat) { $comboInicial = $c; break; }
  }
}

// 2) senão, pega a 1ª com estoque > 0
if (!$comboInicial) {
  foreach ($combos as $c) {
    if ($c['estoque'] === null) { $comboInicial = $c; break; }
    if ((int)$c['estoque'] > 0) { $comboInicial = $c; break; }
  }
}

// 3) fallback final
if (!$comboInicial) $comboInicial = $combos[0];

// se não veio def_* na URL, usa o combo inicial como default
$def_color    = $def_color    ?? ($comboInicial['cor'] ?? null);
$def_size     = $def_size     ?? ($comboInicial['tamanho'] ?? null);
$def_material = $def_material ?? ($comboInicial['material'] ?? null);


// preço inicial
$precoBaseInicial  = $comboInicial ? (float)$comboInicial['preco'] : (float)$produto['preco'];
$precoFinalInicial = $DESC_PCT > 0 ? aplicarDesc($precoBaseInicial, $DESC_PCT) : $precoBaseInicial;

// Incluir cabeçalho
require_once 'includes/header.php';
?>

<!-- Estilos personalizados para a página de produto -->
<style>
    /* Estilos gerais */
    .produto-container {
        background-color: #fff;
        border-radius: 16px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
        overflow: hidden;
    }
    
    /* Breadcrumb personalizado */
    .custom-breadcrumb {
        background-color: transparent;
        padding: 0;
        margin-bottom: 1.5rem;
        font-size: 0.9rem;
    }
    
    .custom-breadcrumb .breadcrumb-item a {
        color: #6c757d;
        text-decoration: none;
        transition: color 0.2s;
    }
    
    .custom-breadcrumb .breadcrumb-item a:hover {
        color: #7952b3;
    }
    
    .custom-breadcrumb .breadcrumb-item.active {
        color: #343a40;
        font-weight: 500;
    }
    
    .custom-breadcrumb .breadcrumb-item + .breadcrumb-item::before {
        content: "›";
        color: #adb5bd;
    }
    
    /* Galeria de imagens */
    .produto-galeria {
        position: relative;
    }
    
    .produto-imagem-principal {
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        background-color: #f8f9fa;
        position: relative;
        aspect-ratio: 1/1;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .produto-imagem-principal img {
        max-height: 100%;
        max-width: 100%;
        object-fit: contain;
        transition: transform 0.3s ease;
    }
    
    .produto-imagem-principal:hover img {
        transform: scale(1.03);
    }
    
    .produto-miniaturas {
        margin-top: 1rem;
        gap: 10px;
    }
    
    .miniatura {
        width: 80px;
        height: 80px;
        border-radius: 8px;
        overflow: hidden;
        cursor: pointer;
        border: 2px solid transparent;
        transition: all 0.2s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: #f8f9fa;
    }
    
    .miniatura img {
        max-height: 100%;
        max-width: 100%;
        object-fit: contain;
    }
    
    .miniatura:hover {
        border-color: #ced4da;
    }
    
    .miniatura.active {
        border-color: #7952b3;
    }
    
    /* Informações do produto */
    .produto-titulo {
        font-size: 2.2rem;
        font-weight: 700;
        margin-bottom: 1rem;
        color: #212529;
    }
    
    .produto-preco {
        font-size: 2rem;
        font-weight: 700;
        color: #7952b3;
        margin-bottom: 0.25rem;
    }
    
    .produto-parcelas {
        color: #6c757d;
        font-size: 0.95rem;
    }
    
    .produto-descricao {
        background-color: #f8f9fa;
        padding: 1.5rem;
        border-radius: 12px;
        margin: 1.5rem 0;
    }
    
    .produto-descricao h5 {
        font-weight: 600;
        margin-bottom: 0.75rem;
        color: #343a40;
    }
    
    .produto-descricao p {
        color: #495057;
        line-height: 1.6;
        margin-bottom: 0;
    }
    
    /* Opções de produto */
    .opcoes-titulo {
        font-size: 1.1rem;
        font-weight: 600;
        margin-bottom: 0.75rem;
        color: #343a40;
    }
    
    .opcao-cor {
        display: inline-block;
        margin-right: 10px;
        margin-bottom: 10px;
    }
    
    .opcao-cor input[type="radio"] {
        display: none;
    }
    
    .opcao-cor label {
        display: inline-block;
        padding: 8px 16px;
        border-radius: 30px;
        background-color: #f8f9fa;
        border: 2px solid #e9ecef;
        cursor: pointer;
        font-weight: 500;
        transition: all 0.2s ease;
    }
    
    .opcao-cor input[type="radio"]:checked + label {
        background-color: #7952b3;
        color: white;
        border-color: #7952b3;
    }
    
    .opcao-tamanho {
        display: inline-block;
        margin-right: 10px;
        margin-bottom: 10px;
    }
    
    .opcao-tamanho input[type="radio"] {
        display: none;
    }
    
    .opcao-tamanho label {
        display: inline-block;
        min-width: 45px;
        padding: 8px 12px;
        text-align: center;
        border-radius: 8px;
        background-color: #f8f9fa;
        border: 2px solid #e9ecef;
        cursor: pointer;
        font-weight: 500;
        transition: all 0.2s ease;
    }
    
    .opcao-tamanho input[type="radio"]:checked + label {
        background-color: #7952b3;
        color: white;
        border-color: #7952b3;
    }
    
    .opcao-tamanho input[type="radio"]:disabled + label {
        background-color: #e9ecef;
        color: #adb5bd;
      
        border-color: #dee2e6;
    }
    
    /* Quantidade */
    .quantidade-container {
        display: flex;
        align-items: center;
        max-width: 150px;
        border-radius: 8px;
        overflow: hidden;
        border: 2px solid #e9ecef;
    }
    
    .quantidade-btn {
        width: 40px;
        height: 40px;
        background-color: #f8f9fa;
        border: none;
        font-size: 1.2rem;
        font-weight: 600;
        color: #495057;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .quantidade-btn:hover {
        background-color: #e9ecef;
    }
    
    .quantidade-input {
        width: 70px;
        height: 40px;
        border: none;
        text-align: center;
        font-weight: 600;
        color: #343a40;
    }
    
    .quantidade-input:focus {
        outline: none;
    }
    
    /* Botões de ação */
    .btn-purple {
        background-color: #7952b3;
        border-color: #7952b3;
        color: white;
        font-weight: 600;
        padding: 12px 24px;
        border-radius: 8px;
        transition: all 0.2s ease;
    }
    
    .btn-purple:hover {
        background-color: #6741a2;
        border-color: #6741a2;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(121, 82, 179, 0.2);
    }
    
    .btn-outline-purple {
        background-color: transparent;
        border-color: #7952b3;
        color: #7952b3;
        font-weight: 600;
        padding: 12px 24px;
        border-radius: 8px;
        transition: all 0.2s ease;
    }
    
    .btn-outline-purple:hover {
        background-color: #7952b3;
        color: white;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(121, 82, 179, 0.2);
    }
    
    /* Tags */
    .produto-tags {
        margin-top: 2rem;
    }
    
    .produto-tags h5 {
        font-weight: 600;
        margin-bottom: 0.75rem;
        color: #343a40;
    }
    
    .tag-badge {
        display: inline-block;
        padding: 6px 12px;
        background-color: #f8f9fa;
        color: #495057;
        border-radius: 30px;
        font-size: 0.85rem;
        margin-right: 8px;
        margin-bottom: 8px;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    
    .tag-badge:hover {
        background-color: #e9ecef;
        color: #212529;
        transform: translateY(-2px);
    }
    
    /* Produto sem imagem */
    .produto-sem-imagem {
        height: 400px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: #f8f9fa;
        color: #adb5bd;
    }
    
    /* Responsividade */
    @media (max-width: 991.98px) {
        .produto-titulo {
            font-size: 1.8rem;
        }
        
        .produto-preco {
            font-size: 1.6rem;
        }
    }
    
    @media (max-width: 767.98px) {
        .produto-container {
            border-radius: 0;
            box-shadow: none;
        }
        
        .produto-imagem-principal {
            border-radius: 8px;
        }
        
        .miniatura {
            width: 60px;
            height: 60px;
        }
    }
  .opcao-cor label.disabled,
.opcao-tamanho label.disabled {
  opacity: .45;
  /* NADA de pointer-events: none */
}
.miniatura .thumb-btn{
  display:block; width:100%; height:100%; padding:0; border:0; background:transparent;
}
.miniatura video, .miniatura img{ width:100%; height:100%; object-fit:cover; }

.breadcrumb-bar{
    display:flex; 
    justify-content:space-between; 
    align-items:center; 
    gap:.75rem; 
    margin-bottom:1.5rem;
    flex-wrap:wrap; /* empilha no mobile */
  }
  .breadcrumb-bar .btn-voltarcatalogo{
    font-weight:600;
    border-radius:8px;
    padding:8px 14px;
  }
  @media (max-width: 575.98px){
    .breadcrumb-bar .btn-voltarcatalogo{
      width:100%;
      justify-content:center;
    }
  }


</style>

<div class="container py-5">
   <div class="breadcrumb-bar">
  <nav aria-label="breadcrumb" class="custom-breadcrumb m-0 p-0">
    <ol class="breadcrumb m-0">
      <li class="breadcrumb-item"><a href="index.php">Home</a></li>
      <li class="breadcrumb-item"><a href="catalogo.php">Catálogo</a></li>
      <li class="breadcrumb-item">
        <a href="catalogo.php?tipo=<?php echo urlencode($produto['tipo']); ?>">
          <?php echo htmlspecialchars($produto['tipo']); ?>
        </a>
      </li>
      <li class="breadcrumb-item active" aria-current="page"><?php echo htmlspecialchars($produto['nome']); ?></li>
    </ol>
  </nav>

  <a
    href="https://amoramora.com.br/catalogo.php"
    class="btn btn-outline-purple btn-voltarcatalogo d-inline-flex align-items-center"
    aria-label="Voltar ao Catálogo"
  >
    <i class="fas fa-arrow-left me-2"></i>
    <span>Voltar ao Catálogo</span>
  </a>
</div>


    <div class="produto-container p-3 p-md-4 p-lg-5">
        <div class="row g-4 g-lg-5">
            <!-- Galeria de Imagens -->
            <div class="col-lg-6 mb-4">
                <?php if (!empty($imagens)): ?>
                    <div class="produto-galeria">
                       <div class="produto-imagem-principal" id="midia-principal">
  <?php
    $firstUrl = $imagens[0]['imagem_url'] ?? '';
    $isVideoFirst = preg_match('~\.(mp4|webm|ogg|mov|m4v)$~i', $firstUrl);
  ?>
  <?php if ($isVideoFirst): ?>
    <video id="midia-principal-el"
           src="<?= htmlspecialchars($firstUrl) ?>"
           controls playsinline preload="metadata"
           style="max-width:100%;max-height:100%;object-fit:contain"></video>
  <?php else: ?>
    <img id="midia-principal-el"
         src="<?= htmlspecialchars($firstUrl) ?>"
         alt="<?= htmlspecialchars($produto['nome']) ?>"
         style="max-width:100%;max-height:100%;object-fit:contain">
  <?php endif; ?>
</div>

                        <?php if (count($imagens) > 1): ?>
                            <div class="produto-miniaturas d-flex flex-wrap">
                               <?php foreach ($imagens as $index => $imagem):
  $url = (string)$imagem['imagem_url'];
  $isVideo = preg_match('~\.(mp4|webm|ogg|mov|m4v)$~i', $url);
?>
  <div class="miniatura <?= $index === 0 ? 'active' : '' ?>" data-index="<?= $index; ?>">
    <button type="button"
            class="thumb-btn"
            onclick="trocarMidia('<?= htmlspecialchars($url, ENT_QUOTES) ?>', <?= (int)$index ?>)">
      <?php if ($isVideo): ?>
        <video src="<?= htmlspecialchars($url) ?>" muted playsinline preload="metadata"
               style="width:100%;height:100%;object-fit:cover;"></video>
        <span class="play-badge"><i class="fas fa-play"></i></span>
      <?php else: ?>
        <img src="<?= htmlspecialchars($url) ?>" alt="Miniatura <?= $index+1 ?>">
      <?php endif; ?>
    </button>
  </div>
<?php endforeach; ?>

                            </div>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="produto-sem-imagem">
                        <p>Imagem não disponível</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Informações do Produto -->
            <div class="col-lg-6">
                <h1 class="produto-titulo"><?php echo $produto['nome']; ?></h1>
                
                <div class="mb-4" 
     id="bloco-preco" 
     data-desc-pct="<?= number_format($DESC_PCT, 2, '.', '') ?>" 
     data-desc-nome="<?= htmlspecialchars($DESC_NOME ?? '') ?>">
  <?php if ($DESC_PCT > 0): ?>
    <div class="mb-1">
      <span class="badge bg-success">
        <?= htmlspecialchars($DESC_NOME ?? 'Desconto') ?> · −<?= (int)round($DESC_PCT) ?>%
      </span>
    </div>
    <div>
      <span id="preco-original" 
            style="text-decoration:line-through;color:#6c757d;margin-right:8px;">
        R$ <?= number_format($precoBaseInicial, 2, ',', '.') ?>
      </span>
      <h2 class="produto-preco d-inline" id="preco-final">
        R$ <?= number_format($precoFinalInicial, 2, ',', '.') ?>
      </h2>
    </div>
  <?php else: ?>
    <h2 class="produto-preco" id="preco-final">
      R$ <?= number_format($precoFinalInicial, 2, ',', '.') ?>
    </h2>
  <?php endif; ?>
  
</div>

                
              
                
               <form id="form-produto" action="carrinho.php" method="post">
    <input type="hidden" name="acao" value="adicionar">
    <input type="hidden" name="produto_id" value="<?php echo $produto['id']; ?>">
<input type="hidden" name="modificacao_id" id="modificacao_id" value="0">

    <input type="hidden" name="tamanho" id="tamanho_hidden" value="">
    <input type="hidden" name="material_selecionado" id="material_selecionado" value="">

                    
                 <div class="mb-4">
  <h5 class="opcoes-titulo">Cor</h5>
  <div class="d-flex flex-wrap" id="opcoes-cor"></div>
</div>

<div class="mb-4" id="container-material-info">
  <h5 class="opcoes-titulo mb-1">Material</h5>
  <div class="border rounded px-3 py-2" id="material-info-box">
    <span id="material-info-text">—</span>
  </div>
</div>

                    
                    <div class="mb-4" id="container-tamanhos">
                        <h5 class="opcoes-titulo">Tamanho</h5>
                        <div class="d-flex flex-wrap" id="opcoes-tamanho">
                            <!-- Os tamanhos serão carregados dinamicamente via JavaScript -->
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <h5 class="opcoes-titulo">Quantidade</h5>
                        <div class="quantidade-container">
                            <button type="button" class="quantidade-btn" onclick="diminuirQuantidade()">-</button>
                            <input type="number" class="quantidade-input" id="quantidade" name="quantidade" value="1" min="1" max="10">
                            <button type="button" class="quantidade-btn" onclick="aumentarQuantidade()">+</button>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-3 mt-4">
                        <button type="submit" class="btn btn-purple">
                            <i class="fas fa-shopping-cart me-2"></i> Adicionar ao Carrinho
                        </button>
                        
                    </div>
                </form>
                
                <?php if (!empty($produto['tags'])): ?>
                    <div class="produto-tags">
                        <h5>Tags</h5>
                        <div class="d-flex flex-wrap">
                            <?php foreach (explode(',', $produto['tags']) as $tag): ?>
                                <a href="catalogo.php?tag=<?php echo urlencode(trim($tag)); ?>" class="tag-badge"><?php echo trim($tag); ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                  <?php if (!empty($produto['descricao'])): ?>
                    <div class="produto-descricao">
                        <h5>Descrição</h5>
                        <p><?php echo nl2br($produto['descricao']); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php if (!empty($relacionados)): ?>
<style>
  .relacionados-wrap { margin-top: 2rem; }
  .relacionados-title { font-weight: 700; margin-bottom: 1rem; }
  .card-prod-rel {
    border: 1px solid #eee; border-radius: 12px; overflow: hidden;
    transition: transform .2s ease, box-shadow .2s ease; background: #fff;
    display: block; text-decoration: none; color: inherit;
  }
  .card-prod-rel:hover {
    transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,.08);
  }
  .card-prod-rel .thumb {
    aspect-ratio: 1/1; background: #f8f9fa;
    display: flex; align-items: center; justify-content: center; overflow: hidden;
  }
  .card-prod-rel img { max-width: 100%; max-height: 100%; object-fit: contain; }
  .card-prod-rel .body { padding: .75rem .75rem 1rem; }
  .card-prod-rel h6 { margin: 0 0 .25rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .card-prod-rel .preco { font-weight: 700; }
  .card-prod-rel .tags { font-size: .8rem; color: #6c757d; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  @media (max-width: 767.98px){
    .relacionados-title { font-size: 1.25rem; }
  }
</style>

<div class="container relacionados-wrap">
  <h3 class="relacionados-title">Produtos Relacionados</h3>
  <div class="row g-3 g-md-4">
    <?php foreach ($relacionados as $r): ?>
      <div class="col-6 col-md-4 col-lg-3">
        <a class="card-prod-rel h-100" href="produto.php?id=<?php echo (int)$r['id']; ?>">
          <div class="thumb">
            <?php if (!empty($r['imagem_capa'])): ?>
              <img src="<?php echo htmlspecialchars($r['imagem_capa']); ?>" alt="<?php echo htmlspecialchars($r['nome']); ?>">
            <?php else: ?>
              <span class="text-muted small">Sem imagem</span>
            <?php endif; ?>
          </div>
          <div class="body">
            <h6 title="<?php echo htmlspecialchars($r['nome']); ?>"><?php echo htmlspecialchars($r['nome']); ?></h6>
            <div class="preco">R$ <?php echo number_format((float)$r['preco'], 2, ',', '.'); ?></div>
            <?php if (!empty($r['tags'])):
              $tagsPreview = implode(', ', array_slice(array_map('trim', explode(',', $r['tags'])), 0, 3));
            ?>
              <div class="tags"><?php echo htmlspecialchars($tagsPreview); ?></div>
            <?php endif; ?>
          </div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

</div>
<script>
// ====== Dados do PHP (seguro) ======
let COMBOS = <?php echo json_encode($combos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

// normaliza: cor null, tamanho '' (Único), estoque/preco numéricos
COMBOS = (Array.isArray(COMBOS) ? COMBOS : []).map(c => ({
  modificacao_id: (c.modificacao_id === null || c.modificacao_id === '' ? null : Number(c.modificacao_id)),
  cor: (c.cor === null || String(c.cor).trim() === '' ? null : String(c.cor).trim()),
  tamanho: (c.tamanho === null ? '' : String(c.tamanho).trim()), // '' = Único
  material: (c.material === null || String(c.material).trim() === '' ? null : String(c.material).trim()),
  estoque: Math.max(0, parseInt(c.estoque || 0, 10) || 0),
  preco: Number(c.preco || 0) || 0
}));

const DEF_COLOR    = <?php echo json_encode($def_color, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
const DEF_SIZE     = <?php echo json_encode($def_size, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

const DEF_COLOR_N = (DEF_COLOR && String(DEF_COLOR).trim()) ? String(DEF_COLOR).trim() : null;
const DEF_SIZE_N  = (DEF_SIZE ? String(DEF_SIZE).split(',').map(s=>s.trim()).filter(Boolean)[0] : null) || null;

let SELECTED = { color: null, size: '', material: null, combo: null };

const esc = s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

function setHidden(id, val){
  const el = document.getElementById(id);
  if (el) el.value = (val === null || val === undefined) ? '' : String(val);
}

function sumStock(filterFn){
  return COMBOS.filter(filterFn).reduce((acc,c)=>acc + (c.estoque||0), 0);
}

function unique(arr){
  return [...new Set(arr)];
}

// ====== FIX: CORES ÚNICAS (não repetir PRETO) ======
function norm(v){ return String(v ?? '').trim().toLowerCase(); }

function getColorsUnique(){
  // Retorna cores únicas (mantém o texto original do 1º que aparecer)
  const map = new Map(); // key: norm(cor) -> {cor, stock}
  for (const c of COMBOS){
    if (c.cor === null) continue;
    const k = norm(c.cor);
    if (!k) continue;

    const hasStock = (c.estoque || 0) > 0;
    if (!map.has(k)) {
      map.set(k, { cor: c.cor, stock: hasStock ? 1 : 0 });
    } else if (hasStock) {
      map.get(k).stock = 1;
    }
  }
  return [...map.values()].sort((a,b)=>a.cor.localeCompare(b.cor,'pt-BR',{sensitivity:'base'}));
}

function getSizesForColor(color){
  // tamanhos existentes para a cor (inclui estoque 0 para render; a gente desabilita)
  return unique(
    COMBOS
      .filter(c => (c.cor === color))
      .map(c => c.tamanho)
  );
}

function pickPreferredCombo(list){
  if (!list.length) return null;
  // estoque > 0 primeiro, depois menor preço
  return [...list].sort((a,b)=>{
    const sa = a.estoque > 0 ? 0 : 1;
    const sb = b.estoque > 0 ? 0 : 1;
    if (sa !== sb) return sa - sb;
    return (a.preco || 0) - (b.preco || 0);
  })[0];
}

function updateMaterial(text){
  const el = document.getElementById('material-info-text');
  if (el) el.textContent = (text && String(text).trim() !== '') ? text : '—';
}

function updatePrice(base){
  const blk = document.getElementById('bloco-preco');
  const pct = blk ? parseFloat(blk.dataset.descPct || '0') : 0;

  const final = pct > 0 ? +(base * (1 - pct/100)).toFixed(2) : +base.toFixed(2);
  const fmt = (n) => n.toLocaleString('pt-BR', { style:'currency', currency:'BRL' });

  const elFinal = document.getElementById('preco-final');
  let elOrig = document.getElementById('preco-original');

  if (pct > 0) {
    if (!elOrig && elFinal) {
      const span = document.createElement('span');
      span.id = 'preco-original';
      span.style.textDecoration = 'line-through';
      span.style.color = '#6c757d';
      span.style.marginRight = '8px';
      elFinal.parentNode.insertBefore(span, elFinal);
      elOrig = span;
    }
    if (elOrig) elOrig.textContent = fmt(base);
    if (elFinal) elFinal.textContent = fmt(final);
  } else {
    if (elOrig && elOrig.parentNode) elOrig.parentNode.removeChild(elOrig);
    if (elFinal) elFinal.textContent = fmt(final);
  }
}

function updateQtyLimit(stock){
  const qty = document.getElementById('quantidade');
  if (!qty) return;

  if (stock > 0) {
    qty.max = String(stock);
    qty.title = `Estoque disponível: ${stock} unidade(s)`;
    if ((parseInt(qty.value||'1',10)||1) > stock) qty.value = String(stock);
  } else {
    qty.max = '1';
    qty.title = 'Sem estoque';
    qty.value = '1';
  }

  // desabilita submit se sem estoque
  const btn = document.querySelector('#form-produto button[type="submit"]');
  if (btn) btn.disabled = !(stock > 0);
}

function setCombo(combo){
  SELECTED.combo = combo;

  if (!combo) {
    setHidden('modificacao_id', '0');
    setHidden('tamanho_hidden', '');
    setHidden('material_selecionado', '');
    updateMaterial('—');
    updatePrice(0);
    updateQtyLimit(0);
    return;
  }

  // material
  SELECTED.material = combo.material || null;
  updateMaterial(SELECTED.material || '—');

  setHidden('modificacao_id', combo.modificacao_id ? String(combo.modificacao_id) : '0');
  setHidden('tamanho_hidden', combo.tamanho || '');
  setHidden('material_selecionado', SELECTED.material || '');

  updatePrice(Number(combo.preco || 0));
  updateQtyLimit(Number(combo.estoque || 0));
}

function renderColors(){
  const wrap = document.getElementById('opcoes-cor');
  if (!wrap) return;

  // FIX: lista única
  const items = getColorsUnique();

  if (items.length === 0) {
    const label = DEF_COLOR_N || 'Padrão';
    wrap.innerHTML = `<span class="badge bg-light text-dark" title="Cor">${esc(label)}</span>`;
    SELECTED.color = null;
    return;
  }

  wrap.innerHTML = items.map(it => {
    const value = it.cor;                 // sempre cor real (não null)
    const text  = it.cor;
    const disabled = it.stock <= 0;

    const id = `cor-${norm(text).replace(/\s+/g,'_')}`;
    return `
      <div class="opcao-cor">
        <input type="radio" name="cor" id="${id}" value="${esc(value)}" ${disabled ? 'disabled' : ''}>
        <label for="${id}" class="${disabled ? 'disabled' : ''}">${esc(text)}</label>
      </div>
    `;
  }).join('');
}

function renderSizesForSelectedColor(){
  const wrap = document.getElementById('opcoes-tamanho');
  if (!wrap) return;

  if (SELECTED.color === null) {
    wrap.innerHTML = `<span class="text-muted small">Sem tamanhos disponíveis</span>`;
    SELECTED.size = '';
    return;
  }

  const sizes = getSizesForColor(SELECTED.color);
  if (!sizes.length) {
    wrap.innerHTML = `<span class="text-muted small">Sem tamanhos disponíveis</span>`;
    SELECTED.size = '';
    return;
  }

  wrap.innerHTML = sizes.map(sz => {
    const display = (sz === '' ? 'Único' : sz);
    const stock = sumStock(c => c.cor === SELECTED.color && c.tamanho === sz);
    const disabled = stock <= 0;

    const id = `tamanho-${String(display).replace(/\s+/g,'_')}`;
    return `
      <div class="opcao-tamanho">
        <input type="radio" name="tamanho" id="${id}" value="${esc(sz)}" ${disabled ? 'disabled' : ''}>
        <label for="${id}" class="${disabled ? 'disabled' : ''}">${esc(display)}</label>
      </div>
    `;
  }).join('');
}

function chooseInitialSelection(){
  // cor inicial
  const items = getColorsUnique();
  if (items.length === 0) {
    SELECTED.color = null;
  } else {
    const prefer = (DEF_COLOR_N && items.some(it => it.cor === DEF_COLOR_N)) ? DEF_COLOR_N : null;
    const firstWithStock = items.find(it => it.stock > 0)?.cor || items[0].cor;
    SELECTED.color = (prefer && sumStock(x => x.cor === prefer) > 0) ? prefer : firstWithStock;
  }

  renderSizesForSelectedColor();

  const sizes = getSizesForColor(SELECTED.color);
  const sizePrefer = (DEF_SIZE_N !== null) ? DEF_SIZE_N : null;
  const sizeWithStock = sizes.find(sz =>
    sumStock(c => c.cor === SELECTED.color && c.tamanho === sz) > 0
  );

  SELECTED.size = (sizePrefer !== null && sumStock(c => c.cor === SELECTED.color && c.tamanho === sizePrefer) > 0)
    ? sizePrefer
    : (sizeWithStock ?? (sizes[0] ?? ''));

  // marca radios
  const corWrap = document.getElementById('opcoes-cor');
  if (corWrap) {
    const r = corWrap.querySelector(`input[name="cor"][value="${CSS.escape(SELECTED.color)}"]`);
    if (r) r.checked = true;
  }

  const sizeWrap = document.getElementById('opcoes-tamanho');
  if (sizeWrap) {
    const r = sizeWrap.querySelector(`input[name="tamanho"][value="${CSS.escape(SELECTED.size)}"]`);
    if (r) r.checked = true;
  }

  applyCombo();
}

function applyCombo(){
  const list = COMBOS.filter(c =>
    c.cor === SELECTED.color &&
    c.tamanho === SELECTED.size
  );

  const inStock = list.filter(c => c.estoque > 0);
  const combo = pickPreferredCombo(inStock.length ? inStock : list);

  setCombo(combo);
}

document.addEventListener('DOMContentLoaded', () => {
  renderColors();
  chooseInitialSelection();

  document.getElementById('opcoes-cor')?.addEventListener('change', (e) => {
    if (!(e.target && e.target.name === 'cor')) return;

    const v = e.target.value;
    SELECTED.color = (v === '' ? null : v);

    renderSizesForSelectedColor();

    const sizes = getSizesForColor(SELECTED.color);
    const sz = sizes.find(s =>
      sumStock(c => c.cor === SELECTED.color && c.tamanho === s) > 0
    );
    SELECTED.size = sz ?? (sizes[0] ?? '');

    const sizeWrap = document.getElementById('opcoes-tamanho');
    const r = sizeWrap?.querySelector(`input[name="tamanho"][value="${CSS.escape(SELECTED.size)}"]`);
    if (r) r.checked = true;

    applyCombo();
  });

  document.getElementById('opcoes-tamanho')?.addEventListener('change', (e) => {
    if (!(e.target && e.target.name === 'tamanho')) return;
    SELECTED.size = e.target.value;
    applyCombo();
  });
});

function isVideoUrl(u){
  return /\.(mp4|webm|ogg|mov|m4v)$/i.test(String(u || ''));
}

function trocarMidia(url, index){
  const wrap = document.getElementById('midia-principal');
  if (!wrap || !url) return;

  wrap.innerHTML = '';

  if (isVideoUrl(url)) {
    const v = document.createElement('video');
    v.id = 'midia-principal-el';
    v.src = url;
    v.controls = true;
    v.playsInline = true;
    v.preload = 'metadata';
    v.style.maxWidth = '100%';
    v.style.maxHeight = '100%';
    v.style.objectFit = 'contain';
    wrap.appendChild(v);
  } else {
    const img = document.createElement('img');
    img.id = 'midia-principal-el';
    img.src = url;
    img.alt = 'Imagem do produto';
    img.style.maxWidth = '100%';
    img.style.maxHeight = '100%';
    img.style.objectFit = 'contain';
    wrap.appendChild(img);
  }

  if (typeof index === 'number') {
    document.querySelectorAll('.produto-miniaturas .miniatura')
      .forEach((el, i) => el.classList.toggle('active', i === index));
  }
}

document.addEventListener('DOMContentLoaded', () => {
  const minis = document.querySelectorAll('.produto-miniaturas .miniatura');
  if (minis.length) minis.forEach((el, i) => el.classList.toggle('active', i === 0));
});

function aumentarQuantidade() {
  const input = document.getElementById('quantidade');
  if (input) {
    const max = parseInt(input.max) || 999;
    const current = parseInt(input.value) || 1;
    if (current < max) input.value = current + 1;
  }
}

function diminuirQuantidade() {
  const input = document.getElementById('quantidade');
  if (input) {
    const current = parseInt(input.value) || 1;
    if (current > 1) input.value = current - 1;
  }
}
</script>

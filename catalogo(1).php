<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/admin/includes/descontos.php';
$descontoAtivo = desconto_global_ativo_detalhe($pdo); // ['nome','percentual']


iniciarSessao();

// Parâmetros de filtro
$tipo = isset($_GET['tipo']) ? $_GET['tipo'] : null;
$preco_min = isset($_GET['preco_min']) ? floatval($_GET['preco_min']) : null;
$preco_max = isset($_GET['preco_max']) ? floatval($_GET['preco_max']) : null;
$tag = isset($_GET['tag']) ? $_GET['tag'] : null;
$ordenacao = isset($_GET['ordenacao']) ? $_GET['ordenacao'] : 'nome_asc';
$busca     = isset($_GET['q']) ? trim($_GET['q']) : '';



// Obter todos os tipos de produtos para o filtro
$stmt_tipos = $pdo->query("SELECT DISTINCT tipo FROM produtos ORDER BY tipo");
$tipos_disponiveis = $stmt_tipos->fetchAll(PDO::FETCH_COLUMN);
// --- Normalização do parâmetro "tipo" para casar com o que há no banco ---
function slugify_tipo($s) {
    $s = iconv('UTF-8','ASCII//TRANSLIT',$s);          // remove acentos
    $s = preg_replace('/[^A-Za-z0-9]+/', '-', $s);     // troca espaços/ símbolos por -
    return strtolower(trim($s, '-'));
}
if ($tipo) {
    // monta mapa slug -> valor real do DB (ex.: "aneis" => "Anéis")
    $mapa = [];
    foreach ($tipos_disponiveis as $t) {
        $slug = slugify_tipo($t);
        // chave principal (como está no banco)
        $mapa[$slug] = $t;

        // alias 1: plural -> singular simples (ex.: "brincos" -> "brinco")
        if (substr($slug, -1) === 's') {
            $mapa[substr($slug, 0, -1)] = $t;
        }

        // alias 2: caso irregular "eis" -> "el" (ex.: "aneis" -> "anel")
        if (preg_match('/eis$/', $slug)) {
            $mapa[preg_replace('/eis$/', 'el', $slug)] = $t;
        }
    }

    // aliases explícitos (garantem o mapeamento mesmo se nomes mudarem)
    $aliases = [
        'anel'     => 'Anéis',
        'aneis'    => 'Anéis',
        'aneis'    => 'Anéis', // redundante, mas inofensivo
        'colar'    => 'Colares',
        'brinco'   => 'Brincos',
        'pulseira' => 'Pulseiras',
    ];
    foreach ($aliases as $alias_slug => $label_real) {
        if (in_array($label_real, $tipos_disponiveis, true)) {
            $mapa[$alias_slug] = $label_real;
        }
    }

    $slug_recebido = slugify_tipo($tipo);
    if (isset($mapa[$slug_recebido])) {
        $tipo = $mapa[$slug_recebido]; // substitui por o que existe no DB
    }
    // senão, mantém $tipo como veio (para não quebrar links antigos)
}


// Obter todas as tags para o filtro
$stmt_tags = $pdo->query("SELECT DISTINCT tags FROM produtos WHERE tags IS NOT NULL AND tags != ''");
$todas_tags = [];
while ($row = $stmt_tags->fetch(PDO::FETCH_ASSOC)) {
    $tags_array = explode(',', $row['tags']);
    foreach ($tags_array as $tag_item) {
        $tag_item = trim($tag_item);
        if (!empty($tag_item) && !in_array($tag_item, $todas_tags)) {
            $todas_tags[] = $tag_item;
        }
    }
}
sort($todas_tags);

// Obter faixa de preços para o filtro
$stmt_precos = $pdo->query("SELECT MIN(preco) as min_preco, MAX(preco) as max_preco FROM produtos");
$faixa_precos = $stmt_precos->fetch(PDO::FETCH_ASSOC);
$preco_min_db = floor($faixa_precos['min_preco']);
$preco_max_db = ceil($faixa_precos['max_preco']);

// Se não houver valores definidos pelo usuário, usar os valores do banco
if ($preco_min === null) $preco_min = $preco_min_db;
if ($preco_max === null) $preco_max = $preco_max_db;

$sql = "
SELECT
  p.*,

  /* 1) primeira imagem do produto */
 /* 1) primeira imagem do produto (ignora vídeos) */
(
 SELECT pi.imagem_url
  FROM produto_imagens pi        
  WHERE pi.produto_id = p.id
    AND pi.imagem_url REGEXP '\\.(jpe?g|png|gif|webp|avif)$'
  ORDER BY pi.principal DESC, pi.ordem ASC
  LIMIT 1
) AS imagem_principal,


  /* 2) estoque total: padrão + soma das variações ativas */
  (
    COALESCE(p.estoque_padrao, 0) +
    (
      SELECT COALESCE(SUM(pm.quantidade_estoque), 0)
      FROM produto_modificacoes pm
      WHERE pm.produto_id = p.id
        AND pm.ativo = 1
    )
  ) AS estoque_total,

  /* 3) combos_json: Padrão + variações ativas (compatível com MariaDB) */
  (
    SELECT CONCAT(
      '[',
      JSON_OBJECT(
        'modificacao_id', NULL,
        'tamanho', NULLIF(p.tamanho_padrao,''),
        'cor', NULLIF(p.cor_padrao,''),
        'material', NULLIF(p.material_padrao,''),
        'estoque', COALESCE(p.estoque_padrao,0),
        'preco', p.preco,
        'label', 'Padrão'
      ),
      IFNULL(
        (
          SELECT CONCAT(
            ',',
            GROUP_CONCAT(
              JSON_OBJECT(
                'modificacao_id', pm.id,
                'tamanho', NULLIF(pm.tamanho,''),
                'cor', NULLIF(pm.cor,''),
                'material', NULLIF(pm.material,''),
                'estoque', COALESCE(pm.quantidade_estoque,0),
                'preco', COALESCE(pm.preco_venda, p.preco),
                'label', 'Variação'
              ) SEPARATOR ','
            )
          )
          FROM produto_modificacoes pm
          WHERE pm.produto_id = p.id
            AND pm.ativo = 1
        ),
        ''
      ),
      ']'
    )
  ) AS combos_json,

  /* 4) lista de imagens em JSON (na ordem) para slideshow no hover */
  (
    SELECT IFNULL(
    CONCAT(
      '[',
      GROUP_CONCAT(JSON_QUOTE(pi.imagem_url) ORDER BY pi.ordem ASC SEPARATOR ','),
      ']'
    ),
    '[]'
  )
  FROM produto_imagens pi         -- << e aqui (minúsculo)
  WHERE pi.produto_id = p.id
) AS imagens_json



FROM produtos p
WHERE 1=1
";

$params = [];

if ($tipo) {
    // usa collation acento/caixa-insensível para garantir match
    $sql .= " AND p.tipo COLLATE utf8mb4_unicode_ci = :tipo";
    $params[':tipo'] = $tipo;
}


if ($preco_min !== null) {
    $sql .= " AND p.preco >= :preco_min";
    $params[':preco_min'] = $preco_min;
}

if ($preco_max !== null) {
    $sql .= " AND p.preco <= :preco_max";
    $params[':preco_max'] = $preco_max;
}

if ($tag) {
    $sql .= " AND p.tags LIKE :tag";
    $params[':tag'] = '%' . $tag . '%';
}
if ($busca !== '') {
    $sql .= " AND (p.nome LIKE :busca OR p.tags LIKE :busca)";
    $params[':busca'] = '%'.$busca.'%';
}
// Adicionar ordenação
switch ($ordenacao) {
    case 'preco_asc':
        $sql .= " ORDER BY p.preco ASC";
        break;
    case 'preco_desc':
        $sql .= " ORDER BY p.preco DESC";
        break;
    case 'nome_desc':
        $sql .= " ORDER BY p.nome DESC";
        break;
    case 'nome_asc':
    default:
        $sql .= " ORDER BY p.nome ASC";
        break;
}

$stmt = $pdo->prepare($sql);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$produtos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Título da página
$titulo_pagina = $tipo ? "Catálogo: " . $tipo : "Catálogo Completo";
if ($tag) {
    $titulo_pagina .= " - Tag: " . $tag;
}

// Incluir cabeçalho
require_once 'includes/header.php';

// Função para verificar se um filtro está ativo
function filtroAtivo($param, $valor) {
    return isset($_GET[$param]) && $_GET[$param] == $valor;
}

// Função para gerar URL com filtros
function gerarUrlFiltro($params_para_alterar) {
    $params_atuais = $_GET;
    foreach ($params_para_alterar as $key => $value) {
        if ($value === null && isset($params_atuais[$key])) {
            unset($params_atuais[$key]);
        } else {
            $params_atuais[$key] = $value;
        }
    }
    return '?' . http_build_query($params_atuais);
}
?>




<style>
    /* Estilos gerais */
    :root {
        --primary-color: #7952b3;
        --primary-light: #9a74d2;
        --primary-dark: #5a3d82;
        --secondary-color: #f8f9fa;
        --text-color: #212529;
        --text-muted: #6c757d;
        --border-color: #dee2e6;
        --card-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.08);
        --hover-shadow: 0 0.75rem 1.5rem rgba(0, 0, 0, 0.12);
    }
    
    body {
        background-color: #f9f9f9;
        color: var(--text-color);
    }
    
    /* Cabeçalho da página */
    .catalog-header {
        background-color: white;
        border-radius: 0.75rem;
        box-shadow: var(--card-shadow);
        padding: 2rem;
        margin-bottom: 2rem;
    }
    
    .catalog-title {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 0.5rem;
        color: var(--primary-dark);
    }
    
    .catalog-subtitle {
        color: var(--text-muted);
        font-size: 1.1rem;
    }
    
    /* Filtros */
    .filter-card {
        background-color: white;
        border-radius: 0.75rem;
        box-shadow: var(--card-shadow);
        margin-bottom: 1.5rem;
        overflow: hidden;
        transition: all 0.3s ease;
    }
    
    .filter-card:hover {
        box-shadow: var(--hover-shadow);
    }
    
    .filter-header {
        background-color: var(--secondary-color);
        padding: 1rem 1.5rem;
        border-bottom: 1px solid var(--border-color);
    }
    
    .filter-title {
        font-size: 1.1rem;
        font-weight: 600;
        margin: 0;
        color: var(--primary-dark);
    }
    
    .filter-body {
        padding: 1.5rem;
    }
    
    .filter-list {
        list-style: none;
        padding: 0;
        margin: 0;
    }
    
    .filter-item {
        margin-bottom: 0.75rem;
    }
    
    .filter-link {
        display: flex;
        align-items: center;
        color: var(--text-color);
        text-decoration: none;
        padding: 0.5rem 0;
        transition: all 0.2s ease;
        font-weight: 500;
    }
    
    .filter-link:hover {
        color: var(--primary-color);
        transform: translateX(5px);
    }
    
    .filter-link.active {
        color: var(--primary-color);
        font-weight: 600;
    }
    
    .filter-link.active::before {
        content: "";
        display: inline-block;
        width: 8px;
        height: 8px;
        background-color: var(--primary-color);
        border-radius: 50%;
        margin-right: 0.75rem;
    }
    
    .filter-count {
        margin-left: auto;
        background-color: var(--secondary-color);
        color: var(--text-muted);
        font-size: 0.8rem;
        padding: 0.25rem 0.5rem;
        border-radius: 1rem;
    }
    
    .price-slider {
        margin-top: 1.5rem;
    }
    
    .price-inputs {
        display: flex;
        justify-content: space-between;
        margin-top: 1rem;
    }
    
    .price-input {
        width: 45%;
    }
    
    .tag-cloud {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    
    .tag-item {
        display: inline-block;
        padding: 0.35rem 0.75rem;
        background-color: var(--secondary-color);
        color: var(--text-color);
        border-radius: 2rem;
        font-size: 0.85rem;
        text-decoration: none;
        transition: all 0.2s ease;
    }
    
    .tag-item:hover {
        background-color: var(--primary-light);
        color: white;
    }
    
    .tag-item.active {
        background-color: var(--primary-color);
        color: white;
    }
    
    .filter-actions {
        display: flex;
        justify-content: space-between;
        margin-top: 1.5rem;
    }
    
    /* Ordenação */
    .sort-container {
        display: flex;
        align-items: center;
        justify-content: space-between;
        background-color: white;
        border-radius: 0.75rem;
        box-shadow: var(--card-shadow);
        padding: 1rem 1.5rem;
        margin-bottom: 1.5rem;
    }
    
    .sort-label {
        font-weight: 500;
        color: var(--text-muted);
    }
    
    .sort-select {
        border: 1px solid var(--border-color);
        border-radius: 0.5rem;
        padding: 0.5rem 1rem;
        font-weight: 500;
        color: var(--text-color);
        background-color: var(--secondary-color);
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .sort-select:focus {
        outline: none;
        border-color: var(--primary-color);
        box-shadow: 0 0 0 0.2rem rgba(121, 82, 179, 0.25);
    }
    
    .results-count {
        font-weight: 500;
        color: var(--text-muted);
    }
    
    /* Produtos */
    .product-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        gap: 1.5rem;
    }
    
    .product-card {
        background-color: white;
        border-radius: 0.75rem;
        box-shadow: var(--card-shadow);
        overflow: hidden;
        transition: all 0.3s ease;
        height: 100%;
        display: flex;
        flex-direction: column;
    }
    
    .product-card:hover {
        transform: translateY(-5px);
        box-shadow: var(--hover-shadow);
    }
    
    .product-img-container {
        position: relative;
        padding-top: 100%;
        overflow: hidden;
        background-color: var(--secondary-color);
    }
    
    .product-img {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.5s ease;
    }
    
    .product-card:hover .product-img {
        transform: scale(1.05);
    }
    
    .product-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: linear-gradient(to bottom, rgba(0,0,0,0) 70%, rgba(0,0,0,0.4) 100%);
        opacity: 0;
        transition: opacity 0.3s ease;
    }
    
    .product-card:hover .product-overlay {
        opacity: 1;
    }
    
    .product-actions {
        position: absolute;
        top: 1rem;
        right: 1rem;
        z-index: 10;
        opacity: 0;
        transform: translateY(-10px);
        transition: all 0.3s ease;
    }
    
    .product-card:hover .product-actions {
        opacity: 1;
        transform: translateY(0);
    }
    
    .cart-add-btn {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background-color: white;
        color: var(--primary-color);
        border: none;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        box-shadow: 0 0.25rem 0.5rem rgba(0, 0, 0, 0.15);
        transition: all 0.2s ease;
    }
    
    .cart-add-btn:hover {
        background-color: var(--primary-color);
        color: white;
        transform: scale(1.1);
    }
    
    .product-content {
        padding: 1.5rem;
        display: flex;
        flex-direction: column;
        flex-grow: 1;
    }
    
    .product-title {
        font-size: 1.1rem;
        font-weight: 600;
        margin-bottom: 0.5rem;
        line-height: 1.4;
    }
    
    .product-title a {
        color: var(--text-color);
        text-decoration: none;
        transition: color 0.2s ease;
    }
    
    .product-title a:hover {
        color: var(--primary-color);
    }
    
    .product-category {
        color: var(--text-muted);
        font-size: 0.9rem;
        margin-bottom: 0.5rem;
    }
    
    .product-price {
        font-size: 1.2rem;
        font-weight: 700;
        color: var(--primary-color);
        margin-top: auto;
        margin-bottom: 0;
    }
    
    .product-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-top: 0.75rem;
    }
    
    .product-tag {
        font-size: 0.75rem;
        padding: 0.2rem 0.5rem;
        background-color: var(--secondary-color);
        border-radius: 1rem;
        color: var(--text-muted);
        text-decoration: none;
        transition: all 0.2s ease;
    }
    
    .product-tag:hover {
        background-color: var(--primary-light);
        color: white;
    }
    
    /* Responsividade */
    @media (max-width: 991.98px) {
        .catalog-header {
            padding: 1.5rem;
        }
        
        .catalog-title {
            font-size: 1.75rem;
        }
        
        .filter-sidebar {
            margin-bottom: 2rem;
        }
    }
    
    @media (max-width: 767.98px) {
        .catalog-header {
            padding: 1.25rem;
        }
        
        .catalog-title {
            font-size: 1.5rem;
        }
        
        .product-grid {
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        }
    }
    
    /* Estilos para o range slider */
    .range-slider {
        width: 100%;
        margin: 1.5rem 0;
    }
    
    .range-slider .noUi-connect {
        background-color: var(--primary-color);
    }
    
    .range-slider .noUi-handle {
        border-radius: 50%;
        background-color: white;
        box-shadow: 0 0 0 0.2rem rgba(121, 82, 179, 0.25);
        border: 2px solid var(--primary-color);
        cursor: pointer;
    }
    
    .range-slider .noUi-handle:before,
    .range-slider .noUi-handle:after {
        display: none;
    }
    
    /* Botões de filtro */
    .btn-filter {
        background-color: var(--primary-color);
        color: white;
        border: none;
        border-radius: 0.5rem;
        padding: 0.5rem 1rem;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .btn-filter:hover {
        background-color: var(--primary-dark);
    }
    
    .btn-filter-reset {
        background-color: var(--secondary-color);
        color: var(--text-color);
        border: 1px solid var(--border-color);
        border-radius: 0.5rem;
        padding: 0.5rem 1rem;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .btn-filter-reset:hover {
        background-color: var(--border-color);
    }
    
    /* Alerta de nenhum produto */
    .no-products-alert {
        background-color: white;
        border-radius: 0.75rem;
        box-shadow: var(--card-shadow);
        padding: 2rem;
        text-align: center;
    }
    
    .no-products-icon {
        font-size: 3rem;
        color: var(--text-muted);
        margin-bottom: 1rem;
    }
    
    .no-products-text {
        font-size: 1.2rem;
        color: var(--text-color);
        margin-bottom: 1.5rem;
    }
    
    /* Filtros mobile */
    .filter-toggle {
        display: none;
        width: 100%;
        background-color: var(--primary-color);
        color: white;
        border: none;
        border-radius: 0.5rem;
        padding: 0.75rem;
        margin-bottom: 1rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .filter-toggle:hover {
        background-color: var(--primary-dark);
    }
    
    .filter-toggle i {
        margin-right: 0.5rem;
    }
    
    @media (max-width: 991.98px) {
        .filter-toggle {
            display: block;
        }
        
        .filter-sidebar {
            display: none;
        }
        
        .filter-sidebar.show {
            display: block;
        }
    }
    /* Botões de ação no mobile */
.product-mobile-actions .btn-mobile-action {
    border-radius: 0.75rem;
    font-weight: 600;
    padding: 0.6rem 0.75rem;
    font-size: 0.9rem;
    box-shadow: 0 4px 10px rgba(0,0,0,0.08);
    transition: all 0.25s ease;
}

/* Hover com efeito mais vivo */
.product-mobile-actions .btn-mobile-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 14px rgba(0,0,0,0.12);
}

/* Botão de detalhes */
.product-mobile-actions .btn-outline-primary {
    border: 2px solid var(--primary-color);
    color: var(--primary-color);
    background-color: #fff;
}

.product-mobile-actions .btn-outline-primary:hover {
    background-color: var(--primary-light);
    border-color: var(--primary-light);
    color: #fff;
}

/* Botão de adicionar */
.product-mobile-actions .btn-success {
    background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
    border: none;
}

.product-mobile-actions .btn-success:hover {
    background: linear-gradient(135deg, var(--primary-light), var(--primary-dark));
}
/* Card esgotado */
.product-card.out-of-stock {
  filter: grayscale(100%);
  opacity: 0.65;
}
.product-card.out-of-stock .product-img-container::after{
  /* véu escuro sutil */
  content:""; position:absolute; inset:0; 
  background: linear-gradient(180deg, rgba(0,0,0,0.08), rgba(0,0,0,0.35));
}
.product-card.out-of-stock .product-actions,
.product-card.out-of-stock .btn-success,
.product-card.out-of-stock .cart-add-btn {
  display: none !important; /* esconde botões de adicionar */
}
.product-card.out-of-stock .product-title a,
.product-card.out-of-stock .product-tag {
  pointer-events: auto; /* detalhes e tags ainda clicáveis, se quiser */
}

/* Selo de “ESGOTADO” */
.soldout-badge{
  position:absolute; left:10px; top:10px;
  background: rgba(0,0,0,.75);
  color:#fff; font-weight:700; letter-spacing:.08em;
  padding:.35rem .55rem; border-radius:.5rem;
  font-size:.78rem; text-transform: uppercase;
  z-index:12; backdrop-filter: blur(2px);
  box-shadow: 0 6px 16px rgba(0,0,0,.18);
}

/* Opcional: cursor de não-disponível no cartão todo */
.product-card.out-of-stock { cursor: not-allowed; }

.product-actions { 
  display: none !important; 
}
/* Botão "Adicionar" com visual premium */
.btn-add{
  background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
  border: 0;
  color: #fff;
  font-weight: 700;
  padding: .8rem 1rem;
  border-radius: .9rem;
  box-shadow: 0 10px 22px rgba(121,82,179,.22);
  transition: transform .12s ease, box-shadow .2s ease, filter .2s ease;
}

.btn-add:hover{
  transform: translateY(-1px);
  box-shadow: 0 14px 26px rgba(121,82,179,.28);
  filter: brightness(1.02);
}

.btn-add:active{
  transform: translateY(0);
  box-shadow: 0 8px 18px rgba(121,82,179,.22);
}

.btn-add i{ margin-right:.5rem; }

/* No desktop, deixa ele full width no card */
@media (min-width: 768px){
  .product-mobile-actions .btn-add{ width:100%; }
}

/* Mantém regra de esgotado escondendo qualquer ação de adicionar */
.product-card.out-of-stock .btn-add{ display:none !important; }

/* Botão "Adicionar" com visual premium */
.btn-add{
  position: relative;
  background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
  border: 0;
  color: #fff;
  font-weight: 700;
  padding: .85rem 1.15rem;
  border-radius: 1rem;
  box-shadow: 0 10px 22px rgba(121,82,179,.22);
  transition: transform .12s ease, box-shadow .2s ease, filter .2s ease;
  display: inline-flex; align-items: center; gap: .55rem;
}

/* brilho diagonal suave */
.btn-add::after{
  content:"";
  position:absolute; inset:0;
  background: linear-gradient(120deg, rgba(255,255,255,.18), transparent 35%, transparent 65%, rgba(255,255,255,.12));
  border-radius: inherit;
  opacity:.0; transition: opacity .25s ease;
}

.btn-add:hover{
  transform: translateY(-1px);
  box-shadow: 0 14px 26px rgba(121,82,179,.28);
  filter: brightness(1.02);
}
.btn-add:hover::after{ opacity:.18; }

.btn-add:active{
  transform: translateY(0);
  box-shadow: 0 8px 18px rgba(121,82,179,.22);
}

/* ícone alinhado */
.btn-add i{ font-size: 1.05rem; }

/* No desktop, largura natural (não full). Se quiser full width, descomente a linha abaixo */
@media (min-width: 768px){
  /* .product-mobile-actions .btn-add{ width:100%; } */
}

/* Esconde no esgotado, garantindo a regra */
.product-card.out-of-stock .btn-add{ display:none !important; }

.product-card { position: relative; }
/* necessário para .stretched-link funcionar e dar feedback de clique */
.product-card { position: relative; cursor: pointer; }

/* mas os botões continuam com cursor normal */
.product-card .btn { cursor: default; }
/* garante que o botão fique acima do stretched-link do card */
.product-mobile-actions { position: relative; z-index: 2; }
.product-mobile-actions .btn { position: relative; z-index: 3; }

/* mantém o stretched-link por baixo */
.product-content .stretched-link::after { z-index: 1; }

.product-img { transition: transform .5s ease, opacity .25s ease; }
/* Estilos para o slideshow de imagens */
.product-img-container {
    position: relative;
    padding-top: 100%;
    overflow: hidden;
    background-color: var(--secondary-color);
    cursor: pointer;
}

.product-img {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: opacity 0.5s ease-in-out;
    opacity: 1;
}

.product-img.fade-out {
    opacity: 0;
}




/* Overlay para melhor contraste */
.product-overlay {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: linear-gradient(to bottom, 
        rgba(0,0,0,0) 60%, 
        rgba(0,0,0,0.1) 80%, 
        rgba(0,0,0,0.2) 100%);
    opacity: 0;
    transition: opacity 0.3s ease;
    z-index: 2;
}

.product-img-container:hover .product-overlay {
    opacity: 1;
}
/* Botão olho no mobile, fixo no canto da imagem */
.product-img-container .mobile-eye-btn{
  position:absolute;
  right:10px; 
  bottom:10px;
  z-index: 15;                 /* acima do overlay/badges */
  width:44px; height:44px;
  border-radius:50%;
  background: rgba(0,0,0,.55);
  border: 2px solid rgba(255,255,255,.85);
  color:#fff;
  display:flex; align-items:center; justify-content:center;
  backdrop-filter: blur(2px);
  box-shadow: 0 6px 16px rgba(0,0,0,.18);
}
.product-img-container .mobile-eye-btn i{ font-size: 1.05rem; }
.product-img-container .mobile-eye-btn:active{ transform: scale(.98); }

/* Mostrar só no mobile */
@media (min-width: 768px){
  .mobile-eye-btn{ display:none !important; }
}
/* Botão PLAY no mobile (ao lado do olho) */
.product-img-container .mobile-play-btn{
  position:absolute;
  right:58px;                 /* desloca para a esquerda do olho (44px + espaçamento) */
  bottom:10px;
  z-index:15;
  width:44px; height:44px;
  border-radius:50%;
  background: rgba(0,0,0,.55);
  border: 2px solid rgba(255,255,255,.85);
  color:#fff;
  display:flex; align-items:center; justify-content:center;
  backdrop-filter: blur(2px);
  box-shadow: 0 6px 16px rgba(0,0,0,.18);
}
.product-img-container .mobile-play-btn i{ font-size:1.05rem; }
.product-img-container .mobile-play-btn:active{ transform: scale(.98); }

/* Só no mobile */
@media (min-width: 768px){
  .mobile-play-btn{ display:none !important; }
}
#imageGalleryCarousel .carousel-item video { pointer-events: auto; z-index: 1; }
#imageGalleryCarousel .carousel-inner { background:#000; }
/* setas continuam clicáveis só nas bordas */
#imageGalleryCarousel .carousel-control-prev,
#imageGalleryCarousel .carousel-control-next { z-index: 2; }

/* Reposicionar botões mobile para não conflitar com setas */
.product-img-container .mobile-eye-btn {
  right: 58px; /* Mais para a esquerda */
  bottom: 10px;
}

.product-img-container .mobile-play-btn {
  right: 10px; /* Mais para a direita */
  bottom: 10px;
}

/* Garantir que as setas do carousel tenham área clicável suficiente */
#imageGalleryCarousel .carousel-control-prev,
#imageGalleryCarousel .carousel-control-next {
  z-index: 20; /* Acima dos botões */
  width: 20%; /* Área clicável maior */
}

#imageGalleryCarousel .carousel-control-prev {
  left: 0;
}

#imageGalleryCarousel .carousel-control-next {
  right: 0;
}
/* Melhorar a experiência de vídeo */
.gallery-video {
  border-radius: 8px;
  background: #000;
}

/* Indicar que o vídeo está carregando */
.gallery-video:not([src]) {
  background: linear-gradient(45deg, #333, #555);
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-size: 14px;
}

.gallery-video:not([src])::before {
  content: 'Carregando vídeo...';
}

/* Estado de erro do vídeo */
.gallery-video[data-error]::before {
  content: 'Erro ao carregar vídeo';
  color: #ff6b6b;
}
/* Estilos para o vídeo dentro do card */
.product-video {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: none;
    z-index: 3;
}

.product-video.playing {
    display: block;
}

/* Quando o vídeo está tocando, esconder a imagem */
.product-video.playing ~ .product-img {
    opacity: 0;
    z-index: 1;
}

/* Estado ativo do botão play quando vídeo está tocando */
.mobile-play-btn.playing {
    background: rgba(121, 82, 179, 0.8);
    border-color: var(--primary-light);
}

.mobile-play-btn.playing i::before {
    content: "\f04d"; /* Ícone de pause */
}
/* Indicador de progresso de vídeos */
.mobile-play-btn[data-video-count]::after {
    content: attr(data-video-count);
    position: absolute;
    top: -5px;
    right: -5px;
    background: var(--primary-color);
    color: white;
    font-size: 0.6rem;
    font-weight: bold;
    padding: 2px 4px;
    border-radius: 8px;
    min-width: 20px;
    text-align: center;
}

/* Botões de navegação de vídeo (opcional) */
.video-controls {
    position: absolute;
    bottom: 10px;
    left: 10px;
    z-index: 16;
    display: flex;
    gap: 5px;
    opacity: 0;
    transition: opacity 0.3s ease;
}

.product-img-container:hover .video-controls {
    opacity: 1;
}

.video-control-btn {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: rgba(0,0,0,0.7);
    border: 1px solid rgba(255,255,255,0.8);
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.8rem;
    cursor: pointer;
    backdrop-filter: blur(2px);
}

/* Estado de múltiplos vídeos */
.mobile-play-btn.has-multiple::before {
    content: "▶";
    font-size: 0.7rem;
    margin-right: 2px;
}
/* Estilo para debug - mostra qual vídeo está tocando */
.product-video.playing::before {
    content: "🎥 Vídeo " attr(data-video-index);
    position: absolute;
    top: 10px;
    left: 10px;
    background: rgba(0,0,0,0.7);
    color: white;
    padding: 5px 10px;
    border-radius: 5px;
    font-size: 12px;
    z-index: 20;
}
.gallery-wrapper { padding-bottom: .5rem; }


#imageGalleryCarousel img,
#imageGalleryCarousel video{
  max-width:100%; max-height:100%; object-fit:contain;
  pointer-events:auto; z-index:1;
}
#imageGalleryCarousel .carousel-control-prev,
#imageGalleryCarousel .carousel-control-next{
  width: 18%; z-index: 2;
}

/* Tira-teima */
.gallery-thumbs{
  display:flex; gap:.5rem; padding:.5rem .75rem .75rem;
  overflow-x:auto; scrollbar-width:none;
  background:#0b0b0b;
}
.gallery-thumbs::-webkit-scrollbar{ display:none; }
.gallery-thumb{
  position:relative; flex:0 0 auto; width:72px; height:72px;
  border:2px solid transparent; border-radius:8px; overflow:hidden;
  background:#151515; cursor:pointer; transition:transform .15s, border-color .15s;
  display:flex; align-items:center; justify-content:center;
}
.gallery-thumb:hover{ transform: translateY(-1px); }
.gallery-thumb.active{ border-color:#7952b3; }
.gallery-thumb img, .gallery-thumb video{
  width:100%; height:100%; object-fit:cover;
}
.gallery-thumb .play-badge{
  position:absolute; right:6px; bottom:6px;
  background:rgba(0,0,0,.7); color:#fff; font-size:.7rem;
  padding:.15rem .35rem; border-radius:6px; line-height:1;
}
@media (min-width:768px){
  #imageGalleryCarousel .carousel-inner{ min-height: 78vh; }
  #imageGalleryCarousel .carousel-item{ height:78vh; }
}
/* Palco escuro e altura dinâmica confortável */
.gallery-wrapper { display:flex; flex-direction: column; }
#imageGalleryCarousel { flex: 1 1 auto; }

#imageGalleryCarousel .carousel-inner{
  background:#000;
  min-height: 70vh;          /* altura base; JS abaixo pode ajustar melhor */
}

/* NÃO force display aqui; deixe o Bootstrap controlar */
#imageGalleryCarousel .carousel-item{
  /* sem display aqui */
  height: 70vh;              /* mesma altura do palco */
}

/* Ative flex somente nos slides visíveis (ativo/prev/next) para centralizar */
#imageGalleryCarousel .carousel-item.active,
#imageGalleryCarousel .carousel-item-next,
#imageGalleryCarousel .carousel-item-prev{
  display:flex;
  align-items:center;        /* centra vertical */
  justify-content:center;    /* centra horizontal */
}

/* A mídia em si ocupa no máximo o palco e fica centralizada */
#imageGalleryCarousel img,
#imageGalleryCarousel video{
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
  margin: 0 auto;            /* garante centro horizontal */
  pointer-events: auto;
}

/* Setas mais largas (opcional) */
#imageGalleryCarousel .carousel-control-prev,
#imageGalleryCarousel .carousel-control-next{
  width: 18%;
  z-index: 2;
}

/* Faixa de miniaturas embaixo (mantém) */
.gallery-thumbs{
  display:flex; gap:.5rem; padding:.5rem .75rem .75rem;
  overflow-x:auto; scrollbar-width:none; background:#0b0b0b;
}
.gallery-thumbs::-webkit-scrollbar{ display:none; }
.gallery-thumb{
  position:relative; flex:0 0 auto; width:72px; height:72px;
  border:2px solid transparent; border-radius:8px; overflow:hidden;
  background:#151515; cursor:pointer; display:flex; align-items:center; justify-content:center;
  transition:transform .15s, border-color .15s;
}
.gallery-thumb.active{ border-color:#7952b3; }
.gallery-thumb img, .gallery-thumb video{ width:100%; height:100%; object-fit:cover; }
.gallery-thumb .play-badge{
  position:absolute; right:6px; bottom:6px; background:rgba(0,0,0,.7); color:#fff;
  font-size:.7rem; padding:.15rem .35rem; border-radius:6px; line-height:1;
}

/* Um pouco mais alto em telas médias+ */
@media (min-width:768px){
  #imageGalleryCarousel .carousel-inner{ min-height: 78vh; }
  #imageGalleryCarousel .carousel-item{  height: 78vh; }
}
/* ===========================
   MOBILE: filtros em pílulas no topo
   =========================== */
.mobile-top-filters{
  position: sticky;           /* fica colado no topo ao rolar */
  top: 0;                     /* ajuste se seu header for fixo (ex.: top: 56px) */
  z-index: 5;
  background: #fff;
  border-bottom: 1px solid var(--border-color);
  padding: .5rem 0;
}

.mobile-top-filters .filter-scroll{
  display: flex;
  gap: .5rem;
  overflow-x: auto;
  padding: .25rem .75rem;
  scroll-snap-type: x proximity;
  -webkit-overflow-scrolling: touch;
}

.mobile-top-filters .pill{
  flex: 0 0 auto;
  scroll-snap-align: start;
  text-decoration: none;
  font-weight: 700;
  font-size: .9rem;
  padding: .45rem .9rem;
  border-radius: 999px;
  border: 1px solid var(--border-color);
  background: var(--secondary-color);
  color: var(--text-color);
  transition: background .2s, color .2s, border-color .2s;
}

.mobile-top-filters .pill.active{
  background: var(--primary-color);
  color: #fff;
  border-color: var(--primary-color);
}

.mobile-top-filters .pill:not(.active):hover{
  background: var(--primary-light);
  color: #fff;
  border-color: var(--primary-light);
}

/* ===========================
   MOBILE: grid e cards estilo "vitrine"
   =========================== */
@media (max-width: 575.98px){
  /* duas colunas, respiro menor */
  .product-grid{
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: .8rem;
  }

  /* card mais clean, menos sombra */
  .product-card{
    border-radius: 1rem;
    box-shadow: none;
    border: 1px solid var(--border-color);
    overflow: hidden;
    background: #fff;
  }

  /* imagem levemente mais alta, como no exemplo */
  .product-img-container{
    padding-top: 130%;
    background: #f7f7f7;
  }

  .product-content{
    padding: .75rem .75rem 1rem;
  }

  .product-title{
    font-size: .98rem;
    margin: 0 0 .25rem;
    line-height: 1.25;
    font-weight: 700;
  }

  .product-category{
    font-size: .78rem;
    color: var(--text-muted);
    margin: .1rem 0 .2rem;
  }

  .product-price{
    font-size: 1rem;
    font-weight: 800;
    color: var(--primary-color);
    margin: 0;
  }

  /* Esconde tags e ações “pesadas” do card no feed — visual mais limpo */
  .product-tags{ display: none; }
  .product-mobile-actions{ display: none; }

  /* container de ordenação mais simples */
  .sort-container{
    box-shadow: none;
    background: transparent;
    padding: .5rem 0 .25rem;
    margin-bottom: .75rem;
  }
  .results-count{ display: none; }
}

/* Ajuste: mantém os botões de mídia (olho/play) visíveis no mobile */
@media (max-width: 575.98px){
  .product-img-container .mobile-eye-btn,
  .product-img-container .mobile-play-btn{
    display: flex !important;
  }
}
/* ==============================
   FIX MOBILE – mock fidelity
   ============================== */
@media (max-width:575.98px){

  /* --- FILTROS (tabs texto com sublinhado na ativa) --- */
  .mobile-top-filters{ background:#fff; border-bottom:1px solid var(--border-color); padding:.35rem 0; }
  .mobile-top-filters .filter-scroll{ gap:1rem; padding:.25rem .75rem; }

  /* zera o estilo antigo de 'pílula' (pode existir acima) */
  .mobile-top-filters .pill{
    background:transparent !important;
    border:0 !important;
    border-radius:0 !important;
    color:var(--text-muted);
    display:inline-block;
    padding:.35rem 0 .55rem;
    font-weight:800; font-size:.95rem;
    position:relative; text-decoration:none;
  }
  .mobile-top-filters .pill::after{
    content:""; position:absolute; left:0; right:0; bottom:0; height:2px;
    background:transparent; border-radius:2px;
  }
  .mobile-top-filters .pill:hover{ color:var(--text-color); }
  .mobile-top-filters .pill:focus{ outline:0; }
  .mobile-top-filters .pill.active{
    color:var(--text-color);
  }
  .mobile-top-filters .pill.active::after{
    background:var(--primary-color);
  }

  /* --- CARDS (iguais ao mock) --- */
  .product-grid{ grid-template-columns:repeat(2,minmax(0,1fr)); gap:.9rem; }

  /* caixa clean, sem sombra pesada */
  .product-card{
    border:1px solid rgba(0,0,0,.06);
    border-radius:14px;
    box-shadow:none;
    overflow:hidden;
  }

  /* imagem QUADRADA */
  .product-img-container{ padding-top:100% !important; background:#f7f7f7; }

  /* over de imagem suave; sem “efeito cartão voando” */
  .product-card:hover{ transform:none; box-shadow:none; }
  .product-card:hover .product-img{ transform:scale(1.03); }

  /* hierarquia tipográfica do mock */
  .product-content{ padding:.8rem .85rem 1rem; }
  .product-title{ font-size:1.02rem; font-weight:800; margin:0 0 .25rem; line-height:1.25; }
  .product-category{
    font-size:.78rem; color:var(--text-muted);
    text-transform:uppercase; letter-spacing:.06em; margin:.05rem 0 .25rem;
  }
  .product-price{ font-size:1.05rem; font-weight:800; color:var(--primary-color); margin:0; }

  /* some com favorito (caso exista em qualquer variação) */
  .product-content .fa-heart,
  .product-content .bi-heart,
  .product-content .icon-heart,
  .product-content [class*="wishlist"],
  .product-content [class*="favorite"]{ display:none !important; }

  /* tags e contador fora do feed para ficar limpo como o mock */
  .product-tags, .results-count{ display:none !important; }

  /* --- CTAs ELEGANTES (mostrar no mobile) --- */
  .product-mobile-actions{ display:flex !important; gap:.55rem; margin-top:.65rem; }
  .product-mobile-actions .btn{ border-radius:999px; padding:.6rem .9rem; font-weight:800; font-size:.92rem; }

  /* Adicionar */
  .product-mobile-actions .btn-add{
    flex:1; background:linear-gradient(135deg,var(--primary-color),var(--primary-dark));
    color:#fff; border:0; box-shadow:0 10px 22px rgba(121,82,179,.22);
  }
  .product-mobile-actions .btn-add:hover{
    transform:translateY(-1px); box-shadow:0 14px 26px rgba(121,82,179,.28);
  }

  /* Ver detalhes (discreto e chic) */
  .product-mobile-actions .btn-outline-primary{
    flex:1; background:#fff; color:var(--text-color);
    border:1px solid var(--border-color);
  }
  .product-mobile-actions .btn-outline-primary:hover{
    border-color:var(--primary-light); color:var(--primary-dark);
    box-shadow:0 6px 14px rgba(0,0,0,.08);
  }

  /* mantém botões de mídia visíveis no mobile */
  .product-img-container .mobile-eye-btn,
  .product-img-container .mobile-play-btn{ display:flex !important; }
}

/* ===== TOP MOBILE ===== */
@media (max-width:575.98px){
  /* esconda o botão roxo antigo no mobile */
  .filter-toggle{ display:none !important; }

  .top-controls-mobile{
    background:#fff;
    border-bottom:1px solid var(--border-color);
    padding:.6rem .25rem .35rem;
  }

  .mobile-search{
    position:relative;
    padding:0 .75rem .4rem;
  }
  .mobile-search-input{
    width:100%;
    border:1px solid var(--border-color);
    background:#f5f6f7;
    border-radius:12px;
    padding:.7rem 2.4rem .7rem .9rem;
    font-weight:600;
    font-size:.95rem;
    outline:none;
  }
  .mobile-search .btn-search{
    position:absolute;
    right:1.15rem; top:50%;
    transform:translateY(-50%);
    background:transparent; border:0;
    color:#6c757d; font-size:1rem;
  }

  .filters-and-actions-mobile{
    display:flex; justify-content:flex-end;
    padding:.35rem .75rem 0;
  }
  .filter-toggle-mini{
    width:44px; height:44px;
    border-radius:12px;
    background:#fff;
    border:1px solid var(--border-color);
    display:inline-flex; align-items:center; justify-content:center;
    color:#333;
  }
  .filter-toggle-mini.active{
    border-color:var(--primary-color);
    color:var(--primary-color);
  }

  .sort-row-mobile{
    display:flex; align-items:center; justify-content:space-between;
    padding:.7rem .75rem .25rem;
    gap:.75rem;
    border-top:1px solid var(--border-color);
    background:#fff;
  }
  .sort-row-mobile .label{
    color:var(--text-muted);
    font-weight:600;
    font-size:.95rem;
  }
  .sort-row-mobile .select-wrap{ position:relative; }
  .sort-select-mobile{
    appearance:none; -webkit-appearance:none; -moz-appearance:none;
    background:#f5f6f7;
    border:1px solid var(--border-color);
    border-radius:12px;
    padding:.55rem 2rem .55rem .75rem;
    font-weight:700;
    font-size:.95rem;
    min-width: 185px; /* parecida com a do mock */
  }
  .sort-row-mobile .chevron{
    position:absolute; right:.6rem; top:50%; transform:translateY(-50%);
    pointer-events:none; color:#6c757d; font-size:.9rem;
  }

  /* Esconde a ordenação antiga e qualquer “count” no mobile */
  .sort-container{ display:none !important; }
  .results-count{ display:none !important; }
}
/* Esconder o cabeçalho do catálogo no mobile */
@media (max-width: 767.98px) {
    .catalog-header {
        display: none !important;
    }
}

/* Manter visível no desktop */
@media (min-width: 768px) {
    .catalog-header {
        display: block;
    }
}
/* ===== Bottom-sheet de filtros (mobile) ===== */
@media (max-width: 575.98px){
  .filters-sheet{
    border-top-left-radius: 18px; border-top-right-radius: 18px;
    height: 85vh; max-height: 92vh;
  }
  .filters-sheet .offcanvas-header{
    padding: 1rem 1rem .25rem;
    border-bottom: 0;
  }
  .filters-sheet .offcanvas-title{
    font-weight: 800; color:#111; letter-spacing:.01em;
  }
  .filters-sheet .offcanvas-body{
    padding: .25rem 1rem 1rem;
    display:flex; flex-direction: column; gap: 1rem;
  }

  .fs-section{ display:block; }
  .fs-title{
    font-weight:700; color:#111; margin-bottom:.5rem;
  }

  /* pílulas categoria */
  .fs-pills{ display:flex; flex-wrap:wrap; gap:.5rem; }
  .fs-pills .pill{
    display:inline-block; padding:.5rem .9rem; border-radius: 999px;
    border:1px solid var(--border-color); background:#fff; color:#111; font-weight:700;
  }
  .fs-pills .pill.active{ background:#111; color:#fff; border-color:#111; }
  .fs-pills .pill:has(input:checked){} /* nada, só compat. */

  /* slider + inputs */
  .fs-price-inputs{
    display:flex; gap:.75rem; margin-top:.75rem;
  }
  .fs-input{
    flex:1 1 0; border:1px solid var(--border-color); border-radius:12px;
    padding:.6rem .7rem; background:#fff; font-weight:600;
  }

  /* chips de tags */
  .fs-chips{ display:flex; flex-wrap:wrap; gap:.5rem; }
  .chip{
    padding:.45rem .85rem; border-radius:999px; border:1px solid var(--border-color);
    background:#fff; color:#111; font-weight:700;
  }
  .chip.active{ background:#f1f2f4; border-color:#dfe1e6; }

  /* botão aplicar */
  .fs-actions{ position: sticky; bottom: 0; padding-top:.5rem; background:#fff; }
  .fs-apply{
    width:100%; padding:.85rem 1rem; border:0; border-radius:12px;
    font-weight:800; background:#111; color:#fff;
  }
}
/* Nunca mostrar a sidebar de filtros no MOBILE */
@media (max-width:575.98px){
  .filter-sidebar,
  .filter-sidebar.show{
    display: none !important;
  }
}

/* ===== Bottom-sheet de filtros (MOBILE) – altura confortável ===== */
@media (max-width:575.98px){
  .offcanvas.offcanvas-bottom.filters-sheet{
    /* cresce conforme o conteúdo, mas com limites bons */
    height: auto !important;
    min-height: 78dvh;                                /* altura base maior */
    max-height: calc(100dvh - env(safe-area-inset-top, 0px) - 8px);
    border-top-left-radius: 18px; 
    border-top-right-radius: 18px;
  }

  /* rolagem suave dentro, sem “scroll” do fundo */
  .filters-sheet .offcanvas-body{
    overflow-y: auto;
    overscroll-behavior: contain;
    padding-bottom: calc(1rem + env(safe-area-inset-bottom, 0px));
  }
}
/* ===== Estilo "elegante" do sheet ===== */
@media (max-width:575.98px){
  .offcanvas.offcanvas-bottom.filters-sheet{
    height:auto !important;
    min-height:78dvh;
    max-height:calc(100dvh - env(safe-area-inset-top,0px) - 8px);
    border-top-left-radius:20px; border-top-right-radius:20px;
    box-shadow: 0 -18px 40px rgba(0,0,0,.18);
  }

  /* Cabeçalho com "grabber" e botão X circular */
  .fs-header{ position:relative; padding: .75rem 1rem .25rem; }
  .fs-grabber{
    position:absolute; top:.4rem; left:50%; transform:translateX(-50%);
    width:44px; height:5px; border-radius:4px; background:#e6e8eb;
  }
  .fs-close{
    width:32px; height:32px; border-radius:999px; background:#f3f4f6 !important;
    opacity:1; box-shadow:0 1px 4px rgba(0,0,0,.06);
  }

  /* Títulos e seções */
  .fs-title{ font-weight:800; color:#111; margin:.2rem 0 .6rem; }
  .fs-section{ padding:.25rem 0 .5rem; }
  .filters-sheet .offcanvas-body{ padding:.25rem 1rem 6.5rem; } /* espaço pro footer */

  /* Pílulas de categoria */
  .fs-pills{ display:flex; flex-wrap:wrap; gap:.5rem; }
  .fs-pills .pill{
    padding:.5rem .9rem; border-radius:999px; border:1px solid #e6e8eb;
    background:#fff; color:#111; font-weight:700; line-height:1;
    transition:.15s ease;
  }
  .fs-pills .pill.active{ background:#111; color:#fff; border-color:#111; }
  .fs-pills .pill:not(.active):hover{ background:#f5f6f8; }

  /* Inputs de preço enxutos */
  .fs-price-inputs{ display:flex; gap:.6rem; margin-top:.6rem; }
  .fs-input{
    flex:1 1 0; border:1px solid #e6e8eb; border-radius:12px;
    padding:.65rem .75rem; background:#fff; font-weight:700;
  }

  /* Aparência do noUiSlider (só visual) */
  .range-slider .noUi-target{ border:0; box-shadow:none; background:#f1f2f4; height:6px; border-radius:999px; }
  .range-slider .noUi-connect{ background:linear-gradient(90deg, var(--primary-color), var(--primary-dark)); }
  .range-slider .noUi-handle{
    width:22px; height:22px; border-radius:50%;
    border:2px solid #fff; box-shadow:0 4px 14px rgba(0,0,0,.18);
    background: var(--primary-color);
    top:-8px; /* centraliza na trilha de 6px */
  }
  .range-slider .noUi-handle:before,
  .range-slider .noUi-handle:after{ display:none; }

  /* Chips de tags */
  .fs-chips{ display:flex; flex-wrap:wrap; gap:.5rem; }
  .chip{
    padding:.48rem .85rem; border-radius:999px; border:1px solid #e6e8eb;
    background:#fff; color:#111; font-weight:700; line-height:1;
  }
  .chip.active{ background:#f3f4f6; border-color:#e6e8eb; }

  /* Footer fixo com 2 botões */
  .fs-actions{
    position:fixed; left:0; right:0; bottom:0;
    padding:.75rem 1rem calc(.75rem + env(safe-area-inset-bottom,0px));
    background:#fff; box-shadow:0 -8px 24px rgba(0,0,0,.08);
    display:flex; gap:.6rem;
  }
  .fs-apply{
    flex:1; padding:.9rem 1rem; border:0; border-radius:12px;
    font-weight:800; background:#111; color:#fff;
  }
  .fs-clear{
    flex:1; padding:.9rem 1rem; border-radius:12px;
    background:#fff; color:#111; font-weight:800;
    border:1px solid #e6e8eb;
  }
  .fs-clear:hover{ background:#f7f7f9; }
}
/* ===== ESTILOS PARA O MODAL DE FILTROS (BOTTOM-SHEET) ===== */
@media (max-width: 575.98px) {
  /* Cabeçalho com grabber e X circular */
  .filters-sheet .offcanvas-header {
    position: relative;
    padding: 1rem 1rem 0.5rem;
    border-bottom: 1px solid #f0f0f0;
  }
  
  .fs-grabber {
    position: absolute;
    top: 8px;
    left: 50%;
    transform: translateX(-50%);
    width: 36px;
    height: 4px;
    background-color: #e0e0e0;
    border-radius: 2px;
  }
  
  .filters-sheet .offcanvas-title {
    font-weight: 800;
    font-size: 1.25rem;
    color: #111;
    text-align: center;
    width: 100%;
    margin-top: 8px;
  }
  
  .fs-close {
    position: absolute;
    right: 1rem;
    top: 1rem;
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: #f5f5f5 !important;
    border: none;
    display: flex;
    align-items: center;
    justify-content: center;
    opacity: 1;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    transition: all 0.2s ease;
  }
  
  .fs-close:hover {
    background: #e0e0e0 !important;
    transform: scale(1.05);
  }
  
  /* Pílulas de categoria */
  .fs-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
  }
  
  .fs-pills .pill {
    display: inline-block;
    padding: 0.6rem 1rem;
    border-radius: 999px;
    border: 1px solid #e0e0e0;
    background: #fff;
    color: #333;
    font-weight: 700;
    font-size: 0.9rem;
    text-decoration: none;
    transition: all 0.2s ease;
    cursor: pointer;
  }
  
  .fs-pills .pill:hover {
    background: #f5f5f5;
    border-color: #d0d0d0;
  }
  
  .fs-pills .pill.active {
    background: #111;
    color: #fff;
    border-color: #111;
  }
  
  /* Chips de tags */
  .fs-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
  }
  
  .chip {
    display: inline-block;
    padding: 0.5rem 0.9rem;
    border-radius: 999px;
    border: 1px solid #e0e0e0;
    background: #fff;
    color: #333;
    font-weight: 700;
    font-size: 0.85rem;
    text-decoration: none;
    transition: all 0.2s ease;
    cursor: pointer;
  }
  
  .chip:hover {
    background: #f9f9f9;
    border-color: #d0d0d0;
  }
  
  .chip.active {
    background: #fff;
    color: #111;
    border: 2px solid #111;
    padding: calc(0.5rem - 1px) calc(0.9rem - 1px); /* Compensa a borda mais grossa */
  }
  
  /* Inputs de preço com acabamento refinado */
  .fs-input {
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 0.7rem 0.75rem;
    background: #fff;
    font-weight: 600;
    font-size: 0.9rem;
    transition: all 0.2s ease;
    width: 100%;
  }
  
  .fs-input:focus {
    outline: none;
    border-color: #111;
    box-shadow: 0 0 0 2px rgba(0, 0, 0, 0.05);
  }
  
  /* Slider de preço refinado */
  .range-slider .noUi-target {
    border: 0;
    box-shadow: none;
    background: #f0f0f0;
    height: 6px;
    border-radius: 3px;
  }
  
  .range-slider .noUi-connect {
    background: #111;
  }
  
  .range-slider .noUi-handle {
    width: 20px;
    height: 20px;
    border-radius: 50%;
    border: 2px solid #fff;
    box-shadow: 0 2px 4px rgba(0,0,0,0.2);
    background: #111;
    top: -7px;
    cursor: pointer;
  }
  
  .range-slider .noUi-handle:focus {
    outline: none;
    box-shadow: 0 2px 6px rgba(0,0,0,0.3);
  }
  
  /* Footer fixo com botões de largura igual */
  .fs-actions {
    position: sticky;
    bottom: 0;
    left: 0;
    right: 0;
    padding: 1rem;
    background: #fff;
    border-top: 1px solid #f0f0f0;
    display: flex;
    gap: 0.75rem;
    z-index: 10;
  }
  
  .fs-clear, .fs-apply {
    flex: 1;
    padding: 0.85rem 1rem;
    border-radius: 8px;
    font-weight: 700;
    font-size: 0.95rem;
    transition: all 0.2s ease;
    cursor: pointer;
  }
  
  .fs-clear {
    background: #fff;
    color: #111;
    border: 1px solid #e0e0e0;
  }
  
  .fs-clear:hover {
    background: #f9f9f9;
    border-color: #d0d0d0;
  }
  
  .fs-apply {
    background: #111;
    color: #fff;
    border: none;
  }
  
  .fs-apply:hover {
    background: #333;
  }
}
/* ===== ESTILOS PARA O MODAL DE FILTROS (IGUAL À IMAGEM) ===== */
@media (max-width: 575.98px) {
  .filters-sheet {
    border-radius: 16px 16px 0 0;
    height: auto;
    max-height: 85vh;
  }

  .filters-sheet .offcanvas-header {
    padding: 1.25rem 1.5rem 0.5rem;
    border-bottom: none;
    position: relative;
  }

  .filters-sheet .offcanvas-title {
    font-weight: 700;
    font-size: 1.25rem;
    color: #000;
    text-align: center;
    width: 100%;
  }

  .filters-sheet .offcanvas-body {
    padding: 0 1.5rem 1.5rem;
  }

  /* Seções de filtro */
  .filter-section {
    border-bottom: 1px solid #f0f0f0;
    padding-bottom: 1.5rem;
  }

  .filter-section:last-of-type {
    border-bottom: none;
  }

  .filter-section-title {
    font-weight: 600;
    font-size: 1rem;
    color: #000;
    margin-bottom: 1rem;
  }

  /* Opções de categoria */
  .category-options {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
  }

  .category-label {
    display: flex;
    align-items: center;
    padding: 0.75rem 1rem;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    background: #fff;
    cursor: pointer;
    transition: all 0.2s ease;
    font-weight: 500;
  }

  .category-label.active {
    border-color: #000;
    background-color: #000;
    color: #fff;
  }

  .category-label:hover:not(.active) {
    border-color: #b0b0b0;
  }

  .category-text {
    flex: 1;
  }

  /* Inputs de preço */
  .price-inputs-wrapper {
    display: flex;
    justify-content: center;
  }

  .price-input-group {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    max-width: 200px;
  }

  .price-input {
    flex: 1;
    padding: 0.75rem;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    text-align: center;
    font-weight: 500;
    font-size: 1rem;
    background: #fff;
  }

  .price-input:focus {
    outline: none;
    border-color: #000;
  }

  .price-separator {
    font-weight: 500;
    color: #666;
  }

  /* Tags */
  .tags-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.75rem;
  }

  .tag-label {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0.75rem 0.5rem;
    border: 2px solid #e0e0e0;
    border-radius: 8px;
    background: #fff;
    cursor: pointer;
    transition: all 0.2s ease;
    font-weight: 500;
    text-align: center;
    font-size: 0.9rem;
  }

  .tag-label.active {
    border-color: #000;
    background-color: #f8f8f8;
    color: #000;
  }

  .tag-label:hover:not(.active) {
    border-color: #b0b0b0;
  }

  /* Botão aplicar */
  .filter-actions {
    padding: 1rem 1.5rem 1.5rem;
    background: #fff;
    border-top: 1px solid #f0f0f0;
  }

  .btn-apply-filters {
    width: 100%;
    padding: 1rem;
    background: #000;
    color: #fff;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 1rem;
    cursor: pointer;
    transition: background-color 0.2s ease;
  }

  .btn-apply-filters:hover {
    background: #333;
  }

  /* Remove o grabber e ajusta o botão fechar */
  .fs-grabber {
    display: none;
  }

  .filters-sheet .btn-close {
    position: absolute;
    right: 1.5rem;
    top: 1.25rem;
    margin: 0;
  }
}

/* Garantir que o offcanvas não seja muito alto em dispositivos muito pequenos */
@media (max-width: 375px) {
  .filters-sheet {
    max-height: 80vh;
  }
  
  .filters-sheet .offcanvas-body {
    padding: 0 1rem 1rem;
  }
  
  .filter-actions {
    padding: 0.75rem 1rem 1rem;
  }
}
/* ======= MOBILE – Modal de Filtros (acabamento premium) ======= */
@media (max-width:575.98px){

  /* Sheet */
  .offcanvas.offcanvas-bottom.filters-sheet{
    height:auto !important;
    min-height:78dvh;
    max-height:calc(100dvh - env(safe-area-inset-top,0px) - 8px);
    border-top-left-radius:20px; border-top-right-radius:20px;
    box-shadow: 0 -18px 40px rgba(0,0,0,.18);
  }

  /* Cabeçalho + título elegante */
  .filters-sheet .offcanvas-header{ position:relative; padding: .9rem 1rem .35rem; border:0; }
  .filters-sheet .offcanvas-title{
    font-weight:900; font-size:1.45rem; letter-spacing:.01em; color:#111; width:100%; text-align:left;
  }
  .fs-close{
    width:32px; height:32px; border-radius:999px; background:#f3f4f6 !important; opacity:1;
    box-shadow:0 1px 4px rgba(0,0,0,.06);
  }

  /* Seções */
  .fs-section{ padding:.35rem 0 .65rem; }
  .fs-title{ font-weight:800; color:#111; margin:.1rem 0 .6rem; }

  /* Pílulas (Categoria) – ativo PRETO + texto BRANCO */
  .fs-pills{ display:flex; flex-wrap:wrap; gap:.5rem; }
  .fs-pills .pill{
    padding:.55rem 1rem; border-radius:999px; border:1px solid #e6e8eb; background:#fff; color:#111;
    font-weight:700; line-height:1; transition:.15s ease; cursor:pointer;
  }
  .fs-pills .pill.active{ background:#000; color:#fff; border-color:#000; box-shadow:0 6px 18px rgba(0,0,0,.16); }
  .fs-pills .pill:not(.active):hover{ background:#f6f7f9; }

  /* Chips (Tags) – ativo PRETO + texto BRANCO */
  .fs-chips{ display:flex; flex-wrap:wrap; gap:.5rem; }
  .chip{
    padding:.5rem .95rem; border-radius:999px; border:1px solid #e6e8eb; background:#fff; color:#111;
    font-weight:700; line-height:1; transition:.15s ease; cursor:pointer;
  }
  .chip.active{ background:#000; color:#fff; border-color:#000; box-shadow:0 6px 18px rgba(0,0,0,.16); }

  /* Inputs numéricos da faixa – só visual (lógica idem) */
  .fs-price-inputs{ display:flex; gap:.6rem; margin-top:.6rem; }
  .fs-input{
    flex:1 1 0; border:1px solid #e6e8eb; border-radius:12px; background:#fff;
    padding:.68rem .78rem; font-weight:700; color:#111;
  }
  .fs-input:focus{ border-color:#111; outline:0; box-shadow:0 0 0 3px rgba(0,0,0,.12); }

  /* Slider noUi (linha) – não altera lógica, só aparência */
  .range-slider .noUi-target{ border:0; box-shadow:none; background:#f1f2f4; height:6px; border-radius:999px; }
  .range-slider .noUi-connect{ background:#000; }
  .range-slider .noUi-handle{
    width:22px; height:22px; border-radius:50%; background:#000; border:2px solid #fff;
    box-shadow:0 4px 14px rgba(0,0,0,.18); top:-8px;
  }

  /* Rodapé com dois botões (Limpar / Aplicar) */
  .fs-actions{
    position:fixed; left:0; right:0; bottom:0; display:flex; gap:.65rem;
    padding:.85rem 1rem calc(.85rem + env(safe-area-inset-bottom,0px));
    background:#fff; box-shadow:0 -8px 24px rgba(0,0,0,.08);
  }
  .fs-clear{
    flex:1; border:1px solid #e6e8eb; border-radius:12px; background:#fff; color:#111; font-weight:800; padding:.95rem 1rem;
  }
  .fs-apply{
    flex:1; border:0; border-radius:12px; background:#000; color:#fff; font-weight:800; padding:.95rem 1rem;
    box-shadow:0 10px 22px rgba(0,0,0,.16);
  }
}

/* ========= MODAL MOBILE — Categoria em pílulas (EXATO AO MOCK) ========= */
@media (max-width:575.98px){
  .filters-sheet .cat-pills{
    display:flex;
    gap:.5rem;
    flex-wrap:nowrap;           /* uma linha */
    overflow-x:auto;            /* rolagem horizontal se precisar */
    padding:.25rem 0;
    -webkit-overflow-scrolling: touch;
  }
  .filters-sheet .cat-pills input[type="radio"]{
    position:absolute; left:-9999px; /* esconde mantendo acessibilidade */
  }
  .filters-sheet .cat-pills .pill{
    display:inline-block;
    white-space:nowrap;
    padding:.55rem 1rem;
    border-radius:999px;
    border:1px solid #e6e8eb;   /* borda clarinha */
    background:#fff;
    color:#111;                 /* texto escuro */
    font-weight:700;
    font-size:.9rem;
    line-height:1;
    text-decoration:none;
    user-select:none;
    cursor:pointer;
    transition:background .15s ease, color .15s ease, border-color .15s ease, box-shadow .15s ease;
  }
  .filters-sheet .cat-pills .pill:hover{
    background:#f6f7f9;
  }
  .filters-sheet .cat-pills .pill.active{
    background:#111;            /* “Todos”/ativo cheio */
    color:#fff;
    border-color:#111;
    box-shadow:0 6px 18px rgba(0,0,0,.16);
  }
  /* Acessibilidade: foco visível nas pílulas */
  .filters-sheet .cat-pills .pill:focus-visible{
    outline:2px solid #111;
    outline-offset:2px;
  }
}
/* ===== NOVA ESTRUTURA MOBILE - Filtros acima da busca ===== */
@media (max-width:575.98px){
  .top-controls-mobile{
    background:#fff;
    border-bottom:1px solid var(--border-color);
    padding:.6rem 0 .35rem;
  }

  .mobile-controls-row{
    display:flex;
    align-items:center;
    gap:.75rem;
    padding:0 .75rem .4rem;
  }

  .filters-and-actions-mobile{
    flex-shrink:0;
    margin:0;
    padding:0;
  }

  .filter-toggle-mini{
    width:44px;
    height:44px;
    border-radius:12px;
    background:#fff;
    border:1px solid var(--border-color);
    display:inline-flex;
    align-items:center;
    justify-content:center;
    color:#333;
    transition:all 0.2s ease;
  }

  .filter-toggle-mini:hover,
  .filter-toggle-mini.active{
    border-color:var(--primary-color);
    color:var(--primary-color);
    background:#f8f9fa;
  }

  .mobile-search{
    position:relative;
    flex:1;
    margin:0;
    padding:0;
  }

  .mobile-search-input{
    width:100%;
    border:1px solid var(--border-color);
    background:#f5f6f7;
    border-radius:12px;
    padding:.7rem 2.4rem .7rem .9rem;
    font-weight:600;
    font-size:.95rem;
    outline:none;
    transition:all 0.2s ease;
  }

  .mobile-search-input:focus{
    border-color:var(--primary-color);
    background:#fff;
    box-shadow:0 0 0 2px rgba(121,82,179,0.1);
  }

  .mobile-search .btn-search{
    position:absolute;
    right:1.15rem;
    top:50%;
    transform:translateY(-50%);
    background:transparent;
    border:0;
    color:#6c757d;
    font-size:1rem;
    transition:color 0.2s ease;
  }

  .mobile-search .btn-search:hover{
    color:var(--primary-color);
  }

  /* Ajuste das pílulas de categoria */
  .mobile-top-filters{
    padding:.25rem 0 0;
    border-top:1px solid var(--border-color);
    margin-top:.25rem;
  }

  .mobile-top-filters .filter-scroll{
    padding:.25rem .75rem;
  }

  /* Remove estilos antigos que conflitam */
  .sort-row-mobile{
    margin-top:0;
    border-top:1px solid var(--border-color);
  }
}
/* --- MOBILE: corrigir linhas ao redor do "Ordenar por" --- */
@media (max-width:575.98px){
  /* Deixe a separação das categorias por baixo (não por cima) */
  .mobile-top-filters{
    border-top: 0 !important;
    border-bottom: 1px solid var(--border-color) !important;
  }

  /* No "Ordenar por": sem linha em cima, com linha embaixo */
  .sort-row-mobile{
    border-top: 0 !important;
    border-bottom: 1px solid var(--border-color) !important;
  }
}
/* Espaço maior entre a linha do "Ordenar por" e os produtos (MOBILE) */
@media (max-width:575.98px){
  .sort-row-mobile{
    /* já tem a linha embaixo; aumente o respiro */
    padding-bottom: .75rem;   /* espaço interno até a linha */
    margin-bottom: 1rem;      /* espaço externo até a grade de produtos */
  }

  /* Se quiser ainda mais controle, dá pra forçar o gap só antes da grade */
  .sort-row-mobile + #productsWrap{
    margin-top: 1rem;         /* aumente se precisar (ex.: 1.25rem, 1.5rem) */
  }
}
/* MOBILE: manter só 1 linha acima do "Ordenar por" */
@media (max-width:575.98px){
  /* Categories (pílulas): mantém a linha ao final das categorias */
  .mobile-top-filters{
    border-top: 0 !important;
    border-bottom: 1px solid var(--border-color) !important;
  }

  /* Ordenar por: tira a linha de cima (que fazia a 2ª linha cinza) */
  .sort-row-mobile{
    border-top: 0 !important;
    /* se quiser uma linha abaixo do "Ordenar por", deixe a próxima;
       se não quiser, troque por 'border-bottom: 0' */
    border-bottom: 1px solid var(--border-color) !important;
  }
}
/* === FIX: apenas 1 linha acima do "Ordenar por" (mobile) === */
@media (max-width:575.98px){
  /* NÃO desenhe linha no final das categorias */
  .mobile-top-filters{
    border-bottom: 0 !important;
  }

  /* SIM desenhe linha no início do "Ordenar por" e NENHUMA embaixo dele */
  .sort-row-mobile{
    border-top: 1px solid var(--border-color) !important;
    border-bottom: 0 !important;
  }
}
/* Estilos para o link da imagem */
.product-image-link {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    z-index: 1;
    text-decoration: none;
}

/* Garantir que os botões fiquem acima do link */
.product-img-container .mobile-eye-btn,
.product-img-container .mobile-play-btn,
.product-img-container .video-controls {
    z-index: 2;
    position: relative;
}

/* Manter o cursor pointer apenas para o link da imagem */
.product-image-link {
    cursor: pointer;
}

/* Manter cursor normal para os botões */
.product-img-container button {
    cursor: default;
}
/* ===== CORREÇÕES MOBILE - Altura dos cards e centralização do botão ===== */
@media (max-width: 575.98px) {
  /* Corrigir altura excessiva dos cards */
  .product-card {
    height: auto !important;
    min-height: unset !important;
  }

  /* Ajustar o container do conteúdo para melhor distribuição */
  .product-content {
    padding: 0.75rem 0.75rem 1rem !important;
    display: flex;
    flex-direction: column;
    flex-grow: 1;
    justify-content: space-between;
  }

  /* Ajustar hierarquia tipográfica para ocupar menos espaço */
  .product-title {
    font-size: 0.95rem !important;
    font-weight: 800;
    margin: 0 0 0.2rem !important;
    line-height: 1.2;
    min-height: 2.4rem;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }

  .product-category {
    font-size: 0.72rem !important;
    margin: 0.1rem 0 0.3rem !important;
    line-height: 1.2;
  }

  .product-price {
    font-size: 1rem !important;
    margin: 0.3rem 0 0.5rem !important;
  }

  /* Container das ações mobile - centralizar botões */
  .product-mobile-actions {
    display: flex !important;
    gap: 0.5rem !important;
    margin-top: 0.5rem !important;
    align-items: center;
    justify-content: center;
    width: 100%;
  }

  /* Botões com largura igual e centralizados */
  .product-mobile-actions .btn-mobile-action {
    flex: 1;
    min-width: 0; /* Permite que os botões se ajustem igualmente */
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 0.6rem 0.5rem !important;
    font-size: 0.85rem !important;
  }

  /* Ajustar ícones dos botões */
  .product-mobile-actions .btn-mobile-action i {
    margin-right: 0.3rem;
    font-size: 0.8rem;
  }

  /* Garantir que o botão "Adicionar" ocupe espaço consistente */
  .product-mobile-actions .btn-add {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  /* Ajuste específico para o botão "Ver detalhes" */
  .product-mobile-actions .btn-outline-primary {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  /* Melhorar a distribuição vertical geral do card */
  .product-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    gap: 0.8rem !important;
  }

  /* Ajuste fino na imagem para manter proporção */
  .product-img-container {
    padding-top: 100% !important;
  }

  /* Remover qualquer margem extra que possa estar causando altura excessiva */
  .product-card > * {
    margin-bottom: 0;
  }

  /* Garantir que as tags não ocupem espaço no mobile */
  .product-tags {
    display: none !important;
  }
}

/* ===== AJUSTES ADICIONAIS PARA MOBILE PEQUENO ===== */
@media (max-width: 380px) {
  .product-mobile-actions {
    flex-direction: column;
    gap: 0.4rem !important;
  }

  .product-mobile-actions .btn-mobile-action {
    width: 100%;
    flex: none;
  }

  .product-title {
    font-size: 0.9rem !important;
    min-height: 2.2rem;
  }

  .product-content {
    padding: 0.6rem 0.6rem 0.8rem !important;
  }
}

/* ===== CORREÇÃO PARA CARDS COM CONTEÚDO VARIÁVEL ===== */
@media (max-width: 575.98px) {
  .product-card {
    display: flex;
    flex-direction: column;
  }

  .product-content {
    flex: 1;
    display: flex;
    flex-direction: column;
  }

  /* Empurrar as ações para o final do card */
  .product-mobile-actions {
    margin-top: auto;
    padding-top: 0.5rem;
  }

  /* Garantir preço sempre visível */
  .product-price {
    margin-bottom: 0.5rem !important;
  }
}
/* ===== MOBILE CTA – Adicionar / Ver detalhes (acabamento premium) ===== */
@media (max-width:575.98px){
  .product-mobile-actions{
    display:flex !important;
    gap:.6rem !important;
    align-items:center; justify-content:center;
    margin-top:.6rem !important;
  }

  /* moldura base idêntica pros dois botões */
  .product-mobile-actions .btn-mobile-action{
    flex:1 1 0 !important;
    min-width:0 !important;
    display:inline-flex !important;
    align-items:center; justify-content:center;
    height:46px;                        /* altura consistente */
    padding:0 .95rem !important;
    border-radius:999px !important;     /* pílula */
    font-weight:800 !important;
    font-size:.92rem !important;
    letter-spacing:.02em;
    text-transform:uppercase;
    box-shadow:0 10px 22px rgba(121,82,179,.14);
    transition:transform .12s ease, box-shadow .2s ease, filter .2s ease, background .2s ease, border-color .2s ease, color .2s ease;
  }
  .product-mobile-actions .btn-mobile-action i{
    font-size:1rem; margin-right:.45rem;
  }

  /* — Adicionar (roxo gradiente, destaque) — */
  .product-mobile-actions .btn-add{
    border:0 !important;
    color:#fff !important;
    background:linear-gradient(135deg, var(--primary-color), var(--primary-dark)) !important;
    position:relative; overflow:hidden;
  }
  .product-mobile-actions .btn-add::after{
    content:""; position:absolute; inset:0; border-radius:inherit;
    background:linear-gradient(120deg, rgba(255,255,255,.18), transparent 35%, transparent 65%, rgba(255,255,255,.10));
    opacity:0; transition:opacity .25s ease;
  }
  .product-mobile-actions .btn-add:hover{
    transform:translateY(-1px);
    box-shadow:0 14px 26px rgba(121,82,179,.22);
    filter:brightness(1.02);
  }
  .product-mobile-actions .btn-add:hover::after{ opacity:.18; }
  .product-mobile-actions .btn-add:active{
    transform:translateY(0); box-shadow:0 8px 18px rgba(121,82,179,.18);
  }

  /* — Ver detalhes (clean, com borda e tom suave) — */
  .product-mobile-actions .btn-outline-primary{
    background:#fff !important;
    color:#4b3a6e !important;                 /* tom mais elegante que o roxo puro */
    border:2px solid rgba(121,82,179,.25) !important;
  }
  .product-mobile-actions .btn-outline-primary:hover{
    border-color:var(--primary-light) !important;
    color:var(--primary-dark) !important;
    box-shadow:0 10px 22px rgba(121,82,179,.12);
    transform:translateY(-1px);
  }
  .product-mobile-actions .btn-outline-primary:active{
    transform:translateY(0);
    box-shadow:0 6px 16px rgba(121,82,179,.10);
  }

  /* Acessibilidade/foco */
  .product-mobile-actions .btn-mobile-action:focus-visible{
    outline:0;
    box-shadow:0 0 0 3px rgba(121,82,179,.25) !important;
  }

  /* Estado desabilitado (se usar disabled) */
  .product-mobile-actions .btn-mobile-action:disabled{
    opacity:.6; filter:grayscale(20%);
    box-shadow:none; transform:none;
    cursor:not-allowed;
  }

  /* Telas bem pequenas: empilha bonito */
  @media (max-width:380px){
    .product-mobile-actions{ flex-direction:column; }
    .product-mobile-actions .btn-mobile-action{ width:100%; }
  }
}
/* OFFCANVAS-FILTROS: footer sticky e conteúdo com respiro suficiente */
@media (max-width:575.98px){
  #filtersSheet .offcanvas-body{
    /* dá espaço para o footer não cobrir as tags (altura ~68–88px) */
    padding-bottom: calc(88px + env(safe-area-inset-bottom, 0px)) !important;
    overflow-y: auto;
    overscroll-behavior: contain;
  }
  #filtersSheet .fs-actions{
    position: sticky !important;
    bottom: 0 !important;
    left: auto !important;
    right: auto !important;
    padding: .85rem 1rem calc(.85rem + env(safe-area-inset-bottom,0px)) !important;
    background:#fff !important;
    box-shadow: 0 -8px 24px rgba(0,0,0,.08) !important;
    z-index: 10;
  }
}
/* MOBILE: encolher o modal do produto */
@media (max-width: 575.98px){
  #productModal .modal-dialog{
    /* largura máxima menor no mobile */
    --bs-modal-width: 340px;          /* ajuste: 320–380px */
    margin: 1rem auto;                /* centralizado */
  }
  #productModal .modal-content{
    border-radius: 14px;
    box-shadow: 0 12px 28px rgba(0,0,0,.25);
    display: flex;
    max-height: 80vh;                 /* não passa de 80% da tela */
  }
  #productModal .modal-header,
  #productModal .modal-footer{ flex: 0 0 auto; }
  #productModal .modal-body{
    flex: 1 1 auto;
    overflow: auto;                   /* conteúdo rola dentro */
    padding: .9rem;
  }
}
@media (max-width: 575.98px){
  #productModal .modal-content{ max-height: 70vh; } /* antes 80vh */
}



</style>
<style id="fix-mobile-cards-and-buttons">
/* ===== FIXES FINAIS – MOBILE ===== */
@media (max-width:575.98px){

  /* 1) Padroniza a “vitrine”: todas as imagens quadradas e sem variação de altura */
  .product-img-container{
    padding-top: 100% !important;   /* força quadrado */
    background: #f7f7f7 !important;
  }
  .product-img{
    object-fit: cover !important;   /* cobre sem distorcer */
    width: 100% !important;
    height: 100% !important;
  }

  /* 2) Conteúdo do card com alturas consistentes */
  .product-card{
    display: flex !important;
    flex-direction: column !important;
    height: auto !important;
    min-height: unset !important;
  }
  .product-content{
    flex: 1 1 auto !important;
    display: flex !important;
    flex-direction: column !important;
    justify-content: space-between !important;
    padding: .75rem .75rem 1rem !important;
  }
  .product-title{
    font-size: .95rem !important;
    font-weight: 800 !important;
    line-height: 1.2 !important;
    margin: 0 0 .2rem !important;
    min-height: 2.4rem !important;     /* 2 linhas */
    display: -webkit-box !important;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .product-category{ font-size: .72rem !important; margin: .1rem 0 .3rem !important; }
  .product-price{ font-size: 1rem !important; margin: .3rem 0 .5rem !important; }

  /* 3) Botões de mídia (olho e play) SEMPRE no canto inferior DIREITO */
  .product-img-container .mobile-eye-btn,
  .product-img-container .mobile-play-btn{
    position: absolute !important;
    bottom: 10px !important;
    left: auto !important;     /* impede “colar” à esquerda caso exista regra antiga */
    z-index: 30 !important;    /* acima de overlay e stretched-link */
    display: flex !important;  /* garante visibilidade no mobile */
  }
  /* ordem: PLAY no canto, OLHO um pouco à esquerda do play */
  .product-img-container .mobile-play-btn{
    right: 10px !important;
  }
  .product-img-container .mobile-eye-btn{
    right: 58px !important;    /* 44px do play + ~14px de respiro */
  }

  /* 4) Ações no rodapé do card centralizadas e com larguras iguais */
  .product-mobile-actions{
    margin-top: auto !important;
    display: flex !important;
    gap: .5rem !important;
    justify-content: center !important;
  }
  .product-mobile-actions .btn-mobile-action{
    flex: 1 1 0 !important;
    min-width: 0 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: .6rem .5rem !important;
    font-size: .85rem !important;
  }
}
/* ===== THUMB UNIFORME – todas as capas 1:1, centralizadas, sem corte ===== */
.product-img-container{
  position: relative !important;
  aspect-ratio: 1 / 1;          /* sempre quadrado */
  padding-top: 0 !important;    /* não usa mais o truque do padding */
  background: #fff !important;  /* fundo neutro igual pra todas */
  overflow: hidden;
}

.product-img{
  position: absolute !important;
  inset: 0 !important;          /* top/right/bottom/left: 0 */
  width: 100% !important;
  height: 100% !important;
  object-fit: contain !important; /* mostra a peça inteira, sem cropar */
  object-position: center center !important;
  background: transparent !important;
  transform: none !important;     /* evita “zoom” forçado que dá ideia de tamanhos diferentes */
}

/* Mantém seu efeito de hover só no desktop (opcional) */
@media (min-width: 768px){
  .product-card:hover .product-img{
    transform: scale(1.02);      /* bem sutil para não “quebrar” a padronização */
    transition: transform .25s ease;
  }
}


/* ===== MOBILE: reduzir a “gordura” dos CTAs ===== */
@media (max-width:575.98px){
  .product-mobile-actions .btn-mobile-action{
    min-height: 50px !important;   /* antes 58px */
    padding: 0 1rem !important;    /* um pouco menos de respiro lateral */
    font-size: .95rem !important;  /* levemente menor */
    line-height: 1.05 !important;
    border-radius: 999px !important;
  }
  .product-mobile-actions .btn-mobile-action i{
    font-size: 1rem;                /* mantém proporcional */
  }

  /* sombra mais discreta no “Adicionar” */
  .product-mobile-actions .btn-add{
    box-shadow: 0 12px 22px rgba(121,82,179,.18) !important;
  }

  /* telas muito pequenas continuam confortáveis */
  @media (max-width:380px){
    .product-mobile-actions .btn-mobile-action{
      min-height: 48px !important;
      width: 100%;
    }
  }
}
/* ===== MOBILE: texto menor e botões menos "gordinhos" ===== */
@media (max-width:575.98px){
  .product-mobile-actions{
    gap: .55rem !important;
    margin-top: .55rem !important;
  }

  .product-mobile-actions .btn-mobile-action{
    /* reduz altura e "corpo" */
    min-height: 44px !important;      /* antes ~50–58 */
    padding: 0 .9rem !important;      /* menos respiro lateral */
    border-radius: 999px !important;
    /* reduz a escrita */
    font-size: .88rem !important;     /* antes .95rem+ */
    font-weight: 700 !important;      /* um pouco menos pesado */
    letter-spacing: .01em !important;
    text-transform: none !important;  /* tira CAPS para parecer menor */
    line-height: 1.05 !important;
    gap: .4rem !important;            /* espaço entre ícone e texto */
  }
  .product-mobile-actions .btn-mobile-action i{
    font-size: .95rem !important;
    margin-right: 0 !important;       /* já usamos gap acima */
  }

  /* versão outline mais leve */
  .product-mobile-actions .btn-outline-primary{
    border-width: 1.5px !important;
  }

  /* sombra mais discreta no "Adicionar" */
  .product-mobile-actions .btn-add{
    box-shadow: 0 10px 20px rgba(121,82,179,.16) !important;
  }

  /* telas muito pequenas ainda confortáveis */
  @media (max-width:360px){
    .product-mobile-actions .btn-mobile-action{
      min-height: 42px !important;
      padding: 0 .8rem !important;
      font-size: .86rem !important;
      gap: .35rem !important;
    }
  }
}

/* FIX: celulares grandes (576–767px) */
@media (min-width:576px) and (max-width:767.98px){
  .product-mobile-actions{
    display: flex !important;
    gap: .6rem !important;
    justify-content: center;
    align-items: center;
  }
  .product-mobile-actions .btn-mobile-action{
    flex: 1 1 0 !important; /* cada botão ocupa metade */
    min-width: 0 !important;
    height: 46px !important;
    font-size: .92rem !important;
    border-radius: 999px !important;
  }
}
@media (min-width:576px) and (max-width:767.98px){
  .product-mobile-actions{ flex-direction: column; gap: .5rem !important; }
  .product-mobile-actions .btn-mobile-action{ width: 100% !important; }
}
/* Stack obrigatório nos celulares grandes (576–767.98px) */
@media (min-width:576px) and (max-width:767.98px){
  .product-mobile-actions{ 
    flex-direction: column !important; 
    align-items: stretch !important;
  }
  /* anula o flex:1 que você definiu antes nessa mesma faixa */
  .product-mobile-actions .btn-mobile-action{
    flex: 0 0 auto !important;
  }
}
/* ===== CORREÇÃO PARA BOTÕES EM CELULARES MAIORES ===== */
@media (min-width: 576px) and (max-width: 767.98px) {
  .product-mobile-actions {
    flex-direction: row !important;
    align-items: center !important;
    gap: 0.6rem !important;
  }
  
  .product-mobile-actions .btn-mobile-action {
    flex: 1 1 0 !important;
    min-width: 0 !important;
    height: 46px !important;
    font-size: 0.92rem !important;
    border-radius: 999px !important;
  }
}

/* ===== BOTÕES EMPILHADOS APENAS EM TELAS MUITO PEQUENAS ===== */
@media (max-width: 380px) {
  .product-mobile-actions {
    flex-direction: column !important;
    gap: 0.5rem !important;
  }
  
  .product-mobile-actions .btn-mobile-action {
    width: 100% !important;
  }
}
/* ===== CORREÇÃO PARA BOTÕES EMPILHADOS EM TODOS OS MOBILES ===== */
@media (max-width: 767.98px) {
  .product-mobile-actions {
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 0.5rem !important;
  }
  
  .product-mobile-actions .btn-mobile-action {
    width: 100% !important;
    flex: none !important;
    min-width: 0 !important;
    height: 46px !important;
    font-size: 0.92rem !important;
    border-radius: 999px !important;
  }
}

/* ===== BOTÕES LADO A LADO APENAS NO DESKTOP ===== */
@media (min-width: 768px) {
  .product-mobile-actions {
    flex-direction: row !important;
    gap: 0.6rem !important;
  }
  
  .product-mobile-actions .btn-mobile-action {
    flex: 1 1 0 !important;
  }
}
</style>

<!-- Link para noUiSlider (para o slider de preço) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/nouislider@14.6.3/distribute/nouislider.min.css">
<script src="https://cdn.jsdelivr.net/npm/nouislider@14.6.3/distribute/nouislider.min.js"></script>

<!-- Catalog Section -->
<section class="catalog-section py-5">
  
    <div class="container">
       
        <!-- Cabeçalho do Catálogo -->
        <div class="catalog-header">
            <h1 class="catalog-title"><?php echo $titulo_pagina; ?></h1>
            <p class="catalog-subtitle">Descubra nossa coleção exclusiva de joias.</p>
        </div>
        
        <!-- Botão para mostrar/esconder filtros em dispositivos móveis -->
        <button class="filter-toggle" type="button" onclick="toggleFilters()">
            <i class="fas fa-filter"></i> Mostrar Filtros
        </button>
        
        <div class="row">
          <!-- MOBILE: busca acima dos filtros -->
<!-- MOBILE: Controles superiores reorganizados -->
<div class="top-controls-mobile d-md-none">
  <!-- Primeira linha: Botão filtros + Busca -->
  <div class="mobile-controls-row">
    <!-- Botão Filtros à esquerda -->
    <div class="filters-and-actions-mobile">
      <button class="filter-toggle-mini" type="button"
              data-bs-toggle="offcanvas" data-bs-target="#filtersSheet"
              aria-controls="filtersSheet">
        <i class="fas fa-filter"></i>
      </button>
    </div>

    <!-- Busca à direita -->
    <form class="mobile-search" action="catalogo.php" method="get">
      <!-- preserva filtros ativos -->
      <?php if ($tipo): ?><input type="hidden" name="tipo" value="<?= htmlspecialchars($tipo) ?>"><?php endif; ?>
      <?php if ($tag): ?><input type="hidden" name="tag" value="<?= htmlspecialchars($tag) ?>"><?php endif; ?>
      <input type="hidden" name="ordenacao" value="<?= htmlspecialchars($ordenacao) ?>">
      <?php if ($preco_min !== null): ?><input type="hidden" name="preco_min" value="<?= htmlspecialchars($preco_min) ?>"><?php endif; ?>
      <?php if ($preco_max !== null): ?><input type="hidden" name="preco_max" value="<?= htmlspecialchars($preco_max) ?>"><?php endif; ?>

      <input
        type="search"
        name="q"
        value="<?= htmlspecialchars($busca) ?>"
        placeholder="Buscar produtos..."
        aria-label="Buscar produtos"
        class="mobile-search-input">
      <button type="submit" class="btn-search" aria-label="Buscar">
        <i class="fas fa-search"></i>
      </button>
    </form>
  </div>

  <!-- Segunda linha: Categorias em pílulas -->
  <nav class="mobile-top-filters" aria-label="Categorias">
    <div class="filter-scroll">
      <a href="catalogo.php<?= gerarUrlFiltro(['tipo' => null]) ?>"
         class="pill <?= !$tipo ? 'active' : '' ?>">Tudo</a>

      <?php foreach ($tipos_disponiveis as $t): ?>
        <a href="catalogo.php<?= gerarUrlFiltro(['tipo' => $t]) ?>"
           class="pill <?= ($tipo === $t) ? 'active' : '' ?>">
          <?= htmlspecialchars($t) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </nav>
</div>
<!-- MOBILE: Ordenar por (visual do mock) -->
<div class="sort-row-mobile d-md-none">
  <span class="label">Ordenar por:</span>
  <div class="select-wrap">
    <select id="ordenacao_mobile" class="sort-select-mobile"
            onchange="window.location.href='catalogo.php<?= gerarUrlFiltro(['ordenacao' => '']) ?>'+this.value">
      <option value="nome_asc"  <?= $ordenacao=='nome_asc'  ? 'selected' : '' ?>>Mais relevantes</option>
      <option value="nome_desc" <?= $ordenacao=='nome_desc' ? 'selected' : '' ?>>Nome (Z–A)</option>
      <option value="preco_asc" <?= $ordenacao=='preco_asc' ? 'selected' : '' ?>>Preço (Menor–Maior)</option>
      <option value="preco_desc"<?= $ordenacao=='preco_desc'? 'selected' : '' ?>>Preço (Maior–Menor)</option>
    </select>
    <i class="fas fa-chevron-down chevron"></i>
  </div>
</div>

            <!-- Sidebar / Filters -->
            <div class="col-lg-3 filter-sidebar">
                <form action="catalogo.php" method="get" id="filter-form">
                    <!-- Manter os filtros atuais -->
                    <?php if ($tipo): ?>
                        <input type="hidden" name="tipo" value="<?php echo $tipo; ?>">
                    <?php endif; ?>
                    
                    <!-- Filtro de Categorias -->
                    <div class="filter-card">
                        <div class="filter-header">
                            <h5 class="filter-title">Categorias</h5>
                        </div>
                        <div class="filter-body">
                            <ul class="filter-list">
                                <li class="filter-item">
                                    <a href="catalogo.php<?php echo gerarUrlFiltro(['tipo' => null]); ?>" class="filter-link <?php echo !$tipo ? 'active' : ''; ?>">
                                        Todas as Joias
                                        <span class="filter-count"><?php echo count($produtos); ?></span>
                                    </a>
                                </li>
                                <?php foreach ($tipos_disponiveis as $tipo_item): ?>
                                    <?php 
                                    // Contar produtos deste tipo
                                    $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM produtos WHERE tipo = :tipo");
                                    $stmt_count->bindParam(':tipo', $tipo_item);
                                    $stmt_count->execute();
                                    $count = $stmt_count->fetchColumn();
                                    ?>
                                    <li class="filter-item">
                                        <a href="catalogo.php<?php echo gerarUrlFiltro(['tipo' => $tipo_item]); ?>" class="filter-link <?php echo $tipo == $tipo_item ? 'active' : ''; ?>">
                                            <?php echo $tipo_item; ?>
                                            <span class="filter-count"><?php echo $count; ?></span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                    
                    <!-- Filtro de Preço -->
                    <div class="filter-card">
                        <div class="filter-header">
                            <h5 class="filter-title">Preço</h5>
                        </div>
                        <div class="filter-body">
                            <div class="range-slider" id="price-range"></div>
                            <div class="price-inputs">
                                <div class="price-input">
                                    <label for="preco_min" class="form-label">Mínimo</label>
                                    <input type="number" class="form-control" id="preco_min" name="preco_min" value="<?php echo $preco_min; ?>" min="<?php echo $preco_min_db; ?>" max="<?php echo $preco_max_db; ?>">
                                </div>
                                <div class="price-input">
                                    <label for="preco_max" class="form-label">Máximo</label>
                                    <input type="number" class="form-control" id="preco_max" name="preco_max" value="<?php echo $preco_max; ?>" min="<?php echo $preco_min_db; ?>" max="<?php echo $preco_max_db; ?>">
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Filtro de Tags -->
                    <div class="filter-card">
                        <div class="filter-header">
                            <h5 class="filter-title">Tags</h5>
                        </div>
                        <div class="filter-body">
                            <div class="tag-cloud">
                                <?php foreach ($todas_tags as $tag_item): ?>
                                    <a href="catalogo.php<?php echo gerarUrlFiltro(['tag' => $tag == $tag_item ? null : $tag_item]); ?>" class="tag-item <?php echo $tag == $tag_item ? 'active' : ''; ?>">
                                        <?php echo $tag_item; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Botões de Ação -->
                    <div class="filter-actions">
                        <button type="submit" class="btn-filter">Aplicar Filtros</button>
                        <a href="#" id="btnClearDesktop" class="btn-filter-reset">Limpar Filtros</a>

                    </div>
                </form>
            </div>
            
            <!-- Products Grid -->
            <div class="col-lg-9">
                <!-- Ordenação e Contagem -->
                <div class="sort-container d-none d-md-flex">
                    <span class="results-count"><?php echo count($produtos); ?> produtos encontrados</span>
                    <div class="sort-options">
                        <span class="sort-label">Ordenar por:</span>
                        <select class="sort-select" id="ordenacao" name="ordenacao" onchange="window.location.href='catalogo.php<?php echo gerarUrlFiltro(['ordenacao' => '']); ?>'+this.value">
                            <option value="nome_asc" <?php echo $ordenacao == 'nome_asc' ? 'selected' : ''; ?>>Nome (A-Z)</option>
                            <option value="nome_desc" <?php echo $ordenacao == 'nome_desc' ? 'selected' : ''; ?>>Nome (Z-A)</option>
                            <option value="preco_asc" <?php echo $ordenacao == 'preco_asc' ? 'selected' : ''; ?>>Preço (Menor-Maior)</option>
                            <option value="preco_desc" <?php echo $ordenacao == 'preco_desc' ? 'selected' : ''; ?>>Preço (Maior-Menor)</option>
                        </select>
                    </div>
                </div>
                <div id="productsWrap">
                <!-- Grid de Produtos -->
                <?php if (!empty($produtos)): ?>
                    <div class="product-grid">
                    <?php foreach ($produtos as $produto): ?>
    <?php 
    $isOut = ((int)($produto['estoque_total'] ?? 0) <= 0); 
    // Verificar se há vídeos
    $media = json_decode($produto['imagens_json'] ?? '[]', true) ?: [];
    $videos = array_filter($media, function($url) {
        return preg_match('/\.(mp4|webm|ogg|mov|m4v)$/i', $url);
    });
    $hasVideos = !empty($videos);
    $multipleVideos = count($videos) > 1;
    ?>
    <div class="product-card <?= $isOut ? 'out-of-stock' : '' ?>">
<!-- Dentro do loop foreach dos produtos, modifique a parte da imagem: -->
<div class="product-img-container"
     data-images='<?= htmlspecialchars($produto["imagens_json"] ?? "[]", ENT_QUOTES) ?>'
     onmouseenter="startSlideshow(this)"
     onmouseleave="stopSlideshow(this)">
    
    <!-- Link envolvendo a imagem -->
    <a href="produto.php?id=<?= (int)$produto['id'] ?>" class="product-image-link">
        <!-- Imagem principal -->
        <img src="<?= $produto['imagem_principal'] ?: '/placeholder.svg?height=400&width=600'; ?>"
             alt="<?= htmlspecialchars($produto['nome']) ?>"
             class="product-img active">
        
        <!-- Overlay para melhor contraste -->
        <div class="product-overlay"></div>
    </a>
    
    <?php if ($isOut): ?>
        <div class="soldout-badge">ESGOTADO</div>
    <?php endif; ?>

    <!-- Botão olho (apenas mobile) -->
    <button type="button" class="mobile-eye-btn d-md-none"
            aria-label="Ver imagens" title="Ver imagens"
            onclick="event.preventDefault(); event.stopPropagation(); openImageGallery(this);">
        <i class="fas fa-eye"></i>
    </button>

    <!-- Botão play (apenas mobile) - SÓ MOSTRAR SE HOUVER VÍDEOS -->
    <?php if ($hasVideos): ?>
    <button type="button" class="mobile-play-btn d-md-none <?= $multipleVideos ? 'has-multiple' : '' ?>"
            aria-label="Reproduzir vídeo" title="Reproduzir vídeo"
            onclick="event.preventDefault(); event.stopPropagation(); playVideoInCard(this);">
        <i class="fas fa-play"></i>
    </button>
    <?php endif; ?>

 
   
</div>
          
    <div class="product-content">
      <h4 class="product-title">
        <a href="produto.php?id=<?= (int)$produto['id'] ?>"><?= htmlspecialchars($produto['nome']) ?></a>
      </h4>

     <p class="product-category"><?= htmlspecialchars($produto['tipo']) ?></p>

<?php
$base = (float)$produto['preco'];
$desc = aplicar_desconto($base, (float)$descontoAtivo['percentual']);
?>
<div class="d-flex flex-wrap align-items-center gap-2 mt-1">
  <?php if ($desc['tem_desconto']): ?>
    <span class="text-muted" style="text-decoration:line-through">
      <?= formatarPreco($base) ?>
    </span>
    <span class="product-price m-0">
      <?= formatarPreco($desc['preco_final']) ?>
    </span>
    <span class="badge bg-success">
      -<?= (int)$desc['percentual'] ?>%
    </span>
    <?php if (!empty($descontoAtivo['nome'])): ?>
      <span class="badge bg-dark-subtle text-dark fw-semibold">
        <?= htmlspecialchars($descontoAtivo['nome']) ?>
      </span>
    <?php endif; ?>
  <?php else: ?>
    <p class="product-price m-0"><?= formatarPreco($base) ?></p>
  <?php endif; ?>
</div>



      <?php if (!empty($produto['tags'])): ?>
        <div class="product-tags">
          <?php foreach (explode(',', $produto['tags']) as $tag_item):
                $tag_item = trim($tag_item);
                if (!$tag_item) continue; ?>
            <a href="catalogo.php<?= gerarUrlFiltro(['tag' => $tag_item]) ?>" class="product-tag">
              <?= htmlspecialchars($tag_item) ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Ações mobile: esconder “Adicionar” se esgotado -->
      <!-- Ações no card -->
<!-- Ações no card -->
<div class="mt-3 d-flex align-items-stretch gap-2 product-mobile-actions flex-sm-column flex-md-row w-100">

  <?php if (!$isOut): ?>
  <!-- "Adicionar" em TODAS as telas — agora À ESQUERDA -->
<!-- Botão "Adicionar" em TODAS as telas — agora À ESQUERDA -->
<button
 type="button"
  class="btn btn-add btn-mobile-action order-1 w-100"

  data-id="<?= (int)$produto['id'] ?>"
  data-nome="<?= htmlspecialchars((string)$produto['nome'], ENT_QUOTES, 'UTF-8') ?>"
  data-tipo="<?= htmlspecialchars((string)$produto['tipo'], ENT_QUOTES, 'UTF-8') ?>"
  data-img="<?= htmlspecialchars((string)($produto['imagem_principal'] ?: '/placeholder.svg?height=400&width=600'), ENT_QUOTES, 'UTF-8') ?>"

  data-combos='<?= htmlspecialchars($produto["combos_json"] ?? "[]", ENT_QUOTES) ?>'
  data-images='<?= htmlspecialchars($produto["imagens_json"] ?? "[]", ENT_QUOTES) ?>'
  data-def-size="<?= htmlspecialchars($produto['tamanho_padrao'] ?? '', ENT_QUOTES) ?>"
  data-def-color="<?= htmlspecialchars($produto['cor_padrao'] ?? '', ENT_QUOTES) ?>"
  data-def-material="<?= htmlspecialchars($produto['material_padrao'] ?? '', ENT_QUOTES) ?>"
  data-def-estoque="<?= (int)($produto['estoque_padrao'] ?? 0) ?>"
  data-def-preco="<?= htmlspecialchars((string)$produto['preco'], ENT_QUOTES) ?>"

  data-desc-pct="<?= number_format((float)($descontoAtivo['percentual'] ?? 0), 2, '.', '') ?>"
  data-desc-nome="<?= htmlspecialchars($descontoAtivo['nome'] ?? 'Desconto', ENT_QUOTES, 'UTF-8') ?>"

  onclick="
    event.preventDefault(); event.stopPropagation();
    openProductModal(
      event,
      Number(this.dataset.id),
      this.dataset.nome,
      '',                                  // preço formatado: deixa o modal calcular
      this.dataset.tipo,
      this.dataset.img,
      this.dataset.combos,
      this.dataset.images
    );
    if (window.productModal) { window.productModal.show(); }
  "
>
  <i class="fas fa-cart-plus"></i> Adicionar
</button>


  <?php endif; ?>

  <!-- "Ver detalhes" só no mobile — fica à direita -->
  <a href="produto.php?id=<?= (int)$produto['id'] ?>"
     class="btn btn-outline-primary btn-mobile-action order-2 d-block d-md-none">
    <i class="fas fa-info-circle me-1"></i> Ver detalhes
  </a>

</div>
 <a class="stretched-link" href="produto.php?id=<?= (int)$produto['id'] ?>"></a>
</div>

  </div>
<?php endforeach; ?>

                    </div>
                <?php else: ?>
                    <div class="no-products-alert">
                        <div class="no-products-icon">
                            <i class="fas fa-search"></i>
                        </div>
                        <h3 class="no-products-text">Nenhum produto encontrado com os filtros selecionados.</h3>
                        <a href="catalogo.php" class="btn-filter">Ver Todos os Produtos</a>
                    </div>
                <?php endif; ?>
                </div>
            </div>
        </div>
    </div>


</section>

<?php require_once 'includes/product-modal.php'; ?>
<!-- GALERIA: Modal de imagens (uma única vez na página) -->
<div class="modal fade" id="imageGalleryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-fullscreen-sm-down modal-dialog-centered">
    <div class="modal-content bg-dark text-white">
      <div class="modal-header border-0">
        <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
     <div class="modal-body p-0">
  <div class="gallery-wrapper">

    <!-- MÍDIA CENTRAL + SETAS -->
    <div id="imageGalleryCarousel"
         class="carousel slide"
         data-bs-ride="false"
         data-bs-interval="false"
         data-bs-touch="false">
      <div class="carousel-inner" id="galleryInner"></div>

      <!-- Setas laterais -->
      <button class="carousel-control-prev" type="button"
              data-bs-target="#imageGalleryCarousel" data-bs-slide="prev">
        <span class="carousel-control-prev-icon" aria-hidden="true"></span>
        <span class="visually-hidden">Anterior</span>
      </button>
      <button class="carousel-control-next" type="button"
              data-bs-target="#imageGalleryCarousel" data-bs-slide="next">
        <span class="carousel-control-next-icon" aria-hidden="true"></span>
        <span class="visually-hidden">Próxima</span>
      </button>
    </div>

    <!-- TIRA-TEIMA DE MINIATURAS -->
    <div class="gallery-thumbs" id="galleryThumbs" aria-label="Miniaturas"></div>
  </div>
</div>

      </div>
    </div>
  </div>
</div>
<!-- MOBILE: Folha de Filtros (bottom-sheet) -->
<!-- MOBILE: Folha de Filtros (bottom-sheet) - ATUALIZADO -->
<div class="offcanvas offcanvas-bottom d-md-none filters-sheet" tabindex="-1" id="filtersSheet"
     aria-labelledby="filtersSheetLabel" data-bs-scroll="true" data-bs-backdrop="true">
  <div class="offcanvas-header">
    <h5 class="offcanvas-title" id="filtersSheetLabel">Filtros</h5>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
  </div>

  <div class="offcanvas-body">
    <form id="mobileFiltersForm" action="catalogo.php" method="get" novalidate>

      <!-- Preservar estado atual -->
      <?php if ($busca !== ''): ?><input type="hidden" name="q" value="<?= htmlspecialchars($busca) ?>"><?php endif; ?>
      <input type="hidden" name="ordenacao" value="<?= htmlspecialchars($ordenacao) ?>">

      <!-- Categoria (pílulas estilo mock) -->
<div class="fs-section">
  <div class="fs-title">Categoria</div>

  <div class="cat-pills" role="radiogroup" aria-label="Categoria">
    <?php
      // id seguro para o "Todos"
      $idTodos = 'mf-tipo-todos';
    ?>
    <input type="radio" id="<?= $idTodos ?>" name="tipo" value="" class="visually-hidden" <?= !$tipo ? 'checked' : '' ?>>
    <label for="<?= $idTodos ?>" class="pill <?= !$tipo ? 'active' : '' ?>">Todos</label>

    <?php foreach ($tipos_disponiveis as $t):
      $id = 'mf-tipo-'.preg_replace('/[^a-z0-9]+/i','-', $t);
    ?>
      <input type="radio"
             id="<?= $id ?>"
             name="tipo"
             value="<?= htmlspecialchars($t) ?>"
             class="visually-hidden"
             <?= ($tipo === $t ? 'checked' : '') ?>>
      <label for="<?= $id ?>" class="pill <?= ($tipo === $t ? 'active' : '') ?>">
        <?= htmlspecialchars($t) ?>
      </label>
    <?php endforeach; ?>
  </div>
</div>


      <!-- Faixa de Preço -->
      <!-- Faixa de Preço (linha + inputs) -->
<div class="fs-section">
  <div class="fs-title">Faixa de Preço</div>
  <div id="price-range-mobile" class="range-slider"></div>

  <div class="fs-price-inputs">
    <input type="number" inputmode="numeric" id="mf_preco_min_in" class="fs-input" value="<?= (int)$preco_min ?>">
    <input type="number" inputmode="numeric" id="mf_preco_max_in" class="fs-input" value="<?= (int)$preco_max ?>">
  </div>

  <!-- estes mantêm os valores que serão enviados -->
  <input type="hidden" id="mf_preco_min" name="preco_min" value="<?= (int)$preco_min ?>">
  <input type="hidden" id="mf_preco_max" name="preco_max" value="<?= (int)$preco_max ?>">
</div>


      <!-- Tags -->
      <?php if (!empty($todas_tags)): ?>
      <div class="filter-section mb-4">
        <h6 class="filter-section-title mb-3">Tags</h6>
        <div class="tags-grid">
          <?php foreach ($todas_tags as $tg): 
            $isActive = ($tag === $tg); ?>
            <div class="tag-option">
             <input type="radio" id="tag-<?= preg_replace('/[^a-z0-9]+/i','-', $tg) ?>"
       name="tag" value="<?= htmlspecialchars($tg) ?>"
       <?= $isActive ? 'checked' : '' ?> class="visually-hidden">
<label for="tag-<?= preg_replace('/[^a-z0-9]+/i','-', $tg) ?>"
       class="tag-label <?= $isActive ? 'active' : '' ?>">
  <?= htmlspecialchars($tg) ?>
</label>

            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </form>
  </div>
  
  <!-- Botão Aplicar -->
  <div class="fs-actions">
  <button type="button" class="fs-clear" id="fsClearBtn">Limpar filtros</button>
  <button
  type="button"
  class="fs-apply"
  onclick="applyMobileFilters(event)"
>
  Aplicar Filtros
</button>


</div>

</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Modificar a função de abertura da galeria para suportar autoplay
function openImageGallery(btn) {
  const container = btn.closest('.product-img-container');
  if (!container) return;
      stopVideoInCard(container.querySelector('.mobile-play-btn'));


  let media = [];
  try { media = JSON.parse(container.getAttribute('data-images') || '[]') || []; }
  catch(e) { media = []; }

  // Incluir a imagem principal se não estiver na lista
  const mainImgEl = container.querySelector('img.product-img.active') || container.querySelector('img.product-img');
  const mainSrc = mainImgEl ? mainImgEl.getAttribute('src') : null;
  if (mainSrc && !media.includes(mainSrc)) {
    media.unshift(mainSrc);
  }

  if (!media.length) return;

  const inner = document.getElementById('galleryInner');
  const indicators = document.getElementById('galleryIndicators');
  inner.innerHTML = '';
  indicators.innerHTML = '';

  media.forEach((src, idx) => {
    const isVideo = /\.(mp4|webm|ogg|mov|m4v)$/i.test(src);
    const item = document.createElement('div');
    item.className = 'carousel-item' + (idx === 0 ? ' active' : '');

    if (isVideo) {
      item.innerHTML = `
        <div class="d-flex align-items-center justify-content-center w-100"
             style="height:80vh;background:#000">
          <video src="${src}" controls playsinline preload="metadata"
                 style="max-width:100%;max-height:100%;" class="gallery-video">
          </video>
        </div>
      `;
    } else {
      item.innerHTML = `
        <img src="${src}" class="d-block w-100"
             alt="Mídia ${idx+1}" style="object-fit:contain; max-height: 80vh;">
      `;
    }

    inner.appendChild(item);

    const ind = document.createElement('button');
    ind.type = 'button';
    ind.setAttribute('data-bs-target', '#imageGalleryCarousel');
    ind.setAttribute('data-bs-slide-to', String(idx));
    ind.setAttribute('aria-label', 'Slide ' + (idx+1));
    if (idx === 0) { 
      ind.classList.add('active'); 
      ind.setAttribute('aria-current', 'true'); 
    }
    indicators.appendChild(ind);
  });

  const modalEl = document.getElementById('imageGalleryModal');
  const modal = bootstrap?.Modal?.getOrCreateInstance(modalEl);
  
  // Configurar autoplay para vídeos
  setupVideoAutoplay();
  
  modal?.show();
}

// Função para configurar autoplay de vídeos
function setupVideoAutoplay() {
  const carousel = document.getElementById('imageGalleryCarousel');
  if (!carousel) return;

  // Pausar todos os vídeos quando o carousel mudar
  carousel.addEventListener('slide.bs.carousel', function () {
    carousel.querySelectorAll('video').forEach(v => {
      try { 
        v.pause();
        v.currentTime = 0;
      } catch(_) {}
    });
  });

  // Play no vídeo quando se tornar ativo
  carousel.addEventListener('slid.bs.carousel', function () {
    const activeItem = carousel.querySelector('.carousel-item.active');
    if (activeItem) {
      const video = activeItem.querySelector('video');
      if (video) {
        // Pequeno delay para garantir que o vídeo está visível
        setTimeout(() => {
          try {
            video.play().catch(e => {
              console.log('Autoplay bloqueado:', e);
              // Se autoplay for bloqueado, pelo menos mostrar controles
              video.controls = true;
            });
          } catch (e) {
            console.log('Erro ao reproduzir vídeo:', e);
          }
        }, 300);
      }
    }
  });

  // Play no vídeo inicial se for o primeiro item
  const firstVideo = carousel.querySelector('.carousel-item.active video');
  if (firstVideo) {
    setTimeout(() => {
      try {
        firstVideo.play().catch(e => {
          console.log('Autoplay inicial bloqueado:', e);
          firstVideo.controls = true;
        });
      } catch (e) {
        console.log('Erro ao reproduzir vídeo inicial:', e);
      }
    }, 500);
  }
}

// Também modificar a função openVideoGallery para usar a mesma lógica
function openVideoGallery(btn) {
  const container = btn.closest('.product-img-container');
  if (!container) return;
    stopVideoInCard(container.querySelector('.mobile-play-btn'));

  let media = [];
  try { media = JSON.parse(container.getAttribute('data-images') || '[]') || []; }
  catch(e) { media = []; }

  // Filtrar apenas vídeos
  const videos = media.filter(u => /\.(mp4|webm|ogg|mov|m4v)$/i.test(String(u || '')));

  if (!videos.length) {
    alert('Este produto não possui vídeos.');
    return;
  }

  const inner = document.getElementById('galleryInner');
  const indicators = document.getElementById('galleryIndicators');
  inner.innerHTML = '';
  indicators.innerHTML = '';

  videos.forEach((src, idx) => {
    const item = document.createElement('div');
    item.className = 'carousel-item' + (idx === 0 ? ' active' : '');
    item.innerHTML = `
      <div class="d-flex align-items-center justify-content-center w-100"
           style="height:80vh;background:#000">
        <video src="${src}" controls playsinline preload="metadata"
               style="max-width:100%;max-height:100%;" class="gallery-video">
        </video>
      </div>
    `;
    inner.appendChild(item);

    const ind = document.createElement('button');
    ind.type = 'button';
    ind.setAttribute('data-bs-target', '#imageGalleryCarousel');
    ind.setAttribute('data-bs-slide-to', String(idx));
    ind.setAttribute('aria-label', 'Vídeo ' + (idx+1));
    if (idx === 0) { 
      ind.classList.add('active'); 
      ind.setAttribute('aria-current', 'true'); 
    }
    indicators.appendChild(ind);
  });

  const modalEl = document.getElementById('imageGalleryModal');
  const modal = bootstrap?.Modal?.getOrCreateInstance(modalEl);
  
  // Configurar autoplay para vídeos
  setupVideoAutoplay();
  
  modal?.show();
}
(function(){
  const carEl = document.getElementById('imageGalleryCarousel');
  if (!carEl) return;

  // Garante que está sem autoplay e sem touch (caso o HTML não tenha sido atualizado)
  bootstrap.Carousel.getOrCreateInstance(carEl, { interval: false, touch: false });

  // Pausa vídeos quando trocar de slide
  carEl.addEventListener('slide.bs.carousel', () => {
    carEl.querySelectorAll('video').forEach(v => { try { v.pause(); } catch(_){} });
  });
})();
// Função para tocar vídeo diretamente no card
// Função para tocar vídeo diretamente no card com sequência automática
// Variável global para controlar o vídeo atual
let currentVideoPlayer = null;

// Função para tocar vídeo diretamente no card com sequência automática
function playVideoInCard(btn) {
    const container = btn.closest('.product-img-container');
    if (!container) return;

    // Parar vídeo anterior se estiver tocando em outro card
    if (currentVideoPlayer && currentVideoPlayer.container !== container) {
        stopVideoInCard(currentVideoPlayer.btn);
    }

    // Buscar vídeos disponíveis
    let media = [];
    try { 
        media = JSON.parse(container.getAttribute('data-images') || '[]') || []; 
    } catch(e) { 
        media = []; 
    }
    
    const videos = media.filter(u => /\.(mp4|webm|ogg|mov|m4v)$/i.test(String(u || '')));
    
    if (videos.length === 0) {
        alert('Este produto não possui vídeos.');
        return;
    }

    // Encontrar ou criar elemento de vídeo
    let video = container.querySelector('.product-video');
    
    if (!video) {
        // Criar elemento de vídeo
        // DEPOIS
video = document.createElement('video');
video.className = 'product-video';
video.playsInline = true;              // iOS inline
video.setAttribute('playsinline','');  // redundância pro Safari
video.preload = "metadata";
video.muted = false;                   // queremos som (há gesto do usuário)
video.volume = 1;
container.appendChild(video);

    }

    // Verificar se já está tocando
    if (video.classList.contains('playing')) {
        stopVideoInCard(btn);
        return;
    }

    // Configurar o player de vídeo
    setupVideoPlayer(container, video, btn, videos);
}

// Configurar o player de vídeo
function setupVideoPlayer(container, video, btn, videos, startIndex = 0) {
  let currentVideoIndex = startIndex;

  // Para qualquer outro vídeo ativo em outros cards
  document.querySelectorAll('.product-video.playing').forEach(other => {
    if (other !== video) {
      other.pause();
      other.currentTime = 0;
      other.classList.remove('playing');
      const obtn = other.closest('.product-img-container')?.querySelector('.mobile-play-btn');
      if (obtn) { obtn.classList.remove('playing'); obtn.removeAttribute('data-video-count'); }
    }
  });

  function playCurrentVideo() {
    const url = videos[currentVideoIndex];

    // limpar handlers anteriores
    video.onended = null;
    video.onerror = null;

    // configurar mídia corretamente
    // DEPOIS
video.pause();
video.loop = false;
video.removeAttribute('src');
video.src = url;
video.load();

// como houve clique no botão, podemos tocar com som
video.muted = false;
video.volume = 1;
           // *** ESSENCIAL *** recarrega o novo vídeo

    // estado visual
    video.classList.add('playing');
    btn.classList.add('playing');
    if (videos.length > 1) btn.setAttribute('data-video-count', `${currentVideoIndex+1}/${videos.length}`);
    else btn.removeAttribute('data-video-count');

    // atualizar “player global”
    currentVideoPlayer = { container, video, btn, videos, currentIndex: currentVideoIndex };

    // handlers
    video.onended = () => {
      if (currentVideoIndex < videos.length - 1) {
        currentVideoIndex++;
        currentVideoPlayer.currentIndex = currentVideoIndex; // espelha
        playCurrentVideo();         // avança e já começa
      } else {
        stopVideoInCard(btn);       // acabou a fila
      }
    };

    video.onerror = () => {
      if (currentVideoIndex < videos.length - 1) {
        currentVideoIndex++;
        currentVideoPlayer.currentIndex = currentVideoIndex;
        playCurrentVideo();         // tenta o próximo
      } else {
        stopVideoInCard(btn);
        alert('Não foi possível reproduzir os vídeos deste produto.');
      }
    };

    // tocar
    // DEPOIS
video.play().catch(() => {
  // se algum navegador travar, tente novamente mantendo o som
  video.muted = false;
  video.play().catch(()=>{ /* silencia se ainda falhar, mas em mobile com clique não deve */ });
});

  }

  playCurrentVideo();
}

// Função auxiliar para obter tipo de vídeo
function getVideoType(ext) {
    const types = {
        'mp4': 'video/mp4',
        'webm': 'video/webm',
        'ogg': 'video/ogg',
        'mov': 'video/quicktime',
        'm4v': 'video/mp4'
    };
    return types[ext] || 'video/mp4';
}

// Função para parar vídeo no card
function stopVideoInCard(btn) {
  const container = btn?.closest('.product-img-container');
  if (!container) return;

  const video = container.querySelector('.product-video');
  const playBtn = container.querySelector('.mobile-play-btn');

  if (video) {
    try {
      video.pause();
      video.currentTime = 0;
      // zera áudio e desmonta a fonte p/ matar som fantasma no iOS
      video.muted = true;
      video.removeAttribute('src');
      video.load();
    } catch(_) {}
    video.classList.remove('playing');
    // limpa handlers
    video.onended = null;
    video.onerror = null;
  }

  if (playBtn) {
    playBtn.classList.remove('playing');
    playBtn.removeAttribute('data-video-count');
  }

  if (window.currentVideoPlayer && window.currentVideoPlayer.container === container) {
    window.currentVideoPlayer = null;
  }
}

// Função para pular para o próximo vídeo manualmente
function nextVideoInCard(btn) {
  const container = btn.closest('.product-img-container');
  if (!container || !currentVideoPlayer || currentVideoPlayer.container !== container) return;
  const playBtn = container.querySelector('.mobile-play-btn');
  const videoEl = container.querySelector('.product-video') || (()=>{ const v=document.createElement('video'); v.className='product-video'; v.playsInline=true; v.preload='metadata'; container.appendChild(v); return v; })();
  const nextIndex = currentVideoPlayer.currentIndex + 1;
  if (nextIndex >= currentVideoPlayer.videos.length) return;
  setupVideoPlayer(container, videoEl, playBtn, currentVideoPlayer.videos, nextIndex);
}

function previousVideoInCard(btn) {
  const container = btn.closest('.product-img-container');
  if (!container || !currentVideoPlayer || currentVideoPlayer.container !== container) return;
  const playBtn = container.querySelector('.mobile-play-btn');
  const videoEl = container.querySelector('.product-video') || (()=>{ const v=document.createElement('video'); v.className='product-video'; v.playsInline=true; v.preload='metadata'; container.appendChild(v); return v; })();
  const prevIndex = currentVideoPlayer.currentIndex - 1;
  if (prevIndex < 0) return;
  setupVideoPlayer(container, videoEl, playBtn, currentVideoPlayer.videos, prevIndex);
}


// Parar todos os vídeos quando a página for descarregada ou quando mudar de aba
window.addEventListener('beforeunload', function() {
    document.querySelectorAll('.product-video.playing').forEach(video => {
        video.pause();
        video.currentTime = 0;
    });
    currentVideoPlayer = null;
});

window.addEventListener('pagehide', function() {
    document.querySelectorAll('.product-video.playing').forEach(video => {
        video.pause();
        video.currentTime = 0;
    });
    currentVideoPlayer = null;
});

// Parar vídeos quando o modal for aberto
function openImageGallery(btn) {
    const container = btn.closest('.product-img-container');
    if (!container) return;

    // Parar vídeo se estiver tocando no card
    stopVideoInCard(container.querySelector('.mobile-play-btn'));

    let media = [];
    try { media = JSON.parse(container.getAttribute('data-images') || '[]') || []; }
    catch(e) { media = []; }

    // Incluir a imagem principal se não estiver na lista
    const mainImgEl = container.querySelector('img.product-img.active') || container.querySelector('img.product-img');
    const mainSrc = mainImgEl ? mainImgEl.getAttribute('src') : null;
    if (mainSrc && !media.includes(mainSrc)) {
        media.unshift(mainSrc);
    }

    if (!media.length) return;

    const inner = document.getElementById('galleryInner');
    const indicators = document.getElementById('galleryIndicators');
    inner.innerHTML = '';
    indicators.innerHTML = '';

    media.forEach((src, idx) => {
        const isVideo = /\.(mp4|webm|ogg|mov|m4v)$/i.test(src);
        const item = document.createElement('div');
        item.className = 'carousel-item' + (idx === 0 ? ' active' : '');

        if (isVideo) {
            item.innerHTML = `
                <div class="d-flex align-items-center justify-content-center w-100"
                     style="height:80vh;background:#000">
                <video src="${src}" controls playsinline preload="metadata"
                       style="max-width:100%;max-height:100%;" class="gallery-video">
                </video>
                </div>
            `;
        } else {
            item.innerHTML = `
                <img src="${src}" class="d-block w-100"
                     alt="Mídia ${idx+1}" style="object-fit:contain; max-height: 80vh;">
            `;
        }

        inner.appendChild(item);

        const ind = document.createElement('button');
        ind.type = 'button';
        ind.setAttribute('data-bs-target', '#imageGalleryCarousel');
        ind.setAttribute('data-bs-slide-to', String(idx));
        ind.setAttribute('aria-label', 'Slide ' + (idx+1));
        if (idx === 0) { 
            ind.classList.add('active'); 
            ind.setAttribute('aria-current', 'true'); 
        }
        indicators.appendChild(ind);
    });

    const modalEl = document.getElementById('imageGalleryModal');
    const modal = bootstrap?.Modal?.getOrCreateInstance(modalEl);
    
    // Configurar autoplay para vídeos
    setupVideoAutoplay();
    
    modal?.show();
}

function openVideoGallery(btn) {
    const container = btn.closest('.product-img-container');
    if (!container) return;

    // Parar vídeo se estiver tocando no card
    stopVideoInCard(container.querySelector('.mobile-play-btn'));

    let media = [];
    try { media = JSON.parse(container.getAttribute('data-images') || '[]') || []; }
    catch(e) { media = []; }

    // Filtrar apenas vídeos
    const videos = media.filter(u => /\.(mp4|webm|ogg|mov|m4v)$/i.test(String(u || '')));

    if (!videos.length) {
        alert('Este produto não possui vídeos.');
        return;
    }

    const inner = document.getElementById('galleryInner');
    const indicators = document.getElementById('galleryIndicators');
    inner.innerHTML = '';
    indicators.innerHTML = '';

    videos.forEach((src, idx) => {
        const item = document.createElement('div');
        item.className = 'carousel-item' + (idx === 0 ? ' active' : '');
        item.innerHTML = `
            <div class="d-flex align-items-center justify-content-center w-100"
                 style="height:80vh;background:#000">
            <video src="${src}" controls playsinline preload="metadata"
                   style="max-width:100%;max-height:100%;" class="gallery-video">
            </video>
            </div>
        `;
        inner.appendChild(item);

        const ind = document.createElement('button');
        ind.type = 'button';
        ind.setAttribute('data-bs-target', '#imageGalleryCarousel');
        ind.setAttribute('data-bs-slide-to', String(idx));
        ind.setAttribute('aria-label', 'Vídeo ' + (idx+1));
        if (idx === 0) { 
            ind.classList.add('active'); 
            ind.setAttribute('aria-current', 'true'); 
        }
        indicators.appendChild(ind);
    });

    const modalEl = document.getElementById('imageGalleryModal');
    const modal = bootstrap?.Modal?.getOrCreateInstance(modalEl);
    
    // Configurar autoplay para vídeos
    setupVideoAutoplay();
    
    modal?.show();
}
// Atualizar a função do botão play no HTML
// No seu loop PHP, atualize o botão play para:
// onclick="event.preventDefault(); event.stopPropagation(); playVideoInCard(this);"
</script>


<script>
    // Inicializar o slider de preço
    document.addEventListener('DOMContentLoaded', function() {
        var priceSlider = document.getElementById('price-range');
        
        if (priceSlider) {
            noUiSlider.create(priceSlider, {
                start: [<?php echo $preco_min; ?>, <?php echo $preco_max; ?>],
                connect: true,
                step: 1,
                range: {
                    'min': <?php echo $preco_min_db; ?>,
                    'max': <?php echo $preco_max_db; ?>
                },
                format: {
                    to: function (value) {
                        return Math.round(value);
                    },
                    from: function (value) {
                        return Math.round(value);
                    }
                }
            });
            
            // Atualizar os inputs quando o slider mudar
            priceSlider.noUiSlider.on('update', function (values, handle) {
                var value = values[handle];
                
                if (handle) {
                    document.getElementById('preco_max').value = value;
                } else {
                    document.getElementById('preco_min').value = value;
                }
            });
            
            // Atualizar o slider quando os inputs mudarem
            document.getElementById('preco_min').addEventListener('change', function () {
                priceSlider.noUiSlider.set([this.value, null]);
            });
            
            document.getElementById('preco_max').addEventListener('change', function () {
                priceSlider.noUiSlider.set([null, this.value]);
            });
        }
        
        // Verificar se o modal e os scripts necessários estão carregados
        if (typeof bootstrap !== 'undefined' && document.getElementById('productModal')) {
            // Inicializar o modal Bootstrap
            window.productModal = new bootstrap.Modal(document.getElementById('productModal'));
        } else {
            console.error('Bootstrap ou elemento do modal não encontrado');
        }
    });
    
    // Função para mostrar/esconder filtros em dispositivos móveis
   function toggleFilters() {
  // No MOBILE: abre o bottom-sheet e sai
  if (window.matchMedia('(max-width: 575.98px)').matches){
    bootstrap.Offcanvas.getOrCreateInstance('#filtersSheet').show();
    return;
  }

  // Desktop/tablet: mantém o comportamento antigo (sidebar)
  const filterSidebar = document.querySelector('.filter-sidebar');
  const filterToggle  = document.querySelector('.filter-toggle');

  if (!filterSidebar) return;
  const isOpen = filterSidebar.classList.toggle('show');

  if (filterToggle) {
    filterToggle.innerHTML = isOpen
      ? '<i class="fas fa-times"></i> Esconder Filtros'
      : '<i class="fas fa-filter"></i> Mostrar Filtros';
  }
}
    
    // Função para abrir o modal de produto
    
    
    // Funções para controlar a quantidade no modal
    function increaseModalQuantity() {
    const input = document.getElementById('modalQuantity');
    const value = parseInt(input.value);
    // Remove a verificação do limite máximo
    input.value = value + 1;
}

function decreaseModalQuantity() {
    const input = document.getElementById('modalQuantity');
    const value = parseInt(input.value);
    if (value > 1) {
        input.value = value - 1;
    }
}
</script>

<script>
// Sistema de slideshow simplificado (sem bolinhas)
class ProductSlideshow {
    constructor(container) {
        this.container = container;
        this.images = this.parseImages(container.getAttribute('data-images'));
        this.currentIndex = 0;
        this.interval = null;
        this.speed = 2000; // 2 segundos entre transições
        this.isAnimating = false;
        
        if (this.images.length > 1) {
            this.preloadImages();
        }
    }
    
  parseImages(imagesJson) {
  try {
    const all = JSON.parse(imagesJson) || [];
    // Só imagens no slideshow do card
    return all.filter(u => /\.(jpe?g|png|gif|webp|avif)$/i.test(u));
  } catch (e) {
    console.error('Erro ao parsear imagens:', e);
    return [];
  }
}

    
    preloadImages() {
        this.images.forEach(src => {
            const img = new Image();
            img.src = src;
        });
    }
    
    start() {
        if (this.images.length <= 1 || this.interval) return;
        
        this.interval = setInterval(() => {
            this.nextSlide();
        }, this.speed);
    }
    
    stop() {
        if (this.interval) {
            clearInterval(this.interval);
            this.interval = null;
        }
    }
    
    nextSlide() {
        if (this.isAnimating) return;
        
        this.isAnimating = true;
        const nextIndex = (this.currentIndex + 1) % this.images.length;
        this.transitionToSlide(nextIndex);
    }
    
    transitionToSlide(newIndex) {
        const currentImg = this.container.querySelector('.product-img.active');
        const newImg = document.createElement('img');
        
        // Configurar nova imagem
        newImg.className = 'product-img';
        newImg.src = this.images[newIndex];
        newImg.alt = currentImg.alt;
        
        // Inserir nova imagem
        this.container.appendChild(newImg);
        
        // Forçar reflow
        newImg.offsetHeight;
        
        // Animar transição
        setTimeout(() => {
            currentImg.classList.add('fade-out');
            newImg.classList.add('active');
            
            setTimeout(() => {
                currentImg.remove();
                this.currentIndex = newIndex;
                this.isAnimating = false;
            }, 500);
        }, 50);
    }
}

// Mapa para armazenar instâncias dos slideshows
const slideshowInstances = new Map();

function startSlideshow(container) {
    // Se já existe uma instância, apenas reinicia
    if (slideshowInstances.has(container)) {
        const slideshow = slideshowInstances.get(container);
        slideshow.start();
        return;
    }
    
    // Cria nova instância
    const slideshow = new ProductSlideshow(container);
    if (slideshow.images.length > 1) {
        slideshowInstances.set(container, slideshow);
        slideshow.start();
    }
}

function stopSlideshow(container) {
    const slideshow = slideshowInstances.get(container);
    if (slideshow) {
        slideshow.stop();
    }
}

// Otimização para performance
document.addEventListener('DOMContentLoaded', function() {
    // Pré-processa os containers com múltiplas imagens
    const containers = document.querySelectorAll('.product-img-container[data-images]');
    containers.forEach(container => {
        try {
            const images = JSON.parse(container.getAttribute('data-images'));
            if (Array.isArray(images) && images.length > 1) {
                // Pré-cria a instância mas não inicia
                const slideshow = new ProductSlideshow(container);
                slideshowInstances.set(container, slideshow);
            }
        } catch (e) {
            console.error('Erro ao inicializar slideshow:', e);
        }
    });
});

// Cleanup quando a página for descarregada
window.addEventListener('beforeunload', function() {
    document.querySelectorAll('.product-video.playing').forEach(video => {
        video.pause();
        video.currentTime = 0;
        video.onended = null;
        video.onerror = null;
    });
});

// Parar vídeos quando o modal for fechado
document.getElementById('imageGalleryModal')?.addEventListener('hidden.bs.modal', function() {
    document.querySelectorAll('.gallery-video').forEach(video => {
        video.pause();
        video.currentTime = 0;
    });
});
</script>
<script>
function buildGallery(media){
  const inner = document.getElementById('galleryInner');
  const thumbs = document.getElementById('galleryThumbs');
  if(!inner || !thumbs) return;

  inner.innerHTML = '';
  thumbs.innerHTML = '';

  // cria slides
  media.forEach((src, idx) => {
    const isVideo = /\.(mp4|webm|ogg|mov|m4v)$/i.test(src);

    // slide principal
    const item = document.createElement('div');
    item.className = 'carousel-item' + (idx === 0 ? ' active' : '');
    item.innerHTML = isVideo
      ? `<video src="${src}" controls playsinline webkit-playsinline preload="metadata"></video>`
      : `<img src="${src}" alt="Mídia ${idx+1}">`;
    inner.appendChild(item);

    // miniatura
    const t = document.createElement('button');
    t.type = 'button';
    t.className = 'gallery-thumb' + (idx === 0 ? ' active' : '');
    t.innerHTML = isVideo
      ? `<video src="${src}" muted playsinline preload="metadata"></video><span class="play-badge">▶</span>`
      : `<img src="${src}" alt="Miniatura ${idx+1}">`;
    t.addEventListener('click', () => {
      const car = bootstrap.Carousel.getOrCreateInstance('#imageGalleryCarousel', { interval:false, touch:false });
      car.to(idx);
    });
    thumbs.appendChild(t);
  });

  // autoplay e sync da miniatura ativa
  const carEl = document.getElementById('imageGalleryCarousel');
  const car = bootstrap.Carousel.getOrCreateInstance(carEl, { interval:false, touch:false });

  carEl.addEventListener('slide.bs.carousel', () => {
    carEl.querySelectorAll('video').forEach(v => { try{ v.pause(); v.currentTime = 0; }catch{} });
  });

  carEl.addEventListener('slid.bs.carousel', () => {
    const activeIdx = [...carEl.querySelectorAll('.carousel-item')].findIndex(el => el.classList.contains('active'));
    // ativa thumb correspondente
    document.querySelectorAll('.gallery-thumb').forEach((th,i) => th.classList.toggle('active', i===activeIdx));
    // tenta tocar vídeo se o slide ativo é vídeo
    const vid = carEl.querySelector('.carousel-item.active video');
    if (vid) setTimeout(()=> vid.play().catch(()=>{}), 200);
  });

  // tenta dar play no primeiro se for vídeo
  const firstVid = carEl.querySelector('.carousel-item.active video');
  if (firstVid) setTimeout(()=> firstVid.play().catch(()=>{}), 300);
}

// —— Entradas públicas ——
function openImageGallery(btn){
  const container = btn.closest('.product-img-container');
  if (!container) return;

  // fecha vídeo-in-card se houver
  try{ stopVideoInCard(container.querySelector('.mobile-play-btn')); }catch{}

  let media = [];
  try { media = JSON.parse(container.getAttribute('data-images') || '[]') || []; } catch(e){}

  // injeta capa se não estiver
  const mainImgEl = container.querySelector('img.product-img.active') || container.querySelector('img.product-img');
  const mainSrc = mainImgEl ? mainImgEl.getAttribute('src') : null;
  if (mainSrc && !media.includes(mainSrc)) media.unshift(mainSrc);

  if (!media.length) return;

  buildGallery(media);

  bootstrap.Modal.getOrCreateInstance('#imageGalleryModal').show();
}

function openVideoGallery(btn){
  const container = btn.closest('.product-img-container');
  if (!container) return;

  try{ stopVideoInCard(container.querySelector('.mobile-play-btn')); }catch{}

  let all = [];
  try { all = JSON.parse(container.getAttribute('data-images') || '[]') || []; } catch(e){}

  const videos = all.filter(u => /\.(mp4|webm|ogg|mov|m4v)$/i.test(String(u||'')));
  if (!videos.length){ alert('Este produto não possui vídeos.'); return; }

  buildGallery(videos);

  bootstrap.Modal.getOrCreateInstance('#imageGalleryModal').show();
}
</script>
<script>
function toggleFilters() {
  const filterSidebar = document.querySelector('.filter-sidebar');
  const oldToggle = document.querySelector('.filter-toggle');         // botão roxo (oculto no mobile)
  const miniToggle = document.querySelector('.filter-toggle-mini');   // botão novo do mobile

  const isOpen = filterSidebar.classList.toggle('show');

  if (oldToggle) {
    oldToggle.innerHTML = isOpen
      ? '<i class="fas fa-times"></i> Esconder Filtros'
      : '<i class="fas fa-filter"></i> Mostrar Filtros';
  }
  if (miniToggle) {
    miniToggle.classList.toggle('active', isOpen);
    miniToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  }
}
</script>
<script>
// ====== Utils ======
function debounce(fn, delay=300){
  let t; 
  return (...args)=>{ clearTimeout(t); t=setTimeout(()=>fn.apply(this,args), delay); };
}
function getParams(overrides={}){
  const params = new URLSearchParams(window.location.search);
  for (const [k,v] of Object.entries(overrides)){
    if (v===null || v===undefined || v==='') params.delete(k);
    else params.set(k, v);
  }
  return params;
}

// ====== Live Search ======
document.addEventListener('DOMContentLoaded', () => {
  const input = document.querySelector('input[name="q"]'); // seu campo de busca
  const wrap  = document.getElementById('productsWrap');
  if (!input || !wrap) return;

  // Spinner simples (opcional)
  function setLoading(is){
    wrap.classList.toggle('is-loading', !!is);
  }

  const doSearch = debounce(async (q) => {
    const params = getParams({ q });
    const url    = 'catalogo.php?' + params.toString();

    try{
      setLoading(true);
      const resp = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      const html = await resp.text();

      const doc  = new DOMParser().parseFromString(html, 'text/html');
      const newWrap = doc.querySelector('#productsWrap');
      if (newWrap){
        wrap.innerHTML = newWrap.innerHTML;
      }

      // Atualiza a contagem do desktop, se existir lá
      const newCount = doc.querySelector('.results-count')?.textContent;
      const countEl  = document.querySelector('.results-count');
      if (newCount && countEl) countEl.textContent = newCount;

      // Atualiza a URL (sem reload)
      window.history.replaceState(null, '', url);
    }catch(e){
      console.error('Erro na busca ao digitar:', e);
    }finally{
      setLoading(false);
    }
  }, 300);

  input.addEventListener('input', (e) => doSearch(e.target.value));
});
</script>
<script>
(function(){
  // 1) Abrir sheet no mobile
  const openFilterSheet = () => {
    const oc = bootstrap.Offcanvas.getOrCreateInstance('#filtersSheet');
    oc.show();
  };

  // Intercepta seus botões existentes:
  document.addEventListener('click', (e)=>{
    const t = e.target.closest('.filter-toggle, .filter-toggle-mini');
    if (!t) return;
    if (window.matchMedia('(max-width: 575.98px)').matches){
      e.preventDefault();
      openFilterSheet();
    }
  });

  // 2) Slider mobile (noUiSlider)
  document.addEventListener('DOMContentLoaded', function(){
    const slider = document.getElementById('price-range-mobile');
    if (!slider) return;

    const minDb = <?= (int)$preco_min_db ?>, maxDb = <?= (int)$preco_max_db ?>;
    const startMin = <?= (int)$preco_min ?>, startMax = <?= (int)$preco_max ?>;

    noUiSlider.create(slider, {
      start: [startMin, startMax],
      connect: true,
      step: 1,
      range: { min: minDb, max: maxDb },
      format: {
        to: v => Math.round(v),
        from: v => Math.round(v)
      }
    });

    const inMin = document.getElementById('mf_preco_min_in');
    const inMax = document.getElementById('mf_preco_max_in');
    const hidMin = document.getElementById('mf_preco_min');
    const hidMax = document.getElementById('mf_preco_max');

    slider.noUiSlider.on('update', (vals, handle)=>{
      const v = vals[handle];
      if (handle === 0){ inMin.value = v; hidMin.value = v; }
      else { inMax.value = v; hidMax.value = v; }
    });

    inMin.addEventListener('change', ()=> slider.noUiSlider.set([inMin.value, null]));
    inMax.addEventListener('change', ()=> slider.noUiSlider.set([null, inMax.value]));
  });

  // 3) Pílulas categoria: refletir estado visual
  document.addEventListener('change', (e)=>{
    if (e.target.name === 'tipo'){
      const group = e.target.form?.querySelectorAll('.fs-pills .pill');
      group?.forEach(l => l.classList.toggle('active', l.htmlFor === e.target.id));
    }
  });

  // 4) Chips de tags (seleção única)

// Clique nas labels de tag: mantém seleção única e permite desmarcar a ativa
document.addEventListener('click', function(e){
  const label = e.target.closest('.tag-label');
  if (!label || !label.htmlFor) return;

  const input = document.getElementById(label.htmlFor);
  if (!input || input.name !== 'tag') return;

  if (input.type === 'radio') {
    // se já está checado, permitir "desmarcar"
    if (input.checked) {
      // impede que o browser recoloque como checked
      e.preventDefault();
      input.checked = false;
      label.classList.remove('active');
      // remove ativo dos demais só por garantia
      document.querySelectorAll('.tag-label').forEach(l => l.classList.remove('active'));
      return;
    }
  }

  // marca este e desmarca os demais
  document.querySelectorAll('input[name="tag"]').forEach(i => i.checked = false);
  document.querySelectorAll('.tag-label').forEach(l => l.classList.remove('active'));

  input.checked = true;
  label.classList.add('active');
});


  // 5) Aplicar via AJAX (atualiza grade e fecha sheet)
// HOTFIX: coleta explícita dos filtros do modal (sem perder valores)

(function(){
  const form = document.getElementById('mobileFiltersForm');
  if (!form) return;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();

    const params = new URLSearchParams();
    killMobileKeyboard();

    // busca/ordenação
    const q   = form.querySelector('input[name="q"]')?.value?.trim();
    const ord = form.querySelector('input[name="ordenacao"]')?.value;
    if (q)   params.set('q', q);
    if (ord) params.set('ordenacao', ord);

    // categoria
    const tipoEl = form.querySelector('input[name="tipo"]:checked');
    if (tipoEl && tipoEl.value !== '') params.set('tipo', tipoEl.value);

    // preço
    const pmin = form.querySelector('#mf_preco_min')?.value;
    const pmax = form.querySelector('#mf_preco_max')?.value;
    if (pmin !== undefined && pmin !== '') params.set('preco_min', pmin);
    if (pmax !== undefined && pmax !== '') params.set('preco_max', pmax);

    // TAG  ✅
    const tagEl = form.querySelector('input[name="tag"]:checked');
    if (tagEl) params.set('tag', tagEl.value);

    const url = 'catalogo.php?' + params.toString();

    try{
      const resp = await fetch(url, { headers: { 'X-Requested-With':'XMLHttpRequest' } });
      const html = await resp.text();
      const doc  = new DOMParser().parseFromString(html, 'text/html');

      const newWrap = doc.querySelector('#productsWrap');
      if (newWrap) document.getElementById('productsWrap').innerHTML = newWrap.innerHTML;

      const newCount = doc.querySelector('.results-count')?.textContent;
      const countEl  = document.querySelector('.results-count');
      if (newCount && countEl) countEl.textContent = newCount;

      history.replaceState(null, '', url);
      closeFiltersSheet();

    }catch(err){
      window.location.href = url; // fallback
    }
  });
})();


})();
</script>

<script>
(function(){
  const sheet = document.getElementById('filtersSheet');

  function sizeSheet(){
    if (!sheet) return;
    const vp = (window.visualViewport && window.visualViewport.height) || window.innerHeight;
    const header = sheet.querySelector('.offcanvas-header');
    const body   = sheet.querySelector('.offcanvas-body');

    // altura desejada = header + conteúdo + folguinha
    const desired = Math.min(vp, header.offsetHeight + body.scrollHeight + 16);
    const minH    = Math.max(vp * 0.78, 380); // 78% da viewport, nunca menor que ~380px

    sheet.style.height = Math.min(Math.max(desired, minH), vp) + 'px';
  }

  sheet?.addEventListener('shown.bs.offcanvas', sizeSheet);
  window.addEventListener('resize', () => {
    if (sheet?.classList.contains('show')) sizeSheet();
  });
})();
</script>
<script>
(function(){
  const sheet   = document.getElementById('filtersSheet');
  const form    = document.getElementById('mobileFiltersForm');
  const clearBt = document.getElementById('fsClearBtn');

  // Expor min/max do DB pro reset
  const MIN_DB = <?= (int)$preco_min_db ?>;
  const MAX_DB = <?= (int)$preco_max_db ?>;

  function getSlider(){ return document.getElementById('price-range-mobile')?.noUiSlider; }

  function resetUI(){
    // Categoria -> "Todos"
    const allRadio = document.getElementById('mf-tipo-todos');
    if (allRadio){ allRadio.checked = true; }
    sheet.querySelectorAll('.fs-pills .pill').forEach(l => l.classList.toggle('active', l.htmlFor === 'mf-tipo-todos'));

    // Tag -> nenhuma
    const tagHidden = document.getElementById('mf_tag'); if (tagHidden) tagHidden.value = '';
    sheet.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));

    // Preço -> DB min/max
    const slider = getSlider(); if (slider) slider.set([MIN_DB, MAX_DB]);
    const inMin  = document.getElementById('mf_preco_min_in'); if (inMin) inMin.value = MIN_DB;
    const inMax  = document.getElementById('mf_preco_max_in'); if (inMax) inMax.value = MAX_DB;
    const hidMin = document.getElementById('mf_preco_min');    if (hidMin) hidMin.value = MIN_DB;
    const hidMax = document.getElementById('mf_preco_max');    if (hidMax) hidMax.value = MAX_DB;
  }

  clearBt?.addEventListener('click', async () => {
    resetUI();

    // Monta URL só com parâmetros que queremos preservar (q e ordenacao)
    const keep = new URLSearchParams();
    const q = form.querySelector('input[name="q"]')?.value || '';
    const ord = form.querySelector('input[name="ordenacao"]')?.value || '';
    if (q)   keep.set('q', q);
    if (ord) keep.set('ordenacao', ord);

    const url = 'catalogo.php?' + keep.toString();

    // Atualiza em AJAX igual ao "Aplicar"
    try{
      const resp = await fetch(url, { headers:{'X-Requested-With':'XMLHttpRequest'} });
      const html = await resp.text();
      const doc  = new DOMParser().parseFromString(html,'text/html');
      const newWrap = doc.querySelector('#productsWrap');
      if (newWrap) document.getElementById('productsWrap').innerHTML = newWrap.innerHTML;
      const newCount = doc.querySelector('.results-count')?.textContent;
      if (newCount) { const c = document.querySelector('.results-count'); if (c) c.textContent = newCount; }
      history.replaceState(null,'',url);
    }catch(e){
      // fallback se algo falhar
      window.location.href = url;
    }
  });
})();
</script>
<script>
// Melhorar a interação do modal de filtros mobile
document.addEventListener('DOMContentLoaded', function() {
  const filtersSheet = document.getElementById('filtersSheet');
  
  if (filtersSheet) {
    // Fechar modal ao clicar no botão aplicar (opcional)
    const applyBtn = filtersSheet.querySelector('.btn-apply-filters');
    if (applyBtn) {
      applyBtn.addEventListener('click', function() {
        setTimeout(() => {
          const bsOffcanvas = bootstrap.Offcanvas.getInstance(filtersSheet);
          if (bsOffcanvas) {
            bsOffcanvas.hide();
          }
        }, 300);
      });
    }

    // Melhorar a experiência de inputs de preço
    const priceInputs = filtersSheet.querySelectorAll('.price-input');
    priceInputs.forEach(input => {
      input.addEventListener('focus', function() {
        this.select();
      });
    });
  }

  // Alternar estado das tags (checkbox)
  document.querySelectorAll('.tag-label').forEach(label => {
    label.addEventListener('click', function() {
      const checkbox = document.getElementById(this.htmlFor);
      if (checkbox) {
        // Para checkboxes, permitir desmarcar
        if (checkbox.checked) {
          checkbox.checked = false;
          this.classList.remove('active');
        } else {
          // Desmarcar outras tags se necessário (para comportamento de radio)
          document.querySelectorAll('.tag-label').forEach(l => l.classList.remove('active'));
          document.querySelectorAll('.tags-grid input[type="checkbox"]').forEach(c => c.checked = false);
          
          checkbox.checked = true;
          this.classList.add('active');
        }
      }
    });
  });
});
</script>
<script>
// ======== Estados Ativos (preto/branco) para Categoria e Tag ========
document.addEventListener('click', (e) => {
  // Categoria (radio)
  const catLabel = e.target.closest('.category-label, .fs-pills .pill');
  if (catLabel && catLabel.htmlFor){
    const input = document.getElementById(catLabel.htmlFor);
    if (input && input.name === 'tipo'){
      // remove active dos irmãos do mesmo grupo
      const group = catLabel.closest('.category-options') || catLabel.closest('.fs-pills');
      group?.querySelectorAll('.category-label, .fs-pills .pill').forEach(l => l.classList.remove('active'));
      // ativa o clicado
      catLabel.classList.add('active');
    }
  }

  // Tag (seleção única no visual – um ativo por vez)
  const tagLabel = e.target.closest('.tag-label, .chip');
  if (tagLabel && tagLabel.htmlFor){
    const box = document.getElementById(tagLabel.htmlFor);
    if (box && box.name === 'tag'){
      // desmarca todas as outras
      document.querySelectorAll('input[name="tag"]').forEach(c => c.checked = false);
      document.querySelectorAll('.tag-label, .chip').forEach(l => l.classList.remove('active'));
      // marca a escolhida / ou desmarca se já estava ativa
      if (!box.checked){ box.checked = true; tagLabel.classList.add('active'); }
      else { box.checked = false; tagLabel.classList.remove('active'); }
    }
  }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/nouislider@14.6.3/distribute/nouislider.min.js"></script>
<script>
// ======== Slider MOBILE 45 → 4500 (mantém sincronizado com inputs/hidden) ========
document.addEventListener('DOMContentLoaded', () => {
  const sliderEl = document.getElementById('price-range-mobile');
  if (!sliderEl) return;

  // limites fixos solicitados
  const MIN = 45, MAX = 4500;

  // pega valores atuais (garante que caiam dentro do range 45–4500)
  const curMin = Math.min(Math.max(parseInt(document.getElementById('mf_preco_min')?.value || MIN, 10), MIN), MAX);
  const curMax = Math.max(Math.min(parseInt(document.getElementById('mf_preco_max')?.value || MAX, 10), MAX), MIN);

  noUiSlider.create(sliderEl, {
    start: [curMin, curMax],
    connect: true,
    step: 5,
    range: { min: MIN, max: MAX },
    format: {
      to: v => Math.round(v),
      from: v => Math.round(v)
    }
  });

  const inMin = document.getElementById('mf_preco_min_in');
  const inMax = document.getElementById('mf_preco_max_in');
  const hidMin = document.getElementById('mf_preco_min');
  const hidMax = document.getElementById('mf_preco_max');

  // do slider → inputs/hidden
  sliderEl.noUiSlider.on('update', (vals, handle) => {
    const v = vals[handle];
    if (handle === 0){ inMin.value = v; hidMin.value = v; }
    else { inMax.value = v; hidMax.value = v; }
  });

  // dos inputs → slider (com clamp)
  function clamp(n){ return Math.min(Math.max(parseInt(n || 0, 10), MIN), MAX); }
  inMin?.addEventListener('change', () => sliderEl.noUiSlider.set([ clamp(inMin.value), null ]));
  inMax?.addEventListener('change', () => sliderEl.noUiSlider.set([ null, clamp(inMax.value) ]));

  // ====== Botão "Limpar filtros" (reset visual + valores) ======
  document.getElementById('fsClearBtn')?.addEventListener('click', () => {
    // categoria → "Todos"
    const all = document.getElementById('cat-todos') || document.getElementById('mf-tipo-todos');
    if (all){ all.checked = true; }
    document.querySelectorAll('.category-label, .fs-pills .pill').forEach(l => l.classList.remove('active'));
    document.querySelector('.category-label[for="cat-todos"], .fs-pills .pill[for="mf-tipo-todos"]')?.classList.add('active');

    // tag → nenhuma
    document.querySelectorAll('input[name="tag"]').forEach(c => c.checked = false);
    document.querySelectorAll('.tag-label, .chip').forEach(l => l.classList.remove('active'));

    // preço → 45–4500
    sliderEl.noUiSlider.set([MIN, MAX]);

    // envia o form sem tipo/tag/preço (ou, se preferir, só fechar)
    const form = document.getElementById('mobileFiltersForm');
    // remove campos do filtro da query (opcional: com submit normal)
    form.querySelectorAll('[name="tipo"],[name="tag"]').forEach(i => { if (i.tagName === 'INPUT') i.value = ''; });
    form.submit();
  });
});
</script>
<script>
document.addEventListener('change', function(e){
  if (e.target && e.target.name === 'tipo') {
    const group = e.target.closest('.cat-pills');
    if (!group) return;
    group.querySelectorAll('.pill').forEach(l => {
      l.classList.toggle('active', l.htmlFor === e.target.id);
    });
  }
});
</script>
<script>
(function(){
  const form = document.getElementById('mobileFiltersForm');
  if (!form) return;

  form.addEventListener('submit', async (e) => {
    e.preventDefault();

    const params = new URLSearchParams();

    // busca/ordenação
    const q   = form.querySelector('input[name="q"]')?.value?.trim();
    const ord = form.querySelector('input[name="ordenacao"]')?.value;
    if (q)   params.set('q', q);
    if (ord) params.set('ordenacao', ord);

    // categoria
    const tipoEl = form.querySelector('input[name="tipo"]:checked');
    if (tipoEl && tipoEl.value !== '') params.set('tipo', tipoEl.value);

    // preço
    const pmin = form.querySelector('#mf_preco_min')?.value;
    const pmax = form.querySelector('#mf_preco_max')?.value;
    if (pmin !== undefined && pmin !== '') params.set('preco_min', pmin);
    if (pmax !== undefined && pmax !== '') params.set('preco_max', pmax);

    // TAG  ✅
    const tagEl = form.querySelector('input[name="tag"]:checked');
    if (tagEl) params.set('tag', tagEl.value);

    const url = 'catalogo.php?' + params.toString();

    try{
      const resp = await fetch(url, { headers: { 'X-Requested-With':'XMLHttpRequest' } });
      const html = await resp.text();
      const doc  = new DOMParser().parseFromString(html, 'text/html');

      const newWrap = doc.querySelector('#productsWrap');
      if (newWrap) document.getElementById('productsWrap').innerHTML = newWrap.innerHTML;

      const newCount = doc.querySelector('.results-count')?.textContent;
      const countEl  = document.querySelector('.results-count');
      if (newCount && countEl) countEl.textContent = newCount;

      history.replaceState(null, '', url);
      bootstrap.Offcanvas.getOrCreateInstance('#filtersSheet')?.hide();
    }catch(err){
      window.location.href = url; // fallback
    }
  });
})();
</script>
<script>
// Fecha o sheet e GARANTE que o backdrop suma
function closeFiltersSheet(force=false){
  const el = document.getElementById('filtersSheet');
  if (!el) return;
  const inst = bootstrap.Offcanvas.getOrCreateInstance(el);
  inst.hide();

  // limpa qualquer sobra de backdrop/estilos do body
  const cleanup = () => {
    document.querySelectorAll('.offcanvas-backdrop').forEach(n => n.remove());
    document.body.classList.remove('offcanvas-backdrop','offcanvas-open','modal-open');
    document.body.style.removeProperty('overflow');
  };

  // após a animação (~300ms do BS)
  setTimeout(cleanup, 400);
  if (force) cleanup();
}

// também limpa quando o Bootstrap terminar de fechar
document.getElementById('filtersSheet')?.addEventListener('hidden.bs.offcanvas', () => {
  document.querySelectorAll('.offcanvas-backdrop').forEach(n => n.remove());
  document.body.classList.remove('offcanvas-backdrop','offcanvas-open','modal-open');
  document.body.style.removeProperty('overflow');
});
</script>
<script>
(function(){
  const modalEl = document.getElementById('imageGalleryModal');
  if (!modalEl) return;

  function stopAllGalleryMedia(){
    // Pausa e descarrega TODOS os vídeos do modal (iOS fix)
    modalEl.querySelectorAll('video').forEach(v => {
      try {
        v.pause();
        v.currentTime = 0;
        v.removeAttribute('src'); // remove a fonte
        v.load();                 // força descarregar o buffer/áudio
      } catch(_) {}
    });

    // (Opcional) se algum dia usar iframes (YouTube/Vimeo)
    modalEl.querySelectorAll('iframe').forEach(f => { try { f.src = f.src; } catch(_) {} });

    // Pausa/descarta o carousel para não reanexar eventos
    const carEl = document.getElementById('imageGalleryCarousel');
    if (carEl) {
      const car = bootstrap.Carousel.getInstance(carEl) || bootstrap.Carousel.getOrCreateInstance(carEl, { interval:false, touch:false });
      try { car.pause && car.pause(); car.dispose && car.dispose(); } catch(_) {}
    }

    // Limpa o DOM da galeria (impede replays “fantasma”)
    const inner  = document.getElementById('galleryInner');
    const thumbs = document.getElementById('galleryThumbs');
    if (inner)  inner.innerHTML  = '';
    if (thumbs) thumbs.innerHTML = '';
  }

  // Dispare tanto em hide quanto em hidden (cobre todos os jeitos de fechar)
  modalEl.addEventListener('hide.bs.modal',   stopAllGalleryMedia);
  modalEl.addEventListener('hidden.bs.modal', stopAllGalleryMedia);
})();
</script>
<script>
// Drag-to-dismiss para o offcanvas de filtros no MOBILE (header OU footer)
(function () {
  const sheet  = document.getElementById('filtersSheet');
  if (!sheet) return;

  const header = sheet.querySelector('.offcanvas-header');
  const bodyEl = sheet.querySelector('.offcanvas-body');
  const footer = sheet.querySelector('.fs-actions');

  let startY = 0, dy = 0, dragging = false;

  sheet.addEventListener('show.bs.offcanvas', () => {
    sheet.style.transform = '';
    sheet.style.transition = '';
  });

  const onStart = (ev) => {
    const t = ev.touches ? ev.touches[0] : ev;
    const inHeader = !!ev.target.closest('.offcanvas-header');
    const inFooter = !!ev.target.closest('.fs-actions');
    const atTop    = bodyEl ? bodyEl.scrollTop <= 0 : true;

    // pode começar no header ou no footer em qualquer scroll;
    // se começar no conteúdo, só quando estiver no topo.
    if (!inHeader && !inFooter && !atTop) return;

    startY = t.clientY;
    dy = 0;
    dragging = true;
    sheet.classList.add('dragging');
    sheet.style.transition = 'none';
  };

  const onMove = (ev) => {
    if (!dragging) return;
    const t = ev.touches ? ev.touches[0] : ev;
    dy = Math.max(0, t.clientY - startY);
    if (dy > 0) {
      sheet.style.transform = `translateY(${dy}px)`;
      ev.preventDefault(); // evita rolar a página de fundo
    }
  };

  const hideSheet = () => {
    try {
      if (typeof closeFiltersSheet === 'function') {
        closeFiltersSheet(true);
      } else {
        bootstrap.Offcanvas.getOrCreateInstance(sheet).hide();
      }
    } catch {}
  };

  const onEnd = () => {
    if (!dragging) return;
    dragging = false;
    sheet.classList.remove('dragging');

    const THRESHOLD = 120; // distância para dispensar
    sheet.style.transition = 'transform .2s ease';

    if (dy > THRESHOLD) {
      sheet.style.transform = `translateY(${Math.max(dy, THRESHOLD + 40)}px)`;
      setTimeout(() => {
        hideSheet();
        setTimeout(() => { sheet.style.transform = ''; sheet.style.transition = ''; }, 250);
      }, 10);
    } else {
      sheet.style.transform = 'translateY(0)';
      setTimeout(() => { sheet.style.transform = ''; sheet.style.transition = ''; }, 200);
    }
  };

  // Inicia gesto pelo header, footer e, em último caso, o sheet (quando top=0)
  [header, footer, sheet].forEach(el => {
    el && el.addEventListener('touchstart', onStart, { passive: false });
    el && el.addEventListener('mousedown',  onStart);
  });
  window.addEventListener('touchmove', onMove, { passive: false });
  window.addEventListener('mousemove', onMove);
  window.addEventListener('touchend', onEnd);
  window.addEventListener('mouseup', onEnd);

  // (opcional) melhora a captura do gesto em alguns Androids
  const css = document.createElement('style');
  css.textContent = '@media(max-width:575.98px){#filtersSheet.dragging{touch-action:none}}';
  document.head.appendChild(css);
})();
</script>
<script>
(function(){
  function clearFiltersAndGo(){
    // fecha teclado ANTES de fechar o modal / navegar
    killMobileKeyboard();

    const url = new URL(window.location.href);
    const p = url.searchParams;
    ['tipo','tag','preco_min','preco_max'].forEach(k => p.delete(k));

    try { bootstrap.Offcanvas.getInstance('#filtersSheet')?.hide(); } catch {}

    // dá um microtempo pro teclado realmente fechar (iOS)
    setTimeout(() => {
      url.search = p.toString();
      window.location.href = url.toString();
    }, 60);
  }

  document.getElementById('btnClearDesktop')?.addEventListener('click', function(e){
    e.preventDefault();
    clearFiltersAndGo();
  });

  document.getElementById('fsClearBtn')?.addEventListener('click', function(e){
    e.preventDefault();
    clearFiltersAndGo();
  });
})();
</script>
<script>
function killMobileKeyboard() {
  try {
    // 1) desfoca o que estiver ativo
    if (document.activeElement && typeof document.activeElement.blur === 'function') {
      document.activeElement.blur();
    }
    // 2) foca num input invisível por um instante (fecha o teclado no iOS/Android)
    const dummy = document.createElement('input');
    dummy.type = 'text';
    dummy.style.position = 'fixed';
    dummy.style.opacity = '0';
    dummy.style.pointerEvents = 'none';
    dummy.style.height = '0';
    dummy.style.width  = '0';
    document.body.appendChild(dummy);
    dummy.focus({ preventScroll: true });
    setTimeout(() => { dummy.blur(); dummy.remove(); }, 0);
  } catch (e) {}
}
</script>
<script>
window.applyMobileFilters = function (ev) {
  ev && ev.preventDefault && ev.preventDefault();

  // fecha o teclado (mesmo do "Limpar filtros")
  try { if (typeof killMobileKeyboard === 'function') killMobileKeyboard(); } catch(e){}

  const form = document.getElementById('mobileFiltersForm');
  const url  = new URL(window.location.href);
  const p    = url.searchParams;

  // coleta valores
  const q   = form.querySelector('input[name="q"]')?.value?.trim() || '';
  const ord = form.querySelector('input[name="ordenacao"]')?.value?.trim() || '';
  const tipo = form.querySelector('input[name="tipo"]:checked')?.value || '';
  const pmin = form.querySelector('#mf_preco_min')?.value
            || form.querySelector('#mf_preco_min_in')?.value || '';
  const pmax = form.querySelector('#mf_preco_max')?.value
            || form.querySelector('#mf_preco_max_in')?.value || '';
  const tag  = form.querySelector('input[name="tag"]:checked')?.value || '';

  // aplica na URL (zera antigos, põe novos)
  ['tipo','tag','preco_min','preco_max','q','ordenacao'].forEach(k => p.delete(k));
  if (tipo) p.set('tipo', tipo);
  if (tag)  p.set('tag', tag);
  if (pmin) p.set('preco_min', pmin);
  if (pmax) p.set('preco_max', pmax);
  if (q)    p.set('q', q);
  if (ord)  p.set('ordenacao', ord);

  // fecha o sheet e navega (delay curto pro teclado sumir)
  const sheetEl = document.getElementById('filtersSheet');
  try { if (sheetEl) bootstrap.Offcanvas.getOrCreateInstance(sheetEl).hide(); } catch(e){}
  setTimeout(() => {
    url.search = p.toString();
    window.location.href = url.toString();
  }, 60);
};
</script>

<script>
document.addEventListener('DOMContentLoaded', () => {
  document.querySelector('#productModal .modal-dialog')
    ?.classList.add('modal-dialog-centered');
});
</script>




<?php
declare(strict_types=1);

require_once __DIR__ . '/config/database.php';

$ajax = isset($_GET['ajax']) && $_GET['ajax'] === '1';
$isAjaxDetalhes = isset($_GET['ajax']) && $_GET['ajax'] === 'detalhes'; // 👈 novo
$headerIncluded = false;

// só inclui header se não for ajax nem detalhes
if (!$ajax && !$isAjaxDetalhes) {
  $headerPaths = [
      __DIR__ . '/header.php',
      __DIR__ . '/partials/header.php',
      __DIR__ . '/includes/header.php',
  ];
  foreach ($headerPaths as $hp) {
      if (is_file($hp)) { require $hp; $headerIncluded = true; break; }
  }
  if (!$headerIncluded) {
      trigger_error('Header não encontrado. Verifique o caminho.', E_USER_WARNING);
  }
}

// Tenta carregar onde normalmente ficam as funções
// (a ordem evita "Cannot redeclare" e cobre ambos os casos)
if (!function_exists('iniciarSessao')) {
    $authPath = __DIR__ . '/includes/auth.php';
    if (is_file($authPath)) require_once $authPath;
}
if (!function_exists('iniciarSessao')) {
    $funcPath = __DIR__ . '/includes/functions.php';
    if (is_file($funcPath)) require_once $funcPath;
}

// Fallback: se ainda não existir, inicia sessão direto
if (!function_exists('iniciarSessao')) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params([
            'path'   => '/',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
} else {
    iniciarSessao();
}

// Garante que `usuarioAtual()` exista (fica em auth.php na maioria)
if (!function_exists('usuarioAtual')) {
    $authPath = __DIR__ . '/includes/auth.php';
    if (is_file($authPath)) require_once $authPath;
}

// Agora podemos ler o usuário
$u = function_exists('usuarioAtual') ? usuarioAtual() : null;
if (!$u) { header('Location: /login.php?next=/historico.php'); exit; }


/* ---------- filtros ---------- */
$q         = trim($_GET['q'] ?? '');
$status    = trim($_GET['status'] ?? ''); // ex.: 'pago','entregue','cancelado' (ajuste p/ seu schema)
$data_de   = trim($_GET['data_de'] ?? '');
$data_ate  = trim($_GET['data_ate'] ?? '');
$mes       = (int)($_GET['mes']  ?? 0);
$ano       = (int)($_GET['ano']  ?? 0);

/* ---------- base de vendas (separadas) ---------- */
$buildWhere = function(string $itensTabela, string $colVendaId) use ($u, $q, $status, $mes, $ano, $data_de, $data_ate) {
  $where = " WHERE v.user_id = ? ";
  $params = [$u['id']];

  if ($status !== '') { $where .= " AND v.status = ? "; $params[] = $status; }

  if ($mes > 0 && $ano > 0) {
    $where .= " AND MONTH(v.data_venda) = ? AND YEAR(v.data_venda) = ? ";
    $params[] = $mes; $params[] = $ano;
  } else {
    if ($data_de !== '') { $where .= " AND v.data_venda >= ? "; $params[] = $data_de.' 00:00:00'; }
    if ($data_ate !== '') { $where .= " AND v.data_venda <= ? "; $params[] = $data_ate.' 23:59:59'; }
  }

  if ($q !== '') {
    $where .= " AND EXISTS (
      SELECT 1
      FROM {$itensTabela} i
      JOIN produto_modificacoes pm ON pm.id = i.modificacao_id
      JOIN produtos p ON p.id = pm.produto_id
      WHERE i.{$colVendaId} = v.id
        AND (p.nome LIKE ? OR p.codigo LIKE ?)
    ) ";
    $like = '%'.$q.'%';
    $params[] = $like; $params[] = $like;
  }

  return [$where, $params];
};

// Vendas SEM cupom
list($wSem, $parSem) = $buildWhere('vendas_semcupon_itens', 'venda_semcupom_id');
$sqlSem = "
  SELECT v.id,
         v.data_venda,
         v.status,
         v.valor_venda AS total,
         v.detalhes,
         v.pagamento_obs,
         v.retirada_dia,       -- novo
         v.retirada_hora,      -- novo
         'sem' AS origem
  FROM vendas_semcupon v
  $wSem
  ORDER BY v.data_venda DESC
  LIMIT 200
";


$stmtSem = $pdo->prepare($sqlSem);
$stmtSem->execute($parSem);
$vendasSem = $stmtSem->fetchAll(PDO::FETCH_ASSOC);

// Vendas COM cupom
list($wCom, $parCom) = $buildWhere('vendas_cupom_itens', 'venda_cupom_id');
$sqlCom = "
  SELECT v.id,
         v.data_venda,
         v.status,
         v.valor_venda AS total,
         v.detalhes,          -- 👈 novo
         v.pagamento_obs,     -- 👈 novo
         'com' AS origem
  FROM vendas_cupom v
  $wCom
  ORDER BY v.data_venda DESC
  LIMIT 200
";

$stmtCom = $pdo->prepare($sqlCom);
$stmtCom->execute($parCom);
$vendasCom = $stmtCom->fetchAll(PDO::FETCH_ASSOC);

// Junta e ordena em PHP
$vendas = array_merge($vendasSem, $vendasCom);
usort($vendas, fn($a,$b) => strcmp($b['data_venda'], $a['data_venda']));


/* ---------- carrega itens de todas as vendas mostradas ---------- */
$idsSem = array_column(array_filter($vendas, fn($v)=>$v['origem']==='sem'),'id');
$idsCom = array_column(array_filter($vendas, fn($v)=>$v['origem']==='com'),'id');

$itens = ['sem'=>[], 'com'=>[]];
if ($idsSem) {
  $ph = implode(',', array_fill(0, count($idsSem), '?'));

 $sql = "
  SELECT
    v.id                                  AS venda_id,
    p.id                                  AS produto_id,
    p.codigo                              AS codigo,
    p.nome                                AS nome,
    vi.quantidade                         AS quantidade,
    vi.preco_unitario                     AS preco_unitario,
    COALESCE(pm.tamanho,  p.tamanho_padrao)  AS tamanho,
    COALESCE(pm.cor,      p.cor_padrao)      AS cor,
    COALESCE(pm.material, p.material_padrao) AS material,
    COALESCE(pi.imagem_url, pim.imagem_url)  AS imagem_url
  FROM vendas_semcupon v
  JOIN vendas_semcupon_itens vi ON vi.venda_semcupom_id = v.id
  LEFT JOIN produto_modificacoes pm ON pm.id = vi.modificacao_id
  JOIN produtos p ON p.id = COALESCE(vi.produto_id, pm.produto_id)
  LEFT JOIN produto_imagens pi ON pi.produto_id = p.id AND pi.ordem = 1
  LEFT JOIN (
    SELECT produto_id, MIN(imagem_url) AS imagem_url
    FROM produto_imagens
    GROUP BY produto_id
  ) pim ON pim.produto_id = p.id
  WHERE v.user_id = ?
    AND v.id IN ($ph)
  ORDER BY v.data_venda DESC, v.id DESC
";

  $params = array_merge([ (int)$u['id'] ], array_map('intval', $idsSem));
  $st = $pdo->prepare($sql);
  $st->execute($params);
  $itens['sem'] = $st->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_ASSOC);
}

if ($idsCom) {
  $ph = implode(',', array_fill(0, count($idsCom), '?'));

 $sql = "
  SELECT
    i.venda_cupom_id                       AS venda_id,
    p.id                                   AS produto_id,
    p.codigo                               AS codigo,
    p.nome                                 AS nome,
    i.quantidade                           AS quantidade,
    i.preco_unitario                       AS preco_unitario,
    COALESCE(pm.tamanho,  p.tamanho_padrao)  AS tamanho,
    COALESCE(pm.cor,      p.cor_padrao)      AS cor,
    COALESCE(pm.material, p.material_padrao) AS material,
    COALESCE(pi.imagem_url, pim.imagem_url)  AS imagem_url
  FROM vendas_cupom_itens i
  LEFT JOIN produto_modificacoes pm ON pm.id = i.modificacao_id
  JOIN produtos p ON p.id = COALESCE(i.produto_id, pm.produto_id)
  LEFT JOIN produto_imagens pi ON pi.produto_id = p.id AND pi.ordem = 1
  LEFT JOIN (
    SELECT produto_id, MIN(imagem_url) AS imagem_url
    FROM produto_imagens
    GROUP BY produto_id
  ) pim ON pim.produto_id = p.id
  WHERE i.venda_cupom_id IN ($ph)
  ORDER BY i.venda_cupom_id
";

  $st = $pdo->prepare($sql);
  $st->execute(array_map('intval', $idsCom));
  $itens['com'] = $st->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_ASSOC);
}



/* helper simples pt-BR */
function diaLongo(DateTime $d){ return $d->format('d').' de '.mb_strtolower(
  ['janeiro','fevereiro','março','abril','maio','junho','julho','agosto','setembro','outubro','novembro','dezembro'][(int)$d->format('n')-1]
).' de '.$d->format('Y'); }
function renderListaCards(array $vendas, array $itens): void {
  // pega itens por venda
  $getItens = function(array $venda) use ($itens){
    return $venda['origem'] === 'com'
      ? ($itens['com'][$venda['id']] ?? [])
      : ($itens['sem'][$venda['id']] ?? []);
  };

  if (empty($vendas)) {
    echo '<div class="text-center mt-5"><p class="lead">Você ainda não tem compras para os filtros selecionados.</p><a class="btn btn-dark" href="catalogo.php">Ir ao catálogo</a></div>';
    return;
  }

  foreach ($vendas as $v) {
    $d = new DateTime($v['data_venda']);
    $statusLower = strtolower((string)$v['status']);
    $classeBadge = ($statusLower === 'aprovado') ? 'badge-aprovado' : (($statusLower === 'pendente') ? 'badge-pendente' : '');
    $classeCard  = ($statusLower === 'aprovado') ? 'order-card--aprovado' : (($statusLower === 'pendente') ? 'order-card--pendente' : '');
    $grupo = $getItens($v);

    // Detecta WhatsApp
    $det   = (string)($v['detalhes'] ?? '');
    $isZap = stripos($det, 'Feito pelo WhatsApp') !== false
          || stripos($det, 'RETIRAR NA LOJA')   !== false
          || stripos($det, 'RETIRADA')          !== false
          || stripos($det, 'WhatsApp')          !== false;

    // Nota à esquerda do badge
    $leftNote = '';
    if ($isZap && $statusLower === 'aprovado') {
      $leftNote = '<span class="zap-note" title="Pedido feito pelo WhatsApp"><i class="fa-brands fa-whatsapp"></i>Pedido feito pelo WhatsApp</span>';
    } elseif ($isZap && $statusLower === 'pendente') {
      $obsBruta = trim((string)($v['pagamento_obs'] ?? ''));
      $obs      = ($obsBruta !== '') ? $obsBruta : 'Aguarde a atualização sobre o pagamento';
      $dia      = (string)($v['retirada_dia']  ?? '');
      $hora     = (string)($v['retirada_hora'] ?? '');

      $retPill = '';
      if ($dia !== '' || $hora !== '') {
        $retData = ($dia  !== '' ? date('d/m/Y', strtotime($dia)) : '');
        $retHora = ($hora !== '' ? substr($hora, 0, 5) : '');
        $label   = trim('Retirada: '.$retData.($retHora ? ' às '.$retHora : ''));
        $retPill = '<span class="ret-pill" title="'.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'"><i class="fa-solid fa-calendar-check"></i> '.htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'</span>';
      }

      // Observação (com truncagem)
      $txtFull = $obs;
      $txtTrim = mb_strimwidth(preg_replace('/\s+/', ' ', $txtFull), 0, 120, '…', 'UTF-8');
      $obsSpan = '<span class="zap-note" title="'.htmlspecialchars($txtFull, ENT_QUOTES, 'UTF-8').'"><i class="fa-brands fa-whatsapp"></i>'.htmlspecialchars($txtTrim, ENT_QUOTES, 'UTF-8').'</span>';

      $leftNote = ($retPill ? $retPill.' ' : '').$obsSpan;
    }

    // Cabeçalho do card
    echo '<div class="order-card ' . $classeCard . '" data-venda-id="' . (int)$v['id'] . '" data-origem="' . htmlspecialchars($v['origem'], ENT_QUOTES, 'UTF-8') . '">';
    echo   '<div class="order-head">';
    echo     '<div>';
    echo       '<div class="order-id">#' . (int)$v['id'] . '</div>';
    echo       '<div class="text-muted" style="font-size:.85rem;">' . $d->format('d/m/Y H:i') . '</div>';
    echo     '</div>';
    echo     '<div class="d-flex align-items-center gap-2">';
    echo       $leftNote;
    echo       '<span class="badge-soft ' . $classeBadge . '">' . htmlspecialchars(ucfirst((string)$v['status']), ENT_QUOTES, 'UTF-8') . '</span>';
    echo       '<span class="total-pill">R$ ' . number_format((float)$v['total'], 2, ',', '.') . '</span>';
    echo     '</div>';
    echo   '</div>';

    // Lista de itens
    if (!empty($grupo)) {
      foreach ($grupo as $it) {
        $img = htmlspecialchars($it['imagem_url'] ?? '', ENT_QUOTES, 'UTF-8');
        if ($img === '') $img = 'assets/img/produto-placeholder.png';

        $varParts = array_filter([
          !empty($it['tamanho'])  ? 'Tam: ' . htmlspecialchars($it['tamanho'], ENT_QUOTES, 'UTF-8')   : null,
          !empty($it['cor'])      ? 'Cor: ' . htmlspecialchars($it['cor'], ENT_QUOTES, 'UTF-8')       : null,
          !empty($it['material']) ? 'Mat: ' . htmlspecialchars($it['material'], ENT_QUOTES, 'UTF-8')  : null,
        ]);
        $linhaVar = $varParts ? ('<div class="item-sub">' . implode(' • ', $varParts) . '</div>') : '';

        echo '<div class="item-row">';
        echo   '<img class="item-thumb" src="' . $img . '" alt="">';
        echo   '<div class="flex-grow-1">';
        echo     '<div class="item-name">' . htmlspecialchars($it['nome'], ENT_QUOTES, 'UTF-8') . '</div>';
        echo     '<div class="item-sub">Cód: ' . htmlspecialchars($it['codigo'], ENT_QUOTES, 'UTF-8') .
                 ' • Qtd: ' . (int)$it['quantidade'] .
                 ' • R$ ' . number_format((float)$it['preco_unitario'], 2, ',', '.') .
                 '</div>';
        echo     $linhaVar;
        echo   '</div>';
        echo   '<div>';
        echo     '<a class="btn btn-sm btn-outline-dark" href="produto.php?id=' . (int)($it['produto_id'] ?? 0) . '">Comprar novamente</a>';
        echo   '</div>';
        echo '</div>';
      }
    } else {
      echo '<div class="text-muted small">Sem itens para exibir.</div>';
    }

    echo '</div>'; // fecha .order-card
  }
}


if ($ajax) {
  header('Content-Type: text/html; charset=utf-8');
  ob_start();
  renderListaCards($vendas, $itens);
  $html = ob_get_clean();
  echo $html;
  exit;
}
if ($isAjaxDetalhes) {
  header('Content-Type: text/html; charset=utf-8');

  $id = (int)($_GET['id'] ?? 0);
  $origem = ($_GET['origem'] ?? '') === 'com' ? 'com' : 'sem';

  if ($id <= 0) { echo '<div class="text-danger">ID inválido.</div>'; exit; }

  // carrega cabeçalho da venda
if ($origem === 'sem') {
  $sqlV = "SELECT id, valor_venda AS total, data_venda, status, data_aprovacao,
                  detalhes, pagamento_obs, retirada_dia, retirada_hora, user_id,
                  frete_valor, frete_servico,
                  mp_payment_id, mp_payment_method, mp_payment_type, mp_installments, mp_status, mp_status_detail
           FROM vendas_semcupon
           WHERE id = ? LIMIT 1";
} else {
  $sqlV = "SELECT id, valor_venda AS total, data_venda, status, data_aprovacao,
                  detalhes, pagamento_obs, retirada_dia, retirada_hora, user_id,
                  frete_valor, frete_servico,
                  mp_payment_id, mp_payment_method, mp_payment_type, mp_installments, mp_status, mp_status_detail
           FROM vendas_cupom
           WHERE id = ? LIMIT 1";
}



  $stV = $pdo->prepare($sqlV);
  $stV->execute([$id]);
  $venda = $stV->fetch(PDO::FETCH_ASSOC);
  if (!$venda) { echo '<div class="text-danger">Pedido não encontrado.</div>'; exit; }

  // carrega itens (mesma lógica das listas)
  if ($origem === 'sem') {
    $sqlI = "SELECT
           p.nome,
           p.codigo,
           i.quantidade,
           i.preco_unitario,
           COALESCE(pm.tamanho,  p.tamanho_padrao)  AS tamanho,
           COALESCE(pm.cor,      p.cor_padrao)      AS cor,
           COALESCE(pm.material, p.material_padrao) AS material,
           COALESCE(pi.imagem_url, pim.imagem_url)  AS imagem_url
         FROM vendas_semcupon_itens i
         LEFT JOIN produto_modificacoes pm ON pm.id = i.modificacao_id
         JOIN produtos p ON p.id = COALESCE(i.produto_id, pm.produto_id)
         LEFT JOIN produto_imagens pi ON pi.produto_id = p.id AND pi.ordem = 1
         LEFT JOIN (
           SELECT produto_id, MIN(imagem_url) AS imagem_url
           FROM produto_imagens
           GROUP BY produto_id
         ) pim ON pim.produto_id = p.id
         WHERE i.venda_semcupom_id = ?
         ORDER BY i.id";

  } else {
    $sqlI = "SELECT
           p.nome,
           p.codigo,
           i.quantidade,
           i.preco_unitario,
           COALESCE(pm.tamanho,  p.tamanho_padrao)  AS tamanho,
           COALESCE(pm.cor,      p.cor_padrao)      AS cor,
           COALESCE(pm.material, p.material_padrao) AS material,
           COALESCE(pi.imagem_url, pim.imagem_url)  AS imagem_url
         FROM vendas_cupom_itens i
         LEFT JOIN produto_modificacoes pm ON pm.id = i.modificacao_id
         JOIN produtos p ON p.id = COALESCE(i.produto_id, pm.produto_id)
         LEFT JOIN produto_imagens pi ON pi.produto_id = p.id AND pi.ordem = 1
         LEFT JOIN (
           SELECT produto_id, MIN(imagem_url) AS imagem_url
           FROM produto_imagens
           GROUP BY produto_id
         ) pim ON pim.produto_id = p.id
         WHERE i.venda_cupom_id = ?
         ORDER BY i.id";

  }
  $stI = $pdo->prepare($sqlI);
  $stI->execute([$id]);
  $itens = $stI->fetchAll(PDO::FETCH_ASSOC);

  // helpers
// helpers
$detTxt = (string)($venda['detalhes'] ?? '');
$obsTxt = (string)($venda['pagamento_obs'] ?? '');
$mixTxt = $detTxt . ' ' . $obsTxt;

$isZap = stripos($mixTxt, 'WhatsApp') !== false
      || stripos($mixTxt, 'RETIRAR NA LOJA') !== false
      || stripos($mixTxt, 'Retirada na Loja') !== false
      || stripos($mixTxt, 'RETIRADA') !== false;


  // extrai nome/cep/possível frete do campo "detalhes"
  // extrai nome/cep/possível frete de "detalhes" OU "pagamento_obs" (WhatsApp costuma variar)
$det = (string)($venda['detalhes'] ?? '');
$obs = (string)($venda['pagamento_obs'] ?? '');
$textoOrigem = $det . ' ' . $obs;

// tenta várias variações comuns de rótulo (Cliente:, Cliente -, Nome:, Comprador:, Cliente(a):, etc.)
$cliente = null;
$patterns = [
  '/Cliente\s*[:\-–]\s*([^\n,;|]+)/iu',
  '/Cliente\(a\)\s*[:\-–]\s*([^\n,;|]+)/iu',
  '/Nome(?:\s*do\s*cliente)?\s*[:\-–]\s*([^\n,;|]+)/iu',
  '/Comprador(?:a)?\s*[:\-–]\s*([^\n,;|]+)/iu',
  // formatos “Cliente João Silva” (sem dois-pontos)
  '/\bCliente\s+([^\n,;|]+)/iu',
];

foreach ($patterns as $rx) {
  if (preg_match($rx, $textoOrigem, $m) && !empty($m[1])) {
    $cliente = trim($m[1]);
    break;
  }
}

// fallback: busca pelo user_id na tabela usuarios
if (!$cliente && !empty($venda['user_id'])) {
  $stCli = $pdo->prepare("SELECT nome FROM usuarios WHERE id = ? LIMIT 1");
  $stCli->execute([(int)$venda['user_id']]);
  $cliente = $stCli->fetchColumn() ?: null;
}

// saneia e define padrão
if ($cliente) {
  // remove espaços duplicados
  $cliente = preg_replace('/\s{2,}/', ' ', $cliente);
} else {
  $cliente = '—';
}


  preg_match('/CEP:\s*([\d\-\.]+)/i', $det, $mCep);
  $cep = isset($mCep[1]) ? trim($mCep[1]) : '';

  // às vezes vem "Seguro do Frete: 5,01" — usamos como "valor do frete" se existir
  preg_match('/Seguro do Frete:\s*([\d\.,]+)/i', $det, $mFrete);
$valorFrete = isset($venda['frete_valor']) ? (float)$venda['frete_valor'] : null;
$freteSrv   = trim((string)($venda['frete_servico'] ?? ''));

// força WhatsApp/retirada se frete_servico = RETIRAR
if (strcasecmp($freteSrv, 'RETIRAR') === 0) { $isZap = true; }

// ===== Forma de pagamento (para não-WhatsApp) =====
$pgId    = $venda['mp_payment_id']    ?? null;
$pgMeth  = strtolower(trim((string)($venda['mp_payment_method'] ?? '')));
$pgType  = strtolower(trim((string)($venda['mp_payment_type']   ?? '')));
$pgInst  = (int)($venda['mp_installments'] ?? 0);
$pgStat  = strtolower(trim((string)($venda['mp_status'] ?? '')));
$pgDet   = trim((string)($venda['mp_status_detail'] ?? ''));

// label amigável
$pgLabel = null;
if ($pgType === 'pix' || $pgMeth === 'pix') {
  $pgLabel = 'PIX';
} elseif ($pgType === 'credit_card') {
  // exibe bandeira em maiúsculas (VISA, MASTERCARD, etc.)
  $brand = strtoupper($pgMeth ?: 'CARTÃO');
  $pgLabel = 'Cartão '.$brand.($pgInst > 1 ? " em {$pgInst}x" : ' à vista');
} elseif ($pgType === 'ticket') {
  $pgLabel = 'Boleto';
} elseif ($pgType) {
  // fallback genérico
  $pgLabel = ucfirst($pgType);
}

// status extra (opcional)
$pgExtra = null;
if ($pgStat) {
  $map = ['approved'=>'aprovado','pending'=>'pendente','in_process'=>'em análise','rejected'=>'rejeitado'];
  $pgExtra = $map[$pgStat] ?? $pgStat;
}


// Subtotal (como você já faz)
$subtotal = 0.0;
foreach ($itens as $it) {
  $subtotal += ((float)$it['preco_unitario'] * (int)$it['quantidade']);
}

  // aprovação
  $aprovacao = $venda['data_aprovacao'] ? (new DateTime($venda['data_aprovacao']))->format('d/m/Y H:i') : '—';

  // retirada (para zap)
  $dataRetirada = ($venda['retirada_dia'] ? (new DateTime($venda['retirada_dia']))->format('d/m/Y') : '');
  $horaRetirada = ($venda['retirada_hora'] ? substr((string)$venda['retirada_hora'], 0, 5) : '');
  $retiradaStr  = trim($dataRetirada.' '.($horaRetirada ? 'às '.$horaRetirada : ''));

  // monta lista de itens
  ob_start();
  ?>
  <div class="vstack gap-3">
    <div class="d-flex justify-content-between align-items-center">
      <div>
        <div class="fw-bold">Pedido #<?= (int)$id ?> · <?= htmlspecialchars(ucfirst((string)$venda['status'])) ?></div>
        <div class="text-muted small">Origem: <?= ($origem==='com'?'Cupom':'Loja') ?><?= $isZap?' · <i class="fa-brands fa-whatsapp"></i> WhatsApp':'' ?></div>
      </div>
      
    </div>

    <?php if (!$isZap): ?>
      <!-- NÃO WhatsApp -->
     <div class="row g-3">
  <div class="col-md-4">
    <div class="border rounded p-3 h-100">
      <div class="fw-bold mb-2">Data de aprovação</div>
      <div><?= $aprovacao ?></div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="border rounded p-3 h-100">
      <div class="fw-bold mb-2">Valor do frete</div>
      <div>
        <?= ($valorFrete !== null) ? 'R$ '.number_format($valorFrete,2,',','.') : '—' ?>
        <?php if ($freteSrv && strcasecmp($freteSrv,'RETIRAR') !== 0): ?>
          <small class="text-muted"> · <?= htmlspecialchars($freteSrv) ?></small>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="border rounded p-3 h-100">
      <div class="fw-bold mb-2">Forma de pagamento</div>
      <?php if ($pgLabel): ?>
        <div><?= htmlspecialchars($pgLabel) ?></div>
        <?php if ($pgId): ?>
          <div class="text-muted small">ID MP: <?= htmlspecialchars((string)$pgId) ?></div>
        <?php endif; ?>
        <?php if ($pgExtra): ?>
          <div class="text-muted small">Status: <?= htmlspecialchars($pgExtra) ?></div>
        <?php endif; ?>
      <?php else: ?>
        <div>—</div>
      <?php endif; ?>
    </div>
  </div>
</div>



 <div class="border rounded p-3 order-items mb-4">
  <div class="fw-bold mb-2">Itens do pedido</div>
  <div class="items-scroll">
    <?php foreach ($itens as $it): ?>
      <?php
        $img = htmlspecialchars($it['imagem_url'] ?? '', ENT_QUOTES, 'UTF-8');
        if ($img === '') { $img = 'assets/img/produto-placeholder.png'; }
        $vp = array_filter([
          !empty($it['tamanho'])  ? 'Tam: '.htmlspecialchars($it['tamanho'], ENT_QUOTES, 'UTF-8')   : null,
          !empty($it['cor'])      ? 'Cor: '.htmlspecialchars($it['cor'], ENT_QUOTES, 'UTF-8')       : null,
          !empty($it['material']) ? 'Mat: '.htmlspecialchars($it['material'], ENT_QUOTES, 'UTF-8')  : null,
        ]);
      ?>
      <div class="d-flex align-items-center gap-3 border-top py-2">
        <img src="<?= $img ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:12px;background:#f6f6f6;">
        <div class="flex-grow-1">
          <div class="fw-semibold"><?= htmlspecialchars($it['nome']) ?></div>
          <div class="text-muted small">
            Cód: <?= htmlspecialchars($it['codigo']) ?>
            <?php if ($vp): ?> · <?= implode(' · ', $vp) ?><?php endif; ?>
          </div>
        </div>
        <div class="text-end small" style="min-width:110px;">
          Qtd <?= (int)$it['quantidade'] ?><br>
          R$ <?= number_format((float)$it['preco_unitario'], 2, ',', '.') ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div><!-- /.items-scroll -->
</div><!-- /.order-items -->

      <div class="row g-3">
        <div class="col-md-6">
          <div class="border rounded p-3 h-100">
            <div class="fw-bold mb-2">Nome do cliente</div>
            <div><?= htmlspecialchars($cliente) ?></div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="border rounded p-3 h-100">
            <div class="fw-bold mb-2">Endereço de entrega</div>
            <div><?= $cep ? 'CEP: '.htmlspecialchars($cep) : '—' ?></div>
          </div>
        </div>
      </div>

      <div class="text-end">
        <div>Subtotal itens: <strong>R$ <?= number_format($subtotal,2,',','.') ?></strong></div>
        <?php if ($valorFrete!==null): ?>
          <div>Frete: <strong>R$ <?= number_format($valorFrete,2,',','.') ?></strong></div>
          <div class="fs-5">Total: <strong>R$ <?= number_format($subtotal + $valorFrete,2,',','.') ?></strong></div>
        <?php endif; ?>
      </div>

    <?php else: ?>
      <!-- PEDIDOS VIA WHATSAPP -->
      <div class="row g-3">
        <div class="col-md-6">
          <div class="border rounded p-3 h-100">
            <div class="fw-bold mb-2">Data de aprovação</div>
            <div><?= $aprovacao ?></div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="border rounded p-3 h-100">
            <div class="fw-bold mb-2">Data de retirada</div>
            <div><?= $retiradaStr ?: '—' ?></div>
          </div>
        </div>
      </div>

    <div class="border rounded p-3 order-items mb-4">
  <div class="fw-bold mb-2">Itens do pedido</div>
  <div class="items-scroll">
    <?php foreach ($itens as $it): ?>
      <?php
        $img = htmlspecialchars($it['imagem_url'] ?? '', ENT_QUOTES, 'UTF-8');
        if ($img === '') { $img = 'assets/img/produto-placeholder.png'; }
        $vp = array_filter([
          !empty($it['tamanho'])  ? 'Tam: '.htmlspecialchars($it['tamanho'], ENT_QUOTES, 'UTF-8')   : null,
          !empty($it['cor'])      ? 'Cor: '.htmlspecialchars($it['cor'], ENT_QUOTES, 'UTF-8')       : null,
          !empty($it['material']) ? 'Mat: '.htmlspecialchars($it['material'], ENT_QUOTES, 'UTF-8')  : null,
        ]);
      ?>
      <div class="d-flex align-items-center gap-3 border-top py-2">
        <img src="<?= $img ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:12px;background:#f6f6f6;">
        <div class="flex-grow-1">
          <div class="fw-semibold"><?= htmlspecialchars($it['nome']) ?></div>
          <div class="text-muted small">
            Cód: <?= htmlspecialchars($it['codigo']) ?>
            <?php if ($vp): ?> · <?= implode(' · ', $vp) ?><?php endif; ?>
          </div>
        </div>
        <div class="text-end small" style="min-width:110px;">
          Qtd <?= (int)$it['quantidade'] ?><br>
          R$ <?= number_format((float)$it['preco_unitario'], 2, ',', '.') ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div><!-- /.items-scroll -->
</div><!-- /.order-items -->

        

      <div class="row g-3">
        <div class="col-md-6">
          <div class="border rounded p-3 h-100">
            <div class="fw-bold mb-2">Nome do cliente</div>
            <div><?= htmlspecialchars($cliente) ?></div>
          </div>
        </div>
        <div class="col-md-6">
          <div class="border rounded p-3 h-100">
            <div class="fw-bold mb-2">Subtotal</div>
            <div>R$ <?= number_format($subtotal,2,',','.') ?></div>
          </div>
        </div>
      </div>
    <?php endif; ?>

  </div>
  <?php
  echo ob_get_clean();
  exit;
}


?>

<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Minhas compras</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

<style>
  body{background:#fff9; }
   :root{ --nav-h: 80px; }               /* altura aprox. da navbar fixa */
@media (max-width: 991.98px){ :root{ --nav-h: 64px; } }

body{ background:#fff; }

/* Topbar elegante (preta) logo abaixo do header fixo */
.topbar{
  position: sticky;
  top: var(--nav-h);
  z-index: 1030;
  background: #000;                   /* preto */
  color: #fff;
  padding: 12px 16px;
  box-shadow: 0 2px 8px rgba(0,0,0,.25);
}
.title{ font-weight:700; }

.searchbox{
  display:flex; gap:.5rem; align-items:center;
  background:#111;
  border-radius:12px;
  padding:8px 12px;
  border:1px solid rgba(255,255,255,.14);
  color:#fff;
}
.searchbox input{
  border:0; outline:0; width:100%;
  background:transparent; color:#fff;
}
.searchbox input::placeholder{ color:rgba(255,255,255,.6); }

.filter-btn{
  border:1px solid rgba(255,255,255,.25);
  background:transparent;
  color:#fff;
  border-radius:12px;
  padding:8px 14px;
  font-weight:600;
}

/* === Histórico em cards (pendentes/aprovadas) === */
.section-title{ font-weight:800; font-size:1.15rem; margin:16px 0 10px; }
.order-card{
  border:1px solid #eee; border-radius:14px; padding:14px; margin-bottom:12px;
  box-shadow:0 6px 16px rgba(0,0,0,.04); transition:.2s;
  background:#fff;
}
.order-card:hover{ transform: translateY(-2px); box-shadow:0 8px 22px rgba(0,0,0,.06); }
.order-head{ display:flex; justify-content:space-between; align-items:center; gap:.5rem; }
.order-id{ font-weight:700; }
.badge-soft{
  border:1px solid; padding:.25rem .5rem; border-radius:999px; font-size:.75rem; font-weight:700;
}
.badge-pendente{ color:#b45309; border-color:#f59e0b; background:#fffbeb; }
.badge-aprovado{ color:#065f46; border-color:#10b981; background:#ecfdf5; }
.item-row{ display:flex; gap:.75rem; align-items:center; padding:.35rem 0; border-top:1px dashed #eee; }
.item-row:first-of-type{ border-top:0; }
.item-thumb{ width:52px; height:52px; border-radius:10px; object-fit:cover; background:#f6f6f6; }
.item-name{ font-weight:600; }
.item-sub{ color:#6b7280; font-size:.9rem; }
.total-pill{
  font-weight:800; color:#111; background:#f5f5f5; border-radius:999px; padding:.25rem .6rem; font-size:.9rem;
}
.date-divider{ font-size:.9rem; color:#6b7280; margin:8px 0; }

.zap-note{
  font-size:.85rem; color:#6b7280; white-space:nowrap; max-width:55vw; overflow:hidden; text-overflow:ellipsis;
  display:inline-flex; align-items:center; gap:.35rem;
}
.zap-note i{ color:#10b981; } /* verdinho */
.ret-pill{
  display:inline-flex; align-items:center; gap:.4rem;
  padding:.25rem .6rem;
  border-radius:999px;
  font-weight:800;
  font-size:.85rem;
  background:#fff3cd;           /* amarelinho de destaque */
  border:1px solid #ffe69c;
  color:#8a6d3b;
  white-space:nowrap;
}
.ret-pill i{ color:#d39e00; }
.topbar{
  position: sticky;
  top: var(--nav-h);
  z-index: 900;      /* antes estava 1030 */
  background: #000;
  color: #fff;
  padding: 12px 16px;
  box-shadow: 0 2px 8px rgba(0,0,0,.25);
}


/* ====== MOBILE-ONLY (até 575.98px) ====== */
@media (max-width: 575.98px){

  /* Card mais compacto, com mais respiro e toque confortável */
  .order-card{
    border: 1px solid #eaeaea;
    border-radius: 14px;
    padding: 12px;
    margin-bottom: 12px;
    box-shadow: 0 4px 16px rgba(0,0,0,.05);
  }

  /* Cabeçalho empilhado: ID+data em cima, total + status logo abaixo */
  .order-head{
    display: grid;
    grid-template-columns: 1fr;   /* empilha tudo */
    gap: 8px;
    align-items: start;
  }

  .order-id{ font-size: 1rem; font-weight: 800; }
  .order-head .text-muted{ font-size: .8rem; }

  /* Linha da direita (notas + badge + total) vira uma faixa de chips */
  .order-head > .d-flex.align-items-center.gap-2{
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    justify-content: flex-start;
  }

  /* Total bem destacado, estilo chip */
  .total-pill{
    font-weight: 800;
    background: #111;
    color: #fff;
    padding: .35rem .7rem;
    border-radius: 999px;
    font-size: .9rem;
    line-height: 1;
    order: -1;                  /* aparece primeiro na faixa */
  }

  /* Badges mais legíveis no mobile */
  .badge-soft{
    border-width: 0;
    font-size: .78rem;
    font-weight: 700;
    padding: .3rem .6rem;
    border-radius: 999px;
  }
  .badge-pendente{ background:#fff3cd; color:#8a6d3b; }
  .badge-aprovado{ background:#d1fae5; color:#065f46; }

  /* Notas (zap/retirada) com quebra de linha elegante */
  .zap-note,
  .ret-pill{
    max-width: 100%;
    white-space: normal;
    line-height: 1.25;
  }
  .zap-note{
    background: #f7f7f7;
    border: 1px solid #eee;
    border-radius: 10px;
    padding: .3rem .5rem;
    color:#444;
    font-size: .82rem;
  }
  .ret-pill{
    font-size: .82rem;
  }

  /* Itens do pedido: layout tipo “lista” com thumbs maiores */
  .item-row{
    padding: 10px 0;
    gap: 10px;
  }
  .item-thumb{
    width: 64px; height: 64px;
    border-radius: 12px;
    flex: 0 0 64px;
  }
  .item-name{
    font-weight: 700;
    font-size: .95rem;
    margin-bottom: 2px;
  }
  .item-sub{
    font-size: .82rem;
    color: #6b7280;
  }

  /* Botão “Comprar novamente” ocupa a linha toda, mais fácil de tocar */
  .item-row > div:last-child{
    width: 100%;
  }
  .item-row a.btn{
    width: 100%;
    margin-top: 6px;
    border-radius: 10px;
    padding: .5rem .75rem;
  }

  /* Espaços finos entre itens, sem “barreira” visual pesada */
  .item-row{ border-top: 0; }
  .order-card .item-row + .item-row{
    border-top: 1px dashed #eee;
  }
}

/* Itens do pedido: rolagem quando passar de 3 linhas */
.order-items .items-scroll{
  /* cada linha ~64px de thumb + paddings; 3 linhas ≈ 240px */
  max-height: 240px;
  overflow: auto;
  scrollbar-gutter: stable;
}

/* scrollbars bonitinhas (opcional) */
.order-items .items-scroll::-webkit-scrollbar{ height: 8px; width: 8px; }
.order-items .items-scroll::-webkit-scrollbar-thumb{ background:#c7c7c7; border-radius:8px; }
.order-items .items-scroll::-webkit-scrollbar-track{ background:#eee; border-radius:8px; }

@media (max-width: 575.98px){
  /* no mobile cada linha é um pouco mais alta; dá um respiro a mais */
  .order-items .items-scroll{ max-height: 300px; }
}

</style>
</head>
<body>

<!-- Top bar -->
<div class="topbar">
  <div class="d-flex align-items-center justify-content-between mb-2">
    <div class="title">Minhas compras</div>
    <button class="filter-btn" data-bs-toggle="offcanvas" data-bs-target="#filtros">
      <i class="fa-solid fa-sliders"></i> Filtrar
    </button>
  </div>
  <form class="searchbox" method="get">
    <i class="fa-solid fa-magnifying-glass"></i>
    <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Buscar produto ou código...">
    <?php foreach (['status','data_de','data_ate','mes','ano'] as $keep):
      if (isset($_GET[$keep]) && $_GET[$keep] !== ''): ?>
        <input type="hidden" name="<?= $keep ?>" value="<?= htmlspecialchars((string)$_GET[$keep]) ?>">
    <?php endif; endforeach; ?>
  </form>
</div>




<main class="container py-3" style="margin-top: calc(var(--nav-h) + 12px);">
  <div id="cards">
    <?php renderListaCards($vendas, $itens); ?>
  </div>
</main>




<!-- Offcanvas Filtros -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="filtros">
  <div class="offcanvas-header">
    <h5 class="offcanvas-title">Filtrar</h5>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
  </div>
  <div class="offcanvas-body">
    <form method="get" class="vstack gap-3">
      <div>
  <label class="form-label">Mostrar</label>
  <select class="form-select" name="status">
    <?php
      // '' = todas, 'pendente' = pendentes, 'aprovado' = aprovadas
      $opts = [
        ''          => 'Todas',
        'pendente'  => 'Pendentes',
        'aprovado'  => 'Aprovadas',
      ];
      foreach ($opts as $k => $txt) {
        $sel = ($status === $k) ? 'selected' : '';
        echo "<option value=\"".htmlspecialchars($k)."\" $sel>$txt</option>";
      }
    ?>
  </select>
</div>


      <div class="row g-2">
        <div class="col-6">
          <label class="form-label">Mês</label>
          <select class="form-select" name="mes">
            <option value="">-</option>
            <?php for($m=1;$m<=12;$m++): ?>
              <option value="<?= $m ?>" <?= $mes===$m?'selected':'' ?>>
                <?= str_pad((string)$m,2,'0',STR_PAD_LEFT) ?>
              </option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="col-6">
          <label class="form-label">Ano</label>
          <input type="number" class="form-control" name="ano" value="<?= $ano ?: '' ?>" min="2000" max="2100">
        </div>
      </div>

      <div class="text-center text-muted">ou</div>

      <div class="row g-2">
        <div class="col-6">
          <label class="form-label">De</label>
          <input type="date" class="form-control" name="data_de" value="<?= htmlspecialchars($data_de) ?>">
        </div>
        <div class="col-6">
          <label class="form-label">Até</label>
          <input type="date" class="form-control" name="data_ate" value="<?= htmlspecialchars($data_ate) ?>">
        </div>
      </div>

      <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>"><?php endif; ?>

      <div class="d-grid gap-2 mt-2">
        <button class="btn btn-dark" type="submit"><i class="fa-solid fa-filter"></i> Aplicar filtros</button>
        <a class="btn btn-outline-secondary" href="historico.php">Limpar</a>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
// UX: se mês/ano forem preenchidos, limpa datas para evitar conflito
const mes = document.querySelector('select[name="mes"]');
const ano = document.querySelector('input[name="ano"]');
const d1  = document.querySelector('input[name="data_de"]');
const d2  = document.querySelector('input[name="data_ate"]');
function syncDates(){
  if (mes && ano && d1 && d2 && mes.value && ano.value){ d1.value=''; d2.value=''; }
}
mes?.addEventListener('change', syncDates);
ano?.addEventListener('input', syncDates);
</script>
<!-- Modal Detalhes do Pedido -->
<div class="modal fade" id="detalhePedido" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow">
      <div class="modal-header">
        <h5 class="modal-title">Detalhes do pedido</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div id="detalhePedidoBody">
          <div class="text-center text-muted py-4">Carregando…</div>
        </div>
      </div>
    </div>
  </div>
</div>

</body>
</html>
<script>
(function(){
  const input = document.querySelector('.searchbox input[name="q"]');
  const cards = document.getElementById('cards');
  if(!input || !cards) return;

  let t = null;
  const spinner = () => '<div class="text-center py-3 text-muted"><i class="fa fa-spinner fa-spin me-2"></i>carregando…</div>';

  function buildUrl(){
    const params = new URLSearchParams();
    params.set('ajax','1');
    // preserva filtros atuais do formulário (status, mês, ano, datas):
    const keep = ['status','data_de','data_ate','mes','ano'];
    keep.forEach(k=>{
      const el = document.querySelector(`[name="${k}"]`);
      if(el && el.value) params.set(k, el.value);
    });
    if(input.value.trim()!=='') params.set('q', input.value.trim());
    return 'historico.php?' + params.toString();
  }

  async function doSearch(){
    try{
      cards.innerHTML = spinner();
      const url = buildUrl();
      const res = await fetch(url, { headers: { 'X-Requested-With':'XMLHttpRequest' }});
      const html = await res.text();
      cards.innerHTML = html;
    }catch(e){
      console.error(e);
      cards.innerHTML = '<div class="text-danger small py-3">Erro ao buscar resultados.</div>';
    }
  }

  // dispara ao digitar com debounce de 300ms
  input.addEventListener('input', ()=>{
    clearTimeout(t);
    t = setTimeout(doSearch, 300);
  });

  // se o usuário apertar Enter, evita full submit e usa AJAX
  input.closest('form')?.addEventListener('submit', (ev)=>{
    ev.preventDefault();
    doSearch();
  });

})();
</script>
<script>
(function(){
  const modalEl = document.getElementById('detalhePedido');
  const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
  const body = document.getElementById('detalhePedidoBody');
  const cardsWrap = document.getElementById('cards');

  if (!modal || !body || !cardsWrap) return;

  cardsWrap.addEventListener('click', async (ev)=>{
    const card = ev.target.closest('.order-card');
    if (!card) return;

    const id = card.getAttribute('data-venda-id');
    const origem = card.getAttribute('data-origem'); // 'sem' | 'com'
    if (!id || !origem) return;

    body.innerHTML = '<div class="text-center text-muted py-4"><i class="fa fa-spinner fa-spin me-2"></i>Carregando…</div>';
    modal.show();

    try{
      const url = `historico.php?ajax=detalhes&id=${encodeURIComponent(id)}&origem=${encodeURIComponent(origem)}`;
      const res = await fetch(url, { headers: { 'X-Requested-With':'XMLHttpRequest' }});
      const html = await res.text();
      body.innerHTML = html;
    }catch(e){
      console.error(e);
      body.innerHTML = '<div class="text-danger small">Erro ao carregar detalhes.</div>';
    }
  });
})();
</script>


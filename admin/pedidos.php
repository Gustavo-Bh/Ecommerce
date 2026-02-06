<?php require_once 'includes/header.php'; ?>

<?php
// Definir filtros padrão
$status = isset($_GET['status']) ? $_GET['status'] : 'todos';
$periodo = isset($_GET['periodo']) ? $_GET['periodo'] : '30';
$data_inicio = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : date('Y-m-d', strtotime('-30 days'));
$data_fim = isset($_GET['data_fim']) ? $_GET['data_fim'] : date('Y-m-d');

// Construir a consulta SQL com base nos filtros
$sql_filtro = "WHERE 1=1";

// Filtrar por status
if ($status !== 'todos') {
    $sql_filtro .= " AND status = :status";
}

// Filtrar por período
if ($periodo !== 'personalizado') {
    switch ($periodo) {
        case '7':
            $sql_filtro .= " AND data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 7 DAY)";
            $data_inicio = date('Y-m-d', strtotime('-7 days'));
            break;
        case '30':
            $sql_filtro .= " AND data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 30 DAY)";
            $data_inicio = date('Y-m-d', strtotime('-30 days'));
            break;
        case '90':
            $sql_filtro .= " AND data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 90 DAY)";
            $data_inicio = date('Y-m-d', strtotime('-90 days'));
            break;
        case '365':
            $sql_filtro .= " AND data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 365 DAY)";
            $data_inicio = date('Y-m-d', strtotime('-365 days'));
            break;
    }
} else {
    if ($data_inicio && $data_fim) {
        $sql_filtro .= " AND data_venda BETWEEN :data_inicio AND :data_fim";
    }
}

// Buscar pedidos sem cupom com filtros
// ================= UNIFICA VENDAS COM e SEM CUPOM =================
$sql = "
  WITH base AS (
    SELECT
      'semcupom' AS tipo,
      v.id,
      v.user_id,
      v.detalhes,
      v.valor_venda,
      v.data_venda,
      v.status
    FROM vendas_semcupon v

    UNION ALL

    SELECT
      'cupom' AS tipo,
      v.id,
      v.user_id,
      v.detalhes,
      v.valor_venda,
      v.data_venda,
      v.status
    FROM vendas_cupom v
  )
  SELECT
    b.tipo,
    b.id,
    b.detalhes,
    b.valor_venda,
    b.data_venda,
    DATE_FORMAT(b.data_venda, '%d/%m/%Y %H:%i') AS data_formatada,
    b.status,
    b.user_id,
    COALESCE(
      u.email,
      NULLIF(TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(b.detalhes,'Email:',-1), '\n', 1)), ''),
      NULLIF(TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(b.detalhes,'Cliente:',-1), ',', 1)), '')
    ) AS email_cliente
  FROM base b
  LEFT JOIN usuarios u ON u.id = b.user_id
  WHERE 1=1
  " . ($status !== 'todos' ? " AND b.status = :status " : "") . "
  " . ($periodo !== 'personalizado' ? ([
        '7'   => " AND b.data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 7 DAY) ",
        '30'  => " AND b.data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 30 DAY) ",
        '90'  => " AND b.data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 90 DAY) ",
        '365' => " AND b.data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 365 DAY) ",
      ][$periodo] ?? ""
  ) : " AND b.data_venda BETWEEN :data_inicio AND :data_fim ") . "
  ORDER BY b.data_venda DESC
";
$stmt = $pdo->prepare($sql);

/* binds dos filtros */
if ($status !== 'todos') {
  $stmt->bindParam(':status', $status, PDO::PARAM_STR);
}
if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
  $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
  $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}

$stmt->execute();
$pedidos = $stmt->fetchAll(PDO::FETCH_ASSOC);
// Helper: mostra "R123" para vendas de cupom e "123" para sem cupom
function formatPedidoId(array $p): string {
  $id = (int)($p['id'] ?? 0);
  return (($p['tipo'] ?? 'semcupom') === 'cupom') ? ('R'.$id) : (string)$id;
}



// Buscar total de itens para cada pedido
// Buscar total de itens para cada pedido
// Buscar total de itens para cada pedido
foreach ($pedidos as &$pedido) {

  // Conta itens conforme a origem
  if (($pedido['tipo'] ?? 'semcupom') === 'cupom') {
    $sqlItens = "
      SELECT COUNT(*) AS total_itens, SUM(quantidade) AS total_produtos
      FROM vendas_cupom_itens
      WHERE venda_cupom_id = :id
    ";
  } else {
    $sqlItens = "
      SELECT COUNT(*) AS total_itens, SUM(quantidade) AS total_produtos
      FROM vendas_semcupon_itens
      WHERE venda_semcupom_id = :id
    ";
  }

  $stI = $pdo->prepare($sqlItens);
  $stI->bindValue(':id', (int)$pedido['id'], PDO::PARAM_INT);
  $stI->execute();
  $itens = $stI->fetch(PDO::FETCH_ASSOC) ?: ['total_itens'=>0,'total_produtos'=>0];

  $pedido['total_itens']    = (int)($itens['total_itens'] ?? 0);
  $pedido['total_produtos'] = (int)($itens['total_produtos'] ?? 0);

  // entrega: se vier de WhatsApp/retirada detecta pelo texto; mantém sua lógica
  $pedido['entrega'] = 'SIM';
  $det = (string)($pedido['detalhes'] ?? '');
  $isZap = (stripos($det, 'RETIRAR NA LOJA') !== false)
        || (stripos($det, 'WhatsApp') !== false)
        || preg_match('/\bEmail:\s*/i', $det);

  if ($isZap) {
    // nome e email_cliente para retirada (mantém sua regra)
    $nome = '';
    if (preg_match('/Cliente:\s*([^,]+)/i', $det, $m)) $nome = trim($m[1]);
    if ($nome === '' && !empty($pedido['user_id'])) {
      $stmtNome = $pdo->prepare("SELECT nome FROM usuarios WHERE id = :id LIMIT 1");
      $stmtNome->execute([':id' => (int)$pedido['user_id']]);
      $nome = $stmtNome->fetchColumn() ?: '';
    }
    if ($nome === '') $nome = trim((string)($pedido['email_cliente'] ?? '—'));

    $pedido['nome_cliente']  = $nome !== '' ? $nome : '—';
    $pedido['email_cliente'] = 'Retirada na Loja';
    $pedido['entrega']       = 'NÃO';
  } else {
    $nome = '';
    if (preg_match('/Cliente:\s*([^,]+)/i', $det, $m)) $nome = trim($m[1]);
    $pedido['nome_cliente']  = $nome !== '' ? $nome : '—';
    $pedido['email_cliente'] = '';
  }

  // compatibilidade
  $pedido['valor_total'] = $pedido['valor_venda'];
}
unset($pedido);



 // Limpar referência

// Calcular totais
$total_pedidos = count($pedidos);
$valor_total = 0;
$total_produtos = 0;

foreach ($pedidos as $pedido) {
    $valor_total += $pedido['valor_venda'];
    $total_produtos += $pedido['total_produtos'];
}

// Verificar se há mensagens de sucesso ou erro
$mensagem = '';
$tipo_mensagem = '';

if (isset($_GET['sucesso'])) {
    switch ($_GET['sucesso']) {
        case 'aprovado':
            $mensagem = 'Pedido aprovado com sucesso! O estoque foi atualizado.';
            $tipo_mensagem = 'success';
            break;
        case 'rejeitado':
            $mensagem = 'Pedido rejeitado com sucesso!';
            $tipo_mensagem = 'success';
            break;
    }
} elseif (isset($_GET['erro'])) {
    $mensagem = 'Erro: ' . urldecode($_GET['erro']);
    $tipo_mensagem = 'danger';
}
?>
<?php
// ===== Retiradas: carregar agendados a partir de HOJE =====

// util: hoje (YYYY-MM-DD) no timezone do PHP
$hoje = (new DateTime('today'))->format('Y-m-d');

$sqlRet = "
  SELECT
    v.id,
    v.retirada_dia,
    v.retirada_hora,
    v.detalhes,
    v.valor_venda,
    v.status,
    v.user_id,
    v.pagamento_obs,
    u.email       AS email_user,
    u.telefone    AS telefone_user,
    u.nome        AS nome_user         -- ⬅️ novo
  FROM vendas_semcupon v
  LEFT JOIN usuarios u ON u.id = v.user_id
  WHERE v.retirada_dia IS NOT NULL
    AND v.retirada_dia >= :hoje
  ORDER BY v.retirada_dia ASC, v.retirada_hora ASC
";
// Extrai "Cliente: Fulano" do detalhes quando veio via WhatsApp
function extrairNomeDeDetalhes(string $detalhes): ?string {
  if (preg_match('/(?:Cliente|Nome)\s*:\s*([^,\r\n]+)/i', $detalhes, $m)) {
    return trim($m[1]);
  }
  return null;
}

function extrairTelefoneDeDetalhes(string $detalhes): ?string {
  // 1) após "Telefone:" / "Celular:" / "WhatsApp:"
  if (preg_match('/(?:Telefone|Celular|WhatsApp)\s*:\s*([+\d\s().-]{8,})/i', $detalhes, $m)) {
    $d = preg_replace('/\D+/', '', $m[1]);
    return $d ?: null;
  }
  // 2) fallback: pegue a primeira sequência “grande” de dígitos (10+)
  if (preg_match('/[+\d\s().-]{10,}/', $detalhes, $m)) {
    $d = preg_replace('/\D+/', '', $m[0]);
    return strlen($d) >= 10 ? $d : null;
  }
  return null;
}


// Apenas para exibir (não afeta o link do wa.me)
function formatarTelefoneViz(?string $tel): string {
  $d = preg_replace('/\D+/', '', (string)$tel);
  if (strlen($d) >= 11) {
    // tenta (31) 99888-7777
    return sprintf('(%s) %s-%s', substr($d, -11, 2), substr($d, -9, 5), substr($d, -4));
  }
  if (strlen($d) >= 10) {
    return sprintf('(%s) %s-%s', substr($d, -10, 2), substr($d, -8, 4), substr($d, -4));
  }
  return $tel ?: '—';
}

$stRet = $pdo->prepare($sqlRet);
$stRet->execute([':hoje'=>$hoje]);
$retiradas = $stRet->fetchAll(PDO::FETCH_ASSOC);
// depois de: $retiradas = $stRet->fetchAll(PDO::FETCH_ASSOC);

foreach ($retiradas as &$r) {
  if (empty($r['nome_user']) || empty($r['telefone_user'])) {
    $emailDet = extrairEmailDeDetalhes((string)$r['detalhes']);
    if ($emailDet) {
      $stU = $pdo->prepare("SELECT nome, telefone FROM usuarios WHERE email = :em LIMIT 1");
      $stU->execute([':em' => $emailDet]);
      if ($u = $stU->fetch(PDO::FETCH_ASSOC)) {
        // só preenche se estiver vazio
        if (empty($r['nome_user']))     $r['nome_user']     = $u['nome'];
        if (empty($r['telefone_user'])) $r['telefone_user'] = $u['telefone'];
      }
    }
  }
}
unset($r);


// 2) Agrupa por data e separa os de HOJE
$grupo = [];
$hojeList = [];
foreach ($retiradas as $r) {
  if ($r['retirada_dia'] === $hoje) $hojeList[] = $r;
  $grupo[$r['retirada_dia']][] = $r;
}

// 3) função util pra extrair e-mail quando veio via WhatsApp (detalhes)
function extrairEmailDeDetalhes(string $detalhes): ?string {
  if (preg_match('/Email:\s*([^\r\n;]+)/i', $detalhes, $m)) {
    return trim($m[1]);
  }
  if (preg_match('/[\w\.\-]+@[\w\.\-]+\.\w+/', $detalhes, $m)) { // fallback e-mail no texto
    return trim($m[0]);
  }
  return null;
}

// 4) monta itens do pedido (nome x qtd). Ajuste os JOINs conforme seu esquema:
function itensPedido(PDO $pdo, int $vendaId): array {
  $sql = "
    SELECT 
      COALESCE(p.nome, CONCAT('Item #', vsi.id)) AS nome,
      vsi.quantidade
    FROM vendas_semcupon_itens vsi
    LEFT JOIN produto_modificacoes pm ON pm.id = vsi.modificacao_id
    /* 🔧 produto SEMPRE pelo produto_id do item */
    LEFT JOIN produtos p             ON p.id = COALESCE(vsi.produto_id, pm.produto_id)
    WHERE vsi.venda_semcupom_id = :id
  ";
  $st = $pdo->prepare($sql);
  $st->execute([':id'=>$vendaId]);
  return $st->fetchAll(PDO::FETCH_ASSOC);
}


// 5) util: url do WhatsApp
function waUrl(?string $telefone, string $mensagem): string {
  // normaliza telefone (ex.: 31 99889-8888 -> 5531998898888). Ajuste DDI se quiser forçar +55
  $digits = preg_replace('/\D+/', '', (string)$telefone);
  if ($digits && str_starts_with($digits, '55') === false) $digits = '55'.$digits;
  $digits = $digits ?: '553183094507'; // fallback número da loja
  return 'https://wa.me/'.$digits.'?text='.rawurlencode($mensagem);
}
?>

<!-- OFFCANVAS: Datas de retirada -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="ocRetiradas" aria-labelledby="ocRetiradasLabel" style="max-width: 520px">
  <div class="offcanvas-header">
    <h5 class="offcanvas-title" id="ocRetiradasLabel"><i class="fas fa-calendar-check me-2"></i> Agendamentos de Retirada</h5>
    <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
  </div>
  <div class="offcanvas-body">

    <?php if (empty($retiradas)): ?>
      <div class="text-center text-muted">
        <i class="fas fa-calendar-times fa-2x mb-2"></i>
        <p>Não há retiradas agendadas a partir de hoje.</p>
      </div>
    <?php else: ?>

      <!-- Destaque HOJE -->
      <?php if (!empty($hojeList)): ?>
        <div class="mb-3">
          <div class="d-flex align-items-center mb-2">
            <span class="badge rounded-pill bg-danger me-2">HOJE</span>
            <strong><?= (new DateTime($hoje))->format('d/m/Y') ?></strong>
          </div>
          <div class="d-grid gap-2">
          <?php foreach ($hojeList as $row):
 $email = $row['email_user'] ?: extrairEmailDeDetalhes((string)$row['detalhes']) ?: '—';

$foneRaw = $row['telefone_user'] ?: extrairTelefoneDeDetalhes((string)$row['detalhes']) ?: null;
$foneViz = formatarTelefoneViz($foneRaw);


// NOME: user -> "Cliente: ..." -> '(sem nome)'
$nome = $row['nome_user'] ?: extrairNomeDeDetalhes((string)$row['detalhes']) ?: '(sem nome)';

// HORA + ITENS
$hora   = $row['retirada_hora'] ? substr($row['retirada_hora'],0,5) : '--:--';
$itens  = itensPedido($pdo, (int)$row['id']);
$linhas = array_map(fn($i)=> '• '.$i['nome'].' x'.$i['quantidade'], $itens);

// MENSAGEM + WHATSAPP (se não tiver telefone do user, a waUrl já usa fallback da loja)
$dataPt = isset($dia) ? (new DateTime($dia))->format('d/m/Y') : (new DateTime($hoje))->format('d/m/Y');
$quando = (isset($dia) && $dia !== $hoje) ? "em $dataPt" : "hoje";
$msg    = "Olá, $nome! Sobre a retirada do pedido  $quando às {$hora}.";
$wa     = waUrl($foneRaw, $msg);
?>
 <div class="card border-0 shadow-sm">
  <div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div class="flex-grow-1 min-w-0">
        <div class="small text-muted mb-1">
          <i class="far fa-calendar me-1"></i>
          <?= (new DateTime($row['retirada_dia']))->format('d/m/Y') ?>
          às <?= $hora ?>
        </div>
        <div class="fw-bold text-truncate"><?= htmlspecialchars($nome) ?></div>
        <?php if (!empty($email)): ?>
          <div class="text-muted small text-truncate"><?= htmlspecialchars($email) ?></div>
        <?php endif; ?>
      </div>
      <div class="text-end flex-shrink-0">
        <span class="badge <?= $row['status'] === 'pendente' ? 'bg-warning' : ($row['status'] === 'aprovado' ? 'bg-success' : 'bg-danger') ?>">
          <?= ucfirst($row['status']) ?>
        </span>
      </div>
    </div>
    <?php
  $obs = trim((string)($row['pagamento_obs'] ?? ''));
  if ($obs !== ''):
?>
  <div class="obs-pedido">
    <span class="obs-label"><i class="fas fa-receipt me-1"></i> OBS:</span>
    <?= nl2br(htmlspecialchars($obs)) ?>
  </div>
<?php endif; ?>


    <?php if ($linhas): ?>
      <div class="mt-2">
        <div class="small text-muted mb-1">Itens</div>
        <ul class="mb-2 ps-3">
          <?php foreach ($linhas as $l): ?><li><?= htmlspecialchars($l) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <div class="d-flex gap-2">
      <a class="btn btn-sm btn-success" target="_blank" rel="noopener" href="<?= htmlspecialchars($wa) ?>">
        <i class="fab fa-whatsapp me-1"></i> WhatsApp
      </a>
      <a class="btn btn-sm btn-outline-secondary" href="pedido-detalhes.php?tipo=semcupom&id=<?= (int)$row['id'] ?>">
  Detalhes
</a>

    </div>
  </div>
</div>

<?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <!-- Próximas datas (agrupadas) -->
      <?php foreach ($grupo as $dia => $lista): if ($dia === $hoje) continue; ?>
        <div class="mb-3">
          <div class="d-flex align-items-center mb-2">
            <span class="badge rounded-pill bg-primary me-2">PRÓXIMO</span>
            <strong><?= (new DateTime($dia))->format('d/m/Y') ?></strong>
          </div>
          <div class="d-grid gap-2">
           <?php foreach ($lista as $row):
  $email = $row['email_user'] ?: extrairEmailDeDetalhes((string)$row['detalhes']) ?: '—';

// TELEFONE: raw p/ link, viz p/ mostrar
$foneRaw = $row['telefone_user'] ?: null;           // pode ser null se pedido via zap sem user_id
$foneViz = formatarTelefoneViz($foneRaw);           // exibe (31) 99888-7777 ou '—'

// NOME: user -> "Cliente: ..." -> '(sem nome)'
$nome = $row['nome_user'] ?: extrairNomeDeDetalhes((string)$row['detalhes']) ?: '(sem nome)';

// HORA + ITENS
$hora   = $row['retirada_hora'] ? substr($row['retirada_hora'],0,5) : '--:--';
$itens  = itensPedido($pdo, (int)$row['id']);
$linhas = array_map(fn($i)=> '• '.$i['nome'].' x'.$i['quantidade'], $itens);

// MENSAGEM + WHATSAPP (se não tiver telefone do user, a waUrl já usa fallback da loja)
$dataPt = isset($dia) ? (new DateTime($dia))->format('d/m/Y') : (new DateTime($hoje))->format('d/m/Y');
$quando = (isset($dia) && $dia !== $hoje) ? "em $dataPt" : "hoje";
$msg    = "Olá, $nome! Sobre a retirada do pedido $quando às {$hora}.";
$wa     = waUrl($foneRaw, $msg);
?>
  <div class="card border-0 shadow-sm">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-start">
        <div>
          <div class="small text-muted mb-1">
            <i class="far fa-clock me-1"></i> <?= $hora ?>
          </div>
        <div class="fw-bold" style="font-size:1.05rem;">
  <?= htmlspecialchars($nome) ?>
</div>
<div class="text-muted" style="font-size:.9rem;">
  <strong>contato —</strong>
  <?= htmlspecialchars($foneViz) ?> &nbsp;•&nbsp; <?= htmlspecialchars($email) ?>
</div>

        </div>
        <span class="badge <?= $row['status']==='pendente'?'bg-warning':'bg-success' ?>">
          <?= ucfirst($row['status']) ?>
        </span>
      </div>
      <?php
  $obs = trim((string)($row['pagamento_obs'] ?? ''));
  if ($obs !== ''):
?>
  <div class="obs-pedido">
    <span class="obs-label"><i class="fas fa-receipt me-1"></i> OBS:</span>
    <?= nl2br(htmlspecialchars($obs)) ?>
  </div>
<?php endif; ?>

      <?php if ($linhas): ?>
        <div class="mt-2">
          <div class="small text-muted mb-1">Itens</div>
          <ul class="mb-2 ps-3">
            <?php foreach ($linhas as $l): ?><li><?= htmlspecialchars($l) ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
      <div class="d-flex gap-2">
        <a class="btn btn-sm btn-success" target="_blank" rel="noopener" href="<?= htmlspecialchars($wa) ?>">
          <i class="fab fa-whatsapp me-1"></i> WhatsApp
        </a>
        <a class="btn btn-sm btn-outline-secondary" href="pedido-detalhes.php?id=<?= (int)$row['id'] ?>">
          Detalhes
        </a>
      </div>
    </div>
  </div>
<?php endforeach; ?>

          </div>
        </div>
      <?php endforeach; ?>

    <?php endif; ?>
  </div>
</div>


<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1>Aprovação de Pedidos</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active" aria-current="page">Pedidos</li>
            </ol>
        </nav>
    </div>
</div>

<?php if (!empty($mensagem)): ?>
    <div class="alert alert-<?php echo $tipo_mensagem; ?> alert-dismissible fade show" role="alert">
        <?php echo $mensagem; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<!-- Filtros -->
<div class="card mb-4">
    <div class="card-header bg-white">
        <h5 class="mb-0">Filtros</h5>
    </div>
    <div class="card-body">
        <form action="" method="get" class="row g-3" id="formFiltros">

            <div class="col-md-3">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="todos" <?php echo $status === 'todos' ? 'selected' : ''; ?>>Todos</option>
                    <option value="pendente" <?php echo $status === 'pendente' ? 'selected' : ''; ?>>Pendente</option>
                    <option value="aprovado" <?php echo $status === 'aprovado' ? 'selected' : ''; ?>>Aprovado</option>
                    <option value="rejeitado" <?php echo $status === 'rejeitado' ? 'selected' : ''; ?>>Rejeitado</option>
                </select>
            </div>
            
            <div class="col-md-3">
                <label for="periodo" class="form-label">Período</label>
                <select class="form-select" id="periodo" name="periodo" onchange="toggleDataPersonalizada()">
                    <option value="7" <?php echo $periodo === '7' ? 'selected' : ''; ?>>Últimos 7 dias</option>
                    <option value="30" <?php echo $periodo === '30' ? 'selected' : ''; ?>>Últimos 30 dias</option>
                    <option value="90" <?php echo $periodo === '90' ? 'selected' : ''; ?>>Últimos 90 dias</option>
                    <option value="365" <?php echo $periodo === '365' ? 'selected' : ''; ?>>Último ano</option>
                    <option value="personalizado" <?php echo $periodo === 'personalizado' ? 'selected' : ''; ?>>Personalizado</option>
                </select>
            </div>
            
            <div class="col-md-3 data-personalizada" style="display: <?php echo $periodo === 'personalizado' ? 'block' : 'none'; ?>">
                <label for="data_inicio" class="form-label">Data Início</label>
                <input type="date" class="form-control" id="data_inicio" name="data_inicio" value="<?php echo $data_inicio; ?>">
            </div>
            
            <div class="col-md-3 data-personalizada" style="display: <?php echo $periodo === 'personalizado' ? 'block' : 'none'; ?>">
                <label for="data_fim" class="form-label">Data Fim</label>
                <input type="date" class="form-control" id="data_fim" name="data_fim" value="<?php echo $data_fim; ?>">
            </div>
            
            <div class="col-md-3 d-flex align-items-end">
  <div class="d-flex gap-2">
    <button type="submit" class="btn btn-purple">
      <i class="fas fa-filter me-2"></i> Filtrar
    </button>
    <button type="button" class="btn btn-outline-secondary" id="btnLimparFiltros">
      Limpar
    </button>
  </div>
</div>

        </form>
    </div>
</div>

<!-- Cards de Resumo -->
<div class="row mb-4">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="rounded-circle bg-light-purple p-3">
                        <i class="fas fa-shopping-cart fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Total de Pedidos</h6>
                <h3 class="mb-0 fw-bold"><?php echo $total_pedidos; ?></h3>
                <p class="text-muted small mb-0">
                    <?php if ($periodo === 'personalizado'): ?>
                        <?php echo date('d/m/Y', strtotime($data_inicio)); ?> até <?php echo date('d/m/Y', strtotime($data_fim)); ?>
                    <?php else: ?>
                        <?php 
                        switch ($periodo) {
                            case '7': echo 'Últimos 7 dias'; break;
                            case '30': echo 'Últimos 30 dias'; break;
                            case '90': echo 'Últimos 90 dias'; break;
                            case '365': echo 'Último ano'; break;
                        }
                        ?>
                    <?php endif; ?>
                </p>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="rounded-circle bg-light-purple p-3">
                        <i class="fas fa-dollar-sign fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Valor Total</h6>
                <h3 class="mb-0 fw-bold">R$ <?php echo number_format($valor_total, 2, ',', '.'); ?></h3>
                <p class="text-muted small mb-0">Pedidos no período selecionado</p>
            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-body text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="rounded-circle bg-light-purple p-3">
                        <i class="fas fa-box fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Total de Produtos</h6>
                <h3 class="mb-0 fw-bold"><?php echo $total_produtos; ?></h3>
                <p class="text-muted small mb-0">Itens vendidos no período</p>
            </div>
        </div>
    </div>
</div>

<!-- Tabela de Pedidos -->
<div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Lista de Pedidos</h5>
    </div>
    <div class="card-body">
      <div class="card-body">
  <?php if (empty($pedidos)): ?>
    <div class="text-center py-4">
      <i class="fas fa-shopping-cart text-muted mb-3" style="font-size: 3rem;"></i>
      <p class="mb-0">Nenhum pedido encontrado para os filtros selecionados.</p>
    </div>
  <?php else: ?>

    <!-- MOBILE: cards -->
    <div class="d-md-none">
      <?php foreach ($pedidos as $pedido): ?>
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-start">
              <div>
                <div class="small text-muted mb-1">
                  <i class="far fa-calendar me-1"></i> <?= $pedido['data_formatada'] ?>
                </div>
                <div class="small text-muted mb-1">
  Pedido <strong>#<?= htmlspecialchars(formatPedidoId($pedido)) ?></strong>
</div>

                <div class="fw-bold"><?= htmlspecialchars($pedido['nome_cliente']) ?></div>
                <?php if (!empty($pedido['email_cliente'])): ?>
                  <div class="text-muted small"><?= htmlspecialchars($pedido['email_cliente']) ?></div>
                <?php endif; ?>
              </div>
              <span class="badge 
                <?= $pedido['status'] == 'pendente' ? 'bg-warning' : 
                   ($pedido['status'] == 'aprovado' ? 'bg-success' : 'bg-danger') ?>">
                <?= ucfirst($pedido['status']) ?>
              </span>
            </div>

            <div class="mt-3">
              <div><strong>Entrega:</strong> 
                <?php if ($pedido['entrega'] === 'NÃO'): ?>
                  <span class="badge bg-secondary">NÃO</span>
                <?php else: ?>
                  <span class="badge bg-success">SIM</span>
                <?php endif; ?>
              </div>
              <div><strong>Itens:</strong> <?= $pedido['total_itens'] ?> (<?= $pedido['total_produtos'] ?> produtos)</div>
              <div><strong>Valor Total:</strong> R$ <?= number_format($pedido['valor_total'], 2, ',', '.') ?></div>
            </div>

            <div class="mt-3 d-flex gap-2 flex-wrap">
<a href="pedido-detalhes.php?tipo=<?= urlencode($pedido['tipo']) ?>&id=<?= (int)$pedido['id'] ?>" class="btn btn-sm btn-outline-info">
                <i class="fas fa-eye me-1"></i> Detalhes
              </a>

              <?php if ($pedido['status'] == 'pendente'): ?>
               <button class="btn btn-sm btn-success" 
        data-bs-toggle="modal" data-bs-target="#modalAprovar"
        data-id="<?= (int)$pedido['id'] ?>"
        data-tipo="<?= htmlspecialchars($pedido['tipo']) ?>"
        data-valor="<?= number_format($pedido['valor_total'], 2, ',', '.') ?>">

                  <i class="fas fa-check me-1"></i> Aprovar
                </button>
               <button class="btn btn-sm btn-danger" 
        data-bs-toggle="modal" data-bs-target="#modalRejeitar"
        data-id="<?= (int)$pedido['id'] ?>"
        data-tipo="<?= htmlspecialchars($pedido['tipo']) ?>">

                  <i class="fas fa-times me-1"></i> Rejeitar
                </button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- DESKTOP: tabela -->
    <div class="d-none d-md-block table-responsive">
      <table class="table table-hover align-middle">
        <thead>
  <tr>
    <th>Pedido</th>
    <th>Data</th>
    <th>Cliente</th>
    <th>Entrega</th>
    <th>Itens</th>
    <th>Valor Total</th>
    <th>Status</th>
    <th>Ações</th>
  </tr>
</thead>

<tbody>
  <?php foreach ($pedidos as $pedido): ?>
    <tr>
     <td>
  <a href="pedido-detalhes.php?tipo=<?= urlencode($pedido['tipo']) ?>&id=<?= (int)$pedido['id'] ?>" class="text-decoration-none">
    <?= htmlspecialchars(formatPedidoId($pedido)) ?>
  </a>
</td>

      <td><?= $pedido['data_formatada'] ?></td>
      <td>
        <?= htmlspecialchars($pedido['nome_cliente']) ?><br>
        <?php if (!empty($pedido['email_cliente'])): ?>
          <small class="text-muted"><?= htmlspecialchars($pedido['email_cliente']) ?></small>
        <?php endif; ?>
      </td>
      <td>
        <?= $pedido['entrega'] === 'NÃO'
              ? '<span class="badge bg-secondary">NÃO</span>'
              : '<span class="badge bg-success">SIM</span>' ?>
      </td>
      <td><?= $pedido['total_itens'] ?> itens (<?= $pedido['total_produtos'] ?> produtos)</td>
      <td>R$ <?= number_format($pedido['valor_total'], 2, ',', '.') ?></td>
      <td>
        <span class="badge 
          <?= $pedido['status'] == 'pendente' ? 'bg-warning' : 
             ($pedido['status'] == 'aprovado' ? 'bg-success' : 'bg-danger') ?>">
          <?= ucfirst($pedido['status']) ?>
        </span>
      </td>
      <td>
        <div class="btn-group">
          <a href="pedido-detalhes.php?tipo=<?= urlencode($pedido['tipo']) ?>&id=<?= (int)$pedido['id'] ?>" 
   class="btn btn-sm btn-info" title="Ver Detalhes">

            <i class="fas fa-eye"></i>
          </a>
          <?php if ($pedido['status'] == 'pendente'): ?>
            <button class="btn btn-sm btn-success"
        data-bs-toggle="modal" data-bs-target="#modalAprovar"
        data-id="<?= (int)$pedido['id'] ?>"
        data-tipo="<?= htmlspecialchars($pedido['tipo']) ?>"
        data-valor="<?= number_format($pedido['valor_total'], 2, ',', '.') ?>">

              <i class="fas fa-check"></i>
            </button>
           <button class="btn btn-sm btn-danger"
        data-bs-toggle="modal" data-bs-target="#modalRejeitar"
        data-id="<?= (int)$pedido['id'] ?>"
        data-tipo="<?= htmlspecialchars($pedido['tipo']) ?>">

              <i class="fas fa-times"></i>
            </button>
          <?php endif; ?>
        </div>
      </td>
    </tr>
  <?php endforeach; ?>
</tbody>

      </table>
    </div>

  <?php endif; ?>
</div>

           
</div>

<!-- Modal para Aprovar Pedido -->
<div class="modal fade" id="modalAprovar" tabindex="-1" aria-labelledby="modalAprovarLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalAprovarLabel">Confirmar Aprovação</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p>Tem certeza que deseja aprovar o pedido <strong id="pedidoId"></strong>?</p>
                <p>Valor total: <strong id="pedidoValor"></strong></p>
                <p class="text-warning"><i class="fas fa-exclamation-triangle me-2"></i> Esta ação irá atualizar o estoque dos produtos.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <a href="#" id="btnConfirmarAprovacao" class="btn btn-success">Confirmar Aprovação</a>
            </div>
        </div>
    </div>
</div>

<!-- Modal para Rejeitar Pedido -->
<div class="modal fade" id="modalRejeitar" tabindex="-1" aria-labelledby="modalRejeitarLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalRejeitarLabel">Confirmar Rejeição</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p>Tem certeza que deseja rejeitar o pedido <strong id="pedidoIdRejeitar"></strong>?</p>
                <div class="mb-3">
                    <label for="motivoRejeicao" class="form-label">Motivo da Rejeição (opcional)</label>
                    <textarea class="form-control" id="motivoRejeicao" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <a href="#" id="btnConfirmarRejeicao" class="btn btn-danger">Confirmar Rejeição</a>
            </div>
        </div>
    </div>
</div>

<!-- Adicionar CSS personalizado -->
<style>
    .bg-light-purple {
        background-color: rgba(121, 82, 179, 0.1);
    }
    
    .text-purple {
        color: #7952b3;
    }
    @media (max-width: 767.98px) {
  .card .text-truncate {
    max-width: 100%;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }

  /* Garante que o badge não vaze do card */
  .card .badge {
    white-space: nowrap;
  }

  /* Mantém o badge alinhado mesmo com texto longo */
  .card .d-flex.flex-wrap {
    row-gap: .25rem;
  }
}
/* Botão gradiente roxo */
:root {
    --purple: #7952b3;
    --dark-purple: #5a3790;
}

.btn-gradient-purple {
    background: linear-gradient(135deg, var(--purple), var(--dark-purple));
    color: white !important;
    border: none;
    font-weight: 600;
    padding: 0.75rem 1.5rem;
    transition: all 0.3s ease;
}

.btn-gradient-purple:hover {
    background: linear-gradient(135deg, var(--dark-purple), var(--purple));
    color: white !important;
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(121, 82, 179, 0.3);
}

/* Se quiser também criar uma versão sólida */
.btn-purple {
    background-color: var(--purple);
    color: white;
    border: none;
}

.btn-purple:hover {
    background-color: var(--dark-purple);
    color: white;
}
/* Observações do pedido — destaque chamativo */
.obs-pedido {
  background: linear-gradient(90deg, #fff7d6, #ffefb0);
  border: 1px solid #f5d97b;
  border-left: 6px solid #f0b429;
  color: #5c4a1d;
  border-radius: 10px;
  padding: .75rem .9rem;
  margin-top: .5rem;
}
.obs-pedido .obs-label {
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: .02em;
  margin-right: .35rem;
}
/* Backdrop dos MODAIS */
.modal-backdrop {
  --bs-backdrop-bg: #000;     /* cor */
  --bs-backdrop-opacity: .6;  /* intensidade */
  backdrop-filter: blur(2px); /* leve blur */
  z-index: 1060 !important;
}
.modal { z-index: 1065 !important; }

/* Backdrop do OFFCANVAS (menu lateral) */
.offcanvas-backdrop {
  --bs-backdrop-bg: #000;
  --bs-backdrop-opacity: .5;
  backdrop-filter: blur(2px);
  z-index: 1040 !important;
}
.offcanvas { z-index: 1045 !important; }

/* Mobile: um pouco mais claro */
@media (max-width: 576px) {
  .modal-backdrop    { --bs-backdrop-opacity: .35; backdrop-filter: blur(1.5px); }
  .offcanvas-backdrop{ --bs-backdrop-opacity: .30; backdrop-filter: blur(1.5px); }
}

/* Fallback se não houver suporte a blur */
@supports not (backdrop-filter: blur(2px)) {
  .modal-backdrop    { background-color: rgba(0,0,0,.6) !important; }
  .offcanvas-backdrop{ background-color: rgba(0,0,0,.5) !important; }
}
/* Offcanvas "Agendamentos de Retirada" — largura menor no mobile */
#ocRetiradas { 
  /* largura padrão (desktop/tablet) */
  --bs-offcanvas-width: 520px;
}

/* MOBILE: deixa mais estreito pra não “vazar” da tela */
@media (max-width: 576px){
  #ocRetiradas{
    /* ocupa a tela quase toda, mas com respiro */
    --bs-offcanvas-width: calc(100vw - 24px); /* 12px de respiro nas bordas */
    border-radius: 12px 0 0 12px;             /* cantos arredondados na borda esquerda */
  }

  /* opcional: reduz um pouco o padding interno pra caber melhor */
  #ocRetiradas .offcanvas-body{
    padding: 12px;
  }
}
/* ==== MOBILE: evitar que o badge "Aprovado" saia do card nos cards da lista ==== */
@media (max-width: 575.98px){
  /* Deixa o cabeçalho do card quebrar linha quando precisar */
  .d-md-none .card .card-body > .d-flex.justify-content-between.align-items-start{
    flex-wrap: wrap;
    gap: .25rem .5rem;                /* respiro quando quebrar */
  }

  /* Permite que a coluna da esquerda encolha e faça ellipsis */
  .d-md-none .card .card-body > .d-flex.justify-content-between.align-items-start > div{
    min-width: 0;                     /* IMPORTANTÍSSIMO p/ truncar */
    flex: 1 1 auto;
  }

  /* Badge vai para a direita e não deforma */
  .d-md-none .card .card-body > .d-flex.justify-content-between.align-items-start .badge{
    margin-left: auto;
    flex-shrink: 0;
    white-space: normal;              /* override do nowrap anterior */
    font-size: .75rem;                /* menorzinho no mobile */
    padding: .25rem .5rem;            /* compacta largura */
  }

  /* E-mail/linha auxiliar com ellipsis */
  .d-md-none .card .card-body > .d-flex.justify-content-between.align-items-start .text-muted.small{
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    max-width: 100%;
  }
}

</style>
<!-- Botão flutuante "Ver datas de retirada" -->
<a class="btn btn-lg btn-gradient-purple position-fixed"
   style="right:20px; bottom:20px; z-index:1040; border-radius:30px; box-shadow:0 12px 24px rgba(121,82,179,.25);"
   data-bs-toggle="offcanvas" href="#ocRetiradas" role="button" aria-controls="ocRetiradas">
  <i class="fas fa-calendar-check me-2"></i> Ver datas de retirada
</a>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>


<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Função para alternar exibição de campos de data personalizada
        window.toggleDataPersonalizada = function() {
            const periodo = document.getElementById('periodo').value;
            const camposData = document.querySelectorAll('.data-personalizada');
            
            camposData.forEach(campo => {
                campo.style.display = periodo === 'personalizado' ? 'block' : 'none';
            });
        };
        
        // Modal de aprovação
        const modalAprovar = document.getElementById('modalAprovar');
        if (modalAprovar) {
            modalAprovar.addEventListener('show.bs.modal', function(event) {
  const button = event.relatedTarget;
  const id    = button.getAttribute('data-id');
  const tipo  = (button.getAttribute('data-tipo') || 'semcupom').toLowerCase();
  const valor = button.getAttribute('data-valor');

  const idLabel = (tipo === 'cupom' ? 'R' : '') + id;

  document.getElementById('pedidoId').textContent    = '#' + idLabel;
  document.getElementById('pedidoValor').textContent = 'R$ ' + valor;

  // link de aprovação usa o ID numérico normal
   // passe TIPO + ID numérico
  const btnAprovar = document.getElementById('btnConfirmarAprovacao');
  btnAprovar.href = 'pedido-aprovar.php?tipo=' + encodeURIComponent(tipo) + '&id=' + encodeURIComponent(id);

});

        }
        
        // Modal de rejeição
        const modalRejeitar = document.getElementById('modalRejeitar');
        if (modalRejeitar) {
           modalRejeitar.addEventListener('show.bs.modal', function(event) {
  const button = event.relatedTarget;
  const id    = button.getAttribute('data-id');
  const tipo  = (button.getAttribute('data-tipo') || 'semcupom').toLowerCase();

  const idLabel = (tipo === 'cupom' ? 'R' : '') + id;
  document.getElementById('pedidoIdRejeitar').textContent = '#' + idLabel;

  // Reset listener para evitar duplicações
  const btnRejeitar = document.getElementById('btnConfirmarRejeicao');
  const novoBtn = btnRejeitar.cloneNode(true);
  btnRejeitar.parentNode.replaceChild(novoBtn, btnRejeitar);

  novoBtn.addEventListener('click', function() {
    const motivo = document.getElementById('motivoRejeicao').value;
     const url = 'pedido-rejeitar.php?tipo=' + encodeURIComponent(tipo)
              + '&id=' + encodeURIComponent(id)
              + '&motivo=' + encodeURIComponent(motivo);
    window.location.href = url;
  });
});

        }
    });
</script>
<script>
  // Evita problemas de stacking context (ancestrais com transform/overflow)
  document.addEventListener('show.bs.modal',     e => document.body.appendChild(e.target));
  document.addEventListener('show.bs.offcanvas', e => document.body.appendChild(e.target));
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const form = document.getElementById('formFiltros');
  const btnLimpar = document.getElementById('btnLimparFiltros');

  function toYmd(d){
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
  }

  btnLimpar?.addEventListener('click', () => {
    if (!form) return;

    const selStatus  = form.querySelector('#status');
    const selPeriodo = form.querySelector('#periodo');
    const di = form.querySelector('#data_inicio');
    const df = form.querySelector('#data_fim');

    // valores padrão desta página
    if (selStatus)  selStatus.value  = 'todos';
    if (selPeriodo) selPeriodo.value = '30';

    const hoje = new Date();
    const menos30 = new Date();
    menos30.setDate(hoje.getDate() - 30);

    if (di) di.value = toYmd(menos30);
    if (df) df.value = toYmd(hoje);

    // esconde datas se não for personalizado
    if (typeof window.toggleDataPersonalizada === 'function') {
      window.toggleDataPersonalizada();
    }

    form.submit();
  });
});
</script>


<?php require_once 'includes/header.php'; 
$COMISSAO_PADRAO = 0.20;?>


<?php
// Definir filtros padrão
$periodo = isset($_GET['periodo']) ? $_GET['periodo'] : 'mensal';
$data_inicio = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : date('Y-m-d', strtotime('-30 days'));
$data_fim = isset($_GET['data_fim']) ? $_GET['data_fim'] : date('Y-m-d');
$status = isset($_GET['status']) ? $_GET['status'] : 'todos';

// Construir a consulta SQL com base nos filtros
$sql_filtro = "WHERE 1=1";

if ($status !== 'todos') {
    $sql_filtro .= " AND v.status = :status";
}

switch ($periodo) {
    case 'semanal':
        $sql_filtro .= " AND v.data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 7 DAY)";
        $data_inicio = date('Y-m-d', strtotime('-7 days'));
        $data_fim = date('Y-m-d');
        break;
    case 'mensal':
        $sql_filtro .= " AND v.data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 30 DAY)";
        $data_inicio = date('Y-m-d', strtotime('-30 days'));
        $data_fim = date('Y-m-d');
        break;
    case 'trimestral':
        $sql_filtro .= " AND v.data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 90 DAY)";
        $data_inicio = date('Y-m-d', strtotime('-90 days'));
        $data_fim = date('Y-m-d');
        break;
    case 'anual':
        $sql_filtro .= " AND v.data_venda >= DATE_SUB(CURRENT_DATE(), INTERVAL 365 DAY)";
        $data_inicio = date('Y-m-d', strtotime('-365 days'));
        $data_fim = date('Y-m-d');
        break;
    case 'personalizado':
        if ($data_inicio && $data_fim) {
            $sql_filtro .= " AND v.data_venda BETWEEN :data_inicio AND :data_fim";
        }
        break;
}

// Buscar estatísticas gerais
$sql_stats = "
    SELECT 
        COUNT(DISTINCT c.id) as total_revendedores,
        COUNT(v.id) as total_vendas,
        SUM(v.valor_venda) as valor_total_vendas,
        SUM(v.valor_venda * :pct) as valor_total_comissoes
    FROM cupons c
    LEFT JOIN vendas_cupom v ON c.id = v.cupom_id
    $sql_filtro
";
$stmt = $pdo->prepare($sql_stats);
if ($status !== 'todos') $stmt->bindParam(':status', $status, PDO::PARAM_STR);
if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
    $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
    $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}
// 👇 vincula a taxa fixa (0.20)
$stmt->bindValue(':pct', $COMISSAO_PADRAO, PDO::PARAM_STR);

$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);


// Buscar top revendedores por vendas
$sql_top_revendedores = "
    SELECT 
        c.id,
        c.nome_do_dono,
        c.codigo,
        20 AS percentual_comissao,                     -- fixa 20% para exibição
        COUNT(v.id) as total_vendas,
        SUM(v.valor_venda) as valor_total_vendas,
        SUM(v.valor_venda * :pct) as valor_total_comissoes
    FROM cupons c
    LEFT JOIN vendas_cupom v ON c.id = v.cupom_id
    $sql_filtro
    GROUP BY c.id
    ORDER BY valor_total_vendas DESC
    LIMIT 10
";
$stmt = $pdo->prepare($sql_top_revendedores);
if ($status !== 'todos') $stmt->bindParam(':status', $status, PDO::PARAM_STR);
if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
    $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
    $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}
// 👇 vincula a taxa fixa (0.20)
$stmt->bindValue(':pct', $COMISSAO_PADRAO, PDO::PARAM_STR);

$stmt->execute();
$top_revendedores = $stmt->fetchAll(PDO::FETCH_ASSOC);




// Buscar vendas por status
$sql_vendas_status = "
    SELECT 
        v.status,
        COUNT(v.id) as total_vendas,
        SUM(v.valor_venda) as valor_total
    FROM vendas_cupom v
    JOIN cupons c ON v.cupom_id = c.id
    $sql_filtro
    GROUP BY v.status
";

$stmt = $pdo->prepare($sql_vendas_status);

if ($status !== 'todos') {
    $stmt->bindParam(':status', $status, PDO::PARAM_STR);
}

if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
    $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
    $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}

$stmt->execute();
$vendas_por_status = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Buscar vendas por dia (para gráfico)
$sql_vendas_diarias = "
    SELECT 
        DATE_FORMAT(v.data_venda, '%Y-%m-%d') as data,
        COUNT(v.id) as total_vendas,
        SUM(v.valor_venda) as valor_total,
        SUM(v.valor_venda * :pct) as valor_comissoes
    FROM vendas_cupom v
    JOIN cupons c ON v.cupom_id = c.id
    $sql_filtro
    GROUP BY DATE_FORMAT(v.data_venda, '%Y-%m-%d')
    ORDER BY data ASC
";
$stmt = $pdo->prepare($sql_vendas_diarias);
if ($status !== 'todos') $stmt->bindParam(':status', $status, PDO::PARAM_STR);
if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
    $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
    $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}
// 👇 vincula a taxa fixa (0.20)
$stmt->bindValue(':pct', $COMISSAO_PADRAO, PDO::PARAM_STR);

$stmt->execute();
$vendas_diarias = $stmt->fetchAll(PDO::FETCH_ASSOC);

// === Garantir TODOS os dias no período semanal (preenche zeros) ===
// === Helpers de preenchimento e agregação ===
function preencher_diario_com_zeros(array $rows, string $data_inicio, string $data_fim): array {
    $map = [];
    foreach ($rows as $r) {
        $k = date('Y-m-d', strtotime($r['data']));
        $map[$k] = [
            'data'            => $k,
            'total_vendas'    => (int)($r['total_vendas'] ?? 0),
            'valor_total'     => (float)($r['valor_total'] ?? 0),
            'valor_comissoes' => (float)($r['valor_comissoes'] ?? 0),
        ];
    }
    $inicio = new DateTime($data_inicio);
    $fim    = new DateTime($data_fim);
    $fim->setTime(0,0,0);
    $intervalo = new DateInterval('P1D');
    $fimInclusivo = (clone $fim)->add($intervalo);

    $out = [];
    foreach (new DatePeriod($inicio, $intervalo, $fimInclusivo) as $dt) {
        $k = $dt->format('Y-m-d');
        $out[] = $map[$k] ?? [
            'data'            => $k,
            'total_vendas'    => 0,
            'valor_total'     => 0.0,
            'valor_comissoes' => 0.0,
        ];
    }
    return $out;
}

function agregar_por_span_dias(array $rows, string $data_inicio, string $data_fim, int $spanDias): array {
    $rows = preencher_diario_com_zeros($rows, $data_inicio, $data_fim);

    $inicio = new DateTime($data_inicio);
    $fim    = new DateTime($data_fim);
    $fim->setTime(0,0,0);
    $intervalo = new DateInterval('P1D');
    $fimInclusivo = (clone $fim)->add($intervalo);

    $bucketInicio = clone $inicio;
    $bucketFim    = (clone $bucketInicio)->add(new DateInterval('P'.($spanDias-1).'D'));

    $accVendas = $accValor = $accComiss = 0.0;
    $saida = [];
    foreach (new DatePeriod($inicio, $intervalo, $fimInclusivo) as $dt) {
        $k = $dt->format('Y-m-d');
        // pegar do array preenchido (como rows está na mesma ordem do período,
        // podemos usar um map auxiliar se quiser otimizar; para simplicidade, filtra):
        $linha = null;
        // busca a linha do dia atual
        foreach ($rows as $tmp) {
            if ($tmp['data'] === $k) { $linha = $tmp; break; }
        }
        if (!$linha) $linha = ['total_vendas'=>0,'valor_total'=>0,'valor_comissoes'=>0];

        $accVendas += (int)$linha['total_vendas'];
        $accValor  += (float)$linha['valor_total'];
        $accComiss += (float)$linha['valor_comissoes'];

        if ($dt >= $bucketFim || $dt == $fim) {
            $label = $bucketInicio->format('d/m') . '–' . min($dt, $fim)->format('d/m');
            $saida[] = [
                'label'           => $label,
                'data_inicio'     => $bucketInicio->format('Y-m-d'),
                'data_fim'        => min($dt, $fim)->format('Y-m-d'),
                'total_vendas'    => (int)$accVendas,
                'valor_total'     => (float)$accValor,
                'valor_comissoes' => (float)$accComiss,
            ];
            $bucketInicio = (clone $dt)->add(new DateInterval('P1D'));
            $bucketFim    = (clone $bucketInicio)->add(new DateInterval('P'.($spanDias-1).'D'));
            $accVendas = $accValor = $accComiss = 0.0;
        }
    }
    return $saida;
}

function agregar_por_mes(array $rows, string $data_inicio, string $data_fim): array {
    $rows = array_map(function($r){
        $r['ym'] = date('Y-m', strtotime($r['data']));
        return $r;
    }, $rows);

    $inicio = new DateTime(date('Y-m-01', strtotime($data_inicio)));
    $fim    = new DateTime(date('Y-m-01', strtotime($data_fim)));
    $fim->setTime(0,0,0);

    $saida = [];
    while ($inicio <= $fim) {
        $ym = $inicio->format('Y-m');
        $accVendas = $accValor = $accComiss = 0.0;
        foreach ($rows as $l) {
            if ($l['ym'] === $ym) {
                $accVendas += (int)$l['total_vendas'];
                $accValor  += (float)$l['valor_total'];
                $accComiss += (float)$l['valor_comissoes'];
            }
        }
        $label = $inicio->format('m/Y');
        $saida[] = [
            'label'           => $label,
            'data_inicio'     => $inicio->format('Y-m-01'),
            'data_fim'        => $inicio->format('Y-m-t'),
            'total_vendas'    => (int)$accVendas,
            'valor_total'     => (float)$accValor,
            'valor_comissoes' => (float)$accComiss,

        ];
        $inicio->modify('first day of next month');
    }
    return $saida;
}

// === Regras por período (define $vendas_diarias já agregado ou diário) ===
$isAggregated = false;
$diffDays = (new DateTime($data_inicio))->diff(new DateTime($data_fim))->days + 1;


if ($periodo === 'semanal') {
    $vendas_diarias = preencher_diario_com_zeros($vendas_diarias, $data_inicio, $data_fim);
    $isAggregated = false;
} elseif ($periodo === 'mensal') {
    $vendas_diarias = agregar_por_span_dias($vendas_diarias, $data_inicio, $data_fim, 4); // 4 dias
    $isAggregated = true;
} elseif ($periodo === 'trimestral') {
    $vendas_diarias = agregar_por_span_dias($vendas_diarias, $data_inicio, $data_fim, 7); // semanal
    $isAggregated = true;
} elseif ($periodo === 'anual') {
    $vendas_diarias = agregar_por_mes($vendas_diarias, $data_inicio, $data_fim); // mensal
    $isAggregated = true;
} else { // personalizado
    if ($diffDays <= 31) {
        $vendas_diarias = agregar_por_span_dias($vendas_diarias, $data_inicio, $data_fim, 4);
        $isAggregated = true;
    } elseif ($diffDays <= 120) {
        $vendas_diarias = agregar_por_span_dias($vendas_diarias, $data_inicio, $data_fim, 7);
        $isAggregated = true;
    } else {
        $vendas_diarias = agregar_por_mes($vendas_diarias, $data_inicio, $data_fim);
        $isAggregated = true;
    }
}
// === Montar payload para o JS (respeitando agregação) ===
$chart_vendas_diarias = [];
foreach ($vendas_diarias as $v) {
    $dataLabel = isset($v['label'])
        ? $v['label']                                // ex.: 01/11–04/11 ou 10/2025
        : date('d/m', strtotime($v['data']));        // diário

    $dataIso = isset($v['data_inicio'])
        ? $v['data_inicio']                          // início do bucket
        : date('Y-m-d', strtotime($v['data']));      // dia

    $chart_vendas_diarias[] = [
        'data'      => $dataLabel,                    // label quando category
        'data_iso'  => $dataIso,                      // usado quando datetime
        'vendas'    => (int)($v['total_vendas'] ?? 0),
        'valor'     => (float)($v['valor_total'] ?? 0),
        'comissoes' => (float)($v['valor_comissoes'] ?? 0),
    ];
}

// (Re)montar vendas por status (se você não montou acima)
$chart_vendas_status = [];
$status_labels = [
  'pendente' => 'Pendente',
  'aprovado' => 'Aprovado',
  'rejeitado'=> 'Rejeitado'
];
foreach ($vendas_por_status as $v) {
    $chart_vendas_status[] = [
        'status' => $status_labels[$v['status']] ?? $v['status'],
        'total'  => (int)$v['total_vendas'],
        'valor'  => (float)$v['valor_total']
    ];
}

// expor flag ao JS
$isAggregatedJs = $isAggregated;


?>

<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1>Dashboard de Revendedores</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active" aria-current="page">Revendedores</li>
            </ol>
        </nav>
    </div>
    <div>
       <a href="cupons.php" class="btn btn-outline-secondary btn-sm d-none d-md-inline-flex">
  <i class="fas fa-users me-2"></i> Gerenciar Revendedores
</a>

    </div>
</div>
<div class="d-grid d-md-none mb-2">
    <a href="cupons.php" class="btn btn-outline-secondary">
      <i class="fas fa-users me-2"></i> Gerenciar Revendedores
    </a>
  </div>
<!-- Filtros -->
<div class="card mb-4">
    <div class="card-header bg-white">
        <h5 class="mb-0">Filtros</h5>
    </div>
    <div class="card-body">
         
        <form action="" method="get" class="row g-3">
            <div class="col-md-3">
                <label for="periodo" class="form-label">Período</label>
                <select class="form-select" id="periodo" name="periodo" onchange="toggleDataPersonalizada()">
                    <option value="semanal" <?php echo $periodo === 'semanal' ? 'selected' : ''; ?>>Últimos 7 dias</option>
                    <option value="mensal" <?php echo $periodo === 'mensal' ? 'selected' : ''; ?>>Últimos 30 dias</option>
                    <option value="trimestral" <?php echo $periodo === 'trimestral' ? 'selected' : ''; ?>>Últimos 90 dias</option>
                    <option value="anual" <?php echo $periodo === 'anual' ? 'selected' : ''; ?>>Último ano</option>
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
            
            <div class="col-md-3">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="todos" <?php echo $status === 'todos' ? 'selected' : ''; ?>>Todos</option>
                    <option value="pendente" <?php echo $status === 'pendente' ? 'selected' : ''; ?>>Pendente</option>
                    <option value="aprovado" <?php echo $status === 'aprovado' ? 'selected' : ''; ?>>Aprovado</option>
                    <option value="rejeitado" <?php echo $status === 'rejeitado' ? 'selected' : ''; ?>>Rejeitado</option>
                </select>
            </div>
            
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-purple">
                    <i class="fas fa-filter me-2"></i> Filtrar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Cards de Resumo -->
<div class="row mb-4">
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="rounded-circle bg-light-purple p-3">
                        <i class="fas fa-users fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Total de Revendedores</h6>
                <h3 class="mb-0 fw-bold"><?php echo number_format($stats['total_revendedores'], 0, ',', '.'); ?></h3>
                <p class="text-muted small mb-0">Revendedores ativos</p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="rounded-circle bg-light-purple p-3">
                        <i class="fas fa-shopping-cart fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Total de Vendas</h6>
                <h3 class="mb-0 fw-bold"><?php echo number_format($stats['total_vendas'], 0, ',', '.'); ?></h3>
                <p class="text-muted small mb-0">No período selecionado</p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="rounded-circle bg-light-purple p-3">
                        <i class="fas fa-dollar-sign fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Valor Total</h6>
                <h3 class="mb-0 fw-bold">R$ <?php echo number_format($stats['valor_total_vendas'], 2, ',', '.'); ?></h3>
                <p class="text-muted small mb-0">Vendas no período</p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="rounded-circle bg-light-purple p-3">
                        <i class="fas fa-percentage fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Total de Comissões</h6>
                <h3 class="mb-0 fw-bold">R$ <?php echo number_format($stats['valor_total_comissoes'], 2, ',', '.'); ?></h3>
                <p class="text-muted small mb-0">Comissões geradas</p>
            </div>
        </div>
    </div>
</div>

<!-- Gráficos -->
<div class="row mb-4">
    <div class="col-md-8">
        <div class="card h-100">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Vendas por Período</h5>
                <div class="btn-group btn-group-sm" role="group">
                    <button type="button" class="btn btn-outline-secondary active" id="btnVendas">Vendas</button>
                    <button type="button" class="btn btn-outline-secondary" id="btnComissoes">Comissões</button>
                </div>
            </div>
            <div class="card-body">
                <div class="chart-scroll-x">
  <div id="chartVendasDiarias" style="height: 320px;"></div>
</div>

            </div>
        </div>
    </div>
    
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header bg-white">
                <h5 class="mb-0">Vendas por Status</h5>
            </div>
            <div class="card-body">
                <div id="chartVendasStatus" style="height: 300px;"></div>
            </div>
        </div>
    </div>
</div>
<!-- Top Revendedores -->
<div class="card mb-4">
    <div class="card-header bg-white">
        <h5 class="mb-0">Top Revendedores</h5>
    </div>
    <div class="card-body">

        <!-- MOBILE: cards -->
      <!-- MOBILE: cards bonitões -->
<div class="row g-3 d-md-none">
    <?php if (empty($top_revendedores)): ?>
        <div class="col-12">
            <div class="text-center py-4">
                <i class="fas fa-info-circle text-muted mb-2" style="font-size: 2rem;"></i>
                <p class="mb-0">Nenhum revendedor encontrado no período selecionado.</p>
            </div>
        </div>
    <?php else: ?>
        <?php
            // Maior valor para normalizar a barra de progresso
            $max_valor_total = 0.01; // evita divisão por zero
            foreach ($top_revendedores as $_r) {
                $v = (float)($_r['valor_total_vendas'] ?? 0);
                if ($v > $max_valor_total) $max_valor_total = $v;
            }

            // helpers
            function iniciais_nome($nome) {
                $nome = trim((string)$nome);
                if ($nome === '') return '—';
                $partes = preg_split('/\s+/', $nome);
                $i1 = mb_substr($partes[0] ?? '', 0, 1);
                $i2 = mb_substr($partes[count($partes)-1] ?? '', 0, 1);
                return mb_strtoupper($i1 . $i2);
            }
            function medalha_classe($pos) {
                return $pos === 1 ? 'medal-gold' : ($pos === 2 ? 'medal-silver' : ($pos === 3 ? 'medal-bronze' : ''));
            }
        ?>

        <?php foreach ($top_revendedores as $index => $revendedor): ?>
            <?php
                $pos = $index + 1;
                $nome = $revendedor['nome_do_dono'] ?? '—';
                $codigo = $revendedor['codigo'] ?? '';
                $pct = (float)($revendedor['percentual_comissao'] ?? 0);
                $qtde = (int)($revendedor['total_vendas'] ?? 0);
                $valor = (float)($revendedor['valor_total_vendas'] ?? 0);
                $comiss = (float)($revendedor['valor_total_comissoes'] ?? 0);
                $pct_bar = min(100, (int)round(($valor / $max_valor_total) * 100));
                $iniciais = iniciais_nome($nome);

                // cor de avatar previsível (6 tons) baseada no código
                $pal = ['avatar-1','avatar-2','avatar-3','avatar-4','avatar-5','avatar-6'];
                $idxPal = 0;
                if (is_string($codigo) && $codigo !== '') {
                    $sum = 0;
                    for ($i=0; $i<strlen($codigo); $i++) $sum += ord($codigo[$i]);
                    $idxPal = $sum % count($pal);
                } else {
                    $idxPal = $index % count($pal);
                }
                $avatarClass = $pal[$idxPal];
            ?>

            <div class="col-12">
                <div class="tr-card card h-100 border-0 shadow-sm">
                    <!-- topo com gradiente e medalha -->
                    <div class="tr-card-top d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center">
                            <div class="tr-avatar <?php echo $avatarClass; ?>">
                                <?php echo htmlspecialchars($iniciais); ?>
                            </div>
                            <div class="ms-2">
                                <div class="small text-white-50 mb-1">#<?php echo $pos; ?> no ranking</div>
                                <h6 class="mb-0 text-white fw-semibold tr-name"><?php echo htmlspecialchars($nome); ?></h6>
                            </div>
                        </div>
                        <?php if ($pos <= 3): ?>
                            <span class="tr-medal <?php echo medalha_classe($pos); ?>">
                                <i class="fas fa-trophy"></i>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="card-body">
                        <!-- chips -->
                        <div class="mb-2 d-flex flex-wrap gap-2">
                            <span class="badge bg-light text-dark">
                                <i class="fas fa-hashtag me-1"></i><?php echo htmlspecialchars($codigo); ?>
                            </span>
                            <span class="badge bg-purple-soft">
                                <i class="fas fa-percentage me-1"></i><?php echo number_format($pct, 0, ',', '.'); ?>% comissão
                            </span>
                        </div>

                        <!-- métrica principal -->
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <div class="small text-muted">Faturamento</div>
                            <div class="fw-bold">R$ <?php echo number_format($valor, 2, ',', '.'); ?></div>
                        </div>
                        <div class="progress tr-progress mb-3" role="progressbar" aria-label="Progresso no ranking" aria-valuenow="<?php echo $pct_bar; ?>" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar" style="width: <?php echo $pct_bar; ?>%"></div>
                        </div>

                        <!-- grid de stats -->
                        <div class="row text-center g-0 tr-stats">
                            <div class="col-4">
                                <div class="text-muted small">Vendas</div>
                                <div class="fw-bold"><?php echo number_format($qtde, 0, ',', '.'); ?></div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted small">Comissões</div>
                                <div class="fw-bold">R$ <?php echo number_format($comiss, 2, ',', '.'); ?></div>
                            </div>
                            <div class="col-4">
                                <div class="text-muted small">Ticket</div>
                                <div class="fw-bold">
                                    <?php
                                        $ticket = $qtde > 0 ? ($valor / $qtde) : 0;
                                        echo 'R$ ' . number_format($ticket, 2, ',', '.');
                                    ?>
                                </div>
                            </div>
                        </div>

                        <!-- ação -->
                        <div class="d-grid mt-3">
                            <a href="revendedor-detalhes.php?id=<?php echo (int)$revendedor['id']; ?>" class="btn btn-outline-primary btn-sm">
                                <i class="fas fa-chart-line me-1"></i> Ver detalhes
                            </a>
                        </div>
                    </div>
                </div>
            </div>

        <?php endforeach; ?>
    <?php endif; ?>
</div>


        <!-- DESKTOP: tabela (como já estava) -->
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Revendedor</th>
                        <th>Código</th>
                        <th>Comissão</th>
                        <th>Vendas</th>
                        <th>Valor Total</th>
                        <th>Comissões</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($top_revendedores)): ?>
                        <tr>
                            <td colspan="8" class="text-center">Nenhum revendedor encontrado no período selecionado.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($top_revendedores as $index => $revendedor): ?>
                            <tr>
                                <td><?php echo $index + 1; ?></td>
                                <td><?php echo htmlspecialchars($revendedor['nome_do_dono'] ?? '—'); ?></td>
                                <td><span class="badge bg-light text-dark"><?php echo htmlspecialchars($revendedor['codigo']); ?></span></td>
                                <td><?php echo (float)$revendedor['percentual_comissao']; ?>%</td>
                                <td><?php echo number_format((int)$revendedor['total_vendas'], 0, ',', '.'); ?></td>
                                <td>R$ <?php echo number_format((float)$revendedor['valor_total_vendas'], 2, ',', '.'); ?></td>
                                <td>R$ <?php echo number_format((float)$revendedor['valor_total_comissoes'], 2, ',', '.'); ?></td>
                                <td>
                                    <a href="revendedor-detalhes.php?id=<?php echo (int)$revendedor['id']; ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-chart-line"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    /* tons roxos do seu tema */
    .bg-purple-soft { background-color: rgba(121, 82, 179, 0.12); color: #7952b3; }
    @media (max-width: 767.98px) {
        .card .border-start { border-left: 1px solid rgba(0,0,0,.075) !important; }
    }
    /* Largura extra + rolagem horizontal SÓ no mobile */
@media (max-width: 767.98px) {
  .chart-scroll-x {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }
  /* opcional: deixar a barra de rolagem mais discreta */
  .chart-scroll-x::-webkit-scrollbar { height: 6px; }
  .chart-scroll-x::-webkit-scrollbar-thumb {
    background: rgba(0,0,0,.15);
    border-radius: 4px;
  }
}

</style>
<?php

// ==== FILTROS DE SAQUES (GET) ====
$saque_status       = $_GET['saque_status']      ?? 'pendente'; // pendente|aprovado|rejeitado|todos
$saque_periodo      = $_GET['saque_periodo']     ?? 'mensal';   // semanal|mensal|trimestral|anual|personalizado
$saque_q            = trim($_GET['saque_q']      ?? '');
$saque_data_inicio  = $_GET['saque_data_inicio'] ?? date('Y-m-d', strtotime('-30 days'));
$saque_data_fim     = $_GET['saque_data_fim']    ?? date('Y-m-d');

// ==== WHERE dinâmico para saques ====
$sql_saques_where = "WHERE 1=1";
if ($saque_status !== 'todos') {
  $sql_saques_where .= " AND s.status = :sstatus";
}

switch ($saque_periodo) {
  case 'semanal':
    $sql_saques_where .= " AND s.data_solicitacao >= DATE_SUB(CURRENT_DATE(), INTERVAL 7 DAY)";
    break;
  case 'mensal':
    $sql_saques_where .= " AND s.data_solicitacao >= DATE_SUB(CURRENT_DATE(), INTERVAL 30 DAY)";
    break;
  case 'trimestral':
    $sql_saques_where .= " AND s.data_solicitacao >= DATE_SUB(CURRENT_DATE(), INTERVAL 90 DAY)";
    break;
  case 'anual':
    $sql_saques_where .= " AND s.data_solicitacao >= DATE_SUB(CURRENT_DATE(), INTERVAL 365 DAY)";
    break;
  case 'personalizado':
    $sql_saques_where .= " AND DATE(s.data_solicitacao) BETWEEN :sdi AND :sdf";
    break;
}

if ($saque_q !== '') {
  $sql_saques_where .= " AND (c.nome_do_dono LIKE :q OR c.codigo LIKE :q)";
}

$sql_saques = "
  SELECT
    s.id,
    s.status,
    s.valor,
    s.data_solicitacao,
    c.nome_do_dono,
    c.codigo
  FROM saques s
  JOIN cupons c ON c.id = s.cupom_id
  $sql_saques_where
  ORDER BY s.data_solicitacao DESC
  LIMIT 50
";

$stmt = $pdo->prepare($sql_saques);
if ($saque_status !== 'todos') $stmt->bindParam(':sstatus', $saque_status, PDO::PARAM_STR);
if ($saque_periodo === 'personalizado') {
  $stmt->bindParam(':sdi', $saque_data_inicio, PDO::PARAM_STR);
  $stmt->bindParam(':sdf', $saque_data_fim,    PDO::PARAM_STR);
}
if ($saque_q !== '') {
  $like = '%'.$saque_q.'%';
  $stmt->bindParam(':q', $like, PDO::PARAM_STR);
}
$stmt->execute();
$saques = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==== Sugestões p/ datalist (exibe enquanto digita)
$opcoes_busca = $pdo->query("
  SELECT DISTINCT c.nome_do_dono, c.codigo
  FROM cupons c
  INNER JOIN saques s ON s.cupom_id = c.id
  ORDER BY c.nome_do_dono ASC
  LIMIT 300
")->fetchAll(PDO::FETCH_ASSOC);
?>



<!-- Saques Pendentes -->
<!-- Saques (com filtros) -->
<div class="card mb-4">
  <div class="card-header bg-white">
    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between">
      <h5 class="mb-0">Saques</h5>

<form method="get" class="d-none d-md-flex flex-wrap gap-2 align-items-center" id="filtroSaquesDesktop">
  <!-- preserva filtros do topo (vendas) -->
  <input type="hidden" name="periodo"     value="<?php echo htmlspecialchars($periodo); ?>">
  <input type="hidden" name="status"      value="<?php echo htmlspecialchars($status); ?>">
  <input type="hidden" name="data_inicio" value="<?php echo htmlspecialchars($data_inicio); ?>">
  <input type="hidden" name="data_fim"    value="<?php echo htmlspecialchars($data_fim); ?>">

  <!-- 1) Status -->
  <select class="form-select form-select-sm" name="saque_status" id="saque_status" style="min-width:150px">
    <option value="todos"    <?php echo $saque_status==='todos'?'selected':''; ?>>Todos</option>
    <option value="pendente" <?php echo $saque_status==='pendente'?'selected':''; ?>>Pendentes</option>
    <option value="aprovado" <?php echo $saque_status==='aprovado'?'selected':''; ?>>Aprovados</option>
    <option value="rejeitado"<?php echo $saque_status==='rejeitado'?'selected':''; ?>>Rejeitados</option>
  </select>

  <!-- 2) Período -->
  <select class="form-select form-select-sm" name="saque_periodo" id="saque_periodo" style="min-width:170px">
    <option value="semanal"      <?php echo $saque_periodo==='semanal'?'selected':''; ?>>Últimos 7 dias</option>
    <option value="mensal"       <?php echo $saque_periodo==='mensal'?'selected':''; ?>>Últimos 30 dias</option>
    <option value="trimestral"   <?php echo $saque_periodo==='trimestral'?'selected':''; ?>>Últimos 90 dias</option>
    <option value="anual"        <?php echo $saque_periodo==='anual'?'selected':''; ?>>Último ano</option>
    <option value="personalizado"<?php echo $saque_periodo==='personalizado'?'selected':''; ?>>Personalizado</option>
  </select>

  <!-- 2.1) Datas (visuais idênticos; invisíveis até escolher "personalizado") -->
<div class="d-flex gap-2 align-items-center <?php echo $saque_periodo==='personalizado'?'':'is-hidden'; ?>" data-role="wrapDatasSaques">
    <input type="date" class="form-control form-control-sm" name="saque_data_inicio" value="<?php echo htmlspecialchars($saque_data_inicio); ?>">
    <span class="small text-muted">–</span>
    <input type="date" class="form-control form-control-sm" name="saque_data_fim" value="<?php echo htmlspecialchars($saque_data_fim); ?>">
  </div>

  <!-- 3) Busca -->
  <div class="input-group input-group-sm" style="min-width:260px; max-width:320px;">
    <span class="input-group-text"><i class="fas fa-search"></i></span>
    <input
      type="search"
      class="form-control"
      placeholder="Nome do dono ou código"
      name="saque_q"
      id="saque_q"
      list="lista-cupons"
      autocomplete="off"
      value="<?php echo htmlspecialchars($saque_q); ?>"
    >
    <datalist id="lista-cupons">
      <?php foreach ($opcoes_busca as $op): ?>
        <option value="<?php echo htmlspecialchars($op['codigo']); ?>" label="<?php echo htmlspecialchars($op['nome_do_dono'].' ('.$op['codigo'].')'); ?>"></option>
        <option value="<?php echo htmlspecialchars($op['nome_do_dono']); ?>" label="<?php echo htmlspecialchars($op['nome_do_dono'].' ('.$op['codigo'].')'); ?>"></option>
      <?php endforeach; ?>
    </datalist>
  </div>

  <!-- Ações -->
  <button class="btn btn-purple btn-sm" id="btnAplicarSaques" type="submit">
    <i class="fas fa-filter me-1"></i> Aplicar
  </button>
  <button class="btn btn-outline-secondary btn-sm" id="btnLimparSaques" type="button">
    Limpar
  </button>
</form>

    </div>
  </div>

  <div class="card-body">
      <!-- Filtros (mobile, dentro do card-body) -->
<form method="get" class="d-md-none mb-3" id="filtroSaques">
  <!-- preserva filtros do topo (vendas) -->
  <input type="hidden" name="periodo"     value="<?php echo htmlspecialchars($periodo); ?>">
  <input type="hidden" name="status"      value="<?php echo htmlspecialchars($status); ?>">
  <input type="hidden" name="data_inicio" value="<?php echo htmlspecialchars($data_inicio); ?>">
  <input type="hidden" name="data_fim"    value="<?php echo htmlspecialchars($data_fim); ?>">

  <div class="row g-2">
    <div class="col-6">
      <label class="form-label small mb-1">Status</label>
      <select class="form-select form-select-sm" name="saque_status">
        <option value="todos"    <?php echo $saque_status==='todos'?'selected':''; ?>>Todos</option>
        <option value="pendente" <?php echo $saque_status==='pendente'?'selected':''; ?>>Pendentes</option>
        <option value="aprovado" <?php echo $saque_status==='aprovado'?'selected':''; ?>>Aprovados</option>
        <option value="rejeitado"<?php echo $saque_status==='rejeitado'?'selected':''; ?>>Rejeitados</option>
      </select>
    </div>

    <div class="col-6">
      <label class="form-label small mb-1">Período</label>
      <select class="form-select form-select-sm" name="saque_periodo">
        <option value="semanal"      <?php echo $saque_periodo==='semanal'?'selected':''; ?>>Últimos 7 dias</option>
        <option value="mensal"       <?php echo $saque_periodo==='mensal'?'selected':''; ?>>Últimos 30 dias</option>
        <option value="trimestral"   <?php echo $saque_periodo==='trimestral'?'selected':''; ?>>Últimos 90 dias</option>
        <option value="anual"        <?php echo $saque_periodo==='anual'?'selected':''; ?>>Último ano</option>
        <option value="personalizado"<?php echo $saque_periodo==='personalizado'?'selected':''; ?>>Personalizado</option>
      </select>
    </div>

    <div class="col-12 d-flex gap-2 align-items-center <?php echo $saque_periodo==='personalizado'?'':'is-hidden'; ?>" data-role="wrapDatasSaques">
      <input type="date" class="form-control form-control-sm" name="saque_data_inicio" value="<?php echo htmlspecialchars($saque_data_inicio); ?>">
      <span class="small text-muted">–</span>
      <input type="date" class="form-control form-control-sm" name="saque_data_fim" value="<?php echo htmlspecialchars($saque_data_fim); ?>">
    </div>

    <div class="col-12">
      <div class="input-group input-group-sm">
        <span class="input-group-text"><i class="fas fa-search"></i></span>
        <input
          type="search"
          class="form-control"
          placeholder="Nome do dono ou código"
          name="saque_q"
          list="lista-cupons"
          autocomplete="off"
          value="<?php echo htmlspecialchars($saque_q); ?>"
        >
      </div>
    </div>

    <div class="col-12 d-grid gap-2">
      <button class="btn btn-purple btn-sm" data-action="aplicarSaques" type="submit">
        <i class="fas fa-filter me-1"></i> Aplicar
      </button>
      <button class="btn btn-outline-secondary btn-sm" data-action="limparSaques" type="button">
        Limpar
      </button>
    </div>
  </div>
</form>

    <?php if (empty($saques)): ?>
      <div class="text-center py-4">
        <i class="fas fa-info-circle text-muted mb-2" style="font-size: 2rem;"></i>
        <p class="mb-0">Nenhum saque encontrado com os filtros atuais.</p>
      </div>
    <?php else: ?>

  <!-- MOBILE: Cards (até md) -->
  <div class="d-md-none">
    <?php foreach ($saques as $saque): ?>
      <?php
        $st  = $saque['status'];
        $map = ['pendente'=>'warning','aprovado'=>'success','rejeitado'=>'danger'];
        $lbl = ['pendente'=>'Pendente','aprovado'=>'Aprovado','rejeitado'=>'Rejeitado'];
      ?>
      <div class="card saque-card mb-3 shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center bg-light">
          <strong>#<?php echo (int)$saque['id']; ?></strong>
          <span class="badge bg-<?php echo $map[$st] ?? 'secondary'; ?>">
            <?php echo $lbl[$st] ?? ucfirst($st); ?>
          </span>
        </div>

        <div class="card-body">
          <div class="d-flex justify-content-between mb-2">
            <span class="small text-muted">Revendedor</span>
            <span class="fw-semibold text-end"><?php echo htmlspecialchars($saque['nome_do_dono']); ?></span>
          </div>

          <div class="d-flex justify-content-between mb-2">
            <span class="small text-muted">Código</span>
            <span><span class="badge bg-light text-dark"><?php echo htmlspecialchars($saque['codigo']); ?></span></span>
          </div>

          <div class="d-flex justify-content-between mb-2">
            <span class="small text-muted">Valor</span>
            <span class="fw-bold">R$ <?php echo number_format((float)$saque['valor'], 2, ',', '.'); ?></span>
          </div>

          <div class="d-flex justify-content-between">
            <span class="small text-muted">Data</span>
            <span><?php echo date('d/m/Y H:i', strtotime($saque['data_solicitacao'])); ?></span>
          </div>

          <?php if ($saque['status'] === 'pendente'): ?>
            <div class="d-grid gap-2 mt-3">
              <button
                class="btn btn-success btn-sm"
                title="Aprovar Saque"
                data-bs-toggle="modal" data-bs-target="#modalAprovarSaque"
                data-id="<?php echo (int)$saque['id']; ?>"
                data-nome="<?php echo htmlspecialchars($saque['nome_do_dono']); ?>"
                data-valor="<?php echo number_format((float)$saque['valor'], 2, ',', '.'); ?>">
                <i class="fas fa-check me-1"></i> Aprovar
              </button>

              <button
                class="btn btn-outline-danger btn-sm"
                title="Rejeitar Saque"
                data-bs-toggle="modal" data-bs-target="#modalRejeitarSaque"
                data-id="<?php echo (int)$saque['id']; ?>"
                data-nome="<?php echo htmlspecialchars($saque['nome_do_dono']); ?>">
                <i class="fas fa-times me-1"></i> Rejeitar
              </button>
            </div>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- DESKTOP: Tabela (a mesma de antes), apenas escondida no mobile -->
  <div class="table-responsive d-none d-md-block">
    <table class="table table-hover align-middle">
      <thead>
        <tr>
          <th>ID</th>
          <th>Revendedor</th>
          <th>Código</th>
          <th>Valor</th>
          <th>Data</th>
          <th>Status</th>
          <th style="width:140px;">Ações</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($saques as $saque): ?>
          <tr>
            <td>#<?php echo (int)$saque['id']; ?></td>
            <td><?php echo htmlspecialchars($saque['nome_do_dono']); ?></td>
            <td><span class="badge bg-light text-dark"><?php echo htmlspecialchars($saque['codigo']); ?></span></td>
            <td>R$ <?php echo number_format((float)$saque['valor'], 2, ',', '.'); ?></td>
            <td><?php echo date('d/m/Y H:i', strtotime($saque['data_solicitacao'])); ?></td>
            <td>
              <?php
                $st  = $saque['status'];
                $map = ['pendente'=>'warning','aprovado'=>'success','rejeitado'=>'danger'];
                $lbl = ['pendente'=>'Pendente','aprovado'=>'Aprovado','rejeitado'=>'Rejeitado'];
              ?>
              <span class="badge bg-<?php echo $map[$st] ?? 'secondary'; ?>">
                <?php echo $lbl[$st] ?? ucfirst($st); ?>
              </span>
            </td>
            <td>
              <?php if ($saque['status'] === 'pendente'): ?>
                <div class="btn-group btn-group-sm">
                  <button class="btn btn-success" title="Aprovar Saque"
                    data-bs-toggle="modal" data-bs-target="#modalAprovarSaque"
                    data-id="<?php echo (int)$saque['id']; ?>"
                    data-nome="<?php echo htmlspecialchars($saque['nome_do_dono']); ?>"
                    data-valor="<?php echo number_format((float)$saque['valor'], 2, ',', '.'); ?>">
                    <i class="fas fa-check"></i>
                  </button>
                  <button class="btn btn-danger" title="Rejeitar Saque"
                    data-bs-toggle="modal" data-bs-target="#modalRejeitarSaque"
                    data-id="<?php echo (int)$saque['id']; ?>"
                    data-nome="<?php echo htmlspecialchars($saque['nome_do_dono']); ?>">
                    <i class="fas fa-times"></i>
                  </button>
                </div>
              <?php else: ?>
                <span class="text-muted small">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

<?php endif; ?>

  </div>
</div>

<!-- Modal para Aprovar Saque -->
<div class="modal fade" id="modalAprovarSaque" tabindex="-1" aria-labelledby="modalAprovarSaqueLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalAprovarSaqueLabel">Confirmar Aprovação</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p>Tem certeza que deseja aprovar o saque <strong id="saqueId"></strong> para o revendedor <strong id="saqueNome"></strong>?</p>
                <p>Valor: <strong id="saqueValor"></strong></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <a href="#" id="btnConfirmarAprovacaoSaque" class="btn btn-success">Confirmar Aprovação</a>
            </div>
        </div>
    </div>
</div>

<!-- Modal para Rejeitar Saque -->
<div class="modal fade" id="modalRejeitarSaque" tabindex="-1" aria-labelledby="modalRejeitarSaqueLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalRejeitarSaqueLabel">Confirmar Rejeição</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p>Tem certeza que deseja rejeitar o saque <strong id="saqueIdRejeitar"></strong> para o revendedor <strong id="saqueNomeRejeitar"></strong>?</p>
                <div class="mb-3">
                    <label for="motivoRejeicaoSaque" class="form-label">Motivo da Rejeição (opcional)</label>
                    <textarea class="form-control" id="motivoRejeicaoSaque" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <a href="#" id="btnConfirmarRejeicaoSaque" class="btn btn-danger">Confirmar Rejeição</a>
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
    /* Tema */
.bg-purple-soft { background-color: rgba(121, 82, 179, 0.12); color: #7952b3; }

/* Card */
.tr-card { border-radius: 1rem; overflow: hidden; transition: transform .12s ease, box-shadow .12s ease; }
.tr-card:active { transform: translateY(1px) scale(.998); }
.tr-card:hover { box-shadow: 0 0.5rem 1.25rem rgba(0,0,0,.08); }

/* Topo com gradiente */
.tr-card-top {
  padding: .85rem 1rem;
  background: linear-gradient(135deg, #7952b3 0%, #9b7bdb 100%);
}

/* Avatar com iniciais */
.tr-avatar {
  width: 42px; height: 42px; border-radius: 50%;
  display: grid; place-items: center;
  font-weight: 700; color: #fff; letter-spacing: .5px;
  box-shadow: inset 0 0 0 2px rgba(255,255,255,.25);
}
.tr-name { line-height: 1.1; }

/* Paleta de avatares (pastéis) */
.tr-avatar.avatar-1 { background: #6f9cff; }
.tr-avatar.avatar-2 { background: #ff8ba7; }
.tr-avatar.avatar-3 { background: #6bd3a8; }
.tr-avatar.avatar-4 { background: #f6c343; }
.tr-avatar.avatar-5 { background: #a88bff; }
.tr-avatar.avatar-6 { background: #5dc0ff; }

/* Medalhas */
.tr-medal { display: inline-flex; align-items: center; justify-content: center;
  width: 34px; height: 34px; border-radius: 50%; background: rgba(255,255,255,.2); color: #fff; }
.tr-medal.medal-gold  { background: linear-gradient(135deg,#f6d365,#fda085); }
.tr-medal.medal-silver{ background: linear-gradient(135deg,#cfd9df,#e2ebf0); color:#5a5a5a; }
.tr-medal.medal-bronze{ background: linear-gradient(135deg,#d1913c,#ffd194); }

/* Progress */
.tr-progress { height: .6rem; background: rgba(121,82,179,.12); border-radius: .6rem; overflow: hidden; }
.tr-progress .progress-bar { background: linear-gradient(90deg,#7952b3,#9b7bdb); }

/* Stats grid separadores sutis no mobile */
@media (max-width: 767.98px) {
  .tr-stats .col-4:not(:first-child) { border-left: 1px solid rgba(0,0,0,.06); }
}
/* Saques: reservar espaço das datas para não "pular" o layout */
/* Saques - wrapper das datas do "Personalizado" */
[data-role="wrapDatasSaques"] { width: 100%; }
[data-role="wrapDatasSaques"].is-hidden { display: none !important; }

/* Saques - Cards (mobile) */
.saque-card { border-radius: 0.9rem; }
.saque-card .card-header { border-bottom: 1px solid rgba(0,0,0,.06); }
.saque-card .card-body .d-flex > span:first-child { color: #6c757d; }



</style>
<script>
  const filtroPeriodo   = <?php echo json_encode($periodo); ?>;
  const filtroDataInicio= <?php echo json_encode($data_inicio); ?>; // 'YYYY-MM-DD'
  const filtroDataFim   = <?php echo json_encode($data_fim); ?>;    // 'YYYY-MM-DD'
  const isAggregated     = <?php echo json_encode($isAggregatedJs); ?>;
</script>


<!-- Adicionar ApexCharts para os gráficos -->
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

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
        
        // Dados para os gráficos
        const vendasDiarias = <?php echo json_encode($chart_vendas_diarias); ?>;
        const vendasStatus = <?php echo json_encode($chart_vendas_status); ?>;
        // Ajuste dinâmico de largura no MOBILE (mais px por barra)
// === Cálculos prévios ===
const isMobile = window.matchMedia('(max-width: 767.98px)').matches;
const diffMs   = new Date(filtroDataFim) - new Date(filtroDataInicio);
const diffDays = Math.ceil(diffMs / (1000 * 60 * 60 * 24));
const usarLinha = diffDays > 7;                // >7 dias = linhas no desktop
let   modoAtual = isMobile ? 'coluna' : (usarLinha ? 'linha' : 'coluna');
let   abaAtual  = 'vendas';
const chartBaseType = isMobile ? 'bar' : (usarLinha ? 'line' : 'bar');
// altura dinâmica pro mobile
const baseHeightMobile = 420;         // pode ajustar pra 480 se quiser maior
const extraPerChunk    = 6;           // px extras por barra/bucket
const barrasCount      = vendasDiarias.length;
const mobileHeight     = Math.min(560, baseHeightMobile + barrasCount * extraPerChunk);

// largura dinâmica pro mobile (mantém rolagem horizontal suave)
const pxPorBarra = 52; // 48~56 costuma ficar bom
const chartDiv = document.getElementById('chartVendasDiarias');
if (isMobile && chartDiv) {
  const larguraAlvo = Math.max(window.innerWidth, barrasCount * pxPorBarra);
  chartDiv.style.width  = larguraAlvo + 'px';
}


// labels (declare ANTES de usar nas options)
const labelsDM = (usarLinha && !isAggregated)
  ? vendasDiarias.map(i => i.data_iso) // eixo datetime
  : vendasDiarias.map(i => i.data);    // eixo category

// Compactador
function compactBR(value, { currency = false, decimals = 1 } = {}) {
  const n = Number(value) || 0;
  const sign = n < 0 ? '-' : '';
  const abs = Math.abs(n);
  let suffix = '', scaled = abs;
  if (abs >= 1e12) { scaled = abs / 1e12; suffix = ' T'; }
  else if (abs >= 1e9) { scaled = abs / 1e9; suffix = ' B'; }
  else if (abs >= 1e6) { scaled = abs / 1e6; suffix = ' M'; }
  else if (abs >= 1e3) { scaled = abs / 1e3; suffix = ' K'; }
  const dec = (suffix === '' || scaled >= 100) ? 0 : decimals;
  const str = scaled.toFixed(dec).replace('.', ',');
  const base = sign + str + suffix;
  return currency ? ('R$ ' + base) : base;
}

// Séries (apenas UMA função, sem duplicatas)
function buildSeries() {
  if (abaAtual === 'vendas') {
    if (modoAtual === 'coluna') {
      // barras para vendas + linha para comissões
      return [
        { name: 'Vendas (R$)',    type: 'column', data: vendasDiarias.map(i => i.valor) },
        { name: 'Comissões (R$)', type: 'line',   data: vendasDiarias.map(i => i.comissoes) }
      ];
    }
    // ambos linha
    return [
      { name: 'Vendas (R$)',    type: 'line', data: vendasDiarias.map(i => i.valor) },
      { name: 'Comissões (R$)', type: 'line', data: vendasDiarias.map(i => i.comissoes) }
    ];
  }
  // aba "comissões" = só comissões
  return (modoAtual === 'coluna')
    ? [{ name: 'Comissões (R$)', type: 'column', data: vendasDiarias.map(i => i.comissoes) }]
    : [{ name: 'Comissões (R$)', type: 'line',   data: vendasDiarias.map(i => i.comissoes) }];
}

// Stroke/markers dinâmicos de acordo com as séries
function strokeWidthsFor(series) { return series.map(s => s.type === 'column' ? 0 : 3); }
function markerSizesFor(series)  { return series.map(s => s.type === 'column' ? 0 : 3); }

let seriesAtual = buildSeries();

// === ÚNICA definição de options + ÚNICA instância do gráfico ===
const optionsVendasDiarias = {
  series: seriesAtual,
  chart: { height: 300, width: '100%', type: chartBaseType, toolbar: { show: false } },
  stroke: { width: strokeWidthsFor(seriesAtual), curve: 'smooth' },
  markers:{ size:  markerSizesFor(seriesAtual) },
  plotOptions: { bar: { borderRadius: 5, columnWidth: '50%' } },
  colors: ['#7952b3', '#6c757d'],
  dataLabels: { enabled: false },
  labels: labelsDM,
  xaxis: { type: (usarLinha && !isAggregated) ? 'datetime' : 'category', title: { text: 'Data' } },
  yaxis: [{
    title: { text: 'Valor (R$)' },
    tickAmount: 5,
    decimalsInFloat: 0,
    labels: { formatter: v => compactBR(v, { currency: true }) }
  },{
    opposite: true,
    title: { text: 'Comissões (R$)' },
    tickAmount: 5,
    decimalsInFloat: 0,
    labels: { formatter: v => compactBR(v, { currency: true }) }
  }],
  tooltip: {
    shared: !isMobile,
    intersect: false,
    y: { formatter: y => compactBR(y ?? 0, { currency: true }) }
  }
};

const chartVendasDiarias = new ApexCharts(document.querySelector("#chartVendasDiarias"), optionsVendasDiarias);
chartVendasDiarias.render();

// Alternar abas (NÃO recriar chart; só atualizar séries e stroke/markers)
const btnV = document.getElementById('btnVendas');
const btnC = document.getElementById('btnComissoes');

btnV.addEventListener('click', function() {
  if (abaAtual === 'vendas') return;
  btnV.classList.add('active'); btnC.classList.remove('active');
  abaAtual = 'vendas';
  seriesAtual = buildSeries();
  chartVendasDiarias.updateOptions({
    series: seriesAtual,
    stroke: { width: strokeWidthsFor(seriesAtual), curve: 'smooth' },
    markers:{ size:  markerSizesFor(seriesAtual) }
  }, false, true);
});

btnC.addEventListener('click', function() {
  if (abaAtual === 'comissoes') return;
  btnV.classList.remove('active'); btnC.classList.add('active');
  abaAtual = 'comissoes';
  seriesAtual = buildSeries();
  chartVendasDiarias.updateOptions({
    series: seriesAtual,
    stroke: { width: strokeWidthsFor(seriesAtual), curve: 'smooth' },
    markers:{ size:  markerSizesFor(seriesAtual) }
  }, false, true);
});




        
        // Gráfico de Vendas por Status
        const optionsVendasStatus = {
            series: vendasStatus.map(item => item.total),
            chart: {
                type: 'donut',
                height: 300,
                toolbar: {
                    show: false
                }
            },
            labels: vendasStatus.map(item => item.status),
            colors: ['#ffc107', '#28a745', '#dc3545'],
            legend: {
                position: 'bottom'
            },
           plotOptions: {
  pie: {
    donut: {
      size: '50%',
      labels: {
        show: true,
        total: {
          show: true,
          label: 'Total',
          formatter: function (w) {
            const total = w.globals.seriesTotals.reduce((a, b) => a + b, 0);
            return compactBR(total); // ex.: 25 K, 2,3 M
          }
        }
      }
    }
  }
},
tooltip: {
  y: {
    formatter: function (value) {
      return compactBR(value) + ' vendas';
    }
  }
}

        };
        
        const chartVendasStatus = new ApexCharts(document.querySelector("#chartVendasStatus"), optionsVendasStatus);
        chartVendasStatus.render();
       

        // Modal de aprovação de saque
        const modalAprovarSaque = document.getElementById('modalAprovarSaque');
        if (modalAprovarSaque) {
            modalAprovarSaque.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const id = button.getAttribute('data-id');
                const nome = button.getAttribute('data-nome');
                const valor = button.getAttribute('data-valor');
                
                document.getElementById('saqueId').textContent = '#' + id;
                document.getElementById('saqueNome').textContent = nome;
                document.getElementById('saqueValor').textContent = 'R$ ' + valor;
                
                // Definir o link de aprovação
                const btnAprovar = document.getElementById('btnConfirmarAprovacaoSaque');
                btnAprovar.href = 'saque-aprovar.php?id=' + id;
                console.log('Link de aprovação de saque definido: ' + btnAprovar.href);
            });
        }
        
        // Modal de rejeição de saque
        const modalRejeitarSaque = document.getElementById('modalRejeitarSaque');
        if (modalRejeitarSaque) {
            modalRejeitarSaque.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const id = button.getAttribute('data-id');
                const nome = button.getAttribute('data-nome');
                
                document.getElementById('saqueIdRejeitar').textContent = '#' + id;
                document.getElementById('saqueNomeRejeitar').textContent = nome;
                
                // Remover event listeners anteriores para evitar duplicação
                const btnRejeitar = document.getElementById('btnConfirmarRejeicaoSaque');
                const novoBtn = btnRejeitar.cloneNode(true);
                btnRejeitar.parentNode.replaceChild(novoBtn, btnRejeitar);
                
                // Adicionar novo event listener
                novoBtn.addEventListener('click', function() {
                    const motivo = document.getElementById('motivoRejeicaoSaque').value;
                    const url = 'saque-rejeitar.php?id=' + id + '&motivo=' + encodeURIComponent(motivo);
                    console.log('Redirecionando para: ' + url);
                    window.location.href = url;
                });
            });
        }
    });
</script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  function bindSaquesForm(form) {
    if (!form) return;

    const selPeriodoS = form.querySelector('[name="saque_periodo"]');
    const wrapDatasS  = form.querySelector('[data-role="wrapDatasSaques"]');
    const inputQS     = form.querySelector('[name="saque_q"]');
    const btnAplicar  = form.querySelector('[data-action="aplicarSaques"]') || form.querySelector('#btnAplicarSaques');
    const btnLimpar   = form.querySelector('[data-action="limparSaques"]')  || form.querySelector('#btnLimparSaques');
    const selStatusS  = form.querySelector('[name="saque_status"]');

    function toggleDatasSaques() {
      if (!wrapDatasS || !selPeriodoS) return;
      const personalizado = selPeriodoS.value === 'personalizado';
      wrapDatasS.classList.toggle('is-hidden', !personalizado);
    }
    toggleDatasSaques();

    selPeriodoS && selPeriodoS.addEventListener('change', toggleDatasSaques);

    btnAplicar && btnAplicar.addEventListener('click', () => form.submit());

    inputQS && inputQS.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') form.submit();
    });

    btnLimpar && btnLimpar.addEventListener('click', () => {
      if (selStatusS) selStatusS.value = 'pendente';
      if (selPeriodoS) selPeriodoS.value = 'mensal';
      toggleDatasSaques();
      if (inputQS) inputQS.value = '';

      const di = form.querySelector('input[name="saque_data_inicio"]');
      const df = form.querySelector('input[name="saque_data_fim"]');

      const hoje    = new Date();
      const menos30 = new Date(); menos30.setDate(hoje.getDate() - 30);

      // ISO local safe
      const toISO = (d) => new Date(d.getTime() - d.getTimezoneOffset()*60000).toISOString().slice(0,10);

      if (di) di.value = toISO(menos30);
      if (df) df.value = toISO(hoje);

      form.submit();
    });
  }

  // Liga versão mobile (dentro do body) e desktop (no header)
  bindSaquesForm(document.getElementById('filtroSaques'));         // mobile
  bindSaquesForm(document.getElementById('filtroSaquesDesktop'));  // desktop
});
</script>



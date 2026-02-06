<?php require_once 'includes/header.php'; 
$COMISSAO_PADRAO = 0.20; // 20%
?>


<?php
// Verificar se o ID do revendedor foi fornecido
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: revendedores-dashboard.php');
    exit;
}

$revendedor_id = intval($_GET['id']);

// Buscar dados do revendedor
$stmt = $pdo->prepare("SELECT * FROM cupons WHERE id = :id");
$stmt->bindParam(':id', $revendedor_id, PDO::PARAM_INT);
$stmt->execute();
$revendedor = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$revendedor) {
    header('Location: revendedores-dashboard.php');
    exit;
}

// Definir filtros padrão
$periodo = isset($_GET['periodo']) ? $_GET['periodo'] : 'mensal';
$data_inicio = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : date('Y-m-d', strtotime('-30 days'));
$data_fim = isset($_GET['data_fim']) ? $_GET['data_fim'] : date('Y-m-d');
$status = isset($_GET['status']) ? $_GET['status'] : 'todos';

// Construir a consulta SQL com base nos filtros
$sql_filtro = "WHERE v.cupom_id = :cupom_id";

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

// Buscar estatísticas de vendas
$sql_stats = "
    SELECT 
        COUNT(v.id) AS total_vendas,
        SUM(v.valor_venda) AS valor_total_vendas,
        SUM(
            CAST(REPLACE(COALESCE(v.valor_venda,'0'), ',', '.') AS DECIMAL(12,2)) * :pct
        ) AS valor_total_comissoes,
        COUNT(CASE WHEN v.status = 'pendente' THEN 1 END) AS vendas_pendentes,
        COUNT(CASE WHEN v.status = 'aprovado' THEN 1 END) AS vendas_aprovadas,
        COUNT(CASE WHEN v.status = 'rejeitado' THEN 1 END) AS vendas_rejeitadas
    FROM vendas_cupom v
    $sql_filtro
";

$stmt = $pdo->prepare($sql_stats);
$stmt->bindParam(':cupom_id', $revendedor_id, PDO::PARAM_INT);
$stmt->bindValue(':pct', $COMISSAO_PADRAO, PDO::PARAM_STR);

if ($status !== 'todos') {
    $stmt->bindParam(':status', $status, PDO::PARAM_STR);
}

if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
    $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
    $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}

$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Buscar vendas do revendedor
$sql_vendas = "
    SELECT 
        v.*,
        DATE_FORMAT(v.data_venda, '%d/%m/%Y %H:%i') as data_formatada,
        CAST(REPLACE(COALESCE(v.valor_venda,'0'), ',', '.') AS DECIMAL(12,2)) AS valor_venda_num,
        CAST(REPLACE(COALESCE(v.valor_venda,'0'), ',', '.') AS DECIMAL(12,2)) * :pct AS valor_comissao


    FROM vendas_cupom v
    $sql_filtro
    ORDER BY v.data_venda DESC
    LIMIT 50
";

$stmt = $pdo->prepare($sql_vendas);
$stmt->bindParam(':cupom_id', $revendedor_id, PDO::PARAM_INT);
$stmt->bindValue(':pct', $COMISSAO_PADRAO, PDO::PARAM_STR);


if ($status !== 'todos') {
    $stmt->bindParam(':status', $status, PDO::PARAM_STR);
}

if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
    $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
    $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}

$stmt->execute();
$vendas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Buscar saques do revendedor
$sql_saques = "
    SELECT 
        s.*,
        DATE_FORMAT(s.data_solicitacao, '%d/%m/%Y') as data_formatada,
        DATE_FORMAT(s.data_processamento, '%d/%m/%Y') as data_processamento_formatada
    FROM saques s
    WHERE s.cupom_id = :cupom_id
    ORDER BY s.data_solicitacao DESC
    LIMIT 10
";

$stmt = $pdo->prepare($sql_saques);
$stmt->bindParam(':cupom_id', $revendedor_id, PDO::PARAM_INT);
$stmt->execute();
$saques = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calcular total sacado
$total_sacado = 0;
foreach ($saques as $saque) {
    if ($saque['status'] == 'aprovado') {
        $total_sacado += $saque['valor'];
    }
}

// Calcular saldo disponível
$saldo_disponivel = $stats['valor_total_comissoes'] - $total_sacado;
if ($saldo_disponivel < 0) $saldo_disponivel = 0;

// Buscar vendas por dia (para gráfico)
$sql_vendas_diarias = "
   SELECT 
          DATE_FORMAT(v.data_venda, '%Y-%m-%d') AS data,
          COUNT(v.id) AS total_vendas,
          SUM(CAST(REPLACE(COALESCE(v.valor_venda,'0'), ',', '.') AS DECIMAL(12,2))) AS valor_total,
          SUM(CAST(REPLACE(COALESCE(v.valor_venda,'0'), ',', '.') AS DECIMAL(12,2)) * :pct) AS valor_comissoes
        FROM vendas_cupom v
        $sql_filtro
        GROUP BY DATE_FORMAT(v.data_venda, '%Y-%m-%d')
        ORDER BY data ASC

";

$stmt = $pdo->prepare($sql_vendas_diarias);
$stmt->bindParam(':cupom_id', $revendedor_id, PDO::PARAM_INT);
$stmt->bindValue(':pct', $COMISSAO_PADRAO, PDO::PARAM_STR);

if ($status !== 'todos') {
    $stmt->bindParam(':status', $status, PDO::PARAM_STR);
}

if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
    $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
    $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}

$stmt->execute();
$vendas_diarias = $stmt->fetchAll(PDO::FETCH_ASSOC);
// === Helpers de preenchimento/agregação (mesmos do dashboard) ===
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
        $linha = null;
        foreach ($rows as $tmp) { if ($tmp['data'] === $k) { $linha = $tmp; break; } }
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
            if (($l['ym'] ?? null) === $ym) {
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
// === Regras de agregação iguais ao dashboard ===
$isAggregated = false;
$diffDays = (new DateTime($data_inicio))->diff(new DateTime($data_fim))->days + 1;

if ($periodo === 'semanal') {
    $vendas_diarias = preencher_diario_com_zeros($vendas_diarias, $data_inicio, $data_fim);
    $isAggregated = false;
} elseif ($periodo === 'mensal') {
    $vendas_diarias = agregar_por_span_dias($vendas_diarias, $data_inicio, $data_fim, 4);
    $isAggregated = true;
} elseif ($periodo === 'trimestral') {
    $vendas_diarias = agregar_por_span_dias($vendas_diarias, $data_inicio, $data_fim, 7);
    $isAggregated = true;
} elseif ($periodo === 'anual') {
    $vendas_diarias = agregar_por_mes($vendas_diarias, $data_inicio, $data_fim);
    $isAggregated = true;
} else { // personalizado
    if     ($diffDays <= 31)  { $vendas_diarias = agregar_por_span_dias($vendas_diarias, $data_inicio, $data_fim, 4);  $isAggregated = true; }
    elseif ($diffDays <= 120) { $vendas_diarias = agregar_por_span_dias($vendas_diarias, $data_inicio, $data_fim, 7);  $isAggregated = true; }
    else                      { $vendas_diarias = agregar_por_mes($vendas_diarias, $data_inicio, $data_fim);            $isAggregated = true; }
}

// === Payload p/ JS: label e data_iso ===
$chart_vendas_diarias = [];
foreach ($vendas_diarias as $v) {
    $dataLabel = isset($v['label']) ? $v['label'] : date('d/m', strtotime($v['data']));
    $dataIso   = isset($v['data_inicio']) ? $v['data_inicio'] : date('Y-m-d', strtotime($v['data']));
    $chart_vendas_diarias[] = [
        'data'      => $dataLabel,
        'data_iso'  => $dataIso,
        'vendas'    => (int)($v['total_vendas'] ?? 0),
        'valor'     => (float)($v['valor_total'] ?? 0),
        'comissoes' => (float)($v['valor_comissoes'] ?? 0),
    ];
}

$isAggregatedJs = $isAggregated;


// Buscar vendas por status (para gráfico)
$sql_vendas_status = "
    SELECT 
        v.status,
        COUNT(v.id) AS total_vendas,
        SUM(CAST(REPLACE(COALESCE(v.valor_venda,'0'), ',', '.') AS DECIMAL(12,2))) AS valor_total,
        SUM(CAST(REPLACE(COALESCE(v.valor_venda,'0'), ',', '.') AS DECIMAL(12,2)) * :pct) AS valor_comissoes
    FROM vendas_cupom v
    $sql_filtro
    GROUP BY v.status
";
$stmt = $pdo->prepare($sql_vendas_status);
$stmt->bindParam(':cupom_id', $revendedor_id, PDO::PARAM_INT);
$stmt->bindValue(':pct', $COMISSAO_PADRAO, PDO::PARAM_STR);
if ($status !== 'todos') $stmt->bindParam(':status', $status, PDO::PARAM_STR);
if ($periodo === 'personalizado' && $data_inicio && $data_fim) {
    $stmt->bindParam(':data_inicio', $data_inicio, PDO::PARAM_STR);
    $stmt->bindParam(':data_fim', $data_fim, PDO::PARAM_STR);
}
$stmt->execute();
$vendas_por_status = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Preparar dados para gráficos em formato JSON
$chart_vendas_diarias = [];
foreach ($vendas_diarias as $venda) {
    $data_formatada = date('d/m', strtotime($venda['data']));
    $chart_vendas_diarias[] = [
        'data' => $data_formatada,
        'vendas' => (int)$venda['total_vendas'],
        'valor' => (float)$venda['valor_total'],
        'comissoes' => (float)$venda['valor_comissoes']
    ];
}

$chart_vendas_status = [];
$status_labels = [
    'pendente' => 'Pendente',
    'aprovado' => 'Aprovado',
    'rejeitado' => 'Rejeitado'
];

foreach ($vendas_por_status as $venda) {
    $chart_vendas_status[] = [
        'status' => $status_labels[$venda['status']] ?? $venda['status'],
        'total' => (int)$venda['total_vendas'],
        'valor' => (float)$venda['valor_total'],
        'comissoes' => (float)$venda['valor_comissoes']
    ];
}

// Verificar se há mensagens de sucesso ou erro
$mensagem = '';
$tipo_mensagem = '';

if (isset($_GET['sucesso'])) {
    switch ($_GET['sucesso']) {
        case 'venda_aprovada':
            $mensagem = 'Venda aprovada com sucesso!';
            $tipo_mensagem = 'success';
            break;
        case 'venda_rejeitada':
            $mensagem = 'Venda rejeitada com sucesso!';
            $tipo_mensagem = 'success';
            break;
        case 'saque_aprovado':
            $mensagem = 'Saque aprovado com sucesso!';
            $tipo_mensagem = 'success';
            break;
        case 'saque_rejeitado':
            $mensagem = 'Saque rejeitado com sucesso!';
            $tipo_mensagem = 'success';
            break;
        case 'saque_registrado':
            $mensagem = 'Saque registrado com sucesso!';
            $tipo_mensagem = 'success';
            break;
    }
} elseif (isset($_GET['erro'])) {
    $mensagem = 'Erro: ' . urldecode($_GET['erro']);
    $tipo_mensagem = 'danger';
}
?>

<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1>Detalhes do Revendedor: <?php echo $revendedor['nome_do_dono']; ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="revendedores-dashboard.php">Revendedores</a></li>
                <li class="breadcrumb-item active" aria-current="page">Detalhes</li>
            </ol>
        </nav>
    </div>
    <div>
        <a href="revendedores-dashboard.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i> Voltar
        </a>
    </div>
</div>

<?php if (!empty($mensagem)): ?>
    <div class="alert alert-<?php echo $tipo_mensagem; ?> alert-dismissible fade show" role="alert">
        <?php echo $mensagem; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<!-- Informações do Revendedor -->
<div class="card mb-4">
    <div class="card-header bg-white">
        <h5 class="mb-0">Informações do Revendedor</h5>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6">
                <table class="table table-borderless">
                    <tr>
                        <th style="width: 150px;">Nome:</th>
                        <td><?php echo $revendedor['nome_do_dono']; ?></td>
                    </tr>
                    <tr>
                        <th>Código:</th>
                        <td><span class="badge bg-light text-dark"><?php echo $revendedor['codigo']; ?></span></td>
                    </tr>
                    <tr>
                        <th>Comissão:</th>
                        <td>20%</td>
                    </tr>
                    <tr>
                        <th>Status:</th>
                        <td>
                            <?php if ($revendedor['ativo']): ?>
                                <span class="badge bg-success">Ativo</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Inativo</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </div>
            <div class="col-md-6">
                <table class="table table-borderless">
                    <tr>
                        <th style="width: 150px;">Usuário:</th>
                        <td><?php echo $revendedor['nome_user']; ?></td>
                    </tr>
                    <tr>
                        <th>WhatsApp:</th>
                        <td>
                            <?php if (!empty($revendedor['whatsapp'])): ?>
                                <a href="https://wa.me/<?php echo preg_replace('/\D/', '', $revendedor['whatsapp']); ?>" target="_blank">
                                    <?php echo $revendedor['whatsapp']; ?>
                                </a>
                            <?php else: ?>
                                <span class="text-muted">Não informado</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th>Vendas:</th>
                        <td><?php echo $revendedor['quantidade_vendas']; ?></td>
                    </tr>
                    <tr>
                        <th>Saldo Disponível:</th>
                        <td>R$ <?php echo number_format($saldo_disponivel, 2, ',', '.'); ?></td>
                    </tr>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Filtros -->
<div class="card mb-4">
    <div class="card-header bg-white">
        <h5 class="mb-0">Filtros</h5>
    </div>
    <div class="card-body">
        <form action="" method="get" class="row g-3">
            <input type="hidden" name="id" value="<?php echo $revendedor_id; ?>">
            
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
                        <i class="fas fa-shopping-cart fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Total de Vendas</h6>
                <h3 class="mb-0 fw-bold"><?php echo number_format($stats['total_vendas'], 0, ',', '.'); ?></h3>
                <p class="text-muted small mb-0">
                    <?php if ($periodo === 'personalizado'): ?>
                        <?php echo date('d/m/Y', strtotime($data_inicio)); ?> até <?php echo date('d/m/Y', strtotime($data_fim)); ?>
                    <?php else: ?>
                        <?php 
                        switch ($periodo) {
                            case 'semanal': echo 'Últimos 7 dias'; break;
                            case 'mensal': echo 'Últimos 30 dias'; break;
                            case 'trimestral': echo 'Últimos 90 dias'; break;
                            case 'anual': echo 'Último ano'; break;
                        }
                        ?>
                    <?php endif; ?>
                </p>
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
                <h6 class="text-muted mb-2">Comissões (20%)</h6>
                <h3 class="mb-0 fw-bold">R$ <?php echo number_format($stats['valor_total_comissoes'], 2, ',', '.'); ?></h3>
                <p class="text-muted small mb-0">Ganhos no período</p>
            </div>
        </div>
    </div>
    
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body text-center">
                <div class="d-flex align-items-center justify-content-center mb-3">
                    <div class="rounded-circle bg-light-purple p-3">
                        <i class="fas fa-wallet fa-2x text-purple"></i>
                    </div>
                </div>
                <h6 class="text-muted mb-2">Saldo Disponível</h6>
                <h3 class="mb-0 fw-bold">R$ <?php echo number_format($saldo_disponivel, 2, ',', '.'); ?></h3>
                <p class="text-muted small mb-0">Valor disponível para saque</p>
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
               
            </div>
            <div class="card-body">
               <div class="chart-scroll-x">
  <div id="chartVendasDiarias" style="height: 320px;"></div>
</div>
<div class="chart-scroll-x" style="display:none;">
  <div id="chartVendasMensais" style="height: 320px;"></div>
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
<div class="card-body">
    <?php if (empty($vendas)): ?>
        <div class="text-center py-4">
            <i class="fas fa-shopping-cart text-muted mb-3" style="font-size: 3rem;"></i>
            <p class="mb-0">Nenhuma venda encontrada para o período selecionado.</p>
        </div>
    <?php else: ?>

        <!-- MOBILE: Cards -->
        <div class="d-md-none">
            <div class="row g-3">
                <?php foreach ($vendas as $i => $venda): ?>
                    <?php
                        $status = $venda['status'];
                        $isPendente = ($status === 'pendente');
                        $statusLabel = $status === 'aprovado' ? 'Aprovado' : ($status === 'rejeitado' ? 'Rejeitado' : 'Pendente');
                        $statusClass = $status === 'aprovado' ? 'sale-ok' : ($status === 'rejeitado' ? 'sale-bad' : 'sale-warn');
                        $collapseId = 'saleDetails'.$venda['id'].'_'.$i;
                    ?>
                    <div class="col-12">
                        <div class="sale-card card border-0 shadow-sm <?php echo $statusClass; ?>">
                            <div class="sale-card-top d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="sale-status badge">
                                        <?php if ($status === 'aprovado'): ?>
                                            <i class="fas fa-check-circle me-1"></i>
                                        <?php elseif ($status === 'rejeitado'): ?>
                                            <i class="fas fa-times-circle me-1"></i>
                                        <?php else: ?>
                                            <i class="fas fa-hourglass-half me-1"></i>
                                        <?php endif; ?>
                                        <?php echo $statusLabel; ?>
                                    </span>
                                    <span class="sale-id text-white-50 small">#<?php echo $venda['id']; ?></span>
                                </div>
                                <div class="sale-when text-white-50 small">
                                    <?php echo htmlspecialchars($venda['data_formatada']); ?>
                                </div>
                            </div>

                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <div class="text-muted small">Valor da venda</div>
                                    <div class="h6 mb-0 fw-bold">R$ <?php echo number_format((float)($venda['valor_venda_num'] ?? $venda['valor_venda']), 2, ',', '.'); ?>
</div>
                                </div>
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <div class="text-muted small">Comissão (20%)</div>
                                    <div class="fw-semibold">R$ <?php echo number_format($venda['valor_comissao'], 2, ',', '.'); ?></div>
                                </div>

                                <div class="d-flex gap-2">
                                    <button class="btn btn-light btn-sm flex-fill" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo $collapseId; ?>">
                                        <i class="fas fa-info-circle me-1"></i> Detalhes
                                    </button>

                                    <?php if ($isPendente): ?>
                                        <div class="btn-group btn-group-sm flex-fill" role="group">
                                            <a href="venda-aprovar.php?id=<?php echo $venda['id']; ?>&redirect=revendedor&revendedor_id=<?php echo $revendedor_id; ?>"
                                               class="btn btn-success"
                                               onclick="return confirm('Aprovar esta venda?')">
                                                <i class="fas fa-check me-1"></i> Aprovar
                                            </a>
                                            <a href="venda-rejeitar.php?id=<?php echo $venda['id']; ?>&redirect=revendedor&revendedor_id=<?php echo $revendedor_id; ?>"
                                               class="btn btn-danger"
                                               onclick="return confirm('Rejeitar esta venda?')">
                                                <i class="fas fa-times me-1"></i> Rejeitar
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <a href="javascript:void(0)" class="btn btn-outline-secondary btn-sm flex-fill disabled">
                                            <i class="fas fa-lock me-1"></i> Ações indisponíveis
                                        </a>
                                    <?php endif; ?>
                                </div>

                                <div class="collapse mt-3" id="<?php echo $collapseId; ?>">
                                    <div class="sale-details small">
                                        <div class="mb-1">
                                            <span class="text-muted">Observações:</span>
                                            <div>
                                                <?php if (!empty($venda['detalhes'])): ?>
                                                    <?php echo nl2br(htmlspecialchars($venda['detalhes'])); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php if (!empty($venda['metodo_pagamento'])): ?>
                                            <div class="mb-1">
                                                <span class="text-muted">Pagamento:</span>
                                                <span class="ms-1"><?php echo htmlspecialchars($venda['metodo_pagamento']); ?></span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($venda['referencia'])): ?>
                                            <div class="mb-1">
                                                <span class="text-muted">Ref.:</span>
                                                <span class="ms-1"><?php echo htmlspecialchars($venda['referencia']); ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- DESKTOP: Tabela original -->
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Data</th>
                        <th>Valor</th>
                        <th>Comissão </th>
                        <th>Status</th>
                        <th>Detalhes</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($vendas as $venda): ?>
                        <tr>
                            <td>#<?php echo $venda['id']; ?></td>
                            <td><?php echo $venda['data_formatada']; ?></td>
                            <td>R$ <?php echo number_format($venda['valor_venda'], 2, ',', '.'); ?></td>
                            <td>R$ <?php echo number_format($venda['valor_comissao'], 2, ',', '.'); ?></td>
                            <td>
                                <?php if ($venda['status'] == 'pendente'): ?>
                                    <span class="badge bg-warning">Pendente</span>
                                <?php elseif ($venda['status'] == 'aprovado'): ?>
                                    <span class="badge bg-success">Aprovado</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Rejeitado</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($venda['detalhes'])): ?>
                                    <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($venda['detalhes']); ?>">
                                        <i class="fas fa-info-circle"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($venda['status'] == 'pendente'): ?>
                                    <div class="btn-group btn-group-sm">
                                        <a href="venda-aprovar.php?id=<?php echo $venda['id']; ?>&redirect=revendedor&revendedor_id=<?php echo $revendedor_id; ?>" class="btn btn-success" onclick="return confirm('Aprovar esta venda?')">
                                            <i class="fas fa-check"></i>
                                        </a>
                                        <a href="venda-rejeitar.php?id=<?php echo $venda['id']; ?>&redirect=revendedor&revendedor_id=<?php echo $revendedor_id; ?>" class="btn btn-danger" onclick="return confirm('Rejeitar esta venda?')">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
</div>


<!-- Saques -->
<div class="card mb-4">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Saques</h5>
        <!--<button type="button" class="btn btn-sm btn-purple" data-bs-toggle="modal" data-bs-target="#modalNovoSaque">-->
        <!--    <i class="fas fa-plus me-2"></i> Registrar Saque-->
        <!--</button>-->
    </div>
    <div class="card-body">
        <?php if (empty($saques)): ?>
            <div class="text-center py-4">
                <i class="fas fa-money-bill-wave text-muted mb-3" style="font-size: 3rem;"></i>
                <p class="mb-0">Nenhum saque registrado para este revendedor.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Data Solicitação</th>
                            <th>Valor</th>
                            <th>Status</th>
                            <th>Data Processamento</th>
                            <th>Observações</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($saques as $saque): ?>
                            <tr>
                                <td>#<?php echo $saque['id']; ?></td>
                                <td><?php echo $saque['data_formatada']; ?></td>
                                <td>R$ <?php echo number_format($saque['valor'], 2, ',', '.'); ?></td>
                                <td>
                                    <?php if ($saque['status'] == 'pendente'): ?>
                                        <span class="badge bg-warning">Pendente</span>
                                    <?php elseif ($saque['status'] == 'aprovado'): ?>
                                        <span class="badge bg-success">Aprovado</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Rejeitado</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php echo $saque['data_processamento'] ? $saque['data_processamento_formatada'] : '-'; ?>
                                </td>
                                <td>
                                    <?php if (!empty($saque['observacoes'])): ?>
                                        <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($saque['observacoes']); ?>">
                                            <i class="fas fa-info-circle"></i>
                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($saque['status'] == 'pendente'): ?>
                                        <div class="btn-group btn-group-sm">
                                            <a href="saque-aprovar.php?id=<?php echo $saque['id']; ?>&redirect=revendedor&revendedor_id=<?php echo $revendedor_id; ?>" class="btn btn-success" onclick="return confirm('Aprovar este saque?')">
                                                <i class="fas fa-check"></i>
                                            </a>
                                            <a href="saque-rejeitar.php?id=<?php echo $saque['id']; ?>&redirect=revendedor&revendedor_id=<?php echo $revendedor_id; ?>" class="btn btn-danger" onclick="return confirm('Rejeitar este saque?')">
                                                <i class="fas fa-times"></i>
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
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

<!-- Modal para registrar nova venda -->
<div class="modal fade" id="modalNovaVenda" tabindex="-1" aria-labelledby="modalNovaVendaLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalNovaVendaLabel">Registrar Nova Venda</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <form method="post" action="venda-registrar.php">
                <input type="hidden" name="cupom_id" value="<?php echo $revendedor_id; ?>">
                <input type="hidden" name="redirect" value="revendedor">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="valor_venda" class="form-label">Valor da Venda *</label>
                        <div class="input-group">
                            <span class="input-group-text">R$</span>
                            <input type="text" class="form-control" id="valor_venda" name="valor_venda" placeholder="0,00" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="detalhes" class="form-label">Detalhes (opcional)</label>
                        <textarea class="form-control" id="detalhes" name="detalhes" rows="3" placeholder="Informações adicionais sobre a venda"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" name="registrar_venda" class="btn btn-purple">Registrar Venda</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal para registrar novo saque -->
<!--<div class="modal fade" id="modalNovoSaque" tabindex="-1" aria-labelledby="modalNovoSaqueLabel" aria-hidden="true">-->
<!--    <div class="modal-dialog">-->
<!--        <div class="modal-content">-->
<!--            <div class="modal-header">-->
<!--                <h5 class="modal-title" id="modalNovoSaqueLabel">Registrar Novo Saque</h5>-->
<!--                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>-->
<!--            </div>-->
<!--            <form method="post" action="saque-registrar.php">-->
<!--                <input type="hidden" name="cupom_id" value="<?php echo $revendedor_id; ?>">-->
<!--                <input type="hidden" name="redirect" value="revendedor">-->
<!--                <div class="modal-body">-->
<!--                    <div class="mb-3">-->
<!--                        <label for="valor_saque" class="form-label">Valor do Saque *</label>-->
<!--                        <div class="input-group">-->
<!--                            <span class="input-group-text">R$</span>-->
<!--                            <input type="text" class="form-control" id="valor_saque" name="valor_saque" placeholder="0,00" required>-->
<!--                        </div>-->
<!--                        <div class="form-text">Saldo disponível: R$ <?php echo number_format($saldo_disponivel, 2, ',', '.'); ?></div>-->
<!--                    </div>-->
<!--                    <div class="mb-3">-->
<!--                        <label for="observacao" class="form-label">Observação (opcional)</label>-->
<!--                        <textarea class="form-control" id="observacao" name="observacao" rows="3" placeholder="Informações adicionais sobre o saque"></textarea>-->
<!--                    </div>-->
<!--                </div>-->
<!--                <div class="modal-footer">-->
<!--                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>-->
<!--                    <button type="submit" name="registrar_saque" class="btn btn-purple">Registrar Saque</button>-->
<!--                </div>-->
<!--            </form>-->
<!--        </div>-->
<!--    </div>-->
<!--</div>-->

<!-- Adicionar CSS personalizado -->
<style>
    .bg-light-purple {
        background-color: rgba(121, 82, 179, 0.1);
    }
    
    .text-purple {
        color: #7952b3;
    }
    /* Card base */
.sale-card { border-radius: 1rem; overflow: hidden; transition: transform .12s ease, box-shadow .12s ease; }
.sale-card:hover { box-shadow: 0 0.75rem 1.5rem rgba(0,0,0,.08); }
.sale-card:active { transform: translateY(1px) scale(.998); }

/* Topo colorido por status */
.sale-card-top { padding: .75rem 1rem; color: #fff; }
.sale-card.sale-warn .sale-card-top { background: linear-gradient(135deg,#ffc107,#ffda6a); color: #5a4300; }
.sale-card.sale-ok   .sale-card-top { background: linear-gradient(135deg,#28a745,#6fdc8c); }
.sale-card.sale-bad  .sale-card-top { background: linear-gradient(135deg,#dc3545,#ff7b88); }

/* Badge de status */
.sale-status.badge { background: rgba(255,255,255,.2); backdrop-filter: blur(2px); color: #fff; font-weight: 600; }

/* Detalhes */
.sale-details { background: rgba(0,0,0,.02); border: 1px dashed rgba(0,0,0,.06); border-radius: .5rem; padding: .75rem; }

/* Botões no mobile: manter altura confortável */
@media (max-width: 767.98px) {
  .btn.btn-sm { padding: .45rem .65rem; }
}
/* Largura extra + rolagem horizontal SÓ no mobile */
@media (max-width: 767.98px) {
  .chart-scroll-x {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
  }
  .chart-scroll-x::-webkit-scrollbar { height: 6px; }
  .chart-scroll-x::-webkit-scrollbar-thumb {
    background: rgba(0,0,0,.15);
    border-radius: 4px;
  }
}

</style>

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
        
        // Formatação de valor monetário
        const valorInput = document.getElementById('valor_venda');
        if (valorInput) {
            valorInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                value = (parseInt(value) / 100).toFixed(2);
                e.target.value = value.replace('.', ',');
            });
        }
        
        const valorSaqueInput = document.getElementById('valor_saque');
        if (valorSaqueInput) {
            valorSaqueInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                value = (parseInt(value) / 100).toFixed(2);
                e.target.value = value.replace('.', ',');
            });
        }
        
// ==== Dados dos gráficos vindos do PHP ====
const vendasDiarias    = <?php echo json_encode($chart_vendas_diarias); ?>;
const vendasStatus     = <?php echo json_encode($chart_vendas_status); ?>;
const filtroDataInicio = <?php echo json_encode($data_inicio); ?>;
const filtroDataFim    = <?php echo json_encode($data_fim); ?>;
const isAggregated     = <?php echo json_encode($isAggregatedJs); ?>;

// === Mobile: aumentar largura do gráfico e permitir scroll horizontal ===
const isMobile = window.matchMedia('(max-width: 767.98px)').matches;

const elDiarias = document.getElementById('chartVendasDiarias');
if (isMobile && elDiarias) {
  const pxPorBarra  = 48; // ajuste fino: 44~56
  const larguraAlvo = Math.max(window.innerWidth, (vendasDiarias?.length || 0) * pxPorBarra);
  elDiarias.style.width = larguraAlvo + 'px';
}

const elMensais = document.getElementById('chartVendasMensais'); // se usar depois
if (isMobile && elMensais) {
  const pxPorBucket = 56;
  elMensais.style.width = Math.max(window.innerWidth, 12 * pxPorBucket) + 'px';
}

// === Definição do modo (coluna até 7d, depois linha) ===
const diffMs   = new Date(filtroDataFim) - new Date(filtroDataInicio);
const diffDays = Math.ceil(diffMs / (1000 * 60 * 60 * 24));
const usarLinha = diffDays > 7;

let modoAtual = usarLinha ? 'linha' : 'coluna';
let abaAtual  = 'vendas'; // manter como no original

// labels do eixo X (category no agregado; datetime quando diário real)
const labelsDM = (usarLinha && !isAggregated)
  ? vendasDiarias.map(i => i.data_iso)  // datetime (YYYY-MM-DD)
  : vendasDiarias.map(i => i.data);     // "01/11–04/11" ou "10/2025"

// séries
function buildSeries() {
  if (abaAtual === 'vendas') {
    return (modoAtual === 'coluna')
      ? [
          { name: 'Vendas (R$)',    type: 'column', data: vendasDiarias.map(i => +i.valor) },
          { name: 'Comissões (R$)', type: 'line',   data: vendasDiarias.map(i => +i.comissoes) }
        ]
      : [
          { name: 'Vendas (R$)',    type: 'line', data: vendasDiarias.map(i => +i.valor) },
          { name: 'Comissões (R$)', type: 'line', data: vendasDiarias.map(i => +i.comissoes) }
        ];
  } else {
    return [
      { name: 'Comissões (R$)', type: (modoAtual === 'coluna' ? 'column' : 'line'), data: vendasDiarias.map(i => +i.comissoes) }
    ];
  }
}

const optionsVendasDiarias = {
  series: buildSeries(),
  chart: {
  height: 300,
  width: '100%',
  type: 'line',                // mantenha o seu tipo aqui
  toolbar: {
    show: false,
    tools: {                   // garante que nada ative zoom/pan
      selection: false,
      zoom: false,
      zoomin: false,
      zoomout: false,
      pan: false,
      reset: false
    }
  },
  zoom: { enabled: false },    // desliga drag/pinch zoom
  selection: { enabled: false },
  animations: { enabled: false } // evita “respirar” ao interagir
},

  stroke: { width: modoAtual === 'coluna' ? [0,3] : [3,3], curve: 'smooth' },
  plotOptions: { bar: { borderRadius: 5, columnWidth: isMobile ? '70%' : '50%' } },
  colors: ['#7952b3', '#6c757d'],
  dataLabels: { enabled: false },
  xaxis: {
    type: (usarLinha && !isAggregated) ? 'datetime' : 'category',
    categories: labelsDM,                 // <- use categories (não use "labels" top-level)
    title: { text: 'Data' },
    labels: isMobile ? { rotate: -45 } : {}
  },
  yaxis: [
    { title: { text: 'Valor (R$)' } },
    { opposite: true, title: { text: 'Comissões (R$)' } }
  ],
  tooltip: {
    shared: true,
    intersect: false,
    y: { formatter: y => 'R$ ' + (y ?? 0).toFixed(2).replace('.', ',') }
  },
  legend: { position: 'top' }
};

const chartVendasDiarias = new ApexCharts(
  document.querySelector("#chartVendasDiarias"),
  optionsVendasDiarias
);
chartVendasDiarias.render();


  // Donut por status
  const optionsVendasStatus = {
    series: vendasStatus.map(item => item.total),
    chart: { type: 'donut', height: 300, toolbar: { show: false } },
    labels: vendasStatus.map(item => item.status),
    colors: ['#ffc107', '#28a745', '#dc3545'],
    legend: { position: 'bottom' },
    plotOptions: { pie: { donut: { size: '50%', labels: { show: true, total: { show: true, label: 'Total', formatter: w => w.globals.seriesTotals.reduce((a,b)=>a+b,0) } } } } },
    tooltip: { y: { formatter: v => v + " vendas" } }
  };
  const chartVendasStatus = new ApexCharts(document.querySelector("#chartVendasStatus"), optionsVendasStatus);
  chartVendasStatus.render();

        // Inicializar tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });
    });
</script>


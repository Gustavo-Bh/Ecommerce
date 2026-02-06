<?php require_once 'includes/header.php'; ?>

<?php
// Obter vendas do revendedor
$cupom_id = $_SESSION['revendedor_id'];

// Paginação
$pagina_atual = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;
$itens_por_pagina = 10;
$offset = ($pagina_atual - 1) * $itens_por_pagina;

// Total de registros aprovados
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM vendas_cupom WHERE cupom_id = :cupom_id AND status = 'aprovado'");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$total_registros = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_paginas = ceil($total_registros / $itens_por_pagina);

// Buscar vendas aprovadas paginadas
$stmt = $pdo->prepare("
    SELECT v.*, DATE_FORMAT(v.data_venda, '%d/%m/%Y') as data_formatada 
    FROM vendas_cupom v 
    WHERE v.cupom_id = :cupom_id AND v.status = 'aprovado'
    ORDER BY v.data_venda DESC 
    LIMIT :offset, :limit
");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
$stmt->bindParam(':limit', $itens_por_pagina, PDO::PARAM_INT);
$stmt->execute();
$vendas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calcular totais de vendas aprovadas
$stmt = $pdo->prepare("
    SELECT 
        SUM(valor_venda) as valor_total,
        COUNT(*) as total_vendas
    FROM vendas_cupom 
    WHERE cupom_id = :cupom_id AND status = 'aprovado'
");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$totais = $stmt->fetch(PDO::FETCH_ASSOC);

$valor_total = $totais['valor_total'] ?? 0;
$total_vendas = $totais['total_vendas'] ?? 0;
$comissao_total = $valor_total * 0.2;
?>

<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1>Minhas Vendas Aprovadas</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active" aria-current="page">Minhas Vendas</li>
            </ol>
        </nav>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header">
        <h5>Resumo de Vendas Aprovadas</h5>
    </div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-4 text-center">
                <h6 class="text-muted">Total de Vendas Aprovadas</h6>
                <h3 class="text-purple"><?php echo $total_vendas; ?></h3>
            </div>
           
            <div class="col-md-4 text-center">
                <h6 class="text-muted">Comissão Total (20%)</h6>
                <h3 class="text-purple">R$ <?php echo number_format($comissao_total, 2, ',', '.'); ?></h3>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h5>Histórico de Vendas Aprovadas</h5>
    </div>
    <div class="card-body">
        <?php if (empty($vendas)): ?>
            <div class="text-center py-5">
                <i class="fas fa-shopping-cart text-muted mb-3" style="font-size: 4rem;"></i>
                <h5 class="text-muted">Você ainda não possui vendas aprovadas</h5>
                <p class="mb-0">Compartilhe seu código de cupom para começar a ganhar comissões!</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Data</th>
                            <th>Valor da Venda</th>
                            <th>Sua Comissão (20%)</th>
                            <th>Detalhes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vendas as $venda): ?>
                            <tr>
                                <td>#<?php echo $venda['id']; ?></td>
                                <td><?php echo $venda['data_formatada']; ?></td>
                                <td>R$ <?php echo number_format($venda['valor_venda'], 2, ',', '.'); ?></td>
                                <td>R$ <?php echo number_format($venda['valor_venda'] * 0.2, 2, ',', '.'); ?></td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-purple" data-bs-toggle="modal" data-bs-target="#detalheVenda<?php echo $venda['id']; ?>">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                            
                            <!-- Modal de Detalhes -->
                            <div class="modal fade" id="detalheVenda<?php echo $venda['id']; ?>" tabindex="-1" aria-labelledby="detalheVendaLabel<?php echo $venda['id']; ?>" aria-hidden="true">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="detalheVendaLabel<?php echo $venda['id']; ?>">Detalhes da Venda #<?php echo $venda['id']; ?></h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                                        </div>
                                        <div class="modal-body">
                                            <p><strong>Data:</strong> <?php echo $venda['data_formatada']; ?></p>
                                            <p><strong>Valor da Venda:</strong> R$ <?php echo number_format($venda['valor_venda'], 2, ',', '.'); ?></p>
                                            <p><strong>Sua Comissão (20%):</strong> R$ <?php echo number_format($venda['valor_venda'] * 0.2, 2, ',', '.'); ?></p>
                                            <?php 
$link_cupom = 'https://amoramora.com.br/index.php?r=' . urlencode($revendedor['codigo']);
?>
<p><strong>Link de Indicação:</strong></p>
<div class="input-group mb-2">
    <input type="text" class="form-control" id="linkCupomPerfil" value="<?php echo htmlspecialchars($link_cupom); ?>" readonly>
    <button class="btn btn-outline-secondary" type="button" onclick="copiarLinkCupomPerfil()">
        <i class="fas fa-copy"></i>
    </button>
</div>
<small class="text-muted">Compartilhe este link para ganhar suas comissões</small>
                  
                </div>
                                            <p><strong>Status:</strong> <span class="badge bg-success">Aprovado</span></p>
                                            <?php if (!empty($venda['detalhes'])): ?>
                                                <p><strong>Detalhes:</strong> <?php echo $venda['detalhes']; ?></p>
                                            <?php endif; ?>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Paginação -->
            <?php if ($total_paginas > 1): ?>
                <nav aria-label="Navegação de página" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?php echo ($pagina_atual <= 1) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?pagina=<?php echo $pagina_atual - 1; ?>" aria-label="Anterior">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                        
                        <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                            <li class="page-item <?php echo ($pagina_atual == $i) ? 'active' : ''; ?>">
                                <a class="page-link" href="?pagina=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        
                        <li class="page-item <?php echo ($pagina_atual >= $total_paginas) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?pagina=<?php echo $pagina_atual + 1; ?>" aria-label="Próximo">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>
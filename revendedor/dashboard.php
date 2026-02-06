<?php require_once 'includes/header.php'; ?>

<?php
// Obter estatísticas do revendedor
$cupom_id = $_SESSION['revendedor_id'];
$cupom_codigo = $_SESSION['revendedor_codigo'];

// Total de vendas aprovadas
$stmt = $pdo->prepare("SELECT COUNT(*) as total_vendas, SUM(valor_venda) as valor_total FROM vendas_cupom WHERE cupom_id = :cupom_id AND status = 'aprovado'");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$vendas = $stmt->fetch(PDO::FETCH_ASSOC);

$total_vendas = $vendas['total_vendas'] ?? 0;
$valor_total_vendas = $vendas['valor_total'] ?? 0;

// Calcular comissão (20% do valor total)
$comissao_total = $valor_total_vendas * 0.2;

// Verificar se já pode sacar (mínimo 3 vendas aprovadas)
$pode_sacar = $total_vendas >= 3;

// Valor já sacado
$stmt = $pdo->prepare("SELECT SUM(valor) as total_sacado FROM saques WHERE cupom_id = :cupom_id AND status = 'aprovado'");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$saques = $stmt->fetch(PDO::FETCH_ASSOC);

$valor_sacado = $saques['total_sacado'] ?? 0;

// Valor disponível para saque
$valor_disponivel = $comissao_total - $valor_sacado;
if ($valor_disponivel < 0) $valor_disponivel = 0;

// Vendas recentes aprovadas
$stmt = $pdo->prepare("
    SELECT v.*, DATE_FORMAT(v.data_venda, '%d/%m/%Y') as data_formatada 
    FROM vendas_cupom v 
    WHERE v.cupom_id = :cupom_id AND v.status = 'aprovado'
    ORDER BY v.data_venda DESC 
    LIMIT 5
");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$vendas_recentes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="page-header">
    <h1>Dashboard</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item active" aria-current="page">Dashboard</li>
        </ol>
    </nav>
</div>

<div class="row">
    <div class="col-md-6 col-lg-3 mb-4">
        <div class="card stats-card h-100">
            <div class="card-body text-center">
               <div class="stats-icon bg-success text-white mx-auto">
                    <i class="fas fa-dollar-sign"></i>
                </div>
                <h5 class="stats-title">Vendas Aprovadas</h5>
                <p class="stats-value"><?php echo $total_vendas; ?></p>
            </div>
        </div>
    </div>
    
    
    
    <div class="col-md-6 col-lg-3 mb-4">
        <div class="card stats-card h-100">
            <div class="card-body text-center">
                <div class="stats-icon bg-info text-white mx-auto">
                    <i class="fas fa-percentage"></i>
                </div>
                <h5 class="stats-title">Sua Comissão (20%)</h5>
                <p class="stats-value">R$ <?php echo number_format($comissao_total, 2, ',', '.'); ?></p>
            </div>
        </div>
    </div>
    
    <div class="col-md-6 col-lg-3 mb-4">
        <div class="card stats-card h-100">
            <div class="card-body text-center">
                <div class="stats-icon bg-warning text-white mx-auto">
                    <i class="fas fa-wallet"></i>
                </div>
                <h5 class="stats-title">Disponível para Saque</h5>
                <p class="stats-value">R$ <?php echo number_format($valor_disponivel, 2, ',', '.'); ?></p>
                <?php if (!$pode_sacar): ?>
                    <p class="stats-trend text-danger">
                        <i class="fas fa-lock"></i> Mínimo de 3 vendas aprovadas
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6 mb-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5>Vendas Aprovadas Recentes</h5>
                <a href="vendas.php" class="btn btn-sm btn-purple">Ver Todas</a>
            </div>
            <div class="card-body">
                <?php if (empty($vendas_recentes)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-shopping-cart text-muted mb-3" style="font-size: 3rem;"></i>
                        <p class="mb-0">Você ainda não possui vendas aprovadas.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Valor</th>
                                    <th>Comissão</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($vendas_recentes as $venda): ?>
                                    <tr>
                                        <td><?php echo $venda['data_formatada']; ?></td>
                                        <td>R$ <?php echo number_format($venda['valor_venda'], 2, ',', '.'); ?></td>
                                        <td>R$ <?php echo number_format($venda['valor_venda'] * 0.2, 2, ',', '.'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <div class="col-md-6 mb-4">
    <div class="card h-100">
        <div class="card-header">
            <h5>Seu Link de Indicação</h5>
        </div>
        <div class="card-body">
            <div class="text-center py-3">
                <div class="mb-4">
                    <div class="bg-light p-3 rounded mb-3">
                        <?php 
                        $link_cupom = 'https://amoramora.com.br/index.php?r=' . urlencode($cupom_codigo);
                        ?>
                        <h6 class="text-muted mb-2">Compartilhe este link:</h6>
                        <div class="input-group">
                            <input type="text" class="form-control text-center" id="linkCupom" value="<?php echo htmlspecialchars($link_cupom); ?>" readonly>
                            <button class="btn btn-purple" type="button" onclick="copiarLinkCupom()">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                    </div>
                </div>
                <p class="mb-4 text-muted">
                    <small>Compartilhe este link e ganhe <strong>20% de comissão</strong> em cada venda aprovada através da sua indicação!</small>
                </p>
                
                <div class="d-grid gap-2 d-md-flex justify-content-md-center">
                    <button class="btn btn-purple" onclick="copiarLinkCupom()">
                        <i class="fas fa-copy me-2"></i> Copiar Link
                    </button>
                    <a href="<?php echo htmlspecialchars($link_cupom); ?>" target="_blank" class="btn btn-outline-purple">
                        <i class="fas fa-external-link-alt me-2"></i> Testar Link
                    </a>
                </div>
                
                <div id="mensagemCopiado" class="alert alert-success mt-3" style="display: none;">
                    Link copiado para a área de transferência!
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function copiarLinkCupom() {
    // Copiar o link completo para a área de transferência
    const linkInput = document.getElementById('linkCupom');
    linkInput.select();
    linkInput.setSelectionRange(0, 99999); // Para mobile
    
    navigator.clipboard.writeText(linkInput.value).then(function() {
        // Mostrar mensagem de sucesso
        const mensagem = document.getElementById('mensagemCopiado');
        mensagem.style.display = 'block';
        mensagem.textContent = 'Link copiado para a área de transferência!';
        
        // Esconder a mensagem após 3 segundos
        setTimeout(function() {
            mensagem.style.display = 'none';
        }, 3000);
    }).catch(function(err) {
        // Fallback para navegadores mais antigos
        document.execCommand('copy');
        const mensagem = document.getElementById('mensagemCopiado');
        mensagem.style.display = 'block';
        mensagem.textContent = 'Link copiado para a área de transferência!';
        
        setTimeout(function() {
            mensagem.style.display = 'none';
        }, 3000);
    });
}
</script>

<?php require_once 'includes/footer.php'; ?>
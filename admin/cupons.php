<?php require_once 'includes/header.php'; ?>

<?php
// Verificar se há mensagem de sucesso ou erro
$mensagem = '';
$tipo_mensagem = '';

if (isset($_GET['sucesso'])) {
    $mensagem = 'Cupom cadastrado com sucesso!';
    $tipo_mensagem = 'success';
} elseif (isset($_GET['erro'])) {
    $mensagem = 'Erro ao cadastrar cupom. Verifique os dados e tente novamente.';
    $tipo_mensagem = 'danger';
}

// Buscar todos os cupons
$stmt = $pdo->query("
   SELECT
  c.*,
  SUM(CASE WHEN v.status = 'aprovado' THEN 1 ELSE 0 END) AS total_vendas,
  SUM(CASE WHEN v.status = 'aprovado' THEN v.valor_venda ELSE 0 END) AS valor_total_vendas
FROM cupons c
LEFT JOIN vendas_cupom v
  ON c.id = v.cupom_id
GROUP BY c.id
ORDER BY c.id DESC;

");
$cupons = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap">
    <div class="flex-grow-1 me-3">
        <h1 class="mb-1">Revendedores</h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item active" aria-current="page">Revendedores</li>
            </ol>
        </nav>
    </div>

    <!-- Desktop / Tablet: botão normal à direita -->
    <div class="d-none d-md-block">
        <a href="cupom-form.php" class="btn btn-purple d-inline-flex align-items-center gap-2">
            <i class="fas fa-plus"></i> Novo Revendedor
        </a>
    </div>

    <!-- Mobile: botão grande, largura total, abaixo do título -->
    <div class="w-100 d-block d-md-none mt-3">
        <a href="cupom-form.php"
           class="btn btn-purple btn-mobile-big d-inline-flex w-100 justify-content-center align-items-center gap-2 shadow-sm">
            <i class="fas fa-plus"></i> Novo Revendedor
        </a>
    </div>
</div>

<?php if (!empty($mensagem)): ?>
    <div class="alert alert-<?php echo $tipo_mensagem; ?> alert-dismissible fade show" role="alert">
        <?php echo $mensagem; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h5>Lista de Cupons</h5>
    </div>
   <div class="card-body">

    <!-- DESKTOP / TABLET (md+) — tabela normal -->
    <div class="table-responsive d-none d-md-block">
        <table class="table">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Código</th>
                    <th>Revendedor</th>
                    <th>Valor</th>
                    <th>Vendas</th>
                    <th>Status</th>
                    <th>Ações</th>
                </tr>
            </thead>
            <tbody>
            <?php if (!empty($cupons)): ?>
                <?php foreach ($cupons as $cupom): ?>
                    <tr>
                        <td><?= $cupom['id']; ?></td>
                        <td><strong><?= htmlspecialchars($cupom['codigo']); ?></strong></td>
                        <td><?= htmlspecialchars($cupom['nome_do_dono']); ?></td>
                        <td><?= (float)$cupom['valor']; ?>%</td>
                        <td>
                            <?= (int)$cupom['total_vendas']; ?>
                            <?php if ((int)$cupom['total_vendas'] > 0): ?>
                                <span class="text-muted">
                                    (R$ <?= number_format((float)$cupom['valor_total_vendas'], 2, ',', '.'); ?>)
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($cupom['ativo'])): ?>
                                <span class="badge bg-success">Ativo</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Inativo</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="table-actions">
                                <a href="cupom-form.php?id=<?= $cupom['id']; ?>" class="btn btn-sm btn-primary" title="Editar">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="cupom-vendas.php?id=<?= $cupom['id']; ?>" class="btn btn-sm btn-info" title="Ver Vendas">
                                    <i class="fas fa-shopping-cart"></i>
                                </a>
                                <a href="cupom-excluir.php?id=<?= $cupom['id']; ?>" class="btn btn-sm btn-danger" title="Excluir" onclick="return confirm('Tem certeza que deseja excluir este cupom?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" class="text-center">Nenhum Revendedor encontrado.</td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- MOBILE (sm e menores) — cards por linha -->
    <div class="d-block d-md-none">
        <?php if (!empty($cupons)): ?>
            <?php foreach ($cupons as $cupom): ?>
                <div class="card mb-3 shadow-sm">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <div>
                                <h6 class="mb-1">
                                    <span class="text-muted">Código:</span>
                                    <strong><?= htmlspecialchars($cupom['codigo']); ?></strong>
                                </h6>
                                <div class="small text-muted">ID #<?= $cupom['id']; ?></div>
                            </div>
                            <?php if (!empty($cupom['ativo'])): ?>
                                <span class="badge bg-success">Ativo</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Inativo</span>
                            <?php endif; ?>
                        </div>

                        <ul class="list-unstyled mb-3">
                            <li class="mb-1">
                                <span class="text-muted">Revendedor:</span>
                                <?= htmlspecialchars($cupom['nome_do_dono']); ?>
                            </li>
                            <li class="mb-1">
                                <span class="text-muted">Valor:</span>
                                <?= (float)$cupom['valor']; ?>%
                            </li>
                            <li class="mb-1">
                                <span class="text-muted">Vendas:</span>
                                <?= (int)$cupom['total_vendas']; ?>
                                <?php if ((int)$cupom['total_vendas'] > 0): ?>
                                    <span class="text-muted">
                                        (R$ <?= number_format((float)$cupom['valor_total_vendas'], 2, ',', '.'); ?>)
                                    </span>
                                <?php endif; ?>
                            </li>
                        </ul>

                        <div class="d-flex gap-2">
                            <a href="cupom-form.php?id=<?= $cupom['id']; ?>" class="btn btn-primary btn-sm w-100">
                                <i class="fas fa-edit me-1"></i> Editar
                            </a>
                            <a href="cupom-vendas.php?id=<?= $cupom['id']; ?>" class="btn btn-info btn-sm w-100">
                                <i class="fas fa-shopping-cart me-1"></i> Vendas
                            </a>
                            <a href="cupom-excluir.php?id=<?= $cupom['id']; ?>" class="btn btn-danger btn-sm w-100"
                               onclick="return confirm('Tem certeza que deseja excluir este cupom?')">
                                <i class="fas fa-trash me-1"></i> Excluir
                            </a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="text-center text-muted py-4">Nenhum Revendedor encontrado.</div>
        <?php endif; ?>
    </div>

</div>

</div>


<style>
/* Aumenta toque e leitura só no mobile */
@media (max-width: 767.98px) {
  .btn-mobile-big{
    padding: 0.95rem 1.25rem;     /* área de toque */
    font-size: 1.05rem;           /* texto maior */
    border-radius: 0.75rem;       /* cantos suaves */
    min-height: 48px;             /* padrão de acessibilidade */
  }
  .btn-mobile-big i{
    font-size: 1.1em;             /* ícone proporcional */
  }
}
</style>

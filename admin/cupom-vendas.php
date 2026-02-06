<?php require_once 'includes/header.php'; ?>

<?php
// Verificar se o ID do cupom foi fornecido
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: cupons.php');
    exit;
}

$cupom_id = intval($_GET['id']);

// Buscar dados do cupom
$stmt = $pdo->prepare("SELECT * FROM cupons WHERE id = :id");
$stmt->bindParam(':id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$cupom = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$cupom) {
    header('Location: cupons.php');
    exit;
}

// Verificar se o formulário foi enviado para registrar nova venda
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registrar_venda'])) {
    $valor_venda = isset($_POST['valor_venda']) ? str_replace(',', '.', $_POST['valor_venda']) : 0;
    $valor_venda = floatval($valor_venda);
    $detalhes    = isset($_POST['detalhes']) ? trim($_POST['detalhes']) : '';

    if ($valor_venda > 0) {
        try {
            // Inserir nova venda (status padrão pendente definido no banco)
            $stmt = $pdo->prepare("INSERT INTO vendas_cupom (cupom_id, valor_venda, detalhes) VALUES (:cupom_id, :valor_venda, :detalhes)");
            $stmt->bindParam(':cupom_id',   $cupom_id,    PDO::PARAM_INT);
            $stmt->bindParam(':valor_venda', $valor_venda, PDO::PARAM_STR);
            $stmt->bindParam(':detalhes',   $detalhes,    PDO::PARAM_STR);
            $stmt->execute();

            // Atualizar contador de vendas do cupom
            $stmt = $pdo->prepare("UPDATE Cupons SET quantidade_vendas = quantidade_vendas + 1 WHERE id = :id");
            $stmt->bindParam(':id', $cupom_id, PDO::PARAM_INT);
            $stmt->execute();

            // Redirecionar com mensagem de sucesso
            header('Location: cupom-vendas.php?id=' . $cupom_id . '&sucesso=1');
            exit;
        } catch (Exception $e) {
            $erro = "Erro ao registrar venda: " . $e->getMessage();
        }
    } else {
        $erro = "O valor da venda deve ser maior que zero.";
    }
}

// Buscar vendas do cupom
$stmt = $pdo->prepare("SELECT *, DATE_FORMAT(data_venda, '%d/%m/%Y %H:%i') as data_formatada FROM vendas_cupom WHERE cupom_id = :cupom_id ORDER BY data_venda DESC");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$vendas = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calcular totais
$total_vendas   = count($vendas);
$valor_total    = 0;
$comissao_total = 0;

foreach ($vendas as $venda) {
    $valor_total    += $venda['valor_venda'];
    $comissao_total += $venda['valor_venda'] * 0.2; // 20% de comissão
}

// Buscar saques do cupom
$stmt = $pdo->prepare("SELECT *, DATE_FORMAT(data_solicitacao, '%d/%m/%Y') as data_formatada FROM saques WHERE cupom_id = :cupom_id ORDER BY data_solicitacao DESC");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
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
$saldo_disponivel = $comissao_total - $total_sacado;
if ($saldo_disponivel < 0) $saldo_disponivel = 0;
?>

<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1>Vendas do Cupom: <?php echo $cupom['codigo']; ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="cupons.php">Cupons</a></li>
                <li class="breadcrumb-item active" aria-current="page">Vendas do Cupom</li>
            </ol>
        </nav>
    </div>
    <div>
        <a href="cupons.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i> Voltar
        </a>
    </div>
</div>

<?php if (isset($erro)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <?php echo $erro; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<?php if (isset($_GET['sucesso'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        Venda registrada com sucesso!
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-md-4 mb-4">
        <div class="card">
            <div class="card-header">
                <h5>Informações do Cupom</h5>
            </div>
            <div class="card-body">
                <p><strong>Código:</strong> <?php echo $cupom['codigo']; ?></p>
                <p><strong>Revendedor:</strong> <?php echo $cupom['nome_do_dono']; ?></p>
                <p>
                    <strong>WhatsApp:</strong>
                    <?php if (!empty($cupom['whatsapp'])): ?>
                        <?php $tel = preg_replace('/\D/', '', $cupom['whatsapp']); ?>
                        <a href="https://api.whatsapp.com/send?phone=<?php echo $tel; ?>" target="_blank" class="btn btn-sm btn-success">
                            <i class="fab fa-whatsapp"></i> Chamar
                        </a>
                    <?php else: ?>
                        <span class="text-muted">–</span>
                    <?php endif; ?>
                </p>
                <p><strong>Usuário:</strong> <?php echo $cupom['nome_user']; ?></p>
                <p><strong>Desconto:</strong> <?php echo $cupom['valor']; ?>%</p>
                <p><strong>Status:</strong>
                    <?php if ($cupom['ativo']): ?>
                        <span class="badge bg-success">Ativo</span>
                    <?php else: ?>
                        <span class="badge bg-danger">Inativo</span>
                    <?php endif; ?>
                </p>
                <?php if (!empty($cupom['data_validade'])): ?>
                    <p><strong>Validade:</strong> <?php echo date('d/m/Y', strtotime($cupom['data_validade'])); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-8 mb-4">
        <div class="card">
            <div class="card-header">
                <h5>Resumo Financeiro</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 text-center">
                        <h6 class="text-muted">Total de Vendas</h6>
                        <h3 class="text-purple"><?php echo $total_vendas; ?></h3>
                    </div>
                    <div class="col-md-3 text-center">
                        <h6 class="text-muted">Valor Total</h6>
                        <h3 class="text-purple">R$ <?php echo number_format($valor_total, 2, ',', '.'); ?></h3>
                    </div>
                    <div class="col-md-3 text-center">
                        <h6 class="text-muted">Comissão (20%)</h6>
                        <h3 class="text-purple">R$ <?php echo number_format($comissao_total, 2, ',', '.'); ?></h3>
                    </div>
                    <div class="col-md-3 text-center">
                        <h6 class="text-muted">Saldo Disponível</h6>
                        <h3 class="text-purple">R$ <?php echo number_format($saldo_disponivel, 2, ',', '.'); ?></h3>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- HISTÓRICO DE SAQUES (FULL WIDTH, EM CIMA) -->
<!-- HISTÓRICO DE SAQUES (RESPONSIVO) -->
<div class="row">
  <div class="col-12 mb-4">
    <div class="card">
      <div class="card-header">
        <h5>Histórico de Saques</h5>
      </div>
      <div class="card-body">

        <?php if (empty($saques)): ?>
          <div class="text-center py-4">
            <i class="fas fa-money-bill-wave text-muted mb-3" style="font-size: 3rem;"></i>
            <p class="mb-0">Nenhum saque solicitado por este revendedor.</p>
          </div>
        <?php else: ?>

          <!-- Tabelas (apenas >= md) -->
          <div class="table-responsive d-none d-md-block">
            <table class="table">
              <thead>
                <tr>
                  <th>Data</th>
                  <th>Valor</th>
                  <th>Status</th>
                  <th>Ações</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($saques as $saque): ?>
                  <tr>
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
                      <?php if ($saque['status'] == 'pendente'): ?>
                        <div class="btn-group btn-group-sm">
                          <a href="saque-aprovar.php?id=<?php echo $saque['id']; ?>" class="btn btn-success" onclick="return confirm('Confirmar aprovação do saque?')">
                            <i class="fas fa-check"></i>
                          </a>
                          <a href="saque-rejeitar.php?id=<?php echo $saque['id']; ?>" class="btn btn-danger" onclick="return confirm('Confirmar rejeição do saque?')">
                            <i class="fas fa-times"></i>
                          </a>
                        </div>
                      <?php elseif ($saque['status'] == 'aprovado'): ?>
                        <div class="d-flex flex-column gap-2">
                          <?php if (!empty($saque['comprovante_pdf'])): ?>
                            <a href="<?php echo htmlspecialchars($saque['comprovante_pdf']); ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                              <i class="fas fa-file-pdf me-1"></i> Baixar comprovante
                            </a>
                            <form action="saque-comprovante-upload.php?id=<?php echo $saque['id']; ?>&cupom_id=<?php echo $cupom_id; ?>" method="post" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                              <input type="file" name="comprovante" accept="application/pdf" required class="form-control form-control-sm" style="max-width:220px">
                              <button class="btn btn-sm btn-secondary">
                                <i class="fas fa-upload me-1"></i> Substituir
                              </button>
                            </form>
                          <?php else: ?>
                            <form action="saque-comprovante-upload.php?id=<?php echo $saque['id']; ?>&cupom_id=<?php echo $cupom_id; ?>" method="post" enctype="multipart/form-data" class="d-flex gap-2 align-items-center">
                              <input type="file" name="comprovante" accept="application/pdf" required class="form-control form-control-sm" style="max-width:220px">
                              <button class="btn btn-sm btn-primary">
                                <i class="fas fa-paperclip me-1"></i> Anexar PDF
                              </button>
                            </form>
                          <?php endif; ?>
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

          <!-- Cards (apenas < md) -->
          <div class="d-md-none">
            <?php foreach ($saques as $saque): ?>
              <div class="card mb-3">
                <div class="card-body">
                  <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                      <div class="small text-muted">Data</div>
                      <div class="fw-semibold"><?php echo $saque['data_formatada']; ?></div>
                    </div>
                    <div>
                      <?php if ($saque['status'] == 'pendente'): ?>
                        <span class="badge bg-warning">Pendente</span>
                      <?php elseif ($saque['status'] == 'aprovado'): ?>
                        <span class="badge bg-success">Aprovado</span>
                      <?php else: ?>
                        <span class="badge bg-danger">Rejeitado</span>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="mb-3">
                    <div class="small text-muted">Valor</div>
                    <div class="h6 mb-0">R$ <?php echo number_format($saque['valor'], 2, ',', '.'); ?></div>
                  </div>

                  <!-- Ações -->
                  <?php if ($saque['status'] == 'pendente'): ?>
                    <div class="d-flex gap-2">
                      <a href="saque-aprovar.php?id=<?php echo $saque['id']; ?>" class="btn btn-success w-50" onclick="return confirm('Confirmar aprovação do saque?')">
                        <i class="fas fa-check me-1"></i> Aprovar
                      </a>
                      <a href="saque-rejeitar.php?id=<?php echo $saque['id']; ?>" class="btn btn-danger w-50" onclick="return confirm('Confirmar rejeição do saque?')">
                        <i class="fas fa-times me-1"></i> Rejeitar
                      </a>
                    </div>
                  <?php elseif ($saque['status'] == 'aprovado'): ?>
                    <div class="d-flex flex-column gap-2">
                      <?php if (!empty($saque['comprovante_pdf'])): ?>
                        <a href="<?php echo htmlspecialchars($saque['comprovante_pdf']); ?>" target="_blank" class="btn btn-outline-primary">
                          <i class="fas fa-file-pdf me-1"></i> Baixar comprovante
                        </a>
                        <form action="saque-comprovante-upload.php?id=<?php echo $saque['id']; ?>&cupom_id=<?php echo $cupom_id; ?>" method="post" enctype="multipart/form-data" class="d-flex gap-2">
                          <input type="file" name="comprovante" accept="application/pdf" required class="form-control form-control-sm">
                          <button class="btn btn-secondary btn-sm">
                            <i class="fas fa-upload me-1"></i> Substituir
                          </button>
                        </form>
                      <?php else: ?>
                        <form action="saque-comprovante-upload.php?id=<?php echo $saque['id']; ?>&cupom_id=<?php echo $cupom_id; ?>" method="post" enctype="multipart/form-data" class="d-flex gap-2">
                          <input type="file" name="comprovante" accept="application/pdf" required class="form-control form-control-sm">
                          <button class="btn btn-primary btn-sm">
                            <i class="fas fa-paperclip me-1"></i> Anexar PDF
                          </button>
                        </form>
                      <?php endif; ?>
                    </div>
                  <?php else: ?>
                    <span class="text-muted">-</span>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

        <?php endif; ?>

      </div>
    </div>
  </div>
</div>

<!-- HISTÓRICO DE VENDAS (FULL WIDTH, EM BAIXO) -->
<!-- HISTÓRICO DE VENDAS (RESPONSIVO) -->
<div class="row">
  <div class="col-12 mb-4">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h5>Histórico de Vendas</h5>
      </div>
      <div class="card-body">

        <?php if (empty($vendas)): ?>
          <div class="text-center py-4">
            <i class="fas fa-shopping-cart text-muted mb-3" style="font-size: 3rem;"></i>
            <p class="mb-0">Nenhuma venda registrada para este cupom.</p>
          </div>
        <?php else: ?>

          <!-- Tabela (>= md) -->
          <div class="table-responsive d-none d-md-block">
            <table class="table">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Data</th>
                  <th>Valor</th>
                  <th>Comissão (20%)</th>
                  <th>Detalhes</th>
                  <th>Status</th>
                  <th>Ações</th>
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
                      <?php if (!empty($venda['detalhes'])): ?>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="tooltip" title="<?php echo htmlspecialchars($venda['detalhes']); ?>">
                          <i class="fas fa-info-circle"></i>
                        </button>
                      <?php else: ?>
                        <span class="text-muted">-</span>
                      <?php endif; ?>
                    </td>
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
                      <?php if ($venda['status'] == 'pendente'): ?>
                        <div class="btn-group btn-group-sm">
                          <a href="venda-aprovar.php?id=<?php echo $venda['id']; ?>" class="btn btn-success" onclick="return confirm('Aprovar esta venda?')">
                            <i class="fas fa-check"></i>
                          </a>
                          <a href="venda-rejeitar.php?id=<?php echo $venda['id']; ?>" class="btn btn-danger" onclick="return confirm('Rejeitar esta venda?')">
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

          <!-- Cards (< md) -->
          <div class="d-md-none">
            <?php foreach ($vendas as $venda): ?>
              <div class="card mb-3">
                <div class="card-body">
                  <div class="d-flex justify-content-between align-items-start mb-2">
                    <div>
                      <div class="small text-muted">ID</div>
                      <div class="fw-semibold">#<?php echo $venda['id']; ?></div>
                    </div>
                    <div>
                      <?php if ($venda['status'] == 'pendente'): ?>
                        <span class="badge bg-warning">Pendente</span>
                      <?php elseif ($venda['status'] == 'aprovado'): ?>
                        <span class="badge bg-success">Aprovado</span>
                      <?php else: ?>
                        <span class="badge bg-danger">Rejeitado</span>
                      <?php endif; ?>
                    </div>
                  </div>

                  <div class="mb-2">
                    <div class="small text-muted">Data</div>
                    <div class="fw-semibold"><?php echo $venda['data_formatada']; ?></div>
                  </div>

                  <div class="row g-2 mb-2">
                    <div class="col-6">
                      <div class="small text-muted">Valor</div>
                      <div class="h6 mb-0">R$ <?php echo number_format($venda['valor_venda'], 2, ',', '.'); ?></div>
                    </div>
                    <div class="col-6">
                      <div class="small text-muted">Comissão (20%)</div>
                      <div class="h6 mb-0">R$ <?php echo number_format($venda['valor_venda'] * 0.2, 2, ',', '.'); ?></div>
                    </div>
                  </div>

                  <div class="mb-3">
                    <div class="small text-muted">Detalhes</div>
                    <?php if (!empty($venda['detalhes'])): ?>
                      <div class="text-break"><?php echo nl2br(htmlspecialchars($venda['detalhes'])); ?></div>
                    <?php else: ?>
                      <span class="text-muted">-</span>
                    <?php endif; ?>
                  </div>

                  <?php if ($venda['status'] == 'pendente'): ?>
                    <div class="d-flex gap-2">
                      <a href="venda-aprovar.php?id=<?php echo $venda['id']; ?>" class="btn btn-success w-50" onclick="return confirm('Aprovar esta venda?')">
                        <i class="fas fa-check me-1"></i> Aprovar
                      </a>
                      <a href="venda-rejeitar.php?id=<?php echo $venda['id']; ?>" class="btn btn-danger w-50" onclick="return confirm('Rejeitar esta venda?')">
                        <i class="fas fa-times me-1"></i> Rejeitar
                      </a>
                    </div>
                  <?php else: ?>
                    <span class="text-muted">-</span>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

        <?php endif; ?>

      </div>
    </div>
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
            <form method="post" action="">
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


<script>
    // Formatação de valor monetário
    document.addEventListener('DOMContentLoaded', function() {
        const valorInput = document.getElementById('valor_venda');
        if (valorInput) {
            valorInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                value = (parseInt(value) / 100).toFixed(2);
                e.target.value = value.replace('.', ',');
            });
        }

        // Inicializar tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function(tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });
    });
</script>

<?php require_once 'includes/footer.php'; ?>
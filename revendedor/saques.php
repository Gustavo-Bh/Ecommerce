<?php require_once 'includes/header.php'; ?>

<?php
// Obter dados do revendedor
$cupom_id = $_SESSION['revendedor_id'];

// Verificar se o formulário foi enviado
$mensagem = '';
$tipo_mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['solicitar_saque'])) {
    $valor_solicitado = isset($_POST['valor']) ? str_replace(',', '.', $_POST['valor']) : 0;
    $valor_solicitado = floatval($valor_solicitado);
    
    // Verificar se o valor é válido
    if ($valor_solicitado <= 0) {
        $mensagem = 'O valor solicitado deve ser maior que zero.';
        $tipo_mensagem = 'danger';
    } else {
        // Verificar se tem saldo disponível (apenas de vendas aprovadas)
        $stmt = $pdo->prepare("
            SELECT 
                (SELECT SUM(valor_venda) * 0.2 FROM vendas_cupom WHERE cupom_id = :cupom_id AND status = 'aprovado') as comissao_total,
                (SELECT COUNT(*) FROM vendas_cupom WHERE cupom_id = :cupom_id AND status = 'aprovado') as total_vendas,
                (SELECT SUM(valor) FROM saques WHERE cupom_id = :cupom_id AND status = 'aprovado') as total_sacado
        ");
        $stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
        $stmt->execute();
        $dados = $stmt->fetch(PDO::FETCH_ASSOC);
        
        $comissao_total = $dados['comissao_total'] ?? 0;
        $total_vendas = $dados['total_vendas'] ?? 0;
        $total_sacado = $dados['total_sacado'] ?? 0;
        
        $saldo_disponivel = $comissao_total - $total_sacado;
        
        // Verificar se tem pelo menos 3 vendas aprovadas
        if ($total_vendas < 3) {
            $mensagem = 'Você precisa ter pelo menos 3 vendas aprovadas para solicitar um saque.';
            $tipo_mensagem = 'danger';
        }
        // Verificar se tem saldo suficiente
        else if ($valor_solicitado > $saldo_disponivel) {
            $mensagem = 'O valor solicitado é maior que o saldo disponível.';
            $tipo_mensagem = 'danger';
        } else {
            // Inserir solicitação de saque
            $stmt = $pdo->prepare("
                INSERT INTO saques (cupom_id, valor, data_solicitacao, status) 
                VALUES (:cupom_id, :valor, NOW(), 'pendente')
            ");
            $stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
            $stmt->bindParam(':valor', $valor_solicitado, PDO::PARAM_STR);
            
            if ($stmt->execute()) {
               
try {
    // Para Windows/XAMPP: evita "Unable to create the local key"
    if (stripos(PHP_OS_FAMILY ?? php_uname('s'), 'Windows') !== false && !getenv('OPENSSL_CONF')) {
        @putenv('OPENSSL_CONF=C:\xampp\apache\bin\openssl.cnf');
    }

    // logger simples (grava em ../admin/push_saque.log)
    $pushLogFile = __DIR__ . '/../admin/push_saque.log';
    $log = function(string $msg) use ($pushLogFile) {
        @file_put_contents($pushLogFile, '['.date('Y-m-d H:i:s')."] $msg\n", FILE_APPEND);
    };

    // 0) Preparar dados do revendedor
    if (!isset($revendedor) || !is_array($revendedor)) {
        $q = $pdo->prepare("SELECT nome_do_dono, codigo FROM revendedores WHERE cupom_id = :cupom_id LIMIT 1");
        $q->execute([':cupom_id' => $cupom_id]);
        $revendedor = $q->fetch(PDO::FETCH_ASSOC);
        if (!$revendedor) {
            $q2 = $pdo->prepare("SELECT proprietario AS nome_do_dono, codigo FROM cupons WHERE id = :cupom_id LIMIT 1");
            $q2->execute([':cupom_id' => $cupom_id]);
            $revendedor = $q2->fetch(PDO::FETCH_ASSOC) ?: [];
        }
    }

    // 1) Tentar carregar o helper oficial (em ../admin/)
    $helperOk = false;
    $vapidOk  = false;
    $helperPath1 = __DIR__ . '/../admin/send-push.php';
    $helperPath2 = __DIR__ . '/../admin/send-push (1).php';
    if (is_file($helperPath1) || is_file($helperPath2)) {
        require_once (is_file($helperPath1) ? $helperPath1 : $helperPath2);
        $helperOk = function_exists('buildPayload') && function_exists('sendPushToAdmins');
        $vapidOk  = isset($vapid); // definido no helper
        $log('helper='.($helperOk?'ok':'fail').' vapid='.($vapidOk?'ok':'fail').' file='.(is_file($helperPath1)?'send-push.php':'send-push (1).php'));
    } else {
        $log('helper not found (../admin/send-push*.php)');
    }

    // 2) Montar payload
    $payload = [
        'title' => 'Solicitação de saque',
        'body'  => sprintf(
            'Saque solicitado por %s%s no valor de R$ %s.',
            $revendedor['nome_do_dono'] ?? 'Revendedor',
            !empty($revendedor['codigo']) ? ' (#' . $revendedor['codigo'] . ')' : '',
            number_format((float)$valor_solicitado, 2, ',', '.')
        ),
        // OBS: o SW que recebe está em /admin/; se o ícone existir em /admin/icon-192.png, pode usar './icon-192.png'
        'icon'  => '../icon-192.png',
        'url'   => './dashboard.php?aba=saques&status=pendente',
    ];
    if ($helperOk && function_exists('buildPayload')) {
        $payload = buildPayload([
            'tipo'       => 'saque',
            'rev_nome'   => $revendedor['nome_do_dono'] ?? 'Revendedor',
            'rev_codigo' => $revendedor['codigo']       ?? '',
            'valor'      => $valor_solicitado,
            'url'        => './dashboard.php?aba=saques&status=pendente',
        ]);
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

    // 3) Buscar inscrições de ADMIN (com fallback sem JOIN)
    $subs = [];
    $sqls = [
        "SELECT s.endpoint, s.p256dh, s.auth
         FROM admin_push_subscriptions s
         JOIN administradores a ON a.id = s.admin_id
         WHERE a.ativo = 1",
        "SELECT s.endpoint, s.p256dh, s.auth
         FROM admin_push_subscriptions s
         JOIN administradores a ON a.id = s.admin_id",
        "SELECT endpoint, p256dh, auth FROM admin_push_subscriptions",
    ];
    foreach ($sqls as $sqlTry) {
        try {
            $tmp = $pdo->query($sqlTry)->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($tmp)) { $subs = $tmp; break; }
        } catch (\Throwable $e) {
            $log('fallback SQL: '.$e->getMessage());
        }
    }
    $log('subs_encontradas='.count($subs));
    if (!$subs) { /* sem inscrições, não há o que enviar */ }

    if ($subs) {
        // 4) Preparar WebPush
        if (!$vapidOk) {
            // garanta o MESMO par do “pedido-aprovar”
            $vapid = [
              'VAPID' => [
                'subject'    => 'mailto:suporte@seusite.com',
                'publicKey'  => 'BNHupN3ZWkX1pRbWmmFbHmKeJr_exfkirkUIJUi6Iq8XAVihBahsCwARFLDBt6xo5tlWUkvYDqrlhbobq_wHa6s',
                'privateKey' => '0Y2-ILas03bmUyAhxP7sbcqqnP8GbJFmYY5hURyjztM',
              ],
            ];
        }

        // se o helper não foi carregado, precisamos do autoload aqui:
        if (!$helperOk) {
            @require_once __DIR__ . '/../vendor/autoload.php';
        }

        $webPush = new \Minishlink\WebPush\WebPush($vapid);
        $opts = ['TTL' => 60, 'urgency' => 'normal'];

        foreach ($subs as $r) {
            $webPush->queueNotification(
                \Minishlink\WebPush\Subscription::create([
                    'endpoint' => $r['endpoint'],
                    'keys'     => ['p256dh' => $r['p256dh'], 'auth' => $r['auth']],
                ]),
                $json,
                $opts
            );
        }

        $ok=0; $fail=0; $rem=0;
        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $ok++;
            } else {
                $fail++;
                $reason = $report->getReason();
                $endpoint = (string)$report->getRequest()->getUri();
                $log("fail endpoint=$endpoint reason=$reason");
                if (strpos($reason, '404') !== false || strpos($reason, '410') !== false) {
                    $del = $pdo->prepare('DELETE FROM admin_push_subscriptions WHERE endpoint=?');
                    $del->execute([$endpoint]);
                    $rem++;
                }
            }
        }
        $log("resultado ok=$ok fail=$fail removidos=$rem");
    } else {
        $log('nenhuma inscricao ativa para ADMIN');
    }
} catch (\Throwable $e) {
    // não interrompe o fluxo do usuário
    @file_put_contents(__DIR__ . '/../admin/push_saque.log', '['.date('Y-m-d H:i:s').'] EXC '. $e->getMessage()."\n", FILE_APPEND);
}

// =================================================================


                // =================================================================

                // Gerar mensagem para WhatsApp
                $saque_id = $pdo->lastInsertId();
                $mensagem_whatsapp = "Olá! Sou " . ($revendedor['nome_do_dono'] ?? 'Revendedor') . " e gostaria de solicitar um saque de R$ " . number_format($valor_solicitado, 2, ',', '.') . " referente às comissões do meu cupom " . ($revendedor['codigo'] ?? '') . ". ID do saque: #" . $saque_id;
                
                $mensagem = 'Solicitação de saque enviada com sucesso! Você será redirecionado para o WhatsApp para confirmar sua solicitação.';
                $tipo_mensagem = 'success';
                
                // Redirecionar para WhatsApp
                $telefone = "553189857404"; // Número da loja
                $whatsapp_url = "https://api.whatsapp.com/send?phone=" . $telefone . "&text=" . urlencode($mensagem_whatsapp);
                
                echo "<script>
                    setTimeout(function() {
                        window.open('" . $whatsapp_url . "', '_blank');
                    }, 1500);
                </script>";
            } else {
                $mensagem = 'Erro ao solicitar saque. Tente novamente.';
                $tipo_mensagem = 'danger';
            }
        }
    }
}

// Obter histórico de saques
$stmt = $pdo->prepare("
    SELECT *, DATE_FORMAT(data_solicitacao, '%d/%m/%Y') as data_formatada 
    FROM saques 
    WHERE cupom_id = :cupom_id 
    ORDER BY data_solicitacao DESC
");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$saques = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Obter saldo disponível (apenas de vendas aprovadas)
$stmt = $pdo->prepare("
    SELECT 
        (SELECT SUM(valor_venda) * 0.2 FROM vendas_cupom WHERE cupom_id = :cupom_id AND status = 'aprovado') as comissao_total,
        (SELECT COUNT(*) FROM vendas_cupom WHERE cupom_id = :cupom_id AND status = 'aprovado') as total_vendas,
        (SELECT SUM(valor) FROM saques WHERE cupom_id = :cupom_id AND status = 'aprovado') as total_sacado
");
$stmt->bindParam(':cupom_id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$dados = $stmt->fetch(PDO::FETCH_ASSOC);

$comissao_total = $dados['comissao_total'] ?? 0;
$total_vendas = $dados['total_vendas'] ?? 0;
$total_sacado = $dados['total_sacado'] ?? 0;

$saldo_disponivel = $comissao_total - $total_sacado;
if ($saldo_disponivel < 0) $saldo_disponivel = 0;

$pode_sacar = $total_vendas >= 3;
?>

<div class="page-header">
    <h1>Solicitar Saque</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Solicitar Saque</li>
        </ol>
    </nav>
</div>

<?php if (!empty($mensagem)): ?>
    <div class="alert alert-<?php echo $tipo_mensagem; ?> alert-dismissible fade show" role="alert">
        <?php echo $mensagem; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5>Solicitar Saque</h5>
            </div>
            <div class="card-body">
                <div class="mb-4">
                    <h6>Saldo Disponível</h6>
                    <h3 class="text-purple">R$ <?php echo number_format($saldo_disponivel, 2, ',', '.'); ?></h3>
                    
                    <?php if (!$pode_sacar): ?>
                        <div class="alert alert-warning mt-3">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Você precisa ter pelo menos 3 vendas aprovadas para solicitar um saque.
                            <br>
                            Vendas aprovadas atuais: <?php echo $total_vendas; ?>/3
                        </div>
                    <?php endif; ?>
                </div>
                
                <form method="post" action="">
                    <div class="mb-3">
                        <label for="valor" class="form-label">Valor do Saque</label>
                        <div class="input-group">
                            <span class="input-group-text">R$</span>
                            <input type="text" class="form-control" id="valor" name="valor" placeholder="0,00" required <?php echo (!$pode_sacar || $saldo_disponivel <= 0) ? 'disabled' : ''; ?>>
                        </div>
                        <div class="form-text">Informe o valor que deseja sacar.</div>
                    </div>
                    
                    <button type="submit" name="solicitar_saque" class="btn btn-purple" <?php echo (!$pode_sacar || $saldo_disponivel <= 0) ? 'disabled' : ''; ?>>
                        <i class="fas fa-money-bill-wave me-2"></i> Solicitar Saque
                    </button>
                </form>
                
                <div class="mt-4">
                    <h6>Como funciona?</h6>
                    <ol class="small">
                        <li>Você precisa ter pelo menos 3 vendas aprovadas para solicitar um saque.</li>
                        <li>Sua comissão é de 20% sobre o valor de cada venda aprovada com seu cupom.</li>
                        <li>Ao solicitar o saque, você será redirecionado para o WhatsApp para confirmar sua solicitação.</li>
                        <li>Após a aprovação, o valor será transferido para sua conta bancária cadastrada.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5>Histórico de Saques</h5>
            </div>
            <div class="card-body">
                <?php if (empty($saques)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-money-bill-wave text-muted mb-3" style="font-size: 3rem;"></i>
                        <p class="mb-0">Você ainda não solicitou nenhum saque.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Data</th>
                                    <th>Valor</th>
                                    <th>Status</th>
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
                                            <?php elseif ($saque['status'] == 'rejeitado'): ?>
                                                <span class="badge bg-danger">Rejeitado</span>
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
    </div>
</div>

<script>
    // Formatação de valor monetário
    document.addEventListener('DOMContentLoaded', function() {
        const valorInput = document.getElementById('valor');
        if (valorInput) {
            valorInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                value = (parseInt(value) / 100).toFixed(2);
                e.target.value = value.replace('.', ',');
            });
        }
    });
</script>

<?php require_once 'includes/footer.php'; ?>

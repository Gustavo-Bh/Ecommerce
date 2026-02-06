<?php require_once 'includes/header.php'; ?>

<?php
// Obter dados do revendedor
$cupom_id = $_SESSION['revendedor_id'];

// Buscar dados do cupom/revendedor
$stmt = $pdo->prepare("SELECT * FROM cupons WHERE id = :id");
$stmt->bindParam(':id', $cupom_id, PDO::PARAM_INT);
$stmt->execute();
$revendedor = $stmt->fetch(PDO::FETCH_ASSOC);

// Verificar se o formulário foi enviado
$mensagem = '';
$tipo_mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Atualizar WhatsApp
    if (isset($_POST['atualizar_whatsapp'])) {
        $whatsapp = isset($_POST['whatsapp']) ? trim($_POST['whatsapp']) : '';
        
        // Remover caracteres não numéricos
        $whatsapp_limpo = preg_replace('/\D/', '', $whatsapp);
        
        // Verificar se o número tem pelo menos 10 dígitos
        if (strlen($whatsapp_limpo) < 10) {
            $mensagem = 'O número de WhatsApp deve ter pelo menos 10 dígitos.';
            $tipo_mensagem = 'danger';
        } else {
            // Atualizar no banco de dados
            $stmt = $pdo->prepare("UPDATE Cupons SET whatsapp = :whatsapp WHERE id = :id");
            $stmt->bindParam(':whatsapp', $whatsapp, PDO::PARAM_STR);
            $stmt->bindParam(':id', $cupom_id, PDO::PARAM_INT);
            
            if ($stmt->execute()) {
                $mensagem = 'Número de WhatsApp atualizado com sucesso!';
                $tipo_mensagem = 'success';
                
                // Atualizar dados do revendedor na página
                $revendedor['whatsapp'] = $whatsapp;
            } else {
                $mensagem = 'Erro ao atualizar o número de WhatsApp. Tente novamente.';
                $tipo_mensagem = 'danger';
            }
        }
    }
    
    // Alterar senha
    if (isset($_POST['alterar_senha'])) {
        $senha_atual = isset($_POST['senha_atual']) ? $_POST['senha_atual'] : '';
        $nova_senha = isset($_POST['nova_senha']) ? $_POST['nova_senha'] : '';
        $confirmar_senha = isset($_POST['confirmar_senha']) ? $_POST['confirmar_senha'] : '';
        
        // Verificar se a senha atual está correta
        if (!password_verify($senha_atual, $revendedor['senha'])) {
            $mensagem = 'A senha atual está incorreta.';
            $tipo_mensagem = 'danger';
        }
        // Verificar se a nova senha tem pelo menos 6 caracteres
        elseif (strlen($nova_senha) < 6) {
            $mensagem = 'A nova senha deve ter pelo menos 6 caracteres.';
            $tipo_mensagem = 'danger';
        }
        // Verificar se as senhas coincidem
        elseif ($nova_senha !== $confirmar_senha) {
            $mensagem = 'A nova senha e a confirmação não coincidem.';
            $tipo_mensagem = 'danger';
        } else {
            // Hash da nova senha
            $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
            
            // Atualizar no banco de dados
            $stmt = $pdo->prepare("UPDATE Cupons SET senha = :senha WHERE id = :id");
            $stmt->bindParam(':senha', $senha_hash, PDO::PARAM_STR);
            $stmt->bindParam(':id', $cupom_id, PDO::PARAM_INT);
            
            if ($stmt->execute()) {
                $mensagem = 'Senha alterada com sucesso!';
                $tipo_mensagem = 'success';
            } else {
                $mensagem = 'Erro ao alterar a senha. Tente novamente.';
                $tipo_mensagem = 'danger';
            }
        }
    }
}
?>

<div class="page-header">
    <h1>Meu Perfil</h1>
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
            <li class="breadcrumb-item active" aria-current="page">Meu Perfil</li>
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
                <h5>Informações Pessoais</h5>
            </div>
            <div class="card-body">
                <div class="mb-4">
                    <h6>Dados do Revendedor</h6>
                    <p><strong>Nome:</strong> <?php echo $revendedor['nome_do_dono']; ?></p>
                    <p><strong>Usuário:</strong> <?php echo $revendedor['nome_user']; ?></p>
                  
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
                
                <div class="mb-4">
                    <h6>Atualizar WhatsApp</h6>
                    <form method="post" action="">
                        <div class="mb-3">
                            <label for="whatsapp" class="form-label">Número de WhatsApp</label>
                            <input type="text" class="form-control" id="whatsapp" name="whatsapp" value="<?php echo $revendedor['whatsapp']; ?>" placeholder="(00) 00000-0000">
                            <div class="form-text">Este número será usado para contato e pagamentos.</div>
                        </div>
                        
                        <button type="submit" name="atualizar_whatsapp" class="btn btn-purple">
                            <i class="fab fa-whatsapp me-2"></i> Atualizar WhatsApp
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-md-6 mb-4">
        <div class="card">
            <div class="card-header">
                <h5>Segurança</h5>
            </div>
            <div class="card-body">
                <div class="mb-4">
                    <h6>Alterar Senha</h6>
                    <form method="post" action="">
                        <div class="mb-3">
                            <label for="senha_atual" class="form-label">Senha Atual</label>
                            <input type="password" class="form-control" id="senha_atual" name="senha_atual" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="nova_senha" class="form-label">Nova Senha</label>
                            <input type="password" class="form-control" id="nova_senha" name="nova_senha" required>
                            <div class="form-text">A senha deve ter pelo menos 6 caracteres.</div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="confirmar_senha" class="form-label">Confirmar Nova Senha</label>
                            <input type="password" class="form-control" id="confirmar_senha" name="confirmar_senha" required>
                        </div>
                        
                        <button type="submit" name="alterar_senha" class="btn btn-purple">
                            <i class="fas fa-lock me-2"></i> Alterar Senha
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Formatação de WhatsApp
    document.addEventListener('DOMContentLoaded', function() {
        const whatsappInput = document.getElementById('whatsapp');
        if (whatsappInput) {
            whatsappInput.addEventListener('input', function(e) {
                let value = e.target.value.replace(/\D/g, '');
                
                if (value.length > 11) {
                    value = value.substring(0, 11);
                }
                
                if (value.length > 7) {
                    value = value.substring(0, 7) + '-' + value.substring(7);
                }
                
                if (value.length > 2) {
                    value = '(' + value.substring(0, 2) + ') ' + value.substring(2);
                }
                
                e.target.value = value;
            });
        }
    });
    function copiarLinkCupomPerfil(){
  const input = document.getElementById('linkCupomPerfil');
  if (!input) return;

  const texto = (input.value || '').trim();
  const btn   = input.nextElementSibling; // o <button> da input-group

  const feedback = (ok) => {
    if (!btn) return;
    const old = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = ok ? '<i class="fas fa-check"></i> Copiado!' : '<i class="fas fa-exclamation-triangle"></i> Falhou';
    setTimeout(()=>{ btn.disabled = false; btn.innerHTML = old; }, 1500);
  };

  // Clipboard API (moderna)
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(texto)
      .then(()=> feedback(true))
      .catch(()=> fallbackCopy());
  } else {
    fallbackCopy();
  }

  function fallbackCopy(){
    // iOS/Safari às vezes não copia em input readonly; remove, copia e restaura
    const wasReadonly = input.hasAttribute('readonly');
    if (wasReadonly) input.removeAttribute('readonly');

    // tenta selecionar o próprio input
    input.focus();
    input.select();
    input.setSelectionRange(0, 99999);

    let ok = false;
    try { ok = document.execCommand('copy'); } catch(_) { ok = false; }

    // se ainda não deu, cria um textarea temporário
    if (!ok) {
      const ta = document.createElement('textarea');
      ta.value = texto;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.focus(); ta.select();
      try { ok = document.execCommand('copy'); } catch(_) { ok = false; }
      ta.remove();
    }

    if (wasReadonly) input.setAttribute('readonly','');
    input.blur();
    feedback(ok);
  }
}
</script>

<?php require_once 'includes/footer.php'; ?>
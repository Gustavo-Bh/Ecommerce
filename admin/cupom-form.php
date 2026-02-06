<?php require_once 'includes/header.php'; ?>

<?php
// Verificar se é edição ou cadastro
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$cupom = null;

if ($id > 0) {
    // Buscar dados do cupom
    $stmt = $pdo->prepare("SELECT * FROM cupons WHERE id = :id");
    $stmt->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $cupom = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Título da página
$titulo_pagina = $id > 0 ? "Editar Cupom" : "Novo Cupom";
?>

<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1><?php echo $titulo_pagina; ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="cupons.php">Cupons</a></li>
                <li class="breadcrumb-item active" aria-current="page"><?php echo $titulo_pagina; ?></li>
            </ol>
        </nav>
    </div>
    <div>
        <a href="cupons.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i> Voltar
        </a>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h5><?php echo $titulo_pagina; ?></h5>
    </div>
    <div class="card-body">
        <form action="cupom-salvar.php" method="post" id="formCupom">
            <input type="hidden" name="id" value="<?php echo $id; ?>">

            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="codigo" class="form-label">Código do Cupom *</label>
                        <input type="text" class="form-control" id="codigo" name="codigo" value="<?php echo $cupom ? $cupom['codigo'] : ''; ?>" required>
                        <div class="form-text">Código que será utilizado pelos clientes (ex: AMORA20)</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="valor" class="form-label">Valor do Desconto (%) <small class="text-light">Opicional</small></label>
                        <input type="number" class="form-control" id="valor" name="valor" value="<?php echo $cupom ? $cupom['valor'] : '5'; ?>" max="100" min="0" step="0.01">
                        <div class="form-text">Percentual de desconto que será aplicado</div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="nome_do_dono" class="form-label">Nome do Revendedor *</label>
                        <input type="text" class="form-control" id="nome_do_dono" name="nome_do_dono" value="<?php echo $cupom ? $cupom['nome_do_dono'] : ''; ?>" required>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="whatsapp" class="form-label">WhatsApp do Revendedor</label>
                        <input type="text" class="form-control" id="whatsapp" name="whatsapp" value="<?php echo $cupom ? $cupom['whatsapp'] : ''; ?>" placeholder="(00) 00000-0000">
                        <div class="form-text">Número de WhatsApp para contato com o revendedor</div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="nome_user" class="form-label">Usuário de Login *</label>
                        <input type="text" class="form-control" id="nome_user" name="nome_user" value="<?php echo $cupom ? $cupom['nome_user'] : ''; ?>" required>
                        <div class="form-text">Nome de usuário para acesso à área do revendedor</div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="senha" class="form-label"><?php echo $id > 0 ? 'Nova Senha (deixe em branco para manter a atual)' : 'Senha *'; ?></label>
                        <input type="password" class="form-control" id="senha" name="senha" <?php echo $id == 0 ? 'required' : ''; ?>>
                        <div class="form-text">Senha para acesso à área do revendedor</div>
                    </div>
                </div>
            </div>

            <div class="row">

                <div class="col-md-6">
                    <div class="mb-3">
                        <label for="data_validade" class="form-label">Data de Validade</label>
                        <input type="date" class="form-control" id="data_validade" name="data_validade" value="<?php echo $cupom && $cupom['data_validade'] ? date('Y-m-d', strtotime($cupom['data_validade'])) : ''; ?>">
                        <div class="form-text">Opcional. Data limite para uso do cupom.</div>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="descricao" class="form-label">Descrição</label>
                    <textarea class="form-control" id="descricao" name="descricao" rows="3"><?php echo $cupom ? $cupom['descricao'] : ''; ?></textarea>
                    <div class="form-text">Opcional. Informações adicionais sobre o cupom.</div>
                </div>
            </div>





            <div class="mb-3">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="ativo" name="ativo" value="1" <?php echo (!$cupom || $cupom['ativo']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="ativo">Revendedor Ativo</label>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="button" class="btn btn-outline-secondary me-2" onclick="window.location.href='cupons.php'">Cancelar</button>
                <button type="submit" class="btn btn-purple">Salvar Revendedor</button>
            </div>
        </form>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Gerar código aleatório para novos cupons
        const btnGerarCodigo = document.createElement('button');
        btnGerarCodigo.type = 'button';
        btnGerarCodigo.className = 'btn btn-sm btn-outline-secondary ms-2';
        btnGerarCodigo.innerHTML = '<i class="fas fa-random"></i> Gerar Código';
        btnGerarCodigo.onclick = function() {
            const caracteres = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            let codigo = '';
            for (let i = 0; i < 8; i++) {
                codigo += caracteres.charAt(Math.floor(Math.random() * caracteres.length));
            }
            document.getElementById('codigo').value = codigo;
        };

        // Adicionar botão após o campo de código
        const codigoInput = document.getElementById('codigo');
        if (codigoInput && <?php echo $id; ?> === 0) {
            codigoInput.parentNode.appendChild(btnGerarCodigo);
        }

        // Máscara para o campo de WhatsApp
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
</script>

<?php require_once 'includes/footer.php'; ?>
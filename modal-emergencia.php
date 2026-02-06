<?php
// Este arquivo deve ser incluído no final do seu carrinho.php, antes do fechamento da tag </body>
?>

<!-- Modal de Emergência para Endereço -->
<div class="modal fade" id="modalEmergencia" tabindex="-1" aria-labelledby="modalEmergenciaLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="modalEmergenciaLabel">Informações de Entrega</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <form id="formEmergencia" action="process-order.php" method="post">
          <input type="hidden" name="acao" value="salvar_endereco">
          
          <div class="mb-3">
            <label for="nome_emergencia" class="form-label">Nome Completo</label>
            <input type="text" class="form-control" id="nome_emergencia" name="nome" required>
          </div>
          
          <div class="mb-3">
            <label for="telefone_emergencia" class="form-label">Telefone</label>
            <input type="text" class="form-control" id="telefone_emergencia" name="telefone" required>
          </div>
          
          <div class="mb-3">
            <label for="cep_emergencia" class="form-label">CEP</label>
            <input type="text" class="form-control" id="cep_emergencia" name="cep" required>
          </div>
          
          <div class="row mb-3">
            <div class="col-8">
              <label for="rua_emergencia" class="form-label">Rua</label>
              <input type="text" class="form-control" id="rua_emergencia" name="rua" required>
            </div>
            <div class="col-4">
              <label for="numero_emergencia" class="form-label">Número</label>
              <input type="text" class="form-control" id="numero_emergencia" name="numero" required>
            </div>
          </div>
          
          <div class="mb-3">
            <label for="complemento_emergencia" class="form-label">Complemento (opcional)</label>
            <input type="text" class="form-control" id="complemento_emergencia" name="complemento">
          </div>
          
          <div class="mb-3">
            <label for="bairro_emergencia" class="form-label">Bairro</label>
            <input type="text" class="form-control" id="bairro_emergencia" name="bairro" required>
          </div>
          
          <div class="row mb-3">
            <div class="col-8">
              <label for="cidade_emergencia" class="form-label">Cidade</label>
              <input type="text" class="form-control" id="cidade_emergencia" name="cidade" required>
            </div>
            <div class="col-4">
              <label for="estado_emergencia" class="form-label">Estado</label>
              <input type="text" class="form-control" id="estado_emergencia" name="estado" required>
            </div>
          </div>
          
          <div class="d-grid gap-2">
            <button type="submit" class="btn btn-primary">Salvar Informações</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Botão de Emergência -->
<div style="position: fixed; bottom: 20px; right: 20px; z-index: 9999;">
  <button id="btnEmergencia" class="btn btn-danger btn-lg rounded-circle" style="width: 60px; height: 60px; box-shadow: 0 4px 10px rgba(0,0,0,0.3);">
    <i class="fas fa-user"></i>
  </button>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
  console.log('Script de emergência carregado');
  
  // Verificar se o Bootstrap está disponível
  if (typeof bootstrap === 'undefined') {
    console.error('Bootstrap não está disponível! Carregando fallback...');
    // Fallback para mostrar o modal sem Bootstrap
    document.getElementById('modalEmergencia').style.display = 'block';
  }
  
  // Botão de emergência para abrir o modal
  const btnEmergencia = document.getElementById('btnEmergencia');
  if (btnEmergencia) {
    console.log('Botão de emergência encontrado');
    btnEmergencia.addEventListener('click', function() {
      console.log('Botão de emergência clicado');
      
      try {
        // Tentar abrir com Bootstrap
        const modalEmergencia = new bootstrap.Modal(document.getElementById('modalEmergencia'));
        modalEmergencia.show();
        console.log('Modal aberto via Bootstrap');
      } catch (error) {
        console.error('Erro ao abrir modal via Bootstrap:', error);
        
        // Fallback: abrir manualmente
        const modal = document.getElementById('modalEmergencia');
        modal.style.display = 'block';
        modal.classList.add('show');
        document.body.classList.add('modal-open');
        console.log('Modal aberto via fallback');
      }
    });
  }
  
  // Buscar CEP quando digitado
  const cepInput = document.getElementById('cep_emergencia');
  if (cepInput) {
    cepInput.addEventListener('blur', function() {
      const cep = this.value.replace(/\D/g, '');
      if (cep.length === 8) {
        fetch(`https://viacep.com.br/ws/${cep}/json/`)
          .then(response => response.json())
          .then(data => {
            if (!data.erro) {
              document.getElementById('rua_emergencia').value = data.logradouro;
              document.getElementById('bairro_emergencia').value = data.bairro;
              document.getElementById('cidade_emergencia').value = data.localidade;
              document.getElementById('estado_emergencia').value = data.uf;
              document.getElementById('numero_emergencia').focus();
            }
          })
          .catch(error => console.error('Erro ao buscar CEP:', error));
      }
    });
  }
  
  // Máscara para telefone
  const telefoneInput = document.getElementById('telefone_emergencia');
  if (telefoneInput) {
    telefoneInput.addEventListener('input', function(e) {
      let value = e.target.value.replace(/\D/g, '');
      if (value.length > 0) {
        value = '(' + value;
        if (value.length > 3) {
          value = value.substring(0, 3) + ') ' + value.substring(3);
        }
        if (value.length > 10) {
          value = value.substring(0, 10) + '-' + value.substring(10, 15);
        }
      }
      e.target.value = value;
    });
  }
  
  // Máscara para CEP
  if (cepInput) {
    cepInput.addEventListener('input', function(e) {
      let value = e.target.value.replace(/\D/g, '');
      if (value.length > 5) {
        value = value.substring(0, 5) + '-' + value.substring(5, 8);
      }
      e.target.value = value;
    });
  }
  
  // Formulário de emergência
  const formEmergencia = document.getElementById('formEmergencia');
  if (formEmergencia) {
    formEmergencia.addEventListener('submit', function(e) {
      e.preventDefault();
      
      // Verificar se todos os campos obrigatórios estão preenchidos
      if (!this.checkValidity()) {
        this.reportValidity();
        return;
      }
      
      // Enviar formulário via AJAX
      const formData = new FormData(this);
      
      fetch('process-order.php', {
        method: 'POST',
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          alert('Informações salvas com sucesso!');
          window.location.reload();
        } else {
          alert('Erro ao salvar informações: ' + (data.error || 'Erro desconhecido'));
        }
      })
      .catch(error => {
        console.error('Erro ao enviar formulário:', error);
        alert('Ocorreu um erro ao salvar as informações. Por favor, tente novamente.');
      });
    });
  }
});
</script>

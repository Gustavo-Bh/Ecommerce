// Funções para a área administrativa

// Função para confirmar exclusão
function confirmarExclusao(id, nome) {
    return confirm(`Tem certeza que deseja excluir o produto "${nome}"? Esta ação não pode ser desfeita.`);
}

// Função para pré-visualizar imagens antes do upload
function previewImagens(input) {
    const previewContainer = document.getElementById('preview-container');
    previewContainer.innerHTML = '';
    
    if (input.files) {
        Array.from(input.files).forEach(file => {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                const previewDiv = document.createElement('div');
                previewDiv.className = 'preview-item';
                
                const img = document.createElement('img');
                img.src = e.target.result;
                img.className = 'preview-image';
                
                previewDiv.appendChild(img);
                previewContainer.appendChild(previewDiv);
            }
            
            reader.readAsDataURL(file);
        });
    }
}

// Função para adicionar nova modificação dinamicamente
function adicionarModificacao() {
    const container = document.getElementById('modificacoes-container');
    const template = document.getElementById('template-modificacao').innerHTML;
    const index = document.querySelectorAll('.modification-row').length;
    
    const newMod = template.replace(/{index}/g, index);
    container.insertAdjacentHTML('beforeend', newMod);
    
    // Adicionar evento para remover modificação
    const removeButtons = document.querySelectorAll('.remove-modification');
    removeButtons[removeButtons.length - 1].addEventListener('click', function() {
        this.closest('.modification-row').remove();
    });
}

// Função para remover modificação
function removerModificacao(element) {
    element.closest('.modification-row').remove();
}

// Função para formatar preço
function formatarPreco(input) {
    let value = input.value.replace(/\D/g, '');
    value = (parseInt(value) / 100).toFixed(2);
    input.value = value.replace('.', ',');
}

// Inicializar eventos quando o DOM estiver carregado
document.addEventListener('DOMContentLoaded', function() {
    // Toggle sidebar no mobile
    const toggleBtn = document.getElementById('toggleSidebar');
    const sidebar = document.getElementById('sidebar');
    
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function() {
            sidebar.classList.toggle('show');
        });
    }
    
    // Inicializar tooltips do Bootstrap
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
    
    // Adicionar evento ao botão de adicionar modificação
    const btnAdicionarMod = document.getElementById('adicionar-modificacao');
    if (btnAdicionarMod) {
        btnAdicionarMod.addEventListener('click', adicionarModificacao);
    }
    
    // Adicionar eventos para remover modificações existentes
    const removeButtons = document.querySelectorAll('.remove-modification');
    removeButtons.forEach(btn => {
        btn.addEventListener('click', function() {
            removerModificacao(this);
        });
    });
    
    // Adicionar evento para pré-visualizar imagens
    const inputImagens = document.getElementById('imagens');
    if (inputImagens) {
        inputImagens.addEventListener('change', function() {
            previewImagens(this);
        });
    }
    
    // Adicionar evento para formatar preço
    const inputPreco = document.getElementById('preco');
    if (inputPreco) {
        inputPreco.addEventListener('input', function() {
            formatarPreco(this);
        });
    }

    // Initialize Bootstrap tooltips (ensure Bootstrap is loaded)
    if (typeof bootstrap !== 'undefined') {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        })
    } else {
        console.error('Bootstrap is not loaded. Tooltips will not be initialized.');
    }
});

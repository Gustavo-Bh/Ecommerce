<script>
    // Variáveis para armazenar dados do produto atual
    let currentProductId = null;
    let currentProductData = null;
    let productModifications = [];
    let productColors = [];
    let selectedColor = null;
    let selectedSize = null;
    let selectedModificationId = null;

    // Função para abrir o modal de compra rápida
    function openProductModal(event, productId, productName, productPrice, productCategory, productImage) {
        event.preventDefault();
        event.stopPropagation();

        // Armazenar o ID do produto atual
        currentProductId = productId;

        // Preencher os dados do modal
        document.getElementById('modalProductId').value = productId;
        document.getElementById('modalProductName').textContent = productName;
        document.getElementById('modalProductPrice').textContent = productPrice;
        document.getElementById('modalProductCategory').textContent = productCategory;
        document.getElementById('modalProductImage').src = productImage;
        document.getElementById('modalProductImage').alt = productName;
        document.getElementById('modalViewProductBtn').href = 'produto.php?id=' + productId;

        // Resetar quantidade
        document.getElementById('modalQuantity').value = 1;

        // Buscar as modificações do produto via AJAX
        fetchProductModifications(productId);

        // Abrir o modal
        if (typeof bootstrap !== 'undefined') {
            const productModal = new bootstrap.Modal(document.getElementById('productModal'));
            productModal.show();
        } else {
            // Fallback se o bootstrap não estiver disponível
            const modal = document.getElementById('productModal');
            if (modal) {
                modal.classList.add('show');
                modal.style.display = 'block';
                document.body.classList.add('modal-open');
            }
        }
    }

    // Função para buscar as modificações do produto
    function fetchProductModifications(productId) {
        // Mostrar indicador de carregamento
        document.getElementById('modalColorsContainer').innerHTML = '<div class="text-center w-100"><i class="fas fa-spinner fa-spin"></i> Carregando opções...</div>';
        document.getElementById('modalSizesContainer').innerHTML = '';

        // Fazer requisição AJAX para buscar as modificações
        fetch(`ajax/get-product-modifications.php?produto_id=${productId}`)
            .then(response => response.json())
            .then(data => {
                // Armazenar as modificações
                productModifications = data;
                
                // Extrair cores únicas
                productColors = [...new Set(data.map(mod => mod.cor).filter(cor => cor))];
                
                // Renderizar as cores
                renderColorOptions();
                
                // Se houver cores, selecionar a primeira por padrão
                if (productColors.length > 0) {
                    document.getElementById('modalColorOptions').style.display = 'block';
                    selectColor(productColors[0]);
                } else {
                    document.getElementById('modalColorOptions').style.display = 'none';
                    // Se não houver cores, mostrar todos os tamanhos disponíveis
                    renderSizeOptions(null);
                }
            })
            .catch(error => {
                console.error('Erro ao buscar modificações:', error);
                document.getElementById('modalColorsContainer').innerHTML = '<div class="text-danger">Erro ao carregar opções. Por favor, tente novamente.</div>';
            });
    }

    // Função para renderizar as opções de cor
    function renderColorOptions() {
        const container = document.getElementById('modalColorsContainer');
        container.innerHTML = '';
        
        if (productColors.length === 0) {
            container.innerHTML = '<div class="text-muted">Nenhuma cor disponível</div>';
            return;
        }
        
        productColors.forEach((color, index) => {
            const colorOption = document.createElement('div');
            colorOption.className = 'color-option';
            colorOption.innerHTML = `
                <input type="radio" name="modalColor" id="modalColor-${index}" value="${color}" ${index === 0 ? 'checked' : ''}>
                <label for="modalColor-${index}">${color}</label>
            `;
            container.appendChild(colorOption);
            
            // Adicionar evento de mudança
            const radioInput = colorOption.querySelector('input');
            radioInput.addEventListener('change', () => selectColor(color));
        });
    }

    // Função para selecionar uma cor
    function selectColor(color) {
        selectedColor = color;
        
        // Atualizar a aparência visual
        document.querySelectorAll('#modalColorsContainer input').forEach(input => {
            if (input.value === color) {
                input.checked = true;
            }
        });
        
        // Renderizar os tamanhos disponíveis para esta cor
        renderSizeOptions(color);
    }

    // Função para renderizar as opções de tamanho
function renderSizeOptions(color) {
    const container = document.getElementById('modalSizesContainer');
    container.innerHTML = '';
    
    // Filtrar modificações pela cor selecionada
    let filteredMods = productModifications;
    if (color) {
        filteredMods = productModifications.filter(mod => mod.cor === color);
    }
    
    // Se não houver modificações, mostrar mensagem
    if (filteredMods.length === 0) {
        container.innerHTML = '<div class="text-muted">Nenhum tamanho disponível</div>';
        document.getElementById('modalSizeOptions').style.display = 'none';
        return;
    }
    
    document.getElementById('modalSizeOptions').style.display = 'block';
    
    // Coletar todos os tamanhos disponíveis para esta cor
    let tamanhosPorModificacao = [];
    
    // Para cada modificação da cor selecionada
    filteredMods.forEach(mod => {
        // Verificar se há tamanhos
        if (mod.tamanho) {
            // Separar os tamanhos (que estão em formato de string separada por vírgula)
            const tamanhos = mod.tamanho.split(',');
            
            // Para cada tamanho, criar um objeto com o tamanho e a modificação
            tamanhos.forEach(tamanho => {
                tamanho = tamanho.trim();
                if (tamanho === '') return;
                
                tamanhosPorModificacao.push({
                    tamanho: tamanho,
                    modificacao_id: mod.id,
                    quantidade_estoque: mod.quantidade_estoque
                });
            });
        }
    });
    
    // Remover duplicatas e manter apenas um tamanho de cada
    const tamanhoUnico = {};
    tamanhosPorModificacao.forEach(item => {
        if (!tamanhoUnico[item.tamanho] || parseInt(item.quantidade_estoque) > 0) {
            tamanhoUnico[item.tamanho] = item;
        }
    });
    
    // Ordenar os tamanhos numericamente se possível
    const tamanhos = Object.values(tamanhoUnico).sort((a, b) => {
        const numA = parseFloat(a.tamanho);
        const numB = parseFloat(b.tamanho);
        if (!isNaN(numA) && !isNaN(numB)) {
            return numA - numB;
        }
        return a.tamanho.localeCompare(b.tamanho);
    });
    
    // Se não houver tamanhos, mostrar mensagem
    if (tamanhos.length === 0) {
        container.innerHTML = '<div class="text-muted">Nenhum tamanho disponível</div>';
        return;
    }
    
    // Renderizar os tamanhos
    tamanhos.forEach((item, index) => {
        const disponivel = parseInt(item.quantidade_estoque) > 0;
        
        const sizeOption = document.createElement('div');
        sizeOption.className = 'size-option';
        sizeOption.innerHTML = `
            <input type="radio" name="modalSize" id="modalSize-${index}" 
                   value="${item.tamanho}" data-mod-id="${item.modificacao_id}" 
                   ${!disponivel ? 'disabled' : ''} ${index === 0 && disponivel ? 'checked' : ''}>
            <label for="modalSize-${index}">${item.tamanho} ${!disponivel ? '(Esgotado)' : ''}</label>
        `;
        container.appendChild(sizeOption);
        
        // Adicionar evento de mudança
        const radioInput = sizeOption.querySelector('input');
        if (disponivel) {
            radioInput.addEventListener('change', () => selectSize(item.tamanho, item.modificacao_id));
            
            // Selecionar o primeiro tamanho disponível por padrão
            if (index === 0) {
                selectSize(item.tamanho, item.modificacao_id);
            }
        }
    });
}

    // Função para selecionar um tamanho
    function selectSize(size, modId) {
        selectedSize = size;
        selectedModificationId = modId;
        
        // Atualizar o campo hidden com o ID da modificação
        document.getElementById('modalModificationId').value = modId;
    }

    // Função para adicionar ao carrinho a partir do modal
function addToCartFromModal() {
    const productId = document.getElementById('modalProductId').value;
    const quantity = document.getElementById('modalQuantity').value;
    const modificationId = document.getElementById('modalModificationId').value;
    // Corrigir a referência à variável global selectedSize
    const tamanhoSelecionado = selectedSize || '';
    
    // Verificar se uma modificação foi selecionada quando necessário
    if (productModifications.length > 0 && !modificationId) {
        alert('Por favor, selecione as opções do produto antes de adicionar ao carrinho.');
        return;
    }
    
    // Fazer requisição AJAX para adicionar ao carrinho
    const formData = new FormData();
    formData.append('acao', 'adicionar');
    formData.append('produto_id', productId);
    formData.append('quantidade', quantity);
    if (modificationId) {
        formData.append('modificacao_id', modificationId);
        formData.append('tamanho_selecionado', tamanhoSelecionado);
    }
    
    fetch('carrinho.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(data => {
        // Mostrar mensagem de sucesso
        document.getElementById('modalAddToCartForm').style.display = 'none';
        document.getElementById('modalSuccessMessage').style.display = 'block';
        
        // Atualizar o contador do carrinho no header (se existir)
        updateCartCount();
    })
    .catch(error => {
        console.error('Erro ao adicionar ao carrinho:', error);
        alert('Ocorreu um erro ao adicionar o produto ao carrinho. Por favor, tente novamente.');
    });
}

    // Função para atualizar o contador do carrinho
    function updateCartCount() {
        fetch('ajax/get-cart-count.php')
            .then(response => response.json())
            .then(data => {
                const cartCountElement = document.querySelector('.cart-count');
                if (cartCountElement) {
                    cartCountElement.textContent = data.count;
                    if (data.count > 0) {
                        cartCountElement.style.display = 'flex';
                    } else {
                        cartCountElement.style.display = 'none';
                    }
                }
            })
            .catch(error => console.error('Erro ao atualizar contador do carrinho:', error));
    }

    // Funções para controlar a quantidade no modal
    function increaseModalQuantity() {
        const input = document.getElementById('modalQuantity');
        const value = parseInt(input.value);
        if (value < 10) {
            input.value = value + 1;
        }
    }

    function decreaseModalQuantity() {
        const input = document.getElementById('modalQuantity');
        const value = parseInt(input.value);
        if (value > 1) {
            input.value = value - 1;
        }
    }

    // Inicializar o modal quando o documento estiver pronto
    document.addEventListener('DOMContentLoaded', function() {
        // Verificar se o modal e os scripts necessários estão carregados
        if (typeof bootstrap !== 'undefined' && document.getElementById('productModal')) {
            // Inicializar o modal Bootstrap
            window.productModal = new bootstrap.Modal(document.getElementById('productModal'));
        }

        // Tornar cards de produtos clicáveis
        const productCards = document.querySelectorAll('.product-card');

        productCards.forEach(card => {
            card.addEventListener('click', function(event) {
                // Verificar se o clique foi no botão de adicionar ao carrinho
                if (event.target.closest('.cart-add-btn') || event.target.closest('.product-action-btn')) {
                    return;
                }

                // Obter link do produto
                const productLink = this.querySelector('.product-title a').getAttribute('href');
                window.location.href = productLink;
            });
        });
    });

    // Resetar o modal quando for fechado
    document.getElementById('productModal').addEventListener('hidden.bs.modal', function() {
        document.getElementById('modalAddToCartForm').style.display = 'block';
        document.getElementById('modalSuccessMessage').style.display = 'none';
        document.getElementById('modalModificationId').value = '0';
        selectedColor = null;
        selectedSize = null;
        selectedModificationId = null;
    });
</script>

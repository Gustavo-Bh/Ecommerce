<!-- Enhanced Product Modal -->
<div class="modal fade" id="productModal" tabindex="-1" aria-labelledby="productModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow-lg">
      <button type="button" class="btn-close position-absolute end-0 top-0 m-3 bg-white rounded-circle shadow-sm z-3" data-bs-dismiss="modal" aria-label="Close"></button>

      <div class="modal-body p-0">
        <div class="row g-0">
          <!-- Product Image Section -->
          <div class="col-lg-6 position-relative product-modal-img-container">
            <div class="product-modal-img-wrapper">
              <!-- Container principal da mídia -->
              <div id="modalMidiaPrincipal" class="modal-midia-principal">
                <img src="/placeholder.svg" alt="Produto" class="modal-midia-element" id="modalProductImage">
              </div>
            </div>
            <div class="product-modal-badge" id="modalProductBadge">Novo</div>

            <!-- Miniaturas das imagens/vídeos -->
            <div class="modal-miniaturas" id="modalMiniaturas">
              <!-- As miniaturas serão inseridas aqui via JavaScript -->
            </div>
          </div>
          <!-- Product Details Section -->
          <div class="col-lg-6">
            <div class="product-modal-content">
              <div class="product-modal-category" id="modalProductCategory">Categoria</div>
              <h3 class="product-modal-title" id="modalProductName">Nome do Produto</h3>
              <div class="product-modal-price-container">
  <!-- badge com nome + % -->
  <span class="badge bg-success me-2 d-none" id="modalDiscountBadge">Desconto</span>

  <!-- preço "de" (riscado) -->
  <span id="modalProductPriceOriginal"
        style="text-decoration:line-through;color:#6c757d;margin-right:.5rem;display:none;">
    R$ 0,00
  </span>

  <!-- preço "por" (final) -->
  <span class="product-modal-price" id="modalProductPrice">R$ 0,00</span>
</div>


              <div class="product-modal-divider"></div>

              <form id="modalAddToCartForm">
                <input type="hidden" name="acao" value="adicionar">
                <input type="hidden" name="produto_id" id="modalProductId">
                <input type="hidden" name="modificacao_id" id="modalModificationId" value="0">
                <input type="hidden" name="tamanho" id="modalChosenSize" value="">


                <!-- Color Selection -->
                <div class="product-modal-options mb-3" id="modalColorOptions">
                  <label class="product-modal-label">Cor</label>
                  <div class="product-modal-colors d-flex flex-wrap" id="modalColorsContainer">
                    <!-- Colors will be added dynamically -->
                  </div>
                </div>

                <!-- Material Selection -->
                <div class="product-modal-options mb-3" id="modalMaterialInfo" style="display:none">
                  <label class="product-modal-label">Material</label>
                  <div id="modalMaterialText"
                    class="badge rounded-pill px-3 py-2"
                    style="background:#f3f4f6;color:#111;">
                    —
                  </div>
                </div>

                <!-- Size Selection -->
                <div class="product-modal-options mb-3" id="modalSizeOptions">
  <label class="product-modal-label">Tamanho</label>
  <div class="product-modal-sizes d-flex flex-wrap" id="modalSizesContainer"></div>

  <div id="modalSizeHint" class="small text-muted mt-1" style="display:none;">
    Selecione a cor para liberar os tamanhos.
  </div>
</div>

                </div>

                <div class="product-modal-quantity" id="modalQuantityBox">
  <label for="modalQuantity" class="product-modal-label">Quantidade</label>
  <div class="product-modal-quantity-control">
    <button type="button" class="product-modal-quantity-btn" onclick="decreaseModalQuantity()">
      <i class="fas fa-minus"></i>
    </button>
                     <!-- (C) min=0 pra permitir resetar pra 0 -->
    <input
      type="number"
      class="product-modal-quantity-input"
      id="modalQuantity"
      name="quantidade"
      value="1"
      min="0"
    >

    <button type="button" class="product-modal-quantity-btn" onclick="increaseModalQuantity()">
      <i class="fas fa-plus"></i>
    </button>
  </div>
</div>

                <div class="product-modal-actions">
                  <button type="button" class="product-modal-add-btn" onclick="addToCartFromModal()">
                    <span class="product-modal-btn-text">Adicionar ao Carrinho</span>
                    <i class="fas fa-cart-plus product-modal-btn-icon"></i>
                  </button>
                  <a href="" class="product-modal-view-btn" id="modalViewProductBtn">
                    <span>Ver Detalhes</span>
                    <i class="fas fa-arrow-right"></i>
                  </a>
                </div>
              </form>

              <!-- Success Message (Hidden by default) -->
              <div class="product-modal-success" id="modalSuccessMessage">
                <div class="product-modal-success-icon">
                  <i class="fas fa-check-circle"></i>
                </div>
                <div class="product-modal-success-text">
                  <h4>Produto adicionado!</h4>
                  <p>O item foi adicionado ao seu carrinho com sucesso.</p>
                </div>
                <div class="product-modal-success-actions">
                  <button type="button" class="product-modal-continue-btn" data-bs-dismiss="modal">
                    Continuar Comprando
                  </button>
                  <a href="carrinho.php" class="product-modal-cart-btn">
                    Ver Carrinho
                  </a>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Toast Notification -->
<div class="toast-container position-fixed bottom-0 end-0 p-3">
  <div id="cartToast" class="toast" role="alert" aria-live="assertive" aria-atomic="true">
    <div class="toast-header bg-success text-white">
      <i class="fas fa-check-circle me-2"></i>
      <strong class="me-auto">Sucesso!</strong>
      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
    </div>
    <div class="toast-body">
      <div class="d-flex align-items-center">
        <img id="toastProductImage" src="/placeholder.svg" alt="" class="toast-product-img me-2">
        <div>
          <div id="toastProductName" class="toast-product-name"></div>
          <div class="toast-message">foi adicionado ao seu carrinho.</div>
        </div>
      </div>
    </div>
  </div>
</div>


<style>
  /* ❌ Evite 100vw no header fixo; use 100% e respeite a calha da rolagem */
  header,
  .site-header,
  .navbar,
  .navbar-fixed-top,
  .navbar.sticky-top,
  .navbar.fixed-top {
    width: 100% !important;
    /* não use 100vw */
    max-width: 100% !important;
    box-sizing: border-box;
  }

  /* Se for fixo/positioned, garanta ancoragem nas bordas da página */
  .navbar.fixed-top,
  .navbar.sticky-top,
  .site-header.fixed-top {
    left: 0;
    right: 0;
  }

  /* Enquanto o modal estiver aberto, não deixe o header “ganhar” padding/margin à direita */
  body.modal-open .navbar,
  body.modal-open .site-header {
    padding-right: 0 !important;
    margin-right: 0 !important;
  }

  /* Já que você está usando scrollbar-gutter: stable; mantenha o layout sem vazamento lateral */
  body.modal-open {
    overflow-x: hidden;
  }

  /* (ou clip) */

  /* 1) Reserva sempre o espaço da barra de rolagem (evita pulo/folga à direita) */
  /* use só um lado (onde a barra aparece) */
  html {
    scrollbar-gutter: stable;
  }

  /* ou simplesmente remova essa regra se preferir */


  /* 2) Cancela a compensação que o Bootstrap põe no body quando o modal abre */
  body.modal-open {
    padding-right: 0 !important;
  }

  /* 3) Garante que o próprio modal não receba padding-right */
  #productModal {
    padding-right: 0 !important;
  }

  /* (já tem) centrado e limites – mantenha estas regras */
  #productModal .modal-dialog {
    margin-left: auto;
    margin-right: auto;
  }

  #productModal.modal.show .modal-dialog {
    display: flex;
    align-items: center;
    min-height: 100vh;
  }

  #productModal .modal-content {
    width: 100%;
    max-height: 90vh;
  }

  #productModal .modal-body {
    overflow: auto;
  }

  /* 4) Se existir header/footer fixo, evite usar 100vw (causa faixa à direita). Use 100%. */
  body.modal-open .navbar,
  body.modal-open [data-fixed-full] {
    width: 100% !important;
  }

  /* opcional */

  /* Enhanced Modal Styles */
  .modal-dialog {
    max-width: 900px;
  }

 .product-modal-img-container {
  background: linear-gradient(135deg, #f5f7fa 0%, #e4e8f0 100%);
  position: relative;
  overflow: visible;  /* << deixa as thumbs aparecerem sempre */
}


  .product-modal-img-wrapper {
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 2rem;
  }

  .product-modal-img {
    max-width: 100%;
    max-height: 400px;
    object-fit: contain;
    transition: transform 0.5s ease;
  }

  .product-modal-img:hover {
    transform: scale(1.05);
  }

  .product-modal-badge {
    position: absolute;
    top: 1rem;
    left: 1rem;
    background: var(--purple);
    color: white;
    padding: 0.25rem 1rem;
    border-radius: 2rem;
    font-size: 0.8rem;
    font-weight: 500;
    box-shadow: 0 3px 10px rgba(106, 13, 173, 0.2);
  }

  .product-modal-content {
    padding: 2.5rem;
  }

  .product-modal-category {
    color: var(--purple);
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 0.5rem;
    font-weight: 500;
  }

  .product-modal-title {
    font-size: 1.8rem;
    font-weight: 600;
    margin-bottom: 1rem;
    color: #333;
    line-height: 1.3;
  }

  .product-modal-price-container {
    margin-bottom: 1.5rem;
  }

  .product-modal-price {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--purple);
  }

  .product-modal-divider {
    height: 1px;
    background: linear-gradient(to right, rgba(106, 13, 173, 0.1), rgba(106, 13, 173, 0.5), rgba(106, 13, 173, 0.1));
    margin: 1.5rem 0;
  }

  .product-modal-label {
    display: block;
    font-weight: 500;
    margin-bottom: 0.75rem;
    color: #555;
  }

  .product-modal-quantity {
    margin-bottom: 2rem;
  }

  .product-modal-quantity-control {
    display: flex;
    align-items: center;
    max-width: 150px;
    border: 1px solid #e0e0e0;
    border-radius: 0.5rem;
    overflow: hidden;
  }

  .product-modal-quantity-btn {
    width: 40px;
    height: 40px;
    background: #f8f9fa;
    border: none;
    color: #555;
    font-size: 0.9rem;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .product-modal-quantity-btn:hover {
    background: #e9ecef;
    color: var(--purple);
  }

  .product-modal-quantity-input {
    flex: 1;
    height: 40px;
    border: none;
    text-align: center;
    font-weight: 500;
    color: #333;
    -moz-appearance: textfield;
  }

  .product-modal-quantity-input::-webkit-outer-spin-button,
  .product-modal-quantity-input::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
  }

  .product-modal-actions {
    display: flex;
    flex-direction: column;
    gap: 1rem;
  }

  .product-modal-add-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    background: var(--purple);
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 1rem;
    font-weight: 600;
    font-size: 1rem;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
    z-index: 1;
  }

  .product-modal-add-btn::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
    transition: all 0.6s ease;
    z-index: -1;
  }

  .product-modal-add-btn:hover {
    background: var(--dark-purple);
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(106, 13, 173, 0.3);
  }

  .product-modal-add-btn:hover::before {
    left: 100%;
  }

  .product-modal-btn-text {
    margin-right: 0.5rem;
  }

  .product-modal-btn-icon {
    font-size: 1.1rem;
  }

  .product-modal-view-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    background: transparent;
    color: var(--purple);
    border: 1px solid var(--purple);
    border-radius: 0.5rem;
    padding: 0.75rem;
    font-weight: 500;
    text-decoration: none;
    transition: all 0.3s ease;
  }

  .product-modal-view-btn:hover {
    background: rgba(106, 13, 173, 0.05);
    color: var(--purple);
  }

  .product-modal-view-btn i {
    margin-left: 0.5rem;
    transition: transform 0.3s ease;
  }

  .product-modal-view-btn:hover i {
    transform: translateX(5px);
  }

  /* Success Message Styles */
  .product-modal-success {
    display: none;
    text-align: center;
    padding: 1.5rem;
    animation: fadeIn 0.5s ease;
  }

  @keyframes fadeIn {
    from {
      opacity: 0;
      transform: translateY(20px);
    }

    to {
      opacity: 1;
      transform: translateY(0);
    }
  }

  .product-modal-success-icon {
    font-size: 3rem;
    color: #28a745;
    margin-bottom: 1rem;
    animation: scaleIn 0.5s ease;
  }

  @keyframes scaleIn {
    from {
      transform: scale(0);
    }

    to {
      transform: scale(1);
    }
  }

  .product-modal-success-text h4 {
    font-weight: 600;
    margin-bottom: 0.5rem;
    color: #333;
  }

  .product-modal-success-text p {
    color: #666;
    margin-bottom: 1.5rem;
  }

  .product-modal-success-actions {
    display: flex;
    justify-content: center;
    gap: 1rem;
  }

  .product-modal-continue-btn {
    background: #f8f9fa;
    color: #333;
    border: 1px solid #dee2e6;
    border-radius: 0.5rem;
    padding: 0.75rem 1.25rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s ease;
  }

  .product-modal-continue-btn:hover {
    background: #e9ecef;
  }

  .product-modal-cart-btn {
    background: var(--purple);
    color: white;
    border: none;
    border-radius: 0.5rem;
    padding: 0.75rem 1.25rem;
    font-weight: 500;
    text-decoration: none;
    transition: all 0.3s ease;
  }

  .product-modal-cart-btn:hover {
    background: var(--dark-purple);
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(106, 13, 173, 0.3);
  }

  /* Toast Styles */
  .toast-container {
    z-index: 1070;
  }

  .toast {
    width: 350px;
    border: none;
    border-radius: 0.5rem;
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
    overflow: hidden;
  }

  .toast-header {
    padding: 0.75rem 1rem;
  }

  .toast-body {
    padding: 1rem;
  }

  .toast-product-img {
    width: 50px;
    height: 50px;
    object-fit: cover;
    border-radius: 0.25rem;
  }

  .toast-product-name {
    font-weight: 600;
    color: #333;
    margin-bottom: 0.25rem;
  }

  .toast-message {
    color: #666;
    font-size: 0.9rem;
  }

  /* New styles for color and size options */
  .product-modal-options {
    margin-bottom: 1.5rem;
  }

  .product-modal-colors,
  .product-modal-sizes {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
  }

  .color-option {
    position: relative;
  }

  .color-option input[type="radio"] {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
  }

  .color-option label {
    display: inline-block;
    padding: 0.5rem 1rem;
    border: 2px solid #e0e0e0;
    border-radius: 0.5rem;
    cursor: pointer;
    font-weight: 500;
    transition: all 0.2s ease;
  }

  .color-option input[type="radio"]:checked+label {
    border-color: var(--purple);
    background-color: var(--purple);
    color: white;
  }

  .size-option {
    position: relative;
  }

  .size-option input[type="radio"] {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
  }

  .size-option label {
    display: inline-block;
    min-width: 45px;
    padding: 0.5rem 0.75rem;
    text-align: center;
    border: 2px solid #e0e0e0;
    border-radius: 0.5rem;
    cursor: pointer;
    font-weight: 500;
    transition: all 0.2s ease;
  }

  .size-option input[type="radio"]:checked+label {
    border-color: var(--purple);
    background-color: var(--purple);
    color: white;
  }

  .size-option input[type="radio"]:disabled+label {
    background-color: #f8f9fa;
    color: #adb5bd;
    border-color: #e0e0e0;
    cursor: not-allowed;
    opacity: 0.7;
  }

  /* Responsive Adjustments */
  @media (max-width: 991.98px) {
    .product-modal-img-wrapper {
      height: 300px;
    }

    .product-modal-content {
      padding: 2rem;
    }

    .product-modal-title {
      font-size: 1.5rem;
    }

    .product-modal-price {
      font-size: 1.5rem;
    }
  }

  @media (max-width: 767.98px) {
    .product-modal-img-wrapper {
      height: 250px;
    }

    .product-modal-content {
      padding: 1.5rem;
    }

    .product-modal-title {
      font-size: 1.5rem;
    }

    .product-modal-price {
      font-size: 1.5rem;
    }
  }

  /* Evita o "empurrão" lateral quando o modal abre */


  /* Alternativa (opcional): manter a barra de rolagem sempre visível
   — se usar, pode até dispensar as regras acima */
  html {
    /* overflow-y: scroll; */
  }

  /* Mantém centralizado horizontalmente */
  #productModal .modal-dialog {
    margin-left: auto;
    margin-right: auto;
  }

  /* Força o alinhamento vertical no meio da viewport */
  #productModal.modal.show .modal-dialog {
    display: flex;
    align-items: center;
    min-height: 100vh;
    /* ocupa a altura da viewport para centrar */
  }

  /* Evita que um conteúdo alto "quebre" o centramento */
  #productModal .modal-content {
    width: 100%;
    max-height: 90vh;
    /* limita a altura do modal */
  }

  #productModal .modal-body {
    overflow: auto;
    /* rola por dentro do modal quando precisar */
  }

  /* Corrige o deslocamento causado pelo inline style do Bootstrap */
  #productModal {
    padding-right: 0 !important;
  }

  /* (já tinha) garante centrado horizontal */
  #productModal .modal-dialog {
    margin-left: auto;
    margin-right: auto;
  }

  /* Centraliza vertical e limita altura */
  #productModal.modal.show .modal-dialog {
    display: flex;
    align-items: center;
    min-height: 100vh;
  }

  #productModal .modal-content {
    width: 100%;
    max-height: 90vh;
  }

  #productModal .modal-body {
    overflow: auto;
  }

  /* 1) Faça o backdrop cobrir a tela inteira em qualquer cenário */
  .modal-backdrop {
    position: fixed !important;
    inset: 0 !important;
    /* equivale a top/right/bottom/left: 0 */
    width: auto !important;
    /* ignora o 100vw do Bootstrap */
    height: auto !important;
    /* ignora o 100vh do Bootstrap */
  }

  /* 2) Se a página tiver overflow horizontal (elementos com 100vw etc.),
      esconda quando o modal estiver aberto para não “vazar” nas bordas */
  body.modal-open {
    overflow-x: clip !important;
    /* ou: hidden */
  }

  /* (opcional) se algum elemento fixo usa 100vw, force 100% enquanto o modal estiver aberto */
  body.modal-open .navbar,
  body.modal-open [data-fixed-full] {
    width: 100% !important;
  }

  /* Cores */
  .color-option .pill {
    display: inline-block;
    padding: .5rem 1rem;
    border: 2px solid #e0e0e0;
    border-radius: .5rem;
    cursor: pointer;
    font-weight: 500;
    transition: .2s;
    position: relative;
  }

  .color-option .pill input[type="radio"] {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
  }

  /* estado ativo (browsers modernos) */
  .color-option .pill:has(input[type="radio"]:checked) {
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
  }

  /* fallback (sem :has) */
  .color-option .pill input[type="radio"]:checked+span {
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
  }

  /* Tamanhos */
  .size-option .pill {
    display: inline-block;
    min-width: 45px;
    padding: .5rem .75rem;
    text-align: center;
    border: 2px solid #e0e0e0;
    border-radius: .5rem;
    cursor: pointer;
    font-weight: 500;
    transition: .2s;
    position: relative;
  }

  .size-option .pill input[type="radio"] {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
  }

  .size-option .pill:has(input[type="radio"]:checked) {
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
  }

  .size-option .pill input[type="radio"]:checked+span {
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
  }

  /* desabilitado */
  .size-option .pill:has(input[disabled]),
  .color-option .pill:has(input[disabled]) {
    background: #f8f9fa;
    color: #adb5bd;
    border-color: #e0e0e0;
    cursor: not-allowed;
    opacity: .7;
  }

  /* Materiais */
  .product-modal-materials {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
  }

  .material-option .pill {
    display: inline-block;
    padding: 0.5rem 1rem;
    border: 2px solid #e0e0e0;
    border-radius: 0.5rem;
    cursor: pointer;
    font-weight: 500;
    transition: all 0.2s ease;
    position: relative;
  }

  .material-option .pill input[type="radio"] {
    position: absolute;
    opacity: 0;
    width: 0;
    height: 0;
  }

  .material-option .pill:has(input[type="radio"]:checked) {
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
  }

  .material-option .pill input[type="radio"]:checked+span {
    border-color: var(--purple);
    background: var(--purple);
    color: #fff;
  }

  .material-option .pill:has(input[disabled]) {
    background: #f8f9fa;
    color: #adb5bd;
    border-color: #e0e0e0;
    cursor: not-allowed;
    opacity: 0.7;
  }

  /* Estilo para opções desabilitadas */
  .color-option .pill.disabled,
  .size-option .pill.disabled,
  .material-option .pill.disabled {
    background: #f8f9fa !important;
    color: #adb5bd !important;
    border-color: #e0e0e0 !important;
    cursor: not-allowed !important;
    opacity: 0.5 !important;
  }

  /* Feedback visual para opções disponíveis */
  .color-option .pill:not(.disabled):hover,
  .size-option .pill:not(.disabled):hover,
  .material-option .pill:not(.disabled):hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
  }

  /* visual das opções bloqueadas (mas clicáveis) */
  .color-option .pill.disabled,
  .size-option .pill.disabled {
    background: #f8f9fa;
    color: #adb5bd;
    border-color: #e0e0e0;
    opacity: .7;
    /* não use cursor:not-allowed para continuar clicável */
  }

  /* ✅ Remover o cursor de bloqueio, mantendo o visual "desabilitado" */
  .color-option .pill.disabled,
  .size-option .pill.disabled,
  .material-option .pill.disabled {
    cursor: pointer !important;
    /* antes ficava not-allowed */
  }

  /* Para casos em que o input esteja realmente disabled */
  .color-option .pill:has(input[disabled]),
  .size-option .pill:has(input[disabled]),
  .material-option .pill:has(input[disabled]) {
    cursor: pointer !important;
  }

  /* (opcional) garante que os rótulos continuem clicáveis */
  .color-option label,
  .size-option label,
  .material-option label {
    cursor: pointer;
  }

  /* Feedback quando faltar uma seleção obrigatória */
  .field-required {
    outline: 2px solid #dc3545;
    outline-offset: 4px;
    border-radius: 10px;
    animation: shake .28s linear 2;
  }

  @keyframes shake {

    0%,
    100% {
      transform: translateX(0)
    }

    25% {
      transform: translateX(-3px)
    }

    75% {
      transform: translateX(3px)
    }
  }

  /* Estilos para a galeria do modal */
  .modal-midia-principal {
    width: 100%;
    height: 400px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f8f9fa;
    border-radius: 12px;
    overflow: hidden;
    margin-bottom: 1rem;
  }

  .modal-midia-element {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
  }

  .modal-miniaturas {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding: 0 0.5rem;
    justify-content: center;
  }

  .modal-miniatura {
    width: 60px;
    height: 60px;
    border-radius: 8px;
    overflow: hidden;
    cursor: pointer;
    border: 2px solid transparent;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: #f8f9fa;
    position: relative;
  }

  .modal-miniatura.active {
    border-color: #7952b3;
  }

  .modal-miniatura:hover {
    border-color: #ced4da;
  }

  .modal-miniatura img,
  .modal-miniatura video {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }

  .modal-miniatura .thumb-btn {
    display: block;
    width: 100%;
    height: 100%;
    padding: 0;
    border: 0;
    background: transparent;
    cursor: pointer;
  }

  .modal-play-badge {
    position: absolute;
    right: 4px;
    bottom: 4px;
    background: rgba(0, 0, 0, 0.7);
    color: #fff;
    font-size: 0.6rem;
    padding: 0.1rem 0.25rem;
    border-radius: 4px;
    line-height: 1;
  }

  /* Ajustes responsivos */
  @media (max-width: 991.98px) {
    .modal-midia-principal {
      height: 300px;
    }

    .modal-miniatura {
      width: 50px;
      height: 50px;
    }
  }

  @media (max-width: 767.98px) {
    .modal-midia-principal {
      height: 250px;
    }

    .modal-miniatura {
      width: 45px;
      height: 45px;
    }
  }
  /* ===== diminuir o product-modal-img-wrapper no DESKTOP ===== */
@media (min-width: 992px) {
  /* Encolhe o wrapper: tira a altura forçada e reduz o padding */
  .product-modal-img-wrapper{
    height: auto;          /* antes: height: 100% */
    padding: 2rem ; /* antes: 2rem */
  }

  /* Opcional: também baixar um pouco o palco pra aproximar as miniaturas */
  .modal-midia-principal{
    height: clamp(300px, 34vh, 300px); /* antes: 400px */
  }

  /* Opcional: aproxima as miniaturas do palco */
  .modal-miniaturas{
    margin-top: .10rem;
    gap: 6px;
  }
}

/* 2) CSS (cole no FINAL do seu <style> para sobrescrever regras antigas) */

/* badge pequeno "FORA DE ESTOQUE" dentro da pill */
.size-option .oos-badge{
  font-size: .65rem;
  margin-left: .5rem;
  padding: .12rem .35rem;
  border-radius: .35rem;
  background: #dc3545;
  color: #fff;
  line-height: 1;
}

/* reforça visual + cursor quando realmente indisponível */
.size-option label.pill.is-disabled{
  cursor: not-allowed !important; /* você tinha cursor:pointer com !important */
}
.size-option label.pill.oos{
  border-color: #dc3545;
}


  
</style>
<script>
  /// estado atual do modal - INICIALIZAR PRIMEIRO
  let MODAL_COMBOS = [];
  let MODAL_SELECTED = {
    size: null,
    color: null,
    material: null,
    combo: null
  };
  // === DESCONTO GLOBAL DO MODAL ===
// fonte: data-attrs do gatilho OU #bloco-preco (produto.php) OU 0%
const MODAL_DESC = { pct: 0, nome: null };

function initModalDiscountFrom(triggerEl){
  // 1) tenta via dataset do botão/card que abriu o modal
  let pct  = +(triggerEl?.dataset?.descPct ?? '');
  let nome = (triggerEl?.dataset?.descNome ?? '');

  // 2) fallback: tenta do bloco da página de produto (se existir)
  if (!(pct > 0)) {
    const blk = document.getElementById('bloco-preco');
    if (blk) {
      pct  = parseFloat(blk.dataset.descPct || '0') || 0;
      nome = (blk.dataset.descNome || '').trim();
    }
  }

  // 3) normaliza
  MODAL_DESC.pct  = pct > 0 ? +pct : 0;
  MODAL_DESC.nome = nome || null;
}

function priceWithDiscount(base){
  const pct = MODAL_DESC.pct || 0;
  const final = pct > 0 ? +(base * (1 - pct/100)).toFixed(2) : +(+base).toFixed(2);
  return { base: +(+base).toFixed(2), final, pct };
}

// Atualiza UI (badge + "de/por") no modal
function renderModalPriceUI(base){
  const { base:de, final, pct } = priceWithDiscount(base);
  const elDe   = document.getElementById('modalProductPriceOriginal');
  const elPor  = document.getElementById('modalProductPrice');
  const badge  = document.getElementById('modalDiscountBadge');

  const fmt = (n) => new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'}).format(n);

  if (pct > 0) {
    // badge
    if (badge){
      const nome = (MODAL_DESC.nome || 'Desconto').trim();
      badge.textContent = `${nome} · −${Math.round(pct)}%`;
      badge.classList.remove('d-none');
    }
    // mostra "de"
    if (elDe){
      elDe.style.display = '';
      elDe.textContent = fmt(de);
    }
    // "por"
    if (elPor) elPor.textContent = fmt(final);
  } else {
    if (badge) badge.classList.add('d-none');
    if (elDe){
      elDe.style.display = 'none';
      elDe.textContent = '';
    }
    if (elPor) elPor.textContent = fmt(de);
  }
}


  // helper para mostrar/ocultar material
  function showMaterial(text) {
    const wrap = document.getElementById('modalMaterialInfo');
    const el = document.getElementById('modalMaterialText');
    if (!wrap || !el) return;

    const has = !!(text && String(text).trim() !== '');
    if (has) {
      el.textContent = text;
      wrap.style.display = ''; // mostra quando tiver material
    } else {
      el.textContent = '—';
      wrap.style.display = 'none'; // ESCONDE quando não tiver
    }
  }

  // === NORMALIZAÇÃO GLOBAL ===
  const NIL_TOKENS = new Set([
    '', 'null', 'none', 'na', 'n/a', '0', 'undefined',
    'unico', 'único', 'padrao', 'padrão',
    'nao-especificado', 'nao especificado', 'não-especificado', 'não especificado',
    'indefinido', 'nao-definido', 'não-definido'
  ]);

  function norm(x) {
    if (x == null) return null;
    const s = String(x).trim().toLowerCase();
    return NIL_TOKENS.has(s) ? null : x;
  }

  function normCombo(c) {
    return {
      modificacao_id: c.modificacao_id ?? null,
      tamanho: norm(c.tamanho),
      cor: norm(c.cor),
      material: norm(c.material),
      estoque: Number.isFinite(+c.estoque) ? +c.estoque : 0,
      preco: Number.isFinite(+c.preco) ? +c.preco : 0,
      label: c.label || null,
    };
  }

  function explodeSizeListRows(rows) {
    const out = [];
    for (const r of rows) {
      const raw = (r.tamanho ?? '').toString();
      // se vier "Único" ou vazio, mantém uma linha só
      if (!raw || raw.toLowerCase().trim() === 'único' || raw.toLowerCase().trim() === 'unico') {
        out.push({
          ...r,
          tamanho: ''
        }); // '' = Único (seu render já trata)
        continue;
      }
      // se vier "A,B,C" → cria 3 linhas (A), (B), (C)
      const parts = raw.split(',').map(s => s.trim()).filter(Boolean);
      if (parts.length <= 1) {
        out.push({
          ...r,
          tamanho: raw
        });
      } else {
        parts.forEach(sz => out.push({
          ...r,
          tamanho: sz
        }));
      }
    }
    return out;
  }
  // ===== helpers de mídia/combos =====
  // ===== helpers de mídia/combos =====

// decodifica &quot;, &#34;, etc. antes do JSON.parse
function htmlDecode(str){
  try{
    const t = document.createElement('textarea');
    t.innerHTML = str;
    return t.value;
  }catch{return str}
}

// Faz parse aceitando string normal ou HTML-escapada
function safeParseJSON(x){
  try{
    if (typeof x === 'string' && /&(quot|#34|#x22);/i.test(x)) {
      x = htmlDecode(x);
    }
    return JSON.parse(x || '[]');
  }catch{
    return [];
  }
}

function pickUrl(x){
  if (!x) return '';
  if (typeof x === 'string') return x;
  // chaves usadas no produto.php
  return x.imagem_url || x.url || x.src || x.path || '';
}

function absolutize(u){
  const s = String(u || '').trim();
  if (!s) return '';
  return /^(https?:|data:|\/)/i.test(s) ? s : ('/' + s.replace(/^\/+/, ''));
}

// Normaliza, preservando a ORDEM quando vier como objeto { imagem_url, ordem }
function normalizeMediaArray(imagesJson, mainImage){
  let arr = Array.isArray(imagesJson) ? imagesJson : safeParseJSON(imagesJson);

  // se veio como string com lista separada por vírgula (fallback raro)
  if (!Array.isArray(arr) && typeof imagesJson === 'string' && imagesJson.includes(',')) {
    arr = imagesJson.split(',').map(s => s.trim()).filter(Boolean);
  }

  // se os itens são objetos com "ordem", usa essa ordenação antes de mapear
  if (Array.isArray(arr) && arr.length && typeof arr[0] === 'object' && ('ordem' in arr[0])) {
    arr = [...arr].sort((a,b) => (a.ordem ?? 0) - (b.ordem ?? 0));
  }

  let urls = arr.map(pickUrl).map(absolutize).filter(Boolean);

  // garante que a imagem principal (PHP) seja a primeira, como no produto.php
  if (mainImage) {
    const mainAbs = absolutize(mainImage);
    if (mainAbs) {
      urls = [mainAbs, ...urls.filter(u => u !== mainAbs)];
    }
  }

  // remove duplicados preservando a ordem
  const seen = new Set();
  return urls.filter(u => seen.has(u) ? false : (seen.add(u), true));
}

// guarda uma imagem para o toast caso a principal seja vídeo
let MODAL_FIRST_IMAGE_URL = '/placeholder.svg';

// combos -> normalizados
function parseCombos(combosJson){
  let arr = safeParseJSON(combosJson);
  arr = (arr || []).map(normCombo);
  return explodeSizeListRows(arr);
}

  // Função para abrir o modal de produto
function openProductModal(evt, produtoId, nome, precoFmt, tipo, imagem, combosJson, imagesJson = '[]') {
  evt?.preventDefault?.();
  // captura % desconto do gatilho (ou do bloco da página)
initModalDiscountFrom(evt?.currentTarget || null);


  // 1) combos
  try { MODAL_COMBOS = parseCombos(combosJson); }
  catch(e){ console.error('Combos inválidos:', e); MODAL_COMBOS = []; }

  // injeta "Padrão" se faltar
  const ds = evt?.currentTarget?.dataset || {};
  const defSize = norm(ds.defSize), defColor = norm(ds.defColor), defMaterial = norm(ds.defMaterial);
  const defEstoque = Number.isFinite(+ds.defEstoque) ? +ds.defEstoque : 0;
  const defPreco   = Number.isFinite(+ds.defPreco)   ? +ds.defPreco   : 0;
  if (!MODAL_COMBOS.some(c => c.modificacao_id == null)) {
    MODAL_COMBOS.unshift({ modificacao_id:null, tamanho:defSize, cor:defColor, material:defMaterial, estoque:defEstoque, preco:defPreco, label:'Padrão' });
  }

  // 2) mídias (igual produto.php: principal primeiro, depois ordenadas por "ordem" se houver)
// 2) mídias (igual produto.php: principal primeiro, depois ordenadas por "ordem" se houver)
let media = normalizeMediaArray(imagesJson, imagem);

// 🔁 FALLBACK: se o parâmetro veio vazio, tenta ler do card que disparou o clique
if (!media || !media.length) {
  try {
    const btnEl = evt?.currentTarget || null;
    const card  = btnEl?.closest('.product-card') || null;
    const imgBox = card?.querySelector('.product-img-container[data-media]');
    const raw = imgBox?.getAttribute('data-media') || '[]';
    const alt = normalizeMediaArray(raw, imagem);
    if (alt && alt.length) {
      media = alt;
    }
  } catch (e) {
    console.warn('Fallback de mídia falhou:', e);
  }
}

// mantém a primeira imagem para o toast
MODAL_FIRST_IMAGE_URL = media.find(u => !isVideoUrl(u)) || '/placeholder.svg';


  // 3) preencher UI básica
  document.getElementById('modalProductId').value = produtoId;
  document.getElementById('modalProductName').textContent = nome;
  document.getElementById('modalProductCategory').textContent = tipo;
  const padrao = MODAL_COMBOS.find(c => c.modificacao_id == null);
renderModalPriceUI(padrao ? (padrao.preco || 0) : 0);
  document.getElementById('modalModificationId').value = '0';
  document.getElementById('modalQuantity').value = 1;
  document.getElementById('modalViewProductBtn').href = `produto.php?id=${produtoId}`;

  // 4) galeria + opções
  initModalGallery(media);
  buildColorSizeMaterialOptions(MODAL_COMBOS);

  (window.productModal || (window.productModal = new bootstrap.Modal(document.getElementById('productModal')))).show();
  // ✅ zera o hidden no início
const _hidSize = document.getElementById('modalChosenSize');
if (_hidSize) _hidSize.value = '';

}



  function buildColorSizeMaterialOptions(combos) {
    const colorsWrap = document.getElementById('modalColorsContainer');
    const sizesWrap = document.getElementById('modalSizesContainer');
    if (!colorsWrap || !sizesWrap) return;

    colorsWrap.innerHTML = '';
    sizesWrap.innerHTML = '';

    showMaterial(''); // esconde Material no início

    const colors = [...new Set(combos.map(c => c.cor).filter(Boolean))];
    const sizes = [...new Set(combos.map(c => c.tamanho).filter(Boolean))];

    // Cores
    if (colors.length) {
      colors.forEach(color => colorsWrap.insertAdjacentHTML('beforeend', renderColorOption(color)));
    } else {
      colorsWrap.insertAdjacentHTML('beforeend', renderColorOption('Não especificado'));
    }

    // Tamanhos
    if (sizes.length) {
      sizes.forEach(size => sizesWrap.insertAdjacentHTML('beforeend', renderSizeOption(size)));
    } else {
      sizesWrap.insertAdjacentHTML('beforeend', renderSizeOption('Único'));
    }

    // 🔒 Nunca iniciar marcado
    colorsWrap.querySelectorAll('input[type="radio"]').forEach(i => {
      i.checked = false;
      i.removeAttribute('checked');
    });
    sizesWrap.querySelectorAll('input[type="radio"]').forEach(i => {
      i.checked = false;
      i.removeAttribute('checked');
    });

    // Estado limpo
    MODAL_SELECTED = {
      size: null,
      color: null,
      material: null,
      combo: null
    };

    // (opcional) manter só a COR do “Padrão”; NUNCA tamanho
    const padrao = combos.find(c => c.modificacao_id == null);
    if (padrao && padrao.cor) {
      const r = colorsWrap.querySelector(`input[value="${CSS.escape(padrao.cor)}"]`);
      if (r) {
        r.checked = true;
        MODAL_SELECTED.color = padrao.cor;
      }
    }

    refreshAvailability();
    applyComboIfPossible(); // não marca tamanho; apenas atualiza preço/estoque do combo preferido
  }


  function onPickChanged(e) {
    if (e.target.name === 'modalColor') {
      MODAL_SELECTED.color = e.target.checked ? (e.target.value || null) : null;
    } else if (e.target.name === 'modalSize') {
      MODAL_SELECTED.size = e.target.checked ? (e.target.value || null) : null;
    }

    MODAL_SELECTED.material = null;
    refreshAvailability();
    applyComboIfPossible();
  }

  function applyComboIfPossible() {
    const color = MODAL_SELECTED.color ?? null;
    const size = MODAL_SELECTED.size ?? null;

    let matches = MODAL_COMBOS.filter(c =>
      (color === null || (c.cor || null) === color) &&
      (size === null || (c.tamanho || null) === size) &&
      (c.estoque ?? 0) >= 0
    );

    // Se não houver nenhum match ainda, limpa material/preço e volta
    if (!matches.length) {
      MODAL_SELECTED.material = null;
      showMaterial('—');
      setCombo(null);
      return;
    }

    // Se já houver cor+tamanho definidos, tente resolver material único
    const materialSet = new Set(matches.map(c => (c.material ?? '')).map(String));
    if (materialSet.size === 1) {
      const onlyMaterial = [...materialSet][0];
      if (onlyMaterial && onlyMaterial.trim() !== '') {
        MODAL_SELECTED.material = onlyMaterial;
        showMaterial(onlyMaterial);
      } else {
        MODAL_SELECTED.material = null;
        showMaterial('');
      }
    } else {
      MODAL_SELECTED.material = null;
      showMaterial('');
    }

    // Escolhe um combo preferido (estoque>0, menor preço)
    const preferred = pickPreferredCombo(matches);
    setCombo(preferred || null);

    // Atualizar o máximo do input baseado no estoque
    const quantityInput = document.getElementById('modalQuantity');
    if (preferred && preferred.estoque > 0) {
      quantityInput.max = preferred.estoque;
      quantityInput.title = `Estoque disponível: ${preferred.estoque} unidades`;
    } else {
      quantityInput.removeAttribute('max');
      quantityInput.title = '';
    }
  }

  function pickPreferredCombo(list) {
    if (!list || !list.length) return null;
    // Preferir itens com estoque > 0; em seguida menor preço
    return [...list].sort((a, b) => {
      const sa = (a.estoque ?? 0) > 0 ? 0 : 1;
      const sb = (b.estoque ?? 0) > 0 ? 0 : 1;
      if (sa !== sb) return sa - sb;
      return (a.preco ?? 0) - (b.preco ?? 0);
    })[0];
  }

  function refreshAvailability() {
    const colors = document.querySelectorAll('#modalColorsContainer input[type=radio]');
    const sizes = document.querySelectorAll('#modalSizesContainer  input[type=radio]');

    // limpa bloqueios visuais
    colors.forEach(inp => {
      inp.dataset.blocked = '0';
      inp.parentElement?.classList.remove('disabled');
    });
    sizes.forEach(inp => {
      inp.dataset.blocked = '0';
      inp.parentElement?.classList.remove('disabled');
    });

    const color = MODAL_SELECTED.color ?? null;
    const size = MODAL_SELECTED.size ?? null;

    // Se escolheu cor, marque tamanhos incompatíveis como bloqueados
    if (color !== null) {
      sizes.forEach(inp => {
        const sz = inp.value || null;
        const ok = MODAL_COMBOS.some(c =>
          (c.cor || null) === color &&
          (c.tamanho || null) === sz &&
          (c.estoque ?? 0) >= 0
        );
        if (!ok) {
          inp.dataset.blocked = '1';
          inp.parentElement?.classList.add('disabled');
          // se o tamanho atual ficou incompatível, limpa
          if (inp.checked) {
            inp.checked = false;
            MODAL_SELECTED.size = null;
          }
        }
      });
    }

    // Se escolheu tamanho, marque cores incompatíveis como bloqueadas
    if (size !== null) {
      colors.forEach(inp => {
        const cr = inp.value || null;
        const ok = MODAL_COMBOS.some(c =>
          (c.tamanho || null) === size &&
          (c.cor || null) === cr &&
          (c.estoque ?? 0) >= 0
        );
        if (!ok) {
          inp.dataset.blocked = '1';
          inp.parentElement?.classList.add('disabled');
          if (inp.checked) {
            inp.checked = false;
            MODAL_SELECTED.color = null;
          }
        }
      });
    }
  }

  function setCombo(combo) {
    MODAL_SELECTED.combo = combo;

    const hid = document.getElementById('modalModificationId');
    const priceEl = document.getElementById('modalProductPrice');
    const addBtn = document.querySelector('.product-modal-add-btn');

    let padrao = MODAL_COMBOS.find(c => c.modificacao_id == null) || null;
    let price = null;

    if (combo) {
      hid.value = combo.modificacao_id ? String(combo.modificacao_id) : '0';
      price = combo.preco;
    } else {
      hid.value = '0';
      if (padrao) price = padrao.preco;
    }

    if (price != null) {
  renderModalPriceUI(price); // aplica "de/por" com % vigente
}

    if (addBtn) {
      const needsPick =
        (requiresPick('cor') && !MODAL_SELECTED.color) ||
        (requiresPick('tamanho') && !MODAL_SELECTED.size);

      if (needsPick) {
        addBtn.disabled = true;
        addBtn.title = 'Selecione cor e tamanho';
      } else if (combo) {
        addBtn.disabled = (combo.estoque <= 0);
        addBtn.title = (combo.estoque <= 0) ? 'Produto esgotado' : 'Adicionar ao carrinho';
      } else if (padrao) {
        addBtn.disabled = (padrao.estoque <= 0);
        addBtn.title = (padrao.estoque <= 0) ? 'Produto esgotado' : 'Adicionar ao carrinho';
      } else {
        addBtn.disabled = true;
        addBtn.title = 'Selecione cor e tamanho';
      }
    }

    console.log('Combo selecionado:', combo);
    console.log('Modification ID enviado:', hid.value);
  }

  function renderColorOption(color) {
    const val = (color === 'Não especificado') ? '' : color;
    const displayText = color || 'Não especificado';
    const id = slugId('color', val || 'nao-especificado');

    return `
    <div class="color-option">
        <label class="pill" id="wrap_${id}">
            <input type="radio" name="modalColor" id="${id}" value="${escapeHtml(val)}">
            <span>${escapeHtml(displayText)}</span>
        </label>
    </div>
    `;
  }

  function renderSizeOption(size) {
    const val = (size === 'Único') ? '' : size;
    const displayText = size || 'Único';
    const id = slugId('size', val || 'unico');

    return `
    <div class="size-option">
        <label class="pill" id="wrap_${id}">
            <input type="radio" name="modalSize" id="${id}" value="${escapeHtml(val)}">
            <span>${escapeHtml(displayText)}</span>
        </label>
    </div>
    `;
  }

  // Funções auxiliares
  function slugId(prefix, raw) {
    const base = (raw && raw.length ? raw : 'padrao')
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .toLowerCase().replace(/[^a-z0-9_-]/g, '-');
    return `${prefix}_${base}`;
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, m => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    } [m]));
  }

  function formatCurrency(v) {
    try {
      return new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency: 'BRL'
      }).format(v);
    } catch {
      return 'R$ ' + Number(v).toFixed(2).replace('.', ',');
    }
  }
  // Há necessidade de escolher esse atributo? (ex.: existem 2+ cores/tamanhos)
  function requiresPick(attr) {
    try {
      const vals = new Set((MODAL_COMBOS || [])
        .map(c => norm(c?.[attr]))
        .filter(v => v !== null) // null = "Único"/"Não especificado"
      );
      return vals.size > 1; // só exige quando realmente há opções
    } catch {
      return false;
    }
  }

  function markRequired(containerId, msg) {
    const box = document.getElementById(containerId);
    if (!box) return;
    box.classList.add('field-required');

    // Mensagem inline temporária
    if (!box.querySelector('.inline-error')) {
      const small = document.createElement('div');
      small.className = 'inline-error';
      small.style.color = '#dc3545';
      small.style.fontSize = '.85rem';
      small.style.marginTop = '.25rem';
      small.textContent = msg || 'Selecione uma opção.';
      box.appendChild(small);
      setTimeout(() => small.remove(), 2500);
    }
    setTimeout(() => box.classList.remove('field-required'), 800);
  }

  // Funções de quantidade
  function increaseModalQuantity() {
    const input = document.getElementById('modalQuantity');
    const value = parseInt(input.value);
    const max = parseInt(input.max) || 999;
    if (value < max) {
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

  // 🔴 FUNÇÃO CORRIGIDA: Adicionar ao carrinho
  function addToCartFromModal() {
  const produtoId = document.getElementById('modalProductId').value;
  const modIdRaw  = document.getElementById('modalModificationId').value;
  const qtd       = document.getElementById('modalQuantity').value;

  let modificacao_id = '0';
  if (modIdRaw && modIdRaw !== '0' && modIdRaw !== 'null') modificacao_id = modIdRaw;

  // ✅ pega o tamanho selecionado ('' = Único/sem tamanho)
  const sizeToSend = (MODAL_SELECTED.size ?? '');

  const addBtn = document.querySelector('.product-modal-add-btn');
  const originalText = addBtn.innerHTML;
  addBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adicionando...';
  addBtn.disabled = true;

  fetch('carrinho.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
      'X-Requested-With': 'XMLHttpRequest'
    },
    body: new URLSearchParams({
      acao: 'adicionar',
      produto_id: produtoId,
      modificacao_id: modificacao_id,
      quantidade: qtd,
      // ✅ envia o tamanho para o backend gravar em carrinho_itens.tamanho
      tamanho: sizeToSend
    }).toString()
  })
  .then(async r => {
    const ct = r.headers.get('content-type') || '';
    if (ct.includes('application/json')) return r.json();
    const txt = await r.text();
    throw new Error('Resposta inesperada do servidor: ' + txt.slice(0, 200));
  })
  .then(data => {
    if (!data || !data.ok) throw new Error('Falha ao adicionar item.');

    document.getElementById('modalAddToCartForm').style.display = 'none';
    document.getElementById('modalSuccessMessage').style.display = 'block';
    updateCartCount();

    const toast = new bootstrap.Toast(document.getElementById('cartToast'));
    document.getElementById('toastProductName').textContent =
      document.getElementById('modalProductName').textContent;

    const imgEl = document.getElementById('modalProductImage');
    document.getElementById('toastProductImage').src = imgEl ? imgEl.src : MODAL_FIRST_IMAGE_URL;

    toast.show();
  })
  .catch(err => {
    console.error('Erro ao adicionar ao carrinho:', err);
    alert('Erro ao adicionar produto ao carrinho: ' + err.message);
  })
  .finally(() => {
    addBtn.innerHTML = originalText;
    addBtn.disabled = false;
  });
}


  function updateCartCount() {
    const cartCount = document.querySelector('.cart-count');
    if (cartCount) {
      const current = parseInt(cartCount.textContent) || 0;
      cartCount.textContent = current + 1;
    }
  }

  // Inicialização quando o DOM estiver pronto
  document.addEventListener('DOMContentLoaded', function() {
    // Inicializar o modal Bootstrap se existir
    if (typeof bootstrap !== 'undefined' && document.getElementById('productModal')) {
      window.productModal = new bootstrap.Modal(document.getElementById('productModal'));

      // Resetar o modal quando for fechado
      document.getElementById('productModal').addEventListener('hidden.bs.modal', function() {
        document.getElementById('modalAddToCartForm').style.display = 'block';
        document.getElementById('modalSuccessMessage').style.display = 'none';
        document.getElementById('modalModificationId').value = '0';
        MODAL_SELECTED = {
          size: null,
          color: null,
          material: null,
          combo: null
        };
      });
    }

    // Event listeners para cores e tamanhos
    const colorsWrap = document.getElementById('modalColorsContainer');
    const sizesWrap = document.getElementById('modalSizesContainer');

    if (colorsWrap) {
      colorsWrap.addEventListener('change', function(e) {
        if (e.target && e.target.name === 'modalColor') {
          MODAL_SELECTED.color = e.target.checked ? (e.target.value || null) : null;
          MODAL_SELECTED.material = null;
          refreshAvailability();
          applyComboIfPossible();
        }
      });
    }

   if (sizesWrap) {
  sizesWrap.addEventListener('change', function(e) {
    if (e.target && e.target.name === 'modalSize') {
      MODAL_SELECTED.size = e.target.checked ? (e.target.value || null) : null;
      // ✅ SINCRONIZA O HIDDEN
      (document.getElementById('modalChosenSize') || {}).value = (MODAL_SELECTED.size ?? '');
      MODAL_SELECTED.material = null;
      refreshAvailability();
      applyComboIfPossible();
    }
  });
}

  });
document.addEventListener('DOMContentLoaded', function(){
  const pm = document.getElementById('productModal');
  if (!pm) return;

  pm.addEventListener('hidden.bs.modal', function () {
      
    // volta o form/estado (você já faz isso, mantenha)
    document.getElementById('modalAddToCartForm').style.display = 'block';
    document.getElementById('modalSuccessMessage').style.display = 'none';
    document.getElementById('modalModificationId').value = '0';
const _hidSize = document.getElementById('modalChosenSize');
if (_hidSize) _hidSize.value = '';

    // limpa a GALERIA para a próxima abertura não herdar nada
    const thumbs = document.getElementById('modalMiniaturas');
    const main   = document.getElementById('modalMidiaPrincipal');
    if (thumbs) thumbs.innerHTML = '';
    if (main) {
      main.innerHTML = '<img src="/placeholder.svg" alt="Produto" class="modal-midia-element" id="modalProductImage">';
    }

    // zera estado interno
    MODAL_COMBOS = [];
    MODAL_SELECTED = { size:null, color:null, material:null, combo:null };
  });
});

  // === ONE-CLICK em opções cinzas (auto-ajuste) ===
  function setCheckedIn(containerSelector, name, valueOrNull) {
    const all = document.querySelectorAll(`${containerSelector} input[name="${name}"]`);
    all.forEach(i => i.checked = false);
    const sel = valueOrNull == null ?
      document.querySelector(`${containerSelector} input[name="${name}"][value=""]`) :
      document.querySelector(`${containerSelector} input[name="${name}"][value="${CSS.escape(valueOrNull)}"]`);
    if (sel) sel.checked = true;
    return sel;
  }

  function bestForColor(wantedColor) {
    const cand = MODAL_COMBOS.filter(c => (c.cor || null) === (wantedColor || null) && (c.estoque ?? 0) >= 0);
    const pref = pickPreferredCombo(cand);
    return {
      size: pref ? (pref.tamanho || null) : null,
      combo: pref || null
    };
  }

  function bestForSize(wantedSize) {
    const cand = MODAL_COMBOS.filter(c => (c.tamanho || null) === (wantedSize || null) && (c.estoque ?? 0) >= 0);
    const pref = pickPreferredCombo(cand);
    return {
      color: pref ? (pref.cor || null) : null,
      combo: pref || null
    };
  }

  function handleBlockedColorClick(inputEl) {
  const wantedColor = inputEl.value || null;

  let nextSize = MODAL_SELECTED.size;
  const compatWithWanted = MODAL_COMBOS
    .filter(c => (c.cor || null) === wantedColor && (c.estoque ?? 0) >= 0)
    .map(c => (c.tamanho || null));

  if (!compatWithWanted.includes(nextSize)) {
    const picked = bestForColor(wantedColor);
    nextSize = picked.size; // pode ser null quando “Único”
  }

  MODAL_SELECTED.color = wantedColor;
  MODAL_SELECTED.size  = nextSize;

  // ✅ SINCRONIZA O HIDDEN AQUI TAMBÉM
  (document.getElementById('modalChosenSize') || {}).value = (MODAL_SELECTED.size ?? '');

  setCheckedIn('#modalColorsContainer', 'modalColor', wantedColor);
  setCheckedIn('#modalSizesContainer',  'modalSize',  nextSize);

  refreshAvailability();
  applyComboIfPossible();
}


  function handleBlockedSizeClick(inputEl) {
    const wantedSize = inputEl.value || null;

    let nextColor = MODAL_SELECTED.color;
    const compatWithWanted = MODAL_COMBOS.filter(c =>
      (c.tamanho || null) === wantedSize && (c.estoque ?? 0) >= 0
    ).map(c => (c.cor || null));

    if (!compatWithWanted.includes(nextColor)) {
      const picked = bestForSize(wantedSize);
      nextColor = picked.color; // pode ser null quando “Não especificado”
    }

    MODAL_SELECTED.size = wantedSize;
    
(document.getElementById('modalChosenSize') || {}).value = (MODAL_SELECTED.size ?? '');

    MODAL_SELECTED.color = nextColor;

    setCheckedIn('#modalSizesContainer', 'modalSize', wantedSize);
    setCheckedIn('#modalColorsContainer', 'modalColor', nextColor);

    refreshAvailability();
    applyComboIfPossible();
  }

  // Intercepta clique nas PILLS antes do "change"
  document.addEventListener('DOMContentLoaded', function() {
    const colorsWrap = document.getElementById('modalColorsContainer');
    const sizesWrap = document.getElementById('modalSizesContainer');

    if (colorsWrap) {
      colorsWrap.addEventListener('click', function(e) {
        const label = e.target.closest('label.pill');
        const input = label?.querySelector('input[name="modalColor"]') ||
          (e.target.name === 'modalColor' ? e.target : null);
        if (!input) return;

        const blocked = input.dataset.blocked === '1' || label.classList.contains('disabled');
        if (!blocked) return; // segue o fluxo normal

        // se estava cinza, impede o toggle padrão e faz auto-ajuste
        e.preventDefault();
        handleBlockedColorClick(input);
      }, true); // use capture para pegar antes do default
    }

    if (sizesWrap) {
      sizesWrap.addEventListener('click', function(e) {
        const label = e.target.closest('label.pill');
        const input = label?.querySelector('input[name="modalSize"]') ||
          (e.target.name === 'modalSize' ? e.target : null);
        if (!input) return;

        const blocked = input.dataset.blocked === '1' || label.classList.contains('disabled');
        if (!blocked) return;

        e.preventDefault();
        handleBlockedSizeClick(input);
      }, true);
    }
  });
  // Função para inicializar a galeria do modal

  // Troque initModalGallery(media, mainImage) por initModalGallery(media)
  function initModalGallery(media) {
  const thumbs = document.getElementById('modalMiniaturas');
  const main   = document.getElementById('modalMidiaPrincipal');
  if (!thumbs || !main) { console.error('Containers da galeria não encontrados'); return; }

  thumbs.innerHTML = '';
  main.innerHTML   = '';

  if (!media || !media.length) {
    const placeholder = document.createElement('div');
    placeholder.className = 'text-muted text-center py-4';
    placeholder.textContent = 'Sem mídias cadastradas para este produto.';

    main.appendChild(placeholder);
    return;
  }

  criarMidiaPrincipal(media[0], main);

  media.forEach((url, index) => {
    const box = document.createElement('div');
    box.className = `modal-miniatura ${index===0 ? 'active' : ''}`;
    box.dataset.index = index;

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'thumb-btn';
    btn.onclick = () => trocarMidiaModal(url, index);

    if (isVideoUrl(url)) {
      const v = document.createElement('video');
      v.src = url; v.muted = true; v.playsInline = true; v.preload = 'metadata';
      btn.appendChild(v);
      const badge = document.createElement('span');
      badge.className = 'modal-play-badge';
      badge.innerHTML = '<i class="fas fa-play"></i>';
      btn.appendChild(badge);
    } else {
      const img = document.createElement('img');
      img.src = url; img.alt = `Miniatura ${index+1}`;
      img.onerror = function(){ this.src = '/placeholder.svg'; };
      btn.appendChild(img);
    }

    box.appendChild(btn);
    thumbs.appendChild(box);
  });
}


  function trocarMidiaModal(url, index) {
    const midiaPrincipalContainer = document.getElementById('modalMidiaPrincipal');
    const miniaturas = document.querySelectorAll('.modal-miniatura');

    if (!midiaPrincipalContainer) return;

    // Atualizar classe active nas miniaturas
    miniaturas.forEach(miniatura => miniatura.classList.remove('active'));
    miniaturas[index]?.classList.add('active');

    // Trocar mídia principal
    criarMidiaPrincipal(url, midiaPrincipalContainer);
  }
  // Mantém id=modalProductImage quando a mídia principal for imagem (para o toast)
  function criarMidiaPrincipal(url, container) {
    container.innerHTML = '';
    if (isVideoUrl(url)) {
      const video = document.createElement('video');
      video.className = 'modal-midia-element';
      video.src = url;
      video.controls = true;
      video.playsInline = true;
      video.preload = 'metadata';
      container.appendChild(video);
    } else {
      const img = document.createElement('img');
      img.className = 'modal-midia-element';
      img.id = 'modalProductImage'; // <- importante pro toast
      img.src = url;
      img.alt = 'Imagem do produto';
      container.appendChild(img);
    }
  }

  // trocarMidiaModal permanece igual, só chama criarMidiaPrincipal(url, container)
  function isVideoUrl(url) {
    return /\.(mp4|webm|ogg|mov|m4v)(\?.*)?$/i.test(String(url || ''));
  }
  


(function PATCH_MODAL_UX_V2(){
  // ===== helpers =====
  function $qty(){ return document.getElementById('modalQuantity'); }
  function $btn(){ return document.querySelector('.product-modal-add-btn'); }
  function $hint(){ return document.getElementById('modalSizeHint'); }

  function getQty(){
    const el = $qty();
    const v = parseInt(el?.value || '0', 10);
    return Number.isFinite(v) ? v : 0;
  }
  function setQty(v){
    const el = $qty();
    if (!el) return;
    el.value = String(Math.max(0, parseInt(v,10) || 0));
  }
  function clampQtyToStock(){
    const el = $qty();
    if (!el) return;
    let v = getQty();
    const max = el.max ? parseInt(el.max,10) : null;
    if (Number.isFinite(max) && max !== null) v = Math.min(v, max);
    if (v < 0) v = 0;
    el.value = String(v);
  }

  function sumStockFor(color, size){
    const cr = color ?? null;
    const sz = size ?? null;
    return (MODAL_COMBOS || [])
      .filter(c => (c.cor || null) === cr && (c.tamanho || null) === sz)
      .reduce((acc,c)=> acc + Number(c.estoque || 0), 0);
  }
  function hasCombo(color, size){
    const cr = color ?? null;
    const sz = size ?? null;
    return (MODAL_COMBOS || []).some(c => (c.cor||null)===cr && (c.tamanho||null)===sz);
  }

  function lockSizes(lock){
    const wrap = document.getElementById('modalSizesContainer');
    if (!wrap) return;
    wrap.querySelectorAll('input[name="modalSize"]').forEach(inp=>{
      inp.disabled = !!lock;
      const pill = inp.closest('label.pill');
      pill?.classList.toggle('is-disabled', !!lock);
      if (lock){
        pill?.classList.remove('oos');
        pill?.querySelector('.oos-badge')?.classList.add('d-none');
      }
    });
    const hint = $hint();
    if (hint) hint.style.display = lock ? '' : 'none';
  }

  function updateCTA(){
    const btn = $btn();
    if (!btn) return;

    const mustColor = requiresPick('cor');
    const mustSize  = requiresPick('tamanho');

    // ordem: cor primeiro
    if (mustColor && MODAL_SELECTED.color === null){
      btn.disabled = true;
      btn.title = 'Selecione a cor primeiro';
      return;
    }

    const hasRequired =
      (!mustColor || MODAL_SELECTED.color !== null) &&
      (!mustSize  || MODAL_SELECTED.size  !== null);

    if (!hasRequired){
      btn.disabled = true;
      btn.title = 'Selecione cor e tamanho';
      return;
    }

    const combo = MODAL_SELECTED.combo;
    const estoque = Number(combo?.estoque ?? 0);
    const qty = getQty();

    if (!combo){
      btn.disabled = true;
      btn.title = 'Selecione uma variação';
      return;
    }
    if (estoque <= 0){
      btn.disabled = true;
      btn.title = 'Produto esgotado';
      return;
    }
    if (qty < 1){
      btn.disabled = true;
      btn.title = 'Informe a quantidade';
      return;
    }

    btn.disabled = false;
    btn.title = 'Adicionar ao carrinho';
  }

  // ===== sobrescreve renderSizeOption (badge OOS) =====
  window.renderSizeOption = function(size){
    const val = (size === 'Único') ? '' : size;
    const displayText = size || 'Único';
    const id = slugId('size', val || 'unico');

    return `
      <div class="size-option">
        <label class="pill" id="wrap_${id}">
          <input type="radio" name="modalSize" id="${id}" value="${escapeHtml(val)}">
          <span class="pill-text">${escapeHtml(displayText)}</span>
          <span class="oos-badge d-none">FORA DE ESTOQUE</span>
        </label>
      </div>
    `;
  };

  // ===== sobrescreve applyComboIfPossible (max=0 quando estoque=0) =====
  window.applyComboIfPossible = function(){
    const color = MODAL_SELECTED.color ?? null;
    const size  = MODAL_SELECTED.size  ?? null;

    let matches = MODAL_COMBOS.filter(c =>
      (color === null || (c.cor || null) === color) &&
      (size  === null || (c.tamanho || null) === size)
    );

    if (!matches.length){
      MODAL_SELECTED.material = null;
      showMaterial('—');
      setCombo(null);
      updateCTA();
      return;
    }

    // material: só mostra se for único
    const materialSet = new Set(matches.map(c => (c.material ?? '')).map(String));
    if (materialSet.size === 1){
      const only = [...materialSet][0];
      if (only && only.trim() !== '') {
        MODAL_SELECTED.material = only;
        showMaterial(only);
      } else {
        MODAL_SELECTED.material = null;
        showMaterial('');
      }
    } else {
      MODAL_SELECTED.material = null;
      showMaterial('');
    }

    const preferred = pickPreferredCombo(matches);
    setCombo(preferred || null);

    // max baseado em estoque (inclusive 0)
    const q = $qty();
    if (q && preferred){
      q.min = '0';
      q.max = String(Math.max(0, Number(preferred.estoque ?? 0)));
      clampQtyToStock();
    }

    updateCTA();
  };

  // ===== sobrescreve refreshAvailability (cor -> tamanho + OOS) =====
  window.refreshAvailability = function(){
    const colors = document.querySelectorAll('#modalColorsContainer input[name="modalColor"]');
    const sizes  = document.querySelectorAll('#modalSizesContainer  input[name="modalSize"]');

    const mustColor = requiresPick('cor');
    const color = MODAL_SELECTED.color ?? null;

    // se precisa cor e não escolheu: trava tamanhos e limpa seleção
    if (mustColor && color === null){
      lockSizes(true);
      sizes.forEach(inp=>{
        if (inp.checked) inp.checked = false;
        inp.dataset.blocked = '1';
      });
      MODAL_SELECTED.size = null;
      const hid = document.getElementById('modalChosenSize');
      if (hid) hid.value = '';
      return;
    }
    lockSizes(false);

    // tamanhos de acordo com a cor selecionada
    sizes.forEach(inp=>{
      const pill  = inp.closest('label.pill');
      const badge = pill?.querySelector('.oos-badge');
      const sz = inp.value ? inp.value : null;

      const exists = hasCombo(color, sz);
      const stock  = exists ? sumStockFor(color, sz) : 0;

      // incompatível
      if (!exists){
        inp.disabled = true;
        inp.dataset.blocked = '1';
        pill?.classList.add('is-disabled');
        pill?.classList.remove('oos');
        badge?.classList.add('d-none');

        if (inp.checked){
          inp.checked = false;
          MODAL_SELECTED.size = null;
          const hid = document.getElementById('modalChosenSize');
          if (hid) hid.value = '';
        }
        return;
      }

      // existe, mas estoque 0
      if (stock <= 0){
        inp.disabled = true;
        inp.dataset.blocked = '1';
        pill?.classList.add('is-disabled','oos');
        badge?.classList.remove('d-none');

        if (inp.checked){
          inp.checked = false;
          MODAL_SELECTED.size = null;
          const hid = document.getElementById('modalChosenSize');
          if (hid) hid.value = '';
        }
        return;
      }

      // disponível
      inp.disabled = false;
      inp.dataset.blocked = '0';
      pill?.classList.remove('is-disabled','oos');
      badge?.classList.add('d-none');
    });

    // opcional: bloqueia cores incompatíveis quando já tem tamanho escolhido
    const size = MODAL_SELECTED.size ?? null;
    if (size !== null){
      colors.forEach(inp=>{
        const cr = inp.value ? inp.value : null;
        const ok = hasCombo(cr, size) && (sumStockFor(cr, size) > 0);
        const pill = inp.closest('label.pill');
        if (!ok){
          inp.dataset.blocked = '1';
          pill?.classList.add('disabled');
        } else {
          inp.dataset.blocked = '0';
          pill?.classList.remove('disabled');
        }
      });
    } else {
      colors.forEach(inp=>{
        inp.dataset.blocked = '0';
        inp.closest('label.pill')?.classList.remove('disabled');
      });
    }
  };

  // ===== sobrescreve setCombo (max e CTA dependem qty) =====
  window.setCombo = function(combo){
    MODAL_SELECTED.combo = combo;

    const hid = document.getElementById('modalModificationId');
    const q   = $qty();
    const padrao = MODAL_COMBOS.find(c => c.modificacao_id == null) || null;

    if (combo){
      hid.value = combo.modificacao_id ? String(combo.modificacao_id) : '0';
      renderModalPriceUI(combo.preco ?? 0);
    } else {
      hid.value = '0';
      if (padrao) renderModalPriceUI(padrao.preco ?? 0);
    }

    if (q){
      q.min = '0';
      if (combo){
        q.max = String(Math.max(0, Number(combo.estoque ?? 0)));
        q.title = `Estoque disponível: ${Math.max(0, Number(combo.estoque ?? 0))} unidade(s)`;
      } else {
        q.removeAttribute('max');
        q.title = '';
      }
      clampQtyToStock();
    }

    updateCTA();
  };

  // ===== quantidade (permite 0) =====
  window.increaseModalQuantity = function(){
    const q = $qty();
    if (!q) return;
    let v = getQty();
    const max = q.max ? parseInt(q.max,10) : 999;
    if (v < max) v += 1;
    q.value = String(v);
    updateCTA();
  };
  window.decreaseModalQuantity = function(){
    const q = $qty();
    if (!q) return;
    let v = getQty();
    if (v > 0) v -= 1;
    q.value = String(v);
    updateCTA();
  };

  // ===== sobrescreve addToCartFromModal (valida qty >= 1 e não destrava botão errado) =====
  window.addToCartFromModal = function(){
    const mustColor = requiresPick('cor');
    const mustSize  = requiresPick('tamanho');

    if (mustColor && !MODAL_SELECTED.color){
      markRequired('modalColorOptions', 'Selecione a cor primeiro.');
      return;
    }
    if (mustSize && MODAL_SELECTED.size === null){
      markRequired('modalSizeOptions', 'Selecione o tamanho.');
      return;
    }

    const combo = MODAL_SELECTED.combo;
    if (!combo){
      alert('Selecione uma variação válida.');
      return;
    }

    const estoque = Number(combo.estoque ?? 0);
    const qty = getQty();
    if (qty < 1){
      markRequired('modalQuantityBox', 'Informe a quantidade (mínimo 1).');
      return;
    }
    if (estoque > 0 && qty > estoque){
      setQty(estoque);
      clampQtyToStock();
      markRequired('modalQuantityBox', 'Quantidade acima do estoque.');
      updateCTA();
      return;
    }

    const produtoId = document.getElementById('modalProductId').value;
    const modIdRaw  = document.getElementById('modalModificationId').value;

    let modificacao_id = '0';
    if (modIdRaw && modIdRaw !== '0' && modIdRaw !== 'null') modificacao_id = modIdRaw;

    const sizeToSend = (MODAL_SELECTED.size ?? '');

    const addBtn = $btn();
    const originalHtml = addBtn?.innerHTML || '';
    if (addBtn){
      addBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adicionando...';
      addBtn.disabled = true;
    }

    fetch('carrinho.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: new URLSearchParams({
        acao: 'adicionar',
        produto_id: produtoId,
        modificacao_id: modificacao_id,
        quantidade: String(qty),
        tamanho: sizeToSend
      }).toString()
    })
    .then(async r => {
      const ct = r.headers.get('content-type') || '';
      if (ct.includes('application/json')) return r.json();
      const txt = await r.text();
      throw new Error('Resposta inesperada do servidor: ' + txt.slice(0, 200));
    })
    .then(data => {
      if (!data || !data.ok) throw new Error('Falha ao adicionar item.');

      document.getElementById('modalAddToCartForm').style.display = 'none';
      document.getElementById('modalSuccessMessage').style.display = 'block';
      updateCartCount();

      const toast = new bootstrap.Toast(document.getElementById('cartToast'));
      document.getElementById('toastProductName').textContent =
        document.getElementById('modalProductName').textContent;

      const imgEl = document.getElementById('modalProductImage');
      document.getElementById('toastProductImage').src = imgEl ? imgEl.src : (MODAL_FIRST_IMAGE_URL || '/placeholder.svg');

      toast.show();
    })
    .catch(err => {
      console.error('Erro ao adicionar ao carrinho:', err);
      alert('Erro ao adicionar produto ao carrinho: ' + err.message);
    })
    .finally(() => {
      if (addBtn){
        addBtn.innerHTML = originalHtml;
      }
      updateCTA(); // não destrava se qty=0 / estoque=0 / faltando seleção
    });
  };

  // ===== listeners (CAPTURE) para evitar conflito com os seus listeners antigos =====
  function bind(){
    if (window.__MODAL_UX_V2_BOUND) return;
    window.__MODAL_UX_V2_BOUND = true;

    const colorsWrap = document.getElementById('modalColorsContainer');
    const sizesWrap  = document.getElementById('modalSizesContainer');
    const qInput     = $qty();

    if (sizesWrap){
      // impede escolher tamanho antes de cor
      sizesWrap.addEventListener('click', function(e){
        const mustColor = requiresPick('cor');
        if (!mustColor) return;

        const label = e.target.closest('label.pill');
        const input = label?.querySelector('input[name="modalSize"]');
        if (!input) return;

        if (MODAL_SELECTED.color === null){
          e.preventDefault();
          e.stopImmediatePropagation();
          markRequired('modalColorOptions', 'Selecione a cor primeiro.');
        }
      }, true);

      sizesWrap.addEventListener('change', function(e){
        if (!(e.target && e.target.name === 'modalSize')) return;
        e.stopImmediatePropagation();

        const prev = MODAL_SELECTED.size;
        MODAL_SELECTED.size = e.target.checked ? (e.target.value || null) : null;

        const hid = document.getElementById('modalChosenSize');
        if (hid) hid.value = (MODAL_SELECTED.size ?? '');

        // zera só quando estiver TROCANDO de tamanho (já tinha um antes)
        if (prev !== null && prev !== MODAL_SELECTED.size){
          setQty(0);
        }

        MODAL_SELECTED.material = null;
        refreshAvailability();
        applyComboIfPossible();
        updateCTA();
      }, true);
    }

    if (colorsWrap){
      colorsWrap.addEventListener('change', function(e){
        if (!(e.target && e.target.name === 'modalColor')) return;
        e.stopImmediatePropagation();

        const prevColor = MODAL_SELECTED.color;
        MODAL_SELECTED.color = e.target.checked ? (e.target.value || null) : null;

        // ao trocar cor: limpa tamanho e zera qty (se já tinha tamanho)
        if (prevColor !== MODAL_SELECTED.color){
          const hadSize = MODAL_SELECTED.size !== null;
          MODAL_SELECTED.size = null;

          const hid = document.getElementById('modalChosenSize');
          if (hid) hid.value = '';

          document.querySelectorAll('#modalSizesContainer input[name="modalSize"]').forEach(i => i.checked = false);

          if (hadSize) setQty(0);
        }

        MODAL_SELECTED.material = null;
        refreshAvailability();
        applyComboIfPossible();
        updateCTA();
      }, true);
    }

    if (qInput){
      qInput.addEventListener('input', function(e){
        e.stopImmediatePropagation();
        clampQtyToStock();
        updateCTA();
      }, true);
    }

    const pm = document.getElementById('productModal');
    if (pm){
      pm.addEventListener('shown.bs.modal', function(){
        // trava tamanhos se precisar de cor
        if (requiresPick('cor') && MODAL_SELECTED.color === null) lockSizes(true);
        updateCTA();
      }, true);
    }
  }

  document.addEventListener('DOMContentLoaded', bind);
})();
</script>
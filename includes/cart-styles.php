<style>
    /* Estilos para o Card de Produto Clicável */
    .product-card {
        border: none;
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
        transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
        margin-bottom: 30px;
        background-color: var(--white);
        position: relative;
        cursor: pointer;
        transform-style: preserve-3d;
    }

    .product-card:hover {
        transform: translateY(-10px) scale(1.02);
        box-shadow: 0 20px 40px rgba(106, 13, 173, 0.15);
    }

    .product-card:active {
        transform: translateY(-5px) scale(0.98);
    }

    /* Imagem do produto */
    .product-img-container {
        position: relative;
        overflow: hidden;
        height: 300px;
    }

    .product-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 1.2s cubic-bezier(0.25, 1, 0.5, 1);
    }

    .product-card:hover .product-img {
        transform: scale(1.1);
    }

    /* Overlay com gradiente */
    .product-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: linear-gradient(to top, rgba(106, 13, 173, 0.8) 0%, transparent 100%);
        opacity: 0;
        transition: opacity 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    }

    .product-card:hover .product-overlay {
        opacity: 1;
    }

    /* Posicionamento do botão de adicionar ao carrinho */
    .product-actions {
        position: absolute;
        top: 15px;
        right: 15px;
        z-index: 10;
    }

    .cart-add-btn {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background-color: var(--white);
        color: var(--purple);
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.3s cubic-bezier(0.25, 1, 0.5, 1);
        text-decoration: none;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        border: none;
        cursor: pointer;
    }

    .cart-add-btn:hover {
        background-color: var(--gold);
        color: var(--black);
        transform: scale(1.1) rotate(90deg);
    }

    /* Conteúdo do card */
    .product-content {
        padding: 20px;
        text-align: center;
        position: relative;
        z-index: 1;
        background-color: var(--white);
        transition: transform 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    }

    .product-card:hover .product-content {
        transform: translateY(-5px);
    }

    .product-title {
        font-size: 1.2rem;
        margin-bottom: 10px;
        font-weight: 600;
        transition: color 0.3s ease;
    }

    .product-title a {
        color: var(--black);
        text-decoration: none;
        transition: all 0.3s ease;
    }

    .product-card:hover .product-title a {
        color: var(--purple);
    }

    .product-price {
        color: var(--purple);
        font-weight: 600;
        font-size: 1.1rem;
        transition: transform 0.3s ease;
    }

    .product-card:hover .product-price {
        transform: scale(1.05);
    }

    .product-category {
        color: #777;
        font-size: 0.9rem;
        margin-bottom: 10px;
    }

    /* Estilos para o carrinho */
    .cart-page {
        padding: 120px 0 60px;
    }

    .cart-title {
        font-size: 2.5rem;
        margin-bottom: 40px;
        color: var(--dark-purple);
        position: relative;
        display: inline-block;
    }

    .cart-title::after {
        content: '';
        position: absolute;
        bottom: -10px;
        left: 0;
        width: 60px;
        height: 3px;
        background: var(--purple);
    }

    .cart-table {
        margin-bottom: 0;
    }

    .cart-table th {
        background-color: var(--light-gold);
        color: var(--dark-purple);
        font-weight: 600;
        padding: 15px;
        border: none;
    }

    .cart-table td {
        vertical-align: middle;
        padding: 20px 15px;
        border-bottom: 1px solid rgba(0, 0, 0, 0.05);
    }

    .cart-product-img {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 8px;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        transition: all 0.3s ease;
    }

    .cart-product-img:hover {
        transform: scale(1.05);
    }

    .cart-product-name {
        font-weight: 600;
        margin-bottom: 5px;
        font-size: 1.1rem;
    }

    .cart-product-details {
        color: #777;
        font-size: 0.9rem;
    }

    .cart-price, .cart-subtotal {
        font-weight: 600;
        color: var(--purple);
        font-size: 1.1rem;
    }

    .cart-quantity-control {
        display: flex;
        align-items: center;
        max-width: 120px;
    }

    .cart-quantity-btn {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        background-color: #f5f5f5;
        border: none;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .cart-quantity-btn:hover {
        background-color: var(--purple);
        color: var(--white);
    }

    .cart-quantity-input {
        width: 40px;
        height: 30px;
        border: none;
        text-align: center;
        font-weight: 600;
        background: transparent;
    }

    .cart-remove-btn {
        color: #dc3545;
        background: none;
        border: none;
        font-size: 1.1rem;
        cursor: pointer;
        transition: all 0.3s ease;
    }

    .cart-remove-btn:hover {
        color: #bd2130;
        transform: scale(1.1);
    }

    .cart-actions {
        margin-top: 30px;
        display: flex;
        justify-content: space-between;
    }

    .btn-continue-shopping {
        background-color: var(--white);
        color: var(--purple);
        border: 1px solid var(--purple);
        padding: 10px 20px;
        border-radius: 30px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .btn-continue-shopping:hover {
        background-color: var(--purple);
        color: var(--white);
        transform: translateX(-5px);
    }

    .btn-clear-cart {
        background-color: var(--white);
        color: #dc3545;
        border: 1px solid #dc3545;
        padding: 10px 20px;
        border-radius: 30px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .btn-clear-cart:hover {
        background-color: #dc3545;
        color: var(--white);
    }

    .cart-summary {
        background-color: #f9f9f9;
        padding: 30px;
        border-radius: 10px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
    }

    .cart-summary-title {
        font-size: 1.5rem;
        margin-bottom: 25px;
        color: var(--dark-purple);
        position: relative;
        padding-bottom: 10px;
    }

    .cart-summary-title::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        width: 40px;
        height: 2px;
        background: var(--purple);
    }

    .cart-summary-row {
        display: flex;
        justify-content: space-between;
        margin-bottom: 15px;
    }

    .cart-summary-label {
        color: #555;
    }

    .cart-summary-value {
        font-weight: 600;
        color: #333;
    }

    .cart-summary-total {
        border-top: 1px solid rgba(0, 0, 0, 0.1);
        padding-top: 15px;
        margin-top: 15px;
    }

    .cart-summary-total-label {
        font-weight: 700;
        color: #333;
        font-size: 1.1rem;
    }

    .cart-summary-total-value {
        font-weight: 700;
        color: var(--purple);
        font-size: 1.3rem;
    }

    .checkout-btn {
        display: block;
        width: 100%;
        padding: 15px;
        background-color: var(--purple);
        color: var(--white);
        border: none;
        border-radius: 30px;
        font-weight: 600;
        margin-top: 20px;
        transition: all 0.3s ease;
        text-align: center;
        text-decoration: none;
    }

    .checkout-btn:hover {
        background-color: var(--dark-purple);
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(106, 13, 173, 0.3);
        color: var(--white);
    }

    .empty-cart {
        text-align: center;
        padding: 60px 0;
    }

    .empty-cart-icon {
        font-size: 5rem;
        color: rgba(106, 13, 173, 0.2);
        margin-bottom: 20px;
    }

    .empty-cart-message {
        font-size: 1.5rem;
        margin-bottom: 30px;
        color: #555;
    }

    .empty-cart-btn {
        background-color: var(--purple);
        color: var(--white);
        padding: 12px 30px;
        border-radius: 30px;
        font-weight: 600;
        transition: all 0.3s ease;
        display: inline-block;
        text-decoration: none;
    }

    .empty-cart-btn:hover {
        background-color: var(--dark-purple);
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(106, 13, 173, 0.3);
        color: var(--white);
    }

    /* Responsividade */
    @media (max-width: 991px) {
        .cart-page {
            padding: 100px 0 50px;
        }
        
        .cart-title {
            font-size: 2rem;
        }
        
        .cart-summary {
            margin-top: 30px;
        }
    }

    @media (max-width: 767px) {
        .cart-page {
            padding: 80px 0 40px;
        }
        
        .cart-title {
            font-size: 1.8rem;
        }
        
        .cart-table th:nth-child(3),
        .cart-table td:nth-child(3) {
            display: none;
        }
        
        .cart-product-img {
            width: 60px;
            height: 60px;
        }
        
        .cart-product-name {
            font-size: 1rem;
        }
        
        .cart-actions {
            flex-direction: column;
            gap: 15px;
        }
        
        .btn-continue-shopping,
        .btn-clear-cart {
            width: 100%;
            text-align: center;
        }
    }

    @media (max-width: 575px) {
        .cart-table th:nth-child(4),
        .cart-table td:nth-child(4) {
            display: none;
        }
    }
</style>

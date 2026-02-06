<style>
    /* ===== VARIÁVEIS GLOBAIS ===== */
    :root {
        --purple: #6a0dad;
        --light-purple: #9b59b6;
        --dark-purple: #4a0072;
        --gold: #d4af37;
        --black: #000000;
        --white: #ffffff;
        --light-gold: #f8f0dd;
        --gray-100: #f8f9fa;
        --gray-200: #e9ecef;
        --gray-300: #dee2e6;
        --gray-400: #ced4da;
        --gray-500: #adb5bd;
        --gray-600: #6c757d;
        --gray-700: #495057;
        --gray-800: #343a40;
        --gray-900: #212529;
        --font-primary: 'Montserrat', sans-serif;
        --font-display: 'Playfair Display', serif;
        --transition: all 0.3s ease;
        --shadow-sm: 0 2px 10px rgba(0, 0, 0, 0.05);
        --shadow-md: 0 5px 20px rgba(0, 0, 0, 0.08);
        --shadow-lg: 0 10px 30px rgba(0, 0, 0, 0.1);
    }

    /* ===== RESET & BASE STYLES ===== */
    body {
        font-family: var(--font-primary);
        color: var(--gray-800);
        background-color: var(--white);
        line-height: 1.6;
        overflow-x: hidden;
        font-weight: 300;
    }

    h1,
    h2,
    h3,
    h4,
    h5,
    h6 {
        font-family: var(--font-display);
        font-weight: 400;
        line-height: 1.3;
        color: var(--gray-900);
    }

    a {
        color: var(--purple);
        text-decoration: none;
        transition: var(--transition);
    }

    a:hover {
        color: var(--dark-purple);
    }

    img {
        max-width: 100%;
    }

    .btn {
        border-radius: 0;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.85rem;
        font-weight: 500;
        padding: 12px 30px;
        transition: var(--transition);
    }

    .btn-purple {
        background-color: var(--purple);
        color: var(--white);
        border: 1px solid var(--purple);
    }

    .btn-purple:hover {
        background-color: transparent;
        color: var(--purple);
    }

    .btn-outline-purple {
        background-color: transparent;
        color: var(--purple);
        border: 1px solid var(--purple);
    }

    .btn-outline-purple:hover {
        background-color: var(--purple);
        color: var(--white);
    }

    .section-title {
        position: relative;
        margin-bottom: 3rem;
        font-weight: 300;
        text-align: center;
    }



    /* ===== CUSTOM CURSOR ===== */
    .custom-cursor {
        position: fixed;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background-color: var(--purple);
        pointer-events: none;
        z-index: 9999;
        transform: translate(-50%, -50%);
        transition: width 0.3s, height 0.3s, background-color 0.3s;
        mix-blend-mode: difference;
    }

    .custom-cursor.expand {
        width: 30px;
        height: 30px;
        background-color: rgba(106, 13, 173, 0.2);
        border: 1px solid var(--purple);
    }

    /* ===== HERO SECTION ===== */
    .hero {
        height: 100vh;
        background: linear-gradient(rgba(0, 0, 0, 0.5), rgba(0, 0, 0, 0.5)), url('/placeholder.svg?height=1080&width=1920') center/cover no-repeat;
        display: flex;
        align-items: center;
        position: relative;
    }

    .hero-content {
        position: relative;
        z-index: 2;
    }

    .hero h1 {
        font-size: 3.5rem;
        font-weight: 300;
        margin-bottom: 1.5rem;
        color: var(--white);
    }

    .hero p {
        font-size: 1.2rem;
        margin-bottom: 2rem;
        color: var(--white);
        font-weight: 300;
    }

    /* ===== ABOUT SECTION ===== */
    .about-section {
        padding: 100px 0;
        background-color: var(--white);
    }

    .about-image {
        position: relative;
        overflow: hidden;
    }

    .about-image img {
        transition: transform 0.8s ease;
    }

    .about-image:hover img {
        transform: scale(1.03);
    }

    .about-content {
        padding-left: 2rem;
    }

    .about-content h2 {
        font-weight: 300;
        margin-bottom: 1.5rem;
    }

    .about-content p {
        margin-bottom: 1.5rem;
        font-weight: 300;
        color: var(--gray-700);
    }

    /* ===== FEATURED PRODUCTS ===== */
    .featured-products {
        padding: 100px 0;
        background-color: var(--gray-100);
    }

    .product-card {
        background-color: var(--white);
        margin-bottom: 30px;
        position: relative;
        overflow: hidden;
        transition: var(--transition);
        box-shadow: var(--shadow-sm);
    }

    .product-card:hover {
        box-shadow: var(--shadow-md);
        transform: translateY(-5px);
    }

    .product-img-container {
        position: relative;
        overflow: hidden;
    }

    .product-img {
        width: 100%;
        height: 300px;
        object-fit: cover;
        transition: transform 0.5s ease;
    }

    .product-card:hover .product-img {
        transform: scale(1.05);
    }

    .product-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.1);
        opacity: 0;
        transition: var(--transition);
    }

    .product-card:hover .product-overlay {
        opacity: 1;
    }

    .product-actions {
        position: absolute;
        bottom: -50px;
        right: 20px;
        transition: var(--transition);
    }

    .product-card:hover .product-actions {
        bottom: 20px;
    }

    .cart-add-btn {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background-color: var(--white);
        border: none;
        color: var(--purple);
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: var(--shadow-sm);
        transition: var(--transition);
    }

    .cart-add-btn:hover {
        background-color: var(--purple);
        color: var(--white);
    }

    .product-content {
        padding: 20px;
    }

    .product-title {
        font-size: 1.1rem;
        margin-bottom: 5px;
        font-weight: 400;
    }

    .product-title a {
        color: var(--gray-900);
    }

    .product-title a:hover {
        color: var(--purple);
    }

    .product-category {
        color: var(--gray-600);
        font-size: 0.9rem;
        margin-bottom: 10px;
    }

    .product-price {
        color: var(--purple);
        font-weight: 500;
        margin-bottom: 0;
    }

    /* ===== TESTIMONIALS ===== */
    .testimonials {
        padding: 100px 0;
        background-color: var(--white);
    }

    .testimonial-item {
        text-align: center;
        padding: 30px;
        background-color: var(--white);
        box-shadow: var(--shadow-sm);
        transition: var(--transition);
        margin: 15px 0;
    }

    .testimonial-item:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-md);
    }

    .testimonial-image {
        width: 70px;
        height: 70px;
        border-radius: 50%;
        margin: 0 auto 20px;
        overflow: hidden;
        border: 1px solid var(--gray-300);
    }

    .testimonial-text {
        font-style: italic;
        margin-bottom: 20px;
        color: var(--gray-700);
        position: relative;
    }

    .testimonial-text::before {
        content: '"';
        font-size: 50px;
        color: var(--gray-300);
        position: absolute;
        top: -20px;
        left: -15px;
        font-family: var(--font-display);
    }

    .testimonial-name {
        font-weight: 500;
        margin-bottom: 5px;
    }

    .testimonial-position {
        color: var(--gray-600);
        font-size: 0.9rem;
    }

    /* ===== NEWSLETTER/REVENDEDOR SECTION ===== */
    .newsletter {
        padding: 100px 0;
        background: linear-gradient(rgba(74, 0, 114, 0.9), rgba(106, 13, 173, 0.9)), url('/placeholder.svg?height=800&width=1920') center/cover no-repeat;
        position: relative;
    }

    .newsletter-content {
        max-width: 600px;
        margin: 0 auto;
        text-align: center;
    }

    .newsletter-inner {
        background: rgba(255, 255, 255, 0.05);
        backdrop-filter: blur(10px);
        border-radius: 0;
        padding: 50px;
        border: 1px solid rgba(255, 255, 255, 0.1);
    }

    .newsletter-title {
        color: var(--white);
        font-size: 2.5rem;
        font-weight: 300;
        margin-bottom: 1.5rem;
    }

    .newsletter-divider {
        width: 50px;
        height: 1px;
        background: var(--white);
        margin: 20px auto;
    }

    .newsletter-description {
        color: var(--white);
        font-size: 1.1rem;
        line-height: 1.6;
        margin-bottom: 30px;
        opacity: 0.9;
    }

    .earnings-preview {
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 0;
        padding: 15px 25px;
        margin-bottom: 30px;
        border: 1px solid rgba(255, 255, 255, 0.1);
    }

    .earnings-icon {
        font-size: 2rem;
        color: var(--white);
        margin-right: 15px;
    }

    .earnings-text {
        display: flex;
        flex-direction: column;
        text-align: left;
    }

    .earnings-label {
        color: var(--white);
        opacity: 0.7;
        font-size: 0.9rem;
    }

    .earnings-value {
        color: var(--white);
        font-size: 1.5rem;
        font-weight: 300;
    }

    .newsletter-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: transparent;
        color: var(--white);
        font-weight: 400;
        font-size: 0.9rem;
        padding: 12px 30px;
        border: 1px solid var(--white);
        text-decoration: none;
        text-transform: uppercase;
        letter-spacing: 2px;
        transition: var(--transition);
    }

    .newsletter-btn:hover {
        background: var(--white);
        color: var(--purple);
    }

    .newsletter-btn i {
        margin-left: 10px;
        transition: transform 0.3s ease;
    }

    .newsletter-btn:hover i {
        transform: translateX(5px);
    }

    /* ===== FOOTER ===== */
    .footer {
        padding: 80px 0 30px;
        background-color: var(--black);
        color: var(--white);
    }

    .footer-logo {
        font-family: var(--font-display);
        font-weight: 400;
        font-size: 1.8rem;
        color: var(--white);
        margin-bottom: 20px;
        display: inline-block;
    }

    .footer-text {
        color: var(--gray-500);
        margin-bottom: 30px;
    }

    .footer-title {
        color: var(--white);
        margin-bottom: 25px;
        position: relative;
        padding-bottom: 10px;
        font-weight: 300;
        font-size: 1.2rem;
    }

    .footer-title::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        width: 30px;
        height: 1px;
        background: var(--purple);
    }

    .footer-links {
        list-style: none;
        padding: 0;
        margin: 0;
    }

    .footer-links li {
        margin-bottom: 15px;
    }

    .footer-links a {
        color: var(--gray-500);
        text-decoration: none;
        transition: var(--transition);
        position: relative;
        padding-left: 0;
    }

    .footer-links a:hover {
        color: var(--white);
        padding-left: 5px;
    }

    .footer-contact {
        margin-bottom: 15px;
        display: flex;
        align-items: flex-start;
    }

    .footer-contact i {
        color: var(--purple);
        margin-right: 15px;
        font-size: 16px;
    }

    .footer-contact span {
        color: var(--gray-500);
    }

    .social-links {
        margin-top: 30px;
    }

    .social-links a {
        display: inline-block;
        width: 36px;
        height: 36px;
        background-color: transparent;
        color: var(--white);
        border: 1px solid var(--gray-700);
        border-radius: 50%;
        text-align: center;
        line-height: 36px;
        margin-right: 10px;
        transition: var(--transition);
    }

    .social-links a:hover {
        background-color: var(--purple);
        color: var(--white);
        border-color: var(--purple);
    }

    .copyright {
        text-align: center;
        padding-top: 30px;
        margin-top: 50px;
        border-top: 1px solid var(--gray-800);
        color: var(--gray-600);
        font-size: 0.9rem;
    }

    /* ===== CATALOG PAGE ===== */
    .catalog-section {
        padding: 100px 0;
        background-color: var(--white);
    }

    .catalog-section .card {
        border: none;
        border-radius: 0;
        box-shadow: var(--shadow-sm);
    }

    .catalog-section .card-body {
        padding: 25px;
    }

    .catalog-section .list-unstyled li {
        margin-bottom: 12px;
    }

    .catalog-section .list-unstyled a {
        color: var(--gray-700);
        transition: var(--transition);
    }

    .catalog-section .list-unstyled a:hover {
        color: var(--purple);
    }

    .text-purple {
        color: var(--purple) !important;
    }

    /* ===== PRODUCT PAGE ===== */
    .breadcrumb {
        background-color: transparent;
        padding: 0;
        margin-bottom: 30px;
    }

    .breadcrumb-item a {
        color: var(--gray-600);
    }

    .breadcrumb-item.active {
        color: var(--gray-900);
    }

    .produto-galeria {
        margin-bottom: 30px;
    }

    .produto-imagem-principal {
        margin-bottom: 20px;
    }

    .produto-imagem-principal img {
        width: 100%;
        height: auto;
        object-fit: cover;
    }

    .produto-miniaturas {
        display: flex;
        flex-wrap: wrap;
    }

    .miniatura {
        width: 80px;
        height: 80px;
        margin-right: 10px;
        margin-bottom: 10px;
        cursor: pointer;
        border: 1px solid var(--gray-300);
        transition: var(--transition);
    }

    .miniatura.active {
        border-color: var(--purple);
    }

    .miniatura img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .produto-preco {
        color: var(--purple);
        font-weight: 400;
        font-size: 1.8rem;
        margin-bottom: 5px;
    }

    .form-check-input:checked {
        background-color: var(--purple);
        border-color: var(--purple);
    }

    .input-group {
        border: 1px solid var(--gray-300);
    }

    .input-group button {
        background-color: transparent;
        border: none;
        color: var(--gray-700);
    }

    .input-group input {
        border: none;
        text-align: center;
    }

    /* ===== CART PAGE ===== */
    .cart-card {
        border: none;
        border-radius: 0;
        box-shadow: var(--shadow-sm);
        margin-bottom: 30px;
    }

    .cart-card-header {
        background-color: var(--white);
        border-bottom: 1px solid var(--gray-200);
        padding: 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .cart-card-title {
        font-weight: 400;
        margin-bottom: 0;
    }

    .cart-table th {
        font-weight: 400;
        color: var(--gray-700);
        border-top: none;
        padding: 15px;
        background-color: var(--gray-100);
    }

    .cart-table td {
        vertical-align: middle;
        padding: 15px;
    }

    .cart-product-img {
        width: 80px;
        height: 80px;
        object-fit: cover;
    }

    .cart-product-name {
        font-weight: 400;
        margin-bottom: 5px;
    }

    .cart-product-details {
        color: var(--gray-600);
        font-size: 0.9rem;
    }

    .cart-price,
    .cart-subtotal {
        font-weight: 400;
        color: var(--purple);
    }

    .cart-quantity-control {
        display: flex;
        align-items: center;
        border: 1px solid var(--gray-300);
    }

    .cart-quantity-btn {
        width: 30px;
        height: 30px;
        background-color: transparent;
        border: none;
        color: var(--gray-700);
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }

    .cart-quantity-input {
        width: 40px;
        text-align: center;
        border: none;
        font-weight: 400;
        background: transparent;
        color: var(--gray-800);
    }

    .cart-remove-btn {
        background: none;
        border: none;
        color: var(--gray-500);
        transition: var(--transition);
    }

    .cart-remove-btn:hover {
        color: #dc3545;
    }

    .cart-action-btn {
        padding: 10px 20px;
        border-radius: 0;
        font-weight: 400;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.8rem;
    }

    .btn-continue-shopping {
        background-color: transparent;
        color: var(--gray-800);
        border: 1px solid var(--gray-300);
    }

    .btn-continue-shopping:hover {
        background-color: var(--gray-100);
    }

    .btn-clear-cart {
        background-color: transparent;
        color: #dc3545;
        border: 1px solid #dc3545;
    }

    .btn-clear-cart:hover {
        background-color: #dc3545;
        color: var(--white);
    }

    .order-summary-card {
        border: none;
        border-radius: 0;
        box-shadow: var(--shadow-sm);
    }

    .order-summary-header {
        background: var(--purple);
        color: var(--white);
        padding: 20px;
    }

    .order-summary-title {
        margin-bottom: 0;
        font-weight: 300;
    }

    .order-summary-body {
        padding: 25px;
    }

    .order-summary-row {
        display: flex;
        justify-content: space-between;
        margin-bottom: 15px;
    }

    .order-summary-label {
        color: var(--gray-700);
    }

    .order-summary-value {
        font-weight: 400;
        color: var(--gray-800);
    }

    .order-summary-total-label {
        font-weight: 500;
        color: var(--gray-800);
        font-size: 1.1rem;
    }

    .order-summary-total-value {
        font-weight: 500;
        color: var(--purple);
        font-size: 1.1rem;
    }

    .coupon-section,
    .shipping-section {
        margin-top: 20px;
        padding-top: 20px;
        border-top: 1px solid var(--gray-200);
    }

    .coupon-title,
    .shipping-title {
        font-weight: 400;
        margin-bottom: 15px;
        color: var(--gray-800);
    }

    .coupon-form,
    .shipping-form {
        display: flex;
        margin-bottom: 15px;
    }

    .coupon-input,
    .shipping-input {
        flex-grow: 1;
        border: 1px solid var(--gray-300);
        padding: 10px 15px;
        font-size: 0.9rem;
    }

    .coupon-btn,
    .shipping-btn {
        background-color: var(--purple);
        color: var(--white);
        border: none;
        padding: 10px 20px;
        font-weight: 400;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.8rem;
    }

    .checkout-btn {
        background: var(--purple);
        color: var(--white);
        border: none;
        padding: 15px 30px;
        font-weight: 400;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.9rem;
        width: 100%;
        margin-top: 20px;
        transition: var(--transition);
    }

    .checkout-btn:hover {
        background: var(--dark-purple);
    }

    .empty-cart {
        text-align: center;
        padding: 50px 0;
    }

    .empty-cart-icon {
        font-size: 4rem;
        color: var(--gray-300);
        margin-bottom: 20px;
    }

    .empty-cart-message {
        font-size: 1.5rem;
        color: var(--gray-700);
        margin-bottom: 30px;
        font-weight: 300;
    }

    .empty-cart-btn {
        background-color: var(--purple);
        color: var(--white);
        border: none;
        padding: 12px 30px;
        font-weight: 400;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.9rem;
        transition: var(--transition);
        display: inline-block;
    }

    .empty-cart-btn:hover {
        background-color: var(--dark-purple);
    }

    /* ===== REVENDEDOR PAGE ===== */
    .revendedor-hero {
        padding: 150px 0 100px;

        color: var(--white);
        position: relative;
    }

    .revendedor-hero .background-video {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        object-fit: cover;
        z-index: 0;
    }

    .revendedor-hero .container {
        position: relative;
        z-index: 1;
    }


    .counter-box {
        background-color: rgba(106, 13, 173, 0.3);
        padding: 20px;
        border-radius: 0;
        display: inline-block;
        margin-top: 30px;
        border: 1px solid rgba(255, 255, 255, 0.1);
    }

    .counter-value {
        font-size: 2rem;
        font-weight: 300;
        color: var(--white);
    }

    .step-box {
        background-color: var(--white);
        border-radius: 0;
        padding: 30px;
        text-align: center;
        box-shadow: var(--shadow-sm);
        transition: var(--transition);
        height: 100%;
        border: 1px solid var(--gray-200);
    }

    .step-box:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-md);
    }

    .step-number {
        width: 50px;
        height: 50px;
        background-color: var(--purple);
        color: var(--white);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        font-weight: 400;
        margin: 0 auto 20px;
    }

    .benefit-item {
        display: flex;
        align-items: flex-start;
        margin-bottom: 30px;
        background-color: var(--white);
        padding: 20px;
        border-radius: 0;
        box-shadow: var(--shadow-sm);
        transition: var(--transition);
        border: 1px solid var(--gray-200);
    }

    .benefit-item:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-md);
    }

    .benefit-icon {
        min-width: 40px;
        height: 40px;
        background-color: var(--gray-100);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 20px;
        color: var(--purple);
        font-size: 1rem;
    }

    .earnings-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        overflow: hidden;
        box-shadow: var(--shadow-sm);
    }

    .earnings-table th {
        background-color: var(--purple);
        color: var(--white);
        padding: 15px;
        text-align: left;
        font-weight: 400;
    }

    .earnings-table td {
        padding: 15px;
        border-bottom: 1px solid var(--gray-200);
    }

    .earnings-table tr:nth-child(even) {
        background-color: var(--gray-100);
    }

    .earnings-table tr:last-child td {
        border-bottom: none;
    }

    .earnings-table tr.total-row {
        background-color: var(--gray-100);
        font-weight: 500;
    }

    .info-card {
        background-color: var(--white);
        border-radius: 0;
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: var(--shadow-sm);
        transition: var(--transition);
        border: 1px solid var(--gray-200);
    }

    .info-card:hover {
        transform: translateY(-5px);
        box-shadow: var(--shadow-md);
    }

    .info-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 25px;
        height: 25px;
        background-color: var(--gray-100);
        border-radius: 50%;
        margin-right: 10px;
        color: var(--purple);
    }

    .atacado-box {
        background: var(--purple);
        color: var(--white);
        border-radius: 0;
        padding: 30px;
        margin-top: 40px;
    }

    .atacado-item {
        display: flex;
        align-items: center;
        margin-bottom: 15px;
    }

    .atacado-icon {
        color: var(--white);
        margin-right: 15px;
    }

    .form-section {
        background-color: var(--white);
        padding: 80px 0;
    }

    .form-container {
        background-color: var(--gray-100);
        border-radius: 0;
        padding: 40px;
        box-shadow: var(--shadow-sm);
        border: 1px solid var(--gray-200);
    }

    .form-title {
        text-align: center;
        margin-bottom: 30px;
        color: var(--gray-900);
        font-weight: 300;
    }

    .form-control {
        border: 1px solid var(--gray-300);
        border-radius: 0;
        padding: 12px 15px;
        margin-bottom: 20px;
    }

    .form-control:focus {
        border-color: var(--purple);
        box-shadow: none;
    }

    .form-label {
        font-weight: 400;
        margin-bottom: 8px;
        color: var(--gray-800);
    }

    .submit-btn {
        background: var(--purple);
        color: var(--white);
        border: none;
        border-radius: 0;
        padding: 15px 30px;
        font-weight: 400;
        text-transform: uppercase;
        letter-spacing: 1px;
        font-size: 0.9rem;
        transition: var(--transition);
        width: 100%;
        margin-top: 20px;
    }

    .submit-btn:hover {
        background: var(--dark-purple);
    }

    .required-field {
        color: #dc3545;
    }

    .tip-box {
        background-color: var(--gray-100);
        border-left: 3px solid var(--purple);
        padding: 15px;
        border-radius: 0;
        margin-top: 30px;
    }

    .tip-title {
        font-weight: 500;
        color: var(--gray-900);
        margin-bottom: 10px;
    }

    /* ===== RESPONSIVE STYLES ===== */
    @media (max-width: 991px) {
        .hero h1 {
            font-size: 2.5rem;
        }

        .about-content {
            padding-left: 0;
            margin-top: 30px;
        }

        .newsletter-inner {
            padding: 30px;
        }

        .newsletter-title {
            font-size: 2rem;
        }
    }

    @media (max-width: 767px) {
        .hero h1 {
            font-size: 2rem;
        }

        .hero p {
            font-size: 1rem;
        }

        .section-title {
            font-size: 1.8rem;
        }

        .newsletter-inner {
            padding: 25px;
        }

        .earnings-preview {
            flex-direction: column;
            text-align: center;
        }

        .earnings-icon {
            margin-right: 0;
            margin-bottom: 10px;
        }

        .earnings-text {
            text-align: center;
        }
    }
</style>

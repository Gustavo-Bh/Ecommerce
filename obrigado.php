<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
iniciarSessao();

// Verificar se há um ID de pedido
$pedido_id = isset($_GET['pedido']) ? intval($_GET['pedido']) : 0;

// Buscar informações do pedido se houver ID
$pedido = null;
if ($pedido_id > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM Pedidos WHERE id = :id");
        $stmt->bindParam(':id', $pedido_id);
        $stmt->execute();
        $pedido = $stmt->fetch();
    } catch (PDOException $e) {
        // Ignorar erro e continuar
    }
}

// Título da página
$titulo_pagina = "Pedido Confirmado";

// Incluir cabeçalho
require_once 'includes/header.php';
?>

<style>
    .thank-you-section {
        padding: 100px 0;
        background-color: #f9f9f9;
        text-align: center;
    }
    
    .thank-you-container {
        max-width: 800px;
        margin: 0 auto;
        background-color: #fff;
        border-radius: 12px;
        box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
        padding: 50px;
    }
    
    .thank-you-icon {
        font-size: 5rem;
        color: #7952b3;
        margin-bottom: 30px;
    }
    
    .thank-you-title {
        font-size: 2.5rem;
        font-weight: 700;
        color: #333;
        margin-bottom: 20px;
    }
    
    .thank-you-message {
        font-size: 1.2rem;
        color: #666;
        margin-bottom: 30px;
        line-height: 1.6;
    }
    
    .order-details {
        background-color: #f8f9fa;
        border-radius: 8px;
        padding: 25px;
        margin-bottom: 30px;
        text-align: left;
    }
    
    .order-number {
        font-size: 1.2rem;
        font-weight: 600;
        color: #333;
        margin-bottom: 15px;
    }
    
    .order-status {
        display: inline-block;
        background-color: #ffc107;
        color: #212529;
        font-weight: 500;
        padding: 5px 15px;
        border-radius: 20px;
        font-size: 0.9rem;
        margin-bottom: 15px;
    }
    
    .order-info {
        margin-bottom: 5px;
        color: #666;
    }
    
    .whatsapp-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background-color: #25d366;
        color: white;
        border: none;
        border-radius: 8px;
        padding: 12px 25px;
        font-weight: 600;
        font-size: 1.1rem;
        margin-bottom: 20px;
        transition: all 0.2s;
        text-decoration: none;
    }
    
    .whatsapp-button:hover {
        background-color: #128c7e;
        transform: translateY(-2px);
        box-shadow: 0 5px 15px rgba(37, 211, 102, 0.2);
        color: white;
    }
    
    .whatsapp-button i {
        margin-right: 10px;
        font-size: 1.3rem;
    }
    
    .continue-shopping {
        display: inline-block;
        color: #7952b3;
        font-weight: 500;
        margin-top: 20px;
        text-decoration: none;
        transition: all 0.2s;
    }
    
    .continue-shopping:hover {
        color: #6741a2;
        text-decoration: underline;
    }
    
    .continue-shopping i {
        margin-right: 5px;
    }
</style>

<section class="thank-you-section">
    <div class="thank-you-container">
        <div class="thank-you-icon">
            <i class="fas fa-check-circle"></i>
        </div>
        
        <h1 class="thank-you-title">Obrigado pela sua compra!</h1>
        
        <p class="thank-you-message">
            Seu pedido foi recebido com sucesso. Em breve entraremos em contato para confirmar os detalhes e finalizar o pagamento.
        </p>
        
        <?php if ($pedido): ?>
            <div class="order-details">
                <div class="order-number">Pedido #<?php echo $pedido_id; ?></div>
                <div class="order-status">Pendente</div>
                <div class="order-info"><strong>Data:</strong> <?php echo date('d/m/Y H:i', strtotime($pedido['data_criacao'])); ?></div>
                <div class="order-info"><strong>Nome:</strong> <?php echo $pedido['nome_cliente']; ?></div>
                <div class="order-info"><strong>Telefone:</strong> <?php echo $pedido['telefone_cliente']; ?></div>
            </div>
        <?php endif; ?>
        
        <a href="https://api.whatsapp.com/send?phone=5531986078574" class="whatsapp-button">
            <i class="fab fa-whatsapp"></i> Falar pelo WhatsApp
        </a>
        
        <p>
            Se você tiver alguma dúvida sobre seu pedido, entre em contato conosco pelo WhatsApp.
        </p>
        
        <a href="index.php" class="continue-shopping">
            <i class="fas fa-arrow-left"></i> Voltar para a loja
        </a>
    </div>
</section>

<?php require_once 'includes/footer.php'; ?>

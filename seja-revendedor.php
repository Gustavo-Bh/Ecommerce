<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
iniciarSessao();

// Obter total REAL de vendas aprovadas dos revendedores (somente valor_venda)
$stmt = $pdo->prepare("
  SELECT COALESCE(SUM(vc.valor_venda), 0) AS total
  FROM vendas_cupom vc
  WHERE vc.status IN ('APROVADA','APROVADO','approved')
");
$stmt->execute();
$resultado = $stmt->fetch(PDO::FETCH_ASSOC);
$total_vendas = (float)($resultado['total'] ?? 0.0);


// Título da página
$titulo_pagina = 'Seja afiliado';

// Incluir cabeçalho
require_once 'includes/header.php';
?>
<!-- Hero Section -->
<section class="revendedor-hero">
    <video autoplay muted loop playsinline class="background-video">
        <source src="uploads/site/revendedor.mp4" type="video/mp4">
        Seu navegador não suporta vídeos HTML5.
    </video>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8 text-center">
                <h1 class="display-4 mb-4 hero-title">Transforme Joias em Lucro Extra</h1>
                <p class="lead mb-5 hero-subtitle">Junte-se à nossa rede exclusiva de revendedores afiliados e transforme seu tempo livre em uma oportunidade de negócio lucrativa sem investir nem 1 centavo.</p>
                <div class="counter-box">
                    <p class="mb-2">Total já ganho por afiliados:</p>
                    <div class="counter-value" id="totalEarnings">R$ <?php echo number_format($total_vendas, 2, ',', '.'); ?></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Como Funciona Section -->
<section class="py-5 py-md-7 bg-white">
    <div class="container">
        <h2 class="section-title">Como Funciona?</h2>
        <div class="row">
            <div class="col-md-4 mb-4">
                <div class="step-box">
                    <div class="step-number">1</div>
                    <h3 class="h4 mb-3">Cadastre-se</h3>
                    <p>Preencha o formulário e faça parte da nossa equipe de parceiros exclusivos amoraAmora.</p>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="step-box">
                    <div class="step-number">2</div>
                    <h3 class="h4 mb-3">Divulgue</h3>
                    <p>Utilize nosso site para promover nossas joias em suas redes sociais ou WhatsApp.</p>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="step-box">
                    <div class="step-number">3</div>
                    <h3 class="h4 mb-3">Ganhe Comissões</h3>
                    <p>A cada três vendas realizadas, você recebe uma comissão de 20 % sobre o valor liquido, paga diretamente em sua conta bancária via Pix.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Benefícios Section -->
<section class="py-5 py-md-7 bg-light">
    <div class="container">
        <h2 class="section-title">Benefícios Exclusivos</h2>
        <div class="row">
            <div class="col-lg-6 mb-4">
                <div class="benefit-item">
                    <div class="benefit-icon">
                        <i class="fas fa-percentage"></i>
                    </div>
                    <div>
                        <h3 class="h5 mb-2">Comissão Atrativa</h3>
                        <p class="mb-0">Ganhe uma porcentagem significativa sobre cada venda realizada, sem precisar investir em estoque.</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 mb-4">
                <div class="benefit-item">
                    <div class="benefit-icon">
                        <i class="fas fa-gem"></i>
                    </div>
                    <div>
                        <h3 class="h5 mb-2">Joias de Qualidade</h3>
                        <p class="mb-0">Trabalhe com peças elegantes, modernas e de alta qualidade, que encantam todos os tipos de clientes.</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 mb-4">
                <div class="benefit-item">
                    <div class="benefit-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div>
                        <h3 class="h5 mb-2">Flexibilidade Total</h3>
                        <p class="mb-0">Venda de onde e quando quiser! Nosso sistema permite que você trabalhe no seu tempo, sem comprometer sua rotina.</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 mb-4">
                <div class="benefit-item">
                    <div class="benefit-icon">
                        <i class="fas fa-headset"></i>
                    </div>
                    <div>
                        <h3 class="h5 mb-2">Suporte Completo</h3>
                        <p class="mb-0">Tenha acesso a todo o nosso material promocional de alta qualidade e conte com nossa assessoria estratégica para impulsionar suas vendas.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Calculadora de Ganhos Section -->
<section class="py-5 py-md-7 bg-white">
    <div class="container">
        <h2 class="section-title">Calcule Seus Ganhos</h2>
        <div class="row justify-content-center">
            <div class="col-lg-8">
               <div class="calculator-box">
  <div class="row align-items-center">
    <div class="col-md-6">
      <div class="calculator-input-group">
        <label for="qtdVendas" class="calculator-label">Número de vendas</label>
        <div class="input-group">
          <span class="input-group-text">#</span>
          <input type="number" class="form-control" id="qtdVendas" placeholder="0" min="0" max="19" step="1">


        </div>
      </div>
    </div>
    <div class="col-md-6">
      <div class="calculator-result">
        <div class="calculator-result-label">Sua comissão (20%)</div>
        <div class="calculator-result-value" id="comissaoValor">R$ 0,00</div>

      </div>
    </div>
  </div>

  <div class="calculator-slider-container">
    <label for="vendasSlider" class="calculator-label">Ajuste o número de vendas</label>
<input type="range" class="form-range calculator-slider" id="vendasSlider" min="0" max="19" step="1" value="0">

  </div>

  <div class="calculator-info">
    <div class="calculator-info-icon">
      <i class="fas fa-info-circle"></i>
    </div>
    <div class="calculator-info-text">
      Esse valor por venda considera que <span style="color: purple;">cada venda</span> seja de aproximadamente <br>
      <span style="color: purple;">R$ 528,57</span> de valor líquido (já com descontos). <br>
      A cada 7 vendas, você recebe R$ 740,00 (≈ R$ 105,71 por venda).
    </div>
  </div>

  <div class="calculator-example">
    <h4 class="calculator-example-title">Exemplo com 5 vendas:</h4>
    <div class="calculator-example-content">
      <div class="calculator-example-item">
        <span>5 vendas × R$ <span id="exemploComissaoUnit">105,71</span></span>
        <span>=</span>
        <span>R$ <span id="exemploComissaoTotal">528,55</span></span>
      </div>
    </div>
  </div>
</div>

            </div>
        </div>
    </div>
</section>

<!-- Condições Section -->
<section class="py-5 py-md-7 bg-light">
    <div class="container">
        <h2 class="section-title">Importante Saber</h2>
        <div class="row justify-content-center">
            <div class="col-lg-10">
                <div class="row">
                    <div class="col-md-4 mb-4">
                        <div class="info-card">
                            <p><span class="info-icon"><i class="fas fa-check"></i></span>O pagamento da comissão será ralizado após nosso parceiro afiliado atingir o mínimo de 3 vendas efetivadas.</p>
                        </div>
                    </div>
                    <div class="col-md-4 mb-4">
                        <div class="info-card">
                            <p><span class="info-icon"><i class="fas fa-check"></i></span>Após o pagamento dessas 3 indicações, uma nova contagem será iniciada para as próximas recompensas (sempre em grupos de 3 vendas efetivadas).</p>
                        </div>
                    </div>
                    <div class="col-md-4 mb-4">
                        <div class="info-card">
                            <p><span class="info-icon"><i class="fas fa-check"></i></span> Seus ganhos serão baseados no valor líquido da compra, ou seja, após os descontos aplicados ao cliente.</p>
                        </div>
                    </div>
                </div>

                <div class="info-card text-center">
                    <h3 class="h4 mb-3">Como e Quando Recebo?</h3>
                    <p class="mb-0">Sua comissão será paga via PIX em até 2 dias úteis após a confirmação da 3ª venda efetivada.</p>
                </div>

                <div class="tip-box">
                    <h4 class="tip-title">Dica Valiosa:</h4>
                    <p class="mb-0">Quanto mais pessoas você indicar, maior será sua recompensa. Convide agora mesmo!</p>
                </div>

                
            </div>
        </div>
    </div>
</section>

<!-- Formulário Section -->
<section class="form-section">
    <div class="container">
        <h2 class="section-title">Cadastre-se como Afiliado</h2>
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="form-container">
                    <form id="revendedorForm">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="nome" class="form-label">Nome Completo <span class="required-field">*</span></label>
                                    <input type="text" class="form-control" id="nome" name="nome" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label for="email" class="form-label">E-mail <span class="required-field">*</span></label>
                                    <input type="email" class="form-control" id="email" name="email" required>
                                </div>
                            </div>
                        </div>
                        <div class="row">
<div class="col-md-6">
    <div class="mb-3">
        <label for="telefone" class="form-label">Telefone/WhatsApp <span class="required-field">*</span></label>
     <input
  type="tel"
  class="form-control"
  id="telefone"
  name="telefone"
  placeholder="(11) 91111-1111"
  maxlength="15"
  inputmode="numeric"
  autocomplete="tel"
  pattern="^\(\d{2}\) \d{4,5}-\d{4}$"
/>




        <div class="form-text">Digite apenas números com DDD</div>
        <div class="invalid-feedback">Por favor, digite um telefone válido com DDD (10 ou 11 dígitos)</div>
    </div>
</div>

  <div class="col-md-6">
    <div class="mb-3">
      <label for="estado" class="form-label">Estado <span class="required-field">*</span></label>
      <!-- "Select com busca" via datalist -->
      <input class="form-control" id="estado" name="estado" list="lista-estados"
             placeholder="Digite ou selecione o estado" autocomplete="address-level1" required>
      <datalist id="lista-estados"></datalist>
      <div class="form-text">Você pode digitar (ex.: SP, São Paulo) ou escolher na lista.</div>
    </div>
  </div>
</div>

<div class="mb-3">
  <label for="cidade" class="form-label">Cidade <span class="required-field">*</span></label>
  <!-- "Select com busca" via datalist (habilita após escolher o estado) -->
  <input class="form-control" id="cidade" name="cidade" list="lista-cidades"
         placeholder="Digite ou selecione a cidade" autocomplete="address-level2" required disabled>
  <datalist id="lista-cidades"></datalist>
  <div class="form-text">Mostra apenas cidades do estado selecionado.</div>
</div>

                        <div class="mb-3">
                            <label for="mensagem" class="form-label">Mensagem (opcional)</label>
                            <textarea class="form-control" id="mensagem" name="mensagem" rows="4"></textarea>
                        </div>
                        <button type="submit" class="submit-btn">
                            <i class="fab fa-whatsapp me-2"></i> Enviar Cadastro
                        </button>
                        <p class="text-center mt-3 small text-muted">
                            Ao enviar, você será redirecionado para o WhatsApp para finalizar seu cadastro.
                        </p>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
<style>
/* Estilos melhorados para a página Seja Revendedor */
.revendedor-hero {
    position: relative;
    min-height: 100vh;
    display: flex;
    align-items: center;
    overflow: hidden;
    background: linear-gradient(135deg, #4a0072, #6a0dad);
    padding: 180px 0 100px;
    color: var(--white);
}

.revendedor-hero::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100"><circle cx="50" cy="50" r="1" fill="rgba(255,255,255,0.2)"/></svg>') repeat;
    opacity: 0.3;
    z-index: 1;
}

.revendedor-hero .background-video {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    z-index: 0;
    opacity: 0.4;
}

.revendedor-hero .container {
    position: relative;
    z-index: 2;
}

.hero-title {
    font-size: 4rem;
    font-weight: 300;
    margin-bottom: 1.5rem;
    text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
    animation: fadeInDown 1s ease-out;
    color: white;
}

.hero-subtitle {
    font-size: 1.5rem;
    font-weight: 300;
    margin-bottom: 2.5rem;
    text-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
    max-width: 700px;
    margin-left: auto;
    margin-right: auto;
    animation: fadeInUp 1s ease-out 0.3s;
    animation-fill-mode: both;
}

.counter-box {
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.2);
    padding: 30px;
    border-radius: 10px;
    display: inline-block;
    margin-top: 30px;
    box-shadow: 0 15px 35px rgba(0, 0, 0, 0.2);
    animation: fadeInUp 1s ease-out 0.6s;
    animation-fill-mode: both;
    position: relative;
    overflow: hidden;
}

.counter-box::before {
    content: "";
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: linear-gradient(
        to bottom right,
        rgba(255, 255, 255, 0) 0%,
        rgba(255, 255, 255, 0.1) 50%,
        rgba(255, 255, 255, 0) 100%
    );
    transform: rotate(45deg);
    animation: shine 3s infinite;
}

.counter-value {
    font-size: 2.5rem;
    font-weight: 300;
    color: #d4af37;
    text-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
    transition: all 0.3s ease;
}

.counter-value.text-success {
    color: #28a745;
    transform: scale(1.05);
}

.section-title {
    position: relative;
    margin-bottom: 60px;
    font-weight: 300;
    text-align: center;
    color: #4a0072;
    font-size: 2.5rem;
}

.section-title::after {
    content: "";
    position: absolute;
    bottom: -15px;
    left: 50%;
    transform: translateX(-50%);
    width: 80px;
    height: 3px;
    background: linear-gradient(to right, #6a0dad, #d4af37);
}

.step-box {
    background-color: var(--white);
    border-radius: 10px;
    padding: 40px 30px;
    text-align: center;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
    transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    height: 100%;
    border: 1px solid rgba(106, 13, 173, 0.1);
    position: relative;
    overflow: hidden;
    z-index: 1;
}

.step-box::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 0;
    background: linear-gradient(to bottom, rgba(106, 13, 173, 0.03), transparent);
    transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    z-index: -1;
}

.step-box:hover {
    transform: translateY(-15px);
    box-shadow: 0 20px 40px rgba(106, 13, 173, 0.15);
    border-color: rgba(106, 13, 173, 0.2);
}

.step-box:hover::before {
    height: 100%;
}

.step-number {
    width: 70px;
    height: 70px;
    background: linear-gradient(135deg, #6a0dad, #4a0072);
    color: var(--white);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    font-weight: 400;
    margin: 0 auto 30px;
    box-shadow: 0 10px 20px rgba(106, 13, 173, 0.2);
    position: relative;
    z-index: 1;
}

.step-number::before {
    content: "";
    position: absolute;
    top: -5px;
    left: -5px;
    right: -5px;
    bottom: -5px;
    background: linear-gradient(135deg, #6a0dad, #4a0072);
    border-radius: 50%;
    z-index: -1;
    opacity: 0.3;
    animation: pulse 2s infinite;
}

.benefit-item {
    display: flex;
    align-items: flex-start;
    margin-bottom: 30px;
    background-color: var(--white);
    padding: 30px;
    border-radius: 10px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
    transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    border: 1px solid rgba(106, 13, 173, 0.1);
    position: relative;
    overflow: hidden;
}

.benefit-item::after {
    content: "";
    position: absolute;
    bottom: 0;
    left: 0;
    width: 0;
    height: 3px;
    background: linear-gradient(to right, #6a0dad, #d4af37);
    transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
}

.benefit-item:hover {
    transform: translateY(-10px);
    box-shadow: 0 20px 40px rgba(106, 13, 173, 0.1);
}

.benefit-item:hover::after {
    width: 100%;
}

.benefit-icon {
    min-width: 60px;
    height: 60px;
    background: linear-gradient(135deg, #6a0dad, #4a0072);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-right: 25px;
    color: var(--white);
    font-size: 1.5rem;
    box-shadow: 0 10px 20px rgba(106, 13, 173, 0.2);
    transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
}

.benefit-item:hover .benefit-icon {
    transform: rotate(360deg) scale(1.1);
}

.info-card {
    background-color: var(--white);
    border-radius: 10px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
    transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
    border: 1px solid rgba(106, 13, 173, 0.1);

}

.info-card:hover {
    transform: translateY(-10px);
    box-shadow: 0 20px 40px rgba(106, 13, 173, 0.1);
    border-color: rgba(106, 13, 173, 0.2);
}

.info-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    background: linear-gradient(135deg, #6a0dad, #4a0072);
    border-radius: 50%;
    margin-right: 15px;
    color: var(--white);
    font-size: 0.9rem;
}

.info-card.text-center {
    padding: 35px;
    background: linear-gradient(135deg, rgba(106, 13, 173, 0.03), rgba(212, 175, 55, 0.03));
    border: 1px solid rgba(106, 13, 173, 0.1);
    margin-top: 40px;
    margin-bottom: 40px;
}

.tip-box {
    background: linear-gradient(135deg, rgba(106, 13, 173, 0.05), rgba(212, 175, 55, 0.05));
    border-left: 4px solid #d4af37;
    padding: 25px;
    border-radius: 10px;
    margin-top: 40px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
}

.tip-title {
    font-weight: 500;
    color: #4a0072;
    margin-bottom: 15px;
    font-size: 1.2rem;
    display: flex;
    align-items: center;
}

.tip-title::before {
    content: "\f0eb";
    font-family: "Font Awesome 5 Free";
    font-weight: 900;
    margin-right: 10px;
    color: #d4af37;
    font-size: 1.3rem;
}

.atacado-box {
    background: linear-gradient(135deg, #6a0dad, #4a0072);
    color: var(--white);
    border-radius: 10px;
    padding: 40px;
    margin-top: 50px;
    box-shadow: 0 15px 35px rgba(106, 13, 173, 0.2);
    position: relative;
    overflow: hidden;
}

.atacado-box::before {
    content: "";
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: linear-gradient(
        to bottom right,
        rgba(255, 255, 255, 0) 0%,
        rgba(255, 255, 255, 0.1) 50%,
        rgba(255, 255, 255, 0) 100%
    );
    transform: rotate(45deg);
    animation: shine 6s infinite;
}

.atacado-icon {
    color: #d4af37;
    margin-right: 15px;
    font-size: 1.2rem;
}

.form-section {
    background: linear-gradient(135deg, rgba(106, 13, 173, 0.03), rgba(212, 175, 55, 0.03));
    padding: 100px 0;
    position: relative;
    overflow: hidden;
}

.form-section::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100"><circle cx="50" cy="50" r="1" fill="rgba(106,13,173,0.05)"/></svg>') repeat;
    opacity: 0.5;
}

.form-container {
    background-color: var(--white);
    border-radius: 10px;
    padding: 50px;
    box-shadow: 0 15px 50px rgba(0, 0, 0, 0.1);
    border: 1px solid rgba(106, 13, 173, 0.1);
    position: relative;
}

.form-control {
    border: 1px solid rgba(106, 13, 173, 0.2);
    border-radius: 5px;
    padding: 15px;
    font-size: 1rem;
    transition: all 0.3s ease;
}

.form-control:focus {
    border-color: #6a0dad;
    box-shadow: 0 0 0 0.2rem rgba(106, 13, 173, 0.15);
}

.submit-btn {
    background: linear-gradient(135deg, #6a0dad, #4a0072);
    color: var(--white);
    border: none;
    border-radius: 5px;
    padding: 15px 30px;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 1px;
    font-size: 1rem;
    transition: all 0.3s ease;
    width: 100%;
    margin-top: 20px;
    position: relative;
    overflow: hidden;
    z-index: 1;
}

.submit-btn::before {
    content: "";
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
    transition: all 0.6s ease;
    z-index: -1;
}

.submit-btn:hover {
    box-shadow: 0 10px 20px rgba(106, 13, 173, 0.3);
    transform: translateY(-3px);
}

.submit-btn:hover::before {
    left: 100%;
}

/* Calculadora de Ganhos */
.calculator-box {
    background-color: var(--white);
    border-radius: 10px;
    padding: 40px;
    box-shadow: 0 15px 50px rgba(0, 0, 0, 0.1);
    border: 1px solid rgba(106, 13, 173, 0.1);
    position: relative;
    overflow: hidden;
    margin-bottom: 30px;
}

.calculator-box::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 5px;
    height: 100%;
    background: linear-gradient(to bottom, #6a0dad, #d4af37);
}

.calculator-input-group {
    margin-bottom: 20px;
}

.calculator-label {
    display: block;
    margin-bottom: 10px;
    font-weight: 500;
    color: #4a0072;
}

.input-group-text {
    background-color: #6a0dad;
    color: white;
    border: none;
    font-weight: 500;
}

.calculator-result {
    background: linear-gradient(135deg, rgba(106, 13, 173, 0.05), rgba(212, 175, 55, 0.05));
    padding: 20px;
    border-radius: 10px;
    text-align: center;
    border: 1px solid rgba(106, 13, 173, 0.1);
    height: 100%;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.calculator-result-label {
    font-size: 1rem;
    color: #4a0072;
    margin-bottom: 10px;
}

.calculator-result-value {
    font-size: 2rem;
    font-weight: 500;
    color: #6a0dad;
}

.calculator-slider-container {
    margin: 30px 0;
}

.calculator-slider {
    height: 8px;
    border-radius: 4px;
    background: linear-gradient(to right, #6a0dad, #d4af37);
    cursor: pointer;
}

.calculator-slider::-webkit-slider-thumb {
    -webkit-appearance: none;
    appearance: none;
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: #6a0dad;
    cursor: pointer;
    border: 2px solid white;
    box-shadow: 0 0 5px rgba(0, 0, 0, 0.2);
}

.calculator-slider::-moz-range-thumb {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    background: #6a0dad;
    cursor: pointer;
    border: 2px solid white;
    box-shadow: 0 0 5px rgba(0, 0, 0, 0.2);
}

.calculator-info {
    display: flex;
    align-items: flex-start;
    background-color: rgba(106, 13, 173, 0.05);
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 30px;
}

.calculator-info-icon {
    color: #6a0dad;
    font-size: 1.5rem;
    margin-right: 15px;
}

.calculator-info-text {
    font-size: 0.9rem;
    color: #495057;
}

.calculator-example {
    background: linear-gradient(135deg, rgba(106, 13, 173, 0.02), rgba(212, 175, 55, 0.02));
    border-radius: 10px;
    padding: 25px;
    border: 1px solid rgba(106, 13, 173, 0.1);
}

.calculator-example-title {
    font-size: 1.2rem;
    color: #4a0072;
    margin-bottom: 20px;
    font-weight: 500;
}

.calculator-example-content {
    display: flex;
    flex-direction: column;
    gap: 15px;
}

.calculator-example-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-bottom: 15px;
    border-bottom: 1px dashed rgba(106, 13, 173, 0.1);
}

.calculator-example-item.highlight {
    font-weight: 500;
    color: #6a0dad;
    border-bottom: none;
}

@media (max-width: 767px) {
    .calculator-box {
        padding: 25px;
    }
    
    .calculator-result {
        margin-top: 20px;
        padding: 15px;
    }
    
    .calculator-result-value {
        font-size: 1.5rem;
    }
}
/* ======================= */
/* 🔹 AJUSTES MOBILE */
/* ======================= */

@media (max-width: 767px) {

    /* ======= Hero Section ======= */
    .revendedor-hero {
        padding: 120px 20px 80px;
        text-align: center;
    }

    .hero-title {
        font-size: 2rem;            /* antes: 4rem */
        font-weight: 400;
        color: #ffffff;             /* muda roxo para branco */
        line-height: 1.3;
    }

    .hero-subtitle {
        font-size: 1rem;            /* menor texto */
        color: #ffffff;             /* garante contraste */
        margin-bottom: 1.5rem;
        padding: 0 10px;
    }

    .counter-box {
        padding: 20px;
        font-size: 1rem;
    }

    .counter-value {
        font-size: 1.8rem;          /* valor adaptado */
    }


    /* ======= Calcule Seus Ganhos ======= */
    .calculator-box {
        padding: 25px;
    }

    .calculator-label {
        font-size: 0.95rem;
    }

    #vendaValor {
        font-size: 1.4rem;          /* Aumenta o valor dentro do input */
        font-weight: 500;
        text-align: center;
    }

    .input-group-text {
        font-size: 1.2rem;
    }

    .calculator-result-value {
        font-size: 2.3rem;          /* Valor da comissão mais destacado */
        color: #6a0dad;
        font-weight: 600;
    }

    /* Exemplo com 3 linhas separadas */
    .calculator-example-content {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 12px;
        text-align: center;
    }

    .calculator-example-item {
        border: none;
        justify-content: center;
        font-size: 1.1rem;
    }

    .calculator-example-item.highlight {
        font-size: 1.3rem;
        color: #6a0dad;
        font-weight: 700;
        border: none;
    }

    /* ======= Importante Saber ======= */
    .info-card p {
        font-size: 0.95rem;
        line-height: 1.5;
    }

    .info-icon {
        width: 20px;       /* reduz tamanho do ícone */
        height: 20px;
        font-size: 0.7rem;
        margin-right: 10px;
    }

    .info-card.text-center {
        padding: 25px;
    }

    .tip-box {
        margin-top: 25px;
    }

    .atacado-box {
        padding: 25px;
    }
}

/* ===== APENAS MOBILE (<=767px) ===== */
@media (max-width: 767px) {

  /* HERO somente no celular: fundo branco, texto preto e menos espaço no topo */
  .revendedor-hero {
    background: #ffffff;
    min-height: auto;
    padding: 60px 16px 40px; /* menos espaço antes do título */
    text-align: center;
  }
  .revendedor-hero .background-video { display: none; } /* desativa vídeo no mobile */

  .hero-title {
    color: #111 !important;     /* preto */
    font-weight: 700;
    font-size: 2rem;
    letter-spacing: -0.02em;
    margin: 0 0 .75rem;         /* remove margem de cima */
    text-shadow: none;
  }
  .hero-title::after {
    content: "";
    display: block;
    width: 120px;
    height: 4px;
    margin: 10px auto 0;
    border-radius: 999px;
    background: linear-gradient(90deg, #d4af37, #f6e27f);
  }

  .hero-subtitle {
    color: #333 !important;     /* preto suave */
    font-size: 1rem;
    margin: 0 auto 1.25rem;
    max-width: 720px;
  }

  /* Caixa do contador no mobile */
  .counter-box {
    background: #fff;
    border: 1px solid rgba(17,17,17,0.08);
    box-shadow: 0 8px 18px rgba(0,0,0,.06), 0 0 0 6px rgba(212,175,55,.06) inset;
    border-radius: 12px;
    padding: 16px 20px;
    display: inline-block;
  }
  .counter-box p { color: #111; font-weight: 600; margin-bottom: .35rem; }

  /* Mantém o valor sempre dourado no mobile, mesmo quando a classe text-success é aplicada */
  .counter-value {
    font-size: 1.9rem;
    font-weight: 700;
    color: #d4af37 !important;  /* dourado fixo */
    text-shadow: none;
    font-variant-numeric: tabular-nums;
  }
  .counter-value.text-success { color: #d4af37 !important; } /* trava contra o verde do Bootstrap */
}
/* ===== SOMENTE MOBILE (<=767px) — Hero harmonizada com o restante ===== */
@media (max-width: 767px) {


  /* Caixa do contador combinando com info-card/calculator-box */
  .counter-box {
    background: #fff;
    border: 1px solid rgba(106,13,173,0.12);
    border-radius: 10px;
    padding: 14px 16px;
    box-shadow: 0 6px 18px rgba(0,0,0,0.06);
    margin-top: 14px;
  }
  .counter-box p {
    color: #4a0072;
    font-weight: 600;
    margin-bottom: .25rem;
  }

  /* Valor: sempre dourado, com micro “pulso” se tiver a classe .animate */
  .counter-value {
    font-size: 1.8rem;
    font-weight: 700;
    color: #d4af37 !important;    /* trava dourado */
    text-shadow: none;
    font-variant-numeric: tabular-nums;
    transition: transform .25s ease;
  }
  .counter-value.text-success { color: #d4af37 !important; } /* bloqueia o verde do Bootstrap */
  .counter-value.animate { transform: scale(1.06); }
}

/* ===== PADRONIZAÇÃO DO HERO SOMENTE NO MOBILE (<=767px) ===== */
@media (max-width: 767px) {

  /* Fundo claro e menos espaço no topo, mantendo alinhamento central */
  .revendedor-hero {
    background: #ffffff;
    min-height: auto;
    padding: 56px 16px 36px; /* reduz espaço antes do título */
    text-align: center;
    color: #111;
  }

  /* Sem vídeo no mobile (mantém visual limpo, como as outras sessões) */
  .revendedor-hero .background-video { display: none; }

  /* Título roxo como .section-title das outras sessões */
  .revendedor-hero .hero-title {
    color: #4a0072 !important;    /* ROXO padrão do site */
    font-weight: 700;
    letter-spacing: -0.02em;
    text-shadow: none;
    margin: 0 0 .6rem;            /* remove margem de cima e aproxima do traço */
    font-size: 1.9rem;            /* harmônico no mobile */
  }

  /* Traço/linha sob o título com o MESMO gradiente das outras seções */
  .revendedor-hero .hero-title::after {
    content: "";
    display: block;
    width: 80px;                  /* igual à .section-title::after */
    height: 3px;
    margin: 10px auto 0;
    border-radius: 999px;
    background: linear-gradient(to right, #6a0dad, #d4af37);
  }

  /* Subtítulo com cor neutra como nas descrições das outras seções */
  .revendedor-hero .hero-subtitle {
    color: #495057 !important;
    font-size: 1rem;
    max-width: 700px;
    margin: 8px auto 14px;
    text-shadow: none;
  }

  /* Counter seguindo a linguagem dos cards das outras sessões */
  .counter-box {
    background: #fff;
    border: 1px solid rgba(106,13,173,0.12); /* mesma borda suave */
    border-radius: 10px;
    padding: 14px 16px;
    box-shadow: 0 6px 18px rgba(0,0,0,0.06);
    margin-top: 14px;
  }
  .counter-box p {
    color: #4a0072;
    font-weight: 600;
    margin-bottom: .25rem;
  }

  /* Valor sempre dourado; mantém o “pulso” se usar .animate */
  .counter-value {
    font-size: 1.8rem;
    font-weight: 700;
    color: #d4af37 !important;    /* trava dourado */
    text-shadow: none;
    font-variant-numeric: tabular-nums;
    transition: transform .25s ease;
  }
  .counter-value.text-success { color: #d4af37 !important; } /* bloqueia verde do Bootstrap */
  .counter-value.animate { transform: scale(1.06); }
}
/* ===== SOMENTE MOBILE (<=767px) — Ajustes "Calcule Seus Ganhos" ===== */
@media (max-width: 767px) {

  /* 1) Valor dentro do input maior (e o prefixo R$ também) */
  #vendaValor {
    font-size: 1.6rem;      /* aumenta o número digitado */
    font-weight: 600;
    padding: 14px 14px;
    height: auto;
    text-align: center;
  }
  #vendaValor::placeholder {
    font-size: 1.4rem;      /* placeholder maior também */
    color: #adb5bd;
  }
  .calculator-input-group .input-group-text {
    font-size: 1.15rem;     /* aumenta o "R$" do prefixo */
    padding: 0 12px;
  }

  /* 2) "Exemplo com 5 vendas" em 3 linhas, com o total destacado */
  .calculator-example-title {
    text-align: center;
    font-size: 1.05rem;
    margin-bottom: 12px;
  }

  .calculator-example-content {
    gap: 10px;
  }

  /* Força quebra em 3 linhas: 1ª = texto, 2ª = "=", 3ª = total */
  .calculator-example-item {
    display: grid;
    grid-template-columns: 1fr;
    justify-items: center;
    text-align: center;
    border: none;       /* remove a linha pontilhada no mobile */
    padding-bottom: 0;
  }
  .calculator-example-item > span {
    display: block;     /* cada span em uma linha */
  }

  /* Linha 1: "5 vendas de R$ 1.000,00" */
  .calculator-example-item > span:nth-child(1) {
    font-size: 1.05rem;
    color: #495057;
  }

  /* Linha 2: apenas o "=" maior e com respiro */
  .calculator-example-item > span:nth-child(2) {
    font-size: 1.25rem;
    line-height: 1;
    margin: 4px 0;
    color: #6a0dad;
    font-weight: 700;
  }

  /* Linha 3: total destacado (cor e peso) */
  .calculator-example-item > span:nth-child(3) {
    font-size: 1.35rem;
    font-weight: 800;
    color: #6a0dad;              /* roxo da identidade */
    text-shadow: 0 0 0 rgba(0,0,0,0); /* garante nitidez */
  }

  /* Mantém a segunda linha (comissão total) destacada, mas sem exagero */
  .calculator-example-item.highlight {
    font-size: 1.15rem;
    color: #6a0dad;
    font-weight: 700;
    border: none;
    padding-top: 6px;
  }
}
/* ===== Linha entre "R$ 5.000,00" e "Sua comissão total" — somente MOBILE ===== */
@media (max-width: 767px) {
  /* garante espaçamento entre os blocos */
  .calculator-example-content { gap: 14px; }

  /* adiciona a linha no topo do bloco "highlight" (comissão total) */
  .calculator-example-item.highlight {
    position: relative;
    margin-top: 6px;
    padding-top: 14px;         /* espaço para a linha */
    border: none;              /* evita bordas existentes */
  }

  .calculator-example-item.highlight::before {
    content: "";
    position: absolute;
    top: 0;
    left: 10%;
    right: 10%;
    height: 1px;
    background: linear-gradient(to right, #6a0dad, rgba(106,13,173,0.25), #d4af37);
    opacity: 0.9;
    border-radius: 999px;
  }
}
/* garante que a coluna seja a área de hover */
.col-lg-6.mb-4 { position: relative; }

/* transições explícitas e mais suaves */
.benefit-item {
  will-change: transform, box-shadow;
  transition: transform .35s cubic-bezier(.25,1,.5,1),
              box-shadow .35s cubic-bezier(.25,1,.5,1);
}

/* a animação passa a depender do hover da coluna, não do card */
.col-lg-6.mb-4:hover .benefit-item {
  transform: translateY(-10px);
  box-shadow: 0 20px 40px rgba(106, 13, 173, 0.10);
}

/* mesma ideia para a linha roxa (expansão não perde o hover) */
.benefit-item::after { pointer-events: none; }  /* evita qualquer interceptação */
.col-lg-6.mb-4:hover .benefit-item::after { width: 100%; }


</style>
<!-- Substitua o script atual da máscara de telefone por este: -->
<script>
(function () {
  function onlyDigits(s){ return (s || '').replace(/\D/g,''); }

  // Formata sem "fechar" o DDD se só houver 1-2 dígitos (evita a barreira em "(11) ")
  function formatBRPhone(val){
    const n = onlyDigits(val).slice(0, 11);     // DDD(2) + número (8/9)
    const d = n.slice(0, 2);                    // DDD
    const r = n.slice(2);                       // restante

    if (n.length === 0)         return '';
    if (n.length <= 2)          return `(${n}`;                              // "(", sem fechar
    if (n.length <= 6)          return `(${d}) ${r}`;                        // até 4 dígitos do número
    if (n.length <= 10)         return `(${d}) ${r.slice(0,4)}-${r.slice(4)}`; // fixo (8)
    return                       `(${d}) ${r.slice(0,5)}-${r.slice(5)}`;       // celular (9)
  }

  // Mapeia "quantos dígitos havia à esquerda" -> posição equivalente no texto formatado
  function caretPosForDigitIndex(formatted, digitIndex){
    let count = 0;
    for (let i = 0; i < formatted.length; i++){
      if (/\d/.test(formatted[i])) {
        if (count === digitIndex) return i;
        count++;
      }
    }
    return formatted.length;
  }

  document.addEventListener('input', function(e){
    if (e.target && e.target.id === 'telefone') {
      const el = e.target;
      const digitIndex = onlyDigits(el.value.slice(0, el.selectionStart)).length;

      const next = formatBRPhone(el.value);
      el.value   = next; // mesmo se não mudou, garantimos coerência
      // recoloca o cursor no ponto equivalente
      const newPos = caretPosForDigitIndex(next, digitIndex);
      el.setSelectionRange(newPos, newPos);
    }
  }, true);

  document.addEventListener('paste', function(e){
    if (e.target && e.target.id === 'telefone') {
      setTimeout(() => {
        const ev = new Event('input', { bubbles: true });
        e.target.dispatchEvent(ev);
      }, 0);
    }
  }, true);

  document.addEventListener('blur', function(e){
    if (e.target && e.target.id === 'telefone') {
      e.target.setCustomValidity(
        /^\(\d{2}\) \d{4,5}-\d{4}$/.test(e.target.value)
          ? '' : 'Digite no formato (XX) XXXXX-XXXX'
      );
    }
  }, true);

  // formata o valor inicial, se houver
  const tel = document.getElementById('telefone');
  if (tel) {
    tel.value = formatBRPhone(tel.value);
    const pos = caretPosForDigitIndex(tel.value, onlyDigits(tel.value).length);
    tel.setSelectionRange(pos, pos);
  }
})();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>


<!-- Script para o contador e envio do formulário -->
<script>

        document.addEventListener('DOMContentLoaded', function () {
  const totalEarningsElement = document.getElementById('totalEarnings');

  // Valor atual exibido (vem do PHP na renderização)
  let currentValue = (function parseFromDom() {
    const txt = (totalEarningsElement.textContent || '').replace(/[^\d,.-]/g, '');
    // Converte "123.456,78" => 123456.78
    return Number(txt.replace(/\./g, '').replace(',', '.')) || 0;
  })();

  const fmtBRL = (v) => v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  // Animação suave de contagem (mantém o "pulso" atual)
  function animateTo(newValue, duration = 600) {
    if (newValue === currentValue) return;
    const start = currentValue;
    const delta = newValue - start;
    const startTs = performance.now();

    function tick(now) {
      const t = Math.min(1, (now - startTs) / duration);
      const eased = 1 - Math.pow(1 - t, 3); // easeOutCubic
      const val = start + delta * eased;
      totalEarningsElement.textContent = 'R$ ' + fmtBRL(val);
      if (t < 1) {
        requestAnimationFrame(tick);
      } else {
        totalEarningsElement.textContent = 'R$ ' + fmtBRL(newValue);
        totalEarningsElement.classList.add('animate');
        setTimeout(() => totalEarningsElement.classList.remove('animate'), 350);
      }
    }
    requestAnimationFrame(tick);
    currentValue = newValue;
  }

  // Busca do total mais recente no backend
  async function fetchTotal() {
    try {
      const res = await fetch('/api/total_revendedores.php', { cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      if (data && data.ok && typeof data.total === 'number') {
        const newVal = data.total;
        if (newVal !== currentValue) animateTo(newVal);
      }
    } catch (e) {
      // Silencioso para não poluir console do cliente
    }
  }

  // Polling leve: verifica a cada 10s (altere para 5s se quiser mais sensível)
  let timer = setInterval(fetchTotal, 10000);
  // Busca imediata ao carregar
  fetchTotal();

  // Pausa/retoma quando a aba não está visível (economia de recursos)
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
      clearInterval(timer);
      timer = null;
    } else if (!timer) {
      fetchTotal();
      timer = setInterval(fetchTotal, 10000);
    }
  });
});
        
    
</script>

<!-- Script para a calculadora de ganhos -->
<script>
  document.addEventListener('DOMContentLoaded', function() {
    // Regra: R$ 740,00 a cada 7 vendas (≈ R$ 105,7142857 por venda). Limite de R$ 2.000,00.
    const COMISSAO_POR_VENDA = 740 / 7;      // ≈ 105.7142857 — garante: 7 vendas => 740,00
    const LIMITE = 2000;
    const MAX_VENDAS = 19;

    const qtdVendasInput = document.getElementById('qtdVendas');
    const vendasSlider   = document.getElementById('vendasSlider');
    const comissaoValor  = document.getElementById('comissaoValor');
    const obsLimite      = document.getElementById('observacaoLimite');

    const exemploComissaoUnit  = document.getElementById('exemploComissaoUnit');
    const exemploComissaoTotal = document.getElementById('exemploComissaoTotal');

    function formatarMoeda(valor) {
      return valor.toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
    }

    function calcularComissao() {
      const qtd = parseInt(qtdVendasInput.value, 10) || 0;

      // Comissão antes do teto
      const bruto = qtd * COMISSAO_POR_VENDA;

      // Aplica limite (teto)
      const total = Math.min(bruto, LIMITE);

      comissaoValor.textContent = 'R$ ' + formatarMoeda(total);
      obsLimite.style.display = (bruto > LIMITE) ? 'inline' : 'none';

      // Atualiza exemplo de 5 vendas (mantém o valor unitário arredondado para exibição)
      const unitExibicao = Math.round(COMISSAO_POR_VENDA * 100) / 100; // 105,71
      const totalExemplo = Math.min(5 * COMISSAO_POR_VENDA, LIMITE);

      exemploComissaoUnit.textContent  = formatarMoeda(unitExibicao);
      exemploComissaoTotal.textContent = formatarMoeda(totalExemplo);
    }

    // Sincroniza input e slider
    qtdVendasInput.addEventListener('input', function() {
  const v = Math.min(MAX_VENDAS, Math.max(0, parseInt(this.value, 10) || 0));
  this.value = v;           // normaliza o campo (impede > 19)
  vendasSlider.value = v;   // sincroniza o slider
  calcularComissao();
});

vendasSlider.addEventListener('input', function() {
  const v = Math.min(MAX_VENDAS, Math.max(0, parseInt(this.value, 10) || 0));
  this.value = v;           // defesa extra (embora o max=19 já limite)
  qtdVendasInput.value = v;
  calcularComissao();
});


    // Inicialização
    qtdVendasInput.value = 5;   // começa com 5 vendas
    vendasSlider.value   = 5;
    calcularComissao();
  });
</script>





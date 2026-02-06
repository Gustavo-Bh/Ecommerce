<?php
// includes/footer.php (versão clara p/ páginas brancas)
?>
<footer class="footer" data-scroll-section role="contentinfo">
  <style>
    /* ======== Tema claro inspirado no carrinho ======== */
    .footer{
      padding: 56px 0 24px;
      background: #fff;
      color: #212529;
      border-top: 1px solid #e9ecef;      /* separador sutil, como no carrinho */
    }

    .footer-logo{
      font-family: 'Cormorant Garamond', serif;
      font-weight: 400;
      font-size: 28px;
      color: #212529;
      margin-bottom: 12px;
      display: inline-block;
      letter-spacing: 1px;
    }
    .footer .text-purple{ color: var(--purple, #7952b3) !important; }

    .footer-text{
      color: #6c757d;                      /* texto suave como no resumo do pedido */
      margin-bottom: 18px;
      line-height: 1.7;
      font-weight: 300;
    }

    .footer-title{
      color: #212529;
      margin-bottom: 12px;
      padding-bottom: 10px;
      font-size: 1.1rem;
      font-weight: 700;
      position: relative;
    }
    /* sublinhado com o roxo do carrinho */
    .footer-title::after{
      content:'';
      position:absolute; left:0; bottom:0;
      width: 50px; height: 3px;
      background: linear-gradient(90deg, var(--purple, #7952b3) 0%, #a17fe0 100%);
      border-radius: 2px;
    }

    .footer-links{ list-style:none; padding:0; margin:0; }
    .footer-links li{ margin-bottom: 10px; }
    .footer-links a{
      color: #6c757d;
      text-decoration: none;
      position: relative;
      transition: color .2s ease;
      font-weight: 500;
    }
    .footer-links a:hover{ color: var(--purple, #7952b3); }

    .footer-contact{
      display:flex; align-items:flex-start; gap:.6rem;
      color:#495057; margin-bottom: .6rem;
    }
    .footer-contact i{ color: var(--purple, #7952b3); margin-top: .2rem; }

    /* Social (Instagram pill) – versão clara */
    .footer .social-links{ display:flex; gap:10px; margin-top:14px; }
    .footer .social-links .ig-btn{
      display:inline-flex; align-items:center; gap:8px;
      min-height: 40px; padding: 0 14px;
      border:1px solid #e5e7eb; border-radius: 999px;
      background:#fff; color:#111; text-decoration:none;
      line-height:1; font-weight:600; letter-spacing:.3px;
      transition: transform .2s, box-shadow .2s, background .2s, color .2s, border-color .2s;
    }
    .footer .social-links .ig-btn i{ font-size: 1rem; }
    .footer .social-links .ig-btn:hover{
      background: linear-gradient(90deg, var(--purple, #7952b3), #a17fe0);
      color:#fff; border-color: transparent;
      transform: translateY(-2px);
      box-shadow: 0 6px 16px rgba(121,82,179,.25);
    }

    .footer .copyright{
      text-align:center; margin-top: 28px; padding-top: 18px;
      border-top: 1px dashed #e9ecef;     /* mesmo tom do carrinho */
      color:#6c757d; font-size:.95rem; font-weight:400;
    }

    /* ======== Responsividade (igual ao comportamento anterior) ======== */
    @media (max-width: 991px){
      /* Esconde "Links Rápidos" e "Coleções" no mobile como você já fazia */
      .footer .col-lg-2.col-md-6.mb-5.mb-md-0{ display:none !important; }
      .footer .col-lg-4.mb-5.mb-lg-0,
      .footer .col-lg-4.col-md-6{ width:50%; }
    }
    @media (max-width: 767px){
      .footer .col-lg-4.mb-5.mb-lg-0,
      .footer .col-lg-4.col-md-6{ width:100%; text-align:center; }
      .footer .social-links{ justify-content:center; }
      .footer .footer-contact{ justify-content:center; text-align:center; }
      .footer .footer-title{ text-align:center; }
      .footer .footer-title::after{ left:50%; transform: translateX(-50%); }
    }
    /* === 1) Contato com a mesma cor/força de "Coleções" === */
.footer .footer-contact{
  color: #6c757d;           /* igual a .footer-links a */
  font-weight: 500;         /* igual a .footer-links a */
}
.footer .footer-contact span,
.footer .footer-contact a{
  color: inherit;           /* garante herdar #6c757d */
}

/* === 2) "Círculo" do Instagram englobando ícone + texto === */
.footer .social-links .ig-btn{
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  padding: 6px 16px;

  /* anel multicolorido ao redor de TODO o botão */
  border: 2px solid transparent;
  border-radius: 999px;
  background:
    linear-gradient(#fff, #fff) padding-box,                           /* fundo interno */
    conic-gradient(#f58529, #feda77, #dd2a7b, #8134af, #515bd4, #f58529) border-box; /* anel */
  color: #111;
  text-decoration: none;
  font-weight: 600;
  letter-spacing: .3px;
  transition: transform .2s, box-shadow .2s, background .2s, color .2s, border-color .2s;
}

/* mantém o tamanho do ícone */
.footer .social-links .ig-btn i{ font-size: 1rem; }

/* hover: preenche de roxo e mantém o anel */
.footer .social-links .ig-btn:hover{
  background:
    linear-gradient(var(--purple, #7952b3), #a17fe0) padding-box,
    conic-gradient(#f58529, #feda77, #dd2a7b, #8134af, #515bd4, #f58529) border-box;
  color: #fff;
  transform: translateY(-2px);
  box-shadow: 0 6px 16px rgba(121,82,179,.25);
}
/* === Instagram EXACTAMENTE como no footer do index === */

/* Base: bolinhas com ícone (desktop) */
.footer .social-links{ display:flex; gap:10px; margin-top:14px; }
.footer .social-links a{
  display:inline-flex; align-items:center; justify-content:center;
  width:36px; height:36px; line-height:36px;
  border-radius:50%;
  border:1px solid rgba(0,0,0,.15) !important;   /* no index é branco; aqui adaptado p/ claro */
  background: transparent !important;
  color:#111 !important;
  text-decoration:none;
  transition: all .3s ease;
}

/* Só o IG tem label (igual ao index) */
.footer .social-links .ig-btn{ padding:0 12px; gap:8px; }
.footer .social-links .ig-btn span{
  display:none;               /* desktop: só o ícone */
  font-weight:600; letter-spacing:.3px;
}
.footer .social-links .ig-btn i{ font-size:1rem; line-height:1; }

/* Hover (igual ao index, com roxo) */
.footer .social-links a:hover{
  background: var(--purple, #7952b3) !important;
  border-color: var(--purple, #7952b3) !important;
  color:#fff !important;
  transform: translateY(-3px);
}

/* MOBILE (≤ 991px): vira "pill" e mostra o texto */
@media (max-width: 991px){
  .footer .social-links a{
    width:auto; height:40px; line-height:40px;
    border-radius:999px; padding:0 14px;
  }
  .footer .social-links .ig-btn span{ display:inline; }
}


  </style>

  <div class="container">
    <div class="row">
      <!-- Logo + texto + social -->
      <div class="col-lg-4 mb-5 mb-lg-0">
        <a href="/index.php#home" class="footer-logo">amor<span class="text-purple">A</span>mora</a>
        <p class="footer-text">Criando elegância atemporal através de joias requintadas que celebram os momentos preciosos da vida.</p>
        <div class="social-links">
  <a href="https://instagram.com/amoramora" class="ig-btn" aria-label="Instagram">
    <i class="fab fa-instagram"></i><span>Instagram</span>
  </a>
</div>

      </div>

      <!-- Links rápidos (permanece igual; some no mobile) -->
      <div class="col-lg-2 col-md-6 mb-5 mb-md-0">
        <h4 class="footer-title">Links Rápidos</h4>
        <ul class="footer-links">
          <li><a href="/index.php#home">Início</a></li>
          <li><a href="/index.php#about">Sobre Nós</a></li>
          <li><a href="/catalogo.php">Catálogo</a></li>
          <li><a href="/carrinho.php">Carrinho</a></li>
        </ul>
      </div>

      <!-- Coleções (permanece igual; some no mobile) -->
      <div class="col-lg-2 col-md-6 mb-5 mb-md-0">
        <h4 class="footer-title">Coleções</h4>
        <ul class="footer-links">
          <li><a href="/catalogo.php?tipo=Anel">Anéis</a></li>
          <li><a href="/catalogo.php?tipo=Brinco">Brincos</a></li>
          <li><a href="/catalogo.php">Ver Todas</a></li>
        </ul>
      </div>

      <!-- Contato -->
      <div class="col-lg-4 col-md-6">
        <h4 class="footer-title">Contate-nos</h4>
        <div class="footer-contact">
          <i class="fas fa-phone-alt"></i>
          <span>+55 (31) 98607-8574</span>
        </div>
        <div class="footer-contact">
          <i class="fas fa-envelope"></i>
          <span>minhajoiarfo@gmail.com</span>
        </div>
        <div class="footer-contact">
          <i class="fas fa-clock"></i>
          <span>Seg - Sex: 08:00 - 17:00</span>
        </div>
      </div>
    </div>

    <div class="copyright">
      <p>&copy; <?= date('Y') ?> amorAmora. Todos os Direitos Reservados.</p>
    </div>
  </div>
</footer>

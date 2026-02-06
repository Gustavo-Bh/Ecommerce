<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

iniciarSessao();

/**
 * Aplica cupom alinhado ao SEU BANCO (tabela: cupons)
 * - valida ativo
 * - valida data_validade (se existir)
 * - salva em $_SESSION['cupom'] um payload compatível
 */
if (!function_exists('aplicarCupomRevendedorDB')) {
    function aplicarCupomRevendedorDB(PDO $pdo, string $codigo): bool
    {
        $codigo = strtoupper(trim($codigo));
        if ($codigo === '') {
            $_SESSION['erro_cupom'] = 'Cupom inválido.';
            unset($_SESSION['cupom']);
            return false;
        }

        $st = $pdo->prepare("
            SELECT
                id, codigo, tipo, valor, descricao,
                valor_maximo, valor_minimo, data_validade, ativo,
                nome_user, nome_do_dono, whatsapp
            FROM cupons
            WHERE codigo = :codigo
            LIMIT 1
        ");
        $st->execute([':codigo' => $codigo]);
        $cupom = $st->fetch(PDO::FETCH_ASSOC);

        if (!$cupom) {
            $_SESSION['erro_cupom'] = 'Cupom não encontrado.';
            unset($_SESSION['cupom']);
            return false;
        }

        if ((int)$cupom['ativo'] !== 1) {
            $_SESSION['erro_cupom'] = 'Cupom inativo.';
            unset($_SESSION['cupom']);
            return false;
        }

        if (!empty($cupom['data_validade'])) {
            // data_validade é DATE no seu schema
            $hoje = (new DateTime('today'))->format('Y-m-d');
            if ($cupom['data_validade'] < $hoje) {
                $_SESSION['erro_cupom'] = 'Cupom expirado.';
                unset($_SESSION['cupom']);
                return false;
            }
        }

        // Salva só o que é necessário para precificação no checkout
        $_SESSION['cupom'] = [
            'id'           => (int)$cupom['id'],
            'codigo'       => (string)$cupom['codigo'],
            'tipo'         => (string)$cupom['tipo'],    // 'percentual' (padrão) ou outro que você usar
            'valor'        => (float)$cupom['valor'],
            'descricao'    => $cupom['descricao'],
            'valor_maximo' => $cupom['valor_maximo'] !== null ? (float)$cupom['valor_maximo'] : null,
            'valor_minimo' => $cupom['valor_minimo'] !== null ? (float)$cupom['valor_minimo'] : null,
            'data_validade'=> $cupom['data_validade'] ?: null,
            // metadados opcionais
            'nome_user'    => $cupom['nome_user'] ?? null,
            'nome_do_dono' => $cupom['nome_do_dono'] ?? null,
            'whatsapp'     => $cupom['whatsapp'] ?? null,
        ];

        unset($_SESSION['erro_cupom']);
        return true;
    }
}

// === Deep link de cupom ===
$cupomParam = null;
if (isset($_GET['cupom'])) {
    $cupomParam = (string)$_GET['cupom'];
} elseif (isset($_GET['r'])) {
    $cupomParam = (string)$_GET['r'];
} elseif (isset($_GET['F'])) {
    $cupomParam = (string)$_GET['F'];
}

if ($cupomParam !== null) {
    $codigo = strtoupper(trim($cupomParam));

    $jaAplicado = isset($_SESSION['cupom']['codigo']) &&
                  strtoupper((string)$_SESSION['cupom']['codigo']) === $codigo;

    if (!$jaAplicado && $codigo !== '') {
        // Se existir seu helper antigo, use-o; senão usa o alinhado ao DB.
        if (function_exists('aplicarCupomRevendedor')) {
            aplicarCupomRevendedor($pdo, $codigo);
        } else {
            aplicarCupomRevendedorDB($pdo, $codigo);
        }

        $_SESSION['cupom_origem'] = 'deeplink';
    }

    // Limpa URL pra não reaplicar ao recarregar
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/includes/auth.php';

$u = usuarioAtual();
$needsPhone = !empty($_SESSION['needs_phone']);
$use_scroll_container = true;
$page = 'home';

// CSS específico da home (mantido)
$page_specific_styles = <<<HTML
<style>
body[data-is-home="1"] .navbar{
  --bs-navbar-toggler-icon-bg: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='%23ffffff' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e");
}
body[data-is-home="1"] .navbar .navbar-toggler{
  border-color: rgba(255,255,255,.35) !important;
}
/* Evite usar filter no ícone, remova se existir em outro CSS:
body[data-is-home="1"] .navbar .navbar-toggler-icon { filter: invert(1) grayscale(1); }
*/
@media (max-width: 991.98px){
  body[data-is-home="1"] .navbar .navbar-collapse{
    background:#000 !important;
    border-bottom-color: rgba(255,255,255,.12) !important;
  }
  body[data-is-home="1"] .navbar .nav-link{ color:#fff !important; }
}
/* MOBILE: Aproxima "Nossas Coleções" da "Nossa História" */
@media (max-width: 991px){
  .collection-preview{ padding-bottom: 18px; }
  .collection-preview .row.mb-5{ margin-bottom: 1px !important; }
  .about-section{ padding-top: 28px; }
}

/* FIX: tira a faixa branca entre "Nossas Coleções" e "Nossa História" (mobile) */
@media (max-width: 991.98px){
  /* zera o respiro de baixo da seção */
  .collection-preview{ padding-bottom: 5 !important; }

  /* compacta o cabeçalho (título + texto) das coleções */
  .collection-preview .row.mb-5{ margin-bottom: 6px !important; }

  /* remove qualquer respiro extra do grid */
  .collection-grid{ margin-bottom: 0 !important; }

  /* espaçamento entre cards, mas zera no último da seção */
  .collection-item{ margin-bottom: 14px; }
  .collection-grid > *:last-child .collection-item{ margin-bottom: 0 !important; }

  /* aproxima a seção seguinte */
  .about-section{ padding-top: 12px !important; }
}
/* Força branco nas partes do título de revendedor */
.revendedor-title .txt-white{ color: var(--white) !important; }
/* Avatar redondinho preenchido */
.testimonial-image{
  --avatar-size: 96px;            /* ajuste se quiser maior/menor */
  width: var(--avatar-size);
  height: var(--avatar-size);
  border-radius: 50%;
  overflow: hidden;
  display: inline-block;
}

.testimonial-image img{
  width: 100%;
  height: 100%;
  display: block;                 /* remove gaps do img inline */
  object-fit: cover;              /* preenche o círculo sem distorcer */
  object-position: center;        /* centraliza o corte */
}

/* MOBILE: Justificar texto da descrição do revendedor */
@media (max-width: 991px) {
    .revendedor-description {
        text-align: justify !important;
        text-justify: inter-word;
    }
}

/* Link Parceiros Revendedores - mesmo estilo do badge "Oportunidade Exclusiva" */
.btn-parceiro-revendedor {
    background: linear-gradient(135deg, var(--gold), #f8d57e);
    color: var(--black) !important;
    padding: 4px 12px;
    text-decoration: none;
    border-radius: 20px;
    font-size: 1em;
    font-weight: 500;
    line-height: 1.2;
    display: inline;
    transition: all 0.3s ease;
    box-shadow: 0 3px 10px rgba(212, 175, 55, 0.3);
}

.btn-parceiro-revendedor:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(212, 175, 55, 0.4);
    color: var(--black) !important;
}

/* MOBILE: Ajustes específicos */
@media (max-width: 991px) {
    .btn-parceiro-revendedor {
        padding: 3px 10px;
        font-size: 0.95em;
    }
}
/* MOBILE: Remove Links Rápidos e Coleções do Footer */
@media (max-width: 991px) {
    .footer .col-lg-2.col-md-6.mb-5.mb-md-0 {
        display: none !important;
    }
    
    /* Ajusta o layout para ocupar o espaço disponível */
    .footer .col-lg-4.mb-5.mb-lg-0 {
        width: 50%;
    }
    
    .footer .col-lg-4.col-md-6 {
        width: 50%;
    }
}

/* MOBILE: Ajustes adicionais para telas menores */
@media (max-width: 767px) {
    .footer .col-lg-4.mb-5.mb-lg-0,
    .footer .col-lg-4.col-md-6 {
        width: 100%;
        text-align: center;
    }
    
    .footer .social-links {
        justify-content: center;
    }
    
    .footer-contact {
        justify-content: center;
        text-align: center;
    }
    
    .footer-contact i {
        margin-right: 10px;
    }
}
/* MOBILE: Aumentar botão do Instagram e adicionar linha roxa em Contate-nos */
@media (max-width: 991px) {
    /* Aumenta o botão do Instagram */
    .footer .social-links a {
        width: 44px;
        height: 44px;
        line-height: 44px;
        font-size: 1.2rem;
    }
    
    /* Adiciona linha roxa debaixo de "Contate-nos" */
    .footer .col-lg-4.col-md-6 .footer-title::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        width: 60px;
        height: 2px;
        background: var(--purple);
        border-radius: 1px;
    }
    
    /* Garante que a logo fique igual ao header */
    .footer-logo {
        font-family: 'Cormorant Garamond', serif;
        font-weight: 500;
        font-size: 28px;
        color: var(--white);
        letter-spacing: 1px;
    }
    
    .footer-logo .text-purple {
        color: var(--purple) !important;
    }
}

/* Ajustes adicionais para telas muito pequenas */
@media (max-width: 575px) {
    .footer .social-links a {
        width: 42px;
        height: 42px;
        line-height: 42px;
        font-size: 1.1rem;
    }
}
/* ===== Instagram maior no mobile (ícone + texto) ===== */
.social-links { display: flex; gap: 10px; }
.social-links a {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px; height: 36px;
  border-radius: 50%;
  border: 1px solid rgba(255,255,255,0.3);
  color: var(--white);
  transition: var(--transition);
  text-decoration: none;
}

.social-links a:hover {
  background-color: var(--purple);
  border-color: var(--purple);
  transform: translateY(-3px);
}

/* Botão específico do Instagram com label (desktop: mantém “bolinha” só com ícone) */
.social-links .ig-btn { padding: 0 12px; gap: 8px; }
.social-links .ig-btn span { display: none; font-weight: 600; letter-spacing: .3px; }

/* MOBILE: expande o Instagram para pill com texto */
@media (max-width: 991px){
  .social-links a { 
    width: auto; height: 40px; line-height: 40px; 
    border-radius: 999px; padding: 0 14px;
  }
  .social-links .ig-btn span { display: inline; }
  .social-links .ig-btn i { font-size: 1rem; }
}
/* Linha sob os títulos do footer */
.footer-title{
  position: relative;
  padding-bottom: 10px;
  margin-bottom: 25px;
  font-weight: 300;
}
.footer-title::after{
  content:'';
  position: absolute;
  bottom: 0;
  left: 0;                 /* desktop: alinhada ao texto (à esquerda) */
  width: 30px;
  height: 1px;
  background: var(--purple);
}

/* MOBILE: centraliza o título e a linha juntos */
@media (max-width: 767px){
  .footer-title{ text-align: center; }
  .footer-title::after{
    left: 50%;
    transform: translateX(-50%);  /* fica exatamente no meio do texto */
  }

  /* como as colunas do footer ficam centralizadas no seu CSS,
     isso garante que a linha roxa de “Contate-nos” acompanhe o texto */
}
/* ===== IG: texto DENTRO do círculo (badge arredondado único) ===== */
.footer .social-links { display: flex; gap: 10px; }

/* Base do botão: um único “pill” que envolve ícone + texto */
.footer .social-links .ig-btn{
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 0 14px;              /* dá espaço pro texto */
  min-height: 40px;             /* altura confortável */
  border: 1px solid rgba(255,255,255,.3);
  border-radius: 999px;         /* borda 100% arredondada (look de círculo esticado) */
  color: #fff;
  background: transparent;
  text-decoration: none;
  line-height: 1;
  transition: var(--transition);
}

/* Ícone e label sempre visíveis, lado a lado (desktop e mobile) */
.footer .social-links .ig-btn i{ font-size: 1rem; }
.footer .social-links .ig-btn span{
  display: inline;
  font-weight: 600;
  letter-spacing: .3px;
}

/* Hover */
.footer .social-links .ig-btn:hover{
  background-color: var(--purple);
  border-color: var(--purple);
  transform: translateY(-3px);
}

/* Mobile: um pouquinho maior p/ toque */
@media (max-width: 991px){
  .footer .social-links .ig-btn{
    min-height: 44px;
    padding: 0 16px;
  }
}
/* IG: ícone + texto DENTRO do mesmo shape — agora RETÂNGULO */
.footer .social-links .ig-btn{
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: auto !important;            /* ignora largura fixa das bolinhas */
  height: 40px;                      /* mesma altura das bolinhas */
  padding: 0 14px;                   /* espaço pro texto */
  border: 1px solid rgba(255,255,255,.3);
  border-radius: 10px !important;    /* retângulo (ajuste pra 6px se quiser mais “reto”) */
  background: transparent;
  color: #fff;
  text-decoration: none;
  line-height: 1 !important;         /* neutraliza line-height herdado */
  transition: var(--transition);
}

.footer .social-links .ig-btn i{ font-size: 1rem; }

.footer .social-links .ig-btn span{
  display: inline !important;        /* texto SEMPRE visível (desktop e mobile) */
  font-weight: 600;
  letter-spacing: .3px;
  white-space: nowrap;               /* evita quebrar “Instagram” */
}

.footer .social-links .ig-btn:hover{
  background: var(--purple);
  border-color: var(--purple);
  transform: translateY(-3px);
}

/* Mobile: área de toque maior */
@media (max-width: 991px){
  .footer .social-links .ig-btn{
    height: 44px;
    padding: 0 16px;
  }
}

/* Remover a linha do título "Contate-nos" SOMENTE no mobile */
@media (max-width: 991.98px){
  /* coluna do Contate-nos no footer */
  .footer .col-lg-4.col-md-6 .footer-title::after,
  .footer .col-lg-4.col-md-6 .footer-title:after{
    content: none !important;
    display: none !important;
    width: 0 !important;
    height: 0 !important;
  }
}

/* === Cards estilo Catálogo (thumb + overlay + ícones) === */
.card-prod{
  position:relative; display:block; text-decoration:none; color:inherit;
  background:#fff; border:1px solid #eee; border-radius:14px; overflow:hidden;
  transition:.2s ease; box-shadow:0 8px 20px rgba(0,0,0,.04);
}
.card-prod:hover{ transform: translateY(-2px); box-shadow:0 14px 28px rgba(0,0,0,.08); }

.card-prod .thumb{
  position:relative; background:#f8f9fa; aspect-ratio: 4/5;
  display:flex; align-items:center; justify-content:center; overflow:hidden;
}
.card-prod img, .card-prod video{ width:100%; height:100%; object-fit:cover; }
.card-prod video{ background:#000; }            /* vídeo com “letterbox” elegante */

.card-prod .overlay{
  position:absolute; inset:0; pointer-events:none;
  background: linear-gradient(to top, rgba(0,0,0,.55), rgba(0,0,0,.18) 60%, transparent);
  opacity:0; transition:.2s ease;
}
.card-prod:hover .overlay{ opacity:1; }

.card-prod .actions{
  position:absolute; right:10px; bottom:10px; display:flex; gap:8px; z-index:3;
}
.card-prod .act-btn{
  width:40px; height:40px; border-radius:10px; border:0; background:#fff;
  display:inline-flex; align-items:center; justify-content:center;
  box-shadow:0 8px 20px rgba(0,0,0,.12); transition:.15s ease; cursor:pointer;
}
.card-prod .act-btn:hover{ transform: translateY(-2px); }
.card-prod .act-btn i{ font-size:1rem; color:#6a0dad; }

.card-prod .body{ padding:.85rem .9rem 1rem; }
.card-prod .title{ font-weight:600; margin:0 0 2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.card-prod .type{ font-size:.8rem; color:#6c757d; text-transform:uppercase; letter-spacing:.6px; }
.card-prod .price{ font-weight:700; color:#6a0dad; margin:.35rem 0 0; }

/* badge de vídeo na miniatura (opcional) */
.card-prod .badge-video{
  position:absolute; left:10px; bottom:10px; z-index:3;
  background:rgba(0,0,0,.65); color:#fff; font-size:.75rem; padding:.25rem .5rem; border-radius:8px;
}

/* mobile: cards com cantos grandes e sombras suaves */
@media (max-width: 991.98px){
  .card-prod{ border-radius:18px; box-shadow:0 10px 24px rgba(0,0,0,.08); }
}

/* Botão “parar” que aparece enquanto o vídeo toca no card */
.video-stop-btn{
  position:absolute; left:10px; top:10px; z-index:4;
  width:40px; height:40px; border-radius:10px; border:0;
  background:#fff; display:inline-flex; align-items:center; justify-content:center;
  box-shadow:0 8px 20px rgba(0,0,0,.12); cursor:pointer;
}
.video-stop-btn i{ font-size:1rem; color:#6a0dad; }

/* some o badge “Vídeo” quando estiver tocando */
.thumb.playing .badge-video{ display:none !important; }

.card-prod .actions{ display:none; }

/* Mostra as actions só no mobile (≤ 991.98px) */
@media (max-width: 991.98px){
  .card-prod .actions{ 
    display:flex; 
  }
  /* badge “Vídeo” também só no mobile (se quiser) */
  .card-prod .badge-video{ display:block; }
}

/* Opcional: em telas maiores, esconda o badge “Vídeo” */
@media (min-width: 992px){
  .card-prod .badge-video{ display:none; }
  /* Esconde qualquer ação antiga do card (olho / play / badge) */
.card-prod .actions,
.card-prod .badge-video{ display: none !important; }

/* Botão flutuante "Adicionar" dentro da thumb */
.card-prod .add-to-cart-btn{
  position:absolute; right:10px; bottom:10px; z-index:3;
  border:0; border-radius:12px; padding:.65rem .9rem;
  display:inline-flex; align-items:center; gap:.5rem;
  background: linear-gradient(135deg, #6a0dad, #4a0072);
  color:#fff; font-weight:700; box-shadow:0 10px 22px rgba(106,13,173,.22);
  transition: transform .12s ease, box-shadow .2s ease, filter .2s ease;
}
.card-prod .add-to-cart-btn:hover{
  transform: translateY(-1px);
  box-shadow: 0 14px 26px rgba(106,13,173,.28);
  filter: brightness(1.02);
}
.card-prod .add-to-cart-btn i{ font-size:1.05rem; }

/* Mobile: se preferir full-width, basta descomentar
@media (max-width: 991.98px){
  .card-prod .add-to-cart-btn{ left:10px; right:10px; width: calc(100% - 20px); justify-content:center; }
}
*/


</style>
HTML;

include __DIR__ . '/includes/header.php';

/**
 * Destaques alinhados ao seu DB (tabela produtos + produto_imagens)
 * Evita depender de obterProdutos() caso ela esteja usando colunas que não existem.
 */
if (!function_exists('obterProdutosHome')) {
    function obterProdutosHome(PDO $pdo, int $limit = 3): array
    {
        $limit = max(1, min(50, $limit));

        $sql = "
            SELECT
                p.id, p.codigo, p.item_no, p.nome, p.tipo, p.tags,
                p.preco, p.preco_custo, p.descricao, p.quantidade_vendas, p.observacoes_padrao,
                (
                    SELECT pi.imagem_url
                    FROM produto_imagens pi
                    WHERE pi.produto_id = p.id
                      AND pi.imagem_url REGEXP '\\\\.(jpe?g|png|gif|webp|avif)$'
                    ORDER BY pi.principal DESC, pi.ordem ASC
                    LIMIT 1
                ) AS imagem_principal
            FROM produtos p
            ORDER BY p.quantidade_vendas DESC, p.id DESC
            LIMIT :lim
        ";

        $st = $pdo->prepare($sql);
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

// Carrega destaques (uma vez só, sem duplicar chamada)
try {
    // Se você quiser continuar usando obterProdutos() quando ela estiver correta:
    if (function_exists('obterProdutos')) {
        $produtos_destaque = obterProdutos($pdo, 3);
    } else {
        $produtos_destaque = obterProdutosHome($pdo, 3);
    }
} catch (Throwable $e) {
    error_log('[index destaques] ' . $e->getMessage());
    $produtos_destaque = obterProdutosHome($pdo, 3);
}
?>


<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>amorAmora | Joalheria de Luxo</title>
    <!-- Bootstrap CSS -->
    <!-- <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"> -->
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@300;400;500;600;700&family=Montserrat:wght@200;300;400;500;600&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Locomotive Scroll -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/locomotive-scroll@4.1.4/dist/locomotive-scroll.min.css">
    <!-- Google -->
    <meta name="google-site-verification" content="jQurgCTSKhdkssxNxOrySUE1cziSQyU-n3iqFe3ukbM"/>
    <!-- Custom CSS -->
    <?php require_once 'includes/enhanced-styles.php'; ?>
    <style>
        :root {
            --purple: #6a0dad;
            --light-purple: #9b59b6;
            --dark-purple: #4a0072;
            --gold: #ffd343;
            --light-gold: #f8f0dd;
            --black: #000000;
            --white: #ffffff;
            --off-white: #f9f9f9;
            --light-gray: #f2f2f2;
            --medium-gray: #e0e0e0;
            --dark-gray: #333333;
            --text-color: #1a1a1a;
            --transition: all 0.4s cubic-bezier(0.165, 0.84, 0.44, 1);
        }

        /* Base Styles */
        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Montserrat', sans-serif;
            font-weight: 300;
            color: var(--text-color);
            background-color: var(--white);
            overflow-x: hidden;
            line-height: 1.8;
            letter-spacing: 0.01em;
        }

        h1,
        h2,
        h3,
        h4,
        h5,
        h6 {
            font-family: 'Cormorant Garamond', serif;
            font-weight: 400;
            letter-spacing: 0.02em;
            line-height: 1.3;
        }


        p {
            font-weight: 300;
        }

        a {
            text-decoration: none;
            color: inherit;
            transition: var(--transition);
        }

        img {
            max-width: 100%;
        }

        .text-purple {
            color: var(--purple);
        }

        .bg-light-gray {
            background-color: var(--light-gray);
        }

        /* Cursor */
        .custom-cursor {
            position: fixed;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background-color: var(--purple);
            pointer-events: none;
            z-index: 9999;
            transform: translate(-50%, -50%);
            transition: width 0.3s, height 0.3s, background-color 0.3s;
            mix-blend-mode: difference;
        }

        .custom-cursor.expand {
            width: 40px;
            height: 40px;
            background-color: rgba(106, 13, 173, 0.2);
            border: 1px solid var(--purple);
        }

        /* Navbar */
        .navbar {
            padding: 25px 0;
            transition: var(--transition);
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            background-color: transparent;
        }

        .navbar.scrolled {
            padding: 15px 0;
            background-color: rgba(255, 255, 255, 0.95);
            box-shadow: 0 5px 30px rgba(0, 0, 0, 0.05);
        }

        .navbar.scrolled .navbar-brand,
        .navbar.scrolled .nav-link {
            color: var(--text-color);
        }

        .navbar-brand {
            font-family: 'Cormorant Garamond', serif;
            font-weight: 500;
            font-size: 28px;
            color: var(--white);
            letter-spacing: 1px;
        }

        .navbar-nav .nav-link {
            font-family: 'Montserrat', sans-serif;
            font-weight: 400;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 2px;
            color: var(--white);
            margin: 0 15px;
            padding: 8px 0;
            position: relative;
        }

        .navbar-nav .nav-link::after {
            content: '';
            position: absolute;
            width: 0;
            height: 1px;
            bottom: 5px;
            left: 0;
            background-color: currentColor;
            transition: var(--transition);
        }

        .navbar-nav .nav-link:hover::after {
            width: 100%;
        }

        .cart-count {
            position: absolute;
            top: -5px;
            right: -8px;
            background-color: var(--purple);
            color: var(--white);
            font-size: 10px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }




        .hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle, transparent 60%, rgba(0, 0, 0, 0.5) 100%);
        }

        .hero-content {
            position: relative;
            z-index: 2;
        }

        .hero h1 {
            font-size: 5.5rem;
            font-weight: 300;
            margin-bottom: 20px;
            color: var(--white);
            opacity: 0;
            transform: translateY(30px);
            animation: fadeInUp 1s ease forwards 0.5s;
        }

        .hero p {
            font-size: 1.2rem;
            margin-bottom: 40px;
            color: var(--white);
            opacity: 0.9;
            max-width: 600px;
            opacity: 0;
            transform: translateY(30px);
            animation: fadeInUp 1s ease forwards 0.8s;
        }

        .btn-outline-light {
            border: 1px solid var(--white);
            color: var(--white);
            background: transparent;
            padding: 12px 30px;
            font-size: 0.9rem;
            letter-spacing: 2px;
            text-transform: uppercase;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
            z-index: 1;
            opacity: 0;
            transform: translateY(30px);
            animation: fadeInUp 1s ease forwards 1.1s;
        }

        .btn-outline-light::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 0;
            height: 100%;
            background-color: var(--white);
            transition: var(--transition);
            z-index: -1;
        }

        .btn-outline-light:hover {
            color: var(--black);
        }

        .btn-outline-light:hover::before {
            width: 100%;
        }

        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Scroll Down Indicator */
        .scroll-down {
            position: absolute;
            bottom: 40px;
            left: 50%;
            transform: translateX(-50%);
            color: var(--white);
            font-size: 12px;
            letter-spacing: 2px;
            text-transform: uppercase;
            display: flex;
            flex-direction: column;
            align-items: center;
            opacity: 0;
            animation: fadeIn 1s ease forwards 1.5s;
        }

        .scroll-down span {
            margin-bottom: 10px;
        }

        .scroll-down .mouse {
            width: 26px;
            height: 40px;
            border: 2px solid var(--white);
            border-radius: 20px;
            position: relative;
        }

        .scroll-down .mouse::before {
            content: '';
            position: absolute;
            top: 8px;
            left: 50%;
            transform: translateX(-50%);
            width: 4px;
            height: 8px;
            background-color: var(--white);
            border-radius: 2px;
            animation: scrollMouse 2s infinite;
        }

        @keyframes scrollMouse {
            0% {
                opacity: 1;
                transform: translateX(-50%) translateY(0);
            }

            100% {
                opacity: 0;
                transform: translateX(-50%) translateY(15px);
            }
        }

        @keyframes fadeIn {
            to {
                opacity: 1;
            }
        }

        /* About Section */
        .about-section {
            padding: 120px 0;
            position: relative;
            overflow: hidden;
        }

        .about-section::before {
            content: '';
            position: absolute;
            top: -100px;
            right: -100px;
            width: 400px;
            height: 400px;
            background-color: rgba(106, 13, 173, 0.03);
            border-radius: 50%;
            z-index: 0;
        }

        .about-image {
            position: relative;
            overflow: hidden;
        }

        .about-image img {
            transition: transform 1.2s cubic-bezier(0.165, 0.84, 0.44, 1);
        }

        .about-image:hover img {
            transform: scale(1.05);
        }

        .about-image::after {
            content: '';
            position: absolute;
            top: 20px;
            left: 20px;
            right: 20px;
            bottom: 20px;
            border: 1px solid rgba(106, 13, 173, 0.2);
            z-index: 1;
            opacity: 0;
            transform: scale(1.1);
            transition: var(--transition);
        }

        .about-image:hover::after {
            opacity: 1;
            transform: scale(1);
        }

        .about-content {
            padding-left: 50px;
        }

        .section-title {
            position: relative;
            margin-bottom: 40px;
            font-size: 2.5rem;
            font-weight: 300;
        }

        .section-title::after {
            content: '';
            position: absolute;
            bottom: -15px;
            left: 0;
            width: 60px;
            height: 1px;
            background: var(--purple);
        }

        .section-title.text-center::after {
            left: 50%;
            transform: translateX(-50%);
        }

        .section-title::after {
            left: 50%;
            transform: translateX(-50%);
        }

        .about-content p {
            margin-bottom: 25px;
            font-weight: 300;
            line-height: 1.8;
        }

        .btn-purple {
            background-color: transparent;
            color: var(--purple);
            border: 1px solid var(--purple);
            padding: 12px 30px;
            font-size: 0.9rem;
            letter-spacing: 2px;
            text-transform: uppercase;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
            z-index: 1;
        }

        .btn-purple::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 0;
            height: 100%;
            background-color: var(--purple);
            transition: var(--transition);
            z-index: -1;
        }

        .btn-purple:hover {
            color: var(--white);
        }

        .btn-purple:hover::before {
            width: 100%;
        }

        /* Featured Products */
        .featured-products {
            padding: 120px 0;
            background-color: var(--light-gray);
            position: relative;
            overflow: hidden;
        }

        .featured-products::after {
            content: '';
            position: absolute;
            bottom: -100px;
            left: -100px;
            width: 400px;
            height: 400px;
            background-color: rgba(106, 13, 173, 0.03);
            border-radius: 50%;
            z-index: 0;
        }

        .product-card {
            background-color: var(--white);
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
            transition: var(--transition);
            border: none;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.03);
        }

        .product-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.08);
        }

        .product-img-container {
            position: relative;
            overflow: hidden;
            aspect-ratio: 1 / 1;
        }

        .product-img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 1.2s cubic-bezier(0.165, 0.84, 0.44, 1);
        }

        .product-card:hover .product-img {
            transform: scale(1.1);
        }

        .product-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(to bottom, transparent 50%, rgba(0, 0, 0, 0.5) 100%);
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
            z-index: 2;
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
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            transition: var(--transition);
        }

        .cart-add-btn:hover {
            background-color: var(--purple);
            color: var(--white);
            transform: translateY(-3px);
        }

        .product-content {
            padding: 25px;
            text-align: center;
        }

        .product-title {
            font-size: 1.2rem;
            margin-bottom: 5px;
            font-weight: 400;
        }

        .product-title a {
            color: var(--text-color);
            transition: var(--transition);
        }

        .product-title a:hover {
            color: var(--purple);
        }

        .product-category {
            color: var(--dark-gray);
            font-size: 0.9rem;
            margin-bottom: 10px;
            font-weight: 300;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .product-price {
            color: var(--purple);
            font-weight: 500;
            margin-bottom: 0;
        }

        /* Testimonials */
        .testimonials {
            padding: 120px 0;
            background-color: var(--white);
            position: relative;
        }

        .testimonial-item {
            text-align: center;
            padding: 40px;
            background-color: var(--white);
            transition: var(--transition);
            margin: 20px 10px;
            position: relative;
        }

       

        .testimonial-image {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            margin: 0 auto 20px;
            overflow: hidden;
            border: 1px solid rgba(106, 13, 173, 0.2);
        }

        .testimonial-text {
            font-style: italic;
            margin-bottom: 20px;
            position: relative;
            font-family: 'Cormorant Garamond', serif;
            font-size: 1.2rem;
            line-height: 1.8;
        }

        .testimonial-name {
            font-weight: 500;
            margin-bottom: 5px;
            font-family: 'Montserrat', sans-serif;
            font-size: 0.9rem;
            letter-spacing: 1px;
            text-transform: uppercase;
        }

        .testimonial-position {
            color: var(--purple);
            font-size: 0.8rem;
            font-weight: 300;
        }

        /* Newsletter/Revendedor Section */
        .newsletter {
            padding: 120px 0;
            background: linear-gradient(rgba(0, 0, 0, 0.7), rgba(0, 0, 0, 0.7)), url('/placeholder.svg?height=800&width=1920') center/cover fixed no-repeat;
            position: relative;
            color: var(--white);
        }

        .newsletter-content {
            max-width: 650px;
            margin: 0 auto;
            position: relative;
            z-index: 2;
            text-align: center;
        }

        .newsletter-title {
            font-size: 3rem;
            font-weight: 300;
            margin-bottom: 20px;
            color: var(--white);
        }

        .newsletter-divider {
            width: 60px;
            height: 1px;
            background: var(--white);
            margin: 30px auto;
        }

        .newsletter-description {
            font-size: 1.1rem;
            line-height: 1.8;
            margin-bottom: 40px;
            opacity: 0.9;
        }

        .earnings-preview {
            display: inline-flex;
            align-items: center;
            background: rgba(255, 255, 255, 0.1);
            padding: 20px 40px;
            margin-bottom: 40px;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }

        .earnings-icon {
            font-size: 2rem;
            color: var(--gold);
            margin-right: 20px;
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
            margin-bottom: 5px;
        }

        .earnings-value {
            color: var(--gold);
            font-size: 1.8rem;
            font-weight: 300;
            font-family: 'Cormorant Garamond', serif;
        }

        .newsletter-btn {
            display: inline-block;
            background: transparent;
            color: var(--white);
            border: 1px solid var(--white);
            padding: 12px 40px;
            font-size: 0.9rem;
            letter-spacing: 2px;
            text-transform: uppercase;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
            z-index: 1;
        }

        .newsletter-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 0;
            height: 100%;
            background-color: var(--white);
            transition: var(--transition);
            z-index: -1;
        }

        .newsletter-btn:hover {
            color: var(--black);
        }

        .newsletter-btn:hover::before {
            width: 100%;
        }

        .newsletter-btn i {
            margin-left: 10px;
            transition: transform 0.3s ease;
        }

        .newsletter-btn:hover i {
            transform: translateX(5px);
        }

        /* Footer */
        .footer {
            padding: 80px 0 30px;
            background-color: var(--black);
            color: var(--white);
        }

        .footer-logo {
            font-family: 'Cormorant Garamond', serif;
            font-weight: 400;
            font-size: 28px;
            color: var(--white);
            margin-bottom: 20px;
            display: inline-block;
        }

        .footer-text {
            color: rgba(255, 255, 255, 0.7);
            margin-bottom: 30px;
            font-weight: 300;
            line-height: 1.8;
        }

        .footer-title {
            color: var(--white);
            margin-bottom: 25px;
            position: relative;
            padding-bottom: 10px;
            font-size: 1.2rem;
            font-weight: 300;
            letter-spacing: 1px;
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
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            transition: var(--transition);
            position: relative;
            padding-left: 0;
            font-weight: 300;
        }

        .footer-links a::before {
            content: '';
            position: absolute;
            width: 0;
            height: 1px;
            bottom: -3px;
            left: 0;
            background-color: var(--white);
            transition: var(--transition);
        }

        .footer-links a:hover {
            color: var(--white);
        }

        .footer-links a:hover::before {
            width: 100%;
        }

        .footer-contact {
            margin-bottom: 20px;
            display: flex;
            align-items: flex-start;
        }

        .footer-contact i {
            color: var(--purple);
            margin-right: 15px;
            font-size: 16px;
            margin-top: 5px;
        }

        .footer-contact span {
            color: rgba(255, 255, 255, 0.7);
            font-weight: 300;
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
            border: 1px solid rgba(255, 255, 255, 0.3);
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
            transform: translateY(-3px);
        }

        .copyright {
            text-align: center;
            padding-top: 30px;
            margin-top: 50px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.5);
            font-size: 0.9rem;
            font-weight: 300;
        }

        /* Animations */
        .fade-up {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 1s ease, transform 1s ease;
        }

        .fade-up.active {
            opacity: 1;
            transform: translateY(0);
        }

        /* Responsive */
        @media (max-width: 991px) {
            .hero h1 {
                font-size: 4rem;
            }

            .about-content {
                padding-left: 0;
                margin-top: 50px;
            }

            .navbar-collapse {
                background-color: rgba(255, 255, 255, 0.95);
                padding: 20px;
                border-radius: 5px;
            }

            .navbar-collapse .nav-link {
                color: var(--text-color);
            }
        }

        @media (max-width: 767px) {
            .hero h1 {
                font-size: 3rem;
            }

            .hero p {
                font-size: 1rem;
            }

            .section-title {
                font-size: 2rem;
            }

            .newsletter-title {
                font-size: 2.5rem;
            }

            .earnings-preview {
                flex-direction: column;
                text-align: center;
                padding: 20px;
            }

            .earnings-icon {
                margin-right: 0;
                margin-bottom: 10px;
            }

            .earnings-text {
                text-align: center;
            }
        }

        /* Parallax Effect */
        .parallax {
            transition: transform 0.5s cubic-bezier(0.165, 0.84, 0.44, 1);
        }

        /* Image Reveal Animation */
        .reveal-image {
            position: relative;
            overflow: hidden;
        }

        .reveal-image::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: var(--purple);
            transform: translateX(-100%);
            animation: revealImage 1.2s cubic-bezier(0.77, 0, 0.175, 1) forwards;
        }

        @keyframes revealImage {
            0% {
                transform: translateX(-100%);
            }

            50% {
                transform: translateX(0);
            }

            100% {
                transform: translateX(100%);
            }
        }

        /* Floating Elements */
        .float-element {
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-15px);
            }

            100% {
                transform: translateY(0);
            }
        }

        /* Decorative Elements */
        .decorative-line {
            position: absolute;
            width: 1px;
            background-color: rgba(106, 13, 173, 0.2);
        }

        .decorative-line.vertical {
            height: 100px;
        }

        .decorative-line.horizontal {
            height: 1px;
            width: 100px;
        }

        .decorative-circle {
            position: absolute;
            border-radius: 50%;
            border: 1px solid rgba(106, 13, 173, 0.2);
        }

        /* Collection Preview */
        .collection-preview {
            padding: 120px 0;
            background-color: var(--white);
            position: relative;
            overflow: hidden;
        }

        .collection-item {
            position: relative;
            overflow: hidden;
            margin-bottom: 30px;
            aspect-ratio: 1 / 1.5;
        }

        .collection-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 1.2s cubic-bezier(0.165, 0.84, 0.44, 1);
        }

        .collection-item:hover .collection-image {
            transform: scale(1.1);
        }

        .collection-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(to bottom, transparent 50%, rgba(0, 0, 0, 0.7) 100%);
            display: flex;
            align-items: flex-end;
            padding: 30px;
            opacity: 0;
            transition: var(--transition);
        }

        .collection-item:hover .collection-overlay {
            opacity: 1;
        }

        .collection-content {

            color: var(--white);
        }

        .collection-title {
            font-size: 1.5rem;
            margin-bottom: 10px;
            font-weight: 300;
            color: white;
        }

        .collection-link {
            color: var(--white);
            font-size: 0.9rem;
            letter-spacing: 1px;
            text-transform: uppercase;
            position: relative;
            padding-bottom: 5px;
        }

        .collection-link::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 1px;
            background-color: var(--white);
            transition: var(--transition);
        }

        .collection-link:hover::after {
            width: 100%;
        }


        /* Faz a section ocupar toda a viewport */
        .hero {
            position: relative;
            height: 100vh;
            overflow: hidden;
            display: flex;
            align-items: center;
        }

        .bg-video {
            position: absolute;
            top: 50%;
            left: 50%;
            min-width: 100%;
            min-height: 100%;
            transform: translate(-50%, -50%);
            object-fit: cover;
            z-index: -1;
        }

        .overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(rgba(0, 0, 0, 0.3), rgba(0, 0, 0, 0.3));
            z-index: 2;
        }

        .hero-content {
            position: relative;
            z-index: 3;
            color: #fff;
        }

        /* Estilos para a seção Torne-se um Revendedor */
        .revendedor-section {
            position: relative;
            padding: 150px 0;
            color: var(--white);
            overflow: hidden;
            z-index: 1;
        }

        .revendedor-bg-wrapper {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
        }

        .revendedor-bg-wrapper::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('/placeholder.svg?height=800&width=1920') center/cover no-repeat fixed;
            z-index: -2;
        }

        .revendedor-overlay {
          position: absolute;
          inset: 0;
          background-color: #fbfaff;
          z-index: -1;
        }


        .revendedor-particles {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: url('data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100"><circle cx="50" cy="50" r="1" fill="rgba(212,175,55,0.2)"/></svg>') repeat;
            opacity: 0.3;
            z-index: -1;
        }

        .revendedor-content {
            background-color: #7a1ac6;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            padding: 60px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.3);


            overflow: visible;
            /* deixa os filhos escaparem da caixa */
            position: relative;
            /* já está, só reforçando */
            z-index: 1;
            /* mantém o conteúdo abaixo do badge */

        }

        .revendedor-content::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(to bottom right,
                    rgba(255, 255, 255, 0) 0%,
                    rgba(255, 255, 255, 0.05) 50%,
                    rgba(255, 255, 255, 0) 100%);
            transform: rotate(45deg);
            animation: shine 8s infinite;
            z-index: -1;
        }

        .revendedor-badge {
            display: inline-block;
            background: linear-gradient(135deg, var(--gold), #f8d57e);
            color: var(--black);
            padding: 8px 20px;
            border-radius: 30px;
            font-size: 0.9rem;
            font-weight: 500;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 30px;
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
            transform: translateY(-50%);
            position: absolute;
            top: 0;
        }

        .revendedor-title {

            font-size: 3.5rem;
            font-weight: 300;
            margin-top: 30px;
            margin-bottom: 30px;
            line-height: 1.2;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.3);
        }

        .text-gold {
            color: var(--gold);
            font-weight: 400;
        }

        .revendedor-divider {
            position: relative;
            height: 1px;
            background: linear-gradient(to right, transparent, rgba(255, 255, 255, 0.3), transparent);
            margin: 40px auto;
            width: 80%;
        }

        .divider-icon {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: linear-gradient(135deg, var(--purple), var(--dark-purple));
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--gold);
            font-size: 1.2rem;
            box-shadow: 0 0 20px rgba(106, 13, 173, 0.5);
        }

        .revendedor-description {
            font-size: 1.2rem;
            line-height: 1.8;
            margin-bottom: 40px;
            text-align: center;
            max-width: 800px;
            margin-left: auto;
            margin-right: auto;
            color: rgba(255, 255, 255, 0.9);
        }

        .revendedor-stats {
            display: flex;
            justify-content: space-between;
            margin: 50px 0;
            flex-wrap: wrap;
        }

        .revendedor-stat-item {
            flex: 1;
            min-width: 200px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 15px;
            padding: 30px 20px;
            margin: 0 10px 20px;
            text-align: center;
            transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
        }

        .revendedor-stat-item:hover {
            transform: translateY(-10px);
            background: rgba(255, 255, 255, 0.1);
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--gold), #f8d57e);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            color: var(--dark-purple);
            font-size: 1.5rem;
            box-shadow: 0 10px 20px rgba(212, 175, 55, 0.2);
        }

        .stat-content h4 {
            font-size: 2rem;
            font-weight: 300;
            margin-bottom: 10px;
            color: var(--gold);
        }

        .stat-content p {
            color: rgba(255, 255, 255, 0.8);
            font-size: 0.9rem;
            margin-bottom: 0;
        }

        .revendedor-testimonial {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 15px;
            padding: 40px;
            margin: 50px 0;
            position: relative;
        }

        .testimonial-quote {
            position: absolute;
            top: -20px;
            left: 40px;
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, var(--gold), #f8d57e);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--dark-purple);
            font-size: 1rem;
            box-shadow: 0 5px 15px rgba(212, 175, 55, 0.3);
        }

        .revendedor-testimonial p {
            font-size: 1.1rem;
            font-style: italic;
            margin-bottom: 30px;
            color: rgba(255, 255, 255, 0.9);
            line-height: 1.8;
            font-family: 'Cormorant Garamond', serif;
        }

        .testimonial-author {
            display: flex;
            align-items: center;
        }

        .author-image {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            overflow: hidden;
            border: 2px solid var(--gold);
            margin-right: 20px;
        }

        .author-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .author-info h5 {
            font-size: 1.1rem;
            margin-bottom: 5px;
            font-weight: 400;
        }

        .author-info span {
            color: var(--gold);
            font-size: 0.9rem;
        }

        .revendedor-cta {
            text-align: center;
            margin-top: 50px;
            position: relative;
        }

        .btn-revendedor {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--gold), #f8d57e);
            color: var(--black);
            border: none;
            border-radius: 50px;
            padding: 18px 40px;
            font-size: 1.1rem;
            font-weight: 500;
            letter-spacing: 1px;
            text-transform: uppercase;
            transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
            box-shadow: 0 10px 30px rgba(212, 175, 55, 0.3);
            position: relative;
            overflow: hidden;
            z-index: 1;
        }

        .btn-revendedor::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, #f8d57e, var(--gold));
            opacity: 0;
            transition: all 0.5s cubic-bezier(0.25, 1, 0.5, 1);
            z-index: -1;
        }

        .btn-revendedor:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 40px rgba(212, 175, 55, 0.4);
            color: var(--black);
        }

        .btn-revendedor:hover::before {
            opacity: 1;
        }

        .btn-revendedor i {
            margin-left: 15px;
            transition: transform 0.3s ease;
        }

        .btn-revendedor:hover i {
            transform: translateX(5px);
        }

        .cta-info {
            display: flex;
            align-items: center;
            justify-content: center;
            margin-top: 20px;
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.9rem;
        }

        .cta-info i {
            color: var(--gold);
            margin-right: 10px;
        }

        .floating-gems {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 0;
        }

        .floating-gem {
            position: absolute;
            color: var(--gold);
            opacity: 0.2;
            filter: blur(1px);
        }

        .gem-1 {
            top: 15%;
            left: 10%;
            font-size: 2rem;
            animation: float 8s ease-in-out infinite;
        }

        .gem-2 {
            top: 60%;
            right: 15%;
            font-size: 3rem;
            animation: float 12s ease-in-out infinite;
            animation-delay: 2s;
        }

        .gem-3 {
            bottom: 20%;
            left: 20%;
            font-size: 2.5rem;
            animation: float 10s ease-in-out infinite;
            animation-delay: 4s;
        }

        @keyframes float {
            0% {
                transform: translateY(0) rotate(0deg);
            }

            50% {
                transform: translateY(-20px) rotate(10deg);
            }

            100% {
                transform: translateY(0) rotate(0deg);
            }
        }

        @keyframes shine {
            0% {
                left: -100%;
                opacity: 0;
            }

            20% {
                left: 100%;
                opacity: 0.3;
            }

            100% {
                left: 100%;
                opacity: 0;
            }
        }

        /* Responsividade */
        @media (max-width: 991px) {
            .revendedor-title {
                font-size: 2.8rem;
            }

            .revendedor-content {
                padding: 50px 30px;
            }

            .revendedor-stats {
                flex-direction: column;
            }

            .revendedor-stat-item {
                margin: 0 0 20px;
                width: 100%;
            }
        }

        @media (max-width: 767px) {
            .revendedor-section {
                padding: 100px 0;
            }

            .revendedor-title {
                font-size: 2.2rem;
            }

            .revendedor-description {
                font-size: 1rem;
            }

            .revendedor-testimonial {
                padding: 30px 20px;
            }

            .btn-revendedor {
                padding: 15px 30px;
                font-size: 1rem;
            }
        }

        .rtF {
            display: flex;
            align-items: center;
            justify-content: space-around;
        }
        .btn-parceiro {
    background-color: #f5c45b; /* ou a cor que você estiver usando */
    color: #ffffff;
    padding: 2px 6px;
    text-decoration: none;
    border-radius: 4px;
    font-size: 1em; /* igual ao texto do parágrafo */
    font-weight: normal; /* ou '500' se quiser um leve destaque */
    line-height: 1;
    display: inline;
}
/* Base continua igual: largura/altura 100% e transição */
.collection-image {
  width: 100%;
  height: 100%;
  display: block;
  transition: transform 1.2s cubic-bezier(0.165, 0.84, 0.44, 1);
}

/* Imagens continuam com "cover" para preencher bonito */
.collection-item img.collection-image {
  object-fit: cover;
}

/* VÍDEOS: mostrar a peça inteira e centralizar */
.collection-item video.collection-image {
  object-fit: contain;       /* não corta a joia */
  object-position: center;   /* centraliza */
  background: #000;          /* barras “letterbox” elegantes */
}

/* Evita zoom no hover dos vídeos (mantém a peça inteira à vista) */
.collection-item:hover video.collection-image {
  transform: none;
}

/* (opcional) Mobile: cards mais “quadrados” p/ melhor encaixe dos vídeos */
@media (max-width: 767px) {
  .collection-item { aspect-ratio: 1 / 1; }
}
/* --- LAYOUT das coleções em 2 colunas (md+) --- */
.collection-grid { gap: 30px; }
@media (min-width: 768px) {
  .collection-grid { display: grid; grid-template-columns: 1fr 1fr; }
  /* Esquerda (dois cards horizontais) */
  .collection-item.horizontal { aspect-ratio: 16 / 9; }
  /* Direita (um card alto ocupando a altura dos dois da esquerda)  */
  .collection-item.tall { aspect-ratio: 16 / 19; } /* ~2x 16:9 + gap visual */
}

/* Mantém seus ajustes de vídeo: ver peça inteira */
.collection-item video.collection-image {
  object-fit: contain;
  object-position: center;
  background: #000;
}
.collection-item:hover video.collection-image { transform: none; }

/* Mobile: empilha tudo normalmente */
@media (max-width: 767px) {
  .collection-item { aspect-ratio: 1 / 1; }
}

        /* Padrão: vídeos mostram a peça inteira (podem ter barras) */
.collection-item video.collection-image {
  object-fit: contain;
  object-position: center;
  background: #000;
}

/* EXCEÇÕES: preencher todo o card (sem barras) */
.collection-item.tall      video.collection-image, /* Brincos (card alto à direita) */
.collection-item.horizontal.fit-cover video.collection-image { /* Anéis */
  object-fit: cover;
  background: transparent; /* remove o fundo preto */
}
/* HOME: barras do hambúrguer sempre brancas */
body[data-is-home="1"] .navbar{
  --bs-navbar-toggler-icon-bg: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='%23ffffff' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e");
}

/* borda do botão no mobile: branca e translúcida */
body[data-is-home="1"] .navbar .navbar-toggler{
  border-color: rgba(255,255,255,.3) !important;
}
/* Garante que o ícone hambúrguer fique branco na HOME, sem depender só da variável */
body[data-is-home="1"] .navbar .navbar-toggler-icon{
  background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='%23ffffff' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e") !important;
}
/* Borda do botão branca no mobile (home) */
body[data-is-home="1"] .navbar .navbar-toggler{
  border-color: rgba(255,255,255,.35) !important;
}
/* Evite filtros que atrapalhem */
.navbar .navbar-toggler-icon{ filter:none !important; }

/* Botão "Adicionar" com visual premium (Home) */
.btn-add{
  position: relative;
  background: linear-gradient(135deg, #6a0dad, #4a0072); /* usa suas vars: var(--purple), var(--dark-purple) se preferir */
  border: 0;
  color: #fff;
  font-weight: 700;
  padding: .9rem 1.1rem;
  border-radius: 1rem;
  box-shadow: 0 10px 22px rgba(106,13,173,.22);
  transition: transform .12s ease, box-shadow .2s ease, filter .2s ease;
  display: inline-flex; align-items: center; justify-content:center; gap: .55rem;
}
.btn-add::after{
  content:"";
  position:absolute; inset:0;
  background: linear-gradient(120deg, rgba(255,255,255,.18), transparent 35%, transparent 65%, rgba(255,255,255,.12));
  border-radius: inherit;
  opacity:.0; transition: opacity .25s ease;
}
.btn-add:hover{
  transform: translateY(-1px);
  box-shadow: 0 14px 26px rgba(106,13,173,.28);
  filter: brightness(1.02);
}
.btn-add:hover::after{ opacity:.18; }
.btn-add:active{
  transform: translateY(0);
  box-shadow: 0 8px 18px rgba(106,13,173,.22);
}
.btn-add i{ font-size: 1.05rem; }
/* =============== MOBILE POLISH PACK (≤ 991px) =============== */

/* 1) Acessibilidade e responsividade básica */
@media (pointer: coarse) {
  .custom-cursor { display:none !important; }
}
html { -webkit-text-size-adjust: 100%; }

/* 2) Tipografia “elástica” e respiros */
:root{
  --sp-1: .5rem;
  --sp-2: .75rem;
  --sp-3: 1rem;
  --sp-4: 1.25rem;
  --radius-lg: 18px;
  --shadow-soft: 0 8px 24px rgba(0,0,0,.08);
}
@media (max-width: 991px){
  body{ line-height: 1.7; letter-spacing:.01em; }
  .container, .container-fluid { padding-left: var(--sp-3); padding-right: var(--sp-3); }
  .row { row-gap: 28px; }
}

/* 3) Navbar — legibilidade e área de toque */
@media (max-width: 991px){
  .navbar{ padding: 14px 0; }
  .navbar .navbar-toggler{ padding: .65rem .8rem; border-width:1px; }
  .navbar .nav-link{ padding: .75rem 0 !important; font-size: .95rem; letter-spacing:1.2px; }
  /* menu aberto: fundo escuro translúcido p/ contraste com o vídeo */
  body[data-is-home="1"] .navbar .navbar-collapse{
    background: rgba(0,0,0,.85) !important;
    backdrop-filter: blur(6px);
    border: 1px solid rgba(255,255,255,.08);
    padding: .75rem 1rem;
    border-radius: 14px;
    margin-top: .5rem;
  }
  body[data-is-home="1"] .navbar .nav-link{ color:#fff !important; }
}

/* 4) Hero — títulos fluidos e mais contraste sobre o vídeo */
.hero{ min-height: 100svh; }
.hero .overlay{
  background: linear-gradient(to bottom, rgba(0,0,0,.45), rgba(0,0,0,.35) 40%, rgba(0,0,0,.55));
}
.hero h1{
  font-size: clamp(2rem, 7.5vw, 3rem);
  margin-bottom: .5rem;
}
.hero p{
  font-size: clamp(.95rem, 3.8vw, 1.05rem);
  max-width: 34ch;
}
.btn.btn-outline-light{ padding: .8rem 1.2rem; border-radius: 12px; }

/* 5) Coleções — cards mais “premium” e touch-friendly */
.collection-grid{ gap: 18px; }
@media (max-width: 991px){
  .collection-item{ aspect-ratio: 4/5; border-radius: var(--radius-lg); overflow: hidden; box-shadow: var(--shadow-soft); }
  .collection-overlay{ opacity: 1; background: linear-gradient(to top, rgba(0,0,0,.55), rgba(0,0,0,.15) 60%, transparent); padding: 18px; }
  .collection-title{ font-size: 1.25rem; margin: 0 0 6px; }
  .collection-link{ font-size: .8rem; opacity:.95; }
}

/* 6) Produtos em destaque — hierarquia e CTA destacado */
.product-card{
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-soft);
}
.product-img-container{ aspect-ratio: 4/5; }
@media (max-width: 991px){
  .product-content{ padding: 16px; text-align:left; }
  .product-title{ font-size: 1.05rem; margin-bottom: 2px; }
  .product-category{ font-size: .78rem; opacity:.8; margin-bottom: 4px; }
  .product-price{ font-size: 1.05rem; margin-top: 6px; }
  .btn-add{ width: 100%; margin-top: 10px; border-radius: 12px; padding: .85rem 1rem; }
}

/* 7) About — imagem com bordas arredondadas e sem overflow */
.about-image{ border-radius: var(--radius-lg); box-shadow: var(--shadow-soft); }
.about-image::after{ display:none; }
@media (max-width: 991px){
  .about-section{ padding: 72px 0; }
  .about-content p{ margin-bottom: 16px; }
}

/* 8) Depoimentos — cartões compactos */
@media (max-width: 991px){
  .testimonials{ padding: 72px 0; }
  .testimonial-item{
    border-radius: 16px; box-shadow: var(--shadow-soft);
    padding: 22px; margin: 10px 0;
  }
  .testimonial-text{ font-size: 1rem; }
}

/* 9) Seção Revendedor — legível em telas menores */
@media (max-width: 991px){
  .revendedor-section{ padding: 88px 0; }
  .revendedor-content{ padding: 28px; border-radius: 18px; }
  .revendedor-badge{ position: static; transform:none; margin-bottom: 14px; }
  .revendedor-title{ font-size: clamp(1.6rem, 6.5vw, 2rem); margin: 10px 0 16px; text-align:center; }
  .revendedor-description{ font-size: .98rem; }
  .revendedor-stats{ gap: 12px; }
  .revendedor-stat-item{ margin:0; padding: 18px 14px; border-radius: 14px; }
  .btn-revendedor{ padding: .9rem 1.2rem; border-radius: 999px; }
}

/* 10) Footer — colunas mais limpas */
@media (max-width: 991px){
  .footer{ padding: 56px 0 24px; }
  .footer-title{ margin-bottom: 12px; }
  .footer-links li{ margin-bottom: 10px; }
}

/* 11) Elementos decorativos — reduza ruído no mobile */
@media (max-width: 991px){
  .decorative-line, .decorative-circle, .floating-gems{ display:none !important; }
}

/* 12) Botão flutuante do carrinho (opcional, além do Quick Bar) */
@media (max-width: 767px){
  .fab-cart{
    position: fixed; right: 14px; bottom: 98px; z-index: 1040;
    width: 52px; height: 52px; border-radius: 50%;
    background: linear-gradient(135deg, var(--purple), var(--dark-purple));
    color:#fff; display:flex; align-items:center; justify-content:center;
    box-shadow: 0 14px 28px rgba(0,0,0,.2);
  }
}

/* 13) Quick Bar (fixo no rodapé no mobile) */
@media (max-width: 991px){
  .quick-bar{
    position: fixed; left: 0; right: 0; bottom: 0; z-index: 1030;
    background: rgba(17,17,17,.92); backdrop-filter: blur(8px);
    border-top: 1px solid rgba(255,255,255,.08);
    display: grid; grid-template-columns: 1fr 1fr; gap: 10px;
    padding: 10px env(safe-area-inset-right) calc(10px + env(safe-area-inset-bottom)) env(safe-area-inset-left);
  }
  .quick-bar .qbtn{
    display:flex; align-items:center; justify-content:center; gap:8px;
    padding: .85rem 1rem; border-radius: 12px; border: 0; font-weight: 600;
  }
  .qbtn-primary{ background: linear-gradient(135deg, var(--purple), var(--dark-purple)); color:#fff; }
  .qbtn-secondary{ background: #fff; color:#111; }
}

/* 14) Micro-polish: reduz “jump” do hover quando não há hover */
@media (hover: none){
  .product-card:hover, .collection-item:hover{ transform:none; }
  .product-card:hover .product-img, .collection-item:hover .collection-image{ transform:none; }
}
/* ====== MOBILE — Nossa História (≤ 991px) ====== */
@media (max-width: 991px){
  /* espaçamento geral da seção */
  .about-section{ padding: 78px 0; }

  /* imagem com cantos arredondados e sombra suave */
  .about-image{
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 10px 28px rgba(0,0,0,.12);
  }
  .about-image img{ display:block; width:100%; height:auto; }

  /* cartão do texto: translúcido e elegante (sem tema claro/escuro) */
  .about-content{
    background: rgba(0,0,0,.04);
    border: 1px solid rgba(0,0,0,.06);
    border-radius: 16px;
    padding: 18px 16px;
    margin-top: 18px;
  }

  /* título mais compacto e com sublinhado centralizado */
  .about-content .section-title{
    font-size: clamp(1.6rem, 5.8vw, 2rem);
    margin-bottom: 12px;
    text-align: center;
  }
  .about-content .section-title::after{
    left: 50%; transform: translateX(-50%);
    width: 64px; background: var(--purple);
  }

  /* tipografia do texto: líder + corpo */
  .about-content p{
    font-size: clamp(.97rem, 3.8vw, 1.06rem);
    line-height: 1.7;
    margin-bottom: 12px;
  }
  /* destaque do primeiro parágrafo (“lead”) */
  .about-content p:first-of-type{
    font-size: clamp(1rem, 4.1vw, 1.12rem);
    line-height: 1.75;
    letter-spacing: .01em;
  }

  /* colapso de textos longos no mobile: mostra só os 2 primeiros parágrafos */
  .about-content p:nth-of-type(n+3){ display:none; }
  .about-content.expanded p{ display:block; } /* mostra todos ao expandir */

  /* botão "Ler mais" */
  .about-toggle{
    display: inline-flex; align-items: center; justify-content: center;
    gap: 10px; margin-top: 6px;
    padding: .75rem 1rem; width: 100%;
    border: 0; border-radius: 12px; font-weight: 600;
    background: linear-gradient(135deg, var(--purple), var(--dark-purple));
    color: #fff;
    box-shadow: 0 10px 22px rgba(106,13,173,.18);
  }
  .about-toggle i{ font-size: 1rem; transition: transform .25s ease; }
  .about-content.expanded + .about-toggle i{ transform: rotate(180deg); }

  /* botão principal já existente: um pouco menor no mobile */
  .about-content .btn.btn-purple{
    display:block; width:100%;
    padding: .85rem 1.1rem; border-radius: 12px;
    margin-top: 12px;
  }
}
/* Esconde o indicador "Deslize" apenas no mobile */
@media (max-width: 991px), (pointer: coarse){
  .scroll-down{ 
    display: none !important;
    visibility: hidden; 
    opacity: 0; 
    pointer-events: none;
  }
}
/* ===== Botão "Adicionar" – visual premium ===== */
.card-prod .add-to-cart-btn{
  --grad-1: #6a0dad;            /* roxo principal */
  --grad-2: #4a0072;            /* roxo escuro */
  --glow: 0 10px 22px rgba(106,13,173,.22);

  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap:.55rem;

  border: 0;
  border-radius: 14px;
  padding: .9rem 1.1rem;

  font-weight: 700;
  line-height: 1;
  color: #fff;

  background: linear-gradient(135deg, var(--grad-1), var(--grad-2));
  box-shadow: var(--glow);
  transition: transform .12s ease, box-shadow .22s ease, filter .22s ease;
  overflow: hidden;
}

/* Brilho “glass” sutil que cruza o botão */
.card-prod .add-to-cart-btn::after{
  content:"";
  position:absolute; inset:0;
  background: linear-gradient(120deg, rgba(255,255,255,.22), rgba(255,255,255,.06) 35%, rgba(255,255,255,0) 60%);
  mix-blend-mode: soft-light;
  opacity:.0; 
  transition: opacity .25s ease;
  border-radius: inherit;
}
.card-prod .add-to-cart-btn:hover{
  transform: translateY(-1px);
  box-shadow: 0 14px 26px rgba(106,13,173,.28);
  filter: brightness(1.02);
}
.card-prod .add-to-cart-btn:hover::after{ opacity:.18; }

.card-prod .add-to-cart-btn i{ font-size:1.05rem; }

/* Versão “cheia” no mobile (opcional e bonito) */
@media (max-width: 991.98px){
  .card-prod .add-to-cart-btn{
    width: 100%;
    border-radius: 12px;
    padding: .95rem 1.1rem;
  }
}

/* Estados: carregando e adicionado */
.card-prod .add-to-cart-btn.loading{
  pointer-events: none;
  filter: brightness(.96);
}
.card-prod .add-to-cart-btn.loading::before{
  content:"";
  position:absolute; right:12px; width:18px; height:18px;
  border:2px solid rgba(255,255,255,.55);
  border-top-color: transparent;
  border-radius:50%;
  animation: addspin .8s linear infinite;
}
@keyframes addspin{ to{ transform: rotate(360deg); } }

.card-prod .add-to-cart-btn.added{
  background: linear-gradient(135deg, #d4af37, #f5d982); /* dourado */
  box-shadow: 0 12px 28px rgba(212,175,55,.32);
  color:#111;
}

/* Se o botão estiver dentro da .body, dar respiro em cima */
.card-prod .body .add-to-cart-btn{ margin-top: 10px; }


    </style>
</head>

<body data-scroll-container>
    <!-- Custom Cursor -->
    <div class="custom-cursor"></div>



    <!-- Hero Section -->

    <section class="hero" id="home" data-scroll-section>
        <!-- Vídeo de fundo -->
        <video
            id="videoBanner"
            class="bg-video"
            src="uploads/site/videoBanner.mp4"
            autoplay
            muted
            loop
            playsinline></video>
        <div class="overlay"></div>
        

        <!-- Seu conteúdo existente -->
        <div class="container hero-content">
            <div class="row">
                <div class="col-lg-8">
                    <h1>Elegância <span class="text-purple">Atemporal</span></h1>
                    <p>Luxo em forma de joia. Descubra peças que celebram a elegância.</p>

                    <a href="catalogo.php" class="btn btn-outline-light">Explorar Coleções</a>
                </div>
            </div>
        </div>

        <div class="scroll-down">
            <span>Deslize</span>
            <div class="mouse"></div>
        </div>
    </section>


    <!-- Collection Preview -->
    <section class="collection-preview" data-scroll-section>
        <div class="container">
            <div class="row text-center mb-5">
                <div class="col-lg-8 mx-auto fade-up">
                    <h2 class="section-title text-center">Nossas <span class="text-purple">Coleções</span></h2>
                    <p>Explore nossas linhas exclusivas, cada uma com sua própria história e inspiração.</p>
                </div>
            </div>
           <div class="collection-grid">
  <!-- Coluna ESQUERDA: Anéis e Colares (horizontais, empilhados) -->
  <div>
  <div class="collection-item horizontal fit-cover">
  <video src="uploads/site/anel.mp4"
         class="collection-image" autoplay muted loop playsinline preload="metadata"></video>
      <div class="collection-overlay">
        <div class="collection-content">
          <h3 class="collection-title">Anéis</h3>
          <a href="catalogo.php?tipo=Anel" class="collection-link">Explorar Coleção</a>
        </div>
      </div>
    </div>

  <div class="collection-item horizontal fit-cover" style="margin-top:30px">
  <video src="uploads/site/colar.mp4"
         class="collection-image" autoplay muted loop playsinline preload="metadata"></video>
      <div class="collection-overlay">
        <div class="collection-content">
          <h3 class="collection-title">Colares</h3>
          <a href="catalogo.php?tipo=Colar" class="collection-link">Explorar Coleção</a>
        </div>
      </div>
    </div>
  </div>

  <!-- Coluna DIREITA: Brincos (alto) -->
  <div>
    <div class="collection-item tall">
      <video src="uploads/site/encanto.mp4"
             class="collection-image" autoplay muted loop playsinline preload="metadata"></video>
      <div class="collection-overlay">
        <div class="collection-content">
          <h3 class="collection-title">Brincos</h3>
          <a href="catalogo.php?tipo=Brinco" class="collection-link">Explorar Coleção</a>
        </div>
      </div>
    </div>
  </div>
</div>

        </div>
    </section>

    <!-- About Section -->
   <section class="about-section" id="about" data-scroll-section>
    <div class="container">
        <div class="row align-items-center">
            <!-- Coluna da Imagem -->
            <div class="col-lg-6 fade-up">
                <div class="about-image reveal-image">
                  <img src="uploads/img/pessoaAnel.jpg" class="collection-image" alt="Nossa História">


                </div>
            </div>

            <!-- Coluna do Texto -->
            <div class="col-lg-6 fade-up" data-delay="0.3s">
                <div class="about-content">
                    <h2 class="section-title">Nossa <span class="text-purple">História</span></h2>
                    <p>A amorAmora nasceu com o intuito de compartilhar beleza, estilo e sofisticação por meio de joias que representam você.</p>
                    <p>Mais do que um site de joias, somos uma proposta de transformar o tradicional em algo pessoal, acessível e cheio de significado.</p>
                    <p>Selecionamos com cuidado peças que traduzem elegância atemporal e refletem um luxo que se conecta à sua identidade.</p>
                    <p>Transformamos o clássico em desejo possível. Momentos em memórias.</p>
                    <p>Para nós, cada detalhe importa. Cada peça carrega uma intenção — porque joias são mais que apenas objetos; são momentos significativos.</p>
                    <p>Você não usa amorAmora. Você vive.</p>

                    <a href="catalogo.php" class="btn btn-purple mt-4">Explorar Catálogo</a>
                </div>
            </div>
        </div>
    </div>
</section>


    <!-- Featured Products Section -->
    <section class="featured-products" id="featured" data-scroll-section>
        <div class="container">
            <div class="row text-center mb-5">
                <div class="col-lg-8 mx-auto fade-up">
                    <h2 class="section-title text-center">Peças em <span class="text-purple">Destaque</span></h2>
                    <p>Selecionamos peças que refletem nosso olhar refinado para o design, a sofisticação e o cuidado em cada criação.</p>

                </div>
            </div>
            <div class="row">
                <?php if (!empty($produtos_destaque)): ?>
                    <?php foreach ($produtos_destaque as $index => $produto): ?>
  <?php
  // capa (pode ser imagem ou vídeo)
  $capa = $produto['imagem_principal'] ?: '/placeholder.svg?height=400&width=600';
  $isVideoCapa = preg_match('~\.(mp4|webm|ogg|mov|m4v)$~i', (string)$capa);

  // carregar mídias (imagens + vídeos) para o modal
  $medias = [];
  try {
    $stM = $pdo->prepare("
      SELECT imagem_url 
        FROM produto_imagens 
       WHERE produto_id = :pid
       ORDER BY ordem ASC
    ");
    $stM->execute([':pid' => (int)$produto['id']]);
    $rows = $stM->fetchAll(PDO::FETCH_COLUMN);
    foreach ($rows as $u) {
      $isVid = preg_match('~\.(mp4|webm|ogg|mov|m4v)$~i', (string)$u);
      $medias[] = ['url' => (string)$u, 'tipo' => $isVid ? 'video' : 'imagem'];
    }
  } catch (Throwable $e) {}

  if (!$medias) {
    $medias[] = ['url' => (string)$capa, 'tipo' => ($isVideoCapa ? 'video' : 'imagem')];
  }

  // há vídeo?
  $hasVideo = $isVideoCapa || array_reduce($medias, fn($acc,$m)=>$acc || $m['tipo']==='video', false);

  // campos para data-attributes
  $mediaJson = htmlspecialchars(json_encode($medias, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE), ENT_QUOTES);
  $nomeEsc   = htmlspecialchars($produto['nome'], ENT_QUOTES);
  $tipoEsc   = htmlspecialchars($produto['tipo'], ENT_QUOTES);
  $imgEsc    = htmlspecialchars($capa, ENT_QUOTES);
  $precoFmt  = htmlspecialchars(formatarPreco($produto['preco']), ENT_QUOTES);
?>

<div class="col-lg-4 col-md-6 fade-up" data-delay="<?php echo 0.1 * $index; ?>s">
  <a class="card-prod" href="produto.php?id=<?php echo (int)$produto['id']; ?>" 
     title="Ver detalhes de <?php echo $nomeEsc; ?>">

    <div class="thumb">
      <?php if ($isVideoCapa): ?>
        <video src="<?php echo htmlspecialchars($capa); ?>" muted playsinline preload="metadata" loop></video>
      <?php else: ?>
        <img src="<?php echo htmlspecialchars($capa); ?>" alt="<?php echo $nomeEsc; ?>">
      <?php endif; ?>

      <div class="overlay"></div>
      

      <!-- Ações (olho abre galeria; play abre já no vídeo) -->
      <div class="actions"
           data-pid="<?= (int)$produto['id'] ?>"
           data-pnome="<?= $nomeEsc ?>"
           data-ptipo="<?= $tipoEsc ?>"
           data-pimg="<?= $imgEsc ?>"
           data-ppreco-fmt="<?= $precoFmt ?>"
           data-media='<?= $mediaJson ?>'>

        <button type="button" class="act-btn" title="Ver galeria"
                onclick="event.preventDefault(); event.stopPropagation(); openCardMedia(this, {select:'auto'});">
          <i class="fa-solid fa-eye"></i>
        </button>

        <?php if ($hasVideo): ?>
  <button type="button" class="act-btn" title="Ver vídeo"
          onclick="event.preventDefault(); event.stopPropagation(); playInlineVideo(this);">
    <i class="fa-solid fa-play"></i>
  </button>
<?php endif; ?>

      </div>

      <?php if ($hasVideo && !$isVideoCapa): ?>
        <div class="badge-video">
          <i class="fa-solid fa-play me-1"></i> Vídeo
        </div>
      <?php endif; ?>
    </div>

    <div class="body">
      <h6 class="title"><?php echo $nomeEsc; ?></h6>
      <div class="type"><?php echo $tipoEsc; ?></div>
      <div class="price"><?php echo formatarPreco($produto['preco']); ?></div>
      <!-- Botão Adicionar ao Carrinho (desktop e mobile) -->
<button type="button"
        class="add-to-cart-btn"
        title="Adicionar ao carrinho"
        onclick="addFromHome(this,event)"
        data-pid="<?= (int)$produto['id'] ?>"
        data-pnome="<?= $nomeEsc ?>"
        data-ppreco-fmt="<?= $precoFmt ?>"
        data-ptipo="<?= $tipoEsc ?>"
        data-pimg="<?= $imgEsc ?>"
        data-combos=''>
  <i class="fa-solid fa-cart-plus"></i>
  <span>Adicionar</span>
</button>

    </div>
  </a>
  
</div>

<?php endforeach; ?>

                <?php else: ?>
                    <div class="col-12 text-center">
                        <p>Nenhum produto em destaque no momento.</p>
                    </div>
                <?php endif; ?>
            </div>
            <div class="text-center mt-5 fade-up" data-delay="0.5s">
                <a href="catalogo.php" class="btn btn-purple">Ver Catálogo Completo</a>
            </div>
        </div>
    </section>

    <!-- Testimonials Section -->
    <section class="testimonials" id="testimonials" data-scroll-section>
        <div class="container">
            <div class="row text-center mb-5">
                <div class="col-lg-8 mx-auto fade-up">
                    <h2 class="section-title text-center">Depoimentos de <span class="text-purple">Clientes</span></h2>
                    <p>Descubra o que nossos clientes têm a dizer sobre sua experiência com a amorAmora.</p>
                </div>
            </div>
            <div class="row">
                <div class="col-lg-4 fade-up" data-delay="0.1s">
                    <div class="testimonial-item">
                        <div class="testimonial-image">
                            <img src="uploads/site/pessoa2.jpg" alt="Cliente 1" class="img-fluid">
                        </div>
                        <div class="testimonial-text">
                            <p>O acabamento do meu anel amorAmora é simplesmente extraordinário. Tornou-se minha peça assinatura para ocasiões especiais.</p>
                        </div>
                        <h5 class="testimonial-name">Sofia Andrade</h5>
                        <p class="testimonial-position">São Paulo</p>
                    </div>
                </div>
                <div class="col-lg-4 fade-up" data-delay="0.3s">
                    <div class="testimonial-item">
                        <div class="testimonial-image">
                            <img src="uploads/site/pessoa4.jpg" alt="Cliente 2" class="img-fluid">
                        </div>
                        <div class="testimonial-text">
                            <p>O anel que comprei para minha esposa da amorAmora superou todas as expectativas. A atenção aos detalhes é notável.</p>
                        </div>
                        <h5 class="testimonial-name">João Ferreira</h5>
                        <p class="testimonial-position">Belo Horizonte</p>
                    </div>
                </div>
                <div class="col-lg-4 fade-up" data-delay="0.5s">
                    <div class="testimonial-item">
                        <div class="testimonial-image">
                            <img src="uploads/site/pessoa5.jpg" alt="Cliente 3" class="img-fluid">
                        </div>
                        <div class="testimonial-text">
                            <p>As peças da amorAmora não são apenas joias, são arte vestível. Recebo elogios toda vez que uso meu anel.</p>
                        </div>
                        <h5 class="testimonial-name">Fernando Abral</h5>
                        <p class="testimonial-position">Sabará</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Newsletter/Revendedor Section -->
    <section class="revendedor-section" data-scroll-section>
        <div class="revendedor-bg-wrapper">
            <div class="revendedor-particles"></div>
            <div class="revendedor-overlay"></div>
        </div>

        <div class="container position-relative">
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="revendedor-content fade-up">
                        <div class="revendedor-badge">
                            <span>Oportunidade Exclusiva</span>
                        </div>
                        <div class="rtF">
                          <h2 class="revendedor-title">
                          <span class="txt-white">Transforme</span> <span class="text-gold">Joias</span> <span class="txt-white">em</span> <span class="text-gold">Lucro</span>
                        </h2>
                        </div>

                        <div class="revendedor-divider">
                            <span class="divider-icon"><i class="fas fa-gem"></i></span>
                        </div>

                    <p class="revendedor-description">
    Venha participar de nossa rede exclusiva de 
    <a href="https://amoramora.com.br/seja-revendedor.php" class="btn-parceiro-revendedor">Parceiros Revendedores</a> e descubra como transformar peças de luxo em uma fonte de renda lucrativa, sem nenhum investimento. Você vai gostar!
</p>


                        <div class="revendedor-stats">
                            <div class="revendedor-stat-item">
                                <div class="stat-icon">
                                    <i class="fas fa-percentage"></i>
                                </div>
                                <div class="stat-content">
                                    <h4>20%</h4>
                                    <p>Comissão por venda</p>
                                </div>
                            </div>

                            <div class="revendedor-stat-item">
                                <div class="stat-icon">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <div class="stat-content">
                                    <h4>R$ 2.500</h4>
                                    <p>Ganhos médios mensais</p>
                                </div>
                            </div>

                            <div class="revendedor-stat-item">
                                <div class="stat-icon">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="stat-content">
                                    <h4>+500</h4>
                                    <p>Revendedores ativos</p>
                                </div>
                            </div>
                        </div>

                        <div class="revendedor-testimonial">
                            <div class="testimonial-quote">
                                <i class="fas fa-quote-left"></i>
                            </div>
                            <p>"Revender joias amorAmora transformou minha vida financeira. Trabalho no meu próprio tempo e com produtos que realmente encantam meus clientes."</p>
                            <div class="testimonial-author">
                                <div class="author-image">
                                    <img src="uploads/site/Pessoa1.jpg" alt="Revendedora">
                                </div>
                                <div class="author-info">
                                   <h5 class="text-gold">Mariana Costa</h5>
                                    <span>Revendedora há 2 anos</span>
                                </div>
                            </div>
                        </div>

                        <div class="revendedor-cta">
                            <a href="seja-revendedor.php" class="btn-revendedor">
                                <span>Começar Agora</span>
                                <i class="fas fa-arrow-right"></i>
                            </a>
                            <div class="cta-info">
                                <i class="fas fa-info-circle"></i>
                                <span>Sem taxas de adesão ou mensalidades</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="floating-gems">
            <div class="floating-gem gem-1">
                <i class="fas fa-gem"></i>
            </div>
            <div class="floating-gem gem-2">
                <i class="fas fa-gem"></i>
            </div>
            <div class="floating-gem gem-3">
                <i class="fas fa-gem"></i>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer" data-scroll-section>
        <div class="container">
            <div class="row">
                <div class="col-lg-4 mb-5 mb-lg-0">
                   <a href="#" class="footer-logo">amor<span class="text-purple">A</span>mora</a>

                    <p class="footer-text">Criando elegância atemporal através de joias requintadas que celebram os momentos preciosos da vida.</p>
                    <div class="social-links">
  <!-- se quiser recolocar outras redes, basta manter só o ícone (elas continuarão como “bolinha”) -->
  <a href="https://instagram.com/amoramora" class="ig-btn" aria-label="Instagram">
    <i class="fab fa-instagram"></i><span>Instagram</span>
  </a>
</div>

                </div>
                <div class="col-lg-2 col-md-6 mb-5 mb-md-0">
                    <h4 class="footer-title">Links Rápidos</h4>
                    <ul class="footer-links">
                        <li><a href="#home">Início</a></li>
                        <li><a href="#about">Sobre Nós</a></li>
                        <li><a href="catalogo.php">Catálogo</a></li>
                        <li><a href="carrinho.php">Carrinho</a></li>
                    </ul>
                </div>
                <div class="col-lg-2 col-md-6 mb-5 mb-md-0">
                    <h4 class="footer-title">Coleções</h4>
                    <ul class="footer-links">
                        <li><a href="catalogo.php?tipo=Anel">Anéis</a></li>
                        <li><a href="catalogo.php?tipo=Brinco">Brincos</a></li>
                        <li><a href="catalogo.php">Ver Todas</a></li>
                    </ul>
                </div>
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
                <p>&copy; 2025 amorAmora. Todos os Direitos Reservados.</p>
            </div>
        </div>
    </footer>
 <!-- Modal de Mídia (imagens + vídeos) -->
<div class="modal fade" id="quickGalleryModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content" style="border:0; border-radius:16px; overflow:hidden;">
      <div class="modal-header">
        <div class="d-flex flex-column">
          <strong id="qgmTitle" class="h5 mb-0"></strong>
          <small id="qgmType" class="text-muted"></small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body p-0">
        <div class="row g-0">
          <div class="col-lg-8 p-3">
            <div class="ratio ratio-1x1 bg-light d-flex align-items-center justify-content-center" id="qgmViewer">
              <!-- conteúdo renderizado via JS (img ou video) -->
            </div>
          </div>
          <div class="col-lg-4 p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
              <span class="fw-semibold">Mídias</span>
              <span id="qgmPrice" class="text-purple fw-bold"></span>
            </div>
            <div id="qgmThumbs" class="d-flex flex-wrap gap-2" style="max-height:60vh; overflow:auto;"></div>
            <div class="mt-3 d-grid gap-2">
              <a id="qgmVerProduto" href="#" class="btn btn-outline-purple">
                <i class="fa-solid fa-eye me-1"></i> Ver página do produto
              </a>
              
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
#qgmThumbs .thumb {
  width: 80px; height: 80px; border-radius:10px; overflow:hidden;
  border:2px solid transparent; background:#f8f9fa; cursor:pointer;
  display:flex; align-items:center; justify-content:center;
}
#qgmThumbs .thumb.active { border-color:#6a0dad; }
#qgmThumbs img, #qgmThumbs video { width:100%; height:100%; object-fit:cover; }


</style>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <?php require_once 'includes/product-modal.php'; ?>

    <!-- Bootstrap JS -->

    <!-- Locomotive Scroll -->
    <script src="https://cdn.jsdelivr.net/npm/locomotive-scroll@4.1.4/dist/locomotive-scroll.min.js"></script>

    <!-- Custom JS -->
    <script>
        // Initialize Locomotive Scroll
       // Initialize Locomotive Scroll apenas em desktop
let scroll;

function initLocomotiveScroll() {
  if (window.innerWidth > 991) {
    // Desktop → usa locomotive
    scroll = new LocomotiveScroll({
      el: document.querySelector('[data-scroll-container]'),
      smooth: true,
      multiplier: 1,
      lerp: 0.05
    });

    scroll.on('scroll', ({ scroll: { y } }) => {
      const navbar = document.querySelector('.navbar');
      if (y > 50) navbar.classList.add('scrolled');
      else navbar.classList.remove('scrolled');
    });

  } else {
    // Mobile → remove atributos pra liberar conteúdo
    document.querySelectorAll('[data-scroll-section]').forEach(el => {
      el.removeAttribute('data-scroll-section');
    });
    document.querySelector('[data-scroll-container]')?.removeAttribute('data-scroll-container');

    // Força mostrar as seções com fade-up
    document.querySelectorAll('.fade-up').forEach(el => {
      el.classList.add('active');
    });

    // Navbar scroll no mobile normal
    window.addEventListener('scroll', () => {
      const navbar = document.querySelector('.navbar');
      if (window.scrollY > 50) navbar.classList.add('scrolled');
      else navbar.classList.remove('scrolled');
    });
  }
}


// Inicializa quando a página carrega
initLocomotiveScroll();

// Re-inicializa quando a janela é redimensionada
window.addEventListener('resize', () => {
    // Destrói a instância existente se houver
    if (scroll) {
        scroll.destroy();
        scroll = null;
    }
    
    // Re-inicializa com as novas dimensões
    initLocomotiveScroll();
});

        // Navbar scroll effect usando o evento do Locomotive
        scroll.on('scroll', ({
            scroll: {
                y
            }
        }) => {
            const navbar = document.querySelector('.navbar');
            if (y > 50) {
                navbar.classList.add('scrolled');
            } else {
                navbar.classList.remove('scrolled');
            }
        });

        // Custom cursor
        const cursor = document.querySelector('.custom-cursor');

        document.addEventListener('mousemove', (e) => {
            cursor.style.left = e.clientX + 'px';
            cursor.style.top = e.clientY + 'px';
        });

        document.addEventListener('mousedown', () => {
            cursor.classList.add('expand');
        });

        document.addEventListener('mouseup', () => {
            cursor.classList.remove('expand');
        });

        // Add hover effect to links and buttons
        const links = document.querySelectorAll('a, button');
        links.forEach(link => {
            link.addEventListener('mouseenter', () => {
                cursor.classList.add('expand');
            });
            link.addEventListener('mouseleave', () => {
                cursor.classList.remove('expand');
            });
        });

        // Fade up animation on scroll
        const fadeElements = document.querySelectorAll('.fade-up');

        const observerOptions = {
            root: null,
            rootMargin: '0px',
            threshold: 0.1
        };

        const observer = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const el = entry.target;
                    const delay = el.getAttribute('data-delay') || 0;

                    setTimeout(() => {
                        el.classList.add('active');
                    }, delay * 1000);

                    observer.unobserve(el);
                }
            });
        }, observerOptions);

        fadeElements.forEach(el => {
            observer.observe(el);
        });

        // Parallax effect for hero section
       // Parallax effect for hero section (apenas desktop)
if (window.innerWidth > 991) {
    window.addEventListener('scroll', function() {
        const hero = document.querySelector('.hero');
        const scrollPosition = window.scrollY;

        if (scrollPosition < window.innerHeight) {
            hero.style.backgroundPosition = `center ${scrollPosition * 0.4}px`;
        }
    });
}

        // Floating elements animation
        const floatElements = document.querySelectorAll('.float-element');
        floatElements.forEach((el, index) => {
            el.style.animationDelay = `${index * 0.5}s`;
        });

        document.addEventListener('DOMContentLoaded', function() {
            // Adicionar efeito de partículas na seção de revendedor
            const revendedorSection = document.querySelector('.revendedor-section');

            if (revendedorSection) {
                // Criar partículas adicionais
                const particlesContainer = document.querySelector('.revendedor-particles');

                for (let i = 0; i < 50; i++) {
                    const particle = document.createElement('div');
                    particle.classList.add('particle');

                    // Posição aleatória
                    const posX = Math.random() * 100;
                    const posY = Math.random() * 100;

                    // Tamanho aleatório
                    const size = Math.random() * 3 + 1;

                    // Opacidade aleatória
                    const opacity = Math.random() * 0.5 + 0.1;

                    // Velocidade aleatória
                    const duration = Math.random() * 20 + 10;

                    particle.style.cssText = `
                position: absolute;
                top: ${posY}%;
                left: ${posX}%;
                width: ${size}px;
                height: ${size}px;
                background-color: rgba(212, 175, 55, ${opacity});
                border-radius: 50%;
                animation: particleFloat ${duration}s infinite ease-in-out;
                animation-delay: ${Math.random() * 5}s;
            `;

                    particlesContainer.appendChild(particle);
                }
            }

            // Adicionar contador animado para os números estatísticos
            const statValues = document.querySelectorAll('.stat-content h4');

            function animateValue(element, start, end, duration) {
                let startTimestamp = null;
                const step = (timestamp) => {
                    if (!startTimestamp) startTimestamp = timestamp;
                    const progress = Math.min((timestamp - startTimestamp) / duration, 1);
                    let value = Math.floor(progress * (end - start) + start);

                    // Formatar o valor se for monetário
                    if (element.textContent.includes('R$')) {
                        element.textContent = `R$ ${value.toLocaleString('pt-BR')}`;
                    } else if (element.textContent.includes('%')) {
                        element.textContent = `${value}%`;
                    } else {
                        element.textContent = `+${value}`;
                    }

                    if (progress < 1) {
                        window.requestAnimationFrame(step);
                    }
                };
                window.requestAnimationFrame(step);
            }

            // Observer para iniciar a animação quando a seção estiver visível
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        // Animar os valores estatísticos
                        statValues.forEach(stat => {
                            let finalValue;
                            if (stat.textContent.includes('R$')) {
                                finalValue = 2500;
                            } else if (stat.textContent.includes('%')) {
                                finalValue = 20;
                            } else {
                                finalValue = 500;
                            }
                            animateValue(stat, 0, finalValue, 2000);
                        });

                        observer.unobserve(entry.target);
                    }
                });
            }, {
                threshold: 0.2
            });

            if (revendedorSection) {
                observer.observe(revendedorSection);
            }
        });
    </script>





</body>

</html>
<script>
// Handler genérico para âncoras internas (#algo)
function bindSmoothAnchor(selectorList) {
  const anchors = document.querySelectorAll(selectorList);
  anchors.forEach(a => {
    a.addEventListener('click', (e) => {
      const href = a.getAttribute('href') || '';
      if (!href.startsWith('#')) return; // links externos, deixa passar

      e.preventDefault();
      const targetSel = href; // ex.: "#home" ou "#about"
      const targetEl  = document.querySelector(targetSel);
      if (!targetEl) return;

      // Se Locomotive estiver ativo (desktop)
      if (window.scroll && typeof scroll.scrollTo === 'function') {
        scroll.scrollTo(targetEl, {
          offset: 0,
          duration: 800,
          easing: [0.25, 0.00, 0.35, 1.00],
        });
      } else {
        // Fallback (mobile / sem locomotive)
        targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });
  });
}

// chame para os links do footer (e qualquer outro menu âncora)
bindSmoothAnchor('a[href="#home"], a[href="#about"]');

// garante init do modal uma vez
document.addEventListener('DOMContentLoaded', function () {
  const el = document.getElementById('productModal');
  if (!el || !window.bootstrap) return;
  // se já existe, reutiliza; senão, cria
  window.productModal = window.productModal || new bootstrap.Modal(el, { backdrop: true });

  // Quando ABRIR o modal: pare o Locomotive (evita conflitos visuais)
  el.addEventListener('show.bs.modal', function () {
    if (window.scroll && typeof scroll.stop === 'function') { scroll.stop(); }
    // evita ajuste de padding do Bootstrap (não precisamos, não há scrollbar)
    document.body.style.paddingRight = '0px';
  });

  // Quando FECHAR o modal: LIMPE TUDO
  el.addEventListener('hidden.bs.modal', function () {
    // remove qualquer backdrop que tenha sobrado
    document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
    // remove a classe e qualquer padding que sobrou
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('padding-right');

    // reativa o Locomotive
    if (window.scroll && typeof scroll.start === 'function') { scroll.start(); }
  });
});
</script>

<script>
function addFromHome(btn, e) {
  e.preventDefault(); 
  e.stopPropagation();

  // pega o combos do data-attribute
  let combos = (btn.dataset.combos || '').trim();

  // desescapa entidades HTML comuns (se ENT_QUOTES foi usado no PHP)
  if (combos) {
    combos = combos
      .replaceAll('&quot;', '"')
      .replaceAll('&#039;', "'")
      .replaceAll('&amp;', '&');
  }

  // fallback: se não veio JSON válido, monta o "Padrão"
  if (!combos || combos === '[]' || combos === '[ ]') {
    const def = {
      modificacao_id: null,
      tamanho: btn.dataset.defSize || null,
      cor: btn.dataset.defColor || null,
      material: btn.dataset.defMaterial || null,
      estoque: parseInt(btn.dataset.defEstoque || '0', 10),
      preco: parseFloat(btn.dataset.defPreco || '0'),
      label: 'Padrão'
    };
    combos = JSON.stringify([def]);
  }

  // chama o mesmo openProductModal que você já usa
  openProductModal(
    e,
    parseInt(btn.dataset.pid, 10),      // id
    btn.dataset.pnome,                  // nome formatado
    btn.dataset.pprecoFmt,              // preço formatado
    btn.dataset.ptipo,                  // tipo
    btn.dataset.pimg,                   // imagem
    combos
  );

  if (window.productModal) window.productModal.show();
  return false;
}


</script>
<script>
/* A) Evita erros quando Locomotive não está ativa no mobile */
(function(){
  // onde você usa 'scroll.on(...)' fora da função, proteja:
  if (window.scroll && typeof scroll.on === 'function') {
    scroll.on('scroll', ({ scroll: { y } }) => {
      const navbar = document.querySelector('.navbar');
      if (!navbar) return;
      if (y > 50) navbar.classList.add('scrolled');
      else navbar.classList.remove('scrolled');
    });
  }
})();

/* B) Cursor custom — desativa totalmente em telas touch */
(function(){
  const isTouch = matchMedia('(pointer: coarse)').matches;
  if (isTouch) {
    const cursor = document.querySelector('.custom-cursor');
    if (cursor) cursor.remove();
    // remove listeners de hover para poupar CPU
    document.querySelectorAll('a,button').forEach(el=>{
      el.onmouseenter = el.onmouseleave = null;
    });
  }
})();

/* C) Hero: garante vídeo com poster e play inline no iOS */
(function(){
  const v = document.getElementById('videoBanner');
  if (!v) return;
  v.setAttribute('playsinline','');
  v.setAttribute('muted','');
  // define um poster se existir thumb
  if (!v.getAttribute('poster')) {
    v.setAttribute('poster','/placeholder.svg?height=800&width=1920');
  }
})();

/* D) Quick Bar: esconde quando abre modal de produto (opcional) */
document.addEventListener('DOMContentLoaded', function(){
  const qb = document.querySelector('.quick-bar');
  const modalEl = document.getElementById('productModal');
  if (qb && modalEl) {
    modalEl.addEventListener('show.bs.modal', ()=> qb.style.transform = 'translateY(110%)');
    modalEl.addEventListener('hidden.bs.modal', ()=> qb.style.transform = 'translateY(0)');
  }
});
</script>
<script>
document.addEventListener('DOMContentLoaded', function(){
  // Só em mobile
  if (window.matchMedia('(max-width: 991px)').matches){
    const about = document.querySelector('#about .about-content');
    if (!about) return;

    // Se existem 3+ parágrafos, cria o botão de toggle
    const ps = about.querySelectorAll('p');
    if (ps.length >= 3){
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'about-toggle';
      btn.innerHTML = '<span>Ler mais</span> <i class="fa-solid fa-chevron-down"></i>';

      // Insere após o bloco .about-content
      about.insertAdjacentElement('afterend', btn);

      btn.addEventListener('click', () => {
        const expanded = about.classList.toggle('expanded');
        btn.innerHTML = expanded
          ? '<span>Ler menos</span> <i class="fa-solid fa-chevron-down"></i>'
          : '<span>Ler mais</span> <i class="fa-solid fa-chevron-down"></i>';
      });
    }
  }
});
</script>
<script>
(function(){
  let galleryModal, currentMedias = [], currentIndex = 0, currentPid = null;

  function ensureModal(){
    if (!galleryModal){
      const el = document.getElementById('quickGalleryModal');
      galleryModal = new bootstrap.Modal(el, {backdrop:true});
      el.addEventListener('hidden.bs.modal', () => {
        const v = document.querySelector('#qgmViewer video');
        if (v){ v.pause(); v.removeAttribute('src'); v.load(); }
        document.getElementById('qgmViewer').innerHTML = '';
        document.getElementById('qgmThumbs').innerHTML = '';
        currentMedias = []; currentIndex = 0; currentPid = null;
      });
    }
  }

  function renderViewer(idx){
    currentIndex = idx;
    const wrap = document.getElementById('qgmViewer');
    const m = currentMedias[idx];
    wrap.innerHTML = '';
    if (!m) return;

    // pintar thumbs
    document.querySelectorAll('#qgmThumbs .thumb').forEach((t,i)=>t.classList.toggle('active', i===idx));

    if (m.tipo === 'video'){
      const v = document.createElement('video');
      v.src = m.url; v.controls = true; v.playsInline = true; v.preload = 'metadata';
      wrap.appendChild(v);
      // autoplay leve
      setTimeout(()=>{ try { v.play().catch(()=>{});} catch(e){} }, 60);
    } else {
      const img = document.createElement('img');
      img.src = m.url; img.alt = 'Imagem do produto';
      img.style.width = '100%'; img.style.height = '100%'; img.style.objectFit = 'contain';
      wrap.appendChild(img);
    }
  }

  function renderThumbs(){
    const th = document.getElementById('qgmThumbs');
    th.innerHTML = '';
    currentMedias.forEach((m, idx) => {
      const box = document.createElement('button');
      box.type = 'button';
      box.className = 'thumb' + (idx===currentIndex ? ' active' : '');
      box.title = m.tipo === 'video' ? 'Vídeo' : 'Imagem';
      if (m.tipo === 'video'){
        const v = document.createElement('video'); v.src = m.url; v.muted = true; v.playsInline = true; v.preload='metadata';
        box.appendChild(v);
      } else {
        const img = document.createElement('img'); img.src = m.url; box.appendChild(img);
      }
      box.addEventListener('click', ()=> renderViewer(idx));
      th.appendChild(box);
    });
  }

  // API global para os botões do card
  window.openCardMedia = function(btn, opts){
    ensureModal();
    const parent = btn.closest('.actions');
    if (!parent) return;

    // dados
    const pid   = parseInt(parent.dataset.pid || '0', 10);
    const nome  = parent.dataset.pnome || '';
    const tipo  = parent.dataset.ptipo || '';
    const img   = parent.dataset.pimg || '';
    const preco = parent.dataset.pprecoFmt || '';
    let medias  = [];

    try { medias = JSON.parse(parent.dataset.media || '[]'); } catch(e){ medias = []; }
    if (!Array.isArray(medias) || medias.length === 0){
      medias = [{ url: img, tipo: (/\.(mp4|webm|ogg|mov|m4v)$/i.test(img) ? 'video' : 'imagem') }];
    }

    // seleção inicial
    let startIdx = 0;
    if (opts && opts.select === 'video'){
      const idxVid = medias.findIndex(m => m.tipo === 'video');
      if (idxVid >= 0) startIdx = idxVid;
    } else if (opts && opts.select === 'auto'){
      // se a capa do card é vídeo, começa no vídeo; senão fica na primeira imagem
      const isVid0 = medias[0] && medias[0].tipo === 'video';
      startIdx = isVid0 ? 0 : 0;
    }

    currentMedias = medias;
    currentPid = pid;

    // header e CTA
    document.getElementById('qgmTitle').textContent = nome || 'Produto';
    document.getElementById('qgmType').textContent  = tipo || '';
    document.getElementById('qgmPrice').textContent = preco || '';
    const ver = document.getElementById('qgmVerProduto');
    ver.href  = 'produto.php?id=' + (pid || '');

    // render
    renderThumbs();
    renderViewer(startIdx);

    // abre
    galleryModal.show();
  };

})();
</script>
<script>
// helper pra detectar vídeo
function isVideoUrl(u){ return /\.(mp4|webm|ogg|mov|m4v)$/i.test(String(u||'')); }

// pega o primeiro vídeo da lista data-media (ou null)
function findFirstVideoFromActions(actionsEl){
  try{
    const arr = JSON.parse(actionsEl.dataset.media || '[]');
    const byFlag = arr.find(m => (m && m.tipo === 'video' && isVideoUrl(m.url)));
    if (byFlag) return byFlag.url;
    const byRegex = arr.find(m => (m && isVideoUrl(m.url)));
    if (byRegex) return byRegex.url;
  }catch(e){}
  // fallback: se a imagem do card já é vídeo
  const img = actionsEl.dataset.pimg || '';
  return isVideoUrl(img) ? img : null;
}

// troca a imagem da thumb por um <video> inline
function playInlineVideo(btn){
  const actions = btn.closest('.actions');
  const thumb   = btn.closest('.thumb');
  if (!actions || !thumb) return;

  const vurl = findFirstVideoFromActions(actions);
  if (!vurl) return; // sem vídeo, não faz nada

  // elemento "mídia" atual (primeiro IMG/VIDEO dentro da thumb)
  let mediaEl = thumb.querySelector('img, video');

  // se já é um <video> mostrando exatamente esse src, apenas dá play
  if (mediaEl && mediaEl.tagName === 'VIDEO') {
    try { mediaEl.muted = true; mediaEl.loop = true; mediaEl.playsInline = true; mediaEl.play().catch(()=>{}); } catch(e){}
    return;
  }

  // criar vídeo e substituir a imagem
  const vid = document.createElement('video');
  vid.src = vurl;
  vid.muted = true;
  vid.loop = true;
  vid.playsInline = true;
  vid.preload = 'metadata';
  vid.autoplay = true;
  vid.style.width = '100%';
  vid.style.height = '100%';
  vid.style.objectFit = 'cover';
  // não deixar clique no vídeo navegar no <a>
  vid.style.pointerEvents = 'none';

  // substitui o primeiro img/video pela tag <video>
  if (mediaEl) {
    mediaEl.replaceWith(vid);
  } else {
    // fallback: insere antes do overlay
    const overlay = thumb.querySelector('.overlay');
    thumb.insertBefore(vid, overlay || null);
  }

  // esconder badge "Vídeo" se existir
  const badge = thumb.querySelector('.badge-video');
  if (badge) badge.style.display = 'none';

  // tenta dar play (iOS etc)
  setTimeout(()=>{ try { vid.play().catch(()=>{}); } catch(e){} }, 60);
}
</script>
<script>
// util: detectar se a URL é vídeo
function isVideoUrl(u){ return /\.(mp4|webm|ogg|mov|m4v)$/i.test(String(u||'')); }

// pega o 1º vídeo das mídias do card
function findFirstVideoFromActions(actionsEl){
  try{
    const arr = JSON.parse(actionsEl.dataset.media || '[]');
    const byFlag = arr.find(m => (m && m.tipo === 'video' && isVideoUrl(m.url)));
    if (byFlag) return byFlag.url;
    const byRegex = arr.find(m => (m && isVideoUrl(m.url)));
    if (byRegex) return byRegex.url;
  }catch(e){}
  const img = actionsEl.dataset.pimg || '';
  return isVideoUrl(img) ? img : null;
}

// cria o botão quadrado de parar
function createStopBtn(){
  const stop = document.createElement('button');
  stop.type = 'button';
  stop.className = 'video-stop-btn';
  stop.title = 'Parar vídeo';
  stop.setAttribute('aria-label', 'Parar vídeo');
  stop.innerHTML = '<i class="fa-solid fa-square"></i>';
  return stop;
}

// toca vídeo inline COM SOM e cria o botão de parar
function playInlineVideo(btn){
  const actions = btn.closest('.actions');
  const thumb   = btn.closest('.thumb');
  if (!actions || !thumb) return;

  const vurl = findFirstVideoFromActions(actions);
  if (!vurl) return;

  // elemento de mídia atual (img ou video da capa)
  let mediaEl = thumb.querySelector('img, video');

  // guarda HTML original para restauração perfeita
  if (!thumb.dataset.origMedia && mediaEl){
    thumb.dataset.origMedia = mediaEl.outerHTML;
  }

  // se já existe <video> tocando essa URL, só garante som e play
  if (mediaEl && mediaEl.tagName === 'VIDEO' && mediaEl.src && mediaEl.src.indexOf(vurl) !== -1){
    try{
      mediaEl.controls = true;
      mediaEl.muted = false;  // SOM LIGADO
      mediaEl.volume = 1;
      mediaEl.play().catch(()=>{ /* Safari pode exigir interação extra */ });
    }catch(e){}
  } else {
    // cria o <video> e substitui a imagem
    const vid = document.createElement('video');
    vid.src = vurl;
    vid.controls = true;        // mostra controles (útil no iOS)
    vid.muted = false;          // SOM LIGADO
    vid.volume = 1;
    vid.loop = true;
    vid.playsInline = true;
    vid.preload = 'metadata';
    vid.autoplay = true;
    vid.style.width = '100%';
    vid.style.height = '100%';
    vid.style.objectFit = 'cover';
    vid.style.pointerEvents = 'auto'; // permite clicar nos controles

    if (mediaEl) mediaEl.replaceWith(vid);
    else {
      const overlay = thumb.querySelector('.overlay');
      thumb.insertBefore(vid, overlay || null);
    }

    // tenta dar play com som (após clique do usuário deve liberar)
    setTimeout(()=>{ try{ vid.play().catch(()=>{}); }catch(e){} }, 60);
  }

  // marca estado "tocando"
  thumb.classList.add('playing');

  // esconde o botão ▶ enquanto toca
  btn.style.visibility = 'hidden';

  // cria/insere botão de parar (se ainda não existir)
  let stopBtn = thumb.querySelector('.video-stop-btn');
  if (!stopBtn){
    stopBtn = createStopBtn();
    stopBtn.addEventListener('click', function(e){
      e.preventDefault(); e.stopPropagation();
      stopInlineVideo(this);
    });
    thumb.appendChild(stopBtn);
  }
  // referencia o botão play para reexibir depois
  stopBtn.dataset.playBtnId = (btn.dataset._id = btn.dataset._id || ('p' + Math.random().toString(36).slice(2)));
}

// para o vídeo e restaura a mídia original
function stopInlineVideo(stopBtn){
  const thumb = stopBtn.closest('.thumb');
  if (!thumb) return;

  // para o vídeo atual (se houver)
  const vid = thumb.querySelector('video');
  if (vid){
    try{ vid.pause(); }catch(e){}
    vid.remove();
  }

  // restaura HTML original salvo
  const orig = thumb.dataset.origMedia || '';
  if (orig){
    // cria um nó a partir do HTML salvo e injeta na thumb
    const tmp = document.createElement('div');
    tmp.innerHTML = orig.trim();
    const restored = tmp.firstElementChild;
    if (restored){
      const overlay = thumb.querySelector('.overlay');
      if (overlay) thumb.insertBefore(restored, overlay);
      else thumb.prepend(restored);
    }
  }

  // remove o botão parar
  stopBtn.remove();

  // volta a exibir o botão ▶
  const playId = stopBtn.dataset.playBtnId;
  if (playId){
    const playBtn = thumb.querySelector('.actions .act-btn[data-_id="'+playId+'"]');
    if (playBtn) playBtn.style.visibility = '';
  }

  // limpa estado visual
  thumb.classList.remove('playing');
}
</script>
<script>
// ===== Helpers ===============================================================
function isVideoUrl(u){ return /\.(mp4|webm|ogg|mov|m4v)$/i.test(String(u||'')); }
function isMobile(){ return window.matchMedia('(max-width: 991.98px)').matches; }

function getMediaArray(actionsEl){
  try{ return JSON.parse(actionsEl.dataset.media || '[]') || []; }
  catch(e){ return []; }
}

// Lista de vídeos do produto (filtra/normaliza)
function collectVideoList(actionsEl){
  const arr = getMediaArray(actionsEl);
  const fromMedia = arr
    .filter(m => m && (m.tipo === 'video' || isVideoUrl(m.url)))
    .map(m => String(m.url));
  const fallback = (actionsEl.dataset.pimg && isVideoUrl(actionsEl.dataset.pimg))
    ? [actionsEl.dataset.pimg] : [];

  // remove duplicados mantendo ordem
  const set = new Set([...fromMedia, ...fallback]);
  return [...set];
}

// cria o botão “parar”
function createStopBtn(){
  const stop = document.createElement('button');
  stop.type = 'button';
  stop.className = 'video-stop-btn';
  stop.title = 'Parar vídeo';
  stop.setAttribute('aria-label','Parar vídeo');
  stop.innerHTML = '<i class="fa-solid fa-square"></i>';
  stop.addEventListener('click', function(e){
    e.preventDefault(); e.stopPropagation();
    stopInlineVideo(this);
  });
  return stop;
}

// Avança para o próximo item do playlist
function nextInlineVideo(thumb){
  const list = JSON.parse(thumb.dataset.vlist || '[]');
  if (!list.length) return;

  let idx = parseInt(thumb.dataset.vidx || '0', 10);
  idx = (idx + 1) % list.length;
  thumb.dataset.vidx = String(idx);

  const vid = thumb.querySelector('video');
  if (!vid) return;

  try{
    vid.loop = (list.length === 1);          // só “loop” se houver 1 vídeo
    vid.src  = list[idx];
    vid.load();
    // garante som
    vid.muted = false; vid.volume = 1; vid.controls = true;
    vid.play().catch(()=>{});
  }catch(e){}
}

// ===== Player inline (MOBILE APENAS) ========================================
function playInlineVideo(btn){
  const actions = btn.closest('.actions');
  const thumb   = btn.closest('.thumb');
  if (!actions || !thumb) return;

  // desktop → não faz nada (ícones nem aparecem; clique no card navega)
  if (!isMobile()) return;

  const vlist = collectVideoList(actions);
  if (!vlist.length) return;

  // guarda a mídia original para restaurar depois
  let mediaEl = thumb.querySelector('img, video');
  if (!thumb.dataset.origMedia && mediaEl){
    thumb.dataset.origMedia = mediaEl.outerHTML;
  }

  // salva playlist e índice atual
  thumb.dataset.vlist = JSON.stringify(vlist);
  // se já existe um <video> tocando, mantém o índice se a URL estiver na lista
  let startIdx = 0;
  if (mediaEl && mediaEl.tagName === 'VIDEO'){
    const cur = mediaEl.currentSrc || mediaEl.src || '';
    const found = vlist.findIndex(u => cur.indexOf(u) !== -1);
    if (found >= 0) startIdx = found;
  }
  thumb.dataset.vidx = String(startIdx);

  // cria/substitui o video do card
  let vid = (mediaEl && mediaEl.tagName === 'VIDEO') ? mediaEl : document.createElement('video');
  if (vid !== mediaEl){
    if (mediaEl){
      mediaEl.replaceWith(vid);
    }else{
      const overlay = thumb.querySelector('.overlay');
      thumb.insertBefore(vid, overlay || null);
    }
  }

  // configura vídeo atual
  vid.src = vlist[startIdx];
  vid.playsInline = true;
  vid.preload     = 'metadata';
  vid.autoplay    = true;
  vid.controls    = true;      // ajuda liberar áudio no iOS
  vid.muted       = false;
  vid.volume      = 1;
  vid.loop        = (vlist.length === 1);
  vid.style.width = '100%';
  vid.style.height= '100%';
  vid.style.objectFit = 'cover';
  vid.style.pointerEvents = 'auto';

  // evita múltiplos listeners “ended”
  vid.onended = null;
  if (vlist.length > 1){
    vid.addEventListener('ended', function handleEnded(){
      nextInlineVideo(thumb);
    }, { once:false });
  }

  // estado visual
  thumb.classList.add('playing');
  btn.style.visibility = 'hidden'; // esconde o ▶

  // cria botão “parar” se precisar
  if (!thumb.querySelector('.video-stop-btn')){
    thumb.appendChild(createStopBtn());
  }

  // tenta tocar
  setTimeout(()=>{ try{ vid.play().catch(()=>{}); }catch(e){} }, 60);
}

// Restaura imagem original e limpa playlist
function stopInlineVideo(stopBtn){
  const thumb = stopBtn.closest('.thumb');
  if (!thumb) return;

  const vid = thumb.querySelector('video');
  if (vid){
    try{ vid.pause(); }catch(e){}
    vid.remove();
  }

  const orig = thumb.dataset.origMedia || '';
  if (orig){
    const tmp = document.createElement('div');
    tmp.innerHTML = orig.trim();
    const restored = tmp.firstElementChild;
    if (restored){
      const overlay = thumb.querySelector('.overlay');
      if (overlay) thumb.insertBefore(restored, overlay);
      else thumb.prepend(restored);
    }
  }

  // limpa estados/playlist
  delete thumb.dataset.origMedia;
  delete thumb.dataset.vlist;
  delete thumb.dataset.vidx;

  // reexibe o botão ▶ se existir
  const playBtn = thumb.querySelector('.actions .act-btn i.fa-play')?.closest('.act-btn');
  if (playBtn) playBtn.style.visibility = '';

  stopBtn.remove();
  thumb.classList.remove('playing');
}
</script>




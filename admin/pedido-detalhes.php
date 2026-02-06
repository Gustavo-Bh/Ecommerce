<?php
declare(strict_types=1); // 1ª linha, sem BOM

// Caminho raiz do projeto (…/LoginAmorAmora)
if (!defined('PROJECT_ROOT')) {
  define('PROJECT_ROOT', dirname(__DIR__));
}

// === Carregamentos que NÃO imprimem HTML ===
require_once PROJECT_ROOT . '/config/database.php';   // <-- cria $pdo
require_once PROJECT_ROOT . '/includes/auth.php';
require_once PROJECT_ROOT . '/includes/functions.php';

// (opcional) inicia sessão se sua auth expõe isso
if (function_exists('iniciarSessao')) { iniciarSessao(); }

/** @var PDO $pdo */ // dica pro Intelephense
if (!isset($pdo) || !($pdo instanceof PDO)) {
  // Se cair aqui, é porque o include acima NÃO rodou ou não criou $pdo.
  exit('config/database.php não inicializou $pdo.');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar_pagamento_obs') {
    // garante sessão
    if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
    require_once PROJECT_ROOT . '/config/database.php';
require_once PROJECT_ROOT . '/includes/auth.php';
require_once PROJECT_ROOT . '/includes/functions.php';

if (function_exists('iniciarSessao')) { iniciarSessao(); }
// garante sessão mesmo se não houver iniciarSessao()
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }


    $venda_id   = (int)($_POST['venda_id'] ?? 0);
    $tipo_venda = ($_POST['tipo_venda'] ?? 'semcupom') === 'cupom' ? 'cupom' : 'semcupom';
    $texto      = trim((string)($_POST['pagamento_obs'] ?? ''));

    if ($venda_id <= 0) {
        $_SESSION['erro'] = 'ID de venda inválido.';
        header('Location: pedido-detalhes.php?id='.$venda_id.'&tipo='.$tipo_venda);
        exit;
    }

    $tabela = $tipo_venda === 'cupom' ? 'vendas_cupom' : 'vendas_semcupon';

    // carrega detalhes p/ validar “pedido via WhatsApp”
    $st = $pdo->prepare("SELECT detalhes FROM {$tabela} WHERE id = :id LIMIT 1");
    $st->execute([':id' => $venda_id]);
    $det = (string)($st->fetchColumn() ?: '');

    // ➤ use a mesma regra que você já usa no restante do código:
    //   via Zap se contém 'RETIRAR NA LOJA' OU tem padrão de 'Email:' no texto
    $isZap = (stripos($det, 'RETIRAR NA LOJA') !== false) || preg_match('/\bEmail:\s*/i', $det);

    if (!$isZap) {
        $_SESSION['erro'] = 'Este pedido não é do WhatsApp.';
        header('Location: pedido-detalhes.php?id='.$venda_id.'&tipo='.$tipo_venda);
        exit;
    }

    try {
        $up = $pdo->prepare("UPDATE {$tabela} SET pagamento_obs = :obs WHERE id = :id");
        $up->execute([':obs' => $texto, ':id' => $venda_id]);

        if ($up->rowCount() >= 0) { // >=0: mesmo texto em branco ou igual ao anterior é “OK”
            $_SESSION['ok'] = 'Observação de pagamento salva.';
        } else {
            $_SESSION['erro'] = 'Nada foi atualizado.';
        }
} catch (Throwable $e) {
    $_SESSION['erro'] = 'Falha ao salvar a observação de pagamento: ' . $e->getMessage();
    // Opcionalmente, também loga:
    // error_log('[pagamento_obs] '.$e->getMessage());
}


    header('Location: pedido-detalhes.php?id='.$venda_id.'&tipo='.$tipo_venda);
    exit;
}


// === POST: salvar agendamento de retirada (opcional) ===
// === POST: salvar agendamento de retirada + NOTIFICAR CLIENTE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (($_POST['acao'] ?? '') === 'salvar_retirada')) {
  $pedido_id  = (int)($_POST['id'] ?? 0);
  $tipo_venda = ($_POST['tipo_venda'] ?? 'semcupom') === 'cupom' ? 'cupom' : 'semcupom';

  $dia  = trim((string)($_POST['retirada_dia']  ?? ''));   // YYYY-MM-DD
  $hora = trim((string)($_POST['retirada_hora'] ?? ''));   // HH:MM
  $obs  = trim((string)($_POST['retirada_obs']  ?? ''));

  $dia  = $dia  !== '' ? $dia  : null;
  $hora = $hora !== '' ? $hora : null;
  $obs  = $obs  !== '' ? $obs  : null;

  if ($pedido_id <= 0) {
    header('Location: pedido-detalhes.php?id=0&tipo='.$tipo_venda.'&erro='.urlencode('ID inválido')); exit;
  }

  // tabela certa conforme o tipo
  $tabela = ($tipo_venda === 'cupom') ? 'vendas_cupom' : 'vendas_semcupon';

  // valida se é pedido via WhatsApp (opcional mas recomendado)
  $st = $pdo->prepare("SELECT detalhes FROM {$tabela} WHERE id = :id LIMIT 1");
  $st->execute([':id' => $pedido_id]);
  $det = (string)($st->fetchColumn() ?: '');
  $isZap = (stripos($det, 'RETIRAR NA LOJA') !== false) || preg_match('/\bEmail:\s*/i', $det);

  try {
    // 1) grava agendamento
    $st = $pdo->prepare("
      UPDATE {$tabela}
         SET retirada_dia  = :dia,
             retirada_hora = :hora,
             retirada_obs  = :obs
       WHERE id = :id
    ");
    $st->execute([
      ':dia'  => $dia,
      ':hora' => $hora,
      ':obs'  => $obs,
      ':id'   => $pedido_id,
    ]);

    // 2) PUSH para o cliente (só se tiver user_id e for um pedido de retirada/Zap)
    if ($isZap && $dia && $hora) {
      // carrega user_id e um código amigável
      $st = $pdo->prepare("SELECT user_id, order_token FROM {$tabela} WHERE id = :id");
$st->execute([':id' => $pedido_id]);
$row    = $st->fetch(PDO::FETCH_ASSOC) ?: [];
$uid    = (int)($row['user_id'] ?? 0);
$codigo = !empty($row['order_token']) ? (string)$row['order_token'] : (string)$pedido_id;


      if ($uid > 0) {
        // monta mensagem dd/mm HH:MM
        $quando = date('d/m', strtotime($dia)) . ($hora ? ' ' . substr($hora, 0, 5) : '');
        // carrega helpers de push p/ usuário
        require_once PROJECT_ROOT . '/vendor/autoload.php';
        require_once PROJECT_ROOT . '/push-users.php';

        // use a MESMA VAPID do restante do sistema
        $vapid = [
          'VAPID' => [
            'subject'    => 'mailto:suporte@seusite.com',
            'publicKey'  => 'BNHupN3ZWkX1pRbWmmFbHmKeJr_exfkirkUIJUi6Iq8XAVihBahsCwARFLDBt6xo5tlWUkvYDqrlhbobq_wHa6s',
            'privateKey' => '0Y2-ILas03bmUyAhxP7sbcqqnP8GbJFmYY5hURyjztM',
          ],
        ];

        $payload = [
          'title' => 'Retirada agendada ✅',
          'body'  => "Seu pedido #{$codigo} estará pronto para retirada em {$quando}.",
          'icon'  => '/assets/icon-192.png',                         // caminho público
          'url'   => '/meus-pedidos.php?id='.(int)$pedido_id,        // página do cliente
        ];

        try {
          $res = push_to_user($pdo, $uid, $payload, $vapid);
          // logs úteis de debug (apague se quiser)
          error_log(sprintf('[PUSH_USER] retirada id=%d uid=%d total=%d ok=%d fail=%d removed=%d',
            $pedido_id, $uid, $res['total'] ?? -1, $res['ok'] ?? -1, $res['fail'] ?? -1, $res['removed'] ?? -1));
        } catch (Throwable $e) {
          error_log('[PUSH_USER] falha ao enviar push de retirada: '.$e->getMessage());
        }
      } else {
        // sem user_id → não há inscrição para notificar
        error_log("[PUSH_USER] pedido {$pedido_id} sem user_id — push não enviado.");
      }
    }

    header('Location: pedido-detalhes.php?id=' . $pedido_id . '&tipo=' . $tipo_venda . '&ok=1');
    exit;
  } catch (Throwable $e) {
    header('Location: pedido-detalhes.php?id=' . $pedido_id . '&tipo=' . $tipo_venda . '&erro=' . urlencode($e->getMessage()));
    exit;
  }
}

// === GET: valida id e carrega pedido ===
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
  header('Location: pedidos.php'); exit;
}
$pedido_id = (int)$_GET['id'];
// tipo da venda: 'semcupom' (default) ou 'cupom'
$tipo_venda = $_GET['tipo'] ?? 'semcupom';
$tipo_venda = $tipo_venda === 'cupom' ? 'cupom' : 'semcupom';

$tabela_vendas = $tipo_venda === 'cupom' ? 'vendas_cupom' : 'vendas_semcupon';
$tabela_itens  = $tipo_venda === 'cupom' ? 'vendas_cupom_itens' : 'vendas_semcupon_itens';
$campo_fk_itens= $tipo_venda === 'cupom' ? 'venda_cupom_id'  : 'venda_semcupom_id';


// === GET: carrega CABEÇALHO do pedido ===
$st = $pdo->prepare("
  SELECT v.*,
         DATE_FORMAT(v.data_venda, '%d/%m/%Y %H:%i') AS data_formatada,
         u.nome      AS nome_user,
         u.email     AS email_user,
         u.telefone  AS telefone_user
    FROM {$tabela_vendas} v
    LEFT JOIN usuarios u ON v.user_id = u.id
   WHERE v.id = :id
   LIMIT 1
");
$st->execute([':id' => $pedido_id]);
$pedido = $st->fetch(PDO::FETCH_ASSOC);
if (!$pedido) { header('Location: pedidos.php'); exit; }


/* valor_total para a view (mantém compatibilidade) */
$pedido['valor_total'] = (float)($pedido['valor_venda'] ?? 0);
if (!function_exists('normalizarTextoDetalhes')) {
  function normalizarTextoDetalhes(string $det): string {
    if ($det === '') return '';
    // <br> e </p> viram quebras
    $det = preg_replace('/<br\s*\/?>/i', "\n", $det);
    $det = preg_replace('/<\/p>/i', "\n", $det);
    // remove tags
    $det = strip_tags($det);
    // NBSP, hífen/dash “especiais”
    $det = str_replace(["\xC2\xA0", "\xE2\x80\x91", "\xE2\x80\x93", "\xE2\x80\x94"], ' ', $det);
    // colapsa espaços e normaliza quebras
    $det = preg_replace('/[ \t\r\f\v]+/u', ' ', $det);
    $det = preg_replace('/[ ]*\n[ ]*/u', "\n", $det);
    return trim($det);
  }
}



/* ===== Helpers (declare uma vez só no arquivo) ===== */
if (!function_exists('detalhesParaArray')) {
  function detalhesParaArray(string $det) : array {
    $det = trim($det);
    if ($det === '') return [];
    // tenta JSON primeiro
    if ($det[0] === '{' || $det[0] === '[') {
      $j = json_decode($det, true);
      return is_array($j) ? $j : [];
    }
    return [];
  }
}

if (!function_exists('extrairNomeDeDetalhes')) {
  function extrairNomeDeDetalhes(string $det): ?string {
    // 1) JSON
    $j = detalhesParaArray($det);
    if ($j) {
      $paths = [
        ['cliente','nome'], ['destinatario','nome'], ['shipping','name'],
        ['recipient','name'], ['name'], ['nome']
      ];
      foreach ($paths as $p) {
        $tmp = $j;
        foreach ($p as $k) { if (!is_array($tmp) || !array_key_exists($k,$tmp)) { $tmp=null; break; } $tmp=$tmp[$k]; }
        if (is_string($tmp) && trim($tmp) !== '') return trim($tmp);
      }
    }
    // 2) Texto
    $t = normalizarTextoDetalhes($det);
    if (preg_match('/\b(?:Cliente|Nome|Destinat[aá]rio|Contato|Recebedor)\s*:\s*([^\r\n,]+)/iu', $t, $m))
      return trim($m[1]);
    return null;
  }
}

if (!function_exists('extrairEmailDeDetalhes')) {
  function extrairEmailDeDetalhes(string $det): ?string {
    // JSON primeiro
    $j = detalhesParaArray($det);
    if ($j) {
      $paths = [
        ['cliente','email'], ['destinatario','email'], ['shipping','email'],
        ['recipient','email'], ['email'], ['contato','email']
      ];
      foreach ($paths as $p) {
        $tmp = $j;
        foreach ($p as $k) { if (!is_array($tmp) || !array_key_exists($k,$tmp)) { $tmp=null; break; } $tmp=$tmp[$k]; }
        if (is_string($tmp) && filter_var($tmp, FILTER_VALIDATE_EMAIL)) return trim($tmp);
      }
    }
    // Texto normalizado (aceita Email/E-mail/E mail e variações “para entrega/contato”)
    $t = normalizarTextoDetalhes($det);
    if (preg_match('/\bE[ \-–—]?mail(?:\s+(?:do|da|de)\s+(?:destinat[aá]rio|contato|entrega))?\s*:\s*([^\s;,]+)\b/iu', $t, $m)) {
      $em = trim($m[1]);
      if (filter_var($em, FILTER_VALIDATE_EMAIL)) return $em;
    }
    if (preg_match('/[\w.\-+%]+@[\w.\-]+\.\w{2,}/u', $t, $m)) return $m[0];
    return null;
  }
}
if (!function_exists('extrairComplementoDeDetalhes')) {
  function extrairComplementoDeDetalhes(string $det): ?string {
    // 1) Tenta JSON
    $j = detalhesParaArray($det);
    if ($j) {
      $paths = [
        ['cliente','complemento'], ['destinatario','complemento'],
        ['shipping','complement'], ['address','complement'],
        ['endereco','complemento'], ['complemento']
      ];
      foreach ($paths as $p) {
        $tmp = $j;
        foreach ($p as $k) { if (!is_array($tmp) || !array_key_exists($k,$tmp)) { $tmp=null; break; } $tmp=$tmp[$k]; }
        if (is_string($tmp) && trim($tmp) !== '') return trim($tmp);
      }
    }

    // 2) Texto normal
    $t = normalizarTextoDetalhes($det);
    if (preg_match('/\bComplemento\s*:\s*([^\r\n,]+)/iu', $t, $m)) {
      return trim($m[1]);
    }
    // fallback suave (Apto/Bloco/Casa/Referência)
    if (preg_match('/\b(?:Apto\.?|Apartamento|Bloco|Casa|Ref(?:er[eê]ncia)?)\s*[:\-]?\s*([^\r\n,]+)/iu', $t, $m)) {
      return trim($m[1]);
    }
    return null;
  }
}

if (!function_exists('extrairTelefoneDeDetalhes')) {
  function extrairTelefoneDeDetalhes(string $det): ?string {
    // JSON
    $j = detalhesParaArray($det);
    if ($j) {
      $paths = [
        ['cliente','telefone'], ['destinatario','telefone'], ['shipping','phone'],
        ['recipient','phone'], ['telefone'], ['contato','telefone'], ['phone'], ['whatsapp']
      ];
      foreach ($paths as $p) {
        $tmp = $j;
        foreach ($p as $k) { if (!is_array($tmp) || !array_key_exists($k,$tmp)) { $tmp=null; break; } $tmp=$tmp[$k]; }
        if (is_string($tmp)) {
          $d = preg_replace('/\D+/', '', $tmp);
          if (strlen($d) >= 10) return $d;
        }
      }
    }
    // Texto normalizado (Telefone/Celular/WhatsApp/Contato …)
    $t = normalizarTextoDetalhes($det);
    if (preg_match('/\b(?:Telefone|Celular|WhatsApp|Contato)(?:\s+(?:para|de)\s+(?:entrega|contato))?\b\s*:\s*([+\d\s().-]{8,})/iu', $t, $m)) {
      $d = preg_replace('/\D+/', '', $m[1]); if (strlen($d) >= 10) return $d;
    }
    if (preg_match('/(?:\+?55\s*)?(?:\(?\d{2}\)?\s*)?\d{4,5}\s*[-.]?\s*\d{4}/u', $t, $m)) {
      $d = preg_replace('/\D+/', '', $m[0]); if (strlen($d) >= 10) return $d;
    }
    return null;
  }
}

if (!function_exists('extrairNomeDeDetalhes')) {
  function extrairNomeDeDetalhes(string $det): ?string {
    $j = detalhesParaArray($det);
    if ($j) {
      $paths = [
        ['cliente','nome'], ['destinatario','nome'], ['shipping','name'],
        ['recipient','name'], ['name'], ['nome']
      ];
      foreach ($paths as $p) {
        $tmp = $j;
        foreach ($p as $k) { if (!is_array($tmp) || !array_key_exists($k,$tmp)) { $tmp=null; break; } $tmp=$tmp[$k]; }
        if (is_string($tmp) && trim($tmp) !== '') return trim($tmp);
      }
    }
    $t = normalizarTextoDetalhes($det);
    if (preg_match('/\b(?:Cliente|Nome|Destinat[aá]rio|Contato|Recebedor)\s*:\s*([^\r\n,]+)/iu', $t, $m))
      return trim($m[1]);
    return null;
  }
}


if (!function_exists('extrairTelefoneDeDetalhes')) {
  function extrairTelefoneDeDetalhes(string $det): ?string {
    // 1) JSON
    $j = detalhesParaArray($det);
    if ($j) {
      $paths = [
        ['cliente','telefone'], ['destinatario','telefone'], ['shipping','phone'],
        ['recipient','phone'], ['telefone'], ['contato','telefone'], ['phone'], ['whatsapp']
      ];
      foreach ($paths as $p) {
        $tmp = $j;
        foreach ($p as $k) { if (!is_array($tmp) || !array_key_exists($k,$tmp)) { $tmp=null; break; } $tmp=$tmp[$k]; }
        if (is_string($tmp)) {
          $d = preg_replace('/\D+/', '', $tmp);
          if (strlen($d) >= 10) return $d;
        }
      }
    }
    // 2) Texto (Telefone, Celular, WhatsApp, Contato, Telefone para entrega...)
    $t = normalizarTextoDetalhes($det);
    if (preg_match('/\b(?:Telefone|Celular|WhatsApp|Contato)(?:\s+(?:para|de)\s+(?:entrega|contato))?\b\s*:\s*([+\d\s().-]{8,})/iu', $t, $m)) {
      $d = preg_replace('/\D+/', '', $m[1]); if (strlen($d) >= 10) return $d;
    }
    // Padrão genérico (inclui +55, DDD, 9 dígitos)
    if (preg_match('/(?:\+?55\s*)?(?:\(?\d{2}\)?\s*)?\d{4,5}\s*[-.]?\s*\d{4}/u', $t, $m)) {
      $d = preg_replace('/\D+/', '', $m[0]); if (strlen($d) >= 10) return $d;
    }
    return null;
  }
}

if (!function_exists('formatarTelefoneViz')) {
  function formatarTelefoneViz(?string $tel): string {
    $d = preg_replace('/\D+/', '', (string)$tel);
    // remove +55 duplicado, se vier
    if (strpos($d, '55') === 0 && strlen($d) > 11) $d = substr($d, 2);
    if (strlen($d) >= 11) return sprintf('(%s) %s-%s', substr($d,-11,2), substr($d,-9,5), substr($d,-4));
    if (strlen($d) >= 10) return sprintf('(%s) %s-%s', substr($d,-10,2), substr($d,-8,4), substr($d,-4));
    return $tel ?: '—';
  }
}



/* ===== Montagem dos dados do cliente ===== */
$det      = (string)($pedido['detalhes'] ?? '');
$nome     = $pedido['nome_user']     ?? null; // do JOIN
$email    = $pedido['email_user']    ?? null; // do JOIN
$telefone = $pedido['telefone_user'] ?? null; // do JOIN



// Fallbacks a partir de 'detalhes' (cobre WhatsApp/Frete sem user_id)
if (!$email)    $email    = extrairEmailDeDetalhes($det);
if (!$nome)     $nome     = extrairNomeDeDetalhes($det);
if (!$telefone) $telefone = extrairTelefoneDeDetalhes($det);

// Enriquecimento por e-mail na tabela usuarios (quando não temos user_id ou faltou nome/telefone)
if (($nome === null || $telefone === null) && $email) {
  $stU = $pdo->prepare("SELECT nome, telefone FROM usuarios WHERE email = :em LIMIT 1");
  $stU->execute([':em' => $email]);
  if ($u = $stU->fetch(PDO::FETCH_ASSOC)) {
    if ($nome === null && !empty($u['nome']))         $nome = $u['nome'];
    if ($telefone === null && !empty($u['telefone'])) $telefone = $u['telefone'];
  }
}

// Preenche as chaves usadas pela view do "Cliente"
$pedido['nome_cliente']      = $nome     ?: '(sem nome)';
// Complemento (do JSON ou do "Complemento: ...")
if (empty($pedido['complemento'])) {
  $pedido['complemento'] = extrairComplementoDeDetalhes($det) ?: '';
}


$pedido['email_cliente']     = $email    ?: '—';
$pedido['telefone_cliente']  = $telefone ? formatarTelefoneViz($telefone) : '—';

// Estes três estavam lendo variáveis não definidas; deixe-os vazios salvo se vier do SELECT/JSON/regex
$pedido['cep']               = $pedido['cep']              ?? '';
$pedido['endereco_entrega']  = $pedido['endereco_entrega'] ?? '';
$pedido['metodo_pagamento']  = $pedido['metodo_pagamento'] ?? '';


// Extras opcionais a partir de 'detalhes' — só se ainda estiverem vazios
if (empty($pedido['cep']) && preg_match('/CEP:\s*([^,\s]+)/', $det, $m)) {
  $pedido['cep'] = trim($m[1]);
}
if (empty($pedido['numero']) && preg_match('/Número:\s*([^,]+)/', $det, $m)) {
  $pedido['numero'] = trim($m[1]);
}
if (empty($pedido['endereco_entrega'])) {
  $pedido['endereco_entrega'] = trim(($pedido['numero'] ?? '').($pedido['cep'] ? ' — CEP '.$pedido['cep'] : ''));
}

// Método de pagamento (não sobrescreva se já existe)
// Flags: retirada (zap) x entrega (frete)
$texto = mb_strtoupper((string)($pedido['detalhes'] ?? ''), 'UTF-8');
$isZap    = (str_contains($texto, 'RETIRAR NA LOJA') || str_contains($texto, 'RETIRADA'));
$isEntrega= (str_contains($texto, 'ENTREGA') || str_contains($texto, 'FRETE') || str_contains($texto, 'ENDEREÇO'));
if ($isZap && empty($pedido['metodo_pagamento'])) {
  $pedido['metodo_pagamento'] = 'WhatsApp';
}

//* ===== Carrega ITENS ===== */
$st = $pdo->prepare("
  SELECT
    vi.*,

    -- vínculo do produto
    COALESCE(pm.produto_id, p.id)              AS produto_id,
    COALESCE(p.nome, '(Produto removido)')     AS produto_nome,

    -- variação exibida (preferindo o que foi salvo no item)
    COALESCE(pm.cor, p.cor_padrao)             AS cor,
    COALESCE(NULLIF(vi.tamanho, ''),           -- 🔹 tamanho gravado no item
             NULLIF(pm.tamanho, ''),
             NULLIF(p.tamanho_padrao, '')
    )                                          AS tamanho,
    COALESCE(pm.material, p.material_padrao)   AS material,

    COALESCE(pm.quantidade_estoque, p.estoque_padrao) AS quantidade_estoque,

    -- 🔹 imagem: tenta imagem (não-vídeo) com principal=1; senão a primeira não-vídeo por ordem; senão qualquer mídia
    COALESCE(
      (
        SELECT pi.imagem_url
          FROM produto_imagens pi
         WHERE pi.produto_id = COALESCE(pm.produto_id, p.id)
           AND pi.imagem_url NOT REGEXP '\\\\.(mp4|webm|ogg|mov|m4v)$'
         ORDER BY pi.principal DESC, pi.ordem ASC, pi.id ASC
         LIMIT 1
      ),
      (
        SELECT pi2.imagem_url
          FROM produto_imagens pi2
         WHERE pi2.produto_id = COALESCE(pm.produto_id, p.id)
         ORDER BY pi2.principal DESC, pi2.ordem ASC, pi2.id ASC
         LIMIT 1
      )
    ) AS imagem_url

  FROM {$tabela_itens} vi
  LEFT JOIN produto_modificacoes pm ON vi.modificacao_id = pm.id
  LEFT JOIN produtos p              ON p.id = COALESCE(pm.produto_id, vi.produto_id)
  WHERE vi.{$campo_fk_itens} = :pedido_id
  ORDER BY vi.id
");
$st->execute([':pedido_id' => $pedido_id]);
$itens = $st->fetchAll(PDO::FETCH_ASSOC);




// Mensagens
$mensagem = '';
$tipo_mensagem = '';
if (isset($_GET['sucesso'])) {
  $mensagem = $_GET['sucesso']==='aprovado' ? 'Pedido aprovado com sucesso!'
            : ($_GET['sucesso']==='rejeitado' ? 'Pedido rejeitado com sucesso!' : '');
  $tipo_mensagem = $mensagem ? 'success' : '';
} elseif (isset($_GET['erro'])) {
  $mensagem = 'Erro: ' . urldecode((string)$_GET['erro']);
  $tipo_mensagem = 'danger';
}

// Flag “pedido via WhatsApp”
$det   = (string)($pedido['detalhes'] ?? '');
$isZap = (stripos($det, 'RETIRAR NA LOJA') !== false) || preg_match('/\bEmail:\s*/i', $det);

// Só AGORA inclui o header (imprime HTML)
require_once 'includes/header.php';


?>

<div class="page-header d-flex justify-content-between align-items-center">
    <div>
        <h1>Detalhes do Pedido #<?php echo $pedido['id']; ?></h1>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="pedidos.php">Pedidos</a></li>
                <li class="breadcrumb-item active" aria-current="page">Detalhes</li>
            </ol>
        </nav>
    </div>
    <a href="pedidos.php" class="btn btn-outline-secondary">
        <i class="fas fa-arrow-left me-2"></i> Voltar
    </a>
</div>

<?php if ($mensagem): ?>
    <div class="alert alert-<?php echo $tipo_mensagem; ?> alert-dismissible fade show" role="alert">
        <?php echo $mensagem; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
    </div>
<?php endif; ?>

<div class="row">
    <!-- Informações do Pedido -->
    <div class="col-md-6 mb-4">
        <div class="card h-100">
            <div class="card-header bg-white"><h5>Pedido</h5></div>
            <div class="card-body">
                <p><strong>Número:</strong> #<?php echo $pedido['id']; ?></p>
                <p><strong>Data:</strong> <?php echo $pedido['data_formatada']; ?></p>
                <p><strong>Status:</strong> 
                    <?php if ($pedido['status'] === 'pendente'): ?>
                        <span class="badge bg-warning">Pendente</span>
                    <?php elseif ($pedido['status'] === 'aprovado'): ?>
                        <span class="badge bg-success">Aprovado</span>
                    <?php else: ?>
                        <span class="badge bg-danger">Rejeitado</span>
                    <?php endif; ?>
                </p>
                <p><strong>Total:</strong> R$ <?php echo number_format((float)$pedido['valor_total'], 2, ',', '.'); ?>
</p>

                <?php if ($pedido['status'] === 'pendente'): ?>
                    <div class="mt-3">
                        <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalAprovar">
                            <i class="fas fa-check me-2"></i> Aprovar
                        </button>
                        <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#modalRejeitar">
                            <i class="fas fa-times me-2"></i> Rejeitar
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Informações do Cliente -->
    <div class="col-md-6 mb-4">
        <div class="card h-100">
            <div class="card-header bg-white"><h5>Cliente</h5></div>
            <div class="card-body">
                <p><strong>Nome:</strong> <?php echo $pedido['nome_cliente'] ?? '-'; ?></p>
<p><strong>Email:</strong> <?php echo $pedido['email_cliente'] ?? '-'; ?></p>
<p><strong>Telefone:</strong> <?php echo $pedido['telefone_cliente'] ?? '-'; ?></p>
<p><strong>CEP:</strong> <?php echo ($pedido['cep'] ?? '-'); ?></p>
<p><strong>Complemento:</strong> <?php
  $compl = trim((string)($pedido['complemento'] ?? ''));
  echo $compl !== '' ? htmlspecialchars($compl) : '-';
?></p>

<p><strong>Endereço:</strong> <?php echo nl2br($pedido['endereco_entrega'] ?? '-'); ?></p>
<?php if ($isZap && !empty($pedido['pagamento_obs'])): ?>
  <div class="mt-2">
    <span class="badge bg-info me-1"><i class="fas fa-file-invoice-dollar me-1"></i> Pagamento (Zap)</span>
    <span class="text-muted">
      <?= htmlspecialchars(mb_strimwidth(preg_replace('/\s+/', ' ', $pedido['pagamento_obs']), 0, 120, '…')) ?>
    </span>
  </div>
<?php endif; ?>


            </div>
        </div>
    </div>
</div>

<!-- Itens do Pedido -->
<div class="card mb-4">
    <div class="card-header bg-white"><h5>Itens</h5></div>
   <div class="card-body">

  <!-- MOBILE: cards -->
  <div class="d-md-none">
    <?php if (empty($itens)): ?>
      <div class="text-center text-muted py-3">Sem itens.</div>
    <?php else: ?>
      <?php foreach ($itens as $item): ?>
        <?php
          $preco    = (float)($item['preco_unitario'] ?? 0);
          $qtd      = (int)  ($item['quantidade']     ?? 0);
          $subtotal = $preco * $qtd;
          $estoque  = (int)  ($item['quantidade_estoque'] ?? 0);
          // primeiro tamanho (se vier "P,M,G")
          $tamanhoPrim = '';
          if (!empty($item['tamanho'])) {
            $tArr = explode(',', (string)$item['tamanho']);
            $tamanhoPrim = trim($tArr[0] ?? '');
          }
        ?>
        <div class="mitem card border-0 shadow-sm mb-3">
          <div class="card-body">
            <div class="d-flex gap-2">
              <div class="mitem-thumb flex-shrink-0">
                <?php if (!empty($item['imagem_url'])): ?>
                  <img src="<?= htmlspecialchars($item['imagem_url']) ?>" alt="" class="img-fluid rounded">
                <?php else: ?>
                  <div class="mitem-noimg d-flex align-items-center justify-content-center">
                    <i class="fas fa-image text-muted"></i>
                  </div>
                <?php endif; ?>
              </div>

              <div class="flex-grow-1 min-w-0">
                <div class="mitem-title text-truncate fw-semibold">
                  <?= htmlspecialchars($item['produto_nome'] ?? '(Produto)') ?>
                </div>

                <!-- chips de variações -->
                <div class="d-flex flex-wrap gap-1 mt-1">
                  <?php if (!empty($item['cor'])): ?>
                    <span class="chip">Cor: <?= htmlspecialchars($item['cor']) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($tamanhoPrim)): ?>
                    <span class="chip">Tam: <?= htmlspecialchars($tamanhoPrim) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($item['material'])): ?>
                    <span class="chip">Mat: <?= htmlspecialchars($item['material']) ?></span>
                  <?php endif; ?>
                </div>

                <!-- preço, qtd, subtotal -->
                <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                  <span class="kv">
                    <span class="kv-label">Preço</span>
                    <span class="kv-value">R$ <?= number_format($preco,2,',','.') ?></span>
                  </span>
                  <span class="sep">•</span>
                  <span class="kv">
                    <span class="kv-label">Qtd</span>
                    <span class="kv-value"><?= $qtd ?></span>
                  </span>
                  <span class="sep">•</span>
                  <span class="kv">
                    <span class="kv-label">Subtotal</span>
                    <span class="kv-value">R$ <?= number_format($subtotal,2,',','.') ?></span>
                  </span>
                </div>

                <!-- estoque -->
                <div class="mt-2">
                  <span class="badge <?= $estoque <= 5 ? 'bg-danger' : 'bg-light text-dark' ?>">
                    Estoque: <?= $estoque ?>
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>

      <!-- total -->
      <div class="text-end mt-2">
        <strong>Total: R$ <?= number_format((float)$pedido['valor_total'],2,',','.') ?></strong>
      </div>
    <?php endif; ?>
  </div>

  <!-- DESKTOP: mantém a sua tabela original -->
  <div class="table-responsive d-none d-md-block">
    <table class="table align-middle">
      <thead>
        <tr>
          <th></th>
          <th>Produto</th>
          <th>Informações</th>
          <th>Preço</th>
          <th>Qtd</th>
          <th>Subtotal</th>
          <th>Estoque</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($itens as $item): ?>
          <tr>
            <td style="width:60px;">
              <?php if (!empty($item['imagem_url'])): ?>
                <img src="<?= htmlspecialchars($item['imagem_url']) ?>" class="img-fluid" alt="">
              <?php else: ?>
                <i class="fas fa-image fa-2x text-muted"></i>
              <?php endif; ?>
            </td>
            <td><?= htmlspecialchars($item['produto_nome']) ?></td>
            <td>
              <?php
                $vars = [];
                if (!empty($item['cor']))     $vars[] = 'Cor: '.htmlspecialchars($item['cor']);
                if (!empty($item['tamanho'])) $vars[] = 'Tamanho: '.htmlspecialchars(explode(',',$item['tamanho'])[0]);
                if (!empty($item['material']))$vars[] = 'Material: '.htmlspecialchars($item['material']);
                echo $vars ? implode('<br>',$vars) : '-';
              ?>
            </td>
            <td>R$ <?= number_format((float)$item['preco_unitario'], 2, ',', '.') ?></td>
            <td><?= (int)$item['quantidade'] ?></td>
            <td>R$ <?= number_format((float)$item['preco_unitario'] * (int)$item['quantidade'], 2, ',', '.') ?></td>
            <td>
              <?php if ((int)$item['quantidade_estoque'] <= 5): ?>
                <span class="text-danger fw-bold"><?= (int)$item['quantidade_estoque'] ?></span>
              <?php else: ?>
                <?= (int)$item['quantidade_estoque'] ?>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="4" class="text-end"><strong>Total:</strong></td>
          <td colspan="3"><strong>R$ <?= number_format((float)$pedido['valor_total'],2,',','.') ?></strong></td>
        </tr>
      </tfoot>
    </table>
  </div>

</div>

</div>
<?php if ($isZap): ?>
<div class="card mb-4">
 <div class="card-header bg-white d-flex align-items-center justify-content-between">
  <h5 class="mb-0"><i class="fas fa-hand-holding-usd me-2"></i>Pagamento (WhatsApp)</h5>

  <?php if (!empty($_SESSION['ok'])): ?>
    <span class="badge bg-success" title="<?= htmlspecialchars($_SESSION['ok']) ?>">
      Salvo
    </span>
  <?php elseif (!empty($_SESSION['erro'])): ?>
    <span class="badge bg-danger" title="<?= htmlspecialchars($_SESSION['erro']) ?>">
      Erro
    </span>
  <?php endif; ?>
</div>

<div class="px-3 pt-2">
  <?php if (!empty($_SESSION['ok'])): ?>
    <div class="alert alert-success py-2 px-3 mb-2">
      <i class="fas fa-check-circle me-1"></i>
      <?= htmlspecialchars($_SESSION['ok']) ?>
    </div>
    <?php unset($_SESSION['ok']); ?>
  <?php endif; ?>

  <?php if (!empty($_SESSION['erro'])): ?>
    <div class="alert alert-danger py-2 px-3 mb-2">
      <i class="fas fa-exclamation-triangle me-1"></i>
      <?= htmlspecialchars($_SESSION['erro']) ?>
    </div>
    <?php unset($_SESSION['erro']); ?>
  <?php endif; ?>
</div>

  <div class="card-body">
    <form method="post" action="pedido-detalhes.php?id=<?= (int)$pedido['id'] ?>&tipo=<?= htmlspecialchars($tipo_venda) ?>">
      <input type="hidden" name="acao" value="salvar_pagamento_obs">
      <input type="hidden" name="venda_id" value="<?= (int)$pedido['id'] ?>">
      <input type="hidden" name="tipo_venda" value="<?= htmlspecialchars($tipo_venda) ?>">

      <label class="form-label">Observação do pagamento</label>
      <textarea name="pagamento_obs" class="form-control" rows="3"
        placeholder="Ex.: cliente pagou R$ 150,00 (50%) no Pix em 23/09; restante na entrega."><?= htmlspecialchars($pedido['pagamento_obs'] ?? '') ?></textarea>

      <div class="text-end mt-2">
        <button class="btn btn-primary"><i class="fas fa-save me-1"></i> Salvar</button>
      </div>
    </form>

    <?php if (!empty($pedido['pagamento_obs'])): ?>
      <hr>
      <div class="small text-muted">
        <strong>Visualização:</strong><br>
        <?= nl2br(htmlspecialchars($pedido['pagamento_obs'])) ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>



<div class="card mb-4">
  <div class="card-header bg-white d-flex align-items-center justify-content-between">
    <h5 class="mb-0">Agendar retirada (opcional)</h5>
    <?php if (!empty($_GET['ok'])): ?>
      <span class="badge bg-success">Salvo</span>
    <?php endif; ?>
  </div>
  <div class="card-body">
   
    <?php if ($isZap): ?>
      <form method="post" class="row g-3">
        <input type="hidden" name="acao" value="salvar_retirada">
        <input type="hidden" name="id" value="<?= (int)$pedido['id'] ?>">
        <input type="hidden" name="tipo_venda" value="<?= htmlspecialchars($tipo_venda) ?>">


        <div class="col-md-4">
          <label class="form-label">Dia da retirada</label>
          <input type="date" name="retirada_dia" class="form-control"
                 value="<?= htmlspecialchars($pedido['retirada_dia'] ?? '') ?>">
        </div>

        <div class="col-md-3">
          <label class="form-label">Hora da retirada</label>
          <input type="time" name="retirada_hora" class="form-control"
                 value="<?= htmlspecialchars($pedido['retirada_hora'] ?? '') ?>">
        </div>

        <div class="col-md-5">
          <label class="form-label">Observação</label>
          <input type="text" name="retirada_obs" class="form-control"
                 placeholder="ex.: retirar no balcão / outra pessoa buscará"
                 value="<?= htmlspecialchars($pedido['retirada_obs'] ?? '') ?>">
        </div>

        <div class="col-12 d-flex gap-2">
          <button class="btn btn-purple" type="submit">
            <i class="fas fa-save me-2"></i>Salvar agendamento
          </button>
          <button type="button" class="btn btn-outline-secondary"
                  onclick="document.querySelector('[name=retirada_dia]').value='';
                           document.querySelector('[name=retirada_hora]').value='';
                           document.querySelector('[name=retirada_obs]').value='';">
            Limpar
          </button>
        </div>

        <?php if (!empty($pedido['retirada_dia']) || !empty($pedido['retirada_hora']) || !empty($pedido['retirada_obs'])): ?>
        <div class="col-12">
          <div class="alert alert-info mt-2 mb-0">
            <i class="fas fa-info-circle me-2"></i>
            Agendado para
            <strong>
              <?= $pedido['retirada_dia'] ? date('d/m/Y', strtotime($pedido['retirada_dia'])) : '—' ?>
              <?= $pedido['retirada_hora'] ? ' às '.substr($pedido['retirada_hora'],0,5) : '' ?>
            </strong>
            <?= $pedido['retirada_obs'] ? ' — '.htmlspecialchars($pedido['retirada_obs']) : '' ?>
          </div>
        </div>
        <?php endif; ?>
      </form>
    <?php else: ?>
      <div class="text-muted">Este pedido não é de retirada via WhatsApp.</div>
    <?php endif; ?>
  </div>
</div>


<!-- Modal Aprovar -->
<div class="modal fade" id="modalAprovar" tabindex="-1" aria-labelledby="modalAprovarLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalAprovarLabel">Confirmar Aprovação</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p>Deseja aprovar o pedido <strong>#<?php echo $pedido['id']; ?></strong>?</p>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
        <a href="pedido-aprovar.php?id=<?php echo $pedido['id']; ?>" class="btn btn-success">Confirmar</a>
      </div>
    </div>
  </div>
</div>

<!-- Modal Rejeitar -->
<div class="modal fade" id="modalRejeitar" tabindex="-1" aria-labelledby="modalRejeitarLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalRejeitarLabel">Confirmar Rejeição</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p>Deseja rejeitar o pedido <strong>#<?php echo $pedido['id']; ?></strong>?</p>
        <textarea id="motivoRejeicao" class="form-control" placeholder="Motivo (opcional)"></textarea>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button id="btnConfirmarRejeicao" class="btn btn-danger">Confirmar</button>
      </div>
    </div>
  </div>
</div>
<style>/* ===== Itens do pedido — Cards MOBILE ===== */
@media (max-width: 575.98px){
  .mitem-thumb{ width:72px; height:72px; border-radius:8px; overflow:hidden; background:#f8f9fa; }
  .mitem-thumb img{ width:72px; height:72px; object-fit:cover; border-radius:8px; }
  .mitem-noimg{ width:72px; height:72px; background:#f8f9fa; border-radius:8px; }

  .mitem-title{ font-size: .98rem; }

  .chip{
    display:inline-block;
    padding:.22rem .5rem;
    border-radius:999px;
    background:#f1f5f9;
    border:1px solid #e2e8f0;
    font-size:.75rem;
    line-height:1;
    white-space:nowrap;
  }

  .kv-label{ color:#6b7280; font-size:.8rem; margin-right:.25rem; }
  .kv-value{ font-weight:700; }
  .sep{ color:#cbd5e1; }

  /* evita overflow de textos longos */
  .mitem .text-truncate{ max-width:100%; }
}
</style>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>


<script>
document.addEventListener('DOMContentLoaded', function() {
    // Botão de rejeição
    document.getElementById('btnConfirmarRejeicao').addEventListener('click', function(){
        var motivo = encodeURIComponent(document.getElementById('motivoRejeicao').value);
        window.location.href = 'pedido-rejeitar.php?id=<?php echo $pedido['id']; ?>&motivo=' + motivo;
    });
    
    // Verificar se os links estão funcionando
    console.log('Link de aprovação: pedido-aprovar.php?id=<?php echo $pedido['id']; ?>');
    console.log('Link de rejeição será construído com JavaScript');
});
</script>

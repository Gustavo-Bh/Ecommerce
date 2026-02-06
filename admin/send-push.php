<?php
// /admin/send-push.php
declare(strict_types=1);

// Se estiver no Windows/XAMPP, aponte o OpenSSL uma vez:
if (!getenv('OPENSSL_CONF')) {
  // ajuste o caminho se estiver diferente no seu ambiente
  @putenv('OPENSSL_CONF=C:\xampp\apache\bin\openssl.cnf');
}

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../config/database.php';

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

/* ============================================================================
   CONFIG VAPID (mesmo par de chaves usado no pedido-aprovar)
   ============================================================================ */
$vapid = [
  'VAPID' => [
    'subject'    => 'mailto:suporte@seusite.com',
    'publicKey'  => 'BNHupN3ZWkX1pRbWmmFbHmKeJr_exfkirkUIJUi6Iq8XAVihBahsCwARFLDBt6xo5tlWUkvYDqrlhbobq_wHa6s',
    'privateKey' => '0Y2-ILas03bmUyAhxP7sbcqqnP8GbJFmYY5hURyjztM',
  ],
];

/* ============================================================================
   HELPERS
   ============================================================================ */

/** Formata número em BRL com vírgula e ponto. */
function brl($valor): string {
  return number_format((float)$valor, 2, ',', '.');
}

/** Lê params vindos via CLI (--chave=valor) e GET/POST, dando prioridade ao CLI. */
function readInput(): array {
  $cli = [];
  if (PHP_SAPI === 'cli') {
    // aceita: --tipo=saque --rev_nome=... --rev_codigo=... --valor=123.45 --url=...
    $cli = getopt('', ['tipo::','rev_nome::','rev_codigo::','valor::','url::','title::','body::']);
  }
  // web
  $web = $_POST + $_GET;

  // prioridade CLI > WEB
  return array_filter([
    'tipo'       => $cli['tipo']       ?? ($web['tipo']       ?? null),
    'rev_nome'   => $cli['rev_nome']   ?? ($web['rev_nome']   ?? null),
    'rev_codigo' => $cli['rev_codigo'] ?? ($web['rev_codigo'] ?? null),
    'valor'      => $cli['valor']      ?? ($web['valor']      ?? null),
    'url'        => $cli['url']        ?? ($web['url']        ?? null),
    'title'      => $cli['title']      ?? ($web['title']      ?? null),
    'body'       => $cli['body']       ?? ($web['body']       ?? null),
  ], static fn($v) => $v !== null && $v !== '');
}

/**
 * Monta o payload esperado pelo sw.js (title, body, icon, url).
 * - modo padrão: mantém seu "Aviso administrativo".
 * - tipo=saque: gera push "Solicitação de saque".
 */
function buildPayload(array $in): array {
  $tipo = strtolower((string)($in['tipo'] ?? ''));
  if ($tipo === 'saque') {
    $nome   = (string)($in['rev_nome']   ?? 'Revendedor');
    $codigo = (string)($in['rev_codigo'] ?? '');
    $valor  = $in['valor'] ?? null;

    $legendaCodigo = $codigo !== '' ? " (#{$codigo})" : '';
    $valorTxt = $valor !== null && $valor !== '' ? ' no valor de R$ ' . brl($valor) : '';

    return [
      'title' => 'Solicitação de saque',
      'body'  => "Saque solicitado por {$nome}{$legendaCodigo}{$valorTxt}.",
      'icon'  => '../icon-192.png',
      // ajuste a rota real do painel para revisão de saques pendentes
      'url'   => $in['url'] ?? './dashboard.php?aba=saques&status=pendente',
    ];
  }

  // fallback (mantém o comportamento que você já tinha)
  return [
    'title' => $in['title'] ?? 'Aviso administrativo',
    'body'  => $in['body']  ?? 'Há novos pedidos aguardando.',
    // caminhos relativos ao escopo /admin/
    'icon'  => '../icon-192.png',
    'url'   => $in['url']   ?? './pedidos.php',
  ];
}

/**
 * Envia o push para todos ADMINs ativos conforme suas tabelas.
 * - Tabela de inscrições: admin_push_subscriptions (endpoint, p256dh, auth, admin_id)
 * - Tabela de admins:     administradores (id, ativo)
 */
/**
 * Envia o push para todos ADMINs ativos.
 * Tenta JOIN com tabela de admins; se não achar nada, cai para consulta sem JOIN
 * (compatível com bancos onde não existe a coluna/valor "ativo" ou a tabela tem outro nome).
 */
function sendPushToAdmins(array $payload, WebPush $webPush, PDO $pdo): array {
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

  $out = ['total'=>0,'ok'=>0,'fail'=>0,'removed'=>0,'logs'=>[]];

  // 1) Candidatos de SQL (do mais restritivo ao mais permissivo)
  $candidatos = [
    // a) seu SQL original: exige tabela "administradores" e coluna "ativo=1"
    "
      SELECT s.endpoint, s.p256dh, s.auth
      FROM admin_push_subscriptions s
      JOIN administradores a ON a.id = s.admin_id
      WHERE a.ativo = 1
    ",
    // b) JOIN sem filtrar ativo (caso não exista coluna 'ativo' ou use outro nome)
    "
      SELECT s.endpoint, s.p256dh, s.auth
      FROM admin_push_subscriptions s
      JOIN administradores a ON a.id = s.admin_id
    ",
    // c) sem JOIN (mais compatível; usa as inscrições como verdade)
    "
      SELECT endpoint, p256dh, auth
      FROM admin_push_subscriptions
    ",
  ];

  $subs = [];
  foreach ($candidatos as $sql) {
    try {
      $tmp = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
      if (!empty($tmp)) { $subs = $tmp; break; }
    } catch (\Throwable $e) {
      // ignora erro de tabela/coluna inexistente e tenta o próximo
      $out['logs'][] = '[INFO] fallback SQL: ' . $e->getMessage();
    }
  }

  $out['total'] = count($subs);
  if ($out['total'] === 0) {
    $out['logs'][] = '[INFO] nenhuma inscrição encontrada (JOIN e sem JOIN)';
    return $out;
  }

  // 2) Enfileira e envia
  $opts = ['TTL' => 60, 'urgency' => 'normal'];
  $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

  foreach ($subs as $r) {
    $webPush->queueNotification(
      Subscription::create([
        'endpoint' => $r['endpoint'],
        'keys'     => ['p256dh' => $r['p256dh'], 'auth' => $r['auth']],
      ]),
      $json,
      $opts
    );
  }

  foreach ($webPush->flush() as $report) {
    $endpoint = (string)$report->getRequest()->getUri();
    if ($report->isSuccess()) {
      $out['ok']++;
      $out['logs'][] = "[OK]  $endpoint";
    } else {
      $out['fail']++;
      $reason = $report->getReason();
      $out['logs'][] = "[FAIL] $endpoint — $reason";
      if (strpos($reason, '404') !== false || strpos($reason, '410') !== false) {
        $del = $pdo->prepare('DELETE FROM admin_push_subscriptions WHERE endpoint=?');
        $del->execute([$endpoint]);
        $out['removed']++;
      }
    }
  }

  return $out;
}


/* ============================================================================
   MODO "SCRIPT" (executado diretamente) — mantém compatibilidade e adiciona saque
   ============================================================================ */
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
  $in = readInput();
  $payload = buildPayload($in);

  echo 'Payload: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . PHP_EOL;

  $webPush = new WebPush($vapid);
  $result = sendPushToAdmins($payload, $webPush, $pdo);

  echo 'Inscrições ativas: ' . $result['total'] . PHP_EOL;
  foreach ($result['logs'] as $line) echo $line . PHP_EOL;
  if ($result['removed'] > 0) echo "Removidos {$result['removed']} endpoints inválidos." . PHP_EOL;
  echo "OK" . PHP_EOL;
}

/* ============================================================================
   NOTAS DE USO NO FLUXO DE SAQUE
   ============================================================================

   1) Após o INSERT do saque (status=PENDENTE), você pode disparar o push de 3 jeitos:

   (a) CLI (útil pra testar rapidamente)
       php admin/send-push.php --tipo=saque --rev_nome="Maria Silva" --rev_codigo=R123 --valor=150.75

   (b) HTTP (se quiser chamar via curl/file_get_contents):
       GET /admin/send-push.php?tipo=saque&rev_nome=Maria%20Silva&rev_codigo=R123&valor=150.75

   (c) Include no próprio PHP:
       require __DIR__ . '/admin/send-push.php';
       $webPush = new WebPush($vapid); // $vapid já está neste arquivo
       $payload = buildPayload([
         'tipo'       => 'saque',
         'rev_nome'   => $revendedorNome,
         'rev_codigo' => $revendedorCodigo,
         'valor'      => $valorSolicitado,
         // opcional: 'url' => './dashboard.php?aba=saques&status=pendente'
       ]);
       $result = sendPushToAdmins($payload, $webPush, $pdo);

   2) O sw.js espera exatamente: { title, body, icon, url }.
      Este script sempre envia nesse formato.

   3) Se em ambiente local aparecer "Unable to create the local key",
      é problema de OpenSSL/libsodium. No servidor onde o "pedido-aprovar"
      já funciona, reutilize a mesma stack.

---------------------------------------------------------------------------- */

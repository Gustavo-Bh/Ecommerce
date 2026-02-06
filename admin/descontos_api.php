<?php
// admin/descontos_api.php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/auth.php';


verificarAutenticacao(); // garanta que só admins usem

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];
$acao   = $_GET['acao'] ?? $_POST['acao'] ?? '';

function json_fail(string $msg, int $code=400) {
  http_response_code($code);
  echo json_encode(['ok'=>false,'msg'=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
}
function json_ok($data) {
  echo json_encode(['ok'=>true,'data'=>$data], JSON_UNESCAPED_UNICODE);
  exit;
}

/** Normaliza datas (HTML datetime-local -> Y-m-d H:i:s) */
function norm_dt(?string $s): ?string {
  if (!$s) return null;
  $s = trim($s);
  $s = str_replace('T',' ', $s);
  return preg_match('/^\d{4}-\d{2}-\d{2}\s\d{2}:\d{2}(:\d{2})?$/', $s)
    ? (strlen($s) === 16 ? $s.':00' : $s)
    : null;
}

/* LISTAR */
if ($acao === 'listar' && $method === 'GET') {
  $sql = "SELECT id, nome, percentual, data_inicio, data_fim,
                 (NOW() BETWEEN data_inicio AND data_fim) AS ativo,
                 criado_em, atualizado_em
            FROM descontos
        ORDER BY (NOW() BETWEEN data_inicio AND data_fim) DESC, data_inicio DESC";
  $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
  json_ok($rows);
}

/* CRIAR */
if ($acao === 'criar' && $method === 'POST') {
  $nome   = trim($_POST['nome'] ?? '');
  $pct    = (float)($_POST['percentual'] ?? 0);
  $ini    = norm_dt($_POST['data_inicio'] ?? '') ?? '';
  $fim    = norm_dt($_POST['data_fim'] ?? '') ?? '';

  if ($nome === '' || $pct < 0 || $pct > 100 || !$ini || !$fim) {
    json_fail('Preencha nome, percentual (0-100), data início e data fim válidos.');
  }
  if (strtotime($ini) >= strtotime($fim)) {
    json_fail('A data de início deve ser anterior à data de fim.');
  }

  $st = $pdo->prepare("INSERT INTO descontos (nome, percentual, data_inicio, data_fim) VALUES (?,?,?,?)");
  $st->execute([$nome, $pct, $ini, $fim]);
  json_ok(['id' => (int)$pdo->lastInsertId()]);
}

/* ATUALIZAR */
if ($acao === 'atualizar' && $method === 'POST') {
  $id  = (int)($_POST['id'] ?? 0);
  if ($id <= 0) json_fail('ID inválido.');

  $nome = trim($_POST['nome'] ?? '');
  $pct  = (float)($_POST['percentual'] ?? -1);
  $ini  = norm_dt($_POST['data_inicio'] ?? '');
  $fim  = norm_dt($_POST['data_fim'] ?? '');

  if ($nome === '' || $pct < 0 || $pct > 100 || !$ini || !$fim) {
    json_fail('Preencha nome, percentual (0-100), data início e data fim válidos.');
  }
  if (strtotime($ini) >= strtotime($fim)) {
    json_fail('A data de início deve ser anterior à data de fim.');
  }

  $st = $pdo->prepare("UPDATE descontos
                          SET nome=?, percentual=?, data_inicio=?, data_fim=?
                        WHERE id=?");
  $st->execute([$nome, $pct, $ini, $fim, $id]);
  json_ok(true);
}

/* EXCLUIR */
if ($acao === 'excluir' && $method === 'POST') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) json_fail('ID inválido.');
  $pdo->prepare("DELETE FROM descontos WHERE id=?")->execute([$id]);
  json_ok(true);
}

json_fail('Ação não suportada.', 405);

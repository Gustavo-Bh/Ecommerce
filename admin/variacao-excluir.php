<?php
declare(strict_types=1);

require_once '../config/database.php';
require_once 'includes/auth.php';
verificarAutenticacao();

function json_out(int $status, array $payload = []): never {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($payload, JSON_UNESCAPED_UNICODE);
  exit;
}
function go(string $to): never {
  $base = basename(parse_url($to, PHP_URL_PATH));
  if (!in_array($base, ['estoque.php','produtos.php'], true)) $to = 'estoque.php';
  header('Location: ' . $to);
  exit;
}

$isAjax = (isset($_POST['ajax']) && $_POST['ajax'] === '1') ||
          (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  if ($isAjax) json_out(405, ['ok'=>false,'msg'=>'Método não permitido']);
  go('estoque.php?erro=metodo');
}

$modId  = filter_input(INPUT_POST, 'mod_id', FILTER_VALIDATE_INT);
$prodId = filter_input(INPUT_POST, 'produto_id', FILTER_VALIDATE_INT);
$next   = $_POST['next'] ?? 'estoque.php';

if (!$modId) {
  if ($isAjax) json_out(400, ['ok'=>false,'msg'=>'ID da variação inválido']);
  go($next . (str_contains($next,'?') ? '&' : '?') . 'erro=variacao_id');
}

try {
  // segurança leve: se vier produto_id, garanta que a variação é dele
  if ($prodId) {
    $chk = $pdo->prepare('SELECT id FROM produto_modificacoes WHERE id = :mid AND produto_id = :pid LIMIT 1');
    $chk->execute([':mid'=>$modId, ':pid'=>$prodId]);
    if (!$chk->fetchColumn()) {
      if ($isAjax) json_out(404, ['ok'=>false,'msg'=>'Variação não pertence ao produto']);
      go($next . (str_contains($next,'?') ? '&' : '?') . 'erro=variacao_nao_encontrada');
    }
  }

  $del = $pdo->prepare('DELETE FROM produto_modificacoes WHERE id = :mid LIMIT 1');
  $del->execute([':mid' => $modId]);

  if ($del->rowCount() > 0) {
    if ($isAjax) json_out(200, ['ok'=>true,'action'=>'deleted']);
    go($next . (str_contains($next,'?') ? '&' : '?') . 'sucesso=variacao_excluida');
  }

  // nada apagado
  if ($isAjax) json_out(404, ['ok'=>false,'msg'=>'Variação não encontrada']);
  go($next . (str_contains($next,'?') ? '&' : '?') . 'erro=variacao_nao_encontrada');

} catch (Throwable $e) {
  $code = (int)($e instanceof PDOException ? ($e->errorInfo[1] ?? 0) : 0);

  if ($code === 1451) {
    // chave estrangeira: arquiva
    $upd = $pdo->prepare('UPDATE produto_modificacoes SET ativo = 0 WHERE id = :mid LIMIT 1');
    $upd->execute([':mid' => $modId]);

    if ($upd->rowCount() > 0) {
      if ($isAjax) json_out(200, ['ok'=>true,'action'=>'archived']);
      go($next . (str_contains($next,'?') ? '&' : '?') . 'sucesso=variacao_arquivada');
    }

    if ($isAjax) json_out(500, ['ok'=>false,'msg'=>'Não foi possível arquivar']);
    go($next . (str_contains($next,'?') ? '&' : '?') . 'erro=variacao_nao_arquivada');
  }

  // log opcional: error_log($e->getMessage());
  if ($isAjax) json_out(500, ['ok'=>false,'msg'=>'Erro ao excluir']);
  go($next . (str_contains($next,'?') ? '&' : '?') . 'erro=variacao_excluir');
}

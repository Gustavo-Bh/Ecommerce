<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
if (function_exists('iniciarSessao')) iniciarSessao();

// Cabeçalhos padrões de JSON e no-cache
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

try {
  /** @var PDO $pdo */
  $sql = "
    SELECT COALESCE(SUM(vc.valor_venda), 0) AS total
    FROM vendas_cupom vc
    WHERE vc.status IN ('APROVADA','APROVADO','approved')
  ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute();
  $row = $stmt->fetch(PDO::FETCH_ASSOC);
  $total = (float)($row['total'] ?? 0.0);

  echo json_encode(['ok' => true, 'total' => $total], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode([
    'ok' => false,
    'error' => 'db_error',
    'message' => $e->getMessage(),
  ], JSON_UNESCAPED_UNICODE);
}

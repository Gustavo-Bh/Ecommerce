<?php
require_once '../config/database.php';
require_once 'includes/auth.php';

// Verificar autenticação
verificarAutenticacao();

/* ===== Sanitização e roteamento ===== */
// ID pode vir como "R123" → fica só números
$idRaw = $_GET['id'] ?? '';
$pedido_id = (int)preg_replace('/\D+/', '', (string)$idRaw);

// Tipo (origem da venda)
$tipo = strtolower(trim($_GET['tipo'] ?? ''));
$tipo = ($tipo === 'cupom') ? 'cupom' : 'semcupom';

// Motivo (opcional)
$motivo = isset($_GET['motivo']) ? trim((string)$_GET['motivo']) : '';

// Validação final do ID
if ($pedido_id <= 0) {
  header('Location: pedidos.php?erro=' . urlencode('ID inválido'));
  exit;
}

// Escolhe tabela pela origem
$tabela = ($tipo === 'cupom') ? 'vendas_cupom' : 'vendas_semcupon';

try {
  $pdo->beginTransaction();

  // 1) Garante que o pedido existe e está "pendente" na TABELA CERTA
  $stmt = $pdo->prepare("SELECT id FROM {$tabela} WHERE id = :id AND status = 'pendente' LIMIT 1");
  $stmt->execute([':id' => $pedido_id]);
  if (!$stmt->fetchColumn()) {
    throw new Exception('Pedido não encontrado ou não está pendente.');
  }

  // 2) Atualiza status (e motivo, quando sem cupom)
  if ($tipo === 'semcupom') {
    // anexa o motivo em pagamento_obs (campo já usado no seu painel)
    $stmt = $pdo->prepare("
      UPDATE {$tabela}
         SET status = 'rejeitado',
             pagamento_obs = CONCAT(
               COALESCE(pagamento_obs, ''),
               CASE WHEN :motivo <> '' 
                    THEN CONCAT(IF(COALESCE(pagamento_obs,'')<>'','\n',''), 'Rejeição: ', :motivo)
                    ELSE ''
               END
             )
       WHERE id = :id
    ");
    $stmt->execute([':motivo' => $motivo, ':id' => $pedido_id]);
  } else {
    // cupom: muda status; se quiser guardar motivo também, crie/ajuste o campo correspondente
    $stmt = $pdo->prepare("UPDATE {$tabela} SET status = 'rejeitado' WHERE id = :id");
    $stmt->execute([':id' => $pedido_id]);
  }

  $pdo->commit();

} catch (Exception $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  error_log("Erro na rejeição do pedido #{$pedido_id} ({$tipo}): " . $e->getMessage());
  $where = (
    isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'pedido-detalhes.php') !== false
  )
    ? "pedido-detalhes.php?tipo={$tipo}&id={$pedido_id}&erro=" . urlencode($e->getMessage())
    : "pedidos.php?erro=" . urlencode($e->getMessage());
  header("Location: {$where}");
  exit;
}

/* ===== Log ===== */
try {
  $admin_id = (int)($_SESSION['admin_id'] ?? 0);
  $detalhesLog = "Rejeição de pedido #" . (($tipo === 'cupom') ? "R" : "") . $pedido_id;
  if ($motivo !== '') $detalhesLog .= " - Motivo: {$motivo}";

  $tabelaLog = ($tipo === 'cupom') ? 'Vendas_Cupom' : 'Vendas_SemCupon';
  $stmt = $pdo->prepare("
    INSERT INTO Logs (admin_id, acao, tabela_afetada, registro_id, detalhes)
    VALUES (:admin, 'rejeição', :tabela, :reg, :det)
  ");
  $stmt->execute([
    ':admin'  => $admin_id,
    ':tabela' => $tabelaLog,
    ':reg'    => $pedido_id,
    ':det'    => $detalhesLog,
  ]);
} catch (Exception $logEx) {
  error_log("Erro ao gravar log da rejeição do pedido #{$pedido_id}: " . $logEx->getMessage());
}

/* ===== Redirect de sucesso ===== */
$redirect = (
  isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'pedido-detalhes.php') !== false
)
  ? "pedido-detalhes.php?tipo={$tipo}&id={$pedido_id}&sucesso=rejeitado"
  : "pedidos.php?sucesso=rejeitado";

header("Location: {$redirect}");
exit;

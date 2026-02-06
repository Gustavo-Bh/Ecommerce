<?php
declare(strict_types=1);

// Raiz do projeto: C:\xampp\htdocs\LoginAmorAmora
// (dirname(__DIR__) sobe de /admin para a raiz)
$APP_ROOT = dirname(__DIR__);

// DB
require_once $APP_ROOT . '/config/database.php';

// Parâmetros
$saque_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$cupom_id = isset($_GET['cupom_id']) ? (int)$_GET['cupom_id'] : 0;

if ($saque_id <= 0 || $cupom_id <= 0) {
  header('Location: cupom-vendas.php?id=' . $cupom_id . '&erro=parametros');
  exit;
}

// Busca saque
$stmt = $pdo->prepare("SELECT id, status, comprovante_pdf FROM Saques WHERE id = :id");
$stmt->execute([':id' => $saque_id]);
$saque = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$saque) {
  header('Location: cupom-vendas.php?id=' . $cupom_id . '&erro=saque_inexistente');
  exit;
}

// Só permite anexar se estiver aprovado
if ($saque['status'] !== 'aprovado') {
  header('Location: cupom-vendas.php?id=' . $cupom_id . '&erro=status_invalido');
  exit;
}

// Checa upload
if (!isset($_FILES['comprovante']) || $_FILES['comprovante']['error'] !== UPLOAD_ERR_OK) {
  header('Location: cupom-vendas.php?id=' . $cupom_id . '&erro=upload');
  exit;
}

$file = $_FILES['comprovante'];

// Validação
$maxBytes = 5 * 1024 * 1024; // 5MB
if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
  header('Location: cupom-vendas.php?id=' . $cupom_id . '&erro=tamanho');
  exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($file['tmp_name']);
$ext   = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if ($mime !== 'application/pdf' || $ext !== 'pdf') {
  header('Location: cupom-vendas.php?id=' . $cupom_id . '&erro=tipo');
  exit;
}

// Caminhos de upload
// FÍSICO (no disco)
$uploadDirFs  = $APP_ROOT . '/uploads/saques';
// URL pública (ajuste se sua app estiver em outra pasta)
$basePublic   = '/amoramora';
$uploadDirUrl = $basePublic . '/uploads/saques';

// Garante a pasta
if (!is_dir($uploadDirFs)) {
  @mkdir($uploadDirFs, 0775, true);
}

// Nome do arquivo
$rand  = bin2hex(random_bytes(4));
$fname = 'saque_' . $saque_id . '_' . date('Ymd_His') . '_' . $rand . '.pdf';

$destFs  = $uploadDirFs . '/' . $fname;
$destUrl = $uploadDirUrl . '/' . $fname;

// Salva
if (!move_uploaded_file($file['tmp_name'], $destFs)) {
  header('Location: cupom-vendas.php?id=' . $cupom_id . '&erro=gravar');
  exit;
}

// Remove anterior (se houver)
if (!empty($saque['comprovante_pdf'])) {
  // Converte URL pública para caminho físico:
  // Ex.: /LoginAmorAmora/uploads/saques/xxx.pdf -> $APP_ROOT . '/uploads/saques/xxx.pdf'
  $oldUrl = $saque['comprovante_pdf'];
  if (strpos($oldUrl, $basePublic . '/') === 0) {
    $rel   = substr($oldUrl, strlen($basePublic)); // ex.: /uploads/saques/xxx.pdf
    $oldFs = $APP_ROOT . $rel;
    if (is_file($oldFs)) { @unlink($oldFs); }
  }
}

// Atualiza BD
$stmt = $pdo->prepare("UPDATE Saques SET comprovante_pdf = :pdf, comprovante_pdf_at = NOW() WHERE id = :id");
$stmt->execute([':pdf' => $destUrl, ':id' => $saque_id]);

header('Location: cupom-vendas.php?id=' . $cupom_id . '&sucesso_comprovante=1');
exit;

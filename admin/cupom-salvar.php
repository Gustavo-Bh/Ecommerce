<?php
declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

// Ajuste os caminhos conforme a estrutura do seu projeto.
// Se o seu cupons.php usa "require_once 'includes/header.php';",
// normalmente o caminho do DB e do auth aqui é SEM "../".
require_once '../config/database.php';
require_once 'includes/auth.php';
verificarAutenticacao();

// Aceita só POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  header('Location: cupons.php?erro=Metodo+nao+permitido');
  exit;
}

$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// ---------- INPUTS ----------
$id            = (int)($_POST['id'] ?? 0);
$codigo        = strtoupper(trim($_POST['codigo'] ?? ''));
$nome_do_dono  = trim($_POST['nome_do_dono'] ?? ($_POST['nome'] ?? ''));
$nome_user     = trim($_POST['nome_user'] ?? '');
$senha_plain   = trim($_POST['senha'] ?? '');
$whatsapp      = preg_replace('/\D+/', '', $_POST['whatsapp'] ?? '');

// Valor do desconto (%) — se não vier, assume 0
$valor = (string)($_POST['valor'] ?? '0');
$valor = (float)str_replace(',', '.', $valor);

// Data: aceita vazio -> NULL, ou "YYYY-MM-DD"
$data_validade = trim($_POST['data_validade'] ?? '');
$data_validade = $data_validade !== '' ? substr($data_validade, 0, 10) : null;

// Campos opcionais
$descricao = trim($_POST['descricao'] ?? '');
$ativo     = isset($_POST['ativo']) ? 1 : 0;

// ---------- VALIDAÇÕES ----------
if ($codigo === '' || $nome_do_dono === '' || $nome_user === '') {
  // Mantenho na mesma página de form/lista que você já usa
  header('Location: cupons.php?erro=Preencha+codigo,+nome+do+revendedor+e+usuario');
  exit;
}

// ---------- Unicidade do código ----------
$st = $pdo->prepare('SELECT id FROM cupons WHERE codigo = :c AND id <> :id');
$st->execute([':c' => $codigo, ':id' => $id]);
if ($st->fetch()) {
  header('Location: cupons.php?erro=Codigo+ja+existe');
  exit;
}

// ---------- SQL (INSERT/UPDATE) ----------
// Observação importante sobre a coluna "tipo":
// - Se sua tabela tem "tipo" (e ela representa o papel/conta, ex.: "revendedor"),
//   definimos explicitamente como 'revendedor' em ambos os casos.
// - Se sua tabela NÃO tem essa coluna, remova "tipo = :tipo" do UPDATE e a coluna/param do INSERT.

if ($id > 0) {
  // UPDATE — só altera a senha se vier preenchida
  $sql = 'UPDATE cupons SET
            codigo        = :codigo,
            nome_do_dono  = :nome_do_dono,
            nome_user     = :nome_user,' .
            ($senha_plain !== '' ? 'senha = :senha,' : '') . '
            whatsapp      = :whatsapp,
            valor         = :valor,
            descricao     = :descricao,
            data_validade = :data_validade,
            ativo         = :ativo
          WHERE id = :id';
} else {
  // INSERT — senha obrigatória no cadastro novo
  if ($senha_plain === '') {
    header('Location: cupons.php?erro=Informe+a+senha+do+revendedor');
    exit;
  }
  // Inclua ", tipo" abaixo se sua tabela tiver essa coluna
  $sql = 'INSERT INTO cupons
            (codigo, nome_do_dono, nome_user, senha, whatsapp, valor, descricao, data_validade, ativo)
          VALUES
            (:codigo,:nome_do_dono,:nome_user,:senha,:whatsapp,:valor,:descricao,:data_validade,:ativo)';
}

try {
  $pdo->beginTransaction();

  $st2 = $pdo->prepare($sql);
  $st2->bindValue(':codigo',        $codigo);
  $st2->bindValue(':nome_do_dono',  $nome_do_dono);
  $st2->bindValue(':nome_user',     $nome_user);

  if (strpos($sql, ':senha') !== false) {
    $st2->bindValue(':senha', password_hash($senha_plain, PASSWORD_DEFAULT));
  }

  $st2->bindValue(':whatsapp',      $whatsapp);
  $st2->bindValue(':valor',         $valor);
  $st2->bindValue(':descricao',     $descricao !== '' ? $descricao : null, $descricao !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
  $st2->bindValue(':data_validade', $data_validade, $data_validade === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
  $st2->bindValue(':ativo',         $ativo, PDO::PARAM_INT);

  if ($id > 0) {
    $st2->bindValue(':id', $id, PDO::PARAM_INT);
  }

  $st2->execute();

  if ($id === 0) {
    $id = (int)$pdo->lastInsertId();
  }

  $pdo->commit();

  header('Location: cupons.php?sucesso=Cupom+salvo');
  exit;

} catch (Throwable $e) {
  if ($pdo->inTransaction()) {
    $pdo->rollBack();
  }
  // Deixe um log interno se quiser:
  // error_log('[cupon-salvar] '.$e->getMessage());
  header('Location: cupons.php?erro=Falha+ao+salvar');
  exit;
}

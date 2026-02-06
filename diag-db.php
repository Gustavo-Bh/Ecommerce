<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/includes/config/database.php'; // mesmo require que você usa

echo "<pre>";
echo "Arquivo database carregado de: " . __DIR__ . "/includes/config/database.php\n";

// Quem sou eu no MySQL?
try {
  $user = $pdo->query('SELECT USER() AS u')->fetch()['u'] ?? '(desconhecido)';
  echo "MySQL USER(): $user\n";
  $pdo->query('SELECT 1')->fetchColumn();
  echo "Conexão OK\n";
} catch (Throwable $e) {
  echo "Falha ao conectar: " . $e->getMessage() . "\n";
}
echo "</pre>";

<?php
// Configurações de conexão com o banco de dados
$host = 'localhost';
$dbname = 'u566100020_amoramora';
$username = 'u566100020_roott';
$password = 'Romulo@130948A';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    
    // Configurar o fuso horário do PHP para o Brasil
    date_default_timezone_set('America/Sao_Paulo');
    
    // Configurar o fuso horário da sessão MySQL para o Brasil
    $pdo->exec("SET time_zone = '-03:00'");
} catch(PDOException $e) {
    die("Erro na conexão com o banco de dados: " . $e->getMessage());
}
?>
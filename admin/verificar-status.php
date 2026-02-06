<?php
require_once '../config/database.php';

echo "<h1>Verificação de Status de Login</h1>";

// Verificar sessão
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

echo "<h2>Status da Sessão</h2>";
echo "<p>Session ID: " . session_id() . "</p>";

// Verificar variáveis de sessão
echo "<h2>Variáveis de Sessão</h2>";
echo "<pre>";
print_r($_SESSION);
echo "</pre>";

// Verificar usuário admin
echo "<h2>Usuário Admin</h2>";
try {
    $stmt = $pdo->prepare("SELECT id, usuario, nome, senha, ativo FROM Administradores WHERE usuario = 'admin'");
    $stmt->execute();
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($admin) {
        echo "<p>ID: " . $admin['id'] . "</p>";
        echo "<p>Usuário: " . $admin['usuario'] . "</p>";
        echo "<p>Nome: " . $admin['nome'] . "</p>";
        echo "<p>Hash da Senha: " . $admin['senha'] . "</p>";
        echo "<p>Ativo: " . ($admin['ativo'] ? 'Sim' : 'Não') . "</p>";
        
        // Testar senha
        $senha = '123';
        echo "<p>Verificação da senha '123': " . (password_verify($senha, $admin['senha']) ? 'Correta' : 'Incorreta') . "</p>";
    } else {
        echo "<p>Usuário admin não encontrado.</p>";
    }
} catch (PDOException $e) {
    echo "<p>Erro ao verificar usuário admin: " . $e->getMessage() . "</p>";
}

// Verificar tabelas
echo "<h2>Tabelas do Banco de Dados</h2>";
try {
    $stmt = $pdo->query("SHOW TABLES");
    $tabelas = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "<ul>";
    foreach ($tabelas as $tabela) {
        echo "<li>" . $tabela . "</li>";
    }
    echo "</ul>";
} catch (PDOException $e) {
    echo "<p>Erro ao listar tabelas: " . $e->getMessage() . "</p>";
}

// Links úteis
echo "<h2>Links Úteis</h2>";
echo "<ul>";
echo "<li><a href='criar-admin-novo.php'>Criar/Atualizar Usuário Admin</a></li>";
echo "<li><a href='../area-restrita.php'>Página de Login</a></li>";
echo "<li><a href='index.php'>Admin Login</a></li>";
echo "<li><a href='../revendedor/index.php'>Revendedor Login</a></li>";
echo "</ul>";
?>

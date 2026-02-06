<?php
require_once '../config/database.php';

// Iniciar sessão
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Verificar se o formulário foi enviado
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usuario = isset($_POST['usuario']) ? trim($_POST['usuario']) : '';
    $senha = isset($_POST['senha']) ? $_POST['senha'] : '';
    
    // Log para depuração
    error_log("Tentativa de login revendedor: usuário=$usuario");
    
    // Tentar autenticar
    if (!empty($usuario) && !empty($senha)) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM cupons WHERE nome_user = :usuario AND ativo = 1");
            $stmt->bindParam(':usuario', $usuario, PDO::PARAM_STR);
            $stmt->execute();
            $revendedor = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($revendedor && password_verify($senha, $revendedor['senha'])) {
                // Login bem-sucedido
                $_SESSION['revendedor_logado'] = true;
                $_SESSION['revendedor_id'] = $revendedor['id'];
                $_SESSION['revendedor_nome'] = $revendedor['nome_do_dono'];
                $_SESSION['revendedor_codigo'] = $revendedor['codigo'];
                
                // Limpar qualquer sessão de admin
                unset($_SESSION['admin_logado']);
                unset($_SESSION['admin_id']);
                unset($_SESSION['admin_usuario']);
                unset($_SESSION['admin_nome']);
                
                // Log para depuração
                error_log("Login revendedor bem-sucedido: id={$revendedor['id']}, usuario={$revendedor['nome_user']}");
                
                // Redirecionar para o dashboard
                header('Location: dashboard.php');
                exit;
            } else {
                // Log para depuração
                if ($revendedor) {
                    error_log("Falha na verificação de senha revendedor: hash armazenado={$revendedor['senha']}");
                } else {
                    error_log("Usuário revendedor não encontrado ou inativo");
                }
                
                // Credenciais inválidas
                header('Location: ../area-restrita.php?erro=credenciais');
                exit;
            }
        } catch (PDOException $e) {
            // Erro de banco de dados
            error_log('Erro de login revendedor: ' . $e->getMessage());
            header('Location: ../area-restrita.php?erro=database&msg=' . urlencode($e->getMessage()));
            exit;
        }
    } else {
        // Campos vazios
        header('Location: ../area-restrita.php?erro=campos_vazios');
        exit;
    }
} else {
    // Se não for POST, redirecionar para a página de login
    header('Location: ../area-restrita.php');
    exit;
}
?>

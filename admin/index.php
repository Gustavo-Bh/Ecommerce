<?php
session_start();

// Verificar se já está logado
if (isset($_SESSION['admin_logado']) && $_SESSION['admin_logado'] === true) {
    header('Location: dashboard.php');
    exit;
}

// Verificar se há mensagem de erro
$erro = isset($_GET['erro']) ? $_GET['erro'] : '';
$mensagem_erro = '';

switch ($erro) {
    case 'credenciais':
        $mensagem_erro = 'Usuário ou senha incorretos. Por favor, verifique suas credenciais.';
        break;
    case 'sessao':
        $mensagem_erro = 'Sua sessão expirou. Por favor, faça login novamente.';
        break;
    case 'campos_vazios':
        $mensagem_erro = 'Por favor, preencha todos os campos.';
        break;
    case 'database':
        $msg = isset($_GET['msg']) ? $_GET['msg'] : '';
        $mensagem_erro = 'Erro no banco de dados. ' . $msg;
        break;
    default:
        $mensagem_erro = '';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AmoraAmora - Área Administrativa</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Montserrat:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --purple: #6a0dad;
            --light-purple: #9b59b6;
            --dark-purple: #4a0072;
            --gold: #d4af37;
            --black: #000000;
            --white: #ffffff;
        }

        body {
            font-family: 'Montserrat', sans-serif;
            background: linear-gradient(135deg, var(--dark-purple), var(--purple));
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .login-container {
            max-width: 400px;
            width: 100%;
            padding: 30px;
            background-color: var(--white);
            border-radius: 10px;
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
        }

        .login-logo {
            text-align: center;
            margin-bottom: 30px;
        }

        .login-logo h1 {
            font-family: 'Playfair Display', serif;
            font-weight: 700;
            font-size: 32px;
            margin-bottom: 5px;
        }

        .login-logo span {
            color: var(--purple);
        }

        .login-logo p {
            color: #777;
            font-size: 14px;
        }

        .form-label {
            font-weight: 500;
        }

        .form-control {
            padding: 12px;
            border-radius: 5px;
        }

        .form-control:focus {
            border-color: var(--purple);
            box-shadow: 0 0 0 0.25rem rgba(106, 13, 173, 0.25);
        }

        .btn-login {
            background-color: var(--purple);
            color: var(--white);
            border: none;
            padding: 12px;
            font-weight: 600;
            border-radius: 5px;
            width: 100%;
            transition: all 0.3s ease;
        }

        .btn-login:hover {
            background-color: var(--dark-purple);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(106, 13, 173, 0.3);
        }

        .back-to-site {
            text-align: center;
            margin-top: 20px;
        }

        .back-to-site a {
            color: var(--purple);
            text-decoration: none;
            font-size: 14px;
            transition: all 0.3s ease;
        }

        .back-to-site a:hover {
            color: var(--dark-purple);
            text-decoration: underline;
        }
        
        .help-links {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
        }
        
        .help-links a {
            color: var(--purple);
            text-decoration: none;
            margin: 0 10px;
        }
        
        .help-links a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-logo">
            <h1>Amora<span>Amora</span></h1>
            <p>Área Administrativa</p>
        </div>
        
        <?php if (!empty($mensagem_erro)): ?>
            <div class="alert alert-danger" role="alert">
                <?php echo $mensagem_erro; ?>
            </div>
        <?php endif; ?>
        
        <form action="login.php" method="post">
            <div class="mb-3">
                <label for="usuario" class="form-label">Usuário</label>
                <input type="text" class="form-control" id="usuario" name="usuario" value="admin" required>
            </div>
            <div class="mb-4">
                <label for="senha" class="form-label">Senha</label>
                <input type="password" class="form-control" id="senha" name="senha" value="admin123" required>
            </div>
            <button type="submit" class="btn btn-login">Entrar</button>
        </form>
        
        <div class="back-to-site">
            <a href="../index.php"><i class="fas fa-arrow-left me-1"></i> Voltar para o site</a>
        </div>
        
       
    </div>
</body>
</html>


<!-- FIX COLOCAR UM LUGAR PARA VER DE FORMA MAIS FACIL QUANTIDADE DE ESTOQUE, QUANTIDADE DE VENDA -->
<!-- FIX retirar quilates e peso da criacao do anel -->
<!-- FIX ver vendas do revendedor >>> Criar um dashboard podendo filtrar vendas mensais, semanais, ultima venda e etc -->
 <!-- FIX SO CONSEGUIR SACAR O VALOR TOTAL DE SAQUE -->
 <!-- FIX SO CONSEGUIR SACAR O VALOR TOTAL DE SAQUE -->
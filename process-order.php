<?php
require_once 'config/database.php';
require_once 'includes/functions.php';
iniciarSessao();

// Verificar se é uma requisição AJAX
$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// Processar requisições POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Para requisições AJAX com JSON
    if ($is_ajax && strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false) {
        $json_data = json_decode(file_get_contents('php://input'), true);
        $acao = $json_data['acao'] ?? '';
    } else {
        // Para requisições de formulário normais
        $acao = $_POST['acao'] ?? '';
    }
    
    // Salvar informações de endereço
    if ($acao === 'salvar_endereco') {
        try {
            // Validar dados
            $nome = $_POST['nome'] ?? '';
            $telefone = $_POST['telefone'] ?? '';
            $cep = $_POST['cep'] ?? '';
            $rua = $_POST['rua'] ?? '';
            $numero = $_POST['numero'] ?? '';
            $complemento = $_POST['complemento'] ?? '';
            $bairro = $_POST['bairro'] ?? '';
            $cidade = $_POST['cidade'] ?? '';
            $estado = $_POST['estado'] ?? '';
            
            if (empty($nome) || empty($telefone) || empty($cep) || empty($rua) || empty($numero) || empty($bairro) || empty($cidade) || empty($estado)) {
                throw new Exception('Todos os campos obrigatórios devem ser preenchidos.');
            }
            
            // Salvar na sessão
            $_SESSION['endereco'] = [
                'nome' => $nome,
                'telefone' => $telefone,
                'cep' => $cep,
                'rua' => $rua,
                'numero' => $numero,
                'complemento' => $complemento,
                'bairro' => $bairro,
                'cidade' => $cidade,
                'estado' => $estado
            ];
            
            // Calcular frete se não estiver definido
            if (!isset($_SESSION['frete']) && !empty($cep)) {
                $cep_limpo = preg_replace('/[^0-9]/', '', $cep);
                try {
                    $valor_frete = calcularFrete($cep_limpo);
                    $_SESSION['frete'] = [
                        'cep' => $cep,
                        'valor' => $valor_frete
                    ];
                } catch (Exception $e) {
                    // Ignorar erro de frete, apenas logar
                    error_log('Erro ao calcular frete: ' . $e->getMessage());
                }
            }
            
            // Responder com sucesso
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true]);
                exit;
            } else {
                header('Location: carrinho.php');
                exit;
            }
        } catch (Exception $e) {
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                exit;
            } else {
                $_SESSION['erro'] = $e->getMessage();
                header('Location: carrinho.php');
                exit;
            }
        }
    }
    
    
    // Finalizar pedido
    else if ($acao === 'finalizar_pedido') {
        try {
            // Verificar se há itens no carrinho
            $itens_carrinho = obterItensCarrinho($pdo);
            if (empty($itens_carrinho)) {
                throw new Exception('Seu carrinho está vazio.');
            }
            
            // Verificar se o endereço foi informado
            if (!isset($_SESSION['endereco'])) {
                throw new Exception('Por favor, informe seu endereço de entrega.');
            }
            
            // Verificar se o frete foi calculado
            if (!isset($_SESSION['frete'])) {
                throw new Exception('Por favor, calcule o frete antes de finalizar a compra.');
            }
            
            // Salvar pedido no banco de dados
            $usou_cupom = isset($_SESSION['cupom']);
            $pedido_id = salvarPedido($pdo, $_SESSION['endereco'], $usou_cupom);
            
            // Gerar link para WhatsApp
            $mensagem = gerarMensagemCompletaWhatsApp($pdo, $_SESSION['endereco']);
            $whatsapp_link = "https://api.whatsapp.com/send?phone=5531999999999&text={$mensagem}";
            
            // Responder com sucesso
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true, 
                    'pedido_id' => $pedido_id,
                    'whatsapp_link' => $whatsapp_link
                ]);
                exit;
            } else {
                // Redirecionar para WhatsApp
                header("Location: {$whatsapp_link}");
                exit;
            }
        } catch (Exception $e) {
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
                exit;
            } else {
                $_SESSION['erro'] = $e->getMessage();
                header('Location: carrinho.php');
                exit;
            }
        }
    }
    
    // Limpar carrinho
    else if ($acao === 'limpar_carrinho') {
        // Limpar dados do carrinho na sessão
        unset($_SESSION['carrinho']);
        unset($_SESSION['cupom']);
        unset($_SESSION['frete']);
        unset($_SESSION['endereco']);
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        } else {
            header('Location: index.php');
            exit;
        }
    }
}

// Se chegou aqui, redirecionar para o carrinho
header('Location: carrinho.php');
exit;

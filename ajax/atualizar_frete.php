<?php
session_start();

// 🔄 Define o cabeçalho como JSON
header('Content-Type: application/json');

// Verifica se a requisição é POST e se o valor foi enviado corretamente
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Aqui o nome é "opcao_frete", porque é isso que o AJAX envia
    $valor = isset($_POST['opcao_frete']) ? floatval($_POST['opcao_frete']) : 0;
    
    if ($valor > 0) {
        // Atualiza a sessão com o valor do frete selecionado
        $_SESSION['frete']['valor'] = $valor;

        // 🔄 Resposta JSON de sucesso
        echo json_encode([
            'status' => 'sucesso',
            'mensagem' => 'Frete atualizado com sucesso.',
            'valor' => number_format($valor, 2, ',', '.')
        ]);
    } else {
        // 🔴 Resposta JSON de erro
        echo json_encode([
            'status' => 'erro',
            'mensagem' => 'Valor do frete inválido.'
        ]);
    }
} else {
    // 🔴 Resposta para método não permitido
    echo json_encode([
        'status' => 'erro',
        'mensagem' => 'Método não permitido.'
    ]);
}
?>

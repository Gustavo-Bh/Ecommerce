
<?php
session_start();
require_once('vendor/autoload.php');

// Coloque aqui o token gerado no ambiente (Sandbox ou Produção)
    $token = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpYXQiOjE3NDY2MjcxOTAsInN1YiI6IjRpRUw2RllLSlNVaEVhVzRsRlRPeUZEeDl2RTMifQ.OxrIHIRkxZNMJu-TpQTLvbUAmeMEnlacTFZ3udYi2LU';

header('Content-Type: application/json');

function returnError($message) {
    echo json_encode(['error' => $message]);
    exit;
}

echo "Valor do CEP via POST: " . ($_POST['cep_destino'] ?? 'Não encontrado') . "<br>";
echo "Valor do CEP via SESSION: " . ($_SESSION['endereco']['cep'] ?? 'Não encontrado') . "<br>";


// Tenta obter o CEP de destino via POST; se não existir, usa o endereço salvo na sessão
$cep_destino = $_POST['cep_destino'] ?? ($_SESSION['endereco']['cep'] ?? '');

if (empty($cep_destino)) {
    returnError('CEP de destino não fornecido');
}

$client = new \GuzzleHttp\Client();

try {
    // Defina a URL conforme o ambiente: Sandbox ou Produção
    //$apiUrl = 'https://sandbox.superfrete.com/api/v0/calculator';
    // Para produção, altere para:
    $apiUrl = 'https://api.superfrete.com/api/v0/calculator';

    // Exemplo de dados do pacote.
    // Se desejar, calcule de forma dinâmica com base nos itens do carrinho.
    $package = [
        'height' => 16,
        'width'  => 16,
        'length' => 16,
        'weight' => 0.3
    ];

    $response = $client->request('POST', $apiUrl, [
        'body' => json_encode([
            'from' => ['postal_code' => '31035580'], // CEP de origem (pode ser dinâmico, se necessário)
            'to'   => ['postal_code' => $cep_destino],
            'services' => '1,2,17',
            'options'  => [
                'own_hand'          => false,
                'receipt'           => false,
                'insurance_value'   => 0,
                'use_insurance_value' => false
            ],
            'package' => $package
        ]),
        'headers' => [
            'Authorization' => 'Bearer ' . $token,
            // Atualize o User-Agent com o nome, versão e e-mail de contato da sua aplicação
            'User-Agent'    => 'SeuApp/1.0 (seuemail@dominio.com)',
            'Accept'        => 'application/json',
            'Content-Type'  => 'application/json'
        ],
    ]);

    $body = $response->getBody()->getContents();
    $data = json_decode($body, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        returnError('Erro ao decodificar resposta da API: ' . json_last_error_msg());
    }

    echo $body;
} catch (\Exception $e) {
    returnError('Erro na requisição: ' . $e->getMessage());
}

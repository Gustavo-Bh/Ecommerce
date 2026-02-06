<?php
// includes/frete_superfrete.php
declare(strict_types=1);

/**
 * Monta pacote a partir do carrinho no formato interno (dimensions[]),
 * para depois ser convertido ao formato do /api/v0/calculator.
 *
 * $itens = [
 *   ['peso'=>0.3, 'largura'=>16, 'altura'=>4, 'comprimento'=>23, 'qtd'=>2],
 *   ...
 * ]
 */
function montarPacoteAPartirDoCarrinho(array $itens): array {
    $volumes = [];
    foreach ($itens as $item) {
        $qtd = max(1, (int)($item['qtd'] ?? 1));
        for ($i = 0; $i < $qtd; $i++) {
            $volumes[] = [
                'weight' => (float)($item['peso'] ?? 0.3),   // kg
                'width'  => (int)($item['largura'] ?? 16),   // cm
                'height' => (int)($item['altura'] ?? 4),     // cm
                'length' => (int)($item['comprimento'] ?? 23)// cm
            ];
        }
    }
    if (!$volumes) {
        $volumes[] = ['weight'=>0.3,'width'=>16,'height'=>4,'length'=>23];
    }
    return ['dimensions' => $volumes];
}

/**
 * Chama a API da SuperFrete (endpoint /api/v0/calculator) e retorna as opções de frete.
 * $servicos: string com IDs (ex.: "1,2,17")
 */
function superfrete_calcular(
    string $cep_origem,
    string $cep_destino,
    array  $package,
    ?string $servicos = '1,2,17',
    float  $valor_seguro = 0.0,
    ?array $products = null
): array {
    // 1) Token por variável de ambiente (não via parâmetro)
    $token = getenv('SUPERFRETE_TOKEN');
    if (!$token) {
        throw new RuntimeException('SUPERFRETE_TOKEN não configurado no ambiente.');
    }

    // 2) Base configurável (produção por padrão)
    $SF_BASE = getenv('SUPERFRETE_BASE') ?: 'https://api.superfrete.com';
    $url     = rtrim($SF_BASE, '/') . '/api/v0/calculator';

    // 3) Normaliza CEPs
    $cep_origem  = preg_replace('/\D/', '', $cep_origem) ?: '';
    $cep_destino = preg_replace('/\D/', '', $cep_destino) ?: '';
    if (strlen($cep_origem) < 8 || strlen($cep_destino) < 8) {
        throw new InvalidArgumentException('CEP de origem/destino inválido.');
    }

    // 4) Constrói payload: usa products se fornecido; senão, usa package (como você já fazia)
    $payload = [
        'from'     => ['postal_code' => $cep_origem],
        'to'       => ['postal_code' => $cep_destino],
        // Se $servicos vier vazio/null, não envia a chave (a API usa os habilitados no painel)
        'options'  => [
            'own_hand'            => false,
            'receipt'             => false,
            'insurance_value'     => $valor_seguro,
            'use_insurance_value' => $valor_seguro > 0,
        ],
    ];

    if ($servicos !== null && $servicos !== '') {
        $payload['services'] = $servicos;
    }

    if ($products && is_array($products) && count($products) > 0) {
        // Esperado: cada item com quantity, weight, width, height, length
        $payload['products'] = array_map(function($p) {
            return [
                'quantity' => (int)($p['quantity'] ?? $p['qtd'] ?? 1),
                'weight'   => (float)($p['weight'] ?? $p['peso'] ?? 0.3),
                'width'    => (int)($p['width']  ?? $p['largura'] ?? 16),
                'height'   => (int)($p['height'] ?? $p['altura']  ?? 4),
                'length'   => (int)($p['length'] ?? $p['comprimento'] ?? 23),
            ];
        }, $products);
    } else {
        // Usa seu formato package->dimensions[0] como antes
        $dim = $package['dimensions'][0] ?? ['height'=>4,'width'=>16,'length'=>23,'weight'=>0.3];
        $payload['package'] = [
            'height' => (int)($dim['height'] ?? 4),
            'width'  => (int)($dim['width']  ?? 16),
            'length' => (int)($dim['length'] ?? 23),
            'weight' => (float)($dim['weight'] ?? 0.3),
        ];
    }

    // 5) cURL
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $token,
            'Accept: application/json',
            'Content-Type: application/json',
            'Accept-Encoding: gzip', // permite resposta compactada
            'User-Agent: SeuApp/1.0 ([email protected])',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);

    $resp = curl_exec($ch);
    if ($resp === false) {
        $errno = curl_errno($ch);
        $err   = curl_error($ch);
        $info  = curl_getinfo($ch);
        curl_close($ch);
        throw new RuntimeException('Falha ao consultar SuperFrete: ['.$errno.'] '.$err.' | URL: '.($info['url'] ?? $url));
    }

    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    $data = json_decode($resp, true);
    if (!is_array($data)) {
        throw new RuntimeException('Resposta inválida da SuperFrete. body='.$resp);
    }
    if ($status >= 400) {
        // 6) Erro mais detalhado
        $msg = $data['error'] ?? $data['message'] ?? ('HTTP '.$status);
        throw new RuntimeException('SuperFrete erro '.$status.': '.$msg.' | body='.$resp);
    }
    return $data;
}
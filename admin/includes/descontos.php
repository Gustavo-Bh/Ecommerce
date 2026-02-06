<?php
declare(strict_types=1);

/** Maior desconto ativo + nome (para mostrar no catálogo/carrinho). */
function desconto_global_ativo_detalhe(PDO $pdo): array {
  $sql = "SELECT id, nome, percentual
            FROM descontos
           WHERE NOW() BETWEEN data_inicio AND data_fim
        ORDER BY percentual DESC
           LIMIT 1";
  $row = $pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: null;
  if (!$row) return ['id'=>0, 'nome'=>'', 'percentual'=>0.0];
  return [
    'id'         => (int)$row['id'],
    'nome'       => (string)$row['nome'],
    'percentual' => (float)$row['percentual'],
  ];
}

/** Percentual numérico puro (continua útil em vários pontos). */
function desconto_global_ativo(PDO $pdo): float {
  $d = desconto_global_ativo_detalhe($pdo);
  return (float)$d['percentual'];
}

/** Aplica desconto e retorna informações úteis. */
function aplicar_desconto(float $preco, float $pct): array {
  $pct = max(0.0, min(100.0, $pct));
  $valorDesc = ($preco * $pct) / 100.0;
  $precoFinal = max(0.0, $preco - $valorDesc);
  return [
    'preco_original' => $preco,
    'percentual'     => $pct,
    'valor_desconto' => $valorDesc,
    'preco_final'    => $precoFinal,
    'tem_desconto'   => $pct > 0.0
  ];
}

/** Para variação: usa preco_venda se existir, senão o do produto. */
function preco_com_desconto_para_item(?float $precoVaria, ?float $precoProduto, float $pct): array {
  $base = ($precoVaria !== null && $precoVaria > 0) ? $precoVaria : (float)$precoProduto;
  return aplicar_desconto($base, $pct);
}

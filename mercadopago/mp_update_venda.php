<?php
declare(strict_types=1);

function mp_apply_payment_to_sale(array $pay, PDO $pdo): void {
  // 1) localizar venda
  $venda_tipo = $pay['metadata']['venda_tipo'] ?? null;
  $venda_id   = (int)($pay['metadata']['venda_id'] ?? 0);

  if (!$venda_id) {
    $ext = (string)($pay['external_reference'] ?? '');
    if (preg_match('~^(cupom|semcupom):(\d+)$~', $ext, $m)) {
      $venda_tipo = $m[1];
      $venda_id   = (int)$m[2];
    }
  }

  if (!$venda_id) {
    if (function_exists('wh_log')) wh_log("APPLY: não consegui mapear venda (sem metadata e sem external_reference válido)");
    return;
  }

  if (!$venda_tipo) $venda_tipo = 'semcupom';

  // 2) salvar campos MP na venda
  if (function_exists('salvarCamposMP')) {
    salvarCamposMP($pdo, $venda_tipo, $venda_id, [
      'mp_payment_id'          => $pay['id'] ?? null,
      'payment_id'             => isset($pay['id']) ? (string)$pay['id'] : null,
      'mp_payment_method'      => $pay['payment_method_id'] ?? ($pay['payment_method']['id'] ?? 'pix'),
      'mp_payment_type'        => $pay['payment_type_id'] ?? null,
      'mp_installments'        => $pay['installments'] ?? null,
      'mp_status'              => $pay['status'] ?? null,
      'mp_status_detail'       => $pay['status_detail'] ?? null,
      'mp_net_received_amount' => $pay['transaction_details']['net_received_amount'] ?? null,
    ]);
  }

  // 3) atualizar status da venda
  $st  = (string)($pay['status'] ?? 'pending');
  $det = (string)($pay['status_detail'] ?? '');

  if (!function_exists('atualizarVenda')) {
    if (function_exists('wh_log')) wh_log("APPLY: atualizarVenda() não existe");
    return;
  }

  if ($st === 'approved') {
    atualizarVenda($pdo, $venda_tipo, $venda_id, 'aprovado');
  } elseif (in_array($st, ['rejected','cancelled','refunded','charged_back'], true)) {
    atualizarVenda($pdo, $venda_tipo, $venda_id, 'rejeitado', $det ?: $st);
  } else {
    // pending / in_process / authorized etc.
    atualizarVenda($pdo, $venda_tipo, $venda_id, 'pendente');
  }

  if (function_exists('wh_log')) wh_log("APPLY: venda={$venda_tipo}:{$venda_id} status_mp={$st}");
}

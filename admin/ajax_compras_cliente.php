<?php
require_once __DIR__ . '/../config/database.php';

// --------- INPUTS ----------
$id  = isset($_GET['id'])  ? (int)$_GET['id'] : 0;
$dia = isset($_GET['dia']) ? trim($_GET['dia']) : null;         // legado
$de  = isset($_GET['de'])  ? trim($_GET['de'])  : null;         // YYYY-MM-DD
$ate = isset($_GET['ate']) ? trim($_GET['ate']) : null;         // YYYY-MM-DD
$mes = isset($_GET['mes']) ? trim($_GET['mes']) : null;         // YYYY-MM
if ($id <= 0) exit('<p>Cliente inválido.</p>');

// --------- PERÍODO ($ini/$fim) ----------
$ini = $fim = null;
if ($de && $ate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate)) {
  if ($de > $ate) { [$de, $ate] = [$ate, $de]; }
  $ini = $de.' 00:00:00'; $fim = $ate.' 23:59:59';
} elseif ($mes && preg_match('/^\d{4}-\d{2}$/', $mes)) {
  [$y,$m] = array_map('intval', explode('-', $mes));
  $first = DateTime::createFromFormat('Y-m-d', sprintf('%04d-%02d-01',$y,$m))->setTime(0,0,0);
  $last  = (clone $first)->modify('last day of this month')->setTime(23,59,59);
  $ini = $first->format('Y-m-d H:i:s'); $fim = $last->format('Y-m-d H:i:s');
} elseif ($dia && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia)) {
  $ini = $dia.' 00:00:00'; $fim = $dia.' 23:59:59';
}

$wherePeriodo = '';
$params = [':id'=>$id, ':status'=>'aprovado']; // apenas aprovadas
if ($ini && $fim) { $wherePeriodo = ' AND v.data_venda BETWEEN :ini AND :fim '; $params[':ini']=$ini; $params[':fim']=$fim; }

// --------- BUSCAR VENDAS + CAMPOS DE FRETE E MP ----------
$sqlSem = "
  SELECT v.id, v.valor_venda, v.data_venda, v.status, 'sem' AS origem,
         v.frete_valor, v.frete_servico, v.mp_payment_id, v.mp_status
  FROM vendas_semcupon v
  WHERE v.user_id = :id AND v.status = :status {$wherePeriodo}
";
$sqlCom = "
  SELECT v.id, v.valor_venda, v.data_venda, v.status, 'com' AS origem,
         v.frete_valor, v.frete_servico, v.mp_payment_id, v.mp_status
  FROM vendas_cupom v
  WHERE v.user_id = :id AND v.status = :status {$wherePeriodo}
";
$sqlUnion = "SELECT * FROM ({$sqlSem} UNION ALL {$sqlCom}) t ORDER BY t.data_venda DESC";
$stmt = $pdo->prepare($sqlUnion);
$stmt->execute($params);
$vendas = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$vendas) {
  exit('<p class="text-muted">Nenhuma compra APROVADA encontrada para o filtro selecionado.</p>');
}

function brl($v){ return 'R$ '.number_format((float)$v, 2, ',', '.'); }

foreach ($vendas as $v) {
  $idVenda = (int)$v['id'];
  $origem  = $v['origem']; // 'sem' | 'com'

  // Detecta venda via Mercado Pago
  $isMP = !empty($v['mp_payment_id']) || !empty($v['mp_status']);

  echo "<div class='border rounded p-3 mb-3'>";

  echo "<h6 class='fw-bold mb-2'>Venda #{$idVenda} — "
     . htmlspecialchars(date('d/m/Y H:i', strtotime($v['data_venda']))) . "</h6>";

  echo "<div class='small mb-2'>"
     . "Status: <span class='badge bg-success'>Aprovado</span>"
     . ($isMP ? " <span class='badge bg-info ms-1'>Mercado Pago</span>" : "")
     . "</div>";

  // ---- Itens da venda (tabela certa) ----
  if ($origem === 'sem') {
    $sqlItens = "
      SELECT COALESCE(p.nome,'Produto deletado') AS nome,
             vsi.quantidade, vsi.preco_unitario
      FROM vendas_semcupon_itens vsi
      LEFT JOIN produtos p ON p.id = vsi.produto_id
      WHERE vsi.venda_semcupom_id = :idVenda
    ";
  } else {
    $sqlItens = "
      SELECT COALESCE(p.nome,'Produto deletado') AS nome,
             vci.quantidade, vci.preco_unitario
      FROM vendas_cupom_itens vci
      LEFT JOIN produtos p ON p.id = vci.produto_id
      WHERE vci.venda_cupom_id = :idVenda
    ";
  }
  $stmtItens = $pdo->prepare($sqlItens);
  $stmtItens->execute([':idVenda'=>$idVenda]);
  $itens = $stmtItens->fetchAll(PDO::FETCH_ASSOC);

  if ($itens) {
    echo "<table class='table table-sm align-middle mb-0'>";
    echo "<thead><tr><th>Produto</th><th class='text-center'>Qtd</th><th class='text-end'>Preço</th></tr></thead><tbody>";
    foreach ($itens as $item) {
      echo "<tr>";
      echo "<td>".htmlspecialchars($item['nome'])."</td>";
      echo "<td class='text-center'>".(int)$item['quantidade']."</td>";
      echo "<td class='text-end'>".brl($item['preco_unitario'])."</td>";
      echo "</tr>";
    }
    echo "</tbody></table>";
  } else {
    echo "<p class='text-muted mb-0'>Nenhum item encontrado nesta venda.</p>";
  }

  // ---- Totais: Subtotal (itens), Frete (se MP), Total ----
  $subtotal = (float)$v['valor_venda'];                 // soma dos itens
  $frete    = $isMP ? (float)$v['frete_valor'] : 0.0;   // só mostra e soma se for MP
  $total    = $subtotal + $frete;

  echo "<div class='mt-2'>";
  echo "  <div class='d-flex justify-content-between'><span class='fw-semibold'>Subtotal (itens)</span><span>".brl($subtotal)."</span></div>";
  if ($isMP) {
    $serv = $v['frete_servico'] ? " <span class='text-muted'>(".htmlspecialchars($v['frete_servico']).")</span>" : "";
    echo "  <div class='d-flex justify-content-between'><span class='fw-semibold'>Frete{$serv}</span><span>".brl($frete)."</span></div>";
    echo "  <hr class='my-1'>";
    echo "  <div class='d-flex justify-content-between'><span class='fw-bold'>Total</span><span class='fw-bold'>".brl($total)."</span></div>";
  } else {
    // para não-MP, mantém compatibilidade: total igual ao subtotal
    echo "  <hr class='my-1'>";
    echo "  <div class='d-flex justify-content-between'><span class='fw-bold'>Total</span><span class='fw-bold'>".brl($subtotal)."</span></div>";
  }
  echo "</div>";

  echo "</div>";
}

<?php require_once 'includes/header.php';
 ?>

<?php
// ====== PARÂMETROS DE CONTROLE (GET) ======
// dia:     YYYY-MM-DD
// semana:  YYYY-Www (HTML week), ex: 2025-W40
// mes:     YYYY-MM
$selDia    = isset($_GET['dia'])    ? $_GET['dia']    : null;
$selSemana = isset($_GET['semana']) ? $_GET['semana'] : null;
$selMes    = isset($_GET['mes'])    ? $_GET['mes']    : null;

// ====== FUNÇÕES DE INTERVALO ======
function rangeDia(string $ymd): array {
  $d = new DateTime($ymd);
  return [$d->format('Y-m-d 00:00:00'), $d->format('Y-m-d 23:59:59')];
}
function rangeSemanaFromIso(string $isoWeek): array {
  // $isoWeek = "YYYY-Www"
  // Converte para segunda-feira da semana ISO
  if (!preg_match('/^(\d{4})-W(\d{2})$/', $isoWeek, $m)) {
    // fallback: hoje
    $d = new DateTime('today');
    $y = (int)$d->format('o'); $w = (int)$d->format('W');
  } else {
    $y = (int)$m[1]; $w = (int)$m[2];
  }
  $monday = new DateTime();
  $monday->setISODate($y, $w, 1)->setTime(0,0,0);
  $sunday = clone $monday;
  $sunday->modify('sunday this week')->setTime(23,59,59);
  return [$monday->format('Y-m-d H:i:s'), $sunday->format('Y-m-d H:i:s'), $monday];
}
function rangeSemanaFromDia(string $ymd): array {
  $d = new DateTime($ymd);
  $monday = (clone $d)->modify('monday this week')->setTime(0,0,0);
  $sunday = (clone $d)->modify('sunday this week')->setTime(23,59,59);
  return [$monday->format('Y-m-d H:i:s'), $sunday->format('Y-m-d H:i:s'), $monday];
}
function rangeMes(string $ym): array {
  // $ym = "YYYY-MM"
  $first = DateTime::createFromFormat('Y-m-d', $ym.'-01')->setTime(0,0,0);
  $last  = (clone $first)->modify('last day of this month')->setTime(23,59,59);
  return [$first->format('Y-m-d H:i:s'), $last->format('Y-m-d H:i:s'), $first];
}

// ====== LÓGICA DE SINCRONIZAÇÃO ======
// Prioridades: dia > semana > mês. (Se dia vier, ele define semana e mês; se semana vier, define dia (segunda) e mês; se só mês vier, define dia = 1º do mês e semana equivalente.)
if ($selDia) {
  $diaRef = new DateTime($selDia);
} elseif ($selSemana) {
  if (preg_match('/^(\d{4})-W(\d{2})$/', $selSemana, $m)) {
    $diaRef = new DateTime();
    $diaRef->setISODate((int)$m[1], (int)$m[2], 1); // segunda da semana
  } else {
    $diaRef = new DateTime('today');
  }
} elseif ($selMes) {
  $diaRef = DateTime::createFromFormat('Y-m-d', $selMes.'-01');
} else {
  $diaRef = new DateTime('today');
}

// Valores sincronizados para exibir nos inputs
$uiDia    = $diaRef->format('Y-m-d');
$uiSemana = $diaRef->format('o-\WW'); // "YYYY-Www" compatível com <input type="week">
$uiMes    = $diaRef->format('Y-m');

// Intervalos finais (dia/semana/mês)
[$diaIni, $diaFim]           = rangeDia($uiDia);
[$semanaIni, $semanaFim]     = rangeSemanaFromDia($uiDia);
[$mesIni, $mesFim]           = rangeMes($uiMes);

// ====== FUNÇÃO: SOMAR BRUTO / CUSTO POR PERÍODO (apenas aprovadas) ======
function totaisPeriodo(PDO $pdo, string $ini, string $fim): array {
    // Bruto SEM cupom
    $sqlBrutoSem = "
        SELECT COALESCE(SUM(v.valor_venda),0)
        FROM vendas_semcupon v
        WHERE v.status = 'aprovado'
          AND v.data_venda BETWEEN :ini AND :fim
    ";
    $stmt = $pdo->prepare($sqlBrutoSem);
    $stmt->execute([':ini'=>$ini, ':fim'=>$fim]);
    $brutoSem = (float)$stmt->fetchColumn();

    // Custo SEM cupom
    $sqlCustoSem = "
        SELECT COALESCE(SUM(
          vsi.quantidade * COALESCE(pm.preco_custo, p.preco_custo, 0)
        ),0)
        FROM vendas_semcupon v
        JOIN vendas_semcupon_itens vsi ON vsi.venda_semcupom_id = v.id
        LEFT JOIN produto_modificacoes pm ON pm.id = vsi.modificacao_id
        LEFT JOIN produtos p ON p.id = vsi.produto_id
        WHERE v.status = 'aprovado'
          AND v.data_venda BETWEEN :ini AND :fim
    ";
    $stmt = $pdo->prepare($sqlCustoSem);
    $stmt->execute([':ini'=>$ini, ':fim'=>$fim]);
    $custoSem = (float)$stmt->fetchColumn();

    // Bruto COM cupom
    $sqlBrutoCom = "
        SELECT COALESCE(SUM(v.valor_venda),0)
        FROM vendas_cupom v
        WHERE v.status = 'aprovado'
          AND v.data_venda BETWEEN :ini AND :fim
    ";
    $stmt = $pdo->prepare($sqlBrutoCom);
    $stmt->execute([':ini'=>$ini, ':fim'=>$fim]);
    $brutoCom = (float)$stmt->fetchColumn();

    // Custo COM cupom
    $sqlCustoCom = "
        SELECT COALESCE(SUM(
          vci.quantidade * COALESCE(pm.preco_custo, p.preco_custo, 0)
        ),0)
        FROM vendas_cupom v
        JOIN vendas_cupom_itens vci ON vci.venda_cupom_id = v.id
        LEFT JOIN produto_modificacoes pm ON pm.id = vci.modificacao_id
        LEFT JOIN produtos p ON p.id = vci.produto_id
        WHERE v.status = 'aprovado'
          AND v.data_venda BETWEEN :ini AND :fim
    ";
    $stmt = $pdo->prepare($sqlCustoCom);
    $stmt->execute([':ini'=>$ini, ':fim'=>$fim]);
    $custoCom = (float)$stmt->fetchColumn();

    $bruto = $brutoSem + $brutoCom;
    $custo = $custoSem + $custoCom;
    $liquido = $bruto - $custo;

    return ['bruto'=>$bruto, 'custo'=>$custo, 'liquido'=>$liquido];
}

// Calcula os 3 cards a partir dos intervalos sincronizados
$totDia = totaisPeriodo($pdo, $diaIni, $diaFim);
$totSem = totaisPeriodo($pdo, $semanaIni, $semanaFim);
$totMes = totaisPeriodo($pdo, $mesIni, $mesFim);

// helper BRL
function brl($v){ return 'R$ '.number_format((float)$v, 2, ',', '.'); }

$labelDia = (new DateTime($uiDia))->format('d/m/Y');
$labelSem = (new DateTime($semanaIni))->format('d/m/y') . '–' . (new DateTime($semanaFim))->format('d/m/y');
$labelMes = (new DateTime($mesIni))->format('m/Y');


?>

<style>
/* Estilo dos cards topo (parecido com a imagem) */
.kpi-card {
    background: #2f3f4b;
    color: #fff;
    border: 0;
    border-radius: 16px;
    box-shadow: 0 10px 24px rgba(0,0,0,.18);
}
.kpi-card .kpi-title{
    font-size: .95rem;
    opacity: .85;
    margin-bottom: .5rem;
}
.kpi-card .kpi-big{
    font-size: 1.7rem;
    font-weight: 800;
    letter-spacing: .2px;
}
.kpi-card .kpi-small{
    font-size: .95rem;
    opacity: .9;
    line-height: 1.4;
}
.hr-soft{ border-top:1px solid rgba(255,255,255,.12); margin: .75rem 0; }
.badge-soft{ background: rgba(255,255,255,.12); color:#fff; border-radius: 999px; padding:.25rem .6rem; font-size:.75rem;}
.linha-cliente-mobile {
  cursor: pointer;
  transition: transform .1s ease, box-shadow .1s ease;
}

.linha-cliente-mobile:active {
  transform: scale(0.98);
  box-shadow: 0 0 0 2px #60a5fa33;
}
/* === Modal compacto para MOBILE (bottom sheet) === */
@media (max-width: 575.98px){
  /* Alinha o dialog ao rodapé */
  #modalComprasCliente .modal-dialog{
    margin:0;
    max-width:100%;
    width:100%;
    transform: translateY(0); /* evita "salto" */
  }
  /* Moldura arredondada em cima, aparência de sheet */
  #modalComprasCliente .modal-content{
    border-radius:16px 16px 0 0;
    border:1px solid #e5e7eb;
    box-shadow:0 -8px 28px rgba(16,24,40,.12);
  }
  /* Cabeçalho fixo para o filtro sempre visível */
  #modalComprasCliente .modal-header{
    position: sticky;
    top: 0;
    z-index: 2;
    background: #fff;
    border-bottom: 1px solid #eef2f7;
  }
  /* Altura “menor” e scroll vertical interno */
  #modalComprasCliente .modal-body{
    max-height: 65vh;   /* ajuste fino aqui (50–75vh) */
    overflow-y: auto;
    padding-bottom: 12px;
  }
  /* Deixa o modal grudado embaixo */
 @media (max-width: 575.98px){
  /* ...suas outras regras móveis... */

  /* Deixa o modal grudado embaixo **apenas quando estiver aberto** */
  #modalComprasCliente.modal.show{
    display:flex !important;
    align-items: flex-end;
  }
}

}
/* Indicador sutil de arraste (opcional) */
#modalComprasCliente .drag-handle{
  width:48px;height:5px;border-radius:999px;background:#e5e7eb;margin:6px auto 2px;
}

</style>

<div class="page-header d-flex justify-content-between align-items-center">
  <div>
    <h1>Dashboard</h1>
    <nav aria-label="breadcrumb">
      <ol class="breadcrumb">
        <li class="breadcrumb-item active" aria-current="page">Dashboard</li>
      </ol>
    </nav>
  </div>

  <!-- CTA Web Push -->
  <div class="d-flex align-items-center gap-2">
    <span id="notify-status" class="text-muted small"></span>
    <button id="btn-notify" class="btn btn-sm btn-primary">Ativar notificações</button>
  </div>
</div>


<!-- ====== LAYOUT: KPIs HORIZONTAIS (3 colunas) ====== -->
<div class="row g-3 align-items-stretch">
  <!-- DIÁRIO -->
  <div class="col-12 col-lg-4">
    <div class="kpi-card kpi-daily h-100">
      <div class="kpi-head">
        <div>
          <div class="kpi-eyebrow">Faturamento do dia</div>
          <h5 class="kpi-title">Dia <span class="kpi-chip"><?= htmlspecialchars($labelDia) ?></span></h5>
        </div>
        <div class="kpi-filter">
          <label class="form-label">Selecionar dia</label>
          <input id="kpi-dia" class="form-control form-control-sm" type="date" value="<?= htmlspecialchars($uiDia) ?>">
        </div>
      </div>
      <div class="kpi-body">
        <div class="kpi-metric">Bruto <span><?= brl($totDia['bruto']) ?></span></div>
        <div class="kpi-sep"></div>
        <div class="kpi-metric">Líquido <span><?= brl($totDia['liquido']) ?></span></div>
      </div>
      <div class="kpi-foot"><span class="tag">Diário</span></div>
    </div>
  </div>

  <!-- SEMANAL -->
  <div class="col-12 col-lg-4">
    <div class="kpi-card kpi-weekly h-100">
      <div class="kpi-head">
        <div>
          <div class="kpi-eyebrow">Faturamento da semana</div>
          <h5 class="kpi-title">Semana <span class="kpi-chip"><?= htmlspecialchars($labelSem) ?></span></h5>
        </div>
        <div class="kpi-filter">
          <label class="form-label">Selecionar semana</label>
          <input id="kpi-semana" class="form-control form-control-sm" type="week" value="<?= htmlspecialchars($uiSemana) ?>">
        </div>
      </div>
      <div class="kpi-body">
        <div class="kpi-metric">Bruto <span><?= brl($totSem['bruto']) ?></span></div>
        <div class="kpi-sep"></div>
        <div class="kpi-metric">Líquido <span><?= brl($totSem['liquido']) ?></span></div>
      </div>
      <div class="kpi-foot"><span class="tag">Semanal</span></div>
    </div>
  </div>

  <!-- MENSAL -->
  <div class="col-12 col-lg-4">
    <div class="kpi-card kpi-monthly h-100">
      <div class="kpi-head">
        <div>
          <div class="kpi-eyebrow">Faturamento do mês</div>
          <h5 class="kpi-title">Mês <span class="kpi-chip"><?= htmlspecialchars($labelMes) ?></span></h5>
        </div>
        <div class="kpi-filter">
          <label class="form-label">Selecionar mês</label>
          <input id="kpi-mes" class="form-control form-control-sm" type="month" value="<?= htmlspecialchars($uiMes) ?>">
        </div>
      </div>
      <div class="kpi-body">
        <div class="kpi-metric">Bruto <span><?= brl($totMes['bruto']) ?></span></div>
        <div class="kpi-sep"></div>
        <div class="kpi-metric">Líquido <span><?= brl($totMes['liquido']) ?></span></div>
      </div>
      <div class="kpi-foot"><span class="tag">Mensal</span></div>
    </div>
  </div>
</div>

<!-- ====== BLOCO DE TABELAS (DEIXE SEUS BLOCOS COMO JÁ ESTÃO AQUI ABAIXO) ====== -->


<?php
// ===== TABELAS: TOP PRODUTOS E TOP CLIENTES =====

// -------- TOP PRODUTOS (por quantidade vendida) — com nome resolvido --------

$sqlSem = "
  SELECT
    COALESCE(vsi.produto_id, pm.produto_id) AS prod_id,
    CASE
      WHEN NULLIF(TRIM(p.nome), '') IS NOT NULL
        THEN TRIM(p.nome)
      WHEN NULLIF(TRIM(p2.nome), '') IS NOT NULL
        THEN TRIM(p2.nome)
      WHEN COALESCE(vsi.produto_id, pm.produto_id) IS NOT NULL
        THEN CONCAT('Produto Deletado #', COALESCE(vsi.produto_id, pm.produto_id))
      ELSE 'Produto Deletado'
    END AS prod_nome,

    SUM(vsi.quantidade) AS qtd
  FROM vendas_semcupon v
  JOIN vendas_semcupon_itens vsi ON vsi.venda_semcupom_id = v.id
  LEFT JOIN produto_modificacoes pm ON pm.id = vsi.modificacao_id
  LEFT JOIN produtos p  ON p.id  = vsi.produto_id
  LEFT JOIN produtos p2 ON p2.id = pm.produto_id
  WHERE v.status = 'aprovado'
  GROUP BY COALESCE(vsi.produto_id, pm.produto_id),
           COALESCE(
             NULLIF(TRIM(p.nome), ''),
             NULLIF(TRIM(p2.nome), ''),
             CONCAT('Produto Deletado #', COALESCE(vsi.produto_id, pm.produto_id))
           )
";


// 2) Itens aprovados COM cupom
$sqlCom = "
  SELECT
    COALESCE(vci.produto_id, pm.produto_id) AS prod_id,
    CASE
      WHEN NULLIF(TRIM(p.nome), '') IS NOT NULL
        THEN TRIM(p.nome)
      WHEN NULLIF(TRIM(p2.nome), '') IS NOT NULL
        THEN TRIM(p2.nome)
      WHEN COALESCE(vci.produto_id, pm.produto_id) IS NOT NULL
        THEN CONCAT('Produto Deletado #', COALESCE(vci.produto_id, pm.produto_id))
      ELSE 'Produto Deletado'
    END AS prod_nome,


    SUM(vci.quantidade) AS qtd
  FROM vendas_cupom v
  JOIN vendas_cupom_itens vci ON vci.venda_cupom_id = v.id
  LEFT JOIN produto_modificacoes pm ON pm.id = vci.modificacao_id
  LEFT JOIN produtos p  ON p.id  = vci.produto_id
  LEFT JOIN produtos p2 ON p2.id = pm.produto_id
  WHERE v.status = 'aprovado'
  GROUP BY COALESCE(vci.produto_id, pm.produto_id),
           COALESCE(
             NULLIF(TRIM(p.nome), ''),
             NULLIF(TRIM(p2.nome), ''),
             CONCAT('Produto Deletado #', COALESCE(vci.produto_id, pm.produto_id))
           )
";

// 3) Unir e ordenar
$sqlTopProdutos = "
    SELECT prod_id, prod_nome, SUM(qtd) AS qtd
    FROM (
        $sqlSem
        UNION ALL
        $sqlCom
    ) t
    GROUP BY prod_id, prod_nome
    ORDER BY qtd DESC
    LIMIT 10
";
$topProdutos = $pdo->query($sqlTopProdutos)->fetchAll(PDO::FETCH_ASSOC);


// -------- TOP CLIENTES (por valor aprovado) --------
$sqlClientes = "
    SELECT u.id, u.nome, u.email,
           COALESCE(SUM(vc.valor_venda_aprov),0) + COALESCE(SUM(vs.valor_venda_aprov),0) AS total
    FROM usuarios u
    LEFT JOIN (
        SELECT user_id, SUM(valor_venda) AS valor_venda_aprov
        FROM vendas_cupom
        WHERE status = 'aprovado'
        GROUP BY user_id
    ) vc ON vc.user_id = u.id
    LEFT JOIN (
        SELECT user_id, SUM(valor_venda) AS valor_venda_aprov
        FROM vendas_semcupon
        WHERE status = 'aprovado'
        GROUP BY user_id
    ) vs ON vs.user_id = u.id
    WHERE u.id IS NOT NULL
    GROUP BY u.id, u.nome, u.email
    ORDER BY total DESC
    LIMIT 10
";
$topClientes = $pdo->query($sqlClientes)->fetchAll();
?>
<?php
// ===== TOP REVENDEDORES (apenas vendas aprovadas) =====
$sqlTopRevendedores = "
  SELECT 
    c.id                AS cupom_id,
    c.codigo            AS cupom_codigo,
    c.nome_do_dono      AS revendedor,
    c.nome_user         AS usuario_login,
    COUNT(v.id)         AS vendas_aprovadas,
    COALESCE(SUM(v.valor_venda),0) AS total_aprovado
  FROM vendas_cupom v
  JOIN cupons c ON c.id = v.cupom_id
  WHERE v.status = 'aprovado'
  GROUP BY c.id, c.codigo, c.nome_do_dono, c.nome_user
  ORDER BY vendas_aprovadas DESC, total_aprovado DESC
  LIMIT 10
";
$topRevendedores = $pdo->query($sqlTopRevendedores)->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="row g-3 mt-3">
  <div class="col-12">
  <div class="card table-card">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <div>
        <h5 class="table-title">Top revendedores</h5>
        <div class="table-sub">Mais vendas APROVADAS via cupom</div>
      </div>
      <span class="badge-success-soft">Top 10</span>
    </div>

    <!-- Desktop (tabela) -->
    <div class="table-wrap-desktop">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr>
              <th>#</th>
              <th>Revendedor</th>
              <th>Cupom</th>
              <th class="text-end">Vendas aprovadas</th>
              <th class="text-end">Total aprovado</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($topRevendedores)): $i=1; foreach ($topRevendedores as $r): ?>
              <tr>
                <td><span class="rank-badge"><?= $i; ?></span></td>
                <td>
                  <div class="fw-semibold">
                    <?= htmlspecialchars($r['revendedor'] ?: $r['usuario_login'] ?: 'Revendedor'); ?>
                  </div>
                  <div class="text-muted small">
                    <?= htmlspecialchars($r['usuario_login'] ?: ''); ?>
                  </div>
                </td>
                <td><?= htmlspecialchars($r['cupom_codigo']); ?></td>
                <td class="text-end"><?= (int)$r['vendas_aprovadas']; ?></td>
                <td class="text-end"><?= brl($r['total_aprovado']); ?></td>
              </tr>
            <?php $i++; endforeach; else: ?>
              <tr><td colspan="5" class="text-center py-4">Sem vendas aprovadas por cupom.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Mobile (cards) -->
    <div class="mobile-list">
      <?php if (!empty($topRevendedores)): $i=1; foreach ($topRevendedores as $r): ?>
        <div class="mcard">
          <div class="mrow">
            <div class="d-flex align-items-center gap-2">
              <span class="rank-badge"><?= $i; ?></span>
              <div>
                <div class="mtitle">
                  <?= htmlspecialchars($r['revendedor'] ?: $r['usuario_login'] ?: 'Revendedor'); ?>
                </div>
                <?php if (!empty($r['usuario_login'])): ?>
                  <div class="mmeta"><?= htmlspecialchars($r['usuario_login']); ?></div>
                <?php endif; ?>
              </div>
            </div>
            <span class="mbadge"><?= htmlspecialchars($r['cupom_codigo']); ?></span>
          </div>

          <div class="mdivider"></div>

          <div class="mrow">
            <span class="mmeta">Vendas aprovadas</span>
            <span class="mvalue"><?= (int)$r['vendas_aprovadas']; ?></span>
          </div>
          <div class="mrow">
            <span class="mmeta">Total aprovado</span>
            <span class="mvalue"><?= brl($r['total_aprovado']); ?></span>
          </div>
        </div>
      <?php $i++; endforeach; else: ?>
        <div class="mempty">Sem vendas aprovadas por cupom.</div>
      <?php endif; ?>
    </div>
  </div>
</div>

  </div>
</div>

<style>
.table-card{
  background:#fff;border:0;border-radius:16px;box-shadow:0 10px 24px rgba(0,0,0,.08);
}
.table-title{font-weight:700;margin:0}
.table-sub{opacity:.7;font-size:.9rem}
.table thead th{border-bottom:0;font-size:.85rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280}
.table tbody td{vertical-align:middle}
.rank-badge{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:999px;background:#e5e7eb;font-weight:700}
.badge-success-soft{background:#ecfdf5;color:#065f46;border-radius:999px;padding:.25rem .6rem;font-size:.75rem}

</style>
<style>
/* ===== Cards responsivos para MOBILE ===== */
.mobile-list{display:none}

/* Estilo base dos cards (reaproveita sua paleta) */
.mcard{
  background:#fff;
  border:1px solid #eef2f7;
  border-radius:16px;
  box-shadow:0 8px 20px rgba(0,0,0,.06);
  padding:12px 14px;
  margin-bottom:12px;
}
.mrow{display:flex;justify-content:space-between;align-items:center;gap:10px}
.mtitle{font-weight:700;line-height:1.2}
.mmeta{font-size:.85rem;color:#6b7280}
.mvalue{font-weight:800}
.mdivider{height:1px;background:#edf2f7;margin:8px 0}
.rank-badge{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:999px;background:#e5e7eb;font-weight:700}

/* Estado vazio */
.mempty{padding:18px;text-align:center;color:#6b7280;border:1px dashed #e5e7eb;border-radius:12px}

/* Interações */
.mcard:active{transform:scale(.995)}
.mbadge{background:#ecfdf5;color:#065f46;border-radius:999px;padding:.25rem .6rem;font-size:.75rem;white-space:nowrap}

/* Regras de visibilidade */
@media (max-width: 575.98px){
  /* Esconde as tabelas no mobile */
  .table-wrap-desktop{display:none}
  .mobile-list{display:block}
}
@media (min-width: 576px){
  .table-wrap-desktop{display:block}
  .mobile-list{display:none}
}
/* Esconde o e-mail só no MOBILE */
@media (max-width: 575.98px){
  .m-email{ display:none !important; }
}
.mmeta{
  max-width: 60vw;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

</style>

<style>
/* ===== Tema claro estilo "card financeiro" ===== */

/* plano de fundo suave da página (opcional) */
body { background: #eef2ff1a; }

/* CARD base */
.kpi-card{
  --kpi-accent: #6b7280;          /* default */
  background:#ffffff;
  color:#0f172a;
  border:1px solid #e9eef5;
  border-radius:18px;
  box-shadow:0 8px 28px rgba(16,24,40,.06);
  position:relative;
  overflow:hidden;

  /* altura e layout */
  min-height: 320px;              /* ↑ aumente se quiser (ex. 360px) */
  display:flex;
  flex-direction:column;
}

/* faixa colorida no topo */
.kpi-card::before{
  content:"";
  position:absolute; inset:0 auto auto 0;
  height:6px; width:100%;
  background: var(--kpi-accent);
}

/* variações de cor (pegando a vibe da imagem) */
.kpi-daily   { --kpi-accent: linear-gradient(90deg,#6366f1,#60a5fa); } /* azul */
.kpi-weekly  { --kpi-accent: linear-gradient(90deg,#10b981,#22c55e); } /* verde */
.kpi-monthly { --kpi-accent: linear-gradient(90deg,#f59e0b,#fb923c); } /* laranja */

/* cabeçalho */
.kpi-head{
  display:flex; align-items:flex-end; justify-content:space-between; gap:14px;
  padding:18px 18px 0 18px;
}
.kpi-eyebrow{
  font-size:.78rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase;
  color:#334155;
}
.kpi-title{ margin:.2rem 0 0; font-weight:800; color:#0f172a; }

/* “chip” com período (ex.: 01/02/2025) */
.kpi-chip{
  display:inline-block; margin-left:.35rem; padding:.18rem .55rem; font-size:.78rem; font-weight:700;
  border-radius:999px; background:#eef2ff; color:#334155; border:1px solid #e5e7eb;
}

/* filtro no topo direito com estilo pill */
.kpi-filter{ min-width: 180px }
.kpi-filter .form-label{ font-size:.72rem; color:#64748b; margin-bottom:.25rem; }
.kpi-filter .form-control{
  background:#f8fafc; border:1px solid #e5e7eb; color:#0f172a;
  border-radius:12px; padding:.35rem .6rem; height:34px;
}

/* corpo do card (valores) */
.kpi-body{ padding:16px 18px; flex:1; }
.kpi-metric{
  display:flex; align-items:center; justify-content:space-between; color:#0f172a;
  font-size:1rem;
}
.kpi-metric span{ font-size:1.9rem; font-weight:800; letter-spacing:.2px; }
.kpi-sep{ height:1px; background:#eef2f7; margin:12px 0 }

/* rodapé */
.kpi-foot{ padding:10px 18px 16px; display:flex; justify-content:flex-end; }
.kpi-foot .tag{
  font-size:.75rem; font-weight:700; color:#047857;
  background:#ecfdf5; border:1px solid #d1fae5; padding:.3rem .65rem; border-radius:999px;
}

/* ícones leves antes dos títulos (opcional – só estilo, sem conteúdo novo) */
.kpi-eyebrow::before{
  content:""; display:inline-block; width:14px; height:14px; margin-right:.4rem; border-radius:4px;
  background: var(--kpi-accent);
}

/* responsividade */
@media (max-width: 991.98px){
  .kpi-filter{ min-width: 150px }
  .kpi-card{ min-height: 300px }
}
@media (max-width: 575.98px){
  .kpi-card{ min-height: 280px }
}

/* Garante cálculo correto de largura em todos os elementos */
*,*::before,*::after{ box-sizing:border-box; }

/* ====== Correções de layout para o card ====== */

/* O card já tem overflow:hidden, mantemos */
.kpi-card{
  overflow:hidden;           /* impede vazamento de bordas/sombras internas */
  min-height: 320px;
  display:flex; flex-direction:column;
}

/* Cabeçalho nunca “estoura”: pode quebrar para 2 linhas quando apertado */
.kpi-head{
  display:flex; align-items:flex-end; justify-content:space-between; gap:14px;
  padding:18px 18px 0 18px;
  flex-wrap: wrap;           /* permite que o filtro desça para a linha de baixo */
}

/* Bloco da esquerda (títulos) ocupa o que puder, e pode encolher */
.kpi-head > div:first-child{
  flex: 1 1 auto; 
  min-width: 0;              /* habilita ellipsis no chip */
}

/* Linha do título + chip em flex, com cortes elegantes */
.kpi-title{
  margin:.2rem 0 0; 
  font-weight:800; 
  color:#0f172a;
  display:flex; align-items:center; gap:.45rem; 
  flex-wrap:nowrap;
}

/* Chip nunca “vaza”: corta com reticências se faltar espaço */
.kpi-chip{
  max-width: 60%;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Área do filtro do lado direito:
   - no desktop, largura fixa;
   - no mobile, vai para 100% e desce para a próxima linha. */
.kpi-filter{ 
  flex: 0 0 180px; 
  min-width: 0;
}
.kpi-filter .form-label{ font-size:.72rem; color:#64748b; margin-bottom:.25rem; }
.kpi-filter .form-control{ 
  width:100%;               /* não ultrapassa o card */
  background:#f8fafc; 
  border:1px solid #e5e7eb; 
  color:#0f172a;
  border-radius:12px; 
  padding:.35rem .6rem; 
  height:34px;
}

/* Corpo do card preenche o espaço e dá respiro */
.kpi-body{ padding:16px 18px; flex:1 1 auto; }

/* Valor grande com tamanho fluido:
   - diminui um pouco em telas estreitas para não passar da borda */
.kpi-metric span{
  font-weight:800; letter-spacing:.2px;
  font-size: clamp(1.25rem, 2.4vw + .6rem, 1.9rem);
  line-height: 1.1;
  white-space: nowrap;       /* mantém formato do valor, sem quebrar 1.000,00 */
}

/* Divisor suave */
.kpi-sep{ height:1px; background:#eef2f7; margin:12px 0 }

/* Rodapé sempre dentro do card */
.kpi-foot{ padding:10px 18px 16px; display:flex; justify-content:flex-end; }

/* ====== Responsivo ====== */
@media (max-width: 991.98px){
  .kpi-card{ min-height: 300px; }
  .kpi-filter{ flex-basis:160px; }
}
@media (max-width: 575.98px){
  .kpi-card{ min-height: 280px; }
  .kpi-filter{ flex: 1 0 100%; }   /* filtro desce e ocupa a linha toda */
  .kpi-chip{ max-width: 70%; }     /* ganha um pouco mais de espaço no mobile */
}
</style>


<div class="row g-3 mt-3">
  <!-- Produtos mais vendidos -->
  <div class="col-lg-6">
   <div class="card table-card">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <div>
        <h5 class="table-title">Produtos mais vendidos</h5>
        <div class="table-sub">Ranking por quantidade (apenas aprovados)</div>
      </div>
      <span class="badge-success-soft">Top 10</span>
    </div>

    <!-- Desktop (tabela) -->
    <div class="table-wrap-desktop">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr>
              <th>#</th>
              <th>Produto</th>
              <th class="text-end">Quantidade</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($topProdutos)): $i=1; foreach ($topProdutos as $row): ?>
              <tr>
                <td><span class="rank-badge"><?= $i; ?></span></td>
                <td><?= htmlspecialchars($row['prod_nome']); ?></td>
                <td class="text-end"><?= (int)$row['qtd']; ?></td>
              </tr>
            <?php $i++; endforeach; else: ?>
              <tr><td colspan="3" class="text-center py-4">Sem dados aprovados.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Mobile (cards) -->
    <div class="mobile-list">
      <?php if (!empty($topProdutos)): $i=1; foreach ($topProdutos as $row): ?>
        <div class="mcard">
          <div class="mrow">
            <div class="d-flex align-items-center gap-2">
              <span class="rank-badge"><?= $i; ?></span>
              <div class="mtitle"><?= htmlspecialchars($row['prod_nome']); ?></div>
            </div>
            <div class="mvalue"><?= (int)$row['qtd']; ?></div>
          </div>
        </div>
      <?php $i++; endforeach; else: ?>
        <div class="mempty">Sem dados aprovados.</div>
      <?php endif; ?>
    </div>
  </div>
</div>

  </div>

  <!-- Clientes que mais compram -->
  <div class="col-lg-6">
   <div class="card table-card">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <div>
        <h5 class="table-title">Clientes que mais compram</h5>
        <div class="table-sub">Ranking por valor aprovado (R$)</div>
      </div>
      <span class="badge-success-soft">Top 10</span>
    </div>

    <!-- Desktop (tabela) -->
    <div class="table-wrap-desktop">
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead>
            <tr>
              <th>#</th>
              <th>Cliente</th>
              <th class="text-end">Total</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($topClientes)): $i=1; foreach ($topClientes as $c): ?>
              <tr class="linha-cliente"
    data-id="<?= $c['id'] ?>"
    data-nome="<?= htmlspecialchars($c['nome'] ?: 'Cliente #'.$c['id']); ?>">

                <td><span class="rank-badge"><?= $i; ?></span></td>
                <td>
                  <div class="fw-semibold"><?= htmlspecialchars($c['nome'] ?: 'Cliente #'.$c['id']); ?></div>
                  <div class="text-muted small"><?= htmlspecialchars($c['email'] ?? ''); ?></div>
                </td>
                <td class="text-end"><?= brl($c['total']); ?></td>
              </tr>
            <?php $i++; endforeach; else: ?>
              <tr><td colspan="3" class="text-center py-4">Sem dados aprovados.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Mobile (cards) -->
    <div class="mobile-list">
      <?php if (!empty($topClientes)): $i=1; foreach ($topClientes as $c): ?>
        <div class="mcard linha-cliente-mobile"
     data-id="<?= $c['id'] ?>"
     data-nome="<?= htmlspecialchars($c['nome'] ?: 'Cliente #'.$c['id']); ?>">

          <div class="mrow">
            <div class="d-flex align-items-center gap-2">
              <span class="rank-badge"><?= $i; ?></span>
              <div>
                <div class="mtitle"><?= htmlspecialchars($c['nome'] ?: 'Cliente #'.$c['id']); ?></div>
               <?php if (!empty($c['email'])): ?>
  <div class="mmeta m-email"><?= htmlspecialchars($c['email']); ?></div>
<?php endif; ?>

              </div>
            </div>
            <div class="mvalue"><?= brl($c['total']); ?></div>
          </div>
        </div>
      <?php $i++; endforeach; else: ?>
        <div class="mempty">Sem dados aprovados.</div>
      <?php endif; ?>
    </div>
  </div>
</div>

  </div>
</div>
<!-- MODAL DETALHES DO CLIENTE -->
<!-- MODAL DETALHES DO CLIENTE -->
<div class="modal fade" id="modalComprasCliente" tabindex="-1" aria-labelledby="modalClienteLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modalClienteLabel">
          Compras de <span id="clienteNome"></span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
       <!-- ===== NOVOS FILTROS ===== -->
<div class="mb-2">
  <div class="btn-group w-100" role="group" aria-label="Modo de filtro">
    <input type="radio" class="btn-check" name="modoFiltro" id="modo-intervalo" autocomplete="off" checked>
    <label class="btn btn-outline-primary btn-sm" for="modo-intervalo">Intervalo</label>

    <input type="radio" class="btn-check" name="modoFiltro" id="modo-mes" autocomplete="off">
    <label class="btn btn-outline-primary btn-sm" for="modo-mes">Por mês</label>
  </div>
</div>

<!-- Filtro por intervalo -->
<div id="f-int" class="row g-2 align-items-end mb-2">
  <div class="col">
    <label for="filtroDe" class="form-label form-label-sm mb-1">De</label>
    <input type="date" id="filtroDe" class="form-control form-control-sm">
  </div>
  <div class="col">
    <label for="filtroAte" class="form-label form-label-sm mb-1">Até</label>
    <input type="date" id="filtroAte" class="form-control form-control-sm">
  </div>
  <div class="col-auto">
    <button id="btnAplicarIntervalo" class="btn btn-primary btn-sm">Aplicar</button>
  </div>
</div>

<!-- Filtro por mês -->
<div id="f-mes" class="row g-2 align-items-end mb-2 d-none">
  <div class="col">
    <label for="filtroMes" class="form-label form-label-sm mb-1">Mês</label>
    <input type="month" id="filtroMes" class="form-control form-control-sm">
  </div>
  <div class="col-auto">
    <button id="btnAplicarMes" class="btn btn-primary btn-sm">Aplicar</button>
  </div>
</div>

<div class="d-flex align-items-center gap-2 mb-2">
  <button id="btnLimparFiltros" class="btn btn-link btn-sm p-0">Limpar filtros</button>
  <span id="badgeFiltroAtivo" class="badge bg-secondary d-none"></span>
</div>
<!-- ===== /NOVOS FILTROS ===== -->

        <div id="listaComprasCliente">
          <p class="text-muted">Selecione um cliente para visualizar as compras.</p>
        </div>
      </div>
    </div>
  </div>
</div>



<script>
(function(){
  // Inputs dos 3 cards
  const di = document.getElementById('kpi-dia');
  const se = document.getElementById('kpi-semana');
  const me = document.getElementById('kpi-mes');

  function monthToYmdFirst(ym){ return ym + '-01'; }

  function weekToMondayYmd(isoWeek){
    // "YYYY-Www" -> segunda-feira da semana (em local time)
    const [y, w] = isoWeek.split('-W').map(Number);
    const simple = new Date(Date.UTC(y, 0, 4));
    const dayOfWeek = simple.getUTCDay() || 7;
    const monday = new Date(simple);
    monday.setUTCDate(simple.getUTCDate() - dayOfWeek + 1 + (w - 1)*7);
    const m = new Date(monday.getUTCFullYear(), monday.getUTCMonth(), monday.getUTCDate());
    return m.toISOString().slice(0,10);
  }

  function go(params){
    const url = new URL(window.location.href);
    Object.keys(params).forEach(k=>{
      if (params[k] == null) url.searchParams.delete(k);
      else url.searchParams.set(k, params[k]);
    });
    window.location.assign(url.toString());
  }

  // Regras de sincronia:
  // - mudar DIA => ?dia=YYYY-MM-DD   (backend define semana e mês a partir do dia)
  // - mudar SEMANA => define dia = segunda da semana
  // - mudar MÊS => define dia = 1º do mês
  di?.addEventListener('change', ()=>{
    if (!di.value) return;
    go({ dia: di.value, semana: null, mes: null });
  });

  se?.addEventListener('change', ()=>{
    if (!se.value) return;
    const monday = weekToMondayYmd(se.value);
    go({ semana: se.value, dia: monday, mes: null });
  });

  me?.addEventListener('change', ()=>{
    if (!me.value) return;
    const first = monthToYmdFirst(me.value);
    go({ mes: me.value, dia: first, semana: null });
  });
})();
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const modalEl     = document.getElementById('modalComprasCliente');
  const modal       = bootstrap.Modal.getOrCreateInstance(modalEl);
  const modalBody   = document.getElementById('listaComprasCliente');
  const clienteNome = document.getElementById('clienteNome');

  // --- NOVOS CONTROLES ---
  const modoIntervalo = document.getElementById('modo-intervalo');
  const modoMes       = document.getElementById('modo-mes');
  const boxInt        = document.getElementById('f-int');
  const boxMes        = document.getElementById('f-mes');
  const filtroDe      = document.getElementById('filtroDe');
  const filtroAte     = document.getElementById('filtroAte');
  const filtroMes     = document.getElementById('filtroMes');
  const btnApInt      = document.getElementById('btnAplicarIntervalo');
  const btnApMes      = document.getElementById('btnAplicarMes');
  const btnLimpar     = document.getElementById('btnLimparFiltros');
  const badgeFiltro   = document.getElementById('badgeFiltroAtivo');

  // Estado do cliente selecionado
  let clienteAtualId = null;

  function badge(msg){
    if (!msg) { badgeFiltro.classList.add('d-none'); badgeFiltro.textContent = ''; return; }
    badgeFiltro.textContent = msg;
    badgeFiltro.classList.remove('d-none');
  }
  function limparInputs(){
    filtroDe.value = ''; filtroAte.value = ''; filtroMes.value = '';
    badge('');
  }
  function setModo(modo){ // 'intervalo' | 'mes'
    if (modo === 'mes'){
      boxInt.classList.add('d-none');
      boxMes.classList.remove('d-none');
      // limpar o outro modo
      filtroDe.value = ''; filtroAte.value = '';
    } else {
      boxMes.classList.add('d-none');
      boxInt.classList.remove('d-none');
      filtroMes.value = '';
    }
    badge('');
  }

  modoIntervalo.addEventListener('change', () => setModo('intervalo'));
  modoMes.addEventListener('change', () => setModo('mes'));
  btnLimpar.addEventListener('click', (e) => {
    e.preventDefault();
    limparInputs();
    // Recarrega sem filtro
    if (clienteAtualId) carregarCompras(clienteAtualId);
  });

  // --- AJAX: carrega compras com filtro exclusivo ---
  async function carregarCompras(id, filtro = {}) {
    modalBody.innerHTML = '<p>Carregando...</p>';
    const url = new URL('ajax_compras_cliente.php', window.location.href);
    url.searchParams.set('id', id);

    // filtro: { de, ate } OU { mes }
    if (filtro.de && filtro.ate) {
      url.searchParams.set('de', filtro.de);
      url.searchParams.set('ate', filtro.ate);
    } else if (filtro.mes) {
      url.searchParams.set('mes', filtro.mes);
    }
    const dados = await fetch(url).then(r => r.text());
    modalBody.innerHTML = dados;
  }

  function abrirModalDoElemento(el){
    const id   = el.dataset.id;
    const nome = el.dataset.nome || '';
    if (!id) return;
    clienteAtualId = id;
    clienteNome.textContent = nome;
    limparInputs();           // abre sempre sem filtro aplicado
    setModo('intervalo');     // padrão
    modal.show();
    carregarCompras(id);      // sem filtro
  }

  // Delegação: clique em cliente (tabela e mobile)
  document.addEventListener('click', (e) => {
    const alvo = e.target.closest('.linha-cliente, .linha-cliente-mobile');
    if (alvo) {
      if (modalEl.classList.contains('show')) return;
      abrirModalDoElemento(alvo);
    }
  });

  // Aplicar: Intervalo
  btnApInt.addEventListener('click', () => {
    const de  = filtroDe.value;
    const ate = filtroAte.value;
    if (!de || !ate) {
      alert('Informe as duas datas (De e Até).');
      return;
    }
    if (de > ate) {
      alert('A data inicial não pode ser maior que a final.');
      return;
    }
    badge(`Intervalo: ${new Date(de).toLocaleDateString()} – ${new Date(ate).toLocaleDateString()}`);
    if (clienteAtualId) carregarCompras(clienteAtualId, { de, ate });
  });

  // Aplicar: Mês
  btnApMes.addEventListener('click', () => {
    const mes = filtroMes.value; // YYYY-MM
    if (!mes) {
      alert('Selecione um mês.');
      return;
    }
    const [y, m] = mes.split('-').map(Number);
    badge(`Mês: ${String(m).padStart(2,'0')}/${y}`);
    if (clienteAtualId) carregarCompras(clienteAtualId, { mes });
  });

  // Acessibilidade: Enter nas inputs aplica
  [filtroDe, filtroAte].forEach(inp => inp.addEventListener('keydown', e => {
    if (e.key === 'Enter') btnApInt.click();
  }));
  filtroMes.addEventListener('keydown', e => {
    if (e.key === 'Enter') btnApMes.click();
  });

  // Higiene: se algum backdrop "sobrar", remova ao esconder
  modalEl.addEventListener('hidden.bs.modal', () => {
    const backs = document.querySelectorAll('.modal-backdrop');
    backs.forEach((b, i) => { if (i < backs.length - 1) b.remove(); });
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('paddingRight');
  });
});
</script>
<script>
(function(){
  const btn = document.getElementById('btn-notify');
  const statusEl = document.getElementById('notify-status');
  if (!btn) return;

  if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
    btn.style.display = 'none';
    statusEl && (statusEl.textContent = 'Seu navegador não suporta notificações.');
    return;
  }

  const regPromise = navigator.serviceWorker.register('sw.js', { scope: './' })
    .catch(err => {
      console.error('[SW register ERRO]', err);
      alert('SW não pôde ser registrado. Veja o Console.');
      throw err;
    });

  function urlBase64ToUint8Array(b64){
    const pad = '='.repeat((4 - b64.length % 4) % 4);
    const base64 = (b64 + pad).replace(/-/g,'+').replace(/_/g,'/');
    const raw = atob(base64), out = new Uint8Array(raw.length);
    for (let i=0;i<raw.length;i++) out[i]=raw.charCodeAt(i);
    return out;
  }

  async function refreshState(){
    try{
      const reg = await regPromise;
      const sub = await reg.pushManager.getSubscription();
      if (sub) {
        btn.textContent = 'Notificações ativas';
        btn.classList.remove('btn-primary'); btn.classList.add('btn-success');
        btn.disabled = true;
        
      } else {
        btn.textContent = 'Ativar notificações';
        btn.classList.add('btn-primary');
        btn.disabled = false;
        statusEl && (statusEl.textContent = '');
      }
    }catch(e){ console.error('[refreshState ERRO]', e); }
  }
  refreshState();

  btn.addEventListener('click', async () => {
    try{
      const permission = await Notification.requestPermission();
      if (permission !== 'granted') { console.warn('Permissão negada'); return; }

      const reg = await regPromise;

      let sub = await reg.pushManager.getSubscription();
      if (!sub) {
        sub = await reg.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: urlBase64ToUint8Array('BNHupN3ZWkX1pRbWmmFbHmKeJr_exfkirkUIJUi6Iq8XAVihBahsCwARFLDBt6xo5tlWUkvYDqrlhbobq_wHa6s')
        });
      }

      const res = await fetch('save-subscription.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify(sub)
      });

      if (!res.ok) {
        const txt = await res.text();
        console.error('[save-subscription FAIL]', res.status, txt);
        throw new Error(`save-subscription status ${res.status}`);
      }

      await refreshState();
      alert('Notificações ativadas para este dispositivo de admin.');
    }catch(err){
      console.error('[Ativar notificações ERRO]', err);
      alert('Não foi possível ativar as notificações. Veja o Console/Network.');
    }
  });
})();
</script>


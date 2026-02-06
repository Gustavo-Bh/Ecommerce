<?php
require_once '../config/database.php';
require_once 'includes/auth.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/includes/push.php';
require_once __DIR__ . '/../push-users.php'; // adiciona isso

verificarAutenticacao();

/* ID pode vir "R123" → deixa só números */
$idRaw = $_GET['id'] ?? '';
$pedido_id = (int)preg_replace('/\D+/', '', (string)$idRaw);

/* tipo: cupom | semcupom (default) */
$tipo = strtolower(trim($_GET['tipo'] ?? ''));
$tipo = ($tipo === 'cupom') ? 'cupom' : 'semcupom';

if ($pedido_id <= 0) {
  header('Location: pedidos.php?erro=' . urlencode('ID inválido'));
  exit;
}

$tabela_vendas = ($tipo === 'cupom') ? 'vendas_cupom'       : 'vendas_semcupon';
$tabela_itens  = ($tipo === 'cupom') ? 'vendas_cupom_itens' : 'vendas_semcupon_itens';
$fk_itens      = ($tipo === 'cupom') ? 'venda_cupom_id'     : 'venda_semcupom_id';



function columnExists(PDO $pdo, string $table, string $column): bool {
    $sql = "SELECT 1
              FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :t
               AND COLUMN_NAME = :c
             LIMIT 1";
    $st = $pdo->prepare($sql);
    $st->execute([':t'=>$table, ':c'=>$column]);
    return (bool)$st->fetchColumn();
}

/** Extrai tamanho de um campo “detalhes” (JSON, “tamanho: X”, etc.) */
function extractTamanhoFromDetalhes(?string $det): string {
    if (!$det) return '';
    $data = json_decode($det, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
        foreach (['tamanho','size','Tamanho','Size'] as $k) {
            if (!empty($data[$k])) return trim((string)$data[$k]);
        }
    }
    if (preg_match('/"tamanho"\s*:\s*"([^"]+)"/i', $det, $m)) return trim($m[1]);
    if (preg_match('/tamanho\s*[:=]\s*([^\s;,]+)/i', $det, $m)) return trim($m[1]);
    return '';
}

/** Retorna a ÚNICA linha de tamanho se houver exatamente 1; caso contrário null */
function getSingleSizeRow(PDO $pdo, string $table, string $filterCol, $filterVal): ?array {
    $sql = "SELECT id, estoque FROM {$table} WHERE {$filterCol} = :v FOR UPDATE";
    $st = $pdo->prepare($sql);
    $st->execute([':v' => $filterVal]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) === 1) return $rows[0];
    return null;
}

try {
    $pdo->beginTransaction();

    // 1) Confirma pedido pendente e trava a linha
    // 1) Confirma pedido pendente e trava a linha (cupom/semcupom)
$stmt = $pdo->prepare("
    SELECT id, status
      FROM {$tabela_vendas}
     WHERE id = :id AND status = 'pendente'
     FOR UPDATE
");

    $stmt->execute([':id' => $pedido_id]);
    $pedido = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$pedido) {
        throw new Exception('Pedido não encontrado ou não está pendente.');
    }

    // 2) Descobre como ler tamanho no item
    $tableItens = $tabela_itens;
    $tamCols = ['tamanho','tamanho_escolhido','tamanho_item','opcao_tamanho','tam'];
    $tamColFound = null;
    foreach ($tamCols as $cand) {
        if (columnExists($pdo, $tableItens, $cand)) { $tamColFound = $cand; break; }
    }
    $hasDetalhes = columnExists($pdo, $tableItens, 'detalhes');

    // SELECT dos itens (inclui pm.tamanho como dica)
    $selectTam = $tamColFound
        ? "vi.`{$tamColFound}` AS item_tamanho"
        : ($hasDetalhes ? "vi.`detalhes` AS item_detalhes" : "NULL AS item_tamanho");

   $sqlItens = "
  SELECT
    vi.id                 AS item_id,
    vi.produto_id,
    vi.modificacao_id,
    vi.quantidade,
    {$selectTam},
    p.id                  AS p_id,
    p.estoque_padrao      AS estoque_padrao_total,
    pm.id                 AS pm_id,
    pm.quantidade_estoque AS estoque_variacao_total,
    pm.tamanho            AS pm_tamanho_raw
  FROM {$tabela_itens} vi
  LEFT JOIN produto_modificacoes pm ON pm.id = vi.modificacao_id
  JOIN produtos p ON p.id = COALESCE(vi.produto_id, pm.produto_id)
 WHERE vi.{$fk_itens} = :pedido_id
  FOR UPDATE
";
    $stmt = $pdo->prepare($sqlItens);
    $stmt->execute([':pedido_id' => $pedido_id]);
    $itens = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!$itens) {
        throw new Exception('Nenhum item encontrado para este pedido.');
    }

    // 3) Validação / travas por tamanho
    foreach ($itens as &$it) {
        $qtd = (int)$it['quantidade'];

        // Deriva tamanho do item:
        $tam = '';
        if (array_key_exists('item_tamanho', $it)) {
            $tam = trim((string)$it['item_tamanho']);
        } elseif (array_key_exists('item_detalhes', $it)) {
            $tam = extractTamanhoFromDetalhes($it['item_detalhes']);
        }
        $it['_chosen_size'] = $tam;

        if (!empty($it['modificacao_id'])) {
            // -------- ITEM COM VARIAÇÃO --------
            $dispTotal = (int)($it['estoque_variacao_total'] ?? 0);
            if ($qtd > $dispTotal) {
                throw new Exception("Estoque total insuficiente na variação {$it['modificacao_id']}: disponível {$dispTotal}, solicitado {$qtd}.");
            }

            if ($tam !== '') {
                // trava e valida tamanho específico
                $stmtTam = $pdo->prepare("
                    SELECT id, estoque
                      FROM produto_mod_tamanhos
                     WHERE modificacao_id = :mod_id AND tamanho = :tam
                     FOR UPDATE
                ");
                $stmtTam->execute([':mod_id' => $it['modificacao_id'], ':tam' => $tam]);
                $rowTam = $stmtTam->fetch(PDO::FETCH_ASSOC);
                if (!$rowTam) {
                    throw new Exception("Tamanho '{$tam}' não encontrado para a variação {$it['modificacao_id']}.");
                }
                if ($qtd > (int)$rowTam['estoque']) {
                    throw new Exception("Estoque insuficiente no tamanho '{$tam}' da variação {$it['modificacao_id']}.");
                }
                $it['_tam_table'] = 'produto_mod_tamanhos';
                $it['_tam_row_id'] = (int)$rowTam['id'];

            } else {
                // sem tamanho informado → decidir de forma segura
                // 3.1) só existe UM tamanho?
                $one = getSingleSizeRow($pdo, 'produto_mod_tamanhos', 'modificacao_id', $it['modificacao_id']);
                if ($one) {
                    if ($qtd > (int)$one['estoque']) {
                        throw new Exception("Estoque insuficiente no único tamanho da variação {$it['modificacao_id']} (disp. {$one['estoque']}).");
                    }
                    $it['_tam_table'] = 'produto_mod_tamanhos';
                    $it['_tam_row_id'] = (int)$one['id'];
                } else {
                    // 3.2) vários tamanhos → busque todos e filtre por estoque suficiente
                    $stmtTamAll = $pdo->prepare("
                        SELECT id, tamanho, estoque
                          FROM produto_mod_tamanhos
                         WHERE modificacao_id = :mod_id
                         FOR UPDATE
                    ");
                    $stmtTamAll->execute([':mod_id' => $it['modificacao_id']]);
                    $rowsTam = $stmtTamAll->fetchAll(PDO::FETCH_ASSOC);
                    if (!$rowsTam) {
                        throw new Exception("Sem linhas de tamanho para a variação {$it['modificacao_id']}.");
                    }
                    $ok = array_values(array_filter($rowsTam, fn($r) => (int)$r['estoque'] >= $qtd));

                    if (count($ok) === 1) {
                        // só um tamanho atende → use-o
                        $it['_tam_table'] = 'produto_mod_tamanhos';
                        $it['_tam_row_id'] = (int)$ok[0]['id'];
                    } elseif (count($ok) > 1) {
                        // 3.3) mais de um atende → tentar inferir pelo pm_tamanho_raw se for único
                        $raw = trim((string)($it['pm_tamanho_raw'] ?? ''));
                        if ($raw !== '' && strpos($raw, ',') === false) {
                            $target = mb_strtolower($raw, 'UTF-8');
                            $chosen = null;
                            foreach ($ok as $row) {
                                if (mb_strtolower((string)$row['tamanho'], 'UTF-8') === $target) { $chosen = $row; break; }
                            }
                            if ($chosen) {
                                $it['_tam_table'] = 'produto_mod_tamanhos';
                                $it['_tam_row_id'] = (int)$chosen['id'];
                            } else {
                                throw new Exception("Há múltiplos tamanhos com estoque suficiente na variação {$it['modificacao_id']} e não foi possível inferir qual usar (pm.tamanho='{$raw}').");
                            }
                        } else {
                            throw new Exception("Há múltiplos tamanhos com estoque suficiente na variação {$it['modificacao_id']}, mas o item não trouxe tamanho e pm.tamanho é ambíguo.");
                        }
                    } else {
                        // nenhum tamanho tem estoque suficiente
                        $estoques = array_map(fn($r)=>$r['tamanho'].':'.$r['estoque'], $rowsTam);
                        throw new Exception("Nenhum tamanho da variação {$it['modificacao_id']} possui estoque suficiente (qtd={$qtd}). Estoques: ".implode(', ',$estoques));
                    }
                }
            }

        } else {
            // -------- ITEM DO PRODUTO PADRÃO --------
            $dispTotal = (int)($it['estoque_padrao_total'] ?? 0);
            if ($qtd > $dispTotal) {
                throw new Exception("Estoque total insuficiente no produto {$it['p_id']}: disponível {$dispTotal}, solicitado {$qtd}.");
            }

            if ($tam !== '') {
                $stmtTam = $pdo->prepare("
                    SELECT id, estoque
                      FROM produto_padrao_tamanhos
                     WHERE produto_id = :pid AND tamanho = :tam
                     FOR UPDATE
                ");
                $stmtTam->execute([':pid' => $it['p_id'], ':tam' => $tam]);
                $rowTam = $stmtTam->fetch(PDO::FETCH_ASSOC);
                if (!$rowTam) {
                    throw new Exception("Tamanho '{$tam}' não encontrado para o produto {$it['p_id']}.");
                }
                if ($qtd > (int)$rowTam['estoque']) {
                    throw new Exception("Estoque insuficiente no tamanho '{$tam}' do produto {$it['p_id']}: disponível {$rowTam['estoque']}, solicitado {$qtd}.");
                }
                $it['_tam_table'] = 'produto_padrao_tamanhos';
                $it['_tam_row_id'] = (int)$rowTam['id'];
            } else {
                // sem tamanho → tenta caso de produto com APENAS UM tamanho
                $one = getSingleSizeRow($pdo, 'produto_padrao_tamanhos', 'produto_id', $it['p_id']);
                if ($one) {
                    if ($qtd > (int)$one['estoque']) {
                        throw new Exception("Estoque insuficiente no único tamanho do produto {$it['p_id']} (disp. {$one['estoque']}).");
                    }
                    $it['_tam_table'] = 'produto_padrao_tamanhos';
                    $it['_tam_row_id'] = (int)$one['id'];
                } else {
                    throw new Exception("O item do produto {$it['p_id']} não trouxe tamanho e há múltiplos tamanhos. Não é possível aprovar sem tamanho.");
                }
            }
        }
    }
    unset($it);

    // 4) Baixa (total + tamanho) e incrementa vendas
    foreach ($itens as $it) {
        $qtd = (int)$it['quantidade'];

        if (!empty($it['modificacao_id'])) {
            // total da variação
            $stmt = $pdo->prepare("
                UPDATE produto_modificacoes
                   SET quantidade_estoque = GREATEST(0, COALESCE(quantidade_estoque,0) - :qtd)
                 WHERE id = :mod_id
            ");
            $stmt->execute([':qtd' => $qtd, ':mod_id' => $it['modificacao_id']]);
            if ($stmt->rowCount() === 0) {
                throw new Exception("Falha ao atualizar estoque total da variação {$it['modificacao_id']}.");
            }
            // tamanho da variação
            $stmt = $pdo->prepare("
                UPDATE produto_mod_tamanhos
                   SET estoque = GREATEST(0, COALESCE(estoque,0) - :qtd)
                 WHERE id = :id
            ");
            $stmt->execute([':qtd' => $qtd, ':id' => $it['_tam_row_id']]);
            if ($stmt->rowCount() === 0) {
                throw new Exception("Falha ao atualizar estoque do tamanho da variação {$it['modificacao_id']}.");
            }

        } else {
            // total do produto
            $stmt = $pdo->prepare("
                UPDATE produtos
                   SET estoque_padrao = GREATEST(0, COALESCE(estoque_padrao,0) - :qtd)
                 WHERE id = :prod_id
            ");
            $stmt->execute([':qtd' => $qtd, ':prod_id' => $it['p_id']]);
            if ($stmt->rowCount() === 0) {
                throw new Exception("Falha ao atualizar estoque total do produto {$it['p_id']}.");
            }
            // tamanho do produto
            $stmt = $pdo->prepare("
                UPDATE produto_padrao_tamanhos
                   SET estoque = GREATEST(0, COALESCE(estoque,0) - :qtd)
                 WHERE id = :id
            ");
            $stmt->execute([':qtd' => $qtd, ':id' => $it['_tam_row_id']]);
            if ($stmt->rowCount() === 0) {
                throw new Exception("Falha ao atualizar estoque do tamanho do produto {$it['p_id']}.");
            }
        }

        // vendas do produto
        $stmt = $pdo->prepare("
            UPDATE produtos
               SET quantidade_vendas = COALESCE(quantidade_vendas,0) + :qtd
             WHERE id = :prod_id
        ");
        $stmt->execute([':qtd' => $qtd, ':prod_id' => $it['p_id']]);
    }

   

// 5) Atualiza status do pedido
$stmt = $pdo->prepare("
    UPDATE {$tabela_vendas}
       SET status = 'aprovado',
           data_aprovacao = NOW()
     WHERE id = :id
");


    $stmt->execute([':id' => $pedido_id]);

    $pdo->commit();

    // === PUSH: notificar admins que a venda foi aprovada ===
    try {
       $st = $pdo->prepare("SELECT valor_venda FROM {$tabela_vendas} WHERE id = ?");
$st->execute([$pedido_id]);
$valorVenda = (float) ($st->fetchColumn() ?: 0);
        $vapid = [
          'VAPID' => [
            'subject'    => 'mailto:suporte@seusite.com',
            'publicKey'  => 'BNHupN3ZWkX1pRbWmmFbHmKeJr_exfkirkUIJUi6Iq8XAVihBahsCwARFLDBt6xo5tlWUkvYDqrlhbobq_wHa6s',
            'privateKey' => '0Y2-ILas03bmUyAhxP7sbcqqnP8GbJFmYY5hURyjztM',
          ],
        ];

        $payload = [
          'title' => 'Venda aprovada ✅',
          'body'  => "Pedido #{$pedido_id} aprovado. Valor: R$ " . number_format($valorVenda, 2, ',', '.'),
          'icon'  => '../icon-192.png',
          'url'   => './pedido-detalhes.php?id=' . $pedido_id . '&tipo=' . $tipo,
        ];

        push_to_all_admins($pdo, $payload, $vapid);
    } catch (Throwable $e) {
        error_log("Falha ao enviar push do pedido #{$pedido_id}: " . $e->getMessage());
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log("Erro na aprovação do pedido #{$pedido_id}: ".$e->getMessage());

    $param = (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'],'pedido-detalhes.php') !== false)
        ? "pedido-detalhes.php?id={$pedido_id}&erro=".urlencode($e->getMessage())
        : "pedidos.php?erro=".urlencode($e->getMessage());

    header("Location: {$param}");
    exit;
}
function dbg_log($msg) { error_log('[PUSH_USER] ' . $msg); }

// === PUSH: notificar o CLIENTE (pedido aprovado) ===
// === PUSH: notificar o CLIENTE (pedido aprovado) ===
try {
    // 1) descobrir coluna do usuário
    $userCol = null;
    foreach (['user_id','usuario_id','cliente_id','id_usuario','id_cliente'] as $c) {
        if (columnExists($pdo, $tabela_vendas, $c)) { $userCol = $c; break; }
    }
    dbg_log("tabela={$tabela_vendas} userCol=" . ($userCol ?: 'NULL'));

    if ($userCol) {
        // 2) buscar uid/código
        $cols = "$userCol AS uid";
        if (columnExists($pdo, $tabela_vendas, 'codigo')) $cols .= ", codigo";
        $st = $pdo->prepare("SELECT $cols FROM {$tabela_vendas} WHERE id = :id");
        $st->execute([':id' => $pedido_id]);
        $info = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $uid = (int)($info['uid'] ?? 0);
        $codigo = $info['codigo'] ?? $pedido_id;
        dbg_log("pedido={$pedido_id} uid={$uid}");

        if ($uid > 0) {
            // 3) conferir se o usuário tem inscrição
            $stc = $pdo->prepare("SELECT COUNT(*) FROM user_push_subscriptions WHERE user_id = :u");
            $stc->execute([':u'=>$uid]);
            $qtdSubs = (int)$stc->fetchColumn();
            dbg_log("user_subs={$qtdSubs}");
            if ($qtdSubs === 0) {
                dbg_log("SEM INSCRIÇÃO: o cliente ainda não aceitou push no site público.");
            } else {
                // 4) enviar
                $payloadUser = [
                    'title' => 'Pedido aprovado 🎉',
                    'body'  => "Seu pedido #{$codigo} foi aprovado.",
                    'icon'  => '/assets/icon-192.png',
                    'url'   => '/meus-pedidos.php?id='.(int)$pedido_id,
                ];
                $res = push_to_user($pdo, $uid, $payloadUser, $vapid);
                dbg_log("enviado total={$res['total']} ok={$res['ok']} fail={$res['fail']} removed={$res['removed']}");
                foreach (($res['logs'] ?? []) as $ln) dbg_log($ln);
            }
        } else {
            dbg_log("NÃO ENCONTROU UID para o pedido {$pedido_id}");
        }
    } else {
        dbg_log("NÃO HÁ COLUNA DE USUÁRIO em {$tabela_vendas}");
    }
} catch (Throwable $e) {
    error_log("Falha ao enviar push ao cliente do pedido #{$pedido_id}: ".$e->getMessage());
}


// Log fora da transação
try {
    $admin_id = $_SESSION['admin_id'] ?? 0;
   $stmt = $pdo->prepare("
    INSERT INTO Logs (admin_id, acao, tabela_afetada, registro_id, detalhes)
    VALUES (:admin, 'aprovação', :tab, :id, :det)
");
$stmt->execute([
    ':admin' => $admin_id,
    ':tab'   => $tabela_vendas,
    ':id'    => $pedido_id,
    ':det'   => "Aprovação de pedido #{$pedido_id} ({$tabela_vendas}) - Estoque total e por tamanho baixados"
]);

} catch (Throwable $e) {
    error_log("Erro ao gravar log de aprovação do pedido #{$pedido_id}: ".$e->getMessage());
}

$redirect = (
  isset($_SERVER['HTTP_REFERER']) &&
  strpos($_SERVER['HTTP_REFERER'],'pedido-detalhes.php') !== false
)
  ? "pedido-detalhes.php?id={$pedido_id}&tipo={$tipo}&sucesso=aprovado"
  : "pedidos.php?sucesso=aprovado";

header("Location: {$redirect}");
exit;

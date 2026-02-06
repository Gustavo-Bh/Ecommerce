<?php
require_once '../config/database.php';
require_once 'includes/auth.php';

verificarAutenticacao();

// Base do app no disco e na URL (funciona em subpasta ex.: /LoginAmorAmora)
$APP_BASE_DIR = rtrim(realpath(__DIR__ . '/..'), '/\\');                  // .../LoginAmorAmora
$APP_BASE_URL = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/'); // /LoginAmorAmora ou ''

function registrarErro(string $mensagem, ?Throwable $exception = null): void {
    $data = date('Y-m-d H:i:s');
    $erro = "[$data] $mensagem";
    if ($exception) $erro .= " - " . $exception->getMessage();
    error_log($erro . PHP_EOL, 3, '../logs/erros.log');
}

function moneyToDecimal(?string $s): ?string {
    $s = trim((string)$s);
    if ($s === '') return null;
    $s = preg_replace('/[^\d,.\-]/', '', $s);
    $s = str_replace(['.', ' '], '', $s);
    $s = str_replace(',', '.', $s);
    if ($s === '' || !is_numeric($s)) return null;
    return number_format((float)$s, 2, '.', '');
}

function moneyToDecimalZero(?string $s): string {
    $v = moneyToDecimal($s);
    return $v === null ? '0.00' : $v;
}

function sanitizeNext(string $next): string {
    $base = basename(parse_url($next, PHP_URL_PATH) ?? '');
    $allowed = ['produtos.php','estoque.php'];
    return in_array($base, $allowed, true) ? $base : 'produtos.php';
}

function urlToFsPath(string $urlOrPath, string $APP_BASE_DIR, string $APP_BASE_URL): ?string {
    $p = trim($urlOrPath);
    if ($p === '') return null;
    if (preg_match('~^(?:https?://|data:)~i', $p)) return null;

    $p = '/' . ltrim($p, '/');

    if ($APP_BASE_URL !== '' && strpos($p, $APP_BASE_URL . '/') === 0) {
        $p = substr($p, strlen($APP_BASE_URL));
        $p = '/' . ltrim($p, '/');
    }

    return $APP_BASE_DIR . $p;
}

/**
 * Monta rows (tamanho/estoque), soma e string "tamanho,tamanho..."
 * - remove vazios
 * - normaliza estoque >= 0
 * - mescla tamanhos repetidos somando estoque
 */
function buildSizeRows(array $tams, array $ests): array {
    $map = [];
    $soma = 0;

    $tams = array_values($tams);
    $ests = array_values($ests);
    $n = max(count($tams), count($ests));

    for ($k = 0; $k < $n; $k++) {
        $t = trim((string)($tams[$k] ?? ''));
        if ($t === '') continue;

        $e = isset($ests[$k]) ? (int)$ests[$k] : 0;
        if ($e < 0) $e = 0;

        if (!isset($map[$t])) $map[$t] = 0;
        $map[$t] += $e;
    }

    $rows = [];
    foreach ($map as $t => $e) {
        $rows[] = ['tamanho' => $t, 'estoque' => (int)$e];
        $soma += (int)$e;
    }

    $tamanho_str = implode(',', array_column($rows, 'tamanho'));
    return [$rows, $soma, $tamanho_str];
}

function syncModTamanhos(PDO $pdo, int $mod_id, array $rows): void {
    $pdo->prepare("DELETE FROM produto_mod_tamanhos WHERE modificacao_id = :mid")
        ->execute([':mid' => $mod_id]);

    if (!$rows) return;

    $ins = $pdo->prepare("
        INSERT INTO produto_mod_tamanhos (modificacao_id, tamanho, estoque)
        VALUES (:mid, :tamanho, :estoque)
    ");

    foreach ($rows as $r) {
        $ins->execute([
            ':mid'     => $mod_id,
            ':tamanho' => $r['tamanho'],
            ':estoque' => (int)$r['estoque'],
        ]);
    }
}

function deleteModsNotIn(PDO $pdo, int $produto_id, array $keepIds): void {
    $keepIds = array_values(array_unique(array_map('intval', $keepIds)));

    if (count($keepIds) > 0) {
        $in = implode(',', array_fill(0, count($keepIds), '?'));
        $stmt = $pdo->prepare("SELECT id FROM produto_modificacoes WHERE produto_id = ? AND id NOT IN ($in)");
        $stmt->execute(array_merge([$produto_id], $keepIds));
    } else {
        $stmt = $pdo->prepare("SELECT id FROM produto_modificacoes WHERE produto_id = ?");
        $stmt->execute([$produto_id]);
    }

    $toDelete = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    if (!$toDelete) return;

    $inDel = implode(',', array_fill(0, count($toDelete), '?'));
    $pdo->prepare("DELETE FROM produto_mod_tamanhos WHERE modificacao_id IN ($inDel)")->execute($toDelete);

    // (ids...) + produto_id
    $pdo->prepare("DELETE FROM produto_modificacoes WHERE id IN ($inDel) AND produto_id = ?")
        ->execute(array_merge($toDelete, [$produto_id]));
}

/** Lê colunas (para não quebrar caso você tenha removido colunas do DB). */
function getTableColumns(PDO $pdo, string $table): array {
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
        $cols = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cols[$r['Field']] = true;
        }
        return $cols;
    } catch (Throwable $e) {
        // fallback: assume "padrão antigo" (não impede o resto; só evita crash)
        return [];
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: produtos.php');
    exit;
}

$id    = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$isNew = ($id === 0);

// redirect seguro
$next = sanitizeNext($_POST['next'] ?? 'produtos.php');

// campos produto
$codigo    = trim($_POST['codigo'] ?? '');
$nome      = trim($_POST['nome'] ?? '');
$tipo      = trim($_POST['tipo'] ?? '');
$tags      = trim($_POST['tags'] ?? '');
$descricao = trim($_POST['descricao'] ?? '');

$item_no = trim($_POST['item_no'] ?? '');
$item_no = mb_substr($item_no, 0, 50, 'UTF-8');
if ($item_no === '') $item_no = ''; // garante NOT NULL


$preco       = moneyToDecimalZero($_POST['preco'] ?? null);
$preco_custo = moneyToDecimalZero($_POST['preco_custo'] ?? null);

// validação mínima
if ($codigo === '' || $nome === '' || $tipo === '') {
    $q = $id > 0 ? ('?id='.(int)$id) : '';
    $sep = ($q === '') ? '?' : '&';
    header('Location: produto-form.php'
        . $q
        . $sep . 'erro=geral'
        . '&debug=' . urlencode('Campos obrigatórios faltando')
        . '&next=' . urlencode($next)
    );
    exit;
}

try {
    // sku duplicado
    if ($id === 0) {
        $stmt = $pdo->prepare("SELECT id FROM produtos WHERE codigo = :codigo LIMIT 1");
        $stmt->execute([':codigo' => $codigo]);
        if ($stmt->fetchColumn()) {
            header('Location: produto-form.php?erro=codigo&next=' . urlencode($next));
            exit;
        }
    } else {
        $stmt = $pdo->prepare("SELECT id FROM produtos WHERE codigo = :codigo AND id <> :id LIMIT 1");
        $stmt->execute([':codigo' => $codigo, ':id' => $id]);
        if ($stmt->fetchColumn()) {
            header('Location: produto-form.php?id='.(int)$id.'&erro=codigo&next=' . urlencode($next));
            exit;
        }
    }

    $pdo->beginTransaction();

    // ===== PRODUTO =====
    if ($id > 0) {
        $stmt = $pdo->prepare("
            UPDATE produtos
               SET codigo = :codigo,
                   `item_no` = :item_no,
                   nome = :nome,
                   tipo = :tipo,
                   preco = :preco,
                   preco_custo = :preco_custo,
                   tags = :tags,
                   descricao = :descricao
             WHERE id = :id
        ");
        $stmt->execute([
            ':id'          => $id,
            ':codigo'      => $codigo,
            ':item_no'     => $item_no,
            ':nome'        => $nome,
            ':tipo'        => $tipo,
            ':preco'       => $preco,
            ':preco_custo' => $preco_custo,
            ':tags'        => $tags,
            ':descricao'   => $descricao,
        ]);
    } else {
        $stmt = $pdo->prepare("
            INSERT INTO produtos (codigo, `item_no`, nome, tipo, preco, preco_custo, tags, descricao)
            VALUES (:codigo, :item_no, :nome, :tipo, :preco, :preco_custo, :tags, :descricao)
        ");
        $stmt->execute([
            ':codigo'      => $codigo,
            ':item_no'     => $item_no,
            ':nome'        => $nome,
            ':tipo'        => $tipo,
            ':preco'       => $preco,
            ':preco_custo' => $preco_custo,
            ':tags'        => $tags,
            ':descricao'   => $descricao,
        ]);
        $id = (int)$pdo->lastInsertId();
    }

    // ===== IMAGENS: remover =====
    if (isset($_POST['imagens_remover']) && is_array($_POST['imagens_remover'])) {
        foreach ($_POST['imagens_remover'] as $imagem_id) {
            $imagem_id = (int)$imagem_id;

            $stmt = $pdo->prepare("SELECT imagem_url FROM produto_imagens WHERE id = :id AND produto_id = :pid");
            $stmt->execute([':id' => $imagem_id, ':pid' => $id]);
            $img = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($img && !empty($img['imagem_url'])) {
                $fsPath = urlToFsPath($img['imagem_url'], $APP_BASE_DIR, $APP_BASE_URL);
                if ($fsPath && is_file($fsPath)) @unlink($fsPath);
            }

            $pdo->prepare("DELETE FROM produto_imagens WHERE id = :id AND produto_id = :pid")
                ->execute([':id' => $imagem_id, ':pid' => $id]);
        }
    }

    // ===== IMAGENS: upload =====
    if (isset($_FILES['imagens']) && !empty($_FILES['imagens']['name'][0])) {
        $diretorio_tipo = strtolower($tipo);

        $uploadRel = '/uploads/' . $diretorio_tipo . '/';
        $baseFs    = $APP_BASE_DIR . $uploadRel;
        $baseWeb   = ($APP_BASE_URL !== '' ? $APP_BASE_URL : '') . $uploadRel;

        if (!is_dir($baseFs) && !@mkdir($baseFs, 0775, true)) {
            registrarErro("Falha ao criar pasta de upload: $baseFs");
        }

        $stmt = $pdo->prepare("SELECT COALESCE(MAX(ordem),0) FROM produto_imagens WHERE produto_id = :produto_id");
        $stmt->execute([':produto_id' => $id]);
        $ordem = ((int)$stmt->fetchColumn()) + 1;

        $allowedImages = ['image/jpeg','image/png','image/gif','image/webp','image/avif'];
        $allowedVideos = ['video/mp4','video/webm','video/ogg','video/quicktime'];
        $allowed       = array_merge($allowedImages, $allowedVideos);

        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        foreach ($_FILES['imagens']['name'] as $k => $nomeArq) {
            if ($_FILES['imagens']['error'][$k] !== UPLOAD_ERR_OK) {
                registrarErro("Upload error={$_FILES['imagens']['error'][$k]} em $nomeArq");
                continue;
            }

            $tmp  = $_FILES['imagens']['tmp_name'][$k];
            $mime = finfo_file($finfo, $tmp) ?: '';

            if (!in_array($mime, $allowed, true)) {
                registrarErro("MIME não permitido ($mime) em $nomeArq");
                continue;
            }

            $ext = '';
            if (in_array($mime, $allowedImages, true)) {
                $imgType = @exif_imagetype($tmp);
                if ($imgType) $ext = ltrim(image_type_to_extension($imgType), '.');
                if ($ext === '' || $ext === false) $ext = strtolower(pathinfo($nomeArq, PATHINFO_EXTENSION)) ?: 'jpg';
                if ($ext === 'jpeg') $ext = 'jpg';
            } else {
                $ext = match ($mime) {
                    'video/mp4'       => 'mp4',
                    'video/webm'      => 'webm',
                    'video/ogg'       => 'ogv',
                    'video/quicktime' => 'mov',
                    default           => strtolower(pathinfo($nomeArq, PATHINFO_EXTENSION)) ?: 'mp4'
                };
            }

            $novo = sprintf('%s_%d_%d_%s.%s',
                $diretorio_tipo, (int)$id, (int)$ordem, bin2hex(random_bytes(3)), $ext
            );

            $fsDestino  = $baseFs . $novo;
            $webDestino = $baseWeb . $novo;

            if (!@move_uploaded_file($tmp, $fsDestino)) {
                registrarErro("move_uploaded_file falhou: tmp=$tmp -> $fsDestino");
                continue;
            }

            $pdo->prepare("
                INSERT INTO produto_imagens (produto_id, imagem_url, tipo, ordem)
                VALUES (:pid, :url, 'produto', :ordem)
            ")->execute([
                ':pid'   => $id,
                ':url'   => $webDestino,
                ':ordem' => $ordem,
            ]);

            $ordem++;
        }

        finfo_close($finfo);
    }

    // ===== MODIFICAÇÕES (VARIAÇÕES) =====
    // Observação: ignoramos completamente cor_padrao/material_padrao/observacoes_padrao/tamanho_padrao_itens...
    // e também ignoramos preco_custo_mod/preco_venda_mod (não usamos mais).
    $modCols = getTableColumns($pdo, 'produto_modificacoes');

    $mod_ids = array_values($_POST['modificacao_id'] ?? []);
    $cors    = array_values($_POST['cor'] ?? []);
    $mats    = array_values($_POST['material'] ?? []);
    $obs     = array_values($_POST['observacoes'] ?? []);

    // keys dos grupos de tamanho (ordem do POST)
    $sizeKeys = array_keys($_POST['tamanho'] ?? []);

    $keepIds = [];
    $total = max(count($mod_ids), count($cors), count($mats), count($obs));

    // se não veio nenhuma variação (bem raro por causa do JS), cria uma “vazia”
    if ($total === 0) $total = 1;

    for ($i = 0; $i < $total; $i++) {
        $mod_id = (int)($mod_ids[$i] ?? 0);

        $cor = trim((string)($cors[$i] ?? ''));
        $cor = ($cor !== '') ? mb_substr($cor, 0, 80, 'UTF-8') : null;

        $material = trim((string)($mats[$i] ?? ''));
        $material = ($material !== '') ? mb_substr($material, 0, 100, 'UTF-8') : null;

        $observacoes = trim((string)($obs[$i] ?? ''));
        $observacoes = ($observacoes !== '') ? $observacoes : null;

        $key = $sizeKeys[$i] ?? $i;

        $tams = array_values($_POST['tamanho'][$key] ?? []);
        $ests = array_values($_POST['estoque_tamanho'][$key] ?? []);
        [$rows, $soma, $tamanho_str] = buildSizeRows($tams, $ests);

        // se o card estiver totalmente vazio E existirem outros cards, ignora
        $temAlgo = ($cor !== null) || ($material !== null) || ($observacoes !== null) || (count($rows) > 0);
        if (!$temAlgo && $total > 1) {
            continue;
        }

        // monta SQL dinamicamente baseado nas colunas que existirem no DB
        $params = [
            ':pid'               => $id,
            ':tamanho'           => $tamanho_str,
            ':cor'               => $cor,
            ':material'          => $material,
            ':quantidade_estoque'=> (int)$soma,
            ':observacoes'       => $observacoes,
        ];

        // campos possíveis (só entra se a coluna existir)
        $setParts = [];
        $insCols  = ['produto_id'];
        $insVals  = [':pid'];

        $maybe = [
            'tamanho'            => [':tamanho', true],
            'cor'                => [':cor', true],
            'material'           => [':material', true],
            'quantidade_estoque' => [':quantidade_estoque', true],
            'observacoes'        => [':observacoes', true],

            // se existirem no seu DB, mantém setado:
            'quant_kilates'      => ['0', false],
            'peso'               => ['0', false],
            'ativo'              => ['1', false],

            // se ainda existirem no DB (mesmo você não usando), deixamos NULL (herda/preço do produto)
            'preco_custo'        => [':preco_custo', true],
            'preco_venda'        => [':preco_venda', true],
        ];

        if (!empty($modCols)) {
            // modo “colunas detectadas”
            foreach ($maybe as $col => [$val, $isParam]) {
                if (!isset($modCols[$col])) continue;

                if ($isParam) {
                    if ($col === 'preco_custo') { $params[':preco_custo'] = null; }
                    if ($col === 'preco_venda') { $params[':preco_venda'] = null; }

                    $setParts[] = "`$col` = $val";
                    $insCols[]  = "`$col`";
                    $insVals[]  = $val;
                } else {
                    $setParts[] = "`$col` = $val";
                    $insCols[]  = "`$col`";
                    $insVals[]  = $val;
                }
            }
        } else {
            // fallback (caso SHOW COLUMNS falhe): usa o “mínimo seguro” que seu form claramente usa
            $setParts = [
                "tamanho = :tamanho",
                "cor = :cor",
                "material = :material",
                "quantidade_estoque = :quantidade_estoque",
                "observacoes = :observacoes",
                "quant_kilates = 0",
                "peso = 0",
                "ativo = 1",
            ];
            $insCols = [
                "produto_id","tamanho","cor","material","quantidade_estoque","quant_kilates","peso","observacoes","ativo"
            ];
            $insVals = [
                ":pid",":tamanho",":cor",":material",":quantidade_estoque","0","0",":observacoes","1"
            ];
        }

        if ($mod_id > 0) {
            // update
            $params[':id'] = $mod_id;

            $sql = "
                UPDATE produto_modificacoes
                   SET " . implode(",\n                       ", $setParts) . "
                 WHERE id = :id AND produto_id = :pid
            ";
            $pdo->prepare($sql)->execute($params);
        } else {
            // insert
            $sql = "
                INSERT INTO produto_modificacoes (" . implode(', ', $insCols) . ")
                VALUES (" . implode(', ', $insVals) . ")
            ";
            $pdo->prepare($sql)->execute($params);
            $mod_id = (int)$pdo->lastInsertId();
        }

        // sempre sincroniza tamanhos/estoques na tabela normalizada
        syncModTamanhos($pdo, $mod_id, $rows);

        $keepIds[] = $mod_id;
    }

    // se por algum motivo tudo foi ignorado, garante pelo menos 1 modificação vazia
    if (!$keepIds) {
        $params = [
            ':pid'                => $id,
            ':tamanho'            => '',
            ':cor'                => null,
            ':material'           => null,
            ':quantidade_estoque' => 0,
            ':observacoes'        => null,
        ];

        if (!empty($modCols)) {
            $insCols  = ['produto_id'];
            $insVals  = [':pid'];

            $maybeMin = ['tamanho'=>':tamanho','cor'=>':cor','material'=>':material','quantidade_estoque'=>':quantidade_estoque','observacoes'=>':observacoes'];
            foreach ($maybeMin as $col => $ph) {
                if (!isset($modCols[$col])) continue;
                $insCols[] = "`$col`";
                $insVals[] = $ph;
            }
            if (isset($modCols['quant_kilates'])) { $insCols[]="`quant_kilates`"; $insVals[]="0"; }
            if (isset($modCols['peso']))         { $insCols[]="`peso`";         $insVals[]="0"; }
            if (isset($modCols['ativo']))        { $insCols[]="`ativo`";        $insVals[]="1"; }

            if (isset($modCols['preco_custo'])) { $insCols[]="`preco_custo`"; $insVals[]=":preco_custo"; $params[':preco_custo']=null; }
            if (isset($modCols['preco_venda'])) { $insCols[]="`preco_venda`"; $insVals[]=":preco_venda"; $params[':preco_venda']=null; }

            $sql = "INSERT INTO produto_modificacoes (" . implode(', ', $insCols) . ") VALUES (" . implode(', ', $insVals) . ")";
            $pdo->prepare($sql)->execute($params);
        } else {
            $pdo->prepare("
                INSERT INTO produto_modificacoes (produto_id, tamanho, cor, material, quantidade_estoque, quant_kilates, peso, observacoes, ativo)
                VALUES (:pid, :tamanho, :cor, :material, :quantidade_estoque, 0, 0, :observacoes, 1)
            ")->execute($params);
        }

        $mod_id = (int)$pdo->lastInsertId();
        $keepIds[] = $mod_id;
        syncModTamanhos($pdo, $mod_id, []);
    }

    // limpa do banco tudo que não veio mais no POST (variações removidas)
    deleteModsNotIn($pdo, $id, $keepIds);

    $pdo->commit();

    $sucesso = $isNew ? 'cadastro' : 'edicao';
    $sep = (strpos($next, '?') !== false) ? '&' : '?';
    header('Location: ' . $next . $sep . 'sucesso=' . $sucesso);
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    registrarErro("Erro ao salvar produto (ID: $id)", $e);

    $q = ($id > 0) ? ('?id='.(int)$id) : '';
    $sep = ($q === '') ? '?' : '&';

    header('Location: produto-form.php'
        . $q
        . $sep . 'erro=geral'
        . '&debug=' . urlencode($e->getMessage())
        . '&next=' . urlencode($next)
    );
    exit;
}

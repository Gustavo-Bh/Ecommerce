<?php
declare(strict_types=1);

/**
 * CART.PHP — VERSÃO CORRIGIDA
 * - Compatível com triggers (user_id OR session_id obrigatório)
 * - Respeita UNIQUE (user_id, is_aberto)
 * - Elimina corrida de carrinho duplicado
 * - Usa UMA fonte de verdade para guest SID (sessão)
 * - Não inicia sessão (controller é responsável)
 */

// =====================================================
// Helpers internos
// =====================================================
function cart_guest_sid(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Sessão não iniciada.');
    }
    if (empty($_SESSION['guest_sid'])) {
        $_SESSION['guest_sid'] = session_id();
    }
    return (string)$_SESSION['guest_sid'];
}

// =====================================================
// GET OU CREATE CARRINHO
// =====================================================
function cart_get_or_create(PDO $pdo, ?int $userId = null): array {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Sessão não iniciada. Chame iniciarSessao() antes.');
    }

    $sid = cart_guest_sid();

    // ==========================
    // USUÁRIO LOGADO
    // ==========================
    if (!empty($userId)) {

        // 1) Fecha carrinhos abertos extras (proteção contra corrida)
        $pdo->prepare("
            UPDATE carrinhos
               SET status = 'fechado'
             WHERE user_id = :uid
               AND status = 'aberto'
               AND id NOT IN (
                   SELECT id FROM (
                       SELECT id FROM carrinhos
                        WHERE user_id = :uid AND status = 'aberto'
                        ORDER BY id ASC
                        LIMIT 1
                   ) t
               )
        ")->execute([':uid' => $userId]);

        // 2) Busca carrinho aberto
        $st = $pdo->prepare("
            SELECT *
              FROM carrinhos
             WHERE user_id = :uid
               AND status = 'aberto'
             LIMIT 1
        ");
        $st->execute([':uid' => $userId]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        if ($c) return $c;

        // 3) Cria carrinho (COM session_id para satisfazer trigger)
        $pdo->prepare("
            INSERT INTO carrinhos (user_id, session_id, status)
            VALUES (:uid, :sid, 'aberto')
        ")->execute([
            ':uid' => $userId,
            ':sid' => $sid
        ]);

        $id = (int)$pdo->lastInsertId();
        $st = $pdo->prepare("SELECT * FROM carrinhos WHERE id = :id");
        $st->execute([':id' => $id]);
        $c = $st->fetch(PDO::FETCH_ASSOC);

        if (!$c) {
            throw new RuntimeException('Falha ao criar carrinho do usuário.');
        }
        return $c;
    }

    // ==========================
    // CONVIDADO (SESSION_ID)
    // ==========================
    $st = $pdo->prepare("
        SELECT *
          FROM carrinhos
         WHERE session_id = :sid
           AND status = 'aberto'
         LIMIT 1
    ");
    $st->execute([':sid' => $sid]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if ($c) return $c;

    // cria (trata corrida silenciosamente)
    try {
        $pdo->prepare("
            INSERT INTO carrinhos (session_id, status)
            VALUES (:sid, 'aberto')
        ")->execute([':sid' => $sid]);
    } catch (Throwable $e) {
        // ignore (corrida)
    }

    $st->execute([':sid' => $sid]);
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) {
        throw new RuntimeException('Falha ao criar carrinho do convidado.');
    }
    return $c;
}

// =====================================================
// LISTAR ITENS
// =====================================================
function cart_list_items(PDO $pdo, int $carrinhoId): array {
    $sql = "
        SELECT
            ci.id AS item_id,
            ci.produto_id,
            ci.modificacao_id,
            ci.tamanho,
            ci.quantidade,
            ci.preco_unitario,

            p.nome AS produto_nome,

            -- se houver modificação, usa os campos dela; senão devolve vazio
            COALESCE(pm.tamanho, NULLIF(ci.tamanho,'')) AS tamanho_exibicao,
            COALESCE(pm.cor, '')      AS cor,
            COALESCE(pm.material, '') AS material,

            (
              SELECT pi.imagem_url
                FROM produto_imagens pi
               WHERE pi.produto_id = p.id
               ORDER BY pi.principal DESC, pi.ordem ASC, pi.id ASC
               LIMIT 1
            ) AS imagem_principal

        FROM carrinho_itens ci
        JOIN produtos p ON p.id = ci.produto_id
        LEFT JOIN produto_modificacoes pm
               ON pm.id = ci.modificacao_id
              AND ci.modificacao_id <> 0
        WHERE ci.carrinho_id = :cid
        ORDER BY ci.id DESC
    ";
    $st = $pdo->prepare($sql);
    $st->execute([':cid' => $carrinhoId]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}

// =====================================================
// MERGE GUEST → USER (CORRIGIDO)
// =====================================================
function cart_merge_guest_into_user(PDO $pdo, int $userId, string $oldSid): void {
    $pdo->beginTransaction();
    try {
        // carrinho guest
        $st = $pdo->prepare("
            SELECT * FROM carrinhos
             WHERE session_id = :sid
               AND status = 'aberto'
             LIMIT 1
        ");
        $st->execute([':sid' => $oldSid]);
        $guest = $st->fetch(PDO::FETCH_ASSOC);
        if (!$guest) {
            $pdo->commit();
            return;
        }

        // carrinho user (garante único)
        $userCart = cart_get_or_create($pdo, $userId);

        // move itens
        $it = $pdo->prepare("
            SELECT produto_id, modificacao_id, tamanho, quantidade, preco_unitario
              FROM carrinho_itens
             WHERE carrinho_id = :cid
        ");
        $it->execute([':cid' => $guest['id']]);
        foreach ($it->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $pdo->prepare("
    INSERT INTO carrinho_itens
      (carrinho_id, produto_id, modificacao_id, tamanho, quantidade, preco_unitario)
    VALUES (?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
      quantidade = carrinho_itens.quantidade + VALUES(quantidade),
      preco_unitario = VALUES(preco_unitario)
")->execute([
    (int)$userCart['id'],
    (int)$r['produto_id'],
    (int)($r['modificacao_id'] ?? 0),
    (string)($r['tamanho'] ?? ''),
    (int)$r['quantidade'],
    (float)$r['preco_unitario']
]);

        }

        // copia frete se existir
        if (!empty($guest['frete_servico']) && (float)$guest['frete_valor'] > 0) {
            $pdo->prepare("
                UPDATE carrinhos
                   SET frete_cep = :cep,
                       frete_valor = :valor,
                       frete_servico = :serv,
                       frete_service_id = :sid,
                       frete_cotacoes = :cot
                 WHERE id = :id
            ")->execute([
                ':cep'   => $guest['frete_cep'],
                ':valor' => $guest['frete_valor'],
                ':serv'  => $guest['frete_servico'],
                ':sid'   => $guest['frete_service_id'],
                ':cot'   => $guest['frete_cotacoes'],
                ':id'    => $userCart['id'],
            ]);
        }

        // remove carrinho guest
        $pdo->prepare("DELETE FROM carrinhos WHERE id = :id")
            ->execute([':id' => $guest['id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// =====================================================
// SALVAR FRETE
// =====================================================
function cart_save_shipping(
    PDO $pdo,
    int $carrinhoId,
    string $cep,
    float $valor,
    string $serviceName,
    string $serviceId,
    array $cotacoes
): void {
    $pdo->prepare("
        UPDATE carrinhos
           SET frete_cep = :cep,
               frete_valor = :valor,
               frete_servico = :serv,
               frete_service_id = :sid,
               frete_cotacoes = :cot
         WHERE id = :id
    ")->execute([
        ':cep'   => $cep,
        ':valor' => number_format($valor, 2, '.', ''),
        ':serv'  => $serviceName,
        ':sid'   => $serviceId,
        ':cot'   => json_encode($cotacoes, JSON_UNESCAPED_UNICODE),
        ':id'    => $carrinhoId
    ]);
}

// =====================================================
// COUNT ITENS
// =====================================================
function cart_count_items(PDO $pdo, int $carrinhoId): int {
    $st = $pdo->prepare("
        SELECT COALESCE(SUM(quantidade),0)
          FROM carrinho_itens
         WHERE carrinho_id = :cid
    ");
    $st->execute([':cid' => $carrinhoId]);
    return (int)$st->fetchColumn();
}

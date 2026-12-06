<?php
// helpers/limite_acesso_cliente.php

require_once __DIR__ . '/../config.php';

/**
 * Registra uma solicitação de acesso ao Meu Perfil.
 *
 * Retorna true se permitida ou false se o limite foi atingido.
 * Não gera nem envia códigos de WhatsApp.
 */
function registrarSolicitacaoAcessoCliente(
    PDO $db,
    int $barbeariaId
): bool {
    if ($barbeariaId <= 0) {
        return false;
    }

    $config = agendaConfig();
    $chave = $config['cliente_acesso_hmac_key'] ?? '';

    if (
        !is_string($chave) ||
        !preg_match('/^[a-f0-9]{64}$/', $chave)
    ) {
        throw new RuntimeException(
            'Chave de controle de acesso inválida.'
        );
    }

    // Usa o endereço da conexão direta.
    // Não confia em cabeçalhos enviados pelo visitante.
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';

    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        throw new RuntimeException(
            'Origem da solicitação indisponível.'
        );
    }

    $origemHash = hash_hmac(
        'sha256',
        $ip,
        $chave
    );

    if ($db->inTransaction()) {
        throw new RuntimeException(
            'Esta operação requer transação independente.'
        );
    }

    $db->beginTransaction();

    try {
        // Serializa solicitações da mesma barbearia.
        $stmt = $db->prepare("
            SELECT id
            FROM barbearias
            WHERE id = ?
              AND ativo = 1
            FOR UPDATE
        ");

        $stmt->execute([$barbeariaId]);

        if (!$stmt->fetchColumn()) {
            $db->rollBack();
            return false;
        }

        $stmt = $db->prepare("
            SELECT
                COUNT(*) AS total_hora,
                COALESCE(
                    SUM(
                        criado_em >=
                        DATE_SUB(NOW(), INTERVAL 1 MINUTE)
                    ),
                    0
                ) AS total_minuto
            FROM cliente_acesso_solicitacoes
            WHERE origem_hash = ?
              AND barbearia_id = ?
              AND criado_em >=
                  DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");

        $stmt->execute([
            $origemHash,
            $barbeariaId
        ]);

        $controle = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            (int)$controle['total_hora'] >= 10 ||
            (int)$controle['total_minuto'] >= 3
        ) {
            $db->commit();
            return false;
        }
        // Limite global de solicitações por barbearia.
        // Inclui todas as origens, evitando excesso de
        // requisições distribuídas entre IPs diferentes.
        $stmt = $db->prepare("
            SELECT
                COUNT(*) AS total_hora,
                COALESCE(
                    SUM(
                        criado_em >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
                    ),
                    0
                ) AS total_minuto
            FROM cliente_acesso_solicitacoes
            WHERE barbearia_id = ?
            AND criado_em >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");

        $stmt->execute([$barbeariaId]);

        $controleGlobal = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            (int)$controleGlobal['total_hora'] >= 100 ||
            (int)$controleGlobal['total_minuto'] >= 15
        ) {
            $db->commit();
            return false;
        }

        $stmt = $db->prepare("
            INSERT INTO cliente_acesso_solicitacoes (
                origem_hash,
                barbearia_id
            )
            VALUES (?, ?)
        ");

        $stmt->execute([
            $origemHash,
            $barbeariaId
        ]);

        $db->commit();
        return true;

    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $e;
    }
}
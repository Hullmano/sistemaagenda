<?php
// helpers/codigo_acesso_cliente.php

/**
 * Gera um código numérico de seis dígitos.
 * O código em texto simples deve ser usado somente no envio.
 */
function gerarCodigoAcessoCliente(): string
{
    return (string) random_int(100000, 999999);
}

/**
 * Produz um hash seguro para armazenar no banco.
 */
function criarHashCodigoCliente(string $codigo): string
{
    return password_hash($codigo, PASSWORD_DEFAULT);
}

/**
 * Verifica o código informado pelo cliente.
 */
function verificarCodigoAcessoCliente(
    string $codigo,
    string $hash
): bool {
    return password_verify($codigo, $hash);
}
/**
 * Cria um código temporário de acesso ao perfil.
 *
 * Ainda não envia WhatsApp.
 */
function registrarCodigoAcessoCliente(
    PDO $db,
    int $barbeariaId,
    int $clienteId
): array {
    if ($barbeariaId <= 0 || $clienteId <= 0) {
        throw new InvalidArgumentException(
            'Identificadores inválidos.'
        );
    }

    if ($db->inTransaction()) {
        throw new RuntimeException(
            'Esta operação requer uma transação independente.'
        );
    }

    $db->beginTransaction();

    try {
        // Serializa solicitações para o mesmo cliente.
        $stmt = $db->prepare("
            SELECT id
            FROM clientes
            WHERE id = ?
              AND barbearia_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$clienteId, $barbeariaId]);

        if (!$stmt->fetchColumn()) {
            throw new RuntimeException(
                'Não foi possível solicitar o código.'
            );
        }

        // Consulta os limites usando o relógio do MySQL.
        $stmt = $db->prepare("
            SELECT
                COUNT(*) AS total,
                COALESCE(
                    MAX(criado_em) >
                    DATE_SUB(NOW(), INTERVAL 60 SECOND),
                    0
                ) AS aguardar
            FROM cliente_codigos_acesso
            WHERE barbearia_id = ?
              AND cliente_id = ?
              AND criado_em >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
        ");

        $stmt->execute([$barbeariaId, $clienteId]);
        $controle = $stmt->fetch(PDO::FETCH_ASSOC);

        if ((int)$controle['total'] >= 3) {
            throw new RuntimeException(
                'Limite de solicitações atingido. Tente novamente mais tarde.'
            );
        }

        if ((int)$controle['aguardar'] === 1) {
            throw new RuntimeException(
                'Aguarde um minuto antes de solicitar outro código.'
            );
        }

        // Invalida códigos anteriores ainda não utilizados.
        // A operação ocorre dentro da transação já iniciada.
        $stmt = $db->prepare("
            UPDATE cliente_codigos_acesso
            SET expira_em = NOW()
            WHERE barbearia_id = ?
            AND cliente_id = ?
            AND utilizado_em IS NULL
            AND expira_em > NOW()
        ");

        $stmt->execute([
            $barbeariaId,
            $clienteId
        ]);

        $codigo = gerarCodigoAcessoCliente();
        $hash = criarHashCodigoCliente($codigo);

        $stmt = $db->prepare("
            INSERT INTO cliente_codigos_acesso (
                barbearia_id,
                cliente_id,
                codigo_hash,
                expira_em
            )
            VALUES (
                ?, ?, ?,
                DATE_ADD(NOW(), INTERVAL 5 MINUTE)
            )
        ");

        $stmt->execute([
        $barbeariaId,
        $clienteId,
        $hash
    ]);

    $codigoId = (int)$db->lastInsertId();

    if ($codigoId <= 0) {
        throw new RuntimeException(
            'Não foi possível identificar o código gerado.'
        );
    }

    $db->commit();

    return [
        'id' => $codigoId,
        'codigo' => $codigo
    ];

    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $e;
    }
}
/**
 * Verifica um código temporário de acesso.
 * Retorna true somente quando o código é válido.
 */
function validarCodigoAcessoCliente(
    PDO $db,
    int $barbeariaId,
    int $clienteId,
    int $codigoId,
    string $codigo
): bool {
    if ($codigoId <= 0) {
        return false;
    }
    if (!preg_match('/^[0-9]{6}$/', $codigo)) {
        return false;
    }

    $db->beginTransaction();

    try {
        $stmt = $db->prepare("
            SELECT
            id,
            codigo_hash,
            expira_em,
            tentativas,
            utilizado_em,
            status_envio,
            (expira_em <= NOW()) AS expirado
            FROM cliente_codigos_acesso
            WHERE barbearia_id = ?
            AND cliente_id = ?
            AND id = ?
            AND status_envio = 'enviado'
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->execute([$barbeariaId, $clienteId, $codigoId]);
        $registro = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            !$registro ||
            $registro['status_envio'] !== 'enviado' ||
            $registro['utilizado_em'] !== null ||
            (int)$registro['tentativas'] >= 5 ||
            (int)$registro['expirado'] === 1
        ) {
            $db->commit();
            return false;
        }

        if (!verificarCodigoAcessoCliente(
            $codigo,
            $registro['codigo_hash']
        )) {
            $stmt = $db->prepare("
                UPDATE cliente_codigos_acesso
                SET tentativas = tentativas + 1
                WHERE id = ?
            ");
            $stmt->execute([(int)$registro['id']]);

            $db->commit();
            return false;
        }

        $stmt = $db->prepare("
            UPDATE cliente_codigos_acesso
            SET utilizado_em = NOW()
            WHERE id = ?
        ");
        $stmt->execute([(int)$registro['id']]);

        $db->commit();
        return true;

    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $e;
    }
}


/**
 * Registra o resultado do envio do OTP.
 * Quando o novo envio é aceito, invalida códigos anteriores.
 */
function atualizarStatusEnvioCodigoCliente(
    PDO $db,
    int $codigoId,
    int $barbeariaId,
    int $clienteId,
    bool $envioAceito
): bool {
    if (
        $codigoId <= 0 ||
        $barbeariaId <= 0 ||
        $clienteId <= 0
    ) {
        return false;
    }

    if ($db->inTransaction()) {
        throw new RuntimeException(
            'Esta operação requer transação independente.'
        );
    }

    $db->beginTransaction();

    try {
        // Serializa as alterações do mesmo cliente.
        $stmt = $db->prepare("
            SELECT id
            FROM clientes
            WHERE id = ?
              AND barbearia_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$clienteId, $barbeariaId]);

        if (!$stmt->fetchColumn()) {
            $db->rollBack();
            return false;
        }

        $novoStatus = $envioAceito ? 'enviado' : 'falhou';

        $stmt = $db->prepare("
            UPDATE cliente_codigos_acesso
            SET
                status_envio = ?,
                enviado_em = CASE
                    WHEN ? = 'enviado' THEN NOW()
                    ELSE NULL
                END
            WHERE id = ?
              AND barbearia_id = ?
              AND cliente_id = ?
              AND status_envio = 'pendente'
              AND expira_em > NOW()
              AND utilizado_em IS NULL
        ");

        $stmt->execute([
            $novoStatus,
            $novoStatus,
            $codigoId,
            $barbeariaId,
            $clienteId
        ]);

        if ($stmt->rowCount() !== 1) {
            $db->rollBack();
            return false;
        }

        if ($envioAceito) {
            // Invalida somente códigos anteriores.
            $stmt = $db->prepare("
                UPDATE cliente_codigos_acesso
                SET expira_em = NOW()
                WHERE barbearia_id = ?
                  AND cliente_id = ?
                  AND id < ?
                  AND status_envio = 'enviado'
                  AND utilizado_em IS NULL
                  AND expira_em > NOW()
            ");

            $stmt->execute([
                $barbeariaId,
                $clienteId,
                $codigoId
            ]);

            // Se outro código mais recente já foi enviado,
            // este não pode voltar a ser válido.
            $stmt = $db->prepare("
                UPDATE cliente_codigos_acesso
                SET expira_em = NOW()
                WHERE id = ?
                  AND EXISTS (
                      SELECT 1
                      FROM (
                          SELECT id
                          FROM cliente_codigos_acesso
                          WHERE barbearia_id = ?
                            AND cliente_id = ?
                            AND id > ?
                            AND status_envio = 'enviado'
                      ) AS posteriores
                  )
            ");

            $stmt->execute([
                $codigoId,
                $barbeariaId,
                $clienteId,
                $codigoId
            ]);
        }

        $db->commit();
        return true;

    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $e;
    }
}
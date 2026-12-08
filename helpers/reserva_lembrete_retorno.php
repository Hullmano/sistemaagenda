<?php
declare(strict_types=1);

function simularReservaRetorno(
    PDO $db,
    array $cliente,
    array $previsao
): bool {

    $sql = "
        INSERT INTO lembretes_retorno (
            barbearia_id,
            cliente_id,
            agendamento_id,
            data_prevista_retorno,
            data_programada_envio,
            status,
            tentativa_em
        )
        SELECT
            a.barbearia_id,
            a.cliente_id,
            a.id,
            ?,
            ?,
            'processando',
            NOW()
        FROM agendamentos a

        JOIN clientes c
            ON c.id = a.cliente_id
           AND c.barbearia_id = a.barbearia_id

        JOIN barbearias b
            ON b.id = a.barbearia_id

        WHERE a.id = ?
          AND a.barbearia_id = ?
          AND a.cliente_id = ?
          AND a.status = 'concluido'
          AND b.ativo = 1
          AND c.lembrete_retorno_autorizado = 1

          AND b.lembrete_retorno_antecedencia_dias = ?

          AND ? = CURDATE()

          AND NOT EXISTS (
              SELECT 1
              FROM agendamentos futuro
              WHERE futuro.barbearia_id = a.barbearia_id
                AND futuro.cliente_id = a.cliente_id
                AND futuro.status = 'agendado'
                AND TIMESTAMP(
                    futuro.data_agendamento,
                    futuro.horario_inicio
                ) > NOW()
          )

          AND NOT EXISTS (
              SELECT 1
              FROM agendamentos posterior
              WHERE posterior.barbearia_id = a.barbearia_id
                AND posterior.cliente_id = a.cliente_id
                AND posterior.status = 'concluido'
                AND (
                    posterior.data_agendamento > a.data_agendamento
                    OR (
                        posterior.data_agendamento = a.data_agendamento
                        AND posterior.horario_inicio > a.horario_inicio
                    )
                    OR (
                        posterior.data_agendamento = a.data_agendamento
                        AND posterior.horario_inicio = a.horario_inicio
                        AND posterior.id > a.id
                    )
                )
          )

          AND NOT EXISTS (
              SELECT 1
              FROM lembretes_retorno lr
              WHERE lr.agendamento_id = a.id
          )
    ";

    try {
        // Se ja existir uma transacao, ela sera
        // controlada pelo codigo que chamou a funcao.
        $transacaoPropria = !$db->inTransaction();

        if ($transacaoPropria) {
            $db->beginTransaction();
        }

        $stmt = $db->prepare($sql);

        $stmt->execute([
            $previsao['retorno_previsto'],
            $previsao['data_envio'],
            $cliente['agendamento_id'],
            $cliente['barbearia_id'],
            $cliente['cliente_id'],
            $cliente['antecedencia'],
            $previsao['data_envio']
        ]);

        $reservado = $stmt->rowCount() === 1;

        // Desfaz apenas a transacao criada pela propria funcao.
        // Uma transacao externa fica sob responsabilidade do teste.
        if ($transacaoPropria) {
            $db->rollBack();
        }

        return $reservado;

    } catch (Throwable $e) {

        if ($transacaoPropria && $db->inTransaction()) {
            $db->rollBack();
        }

        // Duplicidade em execucoes concorrentes.
        if (
            $e instanceof PDOException &&
            (int)($e->errorInfo[1] ?? 0) === 1062
        ) {
            return false;
        }

        throw $e;
    }
}

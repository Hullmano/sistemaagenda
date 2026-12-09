<?php
declare(strict_types=1);

// Modulo consolidado de lembretes inteligentes de retorno.

// ===== Origem: helpers\calculo_retorno.php =====
// helpers/calculo_retorno.php



/**
 * Calcula a previsao de retorno com base nas datas
 * dos atendimentos concluidos.
 *
 * Recebe datas no formato Y-m-d.
 * Retorna null quando nao existe atendimento.
 */
function calcularPrevisaoRetorno(
    array $datasAtendimentos,
    int $antecedenciaDias = 3
): ?array {

    $fuso = new DateTimeZone('America/Sao_Paulo');

    // Validar as datas informadas.
    $datasValidas = [];

    foreach ($datasAtendimentos as $data) {
        if (!is_string($data)) {
            continue;
        }

        $objeto = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $data,
            $fuso
        );

        if (
            $objeto === false ||
            $objeto->format('Y-m-d') !== $data
        ) {
            continue;
        }

        $datasValidas[] = $data;
    }

    // Uma visita por dia, da mais recente para a mais antiga.
    $datasValidas = array_values(array_unique($datasValidas));
    rsort($datasValidas, SORT_STRING);
    $datasValidas = array_slice($datasValidas, 0, 5);

    if (!$datasValidas) {
        return null;
    }

    $intervalosValidos = [];

    for ($i = 0; $i < count($datasValidas) - 1; $i++) {

        $maisRecente = new DateTimeImmutable(
            $datasValidas[$i],
            $fuso
        );

        $anterior = new DateTimeImmutable(
            $datasValidas[$i + 1],
            $fuso
        );

        $dias = (int)$anterior->diff($maisRecente)->days;

        if ($dias >= 7 && $dias <= 60) {
            $intervalosValidos[] = $dias;
        }
    }

    $intervaloRetorno = 15;
    $tipoCalculo = 'padrao';

    if (count($intervalosValidos) >= 2) {
        $intervaloRetorno = (int)round(
            array_sum($intervalosValidos) /
            count($intervalosValidos),
            0,
            PHP_ROUND_HALF_UP
        );

        $tipoCalculo = 'media_individual';
    }

    // Garantir que a antecedencia esteja no intervalo permitido.
    if ($antecedenciaDias < 1 || $antecedenciaDias > 5) {
        $antecedenciaDias = 3;
    }

    $ultimoAtendimento = new DateTimeImmutable(
        $datasValidas[0],
        $fuso
    );

    $retornoPrevisto = $ultimoAtendimento->modify(
        "+{$intervaloRetorno} days"
    );

    $dataEnvio = $retornoPrevisto->modify(
        "-{$antecedenciaDias} days"
    );

    return [
        'ultimo_atendimento' => $ultimoAtendimento->format('Y-m-d'),
        'visitas_consideradas' => count($datasValidas),
        'intervalos_validos' => $intervalosValidos,
        'tipo_calculo' => $tipoCalculo,
        'intervalo_retorno_dias' => $intervaloRetorno,
        'retorno_previsto' => $retornoPrevisto->format('Y-m-d'),
        'antecedencia_dias' => $antecedenciaDias,
        'data_envio' => $dataEnvio->format('Y-m-d')
    ];
}

// ===== Origem: helpers\reserva_lembrete_retorno.php =====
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

// ===== Origem: helpers\reserva_definitiva_retorno.php =====
// helpers/reserva_definitiva_retorno.php





/**
 * Reserva definitivamente um lembrete elegivel.
 *
 * Retorna o ID da reserva ou null.
 * Nao envia mensagens.
 */
function reservarLembreteRetorno(
    PDO $db,
    int $barbeariaId,
    int $clienteId
): ?int {

    if ($db->inTransaction()) {
        throw new RuntimeException(
            'Reserva exige conexao sem transacao ativa.'
        );
    }

    try {
        $db->beginTransaction();

        // Serializa reservas do mesmo cliente.
        $stmt = $db->prepare("
            SELECT
                c.lembrete_retorno_autorizado,
                b.ativo,
                b.lembrete_retorno_antecedencia_dias
            FROM clientes c
            JOIN barbearias b
                ON b.id = c.barbearia_id
            WHERE c.id = ?
              AND c.barbearia_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$clienteId, $barbeariaId]);
        $dados = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();

        if (
            !$dados ||
            (int)$dados['lembrete_retorno_autorizado'] !== 1 ||
            (int)$dados['ativo'] !== 1
        ) {
            $db->rollBack();
            return null;
        }

        $antecedencia = (int)$dados[
            'lembrete_retorno_antecedencia_dias'
        ];

        if ($antecedencia < 1 || $antecedencia > 5) {
            $antecedencia = 3;
        }

        // Identificar o atendimento concluido mais recente.
        $stmt = $db->prepare("
            SELECT id, data_agendamento
            FROM agendamentos
            WHERE barbearia_id = ?
            AND cliente_id = ?
            AND status = 'concluido'
            ORDER BY
                data_agendamento DESC,
                horario_inicio DESC,
                id DESC
            LIMIT 1
        ");

        $stmt->execute([$barbeariaId, $clienteId]);

        $ultimoAtendimento = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$ultimoAtendimento) {
            $db->rollBack();
            return null;
        }

        $agendamentoId = (int)$ultimoAtendimento['id'];

        // Buscar as ultimas cinco datas distintas de visitas.
        $stmt = $db->prepare("
            SELECT DISTINCT data_agendamento
            FROM agendamentos
            WHERE barbearia_id = ?
            AND cliente_id = ?
            AND status = 'concluido'
            ORDER BY data_agendamento DESC
            LIMIT 5
        ");

        $stmt->execute([$barbeariaId, $clienteId]);

        $datas = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (!$datas) {
            $db->rollBack();
            return null;
        }

        $previsao = calcularPrevisaoRetorno(
            $datas,
            $antecedencia
        );

        if ($previsao === null) {
            $db->rollBack();
            return null;
        }

        // Evitar mensagens atrasadas.
        $hoje = (new DateTimeImmutable(
            'today',
            new DateTimeZone('America/Sao_Paulo')
        ))->format('Y-m-d');

        if ($previsao['data_envio'] !== $hoje) {
            $db->rollBack();
            return null;
        }

        // Nao convidar quem ja possui novo agendamento.
        $stmt = $db->prepare("
            SELECT id
            FROM agendamentos
            WHERE barbearia_id = ?
              AND cliente_id = ?
              AND status = 'agendado'
              AND TIMESTAMP(
                  data_agendamento,
                  horario_inicio
              ) > NOW()
            LIMIT 1
        ");

        $stmt->execute([$barbeariaId, $clienteId]);

        if ($stmt->fetchColumn() !== false) {
            $db->rollBack();
            return null;
        }

        // O ID do ultimo atendimento ja foi identificado acima.

        $stmt = $db->prepare("
            INSERT INTO lembretes_retorno (
                barbearia_id,
                cliente_id,
                agendamento_id,
                data_prevista_retorno,
                data_programada_envio,
                status
            )
            VALUES (?, ?, ?, ?, ?, 'pendente')
        ");

        $stmt->execute([
            $barbeariaId,
            $clienteId,
            $agendamentoId,
            $previsao['retorno_previsto'],
            $previsao['data_envio']
        ]);

        $reservaId = (int)$db->lastInsertId();

        $db->commit();

        return $reservaId;

    } catch (Throwable $e) {

        if ($db->inTransaction()) {
            $db->rollBack();
        }

        // Reserva existente: nao repetir.
        if (
            $e instanceof PDOException &&
            (int)($e->errorInfo[1] ?? 0) === 1062
        ) {
            return null;
        }

        throw $e;
    }
}

// ===== Origem: helpers\processamento_lembrete_retorno.php =====
// helpers/processamento_lembrete_retorno.php



/**
 * Transiciona uma reserva de pendente para processando.
 *
 * Retorna true somente se a reserva ainda for elegivel.
 * Nao envia WhatsApp.
 *
 * Deve ser chamado fora de uma transacao externa.
 */
function iniciarProcessamentoRetorno(
    PDO $db,
    int $lembreteId
): bool {

    if ($lembreteId <= 0) {
        return false;
    }

    $stmt = $db->prepare("
        UPDATE lembretes_retorno lr
        INNER JOIN clientes c
            ON c.id = lr.cliente_id
           AND c.barbearia_id = lr.barbearia_id
        INNER JOIN barbearias b
            ON b.id = lr.barbearia_id
        INNER JOIN agendamentos a
            ON a.id = lr.agendamento_id
           AND a.cliente_id = lr.cliente_id
           AND a.barbearia_id = lr.barbearia_id

        SET
            lr.status = 'processando',
            lr.tentativa_em = NOW()

        WHERE lr.id = ?
          AND lr.status = 'pendente'
          AND lr.data_programada_envio = CURDATE()
          AND b.ativo = 1
          AND c.lembrete_retorno_autorizado = 1
          AND a.status = 'concluido'

          AND NOT EXISTS (
              SELECT 1
              FROM agendamentos futuro
              WHERE futuro.barbearia_id = lr.barbearia_id
                AND futuro.cliente_id = lr.cliente_id
                AND futuro.status = 'agendado'
                AND TIMESTAMP(
                    futuro.data_agendamento,
                    futuro.horario_inicio
                ) > NOW()
          )

          AND NOT EXISTS (
              SELECT 1
              FROM agendamentos recente
              WHERE recente.barbearia_id = lr.barbearia_id
                AND recente.cliente_id = lr.cliente_id
                AND recente.status = 'concluido'
                AND (
                    recente.data_agendamento > a.data_agendamento
                    OR (
                        recente.data_agendamento = a.data_agendamento
                        AND recente.horario_inicio > a.horario_inicio
                    )
                    OR (
                        recente.data_agendamento = a.data_agendamento
                        AND recente.horario_inicio = a.horario_inicio
                        AND recente.id > a.id
                    )
                )
          )
    ");

    $stmt->execute([$lembreteId]);

    return $stmt->rowCount() === 1;
}

// ===== Origem: helpers\cancelamento_lembrete_retorno.php =====
// helpers/cancelamento_lembrete_retorno.php



/**
 * Cancela lembretes pendentes que perderam a elegibilidade.
 *
 * Nao remove registros e nao envia WhatsApp.
 */
function cancelarLembretesRetornoInvalidos(PDO $db): int
{
    $stmt = $db->prepare("
        UPDATE lembretes_retorno lr

        INNER JOIN clientes c
            ON c.id = lr.cliente_id
           AND c.barbearia_id = lr.barbearia_id

        INNER JOIN barbearias b
            ON b.id = lr.barbearia_id

        INNER JOIN agendamentos a
            ON a.id = lr.agendamento_id
           AND a.cliente_id = lr.cliente_id
           AND a.barbearia_id = lr.barbearia_id

        SET lr.status = 'cancelado'

        WHERE lr.status = 'pendente'
          AND (
              lr.data_programada_envio < CURDATE()

              OR c.lembrete_retorno_autorizado = 0

              OR b.ativo = 0

              OR a.status <> 'concluido'

              OR EXISTS (
                  SELECT 1
                  FROM agendamentos futuro
                  WHERE futuro.barbearia_id = lr.barbearia_id
                    AND futuro.cliente_id = lr.cliente_id
                    AND futuro.status = 'agendado'
                    AND TIMESTAMP(
                        futuro.data_agendamento,
                        futuro.horario_inicio
                    ) > NOW()
              )

              OR EXISTS (
                  SELECT 1
                  FROM agendamentos recente
                  WHERE recente.barbearia_id = lr.barbearia_id
                    AND recente.cliente_id = lr.cliente_id
                    AND recente.status = 'concluido'
                    AND (
                        recente.data_agendamento > a.data_agendamento

                        OR (
                            recente.data_agendamento = a.data_agendamento
                            AND recente.horario_inicio > a.horario_inicio
                        )

                        OR (
                            recente.data_agendamento = a.data_agendamento
                            AND recente.horario_inicio = a.horario_inicio
                            AND recente.id > a.id
                        )
                    )
              )
          )
    ");

    $stmt->execute();

    return $stmt->rowCount();
}

// ===== Origem: helpers\finalizacao_lembrete_retorno.php =====
// helpers/finalizacao_lembrete_retorno.php



/**
 * Finaliza uma tentativa de envio.
 *
 * Somente reservas em 'processando' podem ser finalizadas.
 * Nao realiza chamadas ao WhatsApp.
 */
function finalizarProcessamentoRetorno(
    PDO $db,
    int $lembreteId,
    bool $envioConfirmado
): bool {

    if ($lembreteId <= 0) {
        return false;
    }

    $status = $envioConfirmado ? 'enviado' : 'falhou';

    $stmt = $db->prepare("
        UPDATE lembretes_retorno
        SET
            status = ?,
            enviado_em = CASE
                WHEN ? = 'enviado' THEN NOW()
                ELSE NULL
            END
        WHERE id = ?
          AND status = 'processando'
    ");

    $stmt->execute([
        $status,
        $status,
        $lembreteId
    ]);

    return $stmt->rowCount() === 1;
}

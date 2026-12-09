<?php
// cron/lembrete_retorno.php

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/lembrete_retorno.php';
require_once __DIR__ . '/../helpers/mensagem_retorno.php';
require_once __DIR__ . '/../config.php';

$config = agendaConfig();
$appUrl = rtrim($config['app_url'] ?? '', '/');

$db = Database::getConnection();

// Diagnostico e o modo padrao.
$modo = getenv('LEMBRETE_RETORNO_MODO') === 'reserva'
    ? 'reserva'
    : 'diagnostico';

// Reserva definitiva: somente via CLI e no banco local de testes.
if ($modo === 'reserva') {
    if (PHP_SAPI !== 'cli') {
        exit("ERRO: reserva permitida somente via terminal.\n");
    }

    $bancoAtual = $db->query(
        "SELECT DATABASE()"
    )->fetchColumn();

    if ($bancoAtual !== 'saas_barbearia_teste') {
        exit("ERRO: reserva bloqueada fora do banco de testes.\n");
    }
}

/**
 * Simula a reserva segura de um lembrete.
 *
 * Verifica novamente as condicoes no banco.
 * Utiliza transacao com rollback.
 * Nao envia WhatsApp.
 */
$hoje = (new DateTimeImmutable(
    'today',
    new DateTimeZone('America/Sao_Paulo')
))->format('Y-m-d');

// Cancelamento automatico somente no modo reserva.
// O diagnostico permanece sem alteracoes no banco.
if ($modo === 'reserva') {

    $cancelados = cancelarLembretesRetornoInvalidos($db);

    echo "===== MANUTENCAO DOS LEMBRETES =====\n";
    echo "Reservas invalidas canceladas: {$cancelados}\n";
    echo "Nenhum WhatsApp enviado.\n\n";
}

// Nesta etapa, o cron funciona exclusivamente em diagnostico.
// Nao altera o banco e nao envia mensagens.

echo "===== DIAGNOSTICO AUTOMATICO DE RETORNO =====\n";
echo "Data: {$hoje}\n\n";

$sql = "
    SELECT
        a.id AS agendamento_id,
        a.barbearia_id,
        a.cliente_id,
        a.data_agendamento,
        c.nome AS cliente,
        c.lembrete_retorno_autorizado AS autorizado,
        b.nome AS barbearia,
        b.slug AS barbearia_slug,
        b.lembrete_retorno_antecedencia_dias AS antecedencia
    FROM agendamentos a
    JOIN clientes c
        ON c.id = a.cliente_id
       AND c.barbearia_id = a.barbearia_id
    JOIN barbearias b
        ON b.id = a.barbearia_id
    WHERE a.status = 'concluido'
      AND b.ativo = 1
    ORDER BY
        a.barbearia_id,
        a.cliente_id,
        a.data_agendamento DESC,
        a.horario_inicio DESC,
        a.id DESC
";

$registros = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

$clientes = [];

foreach ($registros as $r) {
    $chave = $r['barbearia_id'] . ':' . $r['cliente_id'];

    if (!isset($clientes[$chave])) {
        $clientes[$chave] = [
            'agendamento_id' => (int)$r['agendamento_id'],
            'barbearia_id' => (int)$r['barbearia_id'],
            'cliente_id' => (int)$r['cliente_id'],
            'cliente' => $r['cliente'],
            'barbearia' => $r['barbearia'],
            'barbearia_slug' => $r['barbearia_slug'],
            'autorizado' => (int)$r['autorizado'],
            'antecedencia' => (int)$r['antecedencia'],
            'datas' => []
        ];
    }

    $clientes[$chave]['datas'][] = $r['data_agendamento'];
}

$stmtFuturo = $db->prepare("
    SELECT COUNT(*)
    FROM agendamentos
    WHERE barbearia_id = ?
      AND cliente_id = ?
      AND status = 'agendado'
      AND TIMESTAMP(data_agendamento, horario_inicio) > ?
");

$stmtLembrete = $db->prepare("
    SELECT status
    FROM lembretes_retorno
    WHERE agendamento_id = ?
    LIMIT 1
");

$elegiveis = 0;

foreach ($clientes as $cliente) {

    $previsao = calcularPrevisaoRetorno(
        $cliente['datas'],
        $cliente['antecedencia']
    );

    if ($previsao === null) {
        continue;
    }

    $motivo = null;

    if (!$cliente['autorizado']) {
        $motivo = 'Cliente nao autorizou mensagens';
    } elseif ($previsao['data_envio'] !== $hoje) {
        $motivo = 'Fora da data programada';
    }

    $stmtFuturo->execute([
        $cliente['barbearia_id'],
        $cliente['cliente_id'],
        date('Y-m-d H:i:s')
    ]);

    $possuiAgendamento = (int)$stmtFuturo->fetchColumn() > 0;

    if ($motivo === null && $possuiAgendamento) {
        $motivo = 'Cliente ja possui agendamento futuro';
    }

    $stmtLembrete->execute([$cliente['agendamento_id']]);
    $lembreteExistente = $stmtLembrete->fetchColumn();

    if ($motivo === null && $lembreteExistente !== false) {
        $motivo = 'Lembrete ja registrado';
    }

    echo "Cliente: {$cliente['cliente']}\n";
    echo "Barbearia: {$cliente['barbearia']}\n";
    echo "Calculo: {$previsao['tipo_calculo']}\n";
    echo "Intervalo: {$previsao['intervalo_retorno_dias']} dias\n";
    echo "Retorno previsto: {$previsao['retorno_previsto']}\n";
    echo "Envio previsto: {$previsao['data_envio']}\n";

    if ($motivo !== null) {
        echo "Resultado: IGNORADO - {$motivo}\n";
    } else {

        $reservaAceita = false;

        if ($modo === 'reserva') {

            $reservaId = reservarLembreteRetorno(
                $db,
                $cliente['barbearia_id'],
                $cliente['cliente_id']
            );

            if ($reservaId !== null) {
                $reservaAceita = true;
                echo "Reserva definitiva criada: ID {$reservaId}\n";
                echo "Status: pendente\n";
            }

        } else {

            $reservaAceita = simularReservaRetorno(
                $db,
                $cliente,
                $previsao
            );

            if ($reservaAceita) {
                echo "Reserva simulada com sucesso (ROLLBACK).\n";
            }
        }

        if (!$reservaAceita) {
            echo "Resultado: IGNORADO - Reserva nao autorizada pelo banco\n";
            echo "----------------------------------\n";
            continue;
        }

        $elegiveis++;

        echo "Resultado: ELEGIVEL - {$modo}\n";

        $linkAgendamento = $appUrl
            . '/agenda/'
            . rawurlencode($cliente['barbearia_slug']);

        $mensagem = montarMensagemRetorno(
            $cliente['cliente'],
            $cliente['barbearia'],
            $linkAgendamento
        );

        echo "\n===== PREVIA DA MENSAGEM =====\n";
        echo $mensagem . "\n";
        echo "==============================\n";
    }

    echo "----------------------------------\n";
}

echo "\nTotal de clientes elegiveis: {$elegiveis}\n";
echo "Modo: {$modo}\n";
echo "Nenhum WhatsApp enviado.\n";
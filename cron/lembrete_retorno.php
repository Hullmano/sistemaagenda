<?php
// cron/lembrete_retorno.php
// Execucao padrao: diagnostico, sem gravacao ou envio.
// Envio real: LEMBRETE_RETORNO_MODO=envio (somente CLI).

declare(strict_types=1);
date_default_timezone_set('America/Sao_Paulo');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/lembrete_retorno.php';
require_once __DIR__ . '/../helpers/mensagem_retorno.php';
require_once __DIR__ . '/../helpers/telefone.php';

$config = agendaConfig();
$db = Database::getConnection();
$modo = getenv('LEMBRETE_RETORNO_MODO') ?: 'diagnostico';
if (!in_array($modo, ['diagnostico', 'envio'], true)) {
    exit("Modo invalido. Use diagnostico ou envio.\n");
}
if ($modo === 'envio' && PHP_SAPI !== 'cli') {
    exit("Envio permitido somente via CLI.\n");
}

$hoje = (new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$appUrl = rtrim((string)($config['app_url'] ?? ''), '/');
$apiUrl = rtrim((string)($config['evolution_url'] ?? ''), '/');
$apiKey = trim((string)($config['evolution_api_key'] ?? ''));

// Durante o piloto, configurar LEMBRETE_RETORNO_CLIENTE_TESTE_ID=11.
// Ausencia da variavel NUNCA libera envios em massa.
$clienteTesteId = (int)(getenv('LEMBRETE_RETORNO_CLIENTE_TESTE_ID') ?: 0);
$envioGeral = getenv('LEMBRETE_RETORNO_TODOS') === '1';

if ($modo === 'envio') {
    if (!$envioGeral && $clienteTesteId <= 0) {
        exit("Envio bloqueado: defina LEMBRETE_RETORNO_CLIENTE_TESTE_ID.\n");
    }
    if (parse_url($appUrl, PHP_URL_SCHEME) !== 'https' ||
        !filter_var($appUrl, FILTER_VALIDATE_URL) ||
        !filter_var($apiUrl, FILTER_VALIDATE_URL) ||
        !in_array(parse_url($apiUrl, PHP_URL_SCHEME), ['http', 'https'], true) ||
        $apiKey === '') {
        exit("Envio bloqueado: app_url HTTPS ou Evolution API nao configurados.\n");
    }
}

// Uma execucao por vez, inclusive quando chamada manualmente.
$lock = $db->query("SELECT GET_LOCK('agenda_lembrete_retorno', 0)");
$lockOk = (int)$lock->fetchColumn() === 1;
$lock->closeCursor();
if (!$lockOk) {
    exit("Outro processamento de retorno esta ativo.\n");
}

try {
    echo "Lembretes de retorno | {$hoje} | modo {$modo}\n";

    if ($modo === 'envio') {
        $cancelados = cancelarLembretesRetornoInvalidos($db);
        echo "Reservas invalidas canceladas: {$cancelados}\n";
    }

    // Um registro por cliente e barbearia: ultimo atendimento concluido.
    $stmt = $db->query("
        SELECT a.barbearia_id, a.cliente_id,
            c.nome AS cliente, c.whatsapp,
            c.lembrete_retorno_autorizado AS autorizado,
            b.nome AS barbearia, b.slug AS barbearia_slug,
            b.mensagem_retorno,
            b.lembrete_retorno_antecedencia_dias AS antecedencia
        FROM agendamentos a
        JOIN clientes c ON c.id = a.cliente_id
                    AND c.barbearia_id = a.barbearia_id
        JOIN barbearias b ON b.id = a.barbearia_id
        WHERE a.status = 'concluido' AND b.ativo = 1
        GROUP BY a.barbearia_id, a.cliente_id,
                c.nome, c.whatsapp, c.lembrete_retorno_autorizado,
                b.nome, b.slug, b.mensagem_retorno,
                b.lembrete_retorno_antecedencia_dias
    ");
    $clientes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmtDatas = $db->prepare("
        SELECT DISTINCT data_agendamento
        FROM agendamentos
        WHERE barbearia_id = ? AND cliente_id = ? AND status = 'concluido'
        ORDER BY data_agendamento DESC LIMIT 5
    ");
    $stmtFuturo = $db->prepare("
        SELECT COUNT(*) FROM agendamentos
        WHERE barbearia_id = ? AND cliente_id = ? AND status = 'agendado'
          AND TIMESTAMP(data_agendamento, horario_inicio) > NOW()
    ");

    $elegiveis = 0;
    $enviados = 0;
    foreach ($clientes as $cliente) {
        $barbeariaId = (int)$cliente['barbearia_id'];
        $clienteId = (int)$cliente['cliente_id'];
        if (
            $modo === 'envio' &&
            !$envioGeral &&
            $clienteId !== $clienteTesteId
        ) {
            continue;
        }

        $stmtDatas->execute([$barbeariaId, $clienteId]);
        $datas = $stmtDatas->fetchAll(PDO::FETCH_COLUMN);
        $stmtDatas->closeCursor();
        $previsao = calcularPrevisaoRetorno($datas, (int)$cliente['antecedencia']);
        if ($previsao === null || $previsao['data_envio'] !== $hoje) {
            continue;
        }
        if ((int)$cliente['autorizado'] !== 1) {
            echo "Cliente {$clienteId}: sem autorizacao.\n";
            continue;
        }
        $stmtFuturo->execute([$barbeariaId, $clienteId]);
        $temFuturo = (int)$stmtFuturo->fetchColumn() > 0;
        $stmtFuturo->closeCursor();
        if ($temFuturo) {
            echo "Cliente {$clienteId}: ja possui agendamento futuro.\n";
            continue;
        }

        $elegiveis++;
        echo "Cliente {$clienteId}: retorno {$previsao['retorno_previsto']}, envio {$hoje}, "
            . "intervalo {$previsao['intervalo_retorno_dias']} dias.\n";
        if ($modo === 'diagnostico') {
            continue;
        }

        // Antes de reservar, validar o telefone e a conexao: evita inutilizar a reserva.
        $numero = normalizarWhatsappBR((string)$cliente['whatsapp']);
        if ($numero === null) {
            echo "Cliente {$clienteId}: telefone invalido.\n";
            continue;
        }
        if (!instanciaRetornoConectada($apiUrl, $apiKey, (string)$cliente['barbearia_slug'])) {
            echo "Cliente {$clienteId}: instancia WhatsApp desconectada.\n";
            continue;
        }

        // A reserva revalida autorizacao, data, atendimento e ausencia de agendamento.
        $lembreteId = reservarLembreteRetorno($db, $barbeariaId, $clienteId);
        if ($lembreteId === null || !iniciarProcessamentoRetorno($db, $lembreteId)) {
            echo "Cliente {$clienteId}: sem reserva elegivel para processamento.\n";
            continue;
        }

        try {
            $mensagem = montarMensagemRetorno(
                (string)$cliente['cliente'],
                (string)$cliente['barbearia'],
                $appUrl . '/agenda/' .
                    rawurlencode((string)$cliente['barbearia_slug']),
                $cliente['mensagem_retorno'] ?? null
            );
            $payload = json_encode(['number' => $numero, 'text' => $mensagem],
                JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $url = $apiUrl . '/message/sendText/'
                . rawurlencode('barber_' . $cliente['barbearia_slug']);
            $ch = curl_init($url);
            if ($ch === false) {
                throw new RuntimeException('Falha ao iniciar envio HTTP.');
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'apikey: ' . $apiKey],
            ]);
            $resposta = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $erro = curl_error($ch);
            curl_close($ch);
            $interpretacao = interpretarRespostaEnvioRetorno($httpCode, $resposta, $erro);
            $aceito = $interpretacao['confirmado'] === true;
            if (!finalizarProcessamentoRetorno($db, $lembreteId, $aceito)) {
                echo "ALERTA: lembrete {$lembreteId}: resultado nao gravado.\n";
            } elseif ($aceito) {
                $enviados++;
                echo "Lembrete {$lembreteId}: aceito pela Evolution API.\n";
            } else {
                // Nao repetir automaticamente, inclusive em timeout (resultado incerto).
                echo "Lembrete {$lembreteId}: {$interpretacao['resultado']}, sem reenvio automatico.\n";
            }
        } catch (Throwable $e) {
            // Se o envio pode ter comecado, nao liberar automaticamente para repeticao.
            finalizarProcessamentoRetorno($db, $lembreteId, false);
            error_log('Lembrete retorno ' . $lembreteId . ': ' . $e->getMessage());
            echo "Lembrete {$lembreteId}: falha tratada; sem reenvio automatico.\n";
        }
    }
    echo "Elegiveis hoje: {$elegiveis}; aceitos pela API: {$enviados}.\n";
} finally {
    $db->query("SELECT RELEASE_LOCK('agenda_lembrete_retorno')")->closeCursor();
}
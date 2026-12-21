<?php
// api/criar_agendamento.php
header('Content-Type: application/json; charset=utf-8');

require_once '../db.php';
require_once '../helpers/agenda.php';
require_once '../helpers/telefone.php';
require_once __DIR__ . '/../helpers/token_consulta.php';
require_once __DIR__ . '/../helpers/auth.php';
final class ErroNegocioAgendamento extends RuntimeException
{
}

// Permite apenas requisições POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não permitido.']);
    exit;
}

try {
    // Captura os dados enviados via JSON pelo JavaScript
    $dados = json_decode(file_get_contents('php://input'), true);

    if (!is_array($dados)) {
        http_response_code(400);
        echo json_encode(['erro' => 'Dados inválidos.']);
        exit;
    }

    // Valida os tipos dos campos textuais.
    $camposTexto = [
        'origem',
        'data',
        'horario',
        'nome',
        'whatsapp',
        'data_nascimento'
    ];

    foreach ($camposTexto as $campo) {
        if (
            isset($dados[$campo]) &&
            (
                !is_string($dados[$campo]) ||
                str_contains($dados[$campo], "\0")
            )
        ) {
            http_response_code(400);
            echo json_encode([
                'erro' => 'Dados do agendamento inválidos.'
            ]);
            exit;
        }
    }

    // Valida o formato dos identificadores informados.
    foreach (['barbearia_id', 'servico_id', 'usuario_id'] as $campo) {
        if (
            isset($dados[$campo]) &&
            (
                (!is_int($dados[$campo]) &&
                !is_string($dados[$campo])) ||
                filter_var(
                    $dados[$campo],
                    FILTER_VALIDATE_INT
                ) === false
            )
        ) {
            http_response_code(400);
            echo json_encode([
                'erro' => 'Identificador inválido.'
            ]);
            exit;
        }
    }

    $agendamento_painel = ($dados['origem'] ?? '') === 'painel';
    $usuario_admin = null;
    $profissional_id = 0;

    if ($agendamento_painel) {

        $usuario_admin = usuarioLogado();

        if (!$usuario_admin) {
            http_response_code(401);
            echo json_encode(['erro' => 'Faça login para continuar.']);
            exit;
        }

        $csrf = $dados['csrf_token'] ?? null;

        if (!is_string($csrf) || !validarTokenCsrf($csrf)) {
            http_response_code(403);
            echo json_encode(['erro' => 'Token de segurança inválido.']);
            exit;
        }

        // O barbeiro agenda exclusivamente para si próprio.
        if ($usuario_admin['nivel'] === 'barbeiro') {
            $profissional_id = (int)$usuario_admin['id'];
        } else {
            // O proprietário pode escolher o profissional.
            $profissional_id = (int)($dados['usuario_id'] ?? 0);
        }

        if ($profissional_id <= 0) {
            http_response_code(400);
            echo json_encode(['erro' => 'Selecione um profissional.']);
            exit;
        }
    }

    $barbearia_id     = isset($dados['barbearia_id']) ? (int)$dados['barbearia_id'] : 0;
    if ($agendamento_painel) {
        $barbearia_id = (int)$usuario_admin['barbearia_id'];
    }
    $servico_id       = isset($dados['servico_id']) ? (int)$dados['servico_id'] : 0;
    $data_agendamento = isset($dados['data']) ? trim($dados['data']) : '';
    $horario_inicio   = isset($dados['horario']) ? trim($dados['horario']) : '';
    $nome_cliente     = isset($dados['nome']) ? trim($dados['nome']) : '';
    $whatsapp_cliente = isset($dados['whatsapp']) ? trim($dados['whatsapp']) : '';
    $data_nascimento = isset($dados['data_nascimento'])
        && is_string($dados['data_nascimento'])
        ? trim($dados['data_nascimento'])
        : '';
    // Validação da data de nascimento (campo opcional).
    if ($data_nascimento !== '') {

        $dataValida = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $data_nascimento
        );

        $hoje = new DateTimeImmutable(
            'today',
            new DateTimeZone('America/Sao_Paulo')
        );

        if (
            !$dataValida ||
            $dataValida->format('Y-m-d') !== $data_nascimento ||
            $dataValida > $hoje ||
            $dataValida->format('Y') < 1900
        ) {
            http_response_code(400);

            echo json_encode([
                'erro' => 'Informe uma data de nascimento válida.'
            ]);

            exit;
        }

    } else {
        $data_nascimento = null;
    }

    // Preferência opcional para convites de retorno pelo WhatsApp.
    $autorizarLembreteRetorno =
        !$agendamento_painel &&
        isset($dados['autorizar_lembrete_retorno']) &&
        $dados['autorizar_lembrete_retorno'] === true;

    // 1. Validação básica de campos vazios
    if ($barbearia_id <= 0 || $servico_id <= 0 || empty($data_agendamento) || empty($horario_inicio) || empty($nome_cliente) || empty($whatsapp_cliente)) {
        http_response_code(400);
        echo json_encode(['erro' => 'Por favor, preencha todos os campos e escolha um horário.']);
        exit;
    }

    // Segurança no servidor: rejeita data/hora passada ou muito próxima.
    $fuso = new DateTimeZone('America/Sao_Paulo');
    $inicio_reserva = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i', $data_agendamento . ' ' . substr($horario_inicio, 0, 5), $fuso
    );
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data_agendamento)
        || !preg_match('/^\d{2}:\d{2}(?::00)?$/', $horario_inicio)
        || !$inicio_reserva
        || $inicio_reserva->format('Y-m-d H:i') !== $data_agendamento . ' ' . substr($horario_inicio, 0, 5)) {
        http_response_code(400);
        echo json_encode(['erro' => 'Data ou horário inválido.']);
        exit;
    }
    if ($inicio_reserva <= (new DateTimeImmutable('now', $fuso))->modify('+15 minutes')) {
        http_response_code(400);
        echo json_encode(['erro' => 'Escolha um horário futuro com pelo menos 15 minutos de antecedência.']);
        exit;
    }

    // Permite agendamentos somente entre hoje e os próximos 29 dias.
    $hoje = new DateTimeImmutable('today', $fuso);
    $data_limite = $hoje->modify('+29 days');

    if ($inicio_reserva->format('Y-m-d') > $data_limite->format('Y-m-d')) {
        http_response_code(400);
        echo json_encode([
            'erro' => 'Os agendamentos são permitidos somente para os próximos 30 dias, incluindo hoje.'
        ]);
        exit;
    }

    // Padrão único para clientes brasileiros: +55 + DDD + número.
    $whatsapp_limpo = normalizarWhatsappBR($whatsapp_cliente);
    if ($whatsapp_limpo === null) {
        http_response_code(400);
        echo json_encode(['erro' => 'Informe um WhatsApp brasileiro valido com DDD.']);
        exit;
    }

        $db = \Database::getConnection();
        $db->beginTransaction();

        // Bloqueia a linha da barbearia durante a criação do agendamento.
        // Outras reservas da mesma barbearia deverão aguardar
        // a conclusão desta transação antes de verificar disponibilidade.
        $stmt = $db->prepare("
            SELECT id
            FROM barbearias
            WHERE id = ?
            AND ativo = 1
            FOR UPDATE
        ");

        $stmt->execute([$barbearia_id]);

        if (!$stmt->fetch()) {
            throw new ErroNegocioAgendamento('Barbearia não encontrada.');
        }
        // O bloqueio permanece ativo até COMMIT ou ROLLBACK.
        if ($agendamento_painel) {

        $stmt = $db->prepare("
            SELECT id
            FROM usuarios
            WHERE id = ?
            AND barbearia_id = ?
            AND nivel IN ('barbeiro', 'dono')
            AND ativo = 1
            LIMIT 1
        ");

        $stmt->execute([
            $profissional_id,
            $barbearia_id
        ]);

        if (!$stmt->fetchColumn()) {
            throw new ErroNegocioAgendamento('Profissional não disponível.');
        }
    }

        // 2. Busca dados do serviço (Preço e Duração)
        $stmt = $db->prepare("SELECT nome, duracao_minutos, preco FROM servicos WHERE id = ? AND barbearia_id = ? AND ativo = 1 LIMIT 1");
        $stmt->execute([$servico_id, $barbearia_id]);
        $servico = $stmt->fetch();

        if (!$servico) {
            throw new ErroNegocioAgendamento('O serviço selecionado não está mais disponível.');
        }

        // 3. Calcula o horário de término do agendamento (Essencial para o nosso algoritmo de colisão)
        $timestamp_inicio = strtotime($horario_inicio);

        // Arredonda o tempo reservado para blocos de 15 minutos.
        // Exemplos: 10 -> 15, 20 -> 30, 35 -> 45.
        $duracao_original = (int)$servico['duracao_minutos'];

        $duracao_bloqueada = (int) (ceil($duracao_original / 15) * 15);

        $duracao_segundos = $duracao_bloqueada * 60;

        $horario_fim = date('H:i:s', $timestamp_inicio + $duracao_segundos);
        $horario_inicio_formatado = date('H:i:s', $timestamp_inicio);

        // 4. Validação de segurança de última hora (Double-Check): O horário ainda está livre?
        $horarios_livres = obterHorariosLivres(
            $db,
            $barbearia_id,
            $data_agendamento,
            (int)$servico['duracao_minutos'],
            0,
            $profissional_id
        );
        if (!in_array(date('H:i', $timestamp_inicio), $horarios_livres)) {
            throw new ErroNegocioAgendamento('Infelizmente, este horário foi reservado por outro cliente há poucos segundos. Por favor, escolha outro.');
        }

        // 5. Salva ou localiza o Cliente na tabela (Evita duplicar cadastros do mesmo número)
        $stmt = $db->prepare("SELECT id FROM clientes WHERE barbearia_id = ? AND whatsapp IN (?, ?) ORDER BY id LIMIT 1");
        $stmt->execute([$barbearia_id, $whatsapp_limpo, substr($whatsapp_limpo, 2)]);
        $cliente = $stmt->fetch();

        if ($cliente) {
            $cliente_id = $cliente['id'];
        } else {
            $stmt = $db->prepare("
                INSERT INTO clientes (
                    barbearia_id,
                    nome,
                    whatsapp,
                    data_nascimento,
                    lembrete_retorno_autorizado,
                    lembrete_retorno_autorizado_em
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $barbearia_id,
                $nome_cliente,
                $whatsapp_limpo,
                $data_nascimento,
                $autorizarLembreteRetorno ? 1 : 0,
                $autorizarLembreteRetorno
                    ? date('Y-m-d H:i:s')
                    : null
            ]);

            $cliente_id = (int)$db->lastInsertId();
        }

        // 6. Define o profissional responsável pelo atendimento.
        if ($agendamento_painel) {

            $usuario_id = $profissional_id;

        } else {

            // Mantém o comportamento original do agendamento público.
            $stmt = $db->prepare("
                SELECT id
                FROM usuarios
                WHERE barbearia_id = ?
                AND nivel IN ('barbeiro', 'dono')
                AND ativo = 1
                ORDER BY
                    CASE WHEN nivel = 'barbeiro' THEN 0 ELSE 1 END,
                    id ASC
                LIMIT 1
            ");

            $stmt->execute([$barbearia_id]);
            $barbeiro = $stmt->fetch();

            if (!$barbeiro) {
                throw new ErroNegocioAgendamento(
                    'Esta barbearia ainda não possui um barbeiro cadastrado.'
                );
            }

            $usuario_id = (int)$barbeiro['id'];
        }

        // 7. Salva o agendamento com o nome informado pelo cliente
        // Gera um token exclusivo e seguro para consulta do agendamento.
        // O hash e a versão criptografada são armazenados no banco.
        $tokenConsulta = bin2hex(random_bytes(32));
        $tokenConsultaHash = hash('sha256', $tokenConsulta);
        $tokenConsultaCifrado = cifrarTokenConsulta($tokenConsulta);

        $stmt = $db->prepare("
            INSERT INTO agendamentos
            (
                barbearia_id,
                cliente_id,
                nome_cliente,
                servico_id,
                usuario_id,
                data_agendamento,
                horario_inicio,
                horario_fim,
                status,
                notificacao_enviada,
                token_consulta_hash,
                token_consulta_cifrado
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'agendado', 0, ?, ?)
        ");

        $stmt->execute([
            $barbearia_id,
            $cliente_id,
            $nome_cliente,
            $servico_id,
            $usuario_id,
            $data_agendamento,
            $horario_inicio_formatado,
            $horario_fim,
            $tokenConsultaHash,
            $tokenConsultaCifrado
        ]);

        // Identifica o agendamento recém-criado
        $agendamento_id = (int) $db->lastInsertId();

        // Obtém o preço do serviço para retornar ao cliente
        $valor_servico = (float) $servico['preco'];

        $db->commit(); // Confirma as gravações no banco

        echo json_encode([
            'sucesso' => true,
            'mensagem' => 'Agendamento realizado com sucesso!',
            'agendamento' => [
                'id' => $agendamento_id,
                'cliente' => $nome_cliente,
                'servico' => $servico['nome'],
                'data' => $data_agendamento,
                'horario' => substr($horario_inicio_formatado, 0, 5),
                'valor' => number_format($valor_servico, 2, '.', ''),
                'token_consulta' => $tokenConsulta
            ]
        ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    // Erros previstos pelas regras do agendamento.
    if ($e instanceof ErroNegocioAgendamento) {
        http_response_code(400);

        echo json_encode([
            'erro' => $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    // Erros técnicos ficam somente no servidor.
    error_log(
        'Erro ao criar agendamento: ' . $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'erro' => 'Não foi possível concluir o agendamento. Tente novamente.'
    ], JSON_UNESCAPED_UNICODE);
}

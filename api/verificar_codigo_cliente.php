<?php
// api/verificar_codigo_cliente.php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../helpers/auth_cliente.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['erro' => 'Método não permitido.']);
    exit;
}

// Mantém a autenticação bloqueada até a ativação segura.
try {
    $config = agendaConfig();

    if (($config['cliente_perfil_otp_ativo'] ?? false) !== true) {
        http_response_code(503);
        echo json_encode([
            'erro' => 'Acesso ao perfil temporariamente indisponível.'
        ]);
        exit;
    }

    $dados = json_decode(file_get_contents('php://input'), true);

    if (!is_array($dados)) {
        http_response_code(400);
        echo json_encode(['erro' => 'Dados inválidos.']);
        exit;
    }

    // Identifica a solicitação de acesso armazenada
    // na sessão do navegador, sem confiar em cliente_id
    // enviado pelo visitante.
    iniciarSessaoCliente();

    $pendente = $_SESSION['cliente_otp_pendente'] ?? null;

    if (
        !is_array($pendente) ||
        !isset(
            $pendente['barbearia_id'],
            $pendente['whatsapp'],
            $pendente['criado_em']
        ) ||
        time() - (int)$pendente['criado_em'] > 300
    ) {
        http_response_code(401);
        echo json_encode([
            'erro' => 'Solicite um novo código de acesso.'
        ]);
        exit;
    }

    $barbeariaId = (int)$pendente['barbearia_id'];
    $whatsapp = (string)$pendente['whatsapp'];
    $codigoId = (int)($pendente['codigo_id'] ?? 0);
    $codigo = $dados['codigo'] ?? '';

    // Controla as tentativas da solicitação atual.
    $tentativasSessao = (int)(
        $_SESSION['cliente_otp_tentativas'] ?? 0
    );

    if ($tentativasSessao >= 5) {
        http_response_code(429);

        echo json_encode([
            'erro' => 'Limite de tentativas atingido. Solicite outro código.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    // Conta a tentativa antes de analisar o código.
    $_SESSION['cliente_otp_tentativas'] =
        $tentativasSessao + 1;

    if (
        $barbeariaId <= 0 ||
        $codigoId <= 0 ||
        !preg_match('/^55[1-9][0-9]{9,10}$/', $whatsapp) ||
        !is_string($codigo) ||
        !preg_match('/^[0-9]{6}$/', $codigo)
    ) {
        http_response_code(400);

        echo json_encode([
            'erro' => 'Código inválido.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    // Identifica o cliente exclusivamente pelo servidor.
    $db = Database::getConnection();

    $stmt = $db->prepare("
        SELECT c.id
        FROM clientes c
        INNER JOIN barbearias b
            ON b.id = c.barbearia_id
        WHERE c.barbearia_id = ?
          AND c.whatsapp = ?
          AND b.ativo = 1
        LIMIT 1
    ");

    $stmt->execute([
        $barbeariaId,
        $whatsapp
    ]);

    $clienteId = (int)$stmt->fetchColumn();

    if ($clienteId <= 0) {
        http_response_code(401);

        echo json_encode([
            'erro' => 'Código inválido ou expirado.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    $autenticado = autenticarClientePorCodigo(
        $db,
        $barbeariaId,
        $clienteId,
        $codigoId,
        $codigo
    );

    if (!$autenticado) {
        http_response_code(401);
        echo json_encode([
            'erro' => 'Código inválido ou expirado.'
        ]);
        exit;
    }

    // Somente após a autenticação bem-sucedida,
    // remove os dados temporários da sessão.
    unset(
        $_SESSION['cliente_otp_pendente'],
        $_SESSION['cliente_otp_tentativas']
    );

    echo json_encode([
        'sucesso' => true,
        'mensagem' => 'Acesso autorizado.'
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'erro' => 'Não foi possível verificar o código.'
    ]);
}
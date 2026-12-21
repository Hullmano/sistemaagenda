<?php
// api/solicitar_codigo_cliente.php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/telefone.php';
require_once __DIR__ . '/../helpers/auth_cliente.php';
require_once __DIR__ . '/../helpers/limite_acesso_cliente.php';
require_once __DIR__ . '/../helpers/solicitar_codigo_cliente.php';
require_once __DIR__ . '/../helpers/requisicao_otp.php';

// Ainda não gera nem envia códigos.
// Diagnóstico inicial: valida barbearia e telefone.

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'erro' => 'Método não permitido.'
    ]);
    exit;
}

$dados = lerRequisicaoOtp();

$idRecebido = $dados['barbearia_id'] ?? null;

$barbeariaId = 0;

if (
    is_int($idRecebido) ||
    (is_string($idRecebido) && ctype_digit($idRecebido))
) {
    $barbeariaId = filter_var(
        $idRecebido,
        FILTER_VALIDATE_INT,
        ['options' => [
            'min_range' => 1,
            'max_range' => 2147483647
        ]]
    ) ?: 0;
}

$whatsapp = isset($dados['whatsapp']) &&
    is_string($dados['whatsapp'])
    ? trim($dados['whatsapp'])
    : '';

if ($barbeariaId <= 0 || $whatsapp === '' || strlen($whatsapp) > 40)
{
    http_response_code(400);
    echo json_encode([
        'erro' => 'Dados inválidos.'
    ]);
    exit;
}

$numero = normalizarWhatsappBR($whatsapp);

if ($numero === null) {
    http_response_code(400);
    echo json_encode([
        'erro' => 'Informe um WhatsApp válido com DDD.'
    ]);
    exit;
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare("
    SELECT id, slug
    FROM barbearias
    WHERE id = ?
      AND ativo = 1
    LIMIT 1
");

$stmt->execute([$barbeariaId]);

$barbearia = $stmt->fetch(PDO::FETCH_ASSOC);

$barbeariaExiste = (bool)$barbearia;

$slugBarbearia = $barbearia['slug'] ?? '';
    // Impede solicitações excessivas antes de gerar códigos.
    $solicitacaoPermitida = false;

    if ($barbeariaExiste) {
        $solicitacaoPermitida = registrarSolicitacaoAcessoCliente(
            $db,
            $barbeariaId
        );
    }

    // Resposta genérica: não revela dados da barbearia
    // nem informa se o número pertence a um cliente.
    if (!$solicitacaoPermitida) {
        http_response_code(429);
        echo json_encode([
            'erro' => 'Não foi possível processar a solicitação agora. Tente mais tarde.'
        ]);
        exit;
    }
    // Consulta interna: não revelar o resultado na resposta.
    $stmt = $db->prepare("
        SELECT id
        FROM clientes
        WHERE barbearia_id = ?
        AND whatsapp = ?
        LIMIT 1
    ");

    $stmt->execute([
        $barbeariaId,
        $numero
    ]);

    $clienteId = $stmt->fetchColumn();

    $config = agendaConfig();

    $otpAtivo = ($config['cliente_perfil_otp_ativo'] ?? false) === true;

    // Restrição temporária para teste controlado em produção.
    // Quando configurada, somente o cliente autorizado
    // poderá receber códigos OTP.
    $clienteTesteId = (int)($config['cliente_perfil_otp_cliente_teste_id'] ?? 0);

    // Quando um cliente de teste estiver configurado,
    // restringe o envio do OTP exclusivamente a ele.
    // Valor 0 libera o acesso aos clientes cadastrados.
    if (
        $clienteTesteId > 0 &&
        (int)$clienteId !== $clienteTesteId
    ) {
        $clienteId = false;
    }

    // Impede que a API informe uma solicitação bem-sucedida
    // enquanto o acesso por código estiver desativado.
    if (!$otpAtivo) {
        http_response_code(503);

        echo json_encode([
            'erro' => 'O acesso ao Meu Perfil está temporariamente indisponível.'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }

    // Não mantém uma solicitação anterior ao iniciar outra tentativa.
    iniciarSessaoCliente();

    unset(
        $_SESSION['cliente_otp_pendente'],
        $_SESSION['cliente_otp_tentativas']
    );

    if ($otpAtivo && $clienteId) {
        try {
            $solicitado = solicitarCodigoCliente(
            $db,
            $barbeariaId,
            (int)$clienteId,
            $numero,
            $slugBarbearia
        );

        if (
            is_array($solicitado) &&
            (int)($solicitado['codigo_id'] ?? 0) > 0
        ) {
            $_SESSION['cliente_otp_pendente'] = [
                'barbearia_id' => $barbeariaId,
                'whatsapp' => $numero,
                'codigo_id' => (int)$solicitado['codigo_id'],
                'criado_em' => time()
            ];

            $_SESSION['cliente_otp_tentativas'] = 0;
        }
        } catch (Throwable $e) {
            // Não revela se o cliente existe,
            // se atingiu o limite ou se houve falha no envio.
            // Não registra o código ou dados sensíveis.
        }
    }

    // A resposta não informa se o número pertence a um cliente.
    echo json_encode([
        'sucesso' => true,
        'mensagem' => 'Solicitação recebida.'
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'erro' => 'Não foi possível processar a solicitação.'
    ]);
}
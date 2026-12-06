<?php
// helpers/solicitar_codigo_cliente.php

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/codigo_acesso_cliente.php';
require_once __DIR__ . '/enviar_codigo_cliente.php';

/**
 * Solicita a emissão e o envio de um OTP.
 *
 * Não deve ser chamada sem aplicar previamente
 * o limite de requisições da API pública.
 */
function solicitarCodigoCliente(
    PDO $db,
    int $barbeariaId,
    int $clienteId,
    string $numero,
    string $slugBarbearia
): array|false {
    $config = agendaConfig();

    // Bloqueio obrigatório enquanto o recurso não for ativado.
    if (($config['cliente_perfil_otp_ativo'] ?? false) !== true) {
        return false;
    }

    if (
        $barbeariaId <= 0 ||
        $clienteId <= 0 ||
        !preg_match('/^55[1-9][0-9]{9,10}$/', $numero) ||
        !preg_match('/^[a-z0-9-]{1,80}$/', $slugBarbearia)
    ) {
        return false;
    }

    // Confirma que o cliente pertence à barbearia
    // e que o WhatsApp informado é o cadastrado.
    $stmt = $db->prepare("
        SELECT c.id
        FROM clientes c
        INNER JOIN barbearias b
            ON b.id = c.barbearia_id
        WHERE c.id = ?
        AND c.barbearia_id = ?
        AND c.whatsapp = ?
        AND b.slug = ?
        AND b.ativo = 1
        LIMIT 1
    ");

    $stmt->execute([
        $clienteId,
        $barbeariaId,
        $numero,
        $slugBarbearia
    ]);

    if (!$stmt->fetchColumn()) {
        return false;
    }
    // Identifica a instância da própria barbearia.
    $instancia = 'barber_' . $slugBarbearia;

    // Gera o código e registra seu hash.
    // A função encerra sua transação antes do envio HTTP.
    $registro = registrarCodigoAcessoCliente(
        $db,
        $barbeariaId,
        $clienteId
    );

    $codigoId = (int)($registro['id'] ?? 0);
    $codigo = (string)($registro['codigo'] ?? '');

    if ($codigoId <= 0 || !preg_match('/^[0-9]{6}$/', $codigo)) {
        throw new RuntimeException(
            'Não foi possível preparar o código de acesso.'
        );
    }

    // Não registra o código em logs.
    // Não inclui o código em respostas públicas.
    $envioAceito = false;

try {
    $envioAceito = enviarCodigoAcessoCliente(
    $numero,
    $codigo,
    $instancia
);
} catch (Throwable $e) {
    // Não registra o código nem detalhes sensíveis
    // da requisição em mensagens de erro.
    $envioAceito = false;
} finally {
    unset($codigo, $registro);
}

// Registra o resultado, mesmo quando o envio falha.
$atualizado = atualizarStatusEnvioCodigoCliente(
    $db,
    $codigoId,
    $barbeariaId,
    $clienteId,
    $envioAceito
);

if (!$envioAceito || !$atualizado) {
    return false;
}

return [
    'codigo_id' => $codigoId
];
}
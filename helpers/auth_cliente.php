<?php
// helpers/auth_cliente.php

function iniciarSessaoCliente(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (session_name() !== 'agenda_cliente') {
            throw new RuntimeException(
                'Outra sessão está ativa.'
            );
        }

        return;
    }

    ini_set('session.use_strict_mode', '1');

    // Mantenha o restante da função como está.

    $https = !empty($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off';

    session_name('agenda_cliente');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/agenda',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

function autenticarSessaoCliente(
    int $barbeariaId,
    int $clienteId
): void {
    if ($barbeariaId <= 0 || $clienteId <= 0) {
        throw new InvalidArgumentException(
            'Identificadores invalidos.'
        );
    }

    iniciarSessaoCliente();
    session_regenerate_id(true);

    $_SESSION['cliente_auth'] = [
        'barbearia_id' => $barbeariaId,
        'cliente_id' => $clienteId,
        'ultimo_acesso' => time()
    ];
}

function obterClienteAutenticado(int $barbeariaId): ?int
{
    iniciarSessaoCliente();

    $auth = $_SESSION['cliente_auth'] ?? null;

    if (
        !is_array($auth) ||
        (int)($auth['barbearia_id'] ?? 0) !== $barbeariaId ||
        (int)($auth['cliente_id'] ?? 0) <= 0
    ) {
        return null;
    }

    // Expira a sessão após 30 minutos de inatividade.
    if (
        time() - (int)($auth['ultimo_acesso'] ?? 0) > 1800
    ) {
        unset($_SESSION['cliente_auth']);
        return null;
    }

    $_SESSION['cliente_auth']['ultimo_acesso'] = time();

    return (int)$auth['cliente_id'];
}
/**
 * Autentica o cliente somente após validar
 * o código temporário de acesso.
 */
function autenticarClientePorCodigo(
    PDO $db,
    int $barbeariaId,
    int $clienteId,
    int $codigoId,
    string $codigo
): bool {
    if (
        $barbeariaId <= 0 ||
        $clienteId <= 0 ||
        $codigoId <= 0 ||
        !preg_match('/^[0-9]{6}$/', $codigo)
    ) {
        return false;
    }

    require_once __DIR__ . '/codigo_acesso_cliente.php';

    // Confirma que o cliente pertence à barbearia.
    $stmt = $db->prepare("
        SELECT id
        FROM clientes
        WHERE id = ?
          AND barbearia_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $clienteId,
        $barbeariaId
    ]);

    if (!$stmt->fetchColumn()) {
        return false;
    }

    // Verifica o código, a expiração e o uso único.
    if (!validarCodigoAcessoCliente(
        $db,
        $barbeariaId,
        $clienteId,
        $codigoId,
        $codigo
    )) {
        return false;
    }

    // Somente o código válido permite criar a sessão.
    autenticarSessaoCliente(
        $barbeariaId,
        $clienteId
    );

    return true;
}
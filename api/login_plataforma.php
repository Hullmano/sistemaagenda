<?php
// api/login_plataforma.php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth_plataforma.php';
require_once __DIR__ . '/../helpers/controle_login.php';

iniciarSessaoPlataforma();

function voltarLoginPlataforma(string $mensagem): void
{
    $_SESSION['plataforma_login_erro'] = $mensagem;

    header(
        'Location: /agenda/plataforma/login',
        true,
        303
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

$email = is_string($_POST['email'] ?? null)
    ? trim($_POST['email']) : '';

$senha = is_string($_POST['senha'] ?? null)
    ? $_POST['senha'] : '';

$csrf = is_string($_POST['csrf_token'] ?? null)
    ? $_POST['csrf_token'] : null;

if (!validarTokenCsrfPlataforma($csrf)) {
    http_response_code(403);
    exit('Sessão expirada. Atualize a página de login.');
}

if (
    strlen($email) > 254 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $senha === '' ||
    strlen($senha) > 4096
) {
    voltarLoginPlataforma(
        'Informe um e-mail e uma senha válidos.'
    );
}

try {
    $db = Database::getConnection();

    $resultado = controlarTentativaLogin(
        $db,
        'plataforma',
        $email,
        $_SERVER['REMOTE_ADDR'] ?? '',
        function () use ($db, $email, $senha): ?array {

            $stmt = $db->prepare("
                SELECT id, nome, email, senha
                FROM administradores_plataforma
                WHERE email = ?
                  AND ativo = 1
                LIMIT 1
            ");

            $stmt->execute([$email]);

            $admin = $stmt->fetch(PDO::FETCH_ASSOC);

            $hash = $admin['senha'] ??
                '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

            $senhaValida = password_verify($senha, $hash);

            if (!$admin || !$senhaValida) {
                return null;
            }

            return $admin;
        }
    );

    if ($resultado['status'] === 'bloqueado') {
        voltarLoginPlataforma(
            'Muitas tentativas de acesso. Tente novamente em alguns minutos.'
        );
    }

    if ($resultado['status'] !== 'ok') {
        voltarLoginPlataforma(
            'E-mail ou senha incorretos.'
        );
    }

    $admin = $resultado['usuario'];

    registrarInicioSessaoAgenda();

    $_SESSION['admin_plataforma_id'] = (int)$admin['id'];

    unset($_SESSION['plataforma_login_erro']);

    $_SESSION['csrf_plataforma'] =
        bin2hex(random_bytes(32));

    header(
        'Location: /agenda/plataforma',
        true,
        303
    );

    exit;

} catch (Throwable $e) {
    error_log('Erro interno no login da plataforma.');

    http_response_code(500);
    exit('Erro interno ao realizar login.');
}
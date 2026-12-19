<?php
// api/login.php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/controle_login.php';

iniciarSessaoAdmin();

function voltarLogin(string $slug, string $mensagem): void
{
    $_SESSION['login_erro'] = $mensagem;

    header(
        'Location: /agenda/' .
        rawurlencode($slug) .
        '/admin/login',
        true,
        303
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

$slug = is_string($_POST['slug'] ?? null)
    ? trim($_POST['slug']) : '';

$email = is_string($_POST['email'] ?? null)
    ? trim($_POST['email']) : '';

$senha = is_string($_POST['senha'] ?? null)
    ? $_POST['senha'] : '';

$csrf = is_string($_POST['csrf_token'] ?? null)
    ? $_POST['csrf_token'] : null;

if (
    strlen($slug) > 255 ||
    !preg_match('/^[a-zA-Z0-9_-]+$/D', $slug)
) {
    http_response_code(400);
    exit('Barbearia inválida.');
}

if (!validarTokenCsrf($csrf)) {
    http_response_code(403);
    exit('Sessão expirada. Atualize a página de login.');
}

if (
    strlen($email) > 254 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $senha === '' ||
    strlen($senha) > 4096
) {
    voltarLogin($slug, 'Informe um e-mail e uma senha válidos.');
}

try {
    $db = Database::getConnection();

    $resultado = controlarTentativaLogin(
        $db,
        'barbearia:' . $slug,
        $email,
        $_SERVER['REMOTE_ADDR'] ?? '',
        function () use ($db, $email, $slug, $senha): ?array {

            $stmt = $db->prepare("
                SELECT
                    u.id,
                    u.nome,
                    u.email,
                    u.senha,
                    u.nivel,
                    u.barbearia_id
                FROM usuarios u
                INNER JOIN barbearias b
                    ON b.id = u.barbearia_id
                WHERE u.email = ?
                  AND b.slug = ?
                  AND b.ativo = 1
                  AND u.ativo = 1
                LIMIT 1
            ");

            $stmt->execute([$email, $slug]);
            $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

            // Hash ficticio para reduzir diferencas
            // de tempo quando a conta nao existe.
            $hash = $usuario['senha'] ??
                '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';

            $senhaValida = password_verify($senha, $hash);

            if (
                !$usuario ||
                !$senhaValida ||
                !in_array(
                    $usuario['nivel'],
                    ['dono', 'barbeiro'],
                    true
                )
            ) {
                return null;
            }

            return $usuario;
        }
    );

    if ($resultado['status'] === 'bloqueado') {
        voltarLogin(
            $slug,
            'Muitas tentativas de acesso. Tente novamente em alguns minutos.'
        );
    }

    if ($resultado['status'] !== 'ok') {
        voltarLogin($slug, 'E-mail ou senha incorretos.');
    }

    $usuario = $resultado['usuario'];

    registrarInicioSessaoAgenda();

    $_SESSION['usuario'] = [
        'id' => (int)$usuario['id'],
        'nome' => $usuario['nome'],
        'email' => $usuario['email'],
        'nivel' => $usuario['nivel'],
        'barbearia_id' => (int)$usuario['barbearia_id']
    ];

    unset($_SESSION['login_erro']);

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header(
        'Location: /agenda/' .
        rawurlencode($slug) .
        '/admin',
        true,
        303
    );

    exit;

} catch (Throwable $e) {
    error_log('Erro interno no login administrativo.');

    http_response_code(500);
    exit('Erro interno ao realizar login.');
}
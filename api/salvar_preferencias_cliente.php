<?php
// api/salvar_preferencias_cliente.php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function responderPreferencias(int $status, array $dados): void
{
    http_response_code($status);

    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    responderPreferencias(405, [
        'erro' => 'Método não permitido.'
    ]);
}

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth_cliente.php';

try {
    // A sessão deve pertencer exclusivamente ao cliente.
    iniciarSessaoCliente();

    $conteudo = file_get_contents('php://input');
    $dados = json_decode($conteudo ?: '', true);

    if (!is_array($dados)) {
        responderPreferencias(400, [
            'erro' => 'Dados inválidos.'
        ]);
    }

    $barbeariaId = filter_var(
        $dados['barbearia_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $autorizado = $dados['autorizado'] ?? null;
    $token = $dados['csrf_token'] ?? null;

    if (
        $barbeariaId === false ||
        !is_bool($autorizado) ||
        !is_string($token)
    ) {
        responderPreferencias(400, [
            'erro' => 'Dados inválidos.'
        ]);
    }

    // Confere a identidade vinculada à barbearia.
    $clienteId = obterClienteAutenticado($barbeariaId);

    if ($clienteId === null) {
        responderPreferencias(401, [
            'erro' => 'Sessão expirada. Faça o acesso novamente.'
        ]);
    }

    // Valida o token CSRF gerado na página do perfil.
    $tokenSessao = $_SESSION['cliente_preferencias_csrf'] ?? null;

    if (
        !is_string($tokenSessao) ||
        !hash_equals($tokenSessao, $token)
    ) {
        responderPreferencias(403, [
            'erro' => 'Solicitação não autorizada.'
        ]);
    }

    $db = Database::getConnection();

    // Atualiza exclusivamente o cliente autenticado.
    $stmt = $db->prepare("
        UPDATE clientes
        SET
            lembrete_retorno_autorizado = ?,
            lembrete_retorno_autorizado_em =
                CASE
                    WHEN ? = 1 THEN COALESCE(
                        lembrete_retorno_autorizado_em,
                        NOW()
                    )
                    ELSE NULL
                END
        WHERE id = ?
          AND barbearia_id = ?
    ");

    $valor = $autorizado ? 1 : 0;

    $stmt->execute([
        $valor,
        $valor,
        $clienteId,
        $barbeariaId
    ]);

    responderPreferencias(200, [
        'sucesso' => true,
        'autorizado' => $autorizado,
        'mensagem' => 'Preferência atualizada com sucesso.'
    ]);

} catch (Throwable $e) {
    // Não expõe detalhes internos do banco ou da sessão.
    responderPreferencias(500, [
        'erro' => 'Não foi possível atualizar a preferência.'
    ]);
}
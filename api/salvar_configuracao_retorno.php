<?php
// api/salvar_configuracao_retorno.php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth.php';

function responderRetorno(int $codigo, array $dados): void
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderRetorno(405, ['erro' => 'Metodo nao permitido.']);
}

$usuario = usuarioLogado();

if (!$usuario) {
    responderRetorno(401, ['erro' => 'Sessao expirada.']);
}

if (($usuario['nivel'] ?? '') !== 'dono') {
    responderRetorno(403, [
        'erro' => 'Somente o proprietario pode alterar esta configuracao.'
    ]);
}

if (!validarTokenCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    responderRetorno(403, ['erro' => 'Token de seguranca invalido.']);
}

$dados = json_decode(file_get_contents('php://input'), true);

if (!is_array($dados)) {
    responderRetorno(400, ['erro' => 'Dados invalidos.']);
}

$dias = $dados['lembrete_retorno_antecedencia_dias'] ?? null;

if (!is_int($dias) || $dias < 1 || $dias > 5) {
    responderRetorno(400, [
        'erro' => 'Selecione uma antecedencia entre 1 e 5 dias.'
    ]);
}

try {
    $db = Database::getConnection();

    $stmt = $db->prepare("
        UPDATE barbearias
        SET lembrete_retorno_antecedencia_dias = ?
        WHERE id = ?
          AND ativo = 1
    ");

    $stmt->execute([
        $dias,
        (int)$usuario['barbearia_id']
    ]);

    $stmt = $db->prepare("
        SELECT lembrete_retorno_antecedencia_dias
        FROM barbearias
        WHERE id = ?
          AND ativo = 1
    ");

    $stmt->execute([(int)$usuario['barbearia_id']]);

    $valorSalvo = $stmt->fetchColumn();

    if ($valorSalvo === false) {
        responderRetorno(404, ['erro' => 'Barbearia nao encontrada.']);
    }

    responderRetorno(200, [
        'sucesso' => true,
        'mensagem' => 'Configuracao salva com sucesso.',
        'lembrete_retorno_antecedencia_dias' => (int)$valorSalvo
    ]);

} catch (Throwable $e) {
    error_log('Erro ao salvar configuracao de retorno: ' . $e->getMessage());

    responderRetorno(500, [
        'erro' => 'Erro interno ao salvar a configuracao.'
    ]);
}

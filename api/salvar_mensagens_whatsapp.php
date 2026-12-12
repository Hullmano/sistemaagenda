<?php
// api/salvar_mensagens_whatsapp.php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth.php';

function responderMensagem(int $codigo, array $dados): void
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

// Aceita somente POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderMensagem(405, [
        'erro' => 'Método não permitido.'
    ]);
}

// Exige autenticação.
$usuario = usuarioLogado();

if (!$usuario) {
    responderMensagem(401, [
        'erro' => 'Sessão expirada. Faça login novamente.'
    ]);
}

// Permite proprietário e barbeiro.
if (!in_array($usuario['nivel'], ['dono', 'barbeiro'], true)) {
    responderMensagem(403, [
        'erro' => 'Acesso não autorizado.'
    ]);
}

// Valida o token de segurança.
if (!validarTokenCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    responderMensagem(403, [
        'erro' => 'Token de segurança inválido.'
    ]);
}

// Recebe os dados.
$dados = json_decode(file_get_contents('php://input'), true);

if (!is_array($dados)) {
    responderMensagem(400, [
        'erro' => 'Dados inválidos.'
    ]);
}

// Tipos de mensagens permitidos.
$campos = [
    'confirmacao' => 'mensagem_confirmacao',
    'lembrete' => 'mensagem_lembrete',
    'retorno' => 'mensagem_retorno'
];

$tipo = $dados['tipo'] ?? '';

if (!is_string($tipo) || !isset($campos[$tipo])) {
    responderMensagem(400, [
        'erro' => 'Tipo de mensagem inválido.'
    ]);
}

if (!array_key_exists('mensagem', $dados)) {
    responderMensagem(400, [
        'erro' => 'Mensagem não informada.'
    ]);
}

$mensagem = $dados['mensagem'];

// NULL significa restaurar o texto padrão.
if ($mensagem !== null) {

    if (!is_string($mensagem)) {
        responderMensagem(400, [
            'erro' => 'Texto da mensagem inválido.'
        ]);
    }

    $mensagem = trim($mensagem);

    if ($mensagem === '') {
        $mensagem = null;
    }

    if ($mensagem !== null) {

        if (mb_strlen($mensagem, 'UTF-8') > 1000) {
            responderMensagem(400, [
                'erro' => 'A mensagem deve ter até 1000 caracteres.'
            ]);
        }

        // Permite somente os campos dinâmicos autorizados.
        $verificacao = str_replace(
            ['{cliente}', '{barbearia}'],
            '',
            $mensagem
        );

        if (
            str_contains($verificacao, '{') ||
            str_contains($verificacao, '}')
        ) {
            responderMensagem(400, [
                'erro' => 'A mensagem contém campos dinâmicos inválidos.'
            ]);
        }
    }
}

// A barbearia é identificada pela sessão.
$barbeariaId = (int)$usuario['barbearia_id'];

// Nome da coluna obtido exclusivamente da lista autorizada.
$campo = $campos[$tipo];

try {

    $db = Database::getConnection();

    $stmt = $db->prepare("
        UPDATE barbearias
        SET {$campo} = ?
        WHERE id = ?
          AND ativo = 1
    ");

    $stmt->execute([
        $mensagem,
        $barbeariaId
    ]);

    responderMensagem(200, [
        'sucesso' => true,
        'mensagem' => $mensagem === null
            ? 'Mensagem padrão restaurada com sucesso.'
            : 'Mensagem personalizada salva com sucesso.'
    ]);

} catch (Throwable $e) {

    error_log(
        'Erro ao salvar mensagem WhatsApp: ' .
        $e->getMessage()
    );

    responderMensagem(500, [
        'erro' => 'Não foi possível salvar a mensagem.'
    ]);
}
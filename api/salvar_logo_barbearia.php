<?php
// api/salvar_logo_barbearia.php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/logo_barbearia.php';

function responderLogo(int $codigo, array $dados): void
{
    http_response_code($codigo);

    echo json_encode(
        $dados,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

// Aceita somente POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderLogo(405, [
        'erro' => 'Método não permitido.'
    ]);
}

// Exige autenticação.
$usuario = usuarioLogado();

if (!$usuario) {
    responderLogo(401, [
        'erro' => 'Faça login novamente.'
    ]);
}

// Somente o proprietário pode alterar a logomarca.
if ($usuario['nivel'] !== 'dono') {
    responderLogo(403, [
        'erro' => 'Esta operação é exclusiva do proprietário.'
    ]);
}

// Proteção CSRF.
if (!validarTokenCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    responderLogo(403, [
        'erro' => 'Token de segurança inválido.'
    ]);
}

$acao = $_POST['acao'] ?? '';

if (!in_array($acao, ['salvar', 'remover'], true)) {
    responderLogo(400, [
        'erro' => 'Operação inválida.'
    ]);
}

// Identifica a barbearia exclusivamente pela sessão.
$barbeariaId = (int)$usuario['barbearia_id'];

$diretorio = __DIR__ . '/../storage/logos';

$db = null;
$novoArquivo = null;
$logoAntiga = null;
$confirmado = false;

try {

    if (!is_dir($diretorio) || !is_writable($diretorio)) {
        throw new RuntimeException(
            'Diretório de logomarcas indisponível.'
        );
    }

    if ($acao === 'salvar') {

        if (!isset($_FILES['logo'])) {
            throw new InvalidArgumentException(
                'Selecione uma imagem.'
            );
        }

        // Valida, redimensiona e comprime.
        $conteudo = otimizarLogoBarbearia($_FILES['logo']);

        // Nome exclusivo, sem utilizar o nome original.
        $novoArquivo =
            $barbeariaId . '_' .
            bin2hex(random_bytes(16)) .
            '.webp';

        $caminho = $diretorio . '/' . $novoArquivo;

        $gravado = file_put_contents(
            $caminho,
            $conteudo,
            LOCK_EX
        );

        if ($gravado !== strlen($conteudo)) {
            throw new RuntimeException(
                'Falha ao armazenar a logomarca.'
            );
        }
    }

    $db = Database::getConnection();

    $db->beginTransaction();

    // Bloqueia alterações simultâneas na mesma barbearia.
    $stmt = $db->prepare("
        SELECT logo_arquivo
        FROM barbearias
        WHERE id = ?
          AND ativo = 1
        LIMIT 1
        FOR UPDATE
    ");

    $stmt->execute([$barbeariaId]);

    $barbearia = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$barbearia) {
        throw new RuntimeException(
            'Barbearia indisponível.'
        );
    }

    $logoAntiga = $barbearia['logo_arquivo'];

    $stmt = $db->prepare("
        UPDATE barbearias
        SET logo_arquivo = ?
        WHERE id = ?
          AND ativo = 1
    ");

    $stmt->execute([
        $novoArquivo,
        $barbeariaId
    ]);

    $db->commit();

    $confirmado = true;

    // Exclui a imagem antiga somente após salvar no banco.
    // Valida o nome e a barbearia antes da exclusão.
    if (
        is_string($logoAntiga) &&
        $logoAntiga !== $novoArquivo &&
        preg_match(
            '/^' . $barbeariaId . '_[a-f0-9]{32}\.webp$/D',
            $logoAntiga
        )
    ) {
        $caminhoAntigo = $diretorio . '/' . $logoAntiga;

        if (is_file($caminhoAntigo)) {
            if (!@unlink($caminhoAntigo)) {
                error_log(
                    'Falha ao excluir logomarca antiga.'
                );
            }
        }
    }

    responderLogo(200, [
        'sucesso' => true,
        'mensagem' => $acao === 'salvar'
            ? 'Logomarca salva com sucesso!'
            : 'Logomarca removida com sucesso!',
        'logo_arquivo' => $novoArquivo,
        'tamanho_bytes' => $acao === 'salvar'
            ? strlen($conteudo)
            : 0
    ]);

} catch (Throwable $e) {

    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }

    // Remove a nova imagem se a operação falhar
    // antes da confirmação no banco.
    if (!$confirmado && $novoArquivo !== null) {

        $caminho = $diretorio . '/' . $novoArquivo;

        if (is_file($caminho)) {
            @unlink($caminho);
        }
    }

    if ($e instanceof InvalidArgumentException) {
        responderLogo(400, [
            'erro' => $e->getMessage()
        ]);
    }

    error_log(
        'Erro ao salvar logomarca: ' . $e->getMessage()
    );

    responderLogo(500, [
        'erro' => 'Não foi possível atualizar a logomarca.'
    ]);
}
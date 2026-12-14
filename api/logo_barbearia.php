<?php
// api/logo_barbearia.php

declare(strict_types=1);

require_once __DIR__ . '/../db.php';

function logoNaoEncontrada(): void
{
    http_response_code(404);
    header('Cache-Control: no-store');
    exit;
}

// Permite apenas a consulta da imagem.
if (!in_array(
    $_SERVER['REQUEST_METHOD'],
    ['GET', 'HEAD'],
    true
)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$barbeariaId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$versao = $_GET['v'] ?? '';

if (
    !$barbeariaId ||
    !is_string($versao) ||
    !preg_match('/^[a-f0-9]{32}$/D', $versao)
) {
    logoNaoEncontrada();
}

try {

    $db = Database::getConnection();

    // Busca somente a logomarca de uma barbearia ativa.
    $stmt = $db->prepare("
        SELECT logo_arquivo
        FROM barbearias
        WHERE id = ?
          AND ativo = 1
        LIMIT 1
    ");

    $stmt->execute([$barbeariaId]);

    $arquivo = $stmt->fetchColumn();

    // Reconstrói o nome esperado da imagem.
    $arquivoEsperado =
        $barbeariaId . '_' . $versao . '.webp';

    if (
        !is_string($arquivo) ||
        $arquivo !== $arquivoEsperado
    ) {
        logoNaoEncontrada();
    }

    $caminho =
        __DIR__ . '/../storage/logos/' . $arquivo;

    if (
        !is_file($caminho) ||
        !is_readable($caminho)
    ) {
        logoNaoEncontrada();
    }

    $conteudo = @file_get_contents(
        $caminho,
        false,
        null,
        0,
        51201
    );

    if (
        $conteudo === false ||
        strlen($conteudo) === 0 ||
        strlen($conteudo) > 51200
    ) {
        logoNaoEncontrada();
    }

    // Identificador da versão para o cache.
    $etag = '"' . $versao . '"';

    header('Content-Type: image/webp');
    header('X-Content-Type-Options: nosniff');

    // Cache de sete dias.
    header('Cache-Control: public, max-age=604800, immutable');
    header('ETag: ' . $etag);

    if (
        ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag
    ) {
        http_response_code(304);
        exit;
    }

    header('Content-Length: ' . strlen($conteudo));

    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        echo $conteudo;
    }

    exit;

} catch (Throwable $e) {

    error_log(
        'Erro ao consultar logomarca: ' .
        $e->getMessage()
    );

    http_response_code(500);
    header('Cache-Control: no-store');
    exit;
}
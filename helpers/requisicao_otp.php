<?php

declare(strict_types=1);

function lerRequisicaoOtp(): array
{
    $tipo = strtolower(trim(explode(
        ';',
        $_SERVER['CONTENT_TYPE'] ?? '',
        2
    )[0]));

    if ($tipo !== 'application/json') {
        http_response_code(415);
        echo json_encode([
            'erro' => 'Tipo de conteudo nao permitido.'
        ]);
        exit;
    }

    // Limita o corpo da requisicao a 4 KB.
    $conteudo = file_get_contents(
        'php://input',
        false,
        null,
        0,
        4097
    );

    if ($conteudo === false) {
        http_response_code(400);
        echo json_encode(['erro' => 'Dados invalidos.']);
        exit;
    }

    if (strlen($conteudo) > 4096) {
        http_response_code(413);
        echo json_encode(['erro' => 'Conteudo excessivo.']);
        exit;
    }

    $dados = json_decode($conteudo, true);

    if (
        json_last_error() !== JSON_ERROR_NONE ||
        !is_array($dados)
    ) {
        http_response_code(400);
        echo json_encode(['erro' => 'Dados invalidos.']);
        exit;
    }

    return $dados;
}
<?php
// helpers/logo_barbearia.php

declare(strict_types=1);

const LOGO_MAX_UPLOAD = 2 * 1024 * 1024;
const LOGO_MAX_PIXELS = 4000000;
const LOGO_MAX_LARGURA = 400;
const LOGO_MAX_ALTURA = 200;
const LOGO_MAX_BYTES = 50 * 1024;

/**
 * Valida e otimiza uma imagem enviada pelo proprietário.
 * Retorna o conteúdo da imagem em formato WebP.
 */
function otimizarLogoBarbearia(array $arquivo): string
{
    if (
        !extension_loaded('gd') ||
        !function_exists('imagewebp')
    ) {
        throw new RuntimeException(
            'O processamento de imagens está indisponível.'
        );
    }

    if (($arquivo['error'] ?? null) !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException(
            'Não foi possível receber a imagem.'
        );
    }

    $temporario = $arquivo['tmp_name'] ?? '';

    if (
        !is_string($temporario) ||
        !is_uploaded_file($temporario)
    ) {
        throw new InvalidArgumentException(
            'Arquivo enviado inválido.'
        );
    }

    $tamanho = filesize($temporario);

    if (
        $tamanho === false ||
        $tamanho <= 0 ||
        $tamanho > LOGO_MAX_UPLOAD
    ) {
        throw new InvalidArgumentException(
            'A imagem deve ter no máximo 2 MB.'
        );
    }

    // Valida o formato real, não apenas a extensão.
    $info = @getimagesize($temporario);

    if ($info === false) {
        throw new InvalidArgumentException(
            'O arquivo não é uma imagem válida.'
        );
    }

    $largura = (int)$info[0];
    $altura = (int)$info[1];
    $tipo = (int)$info[2];

    if (
        $largura <= 0 ||
        $altura <= 0 ||
        $largura > LOGO_MAX_PIXELS ||
        $altura > LOGO_MAX_PIXELS ||
        $largura * $altura > LOGO_MAX_PIXELS
    ) {
        throw new InvalidArgumentException(
            'A imagem deve ter no máximo 4 megapixels.'
        );
    }

    // Aceita somente os formatos autorizados.
    $origem = match ($tipo) {
        IMAGETYPE_JPEG =>
            @imagecreatefromjpeg($temporario),

        IMAGETYPE_PNG =>
            @imagecreatefrompng($temporario),

        IMAGETYPE_WEBP =>
            @imagecreatefromwebp($temporario),

        default => throw new InvalidArgumentException(
            'Utilize uma imagem PNG, JPG ou WebP.'
        )
    };

    if ($origem === false) {
        throw new InvalidArgumentException(
            'Não foi possível processar a imagem.'
        );
    }

    $destino = null;

    try {

        // Redimensionamento proporcional.
        // Imagens pequenas não serão ampliadas.
        $escala = min(
            LOGO_MAX_LARGURA / $largura,
            LOGO_MAX_ALTURA / $altura,
            1
        );

        $novaLargura = max(
            1,
            (int)round($largura * $escala)
        );

        $novaAltura = max(
            1,
            (int)round($altura * $escala)
        );

        $destino = imagecreatetruecolor(
            $novaLargura,
            $novaAltura
        );

        if ($destino === false) {
            throw new RuntimeException(
                'Falha ao preparar a imagem.'
            );
        }

        // Preserva o fundo transparente.
        imagealphablending($destino, false);
        imagesavealpha($destino, true);

        $transparente = imagecolorallocatealpha(
            $destino,
            0,
            0,
            0,
            127
        );

        imagefill($destino, 0, 0, $transparente);

        if (!imagecopyresampled(
            $destino,
            $origem,
            0,
            0,
            0,
            0,
            $novaLargura,
            $novaAltura,
            $largura,
            $altura
        )) {
            throw new RuntimeException(
                'Falha ao redimensionar a imagem.'
            );
        }

        // Reduz gradualmente a qualidade, se necessário.
        foreach ([90, 80, 70, 60, 50, 40] as $qualidade) {

            ob_start();

            try {
                $sucesso = imagewebp(
                    $destino,
                    null,
                    $qualidade
                );

                $conteudo = ob_get_contents();

            } finally {
                ob_end_clean();
            }

            if (
                $sucesso &&
                is_string($conteudo) &&
                $conteudo !== '' &&
                strlen($conteudo) <= LOGO_MAX_BYTES
            ) {
                $infoFinal = @getimagesizefromstring(
                    $conteudo
                );

                if (
                    $infoFinal !== false &&
                    $infoFinal[2] === IMAGETYPE_WEBP
                ) {
                    return $conteudo;
                }
            }
        }

        throw new InvalidArgumentException(
            'Não foi possível reduzir a imagem para 50 KB. ' .
            'Selecione uma logomarca mais simples.'
        );

    } finally {

        if ($destino instanceof GdImage) {
            imagedestroy($destino);
        }

        imagedestroy($origem);
    }
}
/**
 * Gera o endereço público da logomarca.
 */
function gerarUrlLogoBarbearia(
    int $barbeariaId,
    ?string $arquivo
): ?string {

    if ($barbeariaId <= 0 || $arquivo === null) {
        return null;
    }

    $padrao =
        '/^' . $barbeariaId .
        '_([a-f0-9]{32})\.webp$/D';

    if (!preg_match($padrao, $arquivo, $partes)) {
        return null;
    }

    return '/agenda/api/logo_barbearia.php?id=' .
        $barbeariaId . '&v=' . $partes[1];
}
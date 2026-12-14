<?php
// views/admin_personalizacao.php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/logo_barbearia.php';

$usuario = exigirDono();

$barbeariaId = (int)$usuario['barbearia_id'];

$db = Database::getConnection();

$stmt = $db->prepare("
    SELECT id, nome, slug, logo_arquivo
    FROM barbearias
    WHERE id = ?
      AND ativo = 1
    LIMIT 1
");

$stmt->execute([$barbeariaId]);

$configPersonalizacao = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$configPersonalizacao) {
    http_response_code(404);
    exit('Barbearia não encontrada.');
}

$logoUrl = gerarUrlLogoBarbearia(
    $barbeariaId,
    $configPersonalizacao['logo_arquivo']
);

$slugSeguro = rawurlencode(
    $configPersonalizacao['slug']
);

$nomeSeguro = htmlspecialchars(
    $configPersonalizacao['nome'],
    ENT_QUOTES,
    'UTF-8'
);

$opcoesJson = JSON_HEX_TAG | JSON_HEX_AMP |
              JSON_HEX_APOS | JSON_HEX_QUOT |
              JSON_UNESCAPED_UNICODE;
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Personalização</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>

        :root {
            --bg-main: #0B0F19;
            --bg-card: #151B2C;
            --border-color: #222B45;
            --text-primary: #F4F6F9;
            --text-secondary: #8F9BB3;
        }

        body {
            background: var(--bg-main);
            color: var(--text-primary);
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        .navbar-custom {
            background: var(--bg-card);
            border-bottom: 1px solid var(--border-color);
        }

        .personalizacao-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 16px;
        }

        .texto-secundario {
            color: var(--text-secondary);
        }

        .logo-preview {
            min-height: 150px;
            background: var(--bg-main);
            border: 1px dashed #475569;
            border-radius: 12px;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .logo-preview img {
            max-width: 100%;
            max-height: 130px;
            object-fit: contain;
        }

        .header-preview {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 16px;
            min-height: 90px;
        }

        .header-preview img {
            max-width: 170px;
            max-height: 65px;
            object-fit: contain;
        }

        .form-control {
            background: var(--bg-main);
            color: var(--text-primary);
            border-color: #475569;
        }

        .form-control:focus {
            background: var(--bg-main);
            color: var(--text-primary);
            border-color: #FFC107;
            box-shadow: none;
        }

        .marca-preview {
            min-width: 0;
            overflow-wrap: anywhere;
        }

    </style>

</head>

<body>

<nav class="navbar navbar-custom sticky-top py-3">

    <div class="container d-flex justify-content-between
                align-items-center"
         style="max-width: 480px;">

        <a href="/agenda/<?= $slugSeguro ?>/admin"
           class="texto-secundario text-decoration-none small">

            <i class="fa-solid fa-chevron-left me-1"></i>
            Painel

        </a>

        <span class="fw-bold">
            Personalização
        </span>

        <div></div>

    </div>

</nav>

<main class="container py-4" style="max-width: 480px;">

    <div class="personalizacao-card p-4 shadow-sm">

        <h5 class="fw-bold mb-2">

            <i class="fa-solid fa-palette text-warning me-2"></i>

            Identidade visual

        </h5>

        <p class="texto-secundario small mb-4">
            Personalize sua página de agendamento
            com a logomarca da sua barbearia.
        </p>

        <label class="form-label fw-bold">
            Logomarca
        </label>

        <div class="logo-preview mb-3">

            <img id="imagemPreview"
                 alt="<?= $nomeSeguro ?>"
                 class="d-none">

            <div id="semLogo"
                 class="text-center texto-secundario">

                <i class="fa-solid fa-image fa-2x mb-2"></i>

                <div class="small">
                    Nenhuma logomarca cadastrada
                </div>

            </div>

        </div>

        <input type="file"
               id="arquivoLogo"
               class="form-control mb-2"
               accept="image/png,image/jpeg,image/webp">

        <div class="texto-secundario small mb-3">

            PNG, JPG ou WebP. Máximo de 2 MB
            e 4 megapixels.

        </div>

        <div class="small texto-secundario mb-4">

            <i class="fa-solid fa-circle-info text-warning me-1"></i>

            Recomendamos uma imagem com fundo transparente.
            Sua logomarca será otimizada automaticamente
            para ocupar no máximo 50 KB.

        </div>

        <h6 class="fw-bold mb-3">
            Prévia da página pública
        </h6>

        <div class="header-preview d-flex
                    justify-content-between
                    align-items-center gap-2 mb-4">

            <div class="marca-preview">

                <img id="logoCabecalho"
                     alt="<?= $nomeSeguro ?>"
                     class="d-none">

                <div id="nomeCabecalho">

                    <h6 class="m-0 fw-bold text-warning">
                        <?= $nomeSeguro ?>
                    </h6>

                    <small class="texto-secundario"
                           style="font-size: .7rem;">

                        Agendamento Online Mobile

                    </small>

                </div>

            </div>

            <span class="btn btn-sm btn-outline-warning
                         rounded-pill text-nowrap"
                  style="font-size: .75rem;">

                <i class="fa-solid fa-user-circle"></i>
                Meu Perfil

            </span>

        </div>

        <button type="button"
                id="btnSalvarLogo"
                class="btn btn-warning w-100 fw-bold py-2 mb-2"
                disabled>

            <i class="fa-solid fa-floppy-disk me-1"></i>

            Salvar logomarca

        </button>

        <button type="button"
                id="btnRemoverLogo"
                class="btn btn-outline-danger w-100 py-2 d-none">

            <i class="fa-solid fa-trash me-1"></i>

            Remover logomarca

        </button>

        <div id="feedback"
             class="alert mt-3 mb-0 d-none"
             role="alert"></div>

    </div>

</main>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const csrf =
        <?= json_encode(gerarTokenCsrf(), $opcoesJson) ?>;

    const barbeariaId = <?= $barbeariaId ?>;

    let logoAtual =
        <?= json_encode($logoUrl, $opcoesJson) ?>;

    const arquivo = document.getElementById('arquivoLogo');

    const imagemPreview =
        document.getElementById('imagemPreview');

    const logoCabecalho =
        document.getElementById('logoCabecalho');

    const nomeCabecalho =
        document.getElementById('nomeCabecalho');

    const semLogo = document.getElementById('semLogo');

    const btnSalvar =
        document.getElementById('btnSalvarLogo');

    const btnRemover =
        document.getElementById('btnRemoverLogo');

    const feedback = document.getElementById('feedback');

    let previewTemporario = null;
    let processando = false;
    let selecaoValida = false;

    function mostrarFeedback(mensagem, sucesso) {

        feedback.textContent = mensagem;

        feedback.classList.remove(
            'd-none',
            'alert-success',
            'alert-danger'
        );

        feedback.classList.add(
            sucesso ? 'alert-success' : 'alert-danger'
        );
    }

    function exibirLogo(url) {

        const temLogo = Boolean(url);

        imagemPreview.classList.toggle('d-none', !temLogo);

        logoCabecalho.classList.toggle('d-none', !temLogo);

        semLogo.classList.toggle('d-none', temLogo);

        nomeCabecalho.classList.toggle('d-none', temLogo);

        if (temLogo) {

            imagemPreview.src = url;
            logoCabecalho.src = url;

        } else {

            imagemPreview.removeAttribute('src');
            logoCabecalho.removeAttribute('src');

        }
    }

    function limparPreviewTemporario() {

        if (previewTemporario) {

            URL.revokeObjectURL(previewTemporario);
            previewTemporario = null;

        }
    }

    function atualizarBotoes() {

        btnSalvar.disabled =
            processando || !selecaoValida;

        btnRemover.disabled = processando;

        arquivo.disabled = processando;

        btnRemover.classList.toggle(
            'd-none',
            !logoAtual
        );
    }

    function limparSelecao() {

        selecaoValida = false;

        arquivo.value = '';

        limparPreviewTemporario();

        exibirLogo(logoAtual);

        atualizarBotoes();
    }

    imagemPreview.addEventListener('error', function () {

        if (!imagemPreview.hasAttribute('src')) {
            return;
        }

        limparSelecaoSemImagem();

        mostrarFeedback(
            'Não foi possível exibir a logomarca.',
            false
        );
    });

    function limparSelecaoSemImagem() {

        selecaoValida = false;
        arquivo.value = '';

        limparPreviewTemporario();

        exibirLogo(null);
        atualizarBotoes();
    }

    arquivo.addEventListener('change', function () {

        limparPreviewTemporario();

        selecaoValida = false;

        atualizarBotoes();

        feedback.classList.add('d-none');

        const imagem = arquivo.files[0];

        if (!imagem) {

            exibirLogo(logoAtual);
            return;

        }

        const tiposPermitidos = [
            'image/png',
            'image/jpeg',
            'image/webp'
        ];

        if (!tiposPermitidos.includes(imagem.type)) {

            limparSelecao();

            mostrarFeedback(
                'Selecione uma imagem PNG, JPG ou WebP.',
                false
            );

            return;
        }

        if (imagem.size > 2 * 1024 * 1024) {

            limparSelecao();

            mostrarFeedback(
                'A imagem deve ter no máximo 2 MB.',
                false
            );

            return;
        }

        const url = URL.createObjectURL(imagem);

        previewTemporario = url;

        const testeImagem = new Image();

        testeImagem.onload = function () {

            if (previewTemporario !== url) {
                return;
            }

            if (
                testeImagem.naturalWidth *
                testeImagem.naturalHeight > 4000000
            ) {

                limparSelecao();

                mostrarFeedback(
                    'A imagem deve ter no máximo 4 megapixels.',
                    false
                );

                return;
            }

            selecaoValida = true;

            exibirLogo(url);

            atualizarBotoes();
        };

        testeImagem.onerror = function () {

            if (previewTemporario !== url) {
                return;
            }

            limparSelecao();

            mostrarFeedback(
                'Não foi possível abrir essa imagem.',
                false
            );
        };

        testeImagem.src = url;

    });

    async function enviarLogo(acao) {

        if (processando) return;

        if (acao === 'salvar' && !selecaoValida) {
            return;
        }

        processando = true;

        atualizarBotoes();

        feedback.classList.add('d-none');

        const dadosEnvio = new FormData();

        dadosEnvio.append('acao', acao);

        if (acao === 'salvar') {

            dadosEnvio.append(
                'logo',
                arquivo.files[0]
            );
        }

        btnSalvar.textContent = 'Processando...';

        try {

            const resposta = await fetch(

                '/agenda/api/salvar_logo_barbearia.php',

                {
                    method: 'POST',
                    credentials: 'same-origin',

                    headers: {
                        'X-CSRF-Token': csrf
                    },

                    body: dadosEnvio
                }
            );

            const dados = await resposta.json();

            if (!resposta.ok || dados.sucesso !== true) {

                throw new Error(
                    dados.erro ||
                    'Não foi possível atualizar a logomarca.'
                );
            }

            if (dados.logo_arquivo) {

                const padrao = new RegExp(
                    '^' + barbeariaId +
                    '_([a-f0-9]{32})\\.webp$'
                );

                const resultado =
                    dados.logo_arquivo.match(padrao);

                if (!resultado) {
                    throw new Error(
                        'Identificador de imagem inválido.'
                    );
                }

                logoAtual =
                    '/agenda/api/logo_barbearia.php?id=' +
                    barbeariaId +
                    '&v=' + resultado[1];

            } else {

                logoAtual = null;

            }

            limparSelecao();

            let mensagem = dados.mensagem;

            if (acao === 'salvar') {

                const tamanho =
                    (dados.tamanho_bytes / 1024)
                        .toFixed(1);

                mensagem += ' Tamanho final: ' +
                            tamanho + ' KB.';
            }

            mostrarFeedback(mensagem, true);

        } catch (erro) {

            mostrarFeedback(
                erro.message || 'Erro de comunicação.',
                false
            );

        } finally {

            processando = false;

            btnSalvar.textContent = 'Salvar logomarca';

            atualizarBotoes();
        }
    }

    btnSalvar.addEventListener('click', function () {

        enviarLogo('salvar');

    });

    btnRemover.addEventListener('click', function () {

        if (confirm('Deseja remover sua logomarca?')) {

            enviarLogo('remover');

        }
    });

    exibirLogo(logoAtual);

    atualizarBotoes();

});

</script>

</body>
</html>
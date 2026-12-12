<?php
// views/admin_mensagens.php

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth.php';
require_once __DIR__ . '/../helpers/mensagens_whatsapp.php';

$usuario = exigirLogin();

$barbeariaId = (int)$usuario['barbearia_id'];

$db = Database::getConnection();

$stmt = $db->prepare("
    SELECT nome, slug,
           mensagem_confirmacao,
           mensagem_lembrete,
           mensagem_retorno
    FROM barbearias
    WHERE id = ?
      AND ativo = 1
    LIMIT 1
");

$stmt->execute([$barbeariaId]);

$configMensagens = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$configMensagens) {
    http_response_code(404);
    exit('Barbearia não encontrada.');
}

$padroes = modelosPadraoWhatsapp();

$mensagens = [
    'confirmacao' => $configMensagens['mensagem_confirmacao'],
    'lembrete' => $configMensagens['mensagem_lembrete'],
    'retorno' => $configMensagens['mensagem_retorno']
];

$opcoesJson = JSON_HEX_TAG | JSON_HEX_AMP |
              JSON_HEX_APOS | JSON_HEX_QUOT |
              JSON_UNESCAPED_UNICODE;

$slugSeguro = rawurlencode($configMensagens['slug']);
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Mensagens automáticas</title>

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

        .mensagem-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: 16px;
        }

        .texto-secundario {
            color: var(--text-secondary);
        }

        .form-control,
        .form-select {
            background-color: var(--bg-main);
            color: var(--text-primary);
            border-color: var(--border-color);
        }

        .form-control:focus,
        .form-select:focus {
            background-color: var(--bg-main);
            color: var(--text-primary);
            border-color: #64748B;
            box-shadow: none;
        }

        textarea {
            min-height: 180px;
            resize: vertical;
        }

        .parte-fixa {
            background: var(--bg-main);
            border: 1px dashed #475569;
            border-radius: 10px;
            padding: 15px;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            font-size: .85rem;
        }

        .whatsapp-preview {
            background: #0B141A;
            padding: 16px;
            border-radius: 12px;
        }

        .whatsapp-balao {
            background: #005C4B;
            color: #E9EDEF;
            border-radius: 12px 12px 0 12px;
            padding: 14px;
            font-size: .90rem;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
            line-height: 1.5;
        }

        .preview-link {
            color: #53BDEB;
        }
    </style>
</head>

<body>

<nav class="navbar navbar-custom sticky-top py-3">
    <div class="container d-flex justify-content-between
                align-items-center"
         style="max-width: 560px;">

        <a href="/agenda/<?= $slugSeguro ?>/admin"
           class="texto-secundario text-decoration-none small">
            <i class="fa-solid fa-chevron-left me-1"></i>
            Painel
        </a>

        <span class="fw-bold">
            Mensagens automáticas
        </span>

        <div></div>
    </div>
</nav>

<main class="container py-4" style="max-width: 560px;">

    <div class="mensagem-card p-3 p-sm-4">

        <h5 class="fw-bold mb-2">
            <i class="fa-brands fa-whatsapp text-success me-2"></i>
            Personalizar mensagens
        </h5>

        <p class="texto-secundario small mb-4">
            Personalize a comunicação com seus clientes.
            As informações do agendamento e os links
            são acrescentados automaticamente.
        </p>

        <label for="tipoMensagem" class="form-label fw-bold">
            Tipo de mensagem
        </label>

        <select id="tipoMensagem"
                class="form-select mb-4">

            <option value="confirmacao">
                Confirmação de agendamento
            </option>

            <option value="lembrete">
                Lembrete de agendamento
            </option>

            <option value="retorno">
                Lembrete de retorno
            </option>

        </select>

        <label for="textoMensagem" class="form-label fw-bold">
            Texto personalizável
        </label>

        <textarea id="textoMensagem"
                  class="form-control"
                  maxlength="1000"></textarea>

        <div class="text-end texto-secundario small mt-1">
            <span id="contador">0</span>/1000
        </div>

        <p class="texto-secundario small mt-3 mb-2">
            Inserir informações automáticas:
        </p>

        <div class="d-flex flex-wrap gap-2 mb-3">

            <button type="button"
                    class="btn btn-outline-light btn-sm campo-dinamico"
                    data-campo="{cliente}">
                <i class="fa-solid fa-plus me-1"></i>
                Nome do cliente
            </button>

            <button type="button"
                    class="btn btn-outline-light btn-sm campo-dinamico"
                    data-campo="{barbearia}">
                <i class="fa-solid fa-plus me-1"></i>
                Barbearia
            </button>

        </div>

        <button type="button"
                id="btnRestaurar"
                class="btn btn-outline-secondary btn-sm mb-4">

            <i class="fa-solid fa-rotate-left me-1"></i>
            Restaurar padrão

        </button>

        <div class="mb-3">

            <h6 class="fw-bold">
                <i class="fa-solid fa-lock texto-secundario me-1"></i>
                Informações obrigatórias
            </h6>

            <p class="texto-secundario small">
                Esta parte é acrescentada pelo sistema
                e não pode ser alterada.
            </p>

            <div id="parteFixa"
                 class="parte-fixa"></div>

        </div>

        <h6 class="fw-bold mt-4 mb-3">
            Prévia da mensagem
        </h6>

        <div class="whatsapp-preview mb-4">

            <div class="whatsapp-balao"><span id="previewTexto"></span><span id="previewFixo"></span><span id="previewLink" class="preview-link"></span></div>

            <div class="text-end mt-1"
                 style="color: #8F9BB3; font-size: .7rem;">
                Prévia ilustrativa
                <i class="fa-solid fa-check-double text-info"></i>
            </div>

        </div>

        <button type="button"
                id="btnSalvar"
                class="btn btn-success w-100 fw-bold py-2"
                disabled>

            <i class="fa-solid fa-floppy-disk me-1"></i>
            Salvar mensagem

        </button>

        <div id="feedback"
             class="alert mt-3 d-none"
             role="alert"></div>

    </div>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const padroes = <?= json_encode($padroes, $opcoesJson) ?>;

    const mensagensSalvas =
        <?= json_encode($mensagens, $opcoesJson) ?>;

    const nomeBarbearia =
        <?= json_encode($configMensagens['nome'], $opcoesJson) ?>;

    const slug =
        <?= json_encode($configMensagens['slug'], $opcoesJson) ?>;

    const csrf =
        <?= json_encode(gerarTokenCsrf(), $opcoesJson) ?>;

    const seletor = document.getElementById('tipoMensagem');
    const texto = document.getElementById('textoMensagem');
    const contador = document.getElementById('contador');

    const parteFixa = document.getElementById('parteFixa');

    const previewTexto = document.getElementById('previewTexto');
    const previewFixo = document.getElementById('previewFixo');
    const previewLink = document.getElementById('previewLink');

    const btnSalvar = document.getElementById('btnSalvar');
    const btnRestaurar = document.getElementById('btnRestaurar');
    const feedback = document.getElementById('feedback');

    const rascunhos = {};

    let tipoAtual = seletor.value;
    let salvando = false;

    Object.keys(padroes).forEach(function (tipo) {
        rascunhos[tipo] =
            mensagensSalvas[tipo] ?? padroes[tipo];
    });

    function mensagemAlterada() {

        const original =
            mensagensSalvas[tipoAtual] ?? padroes[tipoAtual];

        return texto.value !== original ||
            (
                mensagensSalvas[tipoAtual] !== null &&
                texto.value === padroes[tipoAtual]
            );
    }

    function atualizarPreview() {

        contador.textContent = Array.from(texto.value).length;

        let mensagem = texto.value.trim();

        if (!mensagem) {
            mensagem = padroes[tipoAtual];
        }

        mensagem = mensagem.replace(
            /\{cliente\}|\{barbearia\}/g,
            function (campo) {
                return campo === '{cliente}'
                    ? 'João'
                    : nomeBarbearia;
            }
        );

        let fixo = '';
        let link = '';

        const linkBase =
            window.location.origin + '/agenda/' +
            encodeURIComponent(slug);

        if (tipoAtual === 'confirmacao') {

            fixo = '📅 15/12/2026 às 14:30\n\n' +
                   '🔗 Consulte ou cancele:\n';

            link = linkBase + '/agendamento/[token]';

        } else if (tipoAtual === 'lembrete') {

            fixo = '📅 hoje às 14:30\n' +
                   '⏰ Cancelamento até 14:00.\n\n' +
                   '🔗 Consulte ou cancele:\n';

            link = linkBase + '/agendamento/[token]';

        } else {

            fixo = '📅 Agende por aqui:\n';
            link = linkBase;
        }

        parteFixa.textContent = fixo + link;

        // Usa textContent para não interpretar HTML
        // inserido no texto personalizado.
        previewTexto.textContent =
            mensagem.replace(/\*/g, '');

        previewFixo.textContent = '\n\n' + fixo;
        previewLink.textContent = link;

        btnSalvar.disabled =
            salvando || !mensagemAlterada();
    }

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

    seletor.addEventListener('change', function () {

        rascunhos[tipoAtual] = texto.value;

        tipoAtual = seletor.value;

        texto.value = rascunhos[tipoAtual];

        feedback.classList.add('d-none');

        atualizarPreview();
    });

    texto.addEventListener('input', function () {

        rascunhos[tipoAtual] = texto.value;

        atualizarPreview();
    });

    document.querySelectorAll('.campo-dinamico')
        .forEach(function (botao) {

            botao.addEventListener('click', function () {

                const campo = botao.dataset.campo;

                const inicio = texto.selectionStart;
                const fim = texto.selectionEnd;

                const novoTexto =
                    texto.value.slice(0, inicio) +
                    campo +
                    texto.value.slice(fim);

                if (novoTexto.length > 1000) {
                    return;
                }

                texto.setRangeText(
                    campo,
                    inicio,
                    fim,
                    'end'
                );

                texto.focus();

                rascunhos[tipoAtual] = texto.value;

                atualizarPreview();
            });
        });

    btnRestaurar.addEventListener('click', function () {

        texto.value = padroes[tipoAtual];

        rascunhos[tipoAtual] = texto.value;

        feedback.classList.add('d-none');

        atualizarPreview();
    });

    btnSalvar.addEventListener('click', async function () {

        if (salvando || !mensagemAlterada()) {
            return;
        }

        salvando = true;

        const tipoSalvando = tipoAtual;
        const valor = texto.value.trim();

        const mensagem =
            valor === '' ||
            valor === padroes[tipoSalvando]
                ? null
                : valor;

        seletor.disabled = true;
        texto.disabled = true;
        btnRestaurar.disabled = true;
        btnSalvar.disabled = true;

        document.querySelectorAll('.campo-dinamico')
            .forEach(b => b.disabled = true);

        btnSalvar.textContent = 'Salvando...';

        feedback.classList.add('d-none');

        try {

            const resposta = await fetch(
                '/agenda/api/salvar_mensagens_whatsapp.php',
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-Token': csrf
                    },
                    body: JSON.stringify({
                        tipo: tipoSalvando,
                        mensagem: mensagem
                    })
                }
            );

            const dados = await resposta.json();

            if (!resposta.ok || dados.sucesso !== true) {
                throw new Error(
                    dados.erro ||
                    'Não foi possível salvar a mensagem.'
                );
            }

            mensagensSalvas[tipoSalvando] = mensagem;

            rascunhos[tipoSalvando] =
                mensagem ?? padroes[tipoSalvando];

            texto.value = rascunhos[tipoSalvando];

            mostrarFeedback(dados.mensagem, true);

        } catch (erro) {

            mostrarFeedback(
                erro.message || 'Erro de comunicação.',
                false
            );

        } finally {

            salvando = false;

            seletor.disabled = false;
            texto.disabled = false;
            btnRestaurar.disabled = false;

            document.querySelectorAll('.campo-dinamico')
                .forEach(b => b.disabled = false);

            btnSalvar.textContent = 'Salvar mensagem';

            atualizarPreview();
        }
    });

    texto.value = rascunhos[tipoAtual];

    atualizarPreview();
});
</script>

</body>
</html>
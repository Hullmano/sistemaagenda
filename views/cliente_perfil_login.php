<?php
// views/cliente_perfil_login.php
// Interface inicial: nenhum código é enviado nesta etapa.

$nomeBarbearia = htmlspecialchars(
    (string)$barbearia_nome,
    ENT_QUOTES,
    'UTF-8'
);
$barbeariaId = (int)$barbearia['id'];

$slugBarbearia = rawurlencode(
    (string)$partes[0]
);
require_once __DIR__ . '/../config.php';

$configPerfil = agendaConfig();

$otpDisponivel = ($configPerfil['cliente_perfil_otp_ativo'] ?? false) === true;

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Perfil - <?= $nomeBarbearia ?></title>

    <style>
        body {
            margin: 0;
            background: #0B0F19;
            color: #F4F6F9;
            font-family: Arial, sans-serif;
        }

        main {
            max-width: 420px;
            margin: 60px auto;
            padding: 20px;
        }

        .card {
            background: #151B2C;
            border: 1px solid #222B45;
            border-radius: 16px;
            padding: 25px;
        }

        h1 { font-size: 24px; }

        p {
            color: #8F9BB3;
            line-height: 1.5;
        }

        label {
            display: block;
            margin-bottom: 8px;
        }

        input {
            box-sizing: border-box;
            width: 100%;
            padding: 14px;
            border-radius: 10px;
            background: #0B0F19;
            border: 1px solid #334155;
            color: white;
            font-size: 16px;
        }

        button {
            width: 100%;
            margin-top: 20px;
            padding: 14px;
            border: none;
            border-radius: 10px;
            background: #FF9F43;
            font-weight: bold;
        }
    </style>
</head>

<body>
<main>
    <a
        href="/agenda/<?= $slugBarbearia ?>"
        style="
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #FF9F43;
            text-decoration: none;
            font-size: 14px;
            margin-bottom: 20px;
        "
    >
        &#8592; Voltar ao agendamento
    </a>
    <div class="card">
        <h1>Meu Perfil</h1>

        <p>
            Consulte seus atendimentos e configure
            suas preferências na <?= $nomeBarbearia ?>.
        </p>

        <label for="whatsapp">Seu WhatsApp</label>

        <input
            type="tel"
            id="whatsapp"
            placeholder="DDD + número"
            autocomplete="tel-national"
            inputmode="tel"
        >

        <button
            type="button"
            id="btn-receber-codigo"
            <?= $otpDisponivel ? '' : 'disabled' ?>
        >
            Receber código de acesso
        </button>

        <p
            id="mensagem-acesso"
            role="status"
            aria-live="polite"
            style="font-size: 13px;"
        ></p>

        <p style="font-size: 12px;">
            O acesso será confirmado por um código enviado
            ao WhatsApp cadastrado.
        </p>
    </div>
</main>
<script>
    const barbeariaId = <?= $barbeariaId ?>;
    const slugBarbearia = <?= json_encode($slugBarbearia) ?>;

    const botaoReceber = document.getElementById('btn-receber-codigo');
    const campoWhatsapp = document.getElementById('whatsapp');
    const mensagemAcesso = document.getElementById('mensagem-acesso');

    async function solicitarCodigoPerfil() {
        if (botaoReceber.disabled) {
            return;
        }

        const whatsapp = campoWhatsapp.value.trim();

        if (!whatsapp) {
            mensagemAcesso.textContent = 'Informe seu WhatsApp com DDD.';
            return;
        }

        botaoReceber.disabled = true;
        mensagemAcesso.textContent = 'Processando solicitação...';

        try {
            const resposta = await fetch('/agenda/api/solicitar_codigo_cliente.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    barbearia_id: barbeariaId,
                    whatsapp: whatsapp
                })
            });

            const dados = await resposta.json();

            if (!resposta.ok) {
                mensagemAcesso.textContent =
                    dados.erro || 'Não foi possível solicitar o código.';
                return;
            }

            // A resposta é genérica e não confirma a entrega.
            mensagemAcesso.textContent =
                'Se o número estiver cadastrado, você poderá receber um código.';

            window.location.href =
                '/agenda/' + slugBarbearia + '/meu-perfil/verificar';

        } catch (erro) {
            mensagemAcesso.textContent =
                'Erro de comunicação. Tente novamente mais tarde.';
        } finally {
            botaoReceber.disabled = <?= $otpDisponivel ? 'false' : 'true' ?>;
        }
    }

    botaoReceber.addEventListener('click', solicitarCodigoPerfil);
</script>
</body>
</html>
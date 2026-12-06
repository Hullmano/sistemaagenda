<?php
// views/cliente_perfil_verificar.php

$slugSeguro = htmlspecialchars(
    rawurlencode((string)($partes[0] ?? '')),
    ENT_QUOTES,
    'UTF-8'
);
require_once __DIR__ . '/../config.php';

$configPerfil = agendaConfig();

$otpDisponivel = ($configPerfil['cliente_perfil_otp_ativo'] ?? false) === true;

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Verificar acesso - Meu Perfil</title>

    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #101114;
            color: #fff;
            font-family: Arial, sans-serif;
        }

        .perfil-box {
            width: 100%;
            max-width: 380px;
            margin: 20px;
            padding: 28px;
            border-radius: 16px;
            background: #1d1f24;
            box-sizing: border-box;
        }

        h1 {
            font-size: 24px;
            margin-top: 0;
        }

        p {
            color: #b9bbc2;
            line-height: 1.5;
        }

        input {
            width: 100%;
            box-sizing: border-box;
            padding: 15px;
            margin: 16px 0;
            border: 1px solid #555;
            border-radius: 8px;
            background: #121317;
            color: white;
            font-size: 22px;
            text-align: center;
            letter-spacing: 8px;
        }

        button {
            width: 100%;
            padding: 15px;
            border: 0;
            border-radius: 8px;
            background: #d5ac65;
            color: #171717;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        a {
            display: block;
            margin-top: 20px;
            text-align: center;
            color: #d5ac65;
            text-decoration: none;
        }
    </style>
</head>

<body>
    <div class="perfil-box">
        <h1>Verificar código</h1>

        <p>
            Digite o código de 6 dígitos enviado
            para seu WhatsApp.
        </p>

        <input
            type="text"
            id="codigo-acesso"
            inputmode="numeric"
            maxlength="6"
            pattern="[0-9]{6}"
            placeholder="000000"
            autocomplete="one-time-code"
            aria-label="Código de verificação"
        >

        <button
            type="button"
            id="btn-confirmar-codigo"
            <?= $otpDisponivel ? '' : 'disabled' ?>
        >
            Confirmar código
        </button>

        <p id="mensagem-verificacao"
        role="status"
        aria-live="polite"></p>

        <a href="/agenda/<?= $slugSeguro ?>/meu-perfil">
            Voltar
        </a>
    </div>
<script>
    const campoCodigo = document.getElementById('codigo-acesso');
    const botaoConfirmar = document.getElementById('btn-confirmar-codigo');
    const mensagemVerificacao = document.getElementById('mensagem-verificacao');

    async function confirmarCodigoPerfil() {
        if (botaoConfirmar.disabled) return;

        const codigo = campoCodigo.value.trim();

        if (!/^[0-9]{6}$/.test(codigo)) {
            mensagemVerificacao.textContent =
                'Informe um código de seis dígitos.';
            return;
        }

        botaoConfirmar.disabled = true;
        mensagemVerificacao.textContent = 'Verificando código...';

        try {
            const resposta = await fetch(
                '/agenda/api/verificar_codigo_cliente.php',
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ codigo })
                }
            );

            const dados = await resposta.json();

            if (!resposta.ok) {
                mensagemVerificacao.textContent =
                    dados.erro || 'Não foi possível verificar o código.';
                return;
            }

            window.location.href =
                '/agenda/<?= $slugSeguro ?>/meu-perfil';

        } catch (erro) {
            mensagemVerificacao.textContent =
                'Erro de comunicação. Tente novamente.';
        } finally {
            botaoConfirmar.disabled = <?= $otpDisponivel ? 'false' : 'true' ?>;
        }
    }

    botaoConfirmar.addEventListener('click', confirmarCodigoPerfil);
</script>
</body>
</html>
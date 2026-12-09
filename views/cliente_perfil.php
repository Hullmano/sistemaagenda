<?php
// views/cliente_perfil.php

require_once __DIR__ . '/../helpers/auth_cliente.php';

// Verifica a sessão do cliente nesta barbearia.
$clienteId = obterClienteAutenticado((int)$barbearia_id);

if ($clienteId === null) {
    http_response_code(401);
    header('Cache-Control: no-store, private');
    exit('Acesso não autorizado. Faça a verificação pelo WhatsApp.');
}

// Busca somente o cliente autenticado e pertencente à barbearia.
$stmt = $db->prepare("
    SELECT
        id,
        nome,
        whatsapp,
        data_nascimento,
        lembrete_retorno_autorizado,
        lembrete_retorno_autorizado_em
    FROM clientes
    WHERE id = ?
      AND barbearia_id = ?
    LIMIT 1
");

$stmt->execute([
    $clienteId,
    (int)$barbearia_id
]);

$cliente = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$cliente) {
    http_response_code(404);
    exit('Cliente não encontrado.');
}

header('Cache-Control: no-store, private');

$lembreteAutorizado =
    (int)($cliente['lembrete_retorno_autorizado'] ?? 0) === 1;

    // Token de segurança para alterações nas preferências.
    if (empty($_SESSION['cliente_preferencias_csrf'])) {
        $_SESSION['cliente_preferencias_csrf'] = bin2hex(random_bytes(32));
    }

    $tokenPreferencias = $_SESSION['cliente_preferencias_csrf'];

// Histórico de agendamentos do cliente autenticado.
$stmtHistorico = $db->prepare("
    SELECT
        a.id,
        a.data_agendamento,
        a.horario_inicio,
        a.status,
        COALESCE(s.nome, 'Serviço não disponível') AS servico_nome
    FROM agendamentos a
    LEFT JOIN servicos s
        ON s.id = a.servico_id
        AND s.barbearia_id = a.barbearia_id
    WHERE a.cliente_id = ?
      AND a.barbearia_id = ?
    ORDER BY
        a.data_agendamento DESC,
        a.horario_inicio DESC,
        a.id DESC
    LIMIT 30
");

$stmtHistorico->execute([
    $clienteId,
    (int)$barbearia_id
]);

// Carrega os agendamentos antes de classificá-los.
$historico = $stmtHistorico->fetchAll(PDO::FETCH_ASSOC);

$proximosAgendamentos = [];
$atendimentosAnteriores = [];

$agora = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));

foreach ($historico as $agendamento) {
    $dataHora = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i:s',
        $agendamento['data_agendamento'] . ' ' . $agendamento['horario_inicio'],
        new DateTimeZone('America/Sao_Paulo')
    );

    if (
        $agendamento['status'] === 'agendado' &&
        $dataHora !== false &&
        $dataHora >= $agora
    ) {
        $proximosAgendamentos[] = $agendamento;
    } else {
        $atendimentosAnteriores[] = $agendamento;
    }
}

$nome = htmlspecialchars(
    (string)$cliente['nome'],
    ENT_QUOTES,
    'UTF-8'
);

$whatsapp = (string)$cliente['whatsapp'];
$whatsappOculto = str_repeat('•', max(0, strlen($whatsapp) - 4))
    . substr($whatsapp, -4);

$dataNascimento = !empty($cliente['data_nascimento'])
    ? date('d/m/Y', strtotime($cliente['data_nascimento']))
    : 'Não informada';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Perfil</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            background: #0B0F19;
            color: #F4F6F9;
            font-family: Arial, sans-serif;
        }

        main {
            max-width: 480px;
            margin: 0 auto;
            padding: 40px 18px;
        }

        .cabecalho {
            margin-bottom: 28px;
        }

        .etiqueta {
            color: #FF9F43;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 1.4px;
        }

        h1 {
            margin: 12px 0 8px;
            font-size: 30px;
        }

        .subtitulo {
            color: #9AA6BC;
            font-size: 14px;
            line-height: 1.5;
        }

        .card {
            background: #151B2C;
            border: 1px solid #293144;
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 16px;
        }

        .cliente-topo {
            display: flex;
            align-items: center;
            gap: 14px;
            padding-bottom: 20px;
            border-bottom: 1px solid #30384A;
        }

        .avatar {
            width: 52px;
            height: 52px;
            border-radius: 50%;
            background: #293144;
            color: #FF9F43;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 25px;
        }

        .cliente-nome {
            font-size: 18px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .cliente-legenda {
            margin-top: 5px;
            color: #9AA6BC;
            font-size: 12px;
        }

        .campo {
            margin-top: 22px;
        }

        .campo-label {
            display: block;
            color: #9AA6BC;
            font-size: 12px;
            margin-bottom: 8px;
        }

        .campo-valor {
            color: #F4F6F9;
            font-size: 15px;
        }

        .atalhos {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .atalho {
            background: #151B2C;
            border: 1px solid #293144;
            border-radius: 14px;
            padding: 20px;
        }

        .atalho-icone {
            color: #FF9F43;
            font-size: 23px;
            margin-bottom: 14px;
        }

        .atalho-titulo {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .atalho-descricao {
            font-size: 12px;
            color: #9AA6BC;
        }

        @media (max-width: 360px) {
            .atalhos {
                grid-template-columns: 1fr;
            }
        }
        .item-agendamento {
            padding: 16px 0;
            border-bottom: 1px solid #30384A;
        }

        .item-agendamento:last-child {
            border-bottom: none;
        }

        .item-topo {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 8px;
        }

        .item-topo strong {
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .status {
            color: #FF9F43;
            font-size: 12px;
            white-space: nowrap;
        }

        .item-data {
            color: #9AA6BC;
            font-size: 13px;
        }
        .preferencia-opcao {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-top: 20px;
            font-size: 14px;
            line-height: 1.5;
            cursor: default;
        }

        .preferencia-opcao input {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
            accent-color: #FF9F43;
        }
    </style>
</head>

<body>
<main>
    <a
        href="/agenda/<?= rawurlencode((string)$partes[0]) ?>"
        style="
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
            color: #FF9F43;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
        "
    >
        &#8592; Voltar ao agendamento
    </a>

    <header class="cabecalho">
        <div class="etiqueta">ÁREA DO CLIENTE</div>

        <h1>Meu Perfil</h1>

        <div class="subtitulo">
            Seus dados e atendimentos em um só lugar.
        </div>
    </header>

    <section class="card">
        <div class="cliente-topo">
            <div class="avatar" aria-hidden="true">👤</div>

            <div>
                <div class="cliente-nome">
                    <?= $nome ?>
                </div>
                <div class="cliente-legenda">
                    Meu cadastro
                </div>
            </div>
        </div>

        <div class="campo">
            <span class="campo-label">WhatsApp</span>
            <div class="campo-valor">
                <?= htmlspecialchars(
                    $whatsappOculto,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </div>
        </div>

        <div class="campo">
            <span class="campo-label">Data de nascimento</span>
            <div class="campo-valor">
                <?= htmlspecialchars(
                    $dataNascimento,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>
            </div>
        </div>
    </section>
    <section class="card">
        <h2 style="margin-top: 0; font-size: 20px;">
            Minhas preferências
        </h2>

        <p class="subtitulo">
            Escolha se deseja receber lembretes de retorno
            pelo WhatsApp da barbearia.
        </p>

        <label class="preferencia-opcao">
            <input
                type="hidden"
                id="token-preferencias"
                value="<?= htmlspecialchars(
                    $tokenPreferencias,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>"
            >
            <input
                type="checkbox"
                id="autorizar-lembrete"
                <?= $lembreteAutorizado ? 'checked' : '' ?>
            >
            <span>
                Quero receber lembretes de retorno pelo WhatsApp.
            </span>
        </label>
        <p
            id="mensagem-preferencias"
            role="status"
            aria-live="polite"
            class="subtitulo"
            style="font-size: 12px;"
        ></p>
        <p class="subtitulo" style="font-size: 12px;"></p>
    </section>

    <?php
    $situacoes = [
        'agendado' => 'Agendado',
        'concluido' => 'Concluído',
        'cancelado' => 'Cancelado',
        'nao_compareceu' => 'Não compareceu'
    ];
    ?>

    <section class="card">
        <h2 style="margin-top: 0; font-size: 20px;">
            Próximos agendamentos
        </h2>

        <?php if (empty($proximosAgendamentos)): ?>
            <p class="subtitulo">Você não possui agendamentos futuros.</p>
        <?php else: ?>
            <?php foreach ($atendimentosAnteriores as $indice => $agendamento): ?>
                <div
                    class="item-agendamento historico-item"
                    <?= $indice >= 5 ? 'style="display:none;"' : '' ?>
                >
                    <div class="item-topo">
                        <strong>
                            <?= htmlspecialchars(
                                $agendamento['servico_nome'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </strong>
                        <span class="status">Agendado</span>
                    </div>
                    <div class="item-data">
                        <?= date('d/m/Y', strtotime($agendamento['data_agendamento'])) ?>
                        às
                        <?= htmlspecialchars(
                            substr($agendamento['horario_inicio'], 0, 5),
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2 style="margin-top: 0; font-size: 20px;">
            Histórico de atendimentos
        </h2>

        <?php if (empty($atendimentosAnteriores)): ?>
            <p class="subtitulo">Nenhum atendimento anterior encontrado.</p>
        <?php else: ?>
            <?php foreach ($atendimentosAnteriores as $agendamento): ?>
                <div class="item-agendamento">
                    <div class="item-topo">
                        <strong>
                            <?= htmlspecialchars(
                                $agendamento['servico_nome'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </strong>
                        <span class="status">
                            <?= htmlspecialchars(
                                $situacoes[$agendamento['status']]
                                    ?? $agendamento['status'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </span>
                    </div>
                    <div class="item-data">
                        <?= date('d/m/Y', strtotime($agendamento['data_agendamento'])) ?>
                        às
                        <?= htmlspecialchars(
                            substr($agendamento['horario_inicio'], 0, 5),
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if (count($atendimentosAnteriores) > 5): ?>
                <button
                    type="button"
                    id="btn-ver-historico"
                    aria-expanded="false"
                    style="
                        width: 100%;
                        margin-top: 18px;
                        padding: 12px;
                        background: transparent;
                        color: #FF9F43;
                        border: 1px solid #FF9F43;
                        border-radius: 10px;
                        font-size: 14px;
                        font-weight: 600;
                        cursor: pointer;
                    "
                >
                    Ver mais
                </button>
            <?php endif; ?>

        <?php endif; ?>
    </section>

</main>
<script>
    const checkboxLembrete = document.getElementById('autorizar-lembrete');
    const mensagemPreferencias = document.getElementById('mensagem-preferencias');
    const tokenPreferencias = document.getElementById('token-preferencias');

    const barbeariaIdPerfil = <?= (int)$barbearia_id ?>;

    let preferenciaSalva = checkboxLembrete.checked;

    checkboxLembrete.addEventListener('change', async function () {
        const novaPreferencia = checkboxLembrete.checked;

        checkboxLembrete.disabled = true;
        mensagemPreferencias.textContent = 'Salvando preferência...';

        try {
            const resposta = await fetch(
                '/agenda/api/salvar_preferencias_cliente.php',
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        barbearia_id: barbeariaIdPerfil,
                        autorizado: novaPreferencia,
                        csrf_token: tokenPreferencias.value
                    })
                }
            );

            const dados = await resposta.json();

            if (!resposta.ok || dados.sucesso !== true) {
                throw new Error(
                    dados.erro || 'Não foi possível salvar sua preferência.'
                );
            }

            preferenciaSalva = novaPreferencia;
            mensagemPreferencias.textContent =
                'Preferência atualizada com sucesso.';

        } catch (erro) {
            checkboxLembrete.checked = preferenciaSalva;

            mensagemPreferencias.textContent =
                erro.message || 'Erro de comunicação. Tente novamente.';

        } finally {
            checkboxLembrete.disabled = false;
        }
    });

    // Expandir e recolher histórico de atendimentos.
    const btnVerHistorico = document.getElementById('btn-ver-historico');

    if (btnVerHistorico) {
        const itensHistorico = document.querySelectorAll('.historico-item');
        let historicoExpandido = false;

        btnVerHistorico.addEventListener('click', function () {
            historicoExpandido = !historicoExpandido;

            itensHistorico.forEach(function (item, indice) {
                if (indice >= 5) {
                    item.style.display = historicoExpandido ? '' : 'none';
                }
            });

            btnVerHistorico.textContent = historicoExpandido
                ? 'Ver menos'
                : 'Ver mais';

            btnVerHistorico.setAttribute(
                'aria-expanded',
                String(historicoExpandido)
            );
        });
    }
</script>
</body>
</html>
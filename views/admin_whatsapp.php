<?php
// views/admin_whatsapp.php

// 1. CONFIGURAÇÕES INTERNAS DA EVOLUTION API NO DROPLET
$api_url_base = "http://127.0.0.1:8080";
require_once __DIR__ . '/../config.php';

$config = agendaConfig();

$api_key_global = $config['evolution_api_key']
    ?? getenv('EVOLUTION_API_KEY');

// A página administrativa pode ser aberta mesmo
// quando a Evolution API não estiver configurada.
if (!$api_key_global) {
    $api_key_global = null;
}


// Ajuste automático do nome da instância utilizando o slug da barbearia
$instancia_nome = isset($slug_filtrado) && !empty($slug_filtrado) ? "barber_" . $slug_filtrado : "barber_do_tiao";

$status_conexao = "DESCONECTADO";
$qrcode_imagem = "";
$erro_sistema = "";

// Configuração de antecedência dos lembretes e cancelamentos.
// O lembrete será enviado 5 minutos antes do limite de cancelamento.
$stmt = $db->prepare("
    SELECT antecedencia_cancelamento_minutos
    FROM barbearias
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([
    (int)$barbearia_id
]);

$antecedenciaCancelamento = (int)$stmt->fetchColumn();

// Valores permitidos nesta primeira versão.
if (!in_array($antecedenciaCancelamento, [30, 60], true)) {
    $antecedenciaCancelamento = 30;
}

$antecedenciaLembrete = $antecedenciaCancelamento + 5;

// Configuracao dos lembretes de retorno.
$stmtRetorno = $db->prepare("
    SELECT lembrete_retorno_antecedencia_dias
    FROM barbearias
    WHERE id = ?
    LIMIT 1
");

$stmtRetorno->execute([(int)$barbearia_id]);

$antecedenciaRetorno = (int)$stmtRetorno->fetchColumn();

if ($antecedenciaRetorno < 1 || $antecedenciaRetorno > 5) {
    $antecedenciaRetorno = 3;
}

// FUNÇÃO AUXILIAR CORRIGIDA PARA V2: Verifica o real estado no endpoint connectionState
function checarStatusConexao($url, $instance, $key) {
    $ch = curl_init("$url/instance/connectionState/$instance");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["X-API-Key: $key", "apikey: $key"]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code === 200 && $response) {
        $dados = json_decode($response, true);

        // Na v2 o retorno de sucesso real traz ['instance']['state'] = 'open'
        $estado_real = $dados['instance']['state'] ?? $dados['status'] ?? '';
        if ($estado_real === 'open' || $estado_real === 'connected') {
            return "CONECTADO";
        }
    }
    return "DESCONECTADO";
}

// Inicializa a página checando se o robô já está ativo no WhatsApp

$status_conexao = $api_key_global
    ? checarStatusConexao(
        $api_url_base,
        $instancia_nome,
        $api_key_global
    )
    : 'DESCONECTADO';

// 2. PROCESSAMENTO DO BOTÃO "GERAR QR CODE DE CONEXÃO" (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gerar_qr'])) {

    if (!$api_key_global) {
        http_response_code(503);
        exit('Evolution API não configurada neste ambiente.');
    }

    $usuario = exigirDono();

    if (
        (int) $usuario['barbearia_id'] !== (int) $barbearia_id ||
        !validarTokenCsrf($_POST['csrf_token'] ?? null)
    ) {
        http_response_code(403);
        exit('Operação não autorizada.');
    }

    // Verifica o status atual antes de tentar criar
    $ch = curl_init("$api_url_base/instance/connectionState/$instancia_nome");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["X-API-Key: $api_key_global", "apikey: $api_key_global"]);
    curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Se a instância não existe no Docker/MySQL (404), cria automaticamente em background
    if ($http_code === 404) {
        $ch = curl_init("$api_url_base/instance/create");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
            "instanceName" => $instancia_nome,
            "integration" => "WHATSAPP-BAILEYS",
            "qrcode" => true
        ]));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Content-Type: application/json",
            "X-API-Key: $api_key_global",
            "apikey: $api_key_global"
        ]);
        curl_exec($ch);
        curl_close($ch);

        // Aguarda 2 segundos para o banco MySQL processar as tabelas internas da nova barbearia
        sleep(2);
    }

    // Solicita o QR Code em formato Base64 para colar na tela
    $ch = curl_init("$api_url_base/instance/connect/$instancia_nome");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["X-API-Key: $api_key_global", "apikey: $api_key_global"]);
    $res_qr = curl_exec($ch);
    curl_close($ch);

    if ($res_qr) {
        $dados_qr = json_decode($res_qr, true);
        // CORREÇÃO CIRÚRGICA V2.3.7: Captura o Base64 independente de como a API devolva
        if (isset($dados_qr['base64'])) {
            $qrcode_imagem = $dados_qr['base64'];
        } elseif (isset($dados_qr['qrcode']['base64'])) {
            $qrcode_imagem = $dados_qr['qrcode']['base64'];
        } elseif (isset($dados_qr['code'])) {
            // Caso a v2 devolva no formato limpo de string de imagem
            $qrcode_imagem = $dados_qr['code'];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Conectar WhatsApp - <?php echo htmlspecialchars($barbearia_nome ?? 'Painel'); ?></title>
    <!-- Links Homologados via cdnjs -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root { --bg-main: #0B0F19; --bg-card: #151B2C; --border-color: #222B45; --text-primary: #F4F6F9; --text-secondary: #8F9BB3; }
        body { background-color: var(--bg-main); color: var(--text-primary); font-family: 'Plus Jakarta Sans', sans-serif; }
        .navbar-custom { background-color: var(--bg-card); border-bottom: 1px solid var(--border-color); }
        .wa-card { background-color: var(--bg-card); border: 1px solid var(--border-color); border-radius: 16px; }
    </style>
</head>
<body>

    <!-- Navbar -->
    <nav class="navbar navbar-custom sticky-top py-3">
        <div class="container-fluid mx-auto d-flex justify-content-between align-items-center" style="max-width: 480px;">
            <a href="/agenda/<?php echo $slug_filtrado; ?>/admin" class="text-secondary text-decoration-none small">
                <i class="fa-solid fa-chevron-left me-1"></i> Painel
            </a>
            <span class="fw-bold text-white">Integração WhatsApp</span>
            <div></div>
        </div>
    </nav>

    <!-- Conteúdo -->
    <main class="container py-4" style="max-width: 480px;">
        <div class="wa-card p-4 shadow-sm text-center">

            <div class="mb-4">
                <i class="fa-brands fa-whatsapp display-1 <?php echo $status_conexao === 'CONECTADO' ? 'text-success' : 'text-secondary'; ?>"></i>
            </div>

            <h5 class="fw-bold mb-1">Status do Robô de Lembretes</h5>

            <?php if($status_conexao === 'CONECTADO'): ?>
                <div class="badge bg-success-subtle text-success fs-6 rounded-pill px-3 py-2 mt-2 border border-success border-opacity-25 mb-4">
                    <i class="fa-solid fa-circle-check me-1"></i> SISTEMA ATIVO
                </div>
                <p class="text-secondary small">O WhatsApp do seu salão está pareado com o nosso Droplet. Os lembretes automáticos de 1 hora de antecedência estão sendo disparados em background para seus clientes!</p>
            <?php else: ?>
                <div class="badge bg-danger-subtle text-danger fs-6 rounded-pill px-3 py-2 mt-2 border border-danger border-opacity-25 mb-4">
                    <i class="fa-solid fa-circle-exclamation me-1"></i> DESCONECTADO
                </div>

                <!-- Só exibe a descrição inicial se o QR Code ainda não estiver na tela -->
                <?php if(empty($qrcode_imagem)): ?>
                    <p class="text-secondary small mb-4">Para ativar os envios automatizados de mensagens, você precisa vincular o WhatsApp da sua barbearia ao nosso sistema.</p>

                    <!-- Formulário para Gerar o QR Code -->
                    <form method="POST">
                        <button type="submit" name="gerar_qr" class="btn btn-success fw-bold px-4 py-2 rounded-3 shadow w-100">
                            <i class="fa-solid fa-qrcode me-2"></i> Gerar QR Code de Conexão
                        </button>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(gerarTokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <!-- Exibição Dinâmica do QR Code Gerado pela Evolution -->
            <?php if(!empty($qrcode_imagem) && $status_conexao !== 'CONECTADO'): ?>
                <div class="mt-2 p-3 bg-white rounded-4 mx-auto shadow" style="max-width: 280px;">
                    <p class="text-dark small fw-bold mb-2"><i class="fa-solid fa-camera me-1"></i> Abra o WhatsApp e escaneie:</p>
                    <img src="<?php echo $qrcode_imagem; ?>" alt="QR Code Evolution API" class="img-fluid rounded">
                    <small class="text-muted d-block mt-2 font-monospace" style="font-size: 0.65rem;">Aguardando pareamento...</small>
                </div>

                <!-- CORREÇÃO: Botão modificado para recarregar enviando uma ação post limpa para o PHP atualizar o robô para ATIVO se o celular já leu -->
                <a href="/agenda/<?php echo $slug_filtrado; ?>/admin/whatsapp" class="btn btn-success fw-bold mt-3 w-100 py-2 rounded-3 shadow">
                    <i class="fa-solid fa-circle-check me-1"></i> Já escaneei, atualizar status
                </a>
            <?php endif; ?>

        </div>

        <!-- Configurações de lembretes e cancelamentos -->
        <div class="wa-card p-4 shadow-sm mt-4">

            <h5 class="fw-bold mb-3">
                <i class="fa-solid fa-clock text-warning me-2"></i>
                Lembretes e cancelamentos
            </h5>

            <p class="text-secondary small">
                Escolha a antecedência mínima para o cliente cancelar
                um agendamento. O lembrete será programado para
                5 minutos antes desse limite.
            </p>

            <div class="mb-3">
                <label for="antecedenciaCancelamento"
                    class="form-label fw-bold">
                    Antecedência para cancelamento
                </label>

                <select
                    id="antecedenciaCancelamento"
                    class="form-select bg-dark text-white border-secondary"
                >
                    <option value="30"
                        <?= $antecedenciaCancelamento === 30 ? 'selected' : '' ?>>
                        30 minutos
                    </option>

                    <option value="60"
                        <?= $antecedenciaCancelamento === 60 ? 'selected' : '' ?>>
                        60 minutos
                    </option>
                </select>
            </div>

            <div class="p-3 rounded-3 border border-secondary mb-3">
                <div class="d-flex justify-content-between gap-2 mb-2">
                    <span class="text-secondary small">
                        Envio programado do lembrete
                    </span>
                    <strong id="previewLembrete">
                        <?= $antecedenciaLembrete ?> minutos antes
                    </strong>
                </div>

                <div class="d-flex justify-content-between gap-2">
                    <span class="text-secondary small">
                        Limite para cancelamento
                    </span>
                    <strong id="previewCancelamento">
                        <?= $antecedenciaCancelamento ?> minutos antes
                    </strong>
                </div>
            </div>

            <button
                type="button"
                id="btnSalvarAntecedencia"
                class="btn btn-warning w-100 fw-bold"
                disabled
            >
                Salvar configuração
            </button>

            <div id="mensagemAntecedencia"
                class="alert alert-danger mt-3 d-none"
                role="alert"></div>

        </div>

        <!-- Configuracoes de lembretes de retorno -->
        <div class="wa-card p-4 shadow-sm mt-4">

            <h5 class="fw-bold mb-3">
                <i class="fa-solid fa-calendar-check text-warning me-2"></i>
                Lembretes de retorno
            </h5>

            <p class="text-secondary small">
                Envie automaticamente um convite para o cliente
                agendar novamente, considerando um intervalo
                estimado de 15 dias entre atendimentos.
            </p>

            <div class="mb-3">
                <label for="antecedenciaRetorno"
                    class="form-label fw-bold">
                    Enviar lembrete com antecedência de:
                </label>

                <select
                    id="antecedenciaRetorno"
                    class="form-select bg-dark text-white border-secondary"
                >
                    <?php for ($dia = 1; $dia <= 5; $dia++): ?>
                        <option
                            value="<?= $dia ?>"
                            <?= $antecedenciaRetorno === $dia ? 'selected' : '' ?>
                        >
                            <?= $dia ?> <?= $dia === 1 ? 'dia' : 'dias' ?> antes
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="p-3 rounded-3 border border-secondary mb-3">
                <div class="d-flex justify-content-between gap-2 mb-2">
                    <span class="text-secondary small">
                        Retorno estimado
                    </span>
                    <strong>15 dias</strong>
                </div>

                <div class="d-flex justify-content-between gap-2">
                    <span class="text-secondary small">
                        Envio do convite
                    </span>
                    <strong id="previewRetorno">
                        <?= $antecedenciaRetorno ?>
                        <?= $antecedenciaRetorno === 1 ? 'dia' : 'dias' ?> antes
                    </strong>
                </div>
            </div>

            <button
                type="button"
                id="btnSalvarRetorno"
                class="btn btn-warning w-100 fw-bold"
                disabled
            >
                Salvar configuração
            </button>

            <div
                id="mensagemRetorno"
                class="alert alert-danger mt-3 d-none"
                role="alert"
            ></div>

        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
    document.addEventListener('DOMContentLoaded', function () {

        const seletor = document.getElementById('antecedenciaCancelamento');
        const previewLembrete = document.getElementById('previewLembrete');
        const previewCancelamento = document.getElementById('previewCancelamento');
        const btnSalvar = document.getElementById('btnSalvarAntecedencia');
        const mensagem = document.getElementById('mensagemAntecedencia');

        const valorOriginal = Number(seletor.value);

        seletor.addEventListener('change', function () {
            const minutos = Number(seletor.value);

            if (![30, 60].includes(minutos)) {
                btnSalvar.disabled = true;
                return;
            }

            previewLembrete.textContent =
                (minutos + 5) + ' minutos antes';

            previewCancelamento.textContent =
                minutos + ' minutos antes';

            btnSalvar.disabled = minutos === valorOriginal;
        });

        let salvando = false;

        btnSalvar.addEventListener('click', async function () {

            if (salvando || btnSalvar.disabled) return;

            const minutos = Number(seletor.value);

            if (![30, 60].includes(minutos)) return;

            salvando = true;
            btnSalvar.disabled = true;
            btnSalvar.textContent = 'Salvando...';

            mensagem.classList.add('d-none');
            mensagem.classList.remove('alert-success', 'alert-danger');

            try {
                const resposta = await fetch(
                    '/agenda/api/salvar_configuracao_lembrete.php',
                    {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': <?= json_encode(
                                gerarTokenCsrf(),
                                JSON_HEX_TAG | JSON_HEX_AMP |
                                JSON_HEX_APOS | JSON_HEX_QUOT
                            ) ?>
                        },
                        body: JSON.stringify({
                            antecedencia_cancelamento_minutos: minutos
                        })
                    }
                );

                const dados = await resposta.json();

                if (!resposta.ok || !dados.sucesso) {
                    throw new Error(
                        dados.erro || 'Não foi possível salvar a configuração.'
                    );
                }

                mensagem.textContent = 'Configuração salva com sucesso!';
                mensagem.classList.add('alert-success');
                mensagem.classList.remove('d-none');

                // Atualiza a página para carregar o valor salvo no banco.
                window.location.reload();

            } catch (erro) {
                mensagem.textContent = erro.message;
                mensagem.classList.add('alert-danger');
                mensagem.classList.remove('d-none');

                salvando = false;
                btnSalvar.textContent = 'Salvar configuração';
                btnSalvar.disabled = false;
            }
        });

        // ===== CONFIGURACAO DE LEMBRETES DE RETORNO =====
        const seletorRetorno = document.getElementById('antecedenciaRetorno');
        const previewRetorno = document.getElementById('previewRetorno');
        const btnSalvarRetorno = document.getElementById('btnSalvarRetorno');
        const mensagemRetorno = document.getElementById('mensagemRetorno');

        let valorRetornoSalvo = Number(seletorRetorno.value);
        let salvandoRetorno = false;

        seletorRetorno.addEventListener('change', function () {
            const dias = Number(seletorRetorno.value);

            if (!Number.isInteger(dias) || dias < 1 || dias > 5) {
                btnSalvarRetorno.disabled = true;
                return;
            }

            previewRetorno.textContent =
                dias + (dias === 1 ? ' dia antes' : ' dias antes');

            btnSalvarRetorno.disabled = dias === valorRetornoSalvo;
        });

        btnSalvarRetorno.addEventListener('click', async function () {
            if (salvandoRetorno || btnSalvarRetorno.disabled) return;

            const dias = Number(seletorRetorno.value);

            if (!Number.isInteger(dias) || dias < 1 || dias > 5) return;

            salvandoRetorno = true;
            btnSalvarRetorno.disabled = true;
            btnSalvarRetorno.textContent = 'Salvando...';

            mensagemRetorno.classList.add('d-none');
            mensagemRetorno.classList.remove('alert-success', 'alert-danger');

            try {
                const resposta = await fetch(
                    '/agenda/api/salvar_configuracao_retorno.php',
                    {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': <?= json_encode(
                                gerarTokenCsrf(),
                                JSON_HEX_TAG | JSON_HEX_AMP |
                                JSON_HEX_APOS | JSON_HEX_QUOT
                            ) ?>
                        },
                        body: JSON.stringify({
                            lembrete_retorno_antecedencia_dias: dias
                        })
                    }
                );

                const dados = await resposta.json();

                if (!resposta.ok || dados.sucesso !== true) {
                    throw new Error(
                        dados.erro || 'Nao foi possivel salvar a configuracao.'
                    );
                }

                valorRetornoSalvo = dias;

                mensagemRetorno.textContent =
                    'Configuracao salva com sucesso!';
                mensagemRetorno.classList.add('alert-success');
                mensagemRetorno.classList.remove('d-none');

                btnSalvarRetorno.disabled = true;

            } catch (erro) {
                mensagemRetorno.textContent =
                    erro.message || 'Erro de comunicacao.';
                mensagemRetorno.classList.add('alert-danger');
                mensagemRetorno.classList.remove('d-none');

                btnSalvarRetorno.disabled = false;

            } finally {
                salvandoRetorno = false;
                btnSalvarRetorno.textContent = 'Salvar configuração';
            }
        });
    });
    </script>
</body>
</html>

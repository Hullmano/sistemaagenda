<?php
// views/admin_clientes.php

// Segurança: acesso exclusivo ao proprietário.
$usuario = exigirLogin();

if (
    $usuario['nivel'] !== 'dono' ||
    (int)$usuario['barbearia_id'] !== (int)$barbearia_id
) {
    http_response_code(403);
    exit('Acesso negado.');
}

$db = \Database::getConnection();

// Pesquisa por nome ou telefone.
$busca = trim($_GET['busca'] ?? '');
$busca = mb_substr($busca, 0, 100);

$sql = "
    SELECT
        c.id,
        c.nome,
        c.whatsapp,
        COUNT(a.id) AS total_agendamentos,
        MAX(a.data_agendamento) AS ultima_data
    FROM clientes c
    LEFT JOIN agendamentos a
        ON a.cliente_id = c.id
        AND a.barbearia_id = c.barbearia_id
    WHERE c.barbearia_id = ?
";

$parametros = [(int)$barbearia_id];

if ($busca !== '') {
    $sql .= " AND (c.nome LIKE ? OR c.whatsapp LIKE ?) ";
    $termo = '%' . $busca . '%';
    $parametros[] = $termo;
    $parametros[] = $termo;
}

$sql .= "
    GROUP BY c.id, c.nome, c.whatsapp
    ORDER BY c.nome ASC
    LIMIT 100
";

$stmt = $db->prepare($sql);
$stmt->execute($parametros);
$clientes = $stmt->fetchAll();

$baseUrl = '/agenda/' . rawurlencode($slug_filtrado) . '/admin';

// Histórico individual do cliente selecionado
$clienteSelecionado = filter_input(
    INPUT_GET,
    'cliente_id',
    FILTER_VALIDATE_INT
);

$clienteHistorico = null;
$historico = [];

if ($clienteSelecionado && $clienteSelecionado > 0) {

    // Confirma que o cliente pertence à barbearia autenticada
    $stmt = $db->prepare("
        SELECT id, nome, whatsapp, data_nascimento
        FROM clientes
        WHERE id = ? AND barbearia_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $clienteSelecionado,
        (int)$barbearia_id
    ]);

    $clienteHistorico = $stmt->fetch();

    if ($clienteHistorico) {

        $stmt = $db->prepare("
            SELECT
                a.id,
                a.data_agendamento,
                a.horario_inicio,
                COALESCE(NULLIF(a.nome_cliente, ''), c.nome) AS nome_agendamento,
                s.nome AS servico_nome,
                s.preco,
                a.status,

                co.valor_total AS valor_comanda,
                co.status AS status_comanda,

                (
                    SELECT GROUP_CONCAT(
                        ci.descricao
                        ORDER BY ci.id
                        SEPARATOR ' + '
                    )
                    FROM comanda_itens ci
                    WHERE ci.comanda_id = co.id
                    AND ci.tipo = 'servico'
                ) AS servicos_comanda

            FROM agendamentos a

            JOIN clientes c
                ON c.id = a.cliente_id
            AND c.barbearia_id = a.barbearia_id

            JOIN servicos s
                ON s.id = a.servico_id
            AND s.barbearia_id = a.barbearia_id

            LEFT JOIN comandas co
                ON co.agendamento_id = a.id
            AND co.barbearia_id = a.barbearia_id

            WHERE a.cliente_id = ?
            AND a.barbearia_id = ?

            ORDER BY a.data_agendamento DESC,
                    a.horario_inicio DESC

            LIMIT 100
        ");

        $stmt->execute([
            $clienteSelecionado,
            (int)$barbearia_id
        ]);

        $historico = $stmt->fetchAll();

        // Verifica se o cliente já possui um agendamento futuro.
        $stmt = $db->prepare("
            SELECT COUNT(*)
            FROM agendamentos
            WHERE cliente_id = ?
            AND barbearia_id = ?
            AND status = 'agendado'
            AND TIMESTAMP(data_agendamento, horario_inicio) > NOW()
        ");

        $stmt->execute([
            $clienteSelecionado,
            (int)$barbearia_id
        ]);

        $possuiAgendamentoFuturo = (int)$stmt->fetchColumn() > 0;

        // Indicadores de atendimentos e periodicidade.
        $totalConcluidos = 0;
        $datasVisitas = [];

        foreach ($historico as $ag) {
            if ($ag['status'] !== 'concluido') {
                continue;
            }

            $totalConcluidos++;

            // Uma visita por dia, mesmo que existam vários atendimentos.
            $datasVisitas[$ag['data_agendamento']] = true;
        }

        $datasVisitas = array_keys($datasVisitas);
        sort($datasVisitas);

        $ultimaVisita = !empty($datasVisitas)
            ? end($datasVisitas)
            : null;

        $periodicidadeDias = null;
        $proximoRetorno = null;
        $dataLembrete = null;

        // Exigir pelo menos três datas distintas de atendimento.
        if (count($datasVisitas) >= 3) {
            $intervalos = [];

            for ($i = 1; $i < count($datasVisitas); $i++) {
                $anterior = new DateTimeImmutable($datasVisitas[$i - 1]);
                $atual = new DateTimeImmutable($datasVisitas[$i]);

                $intervalos[] = (int) $anterior->diff($atual)->days;
            }

            sort($intervalos, SORT_NUMERIC);

            $totalIntervalos = count($intervalos);
            $meio = intdiv($totalIntervalos, 2);

            if ($totalIntervalos % 2 === 0) {
                $mediana = (
                    $intervalos[$meio - 1] + $intervalos[$meio]
                ) / 2;
            } else {
                $mediana = $intervalos[$meio];
            }

            $periodicidadeDias = max(1, (int) round($mediana));

            $dataUltimaVisita = new DateTimeImmutable($ultimaVisita);

            $proximoRetorno = $dataUltimaVisita->modify(
                '+' . $periodicidadeDias . ' days'
            );

            $dataLembrete = $proximoRetorno->modify('-3 days');

            // Não sugerir envio de lembretes para datas anteriores a hoje.
            $hoje = new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo'));

            // O lembrete só é válido enquanto o retorno ainda não venceu
            // e o cliente não possui outro agendamento futuro.
            if (
                $dataLembrete < $hoje ||
                $proximoRetorno < $hoje ||
                $possuiAgendamentoFuturo
            ) {
                $dataLembrete = null;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clientes - <?= htmlspecialchars($barbearia_nome) ?></title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        body {
            background: #0B0F19;
            color: #F4F6F9;
        }

        .card-custom {
            background: #151B2C;
            border: 1px solid #222B45;
            border-radius: 16px;
        }

        .input-custom {
            background: #0B0F19;
            color: white;
            border: 1px solid #222B45;
        }

        .input-custom:focus {
            background: #0B0F19;
            color: white;
            border-color: #FF9F43;
            box-shadow: none;
        }

        .text-accent {
            color: #FF9F43;
        }
    </style>
</head>

<body>
<main class="container py-4" style="max-width: 480px;">

    <?php if ($clienteHistorico): ?>

        <div class="mb-4">
            <a href="<?= htmlspecialchars($baseUrl . '/clientes', ENT_QUOTES, 'UTF-8') ?>"
            class="btn btn-outline-secondary btn-sm mb-3">
                <i class="fa-solid fa-arrow-left me-1"></i>
                Voltar aos clientes
            </a>

            <h4 class="fw-bold text-white mb-1">
                <?= htmlspecialchars($clienteHistorico['nome'], ENT_QUOTES, 'UTF-8') ?>
            </h4>

            <p class="text-secondary small">
                <i class="fa-brands fa-whatsapp me-1"></i>
                <?= htmlspecialchars($clienteHistorico['whatsapp'], ENT_QUOTES, 'UTF-8') ?>
            </p>
            <p class="text-secondary small">
                <i class="fa-solid fa-cake-candles me-1"></i>
                Data de nascimento:

                <?php if (!empty($clienteHistorico['data_nascimento'])): ?>
                    <span class="text-white">
                        <?= date('d/m/Y', strtotime($clienteHistorico['data_nascimento'])) ?>
                    </span>
                <?php else: ?>
                    Não informada
                <?php endif; ?>
            </p>
            <span class="badge bg-warning text-dark">
                <?= count($historico) ?> agendamentos exibidos
            </span>
            <div class="card-custom p-3 mt-3">
                <h6 class="text-warning fw-bold mb-3">
                    <i class="fa-solid fa-chart-line me-1"></i>
                    Frequência de atendimento
                </h6>

                <div class="row g-3">
                    <div class="col-6">
                        <small class="text-secondary d-block">
                            Atendimentos concluídos
                        </small>
                        <strong class="text-white">
                            <?= (int)$totalConcluidos ?>
                        </strong>
                    </div>

                    <div class="col-6">
                        <small class="text-secondary d-block">
                            Última visita
                        </small>
                        <strong class="text-white">
                            <?= $ultimaVisita
                                ? date('d/m/Y', strtotime($ultimaVisita))
                                : 'Sem histórico' ?>
                        </strong>
                    </div>

                    <div class="col-6">
                        <small class="text-secondary d-block">
                            Periodicidade estimada
                        </small>
                        <strong class="text-white">
                            <?= $periodicidadeDias !== null
                                ? $periodicidadeDias . ' dias'
                                : 'Dados insuficientes' ?>
                        </strong>
                    </div>

                    <div class="col-6">
                        <small class="text-secondary d-block">
                            Próximo retorno
                        </small>
                        <strong class="text-white">
                            <?= $proximoRetorno
                                ? $proximoRetorno->format('d/m/Y')
                                : 'Não estimado' ?>
                        </strong>
                    </div>
                </div>

                <?php if ($dataLembrete): ?>
                    <div class="border-top border-secondary mt-3 pt-3"
                        style="--bs-border-opacity:.2;">
                        <small class="text-secondary">
                            <i class="fa-brands fa-whatsapp me-1"></i>
                            Lembrete sugerido:
                        </small>
                        <strong class="text-warning d-block">
                            <?= $dataLembrete->format('d/m/Y') ?>
                        </strong>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (empty($historico)): ?>
            <div class="card-custom p-4 text-center">
                <p class="text-secondary mb-0">
                    Este cliente ainda não possui agendamentos.
                </p>
            </div>
        <?php else: ?>

            <?php foreach ($historico as $ag): ?>
                <div class="card-custom p-3 mb-3">

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-warning">
                            <?= date('d/m/Y', strtotime($ag['data_agendamento'])) ?>
                            às <?= substr($ag['horario_inicio'], 0, 5) ?>
                        </span>

                        <?php
                        $coresStatus = [
                            'agendado' => 'bg-warning text-dark',
                            'concluido' => 'bg-success text-white',
                            'cancelado' => 'bg-secondary text-white',
                            'nao_compareceu' => 'bg-danger text-white'
                        ];

                        $cor = $coresStatus[$ag['status']] ?? 'bg-secondary';
                        ?>

                        <span class="badge <?= $cor ?>">
                            <?= htmlspecialchars(str_replace('_', ' ', $ag['status'])) ?>
                        </span>
                    </div>

                    <h6 class="text-white fw-bold mb-1">
                        <?= htmlspecialchars($ag['nome_agendamento'], ENT_QUOTES, 'UTF-8') ?>
                    </h6>

                    <p class="text-secondary small mb-2">
                        <i class="fa-solid fa-scissors me-1"></i>

                        <?= htmlspecialchars(
                            $ag['servicos_comanda'] ?: $ag['servico_nome'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </p>

                    <div class="border-top border-secondary pt-2"
                        style="--bs-border-opacity:.2;">

                        <small class="text-secondary d-block mb-1">
                            <?= $ag['valor_comanda'] !== null
                                ? 'Total da comanda'
                                : 'Preço do serviço' ?>
                        </small>

                        <span class="text-success fw-bold">
                            R$ <?= number_format(
                                (float)($ag['valor_comanda'] ?? $ag['preco']),
                                2,
                                ',',
                                '.'
                            ) ?>
                        </span>

                        <?php if ($ag['status_comanda'] !== null): ?>
                            <small class="text-secondary d-block mt-1">
                                Comanda:
                                <?= htmlspecialchars(
                                    $ag['status_comanda'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </small>
                        <?php endif; ?>

                    </div>

                </div>
            <?php endforeach; ?>

        <?php endif; ?>

    <?php else: ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">
                <i class="fa-solid fa-users text-warning me-2"></i>
                Clientes
            </h4>
            <small class="text-secondary">
                Cadastro e histórico de atendimentos
            </small>
        </div>

        <a href="<?= htmlspecialchars($baseUrl) ?>"
           class="btn btn-outline-secondary btn-sm">
            <i class="fa-solid fa-arrow-left"></i> Voltar
        </a>
    </div>

    <form method="GET" class="mb-4">
        <div class="input-group">
            <input
                type="search"
                name="busca"
                class="form-control input-custom"
                placeholder="Buscar nome ou WhatsApp"
                value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>"
            >
            <button type="submit" class="btn btn-warning">
                <i class="fa-solid fa-magnifying-glass"></i>
            </button>
        </div>
    </form>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="text-secondary text-uppercase small fw-bold m-0">
            Clientes encontrados
        </h6>
        <span class="badge bg-dark border border-secondary">
            <?= count($clientes) ?>
        </span>
    </div>

    <?php if (empty($clientes)): ?>
        <div class="card-custom p-4 text-center">
            <i class="fa-solid fa-user-slash fs-2 text-secondary mb-3"></i>
            <p class="text-secondary mb-0">
                Nenhum cliente encontrado.
            </p>
        </div>
    <?php else: ?>

        <?php foreach ($clientes as $cliente): ?>
            <div class="card-custom p-3 mb-3">

                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h6 class="fw-bold text-white mb-1">
                            <?= htmlspecialchars($cliente['nome'], ENT_QUOTES, 'UTF-8') ?>
                        </h6>

                        <small class="text-secondary">
                            <i class="fa-brands fa-whatsapp me-1"></i>
                            <?= htmlspecialchars($cliente['whatsapp'], ENT_QUOTES, 'UTF-8') ?>
                        </small>
                    </div>

                    <span class="badge bg-warning text-dark">
                        <?= (int)$cliente['total_agendamentos'] ?> agend.
                    </span>
                </div>

                <div class="border-top border-secondary mt-3 pt-3"
                     style="--bs-border-opacity:.2;">
                    <small class="text-secondary">
                        Último agendamento:
                        <?php if ($cliente['ultima_data']): ?>
                            <span class="text-white">
                                <?= date('d/m/Y', strtotime($cliente['ultima_data'])) ?>
                            </span>
                        <?php else: ?>
                            Nenhum
                        <?php endif; ?>
                    </small>
                </div>
                <a href="<?= htmlspecialchars($baseUrl . '/clientes?cliente_id=' . (int)$cliente['id'], ENT_QUOTES, 'UTF-8') ?>"
                class="btn btn-outline-warning btn-sm w-100 mt-3">
                    <i class="fa-solid fa-clock-rotate-left me-1"></i>
                    Ver histórico
                </a>

            </div>
        <?php endforeach; ?>

    <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
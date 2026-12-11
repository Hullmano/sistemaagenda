<?php
// api/salvar_servico.php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../helpers/auth.php';

function responderErroServico(int $codigo, string $mensagem): void
{
    http_response_code($codigo);
    echo json_encode(
        ['erro' => $mensagem],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

// Permite somente POST.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderErroServico(405, 'Método não permitido.');
}

// Exige autenticação.
$usuario = usuarioLogado();

if (!$usuario) {
    responderErroServico(
        401,
        'Sessão expirada. Faça login novamente.'
    );
}

// Proteção CSRF.
if (!validarTokenCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    responderErroServico(403, 'Token de segurança inválido.');
}

// Recebe os dados.
$dados = json_decode(file_get_contents('php://input'), true);

if (!is_array($dados)) {
    responderErroServico(400, 'Dados inválidos.');
}

// Identifica cadastro ou edição.
$edicao = array_key_exists('id', $dados);
$id = 0;

if ($edicao) {

    $id = filter_var($dados['id'], FILTER_VALIDATE_INT);

    if ($id === false || $id <= 0) {
        responderErroServico(400, 'Serviço inválido.');
    }

} elseif ($usuario['nivel'] !== 'dono') {

    responderErroServico(
        403,
        'Somente o proprietário pode cadastrar novos serviços.'
    );
}

// A barbearia vem exclusivamente da sessão.
$barbearia_id = (int)$usuario['barbearia_id'];

$nome = $dados['nome'] ?? '';
$preco = $dados['preco'] ?? null;
$duracao = $dados['duracao'] ?? null;

if (!is_string($nome)) {
    responderErroServico(400, 'Nome do serviço inválido.');
}

$nome = trim($nome);

$preco_valido = filter_var($preco, FILTER_VALIDATE_FLOAT);
$duracao_valida = filter_var($duracao, FILTER_VALIDATE_INT);

if (
    $nome === '' ||
    mb_strlen($nome) > 100 ||
    $preco_valido === false ||
    !is_finite((float)$preco_valido) ||
    $preco_valido <= 0 ||
    $preco_valido > 99999999.99 ||
    $duracao_valida === false ||
    $duracao_valida <= 0 ||
    $duracao_valida > 1440
) {
    responderErroServico(
        400,
        'Preencha os campos corretamente.'
    );
}

$preco_normalizado = number_format(
    (float)$preco_valido,
    2,
    '.',
    ''
);

if ((float)$preco_normalizado <= 0) {
    responderErroServico(400, 'Preço inválido.');
}

try {

    $db = Database::getConnection();
    $db->beginTransaction();

    // Utiliza o mesmo bloqueio da criação de agendamentos.
    $stmt = $db->prepare("
        SELECT id
        FROM barbearias
        WHERE id = ?
          AND ativo = 1
        FOR UPDATE
    ");

    $stmt->execute([$barbearia_id]);

    if (!$stmt->fetchColumn()) {
        throw new RuntimeException(
            'Barbearia indisponível.',
            404
        );
    }

    if ($edicao) {

        // Localiza e bloqueia o serviço atual.
        $stmt = $db->prepare("
            SELECT id, nome, preco, duracao_minutos
            FROM servicos
            WHERE id = ?
              AND barbearia_id = ?
              AND ativo = 1
            FOR UPDATE
        ");

        $stmt->execute([
            $id,
            $barbearia_id
        ]);

        $servico = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$servico) {
            throw new RuntimeException(
                'Serviço não encontrado ou já alterado. Atualize a página.',
                404
            );
        }

        // Evita criar uma nova versão sem mudanças.
        if (
            $servico['nome'] === $nome &&
            number_format(
                (float)$servico['preco'],
                2,
                '.',
                ''
            ) === $preco_normalizado &&
            (int)$servico['duracao_minutos'] === $duracao_valida
        ) {
            $db->commit();

            echo json_encode([
                'sucesso' => true,
                'mensagem' => 'Nenhuma alteração necessária.',
                'id' => $id
            ], JSON_UNESCAPED_UNICODE);

            exit;
        }

        // Desativa a versão anterior, preservando o histórico.
        $stmt = $db->prepare("
            UPDATE servicos
            SET ativo = 0
            WHERE id = ?
              AND barbearia_id = ?
              AND ativo = 1
        ");

        $stmt->execute([
            $id,
            $barbearia_id
        ]);

        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException(
                'Não foi possível atualizar o serviço.',
                409
            );
        }
    }

    // Cria o serviço ou sua nova versão.
    $stmt = $db->prepare("
        INSERT INTO servicos (
            barbearia_id,
            nome,
            preco,
            duracao_minutos,
            ativo
        )
        VALUES (?, ?, ?, ?, 1)
    ");

    $stmt->execute([
        $barbearia_id,
        $nome,
        $preco_normalizado,
        $duracao_valida
    ]);

    $novo_id = (int)$db->lastInsertId();

    $db->commit();

    echo json_encode([
        'sucesso' => true,
        'mensagem' => $edicao
            ? 'Serviço atualizado com sucesso.'
            : 'Serviço cadastrado com sucesso.',
        'id' => $novo_id
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    $codigo = (int)$e->getCode();

    if (in_array($codigo, [404, 409], true)) {
        responderErroServico($codigo, $e->getMessage());
    }

    error_log(
        'Erro ao salvar serviço: ' . $e->getMessage()
    );

    responderErroServico(
        500,
        'Erro interno ao salvar serviço.'
    );
}
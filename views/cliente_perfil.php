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
    SELECT id, nome, whatsapp, data_nascimento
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
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meu Perfil</title>
</head>
<body>
    <h1>Meu Perfil</h1>

    <p>
        Nome:
        <?= htmlspecialchars($cliente['nome'], ENT_QUOTES, 'UTF-8') ?>
    </p>

    <p>
        WhatsApp:
        <?= htmlspecialchars($cliente['whatsapp'], ENT_QUOTES, 'UTF-8') ?>
    </p>

    <p>
        Data de nascimento:
        <?= !empty($cliente['data_nascimento'])
            ? date('d/m/Y', strtotime($cliente['data_nascimento']))
            : 'Não informada' ?>
    </p>
</body>
</html>
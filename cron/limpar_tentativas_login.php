<?php
// cron/limpar_tentativas_login.php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../db.php';

try {
    $db = Database::getConnection();

    $agora = time();
    $limite = $agora - 86400;
    $total = 0;

    $stmt = $db->prepare("
        DELETE FROM controle_tentativas_login
        WHERE atualizado_em < ?
          AND bloqueado_ate <= ?
        LIMIT 1000
    ");

    for ($i = 0; $i < 10; $i++) {
        $stmt->execute([$limite, $agora]);

        $removidos = $stmt->rowCount();
        $total += $removidos;

        if ($removidos < 1000) {
            break;
        }
    }

    echo date('Y-m-d H:i:s')
        . " | Registros removidos: {$total}\n";

} catch (Throwable $e) {
    fwrite(STDERR, "Falha na limpeza do controle de login.\n");
    exit(1);
}
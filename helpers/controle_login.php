<?php
// helpers/controle_login.php

declare(strict_types=1);

const LOGIN_LIMITE_CONTA = 5;
const LOGIN_LIMITE_IP = 30;
const LOGIN_JANELA_SEGUNDOS = 900;
const LOGIN_BLOQUEIO_SEGUNDOS = 900;

function chaveControleLogin(array $dados): string
{
    return hash(
        'sha256',
        json_encode($dados, JSON_THROW_ON_ERROR)
    );
}

function carregarControleLogin(PDO $db, string $chave): array
{
    $stmt = $db->prepare("
        INSERT INTO controle_tentativas_login (chave)
        VALUES (?)
        ON DUPLICATE KEY UPDATE chave = chave
    ");

    $stmt->execute([$chave]);

    $stmt = $db->prepare("
        SELECT tentativas, janela_inicio, bloqueado_ate
        FROM controle_tentativas_login
        WHERE chave = ?
        FOR UPDATE
    ");

    $stmt->execute([$chave]);

    $registro = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$registro) {
        throw new RuntimeException(
            'Falha no controle de login.'
        );
    }

    return $registro;
}

function registrarFalhaLogin(
    PDO $db,
    string $chave,
    array $registro,
    int $limite,
    int $agora
): void {
    $inicio = (int)$registro['janela_inicio'];
    $tentativas = (int)$registro['tentativas'];

    if (
        $inicio === 0 ||
        $agora >= $inicio + LOGIN_JANELA_SEGUNDOS
    ) {
        $inicio = $agora;
        $tentativas = 0;
    }

    $tentativas++;

    $bloqueadoAte = $tentativas >= $limite
        ? $agora + LOGIN_BLOQUEIO_SEGUNDOS
        : 0;

    $stmt = $db->prepare("
        UPDATE controle_tentativas_login
        SET tentativas = ?,
            janela_inicio = ?,
            bloqueado_ate = ?,
            atualizado_em = ?
        WHERE chave = ?
    ");

    $stmt->execute([
        $tentativas,
        $inicio,
        $bloqueadoAte,
        $agora,
        $chave
    ]);
}

function controlarTentativaLogin(
    PDO $db,
    string $ambito,
    string $email,
    string $ip,
    callable $autenticar
): array {
    $ipBinario = inet_pton($ip);

    if ($ipBinario === false) {
        throw new RuntimeException('Endereco IP invalido.');
    }

    $chaveIp = chaveControleLogin([
        'ip',
        bin2hex($ipBinario)
    ]);

    $chaveConta = chaveControleLogin([
        'conta',
        strtolower(trim($ambito)),
        strtolower(trim($email))
    ]);

    $db->beginTransaction();

    try {
        // Sempre bloquear o registro do IP primeiro.
        $registroIp = carregarControleLogin(
            $db,
            $chaveIp
        );

        if ((int)$registroIp['bloqueado_ate'] > time()) {
            $db->commit();

            return ['status' => 'bloqueado'];
        }

        $registroConta = carregarControleLogin(
            $db,
            $chaveConta
        );

        $agora = time();

        if ((int)$registroConta['bloqueado_ate'] > $agora) {
            registrarFalhaLogin(
                $db,
                $chaveIp,
                $registroIp,
                LOGIN_LIMITE_IP,
                $agora
            );

            $db->commit();

            return ['status' => 'bloqueado'];
        }

        // Executa a verificacao das credenciais.
        $usuario = $autenticar();

        $agora = time();

        if (is_array($usuario)) {
            // Login correto: limpa somente o contador da conta.
            $stmt = $db->prepare("
                DELETE FROM controle_tentativas_login
                WHERE chave = ?
            ");

            $stmt->execute([$chaveConta]);

            $db->commit();

            return [
                'status' => 'ok',
                'usuario' => $usuario
            ];
        }

        registrarFalhaLogin(
            $db,
            $chaveConta,
            $registroConta,
            LOGIN_LIMITE_CONTA,
            $agora
        );

        registrarFalhaLogin(
            $db,
            $chaveIp,
            $registroIp,
            LOGIN_LIMITE_IP,
            $agora
        );

        $db->commit();

        return ['status' => 'falhou'];

    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }

        throw $e;
    }
}
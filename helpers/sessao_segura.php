<?php
// helpers/sessao_segura.php

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function iniciarSessaoSeguraAgenda(
    string $nome,
    string $area,
    string $chaveAuth,
    int $limiteInatividade,
    int $limiteAbsoluto
): void {
    if (session_status() === PHP_SESSION_ACTIVE) {

        if (session_name() !== $nome) {
            throw new RuntimeException(
                'Outra sessao esta ativa.'
            );
        }

    } else {
        $config = agendaConfig();

        $base = $config['session_storage_dir'] ?? '';

        if (!is_string($base) || trim($base) === '') {
            throw new RuntimeException(
                'Armazenamento de sessoes nao configurado.'
            );
        }

        $diretorio = rtrim($base, '/\\')
            . DIRECTORY_SEPARATOR . $area;

        if (
            !is_dir($diretorio) ||
            !is_readable($diretorio) ||
            !is_writable($diretorio)
        ) {
            throw new RuntimeException(
                'Armazenamento de sessoes indisponivel.'
            );
        }

        $opcoes = [
            'session.use_strict_mode' => '1',
            'session.use_only_cookies' => '1',
            'session.use_cookies' => '1',
            'session.use_trans_sid' => '0',
            'session.gc_maxlifetime' => '86400',
            'session.gc_probability' => '1',
            'session.gc_divisor' => '1000'
        ];

        foreach ($opcoes as $opcao => $valor) {
            if (ini_set($opcao, $valor) === false) {
                throw new RuntimeException(
                    'Falha na configuracao da sessao.'
                );
            }
        }

        $https = !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off';

        if (
            session_name($nome) === false ||
            session_save_path($diretorio) === false
        ) {
            throw new RuntimeException(
                'Falha ao configurar armazenamento.'
            );
        }

        if (!session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/agenda',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax'
        ])) {
            throw new RuntimeException(
                'Falha ao configurar cookie.'
            );
        }

        if (!session_start()) {
            throw new RuntimeException(
                'Falha ao iniciar sessao.'
            );
        }
    }

    // Sessoes ainda nao autenticadas nao possuem
    // prazo de acesso autenticado.
    if (!isset($_SESSION[$chaveAuth])) {
        return;
    }

    $agora = time();

    $inicio = (int)(
        $_SESSION['agenda_auth_inicio'] ?? 0
    );

    $ultimo = (int)(
        $_SESSION['agenda_auth_ultimo_acesso'] ?? 0
    );

    // Bloqueia sessoes sem registro de autenticacao,
    // invalidas ou que ultrapassaram os limites.
    if (
        $inicio <= 0 ||
        $ultimo < $inicio ||
        $inicio > $agora ||
        $ultimo > $agora ||
        $agora - $ultimo >= $limiteInatividade ||
        $agora - $inicio >= $limiteAbsoluto
    ) {
        $_SESSION = [];

        // Invalida o identificador anterior e cria
        // uma nova sessao sem autenticacao.
        if (!session_regenerate_id(true)) {
            session_destroy();

            throw new RuntimeException(
                'Falha ao invalidar sessao.'
            );
        }

        return;
    }

    $_SESSION['agenda_auth_ultimo_acesso'] = $agora;
}

function registrarInicioSessaoAgenda(): void
{
    if (
        session_status() !== PHP_SESSION_ACTIVE ||
        !session_regenerate_id(true)
    ) {
        throw new RuntimeException(
            'Falha ao renovar sessao autenticada.'
        );
    }

    $agora = time();

    $_SESSION['agenda_auth_inicio'] = $agora;
    $_SESSION['agenda_auth_ultimo_acesso'] = $agora;
}
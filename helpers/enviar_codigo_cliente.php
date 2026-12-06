<?php
// helpers/enviar_codigo_cliente.php

require_once __DIR__ . '/../config.php';

/**
 * Envia o código de acesso ao Meu Perfil via Evolution API.
 *
 * Retorna true quando a API aceita o envio.
 * Não registra nem gera o código OTP.
 */
function enviarCodigoAcessoCliente(
    string $numero,
    string $codigo,
    string $instancia
): bool {
    if (!preg_match('/^55[1-9][0-9]{9,10}$/', $numero)) {
        return false;
    }

    if (!preg_match('/^[0-9]{6}$/', $codigo)) {
        return false;
    }

    if (!preg_match('/^[a-zA-Z0-9_-]{1,100}$/', $instancia)) {
        return false;
    }

    $config = agendaConfig();

    // A funcionalidade precisa ser ativada explicitamente.
    if (($config['cliente_perfil_otp_ativo'] ?? false) !== true) {
        return false;
    }

    // Respeita o modo diagnóstico existente.
    if (($config['whatsapp_diagnostico'] ?? true) !== false) {
        return false;
    }

    $apiUrlBase = rtrim(
        (string)($config['evolution_url'] ?? ''),
        '/'
    );

    $apiKey = (string)($config['evolution_api_key'] ?? '');

    if ($apiUrlBase === '' || $apiKey === '') {
        return false;
    }

    $urlPartes = parse_url($apiUrlBase);

    if (!is_array($urlPartes)) {
        return false;
    }

    $protocolo = strtolower($urlPartes['scheme'] ?? '');
    $host = strtolower($urlPartes['host'] ?? '');

    $https = $protocolo === 'https';

    $httpLocal = $protocolo === 'http'
        && in_array($host, [
            '127.0.0.1',
            'localhost',
            '::1'
        ], true);

    if (!$https && !$httpLocal) {
        return false;
    }

    if (
        isset($urlPartes['user']) ||
        isset($urlPartes['pass']) ||
        isset($urlPartes['fragment'])
    ) {
        return false;
    }

    // Verifica se a instância WhatsApp está conectada.
    $urlStatus = $apiUrlBase
        . '/instance/connectionState/'
        . rawurlencode($instancia);

    $chStatus = curl_init($urlStatus);

    if ($chStatus === false) {
        return false;
    }

    try {
        curl_setopt_array($chStatus, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'apikey: ' . $apiKey
            ]
        ]);

        $respostaStatus = curl_exec($chStatus);
        $httpStatus = curl_getinfo(
            $chStatus,
            CURLINFO_HTTP_CODE
        );
    } finally {
        curl_close($chStatus);
    }

    if ($httpStatus !== 200 || $respostaStatus === false) {
        return false;
    }

    $dadosStatus = json_decode($respostaStatus, true);

    $estado = $dadosStatus['instance']['state']
        ?? $dadosStatus['status']
        ?? '';

    if (!in_array($estado, ['open', 'connected'], true)) {
        return false;
    }

    // Prepara a mensagem sem registrar o OTP em logs.
    $mensagem =
        "Seu código de acesso ao Meu Perfil é: {$codigo}\n" .
        "Ele expira em 5 minutos.\n" .
        "Não compartilhe este código com ninguém.";

    $payload = json_encode([
        'number' => $numero,
        'text' => $mensagem
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    $urlEnvio = $apiUrlBase
        . '/message/sendText/'
        . rawurlencode($instancia);

    $ch = curl_init($urlEnvio);

    if ($ch === false) {
        return false;
    }

    try {
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'apikey: ' . $apiKey
            ]
        ]);

        $resposta = curl_exec($ch);
        $httpCode = curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );
    } finally {
        curl_close($ch);
    }

    if ($resposta === false) {
        return false;
    }

    $dadosResposta = json_decode($resposta, true);

    // Mesma confirmação utilizada no cron existente.
    return in_array($httpCode, [200, 201], true)
        && is_array($dadosResposta)
        && !empty($dadosResposta['key']['id']);
}
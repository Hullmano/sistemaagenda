<?php
// helpers/mensagens_whatsapp.php

declare(strict_types=1);

/**
 * Textos padrão das mensagens automáticas.
 */
function modelosPadraoWhatsapp(): array
{
    return [
        'confirmacao' =>
            "Olá, *{cliente}*! ✂️\n\n" .
            "Seu agendamento na *{barbearia}* foi confirmado! ✅",

        'lembrete' =>
            "Olá, *{cliente}*! ✂️\n\n" .
            "Lembrando do seu horário na *{barbearia}*:",

        'retorno' =>
            "Olá, *{cliente}*! 💈\n\n" .
            "Já está chegando a hora de renovar o visual!\n\n" .
            "Que tal agendar seu próximo horário na " .
            "*{barbearia}*? ✂️"
    ];
}

/**
 * Monta o texto personalizado ou utiliza o padrão.
 */
function montarTextoWhatsapp(
    string $tipo,
    ?string $textoPersonalizado,
    string $nomeCliente,
    string $nomeBarbearia
): string {

    $modelos = modelosPadraoWhatsapp();

    if (!isset($modelos[$tipo])) {
        throw new InvalidArgumentException(
            'Tipo de mensagem inválido.'
        );
    }

    $texto = trim($textoPersonalizado ?? '');

    // Utiliza a mensagem padrão quando não personalizada.
    if ($texto === '') {
        $texto = $modelos[$tipo];
    }

    $nomeCliente = trim($nomeCliente);
    $nomeBarbearia = trim($nomeBarbearia);

    if ($nomeCliente === '') {
        $nomeCliente = 'Cliente';
    }

    // Mantém o primeiro nome na mensagem de retorno.
    if ($tipo === 'retorno') {
        $partes = preg_split('/\s+/u', $nomeCliente);
        $nomeCliente = $partes[0] ?? 'Cliente';
    }

    return strtr($texto, [
        '{cliente}' => $nomeCliente,
        '{barbearia}' => $nomeBarbearia
    ]);
}

/**
 * Monta a mensagem de confirmação.
 * Data, horário e link são obrigatórios.
 */
function montarMensagemConfirmacaoWhatsapp(
    ?string $textoPersonalizado,
    string $nomeCliente,
    string $nomeBarbearia,
    string $dataFormatada,
    string $horario,
    string $linkConsulta
): string {

    $texto = montarTextoWhatsapp(
        'confirmacao',
        $textoPersonalizado,
        $nomeCliente,
        $nomeBarbearia
    );

    return $texto . "\n\n" .
        "📅 {$dataFormatada} às *{$horario}*\n\n" .
        "🔗 Consulte ou cancele:\n" .
        $linkConsulta;
}

/**
 * Monta o lembrete do agendamento.
 * Preserva o prazo de cancelamento e o link.
 */
function montarMensagemLembreteWhatsapp(
    ?string $textoPersonalizado,
    string $nomeCliente,
    string $nomeBarbearia,
    string $diaAtendimento,
    string $horario,
    string $horarioLimite,
    string $linkConsulta
): string {

    $texto = montarTextoWhatsapp(
        'lembrete',
        $textoPersonalizado,
        $nomeCliente,
        $nomeBarbearia
    );

    return $texto . "\n\n" .
        "📅 {$diaAtendimento} às *{$horario}*\n" .
        "⏰ Cancelamento até *{$horarioLimite}*.\n\n" .
        "🔗 Consulte ou cancele:\n" .
        $linkConsulta;
}

/**
 * Monta o convite de retorno.
 * Preserva o link público de agendamento.
 */
function montarMensagemRetornoWhatsapp(
    ?string $textoPersonalizado,
    string $nomeCliente,
    string $nomeBarbearia,
    string $linkAgendamento
): string {

    $texto = montarTextoWhatsapp(
        'retorno',
        $textoPersonalizado,
        $nomeCliente,
        $nomeBarbearia
    );

    return $texto . "\n\n" .
        "📅 Agende por aqui:\n" .
        $linkAgendamento;
}
<?php
// helpers/mensagem_retorno.php

declare(strict_types=1);

/**
 * Prepara o convite de retorno para o cliente.
 * Nao realiza o envio.
 */
function montarMensagemRetorno(
    string $nomeCliente,
    string $nomeBarbearia,
    string $linkAgendamento
): string {

    $nomeCliente = trim($nomeCliente);
    $nomeBarbearia = trim($nomeBarbearia);

    // Usar apenas o primeiro nome na saudacao.
    $partesNome = preg_split('/\s+/u', $nomeCliente);
    $primeiroNome = $partesNome[0] ?? 'Cliente';

    return
        "Olá, *{$primeiroNome}*! 💈\n\n" .
        "Já está chegando a hora de renovar o visual!\n\n" .
        "Que tal agendar seu próximo horário na " .
        "*{$nomeBarbearia}*? ✂️\n\n" .
        "📅 Agende por aqui:\n" .
        $linkAgendamento;
}
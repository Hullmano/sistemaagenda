<?php
// helpers/mensagem_retorno.php

declare(strict_types=1);

require_once __DIR__ . '/mensagens_whatsapp.php';

/**
 * Prepara o convite de retorno.
 * Não realiza o envio.
 */
function montarMensagemRetorno(
    string $nomeCliente,
    string $nomeBarbearia,
    string $linkAgendamento,
    ?string $textoPersonalizado = null
): string {

    return montarMensagemRetornoWhatsapp(
        $textoPersonalizado,
        $nomeCliente,
        $nomeBarbearia,
        $linkAgendamento
    );
}
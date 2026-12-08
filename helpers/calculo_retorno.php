<?php
// helpers/calculo_retorno.php

declare(strict_types=1);

/**
 * Calcula a previsao de retorno com base nas datas
 * dos atendimentos concluidos.
 *
 * Recebe datas no formato Y-m-d.
 * Retorna null quando nao existe atendimento.
 */
function calcularPrevisaoRetorno(
    array $datasAtendimentos,
    int $antecedenciaDias = 3
): ?array {

    $fuso = new DateTimeZone('America/Sao_Paulo');

    // Validar as datas informadas.
    $datasValidas = [];

    foreach ($datasAtendimentos as $data) {
        if (!is_string($data)) {
            continue;
        }

        $objeto = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $data,
            $fuso
        );

        if (
            $objeto === false ||
            $objeto->format('Y-m-d') !== $data
        ) {
            continue;
        }

        $datasValidas[] = $data;
    }

    // Uma visita por dia, da mais recente para a mais antiga.
    $datasValidas = array_values(array_unique($datasValidas));
    rsort($datasValidas, SORT_STRING);
    $datasValidas = array_slice($datasValidas, 0, 5);

    if (!$datasValidas) {
        return null;
    }

    $intervalosValidos = [];

    for ($i = 0; $i < count($datasValidas) - 1; $i++) {

        $maisRecente = new DateTimeImmutable(
            $datasValidas[$i],
            $fuso
        );

        $anterior = new DateTimeImmutable(
            $datasValidas[$i + 1],
            $fuso
        );

        $dias = (int)$anterior->diff($maisRecente)->days;

        if ($dias >= 7 && $dias <= 60) {
            $intervalosValidos[] = $dias;
        }
    }

    $intervaloRetorno = 15;
    $tipoCalculo = 'padrao';

    if (count($intervalosValidos) >= 2) {
        $intervaloRetorno = (int)round(
            array_sum($intervalosValidos) /
            count($intervalosValidos),
            0,
            PHP_ROUND_HALF_UP
        );

        $tipoCalculo = 'media_individual';
    }

    // Garantir que a antecedencia esteja no intervalo permitido.
    if ($antecedenciaDias < 1 || $antecedenciaDias > 5) {
        $antecedenciaDias = 3;
    }

    $ultimoAtendimento = new DateTimeImmutable(
        $datasValidas[0],
        $fuso
    );

    $retornoPrevisto = $ultimoAtendimento->modify(
        "+{$intervaloRetorno} days"
    );

    $dataEnvio = $retornoPrevisto->modify(
        "-{$antecedenciaDias} days"
    );

    return [
        'ultimo_atendimento' => $ultimoAtendimento->format('Y-m-d'),
        'visitas_consideradas' => count($datasValidas),
        'intervalos_validos' => $intervalosValidos,
        'tipo_calculo' => $tipoCalculo,
        'intervalo_retorno_dias' => $intervaloRetorno,
        'retorno_previsto' => $retornoPrevisto->format('Y-m-d'),
        'antecedencia_dias' => $antecedenciaDias,
        'data_envio' => $dataEnvio->format('Y-m-d')
    ];
}

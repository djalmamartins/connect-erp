<?php

declare(strict_types=1);

/**
 * Contas sem baixa ao meio-dia (ADR 0746): de hora em hora; a partir das 12h de São Paulo avisa a administração
 * (Gerente e Administrador global) no sininho das contas de condomínio que vencem hoje ou já venceram e seguem sem baixa.
 * Um aviso por pessoa por dia: pode rodar quantas vezes for. Uso: php tools/my-day-noon-bills.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

$r = (new \Source\Services\Erp\MyDayNoonBills())->run();
if ($r['skipped']) {
    fwrite(STDOUT, "Contas sem baixa ao meio-dia: antes das 12h, nada a fazer.\n");
    exit(0);
}
fwrite(STDOUT, sprintf("Contas sem baixa ao meio-dia: %d contas, %d pessoas da administração, %d avisadas agora, %d já avisadas hoje.\n",
    $r['bills'], $r['people'], $r['notified'], $r['already']));

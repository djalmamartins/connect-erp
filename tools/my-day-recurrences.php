<?php

declare(strict_types=1);

/**
 * Tarefas que se repetem do Meu Dia (ADR 0689): cria as ocorrências dos próximos 62 dias de cada regra ativa.
 * Pela rotina diária (tools/hosting/cron.sh dia e o scheduler do lab): php tools/my-day-recurrences.php
 * Pode rodar quantas vezes for: cada ocorrência é única por regra e dia. O Meu Dia também completa ao abrir.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Source\Services\Erp\MyDayRecurrence;

$summary = (new MyDayRecurrence())->extendAll();
fwrite(STDOUT, json_encode($summary, JSON_UNESCAPED_UNICODE) . PHP_EOL);

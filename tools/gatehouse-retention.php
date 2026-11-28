<?php

declare(strict_types=1);

/**
 * Prazo de guarda da portaria (ADR 0696, LGPD): entradas e saídas com mais de 1 ano ficam sem nome, documento, placa e
 * observação; o livro da portaria com mais de 1 ano é apagado; turnos antigos do app saem. Roda uma vez por dia pelo
 * cron (tools/hosting/cron.sh dia). Testar sem apagar: php tools/gatehouse-retention.php --dry-run
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

$summary = (new \Source\Services\Erp\GatehouseApp())->purge(null, in_array('--dry-run', $argv, true));
fwrite(STDOUT, json_encode(['gatehouse_retention' => $summary], JSON_UNESCAPED_UNICODE) . PHP_EOL);

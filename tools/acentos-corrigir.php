<?php

declare(strict_types=1);

/**
 * Conserta no banco o acento gravado como entidade HTML ("Mar&iacute;lia" → "Marília"), ADR 0777.
 * Sem --aplicar só mostra quantos valores seriam corrigidos, por coluna. Pode rodar de novo sem risco.
 *
 *   docker compose exec -T app php tools/acentos-corrigir.php            (só conta)
 *   docker compose exec -T app php tools/acentos-corrigir.php --aplicar  (corrige)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = \Source\Core\Connect::getInstance();
if (!$pdo instanceof PDO) {
    fwrite(STDERR, "Sem conexão com o banco." . PHP_EOL);
    exit(2);
}

$apply = in_array('--aplicar', $argv, true);
$summary = (new \Source\Services\Maintenance\LetterEntityRepair($pdo))->run($apply);
foreach ($summary['columns'] as $column => $count) {
    fwrite(STDOUT, sprintf("  %-50s %d%s", $column, $count, PHP_EOL));
}
fwrite(STDOUT, sprintf(
    "%s: %d valor(es) em %d linha(s).%s%s",
    $apply ? 'Corrigido' : 'Encontrado',
    $summary['values'],
    $summary['rows'],
    (!$apply && $summary['values'] > 0) ? ' Rode de novo com --aplicar para corrigir.' : '',
    PHP_EOL
));

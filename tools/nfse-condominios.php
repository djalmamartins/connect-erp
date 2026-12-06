<?php

declare(strict_types=1);

/**
 * Nota fiscal do condomínio (ADR 0764), pelo cron do servidor:
 *   php tools/nfse-condominios.php emitir [limite]   cria as notas das cobranças pagas e envia as da fila (de hora em hora)
 *   php tools/nfse-condominios.php alertas           alerta dos 80% e do certificado vencendo no sininho (uma vez por dia)
 *
 * Nada sai com a chave das notas desligada (Studio › Configurações › Modo de teste). O ambiente é a produção restrita da
 * Receita até o Admin global passar para produção, e só no servidor de produção.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Source\Services\Erp\Nfse\CondominiumNfse;
use Source\Services\Erp\Nfse\NfseAlerts;

$command = $argv[1] ?? '';
if ($command === 'emitir') {
    $limit = isset($argv[2]) && ctype_digit($argv[2]) ? (int)$argv[2] : 50;
    $summary = (new CondominiumNfse())->run($limit);
} elseif ($command === 'alertas') {
    $summary = (new NfseAlerts())->run();
} else {
    fwrite(STDERR, "uso: php tools/nfse-condominios.php emitir [limite] | alertas\n");
    exit(2);
}
fwrite(STDOUT, json_encode($summary, JSON_UNESCAPED_UNICODE) . PHP_EOL);

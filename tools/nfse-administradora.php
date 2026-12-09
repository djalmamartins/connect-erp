<?php

declare(strict_types=1);

/**
 * Nota fiscal da Connect para os condomínios, dos honorários (ADR 0808), pelo cron do servidor (uma vez por dia):
 *   php tools/nfse-administradora.php [limite]
 * Com "Emitir sozinha todo mês" ligado (Condomínios › Honorários › Nota fiscal da Connect), a partir do dia escolhido
 * pede a nota do mês de cada contrato ativo; depois envia as da fila (solicitadas, com dado faltando e sem resposta).
 * Nada sai com a chave das notas desligada. O ambiente é a produção restrita até o Admin global passar para produção.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Source\Services\Erp\Nfse\CompanyNfse;

$limit = isset($argv[1]) && ctype_digit($argv[1]) ? (int)$argv[1] : 50;
fwrite(STDOUT, json_encode((new CompanyNfse())->run($limit), JSON_UNESCAPED_UNICODE) . PHP_EOL);

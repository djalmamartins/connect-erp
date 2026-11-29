<?php

declare(strict_types=1);

/**
 * Lançamentos fixos do mês (ADR 0704): gera as contas do mês corrente e, a partir do dia 20, as do mês seguinte, para
 * todos os condomínios. Pela rotina diária (tools/hosting/cron.sh dia e o scheduler do lab): php tools/recurring-entries.php
 * Pode rodar quantas vezes for: um lançamento fixo gera uma conta só por competência.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/vendor/autoload.php';

$summary = (new \Source\Services\Erp\RecurringEntries())->generateScheduled();
fwrite(STDOUT, sprintf("Lançamentos fixos (%s): %d contas novas, %d já existiam, %d com problema, %d condomínios.\n",
    implode(', ', $summary['competences']), $summary['created'], $summary['skipped'], $summary['failed'], $summary['condominiums']));

<?php

declare(strict_types=1);

/**
 * IPs de origem dos webhooks do banco (ADR 0800): php tools/hosting/webhook-ips.php [--dias=90]
 * Lista os IPs que mandaram notificações aceitas enquanto BANK_WEBHOOK_ALLOWED_IPS estava vazio e mostra a linha para
 * colar no .env. Só lê o app_log; não muda nada. Confira com o banco antes de fechar a lista: um IP que aparece
 * uma vez só pode ser de uma troca de servidor do banco.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Source\Support\BankWebhookSources;

$days = 90;
foreach ($argv as $arg) {
    if (preg_match('/^--dias=(\d+)$/', $arg, $match)) {
        $days = (int)$match[1];
    }
}

$current = trim((string)(getenv('BANK_WEBHOOK_ALLOWED_IPS') ?: ''));
if ($current !== '') {
    echo "BANK_WEBHOOK_ALLOWED_IPS já está preenchido: {$current}\n";
    echo "Com a lista preenchida, as entregas aceitas não são mais registradas; as recusadas ficam no log como bank_webhook_ip_blocked.\n";
}

$rows = BankWebhookSources::read(\Source\Core\Connect::getInstance(), $days);
if ($rows === []) {
    echo "Nenhuma notificação do banco aceita nos últimos {$days} dias. Espere os primeiros boletos pagos e rode de novo.\n";
    exit(0);
}

printf("%-10s %-40s %8s  %-19s  %-19s\n", 'Banco', 'IP', 'Entregas', 'Primeira', 'Última');
foreach ($rows as $row) {
    printf("%-10s %-40s %8d  %-19s  %-19s\n", $row['adapter'], $row['ip'], $row['deliveries'], $row['first_seen'], $row['last_seen']);
}
echo "\nLinha para o .env (confira com o banco antes):\n" . BankWebhookSources::envLine($rows) . "\n";

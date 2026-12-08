<?php

declare(strict_types=1);

namespace Source\Support;

use PDO;

/**
 * IPs de origem dos webhooks do banco aceitos (ADR 0800). Enquanto BANK_WEBHOOK_ALLOWED_IPS está vazio, o
 * BankWebhook grava cada entrega aceita no app_log (event_type bank_webhook_source). Aqui esses registros viram a
 * lista para colar no .env. Só lê; não muda nada.
 */
final class BankWebhookSources
{
    /** @return list<array{ip:string, adapter:string, deliveries:int, first_seen:string, last_seen:string}> */
    public static function read(PDO $pdo, int $days = 90): array
    {
        $statement = $pdo->prepare("SELECT COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(context_json, '$.source_ip')), ''), ip) AS source,
                COALESCE(JSON_UNQUOTE(JSON_EXTRACT(context_json, '$.adapter')), '') AS adapter,
                COUNT(*) AS deliveries, MIN(first_seen_at) AS first_seen, MAX(last_seen_at) AS last_seen
            FROM app_log
            WHERE event_type = 'bank_webhook_source' AND last_seen_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
            GROUP BY source, adapter
            ORDER BY adapter, deliveries DESC");
        $statement->bindValue('days', max(1, $days), PDO::PARAM_INT);
        $statement->execute();
        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $ip = (string)($row['source'] ?? '');
            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                continue;
            }
            $rows[] = ['ip' => $ip, 'adapter' => (string)$row['adapter'], 'deliveries' => (int)$row['deliveries'],
                'first_seen' => (string)$row['first_seen'], 'last_seen' => (string)$row['last_seen']];
        }
        return $rows;
    }

    /** Linha pronta para o .env, sem repetir IP e na ordem em que aparecem. */
    public static function envLine(array $rows): string
    {
        $ips = [];
        foreach ($rows as $row) {
            $ip = (string)($row['ip'] ?? '');
            if (filter_var($ip, FILTER_VALIDATE_IP) !== false && !in_array($ip, $ips, true)) {
                $ips[] = $ip;
            }
        }
        return 'BANK_WEBHOOK_ALLOWED_IPS=' . implode(',', $ips);
    }
}

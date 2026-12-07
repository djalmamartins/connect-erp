<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Support\AppLogger;
use Source\Support\BankWebhookSources;

/** ADR 0800: IP de origem dos webhooks aceitos e segredo do endereço fora do log. */
final class BankWebhookSourcesTest extends TestCase
{
    public function testWebhookSecretNeverReachesTheLogUrl(): void
    {
        $secret = str_repeat('ab', 24);
        self::assertSame('/api/v1/webhooks/bank/inter/***', AppLogger::maskSecrets('/api/v1/webhooks/bank/inter/' . $secret));
        self::assertSame('/api/v1/webhooks/bank/cora/***', AppLogger::maskSecrets('/api/v1/webhooks/bank/cora/' . $secret));
        self::assertSame('/erp/boletos/12', AppLogger::maskSecrets('/erp/boletos/12'));
        $logger = (string)file_get_contents(__DIR__ . '/../../../source/Support/AppLogger.php');
        self::assertStringContainsString('self::maskSecrets((string)(parse_url($_SERVER[\'REQUEST_URI\']', $logger);
    }

    public function testEnvLineKeepsValidIpsOnceInOrder(): void
    {
        $rows = [
            ['ip' => '203.0.113.10'], ['ip' => '2001:db8::5'], ['ip' => '203.0.113.10'], ['ip' => 'lixo'], ['ip' => ''],
        ];
        self::assertSame('BANK_WEBHOOK_ALLOWED_IPS=203.0.113.10,2001:db8::5', BankWebhookSources::envLine($rows));
        self::assertSame('BANK_WEBHOOK_ALLOWED_IPS=', BankWebhookSources::envLine([]));
    }

    public function testAcceptedDeliveryLogsTheSourceOnlyWhileTheListIsEmpty(): void
    {
        $source = (string)file_get_contents(__DIR__ . '/../../../source/Controllers/Api/V1/BankWebhook.php');
        $log = strpos($source, "'event_type' => 'bank_webhook_source'");
        self::assertNotFalse($log, 'webhook aceito sem registrar o IP de origem (ADR 0800)');
        self::assertStringContainsString("if (\$allowedIps === '') {", $source);
        // Só depois de o banco aceitar: recusa (4xx) e falha (503) não entram na lista.
        self::assertGreaterThan(strpos($source, "if (\$result['http'] >= 400)"), $log);
        self::assertStringContainsString("'source_ip' => \$ip ?? ''", $source);
    }

    public function testListingToolIsCliOnlyAndReadOnly(): void
    {
        $tool = (string)file_get_contents(__DIR__ . '/../../../tools/hosting/webhook-ips.php');
        self::assertStringContainsString("PHP_SAPI !== 'cli'", $tool);
        $reader = (string)file_get_contents(__DIR__ . '/../../../source/Support/BankWebhookSources.php');
        self::assertDoesNotMatchRegularExpression('/\b(INSERT|UPDATE|DELETE|DROP|ALTER)\b/', $reader);
    }
}

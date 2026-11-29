<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\Banking\BankCredentials;
use Source\Services\Erp\Banking\Cora\CoraBankAdapter;

/**
 * Cora cancelada (Djalma, 21/11/2026; ADR 0726): o código continua inativo (ADR 0322), mas a tela de Integrações,
 * o quadro de bancos e o aviso dos boletos não oferecem mais a Cora.
 */
final class CoraHiddenFromScreensTest extends TestCase
{
    private function read(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testScreenOffersOnlyInterAndSicoob(): void
    {
        self::assertNotContains(CoraBankAdapter::NAME, BankCredentials::OFFERED_IN_SCREEN);
        self::assertContains('inter', BankCredentials::OFFERED_IN_SCREEN);
        self::assertArrayHasKey(CoraBankAdapter::NAME, BankCredentials::ADAPTERS, 'O código da Cora fica, só sai da tela.');
        self::assertStringContainsString('OFFERED_IN_SCREEN', $this->read('source/Controllers/Erp/Connect/OperationScreens.php'));
    }

    public function testNoScreenTextMentionsCora(): void
    {
        self::assertStringNotContainsString("'adapter' => 'cora'", $this->read('source/Services/Erp/IntegrationStatus.php'));
        foreach (['container/erp/connect/v1/pages/settings/integrations.php', 'container/erp/connect/v1/pages/finance/bank-charges.php'] as $page) {
            $visible = preg_replace('#/\*\*.*?\*/#s', '', $this->read($page));
            $visible = str_replace("'cora' => 'Cora'", '', (string)$visible);
            self::assertStringNotContainsString('Cora', $visible, $page);
        }
        self::assertStringContainsString("\nrascunho: sim\n", $this->read('container/web/support/v1/kb/artigos/configuracoes/banco-cora.md'));
    }
}

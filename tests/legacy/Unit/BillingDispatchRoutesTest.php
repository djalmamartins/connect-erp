<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Controllers\Erp\Connect\BillingDispatchScreens;
use Source\Services\Talk\TalkTokens;

/** Envio dos boletos do mês pelo WhatsApp (ADR 0800): rotas, escopo do Talk, OpenAPI, tela e migration. */
final class BillingDispatchRoutesTest extends TestCase
{
    private function file(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testRoutesScopeAndContract(): void
    {
        $index = $this->file('index.php');
        foreach (['$route->get("/billing-dispatches", "BillingDispatches:index", null, \Source\Support\Middleware\ApiAuthenticated::class)',
            '$route->post("/billing-dispatches", "BillingDispatches:store", null, \Source\Support\Middleware\ApiAuthenticated::class)',
            '$route->post("/billing-dispatches/{id}/cancel", "BillingDispatches:cancel", null, \Source\Support\Middleware\ApiAuthenticated::class)',
            '$route->post("/talk/billing-dispatches/claim", "Talk:billingDispatchClaim", null, \Source\Support\Middleware\TalkApiAuthenticated::class)',
            '$route->post("/talk/billing-dispatches/{id}/results", "Talk:billingDispatchResults", null, \Source\Support\Middleware\TalkApiAuthenticated::class)',
            '$route->get("/talk/billing-dispatches/{id}/items/{item}/pdf", "Talk:billingDispatchPdf", null, \Source\Support\Middleware\TalkApiAuthenticated::class)'] as $route) {
            self::assertStringContainsString($route, $index);
        }
        self::assertLessThan(strpos($index, '"/billing-dispatches/{id}"'), strpos($index, '"/billing-dispatches/preview"'), 'preview antes de {id}.');
        self::assertSame('write', TalkTokens::SCOPES['billing.dispatch'][1]);
        self::assertNotContains('billing.dispatch', TalkTokens::LEGACY_SCOPES, 'Token antigo não ganha o envio em massa sozinho.');
        $openapi = $this->file('docs/api/openapi.yaml');
        foreach (['/billing-dispatches:', '/billing-dispatches/preview:', '/billing-dispatches/{id}/cancel:', '/talk/billing-dispatches/claim:',
            '/talk/billing-dispatches/{id}/results:', '/talk/billing-dispatches/{id}/items/{item}/pdf:'] as $path) {
            self::assertStringContainsString("  {$path}\n", $openapi);
        }
    }

    public function testScreenAndMigration(): void
    {
        self::assertSame('2026-11', BillingDispatchScreens::competence('2026-11', '2026-12-07'));
        self::assertSame('2026-12', BillingDispatchScreens::competence('nada', '2026-12-07'));
        self::assertStringContainsString("'CN-026' => ['name' => 'Envio pelo WhatsApp', 'group' => 'cobranca'", $this->file('container/erp/connect/v1/components/layout/catalog.php'));
        self::assertStringContainsString('BillingDispatchScreens::class]', $this->file('source/Controllers/Erp/Connect/Panel.php'));
        self::assertFileExists(dirname(__DIR__, 3) . '/container/erp/connect/v1/pages/collections/whatsapp-dispatch.php');
        $up = $this->file('database/migrations/20261207_0900_billing_whatsapp_dispatch.sql');
        self::assertStringContainsString('`billing_by_whatsapp` tinyint(1) NOT NULL DEFAULT 0', $up, 'Opt-in começa desligado (LGPD).');
        self::assertStringContainsString('DROP TABLE IF EXISTS `erp_billing_dispatches`', $this->file('database/migrations/20261207_0900_billing_whatsapp_dispatch.down.sql'));
        self::assertStringContainsString("'billing_by_whatsapp' => ['label' => 'Recebe boleto pelo WhatsApp'", $this->file('source/Services/Erp/Registry/Definitions.php'));
    }
}

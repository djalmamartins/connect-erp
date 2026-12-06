<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Controllers\Erp\Connect\Panel;

/**
 * Telas da cobrança bancária (AP-035 boletos, AP-036 importar retorno, AP-038 divergências; ADR
 * 0035 e 0038): dados de FinanceScreens::bankingData, ações pela API /api/v1 com o CSRF no cabeçalho.
 */
final class ErpBankingScreensTest extends TestCase
{
    private function file(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testOwnTemplatesOnlyWithRealData(): void
    {
        self::assertNull(Panel::ownTemplate('AP-035', ['bankCharges' => null]));
        self::assertSame('pages/finance/bank-charges', Panel::ownTemplate('AP-035', ['bankCharges' => ['data' => []]]));
        self::assertNull(Panel::ownTemplate('AP-036', ['bankReady' => false]));
        self::assertSame('pages/finance/bank-return-import', Panel::ownTemplate('AP-036', ['bankReady' => true]));
        self::assertSame('pages/finance/bank-divergences', Panel::ownTemplate('AP-038', ['bankDivergences' => []]));
        self::assertNull(Panel::ownTemplate('AP-037', ['bankReady' => true, 'bankRemittances' => null]), 'Sem permissão ou sem banco: segue a demonstração.');
        self::assertSame('pages/finance/bank-remittances', Panel::ownTemplate('AP-037', ['bankRemittances' => ['data' => []]]), 'Remessas ligada (ADR 0156).');
    }

    public function testPanelChecksPermissionsBeforeLoading(): void
    {
        $panel = $this->file('source/Controllers/Erp/Connect/FinanceScreens.php');
        self::assertStringContainsString("!Access::can('erp.bank_charges.view', \$user)", $panel);
        self::assertStringContainsString("Access::can('erp.bank_charges.manage', \$user)", $panel);
    }

    public function testViewsOnlyOfferWritesToManagers(): void
    {
        $charges = $this->file('container/erp/connect/v1/pages/finance/bank-charges.php');
        self::assertStringContainsString('$canManageCharges && $open', $charges);
        self::assertStringContainsString("in_array(\$status, ['pending', 'registered'], true)", $charges);
        $divergences = $this->file('container/erp/connect/v1/pages/finance/bank-divergences.php');
        self::assertStringContainsString('name="note" minlength="5" maxlength="255" required', $divergences);
        $remittances = $this->file('container/erp/connect/v1/pages/finance/bank-remittances.php');
        self::assertStringNotContainsString('method="post"', $remittances, 'Remessas é só leitura.');
        self::assertStringContainsString("\$charge['pdf_available']", $charges, 'PDF só quando o banco oferece.');
        foreach (['bank-charges', 'bank-return-import', 'bank-divergences'] as $view) {
            self::assertStringContainsString('csrf_input()', $this->file("container/erp/connect/v1/pages/finance/{$view}.php"), $view);
        }
    }

    /** Pix no balcão (ADR 0765): botão em todo boleto registrado com Pix, janela com QR Code e rota só de leitura. */
    public function testPixButtonOpensQrCodeDialog(): void
    {
        $charges = $this->file('container/erp/connect/v1/pages/finance/bank-charges.php');
        self::assertStringContainsString('data-charge-pix="<?= (int)$charge[\'id\'] ?>"', $charges);
        self::assertStringContainsString('id="charge-pix"', $charges);
        self::assertStringContainsString('data-pix-qr', $charges);
        self::assertStringContainsString('data-pix-copy', $charges);
        $routes = $this->file('index.php');
        self::assertStringContainsString('$route->get("/bank-charges/{id}/pix", "Banking:pix"', $routes);
        foreach (['assets/js/erp.js', 'assets/erp.min.js'] as $file) {
            self::assertStringContainsString("'/pix'", $this->file('container/erp/connect/v1/' . $file), $file);
        }
        self::assertStringContainsString('BankCharges::pixOf($charge)', $this->file('source/Services/Erp/BillingLetter.php'), 'Boleto impresso usa o mesmo Pix.');
        self::assertStringContainsString('/bank-charges/{id}/pix:', $this->file('docs/api/openapi.yaml'));
    }

    public function testPixQrCodeIsDrawnOnTheServer(): void
    {
        $svg = \Source\Support\QrCode::svg('SANDBOX-PIX TESTE-NAO-PAGAVEL 0000000008 1234 20261210', 240, 'QR Code do Pix');
        self::assertNotNull($svg);
        self::assertStringStartsWith('<svg role="img" aria-label="QR Code do Pix"', $svg);
    }

    public function testJavascriptCallsEveryEndpointInSourceAndBundle(): void
    {
        foreach (['assets/js/erp.js', 'assets/erp.min.js'] as $file) {
            $js = $this->file('container/erp/connect/v1/' . $file);
            foreach (['[data-erp-bank-charges]', "'/refresh'", "'/cancel'", "'/simulate-payment'", "'/bank-charges'", '[data-invoice-boletos]', '[data-erp-bank-return]', 'readAsText', '[data-erp-bank-divergences]', "'/resolve'", 'X-CSRF-Token'] as $needle) {
                self::assertStringContainsString($needle, $js, "$file: $needle");
            }
        }
    }

    public function testInterCredentialCardIsGatedAndNeverEchoesSecrets(): void
    {
        $view = $this->file('container/erp/connect/v1/pages/settings/integrations.php');
        self::assertStringContainsString('<?php if ($canManageBankCredentials): ?>', $view, 'Formulário só para quem gerencia (ADR 0158).');
        self::assertStringContainsString('type="password" id="inter-secret"', $view);
        self::assertStringContainsString('csrf_input()', $view);
        self::assertStringNotContainsString('client_secret\']', $view, 'O secret nunca é impresso.');
        $panel = $this->file('source/Controllers/Erp/Connect/OperationScreens.php');
        self::assertStringContainsString("Access::can('erp.settings.manage', \$user) && Access::can('erp.bank_accounts.manage', \$user)", $panel);
        foreach (['assets/js/erp.js', 'assets/erp.min.js'] as $file) {
            $js = $this->file('container/erp/connect/v1/' . $file);
            foreach (['[data-erp-bank-credentials]', "'/test'", 'readAsDataURL', 'save_anyway'] as $needle) {
                self::assertStringContainsString($needle, $js, "$file: $needle");
            }
        }
    }
}

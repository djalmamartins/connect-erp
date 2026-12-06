<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Controllers\Erp\Connect\Panel;

/**
 * Tela do Disco Virtual (AP-122, ADR 0047, 0049 e 0782): cartões das pastas, lista na largura toda
 * (OperationScreens::virtualDiskData), envio multipart numa janela com o CSRF no cabeçalho, quem vê no app com
 * chavinhas, download pela API e exclusão, ações só com ícone.
 */
final class ErpVirtualDiskScreenTest extends TestCase
{
    private function file(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testOwnTemplateOnlyWithRealData(): void
    {
        self::assertNull(Panel::ownTemplate('AP-122', ['diskFiles' => null]));
        self::assertSame('pages/documents/virtual-disk', Panel::ownTemplate('AP-122', ['diskFiles' => ['data' => []]]));
    }

    public function testReadableSizes(): void
    {
        self::assertSame('0 B', Panel::fileSize(0));
        self::assertSame('1023 B', Panel::fileSize(1023));
        self::assertSame('1,0 KB', Panel::fileSize(1024));
        self::assertSame('20,0 MB', Panel::fileSize(20971520));
    }

    public function testClientAcceptListMatchesTheServer(): void
    {
        $view = $this->file('container/erp/connect/v1/pages/documents/virtual-disk.php');
        preg_match("/\\\$accept = '([^']+)'/", $view, $m);
        $client = explode(',', str_replace('.', '', $m[1] ?? ''));
        $server = array_merge(...array_values(\Source\Services\Erp\VirtualDisk::ALLOWED));
        sort($client);
        $server = array_values(array_unique($server));
        sort($server);
        self::assertSame($server, $client, 'o aviso do navegador usa as mesmas extensões do servidor');
    }

    public function testWritesOnlyForManagers(): void
    {
        $view = $this->file('container/erp/connect/v1/pages/documents/virtual-disk.php');
        self::assertMatchesRegularExpression('/<\?php if \(\$canManageFiles\): \?>\s*<button type="button" class="erp-btn erp-btn--primary" data-disk-upload-open>/', $view);
        self::assertMatchesRegularExpression('/<\?php if \(\$canManageFiles\): \?>\s*<dialog class="erp-modal erp-modal--wide" id="disk-upload"/', $view);
        self::assertMatchesRegularExpression('/<\?php if \(\$canManageFiles\): \?>\s*<button type="button" class="erp-icon-button" data-disk-audience=/', $view);
        self::assertStringContainsString('csrf_input()', $view);
        $panel = $this->file('source/Controllers/Erp/Connect/OperationScreens.php');
        self::assertStringContainsString("!Access::can('erp.documents.view', \$user)", $panel);
        self::assertStringContainsString("Access::can('erp.documents.manage', \$user)", $panel);
    }

    public function testJavascriptCallsEveryEndpointInSourceAndBundle(): void
    {
        foreach (['assets/js/erp.js', 'assets/erp.min.js'] as $file) {
            $js = $this->file('container/erp/connect/v1/' . $file);
            foreach (['[data-erp-virtual-disk]', 'FormData', "'X-CSRF-Token'", "'DELETE'", 'data-max-bytes', "'/audience'", "'visible_to'", '[data-disk-audience-all]', '[data-disk-upload-open]'] as $needle) {
                self::assertStringContainsString($needle, $js, "$file: $needle");
            }
        }
    }

    /** ADR 0765/0782: ações só com ícone, sempre com aria-label (vira a dica ao passar o mouse). */
    public function testIconOnlyActionsHaveLabels(): void
    {
        $view = $this->file('container/erp/connect/v1/pages/documents/virtual-disk.php');
        foreach (['aria-label="Baixar: ', 'aria-label="Quem vê no app: ', 'aria-label="Excluir: '] as $label) {
            self::assertStringContainsString($label, $view);
        }
        self::assertStringNotContainsString('>Mostrar<', $view);
        self::assertStringContainsString('role="switch" name="visible_to"', $view);
        self::assertStringContainsString('VirtualDisk::SCREEN_FOLDERS', $view);
    }
}

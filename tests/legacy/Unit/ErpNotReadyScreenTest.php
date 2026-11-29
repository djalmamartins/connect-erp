<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\Panel;

/**
 * Tela sem função pronta não mostra o modelo com dados inventados quando há banco (ADR 0717): mostra o que falta.
 */
final class ErpNotReadyScreenTest extends TestCase
{
    public function testKnownPagesExplainWhatIsMissingAndWhereToGo(): void
    {
        $catalog = require dirname(__DIR__, 3) . '/container/erp/connect/v1/components/layout/catalog.php';
        foreach (Panel::NOT_READY as $id => [$reason, $link]) {
            self::assertArrayHasKey($id, $catalog['pages'], "{$id} precisa existir no catálogo.");
            self::assertGreaterThan(40, mb_strlen($reason), "{$id} precisa explicar o que falta.");
            if ($link !== null) {
                $routes = array_column($catalog['pages'], 'route');
                self::assertContains($link['route'], $routes, "O atalho de {$id} precisa levar a uma tela que existe.");
            }
        }
        self::assertSame(Panel::NOT_READY['AP-031'][0], Panel::notReady('AP-031')['notReadyReason']);
        self::assertNull(Panel::notReady('AP-999')['notReadyLink'], 'Tela sem motivo próprio usa o texto padrão, sem atalho.');
    }

    public function testTemplateHasNoDemoData(): void
    {
        $view = (string)file_get_contents(dirname(__DIR__, 3) . '/container/erp/connect/v1/pages/system/not-ready.php');
        self::assertStringContainsString('Esta tela ainda não funciona', $view);
        self::assertStringNotContainsString('DemoData', $view);
        self::assertStringNotContainsString('demonstração', $view);
    }
}

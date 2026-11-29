<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;

/**
 * Versão do ERP no canto inferior direito da tela (ADR 0715; pedido do Djalma em 29/11/2026).
 */
final class ErpVersionTest extends TestCase
{
    public function testCodeVersionIsSemanticAndStartsAtOneZeroZero(): void
    {
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', VERSION_ERP);
        self::assertTrue(version_compare(VERSION_ERP, '1.0.0', '>='));
    }

    public function testPicksTheHigherValidVersion(): void
    {
        self::assertSame('1.0.0', erp_version_pick(null, '1.0.0'));
        self::assertSame('1.0.0', erp_version_pick('ALFA', '1.0.0'));
        self::assertSame('1.0.0', erp_version_pick('0.9.0', '1.0.0'));
        self::assertSame('1.1.0', erp_version_pick('1.1.0', '1.0.0'));
        self::assertSame('1.10.0', erp_version_pick('1.10.0', '1.9.3'));
        self::assertSame('1.1.1', erp_version_pick(' 1.1.1 ', '1.1.0'));
        self::assertSame('1.0.0', erp_version_pick('', 'ALFA'));
    }

    public function testLayoutShowsVersionOutsidePrint(): void
    {
        $root = dirname(__DIR__, 3);
        $layout = (string)file_get_contents($root . '/container/erp/connect/v1/default.php');
        self::assertStringContainsString('class="erp-version erp-no-print">Versão <?= htmlspecialchars(erp_version()', $layout);
        $css = (string)file_get_contents($root . '/container/erp/connect/v1/assets/css/erp.css');
        self::assertMatchesRegularExpression('/\.erp-version \{ position: fixed; right: \d+px; bottom: \d+px;[^}]*pointer-events: none;/', $css);
        self::assertStringContainsString('@media print { .erp-version { display: none !important; } }', $css);
    }
}

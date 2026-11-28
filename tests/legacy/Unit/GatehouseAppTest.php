<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\GatehouseApp;
use Source\Services\Erp\GatehouseAppAccess;
use Source\Services\Support\TicketService;

/** App Portaria (ADR 0696): regras puras de código, PIN, token, placa e prazo de guarda. Fluxo no MariaDB em Integration. */
final class GatehouseAppTest extends TestCase
{
    public function testActivationCodeIsReadableAndNormalized(): void
    {
        $code = GatehouseAppAccess::newCode();
        self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $code);
        self::assertSame(str_replace('-', '', $code), GatehouseAppAccess::normalizeCode(strtolower(' ' . $code . ' ')));
        self::assertSame('ABCDEF23', GatehouseAppAccess::normalizeCode('abcd ef23'));
        self::assertNull(GatehouseAppAccess::normalizeCode('ABCD-EF2'), 'curto');
        self::assertNull(GatehouseAppAccess::normalizeCode('ABCD-EF10'), '0 e 1 não existem no código');
        self::assertNull(GatehouseAppAccess::normalizeCode(12345678));
    }

    public function testPinRules(): void
    {
        self::assertNull(GatehouseAppAccess::pinProblem('4827'));
        self::assertNull(GatehouseAppAccess::pinProblem('0590'));
        foreach (['1111', '0000', '1234', '6789', '9876', '3210'] as $easy) {
            self::assertNotNull(GatehouseAppAccess::pinProblem($easy), $easy);
        }
        foreach (['123', '12345', 'abcd', 4827, null] as $bad) {
            self::assertSame('O PIN tem 4 números.', GatehouseAppAccess::pinProblem($bad));
        }
    }

    public function testBearerTokensAreKeptApart(): void
    {
        $device = 'gdv_' . str_repeat('ab', 32);
        $shift = 'gsh_' . str_repeat('cd', 32);
        self::assertSame($device, GatehouseAppAccess::bearer('Bearer ' . $device, 'gdv_'));
        self::assertSame($device, GatehouseAppAccess::bearer('bearer GDV_' . strtoupper(substr($device, 4)), 'gdv_'), 'Maiúsculas viram minúsculas.');
        self::assertNull(GatehouseAppAccess::bearer('Bearer ' . $device, 'gsh_'));
        self::assertSame($shift, GatehouseAppAccess::bearer("Bearer  {$shift} ", 'gsh_'));
        self::assertNull(GatehouseAppAccess::bearer('Bearer ctk_' . str_repeat('a', 64), 'gsh_'), 'Token do Talk não vale aqui.');
        self::assertNull(GatehouseAppAccess::bearer(null, 'gdv_'));
    }

    public function testNameAndPlate(): void
    {
        self::assertSame('Carlos Souza', GatehouseAppAccess::cleanName("  Carlos \n <b>Souza</b> "));
        $this->expectException(InvalidArgumentException::class);
        GatehouseAppAccess::cleanName('C');
    }

    public function testPlatesAndText(): void
    {
        self::assertSame('ABC1D23', GatehouseApp::plate('abc-1d23'));
        self::assertSame('ABC1234', GatehouseApp::plate('ABC 1234'));
        self::assertNull(GatehouseApp::plate(''));
        self::assertNull(GatehouseApp::text("  \n ", 10));
        self::assertSame('Marina', GatehouseApp::text('<i>Marina</i>', 160));
        $this->expectException(InvalidArgumentException::class);
        GatehouseApp::plate('AB12345');
    }

    public function testRetentionAndWaitingDays(): void
    {
        self::assertSame('2025-11-28', GatehouseApp::retentionCutoff('2026-11-28'));
        self::assertSame(4, GatehouseApp::waitingDays('2026-11-24', '2026-11-28'));
        self::assertSame(0, GatehouseApp::waitingDays('2026-11-29', '2026-11-28'));
    }

    public function testPortariaIsATicketOrigin(): void
    {
        self::assertContains('portaria', TicketService::ORIGINS);
        self::assertSame('App Portaria', TicketService::ORIGIN_LABELS['portaria']);
    }
}

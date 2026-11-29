<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\Panel;
use Source\Services\Erp\FinancialDashboard;
use Source\Services\Erp\OperationalDashboard;

/** ADR 0715: o painel só mostra contagens e links das telas que o papel abre; ação técnica não aparece crua. */
final class DashboardPermissionCardsTest extends TestCase
{
    public function testCardsWithoutPermissionAreRemoved(): void
    {
        $cards = ['occurrences_open' => 6, 'deliveries_waiting' => 2, 'reservations_pending' => 1, 'receivables_overdue_cents' => 100, 'payables_week_cents' => 0];
        $financeiro = OperationalDashboard::withoutForbidden($cards, static fn (string $p): bool => false);
        self::assertSame(['receivables_overdue_cents' => 100, 'payables_week_cents' => 0], $financeiro);
        self::assertSame(['receivables_overdue', 'payables_week'], array_column(Panel::visibleKpis($financeiro), 'key'));
        $operador = OperationalDashboard::withoutForbidden($cards, static fn (string $p): bool => $p === 'erp.occurrences.view');
        self::assertArrayHasKey('occurrences_open', $operador);
        self::assertArrayNotHasKey('deliveries_waiting', $operador);
    }

    public function testUnknownActionIsNotShownRaw(): void
    {
        self::assertSame('Ocorrência atualizada', FinancialDashboard::activityTitle('erp_occurrences', 'ticket_follow'));
        self::assertStringNotContainsString('_', FinancialDashboard::activityTitle('erp_occurrences', 'close_stale'));
    }

    public function testMenuHidesScreenThatNeedsASecondPermission(): void
    {
        $operador = static fn (string $p): bool => $p === 'erp.announcements.view';
        self::assertTrue(Panel::menuAllows('AP-111', $operador));
        self::assertFalse(Panel::menuAllows('AP-137', $operador), 'Aviso de cobrança pede também erp.agreements.view.');
        self::assertFalse(Panel::menuAllows('AP-099', static fn (string $p): bool => $p === 'erp.notifications.view'), 'Boletos enviados pede também a cobrança bancária.');
        self::assertTrue(Panel::menuAllows('AP-137', static fn (string $p): bool => in_array($p, ['erp.announcements.view', 'erp.agreements.view'], true)));
    }
}

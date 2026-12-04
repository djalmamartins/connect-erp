<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\RecurringEntries;
use Source\Services\Erp\Registry\Definitions;
use Source\Services\Erp\Registry\RegistryService;
use Source\Support\TeamMembers;

/** Correções do teste do manual (ADR 0745, 01/12/2026): regras puras. */
final class ManualTestFixesTest extends TestCase
{
    public function testIsoDateAcceptsOnlyRealDates(): void
    {
        self::assertSame('2026-12-01', RegistryService::isoDate('2026-12-01'));
        self::assertNull(RegistryService::isoDate('2026-02-30'));
        self::assertNull(RegistryService::isoDate('01/12/2026'));
        self::assertNull(RegistryService::isoDate("2026-12-01' OR 1=1"));
        self::assertNull(RegistryService::isoDate(null));
        self::assertNull(RegistryService::isoDate(['2026-12-01']));
    }

    public function testUpcomingCompetencesMatchDailyRoutine(): void
    {
        self::assertSame(['2026-12'], RecurringEntries::upcomingCompetences(new \DateTimeImmutable('2026-12-01')));
        self::assertSame(['2026-12', '2027-01'], RecurringEntries::upcomingCompetences(new \DateTimeImmutable('2026-12-20')));
    }

    public function testTeamMembersSqlIncludesStaffRoleAndRejectsBadAlias(): void
    {
        $sql = TeamMembers::sql('u');
        self::assertStringContainsString('u.level >= 5', $sql);
        self::assertStringContainsString("'erp.access'", $sql);
        $this->expectException(InvalidArgumentException::class);
        TeamMembers::sql('u; DROP TABLE users');
    }

    public function testFinanceListsHaveDueDateFilter(): void
    {
        $withFilter = array_filter(Definitions::all(), static fn (array $d): bool => isset($d['date_filter']));
        self::assertNotEmpty($withFilter);
        foreach ($withFilter as $definition) {
            self::assertSame('due_on', $definition['date_filter']['field']);
        }
    }

    public function testEntriesHavePaidFilter(): void
    {
        $flag = Definitions::get('entries')['flag_filter'] ?? null;
        self::assertSame('paid_on', $flag['field'] ?? null);
        self::assertSame('pagamento', $flag['param']);
        self::assertSame(['pagas' => ['Pagas', 'filled'], 'em-aberto' => ['Em aberto', 'empty']], $flag['options']);
    }
}

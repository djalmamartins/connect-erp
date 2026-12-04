<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MyDayMaintenances;

/** Manutenções agendadas no Meu Dia de toda a equipe (ADR 0750): a linha de cada manutenção e o resumo da semana. */
final class MyDayMaintenancesRulesTest extends TestCase
{
    private function row(string $planned, string $status, string $frequency = 'mensal', ?string $supplier = 'Elevadores Minas Ltda'): array
    {
        return ['id' => 7, 'condominium_id' => 3, 'condominium' => 'Edifício Serra do Curral', 'service' => 'Revisão do elevador',
            'supplier' => $supplier, 'planned_on' => $planned, 'frequency' => $frequency, 'status' => $status];
    }

    public function testScheduledInTheFutureIsOpenAndNotLate(): void
    {
        $m = MyDayMaintenances::present($this->row('2026-12-07', 'active'), new DateTimeImmutable('2026-12-04'));
        self::assertSame(['2026-12-07', 'Agendada', 'Mensal', false, false, 0], [$m['planned_on'], $m['status_label'], $m['frequency_label'], $m['done'], $m['overdue'], $m['days_late']]);
        self::assertSame('/operacional/manutencoes/7', $m['link']);
        self::assertSame('Elevadores Minas Ltda', $m['supplier']);
    }

    public function testPastAndOpenIsLateButDoneNever(): void
    {
        $today = new DateTimeImmutable('2026-12-04');
        $late = MyDayMaintenances::present($this->row('2026-11-30', 'running'), $today);
        self::assertSame([true, 4, 'Em execução'], [$late['overdue'], $late['days_late'], $late['status_label']]);
        $done = MyDayMaintenances::present($this->row('2026-11-30', 'done'), $today);
        self::assertSame([true, false, 0], [$done['done'], $done['overdue'], $done['days_late']]);
        $todayItem = MyDayMaintenances::present($this->row('2026-12-04', 'active', 'unica', ''), $today);
        self::assertSame([false, 'Única', null], [$todayItem['overdue'], $todayItem['frequency_label'], $todayItem['supplier']], 'no dia não está atrasada');
    }

    public function testWeekSummary(): void
    {
        $today = new DateTimeImmutable('2026-12-04');
        $items = [
            MyDayMaintenances::present($this->row('2026-12-01', 'active'), $today),
            MyDayMaintenances::present($this->row('2026-12-02', 'done'), $today),
            MyDayMaintenances::present($this->row('2026-12-05', 'active'), $today),
        ];
        self::assertSame(['count' => 3, 'open' => 2, 'overdue' => 1], MyDayMaintenances::summary($items));
        self::assertSame(['count' => 0, 'open' => 0, 'overdue' => 0], MyDayMaintenances::summary([]));
    }
}

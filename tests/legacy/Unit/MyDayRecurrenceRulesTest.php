<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MyDayRecurrence;
use Source\Services\Erp\VisitCycle;

/** Regras puras das tarefas que se repetem e das visitas da quinzena (ADR 0689). */
final class MyDayRecurrenceRulesTest extends TestCase
{
    private static function d(string $ymd): DateTimeImmutable
    {
        return new DateTimeImmutable($ymd);
    }

    public function testMonthlyOnThe28thEnteringEveryMonth(): void
    {
        self::assertSame(['2026-11-28', '2026-12-28', '2027-01-28', '2027-02-28'],
            MyDayRecurrence::dates('monthly', self::d('2026-11-28'), 28, self::d('2026-11-01'), self::d('2027-03-27')));
    }

    public function testMonthlyOn31FallsOnTheLastDayOfShorterMonths(): void
    {
        self::assertSame(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30'],
            MyDayRecurrence::dates('monthly', self::d('2027-01-31'), 31, self::d('2027-01-01'), self::d('2027-04-30')));
        self::assertSame(['2028-02-29'], MyDayRecurrence::dates('monthly', self::d('2027-01-31'), 31, self::d('2028-02-01'), self::d('2028-02-29')), 'ano bissexto');
    }

    public function testDailyWeekdaysWeeklyAndEveryTwoWeeks(): void
    {
        $start = self::d('2026-11-27'); // sexta-feira
        self::assertCount(5, MyDayRecurrence::dates('daily', $start, null, $start, self::d('2026-12-01')));
        self::assertSame(['2026-11-27', '2026-11-30', '2026-12-01'], MyDayRecurrence::dates('weekdays', $start, null, $start, self::d('2026-12-01')), 'sábado e domingo ficam fora');
        self::assertSame(['2026-11-27', '2026-12-04', '2026-12-11'], MyDayRecurrence::dates('weekly', $start, null, $start, self::d('2026-12-11')));
        self::assertSame(['2026-11-27', '2026-12-11', '2026-12-25'], MyDayRecurrence::dates('biweekly', $start, null, $start, self::d('2026-12-31')));
        self::assertSame(['2026-12-11'], MyDayRecurrence::dates('biweekly', $start, null, self::d('2026-12-05'), self::d('2026-12-20')), 'conta a partir do primeiro dia, não do início da busca');
    }

    public function testEvery15And30DaysCountFromTheStartDay(): void
    {
        $start = self::d('2026-11-20');
        self::assertSame(['2026-11-20', '2026-12-05', '2026-12-20', '2027-01-04'],
            MyDayRecurrence::dates('every_15_days', $start, null, $start, self::d('2027-01-10')), 'início dia 20, próxima dia 5 (ADR 0701)');
        self::assertSame(['2026-11-20', '2026-12-20', '2027-01-19'], MyDayRecurrence::dates('every_30_days', $start, null, $start, self::d('2027-01-31')));
        self::assertSame(['2026-12-20'], MyDayRecurrence::dates('every_15_days', $start, null, self::d('2026-12-06'), self::d('2026-12-31'), self::d('2026-12-31')),
            'continua contando do dia de início, não do início da busca');
        self::assertSame(['De 15 em 15 dias', 'De 30 em 30 dias'], [MyDayRecurrence::label('every_15_days', $start), MyDayRecurrence::label('every_30_days', $start)]);
    }

    public function testOnlyTheSimpleChoicesForNewTasks(): void
    {
        self::assertSame(['daily', 'every_15_days', 'every_30_days'], array_keys(MyDayRecurrence::FREQUENCIES));
        foreach (array_keys(MyDayRecurrence::LEGACY_FREQUENCIES) as $old) {
            self::assertArrayHasKey('repeat', MyDayRecurrence::parse(['repeat' => $old], self::d('2026-11-28'))[1], $old . ' não se escolhe mais');
        }
    }

    public function testNeverBeforeTheFirstDayNorAfterTheEnd(): void
    {
        self::assertSame(['2026-12-01', '2026-12-02'], MyDayRecurrence::dates('daily', self::d('2026-12-01'), null, self::d('2026-11-20'), self::d('2026-12-10'), self::d('2026-12-02')));
        self::assertSame([], MyDayRecurrence::dates('daily', self::d('2026-12-01'), null, self::d('2026-12-05'), self::d('2026-12-10'), self::d('2026-12-02')));
        self::assertSame([], MyDayRecurrence::dates('unknown', self::d('2026-12-01'), null, self::d('2026-12-01'), self::d('2026-12-10')));
    }

    public function testLabelsInPlainWords(): void
    {
        self::assertSame('Todo dia 28 do mês', MyDayRecurrence::label('monthly', self::d('2026-11-28'), 28));
        self::assertSame('Toda sexta-feira', MyDayRecurrence::label('weekly', self::d('2026-11-27')));
        self::assertSame('Todo sábado', MyDayRecurrence::label('weekly', self::d('2026-11-28')));
        self::assertSame('De segunda a sexta', MyDayRecurrence::label('weekdays', self::d('2026-11-28')));
        self::assertSame('Sexta-feira sim, sexta-feira não', MyDayRecurrence::label('biweekly', self::d('2026-11-27')));
    }

    public function testParseRepeatInput(): void
    {
        self::assertSame([null, []], MyDayRecurrence::parse([], self::d('2026-11-28')));
        self::assertSame([null, []], MyDayRecurrence::parse(['repeat' => 'none'], self::d('2026-11-28')));
        self::assertSame([['frequency' => 'every_15_days', 'until' => null], []], MyDayRecurrence::parse(['repeat' => 'every_15_days'], self::d('2026-11-28')));
        self::assertSame([['frequency' => 'daily', 'until' => '2026-12-31'], []], MyDayRecurrence::parse(['repeat' => 'daily', 'repeat_until' => '2026-12-31'], self::d('2026-11-28')));
        self::assertArrayHasKey('repeat', MyDayRecurrence::parse(['repeat' => 'hourly'], self::d('2026-11-28'))[1]);
        self::assertArrayHasKey('repeat_until', MyDayRecurrence::parse(['repeat' => 'daily', 'repeat_until' => '2026-11-01'], self::d('2026-11-28'))[1]);
        self::assertArrayHasKey('repeat_until', MyDayRecurrence::parse(['repeat' => 'daily', 'repeat_until' => '31/12/2026'], self::d('2026-11-28'))[1]);
    }

    public function testFortnightIsTheCalendarHalfOfTheMonth(): void
    {
        $first = VisitCycle::period(self::d('2026-11-03'));
        self::assertSame(['2026-11-1', '2026-11-01', '2026-11-15'], [$first['key'], $first['start'], $first['end']]);
        self::assertSame('1ª quinzena de novembro de 2026 (01/11 a 15/11)', $first['label']);
        self::assertSame(['2026-10-2', '2026-11-2'], [$first['previous'], $first['next']]);
        $second = VisitCycle::period(self::d('2027-02-16'));
        self::assertSame(['2027-02-2', '2027-02-16', '2027-02-28', '2027-03-1'], [$second['key'], $second['start'], $second['end'], $second['next']]);
        self::assertSame('2026-12-2', VisitCycle::period(self::d('2027-01-10'))['previous']);
        self::assertSame('2026-11-16', VisitCycle::fromKey('2026-11-2')?->format('Y-m-d'));
        self::assertNull(VisitCycle::fromKey('2026-13-1'));
        self::assertNull(VisitCycle::fromKey('2026-11-3'));
    }

    public function testBusinessDaysSkipWeekendsAndNationalHolidays(): void
    {
        // 16 a 30/11/2026: 20/11 (Consciência Negra) é feriado nacional.
        self::assertSame(['2026-11-16', '2026-11-17', '2026-11-18', '2026-11-19', '2026-11-23', '2026-11-24', '2026-11-25', '2026-11-26', '2026-11-27', '2026-11-30'],
            VisitCycle::businessDays(self::d('2026-11-16'), self::d('2026-11-30')));
    }

    public function testSlotsSpreadVisitsAndGrowWhenTheyDoNotFit(): void
    {
        $slots = VisitCycle::slots(4, ['2026-11-30', '2026-12-01'], 3, '09:00', 60);
        self::assertSame([
            ['date' => '2026-11-30', 'start' => '09:00', 'end' => '10:00'],
            ['date' => '2026-11-30', 'start' => '10:30', 'end' => '11:30'],
            ['date' => '2026-11-30', 'start' => '12:00', 'end' => '13:00'],
            ['date' => '2026-12-01', 'start' => '09:00', 'end' => '10:00'],
        ], $slots);
        $tight = VisitCycle::slots(5, ['2026-11-30'], 2, '14:00', 60);
        self::assertCount(5, $tight, 'um dia só: todas no mesmo dia');
        self::assertSame('2026-11-30', $tight[4]['date']);
        self::assertSame([], VisitCycle::slots(3, [], 3, '09:00', 60));
    }
}

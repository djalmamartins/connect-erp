<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MyDayBills;
use Source\Services\Erp\MyDayRecurrence;
use Source\Services\Erp\WeekendShift;

/**
 * Fim de semana e feriado no Meu Dia (ADR 0771): tarefa vai para o dia útil anterior (sexta), conta para o seguinte
 * (segunda), guia de imposto para o anterior; "Todo dia" pula o fim de semana. Dezembro de 2026: 11 é sexta, 12 sábado,
 * 13 domingo, 14 segunda; 25 (Natal) é sexta.
 */
final class MyDayWeekendShiftTest extends TestCase
{
    public function testTaskOnSaturdayOrSundayGoesToFriday(): void
    {
        self::assertSame('2026-12-11', WeekendShift::taskDay('2026-12-12'));
        self::assertSame('2026-12-11', WeekendShift::taskDay('2026-12-13'));
        self::assertSame('2026-12-14', WeekendShift::taskDay('2026-12-14'), 'dia útil fica onde está');
    }

    public function testHolidaysCountTooNationalAndLocal(): void
    {
        self::assertSame('2026-12-24', WeekendShift::taskDay('2026-12-25'), 'Natal na sexta: quinta');
        self::assertSame('2026-12-24', WeekendShift::taskDay('2026-12-27'), 'domingo depois do Natal: quinta');
        self::assertSame('2026-12-28', WeekendShift::billDay('2026-12-25', null), 'conta do Natal: segunda');
        self::assertSame('2026-12-07', WeekendShift::taskDay('2026-12-08', ['2026-12-08']), 'feriado municipal na terça: segunda');
        self::assertSame('2026-12-09', WeekendShift::billDay('2026-12-08', 'boleto', ['2026-12-08']));
    }

    public function testBillOnWeekendGoesToMondayAndTaxGuideToFriday(): void
    {
        self::assertSame('2026-12-14', WeekendShift::billDay('2026-12-12', null));
        self::assertSame('2026-12-14', WeekendShift::billDay('2026-12-13', 'boleto'));
        self::assertSame('2026-12-11', WeekendShift::billDay('2026-12-13', 'guia'), 'guia de imposto antecipa (lei)');
        self::assertSame('2026-12-10', WeekendShift::billDay('2026-12-10', null));
    }

    public function testPushForwardIsTheNextBusinessDayAfterTheOriginal(): void
    {
        self::assertSame('2026-12-14', WeekendShift::nextBusinessDay('2026-12-12'));
        self::assertSame('2026-12-14', WeekendShift::nextBusinessDay('2026-12-13'));
        self::assertSame('2026-12-28', WeekendShift::nextBusinessDay('2026-12-26'), 'sábado depois do Natal: segunda 28');
        self::assertSame('2026-12-15', WeekendShift::nextBusinessDay('2026-12-12', ['2026-12-14']), 'segunda feriado local: terça');
    }

    public function testMarksShowTheOriginalDay(): void
    {
        self::assertSame(['shifted_from' => '2026-12-12', 'shift_label' => 'Era sáb 12/12'], WeekendShift::marks('2026-12-12', '2026-12-11'));
        self::assertSame(['shifted_from' => null, 'shift_label' => null], WeekendShift::marks('2026-12-11', '2026-12-11'));
        self::assertSame(['shifted_from' => null, 'shift_label' => null], WeekendShift::marks(null, '2026-12-11'));
    }

    public function testBillRowKeepsTheRecordedDueDate(): void
    {
        $row = MyDayBills::shifted(['due_on' => '2026-12-12', 'payment_method' => 'pix'], 'due_on');
        self::assertSame('2026-12-14', $row['due_on']);
        self::assertSame('2026-12-12', $row['original_due_on']);
        $guia = MyDayBills::shifted(['due_date' => '2026-12-20', 'payment_method' => 'guia'], 'due_date');
        self::assertSame('2026-12-18', $guia['due_date'], 'FGTS do dia 20 no domingo: sexta 18');
    }

    public function testRecurrenceEveryDaySkipsWeekendOthersMoveToFriday(): void
    {
        $days = ['2026-12-11', '2026-12-12', '2026-12-13', '2026-12-14'];
        self::assertSame(['2026-12-11' => '2026-12-11', '2026-12-14' => '2026-12-14'], MyDayRecurrence::businessDays('daily', $days, [], '2026-12-01'));
        self::assertSame(['2026-12-28' => '2026-12-28'], MyDayRecurrence::businessDays('every_30_days', ['2026-12-28'], [], '2026-12-01'));
        self::assertSame(['2027-02-28' => '2027-02-26'], MyDayRecurrence::businessDays('every_30_days', ['2027-02-28'], [], '2026-12-01'), 'dia 28 no domingo: sexta 26');
        self::assertSame(['2026-12-12' => '2026-12-12'], MyDayRecurrence::businessDays('every_15_days', ['2026-12-12'], [], '2026-12-12'),
            'a sexta já passou: fica no dia previsto');
    }
}

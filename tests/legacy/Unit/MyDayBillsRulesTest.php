<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MyDayAlerts;
use Source\Services\Erp\MyDayBills;
use Source\Services\Erp\RecurringEntries;

/** Contas da semana no Meu Dia (ADR 0706): vencimento do lançamento fixo, aviso de valor e o texto de segunda. */
final class MyDayBillsRulesTest extends TestCase
{
    public function testDueDayWithoutPaymentMethodKeepsTheOldBehaviour(): void
    {
        self::assertSame('2026-12-05', RecurringEntries::dueOnFor('2026-12', 5, null, null), 'sábado, mas modelo antigo não muda');
        self::assertSame('2026-12-05', RecurringEntries::dueOnFor('2026-12', 5, 'day', ''));
    }

    public function testWeekendAndHolidayMoveTaxBackAndOtherBillsForward(): void
    {
        // 05/12/2026 é sábado; 20/12/2026 é domingo; 15/11/2026 é domingo e feriado; 20/11/2026 é feriado (sexta).
        self::assertSame('2026-12-04', RecurringEntries::dueOnFor('2026-12', 5, 'day', 'guia'), 'guia de imposto vem para o dia útil anterior');
        self::assertSame('2026-12-07', RecurringEntries::dueOnFor('2026-12', 5, 'day', 'boleto'), 'boleto vai para o dia útil seguinte');
        self::assertSame('2026-12-18', RecurringEntries::dueOnFor('2026-12', 20, 'day', 'guia'));
        self::assertSame('2026-12-21', RecurringEntries::dueOnFor('2026-12', 20, 'day', 'debito_automatico'));
        self::assertSame('2026-11-19', RecurringEntries::dueOnFor('2026-11', 20, 'day', 'guia'), 'Consciência Negra');
        self::assertSame('2026-11-16', RecurringEntries::dueOnFor('2026-11', 15, 'day', 'pix'));
        self::assertSame('2026-12-01', RecurringEntries::dueOnFor('2026-12', 1, 'day', 'boleto'), 'dia útil fica onde está');
    }

    public function testBusinessDayRuleCountsNationalAndLocalHolidays(): void
    {
        // Dezembro/2026: 1 (ter), 2, 3, 4, 7 → 5º dia útil = 07/12. Em Belo Horizonte, 08/12 é feriado municipal.
        self::assertSame('2026-12-07', RecurringEntries::dueOnFor('2026-12', 5, 'business_day', 'transferencia'));
        self::assertSame('2026-12-08', RecurringEntries::dueOnFor('2026-12', 6, 'business_day', null));
        self::assertSame('2026-12-09', RecurringEntries::dueOnFor('2026-12', 6, 'business_day', null, ['2026-12-08']));
        // Novembro/2026: 02/11 é feriado (Finados) → 3, 4, 5, 6, 9 = 5º dia útil.
        self::assertSame('2026-11-09', RecurringEntries::dueOnFor('2026-11', 5, 'business_day', null));
    }

    public function testSalaryCountsSaturdayAndPaysOnTheBankDayBefore(): void
    {
        // ADR 0746 (escolha do Djalma, 02/12/2026): dez/2026 começa na terça; com o sábado, 1, 2, 3, 4, 5 → sábado 05/12,
        // e a conta vem para sexta 04/12. Modelo que não é salário continua de segunda a sexta (07/12).
        self::assertSame('2026-12-04', RecurringEntries::dueOnFor('2026-12', 5, 'business_day', 'transferencia', [], true));
        self::assertSame('2026-12-07', RecurringEntries::dueOnFor('2026-12', 5, 'business_day', 'transferencia', [], false));
        // Jan/2027: 1º é feriado; 2 (sáb), 4, 5, 6, 7 → quinta 07/01, dia de banco: fica.
        self::assertSame('2027-01-07', RecurringEntries::salaryBusinessDay('2027-01', 5));
        // Fev/2027: 1 (seg) a 6 (sáb) → 5º = sexta 05/02. Com feriado local na sexta, o sábado 06/02 é o 5º e a conta vai para quinta.
        self::assertSame('2027-02-05', RecurringEntries::salaryBusinessDay('2027-02', 5));
        self::assertSame('2027-02-04', RecurringEntries::salaryBusinessDay('2027-02', 5, ['2027-02-05']));
        self::assertTrue(RecurringEntries::isSalary('Salários dos funcionários'));
        self::assertTrue(RecurringEntries::isSalary('Folha do zelador'));
        self::assertFalse(RecurringEntries::isSalary('FGTS dos funcionários (guia)'));
    }

    public function testInvalidBusinessDayIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurringEntries::dueOnFor('2026-12', 29, 'business_day', null);
    }

    public function testAboveAverageOnlyPastThirtyPercent(): void
    {
        self::assertNull(MyDayBills::aboveAverage(500000, []), 'sem histórico, sem aviso');
        self::assertNull(MyDayBills::aboveAverage(520000, [400000, 400000, 400000]), '30% exatos não avisam');
        self::assertSame(66, MyDayBills::aboveAverage(665000, [400000, 400000, 400000]));
        self::assertSame(38, MyDayBills::aboveAverage(665000, [482000, 0]), 'zero fica de fora da média');
        self::assertNull(MyDayBills::aboveAverage(300000, [482000]), 'abaixo da média não avisa');
    }

    public function testSummaryAndMondayMessage(): void
    {
        $bill = static fn (int $cents, ?string $paid, bool $auto, bool $failed = false): array => ['amount_cents' => $cents, 'paid_on' => $paid, 'automatic' => $auto, 'debit_failed' => $failed];
        self::assertSame(['count' => 3, 'open' => 2, 'total_cents' => 1150000, 'open_cents' => 1100000, 'automatic' => 2, 'failed' => 1],
            MyDayBills::summary([$bill(600000, null, true, true), $bill(500000, null, false), $bill(50000, '2026-11-30', true)]));
        self::assertSame('12 contas vencem esta semana (R$ 38.415,70, 4 em débito automático para conferir). Cada uma aparece no Meu Dia no dia do vencimento.',
            MyDayAlerts::weekMessage(12, 3841570, 4));
        self::assertSame('1 conta vence esta semana (R$ 189,90). Cada uma aparece no Meu Dia no dia do vencimento.', MyDayAlerts::weekMessage(1, 18990, 0));
    }

    public function testCompanyBillIsShownWithNegativeIdAndNoInlineAction(): void
    {
        $row = ['id' => 12, 'competence' => '2026-12', 'description' => 'Telefone e internet', 'amount_cents' => null, 'due_date' => '2026-12-05',
            'paid_on' => null, 'payment_method' => 'debito_automatico', 'bill_id' => 3];
        $bill = MyDayBills::presentCompany($row, new \DateTimeImmutable('2026-12-07'));
        self::assertSame(-12, $bill['id']);
        self::assertSame('company', $bill['source']);
        self::assertSame(MyDayBills::COMPANY, $bill['condominium']);
        self::assertTrue($bill['amount_pending']);
        self::assertSame(0, $bill['amount_cents']);
        self::assertFalse($bill['automatic'], 'baixa da Connect é em Minha empresa');
        self::assertSame('Débito automático', $bill['payment_label']);
        self::assertSame(['overdue', 2, true], [$bill['status'], $bill['days_late'], $bill['recurring']]);
        self::assertSame('/minha-empresa/lancamentos?competencia=2026-12&tipo=saidas', $bill['link']);
        $paid = MyDayBills::presentCompany(['amount_cents' => 9900, 'paid_on' => '2026-12-04', 'bill_id' => null] + $row, new \DateTimeImmutable('2026-12-07'));
        self::assertSame(['paid', 0, false, false], [$paid['status'], $paid['days_late'], $paid['amount_pending'], $paid['recurring']]);
    }
}

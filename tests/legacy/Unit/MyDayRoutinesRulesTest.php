<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MyDayRoutines;

/** Rotinas automáticas do Meu Dia por papel (ADR 0758): o calendário do mês, os marcos de atraso e quem vê o quê. */
final class MyDayRoutinesRulesTest extends TestCase
{
    private const DAYS = ['readings_day' => 28, 'invoices_day' => 28, 'advance_day' => 0, 'due_day' => 10];

    public function testDecemberCalendarWithTheDefaultDays(): void
    {
        $c = MyDayRoutines::monthCalendar('2026-12', self::DAYS);
        self::assertSame(['2026-12-02', '2026-12-07'], [$c['payroll_salary']['starts_on'], $c['payroll_salary']['due_on']], 'salário no 5º dia útil, aparece 3 dias úteis antes');
        self::assertSame(['2026-12-15', '2026-12-18'], [$c['payroll_taxes']['starts_on'], $c['payroll_taxes']['due_on']], 'dia 20 é domingo: FGTS e INSS antecipam para sexta');
        self::assertSame(['2026-12-01', '2026-12-07'], [$c['accountability']['starts_on'], $c['accountability']['due_on']], 'do 1º ao 5º dia útil');
        self::assertSame('2026-12-11', $c['settlements']['due_on'], 'conferir as baixas no dia útil seguinte ao vencimento');
        self::assertSame(['2026-12-28', '2026-12-30'], [$c['readings']['starts_on'], $c['readings']['due_on']]);
        self::assertSame(['2026-12-28', '2026-12-31'], [$c['invoices']['starts_on'], $c['invoices']['due_on']]);
        self::assertArrayNotHasKey('payroll_advance', $c, 'sem adiantamento quando o dia é 0');
        self::assertSame('2026-12', $c['invoices']['period']);
    }

    public function testDaysChangePerCondominiumAndLocalHolidaysCount(): void
    {
        $c = MyDayRoutines::monthCalendar('2027-02', ['readings_day' => 25, 'invoices_day' => 26, 'advance_day' => 20, 'due_day' => 5]);
        self::assertSame(['2027-02-25', '2027-02-27'], [$c['readings']['starts_on'], $c['readings']['due_on']]);
        self::assertSame(['2027-02-26', '2027-02-28'], [$c['invoices']['starts_on'], $c['invoices']['due_on']], 'fevereiro termina no 28');
        self::assertSame('2027-02-19', $c['payroll_advance']['due_on'], 'adiantamento no dia 20 (sábado) antecipa para sexta');
        self::assertSame('2027-02-05', $c['accountability']['due_on'], 'Carnaval (8 e 9/02) vem depois do 5º dia útil');
        // Feriado da cidade (ex.: 8/12, Nossa Senhora da Conceição em BH) empurra o 5º dia útil.
        $bh = MyDayRoutines::monthCalendar('2026-12', self::DAYS, ['2026-12-08']);
        self::assertSame('2026-12-07', $bh['payroll_salary']['due_on'], 'o feriado depois do 5º dia útil não muda nada');
        $early = MyDayRoutines::monthCalendar('2026-12', self::DAYS, ['2026-12-03']);
        self::assertSame('2026-12-08', $early['payroll_salary']['due_on'], 'feriado antes empurra um dia');
    }

    public function testDelinquencyMilestonesAreTheSameOfTheResidentEmails(): void
    {
        self::assertSame([['date' => '2026-12-08', 'days' => 10], ['date' => '2026-12-13', 'days' => 15], ['date' => '2026-12-28', 'days' => 30]],
            MyDayRoutines::milestoneHits('2026-11-28', '2026-11-28', '2026-12-28'));
        self::assertSame([], MyDayRoutines::milestoneHits('2026-12-25', '2026-11-28', '2026-12-28'), 'ainda não fez 10 dias');
    }

    public function testWhoSeesWhat(): void
    {
        self::assertSame(['own' => ['financial'], 'follow' => [], 'late' => []], MyDayRoutines::areasFor('financial'));
        self::assertSame(['financial', 'operational', 'attendance'], MyDayRoutines::areasFor('admin_assistant')['own'], 'auxiliar: financeiro e operacional como dele');
        self::assertSame(['own' => ['administrative'], 'follow' => ['financial'], 'late' => ['operational', 'attendance']], MyDayRoutines::areasFor('manager'));
        self::assertSame(['administrative', 'system'], MyDayRoutines::areasFor('super_admin')['own']);
        self::assertSame(['financial', 'operational', 'attendance'], MyDayRoutines::areasFor('super_admin')['follow'], 'o administrador global vê tudo');
        self::assertSame(['own' => [], 'follow' => [], 'late' => []], MyDayRoutines::areasFor('user'), 'morador nada');
        self::assertSame(['own' => [], 'follow' => [], 'late' => []], MyDayRoutines::areasFor(null));
    }

    public function testPresentAndWhenItShows(): void
    {
        $today = new DateTimeImmutable('2026-12-28');
        $raw = ['routine' => 'payroll_salary', 'condominium_id' => 3, 'condominium' => 'Edifício Serra do Curral', 'period' => '2026-12', 'starts_on' => '2026-12-02', 'due_on' => '2026-12-07'];
        $own = MyDayRoutines::present($raw, $today, 'own');
        self::assertSame(['payroll_salary:3:2026-12', true, 21, true, 'Financeiro'], [$own['key'], $own['overdue'], $own['days_late'], $own['can_check'], $own['area_label']]);
        self::assertFalse(MyDayRoutines::showsOn($own, '2026-12-28', '2026-12-28'), 'a dela atrasada vai para o vermelho, não para a lista do dia');
        $follow = MyDayRoutines::present($raw, $today, 'follow');
        self::assertFalse($follow['can_check'], 'quem acompanha não marca Feito');
        self::assertTrue(MyDayRoutines::showsOn($follow, '2026-12-28', '2026-12-28'), 'quem acompanha vê no dia de hoje o que não foi feito');
        $done = MyDayRoutines::present($raw, $today, 'own', true);
        self::assertSame([false, false], [$done['overdue'], $done['can_check']]);
        $invoices = MyDayRoutines::present(['routine' => 'invoices', 'condominium_id' => 3, 'condominium' => 'X', 'period' => '2026-12', 'starts_on' => '2026-12-28', 'due_on' => '2026-12-31'], $today, 'own');
        self::assertTrue(MyDayRoutines::showsOn($invoices, '2026-12-30', '2026-12-28'));
        self::assertFalse(MyDayRoutines::showsOn($invoices, '2027-01-01', '2026-12-28'));
        $deliveries = MyDayRoutines::present(['routine' => 'deliveries', 'condominium_id' => 3, 'condominium' => 'X', 'period' => 'open', 'starts_on' => '2026-12-28', 'due_on' => '2026-12-28'], $today, 'own');
        self::assertSame([false, false], [$deliveries['manual'], $deliveries['can_check']], 'encomenda sai sozinha quando é retirada');
        self::assertSame(1, MyDayRoutines::summary([$own, $follow, $done])['follow']);
    }
}

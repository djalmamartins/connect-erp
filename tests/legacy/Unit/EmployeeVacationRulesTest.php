<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\EmployeeVacationRules as Rules;

/**
 * Regras puras das férias pela CLT (ADR 0809). Exemplos de Minas Gerais: porteiro do Edifício Serra do Curral (BH)
 * admitido em 02/03/2025.
 */
final class EmployeeVacationRulesTest extends TestCase
{
    private const HIRED = '2025-03-02';

    private static function part(int $days, string $start, int $sold = 0, int $absences = 0, string $kind = 'scheduled'): array
    {
        return ['kind' => $kind, 'days' => $days, 'sold_days' => $sold, 'absences' => $absences, 'starts_on' => $kind === 'previous' ? null : $start,
            'ends_on' => $kind === 'previous' ? null : Rules::endDate($start, $days)];
    }

    public function testEntitlementFollowsTheAbsencesTableOfArticle130(): void
    {
        self::assertSame([30, 30, 24, 24, 18, 18, 12, 12, 0], array_map([Rules::class, 'entitledDays'], [0, 5, 6, 14, 15, 23, 24, 32, 33]));
        self::assertSame(10, Rules::maxSoldDays(30));
        self::assertSame(8, Rules::maxSoldDays(24));
    }

    public function testPeriodsComeFromTheHiringDate(): void
    {
        self::assertSame(['number' => 1, 'accrual_start' => '2025-03-02', 'accrual_end' => '2026-03-01', 'concessive_end' => '2027-03-01'], Rules::period(self::HIRED, 0));
        self::assertSame('2026-03-02', Rules::period(self::HIRED, 1)['accrual_start']);
        self::assertCount(2, Rules::periods(self::HIRED, '2026-12-09'), 'o 2º período está em aquisição');
        self::assertCount(1, Rules::periods(self::HIRED, '2026-12-09', '2026-02-28'), 'desligado antes do 2º período');
        self::assertNull(Rules::periodStarting(self::HIRED, '2025-03-03'));
        self::assertSame('2026-01-31', Rules::endDate('2026-01-02', 30));
        self::assertSame('2026-12-02', Rules::noticeDeadline('2027-01-01'));
        self::assertSame('2026-12-30', Rules::paymentDeadline('2027-01-01'));
        self::assertSame('2027-01-31', Rules::latestStart('2027-03-01', 30));
    }

    public function testSituationGoesFromAcquiringToExpired(): void
    {
        $p = Rules::period(self::HIRED, 0);
        self::assertSame('acquiring', Rules::summarize($p, [], '2026-01-10')['situation']);
        self::assertSame('to_schedule', Rules::summarize($p, [], '2026-06-10')['situation']);
        // Último dia para começar 30 dias: 31/01/2027; 45 dias antes = 17/12/2026.
        self::assertSame('to_schedule', Rules::summarize($p, [], '2026-12-16')['situation']);
        self::assertSame('due_soon', Rules::summarize($p, [], '2026-12-17')['situation']);
        self::assertSame('expired', Rules::summarize($p, [], '2027-02-01')['situation']);
        $scheduled = Rules::summarize($p, [self::part(30, '2027-01-04')], '2026-12-17');
        self::assertSame(['scheduled', 0, 30], [$scheduled['situation'], $scheduled['remaining_days'], $scheduled['scheduled_days']]);
        self::assertSame('taken', Rules::summarize($p, [self::part(30, '2027-01-04')], '2027-02-10')['situation']);
        self::assertSame('taken', Rules::summarize($p, [self::part(0, '', 0, 0, 'previous')], '2027-06-10')['situation']);
        $sold = Rules::summarize($p, [self::part(20, '2026-07-01', 10)], '2026-06-10');
        self::assertSame([0, 10, 20], [$sold['remaining_days'], $sold['sold_days'], $sold['scheduled_days']]);
        self::assertSame(24, Rules::summarize($p, [self::part(10, '2026-07-01', 0, 8)], '2026-06-10')['entitled_days']);
    }

    public function testErrorsBlockWhatTheCltDoesNotAllow(): void
    {
        $p = Rules::period(self::HIRED, 0);
        $new = static fn (string $start, int $days, int $sold = 0, int $absences = 0): array => ['starts_on' => $start, 'days' => $days, 'sold_days' => $sold, 'absences' => $absences];
        self::assertSame([], Rules::errors($p, [], $new('2026-07-01', 30)));
        self::assertStringContainsString('ainda não completou', Rules::errors($p, [], $new('2026-02-20', 30))[0]);
        self::assertStringContainsString('pelo menos 5', Rules::errors($p, [], $new('2026-07-01', 4))[0]);
        self::assertStringContainsString('Sobram 30', Rules::errors($p, [], $new('2026-07-01', 31))[0]);
        self::assertStringContainsString('no máximo 10', implode(' ', Rules::errors($p, [], $new('2026-07-01', 19, 11))));
        self::assertSame([], Rules::errors($p, [], $new('2026-07-01', 20, 10)), '20 dias + 10 vendidos');
        // Divisão: 14 + 10 + 6 vale; 10 + 10 + 10 não (nenhuma com 14); sobra de 3 dias não.
        self::assertSame([], Rules::errors($p, [], $new('2026-07-01', 14)));
        self::assertSame([], Rules::errors($p, [self::part(14, '2026-07-01')], $new('2026-09-01', 10)));
        self::assertSame([], Rules::errors($p, [self::part(14, '2026-07-01'), self::part(10, '2026-09-01')], $new('2026-11-03', 6)));
        self::assertStringContainsString('14 dias', implode(' ', Rules::errors($p, [self::part(10, '2026-07-01')], $new('2026-09-01', 10))));
        self::assertStringContainsString('Sobrariam 3', implode(' ', Rules::errors($p, [], $new('2026-07-01', 27))));
        self::assertStringContainsString('até 3 partes', implode(' ', Rules::errors($p, [self::part(14, '2026-07-01'), self::part(5, '2026-08-01')], $new('2026-09-01', 5))));
        self::assertStringContainsString('encavala', implode(' ', Rules::errors($p, [self::part(14, '2026-07-01')], $new('2026-07-10', 10))));
        self::assertStringContainsString('primeira parte', implode(' ', Rules::errors($p, [self::part(14, '2026-07-01')], $new('2026-09-01', 10, 2))));
        self::assertStringContainsString('perde o direito', implode(' ', Rules::errors($p, [], $new('2026-07-01', 30, 0, 33))));
        self::assertStringContainsString('desligamento', implode(' ', Rules::errors($p, [], $new('2026-07-01', 30), '2026-07-15')));
        self::assertStringContainsString('antes do sistema', Rules::errors($p, [self::part(0, '', 0, 0, 'previous')], $new('2026-07-01', 30))[0]);
    }

    public function testWarningsDoNotBlock(): void
    {
        $p = Rules::period(self::HIRED, 0);
        // Sexta 03/07/2026: domingo dois dias depois. Segunda 20/04/2026: véspera de Tiradentes.
        self::assertStringContainsString('domingo', implode(' ', Rules::warnings($p, '2026-07-03', 30, '2026-05-01')));
        self::assertStringContainsString('feriado', implode(' ', Rules::warnings($p, '2026-04-20', 30, '2026-03-01', ['2026-04-21'])));
        self::assertSame([], Rules::warnings($p, '2026-07-06', 30, '2026-05-01'), 'segunda-feira, com aviso a tempo');
        self::assertStringContainsString('em dobro', implode(' ', Rules::warnings($p, '2027-02-15', 30, '2026-12-01')));
        self::assertStringContainsString('menos de 30 dias', implode(' ', Rules::warnings($p, '2026-07-06', 30, '2026-06-20')));
    }

    public function testMyDayAlertsComeFortyFiveDaysBeforeWithTheThirtyDayDeadline(): void
    {
        $employee = ['id' => 7, 'name' => 'José da Silva', 'condominium_id' => 3, 'hired_on' => self::HIRED, 'terminated_on' => null];
        $vacation = ['id' => 11, 'accrual_start' => '2025-03-02', 'kind' => 'scheduled', 'days' => 30, 'sold_days' => 0, 'absences' => 0,
            'starts_on' => '2027-01-04', 'ends_on' => '2027-02-02', 'notice_on' => null, 'paid_on' => null];
        $byRoutine = [];
        foreach (Rules::routines($employee, [$vacation], '2026-11-20') as $r) {
            $byRoutine[$r['routine']] = $r;
        }
        self::assertSame(['vacation_notice', 'vacation_payment'], array_keys($byRoutine), 'com tudo marcado, nada de "Marcar"');
        self::assertSame(['2026-11-20', '2026-12-05', 'Avisar José das férias', false], [$byRoutine['vacation_notice']['starts_on'], $byRoutine['vacation_notice']['due_on'],
            $byRoutine['vacation_notice']['title'], $byRoutine['vacation_notice']['auto_done']]);
        self::assertSame(['2026-12-28', '2027-01-02', 3], [$byRoutine['vacation_payment']['starts_on'], $byRoutine['vacation_payment']['due_on'], $byRoutine['vacation_payment']['condominium_id']]);
        $done = Rules::routines($employee, [['notice_on' => '2026-11-25', 'paid_on' => '2026-12-30'] + $vacation], '2026-11-20');
        self::assertSame([true, true], array_column($done, 'auto_done'));

        $due = Rules::routines($employee, [], '2026-12-17');
        self::assertSame('vacation_due', $due[0]['routine']);
        self::assertSame(['2026-12-17', '2027-01-01', 'e7-1'], [$due[0]['starts_on'], $due[0]['due_on'], $due[0]['period']], '45 dias antes de 31/01/2027 e prazo 30 dias antes');
        self::assertStringContainsString('começar até 31/01/2027', $due[0]['detail']);
    }
}

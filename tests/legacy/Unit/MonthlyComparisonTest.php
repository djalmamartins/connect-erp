<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\ReportScreens;
use Source\Services\Erp\ManagementReports;

/** CN-023 Comparativo mês a mês (ADR 0755): meses da faixa, linhas, total, média, colunas da tela e CSV. */
final class MonthlyComparisonTest extends TestCase
{
    public function testMonthList(): void
    {
        self::assertSame(['2026-01', '2026-02', '2026-03'], ManagementReports::monthList('2026-01', '2026-03'));
        self::assertSame(['2025-11', '2025-12', '2026-01'], ManagementReports::monthList('2025-11', '2026-01'));
        self::assertSame(['2026-05'], ManagementReports::monthList('2026-05', '2026-05'));
    }

    public function testRowsReconcileWithTotalsAndAverage(): void
    {
        $months = ['2026-01', '2026-02', '2026-03'];
        $flows = [
            ['code' => '1.01', 'name' => 'Taxa condominial', 'nature' => 'receita', 'month' => '2026-01', 'cents' => '300000'],
            ['code' => '1.01', 'name' => 'Taxa condominial', 'nature' => 'receita', 'month' => '2026-03', 'cents' => 300000],
            ['code' => '2.10', 'name' => 'Copasa', 'nature' => 'despesa', 'month' => '2026-02', 'cents' => 50000],
            ['code' => '2.11', 'name' => 'Cemig', 'nature' => 'despesa', 'month' => '2026-02', 'cents' => 20000],
            ['code' => '2.11', 'name' => 'Cemig', 'nature' => 'despesa', 'month' => '2025-12', 'cents' => 99999],   // fora da faixa
        ];
        $banks = ['7' => ['name' => 'Inter', 'opening' => [0 => 100000, 1 => 400000, 2 => 330000], 'closing' => [0 => 400000, 1 => 330000, 2 => 630000]]];
        $rows = ManagementReports::monthlyRows($months, $flows, $banks);
        $by = static fn (string $section, string $name): array => array_values(array_filter($rows, static fn (array $r): bool => $r['section'] === $section && $r['name'] === $name))[0];

        self::assertSame(['(*) Saldo anterior', 'Inter', 'Total', '(+) Receitas', 'Taxa condominial', 'Total', '(−) Despesas', 'Copasa', 'Cemig', 'Total', '(=) Saldo atual', 'Inter', 'Total'],
            array_column($rows, 'name'));
        self::assertSame([300000, 0, 300000], $by('revenue', 'Taxa condominial')['months_cents']);
        self::assertSame([600000, 200000], [$by('revenue', 'Taxa condominial')['total_cents'], $by('revenue', 'Taxa condominial')['average_cents']]);
        self::assertSame([0, 70000, 0], $by('expense', 'Total')['months_cents']);
        self::assertSame([70000, 23333], [$by('expense', 'Total')['total_cents'], $by('expense', 'Total')['average_cents']], 'Média pelo número de meses, arredondada.');
        self::assertNull($by('opening', 'Total')['total_cents'], 'Saldo não soma meses.');
        self::assertNull($by('closing', 'Inter')['average_cents']);
        self::assertFalse($by('closing', 'Total')['analytic']);
        foreach ([0, 1, 2] as $i) {   // saldo anterior + receitas − despesas = saldo atual
            self::assertSame($by('closing', 'Total')['months_cents'][$i],
                $by('opening', 'Total')['months_cents'][$i] + $by('revenue', 'Total')['months_cents'][$i] - $by('expense', 'Total')['months_cents'][$i]);
        }
        self::assertSame([null, null, null], $rows[0]['months_cents']);
    }

    public function testScreenColumnsAndCsvFollowTheRange(): void
    {
        $columns = ReportScreens::monthlyColumns(['2026-01', '2026-10']);
        self::assertSame(['Conta', '01/26', '10/26', 'Total', 'Média'], array_column($columns, 0));
        self::assertSame('months_cents.1', $columns[2][1]);
        self::assertCount(15, ReportScreens::PAGES['CN-023']['columns'], 'Até 12 meses mais Conta, Total e Média.');

        $csv = ManagementReports::csvTable('monthly-comparison', ['months' => ['2026-01', '2026-02'], 'rows' => ManagementReports::monthlyRows(['2026-01', '2026-02'],
            [['code' => '2.10', 'name' => '=Copasa', 'nature' => 'despesa', 'month' => '2026-02', 'cents' => 12345]], [])]);
        self::assertSame(['Conta', '01/26', '02/26', 'Total', 'Média'], $csv['header']);
        $copasa = array_values(array_filter($csv['rows'], static fn (array $r): bool => str_contains($r[0], 'Copasa')))[0];
        self::assertSame(["'=Copasa", '0,00', '123,45', '123,45', '61,73'], $copasa);
        self::assertSame(['(*) Saldo anterior', '', '', '', ''], $csv['rows'][0]);
    }

    public function testFiltersDefaultToTheYearUntilThisMonth(): void
    {
        $f = ReportScreens::filters('CN-023', [], '2026-10-15');
        self::assertSame(['2026-01', '2026-10'], [$f['de'], $f['ate']]);
        self::assertSame('/api/v1/reports/monthly-comparison?format=csv&condominium_id=3&from=2026-01&to=2026-10', ReportScreens::csvUrl('CN-023', $f, 3));
    }
}

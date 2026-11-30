<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\FinancialReports;

/** ADR 0734: Balancete de verificação (AP-079) e Demonstrativo (AP-051) baixam em CSV, PDF e Excel. */
final class FinancialReportsTableTest extends TestCase
{
    public function testTrialBalanceTableHasEveryAccountAndTheTotals(): void
    {
        $rows = FinancialReports::rollup([
            ['code' => '1.01', 'name' => 'Taxa condominial', 'nature' => 'receita', 'planned_cents' => 100000, 'realized_cents' => 80000, 'open_cents' => 20000],
            ['code' => '2.02', 'name' => '=Água', 'nature' => 'despesa', 'planned_cents' => 30000, 'realized_cents' => 30000, 'open_cents' => 0],
        ], ['1' => 'Receitas', '2' => 'Despesas']);
        $table = FinancialReports::trialBalanceTable(['rows' => $rows, 'totals' => FinancialReports::totals([
            ['nature' => 'receita', 'planned_cents' => 100000, 'realized_cents' => 80000, 'open_cents' => 20000],
            ['nature' => 'despesa', 'planned_cents' => 30000, 'realized_cents' => 30000, 'open_cents' => 0],
        ])]);
        self::assertSame(['Código', 'Conta', 'Natureza', 'Tipo', 'Previsto', 'Realizado', 'Em aberto'], $table['header']);
        self::assertSame(['1', 'Receitas', 'Receita', 'Sintética', '1000,00', '800,00', '200,00'], $table['rows'][0]);
        self::assertSame(['1.01', '  Taxa condominial', 'Receita', 'Analítica', '1000,00', '800,00', '200,00'], $table['rows'][1]);
        self::assertStringStartsWith("'", trim($table['rows'][3][1]), 'Texto que começa com = não vira fórmula.');
        self::assertSame(['', 'Resultado', '', '', '700,00', '500,00', ''], end($table['rows']));
    }

    public function testStatementTableHasAccountsReconciliationAndBanks(): void
    {
        $table = FinancialReports::statementTable([
            'accounts' => [['code' => '1.01', 'name' => 'Taxa condominial', 'nature' => 'receita', 'total_cents' => 80000],
                ['code' => '2.02', 'name' => 'Água', 'nature' => 'despesa', 'total_cents' => 30000]],
            'banks' => [['condominium_name' => 'Edifício Serra', 'name' => 'Inter', 'opening_cents' => 10000, 'received_cents' => 80000, 'paid_cents' => 30000, 'closing_cents' => 60000]],
            'totals' => FinancialReports::reconcile(80000, 30000, 50000),
        ]);
        self::assertCount(8, $table['header']);
        self::assertSame(['Conta do plano', '1.01', 'Taxa condominial', 'Receita', '800,00', '', '', ''], $table['rows'][0]);
        self::assertSame('500,00', $table['rows'][4][4], 'Resultado do período.');
        self::assertSame('Conciliado com as contas bancárias', $table['rows'][5][2]);
        self::assertSame(['Conta bancária', '', 'Edifício Serra · Inter', '', '100,00', '800,00', '300,00', '600,00'], end($table['rows']));
        foreach ($table['rows'] as $row) {
            self::assertCount(8, $row, 'Toda linha tem as 8 colunas.');
        }
    }

    public function testApiAndScreensOfferTheDownload(): void
    {
        $root = dirname(__DIR__, 3);
        $api = (string)file_get_contents($root . '/source/Controllers/Api/V1/FinancialReports.php');
        foreach (['ReportExportLimit', "Audit::record('export'", 'ListDocument::send', 'too_many_exports'] as $needle) {
            self::assertStringContainsString($needle, $api);
        }
        foreach (['trial-balance', 'statement'] as $page) {
            self::assertStringContainsString("components/tables/download", (string)file_get_contents($root . "/container/erp/connect/v1/pages/reports/{$page}.php"), $page);
        }
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\ReportScreens;
use Source\Services\Erp\Invoices;
use Source\Services\Erp\OperationalDashboard;

/**
 * Parâmetros do ERP que eram gravados mas nenhum módulo lia (ADR 0715): dia de vencimento padrão das faturas
 * (AP-157), os limites dos alertas do painel (AP-159) e o máximo de linhas dos relatórios (AP-166), em regras puras.
 */
final class ParametersInUseTest extends TestCase
{
    public function testDefaultDueOnUsesTheConfiguredDay(): void
    {
        self::assertSame('2026-12-10', Invoices::defaultDueOn('2026-12', 10));
        self::assertSame('2026-12-05', Invoices::defaultDueOn('2026-12', 5), 'Dia com um dígito ganha o zero.');
        self::assertSame('2027-02-28', Invoices::defaultDueOn('2027-02', 31), 'Acima de 28 fica no 28, que existe em todo mês.');
        self::assertSame('2027-02-01', Invoices::defaultDueOn('2027-02', 0), 'Abaixo de 1 fica no dia 1.');
    }

    public function testAlertDaysPerCondominium(): void
    {
        $same = [1 => ['contract_expiry_days' => 45], 2 => ['contract_expiry_days' => 45]];
        self::assertSame('45', OperationalDashboard::perCondominiumDays($same, 'contract_expiry_days'), 'Todos iguais: um número só.');
        $mixed = [1 => ['overdue_days' => 15], 2 => ['overdue_days' => 60]];
        self::assertSame('CASE condominium_id WHEN 1 THEN 15 WHEN 2 THEN 60 ELSE 30 END', OperationalDashboard::perCondominiumDays($mixed, 'overdue_days'));
        self::assertSame('365', OperationalDashboard::perCondominiumDays([3 => ['overdue_days' => 9999]], 'overdue_days'), 'Fora da faixa fica no limite.');
        self::assertSame('30', OperationalDashboard::perCondominiumDays([], 'overdue_days'), 'Sem condomínio: o prazo do código.');
    }

    public function testAlertDaysLabel(): void
    {
        self::assertSame('30 dias', OperationalDashboard::daysLabel([30, 30]));
        self::assertSame('1 dia', OperationalDashboard::daysLabel([1]));
        self::assertSame('o prazo de cada condomínio', OperationalDashboard::daysLabel([15, 60]));
    }

    public function testReportRowsCapFromParameter(): void
    {
        self::assertSame([[1, 2, 3], 0], ReportScreens::capRows([1, 2, 3], 5), 'Abaixo do máximo não corta.');
        self::assertSame([[1, 2], 1], ReportScreens::capRows([1, 2, 3], 2), 'Corta e conta o que saiu.');
        self::assertSame([[1, 2, 3], 0], ReportScreens::capRows(['a' => 1, 'b' => 2, 'c' => 3], 0), 'Máximo zero não corta.');
    }
}

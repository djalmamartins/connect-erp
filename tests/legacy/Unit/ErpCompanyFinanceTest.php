<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\CompanyFinance;
use Source\Services\Erp\Registry\RegistryValidationException;

/** ADR 0703: regras puras da Minha empresa (validação, vencimento no mês, totais do painel e meses anteriores). */
final class ErpCompanyFinanceTest extends TestCase
{
    public function testValidatesManualEntry(): void
    {
        $data = CompanyFinance::validateEntry(['direction' => 'out', 'category' => 'casa', 'description' => '  Conserto do ar  ', 'amount' => '1.234,56',
            'due_date' => '2026-11-10', 'payment_method' => 'pix', 'notes' => ''], true);
        self::assertSame(['direction' => 'out', 'category' => 'casa', 'description' => 'Conserto do ar', 'amount_cents' => 123456, 'due_date' => '2026-11-10',
            'payment_method' => 'pix', 'notes' => null, 'paid_on' => null], $data);
        $paid = CompanyFinance::validateEntry(['direction' => 'in', 'category' => 'receita', 'description' => 'Assessoria', 'amount' => '500,00', 'due_date' => '2026-11-05', 'paid' => '1'], true);
        self::assertSame('2026-11-05', $paid['paid_on'], 'Já pago sem data = pago no vencimento.');
    }

    public function testManualEntryCannotBeAFeeOrHaveNoAmount(): void
    {
        try {
            CompanyFinance::validateEntry(['direction' => 'in', 'category' => 'honorarios', 'description' => 'x', 'due_date' => '2026-02-30', 'payment_method' => 'cheque'], true);
            self::fail('Entrada inválida passou.');
        } catch (RegistryValidationException $exception) {
            self::assertSame(['category', 'description', 'amount', 'due_date', 'payment_method'], array_keys($exception->errors));
        }
        try {
            CompanyFinance::validateEntry(['direction' => 'out', 'category' => 'receita', 'description' => 'Luz', 'amount' => '10,00', 'due_date' => '2026-11-01'], true);
            self::fail('Saída com categoria de entrada passou.');
        } catch (RegistryValidationException $exception) {
            self::assertSame(['category'], array_keys($exception->errors));
        }
        // Ao alterar, o valor pode voltar a "a confirmar" e a categoria é a que já está gravada.
        $edit = CompanyFinance::validateEntry(['direction' => 'in', 'category' => 'honorarios', 'description' => 'Honorários · Alpha', 'amount' => '', 'due_date' => '2026-11-10'], false);
        self::assertNull($edit['amount_cents']);
    }

    public function testValidatesBill(): void
    {
        $bill = CompanyFinance::validateBill(['name' => 'Energia (Cemig)', 'category' => 'casa', 'variable_amount' => true, 'due_day' => '31', 'payment_method' => 'debito_automatico', 'starts_on' => '2026-12']);
        self::assertSame([null, 1, 31, 'debito_automatico', null, 'active'], [$bill['amount_cents'], $bill['variable_amount'], $bill['due_day'], $bill['payment_method'], $bill['ends_on'], $bill['status']]);
        try {
            CompanyFinance::validateBill(['name' => 'DAS', 'category' => 'receita', 'due_day' => 32, 'payment_method' => 'boleto', 'starts_on' => '2026-13', 'ends_on' => 'x', 'status' => 'off']);
            self::fail('Conta fixa inválida passou.');
        } catch (RegistryValidationException $exception) {
            self::assertSame(['category', 'amount', 'due_day', 'starts_on', 'ends_on', 'status'], array_keys($exception->errors));
        }
        try {
            CompanyFinance::validateBill(['name' => 'Aluguel', 'category' => 'casa', 'amount' => '3.200,00', 'due_day' => 5, 'starts_on' => '2026-12', 'ends_on' => '2026-11']);
            self::fail('Último mês antes do primeiro passou.');
        } catch (RegistryValidationException $exception) {
            self::assertSame(['ends_on'], array_keys($exception->errors));
        }
    }

    public function testDueDateFallsOnTheLastDayOfShortMonths(): void
    {
        self::assertSame(['2026-02-28', '2028-02-29', '2026-04-30', '2026-11-05', '2026-12-31'], [
            CompanyFinance::dueDate('2026-02', 31), CompanyFinance::dueDate('2028-02', 30), CompanyFinance::dueDate('2026-04', 31),
            CompanyFinance::dueDate('2026-11', 5), CompanyFinance::dueDate('2026-12', 31)]);
        self::assertSame(['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'], CompanyFinance::previousMonths('2026-12', 6));
        self::assertSame(['2026-12', '2027-01'], [CompanyFinance::nextMonth('2026-11'), CompanyFinance::nextMonth('2026-12')]);
        self::assertSame('bill:4:2026-11', CompanyFinance::billKey(4, '2026-11'));
    }

    public function testSummaryTotals(): void
    {
        $row = static fn (array $over): array => $over + ['id' => 1, 'direction' => 'out', 'category' => 'casa', 'description' => 'x', 'amount_cents' => 10000, 'due_date' => '2026-11-10', 'status' => 'open'];
        $rows = [
            $row(['id' => 1, 'direction' => 'in', 'category' => 'honorarios', 'amount_cents' => 250000, 'status' => 'paid']),
            $row(['id' => 2, 'direction' => 'in', 'category' => 'honorarios', 'amount_cents' => 150000, 'due_date' => '2026-11-05']),          // atrasado
            $row(['id' => 3, 'direction' => 'in', 'category' => 'receita', 'amount_cents' => 50000, 'status' => 'paid']),
            $row(['id' => 4, 'category' => 'imposto', 'amount_cents' => 40000, 'status' => 'paid']),
            $row(['id' => 5, 'category' => 'casa', 'amount_cents' => null, 'due_date' => '2026-11-12']),                                      // sem valor, vence em 7 dias
            $row(['id' => 6, 'category' => 'equipe', 'amount_cents' => 90000, 'due_date' => '2026-11-30']),
            $row(['id' => 7, 'category' => 'outros', 'amount_cents' => 99999, 'status' => 'cancelled']),
        ];
        $s = CompanyFinance::summarize('2026-11', $rows, '2026-11-08');
        self::assertSame([300000, 450000, 40000, 130000, 260000, 320000, 150000, 90000], [$s['in_paid_cents'], $s['in_expected_cents'], $s['out_paid_cents'],
            $s['out_expected_cents'], $s['result_cents'], $s['expected_result_cents'], $s['in_open_cents'], $s['out_open_cents']]);
        self::assertSame(86.7, $s['margin_percent']);
        self::assertSame(['total' => 2, 'paid' => 1, 'open_cents' => 150000], $s['fees']);
        self::assertSame([[2], [5], [5]], [array_column($s['attention']['overdue'], 'id'), array_column($s['attention']['no_amount'], 'id'), array_column($s['attention']['due_soon'], 'id')]);
        self::assertArrayNotHasKey('outros', $s['by_category'], 'Cancelado não conta.');
        self::assertSame(['expected_cents' => 400000, 'paid_cents' => 250000, 'count' => 2], $s['by_category']['honorarios']);
        self::assertNull(CompanyFinance::summarize('2026-11', [], '2026-11-08')['margin_percent']);
        self::assertSame([['competence' => '2026-10', 'in_paid_cents' => 5, 'out_paid_cents' => 9, 'result_cents' => -4]],
            CompanyFinance::history(['2026-10' => ['in_paid_cents' => 5, 'out_paid_cents' => 9]]));
    }

    public function testCompetence(): void
    {
        self::assertSame('2026-11', CompanyFinance::competence('2026-11'));
        foreach (['2026-13', '1999-12', null, '2026-11-01'] as $bad) {
            try {
                CompanyFinance::competence($bad);
                self::fail('Competência inválida passou: ' . var_export($bad, true));
            } catch (RegistryValidationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testRepeatFlagFromTheForm(): void
    {
        self::assertTrue(CompanyFinance::repeats(['repeat' => '1']));
        self::assertTrue(CompanyFinance::repeats(['repeat' => true]));
        self::assertFalse(CompanyFinance::repeats(['repeat' => '0']));
        self::assertFalse(CompanyFinance::repeats([]));
        self::assertContains('Condomínio do escritório', CompanyFinance::SUGGESTIONS);
    }
}

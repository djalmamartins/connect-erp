<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\ManagementReports;

/** CN-023 Comparativo mês a mês (ADR 0755) no MariaDB: caixa por mês, saldos bancários que fecham e escopo do condomínio. */
final class MonthlyComparisonIntegrationTest extends TestCase
{
    private int $condo;
    private int $bank;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO condominiums (name, status, city, state) VALUES (?, ?, ?, ?)')->execute(['Residencial Serra do Curral', 'active', 'Belo Horizonte', 'MG']);
        $this->condo = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_bank_accounts (condominium_id, name, bank_code, branch, account_number, kind, is_main, opening_balance_cents, opened_on)
            VALUES (?, 'Inter conta corrente', '077', '0001', '1234567-8', 'corrente', 1, 100000, '2025-12-01')")->execute([$this->condo]);
        $this->bank = (int)$this->pdo->lastInsertId();
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->condo);
        $this->user = (new User())->findById($id);
    }

    public function testCashByMonthReconcilesWithBankBalances(): void
    {
        $fee = $this->chart('1.01', 'Taxa condominial', 'receita');
        $copasa = $this->chart('2.10', 'Copasa', 'despesa');
        $cemig = $this->chart('2.11', 'Cemig', 'despesa');
        $this->entry('receita', $fee, 300000, '2026-01-10');
        $this->entry('receita', $fee, 300000, '2026-02-10');
        $this->entry('despesa', $copasa, 45000, '2026-01-20');
        $this->entry('despesa', $cemig, 18000, '2026-02-25');
        $this->entry('despesa', $cemig, 99000, '2025-12-20');   // antes da faixa: só mexe no saldo anterior
        $this->entry('despesa', $copasa, 77000, null);           // em aberto: não entra

        $report = (new ManagementReports($this->pdo))->monthlyComparison($this->user, $this->condo, '2026-01', '2026-03');
        self::assertSame(['2026-01', '2026-02', '2026-03'], $report['months']);
        $by = static fn (string $section, string $name): array => array_values(array_filter($report['rows'], static fn (array $r): bool => $r['section'] === $section && $r['name'] === $name))[0];

        self::assertSame([1000, 256000, 538000], $by('opening', 'Inter conta corrente')['months_cents'], 'Saldo inicial menos a Cemig de dezembro, depois mês a mês.');
        self::assertSame([300000, 300000, 0], $by('revenue', 'Taxa condominial')['months_cents']);
        self::assertSame([600000, 200000], [$by('revenue', 'Total')['total_cents'], $by('revenue', 'Total')['average_cents']]);
        self::assertSame([45000, 0, 0], $by('expense', 'Copasa')['months_cents']);
        self::assertSame([0, 18000, 0], $by('expense', 'Cemig')['months_cents']);
        foreach ([0, 1, 2] as $i) {
            self::assertSame($by('closing', 'Total')['months_cents'][$i],
                $by('opening', 'Total')['months_cents'][$i] + $by('revenue', 'Total')['months_cents'][$i] - $by('expense', 'Total')['months_cents'][$i]);
        }
        self::assertSame(538000, $by('closing', 'Inter conta corrente')['months_cents'][2]);
    }

    public function testRangeLimitAndScope(): void
    {
        try {
            (new ManagementReports($this->pdo))->monthlyComparison($this->user, $this->condo, '2026-01', '2027-01');
            self::fail('Mais de 12 meses.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('12 meses', $e->getMessage());
        }
        $outsider = (new User())->findById($this->createUser(['level' => 2]));
        $this->expectException(CondominiumAccessDenied::class);
        (new ManagementReports($this->pdo))->monthlyComparison($outsider, $this->condo, '2026-01', '2026-03');
    }

    private function chart(string $code, string $name, string $nature): int
    {
        $this->pdo->prepare("INSERT INTO erp_chart_accounts (condominium_id, code, name, nature, kind) VALUES (?, ?, ?, ?, 'analitica')")->execute([$this->condo, $code, $name, $nature]);
        return (int)$this->pdo->lastInsertId();
    }

    private function entry(string $nature, int $chart, int $cents, ?string $paidOn): void
    {
        $this->pdo->prepare("INSERT INTO erp_entries (condominium_id, nature, chart_account_id, description, amount_cents, competence, due_on, paid_on, bank_account_id)
            VALUES (?, ?, ?, 'Lançamento de teste', ?, '2026-01', '2026-01-10', ?, ?)")->execute([$this->condo, $nature, $chart, $cents, $paidOn, $this->bank]);
    }
}

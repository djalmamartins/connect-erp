<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Services\Erp\Agreements;

/**
 * ADR 0727: a conta 2.92 "Cotas renegociadas em acordo" vem no plano padrão. Sem ela, num banco novo, o primeiro
 * acordo com conta de mês fechado era recusado (ADR 0642).
 */
final class ChartAgreementOffsetTest extends TestCase
{
    private const MIGRATION = __DIR__ . '/../../../database/migrations/';

    private int $alpha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Alpha', 'active']);
        $this->alpha = (int)$this->pdo->lastInsertId();
        $this->pdo->exec((string)file_get_contents(self::MIGRATION . '20261109_0704_chart_patrimonial_natures.sql'));
        $this->pdo->exec((string)file_get_contents(self::MIGRATION . '20261110_0709_chart_default_income_expense.sql'));
    }

    private function migrate(string $suffix = ''): void
    {
        $this->pdo->exec((string)file_get_contents(self::MIGRATION . '20261129_2300_chart_agreement_offset' . $suffix . '.sql'));
    }

    /** @return list<array<string, mixed>> */
    private function offsets(): array
    {
        return $this->pdo->query("SELECT id, name, nature, kind, status FROM erp_chart_accounts WHERE condominium_id IS NULL AND code = '2.92' AND deleted_at IS NULL")
            ->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function offsetFor(int $condominiumId): int
    {
        $method = new \ReflectionMethod(Agreements::class, 'offsetAccount');
        return (int)$method->invoke(new Agreements($this->pdo), $condominiumId);
    }

    public function testDefaultPlanHasTheOffsetAccountAndAgreementsFindIt(): void
    {
        self::assertSame([], $this->offsets(), 'Antes da migration o plano padrão não tinha a 2.92.');
        $this->migrate();
        $this->migrate();
        $rows = $this->offsets();
        self::assertCount(1, $rows, 'Rodar de novo não duplica.');
        self::assertSame(['Cotas renegociadas em acordo', 'despesa', 'analitica', 'active'],
            [$rows[0]['name'], $rows[0]['nature'], $rows[0]['kind'], $rows[0]['status']]);
        self::assertSame('2.92', Agreements::OFFSET_ACCOUNT_CODE);
        self::assertSame((int)$rows[0]['id'], $this->offsetFor($this->alpha), 'O acordo acha a conta do plano padrão.');
    }

    public function testDownRemovesOnlyTheUnusedAccountItCreated(): void
    {
        $this->migrate();
        $this->migrate('.down');
        self::assertSame([], $this->offsets());

        $this->pdo->exec("INSERT INTO erp_chart_accounts (condominium_id, code, name, nature, kind, notes)
            VALUES (NULL, '2.92', 'Cotas renegociadas em acordo', 'despesa', 'analitica', 'Criada pelo usuário')");
        $this->migrate();
        $this->migrate('.down');
        self::assertCount(1, $this->offsets(), 'A 2.92 que o usuário criou fica.');
    }
}

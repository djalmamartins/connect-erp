<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Invoices;
use Source\Services\Erp\MeterReadings;
use Source\Services\Erp\MonthlyBillingPreview;
use Source\Services\Erp\Registry\RegistryService;

/** CN-025 Prévia da cobrança do mês (ADR 0786) no MariaDB: fatura em preparação e emitida, leitura antes e depois de cobrar, sem contar duas vezes, e escopo. */
final class MonthlyBillingPreviewIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->condominium('Alpha');
        $this->beta = $this->condominium('Beta');
        $this->admin = $this->user([$this->alpha, $this->beta], true);
    }

    public function testPreviewFollowsInvoiceAndReadingFromDraftToIssued(): void
    {
        $registry = new RegistryService($this->pdo);
        $registry->save($this->admin, 'chart', ['code' => '1', 'nature' => 'receita', 'kind' => 'sintetica', 'name' => 'Receitas']);
        $fee = $registry->save($this->admin, 'chart', ['code' => '1.01', 'nature' => 'receita', 'kind' => 'analitica', 'name' => 'Taxa condominial'])['id'];
        $water = $registry->save($this->admin, 'chart', ['code' => '1.05', 'nature' => 'receita', 'kind' => 'analitica', 'name' => 'Água individual'])['id'];
        $type = $registry->save($this->admin, 'invoice_types', ['name' => 'Taxa condominial', 'chart_account_id' => $fee, 'recurrence' => 'mensal', 'default_amount_cents' => '500,00'])['id'];
        $u101 = $registry->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => '101', 'type' => 'apartamento'])['id'];
        $registry->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => '102', 'type' => 'apartamento']);
        $meter = $registry->save($this->admin, 'meters', ['condominium_id' => $this->alpha, 'unit_id' => $u101, 'kind' => 'agua', 'number' => 'H-101', 'initial_reading' => '100'])['id'];
        $registry->save($this->admin, 'tariffs', ['kind' => 'agua', 'name' => 'Única', 'from_amount' => '0', 'price_cents' => '5,00', 'valid_from' => '2026-01-01']);
        $readings = new MeterReadings($this->pdo);
        $readings->record($this->admin, ['meter_id' => $meter, 'competence' => '2026-12', 'reading' => '108', 'read_on' => '2026-12-01']);   // 8 m³ = R$ 40,00
        $invoices = new Invoices($this->pdo);
        $draft = $invoices->prepare($this->admin, ['condominium_id' => $this->alpha, 'invoice_type_id' => $type, 'competence' => '2026-12', 'due_on' => '2026-12-10']);

        $preview = new MonthlyBillingPreview($this->pdo);
        $before = $preview->build($this->admin, $this->alpha, '2026-12');
        self::assertSame(['Taxa condominial', 'Água'], array_column($before['columns'], 'name'));
        self::assertSame([104000, 0, 104000], [$before['summary']['total_cents'], $before['summary']['issued_cents'], $before['summary']['pending_cents']]);
        self::assertSame([54000, 50000], array_column($before['units'], 'total_cents'), '101 = 500 + 40 de água; 102 = 500.');

        $invoices->issue($this->admin, $draft['id']);
        $readings->bill($this->admin, ['condominium_id' => $this->alpha, 'competence' => '2026-12', 'kind' => 'agua', 'chart_account_id' => $water, 'due_on' => '2026-12-10']);
        $after = $preview->build($this->admin, $this->alpha, '2026-12');
        self::assertSame(['Taxa condominial', 'Água'], array_column($after['columns'], 'name'), 'Emitida continua na coluna do tipo e do medidor.');
        self::assertSame([104000, 104000, 0], [$after['summary']['total_cents'], $after['summary']['issued_cents'], $after['summary']['pending_cents']], 'Cada valor entra uma vez só.');
        self::assertSame(['Taxa condominial' => 50000, 'Água' => 4000], $after['units'][0]['cells']);
        self::assertSame('2026-11', $after['previous_competence']);
    }

    /**
     * ADR 0803 (Djalma, 07/12/2026): a água da unidade é a tarifa fixa mais o consumo, e a unidade sem leitura no mês ainda
     * paga a tarifa fixa, na prévia e no Faturar, sem cobrar a fixa duas vezes na troca de relógio.
     */
    public function testWaterIsFixedTariffPlusConsumptionAndUnitWithoutReadingPaysTheFixedTariff(): void
    {
        $registry = new RegistryService($this->pdo);
        $registry->save($this->admin, 'chart', ['code' => '1', 'nature' => 'receita', 'kind' => 'sintetica', 'name' => 'Receitas']);
        $water = $registry->save($this->admin, 'chart', ['code' => '1.05', 'nature' => 'receita', 'kind' => 'analitica', 'name' => 'Água individual'])['id'];
        $unit = fn (string $n): int => $registry->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => $n, 'type' => 'apartamento'])['id'];
        [$u101, $u102, $u103] = [$unit('101'), $unit('102'), $unit('103')];
        $meter = fn (int $u, string $n): int => $registry->save($this->admin, 'meters', ['condominium_id' => $this->alpha, 'unit_id' => $u, 'kind' => 'agua', 'number' => $n, 'initial_reading' => '100'])['id'];
        $m101 = $meter($u101, 'H-101');
        $m102 = $meter($u102, 'H-102');
        $old103 = $meter($u103, 'H-103');
        $registry->save($this->admin, 'tariffs', ['kind' => 'agua', 'band' => 'fixa', 'name' => 'Mínimo Copasa', 'price_cents' => '30,00', 'valid_from' => '2026-01-01']);
        $registry->save($this->admin, 'tariffs', ['kind' => 'agua', 'band' => 'outra', 'name' => 'Consumo', 'from_amount' => '0', 'price_cents' => '5,00', 'valid_from' => '2026-01-01']);
        $readings = new MeterReadings($this->pdo);
        $readings->record($this->admin, ['meter_id' => $m101, 'competence' => '2026-11', 'reading' => '100', 'read_on' => '2026-11-30']);
        $readings->record($this->admin, ['meter_id' => $m101, 'competence' => '2026-12', 'reading' => '108', 'read_on' => '2026-12-01']);   // 30 + 8 × 5 = 70
        $readings->record($this->admin, ['meter_id' => $old103, 'competence' => '2026-12', 'reading' => '102', 'read_on' => '2026-12-01']); // 30 + 2 × 5 = 40
        $this->pdo->prepare("UPDATE erp_meters SET status = 'inactive' WHERE id = ?")->execute([$old103]);                               // trocou o relógio no mês
        $meter($u103, 'H-103B');

        $preview = new MonthlyBillingPreview($this->pdo);
        $before = $preview->build($this->admin, $this->alpha, '2026-12');
        self::assertSame(['101' => 7000, '102' => 3000, '103' => 4000], array_column($before['units'], 'total_cents', 'unit_label'),
            '101 = fixa + consumo; 102 sem leitura = só a fixa; 103 trocou o relógio e paga a fixa uma vez.');
        self::assertStringContainsString('só a tarifa fixa', $before['units'][1]['items'][0]['description']);
        self::assertSame(14000, $before['summary']['pending_cents']);

        $billed = $readings->bill($this->admin, ['condominium_id' => $this->alpha, 'competence' => '2026-12', 'kind' => 'agua', 'chart_account_id' => $water, 'due_on' => '2026-12-10']);
        self::assertSame(1, $billed['fixed_only']);
        self::assertCount(3, $billed['created']);
        $after = $preview->build($this->admin, $this->alpha, '2026-12');
        self::assertSame(['101' => 7000, '102' => 3000, '103' => 4000], array_column($after['units'], 'total_cents', 'unit_label'), 'Depois do Faturar o valor é o mesmo da prévia.');
        self::assertSame([14000, 0], [$after['summary']['issued_cents'], $after['summary']['pending_cents']]);
        $again = $readings->bill($this->admin, ['condominium_id' => $this->alpha, 'competence' => '2026-12', 'kind' => 'agua', 'chart_account_id' => $water, 'due_on' => '2026-12-10']);
        self::assertSame([[], 0], [$again['created'], $again['fixed_only']], 'Faturar de novo não cobra de novo.');
        self::assertSame(3, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_entries WHERE competence = '2026-12' AND deleted_at IS NULL")->fetchColumn());

        $row = $this->pdo->query("SELECT previous_reading, reading, consumption, amount_cents, notes FROM erp_meter_readings WHERE meter_id = {$m102} AND competence = '2026-12'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['100.000', '100.000', '0.000', 3000, MeterReadings::FIXED_ONLY_NOTE],
            [$row['previous_reading'], $row['reading'], $row['consumption'], (int)$row['amount_cents'], $row['notes']]);
        try {
            $readings->record($this->admin, ['meter_id' => $m102, 'competence' => '2026-12', 'reading' => '106', 'read_on' => '2026-12-05']);
            self::fail('Mudou a leitura já cobrada só com a tarifa fixa.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('mês seguinte', $e->getMessage());
        }
    }

    public function testScopeAndValidation(): void
    {
        $outsider = $this->user([$this->beta]);
        try {
            (new MonthlyBillingPreview($this->pdo))->build($outsider, $this->alpha, '2026-12');
            self::fail('Mostrou a prévia de condomínio fora do escopo.');
        } catch (CondominiumAccessDenied) {
            self::addToAssertionCount(1);
        }
        $this->expectException(\InvalidArgumentException::class);
        (new MonthlyBillingPreview($this->pdo))->build($this->admin, $this->alpha, '2026/12');
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute([$name, 'active']);
        return (int)$this->pdo->lastInsertId();
    }

    /** @param list<int> $condominiums */
    private function user(array $condominiums, bool $global = false): User
    {
        $id = $this->createUser(['level' => 2]);
        $scope = new CondominiumScope($this->pdo);
        foreach ($condominiums as $condominium) {
            $scope->grant($id, $condominium);
        }
        if ($global) {
            $slug = 'role_' . $id;
            $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 50)')->execute([$slug, $slug]);
            $role = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('Todos', ?, 'ERP')")->execute([CondominiumScope::ALL_PERMISSION]);
            $permission = (int)$this->pdo->query('SELECT id FROM access_permissions WHERE slug = ' . $this->pdo->quote(CondominiumScope::ALL_PERMISSION))->fetchColumn();
            $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) VALUES (?, ?)')->execute([$role, $permission]);
        }
        return (new User())->findById($id);
    }
}

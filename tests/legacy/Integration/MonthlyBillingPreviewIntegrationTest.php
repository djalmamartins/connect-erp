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

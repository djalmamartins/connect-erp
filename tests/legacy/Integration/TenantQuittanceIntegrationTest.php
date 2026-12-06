<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\DebtCertificateBlocked;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\UnitDocuments;

/**
 * ADR 0778: declaração de quitação do inquilino (só as contas dele, mesmo com débito do proprietário) e certidão de
 * débitos com os proprietários e o condomínio gravados para o Termo de nada consta. A CND continua barrada com débito.
 */
final class TenantQuittanceIntegrationTest extends TestCase
{
    private int $condo;
    private User $admin;
    private RegistryService $service;
    private UnitDocuments $documents;
    private int $unit;
    private int $other;
    private int $fee;
    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare("INSERT INTO condominiums (name, status, document, street, number, district, city, state, zip_code)
            VALUES ('Residencial Ipê', 'active', '12345678000190', 'Rua Melo Viana', '250', 'São João', 'Conselheiro Lafaiete', 'MG', '36400000')")->execute();
        $this->condo = (int)$this->pdo->lastInsertId();
        $this->admin = $this->user($this->condo);
        $this->service = new RegistryService($this->pdo);
        $this->documents = new UnitDocuments($this->pdo);
        $this->service->save($this->admin, 'chart', ['code' => '1', 'nature' => 'receita', 'kind' => 'sintetica', 'name' => 'Receitas']);
        $this->fee = $this->service->save($this->admin, 'chart', ['code' => '1.01', 'nature' => 'receita', 'kind' => 'analitica', 'name' => 'Taxa'])['id'];
        $this->unit = $this->service->save($this->admin, 'units', ['condominium_id' => $this->condo, 'number' => '302', 'type' => 'apartamento'])['id'];
        $this->other = $this->service->save($this->admin, 'units', ['condominium_id' => $this->condo, 'number' => '303', 'type' => 'apartamento'])['id'];
        $this->bank = $this->service->save($this->admin, 'bank_accounts', ['condominium_id' => $this->condo, 'name' => 'Movimento', 'bank_code' => '077',
            'branch' => '0001', 'account_number' => '1234-5', 'kind' => 'corrente'])['id'];
    }

    public function testTenantGetsDeclarationEvenWhenOwnerOwes(): void
    {
        $owner = $this->resident($this->unit, 'owner', 'Mariana Teixeira', '12345678909', null);
        $tenant = $this->resident($this->unit, 'tenant', 'Rafael Cordeiro', '98765432100', '2026-08-01');
        $this->entry('2026-07', '2026-07-10', null, null);                 // do proprietário, antes da locação, em aberto
        $this->entry('2026-08', '2026-08-10', '2026-08-09', $tenant);
        $this->entry('2026-09', '2026-09-10', '2026-09-10', $tenant);
        $this->entry('2026-10', '2026-10-10', '2026-10-08', $tenant);
        $this->entry('2026-10', '2026-10-15', null, $owner);               // extra do proprietário, em aberto

        try {
            $this->documents->issue($this->admin, ['kind' => 'debt_certificate', 'unit_id' => $this->unit, 'as_of' => '2026-11-09']);
            self::fail('CND saiu com débito do proprietário (ADR 0638).');
        } catch (DebtCertificateBlocked) {
            self::addToAssertionCount(1);
        }

        $doc = $this->documents->issue($this->admin, ['kind' => 'tenant_quittance', 'unit_id' => $this->unit, 'tenant_id' => $tenant, 'as_of' => '2026-11-09']);
        self::assertSame(['tenant_quittance', 'clear', 150000, 3], [$doc['kind'], $doc['result'], $doc['total_cents'], $doc['content']['paid_entries']]);
        self::assertSame(['Rafael Cordeiro', '987.654.321-00'], [$doc['content']['tenant']['name'], $doc['content']['tenant']['document']]);
        self::assertSame(['2026-08-01', '2026-11-09'], [$doc['content']['since'], $doc['content']['until']]);
        self::assertSame('12.345.678/0001-90', $doc['content']['condominium']['document']);
        self::assertSame('Rua Melo Viana, 250, São João, 36400-000, Conselheiro Lafaiete - MG', $doc['content']['condominium']['address']);
        self::assertSame('Inquilino: Rafael Cordeiro', $doc['reference']);

        // A tela do comprovante de quitação lista também a declaração do inquilino.
        $this->documents->issue($this->admin, ['kind' => 'quittance', 'unit_id' => $this->other, 'as_of' => '2026-11-09', 'until_competence' => '2026-10']);
        $listed = $this->documents->list($this->admin, $this->condo, ['kind' => 'quittance']);
        self::assertEqualsCanonicalizing(['quittance', 'tenant_quittance'], array_column($listed['data'], 'kind'));
        self::assertSame([['id' => $tenant, 'name' => 'Rafael Cordeiro']], array_map(static fn (array $t): array => ['id' => $t['id'], 'name' => $t['name']],
            $this->documents->tenants($this->admin, $this->condo)));
    }

    public function testTenantWithOverdueOwnChargeIsRefused(): void
    {
        $tenant = $this->resident($this->unit, 'tenant', 'Rafael Cordeiro', '98765432100', '2026-08-01');
        $this->entry('2026-08', '2026-08-10', '2026-08-09', $tenant);
        $this->entry('2026-09', '2026-09-10', '2026-10-20', $tenant);      // paga depois da data de referência
        try {
            $this->documents->issue($this->admin, ['kind' => 'tenant_quittance', 'unit_id' => $this->unit, 'tenant_id' => $tenant, 'as_of' => '2026-10-01']);
            self::fail('Declarou quitação com conta do inquilino vencida em aberto.');
        } catch (DomainException $e) {
            self::assertStringContainsString('1 conta(s) vencida(s)', $e->getMessage());
        }
        self::assertSame(0, $this->documents->list($this->admin, $this->condo)['total']);
    }

    public function testTenantMustBelongToTheUnitAndPeriodStartsAtTheLease(): void
    {
        $tenant = $this->resident($this->unit, 'tenant', 'Rafael Cordeiro', null, '2026-08-01');
        $this->entry('2026-08', '2026-08-10', '2026-08-09', $tenant);
        foreach ([['unit_id' => $this->other, 'tenant_id' => $tenant], ['unit_id' => $this->unit, 'tenant_id' => $tenant, 'since' => '2026-07-01']] as $bad) {
            try {
                $this->documents->issue($this->admin, ['kind' => 'tenant_quittance', 'as_of' => '2026-11-09'] + $bad);
                self::fail('Aceitou ' . json_encode($bad));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        // Unidade com o inquilino como responsável pela cobrança: conta sem pagador gravado também é dele (ADR 0683).
        $this->pdo->prepare("UPDATE erp_units SET billing_responsible = 'inquilino' WHERE id = ?")->execute([$this->unit]);
        $this->entry('2026-09', '2026-09-10', '2026-09-09', null);
        $doc = $this->documents->issue($this->admin, ['kind' => 'tenant_quittance', 'unit_id' => $this->unit, 'tenant_id' => $tenant, 'as_of' => '2026-11-09']);
        self::assertSame(2, $doc['content']['paid_entries']);
        self::assertNull($doc['content']['tenant']['document']);
    }

    public function testCertificateRecordsOwnersAndCondominium(): void
    {
        $this->resident($this->unit, 'owner', 'Mariana Teixeira', '12345678909', null);
        $this->resident($this->unit, 'owner', 'Dono Antigo', '11122233344', null, '2026-01-31');   // vínculo encerrado
        $this->entry('2026-10', '2026-10-10', '2026-10-09', null);
        $doc = $this->documents->issue($this->admin, ['kind' => 'debt_certificate', 'unit_id' => $this->unit, 'as_of' => '2026-11-09']);
        self::assertSame([['name' => 'Mariana Teixeira', 'document' => '123.456.789-09']], $doc['content']['owners']);
        self::assertSame('Conselheiro Lafaiete', $doc['content']['condominium']['city']);
    }

    private function resident(int $unit, string $relationship, string $name, ?string $document, ?string $startsOn, ?string $endsOn = null): int
    {
        $this->pdo->prepare('INSERT INTO erp_residents (condominium_id, unit_id, unit_label, relationship, name, document, starts_on, ends_on) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$this->condo, $unit, (string)$unit, $relationship, $name, $document, $startsOn, $endsOn]);
        return (int)$this->pdo->lastInsertId();
    }

    private function entry(string $competence, string $dueOn, ?string $paidOn, ?int $payer): int
    {
        $input = ['condominium_id' => $this->condo, 'nature' => 'receita', 'chart_account_id' => $this->fee, 'amount_cents' => '500,00',
            'competence' => $competence, 'description' => 'Taxa ' . $competence, 'due_on' => $dueOn, 'unit_id' => $this->unit];
        if ($paidOn !== null) {
            $input += ['paid_on' => $paidOn, 'bank_account_id' => $this->bank];
        }
        $id = $this->service->save($this->admin, 'entries', $input)['id'];
        if ($payer !== null) {
            $this->pdo->prepare('UPDATE erp_entries SET payer_resident_id = ? WHERE id = ?')->execute([$payer, $id]);
        }
        return $id;
    }

    private function user(int $condominium): User
    {
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $condominium);
        $slug = 'role_' . $id;
        $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 50)')->execute([$slug, $slug]);
        $role = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
        $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('Todos', ?, 'ERP')")->execute([CondominiumScope::ALL_PERMISSION]);
        $permission = (int)$this->pdo->query('SELECT id FROM access_permissions WHERE slug = ' . $this->pdo->quote(CondominiumScope::ALL_PERMISSION))->fetchColumn();
        $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) VALUES (?, ?)')->execute([$role, $permission]);
        $user = (new User())->findById($id);
        self::assertInstanceOf(User::class, $user);
        return $user;
    }
}

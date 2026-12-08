<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\RegistryReports;

/** Relatórios que faltavam (ADR 0751): cobrança, protocolo, avisos de atraso e as colunas novas, no MariaDB e no escopo. */
final class MissingReportsIntegrationTest extends TestCase
{
    private int $condo;
    private int $unit;
    private int $empty;
    private User $user;
    private RegistryReports $reports;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO condominiums (name, status, street, number, district, city, state) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['Edifício Savassi', 'active', 'Rua Pernambuco', '1000', 'Savassi', 'Belo Horizonte', 'MG']);
        $this->condo = (int)$this->pdo->lastInsertId();
        $this->user = $this->user([$this->condo], ['erp.residents.view']);
        $registry = new RegistryService($this->pdo);
        $this->unit = (int)$registry->save($this->user, 'units', ['condominium_id' => $this->condo, 'number' => '501', 'type' => 'sala'])['id'];
        $this->empty = (int)$registry->save($this->user, 'units', ['condominium_id' => $this->condo, 'number' => '502', 'type' => 'sala'])['id'];
        foreach ([[$this->unit, 'owner', 'Ana Proprietária'], [$this->unit, 'tenant', 'Bruno Inquilino'], [$this->empty, 'owner', 'Ana Proprietária']] as [$unit, $rel, $name]) {
            $registry->save($this->user, 'residents', ['condominium_id' => $this->condo, 'unit_id' => $unit, 'relationship' => $rel, 'name' => $name, 'document' => self::validCpf()]);
        }
        $this->reports = new RegistryReports($this->pdo);
    }

    public function testUnitsShowOwnerTenantAndEmptyFilter(): void
    {
        $all = $this->reports->units($this->user, $this->condo);
        self::assertCount(2, $all['rows']);
        $rented = array_values(array_filter($all['rows'], fn (array $r): bool => $r['id'] === $this->unit))[0];
        self::assertSame(['Ana Proprietária', 'Bruno Inquilino'], [$rented['owner_name'], $rented['tenant_name']]);
        self::assertSame([$this->empty], array_column($this->reports->units($this->user, $this->condo, 'sem')['rows'], 'id'));
        self::assertSame([$this->unit], array_column($this->reports->units($this->user, $this->condo, 'com')['rows'], 'id'));
        // sem permissão de ver moradores, os nomes não aparecem
        $plain = $this->user([$this->condo]);
        self::assertNull($this->reports->units($plain, $this->condo)['rows'][0]['owner_name']);
    }

    public function testCondominiumsShowSyndicAndBillingSettingsUseDefaultRule(): void
    {
        $this->pdo->prepare("INSERT INTO erp_board_members (condominium_id, role, name, phone, term_starts_on, term_ends_on, status) VALUES (?, 'sindico', 'Carla Síndica', '31971472258', '2026-04-27', '2027-04-27', 'active')")
            ->execute([$this->condo]);
        $row = $this->reports->condominiums($this->user)['rows'][0];
        self::assertSame(['Rua Pernambuco, 1000', 'Savassi', 'Carla Síndica', '2027-04-27'], [$row['address'], $row['district'], $row['syndic_name'], $row['term_ends_on']]);
        self::assertStringEndsWith('2258', $row['syndic_phone']);
        self::assertStringStartsWith('*', $row['syndic_phone']);

        $billing = $this->reports->billingSettings($this->user)['rows'][0];
        self::assertSame([2.0, 1.0, 'IPCA', 'Padrão', 10], [(float)$billing['fine_percent'], (float)$billing['interest_percent'], $billing['price_index'], $billing['rule'], $billing['due_day']]);
        $this->pdo->prepare("INSERT INTO erp_billing_rules (condominium_id, fine_bp, monthly_interest_bp, price_index) VALUES (?, 200, 33, 'NONE')")->execute([$this->condo]);
        $billing = $this->reports->billingSettings($this->user)['rows'][0];
        self::assertSame([0.33, 'Sem correção', 'Própria'], [(float)$billing['interest_percent'], $billing['price_index'], $billing['rule']]);
    }

    public function testProtocolMasksDocumentsAndFiltersRelationship(): void
    {
        $rows = $this->reports->protocol($this->user, $this->condo)['rows'];
        self::assertCount(3, $rows);
        self::assertMatchesRegularExpression('/^\*{9}\d{2}$/', $rows[0]['document']);
        self::assertSame(['Bruno Inquilino'], array_column($this->reports->protocol($this->user, $this->condo, 'tenant')['rows'], 'name'));
    }

    public function testOverdueNoticesComeFromTheQueueWithMaskedRecipients(): void
    {
        $key = 'charge.overdue:' . $this->unit . ':2026-11-30:abc';
        $this->pdo->prepare("INSERT INTO erp_notification_outbox (condominium_id, event_type, event_key, subject_table, subject_id, payload_json, status, processed_at)
            VALUES (?, 'charge.overdue', ?, 'erp_units', ?, '{}', 'sent', '2026-11-30 20:20:00')")->execute([$this->condo, $key, $this->unit]);
        $outbox = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_notification_deliveries (outbox_id, delivery_mode, recipient_hash, recipient_masked) VALUES (?, 'log', ?, 'b***@gmail.com')")
            ->execute([$outbox, hash('sha256', 'bruno@gmail.com')]);
        $this->pdo->prepare("INSERT INTO erp_resident_charge_notices (condominium_id, unit_id, item_type, item_id, milestone, notified_on, event_key) VALUES (?, ?, 'entry', 999, ?, ?, ?)")
            ->execute([$this->condo, $this->unit, 15, '2026-11-30', $key]);
        $this->pdo->prepare("INSERT INTO erp_resident_charge_notices (condominium_id, unit_id, item_type, item_id, milestone, notified_on, event_key) VALUES (?, ?, 'entry', 998, 0, ?, ?)")
            ->execute([$this->condo, $this->unit, '2026-11-30', 'charge.due_today:x']);
        $report = $this->reports->overdueNotices($this->user, $this->condo, '2026-11-01', '2026-11-30');
        self::assertCount(1, $report['rows']);   // o aviso do dia do vencimento não é atraso
        self::assertSame([15, 'sent', 'b***@gmail.com', '501'], [$report['rows'][0]['days_late'], $report['rows'][0]['status'], $report['rows'][0]['recipients'], $report['rows'][0]['unit_label']]);
        self::assertSame([], $this->reports->overdueNotices($this->user, $this->condo, '2026-12-01', '2026-12-31')['rows']);

        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Outro', 'active']);
        $outsider = $this->user([(int)$this->pdo->lastInsertId()]);
        self::assertSame([], $this->reports->overdueNotices($outsider, null, '2026-11-01', '2026-11-30')['rows']);
        $this->expectException(CondominiumAccessDenied::class);
        $this->reports->protocol($outsider, $this->condo);
    }

    /** @param list<int> $condominiums @param list<string> $permissions */
    private function user(array $condominiums, array $permissions = []): User
    {
        $id = $this->createUser(['level' => 2]);
        $scope = new CondominiumScope($this->pdo);
        foreach ($condominiums as $condominium) {
            $scope->grant($id, $condominium);
        }
        if ($permissions !== []) {
            $slug = 'role_' . $id;
            $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 50)')->execute([$slug, $slug]);
            $role = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
            foreach ($permissions as $permission) {
                $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'ERP')")->execute([$permission, $permission]);
                $pid = (int)$this->pdo->query('SELECT id FROM access_permissions WHERE slug = ' . $this->pdo->quote($permission))->fetchColumn();
                $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) VALUES (?, ?)')->execute([$role, $pid]);
            }
        }
        \Source\Support\Access::clear();
        return (new User())->findById($id);
    }
}

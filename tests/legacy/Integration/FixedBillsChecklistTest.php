<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\FixedBills;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\OnboardingChecklist;

/**
 * Contas fixas no checklist de chegada (ADR 0724) no MariaDB de teste: o item novo do catálogo, a lista dos
 * lançamentos fixos do prédio e o cadastro preenchido que grava pelas regras de Lançamentos fixos.
 */
final class FixedBillsChecklistTest extends TestCase
{
    public function testItemListAndPrefilledRecurringEntry(): void
    {
        $this->pdo->exec("INSERT IGNORE INTO onboarding_item_templates (code, category, title, description, default_due_days, position)
            VALUES ('contas_fixas', 'financeiro', 'Contas fixas do condomínio', 'Copasa, Cemig, salários e guias', 15, 15)");
        $this->pdo->exec("UPDATE onboarding_item_templates SET active = 1 WHERE code = 'contas_fixas'");
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES (?, 'active')")->execute(['Edifício Mangabeiras']);
        $condo = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES (?, 'active')")->execute(['Residencial Savassi']);
        $other = (int)$this->pdo->lastInsertId();

        $checklist = new OnboardingChecklist($this->pdo);
        $checklist->start($condo);
        $item = array_values(array_filter($checklist->items($condo), static fn(array $i): bool => $i['code'] === FixedBills::ITEM_CODE));
        self::assertCount(1, $item, 'o item entra no checklist do condomínio');
        self::assertSame('financeiro', $item[0]['category']);

        $admin = $this->admin();
        $registry = new RegistryService($this->pdo, new CondominiumScope($this->pdo));
        $registry->save($admin, 'chart', ['code' => '2', 'nature' => 'despesa', 'kind' => 'sintetica', 'name' => 'Despesas']);
        $water = (int)$registry->save($admin, 'chart', ['code' => '2.02', 'nature' => 'despesa', 'kind' => 'analitica', 'name' => 'Água e esgoto'])['id'];

        $service = new FixedBills($this->pdo);
        $empty = $service->forCondominium($condo);
        self::assertSame([], $empty['bills']);
        self::assertCount(count(FixedBills::SUGGESTIONS), $empty['missing']);
        self::assertNull($empty['finance_owner']);

        $prefill = $service->prefill($condo, 'agua', '2026-12');
        self::assertSame(['Água e esgoto (Copasa)', 10, 'day', 'debito_automatico', $water, 'despesa', '2026-12'],
            [$prefill['description'], $prefill['day_of_month'], $prefill['due_rule'], $prefill['payment_method'], $prefill['chart_account_id'], $prefill['nature'], $prefill['starts_competence']]);
        self::assertArrayNotHasKey('description', $service->prefill($condo, 'desconhecida', '2026-12'));

        // O cadastro preenchido passa pelas regras de Lançamentos fixos; o valor vem de quem cadastra.
        $registry->save($admin, 'recurring_entries', $prefill + ['amount_cents' => '612,40']);
        $salary = $service->prefill($condo, 'salarios', '2026-12');
        self::assertArrayNotHasKey('chart_account_id', $salary, 'sem a conta 2.01 no plano, fica para escolher');
        $registry->save($admin, 'recurring_entries', ['chart_account_id' => $water] + $salary + ['amount_cents' => '2.980,00']);
        $registry->save($admin, 'recurring_entries', ['condominium_id' => $other] + $prefill + ['amount_cents' => '99,00']);
        $this->pdo->prepare('UPDATE condominiums SET finance_user_id = ? WHERE id = ?')->execute([$admin->id, $condo]);

        $list = $service->forCondominium($condo);
        self::assertSame([['Salários dos funcionários', '5º dia útil', 'Transferência'], ['Água e esgoto (Copasa)', 'Dia 10', 'Débito automático']],
            array_map(static fn(array $b): array => [$b['description'], $b['due_label'], $b['payment_label']], $list['bills']), 'só o prédio, pelo dia');
        self::assertSame(298000 + 61240, $list['total_cents']);
        self::assertTrue($list['bills'][1]['amount_varies']);
        self::assertSame(['energia', 'gas', 'telefone', 'fgts', 'inss'], array_column($list['missing'], 'key'));
        self::assertNotNull($list['finance_owner']);
    }

    private function admin(): User
    {
        $userId = $this->createUser(['level' => 5, 'first_name' => 'Ana', 'last_name' => 'Financeiro']);
        $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 40)')->execute(['Fixas', 'fixas_' . bin2hex(random_bytes(3))]);
        $role = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $role]);
        foreach (['erp.access', 'erp.entries.manage', 'erp.recurring_entries.manage', 'erp.chart.manage', CondominiumScope::ALL_PERMISSION] as $permission) {
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'ERP')")->execute([$permission, $permission]);
            $this->pdo->prepare('INSERT IGNORE INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug = ?')->execute([$role, $permission]);
        }
        return (new User())->findById($userId);
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\FixedBills;
use Source\Services\Erp\MyDay;
use Source\Services\Erp\MyDayBills;
use Source\Services\Erp\MyDayNoonBills;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\OnboardingChecklist;

/**
 * Contas fixas no Meu Dia de quem está no checklist (ADR 0746), no MariaDB de teste, com o caso que o Djalma relatou em
 * 02/12/2026: salário no 5º dia útil, água dia 15, gás dia 18, energia dia 20 e FGTS dia 20 num prédio, ele e o Felipe
 * marcados no item "Contas fixas" do checklist, e nada aparecia no Meu Dia de nenhum dos dois.
 */
final class FixedBillsMyDayTest extends TestCase
{
    private RegistryService $registry;
    private User $admin;
    private int $condo;
    private int $other;
    private int $account;
    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new RegistryService($this->pdo);
        $this->condo = $this->condominium('Edifício Serra do Curral');
        $this->other = $this->condominium('Residencial Pampulha');
        $this->admin = $this->user('admin_' . bin2hex(random_bytes(3)), ['erp.access', 'erp.entries.manage', 'erp.recurring_entries.manage', CondominiumScope::ALL_PERMISSION], []);
        $this->registry->save($this->admin, 'chart', ['code' => '2', 'nature' => 'despesa', 'kind' => 'sintetica', 'name' => 'Despesas']);
        $this->account = (int)$this->registry->save($this->admin, 'chart', ['code' => '2.01', 'nature' => 'despesa', 'kind' => 'analitica', 'name' => 'Pessoal e consumo'])['id'];
        $this->pdo->prepare("INSERT INTO erp_bank_accounts (condominium_id, name, bank_code, branch, account_number, status) VALUES (?, 'Conta movimento', '077', '0001', ?, 'active')")
            ->execute([$this->condo, (string)random_int(100000, 999999)]);
        $this->bank = (int)$this->pdo->lastInsertId();
        $this->pdo->exec("INSERT IGNORE INTO onboarding_item_templates (code, category, title, description, default_due_days, position)
            VALUES ('contas_fixas', 'financeiro', 'Contas fixas do condomínio', 'Copasa, Cemig, salários e guias', 15, 15)");
        $this->pdo->exec("UPDATE onboarding_item_templates SET active = 1 WHERE code = 'contas_fixas'");
    }

    public function testChecklistPeopleAndFinanceTeamSeeEveryFixedBillOnItsDay(): void
    {
        $djalma = $this->user('manager', ['erp.access', 'erp.entries.manage'], [$this->condo]);
        $felipe = $this->user('operator_' . bin2hex(random_bytes(3)), ['erp.access', 'erp.entries.manage'], [$this->condo]);
        $assistant = $this->user('admin_assistant', ['erp.access', 'erp.entries.manage'], [$this->condo]);
        $owner = $this->user('owner_' . bin2hex(random_bytes(3)), ['erp.access', 'erp.entries.manage'], [$this->condo]);
        $outsider = $this->user('manager', ['erp.access'], [$this->other]);
        // O prédio tem responsável financeiro: antes, só ele via as contas.
        $this->pdo->prepare('UPDATE condominiums SET finance_user_id = ? WHERE id = ?')->execute([$owner->id, $this->condo]);

        $checklist = new OnboardingChecklist($this->pdo);
        $checklist->start($this->condo);
        $item = (int)$this->pdo->query("SELECT i.id FROM condominium_onboarding_items i JOIN onboarding_item_templates t ON t.id = i.template_id
            WHERE t.code = 'contas_fixas' AND i.condominium_id = {$this->condo}")->fetchColumn();
        $this->pdo->prepare('UPDATE condominium_onboarding_items SET responsible_user_id = ? WHERE id = ?')->execute([$djalma->id, $item]);
        $this->pdo->prepare('INSERT INTO condominium_onboarding_item_members (condominium_id, item_id, user_id) VALUES (?, ?, ?)')->execute([$this->condo, $item, $felipe->id]);

        foreach ([['Salários dos funcionários', '2.980,00', 5, 'business_day', 'transferencia'],
                  ['Água e esgoto (Copasa)', '612,40', 15, 'day', 'debito_automatico'],
                  ['Gás canalizado (Gasmig)', '180,00', 18, 'day', 'boleto'],
                  ['Energia elétrica (Cemig)', '890,00', 20, 'day', 'debito_automatico'],
                  ['FGTS dos funcionários (guia)', '238,40', 20, 'day', 'guia']] as [$description, $amount, $day, $rule, $method]) {
            $this->recurring($description, $amount, $day, $rule, $method);
        }

        $bills = new MyDayBills($this->pdo, new CondominiumScope($this->pdo));
        foreach ([$djalma, $felipe, $assistant, $owner] as $person) {
            self::assertSame([$this->condo], $bills->condominiumsFor($person));
        }
        self::assertSame([], $bills->condominiumsFor($outsider), 'gerente de outro prédio não recebe');

        // Hoje 02/12/2026: o Meu Dia gera dezembro sozinho (sem depender da rotina da madrugada) e mostra cada conta no dia.
        $today = new DateTimeImmutable('2026-12-02');
        $december = $bills->between($felipe, new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'), $today);
        self::assertSame([
            ['2026-12-04', 'Salários dos funcionários', 'condominium'],
            ['2026-12-15', 'Água e esgoto (Copasa)', 'condominium'],
            ['2026-12-18', 'FGTS dos funcionários (guia)', 'condominium'],
            ['2026-12-18', 'Gás canalizado (Gasmig)', 'condominium'],
            ['2026-12-21', 'Energia elétrica (Cemig)', 'condominium'],
        ], array_map(static fn (array $b): array => [$b['due_on'], $b['description'], $b['source']], $december),
            'salário: 5º dia útil é sábado 05/12, paga na sexta; 20/12 é domingo: a guia do FGTS vem para sexta e o débito da Cemig vai para segunda');
        self::assertSame(5, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_entries WHERE competence = '2026-12' AND recurring_entry_id IS NOT NULL")->fetchColumn());
        $bills->between($djalma, new DateTimeImmutable('2026-12-01'), new DateTimeImmutable('2026-12-31'), $today);
        self::assertSame(5, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_entries WHERE competence = '2026-12' AND recurring_entry_id IS NOT NULL")->fetchColumn(), 'não duplica');

        // Dia 15 no Meu Dia do Djalma: a água está lá.
        $day = (new MyDay($this->pdo, new CondominiumScope($this->pdo)))->day($djalma, new DateTimeImmutable('2026-12-15'), $today);
        self::assertSame(['Água e esgoto (Copasa)'], array_column($day['day_bills'], 'description'));

        // Janeiro ainda não foi gerado (só a partir de 20/12): aparece como prevista, no dia certo, sem baixa e sem gravar nada.
        $january = $bills->between($assistant, new DateTimeImmutable('2027-01-04'), new DateTimeImmutable('2027-01-10'), $today);
        self::assertSame([['2027-01-07', 'Salários dos funcionários', 'forecast', null]],
            array_map(static fn (array $b): array => [$b['due_on'], $b['description'], $b['source'], $b['bank_account_id']], $january),
            '5º dia útil de jan/2027 (sábado conta, 1º de janeiro não)');
        self::assertLessThan(0, $january[0]['id']);
        self::assertStringStartsWith('/financeiro/lancamentos-fixos/', $january[0]['link']);
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_entries WHERE competence = '2027-01'")->fetchColumn());
        self::assertSame([], array_filter($bills->overdue($assistant, new DateTimeImmutable('2027-01-12')), static fn (array $b): bool => $b['source'] === 'forecast'),
            'prevista nunca entra nas atrasadas');

        // A tela do checklist diz quem recebe.
        self::assertNotNull((new FixedBills($this->pdo))->forCondominium($this->condo)['finance_owner']);
    }

    public function testNoonAlertWarnsAdministrationOncePerDay(): void
    {
        $manager = $this->user('manager', ['erp.access'], [$this->condo]);
        $otherManager = $this->user('manager', ['erp.access'], [$this->other]);
        $financial = $this->user(MyDayBills::ROLE, ['erp.access', 'erp.entries.manage'], [$this->condo]);
        $water = $this->entry('Água e esgoto (Copasa)', '612,40', '2026-12-15');
        $this->entry('Internet', '189,90', '2026-12-10');
        $paid = $this->entry('Gás canalizado (Gasmig)', '180,00', '2026-12-15');
        $this->pdo->prepare('UPDATE erp_entries SET paid_on = due_on, bank_account_id = ? WHERE id = ?')->execute([$this->bank, $paid]);
        $this->entry('Energia elétrica (Cemig)', '890,00', '2026-12-21');

        $noon = new MyDayNoonBills($this->pdo, new CondominiumScope($this->pdo));
        $tz = new DateTimeZone(MyDayNoonBills::TIMEZONE);
        self::assertTrue($noon->run(new DateTimeImmutable('2026-12-15 11:59', $tz))['skipped'], 'antes do meio-dia não avisa');
        $run = $noon->run(new DateTimeImmutable('2026-12-15 12:05', $tz));
        self::assertSame([false, 2, 1], [$run['skipped'], $run['bills'], $run['notified']], 'a água de hoje e a internet atrasada; a paga e a futura não');
        self::assertSame(0, $noon->run(new DateTimeImmutable('2026-12-15 13:05', $tz))['notified'], 'uma vez por dia');

        $who = $this->pdo->prepare('SELECT users_id, body FROM notifications WHERE title = ?');
        $who->execute([MyDayNoonBills::TITLE]);
        $rows = $who->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame([(int)$manager->id], array_map(static fn (array $r): int => (int)$r['users_id'], $rows), 'só a administração que alcança o prédio');
        self::assertNotContains((int)$otherManager->id, array_column($rows, 'users_id'));
        self::assertNotContains((int)$financial->id, array_column($rows, 'users_id'));
        self::assertStringContainsString('Edifício Serra do Curral – Água e esgoto (Copasa) (R$ 612,40, vence hoje)', $rows[0]['body']);
        self::assertStringContainsString('Internet (R$ 189,90, venceu em 10/12)', $rows[0]['body']);

        // Depois da baixa, no dia seguinte, só o que continua em aberto.
        $this->pdo->prepare('UPDATE erp_entries SET paid_on = due_on, bank_account_id = ? WHERE id = ?')->execute([$this->bank, $water]);
        self::assertSame(1, $noon->run(new DateTimeImmutable('2026-12-16 12:00', $tz))['bills']);
    }

    /* ---------------------------------------------------------------- apoio */

    private function recurring(string $description, string $amount, int $day, string $rule, string $method): void
    {
        $this->registry->save($this->admin, 'recurring_entries', [
            'condominium_id' => $this->condo, 'nature' => 'despesa', 'description' => $description, 'amount_cents' => $amount,
            'chart_account_id' => $this->account, 'bank_account_id' => $this->bank, 'day_of_month' => (string)$day, 'due_rule' => $rule,
            'starts_competence' => '2026-12', 'payment_method' => $method,
        ]);
    }

    private function entry(string $description, string $amount, string $due): int
    {
        return (int)$this->registry->save($this->admin, 'entries', [
            'condominium_id' => $this->condo, 'nature' => 'despesa', 'description' => $description, 'amount_cents' => $amount,
            'chart_account_id' => $this->account, 'competence' => substr($due, 0, 7), 'due_on' => $due, 'payment_method' => 'boleto',
        ])['id'];
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES (?, 'active')")->execute([$name]);
        return (int)$this->pdo->lastInsertId();
    }

    /** @param list<string> $permissions @param list<int> $condominiums */
    private function user(string $roleSlug, array $permissions, array $condominiums): User
    {
        $userId = $this->createUser(['level' => 5]);
        $roleId = $this->pdo->prepare('SELECT id FROM access_roles WHERE slug = ?');
        $roleId->execute([$roleSlug]);
        $role = (int)($roleId->fetchColumn() ?: 0);
        if ($role === 0) {
            $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 40)')->execute([$roleSlug, $roleSlug]);
            $role = (int)$this->pdo->lastInsertId();
        }
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $role]);
        foreach ($permissions as $permission) {
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'ERP')")->execute([$permission, $permission]);
            $this->pdo->prepare('INSERT IGNORE INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug = ?')->execute([$role, $permission]);
        }
        foreach ($condominiums as $condominium) {
            $this->pdo->prepare('INSERT INTO user_condominium_access (user_id, condominium_id) VALUES (?, ?)')->execute([$userId, $condominium]);
        }
        return (new User())->findById($userId);
    }
}

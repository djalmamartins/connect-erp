<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Controllers\Erp\Connect\CompanyFinanceScreens;
use Source\Services\CondominiumScope;
use Source\Services\Erp\CompanyFinance;
use Source\Services\Erp\MyDay;
use Source\Services\Erp\MyDayAlerts;
use Source\Services\Erp\MyDayBills;
use Source\Services\Erp\MyDayError;
use Source\Services\Erp\RecurringEntries;
use Source\Services\Erp\Registry\RegistryService;

/**
 * Contas da semana no Meu Dia (ADR 0706) no MariaDB de teste: de quem é a conta, o que aparece no dia e na semana,
 * Paguei, débito automático que caiu ou não caiu, atrasadas, aviso de segunda e a geração automática do mês.
 * Exemplos de Minas Gerais (Copasa, Cemig), como pede o Djalma.
 */
final class MyDayBillsTest extends TestCase
{
    private RegistryService $registry;
    private User $admin;
    private int $serra;
    private int $pampulha;
    private int $account;
    private int $bankSerra;
    private int $bankPampulha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registry = new RegistryService($this->pdo);
        $this->serra = $this->condominium('Edifício Serra do Curral');
        $this->pampulha = $this->condominium('Residencial Pampulha');
        $this->admin = $this->user('admin_' . bin2hex(random_bytes(3)), ['erp.access', 'erp.entries.manage', CondominiumScope::ALL_PERMISSION], []);
        $this->registry->save($this->admin, 'chart', ['code' => '2', 'nature' => 'despesa', 'kind' => 'sintetica', 'name' => 'Despesas']);
        $this->account = (int)$this->registry->save($this->admin, 'chart', ['code' => '2.01', 'nature' => 'despesa', 'kind' => 'analitica', 'name' => 'Água e energia'])['id'];
        $this->bankSerra = $this->bank($this->serra);
        $this->bankPampulha = $this->bank($this->pampulha);
    }

    public function testBillsGoToTheFinanceOwnerOrToTheFinancialRole(): void
    {
        $owner = $this->user('role_' . bin2hex(random_bytes(3)), ['erp.access', 'erp.entries.manage'], [$this->serra]);
        $financial = $this->user(MyDayBills::ROLE, ['erp.access', 'erp.entries.manage'], [$this->serra, $this->pampulha]);
        $outsider = $this->user(MyDayBills::ROLE, ['erp.access', 'erp.entries.manage'], []);
        $this->pdo->prepare('UPDATE condominiums SET finance_user_id = ? WHERE id = ?')->execute([$owner->id, $this->serra]);

        $bills = new MyDayBills($this->pdo, new CondominiumScope($this->pdo));
        self::assertSame([$this->serra], $bills->condominiumsFor($owner), 'responsável do prédio, mesmo sem o papel Financeiro');
        self::assertSame([$this->serra, $this->pampulha], $bills->condominiumsFor($financial), 'papel Financeiro vê todos do seu alcance, com ou sem responsável (ADR 0746)');
        self::assertSame([], $bills->condominiumsFor($outsider), 'sem o condomínio no escopo, nada');
        self::assertSame([], $bills->condominiumsFor($this->admin), 'administrador sem papel Financeiro nem prédio não recebe contas');
    }

    public function testWeekDayOverduePayAndAutomaticDebit(): void
    {
        $me = $this->user(MyDayBills::ROLE, ['erp.access', 'erp.entries.manage'], [$this->serra]);
        $manager = $this->user('manager', ['erp.access'], [$this->serra]);
        $otherManager = $this->user('manager', ['erp.access'], [$this->pampulha]);
        $today = new DateTimeImmutable('2026-12-01'); // terça

        $water = $this->entry($this->serra, 'Água e esgoto · Copasa', '6.650,12', '2026-12-01', 'debito_automatico', $this->bankSerra);
        $energy = $this->entry($this->serra, 'Energia das áreas comuns · Cemig', '3.112,48', '2026-12-03', 'debito_automatico', $this->bankSerra);
        $internet = $this->entry($this->serra, 'Internet', '189,90', '2026-11-27', 'boleto', $this->bankSerra);
        $salary = $this->entry($this->serra, 'Salário do zelador', '2.980,00', '2026-12-04', 'transferencia', null);
        $this->entry($this->serra, 'Muito antiga', '10,00', '2026-10-01', 'boleto', $this->bankSerra);
        $this->entry($this->pampulha, 'De outro prédio', '50,00', '2026-12-01', 'boleto', $this->bankPampulha);

        $service = new MyDay($this->pdo, new CondominiumScope($this->pdo));
        $day = $service->day($me, $today, $today);
        self::assertSame([$water, $energy, $salary], array_column($day['bills'], 'id'), 'semana de segunda a domingo, do condomínio da pessoa');
        self::assertSame([$water], array_column($day['day_bills'], 'id'));
        self::assertTrue($day['day_bills'][0]['automatic']);
        self::assertSame('Débito automático', $day['day_bills'][0]['payment_label']);
        self::assertSame(['count' => 3, 'open' => 3, 'total_cents' => 1274260, 'open_cents' => 1274260, 'automatic' => 2, 'failed' => 0], $day['summary']['week_bills']);
        $lateBills = array_values(array_filter($day['overdue'], static fn (array $i): bool => $i['kind'] === 'bill'));
        self::assertSame([[$internet, '2026-11-27', 4]], array_map(static fn (array $i): array => [$i['id'], $i['due_on'], $i['days_late']], $lateBills), 'a de mais de 30 dias fica fora');
        self::assertSame(1, $day['week'][1]['count'], 'terça conta a água');
        $monday = $service->day($me, new DateTimeImmutable('2026-11-30'), $today);
        self::assertSame(['2026-11-27', 1], [$monday['strip'][0]['date'], $monday['strip'][0]['overdue']], 'sexta 27/11 fica vermelha');

        // Débito que ainda não venceu não pode ser conferido.
        $bills = new MyDayBills($this->pdo, new CondominiumScope($this->pdo));
        $this->expectStatus(422, fn () => $bills->debit($me, $energy, ['ok' => true], $today));
        // Caiu: baixa no vencimento, na conta bancária da conta.
        $checked = $bills->debit($me, $water, ['ok' => true], $today);
        self::assertSame(['2026-12-01', 'paid'], [$checked['paid_on'], $checked['status']]);
        self::assertSame($this->bankSerra, (int)$this->pdo->query("SELECT bank_account_id FROM erp_entries WHERE id = {$water}")->fetchColumn());
        $this->expectStatus(409, fn () => $bills->pay($me, $water, [], $today));

        // Paguei: hoje, na conta sugerida. Sem conta bancária, pede a conta.
        $paid = $bills->pay($me, $internet, [], $today);
        self::assertSame('2026-12-01', $paid['paid_on']);
        $error = $this->expectStatus(422, fn () => $bills->pay($me, $salary, [], $today));
        self::assertArrayHasKey('bank_account_id', $error->errors);
        self::assertSame('2026-11-30', $bills->pay($me, $salary, ['paid_on' => '2026-11-30', 'bank_account_id' => $this->bankSerra], $today)['paid_on']);

        // Não caiu: fica em aberto, em vermelho no dia seguinte, e os gerentes do prédio são avisados.
        $failed = $bills->debit($me, $energy, ['ok' => false, 'note' => 'Não apareceu no extrato do Inter'], new DateTimeImmutable('2026-12-03'));
        self::assertSame(['debit_failed', null, 'Não apareceu no extrato do Inter'], [$failed['status'], $failed['paid_on'], $failed['debit_failed_note']]);
        $notices = $this->pdo->query("SELECT users_id FROM notifications WHERE title = '" . MyDayBills::FAILED_TITLE . "'")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame([(int)$manager->id], array_map('intval', $notices), 'só o gerente que alcança o prédio');
        self::assertNotContains((int)$otherManager->id, array_map('intval', $notices));
        $next = $service->day($me, new DateTimeImmutable('2026-12-04'), new DateTimeImmutable('2026-12-04'));
        self::assertSame([$energy], array_column(array_values(array_filter($next['overdue'], static fn (array $i): bool => $i['kind'] === 'bill')), 'id'));
        self::assertSame(1, $next['summary']['week_bills']['failed']);
        self::assertSame(3, $next['summary']['week_bills']['count'], 'água, energia e salário; a internet é da semana anterior');
    }

    public function testScopeAndPermission(): void
    {
        $bill = $this->entry($this->serra, 'Água e esgoto · Copasa', '100,00', '2026-12-01', 'boleto', $this->bankSerra);
        $noScope = $this->user(MyDayBills::ROLE, ['erp.access', 'erp.entries.manage'], [$this->pampulha]);
        $viewOnly = $this->user('view_' . bin2hex(random_bytes(3)), ['erp.access'], [$this->serra]);
        $bills = new MyDayBills($this->pdo, new CondominiumScope($this->pdo));
        $this->expectStatus(404, fn () => $bills->pay($noScope, $bill, [], new DateTimeImmutable('2026-12-01')));
        $this->expectStatus(403, fn () => $bills->pay($viewOnly, $bill, [], new DateTimeImmutable('2026-12-01')));
        self::assertNull($this->pdo->query("SELECT paid_on FROM erp_entries WHERE id = {$bill}")->fetchColumn() ?: null);
    }

    public function testValueAboveAverageAndAutomaticGenerationOfTheMonth(): void
    {
        $owner = $this->user('role_' . bin2hex(random_bytes(3)), ['erp.access', 'erp.entries.manage'], [$this->serra]);
        $this->pdo->prepare('UPDATE condominiums SET finance_user_id = ?, city = ?, state = ? WHERE id = ?')->execute([$owner->id, 'Belo Horizonte', 'MG', $this->serra]);
        $water = (int)$this->registry->save($this->admin, 'recurring_entries', [
            'condominium_id' => $this->serra, 'nature' => 'despesa', 'description' => 'Água e esgoto · Copasa', 'amount_cents' => '4.000,00',
            'chart_account_id' => $this->account, 'bank_account_id' => $this->bankSerra, 'day_of_month' => '20', 'starts_competence' => '2026-08',
            'payment_method' => 'debito_automatico', 'amount_varies' => '1',
        ])['id'];
        $salary = (int)$this->registry->save($this->admin, 'recurring_entries', [
            'condominium_id' => $this->serra, 'nature' => 'despesa', 'description' => 'Salário do zelador', 'amount_cents' => '2.980,00',
            'chart_account_id' => $this->account, 'day_of_month' => '5', 'due_rule' => 'business_day', 'starts_competence' => '2026-12', 'payment_method' => 'transferencia',
        ])['id'];
        $saved = $this->pdo->query("SELECT payment_method, amount_varies, due_rule FROM erp_recurring_entries WHERE id = {$salary}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['payment_method' => 'transferencia', 'amount_varies' => 0, 'due_rule' => 'business_day'], ['payment_method' => $saved['payment_method'], 'amount_varies' => (int)$saved['amount_varies'], 'due_rule' => $saved['due_rule']]);

        // Rotina do dia 25/11: gera novembro e, por ser depois do dia 20, dezembro também. Rodar de novo não duplica.
        $generator = new RecurringEntries($this->pdo);
        $run = $generator->generateScheduled(new DateTimeImmutable('2026-11-25'));
        self::assertSame(['2026-11', '2026-12'], $run['competences']);
        self::assertSame(3, $run['created'], 'água de novembro e de dezembro, salário de dezembro');
        self::assertSame(0, $generator->generateScheduled(new DateTimeImmutable('2026-11-26'))['created']);
        $due = $this->pdo->query("SELECT recurring_entry_id, competence, due_on, payment_method, created_by FROM erp_entries WHERE recurring_entry_id IS NOT NULL ORDER BY competence, recurring_entry_id")->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame([
            [$water, '2026-11', '2026-11-23', 'debito_automatico'],
            [$water, '2026-12', '2026-12-21', 'debito_automatico'],
            [$salary, '2026-12', '2026-12-04', 'transferencia'],
        ], array_map(static fn (array $r): array => [(int)$r['recurring_entry_id'], $r['competence'], $r['due_on'], $r['payment_method']], $due),
            '20/11 é feriado (Consciência Negra) e 20/12 é domingo: o débito vai para o dia útil seguinte; salário no 5º dia útil contando o sábado (05/12) e pago na sexta (ADR 0746)');
        self::assertSame((int)$owner->id, (int)$due[0]['created_by'], 'gerado em nome do responsável financeiro');

        // Três pagamentos de R$ 4.000 e a conta de dezembro em R$ 6.650: 66% acima da média.
        foreach (['2026-08', '2026-09', '2026-10'] as $competence) {
            $id = $this->entry($this->serra, 'Água e esgoto · Copasa', '4.000,00', $competence . '-20', 'debito_automatico', $this->bankSerra, $competence);
            $this->pdo->prepare('UPDATE erp_entries SET recurring_entry_id = ?, paid_on = due_on WHERE id = ?')->execute([$water, $id]);
        }
        $this->pdo->prepare("UPDATE erp_entries SET amount_cents = 665000 WHERE recurring_entry_id = ? AND competence = '2026-12'")->execute([$water]);
        $week = (new MyDayBills($this->pdo, new CondominiumScope($this->pdo)))->between($owner, new DateTimeImmutable('2026-12-21'), new DateTimeImmutable('2026-12-27'), new DateTimeImmutable('2026-12-21'));
        self::assertSame([['Água e esgoto · Copasa', 66, true]], array_map(static fn (array $b): array => [$b['description'], $b['above_average_pct'], $b['amount_varies']], $week));
    }

    public function testMondayAlertCountsTheWeekOnce(): void
    {
        $me = $this->user(MyDayBills::ROLE, ['erp.access', 'erp.entries.manage'], [$this->serra]);
        $this->entry($this->serra, 'Água e esgoto · Copasa', '4.820,00', '2026-12-01', 'debito_automatico', $this->bankSerra);
        $this->entry($this->serra, 'Internet', '189,90', '2026-12-04', 'boleto', $this->bankSerra);
        $this->entry($this->serra, 'Semana que vem', '10,00', '2026-12-08', 'boleto', $this->bankSerra);

        $alerts = new MyDayAlerts($this->pdo);
        self::assertSame(0, $alerts->run(new DateTimeImmutable('2026-12-01'))['week_bills'], 'só na segunda');
        self::assertSame(1, $alerts->run(new DateTimeImmutable('2026-11-30'))['week_bills']);
        self::assertSame(0, $alerts->run(new DateTimeImmutable('2026-11-30'))['week_bills'], 'uma vez por semana');
        $body = $this->pdo->prepare('SELECT body FROM notifications WHERE users_id = ? AND title = ?');
        $body->execute([$me->id, MyDayAlerts::WEEK_TITLE]);
        self::assertSame('2 contas vencem esta semana (R$ 5.009,90, 1 em débito automático para conferir). Cada uma aparece no Meu Dia no dia do vencimento.', $body->fetchColumn());
    }

    /* ---------------------------------------------------------------- apoio */

    public function testWeekendBillShowsOnMondayAndTaxGuideOnFriday(): void
    {
        // ADR 0771: conta do sábado/domingo aparece na segunda; guia de imposto, na sexta. O vencimento gravado não muda.
        $me = $this->user(MyDayBills::ROLE, ['erp.access', 'erp.entries.manage'], [$this->serra]);
        $gas = $this->entry($this->serra, 'Gás · Gasmig', '310,00', '2026-12-12', 'boleto', $this->bankSerra);
        $fgts = $this->entry($this->serra, 'FGTS', '480,00', '2026-12-20', 'guia', $this->bankSerra);
        $bills = new MyDayBills($this->pdo, new CondominiumScope($this->pdo));
        $saturday = new DateTimeImmutable('2026-12-12');
        $week = $bills->between($me, new DateTimeImmutable('2026-12-14'), new DateTimeImmutable('2026-12-20'), new DateTimeImmutable('2026-12-11'));
        self::assertSame([[$gas, '2026-12-14', '2026-12-12', 'Era sáb 12/12'], [$fgts, '2026-12-18', '2026-12-20', 'Era dom 20/12']],
            array_map(static fn (array $b): array => [$b['id'], $b['due_on'], $b['shifted_from'], $b['shift_label']], $week));
        self::assertSame([], $bills->between($me, $saturday, new DateTimeImmutable('2026-12-13'), $saturday), 'nada no fim de semana');
        self::assertSame([], $bills->overdue($me, new DateTimeImmutable('2026-12-14')), 'na segunda ainda não está atrasada');
        self::assertSame([$gas], array_column($bills->overdue($me, new DateTimeImmutable('2026-12-15')), 'id'));
        self::assertSame('2026-12-12', $this->pdo->query("SELECT due_on FROM erp_entries WHERE id = {$gas}")->fetchColumn());
    }

    public function testCompanyBillsReachWhoManagesMinhaEmpresa(): void
    {
        // ADR 0707: as contas da própria Connect (Minha empresa) entram no Meu Dia de quem cuida delas.
        $boss = $this->user('super_admin', ['erp.access', 'erp.entries.manage', CompanyFinanceScreens::PERMISSION, CompanyFinanceScreens::MANAGE, CondominiumScope::ALL_PERMISSION], []);
        $viewer = $this->user('viewer_' . bin2hex(random_bytes(3)), ['erp.access', CompanyFinanceScreens::PERMISSION, CondominiumScope::ALL_PERMISSION], []);
        $partial = $this->user('partial_' . bin2hex(random_bytes(3)), ['erp.access', CompanyFinanceScreens::PERMISSION, CompanyFinanceScreens::MANAGE], [$this->serra]);
        $finance = new CompanyFinance($this->pdo);
        $finance->saveBill($boss, null, ['name' => 'Energia (Cemig)', 'category' => 'casa', 'variable_amount' => true, 'due_day' => 10, 'payment_method' => 'debito_automatico', 'starts_on' => '2026-12']);
        $finance->saveBill($boss, null, ['name' => 'CRA-MG (anuidade)', 'category' => 'imposto', 'amount' => '690,00', 'due_day' => 9, 'payment_method' => 'boleto', 'starts_on' => '2026-12', 'ends_on' => '2026-12']);
        $this->entry($this->serra, 'Água e esgoto · Copasa', '4.820,00', '2026-12-09', 'boleto', $this->bankSerra, '2026-12');

        $bills = new MyDayBills($this->pdo, new CondominiumScope($this->pdo));
        $from = new DateTimeImmutable('2026-12-07');
        $to = new DateTimeImmutable('2026-12-13');
        $today = new DateTimeImmutable('2026-12-07');
        self::assertTrue($bills->seesCompanyBills($boss));
        self::assertFalse($bills->seesCompanyBills($viewer), 'só ver Minha empresa não basta');
        self::assertFalse($bills->seesCompanyBills($partial), 'precisa alcançar todos os condomínios');
        self::assertSame([], $bills->between($viewer, $from, $to, $today));
        self::assertSame([], $bills->between($partial, $from, $to, $today));

        $week = $bills->between($boss, $from, $to, $today);
        self::assertSame([
            ['2026-12-09', MyDayBills::COMPANY, 'CRA-MG (anuidade)', 69000, false, 'company'],
            ['2026-12-10', MyDayBills::COMPANY, 'Energia (Cemig)', 0, true, 'company'],
        ], array_map(static fn (array $b): array => [$b['due_on'], $b['condominium'], $b['description'], $b['amount_cents'], $b['amount_pending'], $b['source']], $week),
            'gerou as contas de dezembro sem abrir Minha empresa; a Copasa do prédio não é dele (sem papel Financeiro)');
        foreach ($week as $bill) {
            self::assertLessThan(0, $bill['id'], 'id negativo: nunca confunde com conta de prédio');
            self::assertFalse($bill['automatic'], 'débito automático da Connect não ganha Caiu/Não caiu no Meu Dia');
            self::assertNull($bill['bank_account_id']);
            self::assertStringStartsWith('/minha-empresa/lancamentos?competencia=2026-12', $bill['link']);
        }
        self::assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM company_entries WHERE competence = '2026-12'")->fetchColumn());
        $bills->between($boss, $from, $to, $today);
        self::assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM company_entries WHERE competence = '2026-12'")->fetchColumn(), 'não duplica');

        // Paga em Minha empresa: aparece como paga; vencida e não paga entra no que ficou para trás.
        $cra = -$week[0]['id'];
        $finance->pay($boss, $cra, ['paid_on' => '2026-11-29']);
        $late = $bills->overdue($boss, new DateTimeImmutable('2026-12-12'));
        self::assertSame([['Energia (Cemig)', 2]], array_map(static fn (array $b): array => [$b['description'], $b['days_late']], $late));
        $again = $bills->between($boss, $from, $to, $today);
        self::assertSame('paid', $again[0]['status']);

        // Pagar pelas rotas das contas dos prédios não alcança a conta da Connect.
        $this->expectStatus(404, fn () => $bills->pay($boss, $week[1]['id'], ['bank_account_id' => $this->bankSerra], $today));
    }

    private function entry(int $condo, string $description, string $amount, string $due, ?string $method, ?int $bank, ?string $competence = null): int
    {
        return (int)$this->registry->save($this->admin, 'entries', [
            'condominium_id' => $condo, 'nature' => 'despesa', 'description' => $description, 'amount_cents' => $amount,
            'chart_account_id' => $this->account, 'competence' => $competence ?? substr($due, 0, 7), 'due_on' => $due,
            'payment_method' => $method, 'bank_account_id' => $bank,
        ])['id'];
    }

    private function bank(int $condo): int
    {
        $this->pdo->prepare("INSERT INTO erp_bank_accounts (condominium_id, name, bank_code, branch, account_number, status) VALUES (?, 'Conta movimento Inter', '077', '0001', ?, 'active')")
            ->execute([$condo, (string)random_int(100000, 999999)]);
        return (int)$this->pdo->lastInsertId();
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

    private function expectStatus(int $status, callable $action): MyDayError
    {
        try {
            $action();
        } catch (MyDayError $error) {
            self::assertSame($status, $error->status, $error->getMessage());
            return $error;
        }
        self::fail("Esperava erro {$status}.");
    }
}

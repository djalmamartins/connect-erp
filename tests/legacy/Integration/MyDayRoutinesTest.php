<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\MyDay;
use Source\Services\Erp\MyDayError;
use Source\Services\Erp\MyDayRoutines;

/**
 * Rotinas automáticas do Meu Dia por papel (ADR 0758) no MariaDB de teste: o que cada papel vê, o fecho automático, o
 * Feito, o que ficou para trás e o que a equipe deixou para trás. Exemplos de Minas Gerais. Hoje é segunda, 28/12/2026.
 */
final class MyDayRoutinesTest extends TestCase
{
    private DateTimeImmutable $today;
    private int $serra;
    private int $pampulha;
    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = new DateTimeImmutable('2026-12-28');
        $this->serra = $this->condominium('Edifício Serra do Curral');
        $this->pampulha = $this->condominium('Residencial Pampulha');
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->prepare("INSERT INTO erp_units (condominium_id, number) VALUES (?, '101')")->execute([$this->serra]);
        $this->unit = (int)$this->pdo->lastInsertId();
        // Funcionário próprio (folha), dois relógios com uma leitura de dezembro e um boleto emitido que venceu dia 10.
        $this->pdo->prepare("INSERT INTO erp_employees (condominium_id, job, name, document, hired_on, status) VALUES (?, 'porteiro', 'José da Silva', '11144477735', '2024-01-02', 'active')")->execute([$this->serra]);
        foreach (['agua', 'gas'] as $kind) {
            $this->pdo->prepare("INSERT INTO erp_meters (condominium_id, unit_id, kind, number, status) VALUES (?, ?, ?, ?, 'active')")->execute([$this->serra, $this->unit, $kind, 'R-' . $kind]);
        }
        $water = (int)$this->pdo->query("SELECT id FROM erp_meters WHERE kind = 'agua'")->fetchColumn();
        $this->pdo->prepare("INSERT INTO erp_meter_readings (condominium_id, meter_id, competence, read_on, previous_reading, reading, consumption) VALUES (?, ?, '2026-12', '2026-12-28', 10, 22, 12)")->execute([$this->serra, $water]);
        // Unidade com a conta mais antiga vencida em 28/11: bate 30 dias hoje.
        $this->pdo->prepare("INSERT INTO erp_entries (condominium_id, nature, chart_account_id, description, amount_cents, competence, due_on, unit_id, status)
            VALUES (?, 'receita', 1, 'Taxa condominial', 65000, '2026-11', '2026-11-28', ?, 'active')")->execute([$this->serra, $this->unit]);
        // Reserva esperando aprovação em 02/01 e encomenda parada desde 15/12.
        $this->pdo->prepare("INSERT INTO erp_reservations (condominium_id, common_area_id, unit_id, resident_name, reserved_on, status) VALUES (?, 1, ?, 'Maria', '2027-01-02', 'active')")->execute([$this->serra, $this->unit]);
        $this->pdo->prepare("INSERT INTO erp_deliveries (condominium_id, unit_id, recipient, carrier, received_on, status) VALUES (?, ?, 'Maria', 'correios', '2026-12-15', 'active')")->execute([$this->serra, $this->unit]);
        // Seguro do Serra termina em 10/01 (janela padrão de 30 dias); Pampulha sem nada.
        $this->pdo->prepare("INSERT INTO erp_insurances (condominium_id, insurer, policy_number, starts_on, ends_on, status) VALUES (?, 'Seguradora Minas', 'AP-1', '2026-01-10', '2027-01-10', 'active')")->execute([$this->serra]);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $this->invoice($this->serra, '2026-12', '2026-12-10');
    }

    public function testFinancialSeesThePayrollTheAccountabilityTheInvoicesAndTheDelinquency(): void
    {
        $financial = $this->user('financial', ['erp.access'], [$this->serra]);
        $items = $this->routines($financial);
        $byRoutine = $this->index($items);

        self::assertSame(['delinquency', 'accountability', 'payroll_salary', 'settlements', 'delinquency', 'payroll_taxes', 'delinquency', 'invoices'], array_column($items, 'routine'), 'por prazo; nada do operacional nem do administrativo');
        self::assertSame(['2026-12-03', '2026-12-13', '2026-12-28'], array_column(array_filter($items, static fn (array $i): bool => $i['routine'] === 'delinquency'), 'due_on'), 'bateu 5, 15 e hoje 30 dias (ADR 0825)');
        self::assertSame(['2026-12-07', true, 21, 'own', true], [$byRoutine['payroll_salary']['due_on'], $byRoutine['payroll_salary']['overdue'], $byRoutine['payroll_salary']['days_late'], $byRoutine['payroll_salary']['mode'], $byRoutine['payroll_salary']['can_check']], 'salário até o 5º dia útil de dezembro');
        self::assertSame('2026-12-18', $byRoutine['payroll_taxes']['due_on'], 'FGTS e INSS: 20/12 é domingo, antecipa para sexta 18');
        self::assertSame('2026-12-11', $byRoutine['settlements']['due_on'], 'conferir as baixas no dia útil seguinte ao vencimento (10)');
        self::assertSame(['2026-12-28', '2026-12-31', false], [$byRoutine['invoices']['starts_on'], $byRoutine['invoices']['due_on'], $byRoutine['invoices']['overdue']]);
        self::assertSame('Gerar os boletos de ' . \Source\Services\Erp\CashBookDocument::monthLabel('2027-01'), $byRoutine['invoices']['title']);
        self::assertStringContainsString('1 de 2', $byRoutine['invoices']['detail'], 'avisa que as leituras não terminaram');
        $delinquency = $this->index($items, true)['delinquency:' . $this->serra . ':2026-12-28'];
        self::assertSame(['2026-12-28', '1 unidade com 30 dias', false], [$delinquency['due_on'], $delinquency['detail'], $delinquency['overdue']]);
        self::assertSame('Enviar a prestação de contas de ' . \Source\Services\Erp\CashBookDocument::monthLabel('2026-11'), $byRoutine['accountability']['title']);

        $myDay = new MyDay($this->pdo, new CondominiumScope($this->pdo));
        $day = $myDay->day($financial, $this->today, $this->today);
        $late = array_column(array_filter($day['overdue'], static fn (array $i): bool => $i['kind'] === 'routine'), 'routine');
        self::assertSame(['delinquency', 'accountability', 'payroll_salary', 'settlements', 'delinquency', 'payroll_taxes'], $late, 'o que passou do prazo vai para o vermelho');
        self::assertSame(['delinquency', 'invoices'], array_column($day['day_routines'], 'routine'), 'hoje: a cobrança e os boletos');
        self::assertSame([], $day['team_late'], 'só o Gerente e o Administrador global veem a equipe');

        // Feito: sai do vermelho; desfazer volta.
        (new MyDayRoutines($this->pdo, new CondominiumScope($this->pdo)))->check($financial, 'payroll_salary', $this->serra, '2026-12');
        self::assertNotContains('payroll_salary', array_column($this->routines($financial), 'routine'));
        (new MyDayRoutines($this->pdo, new CondominiumScope($this->pdo)))->check($financial, 'payroll_salary', $this->serra, '2026-12', false);
        self::assertContains('payroll_salary', array_column($this->routines($financial), 'routine'));

        // Boletos de janeiro emitidos: fecha sozinho (fica como feito até o prazo).
        $this->invoice($this->serra, '2027-01', '2027-01-10');
        $invoices = $this->index($this->routines($financial))['invoices'];
        self::assertSame([true, false], [$invoices['done'], $invoices['can_check']]);
    }

    public function testOperatorSeesTheReadingsAndWhatIsStuckButCannotCheckTheFinance(): void
    {
        $operator = $this->user('operator', ['erp.access'], [$this->serra]);
        $all = $this->routines($operator);
        self::assertSame(['readings', 'deliveries', 'readings', 'reservations'], array_column($all, 'routine'), 'a leitura de novembro que não foi feita fica em vermelho');
        $items = $this->index($all, true);
        self::assertSame(['2026-11-28', '2026-11-30', true], [$items['readings:' . $this->serra . ':2026-11']['starts_on'], $items['readings:' . $this->serra . ':2026-11']['due_on'], $items['readings:' . $this->serra . ':2026-11']['overdue']]);
        $december = $items['readings:' . $this->serra . ':2026-12'];
        self::assertSame(['2026-12-28', '2026-12-30', '1 de 2 relógios lidos em ' . \Source\Services\Erp\CashBookDocument::monthLabel('2026-12')], [$december['starts_on'], $december['due_on'], $december['detail']]);
        $items = $this->index($all);
        self::assertSame(['2027-01-01', 1], [$items['reservations']['due_on'], $items['reservations']['count']], 'decidir até a véspera da reserva');
        self::assertSame(['2026-12-22', true], [$items['deliveries']['due_on'], $items['deliveries']['overdue']], 'parada há 13 dias: vermelha desde o 7º');

        try {
            (new MyDayRoutines($this->pdo, new CondominiumScope($this->pdo)))->check($operator, 'payroll_salary', $this->serra, '2026-12');
            self::fail('o operador não marca a folha');
        } catch (MyDayError $error) {
            self::assertSame(403, $error->status);
        }
        try {
            (new MyDayRoutines($this->pdo, new CondominiumScope($this->pdo)))->check($operator, 'readings', $this->pampulha, '2026-12');
            self::fail('condomínio fora do acesso');
        } catch (MyDayError $error) {
            self::assertSame(404, $error->status);
        }
        try {
            (new MyDayRoutines($this->pdo, new CondominiumScope($this->pdo)))->check($operator, 'deliveries', $this->serra, 'open');
            self::fail('encomenda sai sozinha');
        } catch (MyDayError $error) {
            self::assertSame(422, $error->status);
        }
    }

    public function testAdminAssistantDoesTheFinanceAndTheOperationAsHisOwn(): void
    {
        $assistant = $this->user('admin_assistant', ['erp.access'], [$this->serra]);
        $items = $this->routines($assistant);
        self::assertContains('payroll_salary', array_column($items, 'routine'));
        self::assertContains('readings', array_column($items, 'routine'));
        self::assertNotContains('insurance', array_column($items, 'routine'), 'o seguro é do administrativo');
        self::assertSame(['own'], array_values(array_unique(array_column($items, 'mode'))));
    }

    public function testManagerFollowsTheFinanceSeesWhatWasLeftBehindAndTheTeam(): void
    {
        $financial = $this->user('financial', ['erp.access'], [$this->serra]);
        $manager = $this->user('manager', ['erp.access'], [$this->serra]);
        $items = $this->routines($manager);
        $byRoutine = $this->index($items);
        self::assertSame(['follow', false], [$byRoutine['invoices']['mode'], $byRoutine['invoices']['can_check']], 'acompanha o financeiro sem o Feito');
        self::assertSame('own', $byRoutine['insurance']['mode'], 'o seguro é dele');
        self::assertSame(['2026-12-11', '2027-01-10'], [$byRoutine['insurance']['starts_on'], $byRoutine['insurance']['due_on']]);
        self::assertSame('late', $byRoutine['deliveries']['mode'], 'do operacional, só o que ficou para trás');
        $readings = array_values(array_filter($items, static fn (array $i): bool => $i['routine'] === 'readings'));
        self::assertSame(['2026-11'], array_column($readings, 'period'), 'leitura no prazo não aparece para o gerente; a de novembro, atrasada, sim');

        // Quando o financeiro fecha, some também para o gerente.
        (new MyDayRoutines($this->pdo, new CondominiumScope($this->pdo)))->check($financial, 'payroll_salary', $this->serra, '2026-12');
        self::assertArrayNotHasKey('payroll_salary', $this->index($this->routines($manager)));

        $myDay = new MyDay($this->pdo, new CondominiumScope($this->pdo));
        $day = $myDay->day($manager, $this->today, $this->today);
        self::assertNotContains('invoices', array_column(array_filter($day['overdue'], static fn (array $i): bool => $i['kind'] === 'routine'), 'routine'), 'o vermelho dele é só o que é dele');
        $people = array_column($day['team_late'], 'count', 'person_id');
        self::assertArrayHasKey((int)$financial->id, $people, 'o atraso do financeiro aparece para o gerente');
        self::assertGreaterThanOrEqual(3, $people[(int)$financial->id]);
    }

    public function testGlobalAdminSeesEverythingAndTheSystem(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->prepare("INSERT INTO erp_bank_accounts (id, condominium_id, name, bank_code, branch, account_number, kind) VALUES (90, ?, 'Inter', '077', '0001', '1234567-8', 'corrente')")->execute([$this->serra]);
        $this->pdo->exec("INSERT INTO erp_bank_credentials (bank_account_id, adapter, secrets, certificate_expires_on) VALUES (90, 'inter', 'x', '2027-01-15')");
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $admin = $this->user('super_admin', ['erp.access', CondominiumScope::ALL_PERMISSION], []);
        $items = $this->index($this->routines($admin));
        self::assertSame('own', $items['bank_certificate']['mode']);
        self::assertSame('follow', $items['readings']['mode'], 'vê também o operacional no prazo');
        self::assertSame('follow', $items['payroll_salary']['mode']);
        $resident = $this->user('user', [], [$this->serra], 1);
        self::assertSame([], $this->routines($resident), 'morador nunca');
    }

    /** @return list<array<string, mixed>> */
    private function routines(User $user): array
    {
        return (new MyDayRoutines($this->pdo, new CondominiumScope($this->pdo)))->between($user, $this->today, new DateTimeImmutable('2027-01-03'));
    }

    /** @return array<string, array<string, mixed>> por rotina (a primeira de cada) ou pela chave rotina:condomínio:período */
    private function index(array $items, bool $byKey = false): array
    {
        $out = [];
        foreach ($items as $item) {
            $out[$byKey ? $item['key'] : $item['routine']] ??= $item;
        }
        return $out;
    }

    private function invoice(int $condo, string $competence, string $dueOn): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->prepare("INSERT INTO erp_invoices (condominium_id, invoice_type_id, competence, due_on, status) VALUES (?, 1, ?, ?, 'issued')")->execute([$condo, $competence, $dueOn]);
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare("INSERT INTO condominiums (name, status, city, state) VALUES (?, 'active', 'Belo Horizonte', 'MG')")->execute([$name]);
        return (int)$this->pdo->lastInsertId();
    }

    /** @param list<string> $permissions @param list<int> $condominiums */
    private function user(string $roleSlug, array $permissions, array $condominiums, int $level = 2): User
    {
        $userId = $this->createUser(['level' => $level]);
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

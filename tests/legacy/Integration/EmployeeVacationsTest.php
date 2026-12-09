<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\Erp\EmployeeVacationError;
use Source\Services\Erp\EmployeeVacations;
use Source\Services\Erp\MyDayRoutines;
use Source\Services\Erp\TimeClock;

/**
 * Férias dos funcionários (ADR 0809) no MariaDB de teste: marcar com as regras da CLT, escopo por condomínio, aviso e
 * pagamento que fecham o Meu Dia, já tirou, cancelar sem apagar, quem vê no Meu Dia e os dias no espelho do Ponto.
 * Exemplos de Minas Gerais: Edifício Serra do Curral (BH) e Residencial Pampulha.
 */
final class EmployeeVacationsTest extends TestCase
{
    private int $serra;
    private int $pampulha;
    private int $jose;
    private int $maria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->serra = $this->condominium('Edifício Serra do Curral');
        $this->pampulha = $this->condominium('Residencial Pampulha');
        $this->jose = $this->employee($this->serra, 'José da Silva', '2025-03-02');
        $this->maria = $this->employee($this->pampulha, 'Maria Aparecida', '2023-08-01');
    }

    public function testScheduleNoticeAndPaymentCloseTheMyDayAlerts(): void
    {
        $financial = $this->user('financial', ['erp.access', 'erp.vacations.view', 'erp.vacations.manage'], [$this->serra]);
        $service = new EmployeeVacations($this->pdo);
        $today = new DateTimeImmutable('2026-11-20');

        $result = $service->schedule($financial, ['employee_id' => $this->jose, 'accrual_start' => '2025-03-02', 'starts_on' => '2027-01-04', 'days' => 30], $today);
        $v = $result['vacation'];
        self::assertSame(['2027-01-04', '2027-02-02', '2027-02-03', '2026-12-05', '2027-01-02'], [$v['starts_on'], $v['ends_on'], $v['returns_on'], $v['notice_deadline'], $v['payment_deadline']]);
        self::assertSame([], $result['warnings']);
        self::assertSame('Edifício Serra do Curral', $v['condominium']['name']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_employee_vacations'")->fetchColumn());

        // Meu Dia do Financeiro em 20/11: "Avisar José" (45 dias antes de 04/01, prazo 05/12).
        $items = $this->vacationRoutines($financial, $today, new DateTimeImmutable('2026-12-31'));
        self::assertSame(['vacation_notice', 'vacation_payment'], array_column($items, 'routine'));
        self::assertSame(['2026-11-20', '2026-12-05', 'own', false], [$items[0]['starts_on'], $items[0]['due_on'], $items[0]['mode'], $items[0]['done']]);
        self::assertStringContainsString('condominio=' . $this->serra, $items[0]['link']);

        $service->notice($financial, (int)$v['id'], '2026-11-25', new DateTimeImmutable('2026-11-25'));
        $items = $this->vacationRoutines($financial, new DateTimeImmutable('2026-11-26'), new DateTimeImmutable('2026-12-31'));
        self::assertTrue($items[0]['done'], 'o aviso registrado fecha o alerta');

        $paid = $service->payment($financial, (int)$v['id'], '2026-12-30', new DateTimeImmutable('2026-12-30'));
        self::assertSame([], $paid['warnings']);
        $late = $service->notice($financial, (int)$v['id'], '2026-12-10', new DateTimeImmutable('2026-12-10'));
        self::assertStringContainsString('menos de 30 dias', $late['warnings'][0]);
    }

    public function testCltRulesBlockAndNothingIsSaved(): void
    {
        $financial = $this->user('financial', ['erp.access', 'erp.vacations.view', 'erp.vacations.manage'], [$this->serra]);
        $service = new EmployeeVacations($this->pdo);
        foreach ([
            ['starts_on' => '2026-02-20', 'days' => 30, 'msg' => 'ainda não completou'],
            ['starts_on' => '2026-07-06', 'days' => 10, 'sold_days' => 10, 'msg' => '14 dias'],
            ['starts_on' => '2026-07-06', 'days' => 4, 'msg' => 'pelo menos 5'],
            ['starts_on' => '2026-07-06', 'days' => 20, 'sold_days' => 11, 'msg' => 'no máximo 10'],
        ] as $case) {
            try {
                $service->schedule($financial, ['employee_id' => $this->jose, 'accrual_start' => '2025-03-02'] + $case);
                self::fail('devia recusar: ' . $case['msg']);
            } catch (EmployeeVacationError $error) {
                self::assertSame(422, $error->status);
                self::assertStringContainsString($case['msg'], $error->getMessage());
            }
        }
        try {
            $service->schedule($financial, ['employee_id' => $this->jose, 'accrual_start' => '2025-03-03', 'starts_on' => '2026-07-06', 'days' => 30]);
            self::fail('período que não existe');
        } catch (EmployeeVacationError $error) {
            self::assertStringContainsString('Período aquisitivo inválido', $error->getMessage());
        }
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_employee_vacations')->fetchColumn());

        // 14 + 16 em duas partes; a terceira já não cabe.
        $service->schedule($financial, ['employee_id' => $this->jose, 'accrual_start' => '2025-03-02', 'starts_on' => '2026-07-06', 'days' => 14], new DateTimeImmutable('2026-05-01'));
        $service->schedule($financial, ['employee_id' => $this->jose, 'accrual_start' => '2025-03-02', 'starts_on' => '2026-10-05', 'days' => 16], new DateTimeImmutable('2026-05-01'));
        $overview = $service->overview($financial, $this->serra, new DateTimeImmutable('2026-05-01'));
        $period = $overview['employees'][0]['periods'][0];
        self::assertSame(['scheduled', 0, 30, 2], [$period['situation'], $period['remaining_days'], $period['scheduled_days'], $period['parts']]);
    }

    public function testScopeIsByCondominiumAndCancelKeepsTheRecord(): void
    {
        $serraOnly = $this->user('financial', ['erp.access', 'erp.vacations.view', 'erp.vacations.manage'], [$this->serra]);
        $service = new EmployeeVacations($this->pdo);
        try {
            $service->schedule($serraOnly, ['employee_id' => $this->maria, 'accrual_start' => '2024-08-01', 'starts_on' => '2026-07-06', 'days' => 30]);
            self::fail('funcionário de outro condomínio');
        } catch (EmployeeVacationError $error) {
            self::assertSame(404, $error->status);
        }
        try {
            $service->overview($serraOnly, $this->pampulha);
            self::fail('condomínio fora do escopo');
        } catch (EmployeeVacationError $error) {
            self::assertSame(404, $error->status);
        }
        self::assertSame(['José da Silva'], array_column($service->overview($serraOnly, null)['employees'], 'name'), 'sem condomínio: só os do escopo');

        $v = $service->schedule($serraOnly, ['employee_id' => $this->jose, 'accrual_start' => '2025-03-02', 'starts_on' => '2026-07-06', 'days' => 30], new DateTimeImmutable('2026-05-01'))['vacation'];
        $service->cancel($serraOnly, (int)$v['id'], 'Funcionário pediu para trocar a data');
        $row = $this->pdo->query('SELECT status, cancel_reason FROM erp_employee_vacations WHERE id = ' . (int)$v['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['cancelled', 'Funcionário pediu para trocar a data'], [$row['status'], $row['cancel_reason']]);
        self::assertSame(30, $service->overview($serraOnly, $this->serra, new DateTimeImmutable('2026-05-01'))['employees'][0]['periods'][0]['remaining_days']);
    }

    public function testPreviousPeriodLeavesTheExpiredListAndManagerOnlyFollows(): void
    {
        $financial = $this->user('financial', ['erp.access', 'erp.vacations.view', 'erp.vacations.manage'], [$this->pampulha]);
        $manager = $this->user('manager', ['erp.access', 'erp.vacations.view'], [$this->pampulha]);
        $service = new EmployeeVacations($this->pdo);
        // Maria (admitida 01/08/2023), em 09/12/2026: o 1º período venceu em 31/07/2025 e o 2º em 31/07/2026.
        $day0 = new DateTimeImmutable('2026-12-09');
        self::assertSame(2, $service->overview($financial, $this->pampulha, $day0)['summary']['expired']);
        $service->previous($financial, ['employee_id' => $this->maria, 'accrual_start' => '2023-08-01']);
        $after = $service->overview($financial, $this->pampulha, $day0);
        self::assertSame(1, $after['summary']['expired'], 'o 1º período sai dos vencidos');
        self::assertSame(1, $after['employees'][0]['hidden_periods'], 'o período já resolvido fica fora da lista');

        // 2º período (01/08/2024–31/07/2025) vence em 31/07/2026: no Meu Dia de 01/06/2026 entra "Marcar as férias".
        $day = new DateTimeImmutable('2026-06-01');
        $mine = $this->vacationRoutines($financial, $day, $day->modify('+7 days'));
        self::assertSame(['vacation_due'], array_column($mine, 'routine'));
        self::assertSame(['own', '2026-05-18', '2026-06-02'], [$mine[0]['mode'], $mine[0]['starts_on'], $mine[0]['due_on']], '45 dias antes de 02/07/2026, prazo 30 dias antes');
        $follow = $this->vacationRoutines($manager, $day, $day->modify('+7 days'));
        self::assertSame(['follow'], array_column($follow, 'mode'), 'o gerente acompanha o financeiro');
    }

    public function testVacationDaysShowInTheTimeClockMirror(): void
    {
        $manager = $this->user('manager', ['erp.access', 'erp.vacations.view', 'erp.vacations.manage', 'erp.time_clock.view'], [$this->serra]);
        (new EmployeeVacations($this->pdo))->schedule($manager, ['employee_id' => $this->jose, 'accrual_start' => '2025-03-02', 'starts_on' => '2026-07-27', 'days' => 14], new DateTimeImmutable('2026-05-01'));
        $mirror = (new TimeClock($this->pdo))->mirrorFor($manager, 'employee', $this->jose, '2026-08');
        self::assertSame([['starts_on' => '2026-07-27', 'ends_on' => '2026-08-09', 'days' => 14]], $mirror['vacations']);
        self::assertSame(9, count($mirror['vacation_dates']));
        self::assertSame('2026-08-01', $mirror['vacation_dates'][0]);
    }

    /** @return list<array<string, mixed>> só as rotinas de férias */
    private function vacationRoutines(User $user, DateTimeImmutable $today, DateTimeImmutable $until): array
    {
        return array_values(array_filter((new MyDayRoutines($this->pdo))->between($user, $today, $until), static fn (array $r): bool => str_starts_with($r['routine'], 'vacation_')));
    }

    private function employee(int $condo, string $name, string $hired): int
    {
        $this->pdo->prepare("INSERT INTO erp_employees (condominium_id, job, name, document, hired_on, status) VALUES (?, 'porteiro', ?, '11144477735', ?, 'active')")->execute([$condo, $name, $hired]);
        return (int)$this->pdo->lastInsertId();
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

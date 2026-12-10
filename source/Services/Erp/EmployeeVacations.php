<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Support\Audit;

/**
 * Férias dos funcionários dos condomínios (ADR 0809, tela CN-027 e /api/v1/employee-vacations). As regras da CLT estão em
 * EmployeeVacationRules; aqui ficam o banco, o escopo por condomínio e a auditoria.
 *
 * - Quem: os funcionários próprios do condomínio (erp_employees, empregador = o condomínio), ativos ou desligados há
 *   menos de 1 ano (para lançar as últimas férias). Fora do escopo = 404 (EmployeeVacationError::notFound).
 * - Partes: marcar (schedule), lançar como tiradas antes do sistema (previous), registrar o aviso por escrito (notice),
 *   registrar o pagamento (payment) e cancelar (cancel, com motivo; nada é apagado).
 * - Meu Dia: myDayRaw() monta as rotinas "Avisar", "Pagar" e "Marcar" dos condomínios pedidos (MyDayRoutines, área
 *   Financeiro, porque férias são da folha).
 * - Ponto: inMonth() devolve as férias que caem no mês para o espelho (TimeClock).
 */
final class EmployeeVacations
{
    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * Funcionários do condomínio (ou de todos do escopo, com null) com os períodos e as férias.
     *
     * @return array{employees: list<array<string, mixed>>, summary: array<string, int>, today: string}
     */
    public function overview(User $user, ?int $condominiumId, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->format('Y-m-d');
        if ($condominiumId !== null && !$this->scope->canAccess($user, $condominiumId)) {
            throw EmployeeVacationError::notFound('Condomínio');
        }
        $ids = $condominiumId !== null ? [$condominiumId] : $this->scope->allowedIds($user);
        $employees = $this->employees($ids, $today);
        $vacations = $this->vacationsOf(array_column($employees, 'id'));
        $out = [];
        $summary = ['employees' => 0, 'due_soon' => 0, 'expired' => 0, 'notice_pending' => 0, 'payment_pending' => 0, 'on_vacation' => 0];
        foreach ($employees as $e) {
            $mine = $vacations[(int)$e['id']] ?? [];
            $row = $this->present($e, $mine, $today);
            $out[] = $row;
            $summary['employees']++;
            $summary['due_soon'] += count(array_filter($row['periods'], static fn (array $p): bool => $p['situation'] === 'due_soon'));
            $summary['expired'] += count(array_filter($row['periods'], static fn (array $p): bool => $p['situation'] === 'expired'));
            $summary['notice_pending'] += count(array_filter($row['vacations'], static fn (array $v): bool => $v['notice_pending']));
            $summary['payment_pending'] += count(array_filter($row['vacations'], static fn (array $v): bool => $v['payment_pending']));
            $summary['on_vacation'] += $row['on_vacation'] ? 1 : 0;
        }
        return ['employees' => $out, 'summary' => $summary, 'today' => $today];
    }

    /**
     * Marca uma parte das férias. Devolve a parte gravada e os avisos que não barram.
     *
     * @param array<string, mixed> $input employee_id, accrual_start, starts_on, days, sold_days?, absences?, notes?
     * @return array{vacation: array<string, mixed>, warnings: list<string>}
     */
    public function schedule(User $user, array $input, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->format('Y-m-d');
        $employee = $this->employeeFor($user, (int)($input['employee_id'] ?? 0));
        $period = $this->periodFor($employee, $input['accrual_start'] ?? null);
        $parts = $this->partsOf((int)$employee['id'], $period['accrual_start']);
        $new = [
            'starts_on' => EmployeeVacationRules::date($input['starts_on'] ?? null),
            'days' => self::int($input['days'] ?? 0),
            'sold_days' => self::int($input['sold_days'] ?? 0),
            'absences' => self::int($input['absences'] ?? 0),
        ];
        $errors = EmployeeVacationRules::errors($period, $parts, $new, $employee['terminated_on']);
        if ($errors !== []) {
            throw new EmployeeVacationError('validation_failed', implode(' ', $errors), 422, ['errors' => $errors]);
        }
        $start = (string)$new['starts_on'];
        $end = EmployeeVacationRules::endDate($start, $new['days']);
        $notes = self::notes($input['notes'] ?? null);
        $this->pdo->prepare('INSERT INTO erp_employee_vacations (condominium_id, employee_id, accrual_start, kind, starts_on, ends_on, days, sold_days, absences, notes, created_by, updated_by)
            VALUES (?, ?, ?, \'scheduled\', ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([(int)$employee['condominium_id'], (int)$employee['id'], $period['accrual_start'], $start, $end, $new['days'], $new['sold_days'], $new['absences'], $notes, (int)$user->id, (int)$user->id]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_employee_vacations', $id, null, ['employee_id' => (int)$employee['id'], 'accrual_start' => $period['accrual_start'],
            'starts_on' => $start, 'ends_on' => $end, 'days' => $new['days'], 'sold_days' => $new['sold_days'], 'absences' => $new['absences']]);
        $holidays = $this->holidays((int)$employee['condominium_id'], (int)substr($start, 0, 4));
        return ['vacation' => $this->find($user, $id), 'warnings' => EmployeeVacationRules::warnings($period, $start, $new['days'], $today, $holidays)];
    }

    /** Lança o período como já tirado antes do sistema (sem datas): sai dos alertas e da lista do que falta. */
    public function previous(User $user, array $input): array
    {
        $employee = $this->employeeFor($user, (int)($input['employee_id'] ?? 0));
        $period = $this->periodFor($employee, $input['accrual_start'] ?? null);
        if ($this->partsOf((int)$employee['id'], $period['accrual_start']) !== []) {
            throw new EmployeeVacationError('validation_failed', 'Este período já tem férias lançadas. Cancele as partes antes de lançá-lo como tirado.');
        }
        if ($period['accrual_end'] >= (new DateTimeImmutable('today'))->format('Y-m-d')) {
            throw new EmployeeVacationError('validation_failed', 'O período aquisitivo ainda não terminou.');
        }
        $this->pdo->prepare('INSERT INTO erp_employee_vacations (condominium_id, employee_id, accrual_start, kind, days, notes, created_by, updated_by)
            VALUES (?, ?, ?, \'previous\', 0, ?, ?, ?)')
            ->execute([(int)$employee['condominium_id'], (int)$employee['id'], $period['accrual_start'], self::notes($input['notes'] ?? null) ?? 'Tiradas antes do sistema', (int)$user->id, (int)$user->id]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_employee_vacations', $id, null, ['employee_id' => (int)$employee['id'], 'accrual_start' => $period['accrual_start'], 'kind' => 'previous']);
        return $this->find($user, $id);
    }

    /** Registra o dia em que o funcionário recebeu o aviso por escrito (CLT art. 135). */
    public function notice(User $user, int $id, mixed $date, ?DateTimeImmutable $today = null): array
    {
        return $this->stamp($user, $id, 'notice_on', $date, $today);
    }

    /** Registra o dia em que as férias + 1/3 foram pagas (CLT art. 145). */
    public function payment(User $user, int $id, mixed $date, ?DateTimeImmutable $today = null): array
    {
        return $this->stamp($user, $id, 'paid_on', $date, $today);
    }

    /** Cancela uma parte (ou o lançamento de antes do sistema). Nada é apagado; o motivo fica. */
    public function cancel(User $user, int $id, mixed $reason): array
    {
        $row = $this->rowFor($user, $id);
        $reason = trim((string)$reason);
        if (mb_strlen($reason) < 3) {
            throw new EmployeeVacationError('validation_failed', 'Escreva o motivo do cancelamento.');
        }
        $this->pdo->prepare("UPDATE erp_employee_vacations SET status = 'cancelled', cancel_reason = ?, updated_by = ? WHERE id = ?")
            ->execute([mb_substr($reason, 0, 255), (int)$user->id, $id]);
        Audit::record('update', 'erp_employee_vacations', $id, ['status' => 'active'], ['status' => 'cancelled', 'reason' => mb_substr($reason, 0, 255)]);
        return ['id' => $id, 'cancelled' => true, 'employee_id' => (int)$row['employee_id']];
    }

    /** Uma parte, com o funcionário e o condomínio (para a API e para o aviso impresso). */
    public function find(User $user, int $id): array
    {
        $row = $this->rowFor($user, $id);
        $stmt = $this->pdo->prepare("SELECT e.id, e.name, e.job, e.document, e.hired_on, e.terminated_on, e.condominium_id, c.name AS condominium, c.legal_name, c.document AS condominium_document, c.city, c.state
            FROM erp_employees e JOIN condominiums c ON c.id = e.condominium_id WHERE e.id = ?");
        $stmt->execute([(int)$row['employee_id']]);
        $e = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $period = EmployeeVacationRules::periodStarting((string)$e['hired_on'], (string)$row['accrual_start']);
        return self::presentVacation($row, (new DateTimeImmutable('today'))->format('Y-m-d')) + [
            'employee' => ['id' => (int)$e['id'], 'name' => (string)$e['name'], 'job' => self::job($e['job'] ?? ''), 'document_masked' => TimeClockRules::maskCpf(TimeClockRules::cpf($e['document'] ?? null)),
                'hired_on' => (string)$e['hired_on']],
            'condominium' => ['id' => (int)$e['condominium_id'], 'name' => (string)$e['condominium'], 'legal_name' => (string)($e['legal_name'] ?: $e['condominium']),
                'document' => $e['condominium_document'], 'city' => $e['city'], 'state' => $e['state']],
            'accrual_end' => $period['accrual_end'] ?? null,
            'concessive_end' => $period['concessive_end'] ?? null,
        ];
    }

    /**
     * Férias ativas de um funcionário que tocam o mês AAAA-MM (espelho do ponto).
     *
     * @return list<array{starts_on:string, ends_on:string, days:int, dates:list<string>}>
     */
    public function inMonth(int $employeeId, string $month): array
    {
        $first = $month . '-01';
        $last = (new DateTimeImmutable($first))->modify('last day of this month')->format('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT starts_on, ends_on, days FROM erp_employee_vacations
            WHERE employee_id = ? AND status = 'active' AND kind = 'scheduled' AND starts_on <= ? AND ends_on >= ? ORDER BY starts_on");
        $stmt->execute([$employeeId, $last, $first]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $dates = [];
            for ($d = new DateTimeImmutable(max($first, (string)$r['starts_on'])); $d->format('Y-m-d') <= min($last, (string)$r['ends_on']); $d = $d->modify('+1 day')) {
                $dates[] = $d->format('Y-m-d');
            }
            $out[] = ['starts_on' => (string)$r['starts_on'], 'ends_on' => (string)$r['ends_on'], 'days' => (int)$r['days'], 'dates' => $dates];
        }
        return $out;
    }

    /**
     * Rotinas do Meu Dia (formato bruto de MyDayRoutines) dos funcionários dos condomínios pedidos.
     *
     * @param array<int, string> $names condomínio => nome (só os ativos)
     * @return list<array<string, mixed>>
     */
    public function myDayRaw(array $names, DateTimeImmutable $today): array
    {
        if ($names === []) {
            return [];
        }
        $t = $today->format('Y-m-d');
        $employees = $this->employees(array_keys($names), $t);
        $vacations = $this->vacationsOf(array_column($employees, 'id'));
        $raw = [];
        foreach ($employees as $e) {
            foreach (EmployeeVacationRules::routines([
                'id' => (int)$e['id'], 'name' => (string)$e['name'], 'condominium_id' => (int)$e['condominium_id'],
                'hired_on' => (string)$e['hired_on'], 'terminated_on' => $e['terminated_on'],
            ], $vacations[(int)$e['id']] ?? [], $t) as $r) {
                $raw[] = $r + ['condominium' => $names[(int)$e['condominium_id']] ?? '', 'link' => self::link((int)$e['condominium_id'], (int)$e['id'])];
            }
        }
        return $raw;
    }

    public const ROUTE = '/operacional/ferias';

    /** Link da tela de férias com o condomínio da barra trocado e a linha do funcionário (regra pura). */
    public static function link(int $condominiumId, int $employeeId): string
    {
        return self::ROUTE . '?condominio=' . $condominiumId . '#funcionario-' . $employeeId;
    }

    // ---------------------------------------------------------------- internos

    /** @param list<int> $ids @return list<array<string, mixed>> */
    private function employees(array $ids, string $today): array
    {
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $since = (new DateTimeImmutable($today))->modify('-1 year')->format('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT e.id, e.condominium_id, c.name AS condominium, e.name, e.job, e.shift, e.hired_on, e.terminated_on
            FROM erp_employees e JOIN condominiums c ON c.id = e.condominium_id AND c.status = 'active'
            WHERE e.condominium_id IN ({$in}) AND e.deleted_at IS NULL AND (e.terminated_on IS NULL OR e.terminated_on >= ?)
              AND (e.status = 'active' OR e.terminated_on IS NOT NULL)
            ORDER BY c.name, e.name, e.id");
        $stmt->execute([$since]);
        return array_map(static function (array $r): array {
            $r['hired_on'] = substr((string)$r['hired_on'], 0, 10);
            $r['terminated_on'] = $r['terminated_on'] !== null ? substr((string)$r['terminated_on'], 0, 10) : null;
            return $r;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @param list<int|string> $employeeIds @return array<int, list<array<string, mixed>>> partes ativas por funcionário */
    private function vacationsOf(array $employeeIds): array
    {
        if ($employeeIds === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $employeeIds));
        $out = [];
        foreach ($this->pdo->query("SELECT * FROM erp_employee_vacations WHERE employee_id IN ({$in}) AND status = 'active' ORDER BY accrual_start, starts_on, id")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[(int)$r['employee_id']][] = self::normalize($r);
        }
        return $out;
    }

    /** @return list<array<string, mixed>> partes ativas de um período */
    private function partsOf(int $employeeId, string $accrualStart): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM erp_employee_vacations WHERE employee_id = ? AND accrual_start = ? AND status = 'active' ORDER BY starts_on, id");
        $stmt->execute([$employeeId, $accrualStart]);
        return array_map([self::class, 'normalize'], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    private static function normalize(array $r): array
    {
        foreach (['accrual_start', 'starts_on', 'ends_on', 'notice_on', 'paid_on'] as $k) {
            $r[$k] = isset($r[$k]) && $r[$k] !== null ? substr((string)$r[$k], 0, 10) : null;
        }
        foreach (['id', 'employee_id', 'condominium_id', 'days', 'sold_days', 'absences'] as $k) {
            $r[$k] = (int)$r[$k];
        }
        return $r;
    }

    private function present(array $e, array $vacations, string $today): array
    {
        $byPeriod = [];
        foreach ($vacations as $v) {
            $byPeriod[$v['accrual_start']][] = $v;
        }
        $periods = [];
        foreach (EmployeeVacationRules::periods((string)$e['hired_on'], $today, $e['terminated_on']) as $p) {
            $periods[] = EmployeeVacationRules::summarize($p, $byPeriod[$p['accrual_start']] ?? [], $today);
        }
        // Os mais antigos já tirados ficam fora da lista: mostra os que ainda pedem algo e os dois últimos.
        $open = array_values(array_filter($periods, static fn (array $p): bool => !in_array($p['situation'], ['taken', 'none'], true)));
        $shown = array_values(array_unique(array_merge(array_slice($periods, -2), $open), SORT_REGULAR));
        usort($shown, static fn (array $a, array $b): int => strcmp($a['accrual_start'], $b['accrual_start']));
        $list = array_map(static fn (array $v): array => self::presentVacation($v, $today), array_values(array_filter($vacations, static fn (array $v): bool => $v['kind'] === 'scheduled')));
        usort($list, static fn (array $a, array $b): int => strcmp((string)$b['starts_on'], (string)$a['starts_on']));
        $onVacation = array_filter($list, static fn (array $v): bool => $v['starts_on'] <= $today && $v['ends_on'] >= $today) !== [];
        return [
            'id' => (int)$e['id'],
            'name' => (string)$e['name'],
            'job' => self::job($e['job']),
            'shift' => $e['shift'] ?? null,
            'condominium_id' => (int)$e['condominium_id'],
            'condominium' => (string)$e['condominium'],
            'hired_on' => (string)$e['hired_on'],
            'terminated_on' => $e['terminated_on'],
            'on_vacation' => $onVacation,
            'periods' => $shown,
            'hidden_periods' => count($periods) - count($shown),
            'vacations' => $list,
        ];
    }

    private static function presentVacation(array $v, string $today): array
    {
        $v = self::normalize($v);
        $scheduled = $v['kind'] === 'scheduled' && $v['starts_on'] !== null && ($v['status'] ?? 'active') === 'active';
        $start = (string)$v['starts_on'];
        return [
            'id' => $v['id'],
            'employee_id' => $v['employee_id'],
            'condominium_id' => $v['condominium_id'],
            'accrual_start' => $v['accrual_start'],
            'kind' => $v['kind'],
            'starts_on' => $v['starts_on'],
            'ends_on' => $v['ends_on'],
            'returns_on' => $scheduled ? (new DateTimeImmutable((string)$v['ends_on']))->modify('+1 day')->format('Y-m-d') : null,
            'days' => $v['days'],
            'sold_days' => $v['sold_days'],
            'absences' => $v['absences'],
            'notice_on' => $v['notice_on'],
            'notice_deadline' => $scheduled ? EmployeeVacationRules::noticeDeadline($start) : null,
            'notice_pending' => $scheduled && $v['notice_on'] === null && $start >= $today,
            'paid_on' => $v['paid_on'],
            'payment_deadline' => $scheduled ? EmployeeVacationRules::paymentDeadline($start) : null,
            'payment_pending' => $scheduled && $v['paid_on'] === null && $start >= $today,
            'notes' => $v['notes'] ?? null,
            'status' => $v['status'] ?? 'active',
        ];
    }

    private function stamp(User $user, int $id, string $column, mixed $date, ?DateTimeImmutable $today): array
    {
        $row = $this->rowFor($user, $id);
        if ($row['kind'] !== 'scheduled' || $row['status'] !== 'active') {
            throw new EmployeeVacationError('validation_failed', 'Só dá para registrar nas férias marcadas e ativas.');
        }
        $value = EmployeeVacationRules::date($date);
        $todayKey = ($today ?? new DateTimeImmutable('today'))->format('Y-m-d');
        if ($value === null || $value > $todayKey) {
            throw new EmployeeVacationError('validation_failed', 'Informe uma data válida, até hoje.');
        }
        $this->pdo->prepare("UPDATE erp_employee_vacations SET {$column} = ?, updated_by = ? WHERE id = ?")->execute([$value, (int)$user->id, $id]);
        Audit::record('update', 'erp_employee_vacations', $id, [$column => $row[$column] ?? null], [$column => $value]);
        $out = $this->find($user, $id);
        $warnings = [];
        if ($column === 'notice_on' && $value > EmployeeVacationRules::noticeDeadline((string)$row['starts_on'])) {
            $warnings[] = 'O aviso foi dado com menos de 30 dias de antecedência (CLT art. 135). Guarde o aviso assinado pelo funcionário.';
        }
        if ($column === 'paid_on' && $value > EmployeeVacationRules::paymentDeadline((string)$row['starts_on'])) {
            $warnings[] = 'O pagamento foi depois do prazo de 2 dias antes do início (CLT art. 145).';
        }
        return ['vacation' => $out, 'warnings' => $warnings];
    }

    /** @return array<string, mixed> a linha da parte, conferindo o escopo */
    private function rowFor(User $user, int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_employee_vacations WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw EmployeeVacationError::notFound('Férias');
        }
        return self::normalize($row);
    }

    /** @return array<string, mixed> o funcionário do escopo */
    private function employeeFor(User $user, int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT id, condominium_id, name, hired_on, terminated_on, status FROM erp_employees WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw EmployeeVacationError::notFound('Funcionário');
        }
        $row['hired_on'] = substr((string)$row['hired_on'], 0, 10);
        $row['terminated_on'] = $row['terminated_on'] !== null ? substr((string)$row['terminated_on'], 0, 10) : null;
        return $row;
    }

    private function periodFor(array $employee, mixed $accrualStart): array
    {
        $start = EmployeeVacationRules::date($accrualStart);
        $period = $start !== null ? EmployeeVacationRules::periodStarting((string)$employee['hired_on'], $start) : null;
        if ($period === null) {
            throw new EmployeeVacationError('validation_failed', 'Período aquisitivo inválido para a data de admissão do funcionário.');
        }
        return $period;
    }

    /** @return list<string> feriados nacionais, do estado e da cidade do condomínio */
    private function holidays(int $condominiumId, int $year): array
    {
        $local = [];
        try {
            $local = (new LocalHolidays($this->pdo))->datesForCondominium($condominiumId, $year, $year + 1);
        } catch (\Throwable) {
            $local = [];
        }
        return array_merge(AccountabilityDeadline::holidays($year), AccountabilityDeadline::holidays($year + 1), $local);
    }

    private static function int(mixed $value): int
    {
        $v = filter_var($value, FILTER_VALIDATE_INT);
        return $v === false ? -1 : (int)$v;
    }

    private static function notes(mixed $value): ?string
    {
        $text = trim(strip_tags((string)$value));
        return $text === '' ? null : mb_substr($text, 0, 255);
    }

    public static function job(mixed $job): string
    {
        $text = str_replace(['_', '-'], ' ', trim((string)$job));
        return $text === '' ? 'Funcionário' : mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}

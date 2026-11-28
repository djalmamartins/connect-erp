<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Team\TeamPush;
use Source\Support\Access;
use Source\Support\Audit;

/**
 * Visitas da quinzena (ADR 0689, pedido do Djalma em 28/11/2026): "de 15 em 15 dias tem que passar em todos os prédios,
 * agendar todos e dar fechamento nisso".
 *
 * A quinzena é a do calendário: dias 1 a 15 e dia 16 ao fim do mês. Para cada condomínio ativo do acesso de quem vê:
 * - Feita: vistoria concluída no condomínio dentro da quinzena, ou visita (compromisso do tipo Visita) concluída nela.
 * - Em andamento: vistoria começada e ainda não concluída.
 * - Agendada: visita marcada na quinzena, ainda em aberto. Se o dia passou: Agendada, mas atrasada.
 * - Falta: nada disso. Quando a quinzena termina, vira "Ficou sem visita" no fechamento.
 *
 * Agendar os que faltam marca uma Visita por condomínio no Meu Dia de quem vai, nos dias úteis que restam na quinzena
 * (sem fim de semana nem feriado nacional), poucas por dia, uma depois da outra. Concluir a vistoria do condomínio
 * conclui a visita marcada dele na quinzena (InspectionService::complete).
 */
final class VisitCycle
{
    public const DEFAULT_PER_DAY = 3;
    public const DEFAULT_START = '09:00';
    public const DEFAULT_MINUTES = 60;
    /** Intervalo entre uma visita e a próxima no mesmo dia (deslocamento). */
    public const GAP_MINUTES = 30;
    private const STATUS_LABELS = [
        'done' => 'Feita', 'in_progress' => 'Em andamento', 'scheduled' => 'Agendada', 'late' => 'Agendada, atrasada',
        'missing' => 'Falta', 'missed' => 'Ficou sem visita',
    ];

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * A quinzena que contém o dia.
     *
     * @return array{key:string, half:int, start:string, end:string, label:string, previous:string, next:string}
     */
    public static function period(DateTimeImmutable $date): array
    {
        $date = $date->setTime(0, 0);
        $months = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $half = (int)$date->format('j') <= 15 ? 1 : 2;
        $start = $half === 1 ? $date->modify('first day of this month') : $date->setDate((int)$date->format('Y'), (int)$date->format('n'), 16);
        $end = $half === 1 ? $start->setDate((int)$start->format('Y'), (int)$start->format('n'), 15) : $date->modify('last day of this month');
        $previous = $start->modify('-1 day');
        $next = $end->modify('+1 day');
        return [
            'key' => $date->format('Y-m') . '-' . $half, 'half' => $half,
            'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'),
            'label' => ($half === 1 ? '1ª' : '2ª') . ' quinzena de ' . $months[(int)$date->format('n') - 1] . ' de ' . $date->format('Y')
                . ' (' . $start->format('d/m') . ' a ' . $end->format('d/m') . ')',
            'previous' => $previous->format('Y-m') . '-' . ((int)$previous->format('j') <= 15 ? 1 : 2),
            'next' => $next->format('Y-m') . '-' . ((int)$next->format('j') <= 15 ? 1 : 2),
        ];
    }

    /** "2026-11-2" → um dia da quinzena; inválido → null. */
    public static function fromKey(string $key): ?DateTimeImmutable
    {
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])-([12])$/', $key, $m)) {
            return null;
        }
        return new DateTimeImmutable(sprintf('%s-%s-%s', $m[1], $m[2], $m[3] === '1' ? '01' : '16'));
    }

    /**
     * Dias úteis de $from a $to (sem sábado, domingo e feriado nacional). Função pura.
     *
     * @return list<string>
     */
    public static function businessDays(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $out = [];
        for ($d = $from->setTime(0, 0); $d <= $to; $d = $d->modify('+1 day')) {
            if (AccountabilityDeadline::isBusinessDay($d)) {
                $out[] = $d->format('Y-m-d');
            }
        }
        return $out;
    }

    /**
     * Distribui $count visitas nos dias, no máximo $perDay por dia; se não couber, aumenta por igual. Função pura.
     *
     * @param list<string> $days
     * @return list<array{date:string, start:string, end:string}> um horário por visita, na ordem
     */
    public static function slots(int $count, array $days, int $perDay, string $start, int $minutes): array
    {
        if ($count <= 0 || $days === []) {
            return [];
        }
        $perDay = max($perDay, (int)ceil($count / count($days)));
        [$h, $m] = array_map('intval', explode(':', $start));
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $day = $days[intdiv($i, $perDay)];
            $offset = ($h * 60 + $m) + ($i % $perDay) * ($minutes + self::GAP_MINUTES);
            $offset = min($offset, 23 * 60 + 59 - $minutes);
            $end = $offset + $minutes;
            $out[] = ['date' => $day, 'start' => sprintf('%02d:%02d', intdiv($offset, 60), $offset % 60), 'end' => sprintf('%02d:%02d', intdiv($end, 60), $end % 60)];
        }
        return $out;
    }

    /**
     * A quinzena de todos os condomínios do acesso de quem vê.
     *
     * @return array<string, mixed>
     */
    public function overview(User $viewer, DateTimeImmutable $date, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $period = self::period($date);
        $todayKey = $today->format('Y-m-d');
        $closed = $period['end'] < $todayKey;
        $ids = $this->scope->allowedIds($viewer);
        $rows = [];
        if ($ids !== []) {
            $in = implode(',', array_map('intval', $ids));
            $from = $period['start'] . ' 00:00:00';
            $to = (new DateTimeImmutable($period['end']))->modify('+1 day')->format('Y-m-d 00:00:00');
            $condos = $this->pdo->query("SELECT c.id, c.name, CONCAT_WS(', ', NULLIF(CONCAT_WS(', ', c.street, c.number), ''), c.district, c.city) AS address
                FROM condominiums c WHERE c.status = 'active' AND c.id IN ({$in}) ORDER BY c.name")->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $done = $this->pdo->prepare("SELECT i.condominium_id, MAX(i.completed_at) AS at, MAX(i.id) AS id FROM inspections i
                WHERE i.status = 'completed' AND i.completed_at >= :from AND i.completed_at < :to AND i.condominium_id IN ({$in}) GROUP BY i.condominium_id");
            $done->execute(['from' => $from, 'to' => $to]);
            $inspections = [];
            foreach ($done->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $inspections[(int)$r['condominium_id']] = ['at' => (string)$r['at'], 'id' => (int)$r['id']];
            }
            // Vistoria em andamento só conta na quinzena de hoje.
            $open = $closed ? [] : ($this->pdo->query("SELECT condominium_id, MAX(id) AS id FROM inspections WHERE status = 'in_progress' AND condominium_id IN ({$in}) GROUP BY condominium_id")
                ->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
            $last = $this->pdo->query("SELECT condominium_id, MAX(completed_at) FROM inspections WHERE status = 'completed' AND condominium_id IN ({$in}) GROUP BY condominium_id")
                ->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

            $events = $this->pdo->prepare("SELECT e.id, e.condominium_id, e.starts_at, e.status, e.assigned_to,
                    NULLIF(TRIM(CONCAT(u.first_name, ' ', u.last_name)), '') AS person
                FROM studio_calendar_events e LEFT JOIN users u ON u.id = e.assigned_to
                WHERE e.type = 'visit' AND e.status IN ('scheduled', 'completed') AND e.starts_at >= :from AND e.starts_at < :to
                  AND e.condominium_id IN ({$in}) ORDER BY e.starts_at, e.id");
            $events->execute(['from' => $from, 'to' => $to]);
            $visitDone = [];
            $visitPlanned = [];
            foreach ($events->fetchAll(PDO::FETCH_ASSOC) ?: [] as $e) {
                $row = ['id' => (int)$e['id'], 'starts_at' => (string)$e['starts_at'], 'date' => substr((string)$e['starts_at'], 0, 10),
                    'start' => substr((string)$e['starts_at'], 11, 5), 'person_id' => $e['assigned_to'] !== null ? (int)$e['assigned_to'] : null,
                    'person' => $e['person'] !== null ? (string)$e['person'] : null];
                $cid = (int)$e['condominium_id'];
                if ($e['status'] === 'completed') {
                    $visitDone[$cid] ??= $row;
                } else {
                    $visitPlanned[$cid] ??= $row;
                }
            }

            foreach ($condos as $c) {
                $id = (int)$c['id'];
                $planned = $visitPlanned[$id] ?? null;
                $status = match (true) {
                    isset($inspections[$id]) || isset($visitDone[$id]) => 'done',
                    isset($open[$id]) => 'in_progress',
                    $planned !== null && $planned['date'] < $todayKey => 'late',
                    $planned !== null => 'scheduled',
                    $closed => 'missed',
                    default => 'missing',
                };
                $doneAt = isset($inspections[$id]) ? $inspections[$id]['at'] : ($visitDone[$id]['starts_at'] ?? null);
                $rows[] = [
                    'condominium_id' => $id, 'condominium' => (string)$c['name'], 'address' => (string)($c['address'] ?? ''),
                    'status' => $status, 'status_label' => self::STATUS_LABELS[$status],
                    'done_at' => $doneAt, 'inspection_id' => $inspections[$id]['id'] ?? null,
                    'open_inspection_id' => isset($open[$id]) ? (int)$open[$id] : null,
                    'visit' => $planned ?? ($visitDone[$id] ?? null),
                    'last_visit_at' => isset($last[$id]) ? (string)$last[$id] : null,
                    'days_since_last' => isset($last[$id]) ? (int)(new DateTimeImmutable(substr((string)$last[$id], 0, 10)))->diff($today)->format('%a') : null,
                ];
            }
        }
        $order = ['late' => 0, 'missing' => 1, 'missed' => 1, 'in_progress' => 2, 'scheduled' => 3, 'done' => 4];
        usort($rows, static fn(array $a, array $b): int => [$order[$a['status']], $a['visit']['starts_at'] ?? '', $a['condominium']]
            <=> [$order[$b['status']], $b['visit']['starts_at'] ?? '', $b['condominium']]);
        $count = static fn(array $statuses): int => count(array_filter($rows, static fn(array $r): bool => in_array($r['status'], $statuses, true)));
        $total = count($rows);
        $doneCount = $count(['done']);
        $remaining = $closed ? [] : self::businessDays(max($today, new DateTimeImmutable($period['start'])), new DateTimeImmutable($period['end']));
        return [
            'period' => $period + ['closed' => $closed, 'current' => $period['start'] <= $todayKey && $todayKey <= $period['end'],
                'business_days_left' => count($remaining)],
            'summary' => [
                'total' => $total, 'done' => $doneCount, 'in_progress' => $count(['in_progress']),
                'scheduled' => $count(['scheduled']), 'late' => $count(['late']), 'missing' => $count(['missing', 'missed']),
                'percent' => $total > 0 ? (int)floor($doneCount * 100 / $total) : 0,
            ],
            'rows' => $rows,
            'can_schedule' => !$closed && $count(['missing']) > 0 && $remaining !== [],
            'can_schedule_team' => Access::can(MyDay::TEAM, $viewer),
        ];
    }

    /**
     * Agenda uma Visita para cada condomínio que falta na quinzena.
     *
     * @param array<string, mixed> $input period (AAAA-MM-1|2), assigned_to, start (HH:MM), per_day, minutes, condominium_ids (opcional)
     * @return array{created:int, days:list<string>, assigned_to:int}
     * @throws MyDayError
     */
    public function schedule(User $viewer, array $input, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $date = self::fromKey((string)($input['period'] ?? '')) ?? $today;
        $errors = [];
        $assignee = (int)(filter_var($input['assigned_to'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: (int)$viewer->id);
        $myDay = new MyDay($this->pdo, $this->scope);
        if ($assignee !== (int)$viewer->id) {
            if (!$myDay->canSeeTeam($viewer)) {
                $errors['assigned_to'] = 'Você só pode agendar visitas para você.';
            } elseif (!in_array($assignee, array_column($myDay->team(), 'id'), true)) {
                $errors['assigned_to'] = 'Escolha alguém da equipe.';
            }
        }
        $start = (string)($input['start'] ?? self::DEFAULT_START);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start)) {
            $errors['start'] = 'Informe a hora da primeira visita (ex.: 09:00).';
        }
        $perDay = (int)($input['per_day'] ?? self::DEFAULT_PER_DAY);
        if ($perDay < 1 || $perDay > 8) {
            $errors['per_day'] = 'De 1 a 8 visitas por dia.';
        }
        $minutes = (int)($input['minutes'] ?? self::DEFAULT_MINUTES);
        if ($minutes < 15 || $minutes > 240) {
            $errors['minutes'] = 'Cada visita de 15 a 240 minutos.';
        }
        if ($errors !== []) {
            throw MyDayError::invalid($errors);
        }
        $overview = $this->overview($viewer, $date, $today);
        if ($overview['period']['closed']) {
            throw MyDayError::invalid(['period' => 'Essa quinzena já terminou. Agende na quinzena atual.']);
        }
        $only = array_values(array_filter(array_map('intval', (array)($input['condominium_ids'] ?? []))));
        $targets = array_values(array_filter($overview['rows'], static fn(array $r): bool => $r['status'] === 'missing'
            && ($only === [] || in_array($r['condominium_id'], $only, true))));
        if ($targets === []) {
            throw MyDayError::invalid(['condominium_ids' => 'Todos os prédios já estão com visita feita ou agendada nesta quinzena.']);
        }
        $days = self::businessDays(max($today, new DateTimeImmutable($overview['period']['start'])), new DateTimeImmutable($overview['period']['end']));
        if ($days === []) {
            throw MyDayError::invalid(['period' => 'Não sobrou dia útil nesta quinzena.']);
        }
        $slots = self::slots(count($targets), $days, $perDay, $start, $minutes);
        $insert = $this->pdo->prepare("INSERT INTO studio_calendar_events (title, description, starts_at, ends_at, type, status, assigned_to, condominium_id, created_by)
            VALUES (?, ?, ?, ?, 'visit', 'scheduled', ?, ?, ?)");
        $this->pdo->beginTransaction();
        try {
            foreach ($targets as $i => $row) {
                $slot = $slots[$i];
                $insert->execute(['Visita – ' . $row['condominium'], 'Visita da ' . $overview['period']['label'] . '.',
                    $slot['date'] . ' ' . $slot['start'] . ':00', $slot['date'] . ' ' . $slot['end'] . ':00', $assignee, $row['condominium_id'], (int)$viewer->id]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        $usedDays = array_values(array_unique(array_column($slots, 'date')));
        Audit::record('create', 'studio_calendar_events', null, null, ['visit_cycle' => $overview['period']['key'], 'created' => count($targets),
            'assigned_to' => $assignee, 'days' => $usedDays]);
        if ($assignee !== (int)$viewer->id) {
            $this->notify($assignee, $viewer, count($targets), $overview['period'], $usedDays[0]);
        }
        return ['created' => count($targets), 'days' => $usedDays, 'assigned_to' => $assignee];
    }

    /**
     * Vistoria concluída: conclui a visita marcada do condomínio na quinzena da conclusão (em aberto, até o fim dela).
     * @return int quantas visitas foram concluídas
     */
    public function inspectionCompleted(int $inspectionId): int
    {
        $stmt = $this->pdo->prepare("SELECT condominium_id, completed_at FROM inspections WHERE id = ? AND status = 'completed'");
        $stmt->execute([$inspectionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $row['completed_at'] === null) {
            return 0;
        }
        $period = self::period(new DateTimeImmutable((string)$row['completed_at']));
        $update = $this->pdo->prepare("UPDATE studio_calendar_events SET status = 'completed'
            WHERE type = 'visit' AND status = 'scheduled' AND condominium_id = ? AND starts_at >= ? AND starts_at < ?");
        $update->execute([(int)$row['condominium_id'], $period['start'] . ' 00:00:00', (new DateTimeImmutable($period['end']))->modify('+1 day')->format('Y-m-d 00:00:00')]);
        $count = $update->rowCount();
        if ($count > 0) {
            Audit::record('update', 'studio_calendar_events', null, null, ['visit_cycle' => $period['key'], 'completed_by_inspection' => $inspectionId, 'count' => $count]);
        }
        return $count;
    }

    /** Um aviso só no celular de quem recebeu as visitas (o push por compromisso pula as visitas). */
    private function notify(int $userId, User $viewer, int $count, array $period, string $firstDay): void
    {
        if (!class_exists(TeamPush::class)) {
            return;
        }
        try {
            $who = trim((string)$viewer->first_name) ?: 'A equipe';
            (new TeamPush())->send($userId, MyDayPush::APP, 'Visitas da quinzena', "{$who} agendou {$count} " . ($count === 1 ? 'visita' : 'visitas')
                . ' para você a partir de ' . date('d/m', (int)strtotime($firstDay)) . '.', ['app' => MyDayPush::APP, 'kind' => 'visits', 'date' => $firstDay, 'period' => $period['key']]);
        } catch (\Throwable) {
            // Sem push não desfaz o agendamento.
        }
    }
}

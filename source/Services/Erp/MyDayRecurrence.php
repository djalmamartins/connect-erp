<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Support\Access;
use Source\Support\Audit;

/**
 * Tarefas que se repetem no Meu Dia (ADR 0689, pedido do Djalma em 28/11/2026): "emissão dos boletos todo dia 28",
 * "leitura de água e gás todo dia 28", "conferir a portaria de segunda a sexta".
 *
 * A regra fica em my_day_recurrences e cada ocorrência vira um compromisso comum (studio_calendar_events), com
 * recurrence_id e occurs_on. Assim tudo o que já existe vale para ela: Concluir, Adiar, lembrete 15 min antes, push,
 * "ficou para trás" em vermelho. As ocorrências são criadas com HORIZON_DAYS de antecedência: ao salvar, ao abrir o
 * Meu Dia da pessoa e pela rotina diária (tools/my-day-recurrences.php). A chave única (recurrence_id, occurs_on) faz
 * a rotina poder rodar quantas vezes for sem duplicar, e uma ocorrência adiada não é recriada no dia original.
 *
 * Parar de repetir encerra a regra hoje e apaga só as ocorrências futuras ainda em aberto (de amanhã em diante);
 * o que já foi feito ou já passou fica no histórico.
 *
 * ADR 0701 (pedido do Djalma em 29/11/2026): para tarefa nova só há Todo dia, De 15 em 15 dias e De 30 em 30 dias,
 * contados a partir do dia de início escolhido (início 20/11 de 15 em 15: 20/11, 05/12, 20/12...). As regras antigas
 * (de segunda a sexta, toda semana, a cada 2 semanas, todo mês) continuam valendo como foram criadas, até alguém parar.
 */
final class MyDayRecurrence
{
    /** O que se escolhe ao marcar uma tarefa nova (ADR 0701). */
    public const FREQUENCIES = [
        'daily' => 'Todo dia',
        'every_15_days' => 'De 15 em 15 dias',
        'every_30_days' => 'De 30 em 30 dias',
    ];
    /** Regras criadas antes da ADR 0701: continuam gerando a agenda, mas não se escolhem mais. */
    public const LEGACY_FREQUENCIES = [
        'weekdays' => 'De segunda a sexta',
        'weekly' => 'Toda semana',
        'biweekly' => 'A cada 2 semanas',
        'monthly' => 'Todo mês',
    ];
    /** De quantos em quantos dias, contando do dia de início. */
    private const EVERY_DAYS = ['daily' => 1, 'every_15_days' => 15, 'every_30_days' => 30];
    /** Quantos dias à frente as ocorrências já ficam criadas na agenda. */
    public const HORIZON_DAYS = 62;
    /** Limite de segurança por regra numa geração (todo dia por 62 dias = 63). */
    private const MAX_PER_RUN = 120;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /**
     * Valida o pedido de repetição que veio junto com o compromisso.
     *
     * @param array<string, mixed> $input repeat (daily|every_15_days|every_30_days ou vazio/none), repeat_until (AAAA-MM-DD, opcional)
     * @return array{0: ?array{frequency:string, until:?string}, 1: array<string,string>} regra (null: não repete) e erros
     */
    public static function parse(array $input, ?DateTimeImmutable $first): array
    {
        $frequency = trim((string)($input['repeat'] ?? ''));
        if ($frequency === '' || $frequency === 'none') {
            return [null, []];
        }
        if (!isset(self::FREQUENCIES[$frequency])) {
            return [null, ['repeat' => 'Escolha Não repetir, Todo dia, De 15 em 15 dias ou De 30 em 30 dias.']];
        }
        $until = trim((string)($input['repeat_until'] ?? ''));
        if ($until === '') {
            return [['frequency' => $frequency, 'until' => null], []];
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $until);
        if ($date === false) {
            return [null, ['repeat_until' => 'Data final inválida.']];
        }
        if ($first !== null && $date < $first) {
            return [null, ['repeat_until' => 'A data final precisa ser depois do dia de início.']];
        }
        return [['frequency' => $frequency, 'until' => $date->format('Y-m-d')], []];
    }

    /**
     * Dias em que a regra cai, entre $from e $to (inclusive). Função pura, testada em MyDayRecurrenceTest.
     * Todo mês no dia 29, 30 ou 31: em mês mais curto, cai no último dia.
     *
     * @return list<string> AAAA-MM-DD
     */
    public static function dates(string $frequency, DateTimeImmutable $startsOn, ?int $monthDay, DateTimeImmutable $from, DateTimeImmutable $to, ?DateTimeImmutable $endsOn = null): array
    {
        $startsOn = $startsOn->setTime(0, 0);
        $from = max($from->setTime(0, 0), $startsOn);
        $to = $to->setTime(0, 0);
        if ($endsOn !== null) {
            $to = min($to, $endsOn->setTime(0, 0));
        }
        $out = [];
        if ($from > $to) {
            return $out;
        }
        if ($frequency === 'monthly') {
            $day = max(1, min(31, $monthDay ?? (int)$startsOn->format('j')));
            $cursor = $from->modify('first day of this month');
            while ($cursor <= $to && count($out) < self::MAX_PER_RUN) {
                $hit = $cursor->setDate((int)$cursor->format('Y'), (int)$cursor->format('n'), min($day, (int)$cursor->format('t')));
                if ($hit >= $from && $hit <= $to) {
                    $out[] = $hit->format('Y-m-d');
                }
                $cursor = $cursor->modify('first day of next month');
            }
            return $out;
        }
        for ($d = $from; $d <= $to && count($out) < self::MAX_PER_RUN; $d = $d->modify('+1 day')) {
            $weekday = (int)$d->format('N');
            $diff = (int)$startsOn->diff($d)->format('%a');
            $hit = match ($frequency) {
                'daily', 'every_15_days', 'every_30_days' => $diff % self::EVERY_DAYS[$frequency] === 0,
                'weekdays' => $weekday <= 5,
                'weekly' => $diff % 7 === 0,
                'biweekly' => $diff % 14 === 0,
                default => false,
            };
            if ($hit) {
                $out[] = $d->format('Y-m-d');
            }
        }
        return $out;
    }

    /** "Todo dia 28", "Toda segunda-feira", "De segunda a sexta"... */
    public static function label(string $frequency, DateTimeImmutable $startsOn, ?int $monthDay = null): string
    {
        $weekdays = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
        $weekday = $weekdays[(int)$startsOn->format('w')];
        $weekdayLabel = in_array($weekday, ['sábado', 'domingo'], true) ? 'Todo ' . $weekday : 'Toda ' . $weekday;
        return match ($frequency) {
            'daily' => 'Todo dia',
            'every_15_days' => 'De 15 em 15 dias',
            'every_30_days' => 'De 30 em 30 dias',
            'weekdays' => 'De segunda a sexta',
            'weekly' => $weekdayLabel,
            'biweekly' => ucfirst($weekday) . ' sim, ' . $weekday . ' não',
            'monthly' => 'Todo dia ' . ($monthDay ?? (int)$startsOn->format('j')) . ' do mês',
            default => self::FREQUENCIES[$frequency] ?? self::LEGACY_FREQUENCIES[$frequency] ?? $frequency,
        };
    }

    /**
     * Grava a regra já validada pelo MyDay::createEvent e cria as ocorrências até o horizonte.
     *
     * @param array{title:string, description:?string, type:string, start:string, end:?string, date:string, assigned_to:int, condominium_id:?int} $event
     * @param array{frequency:string, until:?string} $rule
     * @return array{recurrence_id:int, first_event_id:?int, created:int}
     */
    public function create(User $viewer, array $event, array $rule, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $startsOn = new DateTimeImmutable($event['date']);
        $monthDay = $rule['frequency'] === 'monthly' ? (int)$startsOn->format('j') : null;
        // Primeiro dia no passado: a regra vale dali, mas as datas que já passaram não entram na agenda (nem em vermelho).
        $generatedUntil = $startsOn < $today ? $today->modify('-1 day')->format('Y-m-d') : null;
        $this->pdo->prepare('INSERT INTO my_day_recurrences (title, description, type, start_time, end_time, frequency, month_day, starts_on, ends_on,
                status, generated_until, assigned_to, condominium_id, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, \'active\', ?, ?, ?, ?)')->execute([
            $event['title'], $event['description'], $event['type'], $event['start'] . ':00', $event['end'] !== null ? $event['end'] . ':00' : null,
            $rule['frequency'], $monthDay, $startsOn->format('Y-m-d'), $rule['until'], $generatedUntil,
            $event['assigned_to'], $event['condominium_id'], (int)$viewer->id,
        ]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'my_day_recurrences', $id, null, ['title' => $event['title'], 'frequency' => $rule['frequency'],
            'starts_on' => $startsOn->format('Y-m-d'), 'ends_on' => $rule['until'], 'assigned_to' => $event['assigned_to']]);
        $created = $this->generate($id, max($today, $startsOn)->modify('+' . self::HORIZON_DAYS . ' days'));
        $first = $this->pdo->prepare('SELECT MIN(id) FROM studio_calendar_events WHERE recurrence_id = ?');
        $first->execute([$id]);
        $firstId = $first->fetchColumn();
        return ['recurrence_id' => $id, 'first_event_id' => $firstId !== false && $firstId !== null ? (int)$firstId : null, 'created' => $created];
    }

    /** Cria as ocorrências da regra até $until (inclusive). Pode rodar várias vezes. @return int quantas foram criadas */
    public function generate(int $recurrenceId, DateTimeImmutable $until): int
    {
        $stmt = $this->pdo->prepare("SELECT * FROM my_day_recurrences WHERE id = ? AND status = 'active'");
        $stmt->execute([$recurrenceId]);
        $rule = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($rule)) {
            return 0;
        }
        $from = $rule['generated_until'] !== null ? (new DateTimeImmutable((string)$rule['generated_until']))->modify('+1 day') : new DateTimeImmutable((string)$rule['starts_on']);
        $days = self::dates((string)$rule['frequency'], new DateTimeImmutable((string)$rule['starts_on']), $rule['month_day'] !== null ? (int)$rule['month_day'] : null,
            $from, $until, $rule['ends_on'] !== null ? new DateTimeImmutable((string)$rule['ends_on']) : null);
        $stored = WeekendShift::stored($this->pdo);
        $insert = $this->pdo->prepare('INSERT INTO studio_calendar_events (title, description, starts_at, ends_at, type, status, assigned_to, condominium_id,
                recurrence_id, occurs_on, ' . ($stored ? 'shifted_from, ' : '') . 'created_by)
            VALUES (?, ?, ?, ?, ?, \'scheduled\', ?, ?, ?, ?, ' . ($stored ? '?, ' : '') . '?) ON DUPLICATE KEY UPDATE id = id');
        $created = 0;
        $local = (new WeekendShift($this->pdo))->local($rule['condominium_id'] !== null ? (int)$rule['condominium_id'] : null);
        foreach (self::businessDays((string)$rule['frequency'], $days, $local) as $occurs => $day) {
            $insert->execute(array_merge([
                $rule['title'], $rule['description'], $day . ' ' . substr((string)$rule['start_time'], 0, 8),
                $rule['end_time'] !== null ? $day . ' ' . substr((string)$rule['end_time'], 0, 8) : null,
                $rule['type'], (int)$rule['assigned_to'], $rule['condominium_id'] !== null ? (int)$rule['condominium_id'] : null,
                $recurrenceId, $occurs], $stored ? [$occurs !== $day ? $occurs : null] : [], [(int)($rule['created_by'] ?? $rule['assigned_to']),
            ]));
            $created += $insert->rowCount() === 1 ? 1 : 0;
        }
        $last = $until->format('Y-m-d');
        if ($rule['ends_on'] !== null && (string)$rule['ends_on'] < $last) {
            $last = (string)$rule['ends_on'];
        }
        if ($rule['generated_until'] === null || (string)$rule['generated_until'] < $last) {
            $this->pdo->prepare('UPDATE my_day_recurrences SET generated_until = ? WHERE id = ?')->execute([$last, $recurrenceId]);
        }
        return $created;
    }

    /**
     * Fim de semana e feriado (ADR 0771), regra pura: dia previsto => dia em que a tarefa é feita. "Todo dia" e
     * "De segunda a sexta" pulam o dia que não é útil (não viram duas tarefas na sexta); as outras regras vão para o dia
     * útil anterior, menos quando esse dia já passou ($today): aí fica no dia previsto.
     *
     * @param list<string> $days dias previstos (dates()) @param list<string> $local feriados locais
     * @return array<string, string>
     */
    public static function businessDays(string $frequency, array $days, array $local = [], ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $out = [];
        foreach ($days as $day) {
            if (WeekendShift::isBusinessDay($day, $local)) {
                $out[$day] = $day;
            } elseif (!in_array($frequency, ['daily', 'weekdays'], true)) {
                $before = WeekendShift::taskDay($day, $local);
                $out[$day] = $before >= $today ? $before : $day;
            }
        }
        return $out;
    }

    /** Completa as ocorrências das regras da pessoa (ao abrir o Meu Dia). @return int quantas foram criadas */
    public function extendFor(int $userId, DateTimeImmutable $until): int
    {
        $stmt = $this->pdo->prepare("SELECT id FROM my_day_recurrences WHERE assigned_to = ? AND status = 'active'
            AND (generated_until IS NULL OR (generated_until < ? AND (ends_on IS NULL OR generated_until < ends_on)))");
        $stmt->execute([$userId, $until->format('Y-m-d')]);
        $created = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
            $created += $this->generate((int)$id, $until);
        }
        return $created;
    }

    /** Rotina diária: todas as regras ativas até hoje + HORIZON_DAYS. @return array{rules:int, created:int} */
    public function extendAll(?DateTimeImmutable $today = null): array
    {
        $until = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0)->modify('+' . self::HORIZON_DAYS . ' days');
        $stmt = $this->pdo->prepare("SELECT id FROM my_day_recurrences WHERE status = 'active'
            AND (generated_until IS NULL OR (generated_until < ? AND (ends_on IS NULL OR generated_until < ends_on)))");
        $stmt->execute([$until->format('Y-m-d')]);
        $rules = 0;
        $created = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
            $rules++;
            $created += $this->generate((int)$id, $until);
        }
        return ['rules' => $rules, 'created' => $created];
    }

    /**
     * As regras ativas da pessoa, para a lista "Tarefas que se repetem".
     *
     * @return list<array<string, mixed>>
     */
    public function listFor(int $userId, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $stmt = $this->pdo->prepare("SELECT r.id, r.title, r.type, r.start_time, r.end_time, r.frequency, r.month_day, r.starts_on, r.ends_on,
                r.assigned_to, r.created_by, r.condominium_id, c.name AS condominium,
                (SELECT MIN(e.occurs_on) FROM studio_calendar_events e WHERE e.recurrence_id = r.id AND e.status = 'scheduled' AND e.occurs_on >= :today) AS next_on
            FROM my_day_recurrences r LEFT JOIN condominiums c ON c.id = r.condominium_id
            WHERE r.assigned_to = :user AND r.status = 'active' AND (r.ends_on IS NULL OR r.ends_on >= :until)
            ORDER BY r.start_time, r.title, r.id");
        $stmt->execute(['user' => $userId, 'today' => $today->format('Y-m-d'), 'until' => $today->format('Y-m-d')]);
        return array_map(static fn(array $r): array => [
            'id' => (int)$r['id'], 'title' => (string)$r['title'], 'type' => (string)$r['type'],
            'start' => substr((string)$r['start_time'], 0, 5), 'end' => $r['end_time'] !== null ? substr((string)$r['end_time'], 0, 5) : null,
            'frequency' => (string)$r['frequency'],
            'label' => self::label((string)$r['frequency'], new DateTimeImmutable((string)$r['starts_on']), $r['month_day'] !== null ? (int)$r['month_day'] : null),
            'starts_on' => (string)$r['starts_on'], 'ends_on' => $r['ends_on'] !== null ? (string)$r['ends_on'] : null,
            'next_on' => $r['next_on'] !== null ? (string)$r['next_on'] : null,
            'condominium_id' => $r['condominium_id'] !== null ? (int)$r['condominium_id'] : null,
            'condominium' => $r['condominium'] !== null ? (string)$r['condominium'] : null,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * Parar de repetir: o responsável, quem criou ou quem vê a equipe. Encerra hoje e apaga as ocorrências futuras
     * ainda em aberto (de amanhã em diante). @return int quantas ocorrências futuras saíram da agenda
     *
     * @throws MyDayError
     */
    public function stop(User $viewer, int $recurrenceId, ?DateTimeImmutable $today = null): int
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $stmt = $this->pdo->prepare('SELECT id, status, assigned_to, created_by, ends_on FROM my_day_recurrences WHERE id = ?');
        $stmt->execute([$recurrenceId]);
        $rule = $stmt->fetch(PDO::FETCH_ASSOC);
        $mine = is_array($rule) && in_array((int)$viewer->id, [(int)$rule['assigned_to'], (int)$rule['created_by']], true);
        if (!is_array($rule) || (!$mine && !Access::can(MyDay::TEAM, $viewer))) {
            throw new MyDayError('recurrence', 'Tarefa que se repete não encontrada.', 404);
        }
        if ($rule['status'] === 'ended' || ($rule['ends_on'] !== null && (string)$rule['ends_on'] < $today->format('Y-m-d'))) {
            return 0;
        }
        $this->pdo->beginTransaction();
        try {
            $delete = $this->pdo->prepare("DELETE FROM studio_calendar_events WHERE recurrence_id = ? AND status = 'scheduled' AND occurs_on > ?");
            $delete->execute([$recurrenceId, $today->format('Y-m-d')]);
            $removed = $delete->rowCount();
            $this->pdo->prepare("UPDATE my_day_recurrences SET status = 'ended', ends_on = ? WHERE id = ?")->execute([$today->format('Y-m-d'), $recurrenceId]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        Audit::record('update', 'my_day_recurrences', $recurrenceId, ['status' => 'active', 'ends_on' => $rule['ends_on']],
            ['status' => 'ended', 'ends_on' => $today->format('Y-m-d'), 'removed_future' => $removed]);
        return $removed;
    }

    /** @param list<int> $ids @return array<int, string> rótulo de cada regra (para os compromissos do dia) */
    public function labels(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $rows = $this->pdo->query('SELECT id, frequency, month_day, starts_on, status FROM my_day_recurrences WHERE id IN (' . implode(',', $ids) . ')')
            ->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['id']] = self::label((string)$r['frequency'], new DateTimeImmutable((string)$r['starts_on']), $r['month_day'] !== null ? (int)$r['month_day'] : null)
                . ($r['status'] === 'ended' ? ' (encerrada)' : '');
        }
        return $out;
    }
}

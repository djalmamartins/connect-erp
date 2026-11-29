<?php

declare(strict_types=1);

namespace Source\Services\Inspections;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Support\Audit;

/**
 * Item da vistoria no Meu Dia de quem cuida dele (ADR 0723), com as mesmas regras do checklist de chegada
 * (OnboardingSchedule, ADR 0694/0698): o item com responsável ou equipe e dia de trabalho ("Fazer em") vira
 * uma tarefa 08:00 em studio_calendar_events para cada pessoa. O Meu Dia da web e do app já mostra, conclui,
 * adia e leva para hoje em vermelho o que passou (ADR 0658), sem código novo no Meu Dia.
 *
 * Regras (sync, depois de cada alteração do item):
 * - Problema em aberto (Com problema / Em andamento) com alguém e sem dia: o dia é escolhido sozinho,
 *   3 dias antes do "Resolver até" e nunca antes de hoje (sem prazo: hoje).
 * - Item A verificar só entra no Meu Dia com o dia escolhido à mão (a visita é feita no dia do check-in).
 * - Conforme, Não se aplica ou Resolvido: a tarefa agendada é concluída. Reaberto, ganha tarefa nova.
 * - Vistoria cancelada, sem pessoa ou sem dia: a tarefa agendada é cancelada.
 */
final class InspectionSchedule
{
    public const HOUR = '08:00:00';
    public const LEAD_DAYS = 3;

    private PDO $pdo;
    private DateTimeImmutable $today;

    public function __construct(?PDO $pdo = null, ?DateTimeImmutable $today = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
    }

    /** Dia sugerido (regra pura): 3 dias antes do prazo, nunca antes de hoje; sem prazo, hoje. */
    public static function suggest(?string $dueDate, DateTimeImmutable $today): string
    {
        $today = $today->setTime(0, 0);
        if ($dueDate === null || $dueDate === '') {
            return $today->format('Y-m-d');
        }
        $day = (new DateTimeImmutable($dueDate))->modify('-' . self::LEAD_DAYS . ' days');
        return max($day, $today)->format('Y-m-d');
    }

    /** Título da tarefa no Meu Dia (regra pura). */
    public static function title(string $label): string
    {
        return mb_substr('Vistoria: ' . $label, 0, 180);
    }

    /** O que a situação pede da tarefa (regra pura): open = dia automático, done = concluir, cancel = cancelar. */
    public static function mode(string $situation, string $inspectionStatus): string
    {
        if ($inspectionStatus === 'cancelled') {
            return 'cancel';
        }
        if (in_array($situation, ['issue', 'in_progress'], true)) {
            return 'open';
        }
        return $situation === 'pending' ? 'manual' : 'done';
    }

    /** Sincroniza todos os itens da vistoria (depois de concluir ou cancelar). */
    public function syncInspection(int $inspectionId, ?int $actorId = null): void
    {
        $stmt = $this->pdo->prepare('SELECT id FROM inspection_answers WHERE inspection_id = ?
            AND (responsible_user_id IS NOT NULL OR calendar_event_id IS NOT NULL
              OR id IN (SELECT answer_id FROM inspection_answer_members WHERE inspection_id = ?))');
        $stmt->execute([$inspectionId, $inspectionId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $answerId) {
            $this->sync($inspectionId, (int)$answerId, $actorId);
        }
    }

    /** @return array{work_date:?string, calendar_event_id:?int} */
    public function sync(int $inspectionId, int $answerId, ?int $actorId = null): array
    {
        $stmt = $this->pdo->prepare('SELECT a.id, a.label, a.section, a.result, a.follow_up, a.due_date, a.work_date, a.calendar_event_id,
                a.responsible_user_id, i.id AS inspection_id, i.status AS inspection_status, i.condominium_id, i.template_name, c.name AS condominium
            FROM inspection_answers a JOIN inspections i ON i.id = a.inspection_id JOIN condominiums c ON c.id = i.condominium_id
            WHERE a.id = ? AND a.inspection_id = ?');
        $stmt->execute([$answerId, $inspectionId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($item)) {
            throw InspectionError::notFound();
        }
        $situation = InspectionBoard::situation((string)$item['result'], $item['follow_up'] !== null ? (string)$item['follow_up'] : null);
        $mode = self::mode($situation, (string)$item['inspection_status']);
        $responsible = $item['responsible_user_id'] !== null ? (int)$item['responsible_user_id'] : null;
        $workDate = $item['work_date'] !== null ? (string)$item['work_date'] : null;
        $members = $this->members($answerId);
        if ($mode === 'open' && $workDate === null && ($responsible !== null || $members !== [])) {
            $workDate = self::suggest($item['due_date'] !== null ? (string)$item['due_date'] : null, $this->today);
        }

        $eventId = $this->person($item, $responsible, $item['calendar_event_id'] !== null ? (int)$item['calendar_event_id'] : null, $workDate, $mode, $actorId);
        foreach ($members as $member) {
            $memberEvent = $this->person($item, $member['user_id'], $member['calendar_event_id'], $workDate, $mode, $actorId);
            if ($memberEvent !== $member['calendar_event_id']) {
                $this->pdo->prepare('UPDATE inspection_answer_members SET calendar_event_id = ? WHERE id = ?')->execute([$memberEvent, $member['id']]);
            }
        }
        $this->pdo->prepare('UPDATE inspection_answers SET work_date = ?, calendar_event_id = ? WHERE id = ?')->execute([$workDate, $eventId, $answerId]);
        return ['work_date' => $workDate, 'calendar_event_id' => $eventId];
    }

    /** Pessoa que sai da equipe do item: a tarefa agendada dela é cancelada. */
    public function release(?int $eventId): void
    {
        $event = $eventId !== null ? $this->event($eventId) : null;
        if ($event !== null && $event['status'] === 'scheduled') {
            $this->setStatus((int)$eventId, 'cancelled', $event['status']);
        }
    }

    /** @param array<string, mixed> $item */
    private function person(array $item, ?int $userId, ?int $eventId, ?string $workDate, string $mode, ?int $actorId): ?int
    {
        $event = $eventId !== null ? $this->event($eventId) : null;
        if ($eventId !== null && $event === null) {
            $eventId = null;
        }
        if ($mode === 'done' || $mode === 'cancel') {
            if ($event !== null && $event['status'] === 'scheduled') {
                $this->setStatus((int)$eventId, $mode === 'done' ? 'completed' : 'cancelled', $event['status']);
            }
            return $eventId;
        }
        if ($event !== null && $event['status'] === 'completed') {
            $event = null;   // problema reaberto: tarefa nova, a antiga fica no histórico do Meu Dia
            $eventId = null;
        }
        if ($userId === null || $workDate === null) {
            if ($event !== null && $event['status'] === 'scheduled') {
                $this->setStatus((int)$eventId, 'cancelled', $event['status']);
            }
            return null;
        }

        $title = self::title((string)$item['label']);
        $description = trim('Vistoria nº ' . $item['inspection_id'] . ' · ' . $item['condominium']
            . ($item['section'] !== '' ? ' · ' . $item['section'] : '')
            . ($item['due_date'] ? ' · resolver até ' . date('d/m/Y', strtotime((string)$item['due_date'])) : ''));
        $startsAt = $workDate . ' ' . self::HOUR;
        $condominiumId = (int)$item['condominium_id'];
        if ($event === null) {
            $this->pdo->prepare("INSERT INTO studio_calendar_events (title, description, starts_at, ends_at, type, status, assigned_to, condominium_id, created_by)
                VALUES (?, ?, ?, NULL, 'task', 'scheduled', ?, ?, ?)")
                ->execute([$title, $description, $startsAt, $userId, $condominiumId, $actorId ?? $userId]);
            $eventId = (int)$this->pdo->lastInsertId();
            Audit::record('create', 'studio_calendar_events', $eventId, null, ['title' => $title, 'starts_at' => $startsAt,
                'assigned_to' => $userId, 'condominium_id' => $condominiumId, 'inspection_answer_id' => (int)$item['id']]);
            return $eventId;
        }
        $status = $event['status'] === 'cancelled' ? 'scheduled' : $event['status'];
        if ($event['title'] !== $title || $event['starts_at'] !== $startsAt || (int)$event['assigned_to'] !== $userId || $status !== $event['status']) {
            $this->pdo->prepare('UPDATE studio_calendar_events SET title = ?, description = ?, starts_at = ?, assigned_to = ?, condominium_id = ?, status = ? WHERE id = ?')
                ->execute([$title, $description, $startsAt, $userId, $condominiumId, $status, $eventId]);
            Audit::record('update', 'studio_calendar_events', (int)$eventId,
                ['starts_at' => $event['starts_at'], 'assigned_to' => (int)$event['assigned_to'], 'status' => $event['status']],
                ['starts_at' => $startsAt, 'assigned_to' => $userId, 'status' => $status, 'inspection_answer_id' => (int)$item['id']]);
        }
        return $eventId;
    }

    /** @return list<array{id:int, user_id:int, calendar_event_id:?int}> */
    private function members(int $answerId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, user_id, calendar_event_id FROM inspection_answer_members WHERE answer_id = ? ORDER BY id');
        $stmt->execute([$answerId]);
        return array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'user_id' => (int)$r['user_id'],
            'calendar_event_id' => $r['calendar_event_id'] !== null ? (int)$r['calendar_event_id'] : null], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array{id:int, title:string, starts_at:string, assigned_to:?int, status:string}|null */
    private function event(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, title, starts_at, assigned_to, status FROM studio_calendar_events WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function setStatus(int $eventId, string $status, string $before): void
    {
        $this->pdo->prepare('UPDATE studio_calendar_events SET status = ? WHERE id = ?')->execute([$status, $eventId]);
        Audit::record('update', 'studio_calendar_events', $eventId, ['status' => $before], ['status' => $status, 'source' => 'inspection']);
    }
}

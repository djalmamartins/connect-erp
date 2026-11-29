<?php

declare(strict_types=1);

namespace Source\Services;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Support\Audit;

/**
 * Item do checklist de chegada no Meu Dia do responsável (ADR 0694).
 *
 * O item com responsável e dia de trabalho ("Fazer em", work_date) vira uma tarefa na agenda que o Meu Dia
 * já usa (studio_calendar_events, tipo task, 08:00), ligada por calendar_event_id. Assim aparece no Meu Dia
 * da web e do app, pode ser concluída ou adiada por lá e, se o dia passar sem conclusão, é levada para hoje
 * em vermelho (ADR 0658), sem código novo no Meu Dia.
 *
 * Regras (sync, chamado depois de cada alteração do item):
 * - Situação em aberto (Falta providenciar / Em andamento) com responsável e sem dia: o dia é escolhido
 *   sozinho, 3 dias antes do prazo e nunca antes de hoje (pedido do Djalma: agendar automático).
 * - Com responsável e dia: cria ou atualiza a tarefa (título, dia e pessoa); tarefa cancelada volta a agendada.
 * - Item Em dia ou Não se aplica: a tarefa agendada é concluída. Reaberto depois disso, ganha uma tarefa nova.
 * - Sem responsável ou sem dia: a tarefa agendada é cancelada e o vínculo sai.
 * - Equipe do item (ADR 0698): cada pessoa da equipe recebe a própria tarefa no mesmo dia, com as mesmas regras;
 *   com só a equipe (sem responsável), o dia automático também vale.
 */
final class OnboardingSchedule
{
    public const HOUR = '08:00:00';
    public const LEAD_DAYS = 3;
    private const DONE = ['regular', 'not_applicable'];

    private PDO $pdo;
    private DateTimeImmutable $today;

    public function __construct(?PDO $pdo = null, ?DateTimeImmutable $today = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
    }

    /** Dia sugerido para um prazo (regra pura): 3 dias antes, nunca antes de hoje. */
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
    public static function title(string $itemTitle): string
    {
        return mb_substr('Checklist: ' . $itemTitle, 0, 180);
    }

    /** @return array{work_date:?string, calendar_event_id:?int} o que ficou gravado no item */
    public function sync(int $condominiumId, int $itemId, ?int $actorId = null): array
    {
        $stmt = $this->pdo->prepare('SELECT i.id, i.title, i.status, i.protocol, i.due_date, i.work_date, i.calendar_event_id,
                i.responsible_user_id, c.name AS condominium
            FROM condominium_onboarding_items i JOIN condominiums c ON c.id = i.condominium_id
            WHERE i.id = :id AND i.condominium_id = :condo');
        $stmt->execute(['id' => $itemId, 'condo' => $condominiumId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($item)) {
            throw new OnboardingItemNotFound($itemId);
        }
        $responsible = $item['responsible_user_id'] !== null ? (int)$item['responsible_user_id'] : null;
        $workDate = $item['work_date'] !== null ? (string)$item['work_date'] : null;
        $members = $this->members($itemId);
        $done = in_array($item['status'], self::DONE, true);

        // ADR 0698: com alguém trabalhando no item (responsável ou equipe), o dia é escolhido sozinho.
        $someone = $responsible !== null || $members !== [];
        if (!$done && $someone && $workDate === null && in_array($item['status'], OnboardingChecklist::OPEN_STATUSES, true)) {
            $workDate = self::suggest($item['due_date'] !== null ? (string)$item['due_date'] : null, $this->today);
        }

        $eventId = $this->person($item, $condominiumId, $itemId, $responsible,
            $item['calendar_event_id'] !== null ? (int)$item['calendar_event_id'] : null, $workDate, $done, $actorId);
        foreach ($members as $member) {
            $memberEvent = $this->person($item, $condominiumId, $itemId, $member['user_id'], $member['calendar_event_id'], $workDate, $done, $actorId);
            if ($memberEvent !== $member['calendar_event_id']) {
                $this->pdo->prepare('UPDATE condominium_onboarding_item_members SET calendar_event_id = ? WHERE id = ?')
                    ->execute([$memberEvent, $member['id']]);
            }
        }
        return $this->save($itemId, $condominiumId, $workDate, $eventId);
    }

    /**
     * Pessoa que sai da equipe do item: a tarefa agendada dela é cancelada (ADR 0698).
     */
    public function release(?int $eventId): void
    {
        $event = $eventId !== null ? $this->event($eventId) : null;
        if ($event !== null && $event['status'] === 'scheduled') {
            $this->setStatus((int)$eventId, 'cancelled', $event['status']);
        }
    }

    /**
     * Tarefa de uma pessoa (responsável ou alguém da equipe) para o item. Devolve o id que fica ligado.
     *
     * @param array<string, mixed> $item
     */
    private function person(array $item, int $condominiumId, int $itemId, ?int $userId, ?int $eventId, ?string $workDate, bool $done, ?int $actorId): ?int
    {
        $event = $eventId !== null ? $this->event($eventId) : null;
        if ($eventId !== null && $event === null) {
            $eventId = null;   // a tarefa foi apagada por fora: cria de novo se ainda precisar
        }

        if ($done) {
            if ($event !== null && $event['status'] === 'scheduled') {
                $this->setStatus((int)$eventId, 'completed', $event['status']);
            }
            return $eventId;
        }

        if ($event !== null && $event['status'] === 'completed') {
            $event = null;   // item reaberto depois de concluído: tarefa nova, a antiga fica no histórico do Meu Dia
            $eventId = null;
        }

        if ($userId === null || $workDate === null) {
            if ($event !== null && $event['status'] === 'scheduled') {
                $this->setStatus((int)$eventId, 'cancelled', $event['status']);
            }
            return null;
        }

        $title = self::title((string)$item['title']);
        $description = trim('Checklist de chegada · ' . $item['condominium'] . ($item['protocol'] ? ' · protocolo ' . $item['protocol'] : '')
            . ($item['due_date'] ? ' · prazo ' . date('d/m/Y', strtotime((string)$item['due_date'])) : ''));
        $startsAt = $workDate . ' ' . self::HOUR;
        if ($event === null) {
            $this->pdo->prepare("INSERT INTO studio_calendar_events (title, description, starts_at, ends_at, type, status, assigned_to, condominium_id, created_by)
                VALUES (?, ?, ?, NULL, 'task', 'scheduled', ?, ?, ?)")
                ->execute([$title, $description, $startsAt, $userId, $condominiumId, $actorId ?? $userId]);
            $eventId = (int)$this->pdo->lastInsertId();
            Audit::record('create', 'studio_calendar_events', $eventId, null, ['title' => $title, 'starts_at' => $startsAt,
                'assigned_to' => $userId, 'condominium_id' => $condominiumId, 'onboarding_item_id' => $itemId]);
            return $eventId;
        }
        $status = $event['status'] === 'cancelled' ? 'scheduled' : $event['status'];
        $changed = $event['title'] !== $title || $event['starts_at'] !== $startsAt || (int)$event['assigned_to'] !== $userId || $status !== $event['status'];
        if ($changed) {
            $this->pdo->prepare('UPDATE studio_calendar_events SET title = ?, description = ?, starts_at = ?, assigned_to = ?, condominium_id = ?, status = ? WHERE id = ?')
                ->execute([$title, $description, $startsAt, $userId, $condominiumId, $status, $eventId]);
            Audit::record('update', 'studio_calendar_events', (int)$eventId,
                ['starts_at' => $event['starts_at'], 'assigned_to' => (int)$event['assigned_to'], 'status' => $event['status']],
                ['starts_at' => $startsAt, 'assigned_to' => $userId, 'status' => $status, 'onboarding_item_id' => $itemId]);
        }
        return $eventId;
    }

    /** @return list<array{id:int, user_id:int, calendar_event_id:?int}> */
    private function members(int $itemId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, user_id, calendar_event_id FROM condominium_onboarding_item_members WHERE item_id = ? ORDER BY id');
        $stmt->execute([$itemId]);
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
        Audit::record('update', 'studio_calendar_events', $eventId, ['status' => $before], ['status' => $status, 'source' => 'onboarding']);
    }

    /** @return array{work_date:?string, calendar_event_id:?int} */
    private function save(int $itemId, int $condominiumId, ?string $workDate, ?int $eventId): array
    {
        $this->pdo->prepare('UPDATE condominium_onboarding_items SET work_date = ?, calendar_event_id = ? WHERE id = ? AND condominium_id = ?')
            ->execute([$workDate, $eventId, $itemId, $condominiumId]);
        return ['work_date' => $workDate, 'calendar_event_id' => $eventId];
    }
}

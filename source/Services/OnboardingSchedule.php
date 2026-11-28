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
        $eventId = $item['calendar_event_id'] !== null ? (int)$item['calendar_event_id'] : null;
        $event = $eventId !== null ? $this->event($eventId) : null;
        if ($eventId !== null && $event === null) {
            $eventId = null;   // a tarefa foi apagada por fora: cria de novo se ainda precisar
        }

        if (in_array($item['status'], self::DONE, true)) {
            if ($event !== null && $event['status'] === 'scheduled') {
                $this->setStatus($eventId, 'completed', $event['status']);
            }
            return $this->save($itemId, $condominiumId, $workDate, $eventId);
        }

        if ($responsible !== null && $workDate === null && in_array($item['status'], OnboardingChecklist::OPEN_STATUSES, true)) {
            $workDate = self::suggest($item['due_date'] !== null ? (string)$item['due_date'] : null, $this->today);
        }

        if ($event !== null && $event['status'] === 'completed') {
            $event = null;   // item reaberto depois de concluído: tarefa nova, a antiga fica no histórico do Meu Dia
            $eventId = null;
        }

        if ($responsible === null || $workDate === null) {
            if ($event !== null && $event['status'] === 'scheduled') {
                $this->setStatus($eventId, 'cancelled', $event['status']);
            }
            return $this->save($itemId, $condominiumId, $workDate, null);
        }

        $title = self::title((string)$item['title']);
        $description = trim('Checklist de chegada · ' . $item['condominium'] . ($item['protocol'] ? ' · protocolo ' . $item['protocol'] : '')
            . ($item['due_date'] ? ' · prazo ' . date('d/m/Y', strtotime((string)$item['due_date'])) : ''));
        $startsAt = $workDate . ' ' . self::HOUR;
        if ($event === null) {
            $this->pdo->prepare("INSERT INTO studio_calendar_events (title, description, starts_at, ends_at, type, status, assigned_to, condominium_id, created_by)
                VALUES (?, ?, ?, NULL, 'task', 'scheduled', ?, ?, ?)")
                ->execute([$title, $description, $startsAt, $responsible, $condominiumId, $actorId ?? $responsible]);
            $eventId = (int)$this->pdo->lastInsertId();
            Audit::record('create', 'studio_calendar_events', $eventId, null, ['title' => $title, 'starts_at' => $startsAt,
                'assigned_to' => $responsible, 'condominium_id' => $condominiumId, 'onboarding_item_id' => $itemId]);
        } else {
            $status = $event['status'] === 'cancelled' ? 'scheduled' : $event['status'];
            $changed = $event['title'] !== $title || $event['starts_at'] !== $startsAt || (int)$event['assigned_to'] !== $responsible || $status !== $event['status'];
            if ($changed) {
                $this->pdo->prepare('UPDATE studio_calendar_events SET title = ?, description = ?, starts_at = ?, assigned_to = ?, condominium_id = ?, status = ? WHERE id = ?')
                    ->execute([$title, $description, $startsAt, $responsible, $condominiumId, $status, $eventId]);
                Audit::record('update', 'studio_calendar_events', $eventId,
                    ['starts_at' => $event['starts_at'], 'assigned_to' => (int)$event['assigned_to'], 'status' => $event['status']],
                    ['starts_at' => $startsAt, 'assigned_to' => $responsible, 'status' => $status, 'onboarding_item_id' => $itemId]);
            }
        }
        return $this->save($itemId, $condominiumId, $workDate, $eventId);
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

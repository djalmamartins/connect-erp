<?php

declare(strict_types=1);

namespace Source\Services\Inspections;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Support\AppLogger;
use Source\Support\Audit;

/**
 * Vistoria em quadro, igual ao checklist de chegada (ADR 0723, opção escolhida pelo Djalma em 29/11/2026).
 *
 * Situação de cada item (menu flutuante e ficha ao lado): A verificar, Conforme, Com problema, Em andamento,
 * Resolvido e Não se aplica. Por baixo, o resultado da visita continua em result (pending/ok/issue/not_applicable,
 * o que o relatório mostra) e o andamento do problema fica em follow_up (in_progress/resolved).
 *
 * - Vistoria em andamento: quem fez o check-in, quem configura vistorias e quem está na equipe do item mexem no item.
 * - Vistoria concluída: os itens com problema continuam no quadro com a equipe até ficarem Resolvido; qualquer pessoa
 *   com permissão de fazer vistoria no condomínio pode trocar a situação, a equipe, o prazo e o dia. Quando o último
 *   problema fica Resolvido, o chamado "Pendências da vistoria" é resolvido sozinho.
 * - Cada item com responsável ou equipe entra no Meu Dia de cada pessoa (InspectionSchedule).
 */
final class InspectionBoard
{
    public const SITUATIONS = [
        'pending' => 'A verificar', 'ok' => 'Conforme', 'issue' => 'Com problema',
        'in_progress' => 'Em andamento', 'resolved' => 'Resolvido', 'not_applicable' => 'Não se aplica',
    ];
    /** Situações que um problema pode ter depois de a vistoria ser concluída. */
    public const FOLLOW_UP = ['issue', 'in_progress', 'resolved'];
    public const TEAM_MAX = 10;

    private PDO $pdo;
    private CondominiumScope $scope;
    private InspectionService $service;

    public function __construct(?PDO $pdo = null, ?InspectionService $service = null, private ?DateTimeImmutable $today = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = new CondominiumScope($this->pdo);
        $this->service = $service ?? new InspectionService($this->pdo);
    }

    /** Situação mostrada no quadro (regra pura). */
    public static function situation(string $result, ?string $followUp): string
    {
        if ($result === 'issue' && in_array($followUp, ['in_progress', 'resolved'], true)) {
            return $followUp;
        }
        return array_key_exists($result, self::SITUATIONS) ? $result : 'pending';
    }

    /**
     * Situação escolhida → [result, follow_up] (regra pura). Na vistoria concluída só vale para problemas.
     *
     * @return array{0:string, 1:?string}
     */
    public static function toColumns(string $situation): array
    {
        return match ($situation) {
            'in_progress', 'resolved' => ['issue', $situation],
            default => [$situation, null],
        };
    }

    /** Pode mexer no item? (regra pura sobre o que get() devolve) */
    public static function itemEditable(array $inspection, array $item, int $userId, bool $canPerform, bool $canManage): bool
    {
        if (!$canPerform) {
            return false;
        }
        if ($inspection['status'] === 'completed') {
            return $item['result'] === 'issue';
        }
        if ($inspection['status'] !== 'in_progress') {
            return false;
        }
        if ($canManage || (int)($inspection['inspector_id'] ?? 0) === $userId) {
            return true;
        }
        return (int)($item['responsible']['id'] ?? 0) === $userId || in_array($userId, array_column($item['team'] ?? [], 'id'), true);
    }

    /** Pessoas da equipe da Connect que podem cuidar de um item (as mesmas do checklist de chegada). */
    public function staffOptions(): array
    {
        $stmt = $this->pdo->query("SELECT id, CONCAT_WS(' ', first_name, last_name) AS name FROM users WHERE status = 'confirmed' AND " . \Source\Support\TeamMembers::sql() . " ORDER BY first_name, last_name");
        return array_map(static fn(array $row): array => ['id' => (int)$row['id'], 'name' => trim((string)$row['name'])], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** Troca só a situação (menu flutuante). */
    public function setSituation(User $user, int $inspectionId, int $answerId, string $situation): void
    {
        $this->update($user, $inspectionId, $answerId, ['situation' => $situation]);
    }

    /**
     * Ficha do item: situação, observação, responsável, equipe, "Resolver até" e "Fazer em".
     *
     * @param array<string, mixed> $input situation, note, responsible_user_id, team_present + team_user_ids, due_date, work_date
     */
    public function update(User $user, int $inspectionId, int $answerId, array $input): void
    {
        [$inspection, $item] = $this->editableItem($user, $inspectionId, $answerId);
        $completed = $inspection['status'] === 'completed';
        $errors = [];
        $changes = [];

        $situation = array_key_exists('situation', $input) ? (string)$input['situation'] : $item['situation'];
        if (!array_key_exists($situation, self::SITUATIONS)) {
            $errors['situation'] = 'Escolha uma situação da lista.';
        } elseif ($completed && !in_array($situation, self::FOLLOW_UP, true)) {
            $errors['situation'] = 'Na vistoria concluída, o problema fica Com problema, Em andamento ou Resolvido.';
        }
        $note = array_key_exists('note', $input) ? trim((string)$input['note']) : trim((string)($item['note'] ?? ''));
        if (mb_strlen($note) > 1000) {
            $errors['note'] = 'Use no máximo 1000 caracteres.';
        } elseif (in_array($situation, self::FOLLOW_UP, true) && mb_strlen($note) < 3) {
            $errors['note'] = 'Descreva o problema encontrado.';
        }

        $staff = array_column($this->staffOptions(), 'id');
        $responsible = $item['responsible']['id'] ?? null;
        if (array_key_exists('responsible_user_id', $input)) {
            $responsible = (int)$input['responsible_user_id'] > 0 ? (int)$input['responsible_user_id'] : null;
            if ($responsible !== null && !in_array($responsible, $staff, true)) {
                $errors['responsible_user_id'] = 'Escolha alguém da equipe da Connect.';
            }
        }
        $team = null;
        if (!empty($input['team_present']) || array_key_exists('team_user_ids', $input)) {
            $team = array_values(array_unique(array_filter(array_map('intval', (array)($input['team_user_ids'] ?? [])), static fn(int $id): bool => $id > 0)));
            $team = array_values(array_filter($team, static fn(int $id): bool => $id !== $responsible));
            if (count($team) > self::TEAM_MAX) {
                $errors['team_user_ids'] = 'A equipe do item aceita até ' . self::TEAM_MAX . ' pessoas.';
            } elseif (array_diff($team, $staff) !== []) {
                $errors['team_user_ids'] = 'Escolha pessoas da equipe da Connect.';
            }
        }
        $dates = [];
        foreach (['due_date' => 'Resolver até', 'work_date' => 'Fazer em'] as $field => $label) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = trim((string)$input[$field]);
            if ($value === '') {
                $dates[$field] = null;
            } elseif (($d = DateTimeImmutable::createFromFormat('!Y-m-d', $value)) === false || $d->format('Y-m-d') !== $value) {
                $errors[$field] = "Data inválida em {$label}.";
            } else {
                $dates[$field] = $value;
            }
        }
        if ($errors !== []) {
            throw InspectionError::invalid($errors);
        }

        [$result, $followUp] = self::toColumns($situation);
        $before = ['situation' => $item['situation'], 'note' => $item['note'], 'responsible_user_id' => $item['responsible']['id'] ?? null,
            'due_date' => $item['due_date'], 'work_date' => $item['work_date']];
        $sets = ['result = :result', 'follow_up = :follow', 'note = :note', 'responsible_user_id = :resp'];
        $params = ['result' => $result, 'follow' => $followUp, 'note' => $note !== '' ? $note : null, 'resp' => $responsible,
            'id' => $answerId, 'insp' => $inspectionId];
        if ($situation !== $item['situation'] || $note !== trim((string)($item['note'] ?? ''))) {
            $sets[] = 'answered_by = :by';
            $sets[] = "answered_at = IF(:result2 = 'pending', NULL, COALESCE(answered_at, NOW()))";
            $params['by'] = (int)$user->id;
            $params['result2'] = $result;
        }
        if ($situation === 'resolved' && $item['situation'] !== 'resolved') {
            $sets[] = 'resolved_at = NOW()';
            $sets[] = 'resolved_by = :rby';
            $params['rby'] = (int)$user->id;
        } elseif ($situation !== 'resolved') {
            $sets[] = 'resolved_at = NULL';
            $sets[] = 'resolved_by = NULL';
        }
        foreach ($dates as $field => $value) {
            $sets[] = "{$field} = :{$field}";
            $params[$field] = $value;
        }
        $this->pdo->prepare('UPDATE inspection_answers SET ' . implode(', ', $sets) . ' WHERE id = :id AND inspection_id = :insp')->execute($params);

        $schedule = new InspectionSchedule($this->pdo, $this->today);
        if ($team !== null) {
            $this->saveTeam($user, $inspectionId, $answerId, $team, $schedule);
            $changes['team_user_ids'] = $team;
        }
        $schedule->sync($inspectionId, $answerId, (int)$user->id);
        Audit::record('update', 'inspection_answers', $answerId, $before, ['situation' => $situation, 'note' => $note ?: null,
            'responsible_user_id' => $responsible] + $dates + $changes);

        if ($completed) {
            $this->closeTicketWhenResolved($user, $inspectionId);
        }
    }

    /** Conversa da equipe no item. */
    public function comment(User $user, int $inspectionId, int $answerId, string $body): void
    {
        $inspection = $this->service->get($user, $inspectionId);
        if (!$this->service->can(InspectionService::PERFORM, $user) || $inspection['status'] === 'cancelled') {
            throw InspectionError::forbidden();
        }
        $this->findItem($inspection, $answerId);
        $body = trim($body);
        if (mb_strlen($body) < 1 || mb_strlen($body) > 2000) {
            throw InspectionError::invalid(['body' => 'Escreva a mensagem (até 2000 caracteres).']);
        }
        $this->pdo->prepare('INSERT INTO inspection_answer_comments (inspection_id, answer_id, author_id, body) VALUES (?, ?, ?, ?)')
            ->execute([$inspectionId, $answerId, (int)$user->id, $body]);
        Audit::record('create', 'inspection_answer_comments', (int)$this->pdo->lastInsertId(), null, ['answer_id' => $answerId]);
    }

    /** @return list<array{id:int, author_id:?int, author:?string, body:string, created_at:string}> */
    public function comments(User $user, int $inspectionId, int $answerId): array
    {
        $this->findItem($this->service->get($user, $inspectionId), $answerId);
        $stmt = $this->pdo->prepare("SELECT c.id, c.author_id, NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), '') AS author, c.body, c.created_at
            FROM inspection_answer_comments c LEFT JOIN users u ON u.id = c.author_id WHERE c.answer_id = ? AND c.inspection_id = ? ORDER BY c.id");
        $stmt->execute([$answerId, $inspectionId]);
        return array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'author_id' => $r['author_id'] !== null ? (int)$r['author_id'] : null,
            'author' => $r['author'], 'body' => (string)$r['body'], 'created_at' => (string)$r['created_at']], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * Problemas em aberto de vistorias concluídas nos condomínios do usuário (lista "Problemas para resolver").
     *
     * @return list<array<string, mixed>>
     */
    public function openIssues(User $user, int $condominiumId = 0, int $limit = 50): array
    {
        $ids = $this->scope->allowedIds($user);
        if ($condominiumId > 0) {
            $ids = in_array($condominiumId, $ids, true) ? [$condominiumId] : [];
        }
        if ($ids === []) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare("SELECT a.id, a.inspection_id, a.section, a.label, a.follow_up, a.due_date, a.work_date, i.condominium_id, c.name AS condominium,
                i.completed_at, NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), '') AS responsible
            FROM inspection_answers a JOIN inspections i ON i.id = a.inspection_id JOIN condominiums c ON c.id = i.condominium_id
            LEFT JOIN users u ON u.id = a.responsible_user_id
            WHERE i.status = 'completed' AND a.result = 'issue' AND (a.follow_up IS NULL OR a.follow_up <> 'resolved')
              AND i.condominium_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
            ORDER BY a.due_date IS NULL, a.due_date, i.completed_at, a.position LIMIT {$limit}");
        $stmt->execute($ids);
        return array_map(static fn(array $r): array => [
            'id' => (int)$r['id'], 'inspection_id' => (int)$r['inspection_id'], 'section' => (string)$r['section'], 'label' => (string)$r['label'],
            'situation' => self::situation('issue', $r['follow_up']), 'due_date' => $r['due_date'], 'work_date' => $r['work_date'],
            'condominium_id' => (int)$r['condominium_id'], 'condominium' => (string)$r['condominium'], 'completed_at' => (string)$r['completed_at'],
            'responsible' => $r['responsible'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** Último problema Resolvido → o chamado "Pendências da vistoria" é resolvido (falha não desfaz a alteração). */
    private function closeTicketWhenResolved(User $user, int $inspectionId): void
    {
        $stmt = $this->pdo->prepare("SELECT i.issues_ticket_id,
                SUM(a.result = 'issue' AND (a.follow_up IS NULL OR a.follow_up <> 'resolved')) AS open_issues
            FROM inspections i LEFT JOIN inspection_answers a ON a.inspection_id = i.id WHERE i.id = ? GROUP BY i.id");
        $stmt->execute([$inspectionId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || $row['issues_ticket_id'] === null || (int)$row['open_issues'] > 0) {
            return;
        }
        try {
            $status = $this->pdo->prepare('SELECT status FROM studio_support_tickets WHERE id = ?');
            $status->execute([(int)$row['issues_ticket_id']]);
            if (!in_array((string)$status->fetchColumn(), ['resolved', 'closed', ''], true)) {
                (new InspectionTickets($this->pdo))->resolveIssues($user, (int)$row['issues_ticket_id']);
            }
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'inspections', ['event_type' => 'inspection_issues_ticket_close_failed', 'inspection_id' => $inspectionId]);
        }
    }

    /** @param list<int> $team */
    private function saveTeam(User $user, int $inspectionId, int $answerId, array $team, InspectionSchedule $schedule): void
    {
        $stmt = $this->pdo->prepare('SELECT id, user_id, calendar_event_id FROM inspection_answer_members WHERE answer_id = ?');
        $stmt->execute([$answerId]);
        $current = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $current[(int)$row['user_id']] = $row;
        }
        foreach ($current as $userId => $row) {
            if (!in_array($userId, $team, true)) {
                $schedule->release($row['calendar_event_id'] !== null ? (int)$row['calendar_event_id'] : null);
                $this->pdo->prepare('DELETE FROM inspection_answer_members WHERE id = ?')->execute([(int)$row['id']]);
            }
        }
        $insert = $this->pdo->prepare('INSERT INTO inspection_answer_members (inspection_id, answer_id, user_id, created_by) VALUES (?, ?, ?, ?)');
        foreach ($team as $userId) {
            if (!isset($current[$userId])) {
                $insert->execute([$inspectionId, $answerId, $userId, (int)$user->id]);
            }
        }
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function editableItem(User $user, int $inspectionId, int $answerId): array
    {
        if (!$this->service->can(InspectionService::PERFORM, $user)) {
            throw InspectionError::forbidden();
        }
        $inspection = $this->service->get($user, $inspectionId);
        $item = $this->findItem($inspection, $answerId);
        if ($inspection['status'] === 'cancelled' || ($inspection['status'] === 'completed' && $item['result'] !== 'issue')) {
            throw InspectionError::conflict($inspection['status'] === 'cancelled'
                ? 'A vistoria foi cancelada e não pode mais ser alterada.'
                : 'A vistoria já foi concluída: só os itens com problema continuam no quadro.');
        }
        if (!self::itemEditable($inspection, $item, (int)$user->id, true, $this->service->can(InspectionService::MANAGE, $user))) {
            throw InspectionError::forbidden();
        }
        return [$inspection, $item];
    }

    /** @return array<string, mixed> */
    private function findItem(array $inspection, int $answerId): array
    {
        foreach ($inspection['items'] as $item) {
            if ($item['id'] === $answerId) {
                return $item;
            }
        }
        throw InspectionError::notFound();
    }
}

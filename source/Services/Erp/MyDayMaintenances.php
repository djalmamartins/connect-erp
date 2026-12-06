<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Support\TeamMembers;

/**
 * Manutenções agendadas no Meu Dia de toda a equipe (ADR 0750, pedido do Djalma em 04/12/2026: "todos os agendamentos de
 * manutenção têm que ir para o Meu Dia, cair para todo mundo lembrar").
 *
 * - De quem é: de todo mundo da equipe (TeamMembers, erp.access), sem responsável. Cada pessoa vê as manutenções dos
 *   condomínios do seu acesso (CondominiumScope::allowedIds; quem acessa todos vê todas). Morador e imobiliária nunca.
 * - O que aparece: o cadastro de Manutenções (AP-110, erp_maintenances) no dia da data prevista: agendada, em execução e
 *   concluída (como feita). Cancelada e excluída não aparecem.
 * - Ficou para trás (ADR 0658): agendada ou em execução com a data prevista antes de hoje, até MyDay::OVERDUE_DAYS dias,
 *   entra no quadro vermelho de todos até alguém concluir (na tela de Manutenções ou na conclusão em lote).
 *
 * Só leitura: nada aqui muda a manutenção. A linha leva à ficha da manutenção (/operacional/manutencoes/{id}).
 */
final class MyDayMaintenances
{
    public const ROUTE = '/operacional/manutencoes';
    public const STATUS = ['active' => 'Agendada', 'running' => 'Em execução', 'done' => 'Concluída'];
    public const FREQUENCY = ['unica' => 'Única', 'mensal' => 'Mensal', 'trimestral' => 'Trimestral', 'semestral' => 'Semestral', 'anual' => 'Anual'];
    private const LIMIT = 300;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * Linha de uma manutenção para o Meu Dia (regra pura).
     *
     * @param array<string, mixed> $row id, condominium_id, condominium, service, supplier, planned_on, frequency, status
     * @return array<string, mixed>
     */
    public static function present(array $row, DateTimeImmutable $today): array
    {
        $planned = substr((string)$row['planned_on'], 0, 10);
        $status = (string)$row['status'];
        $open = $status !== 'done';
        $todayKey = $today->format('Y-m-d');
        $overdue = $open && $planned < $todayKey;
        $frequency = (string)($row['frequency'] ?? 'unica');
        return [
            'id' => (int)$row['id'],
            'condominium_id' => (int)$row['condominium_id'],
            'condominium' => (string)$row['condominium'],
            'service' => (string)$row['service'],
            'supplier' => isset($row['supplier']) && $row['supplier'] !== null && $row['supplier'] !== '' ? (string)$row['supplier'] : null,
            'planned_on' => $planned,
            'frequency' => $frequency,
            'frequency_label' => self::FREQUENCY[$frequency] ?? $frequency,
            'status' => $status,
            'status_label' => self::STATUS[$status] ?? $status,
            'done' => !$open,
            'overdue' => $overdue,
            'days_late' => $overdue ? (int)(new DateTimeImmutable($planned))->diff($today)->format('%a') : 0,
            'link' => self::ROUTE . '/' . (int)$row['id'],
            // Quem agendou a manutenção é quem acompanha (ADR 0772): aparece com a foto no que ficou para trás.
            'responsible_id' => isset($row['created_by']) && $row['created_by'] !== null ? (int)$row['created_by'] : null,
            'responsible_name' => isset($row['created_by_name']) && $row['created_by_name'] !== null ? (string)$row['created_by_name'] : null,
        ];
    }

    /** Resumo da semana (regra pura): quantas, quantas em aberto e quantas atrasadas. */
    public static function summary(array $items): array
    {
        return [
            'count' => count($items),
            'open' => count(array_filter($items, static fn (array $m): bool => !$m['done'])),
            'overdue' => count(array_filter($items, static fn (array $m): bool => $m['overdue'])),
        ];
    }

    /** A pessoa é da equipe? Só a equipe recebe as manutenções no Meu Dia. */
    public function reaches(User $owner): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM users WHERE id = ? AND status <> 'trash' AND " . TeamMembers::sql() . ' LIMIT 1');
        $stmt->execute([(int)$owner->id]);
        return (bool)$stmt->fetchColumn();
    }

    /** @return list<int> condomínios cujas manutenções chegam ao Meu Dia da pessoa */
    public function condominiumsFor(User $owner): array
    {
        return $this->reaches($owner) ? $this->scope->allowedIds($owner) : [];
    }

    /**
     * Manutenções com data prevista entre $from e $to (inclusive), da mais cedo para a mais tarde.
     *
     * @return list<array<string, mixed>>
     */
    public function between(User $owner, DateTimeImmutable $from, DateTimeImmutable $to, ?DateTimeImmutable $today = null): array
    {
        return $this->fetch($owner, $from, $to, ['active', 'running', 'done'], $today);
    }

    /**
     * Manutenções que passaram da data sem conclusão, até MyDay::OVERDUE_DAYS dias para trás (ADR 0658).
     *
     * @return list<array<string, mixed>>
     */
    public function overdue(User $owner, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        return $this->fetch($owner, $today->modify('-' . MyDay::OVERDUE_DAYS . ' days'), $today->modify('-1 day'), ['active', 'running'], $today);
    }

    /**
     * @param list<string> $statuses
     * @return list<array<string, mixed>>
     */
    private function fetch(User $owner, DateTimeImmutable $from, DateTimeImmutable $to, array $statuses, ?DateTimeImmutable $today): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $ids = $this->condominiumsFor($owner);
        if ($ids === [] || $from > $to) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $status = implode(',', array_map(static fn (string $s): string => "'" . $s . "'", array_intersect($statuses, array_keys(self::STATUS))));
        $stmt = $this->pdo->prepare("SELECT m.id, m.condominium_id, c.name AS condominium, m.service, s.legal_name AS supplier,
                m.planned_on, m.frequency, m.status, m.created_by, NULLIF(TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))), '') AS created_by_name
            FROM erp_maintenances m
            LEFT JOIN users u ON u.id = m.created_by
            JOIN condominiums c ON c.id = m.condominium_id AND c.status = 'active'
            LEFT JOIN erp_suppliers s ON s.id = m.supplier_id
            WHERE m.condominium_id IN ({$in}) AND m.deleted_at IS NULL AND m.status IN ({$status})
              AND m.planned_on BETWEEN :from AND :to
            ORDER BY m.planned_on, c.name, m.service, m.id
            LIMIT " . self::LIMIT);
        // Fim de semana e feriado (ADR 0771): a manutenção do sábado é lembrada na sexta (dia útil anterior).
        $pad = WeekendShift::MAX_DAYS;
        $stmt->execute(['from' => $from->format('Y-m-d'), 'to' => $to->modify("+{$pad} days")->format('Y-m-d')]);
        $shift = new WeekendShift($this->pdo);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $original = substr((string)$row['planned_on'], 0, 10);
            $row['planned_on'] = WeekendShift::taskDay($original, $shift->local((int)$row['condominium_id']));
            if ($row['planned_on'] >= $from->format('Y-m-d') && $row['planned_on'] <= $to->format('Y-m-d')) {
                $out[] = self::present($row, $today) + WeekendShift::marks($original, $row['planned_on']);
            }
        }
        return $out;
    }
}

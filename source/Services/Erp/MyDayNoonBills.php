<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Support\Access;

/**
 * Contas sem baixa ao meio-dia (ADR 0746, pedido do Djalma em 02/12/2026): se uma conta a pagar de condomínio vence
 * hoje (ou já venceu nos últimos MyDay::OVERDUE_DAYS dias) e chegou meio-dia de São Paulo sem baixa, a administração
 * (papéis Gerente e Administrador global que alcançam o prédio) recebe um aviso no sininho para cobrar ou corrigir.
 *
 * - Roda de hora em hora (tools/my-day-noon-bills.php); antes de 12h não faz nada.
 * - Um aviso por pessoa por dia, com quantas contas, as primeiras da lista e o total. Rodar de novo não repete.
 * - Só olha; nada muda na conta. A baixa continua no Meu Dia ou em Contas a pagar.
 */
final class MyDayNoonBills
{
    public const TITLE = 'Contas sem baixa ao meio-dia';
    public const HOUR = 12;
    public const TIMEZONE = 'America/Sao_Paulo';
    public const ADMIN_ROLES = ['manager', 'super_admin'];
    public const ROUTE = '/erp/financeiro/contas-a-pagar';
    private const SHOWN = 5;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /** Já é meio-dia em São Paulo? (regra pura) */
    public static function isTime(DateTimeImmutable $now): bool
    {
        return (int)$now->setTimezone(new DateTimeZone(self::TIMEZONE))->format('G') >= self::HOUR;
    }

    /** @return array{skipped:bool, bills:int, people:int, notified:int, already:int} */
    public function run(?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));
        $result = ['skipped' => false, 'bills' => 0, 'people' => 0, 'notified' => 0, 'already' => 0];
        if (!self::isTime($now)) {
            $result['skipped'] = true;
            return $result;
        }
        $today = $now->setTimezone(new DateTimeZone(self::TIMEZONE))->setTime(0, 0);
        $bills = $this->openBills($today);
        $result['bills'] = count($bills);
        if ($bills === []) {
            return $result;
        }
        $category = (int)($this->pdo->query("SELECT id FROM notifications_categories WHERE uri = 'studio' ORDER BY id LIMIT 1")->fetchColumn() ?: 0);
        $in = implode(',', array_fill(0, count(self::ADMIN_ROLES), '?'));
        $admins = $this->pdo->prepare("SELECT DISTINCT u.id FROM users u JOIN access_user_roles ur ON ur.user_id = u.id JOIN access_roles r ON r.id = ur.role_id
            WHERE u.status <> 'trash' AND r.slug IN ({$in}) ORDER BY u.id");
        $admins->execute(self::ADMIN_ROLES);
        // O link abre Contas a pagar com vencimento até hoje e marca o dia do aviso (um por pessoa por dia).
        $link = url(self::ROUTE . '?ate=' . $today->format('Y-m-d'));
        $sent = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE users_id = :user AND title = :title AND link = :link');
        $insert = $this->pdo->prepare("INSERT INTO notifications (users_id, category, image, title, body, severity, link, view, expires_at)
            VALUES (:user, :category, 'images/default.svg', :title, :body, 'warning', :link, 0, DATE_ADD(NOW(), INTERVAL 3 DAY))");
        foreach ($admins->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
            $user = (new User())->findById((int)$id);
            if ($user === null || !Access::can('erp.access', $user)) {
                continue;
            }
            $allowed = $this->scope->allowedIds($user);
            $mine = array_values(array_filter($bills, static fn (array $b): bool => in_array((int)$b['condominium_id'], $allowed, true)));
            if ($mine === []) {
                continue;
            }
            $result['people']++;
            $sent->execute(['user' => (int)$id, 'title' => self::TITLE, 'link' => $link]);
            if ((int)$sent->fetchColumn() > 0) {
                $result['already']++;
                continue;
            }
            $insert->execute(['user' => (int)$id, 'category' => $category, 'title' => self::TITLE,
                'body' => mb_substr(self::message($mine, $today), 0, 900), 'link' => $link]);
            $result['notified']++;
        }
        return $result;
    }

    /**
     * Texto do aviso (regra pura): quantas, as primeiras com prédio, conta, valor e quando venceu, e o total.
     *
     * @param list<array<string, mixed>> $bills linhas com condominium, description, amount_cents e due_on
     */
    public static function message(array $bills, DateTimeImmutable $today): string
    {
        $money = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
        $count = count($bills);
        $head = $count === 1 ? '1 conta ainda está sem baixa ao meio-dia' : "{$count} contas ainda estão sem baixa ao meio-dia";
        $lines = [];
        foreach (array_slice($bills, 0, self::SHOWN) as $b) {
            $due = (string)$b['due_on'];
            $when = $due === $today->format('Y-m-d') ? 'vence hoje' : 'venceu em ' . date('d/m', (int)strtotime($due));
            $lines[] = sprintf('%s – %s (%s, %s)', (string)$b['condominium'], (string)$b['description'], $money((int)$b['amount_cents']), $when);
        }
        $more = $count > self::SHOWN ? ' e mais ' . ($count - self::SHOWN) : '';
        $total = $money(array_sum(array_map(static fn (array $b): int => (int)$b['amount_cents'], $bills)));
        return "{$head}: " . implode('; ', $lines) . "{$more}. Total {$total}. Confira com o financeiro e corrija em Contas a pagar.";
    }

    /** @return list<array<string, mixed>> contas de condomínio sem baixa, vencendo hoje ou atrasadas há até 30 dias */
    private function openBills(DateTimeImmutable $today): array
    {
        $stmt = $this->pdo->prepare("SELECT e.id, e.condominium_id, c.name AS condominium, e.description, e.amount_cents, e.due_on
            FROM erp_entries e JOIN condominiums c ON c.id = e.condominium_id AND c.status = 'active'
            WHERE e.nature = 'despesa' AND e.status = 'active' AND e.deleted_at IS NULL AND e.paid_on IS NULL
              AND e.due_on BETWEEN :from AND :to
            ORDER BY e.due_on, c.name, e.description, e.id LIMIT 500");
        $stmt->execute(['from' => $today->modify('-' . MyDay::OVERDUE_DAYS . ' days')->format('Y-m-d'), 'to' => $today->format('Y-m-d')]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\MyDay;
use Source\Services\Erp\MyDayMaintenances;

/**
 * Manutenções agendadas no Meu Dia de toda a equipe (ADR 0750) no MariaDB de teste: quem vê, o que aparece no dia e na
 * semana, a atrasada no que ficou para trás e o escopo por condomínio. Exemplos de Minas Gerais.
 */
final class MyDayMaintenancesTest extends TestCase
{
    private int $serra;
    private int $pampulha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->serra = $this->condominium('Edifício Serra do Curral');
        $this->pampulha = $this->condominium('Residencial Pampulha');
    }

    public function testEveryoneOnTheTeamSeesTheMaintenancesOfTheirCondominiums(): void
    {
        $today = new DateTimeImmutable('2026-12-04'); // sexta
        $elevator = $this->maintenance($this->serra, 'Revisão do elevador', '2026-12-04', 'active', 'mensal');
        $tank = $this->maintenance($this->serra, 'Limpeza da caixa d\'água', '2026-12-02', 'done', 'semestral');
        $pump = $this->maintenance($this->serra, 'Manutenção das bombas', '2026-11-27', 'running', 'trimestral');
        $this->maintenance($this->serra, 'Para-raios (cancelada)', '2026-12-03', 'inactive', 'anual');
        $this->maintenance($this->serra, 'Muito antiga', '2026-10-01', 'active', 'unica');
        $extinguisher = $this->maintenance($this->pampulha, 'Recarga dos extintores', '2026-12-04', 'active', 'anual');
        $deleted = $this->maintenance($this->serra, 'Excluída', '2026-12-04', 'active', 'unica');
        $this->pdo->exec("UPDATE erp_maintenances SET deleted_at = NOW() WHERE id = {$deleted}");

        $operator = $this->user('operator', ['erp.access'], [$this->serra]);
        $financial = $this->user('financial', ['erp.access'], [$this->serra]);
        $global = $this->user('manager', ['erp.access', CondominiumScope::ALL_PERMISSION], []);
        $resident = $this->user('resident', [], [$this->serra], 1);

        $myDay = new MyDay($this->pdo, new CondominiumScope($this->pdo));
        foreach ([$operator, $financial] as $person) {
            $day = $myDay->day($person, $today, $today);
            self::assertSame([$tank, $elevator], array_column($day['maintenances'], 'id'), 'semana de segunda a domingo, sem cancelada nem excluída');
            self::assertSame([$elevator], array_column($day['day_maintenances'], 'id'));
            self::assertSame('/operacional/manutencoes/' . $elevator, $day['day_maintenances'][0]['link']);
            self::assertSame(['count' => 2, 'open' => 1, 'overdue' => 0], $day['summary']['week_maintenances']);
            $late = array_values(array_filter($day['overdue'], static fn (array $i): bool => $i['kind'] === 'maintenance'));
            self::assertSame([[$pump, '2026-11-27', 7, 'Edifício Serra do Curral']], array_map(static fn (array $i): array => [$i['id'], $i['due_on'], $i['days_late'], $i['condominium']], $late), 'a de mais de 30 dias fica fora');
            self::assertSame(1, $day['week'][4]['count'], 'sexta conta a revisão do elevador');
            self::assertSame(0, $day['week'][2]['count'], 'quarta: a concluída não conta');
        }
        $globalDay = $myDay->day($global, $today, $today);
        self::assertSame([$elevator, $extinguisher], array_column($globalDay['day_maintenances'], 'id'), 'quem acessa todos vê todos os prédios');
        self::assertSame(1, count(array_filter($myDay->overdue($global, $today)['items'], static fn (array $i): bool => $i['kind'] === 'maintenance')));

        $service = new MyDayMaintenances($this->pdo, new CondominiumScope($this->pdo));
        self::assertSame([], $service->condominiumsFor($resident), 'morador não é da equipe');
        self::assertSame([], $service->between($resident, $today, $today, $today));

        // Quem está com o item (ADR 0772): manutenção sem quem agendou é da Equipe; com, mostra quem agendou.
        $pumpLate = static fn (array $items): array => array_values(array_filter($items, static fn (array $i): bool => $i['kind'] === 'maintenance'))[0]['responsible'];
        self::assertSame([null, 'Equipe', 'Agendou'], array_values(array_intersect_key($pumpLate($myDay->overdue($global, $today)['items']), array_flip(['id', 'name', 'role']))));
        $this->pdo->exec("UPDATE erp_maintenances SET created_by = {$financial->id} WHERE id = {$pump}");
        $who = $pumpLate($myDay->day($operator, $today, $today)['overdue']);
        self::assertSame([(int)$financial->id, 'Agendou'], [$who['id'], $who['role']]);
        self::assertArrayHasKey('photo', $who);

        // Concluída, sai do que ficou para trás de todo mundo.
        $this->pdo->exec("UPDATE erp_maintenances SET status = 'done', done_on = '2026-12-04' WHERE id = {$pump}");
        self::assertSame([], array_values(array_filter($myDay->overdue($operator, $today)['items'], static fn (array $i): bool => $i['kind'] === 'maintenance')));
    }

    private function maintenance(int $condo, string $service, string $planned, string $status, string $frequency): int
    {
        $this->pdo->prepare('INSERT INTO erp_maintenances (condominium_id, service, planned_on, frequency, status) VALUES (?, ?, ?, ?, ?)')
            ->execute([$condo, $service, $planned, $frequency, $status]);
        return (int)$this->pdo->lastInsertId();
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES (?, 'active')")->execute([$name]);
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

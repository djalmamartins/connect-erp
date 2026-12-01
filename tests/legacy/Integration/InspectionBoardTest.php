<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Inspections\InspectionBoard;
use Source\Services\Inspections\InspectionError;
use Source\Services\Inspections\InspectionService;
use Source\Services\Inspections\PhotoStorage;
use Source\Support\Access;

/**
 * Vistoria em quadro (ADR 0723) no MariaDB de teste: situação, equipe do item com tarefa no Meu Dia de cada pessoa,
 * problemas que seguem depois de concluir até Resolvido e o chamado das pendências que fecha sozinho.
 */
final class InspectionBoardTest extends TestCase
{
    private string $photoRoot;
    private InspectionService $service;
    private InspectionBoard $board;
    private int $condo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->photoRoot = sys_get_temp_dir() . '/insp-board-' . bin2hex(random_bytes(4)) . '/inspections';
        $this->service = new InspectionService($this->pdo, new PhotoStorage($this->photoRoot));
        $this->board = new InspectionBoard($this->pdo, $this->service, new DateTimeImmutable('2026-12-01'));
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES ('Residencial Jardim das Acácias', 'active')")->execute();
        $this->condo = (int)$this->pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg(dirname($this->photoRoot)));
        parent::tearDown();
    }

    public function testBoardTeamMyDayAndFollowUpUntilResolved(): void
    {
        $inspector = $this->user('Ana', [$this->condo]);
        $helper = $this->user('Rafael', [$this->condo]);
        $other = $this->user('João', [$this->condo]);
        $id = $this->start($inspector, "# Hidráulica\nCaixa d'água\nBombas\n# Elétrica\nQuadros");
        $inspection = $this->service->get($inspector, $id);
        [$tank, $pumps, $panels] = array_column($inspection['items'], 'id');
        self::assertSame('pending', $inspection['items'][0]['situation']);
        self::assertTrue($inspection['items'][0]['editable']);
        self::assertFalse($this->service->get($helper, $id)['items'][0]['editable'], 'Fora da equipe, só acompanha.');

        // Com problema pelo menu sem descrição: pede a descrição.
        $this->expectInvalid(fn() => $this->board->setSituation($inspector, $id, $tank, 'issue'), 'note');

        // Ficha: problema com responsável, equipe e prazo → Meu Dia de cada pessoa, 3 dias antes do prazo.
        $this->board->update($inspector, $id, $tank, ['situation' => 'issue', 'note' => 'Tampa trincada',
            'responsible_user_id' => $inspector->id, 'team_present' => '1', 'team_user_ids' => [$helper->id], 'due_date' => '2026-12-10']);
        $item = $this->item($inspector, $id, $tank);
        self::assertSame('issue', $item['situation']);
        self::assertSame('2026-12-07', $item['work_date']);
        self::assertTrue($item['in_my_day']);
        self::assertSame([$helper->id], array_column($item['team'], 'id'));
        self::assertSame(2, $this->tasks('scheduled', '2026-12-07 08:00:00'));

        // Quem está na equipe do item mexe nele (e só nele) mesmo sem ter feito o check-in.
        $this->board->setSituation($helper, $id, $tank, 'in_progress');
        self::assertSame('in_progress', $this->item($inspector, $id, $tank)['situation']);
        $this->expectStatus(403, fn() => $this->board->setSituation($helper, $id, $pumps, 'ok'));
        $this->expectStatus(403, fn() => $this->service->answer($other, $id, $tank, ['result' => 'ok']));

        // Conforme e Não se aplica pelo menu; a resposta antiga também passa pelo quadro.
        $this->board->setSituation($inspector, $id, $pumps, 'ok');
        $this->service->answer($inspector, $id, $panels, ['result' => 'not_applicable']);
        $this->service->complete($inspector, $id, 'Caixa d\'água com tampa trincada.');

        $done = $this->service->get($other, $id);
        self::assertSame('completed', $done['status']);
        self::assertSame(1, $done['counts']['issue'], 'O resultado da visita continua para o relatório.');
        self::assertNotNull($done['issues_ticket_id']);
        $tankDone = $this->item($other, $id, $tank);
        $pumpsDone = $this->item($other, $id, $pumps);
        self::assertTrue($tankDone['editable'], 'Concluída, o problema segue com a equipe.');
        self::assertFalse($pumpsDone['editable']);

        // Concluída: só o andamento do problema.
        $this->expectStatus(409, fn() => $this->board->setSituation($other, $id, $pumps, 'issue'));
        $this->expectInvalid(fn() => $this->board->setSituation($other, $id, $tank, 'ok'), 'situation');

        $this->board->setSituation($other, $id, $tank, 'resolved');
        $resolved = $this->item($other, $id, $tank);
        self::assertSame('resolved', $resolved['situation']);
        self::assertNotNull($resolved['resolved_at']);
        self::assertSame(0, $this->tasks('scheduled'), 'Resolvido conclui a tarefa de cada pessoa.');
        self::assertSame(2, $this->tasks('completed'));
        $ticket = $this->pdo->query('SELECT status FROM studio_support_tickets WHERE id = ' . (int)$done['issues_ticket_id'])->fetchColumn();
        self::assertSame('resolved', $ticket, 'Último problema Resolvido fecha o chamado das pendências.');
        self::assertSame(1, $this->service->get($other, $id)['counts']['issue']);

        // Reaberto: volta ao Meu Dia com tarefa nova.
        $this->board->setSituation($other, $id, $tank, 'in_progress');
        self::assertSame(2, $this->tasks('scheduled'));
        self::assertSame([], array_filter($this->board->openIssues($other), static fn(array $r): bool => $r['id'] !== $tank));
        self::assertCount(1, $this->board->openIssues($other));
    }

    public function testTeamChangesReleaseTasksAndConversation(): void
    {
        $inspector = $this->user('Ana', [$this->condo]);
        $helper = $this->user('Rafael', [$this->condo]);
        $id = $this->start($inspector, "Portão\nCâmeras");
        $gate = $this->service->get($inspector, $id)['items'][0]['id'];

        // Tira o responsável que veio de quem abriu (ADR 0743): o item fica só com a equipe.
        $this->board->update($inspector, $id, $gate, ['situation' => 'issue', 'note' => 'Motor do portão falhando', 'responsible_user_id' => 0,
            'team_present' => '1', 'team_user_ids' => [$helper->id], 'work_date' => '2026-12-03']);
        self::assertSame(1, $this->tasks('scheduled', '2026-12-03 08:00:00'));
        $this->board->update($inspector, $id, $gate, ['team_present' => '1', 'team_user_ids' => []]);
        self::assertSame(0, $this->tasks('scheduled'));
        self::assertSame(1, $this->tasks('cancelled'));

        $this->expectInvalid(fn() => $this->board->update($inspector, $id, $gate, ['due_date' => '31/12/2026']), 'due_date');
        $outsider = $this->createUser(['level' => 1]);
        $this->expectInvalid(fn() => $this->board->update($inspector, $id, $gate, ['responsible_user_id' => $outsider]), 'responsible_user_id');

        $this->board->comment($helper, $id, $gate, 'Liguei para a empresa do portão.');
        $comments = $this->board->comments($inspector, $id, $gate);
        self::assertCount(1, $comments);
        self::assertSame('Liguei para a empresa do portão.', $comments[0]['body']);
        self::assertSame(1, $this->item($inspector, $id, $gate)['comments_count']);

        // Cancelada: tarefas agendadas saem do Meu Dia e o quadro trava.
        $this->board->update($inspector, $id, $gate, ['responsible_user_id' => $inspector->id]);
        self::assertSame(1, $this->tasks('scheduled'));
        $this->service->cancel($inspector, $id, 'Portaria não liberou a entrada');
        self::assertSame(0, $this->tasks('scheduled'));
        $this->expectStatus(409, fn() => $this->board->setSituation($inspector, $id, $gate, 'resolved'));
    }

    public function testWhoOpensIsResponsibleForEveryItemAndCanChangeIt(): void
    {
        $inspector = $this->user('Ana', [$this->condo]);
        $helper = $this->user('Rafael', [$this->condo]);
        $id = $this->start($inspector, "# Hidráulica\nCaixa d'água\nBombas\n# Elétrica\nQuadros");
        $items = $this->service->get($inspector, $id)['items'];
        self::assertSame([$inspector->id, $inspector->id, $inspector->id], array_map(static fn(array $i): ?int => $i['responsible']['id'] ?? null, $items));
        self::assertSame(0, $this->tasks('scheduled'), 'A verificar sem dia escolhido não enche o Meu Dia.');

        // Item a item, o responsável continua editável.
        $this->board->update($inspector, $id, $items[1]['id'], ['responsible_user_id' => $helper->id]);
        $this->board->update($inspector, $id, $items[2]['id'], ['responsible_user_id' => 0]);
        self::assertSame($inspector->id, $this->item($inspector, $id, $items[0]['id'])['responsible']['id']);
        self::assertSame($helper->id, $this->item($inspector, $id, $items[1]['id'])['responsible']['id']);
        self::assertNull($this->item($inspector, $id, $items[2]['id'])['responsible']);

        // Problema achado na visita já vai para o Meu Dia de quem abriu.
        $this->board->update($inspector, $id, $items[0]['id'], ['situation' => 'issue', 'note' => 'Boia travada']);
        self::assertSame(1, $this->tasks('scheduled', '2026-12-01 08:00:00'));
    }

    public function testOtherCondominiumIsInvisible(): void
    {
        $inspector = $this->user('Ana', [$this->condo]);
        $this->pdo->exec("INSERT INTO condominiums (name, status) VALUES ('Residencial Beta', 'active')");
        $outside = $this->user('Bia', [(int)$this->pdo->lastInsertId()]);
        $id = $this->start($inspector, 'Portão');
        $gate = $this->service->get($inspector, $id)['items'][0]['id'];
        $this->expectStatus(404, fn() => $this->board->setSituation($outside, $id, $gate, 'ok'));
        $this->expectStatus(404, fn() => $this->board->comments($outside, $id, $gate));
    }

    private function start(User $inspector, string $items): int
    {
        $manager = $this->user('Gestor', [], ['erp.inspections.manage', CondominiumScope::ALL_PERMISSION]);
        $template = $this->service->saveTemplate($manager, null, ['name' => 'Ronda ' . bin2hex(random_bytes(3)), 'frequency' => 'weekly', 'items' => $items]);
        return $this->service->start($inspector, ['condominium_id' => $this->condo, 'template_id' => $template, 'checkin_note' => 'Teste sem GPS no laboratório']);
    }

    /** Pessoa da equipe da Connect (nível 5) que faz vistoria nos condomínios dados. */
    private function user(string $name, array $condominiums, array $extra = []): User
    {
        $userId = $this->createUser(['first_name' => $name, 'level' => 5]);
        $slug = 'role_' . $userId;
        $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 10)')->execute([$slug, $slug]);
        $roleId = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
        foreach (['erp.inspections.view', 'erp.inspections.perform', 'erp.inspections.manage', CondominiumScope::ALL_PERMISSION, 'erp.tickets.manage'] as $permission) {
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'ERP')")->execute([$permission, $permission]);
        }
        foreach (array_merge(['erp.inspections.view', 'erp.inspections.perform'], $extra) as $permission) {
            $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug = ?')->execute([$roleId, $permission]);
        }
        $scope = new CondominiumScope($this->pdo);
        foreach ($condominiums as $condominium) {
            $scope->grant($userId, $condominium);
        }
        Access::clear();
        return (new User())->findById($userId);
    }

    /** @return array<string, mixed> */
    private function item(User $user, int $id, int $answerId): array
    {
        foreach ($this->service->get($user, $id)['items'] as $item) {
            if ($item['id'] === $answerId) {
                return $item;
            }
        }
        self::fail('Item não encontrado');
    }

    private function tasks(string $status, ?string $startsAt = null): int
    {
        $sql = "SELECT COUNT(*) FROM studio_calendar_events WHERE type = 'task' AND title LIKE 'Vistoria:%' AND status = ?";
        $params = [$status];
        if ($startsAt !== null) {
            $sql .= ' AND starts_at = ?';
            $params[] = $startsAt;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    private function expectInvalid(callable $action, string $field): void
    {
        try {
            $action();
            self::fail('Esperava erro de validação em ' . $field);
        } catch (InspectionError $error) {
            self::assertSame(422, $error->status, $error->getMessage());
            self::assertArrayHasKey($field, $error->errors);
        }
    }

    private function expectStatus(int $status, callable $action): void
    {
        try {
            $action();
            self::fail('Esperava erro ' . $status);
        } catch (InspectionError $error) {
            self::assertSame($status, $error->status, $error->getMessage());
        }
    }
}

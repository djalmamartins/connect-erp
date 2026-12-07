<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\MyDay;
use Source\Services\Erp\MyDayError;
use Source\Services\Erp\MyDayPush;
use Source\Services\Erp\MyDayRecurrence;
use Source\Services\Erp\VisitCycle;

/** Tarefas que se repetem e visitas da quinzena (ADR 0689) no MariaDB de teste. */
final class MyDayRecurringVisitsTest extends TestCase
{
    private MyDay $service;
    private int $condo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new MyDay($this->pdo, new CondominiumScope($this->pdo));
        $this->condo = $this->condominium('Condomínio Solar');
    }

    public function testEvery15DaysCountsFromTheChosenStartDay(): void
    {
        $finance = $this->user([], [$this->condo]);
        $today = new DateTimeImmutable('2026-11-18');
        $made = $this->service->create($finance, ['title' => 'Conferir os boletos', 'date' => '2026-11-20', 'start' => '08:00', 'end' => '09:00',
            'type' => 'task', 'repeat' => 'every_15_days'], $today);
        self::assertNotNull($made['recurrence_id']);
        $rows = $this->pdo->query('SELECT occurs_on, starts_at, ends_at FROM studio_calendar_events WHERE recurrence_id = ' . (int)$made['recurrence_id'] . ' ORDER BY occurs_on')->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame(['2026-11-20', '2026-12-05', '2026-12-20', '2027-01-04', '2027-01-19'], array_column($rows, 'occurs_on'), 'início dia 20, próxima dia 5 (ADR 0701)');
        self::assertSame('2026-12-05 08:00:00', $rows[1]['starts_at']);
        self::assertSame('2026-12-05 09:00:00', $rows[1]['ends_at']);
        self::assertSame('De 15 em 15 dias', $this->service->day($finance, new DateTimeImmutable('2026-12-05'), $today)['events'][0]['repeat_label']);
        // A rotina de 30 dias depois continua a mesma conta, sem duplicar.
        self::assertSame(['rules' => 1, 'created' => 2], (new MyDayRecurrence($this->pdo))->extendAll(new DateTimeImmutable('2026-12-20')));
        self::assertSame(['2027-02-03', '2027-02-18'], $this->pdo->query('SELECT occurs_on FROM studio_calendar_events WHERE recurrence_id = ' . (int)$made['recurrence_id'] . " AND occurs_on > '2027-01-19' ORDER BY occurs_on")->fetchAll(\PDO::FETCH_COLUMN));
        // As opções antigas não se escolhem mais numa tarefa nova.
        $errors = $this->expectStatus(422, fn () => $this->service->create($finance, ['title' => 'Boletos', 'date' => '2026-11-28', 'start' => '08:00', 'repeat' => 'monthly'], $today));
        self::assertArrayHasKey('repeat', $errors);
    }

    public function testOldMonthlyRuleOnThe28thKeepsWorking(): void
    {
        // Regra criada antes da ADR 0701 ("Todo dia 28 do mês"): continua gerando a agenda como foi criada.
        $finance = $this->user([], [$this->condo]);
        $today = new DateTimeImmutable('2026-11-28');
        $this->pdo->prepare("INSERT INTO my_day_recurrences (title, type, start_time, end_time, frequency, month_day, starts_on, status, assigned_to, created_by)
            VALUES ('Emissão dos boletos', 'task', '08:00:00', '09:00:00', 'monthly', 28, '2026-11-28', 'active', ?, ?)")->execute([$finance->id, $finance->id]);
        $made = ['recurrence_id' => (int)$this->pdo->lastInsertId()];
        $recurrence = new MyDayRecurrence($this->pdo);
        self::assertSame(['rules' => 1, 'created' => 3], $recurrence->extendAll($today), '28/11, 28/12 e 28/01 dentro de 62 dias');
        $rows = $this->pdo->query('SELECT occurs_on, starts_at FROM studio_calendar_events WHERE recurrence_id = ' . (int)$made['recurrence_id'] . ' ORDER BY occurs_on')->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame(['2026-11-28', '2026-12-28', '2027-01-28'], array_column($rows, 'occurs_on'));
        self::assertSame('2026-12-28 08:00:00', $rows[1]['starts_at']);

        // A rotina diária roda de novo e um mês depois: não duplica e cria só o mês novo.
        self::assertSame(['rules' => 0, 'created' => 0], $recurrence->extendAll($today));
        self::assertSame(['rules' => 1, 'created' => 1], $recurrence->extendAll(new DateTimeImmutable('2026-12-28')));
        self::assertSame(['rules' => 0, 'created' => 0], $recurrence->extendAll(new DateTimeImmutable('2026-12-28')));
        self::assertSame(4, (int)$this->pdo->query('SELECT COUNT(*) FROM studio_calendar_events WHERE recurrence_id = ' . (int)$made['recurrence_id'])->fetchColumn());

        // No Meu Dia: a ocorrência de dezembro aparece com o rótulo, e a regra na lista.
        $day = $this->service->day($finance, new DateTimeImmutable('2026-12-28'), $today);
        self::assertSame(['Emissão dos boletos'], array_column($day['events'], 'title'));
        self::assertSame('Todo dia 28 do mês', $day['events'][0]['repeat_label']);
        self::assertSame('Todo dia 28 do mês', $day['recurrences'][0]['label']);
        self::assertSame('2026-11-28', $day['recurrences'][0]['next_on']);
    }

    public function testMovedOccurrenceIsNotRecreatedAndOldMissesDoNotPileUp(): void
    {
        $janitor = $this->user([], [$this->condo]);
        $made = $this->service->create($janitor, ['title' => 'Conferir a portaria', 'date' => '2026-11-23', 'start' => '07:30', 'type' => 'task',
            'repeat' => 'daily', 'repeat_until' => '2026-11-27', 'condominium_id' => $this->condo], new DateTimeImmutable('2026-11-23'));
        self::assertSame(5, $made['created']);
        self::assertSame('2026-11-27', $this->pdo->query('SELECT generated_until FROM my_day_recurrences WHERE id = ' . (int)$made['recurrence_id'])->fetchColumn(), 'parou na data final');
        self::assertSame(['rules' => 0, 'created' => 0], (new MyDayRecurrence($this->pdo))->extendAll(new DateTimeImmutable('2026-11-24')), 'nada mais a criar');

        // Adiar a de terça para quarta: ela não volta para terça.
        $tuesday = (int)$this->pdo->query("SELECT id FROM studio_calendar_events WHERE recurrence_id = {$made['recurrence_id']} AND occurs_on = '2026-11-24'")->fetchColumn();
        $this->service->moveEvent($janitor, $tuesday, ['date' => '2026-11-25', 'start' => '10:00']);
        $this->pdo->prepare('UPDATE my_day_recurrences SET generated_until = \'2026-11-23\' WHERE id = ?')->execute([$made['recurrence_id']]);
        (new MyDayRecurrence($this->pdo))->generate((int)$made['recurrence_id'], new DateTimeImmutable('2026-11-27'));
        self::assertSame(5, (int)$this->pdo->query("SELECT COUNT(*) FROM studio_calendar_events WHERE recurrence_id = {$made['recurrence_id']}")->fetchColumn());

        // Nada foi feito na semana: no sábado só a última que passou (sexta) fica em vermelho.
        $overdue = $this->service->overdue($janitor, new DateTimeImmutable('2026-11-28'));
        self::assertSame(['2026-11-27'], array_column($overdue['items'], 'due_on'), 'a tarefa de todo dia não acumula vermelhas');
        // Na quinta, a de quinta é a de hoje: nada vermelho (a de quarta já foi substituída).
        self::assertSame(0, $this->service->overdue($janitor, new DateTimeImmutable('2026-11-26'))['count']);
    }

    public function testStopRemovesOnlyFutureOpenOccurrences(): void
    {
        $me = $this->user([], [$this->condo]);
        $other = $this->user([], [$this->condo]);
        $made = $this->service->create($me, ['title' => 'Leitura de água e gás', 'date' => '2026-11-26', 'start' => '09:00', 'repeat' => 'daily', 'repeat_until' => '2026-12-05'],
            new DateTimeImmutable('2026-11-26'));
        $id = (int)$made['recurrence_id'];
        $done = (int)$this->pdo->query("SELECT id FROM studio_calendar_events WHERE recurrence_id = {$id} AND occurs_on = '2026-11-26'")->fetchColumn();
        $this->service->setEventStatus($me, $done, 'completed');

        $this->expectStatus(404, fn () => (new MyDayRecurrence($this->pdo))->stop($other, $id));
        $removed = (new MyDayRecurrence($this->pdo))->stop($me, $id, new DateTimeImmutable('2026-11-28'));
        self::assertSame(5, $removed, '30/11 a 04/12: "Todo dia" pula sábado e domingo (ADR 0771)');
        self::assertSame(['2026-11-26', '2026-11-27'], $this->pdo->query("SELECT occurs_on FROM studio_calendar_events WHERE recurrence_id = {$id} ORDER BY occurs_on")->fetchAll(\PDO::FETCH_COLUMN));
        self::assertSame(['ended', '2026-11-28'], array_values($this->pdo->query("SELECT status, ends_on FROM my_day_recurrences WHERE id = {$id}")->fetch(\PDO::FETCH_ASSOC)));
        self::assertSame([], (new MyDayRecurrence($this->pdo))->listFor((int)$me->id));
        self::assertSame(0, (new MyDayRecurrence($this->pdo))->stop($me, $id), 'parar de novo não faz nada');
    }

    public function testRepeatRulesAndPermissions(): void
    {
        $me = $this->user([], [$this->condo]);
        $boss = $this->user([MyDay::TEAM], [$this->condo]);
        $today = new DateTimeImmutable('2026-11-28');
        $errors = $this->expectStatus(422, fn () => $this->service->create($me, ['title' => 'Tarefa', 'date' => '2026-11-28', 'start' => '09:00', 'repeat' => 'hourly'], $today));
        self::assertArrayHasKey('repeat', $errors);
        $errors = $this->expectStatus(422, fn () => $this->service->create($me, ['title' => 'Tarefa', 'date' => '2026-11-01', 'start' => '09:00', 'repeat' => 'every_30_days', 'repeat_until' => '2026-11-20'], $today));
        self::assertSame('Com essa regra não cai nenhum dia até a data final.', $errors['repeat_until'], 'tudo já passou');
        $errors = $this->expectStatus(422, fn () => $this->service->create($me, ['title' => 'Tarefa', 'date' => '2026-11-28', 'start' => '09:00', 'repeat' => 'daily', 'assigned_to' => $boss->id], $today));
        self::assertArrayHasKey('assigned_to', $errors);
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM my_day_recurrences')->fetchColumn());

        // Gerente marca para outra pessoa: entra no dia dela, e o push avisa só a primeira ocorrência.
        $made = $this->service->create($boss, ['title' => 'Leitura de água e gás', 'date' => '2026-11-28', 'start' => '09:00', 'repeat' => 'every_15_days', 'assigned_to' => $me->id], $today);
        self::assertSame(5, $made['created'], '28/11, 13/12, 28/12, 12/01 e 27/01');
        self::assertSame([(int)$me->id], array_map('intval', $this->pdo->query("SELECT DISTINCT assigned_to FROM studio_calendar_events WHERE recurrence_id = {$made['recurrence_id']}")->fetchAll(\PDO::FETCH_COLUMN)));
        $sent = [];
        $push = new MyDayPush($this->pdo, function (int $userId, string $title, string $body, array $data) use (&$sent): void {
            $sent[] = $data['id'];
        }, static fn (): array => []);
        $push->assigned(new DateTimeImmutable());
        self::assertSame([$made['id']], $sent);
        // Começou no passado: as datas que já passaram não entram em vermelho.
        $past = $this->service->create($me, ['title' => 'Ronda', 'date' => '2026-11-01', 'start' => '09:00', 'repeat' => 'daily'], $today);
        // 28/11 é sábado: "Todo dia" começa na segunda 30/11 (ADR 0771).
        self::assertSame('2026-11-30', $this->pdo->query("SELECT MIN(occurs_on) FROM studio_calendar_events WHERE recurrence_id = {$past['recurrence_id']}")->fetchColumn());
    }

    public function testMyDayKeepsWorkingBeforeTheWeekendMigrationRuns(): void
    {
        // 06/12: no Mac, a migration 20261206_1600 não tinha rodado e o Meu Dia deu 500. Sem a coluna, segue sem guardar o dia original.
        $this->pdo->exec('ALTER TABLE studio_calendar_events DROP COLUMN shifted_from');
        \Source\Services\Erp\WeekendShift::forgetStored();
        try {
            $me = $this->user([], [$this->condo]);
            $today = new DateTimeImmutable('2026-12-07');
            $made = $this->service->create($me, ['title' => 'Conferir bombas', 'date' => '2026-12-13', 'start' => '10:00'], $today);
            self::assertSame('2026-12-11', $made['date']);
            $this->service->create($me, ['title' => 'Ronda', 'date' => '2026-12-08', 'start' => '07:00', 'repeat' => 'daily', 'repeat_until' => '2026-12-20'], $today);
            $day = $this->service->day($me, new DateTimeImmutable('2026-12-11'), $today);
            self::assertCount(2, $day['events']);
            self::assertNull($day['events'][1]['shift_label'] ?? null);
            $this->service->overdue($me, new DateTimeImmutable('2026-12-14'));
            $this->expectStatus(422, fn () => $this->service->pushForward($me, $made['id']));
        } finally {
            $this->pdo->exec('ALTER TABLE studio_calendar_events ADD COLUMN IF NOT EXISTS shifted_from date DEFAULT NULL AFTER occurs_on');
            \Source\Services\Erp\WeekendShift::forgetStored();
        }
    }

    public function testWeekendTaskGoesToFridayAndCanBePushedToMonday(): void
    {
        // ADR 0771: sábado e domingo resolvem na sexta; quem está com a tarefa passa para a segunda se precisar.
        $me = $this->user([], [$this->condo]);
        $other = $this->user([], [$this->condo]);
        $made = $this->service->create($me, ['title' => 'Conferir bombas', 'date' => '2026-12-13', 'start' => '10:00', 'end' => '11:00'], new DateTimeImmutable('2026-12-07'));
        self::assertSame(['2026-12-11', '2026-12-13'], [$made['date'], $made['shifted_from']]);
        $row = $this->pdo->query("SELECT starts_at, ends_at, shifted_from FROM studio_calendar_events WHERE id = {$made['id']}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['2026-12-11 10:00:00', '2026-12-11 11:00:00', '2026-12-13'], array_values($row));
        $day = $this->service->day($me, new DateTimeImmutable('2026-12-11'), new DateTimeImmutable('2026-12-07'));
        $event = $day['events'][0];
        self::assertSame(['Era dom 13/12', true, '2026-12-14'], [$event['shift_label'], $event['can_push_forward'], $event['push_to']]);

        // O que ficou para trás é da própria pessoa (ADR 0772).
        $late = $this->service->overdue($me, new DateTimeImmutable('2026-12-12'))['items'][0];
        self::assertSame([(int)$me->id, 'Responsável'], [$late['responsible']['id'], $late['responsible']['role']]);

        $this->expectStatus(404, fn () => $this->service->pushForward($other, $made['id']));
        self::assertSame(['starts_at' => '2026-12-14 10:00:00', 'ends_at' => '2026-12-14 11:00:00'], $this->service->pushForward($me, $made['id']));
        $monday = $this->service->day($me, new DateTimeImmutable('2026-12-14'), new DateTimeImmutable('2026-12-07'))['events'][0];
        self::assertFalse($monday['can_push_forward'], 'já está na segunda');

        $weekday = $this->service->create($me, ['title' => 'Reunião', 'date' => '2026-12-10', 'start' => '09:00'], new DateTimeImmutable('2026-12-07'));
        self::assertNull($weekday['shifted_from']);
        $this->expectStatus(422, fn () => $this->service->pushForward($me, $weekday['id']));
        $today = $this->service->create($me, ['title' => 'Plantão', 'date' => '2026-12-12', 'start' => '09:00'], new DateTimeImmutable('2026-12-12'));
        self::assertSame(['2026-12-12', null], [$today['date'], $today['shifted_from']], 'marcou no sábado para o sábado: fica');

        // De 30 em 30 dias: a ocorrência do domingo vai para a sexta e guarda o dia previsto.
        $rule = $this->service->create($me, ['title' => 'Leitura', 'date' => '2026-12-11', 'start' => '08:00', 'repeat' => 'every_30_days', 'repeat_until' => '2027-02-10'], new DateTimeImmutable('2026-12-07'));
        $dates = $this->pdo->query("SELECT occurs_on, DATE(starts_at) AS day, shifted_from FROM studio_calendar_events WHERE recurrence_id = {$rule['recurrence_id']} ORDER BY occurs_on")->fetchAll(\PDO::FETCH_NUM);
        self::assertSame([['2026-12-11', '2026-12-11', null], ['2027-01-10', '2027-01-08', '2027-01-10'], ['2027-02-09', '2027-02-05', '2027-02-09']], $dates,
            '10/01/2027 é domingo; 09/02/2027 é terça de Carnaval (sem banco): vai para a sexta 05/02');
    }

    public function testVisitCycleSchedulesMissingBuildingsAndClosesWithTheInspection(): void
    {
        $second = $this->condominium('Residencial Park');
        $third = $this->condominium('Edifício Aurora');
        $outside = $this->condominium('Fora do acesso');
        $me = $this->user([], [$this->condo, $second, $third]);
        $boss = $this->user([MyDay::TEAM], [$this->condo, $second, $third]);
        $cycle = new VisitCycle($this->pdo, new CondominiumScope($this->pdo));
        $today = new DateTimeImmutable('2026-11-26'); // quinta, 2ª quinzena de novembro
        $template = $this->template();

        // Park já visitado na quinzena (vistoria concluída); Aurora com vistoria em andamento.
        $this->inspection($second, $template, 'completed', '2026-11-18 10:00:00');
        $this->inspection($third, $template, 'in_progress', null);
        $this->inspection($outside, $template, 'completed', '2026-11-18 10:00:00');

        $view = $cycle->overview($me, $today, $today);
        self::assertSame('2026-11-2', $view['period']['key']);
        self::assertSame(['total' => 3, 'done' => 1, 'in_progress' => 1, 'scheduled' => 0, 'late' => 0, 'missing' => 1, 'percent' => 33], $view['summary']);
        self::assertSame(['Condomínio Solar', 'Edifício Aurora', 'Residencial Park'], array_column($view['rows'], 'condominium'), 'falta primeiro, feito por último; fora do acesso não aparece');
        self::assertSame(3, $view['period']['business_days_left'], '26, 27 e 30/11');
        self::assertTrue($view['can_schedule']);
        self::assertFalse($view['can_schedule_team']);

        $errors = $this->expectStatus(422, fn () => $cycle->schedule($me, ['assigned_to' => $boss->id], $today));
        self::assertArrayHasKey('assigned_to', $errors);

        $result = $cycle->schedule($boss, ['period' => '2026-11-2', 'assigned_to' => $me->id, 'start' => '09:00', 'per_day' => 2], $today);
        self::assertSame(['created' => 1, 'days' => ['2026-11-26'], 'assigned_to' => (int)$me->id], $result);
        $event = $this->pdo->query("SELECT id, title, type, starts_at, ends_at, assigned_to, condominium_id FROM studio_calendar_events WHERE type = 'visit'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['Visita – Condomínio Solar', 'visit', '2026-11-26 09:00:00', '2026-11-26 10:00:00', (int)$me->id, $this->condo],
            [$event['title'], $event['type'], $event['starts_at'], $event['ends_at'], (int)$event['assigned_to'], (int)$event['condominium_id']]);
        $this->expectStatus(422, fn () => $cycle->schedule($boss, ['assigned_to' => $me->id], $today));

        // A visita aparece no Meu Dia de quem vai, como Visita.
        $day = $this->service->day($me, $today, $today);
        self::assertSame(['Visita'], array_column($day['events'], 'type_label'));

        // No dia seguinte sem visita: atrasada.
        $late = $cycle->overview($me, $today, new DateTimeImmutable('2026-11-27'));
        self::assertSame('late', $late['rows'][0]['status']);

        // Concluir a vistoria no condomínio conclui a visita marcada e fecha o prédio na quinzena.
        $inspection = $this->inspection($this->condo, $template, 'completed', '2026-11-27 15:00:00');
        self::assertSame(1, $cycle->inspectionCompleted($inspection));
        self::assertSame('completed', $this->pdo->query("SELECT status FROM studio_calendar_events WHERE id = {$event['id']}")->fetchColumn());
        $after = $cycle->overview($me, $today, new DateTimeImmutable('2026-11-27'));
        self::assertSame(2, $after['summary']['done']);

        // Quinzena que passou: quem não foi visitado aparece como "Ficou sem visita" e não dá para agendar.
        $closed = $cycle->overview($me, new DateTimeImmutable('2026-11-05'), $today);
        self::assertTrue($closed['period']['closed']);
        self::assertSame(['missed', 'missed', 'missed'], array_column($closed['rows'], 'status'));
        self::assertFalse($closed['can_schedule']);
        $this->expectStatus(422, fn () => $cycle->schedule($me, ['period' => '2026-11-1'], $today));
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES (?, 'active')")->execute([$name]);
        return (int)$this->pdo->lastInsertId();
    }

    private function user(array $permissions, array $condominiums): User
    {
        $userId = $this->createUser(['level' => 5]);
        $slug = 'role_' . $userId;
        $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 10)')->execute([$slug, $slug]);
        $roleId = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $roleId]);
        foreach ($permissions as $permission) {
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'ERP')")->execute([$permission, $permission]);
            $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug = ?')->execute([$roleId, $permission]);
        }
        foreach ($condominiums as $condominium) {
            $this->pdo->prepare('INSERT INTO user_condominium_access (user_id, condominium_id) VALUES (?, ?)')->execute([$userId, $condominium]);
        }
        return (new User())->findById($userId);
    }

    private function template(): int
    {
        $this->pdo->exec("INSERT INTO inspection_templates (name, frequency) VALUES ('Ronda', 'biweekly')");
        return (int)$this->pdo->lastInsertId();
    }

    private function inspection(int $condo, int $template, string $status, ?string $completedAt): int
    {
        $this->pdo->prepare("INSERT INTO inspections (condominium_id, template_id, status, template_name, checkin_at, checkin_status, completed_at)
            VALUES (?, ?, ?, 'Ronda', ?, 'inside', ?)")->execute([$condo, $template, $status, $completedAt ?? '2026-11-26 08:00:00', $completedAt]);
        return (int)$this->pdo->lastInsertId();
    }

    /** @return array<string, string> */
    private function expectStatus(int $status, callable $action): array
    {
        try {
            $action();
        } catch (MyDayError $error) {
            self::assertSame($status, $error->status, $error->getMessage());
            return $error->errors;
        }
        self::fail("Esperava erro {$status}.");
    }
}

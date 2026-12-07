<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Inspections\Schedule;
use Source\Services\Support\TicketService;
use Source\Support\Access;
use Source\Support\Audit;

/**
 * Meu Dia (ADR 0630): o dia de trabalho de uma pessoa da equipe, montado do que o sistema já tem.
 *
 * - Compromissos: a agenda que já existe (studio_calendar_events), do responsável ou, sem responsável, de quem criou.
 * - Para agendar: chamados atribuídos à pessoa, em aberto ou em atendimento, sem compromisso marcado.
 * - Aguardando: chamados atribuídos à pessoa que esperam o cliente.
 * - Vistorias: planos dos quais a pessoa é responsável (sem responsável: quem criou o plano), na data devida.
 * - Vencimentos: itens do checklist de chegada sob responsabilidade da pessoa, com prazo ou validade nos próximos 45 dias.
 * - Painel da visita: o que acompanhar num condomínio (chamados abertos, vencimentos, pendências da última vistoria).
 *
 * - Ficou para trás (ADR 0658): compromisso/tarefa de dia anterior ainda não concluído, chamado do SAC com prazo vencido,
 *   vistoria atrasada e item do checklist vencido. Fica em vermelho no dia original e é levado para hoje até ser
 *   concluído, cancelado ou o chamado ser resolvido; aí volta ao normal. Olha até OVERDUE_DAYS dias para trás.
 * - Sem responsável (ADR 0658): chamados do SAC em aberto sem ninguém atribuído, para quem atende (support.manage).
 *
 * - Tarefas que se repetem (ADR 0689): "todo dia 28", "de segunda a sexta"... Cada ocorrência é um compromisso comum,
 *   criado com antecedência por MyDayRecurrence. Uma ocorrência que passou sem ser feita fica em vermelho só até a
 *   próxima chegar (a tarefa de todo dia não acumula 30 vermelhas).
 * - Visitas da quinzena (ADR 0689): o tipo Visita, marcado à mão ou em lote pelo VisitCycle.
 * - Contas da semana (ADR 0706): contas a pagar dos condomínios de que a pessoa cuida do financeiro, no dia do
 *   vencimento (MyDayBills); a vencida e não paga entra no que ficou para trás.
 * - Manutenções agendadas (ADR 0750): as do cadastro de Manutenções, para toda a equipe, no dia da data prevista
 *   (MyDayMaintenances); a que passou da data sem conclusão entra no que ficou para trás de todos.
 * - Rotinas automáticas por papel (ADR 0758): folha, prestação de contas, boletos e leituras do dia 28, conferir as
 *   baixas, marcos de atraso, reservas, encomendas, visitantes, convites, seguro, contratos, mandato e o sistema, cada
 *   papel com a sua parte (MyDayRoutines). A rotina da pessoa que passou do prazo entra no que ficou para trás dela; as
 *   que ela só acompanha aparecem marcadas "Acompanhar". Gerente e Administrador global veem também o que ficou para
 *   trás de cada pessoa da equipe (team_late).
 *
 * Cada pessoa vê o próprio dia; ver o de outra pessoa ou marcar compromisso para ela exige erp.myday.team.
 * Nada aqui muda chamado, vistoria ou checklist: cada linha leva à tela que resolve.
 */
final class MyDay
{
    public const TEAM = 'erp.myday.team';
    public const TYPES = ['meeting' => 'Compromisso', 'task' => 'Tarefa', 'deadline' => 'Prazo', 'support' => 'Atendimento', 'visit' => 'Visita'];
    private const OPEN = ['open', 'in_progress'];
    private const CLOSED = ['resolved', 'closed'];
    private const PRIORITY_ORDER = ['urgent' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
    private const SOON_DAYS = 45;
    /** Até quantos dias para trás um compromisso não concluído ainda é levado para hoje (ADR 0658). */
    public const OVERDUE_DAYS = 30;
    /** Quem atende chamados do SAC vê os que estão sem responsável (ADR 0631/0658). */
    public const SUPPORT = 'support.manage';
    private const UNASSIGNED_LIMIT = 50;
    /** Quantos itens de cada pessoa aparecem no "ficou para trás da equipe" (ADR 0758). */
    public const TEAM_LATE_ITEMS = 5;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    public function canSeeTeam(User $viewer): bool
    {
        return Access::can(self::TEAM, $viewer);
    }

    /**
     * Pessoa cujo dia será mostrado: o próprio usuário ou, com erp.myday.team, alguém da equipe.
     *
     * @throws MyDayError 403 sem permissão, 404 pessoa inexistente
     */
    public function owner(User $viewer, ?int $personId): User
    {
        if ($personId === null || $personId === (int)$viewer->id) {
            return $viewer;
        }
        if (!$this->canSeeTeam($viewer)) {
            throw new MyDayError('person', 'Você só pode ver o seu próprio dia.', 403);
        }
        $person = (new User())->findById($personId);
        if (!$person || (string)$person->status === 'trash') {
            throw new MyDayError('person', 'Pessoa não encontrada.', 404);
        }
        return $person;
    }

    /** @return list<array{id:int,name:string}> quem aparece no seletor de pessoa (a equipe) */
    public function team(): array
    {
        $rows = $this->pdo->query("SELECT id, NULLIF(TRIM(CONCAT(first_name, ' ', last_name)), '') AS name FROM users
            WHERE status <> 'trash' AND " . \Source\Support\TeamMembers::sql() . " ORDER BY first_name, last_name")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static fn(array $r): array => ['id' => (int)$r['id'], 'name' => (string)($r['name'] ?? ('#' . $r['id']))], $rows);
    }

    /**
     * O dia inteiro da pessoa. $date é o dia mostrado; a semana é a de segunda a domingo que contém o dia.
     *
     * @return array<string, mixed>
     */
    public function day(User $owner, DateTimeImmutable $date, ?DateTimeImmutable $today = null): array
    {
        $date = $date->setTime(0, 0);
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $weekStart = $date->modify('monday this week');
        $weekEnd = $weekStart->modify('+6 days');
        // Faixa dos dias (pedido do Djalma, 22/11): o dia mostrado no meio, 3 antes e 3 depois.
        $stripStart = $date->modify('-3 days');
        $stripEnd = $date->modify('+3 days');
        $userId = (int)$owner->id;
        // Tarefas que se repetem (ADR 0689): garante as ocorrências do que vai aparecer na tela.
        $recurrence = new MyDayRecurrence($this->pdo);
        $recurrence->extendFor($userId, max($weekEnd, $stripEnd, $today->modify('+' . MyDayRecurrence::HORIZON_DAYS . ' days')));

        $allEvents = $this->events($userId, min($weekStart, $stripStart), max($weekEnd, $stripEnd), $today);
        $events = array_values(array_filter($allEvents, static fn(array $e): bool => substr($e['starts_at'], 0, 10) >= $weekStart->format('Y-m-d') && substr($e['starts_at'], 0, 10) <= $weekEnd->format('Y-m-d')));
        $tickets = $this->tickets($userId, $today);
        $toSchedule = array_values(array_filter($tickets, static fn(array $t): bool => in_array($t['status'], self::OPEN, true) && $t['scheduled_event_id'] === null));
        $waiting = array_values(array_filter($tickets, static fn(array $t): bool => $t['status'] === 'waiting_customer'));
        $visits = $this->visits($userId, $today, max($weekEnd, $stripEnd, $today->modify('+14 days')));
        $deadlines = $this->deadlines($userId, $today);
        $overdue = $this->overdueItems($userId, $today, $tickets, $visits, $deadlines);
        $unassigned = $this->unassigned($owner, $today);
        $billService = new MyDayBills($this->pdo, $this->scope);
        $allBills = $billService->between($owner, min($weekStart, $stripStart), max($weekEnd, $stripEnd), $today);
        $overdue = $this->withBills($overdue, $billService->overdue($owner, $today));
        $maintenanceService = new MyDayMaintenances($this->pdo, $this->scope);
        $allMaintenances = $maintenanceService->between($owner, min($weekStart, $stripStart), max($weekEnd, $stripEnd), $today);
        $overdue = $this->withMaintenances($overdue, $maintenanceService->overdue($owner, $today));
        $routineService = new MyDayRoutines($this->pdo, $this->scope);
        $allRoutines = $routineService->between($owner, $today, max($weekEnd, $stripEnd, $today));
        $overdue = $this->withRoutines($overdue, array_values(array_filter($allRoutines, static fn(array $r): bool => $r['overdue'] && $r['mode'] === 'own')));
        $overdue = $this->withResponsible($overdue, $owner);

        $dayKey = $date->format('Y-m-d');
        $dayRoutines = array_values(array_filter($allRoutines, static fn(array $r): bool => MyDayRoutines::showsOn($r, $dayKey, $today->format('Y-m-d'))));
        $dayEvents = array_values(array_filter($events, static fn(array $e): bool => substr($e['starts_at'], 0, 10) === $dayKey));
        $dayVisits = array_values(array_filter($visits, static fn(array $v): bool => $v['due_on'] === $dayKey || ($dayKey === $today->format('Y-m-d') && $v['overdue'])));
        $dayDeadlines = array_values(array_filter($tickets, static fn(array $t): bool => $t['due_on'] === $dayKey && in_array($t['status'], self::OPEN, true)));

        $lateByDay = array_count_values(array_column($overdue, 'due_on'));
        $dayInfo = static function (DateTimeImmutable $d) use ($allEvents, $visits, $tickets, $today, $dayKey, $lateByDay, $overdue, $allBills, $allMaintenances, $allRoutines): array {
            $key = $d->format('Y-m-d');
            $isToday = $key === $today->format('Y-m-d');
            $count = count(array_filter($allEvents, static fn(array $e): bool => substr($e['starts_at'], 0, 10) === $key && $e['status'] !== 'cancelled'))
                + count(array_filter($visits, static fn(array $v): bool => $v['due_on'] === $key))
                + count(array_filter($tickets, static fn(array $t): bool => $t['due_on'] === $key && in_array($t['status'], self::OPEN, true)))
                + count(array_filter($allBills, static fn(array $b): bool => $b['due_on'] === $key && $b['paid_on'] === null))
                + count(array_filter($allMaintenances, static fn(array $m): bool => $m['planned_on'] === $key && !$m['done']))
                + count(array_filter($allRoutines, static fn(array $r): bool => $r['due_on'] === $key && !$r['done'] && $r['mode'] === 'own'));
            return ['date' => $key, 'weekday' => self::weekday($d), 'day' => (int)$d->format('j'), 'count' => $count,
                'today' => $isToday, 'selected' => $key === $dayKey,
                // Vermelho no círculo: o que daquele dia ficou para trás; hoje mostra quantos foram levados para ele.
                'overdue' => $lateByDay[$key] ?? 0, 'carried' => $isToday ? count($overdue) : 0];
        };
        $week = [];
        $strip = [];
        for ($i = 0; $i < 7; $i++) {
            $week[] = $dayInfo($weekStart->modify("+{$i} days"));
            $strip[] = $dayInfo($stripStart->modify("+{$i} days"));
        }

        $scheduled = array_filter($dayEvents, static fn(array $e): bool => $e['status'] !== 'cancelled');
        $minutes = array_sum(array_map(static fn(array $e): int => $e['minutes'], $scheduled));
        $weekBills = array_values(array_filter($allBills, static fn(array $b): bool => $b['due_on'] >= $weekStart->format('Y-m-d') && $b['due_on'] <= $weekEnd->format('Y-m-d')));
        $weekRoutines = array_values(array_filter($allRoutines, static fn(array $r): bool => $r['due_on'] >= $weekStart->format('Y-m-d') && $r['due_on'] <= $weekEnd->format('Y-m-d')));
        $weekMaintenances = array_values(array_filter($allMaintenances, static fn(array $m): bool => $m['planned_on'] >= $weekStart->format('Y-m-d') && $m['planned_on'] <= $weekEnd->format('Y-m-d')));
        $weekVisits = array_values(array_filter($visits, static fn(array $v): bool => $v['due_on'] >= $weekStart->format('Y-m-d') && $v['due_on'] <= $weekEnd->format('Y-m-d') || $v['overdue']));

        return [
            'date' => $dayKey,
            'today' => $today->format('Y-m-d'),
            'person' => ['id' => $userId, 'name' => self::name($owner)],
            'summary' => [
                'commitments' => count($scheduled),
                'commitment_minutes' => $minutes,
                'done' => count(array_filter($scheduled, static fn(array $e): bool => $e['status'] === 'completed')),
                'to_schedule' => count($toSchedule),
                'waiting' => count($waiting),
                'overdue' => count($overdue),
                'overdue_oldest' => $overdue[0]['due_on'] ?? null,
                'unassigned' => count($unassigned),
                'week_visits' => count($weekVisits),
                'week_condominiums' => count(array_unique(array_column($weekVisits, 'condominium_id'))),
                'week_bills' => MyDayBills::summary($weekBills),
                'week_maintenances' => MyDayMaintenances::summary($weekMaintenances),
                'routines' => MyDayRoutines::summary($dayRoutines),
                'week_routines' => MyDayRoutines::summary($weekRoutines),
            ],
            'week' => $week,
            'strip' => $strip,
            'events' => $dayEvents,
            'week_events' => $events,
            'day_visits' => $dayVisits,
            'day_deadlines' => $dayDeadlines,
            'day_bills' => array_values(array_filter($allBills, static fn(array $b): bool => $b['due_on'] === $dayKey)),
            'bills' => $weekBills,
            'day_maintenances' => array_values(array_filter($allMaintenances, static fn(array $m): bool => $m['planned_on'] === $dayKey)),
            'maintenances' => $weekMaintenances,
            'day_routines' => $dayRoutines,
            'routines' => $weekRoutines,
            'team_late' => $dayKey === $today->format('Y-m-d') ? $this->teamLate($owner, $today) : [],
            'to_schedule' => $toSchedule,
            'waiting' => $waiting,
            'visits' => $visits,
            'deadlines' => $deadlines,
            'overdue' => $overdue,
            'unassigned' => $unassigned,
            'recurrences' => $recurrence->listFor($userId, $today),
        ];
    }

    /**
     * Só o que ficou para trás (ADR 0658), para o selo do menu, o alerta das 7h e GET /api/v1/my-day/overdue.
     *
     * @return array{count:int, oldest:?string, items:list<array<string, mixed>>}
     */
    public function overdue(User $owner, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $userId = (int)$owner->id;
        $items = $this->overdueItems($userId, $today, $this->tickets($userId, $today),
            $this->visits($userId, $today, $today), $this->deadlines($userId, $today));
        $items = $this->withBills($items, (new MyDayBills($this->pdo, $this->scope))->overdue($owner, $today));
        $items = $this->withMaintenances($items, (new MyDayMaintenances($this->pdo, $this->scope))->overdue($owner, $today));
        $items = $this->withRoutines($items, (new MyDayRoutines($this->pdo, $this->scope))->overdue($owner, $today));
        $items = $this->withResponsible($items, $owner);
        return ['count' => count($items), 'oldest' => $items[0]['due_on'] ?? null, 'items' => $items];
    }

    /**
     * Quem está com cada item do que ficou para trás (ADR 0772): a própria pessoa do Meu Dia (o item está na lista dela
     * porque é dela), menos a manutenção, que é da equipe toda e mostra quem agendou. responsible.photo é a miniatura
     * da foto do perfil (Avatar) ou null (o ERP e o app mostram as iniciais).
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    private function withResponsible(array $items, User $owner): array
    {
        $ownerId = (int)$owner->id;
        $ownerName = self::name($owner);
        $ids = [$ownerId];
        foreach ($items as $i) {
            if (($i['kind'] ?? '') === 'maintenance' && !empty($i['responsible_id'])) {
                $ids[] = (int)$i['responsible_id'];
            }
        }
        \Source\Support\Avatar::preload($ids);
        foreach ($items as $k => $i) {
            $maintenance = ($i['kind'] ?? '') === 'maintenance';
            $id = $maintenance ? (!empty($i['responsible_id']) ? (int)$i['responsible_id'] : null) : $ownerId;
            $name = $maintenance ? ($id !== null ? (string)($i['responsible_name'] ?? ('#' . $id)) : 'Equipe') : $ownerName;
            $items[$k]['responsible'] = ['id' => $id, 'name' => $name, 'role' => $maintenance ? 'Agendou' : 'Responsável',
                'initials' => \Source\Support\Avatar::initials($name), 'photo' => \Source\Support\Avatar::url($id)];
            unset($items[$k]['responsible_id'], $items[$k]['responsible_name']);
        }
        return $items;
    }

    /**
     * O que ficou para trás de cada pessoa da equipe (ADR 0758), para quem tem o Administrativo como área dele (Gerente e
     * Administrador global): "sempre que ficar uma tarefa para trás, o gerente tem que ver que não foi feito".
     * Só pessoas com algo atrasado, da mais atrasada para a menos; até TEAM_LATE_ITEMS itens de cada uma.
     *
     * @return list<array{person_id:int, name:string, count:int, oldest:?string, items:list<array<string, mixed>>}>
     */
    public function teamLate(User $viewer, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $routines = new MyDayRoutines($this->pdo, $this->scope);
        if (!in_array('administrative', $routines->areasOf($viewer)['own'], true)) {
            return [];
        }
        $allowed = array_flip($this->scope->allowedIds($viewer));
        $global = $this->scope->hasGlobalAccess($viewer);
        $out = [];
        foreach ($this->team() as $member) {
            if ($member['id'] === (int)$viewer->id) {
                continue;
            }
            $person = (new User())->findById($member['id']);
            if ($person === null || !Access::can('erp.access', $person)) {
                continue;
            }
            // Só o que é de condomínio do acesso de quem vê (sem condomínio: tarefa interna, entra).
            $items = array_values(array_filter($this->overdue($person, $today)['items'],
                static fn(array $i): bool => $global || ($i['condominium_id'] ?? null) === null || isset($allowed[(int)$i['condominium_id']])));
            if ($items === []) {
                continue;
            }
            $out[] = ['person_id' => $member['id'], 'name' => $member['name'], 'count' => count($items), 'oldest' => $items[0]['due_on'],
                'initials' => \Source\Support\Avatar::initials($member['name']), 'photo' => \Source\Support\Avatar::url($member['id']),
                'items' => array_slice($items, 0, self::TEAM_LATE_ITEMS)];
        }
        usort($out, static fn(array $a, array $b): int => [$a['oldest'], -$a['count'], $a['name']] <=> [$b['oldest'], -$b['count'], $b['name']]);
        return $out;
    }

    /**
     * Painel da visita: o que acompanhar num condomínio do escopo de quem vê.
     *
     * @return array<string, mixed>
     * @throws MyDayError 404 fora do escopo
     */
    public function visitPanel(User $viewer, int $condominiumId, ?DateTimeImmutable $today = null): array
    {
        if (!$this->scope->canAccess($viewer, $condominiumId)) {
            throw new MyDayError('condominium_id', 'Condomínio não encontrado no seu acesso.', 404);
        }
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $condo = $this->pdo->prepare("SELECT c.id, c.name, CONCAT_WS(', ', NULLIF(CONCAT_WS(', ', c.street, c.number), ''), c.district, c.city) AS address FROM condominiums c WHERE c.id = ?");
        $condo->execute([$condominiumId]);
        $row = $condo->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new MyDayError('condominium_id', 'Condomínio não encontrado.', 404);
        }

        $tickets = $this->pdo->prepare("SELECT id, protocol, subject, priority, status, category, due_at FROM studio_support_tickets
            WHERE condominium_id = ? AND status IN ('open', 'in_progress', 'waiting_customer')
            ORDER BY FIELD(priority, 'urgent', 'high', 'medium', 'low'), due_at");
        $tickets->execute([$condominiumId]);
        $open = array_map(fn(array $t): array => $this->ticketRow($t, $today), $tickets->fetchAll(PDO::FETCH_ASSOC) ?: []);

        $items = $this->pdo->prepare("SELECT id, title, status, due_date, expires_at FROM condominium_onboarding_items
            WHERE condominium_id = ? AND status <> 'not_applicable'
              AND ((status IN ('pending', 'action_required', 'in_progress') AND due_date IS NOT NULL AND due_date <= ?)
                OR (status = 'regular' AND expires_at IS NOT NULL AND expires_at <= ?))
            ORDER BY COALESCE(expires_at, due_date)");
        $limit = $today->modify('+' . self::SOON_DAYS . ' days')->format('Y-m-d');
        $items->execute([$condominiumId, $limit, $limit]);
        $documents = array_map(fn(array $i): array => $this->deadlineRow($i, $today), $items->fetchAll(PDO::FETCH_ASSOC) ?: []);

        $last = $this->pdo->prepare("SELECT i.id, i.template_name, i.completed_at, i.summary,
                (SELECT COUNT(*) FROM inspection_answers a WHERE a.inspection_id = i.id AND a.result = 'issue') AS issues
            FROM inspections i WHERE i.condominium_id = ? AND i.status = 'completed' ORDER BY i.completed_at DESC LIMIT 1");
        $last->execute([$condominiumId]);
        $lastVisit = $last->fetch(PDO::FETCH_ASSOC) ?: null;

        $byCategory = static fn(string $category): array => array_values(array_filter($open, static fn(array $t): bool => $t['category'] === $category));
        return [
            'condominium' => ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'address' => (string)($row['address'] ?? '')],
            'tickets' => $open,
            'urgent' => count(array_filter($open, static fn(array $t): bool => in_array($t['priority'], ['urgent', 'high'], true))),
            'documents' => $documents,
            'pending_from_last_visit' => $byCategory('Pendência de vistoria'),
            'last_visit' => $lastVisit === null ? null : [
                'id' => (int)$lastVisit['id'], 'template' => (string)$lastVisit['template_name'],
                'completed_at' => (string)$lastVisit['completed_at'], 'issues' => (int)$lastVisit['issues'],
            ],
        ];
    }

    /**
     * Novo compromisso na agenda. Para outra pessoa, exige erp.myday.team. Com ticket_id, o chamado sai de "Para agendar".
     *
     * @param array<string, mixed> $input title, date, start, end, type, condominium_id, ticket_id, description, assigned_to
     * @throws MyDayError
     */
    public function createEvent(User $viewer, array $input): int
    {
        return $this->create($viewer, $input)['id'];
    }

    /**
     * Igual ao createEvent, com a repetição (ADR 0689): repeat (daily|every_15_days|every_30_days, ADR 0701) e repeat_until;
     * date é o dia de início, de onde a contagem parte.
     * Com repetição, id é a primeira ocorrência e recurrence_id a regra.
     *
     * @param array<string, mixed> $input
     * @return array{id:int, recurrence_id:?int, created:int, date?:string, shifted_from?:?string}
     * @throws MyDayError
     */
    public function create(User $viewer, array $input, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $text = static fn(string $key, int $max): string => mb_substr(trim(strip_tags((string)($input[$key] ?? ''))), 0, $max);
        $int = static fn(string $key): ?int => ($v = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false ? null : (int)$v;
        $errors = [];
        $title = $text('title', 180);
        if (mb_strlen($title) < 3) {
            $errors['title'] = 'Diga em poucas palavras o que é (pelo menos 3 letras).';
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($input['date'] ?? ''));
        if ($date === false) {
            $errors['date'] = 'Escolha o dia.';
        }
        $start = self::time((string)($input['start'] ?? ''));
        $end = self::time((string)($input['end'] ?? ''));
        if ($start === null) {
            $errors['start'] = 'Informe a hora de início (ex.: 09:00).';
        }
        if (($input['end'] ?? '') !== '' && $end === null) {
            $errors['end'] = 'Hora de fim inválida.';
        }
        if ($start !== null && $end !== null && $end <= $start) {
            $errors['end'] = 'O fim precisa ser depois do início.';
        }
        $type = array_key_exists((string)($input['type'] ?? ''), self::TYPES) ? (string)$input['type'] : 'meeting';
        $condominiumId = $int('condominium_id');
        if ($condominiumId !== null && !$this->scope->canAccess($viewer, $condominiumId)) {
            $errors['condominium_id'] = 'Condomínio indisponível para a sua conta.';
        }
        $assignee = $int('assigned_to') ?? (int)$viewer->id;
        if ($assignee !== (int)$viewer->id) {
            if (!$this->canSeeTeam($viewer)) {
                $errors['assigned_to'] = 'Você só pode marcar compromissos para você.';
            } elseif (!in_array($assignee, array_column($this->team(), 'id'), true)) {
                $errors['assigned_to'] = 'Escolha alguém da equipe.';
            }
        }
        $ticketId = $int('ticket_id');
        if ($ticketId !== null) {
            $ticket = $this->pdo->prepare('SELECT id, condominium_id, assigned_to FROM studio_support_tickets WHERE id = ?');
            $ticket->execute([$ticketId]);
            $found = $ticket->fetch(PDO::FETCH_ASSOC);
            if (!is_array($found) || ((int)$found['assigned_to'] !== $assignee && !$this->canSeeTeam($viewer))) {
                $errors['ticket_id'] = 'Chamado não encontrado entre os seus.';
            } elseif ($condominiumId === null && $found['condominium_id'] !== null) {
                $condominiumId = (int)$found['condominium_id'];
            }
        }
        [$rule, $repeatErrors] = MyDayRecurrence::parse($input, $date ?: null);
        $errors += $repeatErrors;
        if ($rule !== null && $ticketId !== null) {
            $errors['repeat'] = 'O horário de um chamado não se repete. Marque sem repetir.';
        }
        if ($rule !== null && $date !== false && MyDayRecurrence::dates($rule['frequency'], $date, null, max($date, $today),
                max($date, $today)->modify('+' . MyDayRecurrence::HORIZON_DAYS . ' days'), $rule['until'] !== null ? new DateTimeImmutable($rule['until']) : null) === []) {
            $errors['repeat_until'] = 'Com essa regra não cai nenhum dia até a data final.';
        }
        if ($errors !== []) {
            throw MyDayError::invalid($errors);
        }
        $day = $date->format('Y-m-d');
        if ($rule !== null) {
            $made = (new MyDayRecurrence($this->pdo))->create($viewer, [
                'title' => $title, 'description' => $text('description', 2000) ?: null, 'type' => $type, 'start' => $start, 'end' => $end,
                'date' => $day, 'assigned_to' => $assignee, 'condominium_id' => $condominiumId,
            ], $rule, $today);
            return ['id' => (int)$made['first_event_id'], 'recurrence_id' => $made['recurrence_id'], 'created' => $made['created']];
        }
        // Fim de semana e feriado (ADR 0771): resolve no dia útil anterior e guarda o dia original.
        $original = $day;
        $before = WeekendShift::taskDay($day, (new WeekendShift($this->pdo))->local($condominiumId));
        if ($before >= $today->format('Y-m-d')) {   // a sexta que já passou não serve: fica no dia escolhido
            $day = $before;
        }
        $stored = WeekendShift::stored($this->pdo);
        $this->pdo->prepare('INSERT INTO studio_calendar_events (title, description, starts_at, ends_at, type, status, assigned_to, condominium_id, ticket_id, '
            . ($stored ? 'shifted_from, ' : '') . 'created_by)
            VALUES (?, ?, ?, ?, ?, \'scheduled\', ?, ?, ?, ' . ($stored ? '?, ' : '') . '?)')->execute(array_merge([
            $title, $text('description', 2000) ?: null, "{$day} {$start}:00", $end !== null ? "{$day} {$end}:00" : null, $type,
            $assignee, $condominiumId, $ticketId], $stored ? [$original !== $day ? $original : null] : [], [(int)$viewer->id,
        ]));
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'studio_calendar_events', $id, null, ['title' => $title, 'starts_at' => "{$day} {$start}:00",
            'assigned_to' => $assignee, 'condominium_id' => $condominiumId, 'ticket_id' => $ticketId, 'shifted_from' => $original !== $day ? $original : null]);
        return ['id' => $id, 'recurrence_id' => null, 'created' => 1, 'date' => $day, 'shifted_from' => $original !== $day ? $original : null];
    }

    /**
     * Concluir, cancelar ou reabrir um compromisso: o responsável, quem criou, ou quem vê a equipe.
     *
     * @throws MyDayError
     */
    public function setEventStatus(User $viewer, int $eventId, string $status): void
    {
        if (!in_array($status, ['scheduled', 'completed', 'cancelled'], true)) {
            throw MyDayError::invalid(['status' => 'Situação inválida.']);
        }
        $stmt = $this->pdo->prepare('SELECT id, status, assigned_to, created_by FROM studio_calendar_events WHERE id = ?');
        $stmt->execute([$eventId]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);
        $mine = is_array($event) && in_array((int)$viewer->id, [(int)$event['assigned_to'], (int)$event['created_by']], true);
        if (!is_array($event) || (!$mine && !$this->canSeeTeam($viewer))) {
            throw new MyDayError('event', 'Compromisso não encontrado.', 404);
        }
        if ($event['status'] === $status) {
            return;
        }
        $this->pdo->prepare('UPDATE studio_calendar_events SET status = ? WHERE id = ?')->execute([$status, $eventId]);
        Audit::record('update', 'studio_calendar_events', $eventId, ['status' => $event['status']], ['status' => $status]);
    }

    /**
     * Adiar ou mudar o horário de um compromisso ainda marcado (ADR 0668, app Meu Dia): novo dia e hora de início.
     * Sem hora de fim, mantém a duração que já tinha. Mesmas regras de quem pode mexer do setEventStatus.
     *
     * @param array<string, mixed> $input date (AAAA-MM-DD), start (HH:MM), end (HH:MM, opcional)
     * @return array{starts_at: string, ends_at: ?string}
     * @throws MyDayError
     */
    public function moveEvent(User $viewer, int $eventId, array $input): array
    {
        $stmt = $this->pdo->prepare('SELECT id, status, starts_at, ends_at, assigned_to, created_by FROM studio_calendar_events WHERE id = ?');
        $stmt->execute([$eventId]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);
        $mine = is_array($event) && in_array((int)$viewer->id, [(int)$event['assigned_to'], (int)$event['created_by']], true);
        if (!is_array($event) || (!$mine && !$this->canSeeTeam($viewer))) {
            throw new MyDayError('event', 'Compromisso não encontrado.', 404);
        }
        if ($event['status'] !== 'scheduled') {
            throw MyDayError::invalid(['status' => 'Só dá para mudar o horário de um compromisso em aberto. Reabra antes.']);
        }
        $errors = [];
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($input['date'] ?? ''));
        if ($date === false) {
            $errors['date'] = 'Escolha o dia.';
        }
        $start = self::time((string)($input['start'] ?? ''));
        if ($start === null) {
            $errors['start'] = 'Informe a hora de início (ex.: 09:00).';
        }
        $end = self::time((string)($input['end'] ?? ''));
        if (($input['end'] ?? '') !== '' && $end === null) {
            $errors['end'] = 'Hora de fim inválida.';
        }
        if ($start !== null && $end !== null && $end <= $start) {
            $errors['end'] = 'O fim precisa ser depois do início.';
        }
        if ($errors !== []) {
            throw MyDayError::invalid($errors);
        }
        $startsAt = $date->format('Y-m-d') . " {$start}:00";
        $endsAt = null;
        if ($end !== null) {
            $endsAt = $date->format('Y-m-d') . " {$end}:00";
        } elseif ($event['ends_at'] !== null) {
            $minutes = max(0, (int)round((strtotime((string)$event['ends_at']) - strtotime((string)$event['starts_at'])) / 60));
            $endsAt = (new DateTimeImmutable($startsAt))->modify("+{$minutes} minutes")->format('Y-m-d H:i:s');
        }
        $this->pdo->prepare('UPDATE studio_calendar_events SET starts_at = ?, ends_at = ? WHERE id = ?')->execute([$startsAt, $endsAt, $eventId]);
        Audit::record('update', 'studio_calendar_events', $eventId, ['starts_at' => $event['starts_at'], 'ends_at' => $event['ends_at']], ['starts_at' => $startsAt, 'ends_at' => $endsAt]);
        return ['starts_at' => $startsAt, 'ends_at' => $endsAt];
    }

    /**
     * Passar para o próximo dia útil (ADR 0771): a tarefa que caía no sábado, domingo ou feriado e foi para o dia útil
     * anterior vai para o primeiro dia útil depois do dia original (a segunda), no mesmo horário. Mesmas regras do moveEvent.
     *
     * @return array{starts_at: string, ends_at: ?string}
     * @throws MyDayError
     */
    public function pushForward(User $viewer, int $eventId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, starts_at, ends_at, ' . (WeekendShift::stored($this->pdo) ? 'shifted_from' : 'NULL AS shifted_from') . ', condominium_id, assigned_to, created_by FROM studio_calendar_events WHERE id = ?');
        $stmt->execute([$eventId]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);
        $mine = is_array($event) && in_array((int)$viewer->id, [(int)$event['assigned_to'], (int)$event['created_by']], true);
        if (!is_array($event) || (!$mine && !$this->canSeeTeam($viewer))) {
            throw new MyDayError('event', 'Compromisso não encontrado.', 404);
        }
        if ($event['shifted_from'] === null) {
            throw MyDayError::invalid(['date' => 'Este compromisso não caía no fim de semana nem em feriado. Use Adiar para mudar o dia.']);
        }
        $local = (new WeekendShift($this->pdo))->local($event['condominium_id'] !== null ? (int)$event['condominium_id'] : null);
        $date = WeekendShift::nextBusinessDay((string)$event['shifted_from'], $local);
        $end = $event['ends_at'] !== null ? date('H:i', (int)strtotime((string)$event['ends_at'])) : '';
        return $this->moveEvent($viewer, $eventId, ['date' => $date, 'start' => date('H:i', (int)strtotime((string)$event['starts_at'])), 'end' => $end]);
    }

    /* ---------------------------------------------------------------- consultas */

    /** @return list<array<string, mixed>> */
    private function events(int $userId, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $today): array
    {
        $todayKey = $today->format('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT e.id, e.title, e.description, e.starts_at, e.ends_at, e.type, e.status, e.condominium_id, e.ticket_id,
                e.recurrence_id, " . (WeekendShift::stored($this->pdo) ? 'e.shifted_from' : 'NULL AS shifted_from') . ", c.name AS condominium, t.protocol, t.status AS ticket_status
            FROM studio_calendar_events e
            LEFT JOIN condominiums c ON c.id = e.condominium_id
            LEFT JOIN studio_support_tickets t ON t.id = e.ticket_id
            WHERE (e.assigned_to = :user OR (e.assigned_to IS NULL AND e.created_by = :creator))
              AND e.starts_at >= :from AND e.starts_at < :to
            ORDER BY e.starts_at, e.id");
        $stmt->execute(['user' => $userId, 'creator' => $userId, 'from' => $from->format('Y-m-d 00:00:00'), 'to' => $to->modify('+1 day')->format('Y-m-d 00:00:00')]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $labels = (new MyDayRecurrence($this->pdo))->labels(array_column($rows, 'recurrence_id'));
        $shift = new WeekendShift($this->pdo);
        return array_map(static function (array $e) use ($todayKey, $labels, $shift): array {
            $start = strtotime((string)$e['starts_at']);
            $end = $e['ends_at'] !== null ? strtotime((string)$e['ends_at']) : null;
            return [
                'id' => (int)$e['id'], 'title' => (string)$e['title'], 'description' => (string)($e['description'] ?? ''),
                'starts_at' => (string)$e['starts_at'], 'ends_at' => $e['ends_at'] !== null ? (string)$e['ends_at'] : null,
                'start' => date('H:i', $start), 'end' => $end !== null ? date('H:i', $end) : null,
                'minutes' => $end !== null && $end > $start ? (int)(($end - $start) / 60) : 30,
                'type' => (string)$e['type'], 'type_label' => self::TYPES[$e['type']] ?? 'Compromisso', 'status' => (string)$e['status'],
                'condominium_id' => $e['condominium_id'] !== null ? (int)$e['condominium_id'] : null, 'condominium' => $e['condominium'] !== null ? (string)$e['condominium'] : null,
                'ticket_id' => $e['ticket_id'] !== null ? (int)$e['ticket_id'] : null, 'protocol' => $e['protocol'] !== null ? (string)$e['protocol'] : null,
                'recurrence_id' => $e['recurrence_id'] !== null ? (int)$e['recurrence_id'] : null,
                'repeat_label' => $e['recurrence_id'] !== null ? ($labels[(int)$e['recurrence_id']] ?? null) : null,
                // Fim de semana e feriado (ADR 0771): "Era sáb 12/12"; can_push_forward = pode passar para o próximo dia útil.
                ...WeekendShift::marks($e['shifted_from'] !== null ? (string)$e['shifted_from'] : null, substr((string)$e['starts_at'], 0, 10)),
                'can_push_forward' => $e['shifted_from'] !== null && $e['status'] === 'scheduled' && substr((string)$e['starts_at'], 0, 10) <= (string)$e['shifted_from'],
                'push_to' => $e['shifted_from'] !== null ? WeekendShift::nextBusinessDay((string)$e['shifted_from'], $shift->local($e['condominium_id'] !== null ? (int)$e['condominium_id'] : null)) : null,
                // Ficou para trás (ADR 0658): dia passou, não foi concluído nem cancelado e o chamado dele não foi resolvido.
                'overdue' => $e['status'] === 'scheduled' && substr((string)$e['starts_at'], 0, 10) < $todayKey
                    && !in_array((string)($e['ticket_status'] ?? ''), self::CLOSED, true),
            ];
        }, $rows);
    }

    /**
     * Tudo o que ficou para trás e é levado para hoje (ADR 0658), do mais antigo para o mais novo.
     * Um chamado agendado num compromisso atrasado aparece uma vez só (pelo compromisso); o chamado da vistoria
     * atrasada também (pela vistoria).
     *
     * @param list<array<string, mixed>> $tickets @param list<array<string, mixed>> $visits @param list<array<string, mixed>> $deadlines
     * @return list<array<string, mixed>>
     */
    private function overdueItems(int $userId, DateTimeImmutable $today, array $tickets, array $visits, array $deadlines): array
    {
        $todayKey = $today->format('Y-m-d');
        $late = static fn(string $dueOn): int => max(1, (int)(new DateTimeImmutable($dueOn))->diff($today)->format('%a'));
        $item = static fn(string $kind, int $id, string $title, string $dueOn, ?int $condoId, ?string $condo, ?int $ticketId, ?string $protocol, string $status, ?string $time = null): array => [
            'kind' => $kind, 'id' => $id, 'title' => $title, 'due_on' => $dueOn, 'days_late' => $late($dueOn), 'time' => $time,
            'condominium_id' => $condoId, 'condominium' => $condo, 'ticket_id' => $ticketId, 'protocol' => $protocol, 'status' => $status,
        ];

        $stmt = $this->pdo->prepare("SELECT e.id, e.title, e.starts_at, e.condominium_id, c.name AS condominium, e.ticket_id, t.protocol
            FROM studio_calendar_events e
            LEFT JOIN condominiums c ON c.id = e.condominium_id
            LEFT JOIN studio_support_tickets t ON t.id = e.ticket_id
            WHERE (e.assigned_to = :user OR (e.assigned_to IS NULL AND e.created_by = :creator))
              AND e.status = 'scheduled' AND e.starts_at >= :from AND e.starts_at < :today
              AND (t.id IS NULL OR t.status NOT IN ('resolved', 'closed'))
              AND (e.recurrence_id IS NULL OR NOT EXISTS (SELECT 1 FROM studio_calendar_events n
                    WHERE n.recurrence_id = e.recurrence_id AND n.occurs_on > e.occurs_on AND n.occurs_on <= :todayDate))
            ORDER BY e.starts_at, e.id");
        $stmt->execute(['user' => $userId, 'creator' => $userId, 'todayDate' => $todayKey, 'from' => $today->modify('-' . self::OVERDUE_DAYS . ' days')->format('Y-m-d 00:00:00'), 'today' => $todayKey . ' 00:00:00']);
        $items = [];
        $covered = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $e) {
            $items[] = $item('event', (int)$e['id'], (string)$e['title'], substr((string)$e['starts_at'], 0, 10),
                $e['condominium_id'] !== null ? (int)$e['condominium_id'] : null, $e['condominium'] !== null ? (string)$e['condominium'] : null,
                $e['ticket_id'] !== null ? (int)$e['ticket_id'] : null, $e['protocol'] !== null ? (string)$e['protocol'] : null,
                'scheduled', date('H:i', (int)strtotime((string)$e['starts_at'])));
            if ($e['ticket_id'] !== null) {
                $covered[(int)$e['ticket_id']] = true;
            }
        }
        $lateVisitCondos = [];
        foreach ($visits as $v) {
            if ($v['overdue']) {
                $items[] = $item('visit', $v['plan_id'], 'Vistoria ' . mb_strtolower($v['frequency_label']) . ' – ' . $v['condominium'], $v['due_on'],
                    $v['condominium_id'], $v['condominium'], null, null, $v['open_inspection_id'] !== null ? 'in_progress' : 'due');
                $lateVisitCondos[$v['condominium_id']] = true;
            }
        }
        foreach ($tickets as $t) {
            if (!$t['overdue'] || !in_array($t['status'], self::OPEN, true) || isset($covered[$t['id']])
                || ($t['category'] === 'Vistoria' && isset($lateVisitCondos[$t['condominium_id']]))) {
                continue;
            }
            $items[] = $item('ticket', $t['id'], $t['subject'], $t['due_on'], $t['condominium_id'], $t['condominium'], $t['id'], $t['protocol'], $t['status']);
        }
        foreach ($deadlines as $d) {
            if ($d['days'] < 0) {
                $items[] = $item('deadline', $d['id'], $d['title'], $d['date'], $d['condominium_id'], $d['condominium'], null, null, $d['label']);
            }
        }
        usort($items, static fn(array $a, array $b): int => [$a['due_on'], (string)$a['time'], $a['kind'], $a['id']] <=> [$b['due_on'], (string)$b['time'], $b['kind'], $b['id']]);
        return $items;
    }

    /**
     * Junta as contas vencidas e não pagas (ADR 0706) ao que ficou para trás, na mesma ordem.
     *
     * @param list<array<string, mixed>> $items @param list<array<string, mixed>> $bills
     * @return list<array<string, mixed>>
     */
    private function withBills(array $items, array $bills): array
    {
        foreach ($bills as $b) {
            $items[] = ['kind' => 'bill', 'id' => $b['id'], 'title' => $b['description'], 'due_on' => $b['due_on'], 'days_late' => max(1, $b['days_late']),
                'time' => null, 'condominium_id' => $b['condominium_id'], 'condominium' => $b['condominium'], 'ticket_id' => null, 'protocol' => null,
                'status' => $b['status'], 'amount_cents' => $b['amount_cents'], 'payment_method' => $b['payment_method'], 'payment_label' => $b['payment_label'],
                'automatic' => $b['automatic'], 'bank_account_id' => $b['bank_account_id'], 'source' => $b['source'], 'link' => $b['link'],
                'amount_pending' => $b['amount_pending']];
        }
        usort($items, static fn(array $a, array $b): int => [$a['due_on'], (string)$a['time'], $a['kind'], $a['id']] <=> [$b['due_on'], (string)$b['time'], $b['kind'], $b['id']]);
        return $items;
    }

    /**
     * Junta as manutenções que passaram da data sem conclusão (ADR 0750) ao que ficou para trás, na mesma ordem.
     *
     * @param list<array<string, mixed>> $items @param list<array<string, mixed>> $maintenances
     * @return list<array<string, mixed>>
     */
    private function withMaintenances(array $items, array $maintenances): array
    {
        if ($maintenances === []) {
            return $items;
        }
        foreach ($maintenances as $m) {
            $items[] = ['kind' => 'maintenance', 'id' => $m['id'], 'title' => $m['service'], 'due_on' => $m['planned_on'], 'days_late' => max(1, $m['days_late']),
                'time' => null, 'condominium_id' => $m['condominium_id'], 'condominium' => $m['condominium'], 'ticket_id' => null, 'protocol' => null,
                'status' => $m['status'], 'supplier' => $m['supplier'], 'frequency_label' => $m['frequency_label'], 'link' => $m['link'],
                'responsible_id' => $m['responsible_id'] ?? null, 'responsible_name' => $m['responsible_name'] ?? null];
        }
        usort($items, static fn(array $a, array $b): int => [$a['due_on'], (string)$a['time'], $a['kind'], $a['id']] <=> [$b['due_on'], (string)$b['time'], $b['kind'], $b['id']]);
        return $items;
    }

    /**
     * Junta as rotinas da própria pessoa que passaram do prazo (ADR 0758) ao que ficou para trás, na mesma ordem.
     *
     * @param list<array<string, mixed>> $items @param list<array<string, mixed>> $routines
     * @return list<array<string, mixed>>
     */
    private function withRoutines(array $items, array $routines): array
    {
        if ($routines === []) {
            return $items;
        }
        foreach ($routines as $r) {
            $items[] = ['kind' => 'routine', 'id' => 0, 'title' => $r['title'], 'due_on' => $r['due_on'], 'days_late' => max(1, $r['days_late']),
                'time' => null, 'condominium_id' => $r['condominium_id'], 'condominium' => $r['condominium'], 'ticket_id' => null, 'protocol' => null,
                'status' => 'open', 'key' => $r['key'], 'routine' => $r['routine'], 'period' => $r['period'], 'area' => $r['area'],
                'area_label' => $r['area_label'], 'detail' => $r['detail'], 'can_check' => $r['can_check'], 'link' => $r['link']];
        }
        usort($items, static fn(array $a, array $b): int => [$a['due_on'], (string)$a['time'], $a['kind'], $a['id'], $a['key'] ?? ''] <=> [$b['due_on'], (string)$b['time'], $b['kind'], $b['id'], $b['key'] ?? '']);
        return $items;
    }

    /**
     * Chamados do SAC em aberto sem responsável, no escopo de condomínios da pessoa, só para quem atende (ADR 0658).
     *
     * @return list<array<string, mixed>>
     */
    private function unassigned(User $owner, DateTimeImmutable $today): array
    {
        if (!Access::can(self::SUPPORT, $owner)) {
            return [];
        }
        $ids = $this->scope->allowedIds($owner);
        $in = $ids === [] ? '' : ' OR t.condominium_id IN (' . implode(',', array_map('intval', $ids)) . ')';
        $rows = $this->pdo->query("SELECT t.id, t.protocol, t.subject, t.priority, t.status, t.category, t.due_at, t.condominium_id, c.name AS condominium
            FROM studio_support_tickets t LEFT JOIN condominiums c ON c.id = t.condominium_id
            WHERE t.assigned_to IS NULL AND t.status IN ('open', 'in_progress') AND (t.condominium_id IS NULL{$in})
            ORDER BY FIELD(t.priority, 'urgent', 'high', 'medium', 'low'), t.due_at IS NULL, t.due_at, t.id
            LIMIT " . self::UNASSIGNED_LIMIT)->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(fn(array $t): array => $this->ticketRow($t, $today) + [
            'condominium_id' => $t['condominium_id'] !== null ? (int)$t['condominium_id'] : null,
            'condominium' => $t['condominium'] !== null ? (string)$t['condominium'] : null,
        ], $rows);
    }

    /** @return list<array<string, mixed>> chamados atribuídos à pessoa ainda não resolvidos, por prioridade e prazo */
    private function tickets(int $userId, DateTimeImmutable $today): array
    {
        $stmt = $this->pdo->prepare("SELECT t.id, t.protocol, t.subject, t.priority, t.status, t.category, t.due_at, t.condominium_id, c.name AS condominium,
                (SELECT MIN(e.id) FROM studio_calendar_events e WHERE e.ticket_id = t.id AND e.status = 'scheduled') AS scheduled_event_id
            FROM studio_support_tickets t LEFT JOIN condominiums c ON c.id = t.condominium_id
            WHERE t.assigned_to = ? AND t.status IN ('open', 'in_progress', 'waiting_customer')");
        $stmt->execute([$userId]);
        $rows = array_map(fn(array $t): array => $this->ticketRow($t, $today) + [
            'condominium_id' => $t['condominium_id'] !== null ? (int)$t['condominium_id'] : null,
            'condominium' => $t['condominium'] !== null ? (string)$t['condominium'] : null,
            'scheduled_event_id' => $t['scheduled_event_id'] !== null ? (int)$t['scheduled_event_id'] : null,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        usort($rows, static fn(array $a, array $b): int => [self::PRIORITY_ORDER[$a['priority']] ?? 9, $a['due_at']] <=> [self::PRIORITY_ORDER[$b['priority']] ?? 9, $b['due_at']]);
        return $rows;
    }

    /** @return array<string, mixed> */
    private function ticketRow(array $t, DateTimeImmutable $today): array
    {
        $due = (string)$t['due_at'];
        $tag = match (true) {
            $t['priority'] === 'urgent' => 'Urgente',
            $t['priority'] === 'high' => 'Importante',
            in_array((string)($t['category'] ?? ''), ['Vistoria'], true) => 'Rotina',
            default => 'Normal',
        };
        return [
            'id' => (int)$t['id'], 'protocol' => (string)$t['protocol'], 'subject' => (string)$t['subject'],
            'priority' => (string)$t['priority'], 'priority_label' => TicketService::PRIORITY_LABELS[$t['priority']] ?? 'Média', 'tag' => $tag,
            'status' => (string)$t['status'], 'status_label' => TicketService::STATUS_LABELS[$t['status']] ?? (string)$t['status'],
            'category' => (string)($t['category'] ?? ''), 'due_at' => $due, 'due_on' => substr($due, 0, 10),
            'overdue' => $due !== '' && substr($due, 0, 10) < $today->format('Y-m-d'),
            'due_today' => substr($due, 0, 10) === $today->format('Y-m-d'),
        ];
    }

    /** @return list<array<string, mixed>> vistorias dos planos da pessoa até $until, as vencidas primeiro */
    private function visits(int $userId, DateTimeImmutable $today, DateTimeImmutable $until): array
    {
        $stmt = $this->pdo->prepare("SELECT p.id, p.condominium_id, c.name AS condominium, CONCAT_WS(', ', NULLIF(CONCAT_WS(', ', c.street, c.number), ''), c.district, c.city) AS address, p.template_id, t.name AS template, p.frequency, p.starts_on,
                (SELECT MAX(i.completed_at) FROM inspections i WHERE i.plan_id = p.id AND i.status = 'completed') AS last_completed_at,
                (SELECT MAX(i.id) FROM inspections i WHERE i.plan_id = p.id AND i.status = 'in_progress') AS open_inspection_id
            FROM inspection_plans p
            JOIN condominiums c ON c.id = p.condominium_id AND c.status = 'active'
            JOIN inspection_templates t ON t.id = p.template_id AND t.status = 'active'
            WHERE p.status = 'active' AND (p.responsible_id = :user OR (p.responsible_id IS NULL AND p.created_by = :creator))");
        $stmt->execute(['user' => $userId, 'creator' => $userId]);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $p) {
            $last = $p['last_completed_at'] ? new DateTimeImmutable((string)$p['last_completed_at']) : null;
            $due = Schedule::nextDue((string)$p['frequency'], new DateTimeImmutable((string)$p['starts_on']), $last);
            if ($due > $until) {
                continue;
            }
            $rows[] = [
                'plan_id' => (int)$p['id'], 'condominium_id' => (int)$p['condominium_id'], 'condominium' => (string)$p['condominium'],
                'address' => (string)($p['address'] ?? ''), 'template_id' => (int)$p['template_id'], 'template' => (string)$p['template'],
                'frequency' => (string)$p['frequency'], 'frequency_label' => Schedule::label((string)$p['frequency']),
                'due_on' => $due->format('Y-m-d'), 'overdue' => $due < $today,
                'last_completed_at' => $p['last_completed_at'] !== null ? (string)$p['last_completed_at'] : null,
                'open_inspection_id' => $p['open_inspection_id'] !== null ? (int)$p['open_inspection_id'] : null,
            ];
        }
        usort($rows, static fn(array $a, array $b): int => [$a['due_on'], $a['condominium']] <=> [$b['due_on'], $b['condominium']]);
        return $rows;
    }

    /** @return list<array<string, mixed>> vencimentos do checklist de chegada sob responsabilidade da pessoa */
    private function deadlines(int $userId, DateTimeImmutable $today): array
    {
        $limit = $today->modify('+' . self::SOON_DAYS . ' days')->format('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT i.id, i.title, i.status, i.due_date, i.expires_at, i.condominium_id, c.name AS condominium
            FROM condominium_onboarding_items i JOIN condominiums c ON c.id = i.condominium_id AND c.status = 'active'
            WHERE i.responsible_user_id = ? AND i.status <> 'not_applicable'
              AND ((i.status IN ('pending', 'action_required', 'in_progress') AND i.due_date IS NOT NULL AND i.due_date <= ?)
                OR (i.status = 'regular' AND i.expires_at IS NOT NULL AND i.expires_at <= ?))
            ORDER BY COALESCE(i.expires_at, i.due_date) LIMIT 50");
        $stmt->execute([$userId, $limit, $limit]);
        return array_map(fn(array $i): array => $this->deadlineRow($i, $today) + [
            'condominium_id' => (int)$i['condominium_id'], 'condominium' => (string)$i['condominium'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** @return array<string, mixed> */
    private function deadlineRow(array $i, DateTimeImmutable $today): array
    {
        $date = (string)($i['status'] === 'regular' ? $i['expires_at'] : $i['due_date']);
        $days = (int)$today->diff(new DateTimeImmutable($date))->format('%r%a');
        return [
            'id' => (int)$i['id'], 'title' => (string)$i['title'], 'date' => $date, 'days' => $days,
            'label' => $i['status'] === 'regular'
                ? ($days < 0 ? 'Venceu há ' . abs($days) . ' dias' : ($days === 0 ? 'Vence hoje' : "Vence em {$days} dias"))
                : ($days < 0 ? 'Prazo passou há ' . abs($days) . ' dias' : ($days === 0 ? 'Prazo hoje' : "Prazo em {$days} dias")),
        ];
    }

    private static function time(string $value): ?string
    {
        return preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', trim($value)) ? trim($value) : null;
    }

    public static function weekday(DateTimeImmutable $date): string
    {
        return ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'][(int)$date->format('w')];
    }

    public static function longDate(DateTimeImmutable $date): string
    {
        $days = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
        $months = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        return ucfirst($days[(int)$date->format('w')]) . ', ' . $date->format('j') . ' de ' . $months[(int)$date->format('n') - 1] . ' de ' . $date->format('Y');
    }

    private static function name(User $user): string
    {
        $name = trim((string)$user->first_name . ' ' . (string)$user->last_name);
        return $name !== '' ? $name : '#' . $user->id;
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryService;
use Source\Support\Access;
use Source\Support\Audit;

/**
 * Rotinas automáticas do Meu Dia por papel (ADR 0758, pedido do Djalma em 04/12/2026: "automatiza todo o Meu Dia para
 * aparecer tudo que tiver de aparecer para cada um").
 *
 * O sistema monta sozinho, para cada condomínio, o que precisa ser feito no mês e o que está parado. Nada é cadastrado à
 * mão: cada rotina sai do Meu Dia sozinha quando o trabalho aparece no ERP (livro enviado, faturas emitidas, leituras
 * lançadas, seguro renovado...) ou, nas que o sistema não tem como ver, quando a pessoa marca "Feito".
 *
 * Áreas e papéis (AREAS_BY_ROLE):
 * - Financeiro: folha (salário no 5º dia útil, FGTS e INSS no dia 20, adiantamento), prestação de contas até o 5º dia
 *   útil, boletos a partir do dia 28, conferir as baixas no dia seguinte ao vencimento e as unidades que chegaram a 10,
 *   15, 30, 45 ou 60 dias de atraso. Os condomínios são os de que a pessoa cuida do financeiro (a mesma regra das contas
 *   da semana, MyDayBills::condominiumsFor).
 * - Operacional: leituras de água e gás a partir do dia 28, reserva esperando aprovação, encomenda parada há 7 dias e
 *   visitante com autorização vencida ainda liberado.
 * - Atendimento: convite do morador não aceito há 7 dias.
 * - Administrativo: seguro e contrato que vencem (alerts.contract_expiry_days) e mandato do síndico ou do conselho que
 *   vence em 90 dias.
 * - Financeiro também: férias dos funcionários (ADR 0809) — avisar o funcionário 45 dias antes do início (prazo: 30 dias
 *   antes, CLT art. 135), pagar até 2 dias antes (art. 145) e marcar as férias 45 dias antes do último dia possível para
 *   começar dentro do período concessivo (EmployeeVacationRules::routines).
 * - Sistema: certificado do banco que vence em 30 dias, índice de correção atrasado e aviso da fila com falha.
 *
 * Quem vê (regra do Djalma em 04/12/2026):
 * - Financeiro, Operador e Atendente: só o que é da sua área ("own"), com o botão Feito.
 * - Auxiliar administrativo: o do Financeiro, o do Operacional e o do Atendimento, como dele.
 * - Gerente: o Administrativo como dele; acompanha tudo do Financeiro ("follow": vê, sem Feito, e o item sai quando o
 *   financeiro fecha) e o que ficou para trás do Operacional e do Atendimento ("late").
 * - Administrador global: tudo; o Administrativo e o Sistema como dele, o resto para acompanhar.
 * Papel fora da lista (morador, imobiliária): nada.
 *
 * Datas: os dias úteis contam os feriados nacionais, os dias sem expediente bancário e os feriados do estado e da cidade
 * do condomínio (AccountabilityDeadline, LocalHolidays). Os dias das leituras, dos boletos e do adiantamento são
 * configuráveis por condomínio (ErpSettings, grupo Alertas). O que passou do prazo sem fechar fica em vermelho até
 * MyDay::OVERDUE_DAYS dias.
 *
 * Feito (check): só nas rotinas que o sistema não vê sozinho (MANUAL), por quem tem a área como dele e o condomínio no
 * acesso, com auditoria. Desfazer apaga a marcação.
 */
final class MyDayRoutines
{
    public const AREAS = [
        'financial' => 'Financeiro',
        'operational' => 'Operacional',
        'attendance' => 'Atendimento',
        'administrative' => 'Administrativo',
        'system' => 'Sistema',
    ];

    /** Papel → áreas dele (own), acompanhadas por inteiro (follow) e acompanhadas só no que ficou para trás (late). */
    public const AREAS_BY_ROLE = [
        'super_admin' => ['own' => ['administrative', 'system'], 'follow' => ['financial', 'operational', 'attendance'], 'late' => []],
        'developer' => ['own' => ['administrative', 'system'], 'follow' => ['financial', 'operational', 'attendance'], 'late' => []],
        'manager' => ['own' => ['administrative'], 'follow' => ['financial'], 'late' => ['operational', 'attendance']],
        'admin_assistant' => ['own' => ['financial', 'operational', 'attendance'], 'follow' => [], 'late' => []],
        'financial' => ['own' => ['financial'], 'follow' => [], 'late' => []],
        'operator' => ['own' => ['operational'], 'follow' => [], 'late' => []],
        'attendant' => ['own' => ['attendance'], 'follow' => [], 'late' => []],
    ];

    /** Rotina → área, título e tela que resolve. */
    public const ROUTINES = [
        'payroll_salary' => ['area' => 'financial', 'title' => 'Pagar o salário dos funcionários', 'link' => '/financeiro/contas-a-pagar'],
        'payroll_taxes' => ['area' => 'financial', 'title' => 'Pagar FGTS e INSS dos funcionários', 'link' => '/financeiro/contas-a-pagar'],
        'payroll_advance' => ['area' => 'financial', 'title' => 'Pagar o adiantamento dos funcionários', 'link' => '/financeiro/contas-a-pagar'],
        'accountability' => ['area' => 'financial', 'title' => 'Fechar o mês e enviar a prestação de contas', 'link' => '/financeiro/fechamento-mensal'],
        'invoices' => ['area' => 'financial', 'title' => 'Gerar os boletos do mês que vem', 'link' => '/financeiro/faturas'],
        'settlements' => ['area' => 'financial', 'title' => 'Conferir as baixas dos boletos que venceram', 'link' => '/financeiro/contas-a-receber'],
        'delinquency' => ['area' => 'financial', 'title' => 'Cobrar as unidades que chegaram a um marco de atraso', 'link' => '/cobranca/atendimento-cobranca'],
        // Férias dos funcionários dos condomínios (ADR 0809): avisar 45 dias antes (prazo 30), pagar até 2 dias antes e marcar
        // as que estão para vencer. Saem sozinhas quando o aviso, o pagamento ou as férias são lançados na tela de Férias.
        'vacation_due' => ['area' => 'financial', 'title' => 'Marcar as férias do funcionário', 'link' => EmployeeVacations::ROUTE],
        'vacation_notice' => ['area' => 'financial', 'title' => 'Avisar o funcionário das férias', 'link' => EmployeeVacations::ROUTE],
        'vacation_payment' => ['area' => 'financial', 'title' => 'Pagar as férias do funcionário', 'link' => EmployeeVacations::ROUTE],
        'readings' => ['area' => 'operational', 'title' => 'Fazer as leituras de água e gás', 'link' => '/operacional/leituras'],
        'reservations' => ['area' => 'operational', 'title' => 'Aprovar ou recusar reservas de área comum', 'link' => '/operacional/reservas-areas-comuns'],
        'deliveries' => ['area' => 'operational', 'title' => 'Encomendas paradas na portaria há 7 dias ou mais', 'link' => '/operacional/entregas'],
        'visitors' => ['area' => 'operational', 'title' => 'Bloquear visitantes com autorização vencida', 'link' => '/cadastros/visitantes'],
        'invitations' => ['area' => 'attendance', 'title' => 'Convites do morador sem resposta há 7 dias', 'link' => '/configuracoes/criacao-de-usuarios-para-moradores'],
        'insurance' => ['area' => 'administrative', 'title' => 'Renovar o seguro do condomínio', 'link' => '/operacional/seguros'],
        'contract' => ['area' => 'administrative', 'title' => 'Renovar ou encerrar o contrato', 'link' => '/operacional/contratos'],
        'board_term' => ['area' => 'administrative', 'title' => 'Mandato do síndico ou do conselho vencendo', 'link' => '/cadastros/sindico-e-conselho'],
        'bank_certificate' => ['area' => 'system', 'title' => 'Trocar o certificado do banco', 'link' => '/configuracoes/integracoes'],
        'price_index' => ['area' => 'system', 'title' => 'Carregar o índice de correção do mês', 'link' => '/configuracoes/integracoes'],
        'notification_failures' => ['area' => 'system', 'title' => 'Avisos que falharam na fila', 'link' => '/configuracoes/fila-de-avisos'],
    ];

    /** Rotinas que o sistema não vê sozinho: saem com o Feito. As que têm também fecho automático aceitam os dois. */
    public const MANUAL = ['payroll_salary', 'payroll_taxes', 'payroll_advance', 'settlements', 'delinquency', 'invoices', 'readings'];

    /** Marcos de atraso: os mesmos dos e-mails ao morador (ADR 0601). */
    public const DELINQUENCY_MILESTONES = ResidentEmailPolicy::MILESTONES;
    public const LEAD_BUSINESS_DAYS = 3;
    public const BOARD_TERM_DAYS = 90;
    public const BANK_CERTIFICATE_DAYS = 30;
    public const STUCK_DAYS = 7;
    private const MAX_ITEMS = 300;

    private PDO $pdo;
    private CondominiumScope $scope;
    /** @var array<int, list<string>> */
    private array $localHolidays = [];

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    // ---------------------------------------------------------------- regras puras

    /** Áreas do papel (regra pura). @return array{own:list<string>, follow:list<string>, late:list<string>} */
    public static function areasFor(?string $roleSlug): array
    {
        return self::AREAS_BY_ROLE[(string)$roleSlug] ?? ['own' => [], 'follow' => [], 'late' => []];
    }

    /** $n dias úteis antes de $day (regra pura; $day não conta). @param list<string> $local */
    public static function businessDaysBefore(DateTimeImmutable $day, int $n, array $local = []): DateTimeImmutable
    {
        $count = 0;
        while ($count < $n) {
            $day = $day->modify('-1 day');
            if (AccountabilityDeadline::isBusinessDay($day, $local)) {
                $count++;
            }
        }
        return $day;
    }

    /** O próprio dia, se útil, senão o dia útil anterior (guia que vence em fim de semana antecipa). @param list<string> $local */
    public static function businessDayOnOrBefore(DateTimeImmutable $day, array $local = []): DateTimeImmutable
    {
        while (!AccountabilityDeadline::isBusinessDay($day, $local)) {
            $day = $day->modify('-1 day');
        }
        return $day;
    }

    /** O dia seguinte útil (regra pura). @param list<string> $local */
    public static function nextBusinessDay(DateTimeImmutable $day, array $local = []): DateTimeImmutable
    {
        do {
            $day = $day->modify('+1 day');
        } while (!AccountabilityDeadline::isBusinessDay($day, $local));
        return $day;
    }

    /** Dia $day do mês AAAA-MM, limitado ao último dia do mês (regra pura). */
    public static function dayOfMonth(string $month, int $day): DateTimeImmutable
    {
        $first = new DateTimeImmutable($month . '-01');
        return $first->setDate((int)$first->format('Y'), (int)$first->format('m'), min(max(1, $day), (int)$first->format('t')));
    }

    /**
     * Calendário das rotinas do mês de um condomínio (regra pura): de quando aparece (starts_on) até o prazo (due_on).
     *
     * @param array{readings_day:int, invoices_day:int, advance_day:int, due_day:int} $days
     * @param list<string> $local feriados locais
     * @return array<string, array{starts_on:string, due_on:string, period:string}>
     */
    public static function monthCalendar(string $month, array $days, array $local = []): array
    {
        $out = [];
        $salary = AccountabilityDeadline::businessDay($month, 5, $local);
        $out['payroll_salary'] = ['starts_on' => self::businessDaysBefore($salary, self::LEAD_BUSINESS_DAYS, $local), 'due_on' => $salary];
        $taxes = self::businessDayOnOrBefore(self::dayOfMonth($month, 20), $local);
        $out['payroll_taxes'] = ['starts_on' => self::businessDaysBefore($taxes, self::LEAD_BUSINESS_DAYS, $local), 'due_on' => $taxes];
        if ($days['advance_day'] > 0) {
            $advance = self::businessDayOnOrBefore(self::dayOfMonth($month, $days['advance_day']), $local);
            $out['payroll_advance'] = ['starts_on' => self::businessDaysBefore($advance, self::LEAD_BUSINESS_DAYS, $local), 'due_on' => $advance];
        }
        $out['accountability'] = ['starts_on' => AccountabilityDeadline::businessDay($month, 1, $local), 'due_on' => AccountabilityDeadline::businessDay($month, 5, $local)];
        $check = self::nextBusinessDay(self::dayOfMonth($month, $days['due_day']), $local);
        $out['settlements'] = ['starts_on' => $check, 'due_on' => $check];
        $last = (new DateTimeImmutable($month . '-01'))->modify('last day of this month');
        $readings = self::dayOfMonth($month, $days['readings_day']);
        $out['readings'] = ['starts_on' => $readings, 'due_on' => min($readings->modify('+2 days'), $last)];
        $out['invoices'] = ['starts_on' => self::dayOfMonth($month, $days['invoices_day']), 'due_on' => $last];
        return array_map(static fn (array $r): array => ['starts_on' => $r['starts_on']->format('Y-m-d'), 'due_on' => $r['due_on']->format('Y-m-d'), 'period' => $month], $out);
    }

    /**
     * Dias em que uma unidade bateu um marco de atraso, dentro de [from, to] (regra pura).
     *
     * @return list<array{date:string, days:int}>
     */
    public static function milestoneHits(string $oldestDue, string $from, string $to): array
    {
        $hits = [];
        foreach (self::DELINQUENCY_MILESTONES as $days) {
            $date = (new DateTimeImmutable($oldestDue))->modify("+{$days} days")->format('Y-m-d');
            if ($date >= $from && $date <= $to) {
                $hits[] = ['date' => $date, 'days' => $days];
            }
        }
        return $hits;
    }

    /**
     * Linha de uma rotina para o Meu Dia (regra pura).
     *
     * @param array<string, mixed> $raw routine, condominium_id, condominium, period, starts_on, due_on, detail, count, link?
     * @return array<string, mixed>
     */
    public static function present(array $raw, DateTimeImmutable $today, string $mode, bool $done = false): array
    {
        $routine = (string)$raw['routine'];
        $spec = self::ROUTINES[$routine];
        $todayKey = $today->format('Y-m-d');
        $due = (string)$raw['due_on'];
        $overdue = !$done && $due < $todayKey;
        $condominium = $raw['condominium_id'] !== null ? (int)$raw['condominium_id'] : null;
        return [
            'key' => $routine . ':' . ($condominium ?? 0) . ':' . $raw['period'],
            'routine' => $routine,
            'area' => $spec['area'],
            'area_label' => self::AREAS[$spec['area']],
            'title' => (string)($raw['title'] ?? $spec['title']),
            'detail' => (string)($raw['detail'] ?? ''),
            'condominium_id' => $condominium,
            'condominium' => $raw['condominium'] !== null ? (string)$raw['condominium'] : null,
            'period' => (string)$raw['period'],
            'starts_on' => (string)$raw['starts_on'],
            'due_on' => $due,
            'count' => (int)($raw['count'] ?? 1),
            'manual' => in_array($routine, self::MANUAL, true),
            'done' => $done,
            'overdue' => $overdue,
            'days_late' => $overdue ? (int)(new DateTimeImmutable($due))->diff($today)->format('%a') : 0,
            'mode' => $mode,
            'can_check' => $mode === 'own' && in_array($routine, self::MANUAL, true) && !$done,
            'link' => (string)($raw['link'] ?? $spec['link']),
        ];
    }

    // ---------------------------------------------------------------- consulta

    /** Papel da pessoa (slug) ou null. */
    public function roleOf(User $user): ?string
    {
        $stmt = $this->pdo->prepare('SELECT r.slug FROM access_roles r JOIN access_user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ? ORDER BY r.level DESC LIMIT 1');
        $stmt->execute([(int)$user->id]);
        $slug = $stmt->fetchColumn();
        return $slug === false ? null : (string)$slug;
    }

    /** @return array{own:list<string>, follow:list<string>, late:list<string>} */
    public function areasOf(User $user): array
    {
        return self::areasFor($this->roleOf($user));
    }

    /**
     * As rotinas da pessoa entre $today − OVERDUE_DAYS e $until, em aberto e as fechadas no período (como feitas).
     * Cada uma vem com mode own (dela), follow (acompanhar) ou late (só porque ficou para trás).
     *
     * @return list<array<string, mixed>>
     */
    public function between(User $owner, DateTimeImmutable $today, DateTimeImmutable $until): array
    {
        $today = $today->setTime(0, 0);
        $areas = $this->areasOf($owner);
        $modeOf = [];
        foreach (['late', 'follow', 'own'] as $mode) {
            foreach ($areas[$mode] as $area) {
                $modeOf[$area] = $mode;
            }
        }
        if ($modeOf === [] || !Access::can('erp.access', $owner)) {
            return [];
        }
        $allowed = $this->scope->allowedIds($owner);
        $finance = in_array('financial', $areas['own'], true) && !$this->scope->hasGlobalAccess($owner)
            ? (new MyDayBills($this->pdo, $this->scope))->condominiumsFor($owner)
            : $allowed;
        $from = $today->modify('-' . MyDay::OVERDUE_DAYS . ' days');
        $raw = [];
        if (isset($modeOf['financial']) || isset($modeOf['operational'])) {
            $raw = array_merge($raw, $this->monthly($today, $from, $until, isset($modeOf['financial']) ? $finance : [], isset($modeOf['operational']) ? $allowed : []));
        }
        if (isset($modeOf['financial'])) {
            $raw = array_merge($raw, $this->delinquency($finance, $from, $today));
            $raw = array_merge($raw, (new EmployeeVacations($this->pdo, $this->scope))->myDayRaw($this->names($finance), $today));
        }
        if (isset($modeOf['operational'])) {
            $raw = array_merge($raw, $this->operational($allowed, $today));
        }
        if (isset($modeOf['attendance'])) {
            $raw = array_merge($raw, $this->invitations($allowed, $today));
        }
        if (isset($modeOf['administrative'])) {
            $raw = array_merge($raw, $this->administrative($allowed, $today));
        }
        if (isset($modeOf['system'])) {
            $raw = array_merge($raw, $this->system($today));
        }
        $checks = $this->checks($raw);
        $items = [];
        foreach ($raw as $r) {
            $area = self::ROUTINES[$r['routine']]['area'];
            $done = !empty($r['auto_done']) || isset($checks[$r['routine'] . ':' . (int)$r['condominium_id'] . ':' . $r['period']]);
            $item = self::present($r, $today, $modeOf[$area], $done);
            if ($done && $item['due_on'] < $today->format('Y-m-d')) {
                continue;   // fechada e no passado: some
            }
            if ($item['mode'] === 'late' && !$item['overdue']) {
                continue;   // o gerente só vê do operacional e do atendimento o que ficou para trás
            }
            if ($item['starts_on'] > $until->format('Y-m-d') || $item['due_on'] < $from->format('Y-m-d')) {
                continue;
            }
            $items[] = $item;
        }
        usort($items, static fn (array $a, array $b): int => [$a['due_on'], array_search($a['area'], array_keys(self::AREAS), true), (string)$a['condominium'], $a['routine']]
            <=> [$b['due_on'], array_search($b['area'], array_keys(self::AREAS), true), (string)$b['condominium'], $b['routine']]);
        return array_slice($items, 0, self::MAX_ITEMS);
    }

    /** Rotinas em aberto que passaram do prazo, da própria pessoa (as que entram no vermelho dela). */
    public function overdue(User $owner, DateTimeImmutable $today): array
    {
        $today = $today->setTime(0, 0);
        return array_values(array_filter($this->between($owner, $today, $today),
            static fn (array $i): bool => $i['overdue'] && $i['mode'] === 'own'));
    }

    /**
     * A rotina aparece no dia $day? (regra pura) Do dia em que começa até o prazo; no dia de hoje, também a que passou do
     * prazo e a pessoa só acompanha (a dela vai para o que ficou para trás).
     */
    public static function showsOn(array $item, string $day, string $today): bool
    {
        if ($item['overdue']) {
            return $day === $today && $item['mode'] !== 'own';
        }
        return $item['starts_on'] <= $day && $day <= $item['due_on'];
    }

    /** Resumo (regra pura): quantas em aberto, atrasadas e para acompanhar. */
    public static function summary(array $items): array
    {
        return [
            'count' => count($items),
            'open' => count(array_filter($items, static fn (array $i): bool => !$i['done'])),
            'overdue' => count(array_filter($items, static fn (array $i): bool => $i['overdue'])),
            'follow' => count(array_filter($items, static fn (array $i): bool => $i['mode'] !== 'own' && !$i['done'])),
        ];
    }

    // ---------------------------------------------------------------- Feito

    /**
     * Marca uma rotina como feita (ou desfaz, $done = false).
     *
     * @throws MyDayError 422 rotina sem Feito, 403 área de outro papel, 404 condomínio fora do acesso
     */
    public function check(User $user, string $routine, int $condominiumId, string $period, bool $done = true): array
    {
        if (!isset(self::ROUTINES[$routine]) || !in_array($routine, self::MANUAL, true)) {
            throw new MyDayError('routine', 'Esta rotina sai sozinha quando o trabalho é feito no ERP.', 422);
        }
        if (!preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $period)) {
            throw new MyDayError('period', 'Período inválido.', 422);
        }
        $area = self::ROUTINES[$routine]['area'];
        $areas = $this->areasOf($user);
        if (!in_array($area, $areas['own'], true)) {
            throw new MyDayError('routine', 'Esta rotina é de quem cuida do ' . mb_strtolower(self::AREAS[$area]) . '.', 403);
        }
        if (!$this->scope->canAccess($user, $condominiumId)) {
            throw new MyDayError('condominium_id', 'Condomínio não encontrado no seu acesso.', 404);
        }
        if ($done) {
            $this->pdo->prepare('INSERT IGNORE INTO my_day_routine_checks (routine, condominium_id, period, done_by) VALUES (?, ?, ?, ?)')
                ->execute([$routine, $condominiumId, $period, (int)$user->id]);
            Audit::record('create', 'my_day_routine_checks', $condominiumId, null, ['routine' => $routine, 'period' => $period]);
        } else {
            $this->pdo->prepare('DELETE FROM my_day_routine_checks WHERE routine = ? AND condominium_id = ? AND period = ?')
                ->execute([$routine, $condominiumId, $period]);
            Audit::record('delete', 'my_day_routine_checks', $condominiumId, ['routine' => $routine, 'period' => $period], null);
        }
        return ['routine' => $routine, 'condominium_id' => $condominiumId, 'period' => $period, 'done' => $done,
            'title' => self::ROUTINES[$routine]['title']];
    }

    // ---------------------------------------------------------------- fontes

    /** @return array<string, true> marcações de Feito das rotinas pedidas */
    private function checks(array $raw): array
    {
        $manual = array_values(array_filter($raw, static fn (array $r): bool => in_array($r['routine'], self::MANUAL, true) && $r['condominium_id'] !== null));
        if ($manual === []) {
            return [];
        }
        $condos = implode(',', array_unique(array_map(static fn (array $r): int => (int)$r['condominium_id'], $manual)));
        $out = [];
        foreach ($this->pdo->query("SELECT routine, condominium_id, period FROM my_day_routine_checks WHERE condominium_id IN ({$condos})")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $out[$c['routine'] . ':' . (int)$c['condominium_id'] . ':' . $c['period']] = true;
        }
        return $out;
    }

    /** @return array<int, string> nomes dos condomínios ativos pedidos */
    private function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $out = [];
        foreach ($this->pdo->query("SELECT id, name FROM condominiums WHERE status = 'active' AND id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int)$r['id']] = (string)$r['name'];
        }
        return $out;
    }

    /** @return list<string> feriados locais do condomínio (cache por condomínio) */
    private function local(int $condominiumId, int ...$years): array
    {
        return $this->localHolidays[$condominiumId] ??= (new LocalHolidays($this->pdo))->datesForCondominium($condominiumId, ...$years);
    }

    /** @param list<int> $ids @return array<int, true> condomínios com alguma linha que satisfaz o SQL ({$in} = lista) */
    private function having(array $ids, string $sql, array $params = []): array
    {
        if ($ids === []) {
            return [];
        }
        $stmt = $this->pdo->prepare(str_replace('{$in}', implode(',', array_map('intval', $ids)), $sql));
        $stmt->execute($params);
        return array_fill_keys(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []), true);
    }

    /**
     * Marcos do mês (folha, prestação, baixas, boletos e leituras) do mês anterior, do atual e do seguinte.
     *
     * @param list<int> $finance condomínios do financeiro @param list<int> $operational condomínios do operacional
     * @return list<array<string, mixed>>
     */
    private function monthly(DateTimeImmutable $today, DateTimeImmutable $from, DateTimeImmutable $until, array $finance, array $operational): array
    {
        $ids = array_values(array_unique(array_merge($finance, $operational)));
        $names = $this->names($ids);
        if ($names === []) {
            return [];
        }
        $months = array_values(array_unique([$from->format('Y-m'), $today->format('Y-m'), $until->format('Y-m')]));
        $years = array_values(array_unique(array_map(static fn (string $m): int => (int)substr($m, 0, 4), $months)));
        $employees = $this->having($finance, "SELECT DISTINCT condominium_id FROM erp_employees WHERE condominium_id IN ({\$in}) AND deleted_at IS NULL AND status = 'active' AND (terminated_on IS NULL OR terminated_on >= ?)", [$from->format('Y-m-d')]);
        $meters = $this->having($operational, "SELECT DISTINCT condominium_id FROM erp_meters WHERE condominium_id IN ({\$in}) AND deleted_at IS NULL AND status = 'active'");
        $raw = [];
        foreach ($names as $id => $name) {
            $settings = [
                'readings_day' => (int)ErpSettings::value($this->pdo, $id, 'myday.readings_day'),
                'invoices_day' => (int)ErpSettings::value($this->pdo, $id, 'myday.invoices_day'),
                'advance_day' => (int)ErpSettings::value($this->pdo, $id, 'myday.payroll_advance_day'),
                'due_day' => (int)ErpSettings::value($this->pdo, $id, 'finance.default_due_day'),
            ];
            $local = $this->local($id, ...$years);
            $isFinance = in_array($id, $finance, true);
            foreach ($months as $month) {
                foreach (self::monthCalendar($month, $settings, $local) as $routine => $dates) {
                    $area = self::ROUTINES[$routine]['area'];
                    if (($area === 'financial' && !$isFinance) || ($area === 'operational' && !isset($meters[$id]))) {
                        continue;
                    }
                    if (str_starts_with($routine, 'payroll_') && !isset($employees[$id])) {
                        continue;
                    }
                    if ($dates['starts_on'] > $until->format('Y-m-d') || $dates['due_on'] < $from->format('Y-m-d')) {
                        continue;
                    }
                    $raw[] = $this->monthlyItem($routine, $id, $name, $month, $dates);
                }
            }
        }
        return array_values(array_filter($raw));
    }

    /** @return array<string, mixed>|null rotina do mês com o detalhe e o fecho automático, null quando não se aplica */
    private function monthlyItem(string $routine, int $id, string $name, string $month, array $dates): ?array
    {
        $item = ['routine' => $routine, 'condominium_id' => $id, 'condominium' => $name, 'period' => $month] + $dates;
        $monthLabel = CashBookDocument::monthLabel($month);
        switch ($routine) {
            case 'accountability':
                $competence = (new DateTimeImmutable($month . '-01'))->modify('-1 month')->format('Y-m');
                $stmt = $this->pdo->prepare("SELECT mc.status AS closing, l.status AS link, l.version, l.sent_version FROM condominiums c
                    LEFT JOIN erp_month_closings mc ON mc.condominium_id = c.id AND mc.competence = :m
                    LEFT JOIN erp_accountability_links l ON l.condominium_id = c.id AND l.kind = 'monthly' AND l.competence = :m2
                    WHERE c.id = :c");
                $stmt->execute(['m' => $competence, 'm2' => $competence, 'c' => $id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $item['auto_done'] = ($row['link'] ?? null) === 'active' && $row['sent_version'] !== null && (int)$row['sent_version'] === (int)$row['version'];
                $item['title'] = 'Enviar a prestação de contas de ' . CashBookDocument::monthLabel($competence);
                $item['detail'] = ($row['closing'] ?? null) === 'closed' ? 'Mês fechado: falta enviar aos moradores' : 'Até o 5º dia útil';
                return $item;
            case 'invoices':
                $next = (new DateTimeImmutable($month . '-01'))->modify('+1 month');
                $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM erp_invoices WHERE condominium_id = ? AND status = 'issued' AND due_on >= ? AND due_on < ?");
                $stmt->execute([$id, $next->format('Y-m-d'), $next->modify('+1 month')->format('Y-m-d')]);
                $item['auto_done'] = (int)$stmt->fetchColumn() > 0;
                $item['title'] = 'Gerar os boletos de ' . CashBookDocument::monthLabel($next->format('Y-m'));
                $item['detail'] = $this->readingsDetail($id, $month);
                return $item;
            case 'readings':
                $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, COUNT(r.id) AS done FROM erp_meters m
                    LEFT JOIN erp_meter_readings r ON r.meter_id = m.id AND r.competence = ?
                    WHERE m.condominium_id = ? AND m.status = 'active' AND m.deleted_at IS NULL");
                $stmt->execute([$month, $id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'done' => 0];
                $item['auto_done'] = (int)$row['total'] > 0 && (int)$row['done'] >= (int)$row['total'];
                $item['detail'] = sprintf('%d de %d relógios lidos em %s', (int)$row['done'], (int)$row['total'], $monthLabel);
                return $item;
            case 'settlements':
                $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM erp_invoices WHERE condominium_id = ? AND status = 'issued' AND due_on >= ? AND due_on < ?");
                $stmt->execute([$id, $month . '-01', (new DateTimeImmutable($month . '-01'))->modify('+1 month')->format('Y-m-d')]);
                if ((int)$stmt->fetchColumn() === 0) {
                    return null;   // nenhum boleto venceu no mês
                }
                $item['detail'] = 'Conferir no retorno do banco quem pagou e quem ficou em aberto';
                return $item;
            case 'payroll_salary':
                $item['detail'] = 'Até o 5º dia útil de ' . $monthLabel;
                return $item;
            case 'payroll_taxes':
                $item['detail'] = 'FGTS e INSS vencem no dia 20 (antecipa se não for dia útil)';
                return $item;
            case 'payroll_advance':
                $item['detail'] = 'Adiantamento do mês';
                return $item;
        }
        return null;
    }

    private function readingsDetail(int $id, string $month): string
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total, COUNT(r.id) AS done FROM erp_meters m
            LEFT JOIN erp_meter_readings r ON r.meter_id = m.id AND r.competence = ?
            WHERE m.condominium_id = ? AND m.status = 'active' AND m.deleted_at IS NULL");
        $stmt->execute([$month, $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'done' => 0];
        if ((int)$row['total'] === 0) {
            return 'Sem relógios de consumo';
        }
        return (int)$row['done'] >= (int)$row['total']
            ? 'Leituras do mês completas: pode emitir'
            : sprintf('Atenção: leituras %d de %d. O consumo vai no boleto', (int)$row['done'], (int)$row['total']);
    }

    /**
     * Unidades que bateram 5, 15, 30, 45 ou 60 dias de atraso, uma rotina por condomínio e dia.
     *
     * @param list<int> $ids @return list<array<string, mixed>>
     */
    private function delinquency(array $ids, DateTimeImmutable $from, DateTimeImmutable $today): array
    {
        $names = $this->names($ids);
        if ($names === []) {
            return [];
        }
        $in = implode(',', array_keys($names));
        $rows = $this->pdo->query("SELECT e.condominium_id, e.unit_id, MIN(e.due_on) AS oldest FROM erp_entries e
            WHERE e.condominium_id IN ({$in}) AND e.nature = 'receita' AND e.status = 'active' AND e.deleted_at IS NULL
              AND e.paid_on IS NULL AND e.unit_id IS NOT NULL AND e.due_on < '" . $today->format('Y-m-d') . "'
            GROUP BY e.condominium_id, e.unit_id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $byDay = [];
        foreach ($rows as $r) {
            foreach (self::milestoneHits((string)$r['oldest'], $from->format('Y-m-d'), $today->format('Y-m-d')) as $hit) {
                $byDay[(int)$r['condominium_id']][$hit['date']][$hit['days']] = ($byDay[(int)$r['condominium_id']][$hit['date']][$hit['days']] ?? 0) + 1;
            }
        }
        $raw = [];
        foreach ($byDay as $condo => $days) {
            foreach ($days as $date => $milestones) {
                ksort($milestones);
                $parts = [];
                foreach ($milestones as $days2 => $count) {
                    $parts[] = $count . ($count === 1 ? ' unidade' : ' unidades') . " com {$days2} dias";
                }
                $raw[] = ['routine' => 'delinquency', 'condominium_id' => $condo, 'condominium' => $names[$condo], 'period' => $date,
                    'starts_on' => $date, 'due_on' => $date, 'count' => array_sum($milestones),
                    'title' => 'Cobrar quem chegou a um marco de atraso', 'detail' => implode(', ', $parts)];
            }
        }
        return $raw;
    }

    /** Reservas esperando aprovação, encomendas paradas e visitantes vencidos. @return list<array<string, mixed>> */
    private function operational(array $ids, DateTimeImmutable $today): array
    {
        $names = $this->names($ids);
        if ($names === []) {
            return [];
        }
        $in = implode(',', array_keys($names));
        $t = $today->format('Y-m-d');
        $raw = [];
        // Reserva aguardando aprovação: precisa de decisão até a véspera.
        foreach ($this->pdo->query("SELECT condominium_id, COUNT(*) AS n, MIN(reserved_on) AS first FROM erp_reservations
            WHERE condominium_id IN ({$in}) AND deleted_at IS NULL AND status = 'active' AND reserved_on >= '{$t}' GROUP BY condominium_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $due = max($t, (new DateTimeImmutable((string)$r['first']))->modify('-1 day')->format('Y-m-d'));
            $raw[] = ['routine' => 'reservations', 'condominium_id' => (int)$r['condominium_id'], 'condominium' => $names[(int)$r['condominium_id']],
                'period' => 'open', 'starts_on' => $t, 'due_on' => $due, 'count' => (int)$r['n'],
                'detail' => self::plural((int)$r['n'], 'reserva aguardando', 'reservas aguardando') . ' aprovação; a primeira é em ' . date('d/m', (int)strtotime((string)$r['first']))];
        }
        $stuck = $today->modify('-' . self::STUCK_DAYS . ' days')->format('Y-m-d');
        foreach ($this->pdo->query("SELECT condominium_id, COUNT(*) AS n, MIN(received_on) AS first FROM erp_deliveries
            WHERE condominium_id IN ({$in}) AND deleted_at IS NULL AND status = 'active' AND received_on <= '{$stuck}' GROUP BY condominium_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $raw[] = ['routine' => 'deliveries', 'condominium_id' => (int)$r['condominium_id'], 'condominium' => $names[(int)$r['condominium_id']],
                'period' => 'open', 'starts_on' => $t, 'due_on' => (new DateTimeImmutable((string)$r['first']))->modify('+' . self::STUCK_DAYS . ' days')->format('Y-m-d'),
                'count' => (int)$r['n'], 'detail' => self::plural((int)$r['n'], 'encomenda esperando', 'encomendas esperando') . ' retirada desde ' . date('d/m', (int)strtotime((string)$r['first']))];
        }
        foreach ($this->pdo->query("SELECT condominium_id, COUNT(*) AS n, MIN(valid_until) AS first FROM erp_visitors
            WHERE condominium_id IN ({$in}) AND deleted_at IS NULL AND status = 'active' AND permanent_access = 0
              AND valid_until IS NOT NULL AND valid_until < '{$t}' GROUP BY condominium_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $raw[] = ['routine' => 'visitors', 'condominium_id' => (int)$r['condominium_id'], 'condominium' => $names[(int)$r['condominium_id']],
                'period' => 'open', 'starts_on' => $t, 'due_on' => (new DateTimeImmutable((string)$r['first']))->modify('+1 day')->format('Y-m-d'),
                'count' => (int)$r['n'], 'detail' => self::plural((int)$r['n'], 'visitante ainda liberado', 'visitantes ainda liberados') . ' com a autorização vencida'];
        }
        return $raw;
    }

    /** Convites do portal do morador pendentes há 7 dias ou mais. @return list<array<string, mixed>> */
    private function invitations(array $ids, DateTimeImmutable $today): array
    {
        $names = $this->names($ids);
        if ($names === []) {
            return [];
        }
        $in = implode(',', array_keys($names));
        $stuck = $today->modify('-' . self::STUCK_DAYS . ' days')->format('Y-m-d 23:59:59');
        $raw = [];
        foreach ($this->pdo->query("SELECT condominium_id, COUNT(*) AS n, MIN(created_at) AS first FROM erp_resident_invitations
            WHERE condominium_id IN ({$in}) AND status = 'pending' AND created_at <= '{$stuck}' GROUP BY condominium_id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $raw[] = ['routine' => 'invitations', 'condominium_id' => (int)$r['condominium_id'], 'condominium' => $names[(int)$r['condominium_id']],
                'period' => 'open', 'starts_on' => $today->format('Y-m-d'),
                'due_on' => (new DateTimeImmutable(substr((string)$r['first'], 0, 10)))->modify('+' . self::STUCK_DAYS . ' days')->format('Y-m-d'),
                'count' => (int)$r['n'], 'detail' => self::plural((int)$r['n'], 'convite sem resposta', 'convites sem resposta') . ': reenviar ou ligar'];
        }
        return $raw;
    }

    /** Seguro e contrato vencendo e mandato do síndico ou do conselho. @return list<array<string, mixed>> */
    private function administrative(array $ids, DateTimeImmutable $today): array
    {
        $names = $this->names($ids);
        if ($names === []) {
            return [];
        }
        $in = implode(',', array_keys($names));
        $t = $today->format('Y-m-d');
        $raw = [];
        $longest = 365;   // o maior valor de alerts.contract_expiry_days; a janela de cada condomínio corta depois
        // Seguro vigente que termina na janela do condomínio, sem outra apólice vigente que vá além (a renovação cadastrada fecha).
        foreach ($this->pdo->query("SELECT i.id, i.condominium_id, i.insurer, i.ends_on FROM erp_insurances i
            WHERE i.condominium_id IN ({$in}) AND i.deleted_at IS NULL AND i.status = 'active' AND i.ends_on <= DATE_ADD('{$t}', INTERVAL {$longest} DAY)
              AND NOT EXISTS (SELECT 1 FROM erp_insurances n WHERE n.condominium_id = i.condominium_id AND n.deleted_at IS NULL AND n.status = 'active' AND n.ends_on > i.ends_on)
            ORDER BY i.ends_on")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $condo = (int)$r['condominium_id'];
            $days = (int)ErpSettings::value($this->pdo, $condo, 'alerts.contract_expiry_days');
            $ends = (string)$r['ends_on'];
            $starts = (new DateTimeImmutable($ends))->modify("-{$days} days")->format('Y-m-d');
            $raw[] = ['routine' => 'insurance', 'condominium_id' => $condo, 'condominium' => $names[$condo], 'period' => 'i' . (int)$r['id'],
                'starts_on' => $starts, 'due_on' => $ends,
                'detail' => ($ends < $t ? 'Condomínio descoberto: a apólice ' : 'A apólice ') . 'da ' . $r['insurer'] . ($ends < $t ? ' venceu em ' : ' vence em ') . date('d/m/Y', (int)strtotime($ends)),
                'link' => '/operacional/seguros/' . (int)$r['id']];
        }
        foreach ($this->pdo->query("SELECT id, condominium_id, object, ends_on FROM erp_contracts
            WHERE condominium_id IN ({$in}) AND deleted_at IS NULL AND status = 'active' AND ends_on IS NOT NULL AND ends_on <= DATE_ADD('{$t}', INTERVAL {$longest} DAY)
            ORDER BY ends_on")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $condo = (int)$r['condominium_id'];
            $days = (int)ErpSettings::value($this->pdo, $condo, 'alerts.contract_expiry_days');
            $ends = (string)$r['ends_on'];
            $raw[] = ['routine' => 'contract', 'condominium_id' => $condo, 'condominium' => $names[$condo], 'period' => 'c' . (int)$r['id'],
                'starts_on' => (new DateTimeImmutable($ends))->modify("-{$days} days")->format('Y-m-d'), 'due_on' => $ends,
                'detail' => mb_substr((string)$r['object'], 0, 80) . ($ends < $t ? ' · venceu em ' : ' · vence em ') . date('d/m/Y', (int)strtotime($ends)),
                'link' => '/operacional/contratos/' . (int)$r['id']];
        }
        $roles = RegistryService::definition('board')['fields']['role']['options'] ?? [];
        foreach ($this->pdo->query("SELECT id, condominium_id, role, term_ends_on FROM erp_board_members
            WHERE condominium_id IN ({$in}) AND deleted_at IS NULL AND status = 'active' AND term_ends_on IS NOT NULL
              AND term_ends_on <= DATE_ADD('{$t}', INTERVAL " . self::BOARD_TERM_DAYS . " DAY) ORDER BY term_ends_on")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $condo = (int)$r['condominium_id'];
            $ends = (string)$r['term_ends_on'];
            $raw[] = ['routine' => 'board_term', 'condominium_id' => $condo, 'condominium' => $names[$condo], 'period' => 'b' . (int)$r['id'],
                'starts_on' => (new DateTimeImmutable($ends))->modify('-' . self::BOARD_TERM_DAYS . ' days')->format('Y-m-d'), 'due_on' => $ends,
                'detail' => ($roles[(string)$r['role']] ?? (string)$r['role']) . ($ends < $t ? ': o mandato venceu em ' : ': o mandato vence em ') . date('d/m/Y', (int)strtotime($ends)) . '. Convocar a assembleia',
                'link' => '/cadastros/sindico-e-conselho/' . (int)$r['id']];
        }
        return $raw;
    }

    /** Certificado do banco, índice de correção e fila de avisos (só do sistema, sem condomínio). @return list<array<string, mixed>> */
    private function system(DateTimeImmutable $today): array
    {
        $t = $today->format('Y-m-d');
        $raw = [];
        foreach ($this->pdo->query("SELECT c.id, c.certificate_expires_on, b.condominium_id, cd.name AS condominium FROM erp_bank_credentials c
            JOIN erp_bank_accounts b ON b.id = c.bank_account_id LEFT JOIN condominiums cd ON cd.id = b.condominium_id
            WHERE c.certificate_expires_on IS NOT NULL AND c.certificate_expires_on <= DATE_ADD('{$t}', INTERVAL " . self::BANK_CERTIFICATE_DAYS . " DAY)
            ORDER BY c.certificate_expires_on")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $ends = (string)$r['certificate_expires_on'];
            $raw[] = ['routine' => 'bank_certificate', 'condominium_id' => $r['condominium_id'] !== null ? (int)$r['condominium_id'] : null,
                'condominium' => $r['condominium'] !== null ? (string)$r['condominium'] : null, 'period' => 'k' . (int)$r['id'],
                'starts_on' => (new DateTimeImmutable($ends))->modify('-' . self::BANK_CERTIFICATE_DAYS . ' days')->format('Y-m-d'), 'due_on' => $ends,
                'detail' => ($ends < $t ? 'Venceu em ' : 'Vence em ') . date('d/m/Y', (int)strtotime($ends)) . ': gere outro no portal do banco'];
        }
        foreach ($this->pdo->query('SELECT code, MAX(competence) AS last FROM erp_price_indexes GROUP BY code ORDER BY code')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (IntegrationStatus::indexState($r['last'] !== null ? (string)$r['last'] : null, $t) === 'ok') {
                continue;
            }
            $raw[] = ['routine' => 'price_index', 'condominium_id' => null, 'condominium' => null, 'period' => 'x' . (string)$r['code'],
                'starts_on' => $t, 'due_on' => $t,
                'detail' => strtoupper((string)$r['code']) . ': o último mês carregado é ' . ($r['last'] !== null ? CashBookDocument::monthLabel((string)$r['last']) : 'nenhum')];
        }
        $row = $this->pdo->query("SELECT COUNT(*) AS n, MIN(updated_at) AS first FROM erp_notification_outbox WHERE status = 'failed' AND updated_at <= DATE_SUB(NOW(), INTERVAL 1 HOUR)")->fetch(PDO::FETCH_ASSOC);
        if ($row && (int)$row['n'] > 0) {
            $raw[] = ['routine' => 'notification_failures', 'condominium_id' => null, 'condominium' => null, 'period' => 'queue',
                'starts_on' => $t, 'due_on' => min($t, substr((string)$row['first'], 0, 10)), 'count' => (int)$row['n'],
                'detail' => self::plural((int)$row['n'], 'aviso falhou', 'avisos falharam') . ': reenviar ou cancelar na fila'];
        }
        return $raw;
    }

    private static function plural(int $n, string $one, string $many): string
    {
        return $n . ' ' . ($n === 1 ? $one : $many);
    }
}

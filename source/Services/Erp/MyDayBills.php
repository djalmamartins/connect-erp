<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use Source\Controllers\Erp\Connect\CompanyFinanceScreens;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\Definitions;
use Source\Support\Access;
use Source\Support\Audit;

/**
 * Contas da semana no Meu Dia (ADR 0706): as contas a pagar dos condomínios aparecem no Meu Dia de quem cuida do
 * financeiro do prédio, no dia do vencimento, para pagar ou conferir.
 *
 * - De quem é a conta (ADR 0746): do responsável financeiro do condomínio (condominiums.finance_user_id), de quem é
 *   responsável ou equipe do item "Contas fixas" do checklist do prédio e de todos do Financeiro e do Auxiliar
 *   administrativo que alcançam o condomínio. Mês ainda não gerado: "conta fixa prevista" (source forecast), sem baixa.
 * - O que aparece: despesas válidas em aberto (e as pagas na semana, como feitas), de qualquer origem: lançamento fixo,
 *   parcela, digitada. Valor que muda todo mês mais de 30% acima da média dos 3 últimos pagamentos ganha aviso.
 * - Ficou para trás: conta vencida e não paga até 30 dias atrás entra nas atrasadas em vermelho (ADR 0658).
 * - Paguei: a mesma baixa da Baixa em lote (BatchSettlement), com data e conta bancária, e as mesmas travas.
 * - Débito automático: "Caiu, conferido" baixa na data do vencimento na conta bancária da conta; "Não caiu" registra
 *   quem, quando e por quê, avisa os gerentes do condomínio no sininho e a conta continua em aberto e em vermelho.
 * Pagar e conferir exigem erp.entries.manage e o condomínio no escopo; nada aqui muda valor, conta ou vencimento.
 * - Fim de semana e feriado (ADR 0771): a conta que vence no sábado, domingo ou feriado aparece no próximo dia útil (a
 *   guia de imposto, no anterior), com due_on = dia de pagar e shifted_from = vencimento gravado. Só fica atrasada
 *   depois desse dia.
 * - Contas da Connect (ADR 0707): quem cuida de Minha empresa (erp.company_finance.manage e acesso a todos os
 *   condomínios) também vê as saídas da própria Connect (company_entries, ADR 0703) no dia do vencimento, com
 *   source "company" e id negativo, para não se confundir com as contas dos prédios. A baixa delas é em Minha empresa.
 */
final class MyDayBills
{
    public const ROLE = 'financial';
    /** Papéis que recebem as contas no Meu Dia: o Financeiro e o Auxiliar administrativo (ADR 0744). */
    public const ROLES = [self::ROLE, 'admin_assistant'];
    public const MANAGE = 'erp.entries.manage';
    public const VARIATION_PCT = 30;
    public const DEBIT = 'debito_automatico';
    public const FAILED_TITLE = 'Débito automático não caiu';
    public const COMPANY = 'Connect (Minha empresa)';
    private const LIMIT = 300;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /** Valor bem acima da média? (regra pura) Percentual inteiro acima da média, ou null. */
    public static function aboveAverage(int $amountCents, array $previousCents): ?int
    {
        $previous = array_values(array_filter($previousCents, static fn ($v): bool => (int)$v > 0));
        if ($previous === []) {
            return null;
        }
        $average = array_sum($previous) / count($previous);
        $pct = (int)round(($amountCents - $average) * 100 / $average);
        return $pct > self::VARIATION_PCT ? $pct : null;
    }

    /**
     * Condomínios cujas contas chegam ao Meu Dia da pessoa (ADR 0706, ampliado no ADR 0746):
     * - o responsável financeiro do prédio (condominiums.finance_user_id);
     * - quem está marcado no item "Contas fixas" do checklist de chegada do prédio, como responsável ou na equipe;
     * - todos do Financeiro e do Auxiliar administrativo, em todos os prédios do seu alcance (antes só nos sem responsável).
     * O que vem do checklist e do papel respeita o escopo de condomínios da pessoa.
     *
     * @return list<int>
     */
    public function condominiumsFor(User $owner): array
    {
        $userId = (int)$owner->id;
        $stmt = $this->pdo->prepare("SELECT id FROM condominiums WHERE status = 'active' AND finance_user_id = ?");
        $stmt->execute([$userId]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $marked = $this->checklistCondominiums($userId);
        $role = $this->hasRole($userId);
        if ($marked !== [] || $role) {
            $allowed = $this->scope->allowedIds($owner);
            if ($allowed !== []) {
                $in = implode(',', array_map('intval', $allowed));
                $active = array_map('intval', $this->pdo->query("SELECT id FROM condominiums WHERE status = 'active' AND id IN ({$in})")->fetchAll(PDO::FETCH_COLUMN) ?: []);
                $ids = array_merge($ids, $role ? $active : array_values(array_intersect($marked, $active)));
            }
        }
        $ids = array_values(array_unique($ids));
        sort($ids);
        return $ids;
    }

    /** @return list<int> prédios em que a pessoa é responsável ou equipe do item "Contas fixas" do checklist (ADR 0746) */
    private function checklistCondominiums(int $userId): array
    {
        $stmt = $this->pdo->prepare("SELECT i.condominium_id FROM condominium_onboarding_items i
                JOIN onboarding_item_templates t ON t.id = i.template_id AND t.code = :code
            WHERE i.responsible_user_id = :user1
            UNION
            SELECT m.condominium_id FROM condominium_onboarding_item_members m
                JOIN condominium_onboarding_items i ON i.id = m.item_id
                JOIN onboarding_item_templates t ON t.id = i.template_id AND t.code = :code2
            WHERE m.user_id = :user2");
        $stmt->execute(['code' => FixedBills::ITEM_CODE, 'code2' => FixedBills::ITEM_CODE, 'user1' => $userId, 'user2' => $userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /**
     * Contas da pessoa com vencimento entre $from e $to (inclusive): em aberto e as já pagas.
     *
     * @return list<array<string, mixed>>
     */
    public function between(User $owner, DateTimeImmutable $from, DateTimeImmutable $to, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $bills = array_merge($this->condominiumBills($owner, $from, $to, $today), $this->companyBills($owner, $from, $to, $today));
        usort($bills, static fn (array $a, array $b): int => [$a['due_on'], $a['condominium'], $a['description'], $a['id']] <=> [$b['due_on'], $b['condominium'], $b['description'], $b['id']]);
        return $bills;
    }

    /** Quem cuida de Minha empresa vê as contas da Connect no Meu Dia (ADR 0707). */
    public function seesCompanyBills(User $owner): bool
    {
        return CompanyFinanceScreens::allowed($owner, 'manage');
    }

    /** @return list<array<string, mixed>> */
    private function condominiumBills(User $owner, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $today): array
    {
        $ids = $this->condominiumsFor($owner);
        if ($ids === []) {
            return [];
        }
        $forecasts = $this->forecasts($ids, $from, $to, $today);
        $in = implode(',', $ids);
        $stmt = $this->pdo->prepare("SELECT e.id, e.condominium_id, c.name AS condominium, e.description, e.amount_cents, e.due_on, e.paid_on,
                e.payment_method, e.bank_account_id, e.debit_failed_at, e.debit_failed_note, e.recurring_entry_id,
                r.amount_varies, s.legal_name AS supplier
            FROM erp_entries e
            JOIN condominiums c ON c.id = e.condominium_id
            LEFT JOIN erp_recurring_entries r ON r.id = e.recurring_entry_id
            LEFT JOIN erp_suppliers s ON s.id = e.supplier_id
            WHERE e.condominium_id IN ({$in}) AND e.nature = 'despesa' AND e.status = 'active' AND e.deleted_at IS NULL
              AND e.due_on BETWEEN :from AND :to
            ORDER BY e.due_on, c.name, e.description, e.id
            LIMIT " . self::LIMIT);
        $stmt->execute(self::window($from, $to));
        $shift = new WeekendShift($this->pdo);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $row = self::shifted($row, 'due_on', $shift->local((int)$row['condominium_id']));
            if (self::within($row['due_on'], $from, $to)) {
                $out[] = $this->present($row, $today) + WeekendShift::marks($row['original_due_on'], $row['due_on']);
            }
        }
        return array_merge($out, $forecasts);
    }

    /**
     * Contas fixas sem lançamento ainda (ADR 0746). Antes de ler, gera sem duplicar as contas que a rotina diária já
     * geraria hoje (mês corrente e, a partir do dia 20, o seguinte), para o Meu Dia não depender dela. O que continua
     * faltando (meses mais à frente, ou modelo que não gerou) aparece como "prevista": mostra a conta no dia certo, mas
     * não tem baixa; a baixa é na conta gerada.
     *
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    private function forecasts(array $ids, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $today): array
    {
        $competences = [];
        for ($month = $from->modify('first day of this month'); $month <= $to; $month = $month->modify('+1 month')) {
            $competences[] = $month->format('Y-m');
        }
        $generator = new RecurringEntries($this->pdo, $this->scope);
        $missing = $generator->missing($ids, $competences);
        $now = array_values(array_intersect(RecurringEntries::upcomingCompetences($today), array_unique(array_column($missing, 'competence'))));
        if ($now !== []) {
            $condos = array_values(array_unique(array_map(static fn (array $m): int => (int)$m['template']['condominium_id'],
                array_filter($missing, static fn (array $m): bool => in_array($m['competence'], $now, true)))));
            try {
                $generator->generateFor($condos, $now);
            } catch (\Throwable $error) {
                \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'my_day_recurring_generate_failed']);
            }
            $missing = $generator->missing($ids, $competences);
        }
        $shift = new WeekendShift($this->pdo);
        $out = [];
        foreach ($missing as $m) {
            $due = WeekendShift::billDay($m['due_on'], ($m['template']['payment_method'] ?? null) !== null ? (string)$m['template']['payment_method'] : null, $shift->local((int)$m['template']['condominium_id']));
            if (self::within($due, $from, $to)) {
                $out[] = self::presentForecast($m['template'], $m['competence'], $due, $today) + WeekendShift::marks($m['due_on'], $due);
            }
        }
        return $out;
    }

    /** Id da conta prevista: negativo e longe dos ids das contas da Connect (regra pura). */
    public static function forecastId(int $templateId, string $competence): int
    {
        $months = ((int)substr($competence, 0, 4) - 2000) * 12 + (int)substr($competence, 5, 2);
        return -(2_000_000_000 + $templateId * 1000 + $months % 1000);
    }

    /**
     * Conta fixa prevista no formato do Meu Dia (regra pura, ADR 0746): sem baixa, com link para o lançamento fixo.
     *
     * @param array<string, mixed> $template linha de erp_recurring_entries com o nome do condomínio
     * @return array<string, mixed>
     */
    public static function presentForecast(array $template, string $competence, string $due, DateTimeImmutable $today): array
    {
        $method = ($template['payment_method'] ?? null) !== null ? (string)$template['payment_method'] : null;
        $days = (int)$today->setTime(0, 0)->diff(new DateTimeImmutable($due))->format('%r%a');
        return [
            'id' => self::forecastId((int)$template['id'], $competence),
            'source' => 'forecast',
            'recurring_entry_id' => (int)$template['id'],
            'competence' => $competence,
            'condominium_id' => (int)$template['condominium_id'],
            'condominium' => (string)($template['condominium'] ?? ''),
            'description' => (string)$template['description'],
            'supplier' => null,
            'amount_cents' => (int)$template['amount_cents'],
            'amount_pending' => false,
            'due_on' => $due,
            'paid_on' => null,
            'payment_method' => $method,
            'payment_label' => $method !== null ? (Definitions::PAYMENT_METHODS[$method] ?? $method) : null,
            'automatic' => $method === self::DEBIT,
            'bank_account_id' => null,
            'debit_failed' => false,
            'debit_failed_note' => null,
            'recurring' => true,
            'amount_varies' => !empty($template['amount_varies']),
            'above_average_pct' => null,
            'overdue' => false,
            'days_late' => 0,
            'status' => $days === 0 ? 'due_today' : 'open',
            'forecast' => true,
            'link' => '/financeiro/lancamentos-fixos/' . (int)$template['id'],
        ];
    }

    /** Busca com folga de WeekendShift::MAX_DAYS dias dos dois lados: a conta do sábado aparece na segunda (ADR 0771). */
    private static function window(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $pad = WeekendShift::MAX_DAYS;
        return ['from' => $from->modify("-{$pad} days")->format('Y-m-d'), 'to' => $to->modify("+{$pad} days")->format('Y-m-d')];
    }

    private static function within(string $date, DateTimeImmutable $from, DateTimeImmutable $to): bool
    {
        return $date >= $from->format('Y-m-d') && $date <= $to->format('Y-m-d');
    }

    /**
     * Fim de semana e feriado (ADR 0771), regra pura: a conta aparece no dia em que é paga — no próximo dia útil, ou no
     * anterior se for guia de imposto. original_due_on guarda o vencimento gravado, que nada aqui muda.
     *
     * @param array<string, mixed> $row @param list<string> $local feriados locais
     * @return array<string, mixed>
     */
    public static function shifted(array $row, string $field, array $local = []): array
    {
        $original = (string)$row[$field];
        $row['original_due_on'] = $original;
        $row[$field] = WeekendShift::billDay($original, $row['payment_method'] !== null ? (string)$row['payment_method'] : null, $local);
        return $row;
    }

    /**
     * Saídas da Connect (company_entries) em aberto ou pagas com vencimento no intervalo. Gera antes, sem duplicar,
     * as contas fixas dos meses do intervalo (o mesmo que o painel de Minha empresa faz ao abrir).
     *
     * @return list<array<string, mixed>>
     */
    private function companyBills(User $owner, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $today): array
    {
        if (!$this->seesCompanyBills($owner)) {
            return [];
        }
        $finance = new CompanyFinance($this->pdo);
        for ($month = $from->modify('first day of this month'); $month <= $to; $month = $month->modify('+1 month')) {
            $finance->prepare($month->format('Y-m'), $today->format('Y-m-d'));
        }
        $stmt = $this->pdo->prepare("SELECT id, competence, description, amount_cents, due_date, paid_on, payment_method, bill_id
            FROM company_entries WHERE direction = 'out' AND status IN ('open', 'paid') AND due_date BETWEEN :from AND :to
            ORDER BY due_date, description, id LIMIT " . self::LIMIT);
        $stmt->execute(self::window($from, $to));
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $row = self::shifted($row, 'due_date');   // a Connect fica em BH: feriados nacionais e dias sem banco
            if (self::within($row['due_date'], $from, $to)) {
                $out[] = self::presentCompany($row, $today) + WeekendShift::marks($row['original_due_on'], $row['due_date']);
            }
        }
        return $out;
    }

    /**
     * Conta da Connect no formato do Meu Dia (regra pura). Id negativo: a baixa é em Minha empresa, nunca pelas
     * rotas das contas dos prédios. Sem valor ainda (conta que varia): amount_pending.
     *
     * @param array<string, mixed> $row linha de company_entries
     * @return array<string, mixed>
     */
    public static function presentCompany(array $row, DateTimeImmutable $today): array
    {
        $method = $row['payment_method'] !== null ? (string)$row['payment_method'] : null;
        $due = (string)$row['due_date'];
        $paid = $row['paid_on'] !== null ? (string)$row['paid_on'] : null;
        $days = (int)$today->setTime(0, 0)->diff(new DateTimeImmutable($due))->format('%r%a');
        return [
            'id' => -(int)$row['id'],
            'source' => 'company',
            'condominium_id' => 0,
            'condominium' => self::COMPANY,
            'description' => (string)$row['description'],
            'supplier' => null,
            'amount_cents' => (int)($row['amount_cents'] ?? 0),
            'amount_pending' => $row['amount_cents'] === null,
            'due_on' => $due,
            'paid_on' => $paid,
            'payment_method' => $method,
            'payment_label' => $method !== null ? (CompanyFinance::PAYMENT_METHODS[$method] ?? $method) : null,
            'automatic' => false,
            'bank_account_id' => null,
            'debit_failed' => false,
            'debit_failed_note' => null,
            'recurring' => $row['bill_id'] !== null,
            'amount_varies' => false,
            'above_average_pct' => null,
            'overdue' => $paid === null && $days < 0,
            'days_late' => $paid === null && $days < 0 ? -$days : 0,
            'status' => $paid !== null ? 'paid' : ($days < 0 ? 'overdue' : ($days === 0 ? 'due_today' : 'open')),
            'link' => '/minha-empresa/lancamentos?competencia=' . (string)$row['competence'] . '&tipo=saidas',
        ];
    }

    /**
     * Contas vencidas e não pagas (até MyDay::OVERDUE_DAYS dias atrás), para as atrasadas do Meu Dia.
     *
     * @return list<array<string, mixed>>
     */
    public function overdue(User $owner, DateTimeImmutable $today): array
    {
        $today = $today->setTime(0, 0);
        $late = $this->between($owner, $today->modify('-' . MyDay::OVERDUE_DAYS . ' days'), $today->modify('-1 day'), $today);
        return array_values(array_filter($late, static fn (array $b): bool => $b['paid_on'] === null && ($b['source'] ?? '') !== 'forecast'));
    }

    /**
     * Resumo da semana de segunda a domingo que contém $date.
     *
     * @param list<array<string, mixed>> $bills
     * @return array{count:int, open:int, total_cents:int, open_cents:int, automatic:int, failed:int}
     */
    public static function summary(array $bills): array
    {
        $open = array_values(array_filter($bills, static fn (array $b): bool => $b['paid_on'] === null));
        return [
            'count' => count($bills),
            'open' => count($open),
            'total_cents' => array_sum(array_column($bills, 'amount_cents')),
            'open_cents' => array_sum(array_column($open, 'amount_cents')),
            'automatic' => count(array_filter($bills, static fn (array $b): bool => $b['automatic'])),
            'failed' => count(array_filter($open, static fn (array $b): bool => $b['debit_failed'])),
        ];
    }

    /**
     * Paguei: baixa a conta na data e na conta bancária informadas (padrão: hoje e a conta sugerida).
     *
     * @param array{paid_on?:mixed, bank_account_id?:mixed} $input
     * @return array<string, mixed> a conta já baixada
     * @throws MyDayError
     */
    public function pay(User $viewer, int $entryId, array $input, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $entry = $this->entry($viewer, $entryId);
        $paidOn = trim((string)($input['paid_on'] ?? '')) ?: $today->format('Y-m-d');
        $bank = (int)($input['bank_account_id'] ?? 0) ?: (int)($entry['bank_account_id'] ?? 0);
        $this->settle($viewer, $entry, $paidOn, $bank, $today);
        return $this->find($viewer, $entryId, $today);
    }

    /**
     * Débito automático: caiu (baixa no vencimento) ou não caiu (fica em aberto e avisa os gerentes).
     *
     * @param array{ok?:mixed, note?:mixed, bank_account_id?:mixed} $input
     * @return array<string, mixed>
     * @throws MyDayError
     */
    public function debit(User $viewer, int $entryId, array $input, ?DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new DateTimeImmutable('today'))->setTime(0, 0);
        $entry = $this->entry($viewer, $entryId);
        $ok = filter_var($input['ok'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($ok === null) {
            throw MyDayError::invalid(['ok' => 'Diga se o débito caiu (true) ou não (false).']);
        }
        if ($entry['due_on'] > $today->format('Y-m-d')) {
            throw new MyDayError('not_due', 'Este débito vence em ' . date('d/m', (int)strtotime((string)$entry['due_on'])) . '. Confira no extrato a partir desse dia.', 422);
        }
        if ($ok) {
            $bank = (int)($input['bank_account_id'] ?? 0) ?: (int)($entry['bank_account_id'] ?? 0);
            $this->settle($viewer, $entry, (string)$entry['due_on'], $bank, $today);
            if ($entry['debit_failed_at'] !== null) {
                Audit::record('update', 'erp_entries', $entryId, ['debit_failed_at' => $entry['debit_failed_at']], ['debit_checked' => true]);
            }
            return $this->find($viewer, $entryId, $today);
        }
        $note = trim((string)($input['note'] ?? ''));
        if (mb_strlen($note) > 500) {
            throw MyDayError::invalid(['note' => 'Use até 500 caracteres.']);
        }
        $this->pdo->prepare('UPDATE erp_entries SET debit_failed_at = NOW(), debit_failed_by = :u, debit_failed_note = :n, updated_by = :u2
            WHERE id = :id AND paid_on IS NULL AND deleted_at IS NULL')
            ->execute(['u' => (int)$viewer->id, 'n' => $note !== '' ? $note : null, 'u2' => (int)$viewer->id, 'id' => $entryId]);
        Audit::record('update', 'erp_entries', $entryId, ['debit_failed_at' => $entry['debit_failed_at']], ['debit_failed' => true, 'note' => $note]);
        $this->warnManagers($viewer, $entry, $note);
        return $this->find($viewer, $entryId, $today);
    }

    /* ---------------------------------------------------------------- internos */

    private function hasRole(int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM access_user_roles ur JOIN access_roles r ON r.id = ur.role_id WHERE ur.user_id = ? AND r.slug IN (?, ?) LIMIT 1');
        $stmt->execute([$userId, ...self::ROLES]);
        return (bool)$stmt->fetchColumn();
    }

    /** @return array<string, mixed> conta a pagar válida, em aberto ou não, do escopo de quem pede (senão 404) */
    private function entry(User $viewer, int $entryId): array
    {
        if (!Access::can(self::MANAGE, $viewer)) {
            throw new MyDayError('forbidden', 'Você não tem permissão para dar baixa em contas.', 403);
        }
        $stmt = $this->pdo->prepare("SELECT e.*, c.name AS condominium FROM erp_entries e JOIN condominiums c ON c.id = e.condominium_id
            WHERE e.id = ? AND e.nature = 'despesa' AND e.status = 'active' AND e.deleted_at IS NULL");
        $stmt->execute([$entryId]);
        $entry = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($entry) || !in_array((int)$entry['condominium_id'], $this->scope->allowedIds($viewer), true)) {
            throw new MyDayError('not_found', 'Conta não encontrada.', 404);
        }
        return $entry;
    }

    /** @return array<string, mixed> */
    private function find(User $viewer, int $entryId, DateTimeImmutable $today): array
    {
        $stmt = $this->pdo->prepare("SELECT e.id, e.condominium_id, c.name AS condominium, e.description, e.amount_cents, e.due_on, e.paid_on,
                e.payment_method, e.bank_account_id, e.debit_failed_at, e.debit_failed_note, e.recurring_entry_id, r.amount_varies, s.legal_name AS supplier
            FROM erp_entries e JOIN condominiums c ON c.id = e.condominium_id
            LEFT JOIN erp_recurring_entries r ON r.id = e.recurring_entry_id LEFT JOIN erp_suppliers s ON s.id = e.supplier_id WHERE e.id = ?");
        $stmt->execute([$entryId]);
        return $this->present((array)$stmt->fetch(PDO::FETCH_ASSOC), $today);
    }

    /** @param array<string, mixed> $entry */
    private function settle(User $viewer, array $entry, string $paidOn, int $bank, DateTimeImmutable $today): void
    {
        if ($entry['paid_on'] !== null) {
            throw new MyDayError('already_paid', 'Esta conta já foi paga em ' . date('d/m/Y', (int)strtotime((string)$entry['paid_on'])) . '.', 409);
        }
        if ($bank <= 0) {
            throw MyDayError::invalid(['bank_account_id' => 'Escolha a conta bancária do pagamento.']);
        }
        try {
            (new BatchSettlement($this->pdo, $this->scope))->settle($viewer, [
                'condominium_id' => (int)$entry['condominium_id'], 'bank_account_id' => $bank, 'paid_on' => $paidOn,
                'entry_ids' => [(int)$entry['id']],
            ], $today->format('Y-m-d'));
        } catch (BatchSettlementRejected $rejected) {
            throw new MyDayError('rejected', (string)($rejected->problems[0]['message'] ?? $rejected->getMessage()), 422);
        } catch (InvalidArgumentException $invalid) {
            $field = str_contains($invalid->getMessage(), 'banc') ? 'bank_account_id' : 'paid_on';
            throw MyDayError::invalid([$field => $invalid->getMessage()], $invalid->getMessage());
        }
    }

    /** @param array<string, mixed> $entry */
    private function warnManagers(User $viewer, array $entry, string $note): void
    {
        $condo = (int)$entry['condominium_id'];
        $stmt = $this->pdo->query("SELECT DISTINCT u.id FROM users u JOIN access_user_roles ur ON ur.user_id = u.id JOIN access_roles r ON r.id = ur.role_id
            WHERE u.status <> 'trash' AND r.slug IN ('manager', 'super_admin')");
        $category = (int)($this->pdo->query("SELECT id FROM notifications_categories WHERE uri = 'studio' ORDER BY id LIMIT 1")->fetchColumn() ?: 0);
        $body = sprintf('%s – %s, R$ %s, venceu em %s. Marcado por %s.%s', (string)$entry['condominium'], (string)$entry['description'],
            number_format(((int)$entry['amount_cents']) / 100, 2, ',', '.'), date('d/m', (int)strtotime((string)$entry['due_on'])),
            trim((string)$viewer->first_name), $note !== '' ? ' Motivo: ' . $note : '');
        $insert = $this->pdo->prepare("INSERT INTO notifications (users_id, category, image, title, body, severity, link, view, expires_at)
            VALUES (:user, :category, 'images/default.svg', :title, :body, 'warning', :link, 0, DATE_ADD(NOW(), INTERVAL 14 DAY))");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
            if ((int)$id === (int)$viewer->id) {
                continue;
            }
            $manager = (new User())->findById((int)$id);
            if ($manager === null || !in_array($condo, $this->scope->allowedIds($manager), true)) {
                continue;
            }
            $insert->execute(['user' => (int)$id, 'category' => $category, 'title' => self::FAILED_TITLE, 'body' => mb_substr($body, 0, 900),
                'link' => url('/erp/financeiro/contas-a-pagar')]);
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function present(array $row, DateTimeImmutable $today): array
    {
        $amount = (int)$row['amount_cents'];
        $above = null;
        if (!empty($row['amount_varies']) && $row['recurring_entry_id'] !== null) {
            $stmt = $this->pdo->prepare("SELECT amount_cents FROM erp_entries WHERE recurring_entry_id = ? AND id <> ? AND paid_on IS NOT NULL
                AND status = 'active' AND deleted_at IS NULL ORDER BY due_on DESC LIMIT 3");
            $stmt->execute([(int)$row['recurring_entry_id'], (int)$row['id']]);
            $above = self::aboveAverage($amount, array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
        }
        $method = $row['payment_method'] !== null ? (string)$row['payment_method'] : null;
        $due = (string)$row['due_on'];
        $paid = $row['paid_on'] !== null ? (string)$row['paid_on'] : null;
        $days = (int)$today->diff(new DateTimeImmutable($due))->format('%r%a');
        return [
            'id' => (int)$row['id'],
            'source' => 'condominium',
            'condominium_id' => (int)$row['condominium_id'],
            'condominium' => (string)$row['condominium'],
            'description' => (string)$row['description'],
            'supplier' => $row['supplier'] !== null ? (string)$row['supplier'] : null,
            'amount_cents' => $amount,
            'amount_pending' => false,
            'due_on' => $due,
            'paid_on' => $paid,
            'payment_method' => $method,
            'payment_label' => $method !== null ? (Definitions::PAYMENT_METHODS[$method] ?? $method) : null,
            'automatic' => $method === self::DEBIT,
            'bank_account_id' => $row['bank_account_id'] !== null ? (int)$row['bank_account_id'] : null,
            'debit_failed' => $row['debit_failed_at'] !== null,
            'debit_failed_note' => $row['debit_failed_note'] !== null ? (string)$row['debit_failed_note'] : null,
            'recurring' => $row['recurring_entry_id'] !== null,
            'amount_varies' => !empty($row['amount_varies']),
            'above_average_pct' => $above,
            'overdue' => $paid === null && $days < 0,
            'days_late' => $paid === null && $days < 0 ? -$days : 0,
            'status' => $paid !== null ? 'paid' : ($row['debit_failed_at'] !== null ? 'debit_failed' : ($days < 0 ? 'overdue' : ($days === 0 ? 'due_today' : 'open'))),
            'link' => '/financeiro/contas-a-pagar/' . (int)$row['id'],
        ];
    }
}

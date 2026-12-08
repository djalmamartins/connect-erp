<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use InvalidArgumentException;
use PDO;
use PDOException;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\Registry\RegistryValidationException;

/**
 * Gera os lançamentos de uma competência a partir dos lançamentos fixos ativos (AP-021, ADR 0027).
 *
 * - Só modelos do escopo do usuário e vigentes na competência (início ≤ competência ≤ fim).
 * - Cada lançamento passa pelo RegistryService ('entries'): mesmas validações, escopo e auditoria
 *   de um lançamento digitado. Nasce em aberto, com vencimento no dia do modelo.
 * - Sem duplicar: o modelo é travado (SELECT … FOR UPDATE), o vínculo já existente é pulado e a
 *   chave única (recurring_entry_id, competence) barra uma geração concorrente.
 * - Um modelo com problema (conta inativa ou dia fora de 1 a 28, por exemplo) não impede os outros:
 *   vai para 'failed'. Qualquer outro erro desfaz a transação do modelo antes de subir (ADR 0106).
 *
 * Contas da semana no Meu Dia (ADR 0706):
 * - "Dia útil do mês": o dia do modelo é o N-ésimo dia útil (salário no 5º dia útil), com os feriados nacionais e os
 *   do estado e da cidade do condomínio (LocalHolidays).
 * - Modelo com forma de pagamento informada e vencimento em fim de semana ou feriado: guia de imposto vem para o dia
 *   útil anterior; as outras contas vão para o dia útil seguinte. Modelo sem forma de pagamento: o dia de sempre.
 * - O lançamento gerado leva a forma de pagamento do modelo.
 * - generateScheduled: a rotina diária gera o mês corrente e, a partir do dia 20, o mês seguinte (a semana que vira o
 *   mês já aparece no Meu Dia). Gera em nome do responsável financeiro do condomínio ou, sem ele, de quem cadastrou o
 *   modelo, com as mesmas regras e a mesma auditoria.
 */
final class RecurringEntries
{
    private PDO $pdo;
    private CondominiumScope $scope;
    private RegistryService $registry;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null, ?RegistryService $registry = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->registry = $registry ?? new RegistryService($this->pdo, $this->scope);
    }

    /** Competência AAAA-MM válida (mês 01 a 12). */
    public static function isCompetence(string $competence): bool
    {
        return (bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competence);
    }

    /** Vencimento do mês: dia do modelo (1 a 28, existe em todo mês) dentro da competência. */
    public static function dueDate(string $competence, int $day): string
    {
        if (!self::isCompetence($competence) || $day < 1 || $day > 28) {
            throw new InvalidArgumentException('Competência ou dia inválido.');
        }
        return sprintf('%s-%02d', $competence, $day);
    }

    /**
     * Vencimento do modelo na competência (regra pura, ADR 0706).
     *
     * @param list<string> $holidays feriados locais AAAA-MM-DD (os nacionais já entram)
     */
    public static function dueOnFor(string $competence, int $day, ?string $rule, ?string $method, array $holidays = [], bool $salary = false): string
    {
        if ($rule === 'business_day') {
            if (!self::isCompetence($competence) || $day < 1 || $day > 28) {
                throw new InvalidArgumentException('Competência ou dia útil inválido.');
            }
            return $salary ? self::salaryBusinessDay($competence, $day, $holidays)
                : AccountabilityDeadline::businessDay($competence, $day, $holidays)->format('Y-m-d');
        }
        $due = self::dueDate($competence, $day);
        if ($method === null || $method === '') {
            return $due;
        }
        $date = new \DateTimeImmutable($due);
        $step = $method === 'guia' ? '-1 day' : '+1 day';
        while (!AccountabilityDeadline::isBusinessDay($date, $holidays)) {
            $date = $date->modify($step);
        }
        return $date->format('Y-m-d');
    }

    /**
     * Salário no N-ésimo dia útil (regra pura, ADR 0746, escolha do Djalma em 02/12/2026): como manda a CLT, o sábado
     * conta como dia útil (domingo e feriado não). Se o prazo cair no sábado, a conta vem para o dia útil bancário anterior
     * (sexta), para a transferência cair a tempo. Ex.: dez/2026 começa na terça, o 5º dia útil é sábado 05/12 e a conta
     * fica na sexta 04/12.
     *
     * @param list<string> $holidays feriados locais AAAA-MM-DD (os nacionais já entram)
     */
    public static function salaryBusinessDay(string $competence, int $n, array $holidays = []): string
    {
        $isWorkday = static fn (\DateTimeImmutable $d): bool => $d->format('N') !== '7'
            && !in_array($d->format('Y-m-d'), $holidays, true)
            && !in_array($d->format('Y-m-d'), AccountabilityDeadline::holidays((int)$d->format('Y')), true);
        $day = new \DateTimeImmutable($competence . '-01');
        $count = 0;
        while (!($isWorkday($day) && ++$count === $n)) {
            $day = $day->modify('+1 day');
        }
        while (!AccountabilityDeadline::isBusinessDay($day, $holidays)) {
            $day = $day->modify('-1 day');
        }
        return $day->format('Y-m-d');
    }

    /** Lançamento fixo de salário? Pela descrição, com as mesmas palavras do atalho do checklist (regra pura). */
    public static function isSalary(?string $description): bool
    {
        $text = mb_strtolower((string)$description);
        foreach (FixedBills::SUGGESTIONS['salarios']['match'] as $word) {
            if (str_contains($text, $word)) {
                return true;
            }
        }
        return false;
    }

    /** Modelo vale para a competência? (comparação de texto AAAA-MM) */
    public static function appliesTo(string $competence, string $starts, ?string $ends): bool
    {
        return $starts <= $competence && ($ends === null || $ends === '' || $competence <= $ends);
    }

    /**
     * @return array{competence: string, created: list<int>, skipped: list<int>, failed: array<int, array<string, string>>}
     *   created = ids dos lançamentos novos; skipped e failed = ids dos modelos.
     */
    public function generate(User $user, string $competence, ?int $condominiumId = null): array
    {
        if (!self::isCompetence($competence)) {
            throw new InvalidArgumentException('Competência inválida. Use AAAA-MM.');
        }
        $result = ['competence' => $competence, 'created' => [], 'skipped' => [], 'failed' => []];
        $ids = $this->scope->allowedIds($user);
        if ($condominiumId !== null) {
            $ids = in_array($condominiumId, $ids, true) ? [$condominiumId] : [];
        }
        if ($ids === []) {
            return $result;
        }
        $in = implode(',', array_map('intval', $ids));
        $templates = $this->pdo->query("SELECT * FROM erp_recurring_entries
            WHERE deleted_at IS NULL AND status = 'active' AND condominium_id IN ({$in}) ORDER BY condominium_id, id")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($templates as $template) {
            $templateId = (int)$template['id'];
            if (!self::appliesTo($competence, (string)$template['starts_competence'], $template['ends_competence'])) {
                continue;
            }
            $this->pdo->beginTransaction();
            try {
                $this->pdo->prepare('SELECT id FROM erp_recurring_entries WHERE id = :id FOR UPDATE')->execute(['id' => $templateId]);
                $exists = $this->pdo->prepare('SELECT 1 FROM erp_entries WHERE recurring_entry_id = :template AND competence = :competence LIMIT 1');
                $exists->execute(['template' => $templateId, 'competence' => $competence]);
                if ($exists->fetchColumn()) {
                    $this->pdo->commit();
                    $result['skipped'][] = $templateId;
                    continue;
                }
                $entry = $this->registry->save($user, 'entries', [
                    'condominium_id' => $template['condominium_id'], 'nature' => $template['nature'],
                    'chart_account_id' => $template['chart_account_id'], 'cost_center_id' => $template['cost_center_id'],
                    'bank_account_id' => $template['bank_account_id'], 'supplier_id' => $template['supplier_id'],
                    'description' => $template['description'], 'amount_cents' => number_format(((int)$template['amount_cents']) / 100, 2, ',', ''),
                    'competence' => $competence, 'due_on' => $this->dueOnForTemplate($template, $competence),
                    'payment_method' => $template['payment_method'] ?? null,
                    'notes' => $template['notes'],
                ]);
                $this->pdo->prepare('UPDATE erp_entries SET recurring_entry_id = :template WHERE id = :id')
                    ->execute(['template' => $templateId, 'id' => $entry['id']]);
                $this->pdo->commit();
                $result['created'][] = (int)$entry['id'];
            } catch (RegistryValidationException $exception) {
                $this->pdo->rollBack();
                $result['failed'][$templateId] = $exception->errors;
            } catch (PDOException $exception) {
                $this->pdo->rollBack();
                if (($exception->errorInfo[1] ?? null) === 1062) {
                    $result['skipped'][] = $templateId;   // gerado em paralelo por outra requisição
                    continue;
                }
                throw $exception;
            } catch (\InvalidArgumentException | \DomainException $exception) {
                // ADR 0106: modelo com dado que a geração não aceita (ex.: dia 31 gravado fora do cadastro)
                // vai para 'failed' como os outros, sem derrubar a rodada nem deixar a transação aberta.
                $this->pdo->rollBack();
                $result['failed'][$templateId] = ['_form' => $exception->getMessage()];
            } catch (\Throwable $exception) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $exception;
            }
        }
        return $result;
    }

    /** Competências que a rotina diária gera em $today: o mês corrente e, a partir do dia 20, o seguinte. @return list<string> */
    public static function upcomingCompetences(\DateTimeImmutable $today): array
    {
        $competences = [$today->format('Y-m')];
        if ((int)$today->format('j') >= 20) {
            $competences[] = $today->modify('first day of next month')->format('Y-m');
        }
        return $competences;
    }

    /**
     * Ao gravar um lançamento fixo (teste do manual 8.3, 01/12/2026): gera na hora as mesmas competências da rotina diária
     * para o condomínio, sem esperar a madrugada. Assim a conta já aparece em Contas a pagar e no Meu Dia de quem cuida do
     * financeiro. Mesmas regras de generate() (sem duplicar, escopo e auditoria). Devolve quantos lançamentos nasceram.
     */
    public function generateUpcoming(User $user, int $condominiumId, ?\DateTimeImmutable $today = null): int
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $created = 0;
        foreach (self::upcomingCompetences($today) as $competence) {
            $created += count($this->generate($user, $competence, $condominiumId)['created']);
        }
        return $created;
    }

    /**
     * Rotina diária (ADR 0706): gera o mês de $today e, a partir do dia 20, também o seguinte, para todos os condomínios
     * ativos com lançamento fixo ativo. Sem duplicar (generate pula o que já existe).
     *
     * @return array{competences: list<string>, created: int, skipped: int, failed: int, condominiums: int}
     */
    public function generateScheduled(?\DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        return $this->generateFor(null, self::upcomingCompetences($today));
    }

    /**
     * Gera as competências pedidas nos condomínios ($condominiumIds; null = todos os ativos com lançamento fixo ativo), em
     * nome do responsável financeiro do prédio ou, sem ele, de quem cadastrou o modelo. Sem duplicar. O Meu Dia usa para
     * não depender da rotina da madrugada (ADR 0746): só chama quando falta conta de algum modelo (missing()).
     *
     * @param list<int>|null $condominiumIds
     * @param list<string> $competences
     * @return array{competences: list<string>, created: int, skipped: int, failed: int, condominiums: int}
     */
    public function generateFor(?array $condominiumIds, array $competences): array
    {
        $summary = ['competences' => $competences, 'created' => 0, 'skipped' => 0, 'failed' => 0, 'condominiums' => 0];
        if ($condominiumIds === []) {
            return $summary;
        }
        $only = $condominiumIds === null ? '' : ' AND c.id IN (' . implode(',', array_map('intval', $condominiumIds)) . ')';
        $rows = $this->pdo->query("SELECT c.id, c.finance_user_id, MIN(r.created_by) AS creator
            FROM erp_recurring_entries r JOIN condominiums c ON c.id = r.condominium_id AND c.status = 'active'
            WHERE r.deleted_at IS NULL AND r.status = 'active'{$only}
            GROUP BY c.id, c.finance_user_id ORDER BY c.id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $row) {
            $actor = null;
            foreach ([$row['finance_user_id'], $row['creator']] as $candidate) {
                $user = $candidate !== null ? (new User())->findById((int)$candidate) : null;
                if ($user !== null && (string)$user->status !== 'trash' && in_array((int)$row['id'], $this->scope->allowedIds($user), true)) {
                    $actor = $user;
                    break;
                }
            }
            if ($actor === null) {
                $summary['failed']++;
                continue;
            }
            $summary['condominiums']++;
            foreach ($competences as $competence) {
                $result = $this->generate($actor, $competence, (int)$row['id']);
                $summary['created'] += count($result['created']);
                $summary['skipped'] += count($result['skipped']);
                $summary['failed'] += count($result['failed']);
            }
        }
        return $summary;
    }

    /**
     * Modelos de despesa ativos dos condomínios, vigentes em cada competência, que ainda não têm a conta daquela
     * competência (ADR 0746). Cada linha traz o vencimento calculado como a geração calcularia.
     *
     * @param list<int> $condominiumIds
     * @param list<string> $competences
     * @return list<array{template: array<string, mixed>, competence: string, due_on: string}>
     */
    public function missing(array $condominiumIds, array $competences): array
    {
        $competences = array_values(array_filter($competences, [self::class, 'isCompetence']));
        if ($condominiumIds === [] || $competences === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $condominiumIds));
        $templates = $this->pdo->query("SELECT r.*, c.name AS condominium FROM erp_recurring_entries r JOIN condominiums c ON c.id = r.condominium_id
            WHERE r.deleted_at IS NULL AND r.status = 'active' AND r.nature = 'despesa' AND r.condominium_id IN ({$in})
            ORDER BY r.condominium_id, r.id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if ($templates === []) {
            return [];
        }
        $ids = implode(',', array_map(static fn (array $t): int => (int)$t['id'], $templates));
        $have = [];
        foreach ($this->pdo->query("SELECT recurring_entry_id, competence FROM erp_entries WHERE recurring_entry_id IN ({$ids})")->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $have[(int)$row['recurring_entry_id'] . '|' . $row['competence']] = true;
        }
        $out = [];
        foreach ($templates as $template) {
            foreach ($competences as $competence) {
                if (isset($have[(int)$template['id'] . '|' . $competence])
                    || !self::appliesTo($competence, (string)$template['starts_competence'], $template['ends_competence'])) {
                    continue;
                }
                try {
                    $due = $this->dueOnForTemplate($template, $competence);
                } catch (\InvalidArgumentException) {
                    continue;   // dia fora de 1 a 28: a geração também recusa (ADR 0106)
                }
                $out[] = ['template' => $template, 'competence' => $competence, 'due_on' => $due];
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $template */
    private function dueOnForTemplate(array $template, string $competence): string
    {
        $rule = $template['due_rule'] ?? null;
        $method = $template['payment_method'] ?? null;
        $holidays = [];
        if ($rule === 'business_day' || ($method !== null && $method !== '')) {
            $year = (int)substr($competence, 0, 4);
            try {
                $holidays = (new LocalHolidays($this->pdo, $this->scope))->datesForCondominium((int)$template['condominium_id'], $year, $year + 1);
            } catch (\Throwable) {
                $holidays = [];   // sem cidade/UF cadastrada: só os feriados nacionais
            }
        }
        return self::dueOnFor($competence, (int)$template['day_of_month'], is_string($rule) ? $rule : null, is_string($method) ? $method : null, $holidays,
            self::isSalary($template['description'] ?? null));
    }
}

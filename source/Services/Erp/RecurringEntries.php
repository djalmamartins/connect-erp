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
    public static function dueOnFor(string $competence, int $day, ?string $rule, ?string $method, array $holidays = []): string
    {
        if ($rule === 'business_day') {
            if (!self::isCompetence($competence) || $day < 1 || $day > 28) {
                throw new InvalidArgumentException('Competência ou dia útil inválido.');
            }
            return AccountabilityDeadline::businessDay($competence, $day, $holidays)->format('Y-m-d');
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
        $competences = self::upcomingCompetences($today);
        $summary = ['competences' => $competences, 'created' => 0, 'skipped' => 0, 'failed' => 0, 'condominiums' => 0];
        $rows = $this->pdo->query("SELECT c.id, c.finance_user_id, MIN(r.created_by) AS creator
            FROM erp_recurring_entries r JOIN condominiums c ON c.id = r.condominium_id AND c.status = 'active'
            WHERE r.deleted_at IS NULL AND r.status = 'active'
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
        return self::dueOnFor($competence, (int)$template['day_of_month'], is_string($rule) ? $rule : null, is_string($method) ? $method : null, $holidays);
    }
}

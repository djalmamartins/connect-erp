<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use PDO;
use Source\Core\Connect;
use Source\Services\Erp\Registry\Definitions;

/**
 * Contas fixas no checklist de chegada (ADR 0724): o item "Contas fixas do condomínio" mostra os lançamentos
 * fixos de despesa do prédio e as contas comuns de Minas Gerais que ainda faltam, cada uma com um link para o
 * cadastro de lançamento fixo já preenchido (descrição, dia, regra do dia, como paga e a conta do plano).
 * Nada é gravado aqui: o cadastro continua sendo o de Lançamentos fixos (RegistryService), com as mesmas
 * regras, permissões e auditoria. Depois de cadastradas, as contas chegam ao Meu Dia (ADR 0706).
 */
final class FixedBills
{
    /** Código do modelo do checklist (migration 20261129_2200). */
    public const ITEM_CODE = 'contas_fixas';

    /**
     * Contas comuns de um condomínio em Minas Gerais. match: palavras que, na descrição de um lançamento fixo,
     * indicam que a conta já está cadastrada. chart: código do plano padrão (migration 20261110_0709).
     *
     * @var array<string, array{label: string, description: string, day: int, due_rule: string, payment_method: string, amount_varies: bool, chart: string, match: list<string>}>
     */
    public const SUGGESTIONS = [
        'agua' => ['label' => 'Água e esgoto (Copasa)', 'description' => 'Água e esgoto (Copasa)', 'day' => 10, 'due_rule' => 'day',
            'payment_method' => 'debito_automatico', 'amount_varies' => true, 'chart' => '2.02', 'match' => ['copasa', 'água', 'agua', 'esgoto']],
        'energia' => ['label' => 'Energia elétrica (Cemig)', 'description' => 'Energia elétrica (Cemig)', 'day' => 10, 'due_rule' => 'day',
            'payment_method' => 'debito_automatico', 'amount_varies' => true, 'chart' => '2.03', 'match' => ['cemig', 'energia', 'luz']],
        'gas' => ['label' => 'Gás canalizado (Gasmig)', 'description' => 'Gás canalizado (Gasmig)', 'day' => 15, 'due_rule' => 'day',
            'payment_method' => 'boleto', 'amount_varies' => true, 'chart' => '2.99', 'match' => ['gasmig', 'gás', 'gas ']],
        'telefone' => ['label' => 'Telefone e internet', 'description' => 'Telefone e internet', 'day' => 10, 'due_rule' => 'day',
            'payment_method' => 'boleto', 'amount_varies' => false, 'chart' => '2.99', 'match' => ['telefone', 'internet', 'interfone']],
        'salarios' => ['label' => 'Salários (5º dia útil)', 'description' => 'Salários dos funcionários', 'day' => 5, 'due_rule' => 'business_day',
            'payment_method' => 'transferencia', 'amount_varies' => false, 'chart' => '2.01', 'match' => ['salário', 'salario', 'folha']],
        'fgts' => ['label' => 'FGTS (guia, dia 20)', 'description' => 'FGTS dos funcionários (guia)', 'day' => 20, 'due_rule' => 'day',
            'payment_method' => 'guia', 'amount_varies' => true, 'chart' => '2.01', 'match' => ['fgts']],
        'inss' => ['label' => 'INSS / DCTFWeb (guia, dia 20)', 'description' => 'INSS dos funcionários (DCTFWeb)', 'day' => 20, 'due_rule' => 'day',
            'payment_method' => 'guia', 'amount_varies' => true, 'chart' => '2.01', 'match' => ['inss', 'dctfweb', 'darf previdenci']],
    ];

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /**
     * Lançamentos fixos de despesa ativos do condomínio e as sugestões que ainda faltam.
     *
     * @return array{bills: list<array<string, mixed>>, finance_owner: ?string, missing: list<array{key: string, label: string}>, total_cents: int}
     */
    public function forCondominium(int $condominiumId): array
    {
        $stmt = $this->pdo->prepare("SELECT id, description, amount_cents, day_of_month, due_rule, payment_method, amount_varies
            FROM erp_recurring_entries
            WHERE condominium_id = :condo AND nature = 'despesa' AND status = 'active' AND deleted_at IS NULL
            ORDER BY day_of_month, description, id");
        $stmt->execute(['condo' => $condominiumId]);
        $bills = array_map(static fn(array $row): array => [
            'id' => (int)$row['id'],
            'description' => (string)$row['description'],
            'amount_cents' => (int)$row['amount_cents'],
            'day' => (int)$row['day_of_month'],
            'due_rule' => ($row['due_rule'] ?? null) === 'business_day' ? 'business_day' : 'day',
            'due_label' => self::dueLabel((int)$row['day_of_month'], $row['due_rule'] ?? null),
            'payment_method' => $row['payment_method'] !== null ? (string)$row['payment_method'] : null,
            'payment_label' => $row['payment_method'] !== null ? (Definitions::PAYMENT_METHODS[(string)$row['payment_method']] ?? null) : null,
            'amount_varies' => (int)$row['amount_varies'] === 1,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));

        $owner = $this->pdo->prepare("SELECT CONCAT_WS(' ', u.first_name, u.last_name) FROM condominiums c
            JOIN users u ON u.id = c.finance_user_id WHERE c.id = :condo");
        $owner->execute(['condo' => $condominiumId]);
        $ownerName = $owner->fetchColumn();

        return [
            'bills' => $bills,
            'finance_owner' => $ownerName !== false && trim((string)$ownerName) !== '' ? trim((string)$ownerName) : null,
            'missing' => self::missing(array_column($bills, 'description')),
            'total_cents' => array_sum(array_column($bills, 'amount_cents')),
        ];
    }

    /**
     * Sugestões que nenhuma descrição já cadastrada cobre (regra pura).
     *
     * @param list<string> $descriptions
     * @return list<array{key: string, label: string}>
     */
    public static function missing(array $descriptions): array
    {
        $haystack = ' ' . mb_strtolower(implode(' | ', $descriptions)) . ' ';
        $missing = [];
        foreach (self::SUGGESTIONS as $key => $suggestion) {
            $found = false;
            foreach ($suggestion['match'] as $word) {
                if (str_contains($haystack, $word)) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $missing[] = ['key' => $key, 'label' => $suggestion['label']];
            }
        }
        return $missing;
    }

    /** "Dia 10" ou "5º dia útil" (regra pura). */
    public static function dueLabel(int $day, ?string $rule): string
    {
        return $rule === 'business_day' ? "{$day}º dia útil" : "Dia {$day}";
    }

    /**
     * Valores para abrir o cadastro de lançamento fixo já preenchido. Sugestão desconhecida devolve só o
     * condomínio e a natureza. A conta do plano vem do plano do condomínio, senão do plano padrão.
     *
     * @return array<string, mixed>
     */
    public function prefill(int $condominiumId, ?string $key, string $competence): array
    {
        $values = ['status' => 'active', 'condominium_id' => $condominiumId, 'nature' => 'despesa', 'starts_competence' => $competence, 'due_rule' => 'day'];
        $suggestion = $key !== null ? (self::SUGGESTIONS[$key] ?? null) : null;
        if ($suggestion === null) {
            return $values;
        }
        $values += [
            'description' => $suggestion['description'],
            'day_of_month' => $suggestion['day'],
            'payment_method' => $suggestion['payment_method'],
            'amount_varies' => $suggestion['amount_varies'] ? 1 : 0,
        ];
        $values['due_rule'] = $suggestion['due_rule'];
        $chart = $this->chartAccount($condominiumId, $suggestion['chart']);
        if ($chart !== null) {
            $values['chart_account_id'] = $chart;
        }
        return $values;
    }

    private function chartAccount(int $condominiumId, string $code): ?int
    {
        $stmt = $this->pdo->prepare("SELECT id FROM erp_chart_accounts
            WHERE code = :code AND nature = 'despesa' AND kind = 'analitica' AND status = 'active' AND deleted_at IS NULL
              AND (condominium_id = :condo OR condominium_id IS NULL)
            ORDER BY condominium_id IS NULL, id LIMIT 1");
        $stmt->execute(['code' => $code, 'condo' => $condominiumId]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int)$id : null;
    }
}

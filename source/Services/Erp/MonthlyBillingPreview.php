<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;

/**
 * Prévia da cobrança do mês (CN-025, ADR 0786), somente leitura: quanto cada unidade vai pagar na competência, somando
 * tudo o que entra no boleto do mês, antes e depois de emitir. Pedido do Djalma em 06/12/2026 ("como vejo quanto uma
 * unidade vai pagar de condomínio no mês?"). Nada é gravado: só lê o que já existe.
 *
 * Três origens, uma linha (item) por cobrança da unidade:
 * - issued: contas a receber válidas (ativas, não excluídas) da competência com unidade. A coluna é o tipo da fatura
 *   (pela ligação invoice_item_id), o tipo do medidor (Água, Gás, Energia, pela leitura cobrada) ou, nas demais
 *   (cobrança extra, multa, acordo, receita avulsa), o nome da conta do plano;
 * - draft: itens das faturas EM PREPARAÇÃO da competência (ainda não viraram conta a receber), na coluna do tipo;
 * - reading: leituras da competência com valor e ainda não cobradas, na coluna Água, Gás ou Energia.
 *   O valor da leitura já é a tarifa fixa mais o consumo (MeterReadings::charge, ADR 0787). Relógio ativo sem leitura no
 *   mês entra só com a tarifa fixa (ADR 0802), o mesmo valor que o Faturar cobra.
 * Fatura emitida e leitura cobrada viram conta a receber, então cada valor entra uma vez só.
 *
 * Por unidade: valor de cada coluna, total, quanto já foi emitido, quanto ainda falta emitir, o total emitido no mês
 * anterior e a variação. Unidade ativa sem nada aparece com zero (esqueceram de cobrar?). Unidade inativa só aparece se
 * tiver cobrança. Só o rótulo da unidade, nenhum dado de morador. Um condomínio só, do escopo (fora = 404).
 */
final class MonthlyBillingPreview
{
    public const SOURCES = ['issued' => 'Emitida', 'draft' => 'Fatura em preparação', 'reading' => 'Leitura ainda não cobrada'];
    public const METERS = ['agua' => 'Água', 'gas' => 'Gás', 'energia' => 'Energia'];
    /** Variação (%) em relação ao mês anterior que a tela destaca. */
    public const ALERT_PERCENT = 20;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /** Competência válida (AAAA-MM) ou null. */
    public static function competence(mixed $value): ?string
    {
        return is_string($value) && RecurringEntries::isCompetence($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, ?int $condominiumId, mixed $competence): array
    {
        if ($condominiumId === null) {
            throw new InvalidArgumentException('Escolha o condomínio.');
        }
        $month = self::competence($competence);
        if ($month === null) {
            throw new InvalidArgumentException('Informe a competência (AAAA-MM).');
        }
        $this->scope->assertAccess($user, $condominiumId);   // 404 antes de consultar
        $previous = (new \DateTimeImmutable($month . '-01'))->modify('-1 month')->format('Y-m');

        $stmt = $this->pdo->prepare('SELECT id, label, status, deleted_at FROM erp_units WHERE condominium_id = ? ORDER BY label, id');
        $stmt->execute([$condominiumId]);
        $units = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $units[(int)$u['id']] = ['label' => (string)$u['label'], 'active' => $u['status'] === 'active' && $u['deleted_at'] === null];
        }

        $items = [];
        $stmt = $this->pdo->prepare("SELECT e.id, e.unit_id, e.amount_cents, e.description, e.due_on, e.paid_on, a.code, a.name AS account_name,
                t.name AS type_name, m.kind AS meter_kind
            FROM erp_entries e
            JOIN erp_chart_accounts a ON a.id = e.chart_account_id
            LEFT JOIN erp_invoice_items ii ON ii.id = e.invoice_item_id
            LEFT JOIN erp_invoices i ON i.id = ii.invoice_id
            LEFT JOIN erp_invoice_types t ON t.id = i.invoice_type_id
            LEFT JOIN erp_meter_readings r ON r.entry_id = e.id
            LEFT JOIN erp_meters m ON m.id = r.meter_id
            WHERE e.condominium_id = ? AND e.nature = 'receita' AND e.status = 'active' AND e.deleted_at IS NULL
              AND e.competence = ? AND e.unit_id IS NOT NULL
            ORDER BY e.id");
        $stmt->execute([$condominiumId, $month]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $items[] = ['unit_id' => (int)$r['unit_id'], 'source' => 'issued',
                'column' => self::column($r['type_name'], $r['meter_kind'], (string)$r['account_name']),
                'description' => (string)$r['description'], 'amount_cents' => (int)$r['amount_cents'], 'due_on' => $r['due_on'],
                'paid' => $r['paid_on'] !== null, 'entry_id' => (int)$r['id']];
        }

        $stmt = $this->pdo->prepare("SELECT ii.unit_id, ii.amount_cents, i.id AS invoice_id, i.due_on, t.name AS type_name
            FROM erp_invoice_items ii JOIN erp_invoices i ON i.id = ii.invoice_id JOIN erp_invoice_types t ON t.id = i.invoice_type_id
            WHERE i.condominium_id = ? AND i.competence = ? AND i.status = 'draft'
            ORDER BY i.id, ii.id");
        $stmt->execute([$condominiumId, $month]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $items[] = ['unit_id' => (int)$r['unit_id'], 'source' => 'draft', 'column' => (string)$r['type_name'],
                'description' => $r['type_name'] . ' ' . $month . ' (fatura ' . $r['invoice_id'] . ' em preparação)', 'amount_cents' => (int)$r['amount_cents'],
                'due_on' => $r['due_on'], 'paid' => false, 'entry_id' => null];
        }

        $stmt = $this->pdo->prepare("SELECT m.unit_id, m.kind, m.number, r.consumption, r.amount_cents
            FROM erp_meter_readings r JOIN erp_meters m ON m.id = r.meter_id
            WHERE r.condominium_id = ? AND r.competence = ? AND r.entry_id IS NULL AND r.amount_cents > 0 AND m.deleted_at IS NULL
            ORDER BY r.id");
        $stmt->execute([$condominiumId, $month]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $label = self::METERS[$r['kind']] ?? (string)$r['kind'];
            $items[] = ['unit_id' => (int)$r['unit_id'], 'source' => 'reading', 'column' => $label, 'kind' => (string)$r['kind'],
                'description' => sprintf('%s %s — relógio %s, consumo %s', $label, $month, $r['number'], number_format((float)$r['consumption'], 3, ',', '.')),
                'amount_cents' => (int)$r['amount_cents'], 'due_on' => null, 'paid' => false, 'entry_id' => null];
        }
        // ADR 0802: relógio ativo sem leitura no mês ainda paga a tarifa fixa (ADR 0787); o Faturar cobra este mesmo valor.
        foreach ((new MeterReadings($this->pdo, $this->scope))->fixedOnly($condominiumId, $month) as $m) {
            $label = self::METERS[$m['kind']] ?? $m['kind'];
            $items[] = ['unit_id' => $m['unit_id'], 'source' => 'reading', 'column' => $label, 'kind' => $m['kind'],
                'description' => sprintf('%s %s — relógio %s, sem leitura no mês: só a tarifa fixa', $label, $month, $m['number']),
                'amount_cents' => $m['amount_cents'], 'due_on' => null, 'paid' => false, 'entry_id' => null, 'fixed_only' => true];
        }

        $stmt = $this->pdo->prepare("SELECT unit_id, SUM(amount_cents) FROM erp_entries WHERE condominium_id = ? AND nature = 'receita'
            AND status = 'active' AND deleted_at IS NULL AND competence = ? AND unit_id IS NOT NULL GROUP BY unit_id");
        $stmt->execute([$condominiumId, $previous]);
        $before = array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));

        return ['condominium_id' => $condominiumId, 'competence' => $month, 'previous_competence' => $previous]
            + self::assemble($units, $items, $before);
    }

    /**
     * Leituras com valor e ainda não cobradas do condomínio, por competência e tipo (aviso da tela Faturas, ADR 0786):
     * a água/gás/energia não entra por fatura, vira conta a receber da unidade no Faturar da tela Leituras.
     *
     * @return list<array{competence:string, kind:string, label:string, units:int, amount_cents:int}>
     */
    public function unbilledReadings(User $user, int $condominiumId): array
    {
        if (!$this->scope->canAccess($user, $condominiumId)) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT r.competence, m.kind, COUNT(DISTINCT m.unit_id) AS units, SUM(r.amount_cents) AS cents
            FROM erp_meter_readings r JOIN erp_meters m ON m.id = r.meter_id
            WHERE r.condominium_id = ? AND r.entry_id IS NULL AND (r.amount_cents > 0 OR r.consumption > 0) AND m.deleted_at IS NULL
            GROUP BY r.competence, m.kind ORDER BY r.competence DESC, m.kind LIMIT 12");
        $stmt->execute([$condominiumId]);
        return array_map(static fn (array $r): array => ['competence' => (string)$r['competence'], 'kind' => (string)$r['kind'],
            'label' => self::METERS[$r['kind']] ?? (string)$r['kind'], 'units' => (int)$r['units'], 'amount_cents' => (int)$r['cents']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Coluna da cobrança (regra pura): o tipo da fatura, o medidor ou a conta do plano. */
    public static function column(?string $invoiceType, ?string $meterKind, string $account): string
    {
        if ($invoiceType !== null && $invoiceType !== '') {
            return $invoiceType;
        }
        if ($meterKind !== null && isset(self::METERS[$meterKind])) {
            return self::METERS[$meterKind];
        }
        return $account;
    }

    /**
     * Monta a prévia (regra pura, sem banco).
     *
     * @param array<int, array{label:string, active:bool}> $units
     * @param list<array{unit_id:int, source:string, column:string, description:string, amount_cents:int, due_on:?string, paid:bool, entry_id:?int}> $items
     * @param array<int, int> $before total emitido por unidade no mês anterior
     * @return array<string, mixed>
     */
    public static function assemble(array $units, array $items, array $before): array
    {
        $rows = [];
        foreach ($units as $id => $u) {
            if ($u['active']) {
                $rows[$id] = self::emptyRow($id, $u['label'], true);
            }
        }
        $columns = [];
        foreach ($items as $item) {
            $id = $item['unit_id'];
            $rows[$id] ??= self::emptyRow($id, $units[$id]['label'] ?? ('#' . $id), $units[$id]['active'] ?? false);
            $row = &$rows[$id];
            $row['cells'][$item['column']] = ($row['cells'][$item['column']] ?? 0) + $item['amount_cents'];
            $row['total_cents'] += $item['amount_cents'];
            $row[$item['source'] === 'issued' ? 'issued_cents' : 'pending_cents'] += $item['amount_cents'];
            $row['items'][] = $item;
            unset($row);
            $columns[$item['column']] = ($columns[$item['column']] ?? 0) + $item['amount_cents'];
        }
        uksort($columns, static function (string $a, string $b): int {
            $rank = static fn (string $c): int => in_array($c, self::METERS, true) ? 1 : 0;
            return [$rank($a), $a] <=> [$rank($b), $b];
        });
        $labels = array_column($rows, 'unit_label');
        $ids = array_keys($rows);
        array_multisort($labels, SORT_NATURAL | SORT_FLAG_CASE, $ids, SORT_NUMERIC, $rows);
        $summary = ['units' => 0, 'without_charge' => 0, 'with_pending' => 0, 'big_changes' => 0, 'duplicates' => 0,
            'total_cents' => 0, 'issued_cents' => 0, 'pending_cents' => 0, 'previous_total_cents' => array_sum($before)];
        foreach ($rows as &$row) {
            $row['previous_cents'] = $before[$row['unit_id']] ?? null;
            $row['variation_percent'] = $row['previous_cents'] !== null && $row['total_cents'] > 0
                ? BillingCheck::variation($row['previous_cents'], $row['total_cents']) : null;
            $row['big_change'] = $row['variation_percent'] !== null && abs($row['variation_percent']) > self::ALERT_PERCENT;
            $row['duplicates'] = self::duplicates($row['items']);
            $summary['duplicates'] += $row['duplicates'] !== [] ? 1 : 0;
            $summary['units']++;
            $summary['without_charge'] += $row['active'] && $row['total_cents'] === 0 ? 1 : 0;
            $summary['with_pending'] += $row['pending_cents'] > 0 ? 1 : 0;
            $summary['big_changes'] += $row['big_change'] ? 1 : 0;
            $summary['total_cents'] += $row['total_cents'];
            $summary['issued_cents'] += $row['issued_cents'];
            $summary['pending_cents'] += $row['pending_cents'];
        }
        unset($row);
        return ['columns' => array_map(static fn (string $name, int $cents): array => ['name' => $name, 'total_cents' => $cents], array_keys($columns), $columns),
            'summary' => $summary, 'units' => array_values($rows)];
    }

    /**
     * Possível cobrança em dobro na unidade (pedido do Djalma, 06/12/2026): duas cobranças na mesma coluna com o mesmo
     * valor (a mesma fatura emitida e ainda em preparação, a mesma cota lançada duas vezes) e duas contas de água, gás ou
     * energia no mês (um relógio ativo por unidade e tipo, ADR 0792). É só um aviso: quem confere decide.
     *
     * @param list<array{column:string, amount_cents:int}> $items
     * @return list<string> colunas repetidas
     */
    public static function duplicates(array $items): array
    {
        $seen = [];
        $dup = [];
        $meters = [];
        foreach ($items as $item) {
            if (in_array($item['column'], self::METERS, true)) {
                // ADR 0792: um relógio ativo por unidade e tipo; duas águas no mês é cobrança em dobro.
                $meters[$item['column']] = ($meters[$item['column']] ?? 0) + 1;
                if ($meters[$item['column']] > 1) {
                    $dup[$item['column']] = true;
                }
                continue;
            }
            if ($item['amount_cents'] === 0) {
                continue;
            }
            $key = $item['column'] . "\0" . $item['amount_cents'];
            if (isset($seen[$key])) {
                $dup[$item['column']] = true;
            }
            $seen[$key] = true;
        }
        return array_keys($dup);
    }

    /** @return array<string, mixed> */
    private static function emptyRow(int $id, string $label, bool $active): array
    {
        return ['unit_id' => $id, 'unit_label' => $label, 'active' => $active, 'cells' => [], 'total_cents' => 0, 'issued_cents' => 0,
            'pending_cents' => 0, 'items' => []];
    }
}

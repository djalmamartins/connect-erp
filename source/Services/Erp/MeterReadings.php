<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;
use Source\Support\Audit;

/**
 * Leituras e consumo (AP-042, ADR 0045).
 *
 * - record(): leitura do relógio na competência. Consumo = leitura − leitura anterior (a da competência
 *   anterior mais recente ou a leitura inicial do relógio). Leitura menor que a anterior é recusada
 *   (troca de relógio = relógio novo). Valor pelas faixas progressivas do tipo vigentes na data da
 *   leitura: as do condomínio, se houver, senão as do padrão da Connect. Sem tarifa, valor zero.
 *   Lançar de novo a mesma competência corrige, se ela não foi cobrada e não há leitura posterior.
 *   Competência fechada (ADR 0031) recusa a leitura (ADR 0104).
 * - bill(): gera uma conta a receber por leitura com valor, ainda não cobrada, da competência e do
 *   tipo, pelo RegistryService (mesmas regras dos lançamentos, inclusive a trava do fechamento).
 *   Tudo ou nada; entry_id único barra cobrar duas vezes.
 * - Escopo por condomínio (ADR-002): fora do escopo = RegistryNotFound (404). Tudo auditado.
 */
final class MeterReadings
{
    /** Diferença entre o fim de uma faixa e o começo da seguinte tratada como continuação (10 → 10,001 ou 10,01). */
    public const BAND_STEP = 0.01;
    /** Observação da leitura gravada no Faturar para o relógio sem leitura no mês, só com a tarifa fixa (ADR 0803). */
    public const FIXED_ONLY_NOTE = 'Sem leitura no mês: só a tarifa fixa';
    private PDO $pdo;
    private CondominiumScope $scope;
    private RegistryService $registry;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->registry = new RegistryService($this->pdo, $this->scope);
    }

    /**
     * Valor do consumo pelas faixas progressivas (regra pura): cada faixa cobra a parte do consumo
     * que cai entre "de" e "até" (vazio = sem limite), pelo preço dela. Arredonda no fim. A faixa que começa até
     * BAND_STEP depois do fim da anterior (10,001 ou 10,01 depois de 10) continua a anterior (ADR 0642).
     *
     * @param list<array{from_amount:float|string, to_amount:float|string|null, price_cents:int|string}> $bands
     */
    public static function charge(float $consumption, array $bands): int
    {
        // Tarifa fixa (ADR 0787): cobrada todo mês, mesmo com consumo zero; as faixas somam por cima (modelo da Copasa).
        $fixed = 0;
        foreach ($bands as $i => $band) {
            if (($band['band'] ?? null) === self::FIXED_BAND) {
                $fixed += (int)$band['price_cents'];
                unset($bands[$i]);
            }
        }
        if ($consumption <= 0 || $bands === []) {
            return $fixed;
        }
        usort($bands, static fn (array $a, array $b): int => (float)$a['from_amount'] <=> (float)$b['from_amount']);
        $total = 0.0;
        $previous = null;
        foreach ($bands as $band) {
            $from = (float)$band['from_amount'];
            // Faixa cadastrada como "0 a 10 / 10,001 a 20" (ou 10,01): continua a anterior, sem buraco (ADR 0642).
            if ($previous !== null && $from > $previous && $from - $previous <= self::BAND_STEP + 1e-9) {
                $from = $previous;
            }
            $to = $band['to_amount'] === null || $band['to_amount'] === '' ? INF : (float)$band['to_amount'];
            $previous = $to;
            $portion = max(0.0, min($consumption, $to) - $from);
            $total += $portion * (int)$band['price_cents'];
        }
        return $fixed + (int)round($total);
    }

    /** Faixa pronta escolhida em Tarifas (ADR 0787): rótulo, De e Até; 'fixa' e 'outra' sem De/Até. */
    public const FIXED_BAND = 'fixa';

    /** @return array<string, array{0:string, 1:?float, 2:?float}> */
    public static function bandPresets(): array
    {
        $out = [self::FIXED_BAND => ['Tarifa fixa (cobrança mínima do mês)', null, null]];
        foreach ([[0, 5], [5, 10], [10, 15], [15, 20], [20, 30], [30, 40], [40, 50], [50, 60], [60, 70], [70, 80], [80, 90], [90, 100]] as [$from, $to]) {
            $out[$from . '-' . $to] = [$from . ' a ' . $to, (float)$from, (float)$to];
        }
        $out['100+'] = ['Acima de 100', 100.0, null];
        $out['outra'] = ['Outra faixa (informe De e Até)', null, null];
        return $out;
    }

    /**
     * Campos que a faixa pronta preenche (regra pura, ADR 0787): De e Até da faixa, o nome (se vazio) e, na tarifa fixa,
     * De 0 e Até vazio (não é faixa de consumo). 'outra' ou vazio: nada muda, valem o De e o Até digitados.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function applyBand(array $input): array
    {
        $band = is_string($input['band'] ?? null) ? $input['band'] : '';
        $presets = self::bandPresets();
        if (!isset($presets[$band]) || $band === 'outra') {
            if (($input['from_amount'] ?? '') === '' || ($input['from_amount'] ?? null) === null) {
                $input['from_amount'] = '0';
            }
            if (trim((string)($input['name'] ?? '')) === '') {
                $input['name'] = 'Faixa';
            }
            return $input;
        }
        [$label, $from, $to] = $presets[$band];
        $input['from_amount'] = $from === null ? '0' : number_format($from, 3, ',', '');
        $input['to_amount'] = $to === null ? null : number_format($to, 3, ',', '');
        if (trim((string)($input['name'] ?? '')) === '') {
            $input['name'] = $band === self::FIXED_BAND ? 'Tarifa fixa' : 'Faixa ' . $label;
        }
        return $input;
    }

    /** Unidade de medida do consumo (regra pura): energia em kWh, água e gás em m³ (ADR 0104). */
    public static function unitOf(string $kind): string
    {
        return $kind === 'energia' ? 'kWh' : 'm³';
    }

    /** Leitura decimal ("123,456" ou 123.456) com até 3 casas, ou null se inválida. */
    public static function parseReading(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return $value >= 0 && $value < 1e9 ? round((float)$value, 3) : null;
        }
        if (!is_string($value) || !preg_match('/^\d{1,9}([.,]\d{1,3})?$/', trim($value))) {
            return null;
        }
        return round((float)str_replace(',', '.', trim($value)), 3);
    }

    public function record(User $user, array $input): array
    {
        $meter = $this->meter($user, (int)filter_var($input['meter_id'] ?? 0, FILTER_VALIDATE_INT));
        $competence = is_string($input['competence'] ?? null) ? $input['competence'] : '';
        if (!RecurringEntries::isCompetence($competence)) {
            throw new InvalidArgumentException('Competência inválida. Use AAAA-MM.');
        }
        $readOn = is_string($input['read_on'] ?? null) && $input['read_on'] !== '' ? $input['read_on'] : date('Y-m-d');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $readOn);
        if ($date === false || $date->format('Y-m-d') !== $readOn || $readOn > date('Y-m-d')) {
            throw new InvalidArgumentException('Data da leitura inválida (AAAA-MM-DD, até hoje).');
        }
        $reading = self::parseReading($input['reading'] ?? null);
        if ($reading === null) {
            throw new InvalidArgumentException('Leitura inválida (número com até 3 casas decimais).');
        }

        // Dentro da importação (ADR 0058) a transação é da importação inteira: tudo ou nada.
        $own = !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->pdo->prepare('SELECT id FROM erp_meters WHERE id = :id FOR UPDATE')->execute(['id' => $meter['id']]);
            // ADR 0104: competência fechada não recebe leitura, como na importação. Dentro da transação a
            // leitura do fechamento é travada (ADR 0100), e a importação revalida aqui na gravação.
            if ($this->registry->isClosed((int)$meter['condominium_id'], $competence)) {
                throw new DomainException("A competência {$competence} está fechada. Reabra o mês para lançar a leitura.");
            }
            $existing = $this->pdo->prepare('SELECT * FROM erp_meter_readings WHERE meter_id = :m AND competence = :c');
            $existing->execute(['m' => $meter['id'], 'c' => $competence]);
            $before = $existing->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($before !== null && $before['entry_id'] !== null && ($before['notes'] ?? null) === self::FIXED_ONLY_NOTE) {
                throw new DomainException("{$competence} já foi cobrado só com a tarifa fixa, porque não tinha leitura. Lance a leitura no mês seguinte: o consumo entra nela.");
            }
            if ($before !== null && $before['entry_id'] !== null) {
                throw new DomainException("A leitura de {$competence} já foi cobrada e não pode mudar.");
            }
            $later = $this->pdo->prepare('SELECT 1 FROM erp_meter_readings WHERE meter_id = :m AND competence > :c LIMIT 1');
            $later->execute(['m' => $meter['id'], 'c' => $competence]);
            if ($later->fetchColumn()) {
                throw new DomainException('Há leitura de competência posterior. Corrija a partir da mais recente.');
            }
            $prev = $this->pdo->prepare('SELECT reading FROM erp_meter_readings WHERE meter_id = :m AND competence < :c ORDER BY competence DESC LIMIT 1');
            $prev->execute(['m' => $meter['id'], 'c' => $competence]);
            $previousValue = $prev->fetchColumn();
            $previous = $previousValue !== false ? (float)$previousValue : (float)($meter['initial_reading'] ?? 0);
            if ($reading < $previous) {
                throw new InvalidArgumentException(sprintf('Leitura menor que a anterior (%s). Se o relógio foi trocado, cadastre o relógio novo.', number_format($previous, 3, ',', '.')));
            }
            $consumption = round($reading - $previous, 3);
            [$bands, $validFrom] = $this->bands((int)$meter['condominium_id'], (string)$meter['kind'], $readOn);
            $amount = self::charge($consumption, $bands);
            $values = ['c' => $meter['condominium_id'], 'm' => $meter['id'], 'comp' => $competence, 'd' => $readOn, 'p' => number_format($previous, 3, '.', ''),
                'r' => number_format($reading, 3, '.', ''), 'q' => number_format($consumption, 3, '.', ''), 'a' => $amount, 'v' => $validFrom, 'u' => (int)$user->id];
            $this->pdo->prepare('INSERT INTO erp_meter_readings (condominium_id, meter_id, competence, read_on, previous_reading, reading, consumption, amount_cents, tariff_valid_from, created_by, updated_by)
                VALUES (:c, :m, :comp, :d, :p, :r, :q, :a, :v, :u, :u2)
                ON DUPLICATE KEY UPDATE read_on = VALUES(read_on), previous_reading = VALUES(previous_reading), reading = VALUES(reading),
                    consumption = VALUES(consumption), amount_cents = VALUES(amount_cents), tariff_valid_from = VALUES(tariff_valid_from), updated_by = VALUES(updated_by)')
                ->execute($values + ['u2' => (int)$user->id]);
            $existing->execute(['m' => $meter['id'], 'c' => $competence]);
            $after = $existing->fetch(PDO::FETCH_ASSOC);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record($before === null ? 'create' : 'update', 'erp_meter_readings', (int)$after['id'],
            $before === null ? null : ['reading' => $before['reading'], 'amount_cents' => (int)$before['amount_cents']],
            ['reading' => $after['reading'], 'consumption' => $after['consumption'], 'amount_cents' => (int)$after['amount_cents']]);
        return $this->present($after + ['kind' => $meter['kind'], 'number' => $meter['number'], 'unit_id' => $meter['unit_id'], 'unit_label' => $meter['unit_label']]);
    }

    /** @return array{data:list<array>, total:int, totals:array{consumption:float, amount_cents:int}} */
    public function list(User $user, ?int $condominiumId = null, array $filters = []): array
    {
        $ids = array_map('intval', $this->scope->allowedIds($user));
        if ($condominiumId !== null) {
            $ids = in_array($condominiumId, $ids, true) ? [$condominiumId] : [];
        }
        $empty = ['data' => [], 'total' => 0, 'totals' => ['consumption' => 0.0, 'amount_cents' => 0]];
        if ($ids === []) {
            return $empty;
        }
        $where = 'r.condominium_id IN (' . implode(',', $ids) . ')';
        $params = [];
        if (is_string($filters['competence'] ?? null) && RecurringEntries::isCompetence($filters['competence'])) {
            $where .= ' AND r.competence = :c';
            $params['c'] = $filters['competence'];
        }
        if (in_array($filters['kind'] ?? null, ['agua', 'gas', 'energia'], true)) {
            $where .= ' AND m.kind = :k';
            $params['k'] = $filters['kind'];
        }
        $stmt = $this->pdo->prepare("SELECT r.*, m.kind, m.number, m.unit_id, u.label AS unit_label FROM erp_meter_readings r
            JOIN erp_meters m ON m.id = r.meter_id JOIN erp_units u ON u.id = m.unit_id
            WHERE {$where} ORDER BY r.competence DESC, u.label, m.kind LIMIT 500");
        $stmt->execute($params);
        $rows = array_map(fn (array $r): array => $this->present($r), $stmt->fetchAll(PDO::FETCH_ASSOC));
        return ['data' => $rows, 'total' => count($rows), 'totals' => [
            'consumption' => round(array_sum(array_column($rows, 'consumption')), 3),
            'amount_cents' => array_sum(array_column($rows, 'amount_cents')),
        ]];
    }

    /**
     * Cobra o consumo da competência: uma conta a receber por leitura com valor e ainda não cobrada.
     *
     * ADR 0787 (pedido do Djalma em 06/12/2026, "um boleto só"):
     * - bundle_invoice_type_id: a conta da leitura vai junto no boleto da fatura desse tipo, da mesma unidade e
     *   competência (boleto único, ADR 0331), com o vencimento da fatura quando o vencimento vem vazio. Vazio = o tipo da
     *   fatura da competência (em preparação ou emitida; a mensal primeiro); 0 = boleto separado.
     * - split_total_cents (gás, ou água sem tarifa): divide a conta do prédio pelo consumo de cada unidade (centavo pelo
     *   maior resto, fecha no total) e grava esse valor nas leituras ainda não cobradas, no lugar do valor da tarifa.
     *
     * - ADR 0803 (Djalma, 07/12/2026: "a tarifa fixa mais o valor do consumo"): sem split_total_cents, o relógio ativo sem
     *   leitura no mês recebe uma leitura igual à anterior (consumo zero) com o valor da tarifa fixa, e é cobrado junto.
     *
     * @return array{competence:string, kind:string, created:list<int>, skipped:int, fixed_only:int, bundle_invoice_type_id:?int}
     */
    public function bill(User $user, array $input): array
    {
        $condominium = (int)filter_var($input['condominium_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($condominium <= 0 || !$this->scope->canAccess($user, $condominium)) {
            throw new RegistryNotFound();
        }
        $competence = is_string($input['competence'] ?? null) ? $input['competence'] : '';
        $kind = in_array($input['kind'] ?? null, ['agua', 'gas', 'energia'], true) ? $input['kind'] : null;
        $dueOn = is_string($input['due_on'] ?? null) ? $input['due_on'] : '';
        $account = (int)filter_var($input['chart_account_id'] ?? 0, FILTER_VALIDATE_INT);
        if (!RecurringEntries::isCompetence($competence) || $kind === null) {
            throw new InvalidArgumentException('Informe a competência (AAAA-MM) e o tipo (agua, gas ou energia).');
        }
        $split = self::moneyCents($input['split_total_cents'] ?? null);
        if ($split === false) {
            throw new InvalidArgumentException('Valor da conta do prédio inválido.');
        }
        [$bundle, $bundleDue] = $this->bundleTarget($condominium, $competence, $input['bundle_invoice_type_id'] ?? null);
        if ($dueOn === '' && $bundleDue !== null) {
            $dueOn = $bundleDue;
        }
        $labels = ['agua' => 'Água', 'gas' => 'Gás', 'energia' => 'Energia'];
        $result = ['competence' => $competence, 'kind' => $kind, 'created' => [], 'skipped' => 0, 'fixed_only' => 0, 'bundle_invoice_type_id' => $bundle];

        $this->pdo->beginTransaction();
        try {
            if ($split === null) {
                // ADR 0803: relógio ativo sem leitura no mês ainda paga a tarifa fixa (mínimo da Copasa, ADR 0787). Grava a
                // leitura do mês igual à anterior (consumo zero, valor = tarifa fixa), que segue o mesmo caminho das outras:
                // uma conta por leitura, entry_id único, e o consumo não lido entra na leitura seguinte.
                $result['fixed_only'] = $this->recordFixedOnly($user, $condominium, $competence, $this->fixedOnly($condominium, $competence, $kind));
            }
            $stmt = $this->pdo->prepare("SELECT r.*, m.unit_id, m.number, m.status AS meter_status, u.label AS unit_label FROM erp_meter_readings r
                JOIN erp_meters m ON m.id = r.meter_id JOIN erp_units u ON u.id = m.unit_id
                WHERE r.condominium_id = :c AND r.competence = :comp AND m.kind = :k AND m.deleted_at IS NULL ORDER BY u.label, r.id FOR UPDATE");
            $stmt->execute(['c' => $condominium, 'comp' => $competence, 'k' => $kind]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $twice = self::doubleReadings($rows);
            if ($twice !== []) {
                throw new DomainException('Não dá para cobrar duas vezes: ' . implode('; ', $twice) . '. Exclua o relógio cadastrado errado em Relógios e fature de novo.');
            }
            if ($split !== null) {
                $shares = self::splitByConsumption($split, array_column(array_filter($rows, static fn (array $r): bool => $r['entry_id'] === null), 'consumption', 'id'));
                $update = $this->pdo->prepare('UPDATE erp_meter_readings SET amount_cents = :a, updated_by = :u WHERE id = :id AND entry_id IS NULL');
                foreach ($rows as &$row) {
                    if ($row['entry_id'] === null) {
                        $row['amount_cents'] = $shares[(int)$row['id']] ?? 0;
                        $update->execute(['a' => $row['amount_cents'], 'u' => (int)$user->id, 'id' => (int)$row['id']]);
                    }
                }
                unset($row);
            }
            $link = $this->pdo->prepare('UPDATE erp_meter_readings SET entry_id = :e, own_boleto = :o WHERE id = :id AND entry_id IS NULL');
            $own = in_array($input['bundle_invoice_type_id'] ?? null, [0, '0'], true) ? 1 : 0;   // "Boleto separado" (ADR 0792)
            $mark = $this->pdo->prepare('UPDATE erp_entries SET bundle_invoice_type_id = :t WHERE id = :id');
            foreach ($rows as $row) {
                if ($row['entry_id'] !== null || (int)$row['amount_cents'] <= 0) {
                    $result['skipped']++;
                    continue;
                }
                $entry = $this->registry->save($user, 'entries', [
                    'condominium_id' => $condominium, 'nature' => 'receita', 'chart_account_id' => $account,
                    'description' => mb_substr(sprintf('%s %s — %s (%s %s)', $labels[$kind], $competence, $row['unit_label'], number_format((float)$row['consumption'], 3, ',', '.'), self::unitOf($kind)), 0, 160),
                    'amount_cents' => number_format(((int)$row['amount_cents']) / 100, 2, ',', ''),
                    'competence' => $competence, 'due_on' => $dueOn, 'unit_id' => $row['unit_id'], 'document_number' => 'LEI-' . $row['id'],
                ]);
                $link->execute(['e' => $entry['id'], 'o' => $own, 'id' => $row['id']]);
                if ($bundle !== null) {
                    $mark->execute(['t' => $bundle, 'id' => (int)$entry['id']]);   // vai no boleto da fatura (ADR 0331/0787)
                }
                $result['created'][] = (int)$entry['id'];
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($error instanceof PDOException && ($error->errorInfo[1] ?? null) === 1062) {
                throw new DomainException('Esta competência já foi cobrada em paralelo. Atualize a lista.');
            }
            throw $error;
        }
        Audit::record('create', 'erp_meter_readings', null, null, ['billed' => count($result['created']), 'fixed_only' => $result['fixed_only'], 'competence' => $competence, 'kind' => $kind,
            'condominium_id' => $condominium, 'bundle_invoice_type_id' => $bundle, 'split_total_cents' => $split]);
        return $result;
    }

    /**
     * Relógios ativos sem leitura na competência que pagam a tarifa fixa (ADR 0803): a tarifa fixa (ADR 0787) é cobrada
     * todo mês, mesmo sem consumo, e a unidade que ficou sem leitura não pode sair sem ela. Fica de fora a unidade inativa,
     * o relógio instalado depois do mês, a unidade que já tem leitura do mesmo tipo no mês (inclusive em relógio trocado,
     * para não cobrar a fixa duas vezes) e o tipo sem tarifa fixa vigente. Só lê.
     *
     * @return list<array{meter_id:int, unit_id:int, unit_label:string, kind:string, number:string, previous:float, read_on:string, amount_cents:int, tariff_valid_from:?string}>
     */
    public function fixedOnly(int $condominiumId, string $competence, ?string $kind = null): array
    {
        if (!RecurringEntries::isCompetence($competence)) {
            return [];
        }
        $last = (new \DateTimeImmutable($competence . '-01'))->modify('last day of this month')->format('Y-m-d');
        $readOn = min($last, date('Y-m-d'));
        $stmt = $this->pdo->prepare("SELECT m.id, m.unit_id, m.kind, m.number, m.initial_reading, u.label AS unit_label,
                (SELECT p.reading FROM erp_meter_readings p WHERE p.meter_id = m.id AND p.competence < :c1 ORDER BY p.competence DESC LIMIT 1) AS last_reading
            FROM erp_meters m JOIN erp_units u ON u.id = m.unit_id
            WHERE m.condominium_id = :c AND m.status = 'active' AND m.deleted_at IS NULL AND u.status = 'active' AND u.deleted_at IS NULL
              AND (:k1 IS NULL OR m.kind = :k2) AND (m.installed_on IS NULL OR m.installed_on <= :last)
              AND NOT EXISTS (SELECT 1 FROM erp_meter_readings r JOIN erp_meters o ON o.id = r.meter_id
                  WHERE o.unit_id = m.unit_id AND o.kind = m.kind AND o.deleted_at IS NULL AND r.competence = :c2)
            ORDER BY u.label, m.kind, m.id");
        $stmt->execute(['c' => $condominiumId, 'c1' => $competence, 'c2' => $competence, 'k1' => $kind, 'k2' => $kind, 'last' => $last]);
        $tariffs = [];
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $tariffs[$m['kind']] ??= $this->bands($condominiumId, (string)$m['kind'], $readOn);
            [$bands, $validFrom] = $tariffs[$m['kind']];
            $amount = self::charge(0.0, $bands);   // consumo zero = só a tarifa fixa
            if ($amount <= 0) {
                continue;
            }
            $out[] = ['meter_id' => (int)$m['id'], 'unit_id' => (int)$m['unit_id'], 'unit_label' => (string)$m['unit_label'], 'kind' => (string)$m['kind'],
                'number' => (string)$m['number'], 'previous' => (float)($m['last_reading'] ?? $m['initial_reading'] ?? 0), 'read_on' => $readOn,
                'amount_cents' => $amount, 'tariff_valid_from' => $validFrom];
        }
        return $out;
    }

    /**
     * Grava a leitura só com a tarifa fixa (ADR 0803), dentro da transação do Faturar: leitura = anterior, consumo zero.
     *
     * @param list<array{meter_id:int, previous:float, read_on:string, amount_cents:int, tariff_valid_from:?string}> $meters
     */
    private function recordFixedOnly(User $user, int $condominiumId, string $competence, array $meters): int
    {
        $insert = $this->pdo->prepare('INSERT INTO erp_meter_readings (condominium_id, meter_id, competence, read_on, previous_reading, reading, consumption,
                amount_cents, tariff_valid_from, notes, created_by, updated_by)
            VALUES (:c, :m, :comp, :d, :p, :r, 0, :a, :v, :n, :u, :u2)');
        foreach ($meters as $m) {
            $value = number_format($m['previous'], 3, '.', '');
            $insert->execute(['c' => $condominiumId, 'm' => $m['meter_id'], 'comp' => $competence, 'd' => $m['read_on'], 'p' => $value, 'r' => $value,
                'a' => $m['amount_cents'], 'v' => $m['tariff_valid_from'], 'n' => self::FIXED_ONLY_NOTE, 'u' => (int)$user->id, 'u2' => (int)$user->id]);
        }
        return count($meters);
    }

    /**
     * Divide a conta do prédio pelo consumo (regra pura, ADR 0787): cada leitura paga total × consumo ÷ soma dos consumos,
     * com o centavo que sobra para as maiores sobras (Invoices::apportion). Consumo zero paga zero.
     *
     * @param array<int, float|string> $consumptions id da leitura => consumo
     * @return array<int, int>
     */
    public static function splitByConsumption(int $totalCents, array $consumptions): array
    {
        $positive = array_filter(array_map('floatval', $consumptions), static fn (float $c): bool => $c > 0);
        if ($positive === []) {
            throw new InvalidArgumentException('Nenhuma leitura com consumo para dividir a conta.');
        }
        return Invoices::apportion($totalCents, $positive) + array_map(static fn (): int => 0, array_diff_key($consumptions, $positive));
    }

    /** "1.234,56", "1234.56" ou centavos inteiros → centavos; null vazio; false inválido. */
    private static function moneyCents(mixed $value): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value > 0 ? $value : false;
        }
        if (!is_string($value) || !preg_match('/^\d{1,3}(\.?\d{3})*(,\d{1,2})?$|^\d+(\.\d{1,2})?$/', trim($value))) {
            return false;
        }
        $text = trim($value);
        $cents = str_contains($text, ',') ? (int)round((float)str_replace(['.', ','], ['', '.'], $text) * 100) : (int)round((float)$text * 100);
        return $cents > 0 ? $cents : false;
    }

    /**
     * Tipo da fatura em que a conta da leitura entra (ADR 0787) e o vencimento dela: o pedido (0 = boleto separado) ou,
     * vazio, a fatura não cancelada da competência (a de tipo mensal primeiro).
     *
     * @return array{0: ?int, 1: ?string}
     */
    /**
     * Unidades com duas leituras do mesmo tipo no mês em relógios ATIVOS (ADR 0792, Djalma: "não pode cobrar dobrado").
     * Troca de relógio no mês continua valendo: o relógio antigo fica inativo e só o novo conta.
     *
     * @param list<array{unit_id:int|string, unit_label:string, number:string, meter_status?:?string, entry_id:mixed}> $rows
     * @return list<string> "Apto 101 tem 2 leituras (relógios A e B)"
     */
    public static function doubleReadings(array $rows): array
    {
        $byUnit = [];
        foreach ($rows as $row) {
            if (($row['meter_status'] ?? 'active') !== 'active') {
                continue;
            }
            $byUnit[(int)$row['unit_id']][] = $row;
        }
        $out = [];
        foreach ($byUnit as $list) {
            if (count($list) > 1) {
                $out[] = sprintf('%s tem %d leituras no mês (relógios %s)', $list[0]['unit_label'], count($list), implode(' e ', array_column($list, 'number')));
            }
        }
        return $out;
    }

    private function bundleTarget(int $condominium, string $competence, mixed $requested): array
    {
        if ($requested === 0 || $requested === '0') {
            return [null, null];
        }
        $type = $requested === null || $requested === '' ? null : filter_var($requested, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($type === false) {
            throw new InvalidArgumentException('Fatura do boleto inválida.');
        }
        $stmt = $this->pdo->prepare("SELECT i.invoice_type_id, i.due_on FROM erp_invoices i JOIN erp_invoice_types t ON t.id = i.invoice_type_id
            WHERE i.condominium_id = :c AND i.competence = :m AND i.status <> 'cancelled' AND (:t1 IS NULL OR i.invoice_type_id = :t2)
            ORDER BY t.recurrence = 'mensal' DESC, i.id LIMIT 1");
        $stmt->execute(['c' => $condominium, 'm' => $competence, 't1' => $type, 't2' => $type]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($row)) {
            return [(int)$row['invoice_type_id'], (string)$row['due_on']];
        }
        if ($type !== null) {
            throw new InvalidArgumentException('Não há fatura deste tipo na competência. Prepare a fatura antes ou escolha "Boleto separado".');
        }
        return [null, null];
    }

    /** @return array{0: list<array>, 1: ?string} faixas vigentes e a data de vigência usada */
    private function bands(int $condominiumId, string $kind, string $readOn): array
    {
        foreach ([$condominiumId, null] as $owner) {
            $stmt = $this->pdo->prepare("SELECT MAX(valid_from) FROM erp_tariffs WHERE kind = :k AND condominium_id <=> :c AND valid_from <= :d
                AND status = 'active' AND deleted_at IS NULL");
            $stmt->execute(['k' => $kind, 'c' => $owner, 'd' => $readOn]);
            $validFrom = $stmt->fetchColumn();
            if ($validFrom) {
                $rows = $this->pdo->prepare("SELECT band, from_amount, to_amount, price_cents FROM erp_tariffs WHERE kind = :k AND condominium_id <=> :c
                    AND valid_from = :v AND status = 'active' AND deleted_at IS NULL");
                $rows->execute(['k' => $kind, 'c' => $owner, 'v' => $validFrom]);
                return [$rows->fetchAll(PDO::FETCH_ASSOC), (string)$validFrom];
            }
        }
        return [[], null];
    }

    private function meter(User $user, int $meterId): array
    {
        $stmt = $this->pdo->prepare("SELECT m.*, u.label AS unit_label FROM erp_meters m JOIN erp_units u ON u.id = m.unit_id
            WHERE m.id = :id AND m.deleted_at IS NULL AND m.status = 'active'");
        $stmt->execute(['id' => $meterId]);
        $meter = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($meter) || !$this->scope->canAccess($user, (int)$meter['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $meter;
    }

    private function present(array $row): array
    {
        return [
            'id' => (int)$row['id'], 'condominium_id' => (int)$row['condominium_id'], 'meter_id' => (int)$row['meter_id'],
            'kind' => (string)$row['kind'], 'meter_number' => (string)$row['number'],
            'unit_id' => (int)$row['unit_id'], 'unit_label' => (string)$row['unit_label'],
            'competence' => (string)$row['competence'], 'read_on' => (string)$row['read_on'],
            'previous_reading' => (float)$row['previous_reading'], 'reading' => (float)$row['reading'], 'consumption' => (float)$row['consumption'],
            'amount_cents' => (int)$row['amount_cents'], 'tariff_valid_from' => $row['tariff_valid_from'],
            'entry_id' => $row['entry_id'] !== null ? (int)$row['entry_id'] : null, 'billed' => $row['entry_id'] !== null,
            // App Leituras (ADR 0695): de onde veio e se tem a foto do relógio.
            'source' => (string)($row['source'] ?? 'erp'), 'has_photo' => ($row['photo_path'] ?? null) !== null,
        ];
    }
}

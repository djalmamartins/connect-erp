<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\Audit;

/**
 * Situação fiscal do condomínio e a conta dos 80% (ADR 0764).
 *
 * LC 214/2025, art. 26: o condomínio edilício não é contribuinte do IBS e da CBS. Muda em dois casos (§ 2º), como a
 * Receita e o CGIBS esclareceram em 27/11/2026:
 *  - regular_opt_in: optou pelo regime regular; IBS/CBS e nota em todas as cobranças, inclusive as taxas;
 *  - below_80: as taxas cobradas dos condôminos ficaram abaixo de 80% da receita; nota só das outras operações
 *    (aluguel de loja, antena, propaganda), não das taxas;
 *  - not_required (padrão): nenhuma nota.
 * O limite é "menos de 80%": exatamente 80% não enquadra. A conta usa o caixa dos últimos 12 meses: receitas pagas de
 * unidades (taxas e demais valores dos condôminos) sobre todas as receitas pagas. É um termômetro para a equipe e o
 * contador; quem decide a situação é a equipe com o contador, e a mudança fica na auditoria.
 */
final class NfseProfiles
{
    public const SITUATIONS = [
        'not_required' => 'Não obrigado (taxas são 80% ou mais da receita, sem opção pelo regime regular)',
        'below_80' => 'Taxas abaixo de 80% da receita: nota só das outras operações (aluguéis, antenas, propaganda)',
        'regular_opt_in' => 'Optou pelo regime regular: nota em todas as cobranças, inclusive as taxas',
    ];
    public const SHORT = ['not_required' => 'Não obrigado', 'below_80' => 'Taxas abaixo de 80%', 'regular_opt_in' => 'Regime regular'];
    public const MOMENTS = ['payment' => 'Sozinha, na baixa do boleto', 'manual' => 'Só quando alguém clicar em Emitir'];
    /** Limite da lei (art. 26, § 2º, II): abaixo disto, enquadra. */
    public const LIMIT = 80.0;
    /** A partir daqui para baixo o sistema já avisa que está perto. */
    public const NEAR = 85.0;
    public const WINDOW_MONTHS = 12;
    /** Municípios de Minas Gerais já conferidos (código IBGE), para preencher sozinho. */
    public const KNOWN_CITIES = ['belo horizonte' => '3106200', 'contagem' => '3118601', 'betim' => '3106705', 'nova lima' => '3144805', 'conselheiro lafaiete' => '3118304'];

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /** Perfil do condomínio (com os padrões quando ainda não foi gravado). */
    public function get(User $user, int $condominiumId): array
    {
        $this->assertScope($user, $condominiumId);
        return $this->load($condominiumId);
    }

    /** Perfil sem conferir escopo (motor de emissão e alertas, que rodam pelo cron). */
    public function load(int $condominiumId): array
    {
        $stmt = $this->pdo->prepare('SELECT p.*, c.city, c.state FROM condominiums c LEFT JOIN erp_nfse_profiles p ON p.condominium_id = c.id WHERE c.id = :c');
        $stmt->execute(['c' => $condominiumId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $saved = isset($row['condominium_id']);
        return [
            'saved' => $saved, 'condominium_id' => $condominiumId,
            'situation' => $saved ? (string)$row['situation'] : 'not_required',
            'starts_on' => $saved ? (string)$row['starts_on'] : '2027-01-01',
            'issue_moment' => $saved ? (string)$row['issue_moment'] : 'payment',
            'city_code' => $saved && $row['city_code'] !== null ? (string)$row['city_code'] : self::guessCity((string)($row['city'] ?? ''), (string)($row['state'] ?? '')),
            'operation_code' => $saved ? $row['operation_code'] : null, 'cst' => $saved ? $row['cst'] : null,
            'class_code' => $saved ? $row['class_code'] : null, 'nbs_code' => $saved ? $row['nbs_code'] : null,
            'dps_series' => $saved ? (string)$row['dps_series'] : '00001', 'next_dps_number' => $saved ? (int)$row['next_dps_number'] : 1,
            'updated_at' => $saved ? (string)$row['updated_at'] : null,
        ];
    }

    /** Código IBGE de cidade já conferida (regra pura); null quando não conhece. */
    public static function guessCity(string $city, string $state): ?string
    {
        if (strtoupper(trim($state)) !== 'MG') {
            return null;
        }
        $key = mb_strtolower(trim($city));
        return self::KNOWN_CITIES[$key] ?? null;
    }

    /**
     * Entrada conferida (regra pura).
     *
     * @return array{situation:string, starts_on:string, issue_moment:string, city_code:?string, operation_code:?string, cst:?string, class_code:?string, nbs_code:?string, dps_series:string}
     */
    public static function validate(array $input): array
    {
        $errors = [];
        $situation = (string)($input['situation'] ?? '');
        if (!isset(self::SITUATIONS[$situation])) {
            $errors['situation'] = 'Escolha a situação fiscal.';
        }
        $start = (string)($input['starts_on'] ?? '');
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        if ($date === false || $date->format('Y-m-d') !== $start) {
            $errors['starts_on'] = 'Informe a data de início (AAAA-MM-DD).';
        }
        $moment = (string)($input['issue_moment'] ?? 'payment');
        if (!isset(self::MOMENTS[$moment])) {
            $errors['issue_moment'] = 'Escolha quando a nota sai.';
        }
        $digits = static fn (mixed $v): string => (string)preg_replace('/\D/', '', (string)$v);
        $optional = static function (string $field, mixed $value, int $length, string $message) use (&$errors, $digits): ?string {
            $v = $digits($value);
            if ($v === '') {
                return null;
            }
            if (strlen($v) !== $length) {
                $errors[$field] = $message;
            }
            return $v;
        };
        $city = $optional('city_code', $input['city_code'] ?? '', 7, 'O código IBGE do município tem 7 números (Belo Horizonte = 3106200).');
        $operation = $optional('operation_code', $input['operation_code'] ?? '', 6, 'O cIndOp tem 6 números.');
        $cst = $optional('cst', $input['cst'] ?? '', 3, 'O CST tem 3 números.');
        $class = $optional('class_code', $input['class_code'] ?? '', 6, 'O cClassTrib tem 6 números.');
        $nbs = $optional('nbs_code', $input['nbs_code'] ?? '', 9, 'O código NBS tem 9 números.');
        $series = $digits($input['dps_series'] ?? '1');
        if ($series === '' || strlen($series) > 5 || (int)$series < 1) {
            $errors['dps_series'] = 'Série de 1 a 99999.';
        }
        if ($errors !== []) {
            throw new RegistryValidationException($errors);
        }
        return ['situation' => $situation, 'starts_on' => $start, 'issue_moment' => $moment, 'city_code' => $city, 'operation_code' => $operation,
            'cst' => $cst, 'class_code' => $class, 'nbs_code' => $nbs, 'dps_series' => str_pad($series, 5, '0', STR_PAD_LEFT)];
    }

    public function save(User $user, int $condominiumId, array $input): array
    {
        $this->assertScope($user, $condominiumId);
        $data = self::validate($input);
        $before = $this->load($condominiumId);
        $this->pdo->prepare('INSERT INTO erp_nfse_profiles (condominium_id, situation, starts_on, issue_moment, city_code, operation_code, cst, class_code, nbs_code, dps_series, updated_by)
            VALUES (:c, :situation, :starts_on, :issue_moment, :city_code, :operation_code, :cst, :class_code, :nbs_code, :dps_series, :u)
            ON DUPLICATE KEY UPDATE situation = VALUES(situation), starts_on = VALUES(starts_on), issue_moment = VALUES(issue_moment), city_code = VALUES(city_code),
                operation_code = VALUES(operation_code), cst = VALUES(cst), class_code = VALUES(class_code), nbs_code = VALUES(nbs_code),
                dps_series = VALUES(dps_series), updated_by = VALUES(updated_by)')
            ->execute($data + ['c' => $condominiumId, 'u' => (int)$user->id]);
        $after = $this->load($condominiumId);
        $keys = array_flip(['situation', 'starts_on', 'issue_moment', 'city_code', 'operation_code', 'cst', 'class_code', 'nbs_code', 'dps_series']);
        Audit::record($before['saved'] ? 'update' : 'create', 'erp_nfse_profiles', $condominiumId, $before['saved'] ? array_intersect_key($before, $keys) : null, array_intersect_key($after, $keys));
        return $after;
    }

    /**
     * Participação das taxas na receita (regra pura): null quando não houve receita.
     *
     * @return array{percent:?float, level:string}
     */
    public static function share(int $unitCents, int $totalCents): array
    {
        if ($totalCents <= 0) {
            return ['percent' => null, 'level' => 'empty'];
        }
        $percent = round($unitCents * 100 / $totalCents, 2);
        // "Menos de 80%": exatamente 80,00% não enquadra.
        $level = $unitCents * 100 < self::LIMIT * $totalCents ? 'below' : ($percent < self::NEAR ? 'near' : 'ok');
        return ['percent' => $percent, 'level' => $level];
    }

    /**
     * Receitas pagas dos últimos 12 meses do condomínio: das unidades (taxas) e as outras.
     *
     * @return array{from:string, to:string, unit_cents:int, other_cents:int, total_cents:int, percent:?float, level:string}
     */
    public function revenueShare(int $condominiumId, ?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $from = $today->modify('-' . self::WINDOW_MONTHS . ' months')->modify('+1 day')->format('Y-m-d');
        $to = $today->format('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(CASE WHEN unit_id IS NOT NULL THEN amount_cents ELSE 0 END), 0) AS units,
                COALESCE(SUM(amount_cents), 0) AS total
            FROM erp_entries WHERE condominium_id = :c AND nature = 'receita' AND status = 'active' AND deleted_at IS NULL
              AND paid_on BETWEEN :f AND :t");
        $stmt->execute(['c' => $condominiumId, 'f' => $from, 't' => $to]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['units' => 0, 'total' => 0];
        $units = (int)$row['units'];
        $total = (int)$row['total'];
        return ['from' => $from, 'to' => $to, 'unit_cents' => $units, 'other_cents' => max(0, $total - $units), 'total_cents' => $total] + self::share($units, $total);
    }

    private function assertScope(User $user, int $condominiumId): void
    {
        if (!$this->scope->canAccess($user, $condominiumId)) {
            throw new RegistryNotFound();
        }
    }
}

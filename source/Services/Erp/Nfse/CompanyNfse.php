<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use RuntimeException;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Banking\BankVault;
use Source\Services\Erp\ErpSettings;
use Source\Services\Erp\ManagementFees;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Audit;

/**
 * Nota fiscal da administradora (Connect) para cada condomínio, dos honorários (ADR 0808).
 *
 * Conselheiro Lafaiete-MG aderiu à NFS-e Nacional e, desde 1º/11/2026 (Resolução CGSN 191/2026), a ME/EPP do Simples
 * emite só pelo emissor nacional, na web ou pela API. O ERP usa a API (a mesma do motor da nota do condomínio, ADR 0764),
 * com o certificado A1 da Connect, guardado cifrado no cofre (BankVault) e que nunca volta para a tela.
 *
 * - Dados fiscais (inscrição municipal, regime, alíquotas, série, códigos) e o certificado: só quem gerencia Minha
 *   empresa (Admin global). O CNPJ e a razão social vêm do Studio › Configurações.
 * - Todo mês: com "Emitir sozinha todo mês" ligado, a partir do dia escolhido o cron pede a nota da competência de
 *   cada contrato ativo (um pedido por contrato e mês, como no pedido manual) e envia.
 * - Envio: confere o que falta (chave geral, CNPJ, regime, certificado, CNPJ do condomínio) → "Falta dado"; a Receita
 *   recusou → "Recusada" com o erro; sem resposta → tenta de novo até 6 vezes. Autorizada → número e chave de acesso.
 * - Ambiente: o mesmo da nota do condomínio (produção restrita até o Admin global passar para produção, e só no
 *   servidor de produção). Nada sai com a chave nfse.enabled desligada.
 */
final class CompanyNfse
{
    public const MANAGE = 'erp.company_finance.manage';
    public const MAX_ATTEMPTS = 6;
    public const DEFAULT_CITY = '3118304';      // Conselheiro Lafaiete-MG (IBGE)
    public const DEFAULT_SERVICE_CODE = '171201';
    public const VAULT_CONTEXT = 'erp_company_nfse:1';

    private PDO $pdo;
    private CondominiumScope $scope;
    private NationalNfseClient $client;
    private DateTimeImmutable $now;

    public function __construct(?PDO $pdo = null, ?NationalNfseClient $client = null, ?DateTimeImmutable $now = null, private ?BankVault $vault = null,
        private ?string $providerCnpj = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = new CondominiumScope($this->pdo);
        $this->client = $client ?? new NationalNfseClient();
        $this->now = $now ?? new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    }

    public function enabled(): bool
    {
        return ErpSettings::value($this->pdo, null, 'nfse.enabled') === true;
    }

    /** CNPJ da Connect (Studio › Configurações), só números. */
    public function providerCnpj(): string
    {
        return (string)preg_replace('/\D/', '', $this->providerCnpj ?? (defined('CONF_SITE_CNPJ') ? (string)CONF_SITE_CNPJ : ''));
    }

    /** Dados fiscais da Connect para a tela (sem segredo). */
    public function settings(): array
    {
        $row = $this->row();
        $cert = null;
        if (!empty($row['certificate_secrets'])) {
            $cert = NfseCertificates::present(['holder_name' => $row['certificate_holder'], 'holder_document' => $row['certificate_document'],
                'issuer_name' => $row['certificate_issuer'], 'serial_hint' => $row['certificate_serial_hint'], 'valid_from' => $row['certificate_valid_from'],
                'expires_on' => $row['certificate_expires_on'], 'updated_at' => $row['updated_at']], $this->now->format('Y-m-d'));
        }
        $cnpj = $this->providerCnpj();
        return ['provider_cnpj' => $cnpj !== '' ? NfseCertificates::formatCnpj($cnpj) : null,
            'provider_name' => defined('CONF_SITE_COMPANY_NAME') && CONF_SITE_COMPANY_NAME !== '' ? (string)CONF_SITE_COMPANY_NAME : null,
            'municipal_registration' => $row['municipal_registration'], 'city_code' => (string)$row['city_code'], 'tax_regime' => $row['tax_regime'],
            'simples_rate' => $row['simples_rate'], 'iss_rate' => $row['iss_rate'], 'service_code' => (string)$row['service_code'], 'nbs_code' => $row['nbs_code'],
            'operation_code' => $row['operation_code'], 'cst' => $row['cst'], 'class_code' => $row['class_code'], 'dps_series' => (string)$row['dps_series'],
            'next_dps_number' => (int)$row['next_dps_number'], 'monthly_enabled' => (bool)$row['monthly_enabled'], 'issue_day' => (int)$row['issue_day'],
            'certificate' => $cert, 'missing' => $this->missing($row, false), 'enabled' => $this->enabled(), 'environment' => CondominiumNfse::environment()];
    }

    /**
     * Entrada conferida (regra pura).
     *
     * @return array<string, mixed>
     */
    public static function validate(array $input): array
    {
        $errors = [];
        $digits = static fn (mixed $v): string => (string)preg_replace('/\D/', '', is_scalar($v) ? (string)$v : '');
        $registration = trim((string)preg_replace('/[^0-9A-Za-z.\-\/]/', '', is_string($input['municipal_registration'] ?? null) ? $input['municipal_registration'] : ''));
        if (mb_strlen($registration) > 15) {
            $errors['municipal_registration'] = 'Inscrição municipal com até 15 caracteres.';
        }
        $regime = (string)($input['tax_regime'] ?? '');
        if ($regime !== '' && !isset(CompanyDpsXml::REGIMES[$regime])) {
            $errors['tax_regime'] = 'Escolha o regime tributário.';
        }
        $rate = static function (string $field, mixed $value) use (&$errors): ?string {
            $v = trim(str_replace(',', '.', is_scalar($value) ? (string)$value : ''));
            if ($v === '') {
                return null;
            }
            if (!preg_match('/^\d{1,2}(\.\d{1,2})?$/', $v) || (float)$v <= 0 || (float)$v > 33) {
                $errors[$field] = 'Percentual entre 0,01 e 33 (ex.: 6,00).';
                return null;
            }
            return number_format((float)$v, 2, '.', '');
        };
        $fixed = static function (string $field, mixed $value, int $length, string $message, bool $required = false) use (&$errors, $digits): ?string {
            $v = $digits($value);
            if ($v === '') {
                if ($required) {
                    $errors[$field] = $message;
                }
                return null;
            }
            if (strlen($v) !== $length) {
                $errors[$field] = $message;
            }
            return $v;
        };
        $city = $fixed('city_code', $input['city_code'] ?? self::DEFAULT_CITY, 7, 'O código IBGE tem 7 números (Conselheiro Lafaiete = 3118304).', true);
        $service = $fixed('service_code', $input['service_code'] ?? self::DEFAULT_SERVICE_CODE, 6, 'O código de tributação nacional tem 6 números (17.12.01 = 171201).', true);
        $nbs = $fixed('nbs_code', $input['nbs_code'] ?? '', 9, 'O código NBS tem 9 números.');
        $operation = $fixed('operation_code', $input['operation_code'] ?? '', 6, 'O cIndOp tem 6 números.');
        $cst = $fixed('cst', $input['cst'] ?? '', 3, 'O CST tem 3 números.');
        $class = $fixed('class_code', $input['class_code'] ?? '', 6, 'O cClassTrib tem 6 números.');
        $ibs = array_filter([$operation, $cst, $class], static fn (?string $v): bool => $v !== null);
        if ($ibs !== [] && count($ibs) !== 3) {
            $errors['class_code'] = 'Para o IBS/CBS informe os três: cIndOp, CST e cClassTrib (ou deixe os três vazios).';
        }
        $series = $digits($input['dps_series'] ?? '1');
        if ($series === '' || strlen($series) > 5 || (int)$series < 1) {
            $errors['dps_series'] = 'Série de 1 a 99999.';
        }
        $day = filter_var($input['issue_day'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 28]]);
        if ($day === false) {
            $errors['issue_day'] = 'Dia de emitir de 1 a 28.';
        }
        $simples = $rate('simples_rate', $input['simples_rate'] ?? '');
        $iss = $rate('iss_rate', $input['iss_rate'] ?? '');
        if ($errors !== []) {
            throw new RegistryValidationException($errors);
        }
        $on = $input['monthly_enabled'] ?? false;
        return ['municipal_registration' => $registration === '' ? null : $registration, 'city_code' => $city, 'tax_regime' => $regime === '' ? null : $regime,
            'simples_rate' => $simples, 'iss_rate' => $iss, 'service_code' => $service, 'nbs_code' => $nbs, 'operation_code' => $operation, 'cst' => $cst,
            'class_code' => $class, 'dps_series' => str_pad($series, 5, '0', STR_PAD_LEFT), 'issue_day' => (int)$day,
            'monthly_enabled' => $on === true || $on === '1' || $on === 1 || $on === 'on'];
    }

    public function save(User $user, array $input): array
    {
        $this->assertManager($user);
        $data = self::validate($input);
        $before = $this->row();
        $sets = implode(', ', array_map(static fn (string $k): string => "`{$k}` = :{$k}", array_keys($data)));
        $this->pdo->prepare("UPDATE erp_company_nfse SET {$sets}, updated_by = :u WHERE id = 1")
            ->execute(array_map(static fn (mixed $v): mixed => is_bool($v) ? (int)$v : $v, $data) + ['u' => (int)$user->id]);
        Audit::record('update', 'erp_company_nfse', 1, array_intersect_key($before, $data), $data);
        return $this->settings();
    }

    /** Envia ou troca o certificado A1 da Connect: confere senha, validade e se o CNPJ é o da Connect. */
    public function saveCertificate(User $user, string $pfx, string $password): array
    {
        $this->assertManager($user);
        $cnpj = $this->providerCnpj();
        if (strlen($cnpj) !== 14) {
            throw new DomainException('Cadastre o CNPJ da Connect em Studio › Configurações antes de enviar o certificado.');
        }
        $data = NfseCertificates::inspect($pfx, $password, $this->now->format('Y-m-d'));
        if ($data['holder_document'] !== null && $data['holder_document'] !== $cnpj) {
            throw new DomainException('Este certificado é do CNPJ ' . NfseCertificates::formatCnpj($data['holder_document']) . ', e a Connect é '
                . NfseCertificates::formatCnpj($cnpj) . '. Envie o certificado da própria Connect.');
        }
        $sealed = $this->vault()->seal(['pfx' => base64_encode($pfx), 'password' => $password], self::VAULT_CONTEXT);
        $before = $this->row();
        $this->pdo->prepare('UPDATE erp_company_nfse SET certificate_secrets = :s, certificate_holder = :h, certificate_document = :d, certificate_issuer = :i,
                certificate_serial_hint = :sh, certificate_valid_from = :f, certificate_expires_on = :e, certificate_fingerprint = :fp, updated_by = :u WHERE id = 1')
            ->execute(['s' => $sealed, 'h' => $data['holder_name'], 'd' => $data['holder_document'], 'i' => $data['issuer_name'], 'sh' => $data['serial_hint'],
                'f' => $data['valid_from'], 'e' => $data['expires_on'], 'fp' => $data['fingerprint'], 'u' => (int)$user->id]);
        Audit::record(empty($before['certificate_secrets']) ? 'create' : 'update', 'erp_company_nfse_certificate', 1,
            empty($before['certificate_secrets']) ? null : ['expires_on' => $before['certificate_expires_on']], ['expires_on' => $data['expires_on'], 'fingerprint' => substr($data['fingerprint'], 0, 12)]);
        return $this->settings();
    }

    public function removeCertificate(User $user): void
    {
        $this->assertManager($user);
        $before = $this->row();
        if (empty($before['certificate_secrets'])) {
            throw new DomainException('A Connect ainda não tem certificado no sistema.');
        }
        $this->pdo->prepare('UPDATE erp_company_nfse SET certificate_secrets = NULL, certificate_holder = NULL, certificate_document = NULL, certificate_issuer = NULL,
            certificate_serial_hint = NULL, certificate_valid_from = NULL, certificate_expires_on = NULL, certificate_fingerprint = NULL, updated_by = :u WHERE id = 1')
            ->execute(['u' => (int)$user->id]);
        Audit::record('delete', 'erp_company_nfse_certificate', 1, ['expires_on' => $before['certificate_expires_on']], null);
    }

    /** Competência que o cron emite hoje (regra pura): a do mês corrente, a partir do dia escolhido; antes disso, nenhuma. */
    public static function monthlyCompetence(DateTimeImmutable $today, int $issueDay): ?string
    {
        return (int)$today->format('j') >= max(1, min(28, $issueDay)) ? $today->format('Y-m') : null;
    }

    /** Rodada do cron (uma vez por dia): pede as notas do mês, se ligado, e envia as da fila. @return array<string, int|string> */
    public function run(int $limit = 50): array
    {
        $summary = ['environment' => CondominiumNfse::environment(), 'requested' => 0, 'issued' => 0, 'blocked' => 0, 'rejected' => 0, 'failed' => 0];
        if (!$this->enabled()) {
            return $summary + ['skipped' => 'notas desligadas'];
        }
        $settings = $this->row();
        $competence = (bool)$settings['monthly_enabled'] ? self::monthlyCompetence($this->now, (int)$settings['issue_day']) : null;
        if ($competence !== null) {
            $summary['requested'] = $this->requestMonth($competence);
        }
        $stmt = $this->pdo->prepare("SELECT id FROM erp_nfse_requests WHERE status IN ('requested', 'blocked')
                OR (status = 'failed' AND attempts < :max AND updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)) ORDER BY id LIMIT " . max(1, min($limit, 200)));
        $stmt->execute(['max' => self::MAX_ATTEMPTS]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $result = $this->issue((int)$id);
            if (isset($summary[$result['status']])) {
                $summary[$result['status']]++;
            }
        }
        return $summary;
    }

    /** Pede a nota da competência de cada contrato ativo que ainda não tem pedido aberto. @return int quantos pediu */
    public function requestMonth(string $competence, string $origin = 'monthly'): int
    {
        $origin = $origin === 'manual' ? 'manual' : 'monthly';
        $competence = ManagementFees::competence($competence);
        $contracts = $this->pdo->query("SELECT id, condominium_id, monthly_fee_cents, start_date, end_date, service_description FROM erp_management_contracts WHERE status = 'active'")
            ->fetchAll(PDO::FETCH_ASSOC);
        $insert = $this->pdo->prepare("INSERT IGNORE INTO erp_nfse_requests (contract_id, condominium_id, competence, amount_cents, service_description, environment, origin)
            VALUES (:contract, :c, :competence, :amount, :service, :env, :origin)");
        $created = 0;
        foreach ($contracts as $contract) {
            if (!ManagementFees::billable(['start_date' => (string)$contract['start_date'], 'end_date' => $contract['end_date']], $competence)) {
                continue;
            }
            $insert->execute(['contract' => (int)$contract['id'], 'c' => (int)$contract['condominium_id'], 'competence' => $competence,
                'amount' => (int)$contract['monthly_fee_cents'], 'service' => (string)$contract['service_description'], 'env' => CondominiumNfse::environment(), 'origin' => $origin]);
            if ($insert->rowCount() === 1) {
                $created++;
                Audit::record('create', 'erp_nfse_requests', (int)$this->pdo->lastInsertId(), null,
                    ['condominium_id' => (int)$contract['condominium_id'], 'competence' => $competence, 'origin' => $origin]);
            }
        }
        return $created;
    }

    public const PER_PAGE = 50;
    public const SITUATIONS = ['abertas' => ['requested', 'blocked', 'failed', 'rejected'], 'emitidas' => ['issued'], 'canceladas' => ['cancelled']];

    /**
     * Notas da Connect (pedidos dos honorários) com filtros e páginas de 50, para Minha empresa › Nota fiscal.
     *
     * @param array{competence?:?string, situation?:?string, search?:?string} $filters
     * @return array{data:list<array<string,mixed>>, total:int, page:int, pages:int, per_page:int, counts:array<string,int>, amount_cents:int}
     */
    public function notes(array $filters, int $page = 1): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filters['competence'])) {
            $where[] = 'r.competence = :competence';
            $params['competence'] = ManagementFees::competence($filters['competence']);
        }
        $search = trim((string)($filters['search'] ?? ''));
        if ($search !== '') {
            $where[] = '(c.name LIKE :search OR r.nfse_number = :exact)';
            $params['search'] = '%' . addcslashes(mb_substr($search, 0, 80), '%_\\') . '%';
            $params['exact'] = $search;
        }
        $base = implode(' AND ', $where);
        $counts = array_fill_keys(array_keys(ManagementFees::REQUEST_STATUSES), 0);
        $stmt = $this->pdo->prepare("SELECT r.status, COUNT(*) FROM erp_nfse_requests r JOIN condominiums c ON c.id = r.condominium_id WHERE {$base} GROUP BY r.status");
        $stmt->execute($params);
        foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $status => $count) {
            $counts[(string)$status] = (int)$count;
        }
        $situation = self::SITUATIONS[$filters['situation'] ?? ''] ?? null;
        if ($situation !== null) {
            $base .= " AND r.status IN ('" . implode("','", $situation) . "')";
        }
        $stmt = $this->pdo->prepare("SELECT COUNT(*), COALESCE(SUM(r.amount_cents), 0) FROM erp_nfse_requests r JOIN condominiums c ON c.id = r.condominium_id WHERE {$base}");
        $stmt->execute($params);
        [$total, $amount] = array_map('intval', (array)$stmt->fetch(PDO::FETCH_NUM));
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = max(1, min($page, $pages));
        $stmt = $this->pdo->prepare("SELECT r.id, r.condominium_id, c.name AS condominium_name, r.competence, r.amount_cents, r.status, r.origin, r.environment,
                r.nfse_number, r.message, r.cancel_reason, r.issued_at, r.created_at
            FROM erp_nfse_requests r JOIN condominiums c ON c.id = r.condominium_id WHERE {$base}
            ORDER BY r.competence DESC, c.name, r.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        $stmt->execute($params);
        $data = array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'condominium_id' => (int)$r['condominium_id'], 'condominium_name' => (string)$r['condominium_name'],
            'competence' => (string)$r['competence'], 'amount_cents' => (int)$r['amount_cents'], 'status' => (string)$r['status'], 'origin' => (string)$r['origin'],
            'environment' => (string)$r['environment'], 'nfse_number' => $r['nfse_number'], 'message' => $r['message'], 'cancel_reason' => $r['cancel_reason'],
            'issued_at' => $r['issued_at'], 'requested_at' => (string)$r['created_at']], $stmt->fetchAll(PDO::FETCH_ASSOC));
        return ['data' => $data, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => self::PER_PAGE, 'counts' => $counts, 'amount_cents' => $amount];
    }

    /**
     * Competência para Emitir notas: contratos ativos no mês, quantos já têm pedido e a lista dos que ainda não têm
     * (páginas de 50), para pedir e emitir de uma vez ou um a um.
     *
     * @return array{competence:string, contracts:int, requested:int, issued:int, queued:int, missing_total:int, missing:list<array<string,mixed>>, page:int, pages:int}
     */
    public function month(string $competence, int $page = 1): array
    {
        $competence = ManagementFees::competence($competence);
        $first = $competence . '-01';
        $last = (new DateTimeImmutable($first))->modify('last day of this month')->format('Y-m-d');
        $active = "m.status = 'active' AND m.start_date <= :last AND (m.end_date IS NULL OR m.end_date >= :first)";
        $p = ['last' => $last, 'first' => $first, 'competence' => $competence];
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS contracts, SUM(r.id IS NOT NULL) AS requested, SUM(r.status = 'issued') AS issued,
                SUM(r.status IN ('requested','blocked','failed','rejected')) AS queued
            FROM erp_management_contracts m LEFT JOIN erp_nfse_requests r ON r.contract_id = m.id AND r.competence = :competence AND r.status <> 'cancelled'
            WHERE {$active}");
        $stmt->execute($p);
        $sum = array_map('intval', (array)$stmt->fetch(PDO::FETCH_ASSOC));
        $missingTotal = ($sum['contracts'] ?? 0) - ($sum['requested'] ?? 0);
        $pages = max(1, (int)ceil($missingTotal / self::PER_PAGE));
        $page = max(1, min($page, $pages));
        $stmt = $this->pdo->prepare("SELECT m.condominium_id, c.name AS condominium_name, c.document, m.monthly_fee_cents
            FROM erp_management_contracts m JOIN condominiums c ON c.id = m.condominium_id
            LEFT JOIN erp_nfse_requests r ON r.contract_id = m.id AND r.competence = :competence AND r.status <> 'cancelled'
            WHERE {$active} AND r.id IS NULL ORDER BY c.name, c.id LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE));
        $stmt->execute($p);
        $missing = array_map(static fn (array $r): array => ['condominium_id' => (int)$r['condominium_id'], 'condominium_name' => (string)$r['condominium_name'],
            'has_cnpj' => strlen((string)preg_replace('/\D/', '', (string)$r['document'])) === 14, 'amount_cents' => (int)$r['monthly_fee_cents']], $stmt->fetchAll(PDO::FETCH_ASSOC));
        return ['competence' => $competence, 'contracts' => (int)($sum['contracts'] ?? 0), 'requested' => (int)($sum['requested'] ?? 0), 'issued' => (int)($sum['issued'] ?? 0),
            'queued' => (int)($sum['queued'] ?? 0), 'missing_total' => $missingTotal, 'missing' => $missing, 'page' => $page, 'pages' => $pages];
    }

    /** Envia agora as notas da fila de uma competência (até $limit). @return array<string, int> */
    public function issueMonth(User $user, string $competence, int $limit = 50): array
    {
        $this->assertGlobalManager($user);
        if (!$this->enabled()) {
            throw new DomainException('As notas fiscais estão desligadas (Studio › Configurações › Modo de teste).');
        }
        $stmt = $this->pdo->prepare("SELECT id FROM erp_nfse_requests WHERE competence = :c AND status IN ('requested','blocked','failed','rejected') ORDER BY id LIMIT " . max(1, min($limit, 200)));
        $stmt->execute(['c' => ManagementFees::competence($competence)]);
        $summary = ['issued' => 0, 'blocked' => 0, 'rejected' => 0, 'failed' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $result = $this->retry($user, (int)$id);
            if (isset($summary[$result['status']])) {
                $summary[$result['status']]++;
            }
        }
        return $summary;
    }

    /** Pede os pedidos do mês que faltam (todos os contratos ativos), pelo botão. */
    public function requestMonthBy(User $user, string $competence): int
    {
        $this->assertGlobalManager($user);
        if (!$this->enabled()) {
            throw new DomainException('As notas fiscais estão desligadas (Studio › Configurações › Modo de teste).');
        }
        return $this->requestMonth($competence, 'manual');
    }

    /** Pede e emite agora a nota de um condomínio na competência (botão Emitir da lista). */
    public function requestOne(User $user, int $condominiumId, string $competence): array
    {
        $this->assertManager($user);
        $request = (new ManagementFees($this->pdo))->request($user, $condominiumId, $competence);
        return $this->retry($user, (int)$request['id']);
    }

    /** Emite um pedido (cron ou botão). @return array{status:string, message:?string} */
    public function issue(int $requestId): array
    {
        $request = $this->request($requestId);
        if ($request === null || !in_array($request['status'], ['requested', 'blocked', 'failed'], true)) {
            return ['status' => $request['status'] ?? 'missing', 'message' => null];
        }
        try {
            $prepared = $this->prepare($request);
        } catch (NfseMissingData $missing) {
            return $this->finish($request, 'blocked', $missing->getMessage());
        }
        $this->pdo->prepare('UPDATE erp_nfse_requests SET attempts = attempts + 1 WHERE id = :id')->execute(['id' => $requestId]);
        try {
            $signed = XmlSignature::sign($prepared['xml'], $prepared['tls']['certificate'], $prepared['tls']['private_key']);
            $answer = $this->client->send($prepared['environment'], $signed, $prepared['tls']);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'company_nfse_send_failed', 'request_id' => $requestId]);
            return $this->finish($request, 'failed', 'Não foi possível falar com a Receita agora. A nota vai de novo na próxima rodada.');
        }
        if ($answer['outcome'] === 'issued') {
            $this->pdo->prepare("UPDATE erp_nfse_requests SET status = 'issued', access_key = :k, nfse_number = :n, nfse_xml = :x, message = :m, issued_at = NOW() WHERE id = :id")
                ->execute(['k' => $answer['access_key'], 'n' => $answer['nfse_number'], 'x' => $answer['nfse_xml'] !== null ? gzencode($answer['nfse_xml'], 9) : null,
                    'm' => $answer['message'], 'id' => $requestId]);
            Audit::record('update', 'erp_nfse_requests', $requestId, ['status' => $request['status']], ['status' => 'issued', 'environment' => $prepared['environment']]);
            return ['status' => 'issued', 'message' => $answer['message']];
        }
        $status = in_array($answer['outcome'], ['rejected', 'duplicate'], true) ? 'rejected' : 'failed';
        return $this->finish($request, $status, (string)$answer['message']);
    }

    /** Emitir agora / tentar de novo, pelo botão (com escopo e auditoria). */
    public function retry(User $user, int $requestId): array
    {
        $request = $this->request($requestId) ?? throw new RegistryNotFound();
        $this->assertScope($user, (int)$request['condominium_id']);
        if (!in_array($request['status'], ['requested', 'blocked', 'failed', 'rejected'], true)) {
            throw new DomainException('Só pedido solicitado, com dado faltando, sem resposta ou recusado pode ser enviado.');
        }
        if (!$this->enabled()) {
            throw new DomainException('As notas fiscais estão desligadas (Studio › Configurações › Modo de teste).');
        }
        $this->pdo->prepare("UPDATE erp_nfse_requests SET status = 'requested', attempts = 0, message = NULL WHERE id = :id")->execute(['id' => $requestId]);
        Audit::record('update', 'erp_nfse_requests', $requestId, ['status' => $request['status']], ['status' => 'requested', 'by' => (int)$user->id]);
        return $this->issue($requestId);
    }

    /** XML da DPS que seria enviada (sem assinatura), para conferir. */
    public function preview(User $user, int $requestId): string
    {
        $request = $this->request($requestId) ?? throw new RegistryNotFound();
        $this->assertScope($user, (int)$request['condominium_id']);
        try {
            return $this->prepare($request, false)['xml'];
        } catch (NfseMissingData $missing) {
            throw new DomainException($missing->getMessage());
        }
    }

    /** XML da nota autorizada. @return array{name:string, xml:string} */
    public function nfseXml(User $user, int $requestId): array
    {
        $request = $this->request($requestId) ?? throw new RegistryNotFound();
        $this->assertScope($user, (int)$request['condominium_id']);
        if ($request['status'] !== 'issued' || $request['nfse_xml'] === null) {
            throw new DomainException('Esta nota ainda não foi autorizada.');
        }
        return ['name' => 'nfse-connect-' . ($request['nfse_number'] ?: $request['id']) . '.xml', 'xml' => (string)gzdecode((string)$request['nfse_xml'])];
    }

    /** @return array{xml:string, tls:array{certificate:string, private_key:string}, environment:string} */
    /**
     * Certificado A1 da Connect para assinar atas e editais em PDF (ADR 0828). Só para o motor de assinatura; nunca
     * vai para a tela.
     *
     * @return array{certificate:string, private_key:string, holder_name:string, holder_document:string, expires_on:string}
     */
    public function signingMaterial(): array
    {
        $settings = $this->row();
        if (empty($settings['certificate_secrets'])) {
            throw new DomainException('A Connect ainda não tem certificado A1 no sistema. Envie em Minha empresa › Certificado digital.');
        }
        $secrets = $this->vault()->open((string)$settings['certificate_secrets'], self::VAULT_CONTEXT);
        $data = NfseCertificates::inspect((string)base64_decode($secrets['pfx'] ?? '', true), (string)($secrets['password'] ?? ''), $this->now->format('Y-m-d'));
        return ['certificate' => $data['certificate'], 'private_key' => $data['private_key'], 'holder_name' => (string)$data['holder_name'],
            'holder_document' => (string)($data['holder_document'] ?? ''), 'expires_on' => (string)$data['expires_on']];
    }

    private function prepare(array $request, bool $withCertificate = true): array
    {
        $settings = $this->row();
        $missing = $this->missing($settings, $withCertificate);
        $stmt = $this->pdo->prepare('SELECT name, document FROM condominiums WHERE id = :id');
        $stmt->execute(['id' => (int)$request['condominium_id']]);
        $condo = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['name' => '', 'document' => ''];
        $takerDoc = (string)preg_replace('/\D/', '', (string)$condo['document']);
        if (strlen($takerDoc) !== 14) {
            $missing[] = 'o CNPJ do condomínio ' . $condo['name'];
        }
        $tls = ['certificate' => '', 'private_key' => ''];
        if ($withCertificate && !empty($settings['certificate_secrets'])) {
            try {
                $secrets = $this->vault()->open((string)$settings['certificate_secrets'], self::VAULT_CONTEXT);
                $material = NfseCertificates::inspect((string)base64_decode($secrets['pfx'] ?? '', true), (string)($secrets['password'] ?? ''), $this->now->format('Y-m-d'));
                $tls = ['certificate' => $material['certificate'], 'private_key' => $material['private_key']];
            } catch (\Throwable) {
                $missing[] = 'o certificado A1 válido da Connect (envie de novo)';
            }
        }
        if ($missing !== []) {
            throw new NfseMissingData('Falta ' . implode(', ', array_unique($missing)) . '.');
        }
        $environment = CondominiumNfse::environment();
        $number = $request['dps_number'] !== null ? (int)$request['dps_number'] : null;
        $series = $request['dps_series'] !== null ? (string)$request['dps_series'] : (string)$settings['dps_series'];
        if ($number !== null) {
            $environment = (string)$request['environment'];
        } elseif ($withCertificate) {
            $number = $this->nextNumber();
            $this->pdo->prepare('UPDATE erp_nfse_requests SET dps_series = :s, dps_number = :n, dps_id = :id, environment = :env WHERE id = :r AND dps_number IS NULL')
                ->execute(['s' => $series, 'n' => $number, 'id' => DpsXml::id((string)$settings['city_code'], $this->providerCnpj(), $series, $number),
                    'env' => $environment, 'r' => (int)$request['id']]);
        }
        [$year, $month] = explode('-', (string)$request['competence']);
        $last = (new DateTimeImmutable($request['competence'] . '-01'))->modify('last day of this month')->format('Y-m-d');
        $ibscbs = !empty($settings['operation_code']) && !empty($settings['cst']) && !empty($settings['class_code'])
            ? ['operation_code' => (string)$settings['operation_code'], 'cst' => (string)$settings['cst'], 'class_code' => (string)$settings['class_code']] : null;
        $xml = CompanyDpsXml::build([
            'environment' => $environment, 'emitted_at' => $this->now->modify('-1 minute'), 'app_version' => 'ConnectERP-' . (defined('VERSION_ERP') ? VERSION_ERP : '1.10'),
            'series' => $series, 'number' => $number ?? 1, 'competence_date' => min($last, $this->now->format('Y-m-d')), 'city_code' => (string)$settings['city_code'],
            'provider_cnpj' => $this->providerCnpj(), 'municipal_registration' => $settings['municipal_registration'], 'regime' => (string)$settings['tax_regime'],
            'simples_rate' => $settings['simples_rate'], 'iss_rate' => $settings['iss_rate'],
            'taker' => ['document' => $takerDoc, 'name' => (string)$condo['name']], 'service_code' => (string)$settings['service_code'],
            'description' => self::description((string)$request['service_description'], $month . '/' . $year, (string)$condo['name']),
            'nbs_code' => $settings['nbs_code'], 'amount_cents' => (int)$request['amount_cents'], 'ibscbs' => $ibscbs,
        ]);
        return ['xml' => $xml, 'tls' => $tls, 'environment' => $environment];
    }

    /** Texto do serviço na nota (regra pura). */
    public static function description(string $service, string $competence, string $condominium): string
    {
        return DpsXml::text($service . ' - competência ' . $competence . ' - ' . $condominium, 2000);
    }

    /** O que falta nos dados da Connect para emitir. @return list<string> */
    private function missing(array $settings, bool $withCertificate): array
    {
        $missing = [];
        if (!$this->enabled()) {
            $missing[] = 'ligar as notas (Studio › Configurações › Modo de teste)';
        }
        if (strlen($this->providerCnpj()) !== 14) {
            $missing[] = 'o CNPJ da Connect (Studio › Configurações)';
        }
        if (empty($settings['tax_regime'])) {
            $missing[] = 'o regime tributário da Connect';
        }
        if (empty($settings['municipal_registration'])) {
            $missing[] = 'a inscrição municipal da Connect em Conselheiro Lafaiete';
        }
        if (empty($settings['certificate_secrets'])) {
            $missing[] = 'o certificado A1 da Connect';
        } elseif ($withCertificate && (string)$settings['certificate_expires_on'] < $this->now->format('Y-m-d')) {
            $missing[] = 'um certificado A1 da Connect dentro da validade';
        }
        return $missing;
    }

    private function nextNumber(): int
    {
        $this->pdo->prepare('UPDATE erp_company_nfse SET next_dps_number = LAST_INSERT_ID(next_dps_number) + 1 WHERE id = 1')->execute();
        return (int)$this->pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    }

    private function finish(array $request, string $status, string $message): array
    {
        $this->pdo->prepare('UPDATE erp_nfse_requests SET status = :s, message = :m WHERE id = :id')
            ->execute(['s' => $status, 'm' => mb_substr($message, 0, 500), 'id' => (int)$request['id']]);
        if ($status !== $request['status']) {
            Audit::record('update', 'erp_nfse_requests', (int)$request['id'], ['status' => $request['status']], ['status' => $status]);
        }
        return ['status' => $status, 'message' => $message];
    }

    private function row(): array
    {
        $this->pdo->exec('INSERT IGNORE INTO erp_company_nfse (id) VALUES (1)');
        $row = $this->pdo->query('SELECT * FROM erp_company_nfse WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : [];
    }

    private function request(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_nfse_requests WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function vault(): BankVault
    {
        try {
            return $this->vault ??= new BankVault();
        } catch (RuntimeException) {
            throw new DomainException('O cofre dos certificados não está configurado neste servidor (falta CONNECT_BANK_VAULT_KEY no .env).');
        }
    }

    private function assertManager(User $user): void
    {
        if (!Access::can(self::MANAGE, $user)) {
            throw new DomainException('Só o Administrador global muda os dados fiscais e o certificado da Connect.');
        }
    }

    /** Pedir ou enviar o mês inteiro mexe em todos os condomínios: só quem tem acesso a todos (ADR 0811). */
    private function assertGlobalManager(User $user): void
    {
        $this->assertManager($user);
        if (!$this->scope->hasGlobalAccess($user)) {
            throw new DomainException('Só o Administrador global, com acesso a todos os condomínios, emite as notas do mês.');
        }
    }

    private function assertScope(User $user, int $condominiumId): void
    {
        if (!$this->scope->canAccess($user, $condominiumId)) {
            throw new RegistryNotFound();
        }
    }
}

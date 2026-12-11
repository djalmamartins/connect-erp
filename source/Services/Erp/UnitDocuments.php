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
use Source\Support\Audit;

/**
 * Documentos da unidade (AP-123, 124, 125 e 130; ADR 0044), gerados das contas a receber válidas:
 *
 * - debt_certificate (Certidão Negativa de Débitos): só emite sem conta vencida em aberto, na data de referência
 *   E hoje (ADR 0638); com débito, recusa (DebtCertificateBlocked) e só informa o débito. Lista as a vencer em aberto.
 *   Ao emitir, responde e resolve os pedidos de CND do morador abertos para a unidade (ResidentCertificates::fulfil).
 * - delinquency_declaration (Declaração de Inadimplência): só com conta vencida em aberto.
 * - quittance (Comprovante de Quitação): todas as contas até a competência informada pagas (ou
 *   canceladas); com alguma em aberto, recusa.
 * - consent_letter (Carta de Anuência): só sem conta vencida em aberto; registra a finalidade.
 * - receipt (Recibo, AP-040, ADR 0057): de contas a receber já pagas da unidade, escolhidas uma a uma;
 *   cada conta só tem um recibo válido (cancelar o recibo libera a conta para outro).
 * - tenant_quittance (Declaração de Quitação do Inquilino, ADR 0779): o inquilino pagou todas as contas que eram dele
 *   (pagador gravado ou, sem pagador, unidade com o inquilino como responsável pela cobrança, a regra do ADR 0683) com
 *   vencimento no período da locação. Com alguma vencida em aberto, recusa. NÃO é certidão da unidade: não olha as
 *   contas do proprietário e diz isso no texto, então não contraria o ADR 0638.
 *
 * A certidão de débitos grava também o condomínio (CNPJ e endereço) e os proprietários da unidade na data (nome e
 * CPF/CNPJ), para o texto do Termo de nada consta (ADR 0779).
 *
 * A situação apurada é a da data de referência: conta paga depois dela conta como em aberto, e só entram
 * as contas do condomínio da unidade (ADR 0105).
 *
 * O conteúdo fica gravado (foto) com código de verificação único; emitido não muda. Cancelar exige
 * motivo. Escopo por condomínio (ADR-002): fora do escopo = RegistryNotFound (404). Tudo auditado.
 */
final class UnitDocuments
{
    public const KINDS = [
        'debt_certificate' => 'Certidão de Débitos',
        'delinquency_declaration' => 'Declaração de Inadimplência',
        'quittance' => 'Comprovante de Quitação',
        'consent_letter' => 'Carta de Anuência',
    ];
    /**
     * Todos os tipos emitidos aqui: os documentos de AP-123 a AP-130 (KINDS), o recibo (AP-040, ADR 0057), que tem página
     * própria, e a declaração de quitação do inquilino (ADR 0779), emitida na tela do comprovante de quitação.
     */
    public const ALL_KINDS = self::KINDS + ['receipt' => 'Recibo', 'tenant_quittance' => 'Declaração de Quitação do Inquilino'];
    /** Tipos que aparecem juntos na lista de cada tela (a do comprovante de quitação mostra também a do inquilino). */
    public const PAGE_KINDS = ['quittance' => ['quittance', 'tenant_quittance']];

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /** Código de verificação: 16 caracteres sem ambiguidade (sem 0/O, 1/I/L), em 4 grupos na tela. */
    public static function newCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 16; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $code;
    }

    /** Normaliza o código digitado ("ABCD-EFGH ..." → "ABCDEFGH...") ou null se inválido. */
    public static function normalizeCode(string $code): ?string
    {
        $code = strtoupper((string)preg_replace('/[\s-]+/', '', $code));
        return preg_match('/^[A-HJ-NP-Z2-9]{16}$/', $code) ? $code : null;
    }

    /**
     * Separa as contas a receber em aberto da unidade em vencidas e a vencer (regra pura).
     *
     * @param list<array{due_on:string, amount_cents:int|string}> $open
     * @return array{overdue:list<array>, upcoming:list<array>, overdue_cents:int, upcoming_cents:int}
     */
    public static function split(array $open, string $asOf): array
    {
        $result = ['overdue' => [], 'upcoming' => [], 'overdue_cents' => 0, 'upcoming_cents' => 0];
        foreach ($open as $row) {
            $key = (string)$row['due_on'] < $asOf ? 'overdue' : 'upcoming';
            $result[$key][] = $row;
            $result[$key . '_cents'] += (int)$row['amount_cents'];
        }
        return $result;
    }

    /**
     * @param array{kind?:mixed, unit_id?:mixed, as_of?:mixed, until_competence?:mixed, purpose?:mixed} $input
     */
    public function issue(User $user, array $input): array
    {
        $kind = is_string($input['kind'] ?? null) && isset(self::ALL_KINDS[$input['kind']]) ? $input['kind'] : null;
        if ($kind === null) {
            throw new InvalidArgumentException('Tipo de documento inválido.');
        }
        $asOf = is_string($input['as_of'] ?? null) && $input['as_of'] !== '' ? $input['as_of'] : date('Y-m-d');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $asOf);
        if ($date === false || $date->format('Y-m-d') !== $asOf || $asOf > date('Y-m-d')) {
            throw new InvalidArgumentException('Data de referência inválida (AAAA-MM-DD, até hoje).');
        }
        $unit = $this->unit($user, (int)filter_var($input['unit_id'] ?? 0, FILTER_VALIDATE_INT));
        return $this->issueFor($user, $unit, $kind, $asOf, $input);
    }

    /**
     * Contas vencidas em aberto da unidade numa data (valor original, sem encargos): a trava da certidão (ADR 0638).
     *
     * @return array{count:int, cents:int}
     */
    public function overdueSummary(int $unitId, int $condominiumId, string $asOf): array
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*), COALESCE(SUM(amount_cents), 0) FROM erp_entries
            WHERE unit_id = :u AND condominium_id = :c AND nature = 'receita' AND status = 'active' AND deleted_at IS NULL
                AND (paid_on IS NULL OR paid_on > :d) AND due_on < :d2");
        $stmt->execute(['u' => $unitId, 'c' => $condominiumId, 'd' => $asOf, 'd2' => $asOf]);
        [$count, $cents] = $stmt->fetch(PDO::FETCH_NUM);
        return ['count' => (int)$count, 'cents' => (int)$cents];
    }

    /** Documento já gravado, sem conferir escopo (quem chama já conferiu: ERP pelo find(), app pelo vínculo). */
    public function load(int $documentId): array
    {
        $stmt = $this->pdo->prepare('SELECT d.*, c.name AS condominium_name, u.label AS unit_label FROM erp_unit_documents d
            JOIN condominiums c ON c.id = d.condominium_id JOIN erp_units u ON u.id = d.unit_id WHERE d.id = :id');
        $stmt->execute(['id' => $documentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RegistryNotFound();
        }
        return $this->present($row, true);
    }

    private function issueFor(User $user, array $unit, string $kind, string $asOf, array $input): array
    {
        $reference = null;

        if ($kind === 'receipt') {
            return $this->receipt($user, $unit, $asOf, $input['entry_ids'] ?? null);
        }
        if ($kind === 'tenant_quittance') {
            return $this->tenantQuittance($user, $unit, $asOf, $input);
        }

        if ($kind === 'quittance') {
            $until = is_string($input['until_competence'] ?? null) ? $input['until_competence'] : '';
            if (!RecurringEntries::isCompetence($until)) {
                throw new InvalidArgumentException('Informe a competência final da quitação (AAAA-MM).');
            }
            $reference = $until;
            $stmt = $this->pdo->prepare("SELECT id, description, competence, due_on, amount_cents FROM erp_entries
                WHERE unit_id = :u AND condominium_id = :c AND nature = 'receita' AND status = 'active' AND deleted_at IS NULL
                    AND (paid_on IS NULL OR paid_on > :d) AND competence <= :m
                ORDER BY due_on, id");
            $stmt->execute(['u' => $unit['id'], 'c' => $unit['condominium_id'], 'd' => $asOf, 'm' => $until]);
            $pending = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if ($pending !== []) {
                throw new DomainException(sprintf('Há %d conta(s) em aberto até %s. Não é possível emitir a quitação.', count($pending), $until));
            }
            $paid = $this->pdo->prepare("SELECT COUNT(*), COALESCE(SUM(amount_cents), 0) FROM erp_entries
                WHERE unit_id = :u AND condominium_id = :c AND nature = 'receita' AND status = 'active' AND deleted_at IS NULL
                    AND paid_on <= :d AND competence <= :m");
            $paid->execute(['u' => $unit['id'], 'c' => $unit['condominium_id'], 'd' => $asOf, 'm' => $until]);
            [$count, $sum] = $paid->fetch(PDO::FETCH_NUM);
            $payload = ['until_competence' => $until, 'paid_entries' => (int)$count, 'paid_cents' => (int)$sum];
            return $this->store($user, $unit, $kind, $asOf, $reference, 'clear', (int)$sum, $payload);
        }

        $stmt = $this->pdo->prepare("SELECT id, description, competence, due_on, amount_cents FROM erp_entries
            WHERE unit_id = :u AND condominium_id = :c AND nature = 'receita' AND status = 'active' AND deleted_at IS NULL
                AND (paid_on IS NULL OR paid_on > :d)
            ORDER BY due_on, id");
        // ADR 0105: a situação é a da data de referência (paga depois dela conta como em aberto) e só com
        // as contas do condomínio da unidade.
        $stmt->execute(['u' => $unit['id'], 'c' => $unit['condominium_id'], 'd' => $asOf]);
        $parts = self::split($stmt->fetchAll(PDO::FETCH_ASSOC), $asOf);

        // Encargos das vencidas pela regra do condomínio (ADR 0040).
        $rules = new BillingRules($this->pdo, $this->scope);
        $rule = $rules->rule((int)$unit['condominium_id']);
        $rates = $parts['overdue'] === [] ? [] : $rules->rates('IPCA', substr((string)$parts['overdue'][0]['due_on'], 0, 7), substr($asOf, 0, 7));
        $overdue = [];
        $charges = 0;
        foreach ($parts['overdue'] as $row) {
            $c = LateCharges::compute((int)$row['amount_cents'], (string)$row['due_on'], $asOf, $rule, $rates);
            $overdue[] = ['entry_id' => (int)$row['id'], 'description' => (string)$row['description'], 'competence' => (string)$row['competence'],
                'due_on' => (string)$row['due_on'], 'amount_cents' => (int)$row['amount_cents']] + $c;
            $charges += $c['charges_cents'];
        }
        $upcoming = array_map(static fn (array $r): array => ['entry_id' => (int)$r['id'], 'description' => (string)$r['description'],
            'competence' => (string)$r['competence'], 'due_on' => (string)$r['due_on'], 'amount_cents' => (int)$r['amount_cents']], $parts['upcoming']);
        $hasDebts = $overdue !== [];

        // ADR 0638: certidão negativa nunca sai com débito, nem com data de referência antiga quando hoje há débito.
        if ($kind === 'debt_certificate') {
            $today = $asOf === date('Y-m-d') ? null : $this->overdueSummary((int)$unit['id'], (int)$unit['condominium_id'], date('Y-m-d'));
            if ($hasDebts || ($today !== null && $today['count'] > 0)) {
                $count = $hasDebts ? count($overdue) : $today['count'];
                $cents = $hasDebts ? $parts['overdue_cents'] + $charges : $today['cents'];
                Audit::record('refuse', 'erp_unit_documents', null, null, ['kind' => $kind, 'unit_id' => (int)$unit['id'], 'as_of' => $asOf,
                    'reason' => 'overdue_debts', 'overdue_count' => $count, 'overdue_cents' => $cents, 'by' => (int)$user->id]);
                throw new DebtCertificateBlocked($count, $cents);
            }
        }

        if ($kind === 'delinquency_declaration' && !$hasDebts) {
            throw new DomainException('A unidade não tem contas vencidas em aberto nesta data.');
        }
        if ($kind === 'consent_letter') {
            if ($hasDebts) {
                throw new DomainException('A unidade tem contas vencidas em aberto. A carta de anuência exige não haver débitos vencidos.');
            }
            $purpose = is_string($input['purpose'] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', $input['purpose'])) : '';
            if (mb_strlen($purpose) < 5 || mb_strlen($purpose) > 40) {
                throw new InvalidArgumentException('Informe a finalidade da carta de anuência (5 a 40 caracteres, ex.: venda da unidade).');
            }
            $reference = $purpose;
        }
        $payload = ['overdue' => $overdue, 'upcoming' => $upcoming, 'overdue_cents' => $parts['overdue_cents'], 'charges_cents' => $charges,
            'upcoming_cents' => $parts['upcoming_cents'], 'rule' => $rule,
            'missing_index' => array_values(array_unique(array_merge([], ...array_map(static fn (array $o): array => $o['missing_index'], $overdue))))];
        if ($kind === 'debt_certificate') {
            // ADR 0779: Termo de nada consta com o condomínio e os proprietários da unidade na data.
            $payload['condominium'] = $this->condominium((int)$unit['condominium_id']);
            $payload['owners'] = $this->owners((int)$unit['id'], (int)$unit['condominium_id'], $asOf);
        }
        $document = $this->store($user, $unit, $kind, $asOf, $reference, $hasDebts ? 'debts' : 'clear', $parts['overdue_cents'] + $charges, $payload);
        if ($kind === 'debt_certificate') {
            try {
                (new \Source\Services\Resident\ResidentCertificates($this->pdo, $this))->fulfil($user, $document);
            } catch (\Throwable $error) {
                // A certidão já está gravada; o pedido fica aberto para a equipe responder à mão.
                \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'cnd_request_fulfil_failed', 'document_id' => $document['id']]);
            }
        }
        return $document;
    }

    /** Documentos da unidade que saem assinados com certificado digital (ADR 0828). */
    public const SIGNABLE_KINDS = ['debt_certificate', 'tenant_quittance'];

    /**
     * Folha em papel timbrado da certidão de débitos (Termo de nada consta) ou da declaração de quitação do inquilino, para
     * assinar com certificado digital (ADR 0828). Só documento válido; a certidão nunca sai com débito (ADR 0638): confere de
     * novo hoje, porque pode ter vencido conta depois da emissão.
     *
     * @return array{condominium_id:int, title:string, doc:array}
     */
    public function signable(User $user, string $kind, int $documentId): array
    {
        $doc = $this->find($user, $documentId);
        if ($doc['kind'] !== $kind || !in_array($kind, self::SIGNABLE_KINDS, true)) {
            throw new RegistryNotFound();
        }
        if ($doc['status'] === 'cancelled') {
            throw new DomainException('Este documento foi cancelado. Emita um novo.');
        }
        if ($kind === 'debt_certificate') {
            if ($doc['result'] !== 'clear') {
                throw new DomainException('Esta certidão mostra débitos. Só a certidão negativa (nada consta) sai assinada.');
            }
            $today = $this->overdueSummary((int)$doc['unit_id'], (int)$doc['condominium_id'], date('Y-m-d'));
            if ($today['count'] > 0) {
                Audit::record('refuse', 'erp_signed_documents', null, null, ['kind' => $kind, 'source_id' => $documentId,
                    'reason' => 'overdue_debts', 'overdue_count' => $today['count'], 'by' => (int)$user->id]);
                throw new DebtCertificateBlocked($today['count'], $today['cents']);
            }
        }
        return ['condominium_id' => (int)$doc['condominium_id'], 'title' => $doc['kind_label'] . ' nº ' . (int)$doc['id'] . ' · ' . $doc['unit_label'],
            'doc' => self::signableSheet($doc, DocumentVerification::configuredBase())];
    }

    /**
     * Texto da folha assinada (regra pura): o mesmo modelo da tela (ADR 0779), em HTML simples para o papel timbrado.
     *
     * @param array $doc documento com content (load/find)
     */
    public static function signableSheet(array $doc, ?string $verifyBase = null): array
    {
        $e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $content = is_array($doc['content'] ?? null) ? $doc['content'] : [];
        $condo = is_array($content['condominium'] ?? null) ? $content['condominium'] : [];
        $condoName = (string)(($condo['name'] ?? '') !== '' ? $condo['name'] : $doc['condominium_name']);
        $intro = 'Na qualidade de administradora do <strong>' . $e($condoName) . '</strong>'
            . (($condo['document'] ?? null) ? ', inscrito no CNPJ sob nº <strong>' . $e($condo['document']) . '</strong>' : '')
            . (($condo['address'] ?? '') !== '' ? ', situado à <strong>' . $e($condo['address']) . '</strong>' : '')
            . ', declaramos, para os devidos fins e a quem interessar possa, que ';
        $until = self::longDate((string)$doc['as_of']);
        $brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
        $html = '';
        if ($doc['kind'] === 'debt_certificate') {
            $title = 'TERMO DE NADA CONSTA';
            $owners = implode(' e ', array_map(static fn (array $o): string => '<strong>' . $e(mb_strtoupper((string)$o['name'])) . '</strong>'
                . (($o['document'] ?? null) ? ', portador(a) do CPF/CNPJ nº <strong>' . $e($o['document']) . '</strong>' : ''), (array)($content['owners'] ?? [])));
            $html .= '<p>' . $intro . 'a unidade <strong>' . $e($doc['unit_label']) . '</strong>' . ($owners !== '' ? ', de propriedade de ' . $owners : '')
                . ', encontra-se quite com todas as obrigações condominiais até <strong>' . $e($until) . '</strong>.</p>'
                . '<p>Declaramos que, até a referida data, não constam débitos condominiais de qualquer natureza vinculados à unidade mencionada.</p>'
                . '<p>O presente termo é emitido nos termos do parágrafo único do artigo 4º da Lei nº 4.591/64, alterado pela Lei nº 7.182/84, e do artigo 1.345 do Código Civil, sendo válido exclusivamente até <strong>'
                . $e($until) . '</strong>, não abrangendo valores que venham a ser constituídos após essa data.</p>';
        } else {
            $title = 'DECLARAÇÃO DE QUITAÇÃO DO INQUILINO';
            $tenant = is_array($content['tenant'] ?? null) ? $content['tenant'] : [];
            $html .= '<p>' . $intro . '<strong>' . $e(mb_strtoupper((string)($tenant['name'] ?? ''))) . '</strong>'
                . (($tenant['document'] ?? null) ? ', CPF/CNPJ nº <strong>' . $e($tenant['document']) . '</strong>' : '')
                . ', inquilino(a) da unidade <strong>' . $e($doc['unit_label']) . '</strong>, cumpriu todas as cotas condominiais sob sua responsabilidade com vencimento entre <strong>'
                . $e(self::longDate((string)($content['since'] ?? ''))) . '</strong> e <strong>' . $e(self::longDate((string)($content['until'] ?? ''))) . '</strong>, num total de '
                . (int)($content['paid_entries'] ?? 0) . ' conta(s) paga(s), no valor de ' . $e($brl((int)($content['paid_cents'] ?? 0)))
                . ', conforme os registros da administradora em ' . $e(date('d/m/Y', (int)strtotime((string)$doc['as_of']))) . '.</p>'
                . '<p>Consideram-se de responsabilidade do inquilino as despesas ordinárias de condomínio cobradas em seu nome no período da locação (artigo 23, inciso XII e § 1º, da Lei nº 8.245/91).</p>';
            $entries = (array)($content['entries'] ?? []);
            if ($entries !== []) {
                $html .= '<p><strong>Contas pagas pelo inquilino</strong></p><ul>' . implode('', array_map(static fn (array $p): string => '<li>' . $e($p['description'] ?? '')
                    . ' · competência ' . $e(substr((string)($p['competence'] ?? ''), 5, 2) . '/' . substr((string)($p['competence'] ?? ''), 0, 4))
                    . ' · pago em ' . $e(date('d/m/Y', (int)strtotime((string)($p['paid_on'] ?? 'now')))) . ' · ' . $e($brl((int)($p['amount_cents'] ?? 0))) . '</li>', $entries)) . '</ul>';
            }
            $html .= '<p>Esta declaração refere-se exclusivamente às obrigações do inquilino acima identificado e <strong>não é certidão negativa de débitos da unidade</strong>. '
                . 'Não atesta a situação das despesas de responsabilidade do proprietário (despesas extraordinárias, artigo 22, inciso X, da Lei nº 8.245/91, acordos e períodos fora da locação), '
                . 'que acompanham a unidade (artigo 1.345 do Código Civil). Válida até ' . $e($until) . '.</p>';
        }
        $city = trim((string)($condo['city'] ?? ''));
        $code = (string)($doc['verification_display'] ?? '');
        $footer = ucfirst(mb_strtolower((string)$doc['kind_label'])) . ' nº ' . (int)$doc['id'] . '. Código de verificação ' . $code;
        $verify = $verifyBase !== null && $code !== '' ? DocumentVerification::footer((string)($doc['verification_code'] ?? $code), $verifyBase) : null;
        $footer .= $verify !== null ? ': confira em ' . $verify['address'] . '.' : '.';
        return ['condominium' => 'CONDOMÍNIO ' . mb_strtoupper($condoName), 'title' => $title,
            'date' => ($city !== '' ? $city : $condoName) . ', ' . self::longDate(substr((string)($doc['issued_at'] ?? $doc['as_of']), 0, 10)),
            'body_html' => $html, 'footnote' => $footer];
    }

    /** "11 de dezembro de 2026" ("1º" no primeiro dia), como no modelo da Connect. */
    public static function longDate(string $value): string
    {
        $t = strtotime($value);
        if ($value === '' || $t === false) {
            return '—';
        }
        $months = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $day = (int)date('j', $t);
        return ($day === 1 ? '1º' : $day) . ' de ' . $months[(int)date('n', $t) - 1] . ' de ' . date('Y', $t);
    }

    /** Documento pelo código (verificação de autenticidade), dentro do escopo do usuário. */
    public function verify(User $user, string $code): array
    {
        $normalized = self::normalizeCode($code);
        if ($normalized === null) {
            throw new RegistryNotFound();
        }
        $stmt = $this->pdo->prepare('SELECT id FROM erp_unit_documents WHERE verification_code = :c');
        $stmt->execute(['c' => $normalized]);
        $id = $stmt->fetchColumn();
        if ($id === false) {
            throw new RegistryNotFound();
        }
        return $this->find($user, (int)$id);
    }

    /**
     * Recibo (AP-040): contas a receber pagas da unidade. Recusa conta em aberto, cancelada, de outra
     * unidade ou que já tem recibo válido. Grava o recibo e as contas cobertas na mesma transação.
     */
    private function receipt(User $user, array $unit, string $asOf, mixed $rawIds): array
    {
        $ids = is_array($rawIds) ? array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn (int $i): bool => $i > 0))) : [];
        if ($ids === [] || count($ids) > 60) {
            throw new InvalidArgumentException('Escolha de 1 a 60 contas pagas para o recibo.');
        }
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT e.id, e.description, e.competence, e.due_on, e.paid_on, e.amount_cents, e.unit_id, e.nature, e.status, e.deleted_at,
                    b.name AS bank_account FROM erp_entries e LEFT JOIN erp_bank_accounts b ON b.id = e.bank_account_id
                WHERE e.id IN (' . implode(',', $ids) . ') AND e.condominium_id = :c ORDER BY e.paid_on, e.id FOR UPDATE');
            // Só contas do condomínio da unidade: id de outro condomínio responde como inexistente e não é travado (ADR 0062).
            $stmt->execute(['c' => (int)$unit['condominium_id']]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== count($ids)) {
                throw new InvalidArgumentException('Alguma conta escolhida não existe.');
            }
            foreach ($rows as $row) {
                if ((int)$row['unit_id'] !== (int)$unit['id'] || $row['nature'] !== 'receita' || $row['deleted_at'] !== null || $row['status'] !== 'active') {
                    throw new InvalidArgumentException('O recibo só cobre contas a receber válidas desta unidade.');
                }
                if ($row['paid_on'] === null || $row['paid_on'] > $asOf) {
                    throw new DomainException("A conta \"{$row['description']}\" não está paga nesta data. Recibo só de conta paga.");
                }
            }
            $taken = $this->pdo->query("SELECT de.entry_id FROM erp_unit_document_entries de JOIN erp_unit_documents d ON d.id = de.document_id
                WHERE d.status = 'issued' AND de.entry_id IN (" . implode(',', $ids) . ') LIMIT 1')->fetchColumn();
            if ($taken !== false) {
                throw new DomainException('Uma das contas já tem recibo válido. Cancele o recibo anterior para emitir outro.');
            }
            $entries = array_map(static fn (array $r): array => ['entry_id' => (int)$r['id'], 'description' => (string)$r['description'],
                'competence' => (string)$r['competence'], 'due_on' => (string)$r['due_on'], 'paid_on' => (string)$r['paid_on'],
                'amount_cents' => (int)$r['amount_cents'], 'bank_account' => $r['bank_account']], $rows);
            $total = array_sum(array_column($entries, 'amount_cents'));
            $document = $this->store($user, $unit, 'receipt', $asOf, sprintf('%d conta(s)', count($entries)), 'clear', $total,
                ['entries' => $entries, 'paid_cents' => $total]);
            $link = $this->pdo->prepare('INSERT INTO erp_unit_document_entries (document_id, entry_id) VALUES (:d, :e)');
            foreach ($ids as $id) {
                $link->execute(['d' => $document['id'], 'e' => $id]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        return $document;
    }

    /**
     * Declaração de quitação do inquilino (ADR 0779). O inquilino precisa ser vínculo "inquilino" desta unidade. O
     * período vai do início (o "desde" informado, nunca antes do início da locação no cadastro) até o fim da locação ou a
     * data de referência. Contas do inquilino: as da regra do ADR 0683 (ResidentPortal::payerFilter). Recusa com
     * alguma vencida em aberto na data ou sem nenhuma paga no período.
     */
    private function tenantQuittance(User $user, array $unit, string $asOf, array $input): array
    {
        $tenantId = (int)filter_var($input['tenant_id'] ?? 0, FILTER_VALIDATE_INT);
        $stmt = $this->pdo->prepare("SELECT id, name, document, starts_on, ends_on FROM erp_residents
            WHERE id = :id AND unit_id = :u AND condominium_id = :c AND relationship = 'tenant' AND deleted_at IS NULL");
        $stmt->execute(['id' => $tenantId, 'u' => $unit['id'], 'c' => $unit['condominium_id']]);
        $tenant = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($tenant)) {
            throw new InvalidArgumentException('Escolha um inquilino cadastrado nesta unidade.');
        }
        [$since, $until] = self::tenantPeriod($tenant['starts_on'] ?? null, $tenant['ends_on'] ?? null, $asOf, $input['since'] ?? null);
        [$filter, $params] = \Source\Services\Resident\ResidentPortal::payerFilter(['relationship' => 'tenant', 'resident_id' => (int)$tenant['id']]);
        $rows = $this->pdo->prepare("SELECT e.id, e.description, e.competence, e.due_on, e.paid_on, e.amount_cents FROM erp_entries e
            WHERE e.unit_id = :u AND e.condominium_id = :c AND e.nature = 'receita' AND e.status = 'active' AND e.deleted_at IS NULL
                AND e.due_on >= :since AND e.due_on <= :until{$filter}
            ORDER BY e.due_on, e.id");
        $rows->execute(['u' => $unit['id'], 'c' => $unit['condominium_id'], 'since' => $since, 'until' => $until] + $params);
        $split = self::tenantEntries($rows->fetchAll(PDO::FETCH_ASSOC), $asOf);
        if ($split['overdue'] !== []) {
            Audit::record('refuse', 'erp_unit_documents', null, null, ['kind' => 'tenant_quittance', 'unit_id' => (int)$unit['id'], 'tenant_id' => (int)$tenant['id'],
                'as_of' => $asOf, 'reason' => 'overdue_debts', 'overdue_count' => count($split['overdue']), 'overdue_cents' => $split['overdue_cents'], 'by' => (int)$user->id]);
            throw new DomainException(sprintf('O inquilino tem %d conta(s) vencida(s) em aberto (%s). A declaração de quitação não é emitida enquanto houver conta dele em aberto.',
                count($split['overdue']), 'R$ ' . number_format($split['overdue_cents'] / 100, 2, ',', '.')));
        }
        if ($split['paid'] === []) {
            throw new DomainException('Não há contas pagas pelo inquilino nesse período. Confira se as contas estão em nome dele (pagador) ou se a unidade tem o inquilino como responsável pela cobrança.');
        }
        $payload = ['tenant' => ['name' => (string)$tenant['name'], 'document' => self::formatDocument($tenant['document'] ?? null)],
            'since' => $since, 'until' => $until, 'entries' => $split['paid'], 'paid_entries' => count($split['paid']), 'paid_cents' => $split['paid_cents'],
            'condominium' => $this->condominium((int)$unit['condominium_id'])];
        $reference = mb_substr('Inquilino: ' . (string)$tenant['name'], 0, 40);
        return $this->store($user, $unit, 'tenant_quittance', $asOf, $reference, 'clear', $split['paid_cents'], $payload);
    }

    /**
     * Período da declaração do inquilino (regra pura): [início, fim]. Início = o "desde" informado (AAAA-MM-DD) ou o
     * início da locação no cadastro; nunca antes do início do cadastro. Fim = o fim da locação, se já passou, senão a data
     * de referência.
     *
     * @return array{0:string, 1:string}
     */
    public static function tenantPeriod(?string $startsOn, ?string $endsOn, string $asOf, mixed $since = null): array
    {
        $valid = static function (mixed $v): ?string {
            if (!is_string($v) || $v === '') {
                return null;
            }
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            return $d !== false && $d->format('Y-m-d') === $v ? $v : null;
        };
        $start = $valid($since) ?? $valid($startsOn);
        if ($start === null) {
            throw new InvalidArgumentException('Informe desde quando o inquilino está na unidade (início da locação no cadastro ou o campo Desde).');
        }
        $registered = $valid($startsOn);
        if ($registered !== null && $start < $registered) {
            throw new InvalidArgumentException('O início não pode ser antes do início da locação no cadastro (' . date('d/m/Y', (int)strtotime($registered)) . ').');
        }
        $end = $valid($endsOn);
        $until = $end !== null && $end < $asOf ? $end : $asOf;
        if ($start > $until) {
            throw new InvalidArgumentException('O início da locação é depois do fim do período (' . date('d/m/Y', (int)strtotime($until)) . ').');
        }
        return [$start, $until];
    }

    /**
     * Contas do inquilino no período (regra pura): pagas até a data (entram na declaração) e vencidas em aberto (barram).
     * Conta que vence na própria data e ainda não foi paga não é atraso e fica de fora.
     *
     * @param list<array{id:int|string, description:string, competence:string, due_on:string, paid_on:?string, amount_cents:int|string}> $rows
     * @return array{paid:list<array>, paid_cents:int, overdue:list<array>, overdue_cents:int}
     */
    public static function tenantEntries(array $rows, string $asOf): array
    {
        $out = ['paid' => [], 'paid_cents' => 0, 'overdue' => [], 'overdue_cents' => 0];
        foreach ($rows as $r) {
            $paid = $r['paid_on'] !== null && (string)$r['paid_on'] <= $asOf;
            $item = ['entry_id' => (int)$r['id'], 'description' => (string)$r['description'], 'competence' => (string)$r['competence'],
                'due_on' => (string)$r['due_on'], 'paid_on' => $paid ? (string)$r['paid_on'] : null, 'amount_cents' => (int)$r['amount_cents']];
            if ($paid) {
                $out['paid'][] = $item;
                $out['paid_cents'] += $item['amount_cents'];
            } elseif ((string)$r['due_on'] < $asOf) {
                $out['overdue'][] = $item;
                $out['overdue_cents'] += $item['amount_cents'];
            }
        }
        return $out;
    }

    /** CPF (11 dígitos) ou CNPJ (14) com pontuação; outro valor sai como veio, vazio = null (regra pura). */
    public static function formatDocument(?string $document): ?string
    {
        $digits = (string)preg_replace('/\D+/', '', (string)$document);
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) === 11) {
            return (string)preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $digits);
        }
        if (strlen($digits) === 14) {
            return (string)preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $digits);
        }
        return trim((string)$document);
    }

    /** Endereço do condomínio no formato do Termo de nada consta (regra pura): "RUA X, 162, BAIRRO, 36401-205, Cidade - UF". */
    public static function condominiumAddress(array $c): string
    {
        $zip = preg_replace('/\D+/', '', (string)($c['zip_code'] ?? ''));
        $street = trim((string)($c['street'] ?? ''));
        $parts = array_filter([
            $street !== '' ? trim($street . (trim((string)($c['number'] ?? '')) !== '' ? ', ' . trim((string)$c['number']) : '')) : '',
            trim((string)($c['complement'] ?? '')), trim((string)($c['district'] ?? '')),
            strlen((string)$zip) === 8 ? substr((string)$zip, 0, 5) . '-' . substr((string)$zip, 5) : '',
            trim(trim((string)($c['city'] ?? '')) . (trim((string)($c['state'] ?? '')) !== '' ? ' - ' . strtoupper(trim((string)$c['state'])) : ''), ' -'),
        ], static fn (string $p): bool => $p !== '');
        return implode(', ', $parts);
    }

    /** Nome, CNPJ, endereço e cidade do condomínio para o texto dos documentos (ADR 0779). */
    private function condominium(int $condominiumId): array
    {
        $stmt = $this->pdo->prepare('SELECT name, document, street, number, complement, district, city, state, zip_code FROM condominiums WHERE id = :id');
        $stmt->execute(['id' => $condominiumId]);
        $c = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['name' => (string)($c['name'] ?? ''), 'document' => self::formatDocument($c['document'] ?? null),
            'address' => self::condominiumAddress($c), 'city' => trim((string)($c['city'] ?? '')), 'district' => trim((string)($c['district'] ?? ''))];
    }

    /**
     * Inquilinos do condomínio para o seletor da declaração (ADR 0779): vínculos "inquilino" com unidade, atuais e
     * antigos (a imobiliária costuma pedir na saída), dentro do escopo. Fora do escopo = lista vazia.
     *
     * @return list<array{id:int, name:string, unit_id:int, unit_label:string, starts_on:?string, ends_on:?string, active:bool}>
     */
    public function tenants(User $user, int $condominiumId): array
    {
        if (!$this->scope->canAccess($user, $condominiumId)) {
            return [];
        }
        $stmt = $this->pdo->prepare("SELECT r.id, r.name, r.unit_id, u.label AS unit_label, r.starts_on, r.ends_on, r.status FROM erp_residents r
            JOIN erp_units u ON u.id = r.unit_id AND u.deleted_at IS NULL
            WHERE r.condominium_id = :c AND r.relationship = 'tenant' AND r.deleted_at IS NULL ORDER BY u.label, r.status, r.name");
        $stmt->execute(['c' => $condominiumId]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'unit_id' => (int)$r['unit_id'],
            'unit_label' => (string)$r['unit_label'], 'starts_on' => $r['starts_on'], 'ends_on' => $r['ends_on'], 'active' => $r['status'] === 'active'],
            $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Proprietários da unidade na data (vínculo ativo, dentro do início e do fim), com o CPF/CNPJ formatado. */
    private function owners(int $unitId, int $condominiumId, string $asOf): array
    {
        $stmt = $this->pdo->prepare("SELECT name, document FROM erp_residents WHERE unit_id = :u AND condominium_id = :c AND relationship = 'owner'
            AND status = 'active' AND deleted_at IS NULL AND (starts_on IS NULL OR starts_on <= :d) AND (ends_on IS NULL OR ends_on >= :d2) ORDER BY id");
        $stmt->execute(['u' => $unitId, 'c' => $condominiumId, 'd' => $asOf, 'd2' => $asOf]);
        return array_map(static fn (array $r): array => ['name' => (string)$r['name'], 'document' => self::formatDocument($r['document'] ?? null)],
            $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function cancel(User $user, int $documentId, string $reason): array
    {
        $document = $this->row($user, $documentId);
        $reason = trim((string)preg_replace('/\s+/u', ' ', $reason));
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('Informe o motivo do cancelamento (5 a 255 caracteres).');
        }
        if ($document['status'] !== 'issued') {
            throw new DomainException('O documento já está cancelado.');
        }
        $update = $this->pdo->prepare("UPDATE erp_unit_documents SET status = 'cancelled', cancelled_by = :u, cancelled_at = NOW(), cancel_reason = :r WHERE id = :id AND status = 'issued'");
        $update->execute(['u' => (int)$user->id, 'r' => $reason, 'id' => $documentId]);
        if ($update->rowCount() === 0) {
            throw new DomainException('O documento já está cancelado.');   // cancelado em paralelo (ADR 0105)
        }
        Audit::record('update', 'erp_unit_documents', $documentId, ['status' => 'issued'], ['status' => 'cancelled', 'cancel_reason' => $reason]);
        return $this->find($user, $documentId);
    }

    /** @return array{data:list<array>, total:int, page:int, per_page:int, pages:int} */
    public function list(User $user, ?int $condominiumId = null, array $filters = []): array
    {
        $ids = array_map('intval', $this->scope->allowedIds($user));
        if ($condominiumId !== null) {
            $ids = in_array($condominiumId, $ids, true) ? [$condominiumId] : [];
        }
        $perPage = 25;
        $page = max(1, (int)(filter_var($filters['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
        if ($ids === []) {
            return ['data' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage, 'pages' => 0];
        }
        $where = 'd.condominium_id IN (' . implode(',', $ids) . ')';
        $params = [];
        if (is_string($filters['kind'] ?? null) && isset(self::ALL_KINDS[$filters['kind']])) {
            $kinds = self::PAGE_KINDS[$filters['kind']] ?? [$filters['kind']];
            $where .= ' AND d.kind IN (' . implode(',', array_map(static fn (int $i): string => ':k' . $i, array_keys($kinds))) . ')';
            foreach ($kinds as $i => $k) {
                $params['k' . $i] = $k;
            }
        }
        $unit = filter_var($filters['unit_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($unit !== false && $unit !== null) {
            $where .= ' AND d.unit_id = :u';
            $params['u'] = $unit;
        }
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM erp_unit_documents d WHERE {$where}");
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare("SELECT d.*, c.name AS condominium_name, u.label AS unit_label FROM erp_unit_documents d
            JOIN condominiums c ON c.id = d.condominium_id JOIN erp_units u ON u.id = d.unit_id
            WHERE {$where} ORDER BY d.created_at DESC, d.id DESC LIMIT {$perPage} OFFSET {$offset}");
        $stmt->execute($params);
        return ['data' => array_map(fn (array $r): array => $this->present($r, false), $stmt->fetchAll(PDO::FETCH_ASSOC)),
            'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => (int)ceil($total / $perPage)];
    }

    public function find(User $user, int $documentId): array
    {
        $this->row($user, $documentId);
        return $this->load($documentId);
    }

    private function store(User $user, array $unit, string $kind, string $asOf, ?string $reference, string $result, int $totalCents, array $payload): array
    {
        $payload += ['unit_label' => (string)$unit['label'], 'condominium_name' => (string)$unit['condominium_name']];
        for ($attempt = 0; ; $attempt++) {
            $code = self::newCode();
            try {
                $this->pdo->prepare('INSERT INTO erp_unit_documents (condominium_id, unit_id, kind, as_of, reference, result, total_cents, payload_json, verification_code, issued_by)
                    VALUES (:c, :u, :k, :d, :r, :res, :t, :p, :code, :by)')->execute([
                    'c' => $unit['condominium_id'], 'u' => $unit['id'], 'k' => $kind, 'd' => $asOf, 'r' => $reference, 'res' => $result,
                    't' => $totalCents, 'p' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'code' => $code, 'by' => (int)$user->id,
                ]);
                break;
            } catch (PDOException $error) {
                if (($error->errorInfo[1] ?? null) !== 1062 || $attempt >= 3) {
                    throw $error;
                }
            }
        }
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_unit_documents', $id, null, ['kind' => $kind, 'unit_id' => (int)$unit['id'], 'as_of' => $asOf, 'result' => $result, 'total_cents' => $totalCents]);
        return $this->load($id);
    }

    private function unit(User $user, int $unitId): array
    {
        $stmt = $this->pdo->prepare('SELECT u.id, u.condominium_id, u.label, c.name AS condominium_name FROM erp_units u
            JOIN condominiums c ON c.id = u.condominium_id WHERE u.id = :id AND u.deleted_at IS NULL');
        $stmt->execute(['id' => $unitId]);
        $unit = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($unit) || !$this->scope->canAccess($user, (int)$unit['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $unit;
    }

    private function row(User $user, int $documentId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_unit_documents WHERE id = :id');
        $stmt->execute(['id' => $documentId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $row;
    }

    private function present(array $row, bool $withPayload): array
    {
        $out = [
            'id' => (int)$row['id'], 'condominium_id' => (int)$row['condominium_id'], 'condominium_name' => $row['condominium_name'] ?? null,
            'unit_id' => (int)$row['unit_id'], 'unit_label' => $row['unit_label'] ?? null,
            'kind' => (string)$row['kind'], 'kind_label' => self::ALL_KINDS[$row['kind']] ?? (string)$row['kind'],
            'as_of' => (string)$row['as_of'], 'reference' => $row['reference'], 'result' => (string)$row['result'],
            'total_cents' => (int)$row['total_cents'], 'verification_code' => (string)$row['verification_code'],
            'verification_display' => implode('-', str_split((string)$row['verification_code'], 4)),
            'status' => (string)$row['status'], 'issued_at' => $row['created_at'],
            'cancelled_at' => $row['cancelled_at'], 'cancel_reason' => $row['cancel_reason'],
        ];
        if ($withPayload) {
            $out['content'] = json_decode((string)$row['payload_json'], true);
        }
        return $out;
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Banking\BankCharges;
use Source\Services\Erp\ErpSettings;
use Source\Services\Erp\NotificationOutbox;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\AppLogger;
use Source\Support\Audit;
use Source\Support\TestMode;

/**
 * Motor da NFS-e do condomínio para quem paga a taxa (ADR 0764): um só motor, pela API da NFS-e Nacional, com o
 * certificado A1 de cada condomínio.
 *
 * 1. collect(): acha as cobranças pagas (boleto pago, ou conta a receber da unidade baixada sem boleto) a partir do
 *    início das notas do condomínio e cria uma nota por cobrança (source_key evita nota em dobro). Só nos condomínios
 *    em "regime regular": nos outros as taxas não têm nota (esclarecimento da Receita e do CGIBS de 27/11/2026).
 *    Com o momento "manual", a nota fica esperando alguém clicar em Emitir.
 * 2. issue(): confere o que falta (chave ligada, certificado, códigos do contador, CPF/CNPJ do pagador, imóvel),
 *    monta a DPS, assina, envia e guarda a resposta. Falta de dado = "bloqueada" com o que falta, e a próxima rodada
 *    tenta de novo sozinha; recusa da Receita = "recusada" com o erro, e só sai de novo pelo Tentar de novo.
 * 3. Autorizada: o pagador recebe o e-mail da nota (nfse.issued) com o número e a chave de acesso.
 *
 * O ambiente vem do Modo de teste do Studio: produção restrita (teste) até o Admin global passar para produção, e só
 * no servidor de produção. Nada sai com a chave nfse.enabled desligada.
 */
final class CondominiumNfse
{
    public const STATUSES = ['waiting' => 'Esperando Emitir', 'pending' => 'Na fila', 'blocked' => 'Falta dado', 'issued' => 'Emitida',
        'rejected' => 'Recusada pela Receita', 'failed' => 'Sem resposta, vai de novo', 'cancelled' => 'Cancelada'];
    public const MAX_ATTEMPTS = 6;
    public const EVENT = 'nfse.issued';

    private PDO $pdo;
    private CondominiumScope $scope;
    private NfseProfiles $profiles;
    private NfseCertificates $certificates;
    private NationalNfseClient $client;
    private DateTimeImmutable $now;

    public function __construct(?PDO $pdo = null, ?NationalNfseClient $client = null, ?NfseCertificates $certificates = null, ?DateTimeImmutable $now = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = new CondominiumScope($this->pdo);
        $this->profiles = new NfseProfiles($this->pdo, $this->scope);
        $this->certificates = $certificates ?? new NfseCertificates($this->pdo, null, $this->scope);
        $this->client = $client ?? new NationalNfseClient();
        $this->now = $now ?? new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    }

    public const RESIDENTS_KEY = 'nfse.residents_enabled';

    /**
     * Sai nota para morador? Precisa das duas chaves: a geral das notas (Studio › Modo de teste) e a "Nota para
     * moradores" (Condomínios › Nota fiscal, ADR 0808), que nasce desligada para não emitir nota que não é devida.
     */
    public function enabled(): bool
    {
        return ErpSettings::value($this->pdo, null, 'nfse.enabled') === true && $this->residentsEnabled();
    }

    /** Chave "Nota para moradores" (proprietários e inquilinos). */
    public function residentsEnabled(): bool
    {
        return ErpSettings::value($this->pdo, null, self::RESIDENTS_KEY) === true;
    }

    /** Ambiente das notas: produção só com a chave do Studio e no servidor de produção. */
    public static function environment(): string
    {
        return TestMode::nfseProduction() ? 'production' : 'restricted';
    }

    /** Rodada do cron: cria as notas das cobranças pagas e envia as da fila. @return array<string, int|string> */
    public function run(int $limit = 50): array
    {
        $summary = ['environment' => self::environment(), 'created' => 0, 'issued' => 0, 'blocked' => 0, 'rejected' => 0, 'failed' => 0];
        if (!$this->enabled()) {
            return $summary + ['skipped' => $this->residentsEnabled() ? 'notas desligadas' : 'nota para moradores desligada'];
        }
        $summary['created'] = $this->collect();
        $stmt = $this->pdo->prepare("SELECT id FROM erp_nfse_documents WHERE environment = :e AND (status IN ('pending', 'blocked')
                OR (status = 'failed' AND attempts < :max AND updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE))) ORDER BY id LIMIT " . max(1, min($limit, 200)));
        $stmt->execute(['e' => self::environment(), 'max' => self::MAX_ATTEMPTS]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $result = $this->issue((int)$id);
            if (isset($summary[$result['status']])) {
                $summary[$result['status']]++;
            }
        }
        return $summary;
    }

    /**
     * Cria as notas das cobranças pagas que ainda não têm nota (condomínios em regime regular).
     *
     * @return int quantas criou
     */
    public function collect(?int $onlyCondominium = null): int
    {
        $environment = self::environment();
        $profiles = $this->pdo->query("SELECT condominium_id, starts_on, issue_moment FROM erp_nfse_profiles WHERE situation = 'regular_opt_in'")->fetchAll(PDO::FETCH_ASSOC);
        $created = 0;
        $insert = $this->pdo->prepare('INSERT IGNORE INTO erp_nfse_documents (condominium_id, unit_id, entry_id, charge_id, source_key, taker_resident_id, environment, amount_cents, paid_on, status, message)
            VALUES (:c, :u, :e, :ch, :k, :t, :env, :a, :p, :s, :m)');
        foreach ($profiles as $profile) {
            $condominium = (int)$profile['condominium_id'];
            if ($onlyCondominium !== null && $condominium !== $onlyCondominium) {
                continue;
            }
            foreach ($this->paidSources($condominium, (string)$profile['starts_on'], $environment) as $source) {
                $waiting = $profile['issue_moment'] === 'manual';
                $insert->execute(['c' => $condominium, 'u' => $source['unit_id'], 'e' => $source['entry_id'], 'ch' => $source['charge_id'], 'k' => $source['source_key'],
                    't' => $this->taker((int)$source['entry_id']), 'env' => $environment, 'a' => $source['amount_cents'], 'p' => $source['paid_on'],
                    's' => $waiting ? 'waiting' : 'pending', 'm' => $waiting ? 'Esperando alguém clicar em Emitir.' : null]);
                $created += $insert->rowCount();
            }
        }
        return $created;
    }

    /**
     * Cobranças pagas sem nota: cada boleto pago vira uma nota com todas as contas dele e a multa; conta da unidade
     * baixada sem boleto vira uma nota sozinha.
     *
     * @return list<array{source_key:string, entry_id:int, charge_id:?int, unit_id:?int, amount_cents:int, paid_on:string}>
     */
    private function paidSources(int $condominiumId, string $startsOn, string $environment): array
    {
        $out = [];
        $charges = $this->pdo->prepare("SELECT ch.id, ch.entry_id, ch.paid_on, ch.paid_cents, ch.amount_cents, e.unit_id FROM erp_bank_charges ch
            JOIN erp_entries e ON e.id = ch.entry_id
            WHERE ch.condominium_id = :c AND ch.status = 'paid' AND ch.paid_on >= :s AND e.unit_id IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM erp_nfse_documents d WHERE d.environment = :env AND d.source_key = CONCAT('charge:', ch.id))
            ORDER BY ch.paid_on, ch.id LIMIT 500");
        $charges->execute(['c' => $condominiumId, 's' => $startsOn, 'env' => $environment]);
        foreach ($charges->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = ['source_key' => 'charge:' . $row['id'], 'entry_id' => (int)$row['entry_id'], 'charge_id' => (int)$row['id'], 'unit_id' => (int)$row['unit_id'],
                'amount_cents' => (int)($row['paid_cents'] ?: $row['amount_cents']), 'paid_on' => (string)$row['paid_on']];
        }
        $entries = $this->pdo->prepare("SELECT e.id, e.unit_id, e.amount_cents, e.paid_on FROM erp_entries e
            WHERE e.condominium_id = :c AND e.nature = 'receita' AND e.status = 'active' AND e.deleted_at IS NULL AND e.unit_id IS NOT NULL
              AND e.paid_on >= :s AND (e.document_number IS NULL OR e.document_number NOT LIKE 'ENC-%')
              AND NOT EXISTS (SELECT 1 FROM " . BankCharges::COVERAGE . " cv WHERE cv.entry_id = e.id AND cv.status IN ('pending', 'registered', 'paid'))
              AND NOT EXISTS (SELECT 1 FROM erp_nfse_documents d WHERE d.environment = :env AND d.source_key = CONCAT('entry:', e.id))
            ORDER BY e.paid_on, e.id LIMIT 500");
        $entries->execute(['c' => $condominiumId, 's' => $startsOn, 'env' => $environment]);
        foreach ($entries->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = ['source_key' => 'entry:' . $row['id'], 'entry_id' => (int)$row['id'], 'charge_id' => null, 'unit_id' => (int)$row['unit_id'],
                'amount_cents' => (int)$row['amount_cents'], 'paid_on' => (string)$row['paid_on']];
        }
        return $out;
    }

    /**
     * Quem paga (o tomador): o pagador marcado na conta; senão o responsável pela cobrança da unidade (proprietário ou
     * inquilino), o responsável financeiro, o proprietário e por fim o inquilino ativos.
     */
    public function taker(int $entryId): ?int
    {
        $stmt = $this->pdo->prepare('SELECT e.payer_resident_id, e.unit_id, u.billing_responsible FROM erp_entries e LEFT JOIN erp_units u ON u.id = e.unit_id WHERE e.id = :id');
        $stmt->execute(['id' => $entryId]);
        $entry = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($entry)) {
            return null;
        }
        if ($entry['payer_resident_id'] !== null) {
            return (int)$entry['payer_resident_id'];
        }
        $first = ($entry['billing_responsible'] ?? '') === 'inquilino' ? 'tenant' : 'owner';
        $people = $this->pdo->prepare("SELECT id FROM erp_residents WHERE unit_id = :u AND status = 'active' AND deleted_at IS NULL
                AND relationship IN ('owner', 'tenant', 'financial')
                AND (starts_on IS NULL OR starts_on <= CURDATE()) AND (ends_on IS NULL OR ends_on >= CURDATE())
            ORDER BY relationship = :first DESC, relationship = 'financial' DESC, relationship = 'owner' DESC, id LIMIT 1");
        $people->execute(['u' => (int)$entry['unit_id'], 'first' => $first]);
        $id = $people->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    /** Emite uma nota (cron ou botão). @return array{status:string, message:?string} */
    public function issue(int $documentId): array
    {
        $doc = $this->document($documentId);
        if ($doc === null || in_array($doc['status'], ['issued', 'cancelled', 'waiting'], true)) {
            return ['status' => $doc['status'] ?? 'missing', 'message' => null];
        }
        if ($doc['taker_resident_id'] === null && ($taker = $this->taker((int)$doc['entry_id'])) !== null) {
            $this->pdo->prepare('UPDATE erp_nfse_documents SET taker_resident_id = :t WHERE id = :id')->execute(['t' => $taker, 'id' => $documentId]);
            $doc['taker_resident_id'] = $taker;
        }
        try {
            $prepared = $this->prepare($doc);
        } catch (NfseMissingData $missing) {
            return $this->finish($doc, 'blocked', $missing->getMessage());
        }
        $this->pdo->prepare('UPDATE erp_nfse_documents SET attempts = attempts + 1 WHERE id = :id')->execute(['id' => $documentId]);
        try {
            $signed = XmlSignature::sign($prepared['xml'], $prepared['tls']['certificate'], $prepared['tls']['private_key']);
            $answer = $this->client->send($doc['environment'], $signed, $prepared['tls']);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'nfse_send_failed', 'document_id' => $documentId]);
            return $this->finish($doc, 'failed', 'Não foi possível falar com a Receita agora. A nota vai de novo na próxima rodada.');
        }
        if ($answer['outcome'] === 'issued') {
            $this->pdo->prepare("UPDATE erp_nfse_documents SET status = 'issued', access_key = :k, nfse_number = :n, nfse_xml = :x, message = :m, issued_at = NOW() WHERE id = :id")
                ->execute(['k' => $answer['access_key'], 'n' => $answer['nfse_number'], 'x' => $answer['nfse_xml'] !== null ? gzencode($answer['nfse_xml'], 9) : null,
                    'm' => $answer['message'], 'id' => $documentId]);
            Audit::record('update', 'erp_nfse_documents', $documentId, ['status' => $doc['status']], ['status' => 'issued', 'environment' => $doc['environment']]);
            $this->notifyPayer($documentId);
            return ['status' => 'issued', 'message' => $answer['message']];
        }
        // Recusa e DPS repetida (409) só saem de novo pelo Tentar de novo, depois de corrigir; o resto vai na próxima rodada.
        $status = in_array($answer['outcome'], ['rejected', 'duplicate'], true) ? 'rejected' : 'failed';
        return $this->finish($doc, $status, (string)$answer['message']);
    }

    /** XML da DPS que seria enviado (sem assinatura), para conferir na tela. */
    public function preview(User $user, int $documentId): string
    {
        $doc = $this->document($documentId) ?? throw new RegistryNotFound();
        $this->assertScope($user, (int)$doc['condominium_id']);
        try {
            return $this->prepare($doc, false)['xml'];
        } catch (NfseMissingData $missing) {
            throw new DomainException($missing->getMessage());
        }
    }

    /** Põe de novo na fila (recusada, sem resposta, falta de dado ou esperando Emitir) e já tenta. */
    public function retry(User $user, int $documentId): array
    {
        $doc = $this->document($documentId) ?? throw new RegistryNotFound();
        $this->assertScope($user, (int)$doc['condominium_id']);
        if (!in_array($doc['status'], ['waiting', 'rejected', 'failed', 'blocked'], true)) {
            throw new DomainException('Só nota esperando, recusada, sem resposta ou com dado faltando pode ser enviada de novo.');
        }
        if (!$this->enabled()) {
            throw new DomainException('A nota para moradores está desligada (Condomínios › Nota fiscal) ou as notas estão desligadas no Studio.');
        }
        $this->pdo->prepare("UPDATE erp_nfse_documents SET status = 'pending', attempts = 0, message = NULL WHERE id = :id")->execute(['id' => $documentId]);
        Audit::record('update', 'erp_nfse_documents', $documentId, ['status' => $doc['status']], ['status' => 'pending', 'by' => (int)$user->id]);
        return $this->issue($documentId);
    }

    /** XML da nota autorizada (para baixar). */
    public function nfseXml(User $user, int $documentId): array
    {
        $doc = $this->document($documentId) ?? throw new RegistryNotFound();
        $this->assertScope($user, (int)$doc['condominium_id']);
        if ($doc['status'] !== 'issued' || $doc['nfse_xml'] === null) {
            throw new DomainException('Esta nota ainda não foi autorizada.');
        }
        return ['name' => 'nfse-' . ($doc['nfse_number'] ?: $doc['id']) . '.xml', 'xml' => (string)gzdecode((string)$doc['nfse_xml'])];
    }

    /** Notas do condomínio para a tela e a API (sem o XML; CPF/CNPJ do tomador mascarado). @return list<array<string, mixed>> */
    public function documents(User $user, int $condominiumId, int $limit = 100): array
    {
        $this->assertScope($user, $condominiumId);
        $stmt = $this->pdo->prepare('SELECT d.id, d.unit_id, d.entry_id, d.charge_id, d.environment, d.amount_cents, d.paid_on, d.status, d.dps_number, d.dps_series,
                d.access_key, d.nfse_number, d.message, d.attempts, d.issued_at, d.emailed_at, d.created_at, u.label AS unit_label, r.name AS taker_name, r.document AS taker_document
            FROM erp_nfse_documents d LEFT JOIN erp_units u ON u.id = d.unit_id LEFT JOIN erp_residents r ON r.id = d.taker_resident_id
            WHERE d.condominium_id = :c ORDER BY d.id DESC LIMIT ' . max(1, min($limit, 500)));
        $stmt->execute(['c' => $condominiumId]);
        return array_map(static fn (array $r): array => [
            'id' => (int)$r['id'], 'unit_label' => (string)($r['unit_label'] ?? '—'), 'environment' => (string)$r['environment'], 'amount_cents' => (int)$r['amount_cents'],
            'paid_on' => (string)$r['paid_on'], 'status' => (string)$r['status'], 'status_label' => self::STATUSES[$r['status']] ?? (string)$r['status'],
            'dps' => $r['dps_number'] !== null ? $r['dps_series'] . '-' . $r['dps_number'] : null, 'access_key' => $r['access_key'], 'nfse_number' => $r['nfse_number'],
            'message' => $r['message'], 'taker_name' => $r['taker_name'], 'taker_document' => self::maskDocument((string)($r['taker_document'] ?? '')),
            'issued_at' => $r['issued_at'], 'emailed' => $r['emailed_at'] !== null,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Contagem por situação, para os cartões da tela. @return array<string, int> */
    public function counts(int $condominiumId): array
    {
        $stmt = $this->pdo->prepare('SELECT status, COUNT(*) FROM erp_nfse_documents WHERE condominium_id = :c GROUP BY status');
        $stmt->execute(['c' => $condominiumId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR)) + array_fill_keys(array_keys(self::STATUSES), 0);
    }

    /** CPF/CNPJ mascarado (regra pura): "***.456.789-**". */
    public static function maskDocument(string $document): ?string
    {
        $d = (string)preg_replace('/\D/', '', $document);
        return match (strlen($d)) {
            11 => '***.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-**',
            14 => substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12),
            default => null,
        };
    }

    /**
     * Tipo da cobrança na nota pelo que a conta é (regra pura): fundo de reserva, taxa extra, multa e juros ou a taxa.
     *
     * @return array{type:string, label:?string, detail:?array{type:string, label:?string}}
     */
    public static function chargeType(string $accountName, string $description, bool $extra, bool $lateFee): array
    {
        $text = mb_strtolower($accountName . ' ' . $description);
        return match (true) {
            $lateFee => ['type' => '99', 'label' => 'Multa e juros por atraso', 'detail' => ['type' => '018', 'label' => null]],
            str_contains($text, 'fundo de reserva') => ['type' => '05', 'label' => null, 'detail' => ['type' => '030', 'label' => null]],
            $extra || str_contains($text, 'taxa extra') => ['type' => '99', 'label' => 'Taxa extra', 'detail' => ['type' => '034', 'label' => null]],
            str_contains($text, 'água') || str_contains($text, 'agua') => ['type' => '01', 'label' => null, 'detail' => ['type' => '008', 'label' => null]],
            str_contains($text, 'gás') || str_contains($text, 'gas ') => ['type' => '01', 'label' => null, 'detail' => ['type' => '014', 'label' => null]],
            default => ['type' => '01', 'label' => null, 'detail' => null],
        };
    }

    /**
     * Junta as contas pagas em até 20 cobranças, uma por tipo, com o detalhe de cada conta (regra pura).
     *
     * @param list<array{account:string, description:string, cents:int, extra:bool, late_fee:bool}> $lines
     * @return list<array{type:string, label:?string, cents:int, details:list<array{type:string, label:?string, cents:int}>}>
     */
    public static function charges(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            if ($line['cents'] <= 0) {
                continue;
            }
            $kind = self::chargeType($line['account'], $line['description'], $line['extra'], $line['late_fee']);
            $key = $kind['type'] . '|' . ($kind['label'] ?? '');
            $out[$key] ??= ['type' => $kind['type'], 'label' => $kind['label'], 'cents' => 0, 'details' => []];
            $out[$key]['cents'] += $line['cents'];
            if ($kind['detail'] !== null) {
                $out[$key]['details'][] = ['type' => $kind['detail']['type'], 'label' => $kind['detail']['label'], 'cents' => $line['cents']];
            }
        }
        return array_slice(array_values($out), 0, 20);
    }

    /** @return array{xml:string, tls:array{certificate:string, private_key:string}} */
    private function prepare(array $doc, bool $withCertificate = true): array
    {
        $condominiumId = (int)$doc['condominium_id'];
        $missing = [];
        if (ErpSettings::value($this->pdo, null, 'nfse.enabled') !== true) {
            $missing[] = 'as notas estão desligadas no Studio (Modo de teste)';
        }
        if (!$this->residentsEnabled()) {
            $missing[] = 'ligar a nota para moradores (Condomínios › Nota fiscal)';
        }
        $profile = $this->profiles->load($condominiumId);
        foreach (['city_code' => 'o código IBGE do município', 'operation_code' => 'o cIndOp', 'cst' => 'o CST', 'class_code' => 'o cClassTrib'] as $field => $label) {
            if (empty($profile[$field])) {
                $missing[] = $label . ' na situação fiscal (dado do contador)';
            }
        }
        $stmt = $this->pdo->prepare('SELECT * FROM condominiums WHERE id = :id');
        $stmt->execute(['id' => $condominiumId]);
        $condo = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $cnpj = (string)preg_replace('/\D/', '', (string)($condo['document'] ?? ''));
        if (strlen($cnpj) !== 14) {
            $missing[] = 'o CNPJ do condomínio';
        }
        $taker = null;
        if ($doc['taker_resident_id'] !== null) {
            $t = $this->pdo->prepare('SELECT id, name, document FROM erp_residents WHERE id = :id');
            $t->execute(['id' => (int)$doc['taker_resident_id']]);
            $taker = $t->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        if ($taker === null) {
            $missing[] = 'quem paga a unidade (cadastre o proprietário ou o inquilino)';
        } elseif (!in_array(strlen((string)preg_replace('/\D/', '', (string)$taker['document'])), [11, 14], true)) {
            $missing[] = 'o CPF ou CNPJ de ' . $taker['name'];
        }
        $u = $this->pdo->prepare('SELECT label, cib, iptu_registration FROM erp_units WHERE id = :id');
        $u->execute(['id' => (int)$doc['unit_id']]);
        $unit = $u->fetch(PDO::FETCH_ASSOC) ?: ['label' => '', 'cib' => null, 'iptu_registration' => null];
        $hasAddress = !empty($condo['zip_code']) && !empty($condo['street']);
        if (empty($unit['cib']) && !$hasAddress) {
            $missing[] = 'o CIB da unidade ou o endereço completo do condomínio';
        }
        $tls = ['certificate' => '', 'private_key' => ''];
        if ($withCertificate) {
            try {
                $material = $this->certificates->material($condominiumId);
                $tls = ['certificate' => $material['certificate'], 'private_key' => $material['private_key']];
            } catch (\Throwable $error) {
                $missing[] = $error instanceof DomainException ? 'o certificado A1 do condomínio' : 'o certificado A1 válido (envie de novo)';
            }
        }
        if ($missing !== []) {
            throw new NfseMissingData('Falta ' . implode(', ', array_unique($missing)) . '.');
        }

        $lines = $this->lines($doc);
        $entry = $this->pdo->prepare('SELECT competence, due_on FROM erp_entries WHERE id = :id');
        $entry->execute(['id' => (int)$doc['entry_id']]);
        $main = $entry->fetch(PDO::FETCH_ASSOC) ?: ['competence' => substr((string)$doc['paid_on'], 0, 7), 'due_on' => $doc['paid_on']];
        $today = $this->now->format('Y-m-d');
        $competenceDate = min((string)$main['due_on'], $today);
        [$year, $month] = explode('-', (string)$main['competence']) + [1 => '01'];
        $number = $doc['dps_number'] !== null ? (int)$doc['dps_number'] : null;
        $series = $doc['dps_series'] !== null ? (string)$doc['dps_series'] : $profile['dps_series'];
        if ($number === null && $withCertificate) {
            $number = $this->nextNumber($condominiumId);
            $id = DpsXml::id((string)$profile['city_code'], $cnpj, $series, $number);
            $this->pdo->prepare('UPDATE erp_nfse_documents SET dps_series = :s, dps_number = :n, dps_id = :id WHERE id = :doc AND dps_number IS NULL')
                ->execute(['s' => $series, 'n' => $number, 'id' => $id, 'doc' => (int)$doc['id']]);
        }
        $takerDoc = (string)preg_replace('/\D/', '', (string)$taker['document']);
        $xml = DpsXml::build([
            'environment' => (string)$doc['environment'], 'emitted_at' => $this->now->modify('-1 minute'), 'app_version' => 'ConnectERP-' . (defined('VERSION_ERP') ? VERSION_ERP : '1.9'),
            'series' => $series, 'number' => $number ?? 1, 'competence_date' => $competenceDate, 'city_code' => (string)$profile['city_code'], 'provider_cnpj' => $cnpj,
            'taker' => ['document' => $takerDoc, 'name' => (string)$taker['name']],
            'description' => DpsXml::text("Taxa condominial {$month}/{$year} - unidade {$unit['label']} - " . ($condo['name'] ?? ''), 2000), 'nbs_code' => $profile['nbs_code'],
            'operation_code' => (string)$profile['operation_code'], 'cst' => (string)$profile['cst'], 'class_code' => (string)$profile['class_code'],
            'final_consumer' => strlen($takerDoc) === 11, 'due_on' => (string)$main['due_on'],
            'property' => ['city_code' => (string)$profile['city_code'], 'cib' => $unit['cib'] ?: null, 'registration' => $unit['iptu_registration'] ?: null,
                'address' => $hasAddress ? ['zip' => (string)$condo['zip_code'], 'street' => (string)$condo['street'], 'number' => (string)($condo['number'] ?? ''),
                    'complement' => trim('Unidade ' . $unit['label'] . ' ' . ($condo['complement'] ?? '')), 'district' => $condo['district'] ?? null] : null],
            'charges' => self::charges($lines),
        ]);
        return ['xml' => $xml, 'tls' => $tls];
    }

    /** Contas pagas que entram na nota: a do boleto, as que entraram junto e a multa; ou a conta sozinha. */
    private function lines(array $doc): array
    {
        $ids = [(int)$doc['entry_id']];
        $lateFee = [];
        if ($doc['charge_id'] !== null) {
            $extra = $this->pdo->prepare('SELECT entry_id FROM erp_bank_charge_entries WHERE charge_id = :c');
            $extra->execute(['c' => (int)$doc['charge_id']]);
            $ids = array_merge($ids, array_map('intval', $extra->fetchAll(PDO::FETCH_COLUMN)));
            $fee = $this->pdo->prepare("SELECT e.id FROM erp_entries e JOIN erp_bank_charges ch ON ch.id = :c
                WHERE e.condominium_id = ch.condominium_id AND e.document_number = CONCAT('ENC-', ch.our_number) AND e.status = 'active' AND e.deleted_at IS NULL");
            $fee->execute(['c' => (int)$doc['charge_id']]);
            $lateFee = array_map('intval', $fee->fetchAll(PDO::FETCH_COLUMN));
            $ids = array_merge($ids, $lateFee);
        }
        $in = implode(',', array_unique($ids));
        $rows = $this->pdo->query("SELECT e.id, e.description, e.amount_cents, e.extra_charge_id, COALESCE(a.name, '') AS account
            FROM erp_entries e LEFT JOIN erp_chart_accounts a ON a.id = e.chart_account_id WHERE e.id IN ({$in}) ORDER BY e.id")->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => ['account' => (string)$r['account'], 'description' => (string)$r['description'], 'cents' => (int)$r['amount_cents'],
            'extra' => $r['extra_charge_id'] !== null, 'late_fee' => in_array((int)$r['id'], $lateFee, true)], $rows);
    }

    private function nextNumber(int $condominiumId): int
    {
        $this->pdo->prepare('INSERT IGNORE INTO erp_nfse_profiles (condominium_id) VALUES (:c)')->execute(['c' => $condominiumId]);
        $this->pdo->prepare('UPDATE erp_nfse_profiles SET next_dps_number = LAST_INSERT_ID(next_dps_number) + 1 WHERE condominium_id = :c')->execute(['c' => $condominiumId]);
        return (int)$this->pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    }

    private function notifyPayer(int $documentId): void
    {
        $doc = $this->document($documentId);
        if ($doc === null || $doc['taker_resident_id'] === null) {
            return;
        }
        $unit = $this->pdo->prepare('SELECT label FROM erp_units WHERE id = :id');
        $unit->execute(['id' => (int)$doc['unit_id']]);
        $recorded = (new NotificationOutbox($this->pdo))->record(self::EVENT, 'nfse:' . $documentId, (int)$doc['condominium_id'], 'erp_nfse_documents', $documentId, [
            'resident_id' => (int)$doc['taker_resident_id'], 'unit_id' => (int)$doc['unit_id'], 'unit_label' => (string)($unit->fetchColumn() ?: ''),
            'nfse_number' => (string)($doc['nfse_number'] ?? ''), 'access_code' => (string)$doc['access_key'], 'amount_cents' => (int)$doc['amount_cents'],
            'paid_on' => (string)$doc['paid_on'], 'test' => $doc['environment'] !== 'production', 'query_url' => NationalNfseClient::PUBLIC_QUERY,
        ], null);
        if ($recorded) {
            $this->pdo->prepare('UPDATE erp_nfse_documents SET emailed_at = NOW() WHERE id = :id')->execute(['id' => $documentId]);
        }
    }

    private function finish(array $doc, string $status, string $message): array
    {
        $this->pdo->prepare('UPDATE erp_nfse_documents SET status = :s, message = :m WHERE id = :id')
            ->execute(['s' => $status, 'm' => mb_substr($message, 0, 500), 'id' => (int)$doc['id']]);
        if ($status !== $doc['status']) {
            Audit::record('update', 'erp_nfse_documents', (int)$doc['id'], ['status' => $doc['status']], ['status' => $status]);
        }
        return ['status' => $status, 'message' => $message];
    }

    private function document(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_nfse_documents WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function assertScope(User $user, int $condominiumId): void
    {
        if (!$this->scope->canAccess($user, $condominiumId)) {
            throw new RegistryNotFound();
        }
    }
}

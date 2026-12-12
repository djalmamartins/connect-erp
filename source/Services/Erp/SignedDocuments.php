<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Nfse\CompanyNfse;
use Source\Services\Erp\Nfse\NfseCertificates;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Signature\PdfSignatures;
use Source\Services\Erp\Signature\PdfSigner;
use Source\Services\LoginThrottle;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Audit;
use Source\Support\Storage\DocumentStore;
use Source\Support\Storage\DocumentStores;

/**
 * Atas e editais assinados com certificado digital (CN-032, ADR 0828). Pedido do Djalma (11/12/2026).
 *
 * - Só o Administrador global gera (permissão erp.signed_documents.manage + acesso a todos os condomínios).
 * - O PDF timbrado sai já assinado no padrão PAdES com o A1 da Connect (o da nota fiscal da Connect) e o A1 do
 *   condomínio (o da nota fiscal do condomínio, que representa o síndico). Os dois ficam cifrados no cofre e nunca
 *   aparecem na tela.
 * - Quem mais precisa assinar (presidente e secretário da mesa, o síndico em nome próprio) recebe um link: baixa o PDF,
 *   assina pelo gov.br ou com o certificado dele e devolve o arquivo. O sistema confere que o arquivo devolvido é o
 *   mesmo, sem mudança, com uma assinatura nova válida. A chave pessoal nunca passa pelo sistema (MP 2.200-2, art. 6º).
 * - Cada passo vira uma versão nova do arquivo; nenhuma versão é apagada nem regravada. Tudo vai para o log.
 */
final class SignedDocuments
{
    public const PERMISSION = 'erp.signed_documents.manage';
    public const KINDS = ['assembly_minutes' => 'Ata da assembleia', 'assembly_notice' => 'Edital de convocação',
        'debt_certificate' => 'Certidão de débitos (nada consta)', 'tenant_quittance' => 'Declaração de quitação do inquilino'];
    /** Tipos que vêm de um documento já emitido da unidade (erp_unit_documents), não de uma assembleia. */
    public const UNIT_KINDS = ['debt_certificate', 'tenant_quittance'];
    public const MAX_PEOPLE = 6;
    public const LINK_DAYS = 30;
    public const MAX_UPLOAD = 20 * 1024 * 1024;
    private const THROTTLE_SCOPE = 'signature-upload';
    private const THROTTLE_MAX = 10;
    private const THROTTLE_WINDOW = 3600;
    private const LOCATION = 'Conselheiro Lafaiete-MG';

    private PDO $pdo;
    private CondominiumScope $scope;
    private DocumentStore $store;

    /**
     * @param ?\Closure(): array $connectCertificate para os testes; o padrão é o A1 da Connect (CompanyNfse)
     * @param ?\Closure(int): array $condominiumCertificate para os testes; o padrão é o A1 do condomínio (NfseCertificates)
     */
    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null, ?DocumentStore $store = null,
        private ?\Closure $connectCertificate = null, private ?\Closure $condominiumCertificate = null, private ?DateTimeImmutable $now = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->store = $store ?? DocumentStores::make('documents', VirtualDisk::defaultRoot());
    }

    /** Pode gerar e baixar (regra do pedido): permissão própria E acesso a todos os condomínios (Administrador global). */
    public function allowed(?User $user): bool
    {
        return $user !== null && Access::can('erp.access', $user) && Access::can(self::PERMISSION, $user) && $this->scope->hasGlobalAccess($user);
    }

    /**
     * Gera o PDF assinado pela Connect e pelo condomínio e os links de quem mais assina.
     *
     * @param list<array{role?:mixed, name?:mixed}> $people
     * @return array{document:array, links:array<int,string>} links = id da pessoa => token (só aparece agora)
     */
    public function create(User $user, string $kind, int $sourceId, array $people): array
    {
        $this->assertAllowed($user);
        if (!isset(self::KINDS[$kind])) {
            throw new InvalidArgumentException('Escolha o tipo de documento.');
        }
        $people = self::people($people);
        $sheet = in_array($kind, self::UNIT_KINDS, true)
            ? (new UnitDocuments($this->pdo, $this->scope))->signable($user, $kind, $sourceId)
            : (new Assemblies($this->pdo, $this->scope))->signable($user, $kind, $sourceId);
        $condominiumId = $sheet['condominium_id'];

        $connect = $this->connectMaterial();
        $condominium = $this->condominiumMaterial($condominiumId);
        $doc = $sheet['doc'];
        $doc['digital_signatures'] = array_merge([
            self::holder($connect) . ' — administradora (certificado da empresa)',
            self::holder($condominium) . ' — condomínio, representado pelo síndico (certificado do condomínio)',
        ], array_map(static fn (array $p): string => $p['name'] . ' — ' . $p['role'] . ' (assina com o próprio certificado ou pelo gov.br)', $people));
        $now = $this->now();
        $pdf = LetterheadDocument::pdf($doc);
        $pdf = PdfSigner::sign($pdf, $connect['certificate'], $connect['private_key'],
            ['name' => self::holder($connect), 'reason' => 'Administradora do condomínio', 'location' => self::LOCATION, 'field' => 'Connect'], $now);
        $pdf = PdfSigner::sign($pdf, $condominium['certificate'], $condominium['private_key'],
            ['name' => self::holder($condominium), 'reason' => 'Condomínio, representado pelo síndico', 'location' => self::LOCATION, 'field' => 'Condominio'], $now);

        $status = $people === [] ? 'complete' : 'waiting';
        $links = [];
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO erp_signed_documents (condominium_id, kind, source_id, title, status, created_by, completed_at)
                VALUES (:c, :k, :s, :t, :st, :u, :done)')->execute(['c' => $condominiumId, 'k' => $kind, 's' => $sourceId,
                't' => mb_substr($sheet['title'], 0, 190), 'st' => $status, 'u' => (int)$user->id, 'done' => $status === 'complete' ? $now->format('Y-m-d H:i:s') : null]);
            $id = (int)$this->pdo->lastInsertId();
            $position = 0;
            foreach ([['connect', 'Administradora', $connect], ['condominium', 'Condomínio', $condominium]] as [$signerKind, $role, $material]) {
                $info = openssl_x509_parse($material['certificate']) ?: [];
                $this->pdo->prepare('INSERT INTO erp_signed_document_signers (document_id, position, kind, role_label, name, status, signed_at,
                    certificate_name, certificate_document, certificate_issuer, certificate_type, name_matches)
                    VALUES (:d, :p, :k, :r, :n, \'signed\', :at, :cn, :cd, :ci, \'icp_brasil\', 1)')
                    ->execute(['d' => $id, 'p' => ++$position, 'k' => $signerKind, 'r' => $role, 'n' => mb_substr(self::holder($material), 0, 160),
                        'at' => $now->format('Y-m-d H:i:s'), 'cn' => mb_substr(self::holder($material), 0, 160),
                        'cd' => preg_replace('/\D/', '', (string)($material['holder_document'] ?? '')), 'ci' => mb_substr(self::name($info['issuer']['CN'] ?? ''), 0, 160)]);
            }
            foreach ($people as $person) {
                $token = bin2hex(random_bytes(32));
                $this->pdo->prepare('INSERT INTO erp_signed_document_signers (document_id, position, kind, role_label, name, status, token_hash, token_expires_at)
                    VALUES (:d, :p, \'person\', :r, :n, \'pending\', :h, :e)')
                    ->execute(['d' => $id, 'p' => ++$position, 'r' => $person['role'], 'n' => $person['name'], 'h' => hash('sha256', $token),
                        'e' => $now->modify('+' . self::LINK_DAYS . ' days')->format('Y-m-d H:i:s')]);
                $links[(int)$this->pdo->lastInsertId()] = $token;
            }
            $this->saveVersion($id, $condominiumId, 1, $pdf, 'Connect e condomínio');
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        Audit::record('create', 'erp_signed_documents', $id, null, ['kind' => $kind, 'source_id' => $sourceId, 'status' => $status,
            'people' => count($people), 'sha256' => hash('sha256', $pdf)]);
        return ['document' => $this->find($user, $id), 'links' => $links];
    }

    /** @return list<array> documentos do condomínio (ou de todos), mais novos primeiro */
    public function list(User $user, ?int $condominiumId = null, ?string $kind = null, ?int $sourceId = null): array
    {
        $this->assertAllowed($user);
        $where = ['1 = 1'];
        $params = [];
        if ($condominiumId !== null) {
            $where[] = 'd.condominium_id = :c';
            $params['c'] = $condominiumId;
        }
        if ($kind !== null && $sourceId !== null) {
            $where[] = 'd.kind = :k AND d.source_id = :s';
            $params += ['k' => $kind, 's' => $sourceId];
        }
        $stmt = $this->pdo->prepare('SELECT d.*, c.name AS condominium_name FROM erp_signed_documents d JOIN condominiums c ON c.id = d.condominium_id
            WHERE ' . implode(' AND ', $where) . ' ORDER BY d.id DESC LIMIT 200');
        $stmt->execute($params);
        return array_map(fn (array $row): array => $this->present($row), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function find(User $user, int $id): array
    {
        $this->assertAllowed($user);
        return $this->present($this->row($id));
    }

    /** PDF da versão mais nova (ou de uma versão), para o Administrador global baixar. @return array{content:string, filename:string} */
    public function download(User $user, int $id, ?int $version = null): array
    {
        $this->assertAllowed($user);
        $row = $this->row($id);
        $file = $this->version($id, $version);
        $content = $this->read($file);
        Audit::record('read', 'erp_signed_documents', $id, null, ['version' => (int)$file['number'], 'format' => 'pdf']);
        return ['content' => $content, 'filename' => self::filename($row, (int)$file['number'])];
    }

    /** Link novo para uma pessoa (o anterior deixa de valer). @return string token */
    public function renewLink(User $user, int $signerId): string
    {
        $this->assertAllowed($user);
        $signer = $this->signer($signerId);
        $row = $this->row((int)$signer['document_id']);
        if ($row['status'] !== 'waiting' || $signer['kind'] !== 'person' || $signer['status'] !== 'pending') {
            throw new DomainException('Esta pessoa já assinou, ou o documento não espera mais assinaturas.');
        }
        $token = bin2hex(random_bytes(32));
        $this->pdo->prepare('UPDATE erp_signed_document_signers SET token_hash = :h, token_expires_at = :e WHERE id = :id')
            ->execute(['h' => hash('sha256', $token), 'e' => $this->now()->modify('+' . self::LINK_DAYS . ' days')->format('Y-m-d H:i:s'), 'id' => $signerId]);
        Audit::record('update', 'erp_signed_document_signers', $signerId, null, ['link' => 'renewed']);
        return $token;
    }

    public function cancel(User $user, int $id, mixed $reason): array
    {
        $this->assertAllowed($user);
        $reason = trim((string)$reason);
        if (mb_strlen($reason) < 3) {
            throw new InvalidArgumentException('Diga o motivo do cancelamento.');
        }
        $row = $this->row($id);
        if ($row['status'] === 'cancelled') {
            throw new DomainException('O documento já está cancelado.');
        }
        $this->pdo->prepare('UPDATE erp_signed_documents SET status = \'cancelled\', cancelled_reason = :r, cancelled_at = :at WHERE id = :id')
            ->execute(['r' => mb_substr($reason, 0, 255), 'at' => $this->now()->format('Y-m-d H:i:s'), 'id' => $id]);
        $this->pdo->prepare('UPDATE erp_signed_document_signers SET token_hash = NULL WHERE document_id = :id AND status = \'pending\'')->execute(['id' => $id]);
        Audit::record('update', 'erp_signed_documents', $id, ['status' => $row['status']], ['status' => 'cancelled', 'reason' => $reason]);
        return $this->find($user, $id);
    }

    /**
     * Página pública do link (sem login): quem é, o documento e o que fazer. Null = link que não vale.
     *
     * @return ?array{signer:array, document:array}
     */
    public function bySigner(string $token): ?array
    {
        $signer = $this->signerByToken($token);
        if ($signer === null) {
            return null;
        }
        $row = $this->row((int)$signer['document_id']);
        $out = $this->present($row);
        $public = ['id' => $out['id'], 'title' => $out['title'], 'kind_label' => $out['kind_label'], 'condominium_name' => $out['condominium_name'],
            'status' => $out['status'], 'signers' => array_map(static fn (array $s): array => ['role' => $s['role'], 'name' => $s['name'], 'status' => $s['status']], $out['signers'])];
        return ['signer' => ['id' => (int)$signer['id'], 'role' => (string)$signer['role_label'], 'name' => (string)$signer['name'], 'status' => (string)$signer['status']],
            'document' => $public];
    }

    /** PDF atual para quem tem o link baixar e assinar. @return array{content:string, filename:string} */
    public function pdfForSigner(string $token): array
    {
        $signer = $this->signerByToken($token) ?? throw new RegistryNotFound();
        $row = $this->row((int)$signer['document_id']);
        $file = $this->version((int)$row['id'], null);
        Audit::record('read', 'erp_signed_documents', (int)$row['id'], null, ['signer_id' => (int)$signer['id'], 'version' => (int)$file['number'], 'via' => 'link']);
        return ['content' => $this->read($file), 'filename' => self::filename($row, (int)$file['number'])];
    }

    /**
     * Recebe o PDF assinado pela pessoa do link. Confere: link válido e pendente; o arquivo começa exatamente com a
     * versão atual (nada mudou, só foi acrescentado); todas as assinaturas fecham; a última é nova, cobre o arquivo
     * inteiro e não é da Connect nem do condomínio.
     *
     * @return array{signer:string, matches:bool, complete:bool}
     */
    public function receive(string $token, string $pdf, string $ip = ''): array
    {
        $signer = $this->signerByToken($token) ?? throw new RegistryNotFound();
        $this->throttle($token);
        if ($signer['status'] !== 'pending') {
            throw new DomainException('Você já assinou este documento. Obrigado!');
        }
        $row = $this->row((int)$signer['document_id']);
        if ($row['status'] !== 'waiting') {
            throw new DomainException('Este documento não espera mais assinaturas.');
        }
        if ($pdf === '' || strlen($pdf) > self::MAX_UPLOAD || !str_starts_with($pdf, '%PDF-')) {
            throw new InvalidArgumentException('Envie o PDF assinado (até 20 MB).');
        }
        $current = $this->version((int)$row['id'], null);
        $base = $this->read($current);
        $check = self::check($base, $pdf);
        $new = $check['signature'];
        $matches = self::sameName((string)$signer['name'], $new['signer']);
        $type = $new['icp_brasil'] ? 'icp_brasil' : ($new['gov_br'] ? 'gov_br' : 'other');
        $now = $this->now();

        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT status FROM erp_signed_document_signers WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => (int)$signer['id']]);
            $latest = $this->version((int)$row['id'], null);
            if ($lock->fetchColumn() !== 'pending' || (int)$latest['number'] !== (int)$current['number']) {
                throw new DomainException('Alguém assinou enquanto você assinava. Baixe o PDF de novo pelo mesmo link, assine e envie.');
            }
            $this->saveVersion((int)$row['id'], (int)$row['condominium_id'], (int)$current['number'] + 1, $pdf, (string)$signer['role_label'] . ': ' . $new['signer']);
            $this->pdo->prepare('UPDATE erp_signed_document_signers SET status = \'signed\', signed_at = :at, token_hash = NULL, certificate_name = :cn,
                certificate_document = :cd, certificate_issuer = :ci, certificate_type = :ct, name_matches = :m, signed_ip = :ip WHERE id = :id')
                ->execute(['at' => $now->format('Y-m-d H:i:s'), 'cn' => mb_substr($new['signer'], 0, 160), 'cd' => mb_substr($new['document'], 0, 20),
                    'ci' => mb_substr($new['issuer'], 0, 160), 'ct' => $type, 'm' => $matches ? 1 : 0, 'ip' => mb_substr($ip, 0, 45), 'id' => (int)$signer['id']]);
            $pending = $this->pdo->prepare('SELECT COUNT(*) FROM erp_signed_document_signers WHERE document_id = :d AND status = \'pending\'');
            $pending->execute(['d' => (int)$row['id']]);
            $complete = (int)$pending->fetchColumn() === 0;
            if ($complete) {
                $this->pdo->prepare('UPDATE erp_signed_documents SET status = \'complete\', completed_at = :at WHERE id = :id')
                    ->execute(['at' => $now->format('Y-m-d H:i:s'), 'id' => (int)$row['id']]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        Audit::record('update', 'erp_signed_document_signers', (int)$signer['id'], ['status' => 'pending'],
            ['status' => 'signed', 'certificate_type' => $type, 'name_matches' => $matches, 'sha256' => hash('sha256', $pdf)]);
        return ['signer' => $new['signer'], 'matches' => $matches, 'complete' => $complete];
    }

    /**
     * Confere o PDF devolvido contra a versão atual (regra pura, testada sem banco).
     *
     * @return array{signature:array, signatures:list<array>}
     */
    public static function check(string $base, string $pdf): array
    {
        if (strlen($pdf) <= strlen($base) || !str_starts_with($pdf, $base)) {
            throw new DomainException('Este não é o PDF que você baixou, ou ele foi mudado. Baixe de novo pelo link, assine sem editar e envie o arquivo assinado.');
        }
        $signatures = PdfSignatures::inspect($pdf);
        $before = count(PdfSignatures::inspect($base));
        foreach ($signatures as $signature) {
            if (!$signature['valid']) {
                throw new DomainException('Uma das assinaturas do PDF não confere (' . ($signature['error'] ?? 'inválida') . '). Baixe de novo e assine sem editar.');
            }
        }
        $new = array_slice($signatures, $before);
        if ($new === []) {
            throw new DomainException('Não achei a sua assinatura no PDF. Assine pelo gov.br ou com o seu certificado digital e envie o arquivo que o assinador devolveu.');
        }
        $last = end($new);
        if (!$last['covers_whole_file']) {
            throw new DomainException('O PDF foi mudado depois da sua assinatura. Baixe de novo, assine e envie sem editar.');
        }
        return ['signature' => $last, 'signatures' => $signatures];
    }

    /** Nome do certificado bate com o nome digitado? (regra pura): sem acento, maiúsculas, todas as palavras do cadastro. */
    public static function sameName(string $expected, string $certificate): bool
    {
        $norm = static function (string $value): array {
            $value = mb_strtoupper(trim($value));
            $value = (string)(class_exists(\Normalizer::class) ? preg_replace('/\p{Mn}/u', '', (string)\Normalizer::normalize($value, \Normalizer::FORM_D)) : $value);
            $words = preg_split('/[^A-Z0-9]+/', $value) ?: [];
            return array_values(array_filter($words, static fn (string $w): bool => strlen($w) > 2));
        };
        $want = $norm($expected);
        $have = $norm($certificate);
        return $want !== [] && array_diff($want, $have) === [];
    }

    /**
     * Pessoas que assinam pelo link (regra pura): papel e nome, até 6.
     *
     * @return list<array{role:string, name:string}>
     */
    public static function people(array $people): array
    {
        $out = [];
        foreach ($people as $person) {
            $role = trim((string)($person['role'] ?? ''));
            $name = trim((string)($person['name'] ?? ''));
            if ($name === '') {
                continue;   // linha em branco ou só com o papel sugerido: ninguém assina por ela
            }
            if (mb_strlen($name) < 3 || mb_strlen($role) < 3) {
                throw new InvalidArgumentException('Preencha o papel e o nome completo de cada pessoa que vai assinar.');
            }
            $out[] = ['role' => mb_substr($role, 0, 80), 'name' => mb_substr($name, 0, 160)];
        }
        if (count($out) > self::MAX_PEOPLE) {
            throw new InvalidArgumentException('No máximo ' . self::MAX_PEOPLE . ' pessoas assinam pelo link.');
        }
        return $out;
    }

    public static function link(string $token): string
    {
        return app_url('/assinar/' . $token);
    }

    private function present(array $row): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_signed_document_signers WHERE document_id = :d ORDER BY position');
        $stmt->execute(['d' => (int)$row['id']]);
        $signers = array_map(static fn (array $s): array => ['id' => (int)$s['id'], 'kind' => (string)$s['kind'], 'role' => (string)$s['role_label'],
            'name' => (string)$s['name'], 'status' => (string)$s['status'], 'signed_at' => $s['signed_at'], 'certificate_name' => $s['certificate_name'],
            'certificate_type' => $s['certificate_type'], 'name_matches' => $s['name_matches'] === null ? null : (bool)$s['name_matches'],
            'link_expires_at' => $s['status'] === 'pending' && $s['token_hash'] !== null ? $s['token_expires_at'] : null], $stmt->fetchAll(PDO::FETCH_ASSOC));
        $versions = $this->pdo->prepare('SELECT number, sha256, size_bytes, label, created_at FROM erp_signed_document_versions WHERE document_id = :d ORDER BY number');
        $versions->execute(['d' => (int)$row['id']]);
        return ['id' => (int)$row['id'], 'condominium_id' => (int)$row['condominium_id'], 'condominium_name' => (string)($row['condominium_name'] ?? ''),
            'kind' => (string)$row['kind'], 'kind_label' => self::KINDS[$row['kind']] ?? (string)$row['kind'], 'source_id' => (int)$row['source_id'],
            'title' => (string)$row['title'], 'status' => (string)$row['status'], 'created_at' => $row['created_at'], 'completed_at' => $row['completed_at'],
            'cancelled_reason' => $row['cancelled_reason'], 'signers' => $signers,
            'versions' => array_map(static fn (array $v): array => ['number' => (int)$v['number'], 'sha256' => (string)$v['sha256'], 'size_bytes' => (int)$v['size_bytes'],
                'label' => (string)$v['label'], 'created_at' => $v['created_at']], $versions->fetchAll(PDO::FETCH_ASSOC))];
    }

    private function saveVersion(int $documentId, int $condominiumId, int $number, string $pdf, string $label): void
    {
        $relative = 'assinados/' . $condominiumId . '/' . $documentId . '-v' . $number . '-' . bin2hex(random_bytes(6)) . '.pdf';
        $temp = tempnam(sys_get_temp_dir(), 'sig');
        // Cópia (não move: "mover" no armazenamento é só para arquivo enviado pelo navegador).
        $stored = $temp !== false && file_put_contents($temp, $pdf) === strlen($pdf) && $this->store->put($relative, $temp, false);
        if ($temp !== false) {
            @unlink($temp);
        }
        if (!$stored) {
            throw new DomainException('Não consegui guardar o PDF assinado. Tente de novo.');
        }
        $this->pdo->prepare('INSERT INTO erp_signed_document_versions (document_id, number, path, sha256, size_bytes, label)
            VALUES (:d, :n, :p, :h, :b, :l)')->execute(['d' => $documentId, 'n' => $number, 'p' => $relative, 'h' => hash('sha256', $pdf),
            'b' => strlen($pdf), 'l' => mb_substr($label, 0, 190)]);
    }

    private function version(int $documentId, ?int $number): array
    {
        $stmt = $number === null
            ? $this->pdo->prepare('SELECT * FROM erp_signed_document_versions WHERE document_id = :d ORDER BY number DESC LIMIT 1')
            : $this->pdo->prepare('SELECT * FROM erp_signed_document_versions WHERE document_id = :d AND number = :n');
        $stmt->execute($number === null ? ['d' => $documentId] : ['d' => $documentId, 'n' => $number]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : throw new RegistryNotFound();
    }

    private function read(array $file): string
    {
        $path = $this->store->path((string)$file['path']);
        $content = $path !== null && is_file($path) ? (string)file_get_contents($path) : '';
        if ($content === '' || !hash_equals((string)$file['sha256'], hash('sha256', $content))) {
            AppLogger::log('error', 'PDF assinado sumiu ou mudou no disco', ['event_type' => 'signed_document_integrity', 'document_id' => (int)$file['document_id']], 'erp');
            throw new DomainException('O arquivo assinado não está íntegro no servidor. Avise o suporte.');
        }
        return $content;
    }

    private function row(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT d.*, c.name AS condominium_name FROM erp_signed_documents d JOIN condominiums c ON c.id = d.condominium_id WHERE d.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : throw new RegistryNotFound();
    }

    private function signer(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_signed_document_signers WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : throw new RegistryNotFound();
    }

    private function signerByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT s.* FROM erp_signed_document_signers s JOIN erp_signed_documents d ON d.id = s.document_id
            WHERE s.token_hash = :h AND s.token_expires_at > :now AND d.status <> \'cancelled\'');
        $stmt->execute(['h' => hash('sha256', $token), 'now' => $this->now()->format('Y-m-d H:i:s')]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function connectMaterial(): array
    {
        if ($this->connectCertificate !== null) {
            return ($this->connectCertificate)();
        }
        try {
            return (new CompanyNfse($this->pdo))->signingMaterial();
        } catch (DomainException $error) {
            throw $error;
        } catch (\Throwable) {
            throw new DomainException('O certificado A1 da Connect não abriu (vencido ou senha mudou). Envie de novo em Minha empresa › Certificado digital.');
        }
    }

    private function condominiumMaterial(int $condominiumId): array
    {
        if ($this->condominiumCertificate !== null) {
            return ($this->condominiumCertificate)($condominiumId);
        }
        try {
            return (new NfseCertificates($this->pdo, null, $this->scope))->material($condominiumId);
        } catch (\Throwable) {
            throw new DomainException('O condomínio não tem certificado A1 válido no sistema. Envie em Condomínios › Nota fiscal (o mesmo certificado serve para assinar).');
        }
    }

    private function assertAllowed(User $user): void
    {
        if (!$this->allowed($user)) {
            throw new DomainException('Atas e editais assinados digitalmente são só para o Administrador global da Connect.');
        }
    }

    private function throttle(string $token): void
    {
        $now = $this->now()->getTimestamp();
        $hash = LoginThrottle::hash('signature-upload:' . hash('sha256', $token));
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM auth_throttle_events WHERE scope = :s AND subject_hash = :h AND created_at > :since');
        $stmt->execute(['s' => self::THROTTLE_SCOPE, 'h' => $hash, 'since' => $now - self::THROTTLE_WINDOW]);
        if ((int)$stmt->fetchColumn() >= self::THROTTLE_MAX) {
            throw new DomainException('Muitas tentativas na última hora. Espere um pouco e tente de novo.');
        }
        $this->pdo->prepare('INSERT INTO auth_throttle_events (scope, subject_hash, created_at) VALUES (:s, :h, :t)')
            ->execute(['s' => self::THROTTLE_SCOPE, 'h' => $hash, 't' => $now]);
    }

    private function now(): DateTimeImmutable
    {
        return $this->now ?? new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    }

    private static function holder(array $material): string
    {
        $name = trim((string)($material['holder_name'] ?? ''));
        if ($name === '') {
            $info = openssl_x509_parse((string)$material['certificate']) ?: [];
            $name = (string)preg_replace('/:\d+$/', '', self::name($info['subject']['CN'] ?? ''));
        }
        $document = preg_replace('/\D/', '', (string)($material['holder_document'] ?? '')) ?? '';
        return $name . (strlen($document) === 14 ? ' (CNPJ ' . NfseCertificates::formatCnpj($document) . ')' : '');
    }

    private static function filename(array $row, int $version): string
    {
        $base = (['assembly_minutes' => 'ata', 'assembly_notice' => 'edital', 'debt_certificate' => 'certidao', 'tenant_quittance' => 'declaracao-inquilino'][$row['kind']] ?? 'documento') . '-assinado-' . (int)$row['source_id'] . '-v' . $version;
        return $base . '.pdf';
    }

    private static function name(mixed $value): string
    {
        return is_array($value) ? (string)end($value) : (string)$value;
    }
}

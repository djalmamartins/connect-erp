<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use DomainException;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Banking\BankVault;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\LoginThrottle;
use Source\Support\AppLogger;
use Source\Support\Audit;

/**
 * Certificado digital A1 (e-CNPJ) de cada condomínio para emitir a NFS-e (ADR 0764).
 *
 * O caminho é o mesmo de qualquer emissor: anexar o .pfx ou .p12, digitar a senha e salvar. O sistema abre o arquivo
 * em memória, confere a senha, a validade e se o CNPJ do certificado é o do condomínio, e só então grava o arquivo e a
 * senha cifrados no cofre (BankVault, a mesma chave CONNECT_BANK_VAULT_KEY das credenciais dos bancos, com contexto
 * próprio do condomínio). O banco de dados só vê titular, CNPJ, autoridade, validade e o fim do número de série.
 *
 * - Nada vai para disco nem para log; o arquivo e a senha nunca voltam para a tela (não há "exportar certificado":
 *   exportar entregaria a chave privada do prédio).
 * - Trocar é enviar outro: o novo substitui o antigo, com auditoria. Remover apaga.
 * - Condomínio fora do escopo = RegistryNotFound. Limite de 10 tentativas por pessoa por hora.
 */
final class NfseCertificates
{
    public const MAX_BYTES = 65536;
    public const THROTTLE_SCOPE = 'nfse-cert';
    public const THROTTLE_MAX = 10;
    public const THROTTLE_WINDOW = 3600;
    /** Faltando estes dias para vencer, a tela e o alerta avisam. */
    public const WARN_DAYS = 30;
    /** OID do CNPJ no certificado ICP-Brasil de pessoa jurídica (2.16.76.1.3.3), em DER. */
    private const CNPJ_OID = "\x06\x05\x60\x4C\x01\x03\x03";

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, private ?BankVault $vault = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * Abre o .pfx com a senha e devolve o par em PEM e os dados do certificado (regra pura, sem banco).
     *
     * @return array{certificate:string, private_key:string, holder_name:string, holder_document:?string, issuer_name:?string,
     *     serial_hint:?string, valid_from:string, expires_on:string, fingerprint:string}
     */
    public static function inspect(string $pfx, string $password, ?string $today = null): array
    {
        if ($pfx === '' || strlen($pfx) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Envie o arquivo do certificado A1 (.pfx ou .p12).');
        }
        $parts = self::openPkcs12($pfx, $password);
        $certificate = @openssl_x509_read($parts['cert']);
        $key = @openssl_pkey_get_private($parts['pkey']);
        if ($certificate === false || $key === false || !openssl_x509_check_private_key($certificate, $key)) {
            throw new InvalidArgumentException('O arquivo não tem um certificado com a chave privada. Exporte de novo o A1 com a chave.');
        }
        $info = openssl_x509_parse($certificate) ?: [];
        $from = date('Y-m-d', (int)($info['validFrom_time_t'] ?? 0));
        $expires = date('Y-m-d', (int)($info['validTo_time_t'] ?? 0));
        $today ??= date('Y-m-d');
        if ($expires < $today) {
            throw new InvalidArgumentException('Certificado vencido em ' . date('d/m/Y', (int)strtotime($expires)) . '. Renove com a certificadora e envie o novo.');
        }
        if ($from > $today) {
            throw new InvalidArgumentException('Este certificado só vale a partir de ' . date('d/m/Y', (int)strtotime($from)) . '.');
        }
        $cn = self::subjectText($info['subject']['CN'] ?? '');
        $der = self::der($parts['cert']);
        $serial = strtoupper((string)($info['serialNumberHex'] ?? ''));
        return [
            'certificate' => $parts['cert'], 'private_key' => $parts['pkey'],
            'holder_name' => mb_substr(self::holderName($cn), 0, 160),
            'holder_document' => self::cnpjFrom($cn, $der),
            'issuer_name' => ($issuer = self::subjectText($info['issuer']['CN'] ?? $info['issuer']['O'] ?? '')) !== '' ? mb_substr($issuer, 0, 160) : null,
            'serial_hint' => $serial !== '' ? '…' . substr($serial, -8) : null,
            'valid_from' => $from, 'expires_on' => $expires,
            'fingerprint' => hash('sha256', $der),
        ];
    }

    /** CNPJ do certificado: o OID 2.16.76.1.3.3 do ICP-Brasil ou o final do CN ("RAZÃO:CNPJ") (regra pura). */
    public static function cnpjFrom(string $commonName, string $der): ?string
    {
        $at = strpos($der, self::CNPJ_OID);
        if ($at !== false && preg_match('/(\d{14})/', substr($der, $at + strlen(self::CNPJ_OID), 40), $m)) {
            return $m[1];
        }
        return preg_match('/:(\d{14})\s*$/', $commonName, $m) ? $m[1] : null;
    }

    /** Nome do titular sem o ":CNPJ" do fim do CN (regra pura). */
    public static function holderName(string $commonName): string
    {
        $name = trim((string)preg_replace('/:\d{11,14}\s*$/', '', $commonName));
        return $name !== '' ? $name : 'Titular não informado no certificado';
    }

    /** Dias até vencer (regra pura); negativo = vencido. */
    public static function daysLeft(string $expiresOn, ?string $today = null): int
    {
        return (int)floor((strtotime($expiresOn . ' 00:00:00') - strtotime(($today ?? date('Y-m-d')) . ' 00:00:00')) / 86400);
    }

    /**
     * Grava (ou troca) o certificado do condomínio.
     *
     * @return array<string, mixed> o mesmo que status()
     */
    public function save(User $user, int $condominiumId, string $pfx, string $password): array
    {
        $condominium = $this->condominium($user, $condominiumId);
        $this->throttle($user);
        $data = self::inspect($pfx, $password);
        $document = preg_replace('/\D/', '', (string)($condominium['document'] ?? ''));
        if ($document === '') {
            throw new DomainException('Cadastre o CNPJ do condomínio antes de enviar o certificado (Condomínios › editar).');
        }
        if ($data['holder_document'] !== null && $data['holder_document'] !== $document) {
            throw new DomainException('Este certificado é do CNPJ ' . self::formatCnpj($data['holder_document']) . ', e o condomínio é '
                . self::formatCnpj($document) . '. Envie o certificado do próprio condomínio.');
        }
        $sealed = $this->vault()->seal(['pfx' => base64_encode($pfx), 'password' => $password], self::context($condominiumId));
        $before = $this->row($condominiumId);
        $this->pdo->prepare('INSERT INTO erp_nfse_certificates (condominium_id, secrets, holder_name, holder_document, issuer_name, serial_hint, valid_from,
                expires_on, fingerprint, created_by, updated_by)
            VALUES (:c, :s, :h, :d, :i, :sh, :f, :e, :fp, :u, :u2)
            ON DUPLICATE KEY UPDATE secrets = VALUES(secrets), holder_name = VALUES(holder_name), holder_document = VALUES(holder_document),
                issuer_name = VALUES(issuer_name), serial_hint = VALUES(serial_hint), valid_from = VALUES(valid_from), expires_on = VALUES(expires_on),
                fingerprint = VALUES(fingerprint), updated_by = VALUES(updated_by)')
            ->execute(['c' => $condominiumId, 's' => $sealed, 'h' => $data['holder_name'], 'd' => $data['holder_document'], 'i' => $data['issuer_name'],
                'sh' => $data['serial_hint'], 'f' => $data['valid_from'], 'e' => $data['expires_on'], 'fp' => $data['fingerprint'], 'u' => (int)$user->id, 'u2' => (int)$user->id]);
        Audit::record($before === null ? 'create' : 'update', 'erp_nfse_certificates', $condominiumId,
            $before === null ? null : ['expires_on' => $before['expires_on'], 'fingerprint' => substr((string)$before['fingerprint'], 0, 12)],
            ['expires_on' => $data['expires_on'], 'fingerprint' => substr($data['fingerprint'], 0, 12)]);
        return (array)$this->status($user, $condominiumId);
    }

    /** Apaga o certificado do condomínio (as notas param até enviar outro). */
    public function remove(User $user, int $condominiumId): void
    {
        $this->condominium($user, $condominiumId);
        $before = $this->row($condominiumId);
        if ($before === null) {
            throw new DomainException('Este condomínio não tem certificado.');
        }
        $this->pdo->prepare('DELETE FROM erp_nfse_certificates WHERE condominium_id = :c')->execute(['c' => $condominiumId]);
        Audit::record('delete', 'erp_nfse_certificates', $condominiumId, ['expires_on' => $before['expires_on']], null);
    }

    /** Metadados para a tela, sem segredo nenhum; null = sem certificado. */
    public function status(User $user, int $condominiumId): ?array
    {
        $this->condominium($user, $condominiumId);
        $row = $this->row($condominiumId);
        return $row === null ? null : self::present($row);
    }

    /** @param array<string, mixed> $row */
    public static function present(array $row, ?string $today = null): array
    {
        $days = self::daysLeft((string)$row['expires_on'], $today);
        return ['holder_name' => (string)$row['holder_name'], 'holder_document' => $row['holder_document'] !== null ? self::formatCnpj((string)$row['holder_document']) : null,
            'issuer_name' => $row['issuer_name'], 'serial_hint' => $row['serial_hint'], 'valid_from' => (string)$row['valid_from'],
            'expires_on' => (string)$row['expires_on'], 'days_left' => $days, 'state' => $days < 0 ? 'expired' : ($days <= self::WARN_DAYS ? 'expiring' : 'valid'),
            'updated_at' => (string)$row['updated_at']];
    }

    /**
     * Par em PEM para assinar a DPS e abrir a conexão com a Receita (só para o motor de emissão; nunca para a tela).
     *
     * Também assina as atas e editais em PDF (ADR 0828).
     *
     * @return array{certificate:string, private_key:string, expires_on:string, holder_name:string, holder_document:string}
     */
    public function material(int $condominiumId): array
    {
        $row = $this->row($condominiumId) ?? throw new DomainException('O condomínio não tem certificado A1. Envie em Condomínios › Nota fiscal.');
        $secrets = $this->vault()->open((string)$row['secrets'], self::context($condominiumId));
        $data = self::inspect((string)base64_decode($secrets['pfx'] ?? '', true), (string)($secrets['password'] ?? ''));
        return ['certificate' => $data['certificate'], 'private_key' => $data['private_key'], 'expires_on' => $data['expires_on'],
            'holder_name' => (string)$data['holder_name'], 'holder_document' => (string)($data['holder_document'] ?? '')];
    }

    public static function context(int $condominiumId): string
    {
        return 'erp_nfse_certificates:' . $condominiumId;
    }

    public static function formatCnpj(string $digits): string
    {
        return strlen($digits) === 14 ? substr($digits, 0, 2) . '.' . substr($digits, 2, 3) . '.' . substr($digits, 5, 3) . '/' . substr($digits, 8, 4) . '-' . substr($digits, 12) : $digits;
    }

    /**
     * Abre o PKCS#12. O OpenSSL 3 recusa os .pfx antigos (RC2-40, comuns no A1 brasileiro) sem o provedor "legacy":
     * nesse caso tenta o comando openssl -legacy, com a senha passada pelo ambiente do processo (não aparece na lista
     * de processos) e o arquivo pela entrada padrão, sem nada em disco.
     *
     * @return array{cert:string, pkey:string}
     */
    private static function openPkcs12(string $pfx, string $password): array
    {
        $parts = [];
        if (@openssl_pkcs12_read($pfx, $parts, $password) && isset($parts['cert'], $parts['pkey'])) {
            return ['cert' => (string)$parts['cert'], 'pkey' => (string)$parts['pkey']];
        }
        $reason = (string)openssl_error_string();
        while (openssl_error_string() !== false) {
            // esvazia a fila de erros do OpenSSL
        }
        $legacy = self::openLegacy($pfx, $password);
        if ($legacy !== null) {
            return $legacy;
        }
        if (stripos($reason, 'mac verify') !== false || stripos($reason, 'password') !== false || $reason === '') {
            throw new InvalidArgumentException('Senha do certificado incorreta, ou o arquivo não é um certificado A1 (.pfx ou .p12).');
        }
        throw new InvalidArgumentException('Não consegui abrir o certificado. Confira a senha e se o arquivo é o A1 (.pfx ou .p12).');
    }

    /** @return array{cert:string, pkey:string}|null */
    private static function openLegacy(string $pfx, string $password): ?array
    {
        if (!function_exists('proc_open')) {
            return null;
        }
        $env = ['NFSE_PFX_PASS' => $password, 'PATH' => '/usr/local/bin:/usr/bin:/bin'];
        $process = @proc_open(['openssl', 'pkcs12', '-legacy', '-nodes', '-passin', 'env:NFSE_PFX_PASS'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($process)) {
            return null;
        }
        fwrite($pipes[0], $pfx);
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0) {
            return null;
        }
        preg_match('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $out, $cert);
        preg_match('/-----BEGIN (?:RSA |EC |ENCRYPTED )?PRIVATE KEY-----.+?-----END (?:RSA |EC |ENCRYPTED )?PRIVATE KEY-----/s', $out, $key);
        return isset($cert[0], $key[0]) ? ['cert' => $cert[0], 'pkey' => $key[0]] : null;
    }

    private static function der(string $pem): string
    {
        $body = preg_replace('/-----[^-]+-----|\s+/', '', $pem);
        return (string)base64_decode((string)$body, true);
    }

    private static function subjectText(mixed $value): string
    {
        return is_array($value) ? (string)end($value) : (string)$value;
    }

    private function condominium(User $user, int $condominiumId): array
    {
        if (!$this->scope->canAccess($user, $condominiumId)) {
            throw new RegistryNotFound();
        }
        $stmt = $this->pdo->prepare('SELECT id, name, document FROM condominiums WHERE id = :id');
        $stmt->execute(['id' => $condominiumId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : throw new RegistryNotFound();
    }

    private function row(int $condominiumId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_nfse_certificates WHERE condominium_id = :c');
        $stmt->execute(['c' => $condominiumId]);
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

    private function throttle(User $user, ?int $now = null): void
    {
        $now ??= time();
        $hash = LoginThrottle::hash('nfse-cert-user:' . (int)$user->id);
        try {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM auth_throttle_events WHERE scope = :s AND subject_hash = :h AND created_at > :since');
            $stmt->execute(['s' => self::THROTTLE_SCOPE, 'h' => $hash, 'since' => $now - self::THROTTLE_WINDOW]);
            $count = (int)$stmt->fetchColumn();
            if ($count < self::THROTTLE_MAX) {
                $this->pdo->prepare('INSERT INTO auth_throttle_events (scope, subject_hash, created_at) VALUES (:s, :h, :t)')
                    ->execute(['s' => self::THROTTLE_SCOPE, 'h' => $hash, 't' => $now]);
            }
        } catch (\Throwable $error) {
            AppLogger::log('error', 'Limite do certificado da NFS-e indisponível', ['event_type' => 'nfse_certificate_throttle_unavailable', 'error_class' => $error::class], 'erp');
            throw new DomainException('Não foi possível conferir o limite de tentativas agora. Tente de novo mais tarde.');
        }
        if ($count >= self::THROTTLE_MAX) {
            throw new DomainException('Muitas tentativas na última hora. Espere um pouco e tente de novo.');
        }
    }
}

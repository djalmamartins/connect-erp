<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use DomainException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Banking\BankVault;
use Source\Services\Erp\Nfse\CondominiumNfse;
use Source\Services\Erp\Nfse\NationalNfseClient;
use Source\Services\Erp\Nfse\NfseCertificates;
use Source\Services\Erp\Nfse\NfseHttp;
use Source\Services\Erp\Nfse\NfseProfiles;
use Source\Services\Erp\Nfse\XmlSignature;
use Source\Services\Erp\Registry\RegistryNotFound;

/** CN-024 (ADR 0764) no MariaDB: certificado cifrado, conta dos 80%, nota do boleto pago para o inquilino, e-mail na fila, escopo. */
final class CondominiumNfseIntegrationTest extends TestCase
{
    private const CNPJ = '12345678000195';

    private int $condominium;
    private int $other;
    private int $unit;
    private int $tenant;
    private User $admin;
    private BankVault $vault;
    private int $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare("INSERT INTO condominiums (name, document, status, zip_code, street, number, district, city, state) VALUES (?, ?, 'active', '30130010', 'Avenida Afonso Pena', '1500', 'Centro', 'Belo Horizonte', 'MG')")
            ->execute(['Residencial Belas Artes', self::CNPJ]);
        $this->condominium = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES ('Outro', 'active')")->execute();
        $this->other = (int)$this->pdo->lastInsertId();
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->condominium);
        $this->admin = (new User())->findById($id);
        $this->pdo->prepare("INSERT INTO erp_units (condominium_id, number, cib, billing_responsible, status) VALUES (?, '101', 'ABC12345', 'inquilino', 'active')")
            ->execute([$this->condominium]);
        $this->unit = (int)$this->pdo->lastInsertId();
        $resident = $this->pdo->prepare("INSERT INTO erp_residents (condominium_id, unit_id, unit_label, relationship, name, document, email, status) VALUES (?, ?, 'Apto 101', ?, ?, ?, ?, 'active')");
        $resident->execute([$this->condominium, $this->unit, 'owner', 'Pedro Proprietário', '52998224725', 'pedro@test.local']);
        $resident->execute([$this->condominium, $this->unit, 'tenant', 'Ana Inquilina', '11144477735', 'ana@test.local']);
        $this->tenant = (int)$this->pdo->lastInsertId();
        $this->vault = new BankVault(base64_encode(random_bytes(32)));
    }

    public function testEightyPercentShareFromPaidRevenue(): void
    {
        $this->entry(700000, '2026-11-10', $this->unit);
        $this->entry(300000, '2026-11-12', null, 'Aluguel da antena');
        $this->entry(999999, '2025-01-10', null, 'Fora da janela');
        $share = (new NfseProfiles($this->pdo))->revenueShare($this->condominium, new DateTimeImmutable('2026-12-05'));
        self::assertSame([700000, 300000, 70.0, 'below'], [$share['unit_cents'], $share['other_cents'], $share['percent'], $share['level']]);
    }

    public function testCertificateIsSealedCheckedAndScoped(): void
    {
        $certificates = new NfseCertificates($this->pdo, $this->vault);
        $status = $certificates->save($this->admin, $this->condominium, $this->pfx(self::CNPJ), 'senha-teste');
        self::assertSame(['RESIDENCIAL BELAS ARTES', '12.345.678/0001-95', 'valid'], [$status['holder_name'], $status['holder_document'], $status['state']]);
        $sealed = (string)$this->pdo->query('SELECT secrets FROM erp_nfse_certificates')->fetchColumn();
        self::assertStringNotContainsString('senha-teste', $sealed, 'Senha nunca em texto puro.');
        self::assertArrayNotHasKey('secrets', $status);
        self::assertStringContainsString('BEGIN', $certificates->material($this->condominium)['private_key']);

        try {
            $certificates->save($this->admin, $this->condominium, $this->pfx('99888777000166'), 'senha-teste');
            self::fail('Certificado de outro CNPJ passou.');
        } catch (DomainException $e) {
            self::assertStringContainsString('99.888.777/0001-66', $e->getMessage());
        }
        $this->expectException(RegistryNotFound::class);
        $certificates->save($this->admin, $this->other, $this->pfx(self::CNPJ), 'senha-teste');
    }

    public function testPaidChargeBecomesNoteForTenantAndEmail(): void
    {
        $this->pdo->exec("INSERT INTO erp_settings (condominium_id, setting_key, value_json) VALUES (NULL, 'nfse.enabled', 'true')");
        (new NfseProfiles($this->pdo))->save($this->admin, $this->condominium, ['situation' => 'regular_opt_in', 'starts_on' => '2026-01-01', 'issue_moment' => 'payment',
            'city_code' => '3106200', 'operation_code' => '000001', 'cst' => '410', 'class_code' => '410999', 'dps_series' => '1']);
        $entry = $this->entry(115000, '2026-12-04', $this->unit, 'Taxa condominial dez/2026');
        $http = new class implements NfseHttp {
            public array $calls = [];
            public function request(string $method, string $url, ?string $jsonBody, array $tls): array
            {
                $this->calls[] = ['url' => $url, 'xml' => (string)gzdecode((string)base64_decode((string)json_decode((string)$jsonBody, true)['dpsXmlGZipB64']))];
                $nfse = '<NFSe><infNFSe><nNFSe>77</nNFSe></infNFSe></NFSe>';
                return ['status' => 201, 'body' => (string)json_encode(['chaveAcesso' => str_repeat('3', 50), 'nfseXmlGZipB64' => base64_encode((string)gzencode($nfse))])];
            }
        };
        $certificates = new NfseCertificates($this->pdo, $this->vault);
        $engine = new CondominiumNfse($this->pdo, new NationalNfseClient($http), $certificates, new DateTimeImmutable('2026-12-05 10:00:00'));

        $off = $engine->run();
        self::assertSame('nota para moradores desligada', $off['skipped'] ?? null, 'ADR 0808: sem a chave da nota para moradores nada sai.');
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_nfse_documents')->fetchColumn());
        $this->pdo->exec("INSERT INTO erp_settings (condominium_id, setting_key, value_json) VALUES (NULL, 'nfse.residents_enabled', 'true')");

        $first = $engine->run();
        self::assertSame([1, 1, 0], [$first['created'], $first['blocked'], $first['issued']], 'Sem certificado a nota fica com dado faltando.');
        self::assertStringContainsString('certificado', (string)$this->pdo->query('SELECT message FROM erp_nfse_documents')->fetchColumn());

        $certificates->save($this->admin, $this->condominium, $this->pfx(self::CNPJ), 'senha-teste');
        $second = $engine->run();
        self::assertSame([0, 1], [$second['created'], $second['issued']]);
        self::assertCount(1, $http->calls);
        self::assertStringContainsString('producaorestrita', $http->calls[0]['url']);
        self::assertTrue(XmlSignature::verify($http->calls[0]['xml']));
        self::assertStringContainsString('<CPF>11144477735</CPF>', $http->calls[0]['xml'], 'Tomador = inquilino (responsável pela cobrança).');
        self::assertStringContainsString('<cCIB>ABC12345</cCIB>', $http->calls[0]['xml']);

        $doc = $this->pdo->query('SELECT * FROM erp_nfse_documents')->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['issued', '77', $this->tenant, 'entry:' . $entry, 'restricted'], [$doc['status'], $doc['nfse_number'], (int)$doc['taker_resident_id'], $doc['source_key'], $doc['environment']]);
        self::assertNotNull($doc['emailed_at']);
        $outbox = $this->pdo->query("SELECT status, payload_json FROM erp_notification_outbox WHERE event_type = 'nfse.issued'")->fetch(\PDO::FETCH_ASSOC);
        self::assertNotFalse($outbox, 'E-mail da nota na fila.');
        self::assertNotSame('cancelled', $outbox['status'], 'nfse.issued é e-mail permitido ao morador.');
        self::assertSame(['77', 115000], [json_decode((string)$outbox['payload_json'], true)['nfse_number'] ?? null, json_decode((string)$outbox['payload_json'], true)['amount_cents'] ?? null]);

        self::assertSame(0, $engine->run()['created'], 'Não repete a nota.');
        $docs = $engine->documents($this->admin, $this->condominium);
        self::assertSame('***.444.777-**', $docs[0]['taker_document']);
        $this->expectException(RegistryNotFound::class);
        $engine->documents($this->admin, $this->other);
    }

    private function entry(int $cents, string $paidOn, ?int $unit, string $description = 'Taxa condominial'): int
    {
        if (!isset($this->account)) {
            $this->pdo->prepare("INSERT INTO erp_chart_accounts (condominium_id, code, name, nature, kind, status) VALUES (?, '1.01', 'Taxa condominial', 'receita', 'analitica', 'active')")
                ->execute([$this->condominium]);
            $this->account = (int)$this->pdo->lastInsertId();
        }
        $this->pdo->prepare("INSERT INTO erp_entries (condominium_id, nature, chart_account_id, unit_id, description, amount_cents, competence, due_on, paid_on, status)
            VALUES (?, 'receita', ?, ?, ?, ?, ?, ?, ?, 'active')")->execute([$this->condominium, $this->account, $unit, $description, $cents, substr($paidOn, 0, 7), $paidOn, $paidOn]);
        return (int)$this->pdo->lastInsertId();
    }

    private function pfx(string $cnpj): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'RESIDENCIAL BELAS ARTES:' . $cnpj, 'countryName' => 'BR'], $key, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
        openssl_pkcs12_export($cert, $pfx, $key, 'senha-teste');
        return $pfx;
    }
}

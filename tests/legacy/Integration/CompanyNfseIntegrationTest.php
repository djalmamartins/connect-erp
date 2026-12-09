<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use DomainException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Banking\BankVault;
use Source\Services\Erp\ManagementFees;
use Source\Services\Erp\Nfse\CompanyNfse;
use Source\Services\Erp\Nfse\DpsXml;
use Source\Services\Erp\Nfse\NationalNfseClient;
use Source\Services\Erp\Nfse\NfseHttp;
use Source\Services\Erp\Registry\RegistryNotFound;

/** ADR 0808 no MariaDB: nota da Connect para o condomínio todo mês, falta de dado, envio, número, XML, escopo e dono dos dados. */
final class CompanyNfseIntegrationTest extends TestCase
{
    private const CONNECT = '11222333000181';
    private const CONDO = '12345678000195';

    private int $condominium;
    private int $other;
    private User $admin;
    private BankVault $vault;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare("INSERT INTO condominiums (name, document, status, city, state) VALUES ('Residencial Belas Artes', ?, 'active', 'Conselheiro Lafaiete', 'MG')")->execute([self::CONDO]);
        $this->condominium = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES ('Outro', 'active')")->execute();
        $this->other = (int)$this->pdo->lastInsertId();
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->condominium);
        $this->admin = (new User())->findById($id);
        $contract = $this->pdo->prepare("INSERT INTO erp_management_contracts (condominium_id, monthly_fee_cents, start_date, due_day, service_description, status) VALUES (?, ?, '2026-06-01', 10, ?, ?)");
        $contract->execute([$this->condominium, 150000, ManagementFees::DEFAULT_SERVICE, 'active']);
        $contract->execute([$this->other, 90000, ManagementFees::DEFAULT_SERVICE, 'suspended']);
        $this->vault = new BankVault(base64_encode(random_bytes(32)));
        $this->pdo->exec("INSERT INTO erp_settings (condominium_id, setting_key, value_json) VALUES (NULL, 'nfse.enabled', 'true')");
    }

    public function testMonthlyNoteWaitsForDataThenIssues(): void
    {
        $http = new class implements NfseHttp {
            public array $calls = [];
            public function request(string $method, string $url, ?string $jsonBody, array $tls): array
            {
                $this->calls[] = ['url' => $url, 'xml' => (string)gzdecode((string)base64_decode((string)json_decode((string)$jsonBody, true)['dpsXmlGZipB64']))];
                return ['status' => 201, 'body' => (string)json_encode(['chaveAcesso' => str_repeat('5', 50),
                    'nfseXmlGZipB64' => base64_encode((string)gzencode('<NFSe><infNFSe><nNFSe>12</nNFSe></infNFSe></NFSe>'))])];
            }
        };
        $this->pdo->exec("INSERT INTO erp_company_nfse (id, monthly_enabled, issue_day) VALUES (1, 1, 5) ON DUPLICATE KEY UPDATE monthly_enabled = 1, issue_day = 5");
        $engine = fn (string $day): CompanyNfse => new CompanyNfse($this->pdo, new NationalNfseClient($http), new DateTimeImmutable($day . ' 09:00:00'), $this->vault, self::CONNECT);

        $before = $engine('2027-01-04')->run();
        self::assertSame(0, $before['requested'], 'Antes do dia escolhido não pede nada.');

        $first = $engine('2027-01-05')->run();
        self::assertSame([1, 1, 0], [$first['requested'], $first['blocked'], $first['issued']], 'Só o contrato ativo; sem regime e certificado fica Falta dado.');
        $message = (string)$this->pdo->query("SELECT message FROM erp_nfse_requests")->fetchColumn();
        self::assertStringContainsString('regime tributário', $message);
        self::assertStringContainsString('certificado A1 da Connect', $message);
        self::assertSame([], $http->calls);

        $this->pdo->prepare("UPDATE erp_company_nfse SET tax_regime = 'simples', municipal_registration = '12345', certificate_secrets = ?, certificate_expires_on = '2027-12-01' WHERE id = 1")
            ->execute([$this->vault->seal(['pfx' => base64_encode($this->pfx(self::CONNECT)), 'password' => 'senha-teste'], CompanyNfse::VAULT_CONTEXT)]);
        $second = $engine('2027-01-06')->run();
        self::assertSame([0, 1], [$second['requested'], $second['issued']], 'Um pedido por contrato e mês; com os dados, sai.');
        self::assertCount(1, $http->calls);
        self::assertStringContainsString('producaorestrita', $http->calls[0]['url']);
        $doc = new \DOMDocument();
        $doc->loadXML($http->calls[0]['xml']);
        $x = new \DOMXPath($doc);
        $x->registerNamespace('n', DpsXml::NS);
        self::assertSame([self::CONNECT, self::CONDO, '171201', '1500.00', '3118304'], [$x->evaluate('string(//n:prest/n:CNPJ)'), $x->evaluate('string(//n:toma/n:CNPJ)'),
            $x->evaluate('string(//n:cTribNac)'), $x->evaluate('string(//n:vServ)'), $x->evaluate('string(//n:cLocPrestacao)')]);
        self::assertSame(1.0, $x->evaluate('count(//*[local-name()="Signature"])'), 'DPS assinada.');
        $row = $this->pdo->query("SELECT status, nfse_number, origin, dps_number, environment FROM erp_nfse_requests")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['issued', '12', 'monthly', 1, 'restricted'], [$row['status'], $row['nfse_number'], $row['origin'], (int)$row['dps_number'], $row['environment']]);
        self::assertSame(2, (int)$this->pdo->query('SELECT next_dps_number FROM erp_company_nfse')->fetchColumn());

        $id = (int)$this->pdo->query('SELECT id FROM erp_nfse_requests')->fetchColumn();
        self::assertStringContainsString('<nNFSe>12</nNFSe>', $engine('2027-01-06')->nfseXml($this->admin, $id)['xml']);
        $this->expectException(DomainException::class);
        (new ManagementFees($this->pdo))->cancel($this->admin, $id, 'Emitida não cancela');
    }

    public function testScopeAndOnlyGlobalAdminChangesConnectData(): void
    {
        $engine = new CompanyNfse($this->pdo, null, new DateTimeImmutable('2027-01-05 09:00:00'), $this->vault, self::CONNECT);
        $engine->requestMonth('2027-01');
        $this->pdo->prepare("INSERT INTO erp_management_contracts (condominium_id, monthly_fee_cents, start_date, due_day, service_description, status) VALUES (?, 1, '2026-01-01', 1, 'x', 'active') ON DUPLICATE KEY UPDATE status = 'active'")
            ->execute([$this->other]);
        $engine->requestMonth('2027-01');
        $outside = (int)$this->pdo->query("SELECT id FROM erp_nfse_requests WHERE condominium_id = {$this->other}")->fetchColumn();
        try {
            $engine->preview($this->admin, $outside);
            self::fail('Pedido de condomínio fora do escopo abriu.');
        } catch (RegistryNotFound) {
            self::assertTrue(true);
        }
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Administrador global');
        $engine->save($this->admin, ['tax_regime' => 'simples']);
    }

    private function pfx(string $cnpj): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'CONNECT ADMINISTRADORA:' . $cnpj, 'countryName' => 'BR'], $key, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
        openssl_pkcs12_export($cert, $pfx, $key, 'senha-teste');
        return $pfx;
    }
}

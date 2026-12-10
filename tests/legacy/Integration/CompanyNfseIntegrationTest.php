<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use DomainException;
use MovesOSTests\TestCase;
use Source\Controllers\Erp\Connect\CompanyFinanceScreens;
use Source\Models\User;
use Source\Support\Access;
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

    /** ADR 0811: Minha empresa › Emitir notas do mês (pedir as que faltam e enviar a fila) e a lista paginada. */
    public function testMinhaEmpresaMonthAndNotesList(): void
    {
        $http = new class implements NfseHttp {
            public int $calls = 0;
            public function request(string $method, string $url, ?string $jsonBody, array $tls): array
            {
                $this->calls++;
                return ['status' => 201, 'body' => (string)json_encode(['chaveAcesso' => str_repeat('7', 50),
                    'nfseXmlGZipB64' => base64_encode((string)gzencode('<NFSe><infNFSe><nNFSe>31</nNFSe></infNFSe></NFSe>'))])];
            }
        };
        $this->pdo->prepare("INSERT INTO erp_company_nfse (id, tax_regime, municipal_registration, certificate_secrets, certificate_expires_on) VALUES (1, 'simples', '12345', ?, '2027-12-01')
            ON DUPLICATE KEY UPDATE tax_regime = VALUES(tax_regime), municipal_registration = VALUES(municipal_registration), certificate_secrets = VALUES(certificate_secrets), certificate_expires_on = VALUES(certificate_expires_on)")
            ->execute([$this->vault->seal(['pfx' => base64_encode($this->pfx(self::CONNECT)), 'password' => 'senha-teste'], CompanyNfse::VAULT_CONTEXT)]);
        $engine = new CompanyNfse($this->pdo, new NationalNfseClient($http), new DateTimeImmutable('2027-01-03 09:00:00'), $this->vault, self::CONNECT);
        $permissions = ['erp.access', CompanyFinanceScreens::PERMISSION, CompanyFinanceScreens::MANAGE];
        $global = $this->userWithRole('super_admin', [...$permissions, CondominiumScope::ALL_PERMISSION]);

        $month = $engine->month('2027-01');
        self::assertSame([1, 0, 1], [$month['contracts'], $month['requested'], $month['missing_total']], 'Só o contrato ativo conta.');
        self::assertSame(['Residencial Belas Artes', true, 150000], [$month['missing'][0]['condominium_name'], $month['missing'][0]['has_cnpj'], $month['missing'][0]['amount_cents']]);

        try {
            $engine->requestMonthBy($this->userWithRole('manager', $permissions), '2027-01');
            self::fail('Quem não alcança todos os condomínios pediu o mês inteiro.');
        } catch (DomainException $e) {
            self::assertStringContainsString('Administrador global', $e->getMessage());
        }
        self::assertSame(1, $engine->requestMonthBy($global, '2027-01'));
        self::assertSame(0, $engine->requestMonthBy($global, '2027-01'), 'Clicar de novo não repete o pedido.');
        $month = $engine->month('2027-01');
        self::assertSame([1, 1, 0], [$month['requested'], $month['queued'], $month['missing_total']]);
        self::assertSame('manual', (string)$this->pdo->query('SELECT origin FROM erp_nfse_requests')->fetchColumn());

        self::assertSame(['issued' => 1, 'blocked' => 0, 'rejected' => 0, 'failed' => 0], $engine->issueMonth($global, '2027-01'));
        self::assertSame(1, $http->calls);
        self::assertSame([1, 0], [$engine->month('2027-01')['issued'], $engine->month('2027-01')['queued']]);

        $issued = $engine->notes(['competence' => '2027-01', 'situation' => 'emitidas', 'search' => 'Belas']);
        self::assertSame([1, 1, '31', 150000], [$issued['total'], $issued['pages'], $issued['data'][0]['nfse_number'], $issued['amount_cents']]);
        self::assertSame(1, $engine->notes(['competence' => null, 'situation' => null, 'search' => '31'])['total'], 'Busca pelo número da nota.');
        self::assertSame(0, $engine->notes(['competence' => null, 'situation' => 'abertas', 'search' => ''])['total']);
        self::assertSame(0, $engine->notes(['competence' => '2027-02', 'situation' => null, 'search' => ''])['total']);
        self::assertSame(1, $engine->notes(['competence' => null, 'situation' => null, 'search' => "' OR 1=1 --"], 9)['page'], 'Página fora do fim volta para a última; busca é parâmetro.');

        $this->pdo->exec("UPDATE erp_settings SET value_json = 'false' WHERE setting_key = 'nfse.enabled'");
        $this->expectException(DomainException::class);
        $engine->requestMonthBy($global, '2027-02');
    }

    /** @param list<string> $permissions */
    private function userWithRole(string $slug, array $permissions): User
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM access_roles WHERE slug = ?');
        $stmt->execute([$slug]);
        if (!$stmt->fetchColumn()) {
            $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 50)')->execute([$slug, $slug]);
        }
        $id = $this->createUser(['level' => 2]);
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) SELECT ?, id FROM access_roles WHERE slug = ?')->execute([$id, $slug]);
        foreach ($permissions as $permission) {
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'ERP')")->execute([$permission, $permission]);
            $this->pdo->prepare('INSERT IGNORE INTO access_role_permissions (role_id, permission_id) SELECT r.id, p.id FROM access_roles r JOIN access_permissions p ON p.slug = ? WHERE r.slug = ?')->execute([$permission, $slug]);
        }
        (new CondominiumScope($this->pdo))->grant($id, $this->condominium);
        Access::clear();
        return (new User())->findById($id);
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

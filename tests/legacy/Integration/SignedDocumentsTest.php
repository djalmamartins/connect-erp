<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\SignedDocuments;
use Source\Services\Erp\Signature\PdfSignatures;
use Source\Services\Erp\Signature\PdfSigner;
use Source\Support\Storage\LocalDocumentStore;

/**
 * Atas e editais assinados com certificado digital (ADR 0828) no MariaDB de teste: só o Administrador global gera; o
 * PDF sai assinado pela Connect e pelo condomínio; a pessoa do link devolve o PDF assinado e o documento fecha; cada
 * passo é uma versão nova; cancelar derruba os links. Certificados de teste gerados aqui. Exemplo de Minas Gerais:
 * Residencial Belas Artes, em Conselheiro Lafaiete.
 */
final class SignedDocumentsTest extends TestCase
{
    private string $dir;
    private int $condo;
    private int $assembly;
    /** @var array<string, array{certificate:string, private_key:string, holder_name:string, holder_document:string}> */
    private array $certs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/signed-docs-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        $this->pdo->prepare("INSERT INTO condominiums (name, status, city, state) VALUES ('Residencial Belas Artes', 'active', 'Conselheiro Lafaiete', 'MG')")->execute();
        $this->condo = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_assemblies (condominium_id, kind, mode, title, location, first_call_at, status, closed_at, minutes, minutes_sha256)
            VALUES (?, 'ordinaria', 'presencial', 'AGO 2027', 'Salão de festas', '2026-12-10 19:00:00', 'closed', '2026-12-10 21:00:00', ?, ?)")
            ->execute([$this->condo, "Aprovada a previsão orçamentária de 2027.", hash('sha256', 'ata')]);
        $this->assembly = (int)$this->pdo->lastInsertId();
    }

    protected function tearDown(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() ? rmdir((string)$file) : unlink((string)$file);
        }
        rmdir($this->dir);
        parent::tearDown();
    }

    public function testGlobalAdminGeneratesSignedMinutesAndThePersonSignsByTheLink(): void
    {
        $admin = $this->user('super_admin', ['erp.access', SignedDocuments::PERMISSION, CondominiumScope::ALL_PERMISSION], []);
        $service = $this->service();

        $result = $service->create($admin, 'assembly_minutes', $this->assembly, [['role' => 'Presidente da mesa', 'name' => 'Maria Aparecida dos Santos']]);
        $doc = $result['document'];
        self::assertSame('waiting', $doc['status']);
        self::assertSame(['connect', 'condominium', 'person'], array_column($doc['signers'], 'kind'));
        self::assertSame(['signed', 'signed', 'pending'], array_column($doc['signers'], 'status'));
        self::assertCount(1, $result['links']);
        self::assertCount(1, $doc['versions']);

        $first = $service->download($admin, $doc['id']);
        $signatures = PdfSignatures::inspect($first['content']);
        self::assertSame([true, true], array_column($signatures, 'valid'));
        self::assertSame(['CONNECT ADMINISTRACAO DE CONDOMINIOS LTDA', 'CONDOMINIO RESIDENCIAL BELAS ARTES'], array_column($signatures, 'signer'));
        self::assertSame('ata-assinado-' . $this->assembly . '-v1.pdf', $first['filename']);

        // O token só vale guardado como hash.
        $token = (string)reset($result['links']);
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_signed_document_signers WHERE token_hash = '" . $token . "'")->fetchColumn());

        // A pessoa abre o link, baixa, assina (como o gov.br) e devolve.
        $view = $service->bySigner($token);
        self::assertSame(['Presidente da mesa', 'Maria Aparecida dos Santos', 'pending'], [$view['signer']['role'], $view['signer']['name'], $view['signer']['status']]);
        $download = $service->pdfForSigner($token);
        self::assertSame($first['content'], $download['content']);
        $person = $this->cert('MARIA APARECIDA DOS SANTOS', 'Gov-Br');
        $signed = PdfSigner::sign($download['content'], $person['certificate'], $person['private_key']);

        $receipt = $service->receive($token, $signed, '200.10.20.30');
        self::assertSame(['MARIA APARECIDA DOS SANTOS', true, true], [$receipt['signer'], $receipt['matches'], $receipt['complete']]);

        $doc = $service->find($admin, $doc['id']);
        self::assertSame('complete', $doc['status']);
        self::assertSame(['gov_br', true], [$doc['signers'][2]['certificate_type'], $doc['signers'][2]['name_matches']]);
        self::assertCount(2, $doc['versions']);
        self::assertSame($signed, $service->download($admin, $doc['id'])['content']);
        self::assertSame($first['content'], $service->download($admin, $doc['id'], 1)['content'], 'a versão anterior continua guardada');
        self::assertNull($service->bySigner($token), 'o link usado deixa de valer');
        self::assertGreaterThanOrEqual(2, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity IN ('erp_signed_documents','erp_signed_document_signers')")->fetchColumn());
    }

    public function testOnlyTheGlobalAdminCanGenerate(): void
    {
        $operator = $this->user('operator', ['erp.access', 'erp.assemblies.view', 'erp.assemblies.manage', SignedDocuments::PERMISSION], [$this->condo]);
        $service = $this->service();
        self::assertFalse($service->allowed($operator), 'sem acesso a todos os condomínios não é o Administrador global');
        $this->expectException(DomainException::class);
        $service->create($operator, 'assembly_minutes', $this->assembly, []);
    }

    public function testWithoutTheCondominiumCertificateNothingIsCreated(): void
    {
        $admin = $this->user('super_admin', ['erp.access', SignedDocuments::PERMISSION, CondominiumScope::ALL_PERMISSION], []);
        $service = new SignedDocuments($this->pdo, null, new LocalDocumentStore($this->dir), fn (): array => $this->connect(),
            static fn (int $id): array => throw new DomainException('O condomínio não tem certificado A1 válido no sistema.'));
        try {
            $service->create($admin, 'assembly_notice', $this->assembly, []);
            self::fail('gerou sem o certificado do condomínio');
        } catch (DomainException $e) {
            self::assertStringContainsString('certificado A1', $e->getMessage());
        }
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_signed_documents')->fetchColumn());
    }

    public function testWrongFileIsRefusedAndCancelKillsTheLinks(): void
    {
        $admin = $this->user('super_admin', ['erp.access', SignedDocuments::PERMISSION, CondominiumScope::ALL_PERMISSION], []);
        $service = $this->service();
        $result = $service->create($admin, 'assembly_notice', $this->assembly, [['role' => 'Síndico(a)', 'name' => 'José da Silva']]);
        $token = (string)reset($result['links']);
        $person = $this->cert('JOSE DA SILVA', 'Gov-Br');

        // Assinou um PDF qualquer, não o que baixou.
        $other = PdfSigner::sign(\Source\Services\Erp\LetterheadDocument::pdf(['condominium' => 'X', 'title' => 'Y', 'body_html' => '<p>Z</p>']), $person['certificate'], $person['private_key']);
        try {
            $service->receive($token, $other);
            self::fail('aceitou outro PDF');
        } catch (DomainException $e) {
            self::assertStringContainsString('Este não é o PDF que você baixou', $e->getMessage());
        }
        self::assertSame('pending', $service->find($admin, $result['document']['id'])['signers'][2]['status']);

        // Link novo: o anterior deixa de valer.
        $signerId = $result['document']['signers'][2]['id'];
        $renewed = $service->renewLink($admin, $signerId);
        self::assertNull($service->bySigner($token));
        self::assertNotNull($service->bySigner($renewed));

        $service->cancel($admin, $result['document']['id'], 'Edital retificado');
        self::assertNull($service->bySigner($renewed), 'cancelado, nenhum link vale');
        self::assertSame('cancelled', $service->find($admin, $result['document']['id'])['status']);
    }

    public function testExpiredLinkDoesNotOpen(): void
    {
        $admin = $this->user('super_admin', ['erp.access', SignedDocuments::PERMISSION, CondominiumScope::ALL_PERMISSION], []);
        $result = $this->service()->create($admin, 'assembly_minutes', $this->assembly, [['role' => 'Secretário(a) da mesa', 'name' => 'Ana Lúcia Ferreira']]);
        $later = new SignedDocuments($this->pdo, null, new LocalDocumentStore($this->dir), fn (): array => $this->connect(), fn (int $id): array => $this->condominium(),
            new DateTimeImmutable('+31 days', new DateTimeZone('America/Sao_Paulo')));
        self::assertNull($later->bySigner((string)reset($result['links'])));
    }

    /** ADR 0828 + 0638: a certidão nada consta sai assinada sem pessoa no link; com conta vencida hoje, não sai. */
    public function testDebtCertificateIsSignedOnlyWithoutDebt(): void
    {
        $admin = $this->user('super_admin', ['erp.access', SignedDocuments::PERMISSION, CondominiumScope::ALL_PERMISSION, 'erp.unit_documents.view',
            'erp.unit_documents.manage'], []);
        $registry = new \Source\Services\Erp\Registry\RegistryService($this->pdo);
        $unit = $registry->save($admin, 'units', ['condominium_id' => $this->condo, 'number' => '101', 'type' => 'apartamento'])['id'];
        $documents = new \Source\Services\Erp\UnitDocuments($this->pdo);
        $certificate = $documents->issue($admin, ['kind' => 'debt_certificate', 'unit_id' => $unit]);
        self::assertSame('clear', $certificate['result']);

        // Papel sugerido com o nome em branco: ninguém mais assina, o documento já fecha.
        $result = $this->service()->create($admin, 'debt_certificate', $certificate['id'], [['role' => 'Síndico(a)', 'name' => '']]);
        self::assertSame('complete', $result['document']['status']);
        self::assertSame([], $result['links']);
        $pdf = $this->service()->download($admin, $result['document']['id']);
        self::assertSame('certidao-assinado-' . $certificate['id'] . '-v1.pdf', $pdf['filename']);
        self::assertSame([true, true], array_column(PdfSignatures::inspect($pdf['content']), 'valid'));

        // Venceu uma conta depois da emissão: a mesma certidão não sai mais assinada.
        $registry->save($admin, 'chart', ['code' => '1', 'nature' => 'receita', 'kind' => 'sintetica', 'name' => 'Receitas']);
        $fee = $registry->save($admin, 'chart', ['code' => '1.01', 'nature' => 'receita', 'kind' => 'analitica', 'name' => 'Taxa'])['id'];
        $registry->save($admin, 'entries', ['condominium_id' => $this->condo, 'nature' => 'receita', 'chart_account_id' => $fee, 'amount_cents' => '500,00',
            'competence' => date('Y-m', strtotime('-1 month')), 'description' => 'Taxa', 'due_on' => date('Y-m-d', strtotime('-5 days')), 'unit_id' => $unit]);
        try {
            $this->service()->create($admin, 'debt_certificate', $certificate['id'], []);
            self::fail('Assinou certidão com débito.');
        } catch (\Source\Services\Erp\DebtCertificateBlocked $blocked) {
            self::assertSame(1, $blocked->overdueCount);
        }
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_signed_documents WHERE kind = 'debt_certificate'")->fetchColumn());

        // Tipo trocado (assembleia com id do documento) não acha nada.
        $this->expectException(\Source\Services\Erp\Registry\RegistryNotFound::class);
        $this->service()->create($admin, 'tenant_quittance', $certificate['id'], []);
    }

    private function service(): SignedDocuments
    {
        return new SignedDocuments($this->pdo, null, new LocalDocumentStore($this->dir), fn (): array => $this->connect(), fn (int $id): array => $this->condominium());
    }

    private function connect(): array
    {
        return $this->cert('CONNECT ADMINISTRACAO DE CONDOMINIOS LTDA:12345678000199') + ['holder_name' => 'CONNECT ADMINISTRACAO DE CONDOMINIOS LTDA', 'holder_document' => '12345678000199'];
    }

    private function condominium(): array
    {
        return $this->cert('CONDOMINIO RESIDENCIAL BELAS ARTES:98765432000111') + ['holder_name' => 'CONDOMINIO RESIDENCIAL BELAS ARTES', 'holder_document' => '98765432000111'];
    }

    /** @return array{certificate:string, private_key:string} */
    private function cert(string $cn, string $organization = 'ICP-Brasil'): array
    {
        if (!isset($this->certs[$cn])) {
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
            $csr = openssl_csr_new(['countryName' => 'BR', 'organizationName' => $organization, 'commonName' => $cn], $key, ['digest_alg' => 'sha256']);
            openssl_x509_export(openssl_csr_sign($csr, null, $key, 30, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX)), $certificate);
            openssl_pkey_export($key, $private);
            $this->certs[$cn] = ['certificate' => $certificate, 'private_key' => $private];
        }
        return $this->certs[$cn];
    }

    /** @param list<string> $permissions @param list<int> $condominiums */
    private function user(string $roleSlug, array $permissions, array $condominiums): User
    {
        $userId = $this->createUser(['level' => 2]);
        $roleId = $this->pdo->prepare('SELECT id FROM access_roles WHERE slug = ?');
        $roleId->execute([$roleSlug]);
        $role = (int)($roleId->fetchColumn() ?: 0);
        if ($role === 0) {
            $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 40)')->execute([$roleSlug, $roleSlug]);
            $role = (int)$this->pdo->lastInsertId();
        }
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, $role]);
        foreach ($permissions as $permission) {
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'ERP')")->execute([$permission, $permission]);
            $this->pdo->prepare('INSERT IGNORE INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug = ?')->execute([$role, $permission]);
        }
        foreach ($condominiums as $condominium) {
            $this->pdo->prepare('INSERT INTO user_condominium_access (user_id, condominium_id) VALUES (?, ?)')->execute([$userId, $condominium]);
        }
        return (new User())->findById($userId);
    }
}

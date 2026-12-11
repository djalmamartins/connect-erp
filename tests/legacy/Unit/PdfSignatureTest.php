<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\SignedDocumentScreens;
use Source\Services\Erp\LetterheadDocument;
use Source\Services\Erp\SignedDocuments;
use Source\Services\Erp\UnitDocuments;
use Source\Services\Erp\Signature\PdfSignatures;
use Source\Services\Erp\Signature\PdfSigner;

/**
 * Assinatura PAdES dos PDFs (ADR 0828), sem banco: a Connect e o condomínio assinam em sequência, uma pessoa assina
 * por cima (como o gov.br), e o verificador recusa arquivo mudado ou sem assinatura nova. Os certificados são de
 * teste, gerados aqui (nunca um certificado real). Exemplo de Minas Gerais: Residencial Belas Artes, em Conselheiro
 * Lafaiete.
 */
final class PdfSignatureTest extends TestCase
{
    /** @var array<string, array{certificate:string, private_key:string}> */
    private static array $certificates = [];

    private static function certificate(string $cn, string $organization = 'ICP-Brasil', bool $ec = false): array
    {
        if (isset(self::$certificates[$cn])) {
            return self::$certificates[$cn];
        }
        $key = openssl_pkey_new($ec ? ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'] : ['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $csr = openssl_csr_new(['countryName' => 'BR', 'organizationName' => $organization, 'commonName' => $cn], $key, ['digest_alg' => 'sha256']);
        $x509 = openssl_csr_sign($csr, null, $key, 30, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));
        openssl_x509_export($x509, $certificate);
        openssl_pkey_export($key, $private);
        return self::$certificates[$cn] = ['certificate' => $certificate, 'private_key' => $private];
    }

    private static function sheet(): string
    {
        return LetterheadDocument::pdf(['condominium' => 'Residencial Belas Artes', 'title' => 'ATA DA ASSEMBLEIA GERAL ORDINÁRIA',
            'body_html' => '<p>Aprovada a previsão orçamentária de 2027, com a taxa de R$ 450,00 por unidade.</p>',
            'digital_signatures' => ['Connect Administradora — administradora', 'Residencial Belas Artes — condomínio', 'Maria Aparecida — Presidente da mesa']]);
    }

    private static function signedByConnectAndCondominium(): string
    {
        $connect = self::certificate('CONNECT ADMINISTRACAO DE CONDOMINIOS LTDA:12345678000199');
        $condominium = self::certificate('CONDOMINIO RESIDENCIAL BELAS ARTES:98765432000111');
        $pdf = PdfSigner::sign(self::sheet(), $connect['certificate'], $connect['private_key'], ['name' => 'Connect', 'field' => 'Connect']);
        return PdfSigner::sign($pdf, $condominium['certificate'], $condominium['private_key'], ['name' => 'Condomínio', 'field' => 'Condominio']);
    }

    public function testConnectAndCondominiumSignInSequenceAndBothStayValid(): void
    {
        $pdf = self::signedByConnectAndCondominium();
        $signatures = PdfSignatures::inspect($pdf);

        self::assertCount(2, $signatures);
        self::assertSame([true, true], array_column($signatures, 'valid'));
        self::assertSame([false, true], array_column($signatures, 'covers_whole_file'), 'a primeira cobre a revisão dela; a última, o arquivo inteiro');
        self::assertSame(['CONNECT ADMINISTRACAO DE CONDOMINIOS LTDA', 'CONDOMINIO RESIDENCIAL BELAS ARTES'], array_column($signatures, 'signer'));
        self::assertSame(['12345678000199', '98765432000111'], array_column($signatures, 'document'));
        self::assertSame([true, true], array_column($signatures, 'icp_brasil'));
        self::assertNotNull($signatures[0]['signed_at']);
        self::assertStringContainsString('/SubFilter /ETSI.CAdES.detached', $pdf, 'padrão PAdES');
        self::assertSame(2, substr_count($pdf, '/FT /Sig'));
    }

    public function testChangingAnyByteBreaksEverySignature(): void
    {
        $pdf = self::signedByConnectAndCondominium();
        $at = strpos($pdf, 'BT');
        $pdf[$at + 3] = $pdf[$at + 3] === 'x' ? 'y' : 'x';

        foreach (PdfSignatures::inspect($pdf) as $signature) {
            self::assertFalse($signature['valid']);
            self::assertSame('O conteúdo do PDF mudou depois desta assinatura.', $signature['error']);
        }
    }

    public function testPersonSigningOnTopIsAcceptedAndNameIsCompared(): void
    {
        $base = self::signedByConnectAndCondominium();
        $person = self::certificate('MARIA APARECIDA DOS SANTOS', 'Gov-Br', true);
        $signed = PdfSigner::sign($base, $person['certificate'], $person['private_key'], ['name' => 'Maria']);

        $check = SignedDocuments::check($base, $signed);
        self::assertCount(3, $check['signatures']);
        self::assertSame('MARIA APARECIDA DOS SANTOS', $check['signature']['signer']);
        self::assertTrue($check['signature']['gov_br']);
        self::assertFalse($check['signature']['icp_brasil']);
        self::assertTrue(SignedDocuments::sameName('Maria Aparecida', $check['signature']['signer']));
        self::assertFalse(SignedDocuments::sameName('José da Silva', $check['signature']['signer']));
        self::assertTrue(SignedDocuments::sameName('José Antônio', 'JOSE ANTONIO PEREIRA:11144477735'), 'sem acento e maiúsculas');
    }

    public function testCheckRefusesAFileThatIsNotTheOneDownloaded(): void
    {
        $base = self::signedByConnectAndCondominium();
        $person = self::certificate('JOSE DA SILVA', 'Gov-Br');

        // Assinou outro PDF (ou o PDF foi refeito): não começa com a versão atual.
        $other = PdfSigner::sign(self::sheet(), $person['certificate'], $person['private_key']);
        $this->assertRefused(fn () => SignedDocuments::check($base, $other), 'Este não é o PDF que você baixou');

        // Devolveu o mesmo PDF, sem assinar.
        $this->assertRefused(fn () => SignedDocuments::check($base, $base . "\n"), 'Não achei a sua assinatura');

        // Assinou e depois mexeu no fim do arquivo.
        $signed = PdfSigner::sign($base, $person['certificate'], $person['private_key']);
        $this->assertRefused(fn () => SignedDocuments::check($base, $signed . "% editado\n"), 'O PDF foi mudado depois da sua assinatura');
    }

    public function testPeopleNeedRoleAndFullNameAndAtMostSix(): void
    {
        self::assertSame([['role' => 'Presidente da mesa', 'name' => 'Maria Aparecida']],
            SignedDocuments::people([['role' => ' Presidente da mesa ', 'name' => 'Maria Aparecida'], ['role' => '', 'name' => '']]));
        $this->expectException(InvalidArgumentException::class);
        SignedDocuments::people([['role' => 'Secretário(a)', 'name' => 'Jo']]);
    }

    public function testMoreThanSixPeopleIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SignedDocuments::people(array_fill(0, 7, ['role' => 'Conselheiro', 'name' => 'Maria Aparecida']));
    }

    public function testSheetShowsWhoSignsDigitally(): void
    {
        $html = LetterheadDocument::html(['condominium' => 'Residencial Belas Artes', 'title' => 'ATA', 'body_html' => '<p>Texto</p>',
            'digital_signatures' => ['Connect <b>Administradora</b> — administradora']]);
        self::assertStringContainsString('Documento assinado digitalmente', $html);
        self::assertStringContainsString('validar.iti.gov.br', $html);
        self::assertStringContainsString('Connect &lt;b&gt;Administradora&lt;/b&gt;', $html, 'escapa o nome');
    }

    public function testSignerRefusesWhatIsNotAPdfAndAKeyFromAnotherCertificate(): void
    {
        $a = self::certificate('CONNECT ADMINISTRACAO DE CONDOMINIOS LTDA:12345678000199');
        $b = self::certificate('CONDOMINIO RESIDENCIAL BELAS ARTES:98765432000111');
        try {
            PdfSigner::sign('não é PDF', $a['certificate'], $a['private_key']);
            self::fail('aceitou um arquivo que não é PDF');
        } catch (InvalidArgumentException $e) {
            self::assertSame('O arquivo não é um PDF.', $e->getMessage());
        }
        $this->expectExceptionMessage('A chave privada não é a do certificado.');
        PdfSigner::sign(self::sheet(), $a['certificate'], $b['private_key']);
    }

    private function assertRefused(callable $action, string $message): void
    {
        try {
            $action();
            self::fail('Deveria recusar: ' . $message);
        } catch (DomainException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
    }

    public function testCertificateAndTenantSheetsFollowTheConnectModel(): void
    {
        $base = ['id' => 42, 'unit_label' => 'Apto 101', 'condominium_name' => 'Residencial Belas Artes', 'as_of' => '2026-12-01', 'issued_at' => '2026-12-11 10:00:00',
            'verification_code' => 'ABCD2345EFGH6789', 'verification_display' => 'ABCD-2345-EFGH-6789'];
        $condo = ['name' => 'Residencial Belas Artes', 'document' => '98.765.432/0001-11', 'address' => 'Rua Melo Viana, 120, Conselheiro Lafaiete - MG', 'city' => 'Conselheiro Lafaiete'];
        $cnd = UnitDocuments::signableSheet($base + ['kind' => 'debt_certificate', 'kind_label' => 'Certidão de Débitos', 'result' => 'clear',
            'content' => ['condominium' => $condo, 'owners' => [['name' => 'Maria <b>Santos</b>', 'document' => null]]]], 'https://connectcondominios.com.br');
        self::assertSame(['CONDOMÍNIO RESIDENCIAL BELAS ARTES', 'TERMO DE NADA CONSTA', 'Conselheiro Lafaiete, 11 de dezembro de 2026'], [$cnd['condominium'], $cnd['title'], $cnd['date']]);
        self::assertStringContainsString('MARIA &lt;B&gt;SANTOS&lt;/B&gt;', $cnd['body_html'], 'Nome escapado.');
        self::assertStringContainsString('até <strong>1º de dezembro de 2026</strong>', $cnd['body_html']);
        self::assertStringContainsString('Lei nº 4.591/64', $cnd['body_html']);
        self::assertStringContainsString('ABCD-2345-EFGH-6789: confira em https://connectcondominios.com.br/', $cnd['footnote']);

        $tenant = UnitDocuments::signableSheet($base + ['kind' => 'tenant_quittance', 'kind_label' => 'Declaração de Quitação do Inquilino', 'result' => 'clear',
            'content' => ['condominium' => $condo, 'tenant' => ['name' => 'João Pereira', 'document' => '123.456.789-00'], 'since' => '2026-01-01', 'until' => '2026-12-01',
                'paid_entries' => 1, 'paid_cents' => 50000, 'entries' => [['description' => 'Taxa', 'competence' => '2026-11', 'paid_on' => '2026-11-10', 'amount_cents' => 50000]]]]);
        self::assertSame('DECLARAÇÃO DE QUITAÇÃO DO INQUILINO', $tenant['title']);
        self::assertStringContainsString('não é certidão negativa de débitos da unidade', $tenant['body_html']);
        self::assertStringContainsString('<li>Taxa · competência 11/2026 · pago em 10/11/2026 · R$ 500,00</li>', $tenant['body_html']);
        self::assertStringEndsWith('ABCD-2345-EFGH-6789.', $tenant['footnote'], 'Sem endereço configurado, só o código.');
    }

    public function testFormForAUnitDocumentAndSuggestedRoleWithoutNameIsSkipped(): void
    {
        $form = SignedDocumentScreens::form(['tipo' => 'debt_certificate', 'documento' => '42']);
        self::assertSame(['debt_certificate', null, 42], [$form['kind'], $form['assembly_id'], $form['document_id']]);
        self::assertSame('assembly_minutes', SignedDocumentScreens::form(['tipo' => 'debt_certificate'])['kind'], 'Sem documento, volta para a ata.');
        self::assertSame([], SignedDocuments::people([['role' => 'Síndico(a)', 'name' => ''], ['role' => '', 'name' => '']]));
    }
}

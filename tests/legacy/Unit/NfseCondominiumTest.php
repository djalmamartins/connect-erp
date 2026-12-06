<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\Nfse\CondominiumNfse;
use Source\Services\Erp\Nfse\DpsXml;
use Source\Services\Erp\Nfse\NationalNfseClient;
use Source\Services\Erp\Nfse\NfseCertificates;
use Source\Services\Erp\Nfse\NfseProfiles;
use Source\Services\Erp\Nfse\XmlSignature;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\TestMode;

/** CN-024 Nota fiscal do condomínio (ADR 0764): DPS, assinatura, certificado A1, regra dos 80%, resposta da Receita e ambiente. */
final class NfseCondominiumTest extends TestCase
{
    private const CNPJ = '12345678000195';

    public function testDpsIdHasFixedLayout(): void
    {
        $id = DpsXml::id('3106200', self::CNPJ, '1', 42);
        self::assertSame('DPS' . '3106200' . '2' . self::CNPJ . '00001' . '000000000000042', $id);
        self::assertSame(45, strlen($id));
        $this->expectException(InvalidArgumentException::class);
        DpsXml::id('31062', self::CNPJ, '1', 1);
    }

    public function testMoneyAndText(): void
    {
        self::assertSame('1234.56', DpsXml::money(123456));
        self::assertSame('0.05', DpsXml::money(5));
        self::assertSame('Taxa de dezembro', DpsXml::text("  Taxa\nde \t dezembro ", 50));
        self::assertSame('-', DpsXml::text("\n", 10));
        self::assertSame('abc', DpsXml::text('abcdef', 3));
    }

    public function testDpsXmlHasPropertyAndChargesGroups(): void
    {
        $xml = DpsXml::build($this->dps());
        $doc = new \DOMDocument();
        self::assertTrue($doc->loadXML($xml));
        $x = new \DOMXPath($doc);
        $x->registerNamespace('n', DpsXml::NS);
        self::assertSame('2', $x->evaluate('string(//n:infDPS/n:tpAmb)'), 'Produção restrita = 2.');
        self::assertSame(DpsXml::SERVICE_CODE, $x->evaluate('string(//n:cServ/n:cTribNac)'));
        self::assertSame('12345678901', $x->evaluate('string(//n:toma/n:CPF)'));
        self::assertSame('0', $x->evaluate('string(//n:infDPS/n:indDest)'));
        self::assertSame('1150.00', $x->evaluate('string(//n:vServPrest/n:vServ)'), 'vServ = soma das cobranças.');
        self::assertSame('3106200', $x->evaluate('string(//n:IBSCBS/n:imovel/n:cMun)'));
        self::assertSame('ABC12345', $x->evaluate('string(//n:gUnidImob/n:cCIB)'));
        self::assertSame(0.0, $x->evaluate('count(//n:gUnidImob/n:end)'), 'CIB ou endereço, nunca os dois.');
        self::assertSame(2.0, $x->evaluate('count(//n:condominios/n:gCobranca)'));
        self::assertSame('030', $x->evaluate('string(//n:gCobranca[n:tpCobranca="05"]/n:gDetCobranca/n:tpDetCobranca)'));
        self::assertSame('2026-12-10', $x->evaluate('string(//n:condominios/n:dVencOrig)'));
        self::assertSame('410', $x->evaluate('string(//n:gIBSCBS/n:CST)'));
    }

    public function testDpsUsesAddressWithoutCibAndRejectsBadTaker(): void
    {
        $dps = $this->dps();
        $dps['property'] = ['city_code' => '3106200', 'cib' => null, 'registration' => '0123456789',
            'address' => ['zip' => '30130-010', 'street' => 'Avenida Afonso Pena', 'number' => '1500', 'complement' => 'Apto 101', 'district' => 'Centro']];
        $xml = DpsXml::build($dps);
        self::assertStringContainsString('<CEP>30130010</CEP>', $xml);
        self::assertStringContainsString('<inscImobFisc>0123456789</inscImobFisc>', $xml);
        self::assertStringNotContainsString('<cCIB>', $xml);

        $dps['taker']['document'] = '123';
        $this->expectException(InvalidArgumentException::class);
        DpsXml::build($dps);
    }

    public function testSignatureVerifiesAndDetectsTampering(): void
    {
        [$certPem, $keyPem] = $this->selfSigned('CONDOMINIO RESIDENCIAL BELAS ARTES:' . self::CNPJ);
        $signed = XmlSignature::sign(DpsXml::build($this->dps()), $certPem, $keyPem);
        self::assertStringContainsString('<Signature xmlns="' . XmlSignature::DSIG . '"', $signed);
        self::assertTrue(XmlSignature::verify($signed));
        self::assertFalse(XmlSignature::verify(str_replace('<vServ>1150.00</vServ>', '<vServ>1.00</vServ>', $signed)));
    }

    public function testCertificateInspection(): void
    {
        [$certPem, $keyPem] = $this->selfSigned('CONDOMINIO RESIDENCIAL BELAS ARTES:' . self::CNPJ);
        self::assertTrue(openssl_pkcs12_export($certPem, $pfx, $keyPem, 'senha-teste'));
        $info = NfseCertificates::inspect($pfx, 'senha-teste');
        self::assertSame('CONDOMINIO RESIDENCIAL BELAS ARTES', $info['holder_name']);
        self::assertSame(self::CNPJ, $info['holder_document']);
        self::assertSame(64, strlen($info['fingerprint']));
        self::assertGreaterThan(300, NfseCertificates::daysLeft($info['expires_on'], date('Y-m-d')));

        try {
            NfseCertificates::inspect($pfx, 'errada');
            self::fail('Senha errada precisa falhar.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $this->expectException(InvalidArgumentException::class);
        NfseCertificates::inspect($pfx, 'senha-teste', date('Y-m-d', strtotime('+3 years')));
    }

    public function testCertificateHelpers(): void
    {
        self::assertSame('EMPRESA X', NfseCertificates::holderName('EMPRESA X:12345678000195'));
        self::assertSame(self::CNPJ, NfseCertificates::cnpjFrom('EMPRESA X:' . self::CNPJ, ''));
        self::assertNull(NfseCertificates::cnpjFrom('EMPRESA X', ''));
        self::assertSame('12.345.678/0001-95', NfseCertificates::formatCnpj(self::CNPJ));
        self::assertSame(-1, NfseCertificates::daysLeft('2026-12-04', '2026-12-05'));
        self::assertSame('valid', NfseCertificates::present(['expires_on' => '2027-12-05'] + $this->certRow(), '2026-12-05')['state']);
        self::assertSame('expiring', NfseCertificates::present(['expires_on' => '2026-12-20'] + $this->certRow(), '2026-12-05')['state']);
        self::assertSame('expired', NfseCertificates::present(['expires_on' => '2026-12-01'] + $this->certRow(), '2026-12-05')['state']);
    }

    public function testEightyPercentRule(): void
    {
        self::assertSame('below', NfseProfiles::share(7000, 10000)['level'], 'Exemplo B: 70% fica abaixo.');
        self::assertSame('near', NfseProfiles::share(8000, 10000)['level'], 'Exatamente 80% não enquadra, mas está perto.');
        self::assertSame('below', NfseProfiles::share(7999, 10000)['level']);
        self::assertSame('near', NfseProfiles::share(8499, 10000)['level']);
        self::assertSame('ok', NfseProfiles::share(9500, 10000)['level'], 'Exemplo A: 95%.');
        self::assertSame(['percent' => null, 'level' => 'empty'], NfseProfiles::share(0, 0));
    }

    public function testProfileValidation(): void
    {
        $ok = NfseProfiles::validate(['situation' => 'regular_opt_in', 'starts_on' => '2027-01-01', 'issue_moment' => 'payment',
            'city_code' => '3106200', 'operation_code' => '', 'cst' => '410', 'class_code' => '410999', 'nbs_code' => '', 'dps_series' => '1']);
        self::assertSame('00001', $ok['dps_series']);
        self::assertNull($ok['operation_code']);
        self::assertSame('3106200', NfseProfiles::guessCity('Belo Horizonte', 'MG'));
        self::assertNull(NfseProfiles::guessCity('Belo Horizonte', 'SP'));
        try {
            NfseProfiles::validate(['situation' => 'x', 'starts_on' => '2027-02-30', 'city_code' => '310', 'cst' => '41']);
            self::fail('Precisa recusar.');
        } catch (RegistryValidationException $e) {
            self::assertArrayHasKey('situation', $e->errors);
            self::assertArrayHasKey('starts_on', $e->errors);
            self::assertArrayHasKey('city_code', $e->errors);
            self::assertArrayHasKey('cst', $e->errors);
        }
    }

    public function testChargesGroupingAndMask(): void
    {
        $charges = CondominiumNfse::charges([
            ['account' => 'Taxa condominial', 'description' => 'Dez/2026', 'cents' => 100000, 'extra' => false, 'late_fee' => false],
            ['account' => 'Fundo de reserva', 'description' => '', 'cents' => 10000, 'extra' => false, 'late_fee' => false],
            ['account' => 'Água (Copasa)', 'description' => '', 'cents' => 5000, 'extra' => false, 'late_fee' => false],
            ['account' => 'Multa', 'description' => '', 'cents' => 2000, 'extra' => false, 'late_fee' => true],
            ['account' => 'Zero', 'description' => '', 'cents' => 0, 'extra' => false, 'late_fee' => false],
        ]);
        self::assertSame(['01', '05', '99'], array_column($charges, 'type'));
        self::assertSame(105000, $charges[0]['cents'], 'Taxa e água juntas no tipo 01.');
        self::assertSame('008', $charges[0]['details'][0]['type']);
        self::assertSame('***.456.789-**', CondominiumNfse::maskDocument('123.456.789-01'));
        self::assertSame('12.345.678/0001-95', CondominiumNfse::maskDocument(self::CNPJ));
        self::assertNull(CondominiumNfse::maskDocument('12'));
    }

    public function testReceitaAnswers(): void
    {
        $xml = '<NFSe><infNFSe><nNFSe>77</nNFSe></infNFSe></NFSe>';
        $ok = NationalNfseClient::interpret(201, json_encode(['chaveAcesso' => str_repeat('1', 50), 'nfseXmlGZipB64' => base64_encode((string)gzencode($xml))]));
        self::assertSame('issued', $ok['outcome']);
        self::assertSame('77', $ok['nfse_number']);
        self::assertSame($xml, $ok['nfse_xml']);
        $bad = NationalNfseClient::interpret(400, json_encode(['erros' => [['Codigo' => 'E1235', 'Descricao' => 'Falha no esquema XML']]]));
        self::assertSame('rejected', $bad['outcome']);
        self::assertStringContainsString('E1235', (string)$bad['message']);
        self::assertSame('duplicate', NationalNfseClient::interpret(409, '{}')['outcome']);
        self::assertSame('failed', NationalNfseClient::interpret(503, '')['outcome']);
        self::assertSame('failed', NationalNfseClient::interpret(403, '')['outcome']);
        self::assertStringContainsString('producaorestrita', NationalNfseClient::base('qualquer'));
    }

    public function testProductionOnlyOnProductionServer(): void
    {
        self::assertFalse(TestMode::nfseProductionState('development', true), 'No lab fica na produção restrita.');
        self::assertFalse(TestMode::nfseProductionState('production', null));
        self::assertFalse(TestMode::nfseProductionState('production', false));
        self::assertTrue(TestMode::nfseProductionState('production', true));
        self::assertSame('system.nfse_production', TestMode::NFSE_PRODUCTION);
    }

    /** @return array<string, mixed> */
    private function dps(): array
    {
        return ['environment' => 'restricted', 'emitted_at' => new DateTimeImmutable('2026-12-05 10:00:00-03:00'), 'app_version' => 'ConnectERP 1.9.25',
            'series' => '00001', 'number' => 42, 'competence_date' => '2026-12-05', 'city_code' => '3106200', 'provider_cnpj' => self::CNPJ,
            'taker' => ['document' => '123.456.789-01', 'name' => 'Maria Teste da Silva'], 'description' => 'Taxa condominial dez/2026 - Apto 101',
            'operation_code' => '000001', 'cst' => '410', 'class_code' => '410999', 'final_consumer' => true, 'due_on' => '2026-12-10',
            'property' => ['city_code' => '3106200', 'cib' => 'ABC12345'],
            'charges' => [
                ['type' => '01', 'cents' => 100000, 'details' => [['type' => '003', 'cents' => 100000]]],
                ['type' => '05', 'cents' => 15000, 'details' => [['type' => '030', 'cents' => 15000]]],
            ]];
    }

    /** @return array<string, mixed> */
    private function certRow(): array
    {
        return ['holder_name' => 'X', 'holder_document' => self::CNPJ, 'issuer_name' => 'AC Teste', 'serial_hint' => '…ABC', 'valid_from' => '2026-01-01',
            'fingerprint' => str_repeat('a', 64), 'updated_at' => '2026-12-05 10:00:00'];
    }

    /** @return array{0:string, 1:string} */
    private function selfSigned(string $cn): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);
        $csr = openssl_csr_new(['commonName' => $cn, 'countryName' => 'BR'], $key, ['digest_alg' => 'sha256']);
        $cert = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
        openssl_x509_export($cert, $certPem);
        openssl_pkey_export($key, $keyPem);
        return [$certPem, $keyPem];
    }
}

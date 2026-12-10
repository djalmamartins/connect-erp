<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\CompanyNfseScreens;
use Source\Services\Erp\ErpSettings;
use Source\Services\Erp\ManagementFees;
use Source\Services\Erp\Nfse\CompanyDpsXml;
use Source\Services\Erp\Nfse\CompanyNfse;
use Source\Services\Erp\Nfse\CondominiumNfse;
use Source\Services\Erp\Nfse\DpsXml;
use Source\Services\Erp\Nfse\NfseProfiles;
use Source\Services\Erp\Registry\RegistryValidationException;

/** ADR 0808: nota da Connect (honorários) para cada condomínio pela NFS-e Nacional e a chave da nota para moradores. */
final class NfseAdministradoraTest extends TestCase
{
    private const CONNECT = '11222333000181';
    private const CONDO = '12345678000195';

    public function testDpsHasConnectAsProviderAndCondominiumAsTaker(): void
    {
        $x = $this->xpath(CompanyDpsXml::build($this->dps()));
        self::assertSame('2', $x->evaluate('string(//n:infDPS/n:tpAmb)'), 'Produção restrita = 2.');
        self::assertSame(DpsXml::id('3118304', self::CONNECT, '00001', 7), $x->evaluate('string(//n:infDPS/@Id)'));
        self::assertSame(self::CONNECT, $x->evaluate('string(//n:prest/n:CNPJ)'));
        self::assertSame('12345', $x->evaluate('string(//n:prest/n:IM)'));
        self::assertSame('3', $x->evaluate('string(//n:regTrib/n:opSimpNac)'), 'ME/EPP do Simples = 3.');
        self::assertSame('1', $x->evaluate('string(//n:regTrib/n:regApTribSN)'));
        self::assertSame(self::CONDO, $x->evaluate('string(//n:toma/n:CNPJ)'));
        self::assertSame('Condomínio Residencial Belas Artes', $x->evaluate('string(//n:toma/n:xNome)'));
        self::assertSame('3118304', $x->evaluate('string(//n:locPrest/n:cLocPrestacao)'), 'ISS da 17.12 é do município da Connect.');
        self::assertSame('171201', $x->evaluate('string(//n:cServ/n:cTribNac)'));
        self::assertSame('1500.00', $x->evaluate('string(//n:vServPrest/n:vServ)'));
        self::assertSame('1', $x->evaluate('string(//n:tribMun/n:tribISSQN)'));
        self::assertSame('1', $x->evaluate('string(//n:tribMun/n:tpRetISSQN)'));
        self::assertSame('6.00', $x->evaluate('string(//n:totTrib/n:pTotTribSN)'));
        self::assertSame(0.0, $x->evaluate('count(//n:IBSCBS)'), 'Sem os códigos do contador, sem o grupo IBS/CBS.');
        self::assertSame(0.0, $x->evaluate('count(//n:indDest)'));
    }

    public function testRegimeOutsideSimplesAndIbsCbsGroup(): void
    {
        $dps = $this->dps();
        $dps['regime'] = 'normal';
        $dps['iss_rate'] = '2,5';
        $dps['ibscbs'] = ['operation_code' => '030102', 'cst' => '000', 'class_code' => '000001'];
        $x = $this->xpath(CompanyDpsXml::build($dps));
        self::assertSame('1', $x->evaluate('string(//n:regTrib/n:opSimpNac)'));
        self::assertSame(0.0, $x->evaluate('count(//n:regApTribSN)'));
        self::assertSame('2.50', $x->evaluate('string(//n:tribMun/n:pAliq)'));
        self::assertSame('0', $x->evaluate('string(//n:totTrib/n:indTotTrib)'));
        self::assertSame('030102', $x->evaluate('string(//n:IBSCBS/n:cIndOp)'));
        self::assertSame('000001', $x->evaluate('string(//n:gIBSCBS/n:cClassTrib)'));

        $dps['regime'] = 'mei';
        $x = $this->xpath(CompanyDpsXml::build($dps));
        self::assertSame('2', $x->evaluate('string(//n:regTrib/n:opSimpNac)'));
        self::assertSame(0.0, $x->evaluate('count(//n:tribMun/n:pAliq)'), 'MEI não informa alíquota.');
    }

    public function testDpsRefusesMissingRegimeOrTakerWithoutCnpj(): void
    {
        $dps = $this->dps();
        $dps['regime'] = '';
        try {
            CompanyDpsXml::build($dps);
            self::fail('Sem regime não monta.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('Regime', $e->getMessage());
        }
        $dps = $this->dps();
        $dps['taker']['document'] = '12345678901';
        $this->expectException(InvalidArgumentException::class);
        CompanyDpsXml::build($dps);
    }

    public function testSettingsValidation(): void
    {
        $data = CompanyNfse::validate(['municipal_registration' => ' 123.45 ', 'tax_regime' => 'simples', 'simples_rate' => '6,5', 'city_code' => '3118304',
            'service_code' => '17.12.01', 'dps_series' => '2', 'issue_day' => '5', 'monthly_enabled' => '1']);
        self::assertSame('123.45', $data['municipal_registration']);
        self::assertSame('6.50', $data['simples_rate']);
        self::assertSame('171201', $data['service_code']);
        self::assertSame('00002', $data['dps_series']);
        self::assertSame(5, $data['issue_day']);
        self::assertTrue($data['monthly_enabled']);
        self::assertNull($data['operation_code']);

        $defaults = CompanyNfse::validate([]);
        self::assertSame(CompanyNfse::DEFAULT_CITY, $defaults['city_code'], 'Conselheiro Lafaiete por padrão.');
        self::assertSame(CompanyNfse::DEFAULT_SERVICE_CODE, $defaults['service_code']);
        self::assertFalse($defaults['monthly_enabled']);

        try {
            CompanyNfse::validate(['tax_regime' => 'lucro', 'issue_day' => 31, 'simples_rate' => '50', 'cst' => '000']);
            self::fail('Entrada inválida passou.');
        } catch (RegistryValidationException $e) {
            self::assertArrayHasKey('tax_regime', $e->errors);
            self::assertArrayHasKey('issue_day', $e->errors);
            self::assertArrayHasKey('simples_rate', $e->errors);
            self::assertArrayHasKey('class_code', $e->errors, 'IBS/CBS: os três códigos juntos.');
        }
    }

    public function testMonthlyCompetenceStartsOnTheChosenDay(): void
    {
        self::assertNull(CompanyNfse::monthlyCompetence(new DateTimeImmutable('2027-01-04'), 5));
        self::assertSame('2027-01', CompanyNfse::monthlyCompetence(new DateTimeImmutable('2027-01-05'), 5));
        self::assertSame('2027-01', CompanyNfse::monthlyCompetence(new DateTimeImmutable('2027-01-31'), 5));
        self::assertSame('2027-02', CompanyNfse::monthlyCompetence(new DateTimeImmutable('2027-02-01'), 1));
        self::assertSame('Honorários de administração condominial - competência 01/2027 - Residencial Belas Artes',
            CompanyNfse::description(ManagementFees::DEFAULT_SERVICE, '01/2027', 'Residencial Belas Artes'));
    }

    public function testResidentsSwitchIsOffByDefaultAndStatusesCoverTheEngine(): void
    {
        $spec = ErpSettings::CATALOG[CondominiumNfse::RESIDENTS_KEY];
        self::assertFalse($spec['default'], 'A nota para moradores nasce desligada.');
        self::assertSame('global', $spec['scope']);
        self::assertSame('bool', $spec['type']);
        foreach (['requested', 'blocked', 'issued', 'rejected', 'failed', 'cancelled'] as $status) {
            self::assertArrayHasKey($status, ManagementFees::REQUEST_STATUSES);
        }
        self::assertSame('3118304', NfseProfiles::guessCity('Conselheiro Lafaiete', 'MG'));
    }

    /** ADR 0811: as páginas de Minha empresa aceitam só AAAA-MM e explicam o resultado do envio. */
    public function testMinhaEmpresaScreensRules(): void
    {
        self::assertSame('2026-12', CompanyNfseScreens::competenceParam('2026-12'));
        foreach (['2026-13', '2026-1', '12/2026', '', null, ['2026-12'], "2026-12'--"] as $bad) {
            self::assertNull(CompanyNfseScreens::competenceParam($bad));
        }
        self::assertSame('Nota emitida. Nº 42', CompanyNfseScreens::resultText(['status' => 'issued', 'message' => 'Nº 42']));
        self::assertSame('Nota emitida.', CompanyNfseScreens::resultText(['status' => 'issued', 'message' => null]));
        self::assertSame('A nota não saiu: falta o certificado', CompanyNfseScreens::resultText(['status' => 'blocked', 'message' => 'falta o certificado']));
        self::assertSame('A Receita recusou a nota: E0001', CompanyNfseScreens::resultText(['status' => 'rejected', 'message' => 'E0001']));
        self::assertSame('A nota vai na próxima rodada.', CompanyNfseScreens::resultText(['status' => 'failed']));
        self::assertSame(['requested', 'blocked', 'failed', 'rejected'], CompanyNfse::SITUATIONS['abertas']);
        self::assertSame(50, CompanyNfse::PER_PAGE);
    }

    /** @return array<string, mixed> */
    private function dps(): array
    {
        return ['environment' => 'restricted', 'emitted_at' => new DateTimeImmutable('2027-01-05T08:00:00-03:00'), 'app_version' => 'ConnectERP-1.11.0',
            'series' => '00001', 'number' => 7, 'competence_date' => '2027-01-05', 'city_code' => '3118304', 'provider_cnpj' => self::CONNECT,
            'municipal_registration' => '12345', 'regime' => 'simples', 'simples_rate' => '6.00', 'iss_rate' => null,
            'taker' => ['document' => '12.345.678/0001-95', 'name' => 'Condomínio Residencial Belas Artes'], 'service_code' => '171201',
            'description' => 'Honorários de administração condominial - competência 01/2027', 'nbs_code' => null, 'amount_cents' => 150000, 'ibscbs' => null];
    }

    private function xpath(string $xml): \DOMXPath
    {
        $doc = new \DOMDocument();
        self::assertTrue($doc->loadXML($xml));
        $x = new \DOMXPath($doc);
        $x->registerNamespace('n', DpsXml::NS);
        return $x;
    }
}

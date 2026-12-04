<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\ReportScreens;
use Source\Services\Erp\ManagementReports;
use Source\Services\Erp\RegistryReports;

/** Relatórios que faltavam na conferência de 04/12/2026 (ADR 0751): regras puras, telas e tabelas de exportação. */
final class RegistryReportsMissingTest extends TestCase
{
    public function testHelpers(): void
    {
        self::assertSame('Rua da Bahia, 1148', RegistryReports::street(' Rua da Bahia ', '1148'));
        self::assertSame('Rua da Bahia', RegistryReports::street('Rua da Bahia', ''));
        self::assertNull(RegistryReports::street('', '10'));
        self::assertSame('Belo Horizonte/MG', RegistryReports::place('Belo Horizonte', 'mg'));
        self::assertNull(RegistryReports::place(null, 'MG'));
        self::assertSame(['Sem correção', 'IPCA', 'IGPM'], [RegistryReports::indexLabel('NONE'), RegistryReports::indexLabel('ipca'), RegistryReports::indexLabel('IGPM')]);
    }

    public function testNewExportTables(): void
    {
        $billing = RegistryReports::csvTable('billing-settings', ['rows' => [['name' => 'Residencial Serra do Curral', 'district' => 'Serra', 'city' => 'Belo Horizonte/MG', 'status' => 'active',
            'due_day' => 10, 'fine_percent' => 2.0, 'interest_percent' => 1.0, 'price_index' => 'IPCA', 'breach_days_late' => 30, 'breach_installments' => 2, 'rule' => 'Padrão']]]);
        self::assertSame(['Residencial Serra do Curral', 'Serra', 'Belo Horizonte/MG', 'active', '10', '2,00', '1,00', 'IPCA', '30', '2', 'Padrão'], $billing['rows'][0]);

        $protocol = RegistryReports::csvTable('protocol', ['rows' => [['block' => 'A', 'unit_label' => 'Apto 101', 'relationship_label' => 'Proprietário',
            'name' => '=cmd()', 'document' => '*********46', 'signature' => '', 'signed_on' => '']]]);
        self::assertSame(['Bloco', 'Unidade', 'Vínculo', 'Nome', 'Documento', 'Assinatura', 'Data'], $protocol['header']);
        self::assertSame("'=cmd()", $protocol['rows'][0][3]);

        $notices = RegistryReports::csvTable('overdue-notices', ['rows' => [['notified_on' => '2026-11-30', 'condominium_name' => 'Edifício Savassi', 'unit_label' => 'Sala 501',
            'charge' => '00012345', 'description' => 'Taxa de condomínio 11/2026', 'due_on' => '2026-11-10', 'amount_cents' => 45000, 'days_late' => 15,
            'status' => 'sent', 'processed_at' => '2026-11-30 20:20:00', 'recipients' => 'm***@gmail.com']]]);
        self::assertSame(['30/11/2026', 'Edifício Savassi', 'Sala 501', '00012345', 'Taxa de condomínio 11/2026', '10/11/2026', '450,00', '15', 'sent', '30/11/2026 20:20', 'm***@gmail.com'], $notices['rows'][0]);

        self::assertContains('Proprietário', RegistryReports::csvTable('units', ['rows' => []])['header']);
        self::assertContains('Síndico', RegistryReports::csvTable('condominiums', ['rows' => []])['header']);
        self::assertContains('Registrada por', RegistryReports::csvTable('occurrences', ['rows' => []])['header']);
    }

    public function testConsumptionAndBankChargesExportNewColumns(): void
    {
        $byUnit = ManagementReports::csvTable('consumption', ['by_unit' => true, 'rows' => [['condominium_name' => 'Residencial Pampulha', 'block' => 'Único', 'unit_label' => 'Apto 101',
            'kind' => 'agua', 'meter_number' => 'H-1', 'competence' => '2026-11', 'previous_reading' => 32.835, 'reading' => 33.901, 'consumption' => 1.066, 'amount_cents' => 1206, 'billed' => 1]]]);
        self::assertSame(['Condomínio', 'Bloco', 'Unidade', 'Tipo', 'Relógio', 'Competência', 'Leitura anterior', 'Leitura atual', 'Consumo', 'Valor', 'Cobrada'], $byUnit['header']);
        self::assertSame('2026-11', $byUnit['rows'][0][5]);
        $general = ManagementReports::csvTable('consumption', ['by_unit' => false, 'rows' => []]);
        self::assertNotContains('Leitura anterior', $general['header']);
        $charges = ManagementReports::csvTable('bank-charges', ['rows' => []]);
        self::assertContains('Gerado em', $charges['header']);
        self::assertContains('Competência', $charges['header']);
    }

    public function testScreens(): void
    {
        foreach (['CN-020', 'CN-021', 'CN-022'] as $id) {
            self::assertArrayHasKey($id, ReportScreens::PAGES);
        }
        self::assertTrue(ReportScreens::PAGES['CN-021']['condo']);
        $f = ReportScreens::filters('CN-021', ['assunto' => ' <b>Convite</b>   da assembleia ', 'protocolo' => 'tenant'], '2026-12-04');
        self::assertSame(['Convite da assembleia', 'tenant'], [$f['assunto'], $f['protocolo']]);
        self::assertSame('owner_tenant', ReportScreens::filters('CN-021', ['protocolo' => 'hack'], '2026-12-04')['protocolo']);
        self::assertSame(120, mb_strlen(ReportScreens::subject(str_repeat('á', 200))));
        self::assertSame('sem', ReportScreens::filters('AP-086', ['inquilino' => 'sem'], '2026-12-04')['inquilino']);
        self::assertStringContainsString('tenant=sem', ReportScreens::csvUrl('AP-086', ReportScreens::filters('AP-086', ['inquilino' => 'sem'], '2026-12-04'), 7));
        $url = ReportScreens::csvUrl('CN-021', $f, 7);
        self::assertStringContainsString('relationship=tenant', $url);
        self::assertStringNotContainsString('Convite', $url);
        self::assertStringContainsString('____/____/______', ReportScreens::cell([], ['Data', 'signed_on', 'blankdate']));
        self::assertStringContainsString('______', ReportScreens::cell(['signature' => ''], ['Assinatura', 'signature', 'signature']));
    }
}

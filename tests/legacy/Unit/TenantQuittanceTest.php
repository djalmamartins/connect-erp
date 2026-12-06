<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\UnitDocuments;

/** ADR 0778: regras puras da declaração de quitação do inquilino e do Termo de nada consta. */
final class TenantQuittanceTest extends TestCase
{
    public function testPeriodStartsAtTheLeaseAndEndsAtTheReferenceOrTheLeaseEnd(): void
    {
        self::assertSame(['2025-03-01', '2026-12-06'], UnitDocuments::tenantPeriod('2025-03-01', null, '2026-12-06'));
        self::assertSame(['2025-03-01', '2026-06-30'], UnitDocuments::tenantPeriod('2025-03-01', '2026-06-30', '2026-12-06'), 'Locação encerrada: até o fim.');
        self::assertSame(['2025-03-01', '2026-12-06'], UnitDocuments::tenantPeriod('2025-03-01', '2027-02-28', '2026-12-06'), 'Fim no futuro: até a data.');
        self::assertSame(['2026-01-01', '2026-12-06'], UnitDocuments::tenantPeriod('2025-03-01', null, '2026-12-06', '2026-01-01'), 'Desde depois do início.');
        self::assertSame(['2026-01-01', '2026-12-06'], UnitDocuments::tenantPeriod(null, null, '2026-12-06', '2026-01-01'), 'Sem início no cadastro: o informado.');
        foreach ([[null, null, null], ['2025-03-01', null, '2025-02-01'], ['2027-01-01', null, null], ['2025-03-01', '2025-02-01', null]] as [$starts, $ends, $since]) {
            try {
                UnitDocuments::tenantPeriod($starts, $ends, '2026-12-06', $since);
                self::fail('Aceitou ' . json_encode([$starts, $ends, $since]));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testEntriesSplitPaidAndOverdueAtTheReferenceDate(): void
    {
        $row = static fn (int $id, string $due, ?string $paid): array => ['id' => $id, 'description' => 'Taxa', 'competence' => substr($due, 0, 7),
            'due_on' => $due, 'paid_on' => $paid, 'amount_cents' => '61000'];
        $out = UnitDocuments::tenantEntries([
            $row(1, '2026-10-10', '2026-10-08'),
            $row(2, '2026-11-10', '2026-12-07'),   // paga depois da data: em aberto e vencida
            $row(3, '2026-12-06', null),           // vence na data: ainda não é atraso
        ], '2026-12-06');
        self::assertSame([[1], 61000], [array_column($out['paid'], 'entry_id'), $out['paid_cents']]);
        self::assertSame([[2], 61000], [array_column($out['overdue'], 'entry_id'), $out['overdue_cents']]);
        self::assertNull($out['overdue'][0]['paid_on'], 'Pagamento depois da data não aparece.');
    }

    public function testDocumentsAndAddressAreFormatted(): void
    {
        self::assertSame('987.654.321-00', UnitDocuments::formatDocument('98765432100'));
        self::assertSame('12.345.678/0001-90', UnitDocuments::formatDocument('12.345.678/0001-90'));
        self::assertNull(UnitDocuments::formatDocument(''));
        self::assertNull(UnitDocuments::formatDocument(null));
        self::assertSame('RUA MELO VIANA, 250, SÃO JOÃO, 36400-000, Conselheiro Lafaiete - MG', UnitDocuments::condominiumAddress([
            'street' => 'RUA MELO VIANA', 'number' => '250', 'complement' => '', 'district' => 'SÃO JOÃO', 'zip_code' => '36400000',
            'city' => 'Conselheiro Lafaiete', 'state' => 'mg']));
        self::assertSame('', UnitDocuments::condominiumAddress([]));
    }

    public function testTenantDeclarationIsItsOwnKindAndNotTheUnitCertificate(): void
    {
        self::assertSame('Declaração de Quitação do Inquilino', UnitDocuments::ALL_KINDS['tenant_quittance']);
        self::assertArrayNotHasKey('tenant_quittance', UnitDocuments::KINDS, 'Não tem página própria nem é a CND.');
        self::assertSame(['quittance', 'tenant_quittance'], UnitDocuments::PAGE_KINDS['quittance']);
        $view = (string)file_get_contents(dirname(__DIR__, 3) . '/container/erp/connect/v1/pages/documents/unit-document.php');
        self::assertStringContainsString('não é certidão negativa de débitos da unidade', $view);
        self::assertStringContainsString('TERMO DE NADA CONSTA', $view);
    }
}

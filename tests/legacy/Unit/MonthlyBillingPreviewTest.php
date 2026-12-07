<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\BillingPreviewScreens;
use Source\Controllers\Erp\Connect\Panel;
use Source\Services\Erp\MonthlyBillingPreview;

/** CN-025 Prévia da cobrança do mês (ADR 0786): colunas, totais por unidade, emitido x falta emitir, mês anterior. */
final class MonthlyBillingPreviewTest extends TestCase
{
    private static function item(int $unit, string $source, string $column, int $cents, bool $paid = false): array
    {
        return ['unit_id' => $unit, 'source' => $source, 'column' => $column, 'description' => $column, 'amount_cents' => $cents,
            'due_on' => '2026-12-10', 'paid' => $paid, 'entry_id' => $source === 'issued' ? $unit * 10 : null];
    }

    public function testColumnComesFromInvoiceTypeThenMeterThenAccount(): void
    {
        self::assertSame('Taxa condominial', MonthlyBillingPreview::column('Taxa condominial', null, 'Receitas de condomínio'));
        self::assertSame('Água', MonthlyBillingPreview::column(null, 'agua', 'Consumo de água'));
        self::assertSame('Gás', MonthlyBillingPreview::column('', 'gas', 'Gás'));
        self::assertSame('Multas', MonthlyBillingPreview::column(null, null, 'Multas'));
        self::assertSame('Outra', MonthlyBillingPreview::column(null, 'vapor', 'Outra'), 'Medidor desconhecido cai na conta.');
    }

    public function testTotalsPerUnitAndSummaryReconcile(): void
    {
        $units = [1 => ['label' => '101', 'active' => true], 2 => ['label' => '102', 'active' => true], 3 => ['label' => '201', 'active' => true],
            4 => ['label' => '301', 'active' => false], 5 => ['label' => '302', 'active' => false]];
        $items = [
            self::item(1, 'issued', 'Taxa condominial', 50000, true),
            self::item(1, 'issued', 'Fundo de reserva', 5000),
            self::item(1, 'reading', 'Água', 8735),
            self::item(2, 'draft', 'Taxa condominial', 50000),
            self::item(2, 'issued', 'Água', 4000),
            self::item(2, 'issued', 'Água', 1000),
            self::item(4, 'issued', 'Multas', 1200),   // unidade inativa com cobrança aparece
        ];
        $out = MonthlyBillingPreview::assemble($units, $items, [1 => 50000, 2 => 54000]);

        self::assertSame(['101', '102', '201', '301'], array_column($out['units'], 'unit_label'), 'Ativas sempre; inativa só com cobrança.');
        self::assertSame(['Fundo de reserva', 'Multas', 'Taxa condominial', 'Água'], array_column($out['columns'], 'name'), 'Faturas e contas por nome, medidores no fim.');
        [$u101, $u102, $u201, $u301] = $out['units'];
        self::assertSame(63735, $u101['total_cents']);
        self::assertSame([55000, 8735], [$u101['issued_cents'], $u101['pending_cents']]);
        self::assertSame(5000, $u102['cells']['Água'], 'Duas contas da mesma coluna somam.');
        self::assertSame([5000, 50000], [$u102['issued_cents'], $u102['pending_cents']]);
        self::assertSame(0, $u201['total_cents']);
        self::assertNull($u201['previous_cents']);
        self::assertFalse($u301['active']);
        self::assertSame(27.47, $u101['variation_percent']);
        self::assertTrue($u101['big_change']);
        self::assertSame(1.85, $u102['variation_percent']);
        self::assertFalse($u102['big_change']);

        $s = $out['summary'];
        self::assertSame(4, $s['units']);
        self::assertSame(1, $s['without_charge'], 'Só a ativa sem nada conta como sem cobrança.');
        self::assertSame(2, $s['with_pending']);
        self::assertSame(1, $s['big_changes']);
        self::assertSame(array_sum(array_column($items, 'amount_cents')), $s['total_cents']);
        self::assertSame($s['total_cents'], $s['issued_cents'] + $s['pending_cents']);
        self::assertSame($s['total_cents'], array_sum(array_column($out['columns'], 'total_cents')));
        self::assertSame(104000, $s['previous_total_cents']);
    }

    public function testPossibleDuplicateFlagsTwoWatersAndSameAmounts(): void
    {
        $it = static fn (string $column, int $cents): array => ['column' => $column, 'amount_cents' => $cents];
        self::assertSame(['Mensal', 'Água'], MonthlyBillingPreview::duplicates([$it('Mensal', 50000), $it('Mensal', 50000), $it('Água', 1293), $it('Água', 1317)]));
        self::assertSame([], MonthlyBillingPreview::duplicates([$it('Água', 1293), $it('Gás', 14270)]));
        self::assertSame([], MonthlyBillingPreview::duplicates([$it('Mensal', 50000), $it('Mensal', 12000), $it('Fundo de reserva', 50000)]));
        $units = [1 => ['label' => 'Apto 101', 'active' => true]];
        $item = static fn (string $source): array => ['unit_id' => 1, 'source' => $source, 'column' => 'Mensal', 'description' => 'Mensal', 'amount_cents' => 50000,
            'due_on' => '2026-12-10', 'paid' => false, 'entry_id' => null];
        $out = MonthlyBillingPreview::assemble($units, [$item('issued'), $item('draft')], []);
        self::assertSame(1, $out['summary']['duplicates']);
        self::assertSame(['Mensal'], $out['units'][0]['duplicates']);
    }

    public function testNaturalOrderOfUnitLabels(): void
    {
        $units = [7 => ['label' => 'A - 10', 'active' => true], 8 => ['label' => 'A - 2', 'active' => true], 9 => ['label' => 'B - 1', 'active' => true]];
        self::assertSame(['A - 2', 'A - 10', 'B - 1'], array_column(MonthlyBillingPreview::assemble($units, [], [])['units'], 'unit_label'));
    }

    public function testCompetenceFilterAndPagePermission(): void
    {
        self::assertSame('2026-11', BillingPreviewScreens::competence('2026-11', '2026-12-06'));
        self::assertSame('2026-12', BillingPreviewScreens::competence('2026-13', '2026-12-06'));
        self::assertSame('2026-12', BillingPreviewScreens::competence(['x'], '2026-12-06'));
        self::assertNull(MonthlyBillingPreview::competence('12/2026'));
        self::assertSame('erp.entries.view', Panel::pagePermissions()['CN-025']);
        self::assertSame('pages/finance/billing-preview', Panel::ownTemplate('CN-025', ['previewReady' => true]));
        self::assertNull(Panel::ownTemplate('CN-025', ['previewReady' => false]));
    }
}

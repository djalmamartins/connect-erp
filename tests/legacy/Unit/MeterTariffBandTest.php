<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MeterReadings;
use Source\Services\Erp\Registry\Definitions;

/** ADR 0787: faixa pronta e tarifa fixa nas Tarifas e divisão da conta do prédio pelo consumo. */
final class MeterTariffBandTest extends TestCase
{
    public function testFixedTariffIsChargedEvenWithoutConsumptionAndBandsAddOnTop(): void
    {
        $bands = [['band' => 'fixa', 'from_amount' => 0, 'to_amount' => null, 'price_cents' => 3500],
            ['band' => '0-5', 'from_amount' => 0, 'to_amount' => 5, 'price_cents' => 400],
            ['band' => '5-10', 'from_amount' => 5, 'to_amount' => 10, 'price_cents' => 600],
            ['band' => '10-15', 'from_amount' => 10, 'to_amount' => 15, 'price_cents' => 900]];
        self::assertSame(3500, MeterReadings::charge(0, $bands), 'Sem consumo paga a tarifa fixa.');
        self::assertSame(3500 + 5 * 400 + 3 * 600, MeterReadings::charge(8, $bands));
        self::assertSame(3500 + 2000 + 3000 + 4500 + 0, MeterReadings::charge(15, $bands));
        self::assertSame(3500, MeterReadings::charge(12, [$bands[0]]), 'Só a fixa.');
        self::assertSame(2000, MeterReadings::charge(5, array_slice($bands, 1)), 'Sem fixa, como antes.');
    }

    public function testBandPresetFillsFromToAndName(): void
    {
        $presets = MeterReadings::bandPresets();
        self::assertSame('Tarifa fixa (cobrança mínima do mês)', $presets['fixa'][0]);
        self::assertSame(['0-5', '5-10', '10-15', '15-20', '20-30'], array_slice(array_keys($presets), 1, 5));
        self::assertSame([90.0, 100.0], [$presets['90-100'][1], $presets['90-100'][2]]);
        self::assertSame([100.0, null], [$presets['100+'][1], $presets['100+'][2]]);

        $out = MeterReadings::applyBand(['band' => '5-10', 'from_amount' => '99', 'to_amount' => '', 'name' => '']);
        self::assertSame(['5,000', '10,000', 'Faixa 5 a 10'], [$out['from_amount'], $out['to_amount'], $out['name']], 'A faixa manda no De e no Até.');
        $out = MeterReadings::applyBand(['band' => 'fixa', 'name' => 'Mínimo Copasa']);
        self::assertSame(['0', null, 'Mínimo Copasa'], [$out['from_amount'], $out['to_amount'], $out['name']]);
        $out = MeterReadings::applyBand(['band' => 'outra', 'from_amount' => '12,5', 'to_amount' => '30']);
        self::assertSame(['12,5', '30', 'Faixa'], [$out['from_amount'], $out['to_amount'], $out['name']], 'Outra: vale o digitado.');
        self::assertSame('0', MeterReadings::applyBand(['name' => 'X'])['from_amount'], 'Sem faixa e sem De: começa em 0.');

        $def = Definitions::all()['tariffs'];
        self::assertSame([MeterReadings::class, 'applyBand'], $def['prepare']);
        self::assertArrayHasKey('fixa', $def['fields']['band']['options']);
        self::assertFalse($def['fields']['from_amount']['required'], 'De não é obrigatório: a faixa preenche.');
    }

    public function testSplitByConsumptionClosesOnTheCent(): void
    {
        $shares = MeterReadings::splitByConsumption(100000, [11 => '3.000', 12 => 7, 13 => 0, 14 => '2.5']);
        self::assertSame([11 => 24000, 12 => 56000, 14 => 20000, 13 => 0], $shares, '3, 7 e 2,5 m³ de 12,5 m³; sem consumo não paga.');
        $odd = MeterReadings::splitByConsumption(100000, [1 => 1, 2 => 1, 3 => 1]);
        self::assertSame(100000, array_sum($odd), 'Fecha no centavo.');
        self::assertSame([33334, 33333, 33333], array_values($odd));
        $this->expectException(InvalidArgumentException::class);
        MeterReadings::splitByConsumption(5000, [1 => 0]);
    }
}

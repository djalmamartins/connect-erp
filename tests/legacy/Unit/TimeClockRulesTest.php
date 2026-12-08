<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Controllers\Erp\Connect\TimeClockScreens;
use Source\Services\Erp\TimeClockRules;

/** Ponto dos funcionários (ADR 0697): regras puras de local, hora, espelho e corrente. Fluxo no MariaDB em Integration. */
final class TimeClockRulesTest extends TestCase
{
    private const BUILDING = ['key' => 'condo:7', 'latitude' => -25.4284, 'longitude' => -49.2733, 'radius_m' => 80];

    public function testInsideTheRadiusWithGoodGps(): void
    {
        $r = TimeClockRules::evaluate(-25.4285, -49.2734, 10.0, false, [self::BUILDING]);
        self::assertTrue($r['ok']);
        self::assertSame('condo:7', $r['place']);
        self::assertSame('gps', $r['method']);
        self::assertLessThan(20, $r['distance_m']);
    }

    public function testOutsideFakeAndWeakGpsAreRefused(): void
    {
        self::assertSame('outside', TimeClockRules::evaluate(-25.45, -49.2733, 10.0, false, [self::BUILDING])['reason'], 'A 2,4 km do prédio.');
        self::assertSame('mocked', TimeClockRules::evaluate(-25.4284, -49.2733, 5.0, true, [self::BUILDING])['reason'], 'Local falso, mesmo no prédio.');
        self::assertSame('accuracy', TimeClockRules::evaluate(-25.4284, -49.2733, 250.0, false, [self::BUILDING])['reason']);
        self::assertSame('accuracy', TimeClockRules::evaluate(-25.4284, -49.2733, null, false, [self::BUILDING])['reason'], 'Sem precisão informada.');
        self::assertSame('accuracy', TimeClockRules::evaluate(null, null, 5.0, false, [self::BUILDING])['reason']);
        self::assertSame('no_place', TimeClockRules::evaluate(-25.4284, -49.2733, 5.0, false, [])['reason']);
    }

    public function testToleranceIsCappedAt30Meters(): void
    {
        // ~100 m ao norte: raio 80 + folga da precisão (no máximo 30).
        self::assertTrue(TimeClockRules::evaluate(-25.42750, -49.2733, 40.0, false, [self::BUILDING])['ok']);
        self::assertFalse(TimeClockRules::evaluate(-25.42700, -49.2733, 90.0, false, [self::BUILDING])['ok'], 'A ~155 m, a precisão ruim não alarga o raio além de 30 m.');
    }

    public function testNearestPlaceWins(): void
    {
        $office = ['key' => 'office:1', 'latitude' => -25.44, 'longitude' => -49.27, 'radius_m' => 80];
        $r = TimeClockRules::evaluate(-25.44001, -49.27001, 8.0, false, [self::BUILDING, $office]);
        self::assertSame('office:1', $r['place']);
    }

    public function testQrOnlyNearTheBuilding(): void
    {
        $near = TimeClockRules::evaluate(-25.4300, -49.2733, 400.0, false, [self::BUILDING], 'condo:7');
        self::assertTrue($near['ok'], 'GPS fraco a ~180 m: o QR da portaria vale.');
        self::assertSame('qr', $near['method']);
        self::assertSame('outside', TimeClockRules::evaluate(-25.45, -49.2733, 5.0, false, [self::BUILDING], 'condo:7')['reason'], 'QR fotografado e usado de longe.');
        self::assertSame('qr_invalid', TimeClockRules::evaluate(-25.4284, -49.2733, 5.0, false, [self::BUILDING], '')['reason']);
        self::assertSame('qr_invalid', TimeClockRules::evaluate(-25.4284, -49.2733, 5.0, false, [self::BUILDING], 'condo:99')['reason'], 'QR de outro prédio.');
        self::assertSame('mocked', TimeClockRules::evaluate(-25.4284, -49.2733, 5.0, true, [self::BUILDING], 'condo:7')['reason']);
    }

    public function testRadiusLimits(): void
    {
        self::assertSame(30, TimeClockRules::radius(5));
        self::assertSame(300, TimeClockRules::radius(2000));
        self::assertSame(30, TimeClockRules::radius(null), 'Raio padrão do ponto: 30 m (ADR 0798).');
        self::assertSame(30, TimeClockRules::DEFAULT_RADIUS_M);
        self::assertSame(150, TimeClockRules::radius('150'));
    }

    public function testOfflineTime(): void
    {
        $now = new DateTimeImmutable('2026-11-28 10:00:00', TimeClockRules::zone());
        self::assertSame($now, TimeClockRules::punchTime(false, '2020-01-01T00:00:00Z', $now), 'Com internet vale a hora do servidor.');
        self::assertSame('2026-11-28 07:58:00', TimeClockRules::punchTime(true, '2026-11-28T10:58:00Z', $now)?->format('Y-m-d H:i:s'));
        self::assertNull(TimeClockRules::punchTime(true, '2026-11-28T14:00:00Z', $now), 'No futuro.');
        self::assertNull(TimeClockRules::punchTime(true, '2026-11-10T10:00:00-03:00', $now), 'Mais de 7 dias.');
        self::assertNull(TimeClockRules::punchTime(true, 'ontem', $now));
        self::assertNull(TimeClockRules::punchTime(true, null, $now));
    }

    public function testMirrorTotals(): void
    {
        $p = static fn (int $id, string $at): array => ['id' => $id, 'punched_at' => $at];
        $mirror = TimeClockRules::mirror([
            $p(1, '2026-11-02 08:00:00'), $p(2, '2026-11-02 12:00:00'), $p(3, '2026-11-02 13:00:00'), $p(4, '2026-11-02 17:00:00'),
            $p(5, '2026-11-03 19:00:00'), $p(6, '2026-11-04 07:00:00'),
            $p(7, '2026-11-05 08:00:00'),
            $p(8, '2026-11-06 08:00:00'), $p(9, '2026-11-06 17:00:00'),
        ], '2026-11');
        self::assertSame(480, $mirror['days'][0]['minutes']);
        self::assertSame(720, $mirror['days'][1]['minutes'], 'Porteiro da noite: 19h às 7h conta no dia 3.');
        self::assertTrue($mirror['days'][2]['incomplete'], 'Entrada do dia 5 sem saída em 16 horas.');
        self::assertSame(540, $mirror['days'][3]['minutes'], 'A marcação de 24 horas depois abre um par novo.');
        self::assertSame(1740, $mirror['minutes']);
        self::assertSame(1, $mirror['incomplete_days']);
        self::assertSame('29h00', TimeClockRules::hours($mirror['minutes']));
    }

    public function testNextButton(): void
    {
        $now = new DateTimeImmutable('2026-11-28 12:00:00', TimeClockRules::zone());
        $p = static fn (int $id, string $at): array => ['id' => $id, 'punched_at' => $at];
        self::assertSame('in', TimeClockRules::nextKind([], $now));
        self::assertSame('out', TimeClockRules::nextKind([$p(1, '2026-11-28 08:00:00')], $now));
        self::assertSame('in', TimeClockRules::nextKind([$p(1, '2026-11-28 08:00:00'), $p(2, '2026-11-28 11:59:00')], $now));
        self::assertSame('out', TimeClockRules::nextKind([$p(1, '2026-11-27 21:00:00')], $now), 'Noite: a entrada das 21h continua aberta até 16 h depois.');
        self::assertSame('in', TimeClockRules::nextKind([$p(1, '2026-11-27 08:00:00')], $now), 'Esqueceu a saída ontem: hoje começa com entrada.');
    }

    public function testChainDetectsTampering(): void
    {
        $rows = [];
        $previous = null;
        foreach ([1, 2, 3] as $nsr) {
            $row = ['employer_key' => 'condo:7', 'nsr' => $nsr, 'worker_document' => '12345678909', 'punched_at' => "2026-11-28 0{$nsr}:00:00",
                'received_at' => "2026-11-28 0{$nsr}:00:01", 'place' => 'condo:7', 'latitude' => '-25.4284000', 'longitude' => '-49.2733000', 'method' => 'gps'];
            $row['prev_hash'] = $previous;
            $row['hash'] = TimeClockRules::chainHash($previous, $row);
            $previous = $row['hash'];
            $rows[] = $row;
        }
        self::assertNull(TimeClockRules::verify($rows));
        $tampered = $rows;
        $tampered[1]['punched_at'] = '2026-11-28 01:30:00';
        self::assertSame(2, TimeClockRules::verify($tampered));
        self::assertSame(3, TimeClockRules::verify([$rows[0], $rows[2]]), 'Linha apagada no meio: a corrente quebra na seguinte.');
    }

    public function testCodesCpfAndQr(): void
    {
        self::assertMatchesRegularExpression('/^\d{6}$/', TimeClockRules::newActivationCode());
        self::assertSame('048217', TimeClockRules::activationCode('048 217'));
        self::assertNull(TimeClockRules::activationCode('48217'));
        self::assertSame('12345678909', TimeClockRules::cpf('123.456.789-09'));
        self::assertSame('***.456.789-**', TimeClockRules::maskCpf('12345678909'));
        self::assertSame('—', TimeClockRules::maskCpf(null));
        $token = TimeClockRules::newQrToken();
        self::assertSame($token, TimeClockRules::qrToken('connectponto:' . $token));
        self::assertSame($token, TimeClockRules::qrToken($token));
        self::assertNull(TimeClockRules::qrToken('https://exemplo.com'));
        self::assertSame('2026-11', TimeClockRules::month('2026-11'));
        self::assertNull(TimeClockRules::month('2026-13'));
        self::assertSame(['employee', 12], TimeClockScreens::person('employee:12'));
        self::assertNull(TimeClockScreens::person('admin:1'));
    }
}

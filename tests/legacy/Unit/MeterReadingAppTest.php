<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MeterReadingApp;
use Source\Support\Storage\DocumentStores;

/** App Leituras (ADR 0695): regras puras de ordem dos prédios, "estou no prédio" e competência. Fluxo no MariaDB em Integration. */
final class MeterReadingAppTest extends TestCase
{
    public function testBuildingsNearestFirstAndWithoutPointLast(): void
    {
        $sorted = MeterReadingApp::sortByDistance([
            ['name' => 'Zeta', 'distance_m' => null],
            ['name' => 'Beta', 'distance_m' => 900],
            ['name' => 'Alfa', 'distance_m' => null],
            ['name' => 'Gama', 'distance_m' => 40],
        ]);
        self::assertSame(['Gama', 'Beta', 'Alfa', 'Zeta'], array_column($sorted, 'name'));
    }

    public function testBuildingsWithoutMetersGoLastEvenWhenClose(): void
    {
        $sorted = MeterReadingApp::sortByDistance([
            ['name' => 'Vazio perto', 'distance_m' => 10, 'meters' => 0],
            ['name' => 'Sem ponto', 'distance_m' => null, 'meters' => 3],
            ['name' => 'Longe', 'distance_m' => 900, 'meters' => 2],
            ['name' => 'Vazio sem ponto', 'distance_m' => null, 'meters' => 0],
        ]);
        self::assertSame(['Longe', 'Sem ponto', 'Vazio perto', 'Vazio sem ponto'], array_column($sorted, 'name'));
    }

    public function testHereUsesThePointRadiusWithAMinimumForWeakGps(): void
    {
        self::assertTrue(MeterReadingApp::isHere(250.0, 150), 'Mínimo de 300 m: GPS fraco no subsolo.');
        self::assertFalse(MeterReadingApp::isHere(301.0, 150));
        self::assertTrue(MeterReadingApp::isHere(480.0, 500), 'Raio do ponto maior que o mínimo.');
        self::assertFalse(MeterReadingApp::isHere(null, 150), 'Sem posição ou sem ponto não abre sozinho.');
    }

    public function testCompetenceDefaultsToThisMonth(): void
    {
        self::assertSame(date('Y-m'), MeterReadingApp::competence(null));
        self::assertSame('2026-10', MeterReadingApp::competence('2026-10'));
        $this->expectException(InvalidArgumentException::class);
        MeterReadingApp::competence('2026-13');
    }

    public function testPhotosHaveTheirOwnStorageArea(): void
    {
        self::assertContains(MeterReadingApp::AREA, DocumentStores::AREAS);
        self::assertStringEndsWith('storage/private/meter-readings', MeterReadingApp::defaultRoot());
        $backup = (string)file_get_contents(dirname(__DIR__, 3) . '/tools/hosting/backup.sh');
        self::assertStringContainsString('meter-readings', $backup, 'As fotos entram no backup dos arquivos.');
    }
}

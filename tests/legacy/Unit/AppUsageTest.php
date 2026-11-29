<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\AppUsage;

/** Uso dos aplicativos (CN-019, ADR 0730): regras puras de aparelho, situação e "por onde". Banco em Integration. */
final class AppUsageTest extends TestCase
{
    public function testPlatformFromBrowser(): void
    {
        self::assertSame('ios', AppUsage::platformFromAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1'));
        self::assertSame('ios', AppUsage::platformFromAgent('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1'), 'iPad pede site de computador');
        self::assertSame('android', AppUsage::platformFromAgent('Mozilla/5.0 (Linux; Android 15; SM-S921B) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36'));
        self::assertSame('desktop', AppUsage::platformFromAgent('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/130.0 Safari/537.36'));
        self::assertSame('desktop', AppUsage::platformFromAgent(null));
        self::assertSame('Android · navegador', AppUsage::agentLabel('Mozilla/5.0 (Linux; Android 14)'));
    }

    public function testAppAndPlatformFromTheDeviceNameEachAppSends(): void
    {
        self::assertSame(['app' => 'morador', 'platform' => 'ios'], AppUsage::fromDeviceName('App Connect Morador (ios)'));
        self::assertSame(['app' => 'sac', 'platform' => 'android'], AppUsage::fromDeviceName('App Connect SAC (android)'));
        self::assertSame(['app' => 'meu_dia', 'platform' => 'ios'], AppUsage::fromDeviceName('App Meu Dia (ios)'));
        self::assertSame(['app' => 'leituras', 'platform' => 'web'], AppUsage::fromDeviceName('App Connect Leituras (web)'));
        self::assertSame(['app' => 'ponto', 'platform' => 'ios'], AppUsage::fromDeviceName('Connect Ponto (iPhone)'));
        self::assertSame(['app' => 'ponto', 'platform' => 'android'], AppUsage::fromDeviceName('Connect Ponto (Android)'));
        self::assertSame(['app' => 'outro', 'platform' => 'outro'], AppUsage::fromDeviceName(null));
    }

    public function testSituation(): void
    {
        $now = new DateTimeImmutable('2026-11-29 12:00:00');
        self::assertSame('sem_conta', AppUsage::situation(false, null, $now));
        self::assertSame('nunca', AppUsage::situation(true, null, $now));
        self::assertSame('ativo', AppUsage::situation(true, '2026-10-30 12:00:00', $now), '30 dias exatos ainda é ativo');
        self::assertSame('parado', AppUsage::situation(true, '2026-10-29 11:59:59', $now));
    }

    public function testMergeKeepsTheLastAccessByWhereAndTheFirstAndLastOverall(): void
    {
        $merged = AppUsage::merge(
            [['device_name' => 'App Connect Morador (ios)', 'created_at' => '2026-11-01 08:00:00', 'last_used_at' => '2026-11-20 08:00:00'],
             ['device_name' => 'App Connect Morador (ios)', 'created_at' => '2026-11-21 08:00:00', 'last_used_at' => '2026-11-28 08:00:00'],
             ['device_name' => 'App Connect Morador (android)', 'created_at' => '2026-11-05 08:00:00', 'last_used_at' => '2026-11-06 08:00:00']],
            [['channel' => 'resident', 'platform' => 'desktop', 'first_at' => '2026-10-30 09:00:00', 'last_at' => '2026-11-29 09:00:00']],
        );
        self::assertSame('2026-10-30 09:00:00', $merged['first_at']);
        self::assertSame('2026-11-29 09:00:00', $merged['last_at']);
        self::assertSame(['web:resident:desktop', 'app:morador:ios', 'app:morador:android'], array_keys($merged['via']), 'mais recente primeiro');
        self::assertSame('2026-11-28 08:00:00', $merged['via']['app:morador:ios']);
        self::assertSame(['first_at' => null, 'last_at' => null, 'via' => []], AppUsage::merge([], []));
    }

    public function testLabelsAndPlatformGroups(): void
    {
        self::assertSame('App do morador · iPhone', AppUsage::viaLabel('app:morador:ios'));
        self::assertSame('SAC · Android', AppUsage::viaLabel('app:sac:android'));
        self::assertSame('Leituras · navegador', AppUsage::viaLabel('app:leituras:web'));
        self::assertSame('ERP no navegador · computador', AppUsage::viaLabel('web:erp:desktop'));
        self::assertSame('Morador no navegador · iPhone', AppUsage::viaLabel('web:resident:ios'));
        self::assertSame('ios', AppUsage::platformGroup('app:morador:ios'));
        self::assertSame('android', AppUsage::platformGroup('app:morador:android'));
        self::assertSame('web', AppUsage::platformGroup('web:resident:ios'), 'navegador no iPhone conta como navegador');
        self::assertNull(AppUsage::platformGroup('app:morador:outro'), 'app sem aparelho informado não conta em nenhum');
    }

    public function testWebTouchNeverRunsWithoutAUserOrWithAnUnknownChannel(): void
    {
        $_SESSION = [];
        AppUsage::touchWeb(null, 'erp');
        self::assertArrayNotHasKey('app_usage_erp', $_SESSION);
        $user = new \Source\Models\User();
        $user->id = 5;
        AppUsage::touchWeb($user, 'studio');
        self::assertArrayNotHasKey('app_usage_studio', $_SESSION);
    }
}

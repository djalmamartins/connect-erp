<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Apps da equipe sem internet (ADRs 0790 e 0791): os arquivos da cópia, do envio sozinho, da faixa e da caixa de
 * saída são iguais em todo app que os tem. Mudou num app, copie para os outros.
 */
final class TeamAppsOfflineFilesTest extends TestCase
{
    private const SHARED = ['src/lib/offlineCopy.ts', 'src/lib/useAutoSend.ts', 'src/ui/OfflineBanner.tsx', 'src/lib/outbox.ts', 'src/lib/OutboxContext.tsx'];

    public function testSharedOfflineFilesAreTheSameInEveryApp(): void
    {
        $apps = dirname(__DIR__, 3) . '/apps';
        $checked = 0;
        foreach (self::SHARED as $file) {
            $copies = [];
            foreach (glob($apps . '/*/' . $file) ?: [] as $path) {
                $copies[basename(dirname($path, substr_count($file, '/') + 1))] = hash_file('sha256', $path);
            }
            if (count($copies) > 1) {
                self::assertCount(1, array_unique($copies), "{$file} diferente entre os apps: " . implode(', ', array_keys($copies)));
                $checked++;
            }
        }
        self::assertGreaterThanOrEqual(3, $checked, 'Os arquivos sem internet deviam existir em pelo menos dois apps.');
    }
}

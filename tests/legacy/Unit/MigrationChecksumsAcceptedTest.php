<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;

/**
 * Somas antigas aceitas para migrations que mudaram só no comentário (ADR 0802).
 */
final class MigrationChecksumsAcceptedTest extends TestCase
{
    public function testListPointsToExistingMigrationsWithOldChecksumsOnly(): void
    {
        $root = dirname(__DIR__, 3);
        $list = require $root . '/service/commands/migration-checksums-aceitos.php';
        self::assertIsArray($list);
        foreach ($list as $name => $sums) {
            $file = $root . '/database/migrations/' . $name;
            self::assertFileExists($file, $name);
            self::assertNotEmpty($sums, $name);
            foreach ($sums as $sum) {
                self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $sum, $name);
                // A soma atual nunca entra na lista: ela já é aceita sem a lista.
                self::assertNotSame(hash_file('sha256', $file), $sum, $name);
            }
        }
    }

    public function testMigrateAcceptsOnlyListedOldChecksums(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 3) . '/service/commands/database-migrate.php');
        self::assertStringContainsString("migration-checksums-aceitos.php", $code);
        self::assertStringContainsString('in_array($applied[$name], (array)($acceptedOld[$name] ?? []), true)', $code);
        self::assertStringContainsString('Migration alterada depois de aplicada', $code);
    }

    public function testLabOnlyWarnsAndProductionStillStops(): void
    {
        $code = (string)file_get_contents(dirname(__DIR__, 3) . '/service/commands/database-migrate.php');
        self::assertStringContainsString("['local', 'lab', 'development', 'dev']", $code);
        self::assertStringNotContainsString("'production', 'local'", $code);
        // O aviso do lab vem antes do erro, e o erro continua para os outros ambientes.
        self::assertLessThan(strpos($code, 'throw new RuntimeException("Migration alterada depois de aplicada'), strpos($code, 'if ($labEnvironment)'));
    }
}

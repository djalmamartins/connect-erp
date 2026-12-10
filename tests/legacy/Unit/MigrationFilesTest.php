<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Support\MigrationFiles;

/** ADR 0815: deploy-check conta as migrations pendentes sem exec (desligado na Hostinger). */
final class MigrationFilesTest extends TestCase
{
    public function testDiffAndNames(): void
    {
        self::assertSame(['b.sql'], MigrationFiles::diff(['a.sql', 'b.sql'], ['a.sql']));
        self::assertSame([], MigrationFiles::diff(['a.sql'], ['a.sql', 'old.sql']));
        $names = MigrationFiles::names(__DIR__ . '/../../../database/migrations');
        self::assertNotEmpty($names);
        self::assertSame([], array_values(array_filter($names, static fn (string $n): bool => str_ends_with($n, '.down.sql'))));
    }

    public function testScriptsGuardDisabledProcessFunctions(): void
    {
        $root = __DIR__ . '/../../../';
        foreach (['service/commands/deploy-check.php' => 'exec', 'service/commands/database-install.php' => 'passthru', 'tools/hosting/housekeeping.php' => 'shell_exec'] as $file => $fn) {
            self::assertStringContainsString("function_exists('{$fn}')", (string)file_get_contents($root . $file), $file);
        }
    }
}

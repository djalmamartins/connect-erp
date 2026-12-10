<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Migrations pendentes sem chamar outro processo (ADR 0815): a Hostinger desliga exec/passthru e o deploy-check
 * parava com erro fatal antes do resultado, o que fazia o update.sh voltar sempre para o commit anterior.
 */
final class MigrationFiles
{
    /** @return list<string> nomes .sql (sem .down.sql) do diretório, em ordem */
    public static function names(string $directory): array
    {
        $names = array_map('basename', array_filter(glob(rtrim($directory, '/') . '/*.sql') ?: [], static fn (string $f): bool => !str_ends_with($f, '.down.sql')));
        sort($names, SORT_STRING);
        return array_values($names);
    }

    /** @param list<string> $files @param list<string> $applied @return list<string> (regra pura) */
    public static function diff(array $files, array $applied): array
    {
        return array_values(array_diff($files, $applied));
    }

    /** @return list<string> */
    public static function pending(\PDO $pdo, string $directory): array
    {
        $applied = $pdo->query('SELECT migration FROM movesos_schema_migrations')->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        return self::diff(self::names($directory), array_map('strval', $applied));
    }
}

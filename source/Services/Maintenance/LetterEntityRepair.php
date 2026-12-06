<?php

declare(strict_types=1);

namespace Source\Services\Maintenance;

use PDO;
use Source\Support\TextEntities;

/**
 * Conserta o acento gravado como entidade HTML ("Mar&iacute;lia" → "Marília") em todas as colunas de texto
 * do banco atual (ADR 0778). Mexe só na entidade de letra ou símbolo: &amp; &lt; &gt; &quot; &#039; e &nbsp;
 * ficam como estão. Sem $apply, só conta. Pode rodar quantas vezes quiser.
 */
final class LetterEntityRepair
{
    /** Colunas que nunca são tocadas (hash de senha e afins). */
    private const SKIP_COLUMNS = ['password', 'password_hash', 'token', 'token_hash', 'checksum'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{rows:int, values:int, columns:array<string,int>}
     */
    public function run(bool $apply): array
    {
        $summary = ['rows' => 0, 'values' => 0, 'columns' => []];
        foreach ($this->textColumnsByTable() as $table => $columns) {
            $keys = $this->primaryKey($table);
            if ($keys === []) {
                continue;
            }
            $where = implode(' OR ', array_map(static fn(string $c): string => "`{$c}` LIKE '%&%;%'", $columns));
            $select = implode(', ', array_map(static fn(string $c): string => "`{$c}`", array_unique([...$keys, ...$columns])));
            $rows = $this->pdo->query("SELECT {$select} FROM `{$table}` WHERE {$where}")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $changes = [];
                foreach ($columns as $column) {
                    $value = $row[$column];
                    if (!is_string($value) || $value === '') {
                        continue;
                    }
                    $fixed = TextEntities::decodeLetters($value);
                    if ($fixed !== $value) {
                        $changes[$column] = $fixed;
                        $summary['columns']["{$table}.{$column}"] = ($summary['columns']["{$table}.{$column}"] ?? 0) + 1;
                    }
                }
                if ($changes === []) {
                    continue;
                }
                $summary['rows']++;
                $summary['values'] += count($changes);
                if ($apply) {
                    $set = implode(', ', array_map(static fn(string $c): string => "`{$c}` = ?", array_keys($changes)));
                    $match = implode(' AND ', array_map(static fn(string $k): string => "`{$k}` = ?", $keys));
                    $params = [...array_values($changes), ...array_map(static fn(string $k) => $row[$k], $keys)];
                    $this->pdo->prepare("UPDATE `{$table}` SET {$set} WHERE {$match}")->execute($params);
                }
            }
        }
        ksort($summary['columns']);
        return $summary;
    }

    /** @return array<string, list<string>> */
    private function textColumnsByTable(): array
    {
        $stmt = $this->pdo->query("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE = 'BASE TABLE'
            WHERE c.TABLE_SCHEMA = DATABASE() AND c.DATA_TYPE IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext')
            ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION");
        $tables = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (in_array(strtolower((string)$row['COLUMN_NAME']), self::SKIP_COLUMNS, true)) {
                continue;
            }
            $tables[(string)$row['TABLE_NAME']][] = (string)$row['COLUMN_NAME'];
        }
        return $tables;
    }

    /** @return list<string> */
    private function primaryKey(string $table): array
    {
        $stmt = $this->pdo->prepare("SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION");
        $stmt->execute([$table]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}

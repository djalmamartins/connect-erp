<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use PDO;

/**
 * Apaga um condomínio de teste ou de demonstração inteiro: as tabelas com condominium_id, as filhas delas (pela chave
 * estrangeira) e a linha do condomínio, numa transação. Era o remove() do Lafayette (ADR 0162); desde a ADR 0835 também
 * serve ao condomínio de demonstração das lojas (StoreReviewDemo). Quem chama confere ANTES que o id é mesmo do
 * condomínio de teste: esta classe não sabe distinguir um condomínio real.
 */
final class CondominiumPurge
{
    /** @return array<string,int> tabela => linhas apagadas */
    public static function purge(PDO $pdo, int $condo): array
    {
        $schema = $pdo->query('SELECT DATABASE()')->fetchColumn();
        $columns = $pdo->prepare("SELECT table_name FROM information_schema.columns WHERE table_schema = ? AND column_name = 'condominium_id'
            AND table_name IN (SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE')");
        $columns->execute([$schema, $schema]);
        $scoped = $columns->fetchAll(PDO::FETCH_COLUMN);
        $children = $pdo->prepare('SELECT k.table_name, k.column_name, k.referenced_table_name FROM information_schema.key_column_usage k
            WHERE k.table_schema = ? AND k.referenced_table_name IS NOT NULL ORDER BY k.table_name');
        $children->execute([$schema]);
        $quote = static fn (string $name): string => '`' . str_replace('`', '``', $name) . '`';
        $removed = [];
        $pdo->beginTransaction();
        try {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            foreach ($children->fetchAll(PDO::FETCH_NUM) as [$table, $column, $parent]) {
                if (in_array($table, $scoped, true) || !in_array($parent, $scoped, true) || $parent === 'condominiums') {
                    continue;
                }
                $stmt = $pdo->prepare('DELETE FROM ' . $quote($table) . ' WHERE ' . $quote($column) . ' IN (SELECT id FROM ' . $quote($parent) . ' WHERE condominium_id = ?)');
                $stmt->execute([$condo]);
                $removed[$table] = ($removed[$table] ?? 0) + $stmt->rowCount();
            }
            foreach ($scoped as $table) {
                $stmt = $pdo->prepare('DELETE FROM ' . $quote($table) . ' WHERE condominium_id = ?');
                $stmt->execute([$condo]);
                $removed[$table] = $stmt->rowCount();
            }
            $pdo->prepare('DELETE FROM condominiums WHERE id = ?')->execute([$condo]);
            $removed['condominiums'] = 1;
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            throw $error;
        }
        return array_filter($removed);
    }
}

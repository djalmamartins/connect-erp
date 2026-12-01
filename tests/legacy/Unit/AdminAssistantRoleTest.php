<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MyDayBills;
use Source\Services\Erp\StaffAccounts;

/**
 * ADR 0744: o Auxiliar administrativo é o Financeiro mais o Operador. A migration 20261201_1400 copia as permissões
 * dos dois; daqui em diante, toda migration que der ou tirar permissão do Financeiro ou do Operador precisa fazer o
 * mesmo com o Auxiliar administrativo, senão ele fica para trás em silêncio.
 */
final class AdminAssistantRoleTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';
    private const SINCE = '20261201_1400';

    public function testRoleIsOfferedAndCountsAsTeam(): void
    {
        self::assertContains('admin_assistant', StaffAccounts::ROLES);
        self::assertSame(2, StaffAccounts::legacyLevel('admin_assistant'));
        self::assertContains('admin_assistant', MyDayBills::ROLES, 'As contas da semana no Meu Dia vão também para ele.');
        $migration = (string)file_get_contents(self::ROOT . '/database/migrations/' . self::SINCE . '_admin_assistant_role.sql');
        self::assertStringContainsString("r.slug IN ('financial','operator')", $migration);
        self::assertFileExists(self::ROOT . '/database/migrations/' . self::SINCE . '_admin_assistant_role.down.sql');
    }

    public function testLaterMigrationsKeepTheRoleInStepWithFinancialAndOperator(): void
    {
        $late = [];
        foreach (glob(self::ROOT . '/database/migrations/*.sql') ?: [] as $file) {
            $name = basename($file);
            if (strcmp(substr($name, 0, 13), self::SINCE) <= 0) {
                continue;
            }
            foreach (explode(';', (string)file_get_contents($file)) as $statement) {
                $sql = (string)preg_replace('/--[^\n]*/', '', $statement);
                if (stripos($sql, 'access_role_permissions') === false || !preg_match("/'(financial|operator)'/", $sql)) {
                    continue;
                }
                if (!str_contains($sql, "'admin_assistant'")) {
                    $late[] = $name;
                }
            }
        }
        self::assertSame([], array_values(array_unique($late)), 'Inclua admin_assistant junto com financial/operator nestas migrations.');
    }
}

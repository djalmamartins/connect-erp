<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PDOException;
use PHPUnit\Framework\TestCase;
use Source\Services\CondominiumRegistry;
use Source\Services\CondominiumValidator;

/** Cadastro do condomínio com migration pendente não dá erro 500 (06/12, prazos da assembleia). */
final class CondominiumRegistryPendingMigrationTest extends TestCase
{
    public function testMissingColumnsGetDefaults(): void
    {
        $row = CondominiumRegistry::withFields(['id' => 7, 'name' => 'Edifício Serra do Curral', 'city' => 'Belo Horizonte', 'extra' => 'x']);

        self::assertSame(7, $row['id']);
        self::assertSame('Edifício Serra do Curral', $row['name']);
        self::assertSame(CondominiumValidator::ASSEMBLY_NOTICE_DAYS, $row['assembly_notice_days']);
        self::assertSame(CondominiumValidator::ASSEMBLY_URGENT_NOTICE_DAYS, $row['assembly_urgent_notice_days']);
        self::assertNull($row['finance_user_id']);
        self::assertArrayNotHasKey('extra', $row);
        self::assertSame(array_merge(['id'], CondominiumValidator::FIELDS), array_keys($row));
    }

    public function testExistingValuesAreKept(): void
    {
        $row = CondominiumRegistry::withFields(['id' => 1, 'assembly_notice_days' => 15, 'assembly_urgent_notice_days' => 3]);

        self::assertSame(15, $row['assembly_notice_days']);
        self::assertSame(3, $row['assembly_urgent_notice_days']);
    }

    public function testRecognizesUnknownColumn(): void
    {
        $missing = new PDOException("SQLSTATE[42S22]: Column not found: 1054 Unknown column 'assembly_notice_days' in 'field list'");
        $missing->errorInfo = ['42S22', 1054, "Unknown column 'assembly_notice_days' in 'field list'"];
        $duplicate = new PDOException('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry');
        $duplicate->errorInfo = ['23000', 1062, 'Duplicate entry'];

        self::assertTrue(CondominiumRegistry::isMissingColumn($missing));
        self::assertFalse(CondominiumRegistry::isMissingColumn($duplicate));
    }
}

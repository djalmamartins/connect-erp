<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Team\TeamAppSessions;

/** ADR 0715: a imobiliária (erp_partner) tem erp.access, mas não entra nos apps da equipe. */
final class TeamAppPartnerTest extends TestCase
{
    public function testPartnerOnlyIsNotTeam(): void
    {
        self::assertFalse(TeamAppSessions::hasStaffRole(['erp_partner']));
        self::assertFalse(TeamAppSessions::hasStaffRole(['erp_partner', 'erp_partner']));
    }

    public function testStaffRolesAreTeam(): void
    {
        self::assertTrue(TeamAppSessions::hasStaffRole(['attendant']));
        self::assertTrue(TeamAppSessions::hasStaffRole(['erp_partner', 'manager']));
        self::assertTrue(TeamAppSessions::hasStaffRole([]));
    }
}

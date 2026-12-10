<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Support\ErpHostRedirect;

/** ADR 0813: em produção as páginas de erp.<domínio> vão para www.<domínio>/erp. */
final class ErpHostOriginTest extends TestCase
{
    private const SITE = 'https://www.connectcondominios.com.br';

    public function testErpPagesGoToWwwErp(): void
    {
        $h = 'erp.connectcondominios.com.br';
        self::assertSame(self::SITE . '/erp', ErpHostRedirect::target('GET', $h, '/', self::SITE, false));
        self::assertSame(self::SITE . '/erp/login', ErpHostRedirect::target('GET', $h, '/login', self::SITE, false));
        self::assertSame(self::SITE . '/erp/login', ErpHostRedirect::target('HEAD', $h, '/erp/login', self::SITE, false));
        self::assertSame(self::SITE . '/erp/dashboard?x=1', ErpHostRedirect::target('GET', 'ERP.connectcondominios.com.br:443', '/dashboard?x=1', self::SITE, false));
    }

    public function testKeepsPostApiOtherHostsAndLab(): void
    {
        $h = 'erp.connectcondominios.com.br';
        self::assertNull(ErpHostRedirect::target('POST', $h, '/login', self::SITE, false));
        self::assertNull(ErpHostRedirect::target('GET', $h, '/api/v1/health', self::SITE, false));
        self::assertNull(ErpHostRedirect::target('GET', 'www.connectcondominios.com.br', '/erp', self::SITE, false));
        self::assertNull(ErpHostRedirect::target('GET', 'erp.evil.com', '/', self::SITE, false));
        self::assertNull(ErpHostRedirect::target('GET', 'erp.connect.lab', '/', 'https://www.connect.lab', true));
        self::assertNull(ErpHostRedirect::target('GET', $h, '/', '', false));
    }
}

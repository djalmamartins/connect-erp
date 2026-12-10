<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;

/** ADR 0813: no host do ERP em produção os links do ERP ficam no próprio host (não em www./login). */
final class ErpHostOriginTest extends TestCase
{
    private const SITE = 'https://www.connectcondominios.com.br';

    public function testErpHostKeepsItsOwnOrigin(): void
    {
        self::assertSame('https://erp.connectcondominios.com.br', erp_host_origin('erp.connectcondominios.com.br', self::SITE));
        self::assertSame('https://erp.connectcondominios.com.br', erp_host_origin('ERP.connectcondominios.com.br', self::SITE));
    }

    public function testOtherHostsUseTheSiteBase(): void
    {
        self::assertNull(erp_host_origin('www.connectcondominios.com.br', self::SITE));
        self::assertNull(erp_host_origin('connectcondominios.com.br', self::SITE));
        self::assertNull(erp_host_origin('studio.connectcondominios.com.br', self::SITE));
        self::assertNull(erp_host_origin('erp.evil.com/x', self::SITE));
        self::assertNull(erp_host_origin('', self::SITE));
        self::assertNull(erp_host_origin('erp.evil.com', self::SITE));
        self::assertNull(erp_host_origin('erp.connectcondominios.com.br', ''));
    }

    public function testErpUrlOnProductionErpHost(): void
    {
        $saved = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'erp.connectcondominios.com.br';
        try {
            $expected = erp_host_origin('erp.connectcondominios.com.br', CONF_URL_SSL) !== null
                ? 'https://erp.connectcondominios.com.br/login'
                : url('/login');
            self::assertSame($expected, erp_context_url('/login', null));
        } finally {
            if ($saved === null) unset($_SERVER['HTTP_HOST']); else $_SERVER['HTTP_HOST'] = $saved;
        }
    }
}

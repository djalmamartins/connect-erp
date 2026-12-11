<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Support\SmokeHttp;

/** ADR 0813: no host erp.<domínio> da produção os links ficam no próprio host (antes iam para www.). */
final class ErpHostOriginTest extends TestCase
{
    private const SITE = 'https://www.connectcondominios.com.br';

    public function testErpHostKeepsItsOwnOrigin(): void
    {
        self::assertSame('https://erp.connectcondominios.com.br', erp_host_origin('erp.connectcondominios.com.br', self::SITE));
        self::assertSame('https://erp.connectcondominios.com.br', erp_host_origin('ERP.connectcondominios.com.br:443', self::SITE));
    }

    public function testOtherHostsUseTheSiteBase(): void
    {
        foreach (['www.connectcondominios.com.br', 'connectcondominios.com.br', 'studio.connectcondominios.com.br', 'erp.evil.com', 'erp.connectcondominios.com.br.evil.com', ''] as $host) {
            self::assertNull(erp_host_origin($host, self::SITE), $host);
        }
        self::assertNull(erp_host_origin('erp.connectcondominios.com.br', ''));
    }

    public function testSmokeCatchesErpRedirectToAnotherHost(): void
    {
        $check = array_values(array_filter(SmokeHttp::checks('connectcondominios.com.br'), static fn (array $c): bool => $c['name'] === 'ERP painel sem login vai para o login'))[0];
        $headers = ['strict-transport-security' => 'x', 'x-content-type-options' => 'x', 'x-frame-options' => 'x', 'referrer-policy' => 'x', 'content-security-policy' => 'x', 'permissions-policy' => 'x'];
        self::assertNull(SmokeHttp::evaluate($check, 302, $headers + ['location' => 'https://erp.connectcondominios.com.br/login'], ''));
        self::assertNotNull(SmokeHttp::evaluate($check, 302, $headers + ['location' => 'https://www.connectcondominios.com.br/login'], ''));
    }

    /** ADR 0822: link do app do morador e do site feito numa tela do ERP vai para www., não para erp./app. */
    public function testAppAndSiteLinksFromTheErpHostGoToWww(): void
    {
        $saved = $_SERVER;
        try {
            $_SERVER['HTTP_HOST'] = 'erp.connectcondominios.com.br';
            $_SERVER['HTTPS'] = 'on';
            self::assertSame('https://www.connectcondominios.com.br/app', app_url('/'));
            self::assertSame('https://www.connectcondominios.com.br/app/boletos', app_url('/boletos'));
            self::assertSame('https://www.connectcondominios.com.br/', site_home_url());
        } finally {
            $_SERVER = $saved;
        }
    }
}

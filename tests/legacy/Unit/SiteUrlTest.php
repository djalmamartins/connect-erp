<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Support\SiteUrl;

/** ADR 0767: no lab, todo link de e-mail usa o APP_URL (host do site); na produção, o domínio do Studio. */
final class SiteUrlTest extends TestCase
{
    private const PROD = 'https://www.connectcondominios.com.br';

    public function testLabUsesAppUrlInsteadOfProductionDomain(): void
    {
        self::assertSame('https://www.connect.lab', SiteUrl::resolve('local', 'https://www.connect.lab', self::PROD));
        self::assertSame('https://www.connect.lab', SiteUrl::resolve('local', 'https://www.connect.lab/', self::PROD . '/'));
        self::assertSame('https://www.connect.lab', SiteUrl::resolve('development', 'https://erp.connect.lab', self::PROD), 'host do ERP vira o do site');
        self::assertSame('http://localhost:8089', SiteUrl::resolve('local', 'http://localhost:8089', self::PROD));
    }

    public function testProductionAndTestsKeepTheStudioDomain(): void
    {
        self::assertSame(self::PROD, SiteUrl::resolve('production', 'https://www.connect.lab', self::PROD . '/'));
        self::assertSame('https://localhost', SiteUrl::resolve('testing', 'https://www.connect.lab', 'https://localhost'));
        self::assertSame(SiteUrl::FALLBACK, SiteUrl::resolve('production', '', ''));
    }

    public function testInvalidAppUrlFallsBackToTheStudioDomain(): void
    {
        foreach (['', 'www.connect.lab', 'javascript:alert(1)', 'ftp://www.connect.lab', 'https://'] as $bad) {
            self::assertSame(self::PROD, SiteUrl::resolve('local', $bad, self::PROD), $bad);
        }
    }

    public function testSiteHostKeepsSingleHostsAndPorts(): void
    {
        self::assertSame('https://www.connect.lab', SiteUrl::siteHost('https://studio.connect.lab/studio/dash'));
        self::assertSame('https://www.connect.lab', SiteUrl::siteHost('https://app.connect.lab'));
        self::assertSame('http://app:8080', SiteUrl::siteHost('http://app:8080'), 'nome de container sem domínio fica igual');
        self::assertSame('https://erp.lab', SiteUrl::siteHost('https://erp.lab'), 'sem domínio depois do prefixo não troca');
    }
}

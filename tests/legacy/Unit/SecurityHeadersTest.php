<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Support\SecurityHeaders;

/** ADR 0355: cabeçalhos de segurança em toda resposta. */
final class SecurityHeadersTest extends TestCase
{
    public function testBaselineAndHstsOnlyOutsideTheLab(): void
    {
        $prod = SecurityHeaders::headers(false);
        self::assertSame('nosniff', $prod['X-Content-Type-Options']);
        self::assertSame('SAMEORIGIN', $prod['X-Frame-Options']);
        self::assertStringStartsWith("frame-ancestors 'self'; object-src 'none'; base-uri 'self'; script-src 'self' 'unsafe-inline'", $prod['Content-Security-Policy']);
        self::assertStringNotContainsString('form-action', $prod['Content-Security-Policy'], 'sem host, sem form-action');
        self::assertSame('strict-origin-when-cross-origin', $prod['Referrer-Policy']);
        self::assertStringContainsString('camera=(self)', $prod['Permissions-Policy'], 'a vistoria usa a câmera');
        self::assertSame('max-age=31536000', $prod['Strict-Transport-Security']);
        self::assertStringNotContainsString('includeSubDomains', $prod['Strict-Transport-Security']);
        self::assertArrayNotHasKey('Strict-Transport-Security', SecurityHeaders::headers(true), 'lab sem HSTS');
    }

    public function testSentAtTheTopOfTheFrontControllerAndWidgetStaysEmbeddable(): void
    {
        $root = dirname(__DIR__, 3);
        $index = (string)file_get_contents($root . '/index.php');
        $send = strpos($index, 'SecurityHeaders::send(');
        self::assertNotFalse($send);
        self::assertLessThan(strpos($index, 'new Router('), $send, 'antes do roteador');
        $support = (string)file_get_contents($root . '/source/Controllers/Web/Support/Support.php');
        self::assertStringContainsString('frame-ancestors *', $support);
        self::assertStringContainsString("header_remove('X-Frame-Options')", $support, 'o widget do Help Desk abre dentro de outros sites');
    }

    public function testPrivateHostsAndPathsAreNotIndexed(): void
    {
        foreach ([['erp.connectcondominios.com.br', '/'], ['APP.connectcondominios.com.br', '/inicio'], ['studio.connect.lab', '/studio'],
            ['talk.connectcondominios.com.br', '/'], ['www.connectcondominios.com.br', '/api/v1/health'], ['www.connect.lab', '/app'],
            ['www.connect.lab', '/app/boletos'], ['connectcondominios.com.br', '/ops/404']] as [$host, $path]) {
            self::assertSame('noindex, nofollow', SecurityHeaders::headers(false, $host, $path)['X-Robots-Tag'] ?? null, $host . $path);
        }
        foreach ([['www.connectcondominios.com.br', '/'], ['connectcondominios.com.br', '/suporte/artigo/boletos'],
            ['www.connect.lab', '/apple'], ['www.connect.lab', '/blog/application']] as [$host, $path]) {
            self::assertArrayNotHasKey('X-Robots-Tag', SecurityHeaders::headers(false, $host, $path), $host . $path);
        }
    }

    public function testRobotsTxtKeepsCrawlersOutOfPrivatePaths(): void
    {
        $robots = (string)file_get_contents(dirname(__DIR__, 3) . '/robots.txt');
        foreach (['User-agent: *', 'Disallow: /api/', 'Disallow: /app/', 'Disallow: /ops/'] as $line) {
            self::assertStringContainsString($line, $robots);
        }
        $everyone = substr($robots, (int)strpos($robots, 'User-agent: *'));
        self::assertDoesNotMatchRegularExpression('~^Disallow: /\s*$~m', $everyone, 'o site e a Central de Ajuda continuam indexados');
        // ADR 0799: robôs que treinam IA não leem nada; o Googlebot comum continua no grupo de todos.
        $training = substr($robots, 0, (int)strpos($robots, 'User-agent: *'));
        foreach (['GPTBot', 'ClaudeBot', 'CCBot', 'Google-Extended', 'Bytespider'] as $bot) {
            self::assertStringContainsString('User-agent: ' . $bot . "\n", $training);
        }
        self::assertMatchesRegularExpression('~^Disallow: /\s*$~m', $training);
        self::assertStringNotContainsString('User-agent: Googlebot', $robots);
    }

    public function testCspLimitsPluginsBaseFormsAndScriptOriginsToOurDomain(): void
    {
        $csp = SecurityHeaders::headers(false, 'erp.connectcondominios.com.br', '/')['Content-Security-Policy'];
        self::assertSame("frame-ancestors 'self'; object-src 'none'; base-uri 'self'; script-src 'self' connectcondominios.com.br *.connectcondominios.com.br 'unsafe-inline' 'unsafe-eval' blob: "
            . implode(' ', SecurityHeaders::SCRIPT_HOSTS) . "; worker-src 'self' blob:; form-action 'self' connectcondominios.com.br *.connectcondominios.com.br", $csp);
        // ADR 0799: script de outro site fica de fora; só a lista fechada (ícones, Turnstile e o que o banner de cookies libera).
        foreach (SecurityHeaders::SCRIPT_HOSTS as $origin) {
            self::assertMatchesRegularExpression('~^https://[a-z0-9.-]+$~', $origin, 'origem exata, sem curinga');
        }
        self::assertStringNotContainsString(' * ', $csp . ' ');
        self::assertStringNotContainsString('https:;', $csp);
        self::assertStringNotContainsString('default-src', $csp);
        foreach (['www.connectcondominios.com.br' => 'connectcondominios.com.br', 'connectcondominios.com.br' => 'connectcondominios.com.br',
            'APP.Connect.Lab:8443' => 'connect.lab', 'studio.connect.lab' => 'connect.lab', 'connect.lab' => 'connect.lab',
            'outro.connectcondominios.com.br' => 'outro.connectcondominios.com.br', '' => '', 'x"; script-src *' => '', 'localhost' => ''] as $host => $base) {
            self::assertSame($base, SecurityHeaders::baseDomain($host), $host);
        }
        self::assertStringNotContainsString('form-action', SecurityHeaders::csp('x"; script-src *'), 'host estranho não entra no cabeçalho');
        // Conferido no Chromium: origem sem porta só vale na porta padrão; o lab numa porta própria precisa dela.
        self::assertStringEndsWith("form-action 'self' connect.lab:8443 *.connect.lab:8443", SecurityHeaders::csp('erp.connect.lab:8443'));
    }
}

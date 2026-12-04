<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * http:// para https:// no .htaccess da raiz (ADR 0749). Confere que a regra vem antes de qualquer outra, que só pega o
 * domínio de produção (nunca o lab *.connect.lab nem um host de fora), que respeita o HTTPS da CDN (X-Forwarded-Proto),
 * deixa o .well-known do SSL passar, só redireciona GET/HEAD da requisição original e devolve 301 sem a porta.
 * Conferido também num Apache 2.4 real em 04/12/2026 (301 em produção, 200 no lab, no POST e com X-Forwarded-Proto).
 */
final class HtaccessHttpsTest extends TestCase
{
    /** @return list<string> */
    private static function block(): array
    {
        $lines = file(dirname(__DIR__, 3) . '/.htaccess', FILE_IGNORE_NEW_LINES) ?: [];
        $start = array_search('RewriteEngine On', $lines, true);
        self::assertIsInt($start);
        $rules = [];
        foreach (array_slice($lines, $start + 1) as $line) {
            if (str_starts_with($line, 'Rewrite')) {
                $rules[] = $line;
                if (str_starts_with($line, 'RewriteRule')) {
                    break;
                }
            }
        }
        return $rules;
    }

    public function testRedirectIsTheFirstRuleAndKeepsSafeguards(): void
    {
        $rules = self::block();
        self::assertSame('RewriteRule ^ https://%1%{REQUEST_URI} [R=301,L,NE]', end($rules));
        $conds = implode("\n", $rules);
        self::assertStringContainsString('RewriteCond %{HTTPS} !=on', $conds);
        self::assertStringContainsString('RewriteCond %{HTTP:X-Forwarded-Proto} !^https [NC]', $conds);
        self::assertStringContainsString('RewriteCond %{ENV:REDIRECT_STATUS} ^$', $conds);
        self::assertStringContainsString('RewriteCond %{REQUEST_METHOD} ^(?:GET|HEAD)$', $conds, 'POST segue para o PHP (308)');
        self::assertStringContainsString('RewriteCond %{REQUEST_URI} !^/\.well-known/', $conds);
    }

    public function testOnlyProductionHostsAreRedirected(): void
    {
        $rules = self::block();
        self::assertMatchesRegularExpression('~^RewriteCond %\{HTTP_HOST\} (\S+) \[NC\]$~', $rules[0]);
        preg_match('~^RewriteCond %\{HTTP_HOST\} (\S+) \[NC\]$~', $rules[0], $m);
        $host = '~' . $m[1] . '~i';
        foreach (['connectcondominios.com.br', 'www.connectcondominios.com.br', 'ERP.connectcondominios.com.br', 'studio.connectcondominios.com.br',
            'app.connectcondominios.com.br', 'email.connectcondominios.com.br', 'erp.connectcondominios.com.br:80', 'erp.connectcondominios.com.br.'] as $ok) {
            self::assertSame(1, preg_match($host, $ok), $ok);
        }
        foreach (['erp.connect.lab', 'www.connect.lab', 'localhost:8088', 'connectcondominios.com.br.evil.com', 'evilconnectcondominios.com.br',
            'erp.connectcondominios.com.br:8443', ''] as $no) {
            self::assertSame(0, preg_match($host, $no), $no);
        }

        $found = array_values(array_filter($rules, static fn(string $r): bool => str_contains($r, '%{HTTP_HOST} ^([')));
        $strip = $found[0] ?? null;
        self::assertIsString($strip);
        preg_match('~^RewriteCond %\{HTTP_HOST\} (\S+)$~', $strip, $s);
        foreach (['erp.connectcondominios.com.br:80' => 'erp.connectcondominios.com.br', 'connectcondominios.com.br.' => 'connectcondominios.com.br',
            'app.connectcondominios.com.br' => 'app.connectcondominios.com.br'] as $in => $out) {
            self::assertSame(1, preg_match('~' . $s[1] . '~', $in, $g), $in);
            self::assertSame($out, $g[1]);
        }
    }
}

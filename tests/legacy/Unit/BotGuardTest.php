<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Support\BotGuard;
use Source\Support\IpRateLimit;

/** ADR 0799: trava geral contra scanners, robôs de IA, sondagem e excesso de pedidos. */
final class BotGuardTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/bot-guard-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function guard(): BotGuard
    {
        return new BotGuard(new IpRateLimit($this->dir));
    }

    public function testClassifiesScannersAiCrawlersAndProbes(): void
    {
        $chrome = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
        self::assertNull(BotGuard::classify($chrome, 'erp.connectcondominios.com.br', '/dashboard'));
        self::assertSame('scanner', BotGuard::classify('sqlmap/1.8#stable (https://sqlmap.org)', 'www.connectcondominios.com.br', '/'));
        self::assertSame('scanner', BotGuard::classify('Mozilla/5.0 (compatible; Nuclei - Open-source project)', 'erp.connectcondominios.com.br', '/'));
        // Robô que treina IA: fora de todo endereço, até do site.
        self::assertSame('ai', BotGuard::classify('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)', 'www.connectcondominios.com.br', '/'));
        self::assertSame('ai', BotGuard::classify('CCBot/2.0 (https://commoncrawl.org/faq/)', 'connectcondominios.com.br', '/blog'));
        // Assistente que busca para uma pessoa: lê o site, nunca o ERP, o app ou a API.
        $assistant = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot';
        self::assertNull(BotGuard::classify($assistant, 'www.connectcondominios.com.br', '/suporte/artigo/boletos'));
        self::assertSame('ai', BotGuard::classify($assistant, 'erp.connectcondominios.com.br', '/login'));
        self::assertSame('ai', BotGuard::classify($assistant, 'www.connectcondominios.com.br', '/api/v1/people'));
        // Prévia de link do WhatsApp e do Facebook e o Google comum continuam.
        self::assertNull(BotGuard::classify('WhatsApp/2.23.20.0', 'app.connectcondominios.com.br', '/convite/abc'));
        self::assertNull(BotGuard::classify('facebookexternalhit/1.1', 'www.connectcondominios.com.br', '/'));
        self::assertNull(BotGuard::classify('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'www.connectcondominios.com.br', '/'));
        foreach (['/wp-login.php', '/wp-admin/', '/xmlrpc.php', '/phpmyadmin/index.php', '/.env', '/blog/.git/config', '/shell.php', '/vendor/phpunit/x', '/backup.sql'] as $probe) {
            self::assertSame('probe', BotGuard::classify($chrome, 'www.connectcondominios.com.br', $probe), $probe);
        }
        foreach (['/', '/index.php', '/erp/financeiro', '/api/v1/entries', '/blog/wordpress-e-seguranca', '/suporte/artigo/php-no-servidor'] as $fine) {
            self::assertNull(BotGuard::classify($chrome, 'www.connectcondominios.com.br', $fine), $fine);
        }
    }

    public function testProbingBansTheIpForAnHourButNotOtherIps(): void
    {
        $guard = $this->guard();
        $chrome = ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/131.0', 'HTTP_HOST' => 'www.connectcondominios.com.br', 'REQUEST_METHOD' => 'GET'];
        $now = 1_800_000_000;
        for ($i = 0; $i < BotGuard::STRIKE_LIMIT; $i++) {
            self::assertSame('probe', $guard->check($chrome, '/wp-login.php', [], '203.0.113.9', false, $now + $i));
        }
        self::assertSame('banned', $guard->check($chrome, '/', [], '203.0.113.9', false, $now + 20), 'depois da varredura, nem a página inicial');
        self::assertNull($guard->check($chrome, '/', [], '203.0.113.10', false, $now + 20), 'outro IP segue normal');
        self::assertNull($guard->check($chrome, '/', [], '203.0.113.9', false, $now + BotGuard::STRIKE_WINDOW + 1), 'o bloqueio acaba com a hora');
        // Scanner vale 3 pontos: 4 pedidos bastam.
        $scanner = ['HTTP_USER_AGENT' => 'sqlmap/1.8'] + $chrome;
        for ($i = 0; $i < 4; $i++) {
            $guard->check($scanner, '/', [], '198.51.100.7', false, $now);
        }
        self::assertSame('banned', $guard->check($chrome, '/', [], '198.51.100.7', false, $now));
    }

    public function testRateLimitByUserTokenAndIpWithLooseCeilingForSharedIps(): void
    {
        $guard = $this->guard();
        $form = ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/131.0', 'HTTP_HOST' => 'erp.connectcondominios.com.br', 'REQUEST_METHOD' => 'POST'];
        $now = 1_800_000_000;
        for ($i = 0; $i < BotGuard::LIMITS['ip_post']; $i++) {
            self::assertNull($guard->check($form, '/erp/login', [], '203.0.113.20', false, $now));
        }
        $verdict = (string)$guard->check($form, '/erp/login', [], '203.0.113.20', false, $now);
        self::assertStringStartsWith('limit:', $verdict, 'robô enviando formulário sem parar');
        self::assertSame(BotGuard::WINDOW, (int)substr($verdict, 6));
        // Gente logada no mesmo IP (escritório) não cai no limite do formulário sem login.
        self::assertNull($guard->check($form, '/erp/lancamentos', ['authUser' => 7], '203.0.113.20', false, $now));
        self::assertSame([['ip_any', BotGuard::LIMITS['ip_any']], ['token:' . hash('sha256', str_repeat('a', 64)), BotGuard::LIMITS['token']]],
            BotGuard::buckets(['HTTP_AUTHORIZATION' => 'Bearer ' . str_repeat('a', 64)], '/api/v1/team/me', []));
        self::assertSame('ip_api', BotGuard::buckets(['REQUEST_METHOD' => 'GET'], '/api/v1/help/articles', [])[1][0]);
        self::assertSame('ip_page', BotGuard::buckets(['REQUEST_METHOD' => 'GET'], '/blog', [])[1][0]);
        self::assertGreaterThan(BotGuard::LIMITS['user'], BotGuard::LIMITS['ip_any'], 'teto por IP acima de uma pessoa');
    }

    public function testExemptPathsAndLabSkipCounters(): void
    {
        $guard = $this->guard();
        $scanner = ['HTTP_USER_AGENT' => 'sqlmap/1.8', 'HTTP_HOST' => 'www.connectcondominios.com.br', 'REQUEST_METHOD' => 'POST'];
        self::assertNull($guard->check($scanner, '/api/v1/health', [], '203.0.113.30'));
        self::assertNull($guard->check($scanner, '/api/v1/webhooks/bank/inter/abc', [], '203.0.113.30'));
        self::assertNull($guard->check($scanner, '/api/v1/talk/tickets', [], '203.0.113.30'));
        self::assertNull($guard->check($scanner, '/.well-known/acme-challenge/x', [], '203.0.113.30'));
        $browser = ['HTTP_USER_AGENT' => 'Mozilla/5.0 Chrome/131.0'] + $scanner;
        for ($i = 0; $i < BotGuard::LIMITS['ip_post'] + 5; $i++) {
            self::assertNull($guard->check($browser, '/erp/login', [], '127.0.0.1', true), 'laboratório sem limite de quantidade');
        }
        self::assertSame([], glob($this->dir . '/*') ?: [], 'nenhum contador no laboratório');
    }

    public function testFrontControllerRunsTheGuardBeforeTheRouter(): void
    {
        $index = (string)file_get_contents(dirname(__DIR__, 3) . '/index.php');
        $guard = strpos($index, 'BotGuard::handle()');
        self::assertNotFalse($guard);
        self::assertLessThan(strpos($index, 'new Router('), $guard);
        self::assertGreaterThan(strpos($index, 'new Session()'), $guard, 'precisa da sessão para contar por pessoa');
    }
}

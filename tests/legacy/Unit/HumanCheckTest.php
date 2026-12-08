<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Support\HumanCheck;

/** ADR 0799: armadilha, tempo mínimo e Cloudflare Turnstile nos formulários abertos. */
final class HumanCheckTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_SESSION['humanCheckOpenedAt']);
        parent::tearDown();
    }

    public function testTrapAndMinimumTimeWithoutTurnstile(): void
    {
        $check = new HumanCheck(null, '', '');
        self::assertFalse($check->turnstileEnabled());
        $html = $check->fields('login');
        self::assertStringContainsString('name="' . HumanCheck::TRAP_FIELD . '"', $html);
        self::assertStringContainsString('tabindex="-1"', $html);
        self::assertStringContainsString('aria-hidden="true"', $html);
        self::assertStringNotContainsString('turnstile', $html, 'sem chave, sem script de fora');

        $_SESSION['humanCheckOpenedAt']['login'] = 1000.0;
        self::assertNotNull($check->verify([HumanCheck::TRAP_FIELD => 'https://spam.example'], 'login', null, 1010.0), 'robô preencheu a armadilha');
        self::assertNotNull($check->verify([HumanCheck::TRAP_FIELD => ['x']], 'login', null, 1010.0));
        self::assertNotNull($check->verify([], 'login', null, 1000.4), 'enviado em menos de 1,5 s');
        self::assertNull($check->verify([HumanCheck::TRAP_FIELD => ''], 'login', null, 1003.0));
        self::assertNull($check->verify([], 'forget', null, 1000.1), 'formulário sem hora marcada (outra aba) segue para os outros limites');
    }

    public function testTurnstileIsVerifiedOnTheServer(): void
    {
        $calls = [];
        $answer = ['success' => true];
        $post = static function (string $url, array $payload) use (&$calls, &$answer): ?array {
            $calls[] = [$url, $payload];
            return $answer;
        };
        $check = new HumanCheck($post, 'site-key-"x', 'secret-1');
        self::assertTrue($check->turnstileEnabled());
        $html = $check->fields('proposal');
        self::assertStringContainsString('data-sitekey="site-key-&quot;x"', $html, 'chave escapada');
        self::assertStringContainsString('https://challenges.cloudflare.com/turnstile/v0/api.js', $html);
        self::assertStringContainsString('data-action="proposal"', $html);

        $_SESSION['humanCheckOpenedAt']['proposal'] = 1000.0;
        self::assertNotNull($check->verify([], 'proposal', '203.0.113.5', 1010.0), 'sem a resposta do desafio');
        self::assertSame([], $calls, 'nem chama a Cloudflare');
        self::assertNull($check->verify([HumanCheck::TOKEN_FIELD => 'tok'], 'proposal', '203.0.113.5', 1010.0));
        self::assertSame('https://challenges.cloudflare.com/turnstile/v0/siteverify', $calls[0][0]);
        self::assertSame(['secret' => 'secret-1', 'response' => 'tok', 'remoteip' => '203.0.113.5'], $calls[0][1]);
        $answer = ['success' => false, 'error-codes' => ['invalid-input-response']];
        self::assertNotNull($check->verify([HumanCheck::TOKEN_FIELD => 'tok'], 'proposal', null, 1010.0));
        $answer = null;
        self::assertNull($check->verify([HumanCheck::TOKEN_FIELD => 'tok'], 'proposal', null, 1010.0), 'Cloudflare fora do ar não tranca ninguém');
    }

    public function testFormNameIsSafeForHtmlAndSession(): void
    {
        self::assertSame('login', HumanCheck::formName('Login'));
        self::assertSame('scriptalert1script', HumanCheck::formName('<script>alert(1)</script>'));
        self::assertSame('form', HumanCheck::formName('"><'));
    }

    public function testPublicFormsAndControllersUseTheCheck(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['container/cms/studio/v1/components/login/login.php' => 'login', 'container/cms/studio/v1/components/login/forget.php' => 'forget',
            'container/web/default/v1/pages/login/forget.php' => 'forget', 'container/app/connect/v1/pages/login.php' => 'login',
            'container/web/default/v1/pages/sales.php' => 'proposal', 'container/web/support/v1/pages/home.php' => 'support',
            'container/web/support/v1/pages/widget.php' => 'widget'] as $view => $form) {
            self::assertStringContainsString("human_check_fields('{$form}')", (string)file_get_contents($root . '/' . $view), $view);
        }
        foreach (['source/Controllers/Erp/Connect/Login.php' => "'login'", 'source/Controllers/Studio/Studio.php' => '"login"',
            'source/Controllers/App/Resident/AppLogin.php' => "'login'", 'source/Controllers/Web/Connect/Web.php' => "'proposal'",
            'source/Controllers/Web/Support/Support.php' => "'widget'"] as $controller => $form) {
            self::assertStringContainsString('human_check($data, ' . $form . ')', (string)file_get_contents($root . '/' . $controller), $controller);
        }
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Support\HostingWatchdog;
use Source\Support\PasswordPolicy;

final class PasswordPolicyTest extends TestCase
{
    public function testAcceptsPasswordInsideConfiguredLength(): void
    {
        self::assertTrue(is_passwd('Senha@123'));
    }

    public function testRejectsPasswordOutsideConfiguredLength(): void
    {
        self::assertFalse(is_passwd('curta'));
        self::assertFalse(is_passwd(str_repeat('a', CONF_PASSWD_MAX_LEN + 1)));
    }

    public function testHashCanBeVerifiedAndDoesNotExposePlainText(): void
    {
        $hash = passwd('Senha@123');
        self::assertNotSame('Senha@123', $hash);
        self::assertTrue(passwd_verify('Senha@123', $hash));
        self::assertFalse(passwd_verify('SenhaErrada', $hash));
        self::assertFalse(passwd_rehash($hash));
    }

    // ADR 0799: senha nova fora das listas de vazamento e aviso de ataque de senhas em massa.
    public function testCommonPasswordsAreRefusedOffline(): void
    {
        $policy = new PasswordPolicy(null, false);
        foreach (['12345678', 'Senha123', ' connect123 ', 'aaaaaaaa', 'Flamengo'] as $weak) {
            self::assertSame(PasswordPolicy::BREACHED_MESSAGE, $policy->problem($weak), $weak);
        }
        self::assertNull($policy->problem('Lago-Azul-da-Pampulha-48'));
        self::assertNull($policy->problem(password_hash('12345678', PASSWORD_DEFAULT)), 'hash já gravado não é conferido de novo');
        self::assertSame(0, $policy->breachCount('qualquer'), 'na linha de comando não consulta a internet');
    }

    public function testHaveIBeenPwnedSendsOnlyTheFirstFiveCharactersOfTheHash(): void
    {
        $asked = [];
        $sha1 = strtoupper(sha1('Pampulha@1957'));
        $policy = new PasswordPolicy(static function (string $prefix) use (&$asked, $sha1): string {
            $asked[] = $prefix;
            return "0018A45C4D1DEF81644B54AB7F969B88D65:1\r\n" . substr($sha1, 5) . ":42\r\nFFFFF00000000000000000000000000000:0";
        });
        self::assertSame(PasswordPolicy::BREACHED_MESSAGE, $policy->problem('Pampulha@1957'));
        self::assertSame([substr($sha1, 0, 5)], $asked, 'só o prefixo de 5 caracteres sai do servidor');
        self::assertSame(42, $policy->breachCount('Pampulha@1957'));

        $offline = new PasswordPolicy(static fn (string $prefix): ?string => null);
        self::assertNull($offline->problem('Pampulha@1957'), 'serviço fora do ar não tranca a pessoa');
    }

    public function testUserModelAndResetsUseThePolicy(): void
    {
        $root = dirname(__DIR__, 3);
        self::assertStringContainsString('PasswordPolicy())->problem(', (string)file_get_contents($root . '/source/Models/User.php'));
        self::assertSame(2, substr_count((string)file_get_contents($root . '/source/Models/Auth.php'), 'PasswordPolicy())->problem('), 'as duas formas de redefinir a senha');
    }

    public function testWatchdogWarnsAboutCredentialStuffing(): void
    {
        self::assertSame([], HostingWatchdog::loginAttackProblems(HostingWatchdog::LOGIN_ATTACK_PER_HOUR - 1));
        $problem = HostingWatchdog::loginAttackProblems(250);
        self::assertArrayHasKey('login-attack', $problem);
        self::assertStringContainsString('250 tentativas', $problem['login-attack']);
        self::assertStringContainsString('auth_throttle_events', (string)file_get_contents(dirname(__DIR__, 3) . '/tools/hosting/watchdog.php'));
    }
}

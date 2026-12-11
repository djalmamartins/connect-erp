<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\PasswordResetService;

final class AuthTest extends TestCase
{
    public function testLoginCreatesAuthenticatedSessionAndLog(): void
    {
        $userId = $this->createUser(['email' => 'login@test.local', 'level' => 5]);

        self::assertTrue((new Auth())->login('login@test.local', 'Senha@123', false, 5));
        self::assertSame($userId, (int)($_SESSION['authUser'] ?? 0));
        self::assertSame($userId, (int)Auth::user()?->id);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM app_log WHERE event_type='user_activity'")->fetchColumn());
    }

    public function testInvalidPasswordDoesNotAuthenticate(): void
    {
        $this->createUser(['email' => 'invalid@test.local']);

        self::assertFalse((new Auth())->login('invalid@test.local', 'Senha@999'));
        self::assertArrayNotHasKey('authUser', $_SESSION);
    }

    public function testRequiredLevelIsEnforced(): void
    {
        $this->createUser(['email' => 'basic@test.local', 'level' => 1]);

        self::assertFalse((new Auth())->login('basic@test.local', 'Senha@123', false, 5));
        self::assertArrayNotHasKey('authUser', $_SESSION);
    }

    public function testLogoutRemovesAuthentication(): void
    {
        $_SESSION['authUser'] = 123;
        $_SESSION['authCondo'] = 456;

        Auth::logout();

        self::assertArrayNotHasKey('authUser', $_SESSION);
        self::assertArrayNotHasKey('authCondo', $_SESSION);
    }

    public function testPasswordResetRequiresValidCodeAndMatchingPasswords(): void
    {
        $userId = $this->createUser([
            'email' => 'recovery@test.local',
            'document' => '52998224725'
        ]);
        $this->pdo->prepare('UPDATE users SET forget=? WHERE id=?')->execute(['codigo-seguro', $userId]);
        $auth = new Auth();

        self::assertFalse($auth->reset('recovery@test.local', 'codigo-invalido', 'Nova@123', 'Nova@123'));
        self::assertFalse($auth->reset('recovery@test.local', 'codigo-seguro', 'Nova@123', 'Diferente@123'));
        self::assertTrue($auth->reset('recovery@test.local', 'codigo-seguro', 'Nova@123', 'Nova@123'));

        $user = $this->pdo->query("SELECT password,forget FROM users WHERE id={$userId}")->fetch();
        self::assertTrue(passwd_verify('Nova@123', $user->password));
        self::assertEmpty($user->forget);
    }

    /** ADR 0648: senha com & ou aspas gravada pela troca antiga (HTML-encoded) entra e é regravada. */
    public function testPasswordSavedHtmlEncodedStillWorksAndIsRehashed(): void
    {
        $userId = $this->createUser(['email' => 'legacy@test.local']);
        $raw = 'Nova&Senha"1';
        $this->pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([passwd(htmlspecialchars($raw, ENT_QUOTES)), $userId]);

        self::assertTrue((new Auth())->login('legacy@test.local', $raw));
        $hash = (string)$this->pdo->query("SELECT password FROM users WHERE id={$userId}")->fetchColumn();
        self::assertTrue(passwd_verify($raw, $hash), 'regravada com a senha digitada');
        Auth::logout();
        self::assertFalse((new Auth())->login('legacy@test.local', 'Nova&amp;Senha&quot;1'), 'a forma codificada não vale como senha');
    }

    public function testFormSanitizerKeepsThePassword(): void
    {
        $clean = sanitize_keep_password(['email' => '<b>a@b.com</b>', 'password' => 'x&y<z>"1', 'password_re' => 'x&y<z>"1']);
        self::assertSame('x&y<z>"1', $clean['password']);
        self::assertSame('x&y<z>"1', $clean['password_re']);
        self::assertStringNotContainsString('<b>', $clean['email']);
    }

    /** ADR 0824: conta inativa não entra, nem com a senha certa, e a mensagem diz o motivo. */
    public function testInactiveAccountCannotLogIn(): void
    {
        $this->createUser(['email' => 'inativa@test.local', 'level' => 5, 'status' => 'registered']);
        $auth = new Auth();

        self::assertFalse($auth->login('inativa@test.local', 'Senha@123', false, 5));
        self::assertArrayNotHasKey('authUser', $_SESSION);
        self::assertStringContainsString('inativa', (string)$auth->message()->getText());
        self::assertNull((new Auth())->attempt('inativa@test.local', 'Senha@123'), 'apps e Talk passam pelo attempt()');
    }

    /** ADR 0824: quem é inativado com a sessão aberta sai na próxima página. */
    public function testSessionOfDeactivatedAccountEnds(): void
    {
        $userId = $this->createUser(['email' => 'ativa@test.local', 'level' => 5]);
        self::assertTrue((new Auth())->login('ativa@test.local', 'Senha@123', false, 5));
        self::assertSame($userId, (int)Auth::user()?->id);

        $this->pdo->prepare("UPDATE users SET status = 'registered' WHERE id = ?")->execute([$userId]);
        self::assertNull(Auth::user());
        self::assertArrayNotHasKey('authUser', $_SESSION);
    }

    /** ADR 0824: criar a senha pelo link de boas-vindas ativa a conta; aí ela entra. */
    public function testWelcomeLinkActivatesAccountWhenPasswordIsCreated(): void
    {
        $this->createUser(); // o id 1 é sempre ativo (User::save)
        $userId = $this->createUser(['email' => 'jordana@test.local', 'level' => 2, 'status' => 'registered']);
        $token = (new PasswordResetService($this->pdo))->issue($userId, null, null, 72 * 3600, true);

        self::assertTrue((new Auth())->resetWithToken($token, 'Criada@2026x', 'Criada@2026x'));
        self::assertSame('confirmed', (string)(new User())->findById($userId)->status);
        self::assertTrue((new Auth())->login('jordana@test.local', 'Criada@2026x', false, 2));
    }

    /** ADR 0824: o "Esqueci a senha" troca a senha mas não reativa quem foi inativado. */
    public function testForgotPasswordLinkDoesNotActivateAccount(): void
    {
        $this->createUser(); // o id 1 é sempre ativo (User::save), então a conta do teste fica com outro id
        $userId = $this->createUser(['email' => 'desligada@test.local', 'status' => 'registered']);
        $token = (new PasswordResetService($this->pdo))->issue($userId);

        self::assertTrue((new Auth())->resetWithToken($token, 'Trocada@2026x', 'Trocada@2026x'));
        self::assertSame('registered', (string)(new User())->findById($userId)->status);
        self::assertFalse((new Auth())->login('desligada@test.local', 'Trocada@2026x'));
    }
}

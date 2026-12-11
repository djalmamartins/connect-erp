<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\Environments;
use Source\Services\Support\TicketError;
use Source\Services\Talk\TalkStaffLogin;
use Source\Services\Talk\TalkTokens;
use Source\Support\Access;

/**
 * Login único do Talk (ADR 0359): o código de /ambiente/talk vira o funcionário só com talk.access,
 * uma vez e só para o Talk; o Talk revalida o acesso pelo id.
 */
final class TalkStaffLoginTest extends TestCase
{
    private int $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('Atendimento por WhatsApp (Connect Talk)', 'talk.access', 'Atendimento')");
        $this->pdo->exec("INSERT INTO access_roles (name, slug, level) VALUES ('Atendente', 'attendant_talk', 10)");
        $this->role = (int)$this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO access_role_permissions (role_id, permission_id) SELECT {$this->role}, id FROM access_permissions WHERE slug = 'talk.access'");
        Access::clear();
    }

    protected function tearDown(): void
    {
        Access::clear();
        $_SESSION = [];
        parent::tearDown();
    }

    private function staff(bool $withRole, ?string $override = null, int $level = 1): User
    {
        $id = $this->createUser(['level' => $level, 'first_name' => 'Ana', 'last_name' => 'Atendente', 'email' => 'Ana' . bin2hex(random_bytes(3)) . '@Connect.test']);
        $role = $withRole ? $this->role : (int)$this->pdo->query("INSERT INTO access_roles (name, slug, level) VALUES ('Sem Talk', 'no_talk_" . $id . "', 10) RETURNING id")->fetchColumn();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
        if ($override !== null) {
            $this->pdo->prepare("INSERT INTO access_user_overrides (user_id, permission_id, effect) SELECT ?, id, ? FROM access_permissions WHERE slug = 'talk.access'")->execute([$id, $override]);
        }
        Access::clear();
        return (new User())->findById($id);
    }

    private function code(User $user, string $key = 'talk'): string
    {
        return (new Environments($this->pdo))->issue($user, $key);
    }

    public function testCodeBecomesTheEmployeeOnlyOnce(): void
    {
        $user = $this->staff(true);
        $code = $this->code($user);
        $login = new TalkStaffLogin(new Environments($this->pdo));
        $who = $login->exchange($code);
        self::assertSame((int)$user->id, $who['id']);
        self::assertSame('Ana Atendente', $who['name']);
        self::assertSame(mb_strtolower((string)$user->email), $who['email'], 'E-mail em minúsculas para o Talk achar o perfil.');
        $this->expectException(TicketError::class);
        $login->exchange($code);
    }

    public function testDeveloperEntersAsAdminAndAttendantDoesNot(): void
    {
        $attendant = $this->staff(true);
        $dev = $this->createUser(['level' => 1, 'first_name' => 'Djalma', 'last_name' => 'Dev', 'email' => 'dev' . bin2hex(random_bytes(3)) . '@connect.test']);
        $role = (int)$this->pdo->query("SELECT id FROM access_roles WHERE slug = 'developer'")->fetchColumn()
            ?: (int)$this->pdo->query("INSERT INTO access_roles (name, slug, level) VALUES ('Desenvolvedor', 'developer', 100) RETURNING id")->fetchColumn();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$dev, $role]);
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('ERP', 'erp.access', 'ERP'), ('Studio', 'studio.access', 'Studio')");
        Access::clear();
        $login = new TalkStaffLogin(new Environments($this->pdo));
        $who = $login->exchange($this->code((new User())->findById($dev)));
        self::assertTrue($who['admin'], 'Desenvolvedor entra como supervisor, sem precisar liberar talk.access.');
        $keys = array_column($who['environments'], 'key');
        self::assertContains('talk', $keys);
        self::assertContains('erp', $keys, 'Desenvolvedor vê todos os ambientes no alternador do Talk.');
        self::assertArrayHasKey('photo', $who, 'Foto do perfil (ou null) para o Talk.');
        $att = $login->exchange($this->code($attendant));
        self::assertFalse($att['admin']);
        self::assertNotContains('studio', array_column($att['environments'], 'key'), 'Sem studio.access, o Studio não aparece.');
    }

    public function testRejectsWithoutTalkAccessOrWrongEnvironment(): void
    {
        $login = new TalkStaffLogin(new Environments($this->pdo));
        $cases = [
            'sem permissão no papel' => $this->code($this->staff(false)),
            'negado no cadastro do usuário' => $this->code($this->staff(true, 'deny')),
            'sem papel, nível alto (talk. é estrito)' => $this->code($this->noRole()),
            'código de outro ambiente' => $this->code($this->staff(true), 'erp'),
            'código malformado' => 'abc',
        ];
        foreach ($cases as $case => $code) {
            try {
                $login->exchange($code);
                self::fail('Deveria recusar: ' . $case);
            } catch (TicketError $error) {
                self::assertSame(404, $error->status(), $case);
            }
        }
        // Liberado por usuário, mesmo com papel sem a permissão.
        self::assertNotEmpty($login->exchange($this->code($this->staff(false, 'allow'))));
    }

    public function testStatusFollowsThePermission(): void
    {
        $user = $this->staff(true);
        $login = new TalkStaffLogin(new Environments($this->pdo));
        self::assertTrue($login->status((int)$user->id)['active']);
        $this->pdo->prepare("INSERT INTO access_user_overrides (user_id, permission_id, effect) SELECT ?, id, 'deny' FROM access_permissions WHERE slug = 'talk.access'")->execute([(int)$user->id]);
        Access::clear();
        self::assertFalse($login->status((int)$user->id)['active'], 'Tirou o acesso no ERP: o Talk encerra a sessão.');
        $this->pdo->prepare("UPDATE users SET status = 'trash' WHERE id = ?")->execute([(int)$user->id]);
        Access::clear();
        self::assertFalse($login->status((int)$user->id)['active']);
    }

    public function testScopeAndRoutes(): void
    {
        self::assertArrayHasKey('staff.login', TalkTokens::SCOPES);
        self::assertNotContains('staff.login', TalkTokens::LEGACY_SCOPES, 'Token antigo não ganha login sem o Djalma marcar o escopo.');
        $index = (string)file_get_contents(dirname(__DIR__, 3) . '/index.php');
        self::assertStringContainsString('$route->post("/talk/staff/login", "Talk:staffLogin", null, \\Source\\Support\\Middleware\\TalkApiAuthenticated::class);', $index);
        self::assertStringContainsString('$route->get("/talk/staff/{id}", "Talk:staffStatus", null, \\Source\\Support\\Middleware\\TalkApiAuthenticated::class);', $index);
        self::assertStringContainsString('$route->post("/talk/staff/password-login", "Talk:staffPasswordLogin", null, \\Source\\Support\\Middleware\\TalkApiAuthenticated::class);', $index);
        self::assertStringContainsString('$route->post("/talk/staff/handoff", "Talk:staffHandoff", null, \\Source\\Support\\Middleware\\TalkApiAuthenticated::class);', $index);
    }

    public function testReturnAfterLoginIsOnlyTheTalkSwitch(): void
    {
        Environments::rememberReturn('erp');
        self::assertNull(Environments::takeReturn(), 'Só o Talk guarda a volta.');
        Environments::rememberReturn('talk');
        self::assertSame('/ambiente/talk', Environments::takeReturn());
        self::assertNull(Environments::takeReturn(), 'Uma vez só.');
    }

    public function testTalkSwitchWithoutSessionGoesToErpLoginAndRemembersTheWayBack(): void
    {
        \Source\Models\Auth::actingAs(null);
        try {
            (new \Source\Controllers\Environments\Handoff())->go(['environment' => 'talk']);
            self::fail('Deveria redirecionar.');
        } catch (\Source\Support\RedirectIntercepted $redirect) {
            self::assertStringEndsWith('/login', $redirect->location, 'Sem sessão: login do ERP, não o Talk (que não tem login próprio).');
        }
        self::assertSame('/ambiente/talk', Environments::takeReturn());
    }

    public function testTalkUrlPointsTheSwitchToThePi(): void
    {
        self::assertSame(['scheme' => 'https', 'host' => 'talk.connect.com.br'], Environments::talkOrigin('https://talk.connect.com.br/'));
        self::assertSame(['scheme' => 'http', 'host' => '10.0.0.96:8080'], Environments::talkOrigin('http://10.0.0.96:8080'));
        foreach (['', 'ftp://talk.x', 'https://u:p@talk.x', 'https://talk.x/caminho', 'https://talk.x/?a=1', 'javascript:alert(1)'] as $bad) {
            self::assertNull(Environments::talkOrigin($bad), $bad);
        }
    }

    public function testStaffListHasOnlyWhoCanEnterTheTalk(): void
    {
        $ana = $this->staff(true);
        $this->staff(false);
        $this->staff(true, 'deny');
        $bia = $this->staff(false, 'allow');
        $gone = $this->staff(true);
        $this->pdo->prepare("UPDATE users SET status = 'trash' WHERE id = ?")->execute([(int)$gone->id]);
        Access::clear();
        $ids = array_column((new TalkStaffLogin())->staff($this->pdo), 'id');
        sort($ids);
        self::assertSame([(int)$ana->id, (int)$bia->id], $ids);
        $index = (string)file_get_contents(dirname(__DIR__, 3) . '/index.php');
        self::assertStringContainsString('$route->get("/talk/staff", "Talk:staffList", null, \\Source\\Support\\Middleware\\TalkApiAuthenticated::class);', $index);
    }

    public function testTalkAddressSettingAcceptsOnlyAnOrigin(): void
    {
        self::assertSame('https://talk.connect.com.br', \Source\Services\Erp\ErpSettings::normalize('talk.url', ' https://Talk.Connect.com.br/ '));
        self::assertSame('', \Source\Services\Erp\ErpSettings::normalize('talk.url', ''));
        // ADR 0822: colado do navegador, sem https:// ou com caminho, guarda só a origem.
        self::assertSame('https://talk.connect.com.br', \Source\Services\Erp\ErpSettings::normalize('talk.url', 'talk.connect.com.br'));
        self::assertSame('https://talk.connect.com.br', \Source\Services\Erp\ErpSettings::normalize('talk.url', 'https://talk.connect.com.br/login?x=1#a'));
        self::assertSame('http://10.0.0.5:8080', \Source\Services\Erp\ErpSettings::normalize('talk.url', 'http://10.0.0.5:8080/'));
        foreach (['ftp://x.y', 'https://u:p@x.y', 'javascript:alert(1)', 'https://', 'talk connect'] as $bad) {
            try {
                \Source\Services\Erp\ErpSettings::normalize('talk.url', $bad);
                self::fail($bad);
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testSwitchFromTheTalkNeedsTheSessionKeyOfTheLogin(): void
    {
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('ERP', 'erp.access', 'ERP'), ('Studio', 'studio.access', 'Studio')");
        $this->pdo->exec("INSERT INTO access_role_permissions (role_id, permission_id) SELECT {$this->role}, id FROM access_permissions WHERE slug = 'erp.access'");
        $user = $this->staff(true);
        $login = new TalkStaffLogin(new Environments($this->pdo));
        $who = $login->exchange($this->code($user));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string)$who['session_key']);

        $url = $login->handoff($who['session_key'], 'erp', 'https://erp.connect.lab/', $this->pdo)['url'];
        self::assertMatchesRegularExpression('#^https://erp\.connect\.lab/ambiente/entrar/erp/([a-f0-9]{64})$#', $url, 'Mesmo código de uso único do alternador do ERP.');
        preg_match('#/([a-f0-9]{64})$#', $url, $m);
        self::assertSame((int)$user->id, (new Environments($this->pdo))->consume($m[1], 'erp'));

        $cases = [
            'sem chave' => ['', 'erp', 'https://erp.connect.lab'],
            'chave errada' => [str_repeat('a', 64), 'erp', 'https://erp.connect.lab'],
            'sem permissão do Studio' => [$who['session_key'], 'studio', 'https://erp.connect.lab'],
            'o próprio Talk' => [$who['session_key'], 'talk', 'https://erp.connect.lab'],
            'endereço interno' => [$who['session_key'], 'erp', 'http://host.docker.internal:8088'],
            'endereço com caminho' => [$who['session_key'], 'erp', 'https://erp.connect.lab/x'],
        ];
        foreach ($cases as $case => [$key, $env, $web]) {
            try {
                $login->handoff($key, $env, $web, $this->pdo);
                self::fail('Deveria recusar: ' . $case);
            } catch (TicketError $error) {
                self::assertSame(404, $error->status(), $case);
            }
        }
        $this->pdo->prepare('UPDATE talk_staff_sessions SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE user_id = ?')->execute([(int)$user->id]);
        $this->expectException(TicketError::class);
        $login->handoff($who['session_key'], 'erp', 'https://erp.connect.lab', $this->pdo);
    }

    public function testPasswordLoginOnTheTalkScreenFollowsTheErpRules(): void
    {
        $user = $this->staff(true);
        $email = (string)$user->email;
        $throttle = new \Source\Services\LoginThrottle($this->pdo);
        $twoFactor = new \Source\Services\TwoFactorService($this->pdo);
        $login = new TalkStaffLogin(new Environments($this->pdo));
        $who = $login->passwordLogin($email, 'Senha@123', null, '10.0.0.5', $twoFactor, $throttle);
        self::assertSame((int)$user->id, $who['id']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string)$who['session_key']);

        foreach (['senha errada' => [$email, 'Errada@123'], 'sem talk.access' => [(string)$this->staff(false)->email, 'Senha@123'], 'não existe' => ['ninguem@connect.test', 'Senha@123']] as $case => [$l, $p]) {
            try {
                $login->passwordLogin($l, $p, null, '10.0.0.6', $twoFactor, $throttle);
                self::fail($case);
            } catch (TicketError $error) {
                self::assertSame(401, $error->status(), $case);
                self::assertSame('E-mail ou senha inválidos, ou sem acesso ao Talk.', $error->getMessage(), 'Mensagem genérica: ' . $case);
            }
        }

        // 2FA ativo: sem código, 428; código certo entra
        $totp = new \Source\Support\Totp();
        $secret = $twoFactor->beginSetup((int)$user->id);
        self::assertIsArray($twoFactor->confirm((int)$user->id, $totp->code($secret, $totp->step())));
        try {
            $login->passwordLogin($email, 'Senha@123', null, '10.0.0.5', $twoFactor, $throttle);
            self::fail('Sem código do 2FA.');
        } catch (TicketError $error) {
            self::assertSame(428, $error->status());
        }
        self::assertSame((int)$user->id, $login->passwordLogin($email, 'Senha@123', $totp->code($secret, $totp->step() + 1), '10.0.0.5', $twoFactor, $throttle)['id']);

        // limite de tentativas do login do ERP
        $this->expectException(TicketError::class);
        for ($i = 0; $i < 30; $i++) {
            try {
                $login->passwordLogin($email, 'Errada@123', null, '10.0.0.7', $twoFactor, $throttle);
            } catch (TicketError $error) {
                if ($error->status() === 429) {
                    throw $error;
                }
            }
        }
    }

    private function noRole(): User
    {
        $id = $this->createUser(['level' => 10]);
        Access::clear();
        return (new User())->findById($id);
    }
}

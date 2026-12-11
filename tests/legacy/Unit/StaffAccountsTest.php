<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\ErpAccess;
use Source\Services\Erp\Registry\RegistryForbidden;
use Source\Services\Erp\StaffAccounts;
use Source\Support\StudioAccess;

/** ADR 0691: contas da equipe, SAC, Talk e partes do Studio geridos pelo ERP, pessoa a pessoa. */
final class StaffAccountsTest extends TestCase
{
    private PDO $pdo;
    /** @var list<array{int, string}> */
    private array $links = [];

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        foreach ([
            'CREATE TABLE access_roles (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, level INTEGER, description TEXT)',
            'CREATE TABLE access_user_roles (user_id INTEGER PRIMARY KEY, role_id INTEGER, assigned_by INTEGER)',
            'CREATE TABLE access_permissions (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, group_name TEXT, description TEXT)',
            'CREATE TABLE access_role_permissions (role_id INTEGER, permission_id INTEGER, PRIMARY KEY (role_id, permission_id))',
            'CREATE TABLE access_user_overrides (user_id INTEGER, permission_id INTEGER, effect TEXT, assigned_by INTEGER, PRIMARY KEY (user_id, permission_id))',
            "CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, first_name TEXT, last_name TEXT, email TEXT, document TEXT DEFAULT '', password TEXT DEFAULT '',
                level INTEGER DEFAULT 1, status TEXT DEFAULT 'confirmed', privacy TEXT, phone_cell TEXT)",
            "CREATE TABLE condominiums (id INTEGER PRIMARY KEY, name TEXT, status TEXT DEFAULT 'active')",
            'CREATE TABLE user_condominium_access (user_id INTEGER, condominium_id INTEGER, granted_by INTEGER, PRIMARY KEY (user_id, condominium_id))',
            'CREATE TABLE user_session_revocations (user_id INTEGER PRIMARY KEY, revoked_at INTEGER)',
        ] as $sql) {
            $this->pdo->exec($sql);
        }
        $this->pdo->exec("INSERT INTO access_roles (id, name, slug, level, description) VALUES (1, 'Desenvolvedor', 'developer', 100, ''),
            (2, 'Administrador global', 'super_admin', 90, 'Tudo'), (3, 'Gerente', 'manager', 50, 'Operação'), (4, 'Financeiro', 'financial', 40, 'Dinheiro'),
            (5, 'Operador', 'operator', 30, 'Rotina'), (6, 'Atendente', 'attendant', 20, 'SAC'), (7, 'Morador', 'user', 10, ''),
            (8, 'Auxiliar administrativo', 'admin_assistant', 45, 'Financeiro e Operador')");
        $slugs = ['erp.access', 'erp.condominiums.all', 'erp.users.view', 'erp.users.manage', 'support.manage', 'talk.access', 'studio.access',
            'dashboard.view', 'pages.manage', 'articles.manage', 'media.manage', 'settings.manage', 'app.access'];
        $insert = $this->pdo->prepare("INSERT INTO access_permissions (id, name, slug, group_name) VALUES (?, ?, ?, 'T')");
        foreach ($slugs as $i => $slug) {
            $insert->execute([$i + 1, $slug, $slug]);
        }
        // Administrador global: tudo. Gerente: ERP, SAC e Talk (sem Studio, ADR 0691). Atendente: ERP, SAC e Talk.
        $this->pdo->exec('INSERT INTO access_role_permissions (role_id, permission_id) SELECT 2, id FROM access_permissions');
        $this->pdo->exec("INSERT INTO access_role_permissions (role_id, permission_id) SELECT r, id FROM access_permissions, (SELECT 3 AS r UNION SELECT 6)
            WHERE slug IN ('erp.access','support.manage','talk.access')");
        $this->pdo->exec("INSERT INTO users (id, first_name, last_name, email) VALUES (1, 'Dev', 'X', 'dev@x.test'), (2, 'Djalma', 'Admin', 'adm@x.test'),
            (3, 'Gina', 'Gerente', 'gina@x.test'), (4, 'Ana', 'Atendente', 'ana@x.test'), (5, 'Outro', 'Admin', 'outro@x.test')");
        $this->pdo->exec('INSERT INTO access_user_roles (user_id, role_id) VALUES (1,1),(2,2),(3,3),(4,6),(5,2)');
        $this->pdo->exec("INSERT INTO condominiums (id, name) VALUES (1, 'Aurora'), (2, 'Bosque'), (3, 'Cedro')");
        $this->pdo->exec('INSERT INTO user_condominium_access (user_id, condominium_id) VALUES (3,1),(4,1),(4,3)');
    }

    public function testPureRules(): void
    {
        self::assertTrue(StaffAccounts::validCpf('52998224725'));
        self::assertFalse(StaffAccounts::validCpf('52998224724'));
        self::assertFalse(StaffAccounts::validCpf('11111111111'));
        self::assertSame(['first_name' => 'Ana', 'last_name' => 'Souza', 'email' => 'ana@x.test', 'document' => '52998224725', 'phone_cell' => '11987654321', 'phone_cell_whatsapp' => 0],
            StaffAccounts::profile(['first_name' => ' Ana ', 'last_name' => 'Souza', 'email' => 'ANA@x.test', 'document' => '529.982.247-25', 'phone_cell' => '(11) 98765-4321']));
        foreach ([['first_name' => '', 'last_name' => 'X', 'email' => 'a@x.test'], ['first_name' => 'A', 'last_name' => 'X', 'email' => 'nao-e-email'],
            ['first_name' => 'A', 'last_name' => 'X', 'email' => 'a@x.test', 'document' => '123'], ['first_name' => 'A', 'last_name' => 'X', 'email' => 'a@x.test'],
            ['first_name' => 'A', 'last_name' => 'X', 'email' => 'a@x.test', 'document' => '52998224725', 'phone_cell' => '9']] as $bad) {
            try {
                StaffAccounts::profile($bad);
                self::fail('Aceitou: ' . json_encode($bad));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertSame([10, 2, 2, 2, 1], [StaffAccounts::legacyLevel('super_admin'), StaffAccounts::legacyLevel('manager'), StaffAccounts::legacyLevel('admin_assistant'), StaffAccounts::legacyLevel('attendant'), StaffAccounts::legacyLevel('user')]);
        self::assertTrue(StaffAccounts::isStudioPart('pages.manage'));
        self::assertFalse(StaffAccounts::isStudioPart('studio.access'));
        self::assertFalse(StaffAccounts::isStudioPart('talk.access'));
        self::assertTrue(StaffAccounts::delegable('app.access'));
        self::assertFalse(StaffAccounts::delegable('logs.view'), 'O Log técnico não se libera pela tela.');
        self::assertFalse(StaffAccounts::delegable('security.2fa.manage'));
    }

    public function testStudioAndHelpDeskEntrance(): void
    {
        $can = static fn (array $perms): \Closure => static fn (string $p): bool => in_array($p, $perms, true);
        self::assertTrue(StudioAccess::canEnter($can(['support.manage']), true), 'O SAC abre só com support.manage.');
        self::assertFalse(StudioAccess::canEnter($can(['support.manage']), false), 'O Studio não abre só com o SAC.');
        self::assertTrue(StudioAccess::canEnter($can(['support.manage']), false, true), 'O sininho e a busca valem para o SAC.');
        self::assertFalse(StudioAccess::canEnter($can(['studio.access']), true), 'O Studio não abre o SAC.');
        self::assertSame('/studio/pages', StudioAccess::home($can(['studio.access', 'pages.manage', 'media.manage'])), 'Só Conteúdo cai em Páginas.');
        self::assertSame('/studio/dash', StudioAccess::home($can(['studio.access', 'dashboard.view', 'pages.manage'])));
        self::assertSame('/helpdesk/tickets', StudioAccess::home($can(['support.manage', 'pages.manage'])), 'Parte sem a entrada no Studio não abre.');
        self::assertNull(StudioAccess::home($can(['erp.access'])));

        $studio = (string)file_get_contents(dirname(__DIR__, 3) . '/source/Controllers/Studio/Studio.php');
        self::assertStringContainsString('StudioAccess::canEnter(\Source\Support\StudioAccess::checker($user), $this->isHelpDeskRequest(), $shared)', $studio);
        self::assertStringNotContainsString('!AccessControl::can("studio.access", $user)', $studio, 'O guard não volta a exigir o Studio no SAC.');
    }

    public function testCreateAccountWithRoleCondominiumsAndPasswordLink(): void
    {
        $service = $this->service();
        $admin = $this->user(2);
        self::assertSame(['manager', 'admin_assistant', 'financial', 'operator', 'attendant'], array_column($service->roles($admin), 'slug'), 'Admin global não cria outro Admin global.');
        self::assertSame('super_admin', $service->roles($this->user(1))[0]['slug'], 'O desenvolvedor dá todos.');

        $created = $service->create($admin, ['first_name' => 'Carla', 'last_name' => 'Nova', 'email' => 'Carla@X.test', 'document' => '12345678909', 'role' => 'attendant', 'condominium_ids' => ['2', 1]]);
        $id = $created['user_id'];
        self::assertSame(['attendant', [1, 2], true], [$created['role'], $created['condominiums'], $created['link_sent']]);
        self::assertSame([[$id, 'carla@x.test']], $this->links, 'O link de criar senha vai para a pessoa.');
        $row = $this->pdo->query("SELECT level, status, password FROM users WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);
        self::assertSame([2, 'registered'], [(int)$row['level'], $row['status']], 'Nasce inativa; fica ativa ao criar a senha pelo link (ADR 0824).');
        self::assertNotSame('', $row['password'], 'Senha aleatória até a pessoa criar a dela.');
        self::assertTrue(password_get_info($row['password'])['algo'] !== null);

        foreach ([
            [['first_name' => 'X', 'last_name' => 'Y', 'email' => 'carla@x.test', 'document' => '98765432100', 'role' => 'attendant', 'condominium_ids' => [1]], InvalidArgumentException::class],
            [['first_name' => 'X', 'last_name' => 'Y', 'email' => 'z@x.test', 'document' => '98765432100', 'role' => 'attendant', 'condominium_ids' => []], InvalidArgumentException::class],
            [['first_name' => 'X', 'last_name' => 'Y', 'email' => 'z@x.test', 'document' => '98765432100', 'role' => 'user', 'condominium_ids' => [1]], InvalidArgumentException::class],
            [['first_name' => 'X', 'last_name' => 'Y', 'email' => 'z@x.test', 'document' => '98765432100', 'role' => 'super_admin', 'condominium_ids' => []], RegistryForbidden::class],
        ] as [$input, $error]) {
            try {
                $service->create($admin, $input);
                self::fail('Criou: ' . json_encode($input));
            } catch (\Throwable $e) {
                self::assertInstanceOf($error, $e);
            }
        }
        $this->expectInvalid(fn () => $service->create($admin, ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'cpf@x.test', 'document' => '12345678909', 'role' => 'attendant', 'condominium_ids' => [1]]));
        // A gerente só vê o condomínio 1: não cria conta no 3 nem dá papel igual ao dela.
        $manager = $this->user(3);
        $this->expectScopeError(fn () => $service->create($manager, ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'w@x.test', 'document' => '98765432100', 'role' => 'attendant', 'condominium_ids' => [3]]));
        $this->expectForbidden(fn () => $service->create($manager, ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'w@x.test', 'document' => '98765432100', 'role' => 'manager', 'condominium_ids' => [1]]));

        $list = (new ErpAccess($this->pdo, new CondominiumScope($this->pdo)))->users($admin, null);
        self::assertContains($id, array_column($list['rows'], 'id'));
        self::assertContains(5, array_column($list['rows'], 'id'), 'Admin global vê também a equipe sem condomínio.');
        self::assertNotContains(5, array_column((new ErpAccess($this->pdo, new CondominiumScope($this->pdo)))->users($manager, null)['rows'], 'id'));
    }

    public function testFreshInstallWithoutCondominiumsListsAndCreatesStaff(): void
    {
        // Produção do zero (10/12/2026): nenhum condomínio ainda. A lista não pode vir vazia e o Admin global cria a equipe (ADR 0817).
        $this->pdo->exec('DELETE FROM user_condominium_access');
        $this->pdo->exec('DELETE FROM condominiums');
        $service = $this->service();
        $admin = $this->user(2);
        $created = $service->create($admin, ['first_name' => 'Nina', 'last_name' => 'Nova', 'email' => 'nina@x.test', 'document' => '12345678909', 'role' => 'operator', 'condominium_ids' => []]);
        self::assertSame([], $created['condominiums']);
        $ids = array_column((new ErpAccess($this->pdo, new CondominiumScope($this->pdo)))->users($admin, null)['rows'], 'id');
        foreach ([2, 3, 4, 5, $created['user_id']] as $id) {
            self::assertContains($id, $ids, "Sem condomínio, a equipe {$id} some da lista.");
        }
        self::assertNotContains(1, $ids, 'Desenvolvedor não é equipe do ERP.');
        $this->expectScopeError(fn () => $service->create($this->user(3), ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'w@x.test', 'document' => '98765432100', 'role' => 'attendant', 'condominium_ids' => [1]]));
    }

    public function testGlobalAdminSeesDataOfProtectedAccount(): void
    {
        // 10/12/2026: conta de Admin global criada no Studio aparecia no ERP só com nome e e-mail (ADR 0818).
        $this->pdo->exec("UPDATE users SET document = '12345678909', phone_cell = '31971472258' WHERE id = 5");
        $detail = $this->service()->detail($this->user(2), 5);
        self::assertSame([false, true, 'Administrador global', '12345678909', '31971472258'],
            [$detail['manageable'], $detail['show_personal'], $detail['role_name'], $detail['document'], $detail['phone_cell']]);
        self::assertFalse($this->service()->detail($this->user(3), 4)['show_personal'], 'A gerente não tem acesso global.');
    }

    public function testGlobalAdminSendsWelcomeToAnotherGlobalAdmin(): void
    {
        // Pedido de 10/12/2026: "na equipe poderia ter enviar boas vindas", também para outro Admin global (ADR 0819).
        $service = $this->service();
        self::assertSame([true, 5], [$service->passwordLink($this->user(2), 5)['link_sent'], end($this->links)[0]]);
        $rows = array_column((new ErpAccess($this->pdo, new CondominiumScope($this->pdo)))->users($this->user(2), null)['rows'], null, 'id');
        self::assertSame([false, true, false], [$rows[5]['manageable'], $rows[5]['welcome'], $rows[2]['welcome']], 'Nunca para si mesmo.');
        self::assertTrue($service->detail($this->user(2), 5)['welcome']);
        $this->expectForbidden(fn () => $service->passwordLink($this->user(2), 2), 'Para si mesmo.');
        $this->expectForbidden(fn () => $service->passwordLink($this->user(2), 1), 'Desenvolvedor não é equipe.');
        $this->expectForbidden(fn () => $service->passwordLink($this->user(4), 3), 'Atendente não manda para a gerente.');
        self::assertFalse(ErpAccess::canWelcome(['slug' => 'manager', 'level' => 50], ['slug' => 'super_admin', 'level' => 90], false, false));
    }

    public function testUpdateProfileRoleAndCondominiums(): void
    {
        $service = $this->service();
        $admin = $this->user(2);
        $result = $service->update($admin, 4, ['first_name' => 'Ana', 'last_name' => 'Atendente', 'email' => 'ana@x.test', 'document' => '11144477735', 'role' => 'operator', 'phone_cell' => '11987654321']);
        self::assertTrue($result['changed']);
        self::assertSame('operator', $this->pdo->query('SELECT r.slug FROM access_user_roles ur JOIN access_roles r ON r.id = ur.role_id WHERE ur.user_id = 4')->fetchColumn());
        self::assertFalse($service->update($admin, 4, ['first_name' => 'Ana', 'last_name' => 'Atendente', 'email' => 'ana@x.test', 'document' => '11144477735', 'role' => 'operator', 'phone_cell' => '11987654321'])['changed']);
        $this->expectInvalid(fn () => $service->update($admin, 4, ['first_name' => 'Ana', 'last_name' => 'A', 'email' => 'gina@x.test', 'document' => '11144477735', 'role' => 'operator']));
        $this->expectForbidden(fn () => $service->update($admin, 5, ['first_name' => 'O', 'last_name' => 'A', 'email' => 'outro@x.test', 'document' => '22233344405', 'role' => 'manager']), 'Outro Admin global é protegido.');
        $this->expectForbidden(fn () => $service->update($admin, 2, ['first_name' => 'D', 'last_name' => 'A', 'email' => 'adm@x.test', 'document' => '22233344405', 'role' => 'manager']), 'Nunca em si mesmo.');

        self::assertSame(['user_id' => 4, 'granted' => [2], 'revoked' => [3]], $service->setCondominiums($admin, 4, [1, 2]));
        // A gerente (condomínio 1) tira o 1 da atendente, mas não mexe no 2, que está fora do escopo dela.
        $this->pdo->exec('UPDATE access_user_roles SET role_id = 6 WHERE user_id = 4');
        self::assertSame(['user_id' => 4, 'granted' => [], 'revoked' => [1]], $service->setCondominiums($this->user(3), 4, []));
        self::assertSame([2], array_map('intval', $this->pdo->query('SELECT condominium_id FROM user_condominium_access WHERE user_id = 4')->fetchAll(PDO::FETCH_COLUMN)));
        $this->expectScopeError(fn () => $service->setCondominiums($this->user(3), 4, [1]), 'Saiu do escopo da gerente: 404.');
    }

    public function testAccessPerPersonStudioPartsBlockAndUnblock(): void
    {
        $service = $this->service();
        $admin = $this->user(2);
        $rows = array_column($service->detail($admin, 4)['access'], null, 'slug');
        self::assertSame([true, true, true, false, false], [$rows['erp.access']['effective'], $rows['support.manage']['effective'], $rows['talk.access']['effective'],
            $rows['studio.access']['effective'], $rows['pages.manage']['effective']], 'Atendente: ERP, SAC e Talk pelo papel; Studio fechado.');

        $result = $service->setAccess($admin, 4, 'pages.manage', 'allow');
        self::assertSame(['studio.access'], $result['also'], 'Liberar Páginas libera a entrada no Studio.');
        $rows = array_column($service->detail($admin, 4)['access'], null, 'slug');
        self::assertSame([true, true, false], [$rows['pages.manage']['effective'], $rows['studio.access']['effective'], $rows['settings.manage']['effective']]);
        self::assertSame([], $service->setAccess($admin, 4, 'articles.manage', 'allow')['also'], 'Já entrava no Studio.');
        $service->setAccess($admin, 4, 'talk.access', 'deny');
        self::assertFalse(array_column($service->detail($admin, 4)['access'], null, 'slug')['talk.access']['effective'], 'Bloquear vence o papel.');
        $this->expectInvalid(fn () => $service->setAccess($admin, 4, 'logs.view', 'allow'));
        $this->expectInvalid(fn () => $service->setAccess($admin, 4, 'pages.manage', 'talvez'));
        $this->expectForbidden(fn () => $service->setAccess($this->user(3), 4, 'pages.manage', 'allow'), 'A gerente não concede o Studio que não tem.');

        self::assertTrue($service->block($admin, 4)['blocked']);
        $detail = $service->detail($admin, 4);
        self::assertTrue($detail['blocked']);
        self::assertSame([false], array_values(array_unique(array_column(array_filter($detail['access'], static fn (array $r): bool => in_array($r['slug'], StaffAccounts::GATES, true)), 'effective'))));
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM user_session_revocations WHERE user_id = 4')->fetchColumn(), 'Sessões encerradas.');
        $service->unblock($admin, 4);
        $rows = array_column($service->detail($admin, 4)['access'], null, 'slug');
        self::assertFalse($service->detail($admin, 4)['blocked']);
        self::assertSame([true, true, true, true], [$rows['erp.access']['effective'], $rows['support.manage']['effective'], $rows['pages.manage']['effective'],
            $rows['studio.access']['effective']], 'Desbloquear volta ao papel e mantém as partes do Studio liberadas, com a entrada no Studio.');

        self::assertTrue($service->passwordLink($admin, 4)['link_sent']);
        $this->expectScopeError(fn () => $service->detail($this->user(3), 5));
    }

    private function service(): StaffAccounts
    {
        $can = function (string $permission, User $user): bool {
            $stmt = $this->pdo->prepare('SELECT r.slug, o.effect, EXISTS(SELECT 1 FROM access_role_permissions rp WHERE rp.role_id = r.id AND rp.permission_id = p.id) AS allowed
                FROM access_permissions p JOIN access_user_roles ur ON ur.user_id = :u JOIN access_roles r ON r.id = ur.role_id
                LEFT JOIN access_user_overrides o ON o.user_id = ur.user_id AND o.permission_id = p.id WHERE p.slug = :p');
            $stmt->execute(['u' => (int)$user->id, 'p' => $permission]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row !== false && ($row['slug'] === 'developer' || ErpAccess::effective(true, (bool)$row['allowed'], $row['effect']));
        };
        return new StaffAccounts($this->pdo, new CondominiumScope($this->pdo), $can, function (int $id, string $email): bool {
            $this->links[] = [$id, $email];
            return true;
        });
    }

    private function user(int $id): User
    {
        $user = new User();
        $user->id = $id;
        return $user;
    }

    private function expectScopeError(callable $call, string $message = 'Respondeu fora do escopo.'): void
    {
        try {
            $call();
            self::fail($message);
        } catch (CondominiumAccessDenied) {
            self::addToAssertionCount(1);
        }
    }

    private function expectForbidden(callable $call, string $message = 'Permitiu.'): void
    {
        try {
            $call();
            self::fail($message);
        } catch (RegistryForbidden) {
            self::addToAssertionCount(1);
        }
    }

    private function expectInvalid(callable $call): void
    {
        try {
            $call();
            self::fail('Aceitou entrada inválida.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }
}

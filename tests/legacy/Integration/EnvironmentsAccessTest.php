<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\Environments;
use Source\Support\Access;

/**
 * Ambientes Connect só com os sistemas que a pessoa abre (ADR 0739): cada item exige a permissão do
 * ambiente; o Site e o Suporte aparecem para todo usuário logado.
 */
final class EnvironmentsAccessTest extends TestCase
{
    private const GATES = ['studio.access', 'erp.access', 'support.manage', 'app.access', 'talk.access'];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::GATES as $slug) {
            $this->pdo->prepare('INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, ?)')->execute([$slug, $slug, 'Ambientes']);
        }
        $_SERVER['HTTP_HOST'] = 'erp.connect.lab';
        Access::clear();
    }

    protected function tearDown(): void
    {
        Access::clear();
        parent::tearDown();
    }

    /** @param list<string> $permissions */
    private function staff(array $permissions): User
    {
        $id = $this->createUser(['level' => 1, 'email' => 'amb' . bin2hex(random_bytes(3)) . '@connect.test']);
        $role = (int)$this->pdo->query("INSERT INTO access_roles (name, slug, level) VALUES ('Papel', 'amb_" . $id . "', 10) RETURNING id")->fetchColumn();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
        $grant = $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug = ?');
        foreach ($permissions as $slug) {
            $grant->execute([$role, $slug]);
        }
        Access::clear();
        return (new User())->findById($id);
    }

    private function enableModules(): void
    {
        // Os módulos ERP, Studio e app ligados em settings (Access::moduleEnabled).
        $this->pdo->exec('UPDATE settings SET access_studio = 1, access_erp = 1, access_app = 1');
        if ((int)$this->pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn() === 0) {
            $this->markTestSkipped('Banco de teste sem a linha de settings.');
        }
    }

    public function testErpAndSacOnlyShowErpSacSupportAndSite(): void
    {
        $this->enableModules();
        $user = $this->staff(['erp.access', 'support.manage']);
        $keys = array_column(Environments::menu($user, 'erp', 'erp.connect.lab'), 'key');
        self::assertSame(['erp', 'helpdesk', 'support', 'site'], $keys);
        self::assertFalse(Environments::canAccess($user, 'studio'));
        self::assertFalse(Environments::canAccess($user, 'talk'));
    }

    public function testEachPermissionAddsItsSystem(): void
    {
        $this->enableModules();
        $user = $this->staff(self::GATES);
        $keys = array_column(Environments::menu($user, 'studio', 'studio.connect.lab'), 'key');
        foreach (['studio', 'erp', 'helpdesk', 'talk', 'support', 'site'] as $key) {
            self::assertContains($key, $keys);
        }
        self::assertSame(Environments::residentsAvailable(), in_array('residents', $keys, true));

        $nobody = $this->staff([]);
        self::assertSame(['support', 'site'], array_column(Environments::menu($nobody, 'erp', 'erp.connect.lab'), 'key'));
    }

    public function testDenyOverrideHidesTheSystem(): void
    {
        $this->enableModules();
        $user = $this->staff(['erp.access', 'studio.access']);
        self::assertTrue(Environments::canAccess($user, 'studio'));
        $this->pdo->prepare("INSERT INTO access_user_overrides (user_id, permission_id, effect) SELECT ?, id, 'deny' FROM access_permissions WHERE slug = 'studio.access'")->execute([(int)$user->id]);
        Access::clear();
        self::assertFalse(Environments::canAccess($user, 'studio'));
        self::assertNotContains('studio', array_column(Environments::menu($user, 'erp', 'erp.connect.lab'), 'key'));
    }
}

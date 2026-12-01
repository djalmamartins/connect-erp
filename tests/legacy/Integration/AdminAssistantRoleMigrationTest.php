<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Support\Access;

/** ADR 0744: Auxiliar administrativo = permissões do Financeiro + do Operador, sem o Studio e sem o que é do Gerente. */
final class AdminAssistantRoleMigrationTest extends TestCase
{
    private const DIR = '/database/migrations/';

    private function apply(string $file): void
    {
        $this->pdo->exec((string)file_get_contents(dirname(__DIR__, 3) . self::DIR . $file));
        Access::clear();
    }

    /** @return list<string> */
    private function permissionsOf(string $slug): array
    {
        $stmt = $this->pdo->prepare('SELECT p.slug FROM access_role_permissions rp JOIN access_roles r ON r.id = rp.role_id
            JOIN access_permissions p ON p.id = rp.permission_id WHERE r.slug = ? ORDER BY p.slug');
        $stmt->execute([$slug]);
        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function userWith(string $slug, string $email): User
    {
        $id = $this->createUser(['email' => $email, 'level' => 2]);
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) SELECT ?, id FROM access_roles WHERE slug = ?')->execute([$id, $slug]);
        $user = new User();
        $user->id = $id;
        $user->level = 2;
        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerMigrationPermissions();
        $this->pdo->exec("INSERT INTO access_roles (name, slug, level, description) VALUES
            ('Desenvolvedor', 'developer', 100, ''), ('Super administrador', 'super_admin', 90, ''), ('Administrador do cliente', 'client_admin', 70, ''),
            ('Gerente', 'manager', 50, ''), ('Operador', 'operator', 30, ''), ('Usuário', 'user', 10, ''), ('Imobiliária parceira', 'erp_partner', 1, '')");
        $this->apply('20261127_2030_simplified_roles.sql');
        $this->apply('20261128_1440_staff_access_by_person.sql');
    }

    public function testRoleSumsFinancialAndOperatorAndRollsBack(): void
    {
        $this->apply('20261201_1400_admin_assistant_role.sql');
        $this->apply('20261201_1400_admin_assistant_role.sql');   // idempotente

        $role = $this->pdo->query("SELECT name, level FROM access_roles WHERE slug = 'admin_assistant'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['name' => 'Auxiliar administrativo', 'level' => 45], ['name' => (string)$role['name'], 'level' => (int)$role['level']]);

        $union = array_values(array_unique(array_merge($this->permissionsOf('financial'), $this->permissionsOf('operator'))));
        $mine = $this->permissionsOf('admin_assistant');
        sort($union);
        sort($mine);
        self::assertNotSame([], $union);
        self::assertSame($union, $mine, 'Exatamente o Financeiro mais o Operador.');

        $assistant = $this->userWith('admin_assistant', 'auxiliar@example.invalid');
        foreach (['erp.access', 'support.manage', 'talk.access'] as $slug) {
            self::assertTrue(Access::can($slug, $assistant), "Auxiliar administrativo tem {$slug}.");
        }
        foreach ($this->permissionsOf('financial') as $slug) {
            self::assertTrue(Access::can($slug, $assistant), "Tem {$slug} do Financeiro.");
        }
        foreach ($this->permissionsOf('operator') as $slug) {
            self::assertTrue(Access::can($slug, $assistant), "Tem {$slug} do Operador.");
        }
        self::assertFalse(Access::can('studio.access', $assistant), 'O Studio continua pessoa a pessoa.');
        self::assertFalse(Access::can('erp.users.manage', $assistant), 'Não mexe em usuários.');

        $this->apply('20261201_1400_admin_assistant_role.down.sql');
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM access_roles WHERE slug = 'admin_assistant'")->fetchColumn(), 'Com alguém no papel, a volta não apaga.');
        $this->pdo->exec('DELETE FROM access_user_roles');
        $this->apply('20261201_1400_admin_assistant_role.down.sql');
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM access_roles WHERE slug = 'admin_assistant'")->fetchColumn());
    }
}

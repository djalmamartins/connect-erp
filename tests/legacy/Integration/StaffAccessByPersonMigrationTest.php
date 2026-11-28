<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Support\Access;

/** ADR 0691: todos da equipe no SAC e no Talk; o Studio sai do papel do Gerente sem tirar o acesso de quem já é Gerente. */
final class StaffAccessByPersonMigrationTest extends TestCase
{
    private const DIR = '/database/migrations/';

    private function apply(string $file): void
    {
        $this->pdo->exec((string)file_get_contents(dirname(__DIR__, 3) . self::DIR . $file));
        Access::clear();
    }

    private function userWith(string $slug, string $email): User
    {
        $id = $this->createUser(['email' => $email, 'level' => 2]);
        $stmt = $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) SELECT ?, id FROM access_roles WHERE slug = ?');
        $stmt->execute([$id, $slug]);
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
    }

    public function testEveryTeamRoleGetsSacAndTalkAndStudioMovesToThePerson(): void
    {
        $manager = $this->userWith('manager', 'gerente@example.invalid');
        $financial = $this->userWith('financial', 'financeiro@example.invalid');
        $newManager = null;
        self::assertTrue(Access::can('pages.manage', $manager), 'Antes: o Gerente tinha Conteúdo pelo papel.');
        self::assertFalse(Access::can('talk.access', $financial), 'Antes: o Financeiro não entrava no Talk.');

        $this->apply('20261128_1440_staff_access_by_person.sql');
        $this->apply('20261128_1440_staff_access_by_person.sql');   // idempotente

        foreach (['manager', 'financial', 'operator', 'attendant'] as $slug) {
            $user = $this->userWith($slug, "novo-{$slug}@example.invalid");
            self::assertTrue(Access::can('support.manage', $user), "{$slug} entra no SAC.");
            self::assertTrue(Access::can('talk.access', $user), "{$slug} entra no Talk.");
            self::assertFalse(Access::can('studio.access', $user), "{$slug} novo não entra no Studio sem liberar.");
            if ($slug === 'manager') {
                $newManager = $user;
            }
        }
        self::assertNotNull($newManager);
        self::assertFalse(Access::can('pages.manage', $newManager));

        foreach (['studio.access', 'dashboard.view', 'pages.manage', 'articles.manage', 'media.manage', 'faqs.manage'] as $slug) {
            self::assertTrue(Access::can($slug, $manager), "O Gerente que já existia continua com {$slug}, agora como exceção da pessoa.");
        }
        self::assertTrue(Access::can('support.manage', $financial));
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM access_user_overrides WHERE user_id = ? AND effect = 'allow'");
        $count->execute([(int)$manager->id]);
        self::assertSame(10, (int)$count->fetchColumn(), 'As 10 partes do Studio que o papel dava.');

        $this->apply('20261128_1440_staff_access_by_person.down.sql');
        self::assertTrue(Access::can('pages.manage', $newManager), 'A volta devolve o Studio ao papel do Gerente.');
        self::assertFalse(Access::can('talk.access', $financial));
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\StoreReviewDemo;
use Source\Services\Privacy\AccountClosure;
use Source\Services\Resident\ResidentAppSessions;
use Source\Services\Resident\ResidentLinks;
use Source\Support\Access;

/**
 * Lojas de aplicativos (ADR 0835): o condomínio de demonstração para a revisão da Apple e do Google e o
 * "Excluir minha conta" do morador.
 */
final class StoreReviewAndAccountClosureIntegrationTest extends TestCase
{
    protected function tearDown(): void
    {
        Auth::actingAs(null);
        unset($_SESSION['authUser']);
        parent::tearDown();
    }

    public function testDemoCreatesIsolatedCondoAndReviewerSeesOnlyUnit101(): void
    {
        $admin = $this->admin();
        $_SESSION['authUser'] = $admin->id;
        $this->pdo->prepare("INSERT INTO condominiums (name, legal_name, status) VALUES ('Real', 'Condomínio Real', 'active')")->execute();
        $real = (int)$this->pdo->lastInsertId();

        $demo = new StoreReviewDemo($this->pdo, $admin, '2026-12-12');
        $first = $demo->create();
        self::assertTrue($first['created']);
        self::assertSame(StoreReviewDemo::DEFAULT_EMAIL, $first['email']);
        self::assertSame(6, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_units WHERE condominium_id = ' . $first['condominium_id'])->fetchColumn());
        self::assertSame(3, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_entries WHERE condominium_id = ' . $first['condominium_id'])->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_entries WHERE paid_on IS NULL AND condominium_id = ' . $first['condominium_id'])->fetchColumn());
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_residents WHERE condominium_id = {$first['condominium_id']} AND (email IS NOT NULL OR document IS NOT NULL)")->fetchColumn(),
            'Ninguém da demonstração recebe e-mail nem tem CPF.');

        // O revisor entra no app com a senha mostrada e só tem o 101 da demonstração.
        $login = (new ResidentAppSessions($this->pdo))->login($first['email'], $first['password'], 'iPhone de revisão');
        self::assertSame(201, $login['status']);
        $login = $login['body']['data'];
        $reviewer = (new User())->findById((int)$this->pdo->query("SELECT id FROM users WHERE email = '" . StoreReviewDemo::DEFAULT_EMAIL . "'")->fetchColumn());
        $links = (new ResidentLinks($this->pdo))->forUser($reviewer);
        self::assertCount(1, $links);
        self::assertSame($first['condominium_id'], (int)$links[0]['condominium_id']);
        self::assertFalse((new CondominiumScope($this->pdo))->hasGlobalAccess($reviewer));

        // Rodar de novo troca a senha e derruba o celular antigo; recriar apaga e cria de novo sem tocar no condomínio real.
        $second = $demo->create();
        self::assertFalse($second['created']);
        self::assertNotSame($first['password'], $second['password']);
        self::assertNull((new ResidentAppSessions($this->pdo))->authenticate($login['token']));
        $third = $demo->reset();
        self::assertNotSame($first['condominium_id'], $third['condominium_id']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM condominiums WHERE id = {$real}")->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM condominiums WHERE name = '" . StoreReviewDemo::NAME . "'")->fetchColumn());

        // Condomínio com o mesmo nome mas razão social real nunca é apagado.
        $this->pdo->prepare("INSERT INTO condominiums (name, legal_name, status) VALUES (?, 'Condomínio de verdade', 'active')")->execute([StoreReviewDemo::NAME]);
        $demo->remove();
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM condominiums WHERE name = '" . StoreReviewDemo::NAME . "'")->fetchColumn());
        self::assertNull($demo->condominiumId());
    }

    public function testDemoRefusesEmailOfARealAccount(): void
    {
        $admin = $this->admin();
        $_SESSION['authUser'] = $admin->id;
        $this->expectException(DomainException::class);
        (new StoreReviewDemo($this->pdo, $admin))->create((string)$admin->email);
    }

    public function testResidentClosesOwnAccountAndRegistryStays(): void
    {
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES ('Alpha', 'active')")->execute();
        $condo = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_units (condominium_id, number, type) VALUES (?, '101', 'apartamento')")->execute([$condo]);
        $unit = (int)$this->pdo->lastInsertId();
        $this->createUser(); // o id 1 é o usuário principal, que nunca é excluído
        $userId = $this->createUser(['email' => 'ana@morador.test', 'first_name' => 'Ana']);
        $this->pdo->prepare("INSERT INTO erp_residents (condominium_id, unit_id, unit_label, relationship, name, email, user_id) VALUES (?, ?, '101', 'owner', 'Ana Moradora', 'ana@morador.test', ?)")
            ->execute([$condo, $unit, $userId]);
        $resident = (int)$this->pdo->lastInsertId();
        $user = (new User())->findById($userId);
        $token = (new ResidentAppSessions($this->pdo))->login('ana@morador.test', 'Senha@123', 'Android')['body']['data']['token'];
        $link = (new ResidentLinks($this->pdo))->forUser($user)[0];
        $closure = new AccountClosure($this->pdo);

        foreach ([['errada', 'EXCLUIR'], ['Senha@123', 'sim']] as [$password, $word]) {
            try {
                $closure->close($user, $link, $password, $word, 'celular');
                self::fail('Excluiu sem senha certa e sem a palavra.');
            } catch (InvalidArgumentException) {
            }
        }
        self::assertSame('ana@morador.test', $this->pdo->query("SELECT email FROM users WHERE id = {$userId}")->fetchColumn());

        $result = $closure->close($user, $link, 'Senha@123', ' excluir ', 'celular');
        self::assertTrue($result['deleted']);
        self::assertNotNull($result['protocol']);
        $row = $this->pdo->query("SELECT first_name, email, document, status FROM users WHERE id = {$userId}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame([AccountClosure::CLOSED_NAME, AccountClosure::closedEmail($userId), '', Auth::STATUS_INACTIVE],
            [$row['first_name'], $row['email'], $row['document'], $row['status']]);
        self::assertNull((new ResidentAppSessions($this->pdo))->authenticate($token), 'O celular sai na hora.');
        $kept = $this->pdo->query("SELECT name, user_id FROM erp_residents WHERE id = {$resident}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['Ana Moradora', null], [$kept['name'], $kept['user_id']], 'O cadastro da unidade fica com o condomínio, sem a conta.');
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM studio_support_tickets WHERE category = 'LGPD' AND requester_id = {$userId}")->fetchColumn());
    }

    public function testTeamAccountCannotBeClosedFromTheApp(): void
    {
        $admin = $this->admin();
        $this->expectException(DomainException::class);
        (new AccountClosure($this->pdo))->close($admin, [], 'Senha@123', 'EXCLUIR', 'celular');
    }

    private function admin(): User
    {
        $this->registerMigrationPermissions();
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('Todos os condomínios', '" . CondominiumScope::ALL_PERMISSION . "', 'ERP')");
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('Entrar no ERP', 'erp.access', 'ERP')");
        $id = $this->createUser(['level' => 10]);
        $this->pdo->exec("INSERT INTO access_roles (name, slug, level) VALUES ('Desenvolvedor', 'developer', 100)");
        $role = (int)$this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO access_role_permissions (role_id, permission_id) SELECT {$role}, id FROM access_permissions");
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
        Access::clear();
        return (new User())->findById($id);
    }
}

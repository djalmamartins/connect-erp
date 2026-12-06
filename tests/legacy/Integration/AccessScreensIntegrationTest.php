<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Controllers\Erp\Connect\AccessScreens;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\PartnerAccess;
use Source\Services\Erp\ResidentPortalPermissions;
use Source\Support\Erp\CondominiumContext;

/**
 * Telas de acesso (ADR 0147) contra o banco: imobiliárias com os usuários livres para vincular (sem papel, sem
 * acesso e nunca quem concede), convites que pedem um condomínio, a matriz do portal ligada por padrão (ADR 0768),
 * o convite pelo papel que cuida dos moradores (Operador, ADR 0768) e a demonstração sem permissão.
 */
final class AccessScreensIntegrationTest extends TestCase
{
    private int $alpha;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerMigrationPermissions();
        $this->pdo->exec("INSERT IGNORE INTO access_roles (name, slug, level, description) VALUES ('Imobiliária parceira', 'erp_partner', 1, 'teste')");
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Alpha', 'active']);
        $this->alpha = (int)$this->pdo->lastInsertId();
        $userId = $this->createUser(['level' => 10]);
        $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, ?)')->execute(['Developer', 'developer', 100]);
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, (int)$this->pdo->lastInsertId()]);
        (new CondominiumScope($this->pdo))->grant($userId, $this->alpha);
        $this->admin = (new User())->findById($userId);
        $_GET = [];
    }

    protected function tearDown(): void
    {
        CondominiumContext::use([], null);
        $_GET = [];
        parent::tearDown();
    }

    public function testPartnersScreenListsAgenciesAndFreeUsers(): void
    {
        $free = $this->createUser(['level' => 1]);
        $linked = $this->createUser(['level' => 1]);
        $staff = $this->createUser(['level' => 5]);
        $service = new PartnerAccess($this->pdo);
        $agency = $service->createAgency($this->admin, ['name' => 'Imob Sul', 'document' => '11222333000181', 'email' => 'contato@imob.test']);
        $service->linkUser($this->admin, (int)$agency['id'], $linked);
        $service->grant($this->admin, $linked, $this->alpha);

        $data = (new AccessScreens())->data($this->admin, 'AP-148');
        self::assertTrue($data['accessReady']);
        self::assertFalse($data['accessNeedsCondo'], 'Imobiliárias não dependem do condomínio da barra.');
        self::assertSame([$this->alpha => 'Alpha'], $data['scopeCondominiums']);
        self::assertSame([$linked], array_column($data['agencies'][0]['users'], 'user_id'));
        self::assertSame([$this->alpha], $data['agencies'][0]['users'][0]['condominium_ids']);
        $eligible = array_column($data['eligibleUsers'], 'id');
        self::assertContains($free, $eligible);
        self::assertNotContains($linked, $eligible, 'Já vinculado não aparece.');
        self::assertNotContains($staff, $eligible, 'Nível administrativo não vira parceiro.');
        self::assertNotContains((int)$this->admin->id, $eligible, 'Quem concede nunca aparece.');
        self::assertStringNotContainsString('contato@imob.test', json_encode($data['agencies']), 'Contato mascarado.');
    }

    public function testInvitationsAndPortalNeedACondominium(): void
    {
        self::assertTrue((new AccessScreens())->data($this->admin, 'AP-152')['accessNeedsCondo']);
        self::assertTrue((new AccessScreens())->data($this->admin, 'AP-153')['accessNeedsCondo']);
        CondominiumContext::use([['id' => $this->alpha, 'name' => 'Alpha']], $this->alpha);
        $this->pdo->prepare("INSERT INTO erp_residents (condominium_id, unit_label, relationship, name, email, status) VALUES (?, '101', 'owner', 'Eva', 'eva@x.test', 'active')")->execute([$this->alpha]);
        $invitations = (new AccessScreens())->data($this->admin, 'AP-152');
        self::assertSame([], $invitations['invitations']);
        self::assertSame(['Eva'], array_column($invitations['invitableResidents'], 'name'));
        self::assertTrue($invitations['invitableResidents'][0]['has_email']);
        self::assertStringNotContainsString('eva@x.test', $invitations['invitableResidents'][0]['email']);

        $portal = (new AccessScreens())->data($this->admin, 'AP-153');
        self::assertSame(array_keys(ResidentPortalPermissions::FEATURES), array_column($portal['portalMatrix'], 'feature'));
        self::assertSame([true], array_values(array_unique(array_column($portal['portalMatrix'], 'enabled'))), 'ADR 0768: tudo começa ligado.');
        self::assertTrue(ResidentPortalPermissions::enabled($this->pdo, $this->alpha, 'boletos'));
        (new ResidentPortalPermissions($this->pdo))->set($this->admin, $this->alpha, 'boletos', false);
        self::assertFalse((new AccessScreens())->data($this->admin, 'AP-153')['portalMatrix'][0]['enabled']);
        self::assertFalse(ResidentPortalPermissions::enabled($this->pdo, $this->alpha, 'boletos'));

        // Ligar todas / Desligar todas (ADR 0768): todas as funções de uma vez, com auditoria só do que mudou.
        $before = (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_resident_portal_permissions'")->fetchColumn();
        $all = (new ResidentPortalPermissions($this->pdo))->setAll($this->admin, $this->alpha, false);
        self::assertSame([false], array_values(array_unique(array_column($all, 'enabled'))));
        $after = (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_resident_portal_permissions'")->fetchColumn();
        self::assertSame(count(ResidentPortalPermissions::FEATURES) - 1, $after - $before, 'Boletos já estava desligado: não audita de novo.');
        $all = (new ResidentPortalPermissions($this->pdo))->setAll($this->admin, $this->alpha, 'true');
        self::assertSame([true], array_values(array_unique(array_column($all, 'enabled'))));
        try {
            (new ResidentPortalPermissions($this->pdo))->setAll($this->admin, $this->alpha, 'talvez');
            self::fail('Aceitou valor ambíguo.');
        } catch (\InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    /** ADR 0768: o Operador (cadastros de moradores, sem administrar acessos) vê e envia convites; o portal continua fora. */
    public function testOperatorInvitesResidentsWithoutAccessAdmin(): void
    {
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->alpha);
        $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 30)')->execute(['Operador teste', 'operator_' . $id]);
        $role = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
        foreach (['erp.access', 'erp.residents.view', 'erp.residents.manage'] as $slug) {
            $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug = ?')->execute([$role, $slug]);
        }
        \Source\Support\Access::clear();
        $operator = (new User())->findById($id);
        $this->pdo->prepare("INSERT INTO erp_units (condominium_id, number, status) VALUES (?, '101', 'active')")->execute([$this->alpha]);
        CondominiumContext::use([['id' => $this->alpha, 'name' => 'Alpha']], $this->alpha);

        $invitations = (new AccessScreens())->data($operator, 'AP-152');
        self::assertTrue($invitations['accessReady']);
        self::assertTrue($invitations['canManageAccess'], 'Operador envia o convite.');
        self::assertTrue($invitations['canCreateResident'], 'Operador cadastra o morador pela modal.');
        self::assertSame(['101'], array_column($invitations['residentUnits'], 'label'));
        self::assertSame(['accessReady' => false], (new AccessScreens())->data($operator, 'AP-153'), 'Permissões do portal seguem do administrador.');
        self::assertSame('erp.residents.manage', AccessScreens::pagePermissions()['AP-152']);
        self::assertTrue(\Source\Controllers\Erp\Connect\Panel::menuAllows('AP-152', static fn (string $p): bool => \Source\Support\Access::can($p, $operator)));
        self::assertFalse(\Source\Controllers\Erp\Connect\Panel::menuAllows('AP-153', static fn (string $p): bool => \Source\Support\Access::can($p, $operator)));
    }

    public function testWithoutPermissionKeepsTheDemo(): void
    {
        $plain = (new User())->findById($this->createUser(['level' => 1]));
        foreach (array_keys(AccessScreens::PAGES) as $page) {
            self::assertSame(['accessReady' => false], (new AccessScreens())->data($plain, $page), $page);
        }
    }
}

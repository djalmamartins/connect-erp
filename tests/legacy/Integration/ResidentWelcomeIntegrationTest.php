<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\NotificationOutbox;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Services\Erp\ResidentInvitations;
use Source\Services\Erp\ErpAccess;
use Source\Services\Erp\ResidentWelcome;
use Source\Services\Erp\StaffAccounts;
use Source\Services\PasswordResetService;

/** ADR 0710: "Enviar boas-vindas" por e-mail e pelo WhatsApp, e a marcação "É WhatsApp" do telefone. */
final class ResidentWelcomeIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private User $admin;
    private RegistryService $registry;
    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('DELETE FROM erp_resident_invitations');
        foreach (['Edifício Ipê', 'Beta'] as $name) {
            $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute([$name, 'active']);
        }
        $this->beta = (int)$this->pdo->lastInsertId();
        $this->alpha = $this->beta - 1;
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->alpha);
        $this->admin = (new User())->findById($id);
        $this->registry = new RegistryService($this->pdo);
        $this->unit = (int)$this->registry->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => '301', 'type' => 'apartamento'])['id'];
    }

    public function testWhatsappMarkNeedsThePhone(): void
    {
        try {
            $this->resident(['phone' => null, 'phone_whatsapp' => 1]);
            self::fail('Marcou WhatsApp sem telefone.');
        } catch (RegistryValidationException $error) {
            self::assertArrayHasKey('phone', $error->errors);
        }
        $id = $this->resident(['phone_whatsapp' => 1]);
        self::assertSame(1, (int)$this->pdo->query("SELECT phone_whatsapp FROM erp_residents WHERE id = {$id}")->fetchColumn());
    }

    public function testEmailWelcomeIsTheUsualInvitation(): void
    {
        if (!in_array(ResidentInvitations::EVENT, NotificationOutbox::EVENTS, true)) {
            self::markTestSkipped('Convite fora da outbox.');
        }
        $id = $this->resident();
        $service = new ResidentWelcome($this->pdo);
        self::assertSame('none', $service->one($this->admin, $id)['state']);
        $result = $service->email($this->admin, $id);
        self::assertSame(['email', 'pending', 'Convite enviado'], [$result['channel'], $result['state'], $result['label']]);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_notification_outbox WHERE event_type = 'resident.invitation' AND subject_id = (SELECT MAX(id) FROM erp_resident_invitations)")->fetchColumn(),
            'O e-mail é o convite de sempre, pela outbox.');
        self::assertSame([$id => 'pending'], array_map(static fn (array $s): string => $s['state'], $service->states($this->admin, [$id, 999999])));
    }

    public function testWhatsappWelcomeGivesAReadyLinkWithoutEmail(): void
    {
        $id = $this->resident(['phone_whatsapp' => 1]);
        $outboxBefore = (int)$this->pdo->query('SELECT COUNT(*) FROM erp_notification_outbox')->fetchColumn();
        $result = (new ResidentWelcome($this->pdo))->whatsapp($this->admin, $id);
        self::assertSame(['whatsapp', 'pending', '(31) *****-4321'], [$result['channel'], $result['state'], $result['phone']]);
        self::assertStringStartsWith('https://wa.me/5531987654321?text=', $result['whatsapp_url']);
        $text = rawurldecode(substr($result['whatsapp_url'], strlen('https://wa.me/5531987654321?text=')));
        self::assertStringContainsString('Olá, Eva!', $text);
        self::assertStringContainsString('Edifício Ipê', $text);
        self::assertSame(1, preg_match('~/convite#([0-9a-f]{64})~', $text, $match), 'O link do convite vai no texto.');
        self::assertSame($outboxBefore, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_notification_outbox')->fetchColumn(), 'Nada vai para a fila de e-mail.');
        $found = (new ResidentInvitations($this->pdo))->lookup($match[1]);
        self::assertNotNull($found, 'O token do WhatsApp abre o convite.');
        self::assertSame($id, $found['resident_id']);
        self::assertStringNotContainsString($match[1], (string)$this->pdo->query("SELECT GROUP_CONCAT(COALESCE(context_json, '')) FROM app_log")->fetchColumn(), 'O token não vai para o log.');

        // Mandar de novo cancela o anterior.
        (new ResidentWelcome($this->pdo))->whatsapp($this->admin, $id);
        self::assertNull((new ResidentInvitations($this->pdo))->lookup($match[1]));
    }

    public function testWhatsappRefusedWithoutTheMarkAndOutOfScope(): void
    {
        $id = $this->resident();
        try {
            (new ResidentWelcome($this->pdo))->whatsapp($this->admin, $id);
            self::fail('Mandou pelo WhatsApp sem o telefone marcado.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString('É WhatsApp', $error->getMessage());
        }
        $outsider = (new User())->findById($this->createUser(['level' => 2]));
        (new CondominiumScope($this->pdo))->grant((int)$outsider->id, $this->beta);
        $this->expectException(RegistryNotFound::class);
        (new ResidentWelcome($this->pdo))->email($outsider, $id);
    }

    public function testPersonWithAccountGetsNoWelcome(): void
    {
        $id = $this->resident(['phone_whatsapp' => 1]);
        $user = $this->createUser();
        $this->pdo->prepare('UPDATE erp_residents SET user_id = ? WHERE id = ?')->execute([$user, $id]);
        self::assertSame('active', (new ResidentWelcome($this->pdo))->one($this->admin, $id)['state']);
        $this->expectException(DomainException::class);
        (new ResidentWelcome($this->pdo))->whatsapp($this->admin, $id);
    }

    public function testStaffPasswordLinkByWhatsapp(): void
    {
        // O banco de teste nasce sem users.phone_cell (só o lab e a produção têm): a coluna entra só durante o teste.
        $hadPhone = $this->pdo->query("SHOW COLUMNS FROM users LIKE 'phone_cell'")->fetch() !== false;
        if (!$hadPhone) {
            $this->pdo->exec('ALTER TABLE users ADD COLUMN phone_cell varchar(11) DEFAULT NULL');
        }
        try {
            $this->staffWhatsapp();
        } finally {
            if (!$hadPhone) {
                $this->pdo->exec('ALTER TABLE users DROP COLUMN phone_cell');
            }
        }
    }

    private function staffWhatsapp(): void
    {
        $role = fn (int $user, string $slug) => $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) SELECT ?, id FROM access_roles WHERE slug = ?')->execute([$user, $slug]);
        $this->pdo->exec("INSERT INTO access_roles (name, slug, level, description) VALUES ('Super administrador', 'super_admin', 90, ''), ('Atendente', 'attendant', 20, '')");
        $boss = $this->createUser(['level' => 10]);
        $role($boss, 'super_admin');
        (new CondominiumScope($this->pdo))->grant($boss, $this->alpha);
        $carla = $this->createUser(['first_name' => 'Carla']);
        $role($carla, 'attendant');
        (new CondominiumScope($this->pdo))->grant($carla, $this->alpha);
        $admin = (new User())->findById($boss);
        $service = new StaffAccounts($this->pdo, null, null, static fn (): bool => true);
        try {
            $service->whatsappLink($admin, $carla);
            self::fail('Mandou sem o celular marcado.');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
        $listed = fn (): array => array_column((new ErpAccess($this->pdo))->users($admin, $this->alpha)['rows'], 'whatsapp', 'id');
        self::assertNull($listed()[$carla], 'Sem o celular marcado, a lista não mostra o WhatsApp.');
        $this->pdo->prepare('UPDATE users SET phone_cell = ?, phone_cell_whatsapp = 1 WHERE id = ?')->execute(['31987654321', $carla]);
        self::assertSame('https://wa.me/5531987654321', $listed()[$carla], 'Chamar no WhatsApp: conversa em branco, sem link de senha.');
        self::assertTrue($service->detail($admin, $carla)['phone_cell_whatsapp']);
        $result = $service->whatsappLink($admin, $carla);
        self::assertStringStartsWith('https://wa.me/5531987654321?text=', $result['whatsapp_url']);
        $text = rawurldecode(substr($result['whatsapp_url'], strlen('https://wa.me/5531987654321?text=')));
        self::assertSame(1, preg_match('~/forget/([^\s]+)~', $text, $match));
        self::assertSame($carla, (new PasswordResetService($this->pdo))->findValidUserId($match[1]), 'O link do WhatsApp cria a senha.');

        $service->update($admin, $carla, ['first_name' => 'Carla', 'last_name' => 'Teste', 'email' => 'carla' . bin2hex(random_bytes(3)) . '@x.test',
            'document' => self::validCpf(), 'role' => 'attendant', 'phone_cell' => '31987654321', 'phone_cell_whatsapp' => false]);
        self::assertFalse($service->detail($admin, $carla)['phone_cell_whatsapp'], 'Desmarcar grava.');
    }

    /** @param array<string, mixed> $extra */
    private function resident(array $extra = []): int
    {
        return (int)$this->registry->save($this->admin, 'residents', $extra + ['condominium_id' => $this->alpha, 'unit_id' => $this->unit, 'relationship' => 'owner',
            'name' => 'Eva Moradora', 'document' => self::validCpf(), 'email' => 'eva' . bin2hex(random_bytes(3)) . '@morador.test', 'phone' => '31987654321'])['id'];
    }
}

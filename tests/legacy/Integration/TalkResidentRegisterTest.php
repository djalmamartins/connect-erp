<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\Environments;
use Source\Services\Support\TicketError;
use Source\Services\Talk\TalkResidentRegister;
use Source\Services\Talk\TalkStaffLogin;
use Source\Services\Talk\TalkTokens;
use Source\Support\Access;

/**
 * Cadastro de proprietário ou inquilino pelo Talk (ADR 0760): em nome do atendente, com as permissões, o escopo e as
 * validações da tela Proprietários e inquilinos.
 */
final class TalkResidentRegisterTest extends TestCase
{
    private int $condo;
    private int $other;
    private int $unit;
    private int $role;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('Talk', 'talk.access', 'Atendimento'), ('ERP', 'erp.access', 'ERP'),
            ('Ver pessoas', 'erp.residents.view', 'ERP'), ('Cadastrar pessoas', 'erp.residents.manage', 'ERP')");
        $this->role = (int)$this->pdo->query("INSERT INTO access_roles (name, slug, level) VALUES ('Atendente cadastro', 'attendant_reg', 10) RETURNING id")->fetchColumn();
        $this->pdo->exec("INSERT INTO access_role_permissions (role_id, permission_id) SELECT {$this->role}, id FROM access_permissions WHERE slug IN ('talk.access', 'erp.access', 'erp.residents.view', 'erp.residents.manage')");
        $insert = $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES (?, 'active')");
        $insert->execute(['Residencial Alpha']);
        $this->condo = (int)$this->pdo->lastInsertId();
        $insert->execute(['Residencial Beta']);
        $this->other = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_units (condominium_id, block, number, status) VALUES (?, 'A', '101', 'active')")->execute([$this->condo]);
        $this->unit = (int)$this->pdo->lastInsertId();
        Access::clear();
    }

    protected function tearDown(): void
    {
        Access::clear();
        parent::tearDown();
    }

    private function attendant(bool $canRegister = true): User
    {
        $id = $this->createUser(['level' => 1, 'first_name' => 'Ana', 'last_name' => 'Atendente', 'email' => 'ana' . bin2hex(random_bytes(3)) . '@connect.test']);
        $role = $this->role;
        if (!$canRegister) {
            $role = (int)$this->pdo->query("INSERT INTO access_roles (name, slug, level) VALUES ('Só Talk', 'only_talk_{$id}', 10) RETURNING id")->fetchColumn();
            $this->pdo->exec("INSERT INTO access_role_permissions (role_id, permission_id) SELECT {$role}, id FROM access_permissions WHERE slug = 'talk.access'");
        }
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
        (new \Source\Services\CondominiumScope($this->pdo))->grant($id, $this->condo);
        Access::clear();
        return (new User())->findById($id);
    }

    private function input(array $over = []): array
    {
        return $over + ['condominium_id' => $this->condo, 'unit_id' => $this->unit, 'relationship' => 'tenant', 'name' => 'Maria Souza', 'phone' => '5531999998888', 'email' => 'maria@exemplo.test'];
    }

    public function testAttendantRegistersTheWhatsappContactInTheErp(): void
    {
        $person = (new TalkResidentRegister($this->pdo))->register($this->attendant(), $this->input());
        self::assertSame('Maria Souza', $person['name']);
        self::assertSame('tenant', $person['relationship']);
        self::assertSame(['id' => $this->condo, 'name' => 'Residencial Alpha'], $person['condominium']);
        self::assertSame($this->unit, $person['unit']['id']);
        $row = $this->pdo->query('SELECT phone, phone_whatsapp, created_by FROM erp_residents WHERE id = ' . $person['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('5531999998888', preg_replace('/\D/', '', (string)$row['phone']));
        self::assertSame(1, (int)$row['phone_whatsapp'], 'O telefone do WhatsApp entra marcado "É WhatsApp".');
        self::assertGreaterThan(0, (int)$row['created_by']);
    }

    public function testSameRulesAndPermissionsAsTheErpScreen(): void
    {
        $register = new TalkResidentRegister($this->pdo);
        $cases = [
            'sem permissão de cadastro' => [$this->attendant(false), $this->input(), 403],
            'condomínio fora do escopo' => [$this->attendant(), $this->input(['condominium_id' => $this->other, 'unit_id' => null, 'unit_label' => 'A 1']), 422],
            'sem nome' => [$this->attendant(), $this->input(['name' => '']), 422],
            'vínculo inválido' => [$this->attendant(), $this->input(['relationship' => 'financial']), 422],
            'telefone ruim' => [$this->attendant(), $this->input(['phone' => '123']), 422],
        ];
        foreach ($cases as $case => [$user, $input, $status]) {
            try {
                $register->register($user, $input);
                self::fail('Deveria recusar: ' . $case);
            } catch (TicketError $error) {
                self::assertSame($status, $error->status(), $case . ': ' . $error->getMessage());
            }
        }
    }

    public function testOnlyWithTheSessionKeyOfTheLogin(): void
    {
        $user = $this->attendant();
        $who = (new TalkStaffLogin(new Environments($this->pdo)))->exchange((new Environments($this->pdo))->issue($user, 'talk'));
        self::assertSame((int)$user->id, (int)(new TalkStaffLogin())->sessionUser($who['session_key'], $this->pdo)?->id);
        self::assertNull((new TalkStaffLogin())->sessionUser(str_repeat('a', 64), $this->pdo));
        self::assertArrayHasKey('people.write', TalkTokens::SCOPES);
        self::assertNotContains('people.write', TalkTokens::LEGACY_SCOPES, 'Token antigo não cadastra sem o Djalma marcar o escopo.');
        $index = (string)file_get_contents(dirname(__DIR__, 3) . '/index.php');
        self::assertStringContainsString('$route->post("/talk/residents", "Talk:registerResident", null, \\Source\\Support\\Middleware\\TalkApiAuthenticated::class);', $index);
    }
}

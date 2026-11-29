<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\ErpSettings;
use Source\Services\TestModeSettings;
use Source\Support\Access;
use Source\Support\Email;
use Source\Support\TestMode;

/** ADR 0727: aba Modo de teste do Studio, gravação no banco com auditoria, histórico do envio direto e pausa da fila. */
final class TestModeIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        TestMode::flush();
    }

    protected function tearDown(): void
    {
        TestMode::flush();
        parent::tearDown();
    }

    public function testOnlyGlobalAdminChangesAndChangesAreAudited(): void
    {
        $settings = new TestModeSettings($this->pdo);
        try {
            $settings->change($this->user([]), 'mail_queue', '0');
            self::fail('Mudou sem system.manage.');
        } catch (DomainException) {
            self::addToAssertionCount(1);
        }
        $admin = $this->user(['system.manage']);
        $settings->change($admin, 'mail_to', 'Caixa.Teste@connectcondominios.com.br');
        $settings->change($admin, 'mail_queue', '0');
        TestMode::flush();
        self::assertFalse(TestMode::queueSends());
        self::assertSame('caixa.teste@connectcondominios.com.br', TestMode::mail()['box'], 'A caixa da tela vale sobre o .env.');
        self::assertSame('caixa.teste@connectcondominios.com.br', TestMode::mail()['target'], 'Fora da produção, o envio direto vai à caixa.');
        $audit = $this->pdo->query("SELECT context_json FROM system_audit_logs WHERE entity = 'system_test_mode' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(2, $audit);
        self::assertStringNotContainsString('caixa.teste@', (string)$audit[0], 'E-mail mascarado na auditoria.');
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_settings WHERE setting_key LIKE 'system.%' AND condominium_id IS NOT NULL")->fetchColumn());
    }

    public function testLabRefusesRealMailAndRealChangesNeedWordAndPassword(): void
    {
        $settings = new TestModeSettings($this->pdo);
        $admin = $this->user(['system.manage', CondominiumScope::ALL_PERMISSION]);
        try {
            $settings->change($admin, 'mail_test', '0', 'PRODUÇÃO', 'Senha@123');
            self::fail('O laboratório mandou e-mail para endereço real.');
        } catch (DomainException $error) {
            self::assertStringContainsString('laboratório', $error->getMessage());
        }
        foreach ([['sim', 'Senha@123'], ['PRODUÇÃO', 'errada']] as [$word, $password]) {
            try {
                $settings->change($admin, 'nfse', '1', $word, $password);
                self::fail('Ligou a NFS-e sem confirmar.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        self::assertFalse(ErpSettings::value($this->pdo, null, 'nfse.enabled'));
        $settings->change($admin, 'nfse', '1', 'produção', 'Senha@123');
        self::assertTrue(ErpSettings::value($this->pdo, null, 'nfse.enabled'));
        $settings->change($admin, 'nfse', '0');
        self::assertFalse(ErpSettings::value($this->pdo, null, 'nfse.enabled'), 'Desligar não pede senha.');
    }

    public function testDirectSendWithoutBoxIsRefusedAndRecorded(): void
    {
        // Modo de teste ligado sem caixa válida (gravada à mão; a tela recusa): o envio direto não pode ir ao real.
        $this->pdo->prepare("INSERT INTO erp_settings (condominium_id, setting_key, value_json) VALUES (NULL, ?, 'true')")->execute([TestMode::MAIL_TEST]);
        $box = getenv('ERP_MAIL_SANDBOX_TO');
        putenv('ERP_MAIL_SANDBOX_TO');
        try {
            TestMode::flush();
            $mail = (new Email())->bootstrap('Crie a sua senha', '<p>link secreto</p>', 'pessoa.real@exemplo.com.br', 'Pessoa Real');
            self::assertFalse($mail->send('nao-responda@connectcondominios.com.br', 'Connect'));
        } finally {
            $box === false ? putenv('ERP_MAIL_SANDBOX_TO') : putenv('ERP_MAIL_SANDBOX_TO=' . $box);
        }
        $row = $this->pdo->query('SELECT * FROM mail_queue ORDER BY id DESC LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('failed', $row['status']);
        self::assertSame(Email::DIRECT_BODY, $row['body'], 'O link do e-mail não fica guardado no histórico.');
        self::assertNotNull($row['cancelled_at'], 'A fila não reenvia o histórico.');
        self::assertSame('Crie a sua senha', $row['subject']);
    }

    public function testPausedQueueSendsNothing(): void
    {
        $this->pdo->prepare("INSERT INTO erp_settings (condominium_id, setting_key, value_json) VALUES (NULL, ?, 'false')")->execute([TestMode::MAIL_QUEUE]);
        TestMode::flush();
        (new Email())->bootstrap('Aviso', '<p>Oi</p>', 'pessoa@exemplo.com.br', 'Pessoa')->queue();
        $result = (new Email())->sendQueue(5, 5);
        self::assertTrue($result['paused']);
        self::assertSame('pending', (string)$this->pdo->query('SELECT status FROM mail_queue LIMIT 1')->fetchColumn());
    }

    /** @param list<string> $permissions */
    private function user(array $permissions): User
    {
        $id = $this->createUser(['level' => 2]);
        if ($permissions !== []) {
            $slug = 'role_' . $id;
            $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 50)')->execute([$slug, $slug]);
            $role = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
            foreach ($permissions as $permission) {
                $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'Sistema')")->execute([$permission, $permission]);
                $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug = ?')->execute([$role, $permission]);
            }
        }
        Access::clear();
        return (new User())->findById($id);
    }
}

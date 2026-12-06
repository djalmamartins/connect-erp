<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\Maintenance\LetterEntityRepair;

/** "Mar&iacute;lia" no SAC (ADR 0775): o cadastro grava a letra e o conserto do banco desfaz o que já estava gravado. */
final class AccentEntitiesIntegrationTest extends TestCase
{
    public function testUserSaveStoresAccentAsLetter(): void
    {
        $id = $this->createUser(['first_name' => 'Ana', 'last_name' => 'Silva']);
        $user = (new User())->findById($id);
        self::assertInstanceOf(User::class, $user);
        $user->first_name = 'Marília';
        $user->last_name = "D'Ávila Conceição";
        $user->password = 'Senha@123';
        self::assertTrue($user->save(), (string)$user->message()?->getText());

        $row = $this->pdo->query("SELECT first_name, last_name FROM users WHERE id = {$id}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('Marília', $row['first_name']);
        self::assertSame('D&#039;Ávila Conceição', $row['last_name']);
    }

    public function testRepairFixesStoredEntitiesAndKeepsEscapes(): void
    {
        $id = $this->createUser(['first_name' => 'Mar&iacute;lia', 'last_name' => 'Concei&ccedil;&atilde;o &amp; Filhos &lt;b&gt;']);
        $repair = new LetterEntityRepair($this->pdo);

        $preview = $repair->run(false);
        self::assertGreaterThanOrEqual(2, $preview['values']);
        self::assertSame('Mar&iacute;lia', $this->pdo->query("SELECT first_name FROM users WHERE id = {$id}")->fetchColumn(), 'sem --aplicar não grava');

        $repair->run(true);
        $row = $this->pdo->query("SELECT first_name, last_name FROM users WHERE id = {$id}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('Marília', $row['first_name']);
        self::assertSame('Conceição &amp; Filhos &lt;b&gt;', $row['last_name']);
        self::assertSame(0, $repair->run(false)['columns']['users.first_name'] ?? 0, 'segunda passada não acha mais nada');
    }

    public function testMigrationRepairsUserNames(): void
    {
        $id = $this->createUser(['first_name' => 'Mar&iacute;lia', 'last_name' => 'Jo&amp;atilde;o &amp; Cia']);
        $this->pdo->exec((string)file_get_contents(dirname(__DIR__, 3) . '/database/migrations/20261206_2000_users_name_accent_entities.sql'));
        $row = $this->pdo->query("SELECT first_name, last_name FROM users WHERE id = {$id}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('Marília', $row['first_name']);
        self::assertSame('João &amp; Cia', $row['last_name']);
    }
}

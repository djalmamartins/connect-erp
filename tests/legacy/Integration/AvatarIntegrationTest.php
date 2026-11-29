<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Support\Avatar;

/** Avatar único (ADR 0699) no banco de verdade: foto de users.photo vira miniatura; sem foto ou arquivo sumido, iniciais. */
final class AvatarIntegrationTest extends TestCase
{
    private ?string $file = null;

    protected function tearDown(): void
    {
        Avatar::fake(null);
        if ($this->file !== null && is_file($this->file)) {
            unlink($this->file);
        }
        parent::tearDown();
    }

    public function testPhotoFromUsersTableBecomesThumbnailAndOthersFallBack(): void
    {
        $relative = 'images/avatar-test-' . bin2hex(random_bytes(4)) . '.jpg';
        $this->file = dirname(__DIR__, 3) . '/' . CONF_UPLOAD_DIR . '/' . $relative;
        if (!is_dir(dirname($this->file))) {
            mkdir(dirname($this->file), 0775, true);
        }
        $img = imagecreatetruecolor(300, 200);
        imagefill($img, 0, 0, imagecolorallocate($img, 7, 136, 76));
        imagejpeg($img, $this->file);

        $withPhoto = $this->createUser(['first_name' => 'Djalma', 'last_name' => 'Martins']);
        $without = $this->createUser(['first_name' => 'Joana', 'last_name' => 'Lima']);
        $missing = $this->createUser();
        $this->pdo->prepare('UPDATE users SET photo = ? WHERE id = ?')->execute([$relative, $withPhoto]);
        $this->pdo->prepare('UPDATE users SET photo = ? WHERE id = ?')->execute(['images/nao-existe.jpg', $missing]);

        Avatar::fake(null);
        Avatar::preload([$withPhoto, $without, $missing]);
        $url = Avatar::url($withPhoto);
        self::assertNotNull($url);
        self::assertStringNotContainsString('avatar.jpg', (string)$url);
        self::assertNull(Avatar::url($without));
        self::assertNull(Avatar::url($missing), 'arquivo apagado volta às iniciais');
        self::assertStringContainsString('<img src="', Avatar::forUser($withPhoto, 'Djalma Martins', 'erp-avatar'));
        self::assertStringEndsWith('>JL</span>', Avatar::forUser($without, 'Joana Lima', 'erp-avatar'));
    }
}

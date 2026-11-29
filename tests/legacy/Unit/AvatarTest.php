<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Support\Avatar;

/** Avatar único (ADR 0699): foto do perfil quando existe, iniciais como reserva, em todo o sistema. */
final class AvatarTest extends TestCase
{
    protected function tearDown(): void
    {
        Avatar::fake(null);
        parent::tearDown();
    }

    public function testInitialsUseFirstAndLastName(): void
    {
        self::assertSame('DM', Avatar::initials('Djalma Martins'));
        self::assertSame('JL', Avatar::initials('  joão da silva lima '));
        self::assertSame('D', Avatar::initials('Djalma'));
        self::assertSame('ÁÉ', Avatar::initials('ána érica'));
        self::assertSame('?', Avatar::initials(''));
        self::assertSame('?', Avatar::initials(null));
    }

    public function testHtmlShowsInitialsWithoutPhoto(): void
    {
        $html = Avatar::html('Ana Nunes', null, 'erp-avatar');
        self::assertSame('<span class="cx-avatar erp-avatar" aria-hidden="true">AN</span>', $html);
    }

    public function testHtmlShowsEscapedPhotoWhenPresent(): void
    {
        $html = Avatar::html('Ana "x" <b>', 'https://erp.connect.lab/storage/cache/a.jpg?v="1"', 'chk-avatar', 'Ana <b>');
        self::assertStringContainsString('class="cx-avatar chk-avatar cx-avatar--photo"', $html);
        self::assertStringContainsString('title="Ana &lt;b&gt;"', $html);
        self::assertStringContainsString('<img src="https://erp.connect.lab/storage/cache/a.jpg?v=&quot;1&quot;" alt=""', $html);
        self::assertStringNotContainsString('<b>', $html);
    }

    public function testUrlLooksUpPhotosOnceAndFallsBackToInitials(): void
    {
        $calls = [];
        Avatar::fake(
            static function (array $ids) use (&$calls): array {
                $calls[] = $ids;
                return [7 => 'images/2026/11/profile-7.jpg', 9 => 'images/sumiu.jpg'];
            },
            static fn (string $photo): ?string => $photo === 'images/sumiu.jpg' ? null : 'https://x.test/thumb/' . basename($photo),
        );
        Avatar::preload([7, 8, '9', null, 0, 7]);
        self::assertSame('https://x.test/thumb/profile-7.jpg', Avatar::url(7));
        self::assertNull(Avatar::url(8), 'sem foto');
        self::assertNull(Avatar::url(9), 'arquivo que não existe mais volta às iniciais');
        self::assertNull(Avatar::url(null));
        self::assertNull(Avatar::url(0));
        self::assertCount(1, $calls, 'uma consulta só para a página');
        self::assertSame([7, 8, 9], $calls[0]);
        self::assertStringContainsString('<img src="https://x.test/thumb/profile-7.jpg"', Avatar::forUser(7, 'Ana Nunes', 'erp-avatar'));
        self::assertStringEndsWith('>AN</span>', Avatar::forUser(8, 'Ana Nunes', 'erp-avatar'));
    }

    public function testDatabaseErrorNeverBreaksThePage(): void
    {
        Avatar::fake(static function (): array {
            throw new \RuntimeException('sem banco');
        });
        self::assertNull(Avatar::url(5));
        self::assertStringEndsWith('>CM</span>', Avatar::forUser(5, 'Carla Melo'));
    }

    public function testForgetReloadsAfterPhotoChange(): void
    {
        $photo = 'images/a.jpg';
        Avatar::fake(static function (array $ids) use (&$photo): array {
            return $photo !== '' ? [3 => $photo] : [];
        }, static fn (string $p): string => '/t/' . $p);
        self::assertSame('/t/images/a.jpg', Avatar::url(3));
        $photo = '';
        self::assertSame('/t/images/a.jpg', Avatar::url(3), 'guardada durante a requisição');
        Avatar::forget(3);
        self::assertNull(Avatar::url(3));
    }

    public function testThumbRejectsPathTraversal(): void
    {
        self::assertNull(Avatar::thumb('../../.env'));
        self::assertNull(Avatar::thumb(''));
    }
}

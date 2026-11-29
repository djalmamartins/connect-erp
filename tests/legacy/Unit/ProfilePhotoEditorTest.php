<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Services\Erp\StaffAccounts;
use Source\Services\ProfilePhoto;
use Source\Support\PhotoEditor;

/** Câmera no avatar e ficha completa da equipe no ERP (ADR 0730). */
final class ProfilePhotoEditorTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private function file(string $path): string
    {
        return (string)file_get_contents($this->root() . '/' . $path);
    }

    public function testEditorWithoutPhotoOffersOnlyPutAPhoto(): void
    {
        $html = PhotoEditor::html(['name' => 'Ana <b>Souza</b>', 'photo' => null, 'class' => 'erp-avatar', 'csrf' => '<input type="hidden" name="csrf" value="t">',
            'action' => '/seguranca', 'fields' => ['action' => 'photo'], 'remove_fields' => ['action' => 'photo_remove']]);
        self::assertStringContainsString('data-photo-edit', $html);
        self::assertStringContainsString('class="cx-photo-edit__cam"', $html);
        self::assertStringContainsString('aria-haspopup="true" aria-expanded="false"', $html);
        self::assertStringContainsString('Colocar uma foto', $html);
        self::assertStringNotContainsString('Remover a foto', $html);
        self::assertStringNotContainsString('photo_remove', $html, 'sem foto não há o que remover');
        self::assertStringContainsString('enctype="multipart/form-data"', $html);
        self::assertStringContainsString('name="csrf" value="t"', $html);
        self::assertStringContainsString('accept="image/jpeg,image/png,image/webp"', $html);
        self::assertStringContainsString('data-cx-upload="off"', $html, 'a câmera não vira a área grande de envio');
        self::assertStringNotContainsString('<b>', $html, 'nome escapado');
    }

    public function testEditorWithPhotoOffersChangeAndRemove(): void
    {
        $html = PhotoEditor::html(['name' => 'Ana Souza', 'photo' => 'https://x.test/p.jpg', 'tone' => 'studio', 'self' => true,
            'action' => '/studio/user/3', 'remove_action' => '/perfil/foto/remover', 'fields' => ['action' => 'photo'], 'remove_fields' => ['action' => 'photo_remove'], 'max_mb' => 10]);
        self::assertStringContainsString('<img src="https://x.test/p.jpg"', $html);
        self::assertStringContainsString('Trocar a foto', $html);
        self::assertStringContainsString('Remover a foto', $html);
        self::assertStringContainsString('action="/perfil/foto/remover" data-photo-remove-form', $html);
        self::assertStringContainsString('value="photo_remove"', $html);
        self::assertStringContainsString('cx-photo-edit--studio', $html);
        self::assertStringContainsString('data-photo-whose="a sua foto"', $html);
        self::assertStringContainsString('data-photo-max-mb="10"', $html);
        self::assertStringContainsString('até 10 MB', $html);
    }

    public function testEditorThroughTheApi(): void
    {
        $html = PhotoEditor::html(['name' => 'Eva', 'photo' => 'https://x.test/e.jpg', 'api' => '/api/v1/erp-users/5/photo', 'remove_api' => '/api/v1/erp-users/5/photo/remove']);
        self::assertStringContainsString('data-photo-api="/api/v1/erp-users/5/photo"', $html);
        self::assertStringContainsString('data-photo-remove-api="/api/v1/erp-users/5/photo/remove"', $html);
        self::assertStringContainsString('data-photo-whose="a foto de Eva"', $html);
    }

    public function testPhotoRules(): void
    {
        $ok = ['tmp_name' => '/tmp/x', 'error' => UPLOAD_ERR_OK, 'size' => 1000];
        ProfilePhoto::check($ok, 'image/webp');
        foreach ([[[] , 'image/jpeg', 'Escolha uma foto'], [['error' => UPLOAD_ERR_NO_FILE] + $ok, 'image/jpeg', 'Escolha uma foto'],
            [['size' => ProfilePhoto::MAX_BYTES + 1] + $ok, 'image/jpeg', '3 MB'], [$ok, 'image/gif', 'JPG, PNG ou WebP'], [$ok, 'text/html', 'JPG, PNG ou WebP']] as [$file, $type, $message]) {
            try {
                ProfilePhoto::check($file, $type);
                self::fail('devia recusar ' . $type);
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString($message, $error->getMessage());
            }
        }
    }

    public function testPersonalRules(): void
    {
        self::assertSame(['datebirth' => '1990-05-12', 'genre' => 'female'], StaffAccounts::personal(['datebirth' => '1990-05-12', 'genre' => 'female'], '2026-11-29'));
        self::assertSame(['datebirth' => null, 'genre' => 'uninformed'], StaffAccounts::personal(['datebirth' => '', 'genre' => 'xx'], '2026-11-29'));
        foreach (['12/05/1990', '1990-02-30', '1899-12-31', '2026-11-30'] as $bad) {
            try {
                StaffAccounts::personal(['datebirth' => $bad], '2026-11-29');
                self::fail('devia recusar ' . $bad);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAddressRules(): void
    {
        $row = StaffAccounts::address(['code' => '30140-071', 'street' => ' Rua da Bahia <b>', 'number' => '10', 'district' => 'Centro', 'city' => 'Belo Horizonte', 'state' => 'mg']);
        self::assertSame('30140071', $row['code']);
        self::assertSame('Rua da Bahia', $row['street']);
        self::assertSame('MG', $row['state']);
        self::assertSame('Endereço principal', $row['description']);
        foreach ([['code' => '123'], ['state' => 'M1'], ['street' => ''], ['city' => '']] as $bad) {
            try {
                StaffAccounts::address($bad + ['code' => '30140071', 'street' => 'Rua', 'number' => '1', 'district' => 'Centro', 'city' => 'BH', 'state' => 'MG']);
                self::fail('devia recusar ' . json_encode($bad));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testBigPhotoPanelIsGoneEverywhere(): void
    {
        $studio = $this->file('container/cms/studio/v1/components/users/form.php');
        self::assertStringNotContainsString('FOTO PRIVADA', $studio);
        self::assertStringNotContainsString('studio-user-photo-panel', $studio);
        self::assertStringContainsString('PhotoEditor::html', $studio);
        self::assertStringNotContainsString('enctype="multipart/form-data"', $studio, 'o cadastro não envia mais arquivo');
        self::assertStringNotContainsString('erp-profile-photo', $this->file('container/erp/connect/v1/pages/auth/security.php'));
        self::assertStringContainsString('PhotoEditor::html', $this->file('container/erp/connect/v1/pages/auth/security.php'));
        self::assertStringContainsString('PhotoEditor::html', $this->file('container/app/connect/v1/pages/profile.php'));
        self::assertStringNotContainsString('<h2>Foto</h2>', $this->file('container/app/connect/v1/pages/profile.php'));
        self::assertStringContainsString('PhotoEditor::html', $this->file('container/erp/connect/v1/pages/settings/admin.php'));
        foreach (['container/erp/connect/v1/default.php', 'container/cms/studio/v1/layouts/studio.php', 'container/app/connect/v1/default.php'] as $layout) {
            self::assertStringContainsString('/container/shared/assets/avatar/photo-edit.js', $this->file($layout), $layout);
        }
        $js = $this->file('container/shared/assets/avatar/photo-edit.js');
        foreach (['window.ConnectPhotoEdit', "'Escape'", "'ArrowDown'", 'requestSubmit', "'X-CSRF-Token'", 'window.ErpUI.confirm', 'window.ConnectDialog.confirm'] as $needle) {
            self::assertStringContainsString($needle, $js, $needle);
        }
        self::assertStringContainsString('"photo_remove"', $this->file('source/Controllers/Studio/Studio.php'));
    }

    public function testApiRoutesAndContract(): void
    {
        $index = $this->file('index.php');
        foreach (['/erp-users/{id}/address', '/erp-users/{id}/photo', '/erp-users/{id}/photo/remove'] as $path) {
            self::assertStringContainsString('$route->post("' . $path . '"', $index, $path);
            self::assertStringContainsString('  ' . $path . ':', $this->file('docs/api/openapi.yaml'), $path);
        }
    }
}

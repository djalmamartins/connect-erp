<?php

declare(strict_types=1);

namespace Source\Services;

use InvalidArgumentException;
use Source\Models\User;
use Source\Support\Audit;
use Source\Support\Avatar;
use Source\Support\Upload;

/**
 * Foto do perfil da equipe (ADR 0699 e 0730): troca e remoção da users.photo num lugar só, usado por Minha conta no
 * ERP, pelo perfil do usuário no Studio/Help Desk e pela ficha da pessoa no ERP (Usuários do Sistema).
 *
 * JPG, PNG ou WebP até 3 MB, conferidos pelo conteúdo (finfo), regravados pelo envio de imagens de sempre (600 px, sem
 * EXIF). A foto anterior é apagada do disco. Quem pode mexer em quem é decidido por quem chama (a própria conta, o
 * Studio com users.manage e hierarquia, ou StaffAccounts::assertManageable).
 */
final class ProfilePhoto
{
    public const MAX_BYTES = 3145728;
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * Confere o arquivo enviado (regra pura, sem disco nem banco).
     *
     * @param array<string, mixed> $file item de $_FILES
     * @throws InvalidArgumentException com a mensagem para a pessoa
     */
    public static function check(array $file, ?string $detectedType = null): void
    {
        if ((string)($file['tmp_name'] ?? '') === '' || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Escolha uma foto em JPG, PNG ou WebP.');
        }
        if ((int)($file['size'] ?? 0) > self::MAX_BYTES) {
            throw new InvalidArgumentException('A foto deve ter no máximo 3 MB.');
        }
        $type = $detectedType ?? (string)(new \finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Envie uma foto em JPG, PNG ou WebP.');
        }
    }

    /**
     * Grava a foto nova da pessoa.
     *
     * @param array<string, mixed> $file item de $_FILES
     * @throws InvalidArgumentException
     */
    public static function replace(User $target, array $file, string $origin): void
    {
        self::check($file);
        $upload = new Upload();
        $path = $upload->image($file, 'profile-' . (int)$target->id . '-' . time(), 600);
        if (!$path) {
            throw new InvalidArgumentException('Não foi possível ler a foto. Tente outra imagem.');
        }
        self::store($target, (string)$path, $origin);
    }

    /**
     * Tira a foto: no lugar dela voltam as iniciais.
     *
     * @throws InvalidArgumentException quando a conta já está sem foto
     */
    public static function remove(User $target, string $origin): void
    {
        if (trim((string)($target->photo ?? '')) === '') {
            throw new InvalidArgumentException('A conta já está sem foto.');
        }
        self::store($target, '', $origin);
    }

    private static function store(User $target, string $path, string $origin): void
    {
        $old = trim((string)($target->photo ?? ''));
        $target->photo = $path;
        if (!$target->save()) {
            throw new InvalidArgumentException('Não foi possível salvar a foto. Tente de novo.');
        }
        if ($old !== '' && $old !== $path && !str_contains($old, '..')) {
            $oldFile = dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/' . ltrim($old, '/');
            if (is_file($oldFile)) {
                @unlink($oldFile);
            }
        }
        Avatar::forget((int)$target->id);
        Audit::record('update', 'users', (int)$target->id, ['photo' => $old !== ''], ['photo' => $path !== '', 'field' => 'photo', 'origin' => $origin]);
    }
}

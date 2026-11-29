<?php

declare(strict_types=1);

namespace Source\Support;

use PDO;
use Source\Core\Connect;

/**
 * Avatar único da pessoa em todo o sistema (ADR 0698): a foto do perfil quando existe e as iniciais
 * como reserva. É o mesmo círculo no ERP, no Studio, no Help Desk e no app web do morador; os apps
 * de celular recebem o endereço da foto pela API (campo photo) e fazem o mesmo.
 *
 * - A foto é a da conta da equipe (users.photo, enviada em Minha conta no ERP ou no Studio), sempre
 *   em miniatura quadrada gerada pelo image(). Foto apagada do disco ou que não abre volta às iniciais.
 * - A foto do morador continua só dele (ADR 0302): fica fora da pasta pública e não passa por aqui.
 * - Iniciais: primeira letra do primeiro e do último nome ("Djalma Martins" → "DM", "Djalma" → "D").
 * - Um pedido ao banco por pessoa na página, guardado durante a requisição; preload() busca várias de uma vez.
 *
 * As classes de cada tela (erp-avatar, chk-avatar, studio-erp-avatar...) continuam dando tamanho e cor;
 * a classe cx-avatar e container/shared/assets/avatar/avatar.css fazem a foto ocupar o círculo.
 */
final class Avatar
{
    public const SIZE = 160;

    /** @var array<int, ?string> endereço da miniatura por id de usuário (null = sem foto) */
    private static array $cache = [];

    /** @var (callable(list<int>): array<int, string>)|null busca users.photo por id (troca nos testes) */
    private static $lookup = null;

    /** @var (callable(string): ?string)|null caminho da foto → endereço da miniatura (troca nos testes) */
    private static $thumb = null;

    /** Iniciais do nome: primeira letra do primeiro e do último nome; "?" sem nome. */
    public static function initials(?string $name): string
    {
        $parts = preg_split('/\s+/u', trim((string)$name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($parts === []) {
            return '?';
        }
        $first = mb_substr($parts[0], 0, 1);
        $last = count($parts) > 1 ? mb_substr((string)end($parts), 0, 1) : '';
        return mb_strtoupper($first . $last);
    }

    /** Endereço da foto de quem tem conta, ou null (sem conta, sem foto ou foto que não abre). */
    public static function url(?int $userId): ?string
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }
        if (!array_key_exists($userId, self::$cache)) {
            self::preload([$userId]);
        }
        return self::$cache[$userId] ?? null;
    }

    /**
     * Busca as fotos de várias pessoas de uma vez (listas, quadro do checklist, conversa do chamado).
     *
     * @param iterable<int|string|null> $userIds
     */
    public static function preload(iterable $userIds): void
    {
        $ids = [];
        foreach ($userIds as $id) {
            $id = (int)$id;
            if ($id > 0 && !array_key_exists($id, self::$cache)) {
                $ids[$id] = $id;
            }
        }
        if ($ids === []) {
            return;
        }
        $ids = array_values($ids);
        foreach ($ids as $id) {
            self::$cache[$id] = null;
        }
        try {
            $photos = self::$lookup !== null ? (self::$lookup)($ids) : self::query($ids);
        } catch (\Throwable) {
            return; // sem banco ou erro: ficam as iniciais, a página nunca cai por causa da foto
        }
        foreach ($photos as $id => $photo) {
            if (!in_array((int)$id, $ids, true)) {
                continue;
            }
            self::$cache[(int)$id] = self::thumb((string)$photo);
        }
    }

    /** Miniatura de um caminho de users.photo (relativo à pasta de envios), ou null se o arquivo não existe. */
    public static function thumb(?string $photo): ?string
    {
        $photo = trim((string)$photo);
        if ($photo === '' || str_contains($photo, '..')) {
            return null;
        }
        try {
            if (self::$thumb !== null) {
                return (self::$thumb)($photo);
            }
            $file = dirname(__DIR__, 2) . '/' . CONF_UPLOAD_DIR . '/' . ltrim($photo, '/');
            if (!is_file($file)) {
                return null;
            }
            $url = image($photo, self::SIZE, self::SIZE);
            // image() devolve a figura padrão quando a miniatura falha: aí valem as iniciais.
            return $url !== null && !str_ends_with($url, '/assets/images/avatar.jpg') ? $url : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * O círculo pronto: <span class="cx-avatar $class"> com a foto ou as iniciais.
     *
     * @param string $class classes da tela (tamanho e cor), por exemplo "erp-avatar"
     * @param string $title texto ao passar o mouse (por exemplo o nome no quadro da equipe)
     */
    public static function html(?string $name, ?string $photoUrl, string $class = '', string $title = ''): string
    {
        $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $classes = trim('cx-avatar ' . $class . ($photoUrl !== null && $photoUrl !== '' ? ' cx-avatar--photo' : ''));
        $out = '<span class="' . $esc($classes) . '"' . ($title !== '' ? ' title="' . $esc($title) . '"' : '') . ' aria-hidden="true">';
        if ($photoUrl !== null && $photoUrl !== '') {
            $out .= '<img src="' . $esc($photoUrl) . '" alt="" loading="lazy" decoding="async">';
        } else {
            $out .= $esc(self::initials($name));
        }
        return $out . '</span>';
    }

    /** Atalho: círculo de quem tem conta, pelo id (foto) e pelo nome (iniciais). */
    public static function forUser(?int $userId, ?string $name, string $class = '', string $title = ''): string
    {
        return self::html($name, self::url($userId), $class, $title);
    }

    /**
     * Troca a busca no banco e a miniatura (testes). null volta ao normal. Sempre limpa o cache.
     *
     * @param (callable(list<int>): array<int, string>)|null $lookup
     * @param (callable(string): ?string)|null $thumb
     */
    public static function fake(?callable $lookup, ?callable $thumb = null): void
    {
        self::$lookup = $lookup;
        self::$thumb = $thumb;
        self::$cache = [];
    }

    /** Esquece as fotos guardadas (depois de trocar a própria foto, por exemplo). */
    public static function forget(?int $userId = null): void
    {
        if ($userId === null) {
            self::$cache = [];
            return;
        }
        unset(self::$cache[$userId]);
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private static function query(array $ids): array
    {
        $pdo = Connect::getInstance();
        if (!$pdo instanceof PDO) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT id, photo FROM users WHERE id IN ($marks) AND photo IS NOT NULL AND photo <> ''");
        $stmt->execute($ids);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $out[(int)$row['id']] = (string)$row['photo'];
        }
        return $out;
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Help;

use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Environments;
use Source\Services\SessionRevocation;
use Source\Support\Access;

/**
 * Quem vê cada parte da Central de Ajuda (ADR 0834, pedido do Djalma em 12/12/2026).
 *
 * Abertos a qualquer pessoa: App do morador (celular e web), Portaria, Ponto e o Site (proposta, chamado pelo
 * site, certidão, senha). ERP, Talk, Studio, SAC, Leituras, Meu Dia e o E-mail só aparecem para quem está logado
 * no ERP (permissão erp.access).
 *
 * A Central fica no host do site (www.) e o login do ERP no host erp., que não dividem a sessão. Quem abre a ajuda
 * pelo ERP passa pela troca de ambiente (/ambiente/support, código de uso único de 60 s) e ganha neste host só o
 * "passe da ajuda": a sessão guarda o id e o instante, sem login no site. O passe vale enquanto a conta continua
 * ativa, com erp.access e sem "sair de todos os lugares" (SessionRevocation). No host único (localhost) o login do
 * ERP já está na mesma sessão.
 */
final class HelpAccess
{
    public const SESSION_KEY = 'help_staff_pass';

    /** Sistemas abertos ao público (Systems::LIST). */
    public const PUBLIC_SYSTEMS = ['morador', 'morador-web', 'portaria', 'ponto', 'site'];

    private static ?bool $staff = null;

    public static function isPublicCategory(string $category): bool
    {
        return in_array(Systems::of($category), self::PUBLIC_SYSTEMS, true);
    }

    public static function isPublicSystem(string $system): bool
    {
        return in_array($system, self::PUBLIC_SYSTEMS, true);
    }

    /** A pessoa desta requisição vê os tutoriais internos? */
    public static function staff(): bool
    {
        if (self::$staff !== null) {
            return self::$staff;
        }
        try {
            $user = Auth::user();
            if ($user !== null && Access::can('erp.access', $user)) {
                return self::$staff = true;
            }
            return self::$staff = self::passUser() !== null;
        } catch (\Throwable) {
            return self::$staff = false;
        }
    }

    /** A categoria (chave/uri) pode ser vista por quem está na página agora? */
    public static function canSee(string $category): bool
    {
        return self::isPublicCategory($category) || self::staff();
    }

    /** Liga o passe da ajuda neste host para a conta (depois do código de uso único). */
    public static function grant(User $user): bool
    {
        if (!Auth::isActive($user) || !Access::can('erp.access', $user)) {
            return false;
        }
        (new Session())->regenerate()->set(self::SESSION_KEY, ['id' => (int)$user->id, 'at' => SessionRevocation::nowMs() + 1]);
        self::$staff = true;
        return true;
    }

    /**
     * Link da Central de Ajuda para usar dentro do ERP, do Studio e do SAC: no mesmo host vai direto; em outro host
     * passa pela troca de ambiente, que liga o passe da ajuda e abre o caminho pedido.
     */
    public static function link(string $path): string
    {
        return Environments::link('support', $path);
    }

    /** Só para os testes. */
    public static function reset(): void
    {
        self::$staff = null;
    }

    private static function passUser(): ?User
    {
        $session = new Session();
        if (!$session->has(self::SESSION_KEY)) {
            return null;
        }
        $pass = $session->{self::SESSION_KEY};
        $id = is_array($pass) ? (int)($pass['id'] ?? 0) : 0;
        $at = is_array($pass) ? (int)($pass['at'] ?? 0) : 0;
        $user = $id > 0 ? (new User())->findById($id) : null;
        if ($user === null || !Auth::isActive($user) || !Access::can('erp.access', $user)
            || (new SessionRevocation())->isRevoked($id, $at)) {
            $session->unset(self::SESSION_KEY);
            return null;
        }
        return $user;
    }
}

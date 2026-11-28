<?php

declare(strict_types=1);

namespace Source\Support;

use Source\Models\User;

/**
 * Quem entra no Studio e no SAC (Help Desk) e por onde (ADR 0691).
 *
 * - O SAC (/helpdesk) se abre com support.manage, sem precisar do Studio: todos os papéis da equipe atendem.
 * - O Studio (/studio) se abre com studio.access, que é liberado pessoa a pessoa junto com cada parte (Conteúdo,
 *   Visão geral, Gestão) na tela de usuários do ERP. Cada rota continua conferindo a permissão da própria parte.
 * - As rotas pessoais que o SAC também usa (sininho, busca, segurança da conta) aceitam qualquer um dos dois.
 * - A primeira tela é a primeira parte que a pessoa abre: quem só tem Conteúdo cai em Páginas, não num 403.
 */
final class StudioAccess
{
    public const STUDIO = 'studio.access';
    public const HELPDESK = 'support.manage';

    /** Partes do Studio na ordem do menu: [permissão, rota]. */
    public const HOMES = [
        ['dashboard.view', '/studio/dash'],
        ['pages.manage', '/studio/pages'],
        ['articles.manage', '/studio/blog/home'],
        ['media.manage', '/studio/media'],
        ['slides.manage', '/studio/slides'],
        ['testimonials.manage', '/studio/testimonials'],
        ['faqs.manage', '/studio/faqs'],
        ['reports.view', '/studio/reports'],
        ['notifications.manage', '/studio/notifications'],
        ['proposals.manage', '/studio/proposals'],
        ['users.manage', '/studio/users'],
        ['settings.manage', '/studio/settings'],
    ];

    /**
     * Pode entrar? (regra pura sobre um "can") $helpDesk = a rota é do SAC; $shared = rota pessoal que o SAC também usa.
     *
     * @param callable(string): bool $can
     */
    public static function canEnter(callable $can, bool $helpDesk, bool $shared = false): bool
    {
        if ($helpDesk) {
            return $can(self::HELPDESK);
        }
        return $can(self::STUDIO) || ($shared && $can(self::HELPDESK));
    }

    /**
     * Primeira tela (regra pura): a primeira parte do Studio que a pessoa abre; sem nenhuma, o SAC; sem nada, null.
     *
     * @param callable(string): bool $can
     */
    public static function home(callable $can): ?string
    {
        if ($can(self::STUDIO)) {
            foreach (self::HOMES as [$permission, $path]) {
                if ($can($permission)) {
                    return $path;
                }
            }
        }
        return $can(self::HELPDESK) ? '/helpdesk/tickets' : null;
    }

    /** @return callable(string): bool */
    public static function checker(?User $user): callable
    {
        return static fn (string $permission): bool => $user !== null && Access::can($permission, $user);
    }
}

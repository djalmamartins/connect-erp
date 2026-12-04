<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Quem é da equipe da Connect (teste do manual de produção, 01/12/2026): conta com papel que entra no ERP
 * (erp.access) ou o nível legado de administrador (users.level >= 5).
 *
 * Desde a ADR 0682 o Gerente, o Financeiro, o Operador, o Atendente e o Auxiliar administrativo têm users.level 2,
 * por isso a régua antiga "level >= 5" deixava a Bianca e o Felipe fora das listas de responsável (checklist,
 * vistoria, chamados, responsável financeiro) e do Meu Dia. Uma régua só, a mesma da busca de pessoas
 * (PeopleSuggest): morador e imobiliária nunca entram, porque não têm erp.access.
 */
final class TeamMembers
{
    public const LEGACY_LEVEL = 5;

    /** Condição SQL para a tabela users com o apelido $alias (sem parâmetros, pode entrar em qualquer WHERE). */
    public static function sql(string $alias = 'users'): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $alias)) {
            throw new \InvalidArgumentException('Apelido inválido.');
        }
        return "({$alias}.level >= " . self::LEGACY_LEVEL . " OR EXISTS (SELECT 1 FROM access_user_roles tm_ur
            JOIN access_role_permissions tm_rp ON tm_rp.role_id = tm_ur.role_id JOIN access_permissions tm_p ON tm_p.id = tm_rp.permission_id
            WHERE tm_ur.user_id = {$alias}.id AND tm_p.slug = 'erp.access'))";
    }
}

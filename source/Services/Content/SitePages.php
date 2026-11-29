<?php

declare(strict_types=1);

namespace Source\Services\Content;

/**
 * Páginas do site criadas no Studio (ADR 0712): abrem no site, em /{endereço}, quando nenhuma rota fixa usa esse
 * endereço. O Studio recusa os endereços reservados abaixo, porque neles a rota fixa ganharia e a página não abriria.
 */
final class SitePages
{
    /** Primeiro pedaço das rotas fixas do site e dos outros sistemas no host único. */
    public const RESERVED = [
        'api', 'app', 'artigos', 'convite', 'cookies', 'erp', 'forget', 'helpdesk', 'ops', 'prestacao', 'reset',
        'sitemap', 'solicite-sua-proposta', 'studio', 'suporte', 'talk', 'verificar', 'verificar-certidao-debitos',
        'login', 'sair', 'shared', 'storage', 'container', 'vendor', 'public', 'assets', 'p',
    ];

    public static function reserved(string $uri): bool
    {
        return in_array($uri, self::RESERVED, true);
    }

    /** Endereço da página no site (no host do Studio aponta para www.<domínio>, nunca para o próprio Studio). */
    public static function url(string $uri): string
    {
        return site_url('/' . ltrim($uri, '/'));
    }
}

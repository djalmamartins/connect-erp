<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * ADR 0813: em produção o ERP mora em www.<domínio>/erp. Todo link absoluto do sistema usa o domínio do site
 * (CONF_URL_SSL, www.), e no host erp. o login mandava o POST para www. (CORS) e o "/" ia para www./login (404).
 * Páginas abertas em erp.<domínio> (GET/HEAD, fora de /api/) vão para www.<domínio>/erp com o mesmo caminho.
 * POST e a API continuam respondendo no host erp. (integrações e o Talk não quebram). No lab nada muda.
 */
final class ErpHostRedirect
{
    /** Destino do redirecionamento ou null (regra pura). */
    public static function target(string $method, string $host, string $uri, string $siteBase, bool $local): ?string
    {
        if ($local || !in_array(strtoupper($method), ['GET', 'HEAD'], true)) {
            return null;
        }
        $site = rtrim($siteBase, '/');
        $domain = (string)preg_replace('/^www\./', '', strtolower((string)parse_url($site, PHP_URL_HOST)));
        $host = strtolower((string)preg_replace('/:\d+$/', '', trim($host)));
        if ($domain === '' || $host !== 'erp.' . $domain) {
            return null;
        }
        $path = '/' . ltrim($uri === '' ? '/' : $uri, '/');
        if (preg_match('#^/api(/|$)#', $path)) {
            return null;
        }
        if (!preg_match('#^/erp(/|\?|$)#', $path)) {
            $path = '/erp' . ($path === '/' ? '' : $path);
        }
        return $site . $path;
    }

    public static function handle(): void
    {
        $target = self::target((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), (string)($_SERVER['HTTP_HOST'] ?? ''),
            (string)($_SERVER['REQUEST_URI'] ?? '/'), defined('CONF_URL_SSL') ? (string)CONF_URL_SSL : '', is_local_host());
        if ($target !== null) {
            header('Location: ' . $target, true, 301);
            exit;
        }
    }
}

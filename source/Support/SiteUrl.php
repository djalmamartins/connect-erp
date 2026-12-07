<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Endereço do site usado em todo link absoluto (ADR 0767, 06/12/2026): e-mails (convite, senha, boleto,
 * atraso, prestação de contas, comunicado), link impresso nos documentos e rodapé dos e-mails.
 *
 * Antes, a base vinha só de Studio > Configurações (site_domain_ssl), que guarda o domínio de produção.
 * Numa requisição do lab o url() já usava o host da requisição, mas o envio pela fila roda no scheduler,
 * sem host: o convite enviado no lab levava para connectcondominios.com.br e dava 404.
 *
 * Regra: na produção vale o domínio do Studio (como sempre). Fora dela (lab), vale o APP_URL do .env,
 * levado ao host do site (erp./studio./app./talk./email. viram www.), porque o convite, a senha e o
 * app do morador moram no host do site (/convite, /forget, /app). Sem APP_URL, o domínio do Studio.
 */
final class SiteUrl
{
    public const FALLBACK = 'https://www.connectcondominios.com.br';

    /** Regra pura: base do site sem barra no fim. */
    public static function resolve(string $appEnv, string $appUrl, string $stored): string
    {
        $stored = rtrim(trim($stored), '/');
        $base = $stored !== '' ? $stored : self::FALLBACK;
        $env = strtolower(trim($appEnv));
        if ($env === 'production' || $env === 'testing') {
            return $base;
        }
        $lab = self::siteHost($appUrl);
        return $lab ?? $base;
    }

    /** "https://erp.connect.lab/x" → "https://www.connect.lab"; inválido ou vazio = null. */
    public static function siteHost(string $url): ?string
    {
        $parts = parse_url(trim($url));
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || !preg_match('/^[a-z0-9.-]+$/', $host)) {
            return null;
        }
        $host = (string)preg_replace('/^(?:erp|studio|app|talk|email)\.(?=[a-z0-9-]+\.)/', 'www.', $host);
        $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        return $scheme . '://' . $host . $port;
    }
}

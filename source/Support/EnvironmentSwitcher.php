<?php

declare(strict_types=1);

namespace Source\Support;

use Source\Models\User;
use Source\Services\Environments;

/**
 * Alternador de ambientes único (ADR 0627): o mesmo botão e o mesmo painel "Ambientes Connect" no
 * ERP, no Studio e no Help Desk. Quem vê cada item e para onde ele leva continua com
 * Source\Services\Environments (ADR 0034); aqui só fica o desenho, igual em todos os sistemas.
 *
 * Estilo e comportamento: container/shared/assets/envswitch/envswitch.css e envswitch.js.
 * A cor de destaque vem do data-environment do componente (ERP verde, Studio roxo, Help Desk azul).
 */
final class EnvironmentSwitcher
{
    /**
     * Ícone real de cada sistema (ADR 0711): o favicon do ERP, do Studio e do site, e o ícone dos apps
     * do SAC, do morador, do Talk e do E-mail (ADR 0720). Ficam em container/shared/assets/envswitch/icons/.
     */
    public const ICON_FILES = [
        'studio' => 'studio.svg',
        'erp' => 'erp.svg',
        'helpdesk' => 'helpdesk.png',
        'residents' => 'residents.png',
        'talk' => 'talk.png',
        'email' => 'email.png',
        'support' => 'support.svg',
        'site' => 'site.svg',
    ];

    public const ICON_DIR = '/container/shared/assets/envswitch/icons/';

    private const CHEVRON = '<path d="m6.5 9.5 5.5 5.5 5.5-5.5"/>';

    /**
     * Cabeçalho do ambiente atual (rótulo pequeno + nome) e o painel com os ambientes do usuário.
     *
     * @param string $current ambiente atual: 'erp', 'studio' ou 'helpdesk'
     * @param string $kicker  linha pequena do botão (ex.: "ERP", "CMS", "Atendimento")
     * @param string $name    nome do sistema no botão (ex.: "Connect ERP")
     */
    public static function render(?User $user, string $current, string $kicker, string $name, ?string $host = null): string
    {
        return self::markup(Environments::menu($user, $current, $host), $current, $kicker, $name, url(self::ICON_DIR));
    }

    /**
     * HTML a partir de itens prontos (o mesmo formato de Environments::menu()).
     *
     * @param list<array{key:string,label:string,description:string,href:string,current:bool}> $items
     * @param string $iconBase endereço da pasta dos ícones (render() usa url(ICON_DIR))
     */
    public static function markup(array $items, string $current, string $kicker, string $name, string $iconBase = self::ICON_DIR): string
    {
        $iconBase = rtrim($iconBase, '/') . '/';
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $panelId = 'cx-envswitch-panel';
        $html = '<div class="cx-envswitch" data-cx-envswitch data-environment="' . $e($current) . '">'
            . '<button type="button" class="cx-envswitch__toggle" aria-haspopup="true" aria-expanded="false" aria-controls="' . $panelId . '" title="Trocar de ambiente">'
            . '<span class="cx-envswitch__context"><small>' . $e($kicker) . '</small><strong>' . $e($name) . '</strong></span>'
            . self::svg(self::CHEVRON, 'cx-envswitch__chevron')
            . '</button>'
            . '<nav class="cx-envswitch__panel" id="' . $panelId . '" aria-label="Ambientes Connect" hidden>'
            . '<small class="cx-envswitch__title">Ambientes Connect</small>';
        foreach ($items as $item) {
            $isCurrent = (bool)($item['current'] ?? false);
            $html .= '<a class="cx-envswitch__item' . ($isCurrent ? ' is-current' : '') . '" href="' . $e((string)$item['href']) . '"'
                // Outro sistema abre em nova aba (ADR 0739); o atual fica na mesma.
                . ($isCurrent ? ' aria-current="page"' : ' target="_blank" rel="noopener"') . ' data-environment="' . $e((string)$item['key']) . '">'
                . self::icon($iconBase, (string)$item['key'])
                . '<span><strong>' . $e((string)$item['label']) . '</strong><small>' . $e((string)$item['description']) . '</small></span>'
                . ($isCurrent ? '<em>Atual</em>' : '')
                . '</a>';
        }
        return $html . '</nav></div>';
    }

    private static function icon(string $base, string $key): string
    {
        $file = self::ICON_FILES[$key] ?? self::ICON_FILES['site'];
        $version = @filemtime(dirname(__DIR__, 2) . self::ICON_DIR . $file);
        $src = $base . $file . ($version ? '?v=' . $version : '');
        return '<img class="cx-envswitch__icon" src="' . htmlspecialchars($src, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" width="30" height="30" alt="" decoding="async">';
    }

    private static function svg(string $paths, string $class): string
    {
        return '<svg class="' . $class . '" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
    }
}

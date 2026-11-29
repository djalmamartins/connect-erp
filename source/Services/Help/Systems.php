<?php

declare(strict_types=1);

namespace Source\Services\Help;

/**
 * Sistemas da Central de Ajuda (ADR 0719): a pessoa escolhe primeiro o sistema (ERP, app do morador, portaria...)
 * e vê só os assuntos dele em "Explore por assunto". A categoria que não está aqui fica no ERP.
 */
final class Systems
{
    /** chave => [título, ícone, categorias] */
    public const LIST = [
        'erp' => ['ERP', 'grid-outline', []],
        'morador' => ['App do morador', 'home-outline', ['app-morador']],
        'portaria' => ['Portaria', 'shield-checkmark-outline', ['app-portaria']],
        'ponto' => ['Ponto', 'finger-print-outline', ['app-ponto']],
        'leituras' => ['Leituras', 'speedometer-outline', ['app-leituras']],
        'meu-dia' => ['Meu Dia', 'calendar-outline', ['app-meu-dia']],
        'sac' => ['SAC', 'headset-outline', ['app-sac', 'sac-por-dentro']],
        'studio' => ['Studio', 'create-outline', ['studio']],
        'talk' => ['Talk', 'chatbubbles-outline', ['talk']],
        'site' => ['Site', 'globe-outline', ['site-e-atendimento']],
    ];

    public static function of(string $category): string
    {
        foreach (self::LIST as $key => [, , $categories]) {
            if (in_array($category, $categories, true)) {
                return $key;
            }
        }
        return 'erp';
    }

    public static function valid(?string $key): ?string
    {
        $key = (string)$key;
        return isset(self::LIST[$key]) ? $key : null;
    }
}

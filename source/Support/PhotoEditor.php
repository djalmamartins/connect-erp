<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Câmera no avatar (ADR 0730): a foto do perfil é trocada ou removida clicando na câmera pequena do avatar do topo,
 * sem o quadro grande de envio. Um componente só para o ERP (Minha conta e a ficha da pessoa), o Studio, o Help Desk
 * e o app web do morador. O comportamento fica em container/shared/assets/avatar/photo-edit.js e o visual em
 * avatar.css, carregados pelos layouts.
 *
 * Dois jeitos de salvar:
 *  - formulário (padrão): dois <form> POST escondidos, um com o arquivo e outro para remover, para a rota de cada tela
 *    (o Studio envia por AJAX como os outros formulários dele; ERP e app, POST/redirect/GET);
 *  - API (opção api): envio multipart para a URL da API REST com o CSRF no cabeçalho; remover é POST na remove_api.
 *
 * Opções: name, photo (URL ou null), class (classe do avatar da tela), csrf (HTML do campo), action (URL do POST),
 * remove_action (POST do remover, se for outro), fields (campos escondidos do envio), remove_fields (do remover), api,
 * remove_api, self (true = a própria conta), tone (studio|erp|app), max_mb (padrão 3) e hint (texto do menu).
 */
final class PhotoEditor
{
    private static int $count = 0;

    private const CAMERA = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>';
    private const TRASH = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></svg>';

    /** @param array<string, mixed> $o */
    public static function html(array $o): string
    {
        $e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $name = trim((string)($o['name'] ?? ''));
        $photo = isset($o['photo']) && is_string($o['photo']) && $o['photo'] !== '' ? $o['photo'] : null;
        $self = (bool)($o['self'] ?? false);
        $whose = $self ? 'a sua foto' : 'a foto de ' . ($name !== '' ? $name : 'esta pessoa');
        $tone = in_array($o['tone'] ?? '', ['studio', 'erp', 'app'], true) ? (string)$o['tone'] : 'erp';
        $id = 'cx-photo-' . (++self::$count);
        $csrf = (string)($o['csrf'] ?? '');
        $hidden = static function (array $fields) use ($e): string {
            $html = '';
            foreach ($fields as $k => $v) {
                $html .= '<input type="hidden" name="' . $e($k) . '" value="' . $e($v) . '">';
            }
            return $html;
        };
        $api = (string)($o['api'] ?? '');
        $attrs = ' data-photo-edit data-photo-whose="' . $e($whose) . '" data-photo-max-mb="' . max(1, (int)($o['max_mb'] ?? 3)) . '"';
        if ($api !== '') {
            $attrs .= ' data-photo-api="' . $e($api) . '" data-photo-remove-api="' . $e((string)($o['remove_api'] ?? '')) . '"';
        }

        $html = '<div class="cx-photo-edit cx-photo-edit--' . $tone . '"' . $attrs . '>';
        $html .= Avatar::html($name, $photo, (string)($o['class'] ?? ''));
        $html .= '<button type="button" class="cx-photo-edit__cam" aria-haspopup="true" aria-expanded="false" aria-controls="' . $id . '-menu"'
            . ' aria-label="' . $e(($photo !== null ? 'Trocar ou remover ' : 'Colocar ') . $whose) . '" title="' . $e($photo !== null ? 'Trocar ou remover a foto' : 'Colocar uma foto') . '">' . self::CAMERA . '</button>';
        $html .= '<div class="cx-photo-edit__menu" id="' . $id . '-menu" hidden>';
        $html .= '<button type="button" data-photo-pick>' . self::CAMERA . '<span>' . ($photo !== null ? 'Trocar a foto' : 'Colocar uma foto') . '</span></button>';
        if ($photo !== null) {
            $html .= '<button type="button" class="is-danger" data-photo-remove>' . self::TRASH . '<span>Remover a foto</span></button>';
        }
        $maxMb = max(1, (int)($o['max_mb'] ?? 3));
        $hint = (string)($o['hint'] ?? 'JPG, PNG ou WebP até ' . $maxMb . ' MB. A foto é salva na hora.');
        $html .= '<small>' . $e($hint) . '</small></div>';
        $html .= '<form class="cx-photo-edit__form" method="post" action="' . $e((string)($o['action'] ?? '')) . '" enctype="multipart/form-data" data-photo-form>'
            . $csrf . $hidden((array)($o['fields'] ?? []))
            . '<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-photo-input data-cx-upload="off" tabindex="-1" aria-hidden="true">'
            . '</form>';
        if ($photo !== null) {
            $html .= '<form class="cx-photo-edit__form" method="post" action="' . $e((string)($o['remove_action'] ?? $o['action'] ?? '')) . '" data-photo-remove-form>'
                . $csrf . $hidden((array)($o['remove_fields'] ?? [])) . '</form>';
        }
        return $html . '</div>';
    }
}

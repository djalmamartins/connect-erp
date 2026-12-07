<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Texto de formulário sem acento virando entidade HTML (ADR 0779).
 *
 * O FILTER_SANITIZE_FULL_SPECIAL_CHARS do PHP é um htmlentities(): "Marília" era gravado como
 * "Mar&iacute;lia", e toda tela que escapa o nome (Help Desk, app do SAC, API) mostrava a entidade.
 * Aqui fica só o escape dos cinco caracteres perigosos (& < > " '), como antes, e o acento
 * volta a ser letra. Também desfaz as entidades de letra já gravadas.
 */
final class TextEntities
{
    /** Escapa só & < > " ' (sem tocar no acento) e conserta a letra que veio como entidade. */
    public static function clean(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map([self::class, 'clean'], $value);
        }
        // Como o filtro antigo: null e false viram "", true vira "1" (coluna NOT NULL continua recebendo texto).
        if ($value === null || $value === false) {
            return '';
        }
        if (!is_scalar($value)) {
            return '';
        }
        return htmlspecialchars(self::decodeLetters((string)$value), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8', false);
    }

    /** @param array<array-key, mixed> $data */
    public static function cleanArray(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $clean[$key] = self::clean($value);
        }
        return $clean;
    }

    /**
     * Troca por letra só as entidades que representam letra ou símbolo comum ("&iacute;", "&#237;", "&ordm;").
     * As de & < > " ' continuam como estão, para não abrir HTML em tela que imprime o valor cru.
     */
    public static function decodeLetters(string $text): string
    {
        if (!str_contains($text, '&')) {
            return $text;
        }
        // Escapado duas vezes ("Mar&amp;iacute;lia"): volta a ser a entidade de letra e cai na troca abaixo.
        $text = (string)preg_replace_callback('/&amp;((?:[A-Za-z][A-Za-z0-9]{1,31}|#[0-9]{2,7}|#[xX][0-9A-Fa-f]{2,6});)/', static function (array $m): string {
            return self::decodeLetters('&' . $m[1]) === '&' . $m[1] ? $m[0] : '&' . $m[1];
        }, $text);
        return (string)preg_replace_callback('/&(?:[A-Za-z][A-Za-z0-9]{1,31}|#[0-9]{2,7}|#[xX][0-9A-Fa-f]{2,6});/', static function (array $m): string {
            $decoded = html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $m[0] || in_array($decoded, ['&', '<', '>', '"', "'"], true)) {
                return $m[0];
            }
            // Só caractere visível fora do ASCII (letra acentuada, º, ª, °, ...): controle e espaço especial ficam como estão.
            if (mb_strlen($decoded, 'UTF-8') !== 1 || mb_ord($decoded, 'UTF-8') < 0xA1) {
                return $m[0];
            }
            return $decoded;
        }, $text);
    }

    /** Tem entidade de letra para consertar? */
    public static function hasLetterEntity(string $text): bool
    {
        return self::decodeLetters($text) !== $text;
    }
}

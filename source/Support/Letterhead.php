<?php

declare(strict_types=1);

namespace Source\Support;

use Dompdf\Dompdf;
use setasign\Fpdi\Fpdi;
use Source\Services\Erp\ListDocument;

/**
 * Papel timbrado padrão da Connect (ADR 0754, aprovado pelo Djalma em 02/12/2026), usado em tudo que o sistema
 * imprime: fundo branco, logo dourada à esquerda, razão social e CNPJ à direita, fio dourado fino embaixo; no rodapé,
 * fio dourado fino, razão social e CNPJ, endereço, e telefone, e-mail e site, tudo em cinza, com o número da página à
 * direita. Sem marca de fundo (o Djalma pediu para tirar o símbolo grande em 04/12/2026).
 *
 * Os dados vêm de ListDocument::issuer() (Studio > Configurações, com a reserva do código); telefone e e-mail são os
 * que o Djalma passou em 02/12 (o telefone do Studio vale quando estiver preenchido).
 */
final class Letterhead
{
    public const PHONE = '(31) 97147-2258';
    public const EMAIL = 'sac@connectcondominios.com.br';
    public const GOLD = '#c5a131';
    public const INK = '#0d2e27';
    public const GRAY = '#5f6663';

    /** Fio do rodapé e linhas de texto, em pt a partir do pé da folha (dompdf usa pt; A4 = 595 x 842). */
    private const FOOT_LINE = 50.0;
    private const FOOT_TEXT = [44.0, 35.0, 26.0];
    /** Margem de baixo que deixa o rodapé livre (px do CSS; 1 px = 0,75 pt). */
    public const BOTTOM_MARGIN_PX = 80;

    /** @return array{name:string, document:string, address:string, site:string, phone:string, email:string} */
    public static function company(): array
    {
        $issuer = ListDocument::issuer();
        $phone = defined('CONF_SITE_PHONE') ? trim((string)CONF_SITE_PHONE) : '';
        return $issuer + ['phone' => $phone !== '' ? $phone : self::PHONE, 'email' => self::EMAIL];
    }

    /** As três linhas do rodapé (regra pura, também usadas pelo rodapé do Imprimir do navegador). @return list<string> */
    public static function footerLines(): array
    {
        $c = self::company();
        return [
            $c['name'] . '  ·  CNPJ ' . $c['document'],
            $c['address'],
            'Tel. ' . $c['phone'] . '  ·  ' . $c['email'] . '  ·  ' . $c['site'],
        ];
    }

    public static function logo(): string
    {
        return ListDocument::logo();
    }

    /** CSS do cabeçalho (dompdf: tabelas, sem flex). Logo com 54 px: maior, a lista em PDF não cabe 17 linhas por folha. */
    public static function css(): string
    {
        return '.lh-top{width:100%;border-collapse:collapse;border-bottom:.6pt solid ' . self::GOLD . ';margin:0 0 6px}'
            . '.lh-top td{border:0;padding:0 0 9px;vertical-align:middle;background:none}.lh-top .lh-logo{height:54px;width:auto}'
            . '.lh-top .lh-co{text-align:right;font-family:"DejaVu Sans",sans-serif;line-height:1.35}'
            . '.lh-top .lh-co strong{display:block;font-size:10.5px;color:' . self::INK . ';letter-spacing:.2px}'
            . '.lh-top .lh-co span{display:block;font-size:9px;color:' . self::GRAY . '}';
    }

    /** Cabeçalho: logo à esquerda, razão social e CNPJ à direita, fio dourado fino embaixo. */
    public static function head(): string
    {
        $e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $c = self::company();
        $logo = self::logo();
        return '<table class="lh-top" role="presentation"><tr><td>'
            . ($logo !== '' ? '<img class="lh-logo" src="' . $logo . '" alt="' . $e($c['name']) . '">' : '<strong>' . $e($c['name']) . '</strong>')
            . '</td><td class="lh-co"><strong>' . $e($c['name']) . '</strong><span>CNPJ ' . $e($c['document']) . '</span></td></tr></table>';
    }

    /** Rodapé em cada página do dompdf: fio dourado, três linhas cinza e o número da página à direita. */
    public static function footer(Dompdf $dompdf, bool $pageNumber = true, int $pageOffset = 0): void
    {
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans');
        [$width, $height] = [$canvas->get_width(), $canvas->get_height()];
        $left = 30.0;
        $gray = [0.37, 0.40, 0.39];
        $canvas->page_line($left, $height - self::FOOT_LINE, $width - $left, $height - self::FOOT_LINE, [0.77, 0.63, 0.19], 0.5);
        foreach (self::footerLines() as $i => $line) {
            $canvas->page_text($left, $height - self::FOOT_TEXT[$i], $line, $font, 6.5, $gray);
        }
        if (!$pageNumber) {
            return;
        }
        $canvas->page_script(static function (int $page, int $pages, $canvas, $metrics) use ($font, $width, $height, $left, $gray, $pageOffset): void {
            $text = 'Página ' . ($page + $pageOffset);
            $canvas->text($width - $left - $metrics->getTextWidth($text, $font, 6.5), $height - self::FOOT_TEXT[0], $text, $font, 6.5, $gray);
        });
    }

    /**
     * O mesmo rodapé numa página juntada pelo FPDI (comprovante anexado): faixa branca, fio, linhas e página.
     * $full = false só escreve o número (a página já tem o rodapé do dompdf).
     * @param array{width:float|int, height:float|int} $size em mm
     */
    public static function stamp(Fpdi $fpdi, array $size, bool $full): void
    {
        $mm = static fn (float $pt): float => $pt * 25.4 / 72;
        [$w, $h] = [(float)$size['width'], (float)$size['height']];
        $left = $mm(30.0);
        $fpdi->SetFont('Helvetica', '', 6.5);
        $fpdi->SetTextColor(95, 102, 99);
        $baseline = static fn (float $top): float => $h - $mm($top) + $mm(5.2);
        if ($full) {
            $fpdi->SetFillColor(255, 255, 255);
            $fpdi->Rect(0, $h - $mm(self::FOOT_LINE + 2), $w, $mm(self::FOOT_LINE + 2), 'F');
            $fpdi->SetDrawColor(197, 161, 49);
            $fpdi->SetLineWidth(0.18);
            $fpdi->Line($left, $h - $mm(self::FOOT_LINE), $w - $left, $h - $mm(self::FOOT_LINE));
            foreach (self::footerLines() as $i => $line) {
                $fpdi->Text($left, $baseline(self::FOOT_TEXT[$i]), self::latin1($line));
            }
        }
        $number = self::latin1('Página ' . $fpdi->PageNo());
        $fpdi->Text($w - $left - $fpdi->GetStringWidth($number), $baseline(self::FOOT_TEXT[0]), $number);
    }

    /** FPDF com fonte padrão escreve em Latin-1. */
    private static function latin1(string $text): string
    {
        return (string)(iconv('UTF-8', 'windows-1252//TRANSLIT', $text) ?: $text);
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use Dompdf\Dompdf;
use Dompdf\Options;
use Source\Support\Letterhead;

/**
 * Lista de presença da assembleia em papel timbrado (ADR 0825), regra pura.
 *
 *  - sign (presencial): Unidade, Nome e Assinatura, para imprimir e levar à assembleia;
 *  - online (Google Meet): Unidade, Nome, Documento, Data, Hora, Tempo de chamada e Votação, no modelo que a Connect já
 *    registra em cartório com a ata.
 *
 * As unidades vêm agrupadas pelo bloco ("Único" sem bloco), uma linha por proprietário e inquilino; unidade sem ninguém
 * presente continua na lista, em branco. Tudo à esquerda (ADR 0768: não há dinheiro). No fim, as assinaturas da mesa.
 */
final class AssemblyAttendanceSheet
{
    public const MODES = ['presencial' => 'PRESENCIAL', 'virtual' => 'ONLINE', 'hibrida' => 'HÍBRIDA'];
    public const KINDS = ['ordinaria' => 'ORDINÁRIA', 'extraordinaria' => 'EXTRAORDINÁRIA'];
    public const TAGS = ['owner' => 'Proprietário', 'tenant' => 'Inquilino'];
    /** Linhas em branco no fim da lista para assinar (procurador, visitante com direito a voz). */
    public const BLANK_ROWS = 4;

    private const UNITS = ['', 'UM', 'DOIS', 'TRÊS', 'QUATRO', 'CINCO', 'SEIS', 'SETE', 'OITO', 'NOVE', 'DEZ', 'ONZE', 'DOZE', 'TREZE', 'QUATORZE',
        'QUINZE', 'DEZESSEIS', 'DEZESSETE', 'DEZOITO', 'DEZENOVE'];
    private const TENS = ['', '', 'VINTE', 'TRINTA', 'QUARENTA', 'CINQUENTA', 'SESSENTA', 'SETENTA', 'OITENTA', 'NOVENTA'];
    private const MONTHS = ['', 'JANEIRO', 'FEVEREIRO', 'MARÇO', 'ABRIL', 'MAIO', 'JUNHO', 'JULHO', 'AGOSTO', 'SETEMBRO', 'OUTUBRO', 'NOVEMBRO', 'DEZEMBRO'];

    /** Número de 1 a 99 por extenso, em maiúsculas (regra pura). */
    public static function words(int $n): string
    {
        if ($n < 1 || $n > 99) {
            return (string)$n;
        }
        if ($n < 20) {
            return self::UNITS[$n];
        }
        return self::TENS[intdiv($n, 10)] . ($n % 10 > 0 ? ' E ' . self::UNITS[$n % 10] : '');
    }

    /** "AOS NOVE DIAS DO MÊS DE DEZEMBRO DE DOIS MIL E VINTE E SEIS" (regra pura). */
    public static function dateWords(string $date): string
    {
        $t = strtotime($date);
        if ($t === false) {
            return '';
        }
        $day = (int)date('j', $t);
        $year = (int)date('Y', $t);
        $rest = $year % 1000;
        $yearWords = ($year >= 2000 && $year < 3000) ? 'DOIS MIL' . ($rest > 0 ? ' E ' . self::words($rest) : '') : (string)$year;
        return ($day === 1 ? 'AO PRIMEIRO DIA' : 'AOS ' . self::words($day) . ' DIAS') . ' DO MÊS DE ' . self::MONTHS[(int)date('n', $t)] . ' DE ' . $yearWords;
    }

    /** Unidade como no modelo: "Apto 101" no apartamento numerado; senão o número cadastrado (regra pura). */
    public static function unitLabel(string $type, string $number): string
    {
        $number = trim($number);
        return $type === 'apartamento' && preg_match('/^\d/', $number) ? 'Apto ' . $number : $number;
    }

    /**
     * Título da lista (regra pura).
     *
     * @param array{kind:string, mode:string, condominium_name:?string} $assembly
     */
    public static function title(array $assembly, string $kind, ?string $cnpj, string $date): string
    {
        $mode = $kind === 'online' ? 'ONLINE' : (self::MODES[$assembly['mode']] ?? '');
        $head = $kind === 'online' ? 'LISTA DE PRESENÇA - ATA DE ASSEMBLEIA GERAL ' : 'LISTA DE PRESENÇA - ASSEMBLEIA GERAL ';
        $title = $head . (self::KINDS[$assembly['kind']] ?? '') . ' ' . $mode . ' DO CONDOMÍNIO ' . mb_strtoupper((string)($assembly['condominium_name'] ?? ''), 'UTF-8');
        if ($cnpj !== null && $cnpj !== '') {
            $title .= ' CNPJ: ' . $cnpj;
        }
        return $title . ', ' . ($kind === 'online' ? 'REALIZADA ' : 'CONVOCADA PARA ') . self::dateWords($date);
    }

    /**
     * HTML da folha (público para o teste).
     *
     * @param array{title:string, facts:list<array{0:string,1:string}>, groups:list<array{block:string, rows:list<array<string,string>>}>, signatures?:list<string>} $doc
     * @param string $kind sign | online
     */
    public static function html(array $doc, string $kind): string
    {
        $e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $columns = $kind === 'online'
            ? ['unit' => ['Unidade', 12], 'name' => ['Nome', 32], 'document' => ['Documento', 15], 'date' => ['Data', 11], 'time' => ['Hora', 8],
                'duration' => ['Tempo de chamada', 12], 'vote' => ['Votação', 10]]
            : ['unit' => ['Unidade', 14], 'name' => ['Nome', 40], 'sign' => ['Assinatura', 46]];
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><style>'
            . '@page{margin:34px 40px ' . Letterhead::BOTTOM_MARGIN_PX . 'px}body{font-family:"DejaVu Sans",sans-serif;font-size:9px;line-height:1.35;color:#222}'
            . Letterhead::css()
            . 'h1{font-size:10.5px;margin:10px 0 8px;line-height:1.45;text-align:left}'
            . '.facts{width:100%;border-collapse:collapse;margin:0 0 10px;font-size:8.5px}.facts td{padding:1px 8px 1px 0;vertical-align:top;text-align:left}.facts strong{color:#0d2e27}'
            . '.list{width:100%;border-collapse:collapse;table-layout:fixed}.list th,.list td{border:.6pt solid #888;padding:3px 4px;text-align:left;vertical-align:middle;word-wrap:break-word}'
            . '.list th{background:#eef1ef;font-size:8.5px}.list thead{display:table-header-group}.list tr{page-break-inside:avoid}'
            . '.list td.block{font-weight:bold;background:#fafafa}.list td.unit{font-weight:bold}.list em{font-style:italic;font-weight:normal;color:#444}'
            . ($kind === 'sign' ? '.list tbody td{height:24px}' : '')
            . '.signs{width:100%;margin-top:44px;border-collapse:collapse}.signs td{width:50%;padding:26px 16px 0;text-align:center;font-size:8.5px;vertical-align:top}'
            . '.signs span{display:block;border-top:.6pt solid #222;padding-top:4px}.total{margin-top:6px;font-size:8.5px;color:#444}'
            . '</style></head><body>' . Letterhead::head()
            . '<h1>' . $e($doc['title']) . '</h1>';
        if ($doc['facts'] !== []) {
            $html .= '<table class="facts" role="presentation"><tr>';
            foreach (array_values($doc['facts']) as $i => [$label, $value]) {
                $html .= ($i > 0 && $i % 3 === 0 ? '</tr><tr>' : '') . '<td><strong>' . $e($label) . ':</strong> ' . $e($value) . '</td>';
            }
            $html .= '</tr></table>';
        }
        $html .= '<table class="list"><thead><tr>';
        foreach ($columns as [$label, $width]) {
            $html .= '<th style="width:' . $width . '%">' . $e($label) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        $people = 0;
        foreach ($doc['groups'] as $group) {
            $html .= '<tr><td class="block" colspan="' . count($columns) . '">' . $e($group['block']) . '</td></tr>';
            foreach ($group['rows'] as $row) {
                $people++;
                $html .= '<tr>';
                foreach (array_keys($columns) as $key) {
                    $value = (string)($row[$key] ?? '');
                    if ($key === 'name' && ($row['tag'] ?? '') !== '') {
                        $html .= '<td>' . $e($value) . ' <em>(' . $e((string)$row['tag']) . ')</em></td>';
                        continue;
                    }
                    $html .= '<td' . ($key === 'unit' ? ' class="unit"' : '') . '>' . $e($value) . '</td>';
                }
                $html .= '</tr>';
            }
        }
        if ($kind === 'sign') {
            $html .= '<tr><td class="block" colspan="' . count($columns) . '">Procuradores e outros presentes</td></tr>';
            $html .= str_repeat('<tr>' . str_repeat('<td></td>', count($columns)) . '</tr>', self::BLANK_ROWS);
        }
        $html .= '</tbody></table>';
        if (!empty($doc['signatures'])) {
            $html .= '<table class="signs" role="presentation"><tr>';
            foreach (array_values($doc['signatures']) as $i => $label) {
                $html .= ($i > 0 && $i % 2 === 0 ? '</tr><tr>' : '') . '<td><span>' . $e($label) . '</span></td>';
            }
            $html .= '</tr></table>';
        }
        return $html . '</body></html>';
    }

    /** PDF A4 retrato com o rodapé do papel timbrado e o número da página. */
    public static function pdf(array $doc, string $kind): string
    {
        \Source\Support\PdfTime::extend();
        $options = new Options();
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(self::html($doc, $kind), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        ListDocument::footer($dompdf);
        return (string)$dompdf->output();
    }
}

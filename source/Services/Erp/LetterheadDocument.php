<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use Dompdf\Dompdf;
use Dompdf\Options;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Source\Support\Letterhead;
use Source\Support\RichText;

/**
 * Folha em papel timbrado da Connect, em A4 retrato (ADR 0735; desde 02/12 no papel timbrado padrão, ADR 0754):
 * cabeçalho e rodapé de Source\Support\Letterhead, data à direita, condomínio e título centralizados em negrito e o
 * texto formatado.
 *
 * Usada pelo comunicado (com os anexos juntados no fim), pelo edital e pela ata da assembleia (com linhas de assinatura).
 * Anexo em PDF entra página por página (FPDI); imagem (JPG, PNG) entra numa página própria, ajustada à folha; outros
 * tipos (planilha, texto) só aparecem na lista de anexos da folha. PDF protegido ou quebrado também fica só na lista.
 */
final class LetterheadDocument
{
    /**
     * HTML da folha (público para o teste conferir o conteúdo).
     *
     * @param array{condominium:string, title:string, date?:string, body_html:string, attachments?:list<string>, signatures?:list<string>, digital_signatures?:list<string>, footnote?:string} $doc
     */
    public static function html(array $doc): string
    {
        $e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><style>'
            . '@page{margin:34px 44px ' . Letterhead::BOTTOM_MARGIN_PX . 'px}body{font-family:"DejaVu Sans",sans-serif;font-size:10.5px;line-height:1.55;color:#222}'
            . Letterhead::css()
            . '.date{text-align:right;margin:5px 0 0;font-size:9.5px}.head{text-align:center;margin:4px 0 22px;font-size:10.5px;font-weight:bold}'
            . '.body p{margin:0 0 9px}.body ul,.body ol{margin:0 0 9px 18px;padding:0}.body li{margin:0 0 4px}.body h1,.body h2,.body h3{font-size:12px;margin:12px 0 6px}'
            . '.body blockquote{margin:0 0 9px;padding-left:10px;border-left:2px solid #bbb;color:#444}.body a{color:#2a6ab3;font-weight:bold;text-decoration:none}'
            . '.body table{border-collapse:collapse}.body td,.body th{border:1px solid #ccc;padding:3px 6px}'
            . '.attachments{margin-top:16px;padding:8px 10px;border:1px solid #d6d6d6;font-size:9.5px}.attachments strong{display:block;margin-bottom:3px}'
            . '.signs{width:100%;margin-top:42px;border-collapse:collapse}.signs td{width:50%;padding:28px 14px 0;text-align:center;font-size:9.5px;vertical-align:top}'
            . '.signs span{display:block;border-top:1px solid #222;padding-top:4px}.digital{margin-top:30px;padding:9px 11px;border:1px solid #b9975b;font-size:9.5px;page-break-inside:avoid}.digital strong{display:block;margin-bottom:3px}.digital p{margin:0 0 4px}.digital ul{margin:0 0 0 16px;padding:0}.footnote{margin-top:18px;font-size:8px;color:#666;word-break:break-all}'
            . '</style></head><body>';
        // Papel timbrado padrão (ADR 0754): cabeçalho com logo, razão social e CNPJ.
        $html .= Letterhead::head()
            . '<div class="date">' . $e($doc['date'] ?? date('d/m/Y')) . '</div>'
            . '<div class="head">' . $e($doc['condominium']) . '<br>' . $e($doc['title']) . '</div>';
        // O texto já vem limpo pela lista curta do editor (RichText, ADR 0610); limpa de novo por segurança.
        $html .= '<div class="body">' . RichText::html($doc['body_html']) . '</div>';
        if (!empty($doc['attachments'])) {
            $html .= '<div class="attachments"><strong>Anexos</strong>' . implode('<br>', array_map($e, $doc['attachments'])) . '</div>';
        }
        if (!empty($doc['signatures'])) {
            $html .= '<table class="signs"><tr>';
            foreach (array_values($doc['signatures']) as $i => $label) {
                $html .= ($i > 0 && $i % 2 === 0 ? '</tr><tr>' : '') . '<td><span>' . $e($label) . '</span></td>';
            }
            $html .= '</tr></table>';
        }
        if (!empty($doc['digital_signatures'])) {
            // Quadro das assinaturas digitais (ADR 0828): a assinatura em si vai dentro do PDF (PAdES), aqui só quem assina.
            $html .= '<div class="digital"><strong>Documento assinado digitalmente</strong>'
                . '<p>Assinaturas com certificado digital (ICP-Brasil, MP 2.200-2/2001, e Lei 14.063/2020). Confira no painel de assinaturas do leitor de PDF ou em validar.iti.gov.br.</p><ul>';
            foreach (array_values($doc['digital_signatures']) as $line) {
                $html .= '<li>' . $e($line) . '</li>';
            }
            $html .= '</ul></div>';
        }
        if (!empty($doc['footnote'])) {
            $html .= '<p class="footnote">' . $e($doc['footnote']) . '</p>';
        }
        return $html . '</body></html>';
    }

    /**
     * PDF da folha com os anexos no fim. $attachmentsOnly = só os anexos (o "Imprimir apenas anexos" dos prints);
     * sem anexo que entre no PDF, sai a folha mesmo assim.
     *
     * @param array{condominium:string, title:string, date?:string, body_html:string, attachments?:list<string>, signatures?:list<string>, digital_signatures?:list<string>, footnote?:string} $doc
     * @param list<array{path:string, mime:string, name:string}> $files
     */
    public static function pdf(array $doc, array $files = [], bool $attachmentsOnly = false): string
    {
        \Source\Support\PdfTime::extend();
        $mergeable = array_values(array_filter($files, static fn (array $f): bool => self::mergeable((string)$f['mime'])));
        $sheet = $attachmentsOnly && $mergeable !== [] ? null : self::sheet($doc);
        if ($mergeable === []) {
            return (string)$sheet;
        }
        $fpdi = new Fpdi();
        $fpdi->SetAutoPageBreak(false);
        $added = 0;
        if ($sheet !== null) {
            $added += self::import($fpdi, $sheet);
        }
        foreach ($mergeable as $file) {
            try {
                if (strtolower((string)$file['mime']) === 'application/pdf') {
                    $added += self::import($fpdi, (string)file_get_contents($file['path']));
                } else {
                    self::image($fpdi, $file['path'], (string)$file['mime']);
                    $added++;
                }
            } catch (\Throwable) {
                continue;   // PDF protegido ou quebrado: fica só na lista de anexos da folha
            }
        }
        if ($added === 0) {
            return (string)($sheet ?? self::sheet($doc));
        }
        return $fpdi->Output('S');
    }

    /** Entra no PDF? (regra pura): PDF e as imagens que o FPDF desenha. */
    public static function mergeable(string $mime): bool
    {
        return in_array(strtolower($mime), ['application/pdf', 'image/jpeg', 'image/png'], true);
    }

    private static function sheet(array $doc): string
    {
        $options = new Options();
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(self::html($doc), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        ListDocument::footer($dompdf);
        return (string)$dompdf->output();
    }

    private static function import(Fpdi $fpdi, string $pdf): int
    {
        $pages = $fpdi->setSourceFile(StreamReader::createByString($pdf));
        for ($page = 1; $page <= $pages; $page++) {
            $template = $fpdi->importPage($page);
            $size = $fpdi->getTemplateSize($template);
            $fpdi->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $fpdi->useTemplate($template);
        }
        return $pages;
    }

    /** Imagem numa folha A4 retrato, com margem de 10 mm e sem distorcer. */
    private static function image(Fpdi $fpdi, string $path, string $mime): void
    {
        $info = @getimagesize($path);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new \RuntimeException('Imagem inválida.');
        }
        [$maxW, $maxH] = [190.0, 277.0];
        $scale = min($maxW / $info[0], $maxH / $info[1]);
        [$w, $h] = [$info[0] * $scale, $info[1] * $scale];
        $fpdi->AddPage('P', 'A4');
        $fpdi->Image($path, 10 + ($maxW - $w) / 2, 10 + ($maxH - $h) / 2, $w, $h, strtolower($mime) === 'image/png' ? 'PNG' : 'JPG');
    }
}

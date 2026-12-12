<?php

declare(strict_types=1);

namespace Source\Services\Erp\Signature;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Assina um PDF no padrão PAdES (ADR 0827): acrescenta ao fim do arquivo uma atualização incremental com o campo de
 * assinatura (invisível; o texto "Assinado digitalmente por" já vem impresso na folha) e o CMS do CadesSignature
 * cobrindo o arquivo inteiro menos o próprio espaço da assinatura (/ByteRange).
 *
 * Por ser incremental, o que já estava no arquivo não muda: dá para assinar de novo depois (Connect, depois o
 * condomínio, depois o síndico pelo gov.br) sem quebrar as assinaturas anteriores.
 *
 * Lê PDFs com tabela xref clássica (os que o próprio sistema gera, com dompdf e FPDI). PDF com xref compactada é
 * recusado com mensagem clara.
 */
final class PdfSigner
{
    /** Espaço reservado para o CMS (bytes). Certificado A1 + cadeia cabem com folga. */
    public const RESERVED = 16384;
    private const BYTE_RANGE_PLACEHOLDER = '/ByteRange [0 0000000000 0000000000 0000000000]';

    /**
     * @param array{name?:string, reason?:string, location?:string, contact?:string, field?:string} $info
     * @param list<string> $chain
     */
    public static function sign(string $pdf, string $certificatePem, string $privateKeyPem, array $info = [], ?DateTimeImmutable $at = null, array $chain = []): string
    {
        if (!str_starts_with($pdf, '%PDF-')) {
            throw new InvalidArgumentException('O arquivo não é um PDF.');
        }
        $at ??= new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
        $structure = new PdfStructure($pdf);
        $rootRef = $structure->trailerRef('Root') ?? throw new InvalidArgumentException('PDF sem catálogo (/Root).');
        $root = $structure->object($rootRef);
        $fields = [];
        $acroValue = PdfStructure::dictValue($root, 'AcroForm');
        if ($acroValue !== null) {
            $acro = preg_match('/^(\d+)\s+(\d+)\s+R$/', $acroValue, $m) ? $structure->object((int)$m[1]) : $acroValue;
            $fieldsValue = PdfStructure::dictValue($acro, 'Fields');
            if ($fieldsValue !== null) {
                preg_match_all('/(\d+)\s+(\d+)\s+R/', $fieldsValue, $all, PREG_SET_ORDER);
                foreach ($all as $ref) {
                    $fields[] = $ref[1] . ' ' . $ref[2] . ' R';
                }
            }
        }
        $page = $structure->firstPage($root);
        $next = $structure->size();
        [$sigNum, $fieldNum, $acroNum] = [$next, $next + 1, $next + 2];
        $fields[] = $fieldNum . ' 0 R';
        $label = $info['field'] ?? ('Assinatura ' . count($fields));

        $sigDict = '<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /ETSI.CAdES.detached ' . self::BYTE_RANGE_PLACEHOLDER
            . ' /Contents <' . str_repeat('0', self::RESERVED * 2) . '>'
            . ' /M (' . self::date($at) . ')'
            . (isset($info['name']) ? ' /Name ' . self::text($info['name']) : '')
            . (isset($info['reason']) ? ' /Reason ' . self::text($info['reason']) : '')
            . (isset($info['location']) ? ' /Location ' . self::text($info['location']) : '')
            . (isset($info['contact']) ? ' /ContactInfo ' . self::text($info['contact']) : '')
            . ' >>';
        $fieldDict = '<< /Type /Annot /Subtype /Widget /FT /Sig /Rect [0 0 0 0] /F 132 /T ' . self::text($label)
            . ' /V ' . $sigNum . ' 0 R' . ($page !== null ? ' /P ' . $page . ' 0 R' : '') . ' >>';
        $acroDict = '<< /Fields [' . implode(' ', $fields) . '] /SigFlags 3 >>';
        $rootDict = PdfStructure::withoutKey($root, 'AcroForm');
        $rootDict = substr(rtrim($rootDict), 0, -2) . ' /AcroForm ' . $acroNum . ' 0 R >>';

        $out = $pdf;
        if (!str_ends_with($out, "\n")) {
            $out .= "\n";
        }
        $offsets = [];
        foreach ([$rootRef => $rootDict, $sigNum => $sigDict, $fieldNum => $fieldDict, $acroNum => $acroDict] as $num => $body) {
            $offsets[$num] = strlen($out);
            $out .= $num . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n" . $rootRef . " 1\n" . sprintf("%010d 00000 n \n", $offsets[$rootRef])
            . $sigNum . " 3\n";
        foreach ([$sigNum, $fieldNum, $acroNum] as $num) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }
        $trailer = '/Size ' . ($acroNum + 1) . ' /Root ' . $rootRef . ' 0 R /Prev ' . $structure->startXref();
        foreach (['Info', 'ID'] as $key) {
            $value = $structure->trailerValue($key);
            if ($value !== null) {
                $trailer .= ' /' . $key . ' ' . $value;
            }
        }
        $out .= "trailer\n<< " . $trailer . " >>\nstartxref\n" . $xref . "\n%%EOF\n";

        // ByteRange: tudo menos o <...> do /Contents desta assinatura.
        $placeholder = strrpos($out, self::BYTE_RANGE_PLACEHOLDER);
        $contentsStart = strpos($out, '/Contents <', (int)$placeholder) + strlen('/Contents ');
        $contentsEnd = $contentsStart + self::RESERVED * 2 + 2;
        $range = [0, $contentsStart, $contentsEnd, strlen($out) - $contentsEnd];
        $rangeText = str_pad('/ByteRange [' . implode(' ', $range) . ']', strlen(self::BYTE_RANGE_PLACEHOLDER));
        $out = substr_replace($out, $rangeText, (int)$placeholder, strlen(self::BYTE_RANGE_PLACEHOLDER));

        $signed = substr($out, 0, $contentsStart) . substr($out, $contentsEnd);
        $cms = CadesSignature::detached(hash('sha256', $signed, true), $certificatePem, $privateKeyPem, $chain);
        if (strlen($cms) > self::RESERVED) {
            throw new InvalidArgumentException('A assinatura ficou maior que o espaço reservado no PDF.');
        }
        $hex = str_pad(strtoupper(bin2hex($cms)), self::RESERVED * 2, '0');
        return substr_replace($out, '<' . $hex . '>', $contentsStart, self::RESERVED * 2 + 2);
    }

    /** Data no formato do PDF: D:AAAAMMDDHHmmSS-03'00'. */
    public static function date(DateTimeImmutable $at): string
    {
        $offset = $at->format('P');
        return 'D:' . $at->format('YmdHis') . ($offset === '+00:00' ? 'Z' : substr($offset, 0, 3) . "'" . substr($offset, 4, 2) . "'");
    }

    /** Texto do PDF em UTF-16BE com BOM (acentos certos no leitor). */
    public static function text(string $value): string
    {
        return '<FEFF' . strtoupper(bin2hex((string)mb_convert_encoding($value, 'UTF-16BE', 'UTF-8'))) . '>';
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Erp\Signature;

use Throwable;

/**
 * Confere as assinaturas de um PDF (ADR 0827): para cada /ByteRange, confere se o CMS bate com os bytes cobertos
 * (messageDigest) e se a assinatura dos atributos fecha com a chave pública do certificado de quem assinou. Diz quem
 * assinou (nome do certificado), quem emitiu o certificado, se é ICP-Brasil ou gov.br e se cobre o arquivo inteiro.
 *
 * Não confere a cadeia até a raiz nem revogação (isso é do validar.iti.gov.br, que o sistema indica na tela): aqui o
 * objetivo é garantir que o arquivo devolvido pelo síndico é o nosso, sem mudança, com mais uma assinatura válida.
 */
final class PdfSignatures
{
    private const DIGESTS = [
        '1.3.14.3.2.26' => 'sha1', '2.16.840.1.101.3.4.2.1' => 'sha256', '2.16.840.1.101.3.4.2.2' => 'sha384', '2.16.840.1.101.3.4.2.3' => 'sha512',
    ];
    private const SIGNATURE_DIGESTS = [
        '1.2.840.113549.1.1.5' => 'sha1', '1.2.840.113549.1.1.11' => 'sha256', '1.2.840.113549.1.1.12' => 'sha384', '1.2.840.113549.1.1.13' => 'sha512',
        '1.2.840.10045.4.3.2' => 'sha256', '1.2.840.10045.4.3.3' => 'sha384', '1.2.840.10045.4.3.4' => 'sha512',
    ];
    private const MESSAGE_DIGEST = '1.2.840.113549.1.9.4';

    /**
     * @return list<array{valid:bool, covers_whole_file:bool, signer:string, document:string, issuer:string, icp_brasil:bool, gov_br:bool,
     *                    serial:string, signed_at:?string, range_end:int, error:?string}>
     */
    public static function inspect(string $pdf): array
    {
        $result = [];
        preg_match_all('/\/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]/', $pdf, $all, PREG_SET_ORDER);
        $size = strlen($pdf);
        foreach ($all as $range) {
            [$a, $b, $c, $d] = [(int)$range[1], (int)$range[2], (int)$range[3], (int)$range[4]];
            if ($a !== 0 || $b <= 0 || $c <= $b || $c + $d > $size) {
                continue;
            }
            $entry = ['valid' => false, 'covers_whole_file' => $c + $d === $size, 'signer' => '', 'document' => '', 'issuer' => '',
                'icp_brasil' => false, 'gov_br' => false, 'serial' => '', 'signed_at' => null, 'range_end' => $c + $d, 'error' => null];
            try {
                $hex = trim(substr($pdf, $b + 1, $c - $b - 2));
                $cms = (string)hex2bin(strlen($hex) % 2 === 0 ? $hex : $hex . '0');
                $cms = substr($cms, 0, Der::read($cms)['end']);
                $data = substr($pdf, 0, $b) . substr($pdf, $c, $d);
                $entry = array_merge($entry, self::verify($cms, $data));
                $entry['signed_at'] = self::signingDate($pdf, $b, $c);
            } catch (Throwable $error) {
                $entry['error'] = 'Assinatura ilegível: ' . $error->getMessage();
            }
            $result[] = $entry;
        }
        return $result;
    }

    /** @return array{valid:bool, signer:string, document:string, issuer:string, icp_brasil:bool, gov_br:bool, serial:string, error:?string} */
    private static function verify(string $cms, string $data): array
    {
        $content = Der::children($cms);
        $signedData = Der::children(substr($content[1], Der::read($content[1])['header']))   // [0] EXPLICIT
            ?: throw new \RuntimeException('CMS vazio.');
        $certificates = [];
        $signerInfos = null;
        foreach ($signedData as $part) {
            $tag = ord($part[0]);
            if ($tag === 0xA0) {
                $certificates = Der::children($part);
            } elseif ($tag === 0x31) {
                $signerInfos = $part;
            }
        }
        $signerInfo = Der::children((string)$signerInfos)[0] ?? throw new \RuntimeException('Sem quem assinou.');
        $fields = Der::children($signerInfo);
        $sid = $fields[1];
        $digestOid = self::oid(Der::children($fields[2])[0]);
        $at = 3;
        $signedAttributes = null;
        if (ord($fields[$at][0]) === 0xA0) {
            $signedAttributes = $fields[$at];
            $at++;
        }
        $signatureOid = self::oid(Der::children($fields[$at])[0]);
        $signature = substr($fields[$at + 1], Der::read($fields[$at + 1])['header']);
        $certificate = self::signerCertificate($certificates, $sid);
        $pem = CadesSignature::derToPem($certificate);
        $info = openssl_x509_parse($pem) ?: [];
        $subjectCn = self::name($info['subject']['CN'] ?? '');
        [$signer, $document] = str_contains($subjectCn, ':') ? array_map('trim', explode(':', $subjectCn, 2)) : [$subjectCn, ''];
        $issuerO = self::name($info['issuer']['O'] ?? '');
        $out = ['valid' => false, 'signer' => $signer, 'document' => preg_replace('/\D/', '', $document) ?? '', 'issuer' => self::name($info['issuer']['CN'] ?? ''),
            'icp_brasil' => stripos($issuerO, 'ICP-Brasil') !== false, 'gov_br' => stripos($issuerO . ' ' . self::name($info['issuer']['CN'] ?? ''), 'gov') !== false
                && stripos($issuerO, 'ICP-Brasil') === false,
            'serial' => (string)($info['serialNumberHex'] ?? ''), 'error' => null];

        $hash = self::DIGESTS[$digestOid] ?? null;
        if ($hash === null) {
            return ['error' => 'Algoritmo de resumo não suportado.'] + $out;
        }
        $digest = hash($hash, $data, true);
        if ($signedAttributes === null) {
            $toVerify = $data;
        } else {
            $messageDigest = null;
            foreach (Der::children($signedAttributes) as $attribute) {
                $parts = Der::children($attribute);
                if (self::oid($parts[0]) === self::MESSAGE_DIGEST) {
                    $value = Der::children($parts[1])[0];
                    $messageDigest = substr($value, Der::read($value)['header']);
                }
            }
            if ($messageDigest === null || !hash_equals($messageDigest, $digest)) {
                return ['error' => 'O conteúdo do PDF mudou depois desta assinatura.'] + $out;
            }
            $toVerify = "\x31" . substr($signedAttributes, 1);
        }
        $algorithm = self::SIGNATURE_DIGESTS[$signatureOid] ?? $hash;
        $ok = openssl_verify($toVerify, $signature, $pem, $algorithm);
        while (openssl_error_string() !== false) {
            // limpa a fila de erros do OpenSSL
        }
        return $ok === 1 ? ['valid' => true] + $out : ['error' => 'A assinatura não fecha com o certificado.'] + $out;
    }

    /** @param list<string> $certificates */
    private static function signerCertificate(array $certificates, string $sid): string
    {
        $sidParts = ord($sid[0]) === 0x30 ? Der::children($sid) : [];
        $serial = $sidParts[1] ?? null;
        foreach ($certificates as $certificate) {
            $tbs = Der::children(Der::children($certificate)[0]);
            if (ord($tbs[0][0]) === 0xA0) {
                array_shift($tbs);
            }
            if ($serial === null || $tbs[0] === $serial) {
                return $certificate;
            }
        }
        throw new \RuntimeException('Certificado de quem assinou não veio na assinatura.');
    }

    private static function signingDate(string $pdf, int $contentsAt, int $contentsEnd): ?string
    {
        $start = strrpos(substr($pdf, 0, $contentsAt), '<<');
        $window = substr($pdf, (int)$start, $contentsAt - (int)$start) . substr($pdf, $contentsEnd, 2000);
        if (preg_match('/\/M\s*\(D:(\d{14})/', $window, $m)) {
            return substr($m[1], 0, 4) . '-' . substr($m[1], 4, 2) . '-' . substr($m[1], 6, 2) . ' ' . substr($m[1], 8, 2) . ':' . substr($m[1], 10, 2) . ':' . substr($m[1], 12, 2);
        }
        if (preg_match('/\/M\s*<FEFF([0-9A-Fa-f]+)>/', $window, $m)) {
            $text = (string)mb_convert_encoding((string)hex2bin($m[1]), 'UTF-8', 'UTF-16BE');
            if (preg_match('/D:(\d{14})/', $text, $d)) {
                return substr($d[1], 0, 4) . '-' . substr($d[1], 4, 2) . '-' . substr($d[1], 6, 2) . ' ' . substr($d[1], 8, 2) . ':' . substr($d[1], 10, 2) . ':' . substr($d[1], 12, 2);
            }
        }
        return null;
    }

    private static function oid(string $der): string
    {
        $node = Der::read($der);
        $bytes = substr($der, $node['start'], $node['length']);
        $first = ord($bytes[0]);
        $parts = [intdiv($first, 40), $first % 40];
        $value = 0;
        for ($i = 1, $n = strlen($bytes); $i < $n; $i++) {
            $value = ($value << 7) | (ord($bytes[$i]) & 0x7F);
            if ((ord($bytes[$i]) & 0x80) === 0) {
                $parts[] = $value;
                $value = 0;
            }
        }
        return implode('.', $parts);
    }

    private static function name(mixed $value): string
    {
        return is_array($value) ? (string)end($value) : (string)$value;
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Erp\Signature;

use RuntimeException;

/**
 * DER mínimo para montar a assinatura CMS do PDF (ADR 0827): só o que a assinatura PAdES precisa, sem biblioteca de
 * fora e sem chamar o openssl da linha de comando (a hospedagem bloqueia exec/proc_open).
 */
final class Der
{
    public static function tlv(int $tag, string $value): string
    {
        return chr($tag) . self::length(strlen($value)) . $value;
    }

    public static function sequence(string ...$items): string
    {
        return self::tlv(0x30, implode('', $items));
    }

    /** SET OF em DER: elementos em ordem crescente do código (X.690 11.6). */
    public static function set(string ...$items): string
    {
        sort($items, SORT_STRING);
        return self::tlv(0x31, implode('', $items));
    }

    public static function integer(int $value): string
    {
        $bytes = '';
        do {
            $bytes = chr($value & 0xFF) . $bytes;
            $value >>= 8;
        } while ($value > 0);
        if ((ord($bytes[0]) & 0x80) !== 0) {
            $bytes = "\x00" . $bytes;
        }
        return self::tlv(0x02, $bytes);
    }

    public static function octets(string $value): string
    {
        return self::tlv(0x04, $value);
    }

    public static function null(): string
    {
        return "\x05\x00";
    }

    public static function oid(string $dotted): string
    {
        $parts = array_map('intval', explode('.', $dotted));
        $body = chr(40 * $parts[0] + $parts[1]);
        foreach (array_slice($parts, 2) as $part) {
            $chunk = chr($part & 0x7F);
            $part >>= 7;
            while ($part > 0) {
                $chunk = chr(0x80 | ($part & 0x7F)) . $chunk;
                $part >>= 7;
            }
            $body .= $chunk;
        }
        return self::tlv(0x06, $body);
    }

    /** Campo de contexto [n] construído (EXPLICIT, ou IMPLICIT sobre SET/SEQUENCE já montados pelo chamador). */
    public static function context(int $n, string $value): string
    {
        return self::tlv(0xA0 | $n, $value);
    }

    public static function algorithm(string $oid): string
    {
        return self::sequence(self::oid($oid), self::null());
    }

    /**
     * Lê um elemento em $offset.
     *
     * @return array{tag:int, header:int, length:int, start:int, end:int}
     */
    public static function read(string $der, int $offset = 0): array
    {
        if ($offset + 2 > strlen($der)) {
            throw new RuntimeException('DER curto demais.');
        }
        $tag = ord($der[$offset]);
        $first = ord($der[$offset + 1]);
        $header = 2;
        if ($first < 0x80) {
            $length = $first;
        } else {
            $count = $first & 0x7F;
            if ($count < 1 || $count > 4) {
                throw new RuntimeException('Tamanho DER inválido.');
            }
            $length = 0;
            for ($i = 0; $i < $count; $i++) {
                $length = ($length << 8) | ord($der[$offset + 2 + $i]);
            }
            $header += $count;
        }
        $start = $offset + $header;
        if ($start + $length > strlen($der)) {
            throw new RuntimeException('DER cortado.');
        }
        return ['tag' => $tag, 'header' => $header, 'length' => $length, 'start' => $start, 'end' => $start + $length];
    }

    /** @return list<string> os elementos filhos (cada um com cabeçalho) de um SEQUENCE/SET. */
    public static function children(string $der, int $offset = 0): array
    {
        $node = self::read($der, $offset);
        $items = [];
        for ($at = $node['start']; $at < $node['end'];) {
            $child = self::read($der, $at);
            $items[] = substr($der, $at, $child['end'] - $at);
            $at = $child['end'];
        }
        return $items;
    }

    private static function length(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }
        $bytes = '';
        while ($length > 0) {
            $bytes = chr($length & 0xFF) . $bytes;
            $length >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }
}

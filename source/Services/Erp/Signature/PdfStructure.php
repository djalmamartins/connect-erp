<?php

declare(strict_types=1);

namespace Source\Services\Erp\Signature;

use InvalidArgumentException;

/**
 * Leitura mínima da estrutura de um PDF com xref clássica (ADR 0827): trailer, onde está cada objeto (seguindo as
 * atualizações incrementais pelo /Prev) e o dicionário de um objeto. Só o que o PdfSigner precisa.
 */
final class PdfStructure
{
    private int $startXref;
    private string $trailer = '';
    /** @var array<int,int> número do objeto => posição no arquivo (a atualização mais nova vence) */
    private array $offsets = [];
    private int $size = 0;

    public function __construct(private readonly string $pdf)
    {
        if (!preg_match_all('/startxref\s+(\d+)\s+%%EOF/', $pdf, $all) || $all[1] === []) {
            throw new InvalidArgumentException('PDF sem startxref.');
        }
        $this->startXref = (int)end($all[1]);
        $seen = [];
        for ($at = $this->startXref; $at !== null && !isset($seen[$at]);) {
            $seen[$at] = true;
            $at = $this->section($at, $this->trailer === '');
        }
    }

    public function startXref(): int
    {
        return $this->startXref;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function trailerValue(string $key): ?string
    {
        return self::dictValue($this->trailer, $key);
    }

    public function trailerRef(string $key): ?int
    {
        $value = $this->trailerValue($key);
        return $value !== null && preg_match('/^(\d+)\s+\d+\s+R$/', $value, $m) ? (int)$m[1] : null;
    }

    /** Conteúdo do objeto (o dicionário, sem "N 0 obj" e "endobj"; com stream, só o dicionário). */
    public function object(int $number): string
    {
        $offset = $this->offsets[$number] ?? throw new InvalidArgumentException('Objeto ' . $number . ' não encontrado no PDF.');
        if (!preg_match('/\G\s*' . $number . '\s+\d+\s+obj\s*/', $this->pdf, $m, 0, $offset)) {
            throw new InvalidArgumentException('Objeto ' . $number . ' fora do lugar no PDF.');
        }
        $start = $offset + strlen($m[0]);
        $end = self::skipValue($this->pdf, $start);
        return trim(substr($this->pdf, $start, $end - $start));
    }

    /** Número do objeto da primeira página, descendo pela árvore /Pages. */
    public function firstPage(string $root): ?int
    {
        $ref = self::dictValue($root, 'Pages');
        for ($depth = 0; $depth < 32 && $ref !== null && preg_match('/^(\d+)\s+\d+\s+R$/', $ref, $m); $depth++) {
            $node = $this->object((int)$m[1]);
            $type = self::dictValue($node, 'Type');
            if ($type === '/Page') {
                return (int)$m[1];
            }
            $kids = self::dictValue($node, 'Kids');
            if ($kids === null || !preg_match('/(\d+\s+\d+\s+R)/', $kids, $k)) {
                return null;
            }
            $ref = $k[1];
        }
        return null;
    }

    /** Valor bruto de /Key no dicionário de primeiro nível (ou null). */
    public static function dictValue(string $dict, string $key): ?string
    {
        $span = self::keySpan($dict, $key);
        return $span === null ? null : trim(substr($dict, $span[1], $span[2] - $span[1]));
    }

    /** O dicionário sem a entrada /Key. */
    public static function withoutKey(string $dict, string $key): string
    {
        $span = self::keySpan($dict, $key);
        return $span === null ? $dict : substr($dict, 0, $span[0]) . ' ' . substr($dict, $span[2]);
    }

    /** @return array{0:int,1:int,2:int}|null início da chave, início e fim do valor */
    private static function keySpan(string $dict, string $key): ?array
    {
        $dict = rtrim($dict);
        if (!str_starts_with(ltrim($dict), '<<')) {
            return null;
        }
        $at = strpos($dict, '<<') + 2;
        $len = strlen($dict);
        while ($at < $len) {
            $at = self::skipSpace($dict, $at);
            if ($at >= $len || substr($dict, $at, 2) === '>>') {
                return null;
            }
            if ($dict[$at] !== '/') {
                return null;
            }
            preg_match('/\G\/[^\s\/\[\]<>()%{}]*/', $dict, $m, 0, $at);
            $keyStart = $at;
            $name = substr($m[0], 1);
            $valueStart = self::skipSpace($dict, $at + strlen($m[0]));
            $valueEnd = self::skipValue($dict, $valueStart);
            if ($name === $key) {
                return [$keyStart, $valueStart, $valueEnd];
            }
            $at = $valueEnd;
        }
        return null;
    }

    private static function skipSpace(string $s, int $at): int
    {
        $len = strlen($s);
        while ($at < $len) {
            if (ctype_space($s[$at]) || $s[$at] === "\0") {
                $at++;
            } elseif ($s[$at] === '%') {
                while ($at < $len && $s[$at] !== "\n" && $s[$at] !== "\r") {
                    $at++;
                }
            } else {
                break;
            }
        }
        return $at;
    }

    /** Fim de um valor PDF começando em $at (dicionário, array, string, hex, nome, número ou referência). */
    public static function skipValue(string $s, int $at): int
    {
        $at = self::skipSpace($s, $at);
        $len = strlen($s);
        if ($at >= $len) {
            return $at;
        }
        if (substr($s, $at, 2) === '<<') {
            $at += 2;
            while ($at < $len) {
                $at = self::skipSpace($s, $at);
                if (substr($s, $at, 2) === '>>') {
                    return $at + 2;
                }
                $at = self::skipValue($s, $at);
            }
            return $len;
        }
        $c = $s[$at];
        if ($c === '[') {
            $at++;
            while ($at < $len) {
                $at = self::skipSpace($s, $at);
                if ($at < $len && $s[$at] === ']') {
                    return $at + 1;
                }
                $at = self::skipValue($s, $at);
            }
            return $len;
        }
        if ($c === '(') {
            $depth = 0;
            for (; $at < $len; $at++) {
                if ($s[$at] === '\\') {
                    $at++;
                } elseif ($s[$at] === '(') {
                    $depth++;
                } elseif ($s[$at] === ')' && --$depth === 0) {
                    return $at + 1;
                }
            }
            return $len;
        }
        if ($c === '<') {
            $end = strpos($s, '>', $at);
            return $end === false ? $len : $end + 1;
        }
        if ($c === '/') {
            preg_match('/\G\/[^\s\/\[\]<>()%{}]*/', $s, $m, 0, $at);
            return $at + strlen($m[0]);
        }
        // número, referência "n g R", true/false/null
        if (preg_match('/\G\d+\s+\d+\s+R(?![A-Za-z])/', $s, $m, 0, $at)) {
            return $at + strlen($m[0]);
        }
        if (preg_match('/\G[^\s\/\[\]<>()%{}]+/', $s, $m, 0, $at)) {
            return $at + strlen($m[0]);
        }
        return $at + 1;
    }

    /** Lê uma seção xref clássica e o trailer dela; devolve o /Prev. */
    private function section(int $offset, bool $isLast): ?int
    {
        if (!preg_match('/\G\s*xref\s*/', $this->pdf, $m, 0, $offset)) {
            throw new InvalidArgumentException('PDF com tabela de referências compactada (xref stream): o sistema só assina os PDFs que ele mesmo gera.');
        }
        $at = $offset + strlen($m[0]);
        while (preg_match('/\G(\d+)\s+(\d+)\s*\r?\n/', $this->pdf, $head, 0, $at)) {
            $at += strlen($head[0]);
            [$first, $count] = [(int)$head[1], (int)$head[2]];
            for ($i = 0; $i < $count; $i++) {
                $line = substr($this->pdf, $at, 20);
                $at += 20;
                if (preg_match('/^(\d{10}) (\d{5}) n/', $line, $e) && !isset($this->offsets[$first + $i])) {
                    $this->offsets[$first + $i] = (int)$e[1];
                }
            }
        }
        if (!preg_match('/\G\s*trailer\s*/', $this->pdf, $t, 0, $at)) {
            throw new InvalidArgumentException('PDF sem trailer.');
        }
        $start = $at + strlen($t[0]);
        $dict = substr($this->pdf, $start, self::skipValue($this->pdf, $start) - $start);
        if ($isLast) {
            $this->trailer = $dict;
        }
        $this->size = max($this->size, (int)(self::dictValue($dict, 'Size') ?? 0));
        $prev = self::dictValue($dict, 'Prev');
        return $prev !== null ? (int)$prev : null;
    }
}

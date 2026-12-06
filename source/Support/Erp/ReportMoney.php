<?php

declare(strict_types=1);

namespace Source\Support\Erp;

/**
 * Regra única de alinhamento dos relatórios em PDF e na impressão (ADR 0768, pedido do Djalma de 06/12/2026):
 * todo conteúdo à esquerda; só dinheiro à direita, sempre com "R$ " no formato brasileiro (R$ 1.234,56).
 * O cabeçalho da coluna segue o alinhamento dela. Número que não é dinheiro (quantidade, dias, %, fração ideal,
 * consumo, leitura, nº da unidade) fica à esquerda como texto. As telas não mudam; o CSV e o Excel também não.
 *
 * Quem usa: ListDocument (PDF dos relatórios a partir da tabela do CSV), os documentos em PDF do Livro caixa e da
 * Prestação de contas, e a folha de impressão (?imprimir=1) pelo CSS `.erp-report-sheet` + `is-money`.
 */
final class ReportMoney
{
    /** Classe CSS da célula de dinheiro na folha de impressão (erp.css) e nos PDFs. */
    public const CSS_CLASS = 'is-money';

    /** Cabeçalho que nunca é dinheiro, mesmo com duas casas decimais (percentual, fração, medição). */
    private const NOT_MONEY_HEADER = '/%|percent|fra[cç][aã]o|consumo|leitura|[aá]rea|[ií]ndice|m²|m3|m³|kwh/iu';

    /** Centavos → "R$ 1.234,56"; negativo "−R$ 1.234,56" (o mesmo das telas). */
    public static function brl(int $cents): string
    {
        return ($cents < 0 ? '−R$ ' : 'R$ ') . number_format(abs($cents) / 100, 2, ',', '.');
    }

    /** "1234,56" ou "-1234,56" (formato do CSV dos relatórios) → centavos; o resto null (regra pura). */
    public static function csvCents(string $cell): ?int
    {
        $cell = trim($cell);
        if (preg_match('/^(-?)(\d{1,13}),(\d{2})$/', $cell, $m) !== 1) {
            return null;
        }
        $cents = (int)$m[2] * 100 + (int)$m[3];
        return $m[1] === '-' ? -$cents : $cents;
    }

    /** Coluna "Valor (centavos)": inteiro em centavos que vira dinheiro no PDF (regra pura). */
    public static function centsHeader(string $header): bool
    {
        return preg_match('/\(centavos\)/iu', $header) === 1;
    }

    /** Cabeçalho sem a marca "(centavos)", porque no PDF o valor já sai em reais. */
    public static function header(string $header): string
    {
        return trim((string)preg_replace('/\s*\(centavos\)/iu', '', $header));
    }

    /**
     * Quais colunas de uma tabela {header, rows} são dinheiro (regra pura). Dinheiro: todas as células preenchidas no
     * formato 1234,56 (ou inteiros, quando o cabeçalho diz "(centavos)"), e o cabeçalho não é de percentual/medida.
     *
     * @param list<string> $header
     * @param list<list<string>> $rows células já sem o apóstrofo de proteção do CSV
     * @return array<int, bool>
     */
    public static function columns(array $header, array $rows): array
    {
        $money = [];
        foreach ($header as $i => $label) {
            $label = (string)$label;
            $cents = self::centsHeader($label);
            $filled = array_values(array_filter(array_map(static fn (array $r): string => trim((string)($r[$i] ?? '')), $rows), static fn (string $c): bool => $c !== ''));
            if ($filled === [] || (!$cents && preg_match(self::NOT_MONEY_HEADER, $label) === 1)) {
                $money[$i] = false;
                continue;
            }
            $money[$i] = array_filter($filled, static fn (string $c): bool => $cents ? preg_match('/^-?\d{1,15}$/', $c) !== 1 : self::csvCents($c) === null) === [];
        }
        return $money;
    }

    /** Célula de dinheiro do PDF: "1234,56" → "R$ 1.234,56"; com "(centavos)", "123456" → "R$ 1.234,56". */
    public static function cell(string $cell, bool $centsColumn = false): string
    {
        $cell = trim($cell);
        if ($cell === '') {
            return '';
        }
        $cents = $centsColumn ? (preg_match('/^-?\d{1,15}$/', $cell) === 1 ? (int)$cell : null) : self::csvCents($cell);
        return $cents === null ? $cell : self::brl($cents);
    }
}

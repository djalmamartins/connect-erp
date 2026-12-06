<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Erp\ListDocument;
use Source\Support\Erp\ReportMoney;

/**
 * ADR 0768 (Djalma, 06/12/2026): nos relatórios em PDF e na impressão, tudo à esquerda; só dinheiro à direita,
 * sempre com "R$ " no formato brasileiro. O cabeçalho segue a coluna.
 */
final class ReportMoneyTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testBrazilianMoneyAlwaysWithCurrencySign(): void
    {
        self::assertSame(['R$ 0,00', 'R$ 1.234,56', '−R$ 10,50', 'R$ 1.000.000,00'], array_map([ReportMoney::class, 'brl'], [0, 123456, -1050, 100000000]));
        self::assertSame([123456, -1050, 5, null, null, null, null], array_map([ReportMoney::class, 'csvCents'], ['1234,56', '-10,50', '0,05', '1.234,56', '12,5', '42', '01/10/2026']));
        self::assertSame(['R$ 1.234,56', 'R$ 1.234,56', '', 'texto'], [ReportMoney::cell('1234,56'), ReportMoney::cell('123456', true), ReportMoney::cell(''), ReportMoney::cell('texto')]);
        self::assertSame('Valor', ReportMoney::header('Valor (centavos)'));
    }

    public function testOnlyMoneyColumnsAreMoney(): void
    {
        $header = ['Unidade', 'Contas', 'Valor', 'Participação (%)', 'Fração ideal', 'Consumo', 'Vencimento', 'Total (centavos)', 'Vazia', 'Misturada'];
        $rows = [
            ['101', '3', '1234,56', '12,50', '0,25', '12,30', '10/12/2026', '123456', '', '10,00'],
            ['102', '1', '-10,50', '87,50', '0,75', '1,00', '10/12/2026', '-50', '', 'texto'],
            ['103', '0', '', '', '', '', '', '', '', ''],
        ];
        self::assertSame([false, false, true, false, false, false, false, true, false, false], ReportMoney::columns($header, $rows));
    }

    public function testPdfAlignsTextLeftAndMoneyRightWithCurrencySign(): void
    {
        $html = ListDocument::html(['header' => ['Unidade', 'Dias de atraso', 'Valor', 'Multa (%)', 'Valor pago (centavos)'],
            'rows' => [['101', '15', '1500,00', '2,00', '150000']]], ['title' => 'Teste', 'date' => '06/12/2026']);
        foreach (['<th>Unidade</th>', '<th>Dias de atraso</th>', '<th class="is-money">Valor</th>', '<th>Multa (%)</th>', '<th class="is-money">Valor pago</th>',
            '<td>101</td>', '<td>15</td>', '<td class="is-money">R$ 1.500,00</td>', '<td>2,00</td>', '<td class="is-money">R$ 1.500,00</td>',
            'th.is-money,table.list td.is-money{text-align:right;white-space:nowrap;padding-right:16px}'] as $needle) {
            self::assertStringContainsString($needle, $html);
        }
        self::assertStringNotContainsString('class="num"', $html, 'Número que não é dinheiro não vai mais à direita.');
    }

    public function testPrintSheetAndPdfDocumentsFollowTheRule(): void
    {
        $css = (string)file_get_contents(self::ROOT . '/container/erp/connect/v1/assets/css/erp.css');
        self::assertStringContainsString('.erp-report-sheet .erp-table th, .erp-report-sheet .erp-table td, .erp-report-sheet .erp-table .is-num { text-align: left; }', $css);
        self::assertStringContainsString('.erp-report-sheet .erp-table .is-money { text-align: right;', $css);
        $js = (string)file_get_contents(self::ROOT . '/container/erp/connect/v1/assets/js/erp.js');
        self::assertStringContainsString("\$\$('.erp-report-sheet table')", $js, 'A folha de impressão marca as células de dinheiro (R$) com .is-money.');
        foreach (['accountability-document.php', 'cash-book-document.php'] as $file) {
            $doc = (string)file_get_contents(self::ROOT . '/container/erp/connect/v1/pages/reports/' . $file);
            self::assertStringContainsString('ReportMoney::brl(', $doc, $file . ' usa o R$ da regra única.');
            self::assertDoesNotMatchRegularExpression("/number_format\\(abs\\([^;]*\\/ 100, 2, ',', '\\.'\\)/", $doc, $file . ' não formata dinheiro sem R$.');
            self::assertStringNotContainsString('(R$)', $doc, $file . ': o R$ vai no valor, não no cabeçalho.');
        }
    }
}

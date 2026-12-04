<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use Dompdf\Dompdf;
use Dompdf\Options;
use PHPUnit\Framework\TestCase;
use setasign\Fpdi\Fpdi;
use Source\Services\Erp\LetterheadDocument;
use Source\Support\Letterhead;

/** Papel timbrado padrão da Connect em tudo que o sistema imprime (ADR 0746, 02/12/2026). */
final class LetterheadTest extends TestCase
{
    public function testHeadHasLogoNameAndCnpjOnlyWithThinGoldLine(): void
    {
        $head = Letterhead::head();
        self::assertStringContainsString('class="lh-logo" src="data:image/svg+xml;base64,', $head);
        self::assertStringContainsString('<strong>CONNECT CONDOMÍNIOS LTDA</strong><span>CNPJ 43.346.552/0001-69</span>', $head);
        // No alto só razão social e CNPJ (pedido de 02/12): e-mail, site e telefone vão no rodapé.
        foreach ([Letterhead::EMAIL, 'www.connectcondominios.com.br', Letterhead::PHONE] as $notInHead) {
            self::assertStringNotContainsString($notInHead, $head);
        }
        self::assertStringContainsString('border-bottom:.6pt solid #c5a131', Letterhead::css());
        self::assertStringNotContainsString('#0b3d2e', Letterhead::css());
    }

    public function testFooterLinesCarryCompanyAddressAndContacts(): void
    {
        [$first, $second, $third] = Letterhead::footerLines();
        self::assertSame('CONNECT CONDOMÍNIOS LTDA  ·  CNPJ 43.346.552/0001-69', $first);
        self::assertStringContainsString('Conselheiro Lafaiete', $second);
        self::assertSame('Tel. (31) 97147-2258  ·  sac@connectcondominios.com.br  ·  www.connectcondominios.com.br', $third);
    }

    /** Sem o símbolo grande no fundo (pedido de 04/12/2026). */
    public function testNoBackgroundMark(): void
    {
        self::assertFalse(method_exists(Letterhead::class, 'mark'));
        self::assertStringNotContainsString('lh-mark', Letterhead::css());
    }

    public function testDompdfFooterAndFpdiStampRender(): void
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml('<html><head><style>' . Letterhead::css() . '</style></head><body>' . Letterhead::head() . '<p>Texto</p></body></html>');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        Letterhead::footer($dompdf);
        self::assertStringStartsWith('%PDF-', (string)$dompdf->output());

        $fpdi = new Fpdi();
        $fpdi->AddPage('P', [210, 297]);
        Letterhead::stamp($fpdi, ['width' => 210, 'height' => 297], true);
        self::assertStringStartsWith('%PDF-', $fpdi->Output('S'));
    }

    public function testAnnouncementSheetUsesTheLetterhead(): void
    {
        $html = LetterheadDocument::html(['condominium' => 'Residencial Belas Artes', 'title' => 'Comunicado', 'body_html' => '<p>Oi</p>']);
        self::assertStringContainsString('class="lh-top"', $html);
        self::assertStringNotContainsString('lh-mark', $html);
    }

    /** Nenhum documento impresso volta à faixa verde-escura antiga. */
    public function testNoPrintedDocumentKeepsTheGreenBand(): void
    {
        $root = dirname(__DIR__, 3);
        $files = [
            'container/erp/connect/v1/pages/reports/cash-book-document.php',
            'container/erp/connect/v1/pages/public/accountability-link-pdf.php',
            'container/erp/connect/v1/pages/inspections/report-document.php',
            'container/erp/connect/v1/pages/reports/accountability-document.php',
            'container/erp/connect/v1/components/report/head.php',
            'container/app/connect/v1/pages/receipt.php',
            'container/app/connect/v1/pages/notice.php',
            'source/Services/Resident/ResidentCertificates.php',
            'source/Services/Erp/ListDocument.php',
            'source/Services/Erp/LetterheadDocument.php',
        ];
        foreach ($files as $file) {
            $source = (string)file_get_contents($root . '/' . $file);
            self::assertStringContainsString('Letterhead', $source, $file);
            // A faixa antiga era o cabeçalho (.top / .doc-head) com fundo verde-escuro; os botões da tela podem ser verdes.
            self::assertDoesNotMatchRegularExpression('~\.(top|doc-head)\s*\{[^}]*background:\s*(#0b3d2e|#0d2e27|var\(--band\))~', $source, $file);
            self::assertStringNotContainsString('erp-report-band', $source, $file);
            self::assertStringNotContainsString('border-bottom: 4px solid', $source, $file);
        }
        $print = (string)file_get_contents($root . '/container/app/connect/v1/print.php');
        self::assertDoesNotMatchRegularExpression('~\\.doc-head\\s*\\{[^}]*background:~', $print);
    }
}

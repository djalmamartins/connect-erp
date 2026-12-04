<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use MovesOSTests\TestCase;
use Source\Controllers\Erp\Connect\EntryAttachmentScreens;
use Source\Services\Erp\AccountabilityDocument;
use Source\Services\Erp\AccountabilityLinks;
use Source\Services\Erp\EntryAttachments;
use Source\Services\Erp\PdfAnnexPages;

/**
 * ADR 0749: conta e comprovante no lançamento novo e no Dar baixa; na prestação de contas o documento e logo em seguida
 * o comprovante, com PDF moderno juntado e foto depois de PDF como página própria.
 */
final class EntryFilesAccountabilityTest extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    private function file(string $path): string
    {
        return (string)file_get_contents($this->root() . '/' . $path);
    }

    public function testOneOrderEverywhereDocumentThenProof(): void
    {
        self::assertSame(['nota_fiscal', 'conta', 'comprovante', 'recibo', 'outro'], EntryAttachments::ORDER);
        self::assertSame(EntryAttachments::ORDER, AccountabilityLinks::DOCUMENT_ORDER, 'Link público na mesma ordem.');
        self::assertSame("'nota_fiscal', 'conta', 'comprovante', 'recibo', 'outro'", EntryAttachments::orderSql());
        self::assertSame(array_keys(EntryAttachments::KINDS), array_values(array_intersect(EntryAttachments::ORDER, array_keys(EntryAttachments::KINDS))));
        self::assertStringContainsString("FIELD(a.kind, ' . self::orderSql() . ')", $this->file('source/Services/Erp/EntryAttachments.php'));
    }

    public function testNewEntryUploadsKeepDocumentBeforeProofAndIgnoreEmptyFields(): void
    {
        $file = static fn (string $name, int $error = UPLOAD_ERR_OK): array => ['name' => $name, 'tmp_name' => '/tmp/x', 'error' => $error, 'size' => 10];
        $both = EntryAttachmentScreens::newEntryUploads(['attach_proof' => $file('pix.png'), 'attach_doc' => $file('copasa.pdf')], ['attach_doc_kind' => 'conta']);
        self::assertSame([['conta', 'copasa.pdf'], ['comprovante', 'pix.png']], array_map(static fn (array $u): array => [$u['kind'], $u['upload']['name']], $both));

        $nf = EntryAttachmentScreens::newEntryUploads(['attach_doc' => $file('nf.pdf'), 'attach_proof' => $file('', UPLOAD_ERR_NO_FILE)], ['attach_doc_kind' => 'nota_fiscal']);
        self::assertSame(['nota_fiscal'], array_column($nf, 'kind'), 'Campo vazio fica de fora.');

        $forged = EntryAttachmentScreens::newEntryUploads(['attach_doc' => $file('x.pdf')], ['attach_doc_kind' => 'comprovante']);
        self::assertSame(['conta'], array_column($forged, 'kind'), 'O tipo do documento vem de lista fechada; comprovante tem campo próprio.');

        self::assertSame([], EntryAttachmentScreens::newEntryUploads([], []));
        self::assertSame([], EntryAttachmentScreens::newEntryUploads(['attach_doc' => ['name' => ['a'], 'error' => [0]]], []), 'Lista de arquivos no mesmo campo é recusada.');
        $broken = EntryAttachmentScreens::newEntryUploads(['attach_doc' => $file('grande.pdf', UPLOAD_ERR_INI_SIZE)], []);
        self::assertCount(1, $broken, 'Erro de envio segue para o serviço, que explica o motivo.');
        self::assertSame(['conta', 'nota_fiscal', 'recibo', 'outro'], EntryAttachmentScreens::DOCUMENT_KINDS);
    }

    public function testArrangeKeepsDocumentThenProofWithMixedPhotosAndPdfs(): void
    {
        $pdf = static fn (string $path): ?string => str_contains($path, 'ilegivel') ? null : $path . '.legivel';
        $image = static fn (string $path): ?string => $path . '.jpg';
        $annex = static fn (string $kind, string $mime, string $placement, string $path): array => ['kind' => $kind, 'mime' => $mime, 'placement' => $placement, 'absolute' => $path];

        // Conta da Copasa em PDF e comprovante do banco em foto: a foto não pode sair antes da conta.
        $copasa = AccountabilityDocument::arrange([
            $annex('conta', 'application/pdf', 'package', '/d/copasa.pdf'),
            $annex('comprovante', 'image/png', 'embed', '/d/pix.png'),
        ], $pdf, $image);
        self::assertSame(['merge', 'merge'], array_column($copasa, 'placement'));
        self::assertSame(['/d/copasa.pdf.legivel', '/d/pix.png.jpg'], array_column($copasa, 'merge_path'));
        self::assertTrue($copasa[1]['merge_image']);

        // Foto da conta e comprovante em PDF: a foto fica na folha (antes), o PDF vem depois. Ordem certa sem mudar nada.
        $photoFirst = AccountabilityDocument::arrange([
            $annex('conta', 'image/jpeg', 'embed', '/d/conta.jpg'),
            $annex('comprovante', 'application/pdf', 'package', '/d/pix.pdf'),
        ], $pdf, $image);
        self::assertSame(['embed', 'merge'], array_column($photoFirst, 'placement'));

        // PDF que nem a cópia salva: fica citado e a foto seguinte continua na folha.
        $unreadable = AccountabilityDocument::arrange([
            $annex('conta', 'application/pdf', 'package', '/d/ilegivel.pdf'),
            $annex('comprovante', 'image/png', 'embed', '/d/pix.png'),
        ], $pdf, $image);
        self::assertSame(['package', 'embed'], array_column($unreadable, 'placement'));

        // Bloqueado pelo antivírus ou sumido do disco não muda.
        $blocked = AccountabilityDocument::arrange([$annex('conta', 'application/pdf', 'blocked', '/d/v.pdf'), $annex('comprovante', 'application/pdf', 'missing', '')], $pdf, $image);
        self::assertSame(['blocked', 'missing'], array_column($blocked, 'placement'));
    }

    public function testPdfToolsCommandsAndPhotoFit(): void
    {
        self::assertSame(['/usr/bin/qpdf', '--object-streams=disable', '--decrypt', '--', '/a.pdf', '/b.pdf'], PdfAnnexPages::command('qpdf', '/usr/bin/qpdf', '/a.pdf', '/b.pdf'));
        $gs = PdfAnnexPages::command('gs', '/usr/bin/gs', '/a.pdf', '/b.pdf');
        self::assertContains('-dSAFER', $gs);
        self::assertContains('-dCompatibilityLevel=1.4', $gs);
        self::assertSame(['/b.pdf', '/a.pdf'], array_slice($gs, -2), 'Arquivo de entrada por último, saída depois de -o.');
        $this->expectExceptionMessage('Ferramenta de PDF desconhecida.');
        PdfAnnexPages::command('sh', '/bin/sh', '/a.pdf', '/b.pdf');
    }

    public function testPhotoFitsInsideA4Margins(): void
    {
        $tall = PdfAnnexPages::fit(1200, 4000);
        self::assertLessThanOrEqual(297 - 12 - 16 + 0.01, $tall['h']);
        self::assertSame(12.0, (float)$tall['y']);
        $wide = PdfAnnexPages::fit(4000, 1200);
        self::assertLessThanOrEqual(186.01, $wide['w']);
        self::assertEqualsWithDelta((210 - $wide['w']) / 2, $wide['x'], 0.01, 'Centrada.');
        $small = PdfAnnexPages::fit(300, 300);
        self::assertEqualsWithDelta(50.8, $small['w'], 0.01, 'Foto pequena não é esticada (150 dpi).');
    }

    public function testModernPdfBecomesReadableWhenServerHasTool(): void
    {
        $fixture = $this->root() . '/tests/legacy/Fixtures/conta-pdf15-object-streams.pdf';
        self::assertFalse(PdfAnnexPages::readable($fixture), 'O FPDI gratuito não lê PDF com object streams.');
        self::assertNull(PdfAnnexPages::readablePdf('/nao/existe.pdf'));
        if (PdfAnnexPages::binary('qpdf') === null && PdfAnnexPages::binary('gs') === null) {
            self::markTestSkipped('Sem qpdf nem Ghostscript neste ambiente (o Docker do lab tem os dois).');
        }
        $copy = PdfAnnexPages::readablePdf($fixture);
        self::assertNotNull($copy);
        self::assertTrue(PdfAnnexPages::readable((string)$copy));
        self::assertNotSame($fixture, $copy, 'O original não é alterado.');
    }

    public function testScreensOfferFilesOnNewEntryAndOnSettle(): void
    {
        $form = $this->file('container/erp/connect/v1/pages/registry/form.php');
        self::assertStringContainsString('enctype="multipart/form-data"', $form);
        self::assertStringContainsString("components/forms/entry-files", $form);
        $files = $this->file('container/erp/connect/v1/components/forms/entry-files.php');
        foreach (['name="attach_doc"', 'name="attach_proof"', 'name="attach_doc_kind"', 'Conta e comprovante', 'Copasa'] as $needle) {
            self::assertStringContainsString($needle, $files, $needle);
        }
        $registry = $this->file('source/Controllers/Erp/Connect/Registry.php');
        self::assertStringContainsString('EntryAttachmentScreens::attachOnCreate(', $registry);
        self::assertStringContainsString("Access::can('erp.entries.manage', \$user)", $registry, 'Só quem grava lançamentos anexa.');
        self::assertStringContainsString("data-attach-api", $this->file('container/erp/connect/v1/pages/registry/index.php'));
        $js = $this->file('container/erp/connect/v1/assets/js/erp.js');
        self::assertStringContainsString("body.append('kind', 'comprovante')", $js);
        self::assertStringContainsString('Comprovante de pagamento (opcional)', $js);
        self::assertStringContainsString('Comprovante de pagamento (opcional)', $this->file('container/erp/connect/v1/assets/erp.min.js'), 'Bundle publicado com a mudança.');
        self::assertStringContainsString('qpdf', $this->file('docker/app/Dockerfile'));
        self::assertStringContainsString('ghostscript', $this->file('docker/app/Dockerfile'));
    }

    /** ADR 0756: extrato da conta no fim da prestação de contas (regra pura). */
    public function testBankStatementPrefersBankLinesAndShowsDifference(): void
    {
        $bank = ['id' => 3, 'name' => 'Inter conta corrente', 'opening_cents' => 10000, 'closing_cents' => 8000,
            'account' => ['bank_code' => '077', 'branch' => '0001', 'account_number' => '998877-1']];
        $fromBank = AccountabilityDocument::statement($bank, [
            ['on_date' => '2026-10-10', 'description' => 'PAGAMENTO COPASA', 'amount_cents' => -2000],
            ['on_date' => '2026-10-31', 'description' => 'TARIFA', 'amount_cents' => -500],
        ], [['on_date' => '2026-10-10', 'description' => 'Copasa', 'amount_cents' => -2000]]);
        self::assertSame(['bank', 'Banco 077 · Agência 0001 · Conta 998877-1', [8000, 7500], 0, 2500, 7500, -500],
            [$fromBank['source'], $fromBank['number'], array_column($fromBank['rows'], 'balance_cents'), $fromBank['in_cents'], $fromBank['out_cents'], $fromBank['closing_cents'], $fromBank['difference_cents']]);

        $fromLedger = AccountabilityDocument::statement($bank, [], [['on_date' => '2026-10-10', 'description' => 'Copasa', 'amount_cents' => -2000]]);
        self::assertSame(['ledger', [8000], 0], [$fromLedger['source'], array_column($fromLedger['rows'], 'balance_cents'), $fromLedger['difference_cents']]);
        $empty = AccountabilityDocument::statement(['opening_cents' => 10000], [], []);
        self::assertSame(['ledger', [], 10000, ''], [$empty['source'], $empty['rows'], $empty['closing_cents'], $empty['number']]);
        $template = $this->file('container/erp/connect/v1/pages/reports/accountability-document.php');
        self::assertStringContainsString("'Extrato bancário de '", $template);
        self::assertStringContainsString('Extrato do banco não importado para este mês', $template);
    }
}

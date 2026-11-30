<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\AnnouncementAttachments;
use Source\Services\Erp\Announcements;
use Source\Services\Erp\Assemblies;
use Source\Services\Erp\LetterheadDocument;
use Source\Services\Erp\Registry\RegistryNotFound;

/**
 * Comunicado, edital e ata no modelo dos prints do Djalma (ADR 0735): grupos, "fica no app até", lote de vários
 * condomínios, papel timbrado e o edital formatado. Regras puras, sem banco.
 */
final class AnnouncementLetterheadTest extends TestCase
{
    public function testGroupsAreNormalizedAndAllMeansNull(): void
    {
        self::assertNull(Announcements::groups(null));
        self::assertNull(Announcements::groups([]));
        self::assertSame('owner,tenant', Announcements::groups(['tenant', 'owner', 'tenant']), 'Sem repetição e na ordem dos grupos.');
        self::assertSame('board', Announcements::groups('board'));
        self::assertNull(Announcements::groups(array_keys(Announcements::GROUPS)), 'Todos marcados = todos veem.');
        self::assertSame(['Proprietário', 'Síndico e conselho'], Announcements::groupLabels('owner,board'));
        self::assertSame([], Announcements::groupLabels(null));
        foreach ([['porteiro'], 'x', [1]] as $bad) {
            try {
                Announcements::groups($bad);
                self::fail('Aceitou ' . json_encode($bad));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testVisibilityByGroup(): void
    {
        self::assertTrue(Announcements::visibleTo(null, 'tenant', false), 'Sem grupo, todos veem.');
        self::assertTrue(Announcements::visibleTo('owner,tenant', 'tenant', false));
        self::assertFalse(Announcements::visibleTo('owner', 'tenant', false), 'Inquilino não vê o que é só do proprietário.');
        self::assertFalse(Announcements::visibleTo('owner', 'resident', true), 'Conselheiro não vê sem o grupo do conselho.');
        self::assertTrue(Announcements::visibleTo('board', 'resident', true), 'Morador do conselho vê o do conselho.');
        self::assertFalse(Announcements::visibleTo('board', 'owner', false));
    }

    public function testVisibleUntilWindow(): void
    {
        $today = new \DateTimeImmutable('2026-11-30 15:00:00');
        self::assertNull(Announcements::visibleUntil('', $today));
        self::assertSame('2026-11-30', Announcements::visibleUntil('2026-11-30', $today), 'Hoje vale: some amanhã.');
        self::assertSame('2026-12-16', Announcements::visibleUntil('2026-12-16', $today));
        foreach (['2026-11-29', '2028-12-31', '16/12/2026', '2026-02-30'] as $bad) {
            try {
                Announcements::visibleUntil($bad, $today);
                self::fail("Aceitou {$bad}");
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testCondominiumBatch(): void
    {
        self::assertSame([7], Announcements::condominiumIds(['condominium_id' => '7']));
        self::assertSame([3, 9], Announcements::condominiumIds(['condominium_ids' => [3, '9', 3], 'condominium_id' => 1]), 'A lista manda.');
        $this->expectException(RegistryNotFound::class);
        Announcements::condominiumIds(['condominium_ids' => [0]]);
    }

    public function testTooManyCondominiums(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Announcements::condominiumIds(['condominium_ids' => range(1, Announcements::MAX_CONDOMINIUMS + 1)]);
    }

    /** Folha no modelo do PDF do Djalma: Connect, CNPJ, data, condomínio, título, texto, anexos e assinaturas. */
    public function testLetterheadSheet(): void
    {
        $html = LetterheadDocument::html(['condominium' => 'RESIDENCIAL BELAS ARTES (Belo Horizonte / Savassi)', 'title' => 'EDITAL DE CONVOCAÇÃO',
            'date' => '30/11/2026', 'body_html' => '<p>Prezados <strong>Condôminos</strong>,</p><script>alert(1)</script><p onclick="x()">Texto</p>',
            'attachments' => ['orcamento-portao.pdf'], 'signatures' => ['Presidente da mesa', 'Secretário(a)'], 'footnote' => 'SHA-256: abc']);
        foreach (['CONNECT CONDOMÍNIOS LTDA', '43.346.552/0001-69', '30/11/2026', 'RESIDENCIAL BELAS ARTES (Belo Horizonte / Savassi)', 'EDITAL DE CONVOCAÇÃO',
                     '<strong>Condôminos</strong>', 'orcamento-portao.pdf', 'Presidente da mesa', 'Secretário(a)', 'SHA-256: abc'] as $needle) {
            self::assertStringContainsString($needle, $html);
        }
        self::assertStringNotContainsString('<script', $html, 'O texto é limpo de novo antes da folha.');
        self::assertStringNotContainsString('onclick', $html);
        self::assertTrue(LetterheadDocument::mergeable('application/pdf'));
        self::assertTrue(LetterheadDocument::mergeable('image/png'));
        self::assertFalse(LetterheadDocument::mergeable('text/csv'), 'Planilha e texto ficam só na lista de anexos.');
    }

    public function testLetterheadPdfRendersWithImageAttachment(): void
    {
        $png = tempnam(sys_get_temp_dir(), 'png');
        $image = imagecreatetruecolor(40, 20);
        imagepng($image, $png);
        $pdf = LetterheadDocument::pdf(['condominium' => 'Residencial Belas Artes', 'title' => 'Aviso de obra', 'body_html' => '<p>Obra na garagem.</p>'],
            [['path' => $png, 'mime' => 'image/png', 'name' => 'planta.png']]);
        @unlink($png);
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertSame(2, preg_match_all('~/Type\s*/Page[^s]~', $pdf), 'A folha e a imagem, uma página cada.');
    }

    public function testAnnouncementLetterheadData(): void
    {
        $doc = Announcements::letterhead(['condominium_name' => 'Residencial Belas Artes', 'subject' => 'Limpeza da caixa d’água', 'send_at' => '2026-12-01 08:00:00',
            'body' => "Linha 1\n<b>Linha 2</b>"], [['name' => 'aviso-copasa.pdf']]);
        self::assertSame('01/12/2026', $doc['date']);
        self::assertSame(['aviso-copasa.pdf'], $doc['attachments']);
        self::assertStringContainsString('&lt;b&gt;', $doc['body_html'], 'Texto antigo, sem editor, sai escapado.');
        self::assertSame(10485760, AnnouncementAttachments::MAX_BYTES, '10 MB por anexo, como nos prints.');
    }

    /** Edital formatado no modelo do PDF: saudação, datas por extenso, local, pauta e observações. */
    public function testNoticeHtmlFollowsTheModel(): void
    {
        $html = Assemblies::noticeHtml(['kind' => 'extraordinaria', 'mode' => 'virtual', 'title' => 'Portão', 'location' => 'meet.google.com/abc-defg-hij',
            'first_call_at' => '2026-12-15 19:00:00', 'second_call_at' => '2026-12-15 19:30:00'], [['title' => 'Troca do portão da garagem: orçamento e rateio']], 'Belo Horizonte');
        foreach (['Prezados Senhores Condôminos', '<strong>Assembleia Geral Extraordinária Online</strong>', '<strong>15 de dezembro de 2026</strong>',
                     '<strong>19 horas</strong>', '19 horas e 30 minutos em segunda convocação', 'meet.google.com/abc-defg-hij',
                     '<li>Troca do portão da garagem: orçamento e rateio.</li>', 'procuração com poderes específicos', 'Belo Horizonte, ', 'Connect Condomínios'] as $needle) {
            self::assertStringContainsString($needle, $html);
        }
        $plain = Assemblies::noticeHtml(['kind' => 'ordinaria', 'mode' => 'presencial', 'title' => 'AGO', 'location' => 'Salão de festas <b>',
            'first_call_at' => '2027-03-10 20:00:00', 'second_call_at' => null], []);
        self::assertStringContainsString('Assembleia Geral Ordinária Presencial', $plain);
        self::assertStringNotContainsString('segunda convocação', $plain);
        self::assertStringContainsString('Salão de festas &lt;b&gt;', $plain, 'Dados do cadastro saem escapados.');
    }

    public function testMinutesSheetKeepsGeneratedTextAndHash(): void
    {
        $sheet = Assemblies::minutesSheet(['kind' => 'extraordinaria', 'condominium_name' => 'Residencial Belas Artes', 'closed_at' => '2026-12-15 21:10:00',
            'minutes' => "Ata da assembleia.\n1. Portão\n   Resultado: APROVADO.", 'minutes_sha256' => str_repeat('a', 64), 'minutes_notes' => '<p>Síndico apresentou 3 orçamentos.</p>']);
        self::assertSame('ATA DA ASSEMBLEIA GERAL EXTRAORDINÁRIA', $sheet['title']);
        self::assertSame('15/12/2026', $sheet['date']);
        self::assertStringContainsString('Resultado: APROVADO.', $sheet['body_html']);
        self::assertStringContainsString('Síndico apresentou 3 orçamentos.', $sheet['body_html']);
        self::assertSame(['Presidente da mesa', 'Secretário(a)'], $sheet['signatures']);
        self::assertStringContainsString(str_repeat('a', 64), $sheet['footnote']);
    }

    /** Descadastro do comunicado por e-mail (ADR 0736): token assinado, sem prazo, recusa qualquer alteração. */
    public function testUnsubscribeTokenIsSignedAndStrict(): void
    {
        $token = \Source\Services\Erp\NoticeUnsubscribe::token(42);
        self::assertMatchesRegularExpression('/^42\.[a-f0-9]{32}$/', $token);
        self::assertSame(42, \Source\Services\Erp\NoticeUnsubscribe::residentOf($token));
        self::assertSame($token, \Source\Services\Erp\NoticeUnsubscribe::token(42), 'Sempre o mesmo link para a pessoa.');
        [$id, $sig] = explode('.', $token);
        foreach (['43.' . $sig, $id . '.' . strrev($sig), $id, '', '0.' . $sig, '42.' . strtoupper($sig), '42.' . $sig . 'x'] as $bad) {
            self::assertNull(\Source\Services\Erp\NoticeUnsubscribe::residentOf($bad), "Aceitou {$bad}");
        }
        self::assertTrue(\Source\Services\Erp\ResidentEmailPolicy::allows('announcement.email'));
        self::assertFalse(\Source\Services\Erp\ResidentEmailPolicy::allows('announcement.published'), 'Sem a marcação, o comunicado não vai por e-mail.');
        self::assertSame('notices', \Source\Services\Erp\NotificationDispatcher::NOTICES['announcement.email']['audience']);
    }
}

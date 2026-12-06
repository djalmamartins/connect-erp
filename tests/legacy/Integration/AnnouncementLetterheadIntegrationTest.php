<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\AnnouncementAttachments;
use Source\Services\Erp\Announcements;
use Source\Services\Erp\Assemblies;
use Source\Services\Erp\NoticeUnsubscribe;
use Source\Services\Erp\NotificationDispatcher;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\ResidentPortalPermissions;
use Source\Services\Erp\VirtualDisk;
use Source\Services\Resident\ResidentLinks;
use Source\Services\Resident\ResidentPortal;

/**
 * Comunicado, edital e ata no modelo dos prints (ADR 0735), com o banco de verdade: vários condomínios num lote,
 * grupos, "fica no app até", edição sem novo aviso, anexos no Disco Virtual, o que o morador vê e os PDFs.
 */
final class AnnouncementLetterheadIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private int $gamma;
    private int $unitA;
    private int $unitB;
    private User $admin;
    private User $owner;
    private User $tenant;
    private User $counselor;
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Residencial Belas Artes', 'Edifício Serra do Curral', 'Condomínio Pampulha'] as $name) {
            $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute([$name, 'active']);
        }
        $this->gamma = (int)$this->pdo->lastInsertId();
        $this->beta = $this->gamma - 1;
        $this->alpha = $this->gamma - 2;
        $this->unitA = $this->unit($this->alpha, '101');
        $this->unitB = $this->unit($this->alpha, '102');
        $this->unit($this->beta, '201');
        $adminId = $this->createUser(['level' => 2]);
        $scope = new CondominiumScope($this->pdo);
        $scope->grant($adminId, $this->alpha);
        $scope->grant($adminId, $this->beta);
        $this->admin = (new User())->findById($adminId);
        $this->owner = $this->resident($this->unitA, 'Ana Proprietária', 'owner');
        $this->tenant = $this->resident($this->unitB, 'Beto Inquilino', 'tenant');
        $this->counselor = $this->resident($this->unitB, 'Carla Conselheira', 'resident');
        $residentId = (int)$this->pdo->query("SELECT id FROM erp_residents WHERE name = 'Carla Conselheira'")->fetchColumn();
        $this->pdo->prepare("INSERT INTO erp_board_members (condominium_id, role, name, resident_id, term_starts_on, term_ends_on, email, phone) VALUES (?, 'fiscal', 'Carla Conselheira', ?, CURDATE() - INTERVAL 1 MONTH, CURDATE() + INTERVAL 1 YEAR, 'carla@morador.test', '31999990000')")
            ->execute([$this->alpha, $residentId]);
        (new ResidentPortalPermissions($this->pdo))->set($this->admin, $this->alpha, 'announcements', true);
        $this->root = sys_get_temp_dir() . '/ann-root-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->root);
        }
        parent::tearDown();
    }

    public function testBatchGroupsUntilAndResidentView(): void
    {
        $service = new Announcements($this->pdo);
        $created = $service->announce($this->admin, ['condominium_ids' => [$this->alpha, $this->beta], 'subject' => 'Limpeza da caixa d’água',
            'body' => '<p>A <strong>Copasa</strong> avisa: falta de água na terça.</p>', 'groups' => ['owner', 'tenant'], 'visible_until' => date('Y-m-d', strtotime('+10 days'))]);
        self::assertCount(2, $created['batch'], 'Um comunicado por condomínio do lote.');
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(DISTINCT batch_key) FROM erp_announcements')->fetchColumn(), 'Mesmo lote.');
        self::assertSame('owner,tenant', $created['groups']);
        self::assertSame(['Proprietário', 'Inquilino'], $created['group_labels']);

        $portal = new ResidentPortal($this->pdo);
        $forOwner = $portal->announcements($this->link($this->owner));
        self::assertSame(['Limpeza da caixa d’água'], array_column($forOwner, 'subject'));
        self::assertStringContainsString('<strong>Copasa</strong>', $forOwner[0]['body_html']);
        self::assertSame(['Limpeza da caixa d’água'], array_column($portal->announcements($this->link($this->tenant)), 'subject'));
        self::assertSame([], $portal->announcements($this->link($this->counselor)), 'Morador fora dos grupos não vê.');

        $board = $service->announce($this->admin, ['condominium_id' => $this->alpha, 'subject' => 'Reunião do conselho', 'body' => 'Pauta da reunião do conselho fiscal.', 'groups' => ['board']]);
        self::assertSame(['Reunião do conselho'], array_column($portal->announcements($this->link($this->counselor)), 'subject'), 'Conselheiro vê o do conselho.');
        self::assertNotContains('Reunião do conselho', array_column($portal->announcements($this->link($this->owner)), 'subject'));

        // Fica no app até ontem: some sozinho.
        $this->pdo->prepare('UPDATE erp_announcements SET visible_until = CURDATE() - INTERVAL 1 DAY WHERE id = ?')->execute([(int)$created['id']]);
        self::assertSame([], $portal->announcements($this->link($this->owner)));
        self::assertTrue($service->find($this->admin, (int)$created['id'])['removed']);

        try {
            $service->announce($this->admin, ['condominium_ids' => [$this->alpha, $this->gamma], 'subject' => 'Fora do escopo', 'body' => 'Texto do comunicado.']);
            self::fail('Condomínio fora do escopo no lote.');
        } catch (RegistryNotFound) {
            self::assertSame(3, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_announcements')->fetchColumn(), 'Tudo ou nada: nada novo.');
        }
        try {
            $service->announce($this->admin, ['condominium_ids' => [$this->alpha, $this->beta], 'audience' => 'units', 'unit_ids' => [$this->unitA],
                'subject' => 'Só unidades', 'body' => 'Texto do comunicado.']);
            self::fail('Unidades com vários condomínios.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        self::assertGreaterThan(0, $board['id']);
    }

    /** Botão "Todos os condomínios" (ADR 0774): escopo inteiro, sem quem está fora, e o sem unidade fica de fora sem barrar. */
    public function testAllCondominiumsUsesScopeAndSkipsWithoutUnits(): void
    {
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Edifício Savassi Sem Unidades', 'active']);
        $empty = (int)$this->pdo->lastInsertId();
        (new CondominiumScope($this->pdo))->grant((int)$this->admin->id, $empty);
        $service = new Announcements($this->pdo);

        $created = $service->announce($this->admin, ['all_condominiums' => true, 'subject' => 'Recesso de fim de ano', 'body' => 'A administração fecha de 24/12 a 01/01.',
            'condominium_ids' => [$this->gamma]]);
        $ids = array_map('intval', array_column($created['batch'], 'condominium_id'));
        sort($ids);
        self::assertSame([$this->alpha, $this->beta], $ids, 'Só o escopo, ignorando a lista enviada.');
        self::assertSame(['Edifício Savassi Sem Unidades'], $created['skipped']);
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_announcements WHERE condominium_id = {$this->gamma}")->fetchColumn());

        try {
            $service->announce($this->admin, ['all_condominiums' => true, 'audience' => 'units', 'unit_ids' => [$this->unitA], 'subject' => 'Só unidades', 'body' => 'Texto do comunicado.']);
            self::fail('Unidades com todos os condomínios.');
        } catch (InvalidArgumentException) {
            self::assertSame(2, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_announcements')->fetchColumn(), 'Nada novo.');
        }
    }

    public function testEditDoesNotNotifyAgainAndMovesScheduledEvents(): void
    {
        $service = new Announcements($this->pdo);
        $scheduled = $service->announce($this->admin, ['condominium_id' => $this->alpha, 'subject' => 'Dedetização', 'body' => 'Dedetização das áreas comuns.',
            'send_at' => date('Y-m-d H:i', strtotime('+2 days'))]);
        $events = (int)$this->pdo->query('SELECT COUNT(*) FROM erp_notification_outbox')->fetchColumn();
        $later = date('Y-m-d H:i', strtotime('+3 days'));
        $edited = $service->update($this->admin, (int)$scheduled['id'], ['subject' => 'Dedetização remarcada', 'body' => '<p>Nova data.</p>', 'groups' => ['owner'],
            'send_at' => $later, 'print_attachments_only' => true]);
        self::assertSame('Dedetização remarcada', $edited['subject']);
        self::assertNotNull($edited['edited_at']);
        self::assertTrue($edited['print_attachments_only']);
        self::assertSame($events, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_notification_outbox')->fetchColumn(), 'Editar não cria aviso novo.');
        self::assertSame($later . ':00', (string)$this->pdo->query("SELECT MIN(available_at) FROM erp_notification_outbox WHERE subject_id = " . (int)$scheduled['id'])->fetchColumn(),
            'Os avisos do comunicado andam com a nova data.');

        $published = $service->announce($this->admin, ['condominium_id' => $this->alpha, 'subject' => 'Já publicado', 'body' => 'Texto já publicado.']);
        $sendAt = $published['send_at'];
        $service->update($this->admin, (int)$published['id'], ['send_at' => date('Y-m-d H:i', strtotime('+5 days'))]);
        self::assertSame($sendAt, $service->find($this->admin, (int)$published['id'])['send_at'], 'O que já saiu não muda de data.');

        $service->cancel($this->admin, (int)$scheduled['id'], 'Remarcado de novo');
        $this->expectException(DomainException::class);
        $service->update($this->admin, (int)$scheduled['id'], ['subject' => 'Outra']);
    }

    public function testAttachmentsGoToVirtualDiskAndPdf(): void
    {
        $service = new Announcements($this->pdo);
        $a = $service->announce($this->admin, ['condominium_id' => $this->alpha, 'subject' => 'Obra do portão', 'body' => '<p>Orçamentos em anexo.</p>']);
        $attachments = new AnnouncementAttachments($this->pdo, new VirtualDisk($this->pdo, null, $this->root, true));
        $pdf = $this->tempPdf();
        $copy = (string)tempnam(sys_get_temp_dir(), 'pdf');
        copy($pdf, $copy);   // mesmo conteúdo: o FPDF grava a hora, e um PDF novo pode mudar de um segundo para o outro
        $first = $attachments->attach($this->admin, (int)$a['id'], ['name' => 'orcamento.pdf', 'tmp_name' => $pdf, 'error' => UPLOAD_ERR_OK, 'size' => filesize($pdf)]);
        self::assertSame('orcamento.pdf', $first['name']);
        self::assertSame('comunicados', $this->pdo->query('SELECT folder FROM erp_documents WHERE id = ' . (int)$first['document_id'])->fetchColumn(), 'Pasta Comunicados do Disco Virtual.');
        $again = $attachments->attach($this->admin, (int)$a['id'], ['name' => 'orcamento.pdf', 'tmp_name' => $copy, 'error' => UPLOAD_ERR_OK]);
        self::assertSame($first['id'], $again['id'], 'Mesmo arquivo: reaproveita, sem cópia.');
        self::assertCount(1, $service->find($this->admin, (int)$a['id'])['attachments']);

        $content = $service->pdf($this->admin, (int)$a['id'], $attachments)['content'];
        self::assertStringStartsWith('%PDF-', $content);
        self::assertGreaterThanOrEqual(2, preg_match_all('~/Type\s*/Page[^s]~', $content), 'A folha e o anexo.');

        $residentPdf = (new ResidentPortal($this->pdo))->announcementPdf($this->link($this->owner), (int)$a['id'], $attachments);
        self::assertStringStartsWith('%PDF-', $residentPdf);
        self::assertGreaterThanOrEqual(2, preg_match_all('~/Type\s*/Page[^s]~', $residentPdf), 'O morador recebe a folha e o anexo.');
        $file = (new ResidentPortal($this->pdo))->announcementFile($this->link($this->owner), (int)$a['id'], $first['id'], $attachments);
        self::assertSame('orcamento.pdf', $file['name']);

        $attachments->detach($this->admin, (int)$a['id'], $first['id']);
        self::assertSame([], $service->find($this->admin, (int)$a['id'])['attachments']);
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_documents WHERE deleted_at IS NULL')->fetchColumn(), 'O arquivo fica no Disco Virtual.');
        $this->expectException(RegistryNotFound::class);
        (new ResidentPortal($this->pdo))->announcementFile($this->link($this->owner), (int)$a['id'], $first['id'], $attachments);
    }

    public function testResidentCannotOpenAnnouncementOutsideTheirGroup(): void
    {
        $a = (new Announcements($this->pdo))->announce($this->admin, ['condominium_id' => $this->alpha, 'subject' => 'Só proprietários', 'body' => 'Texto só para os proprietários.', 'groups' => ['owner']]);
        $this->expectException(RegistryNotFound::class);
        (new ResidentPortal($this->pdo))->announcementPdf($this->link($this->tenant), (int)$a['id']);
    }

    public function testNoticeEditorAndMinutesNotes(): void
    {
        $assemblies = new Assemblies($this->pdo);
        $created = $assemblies->create($this->admin, ['condominium_id' => $this->alpha, 'kind' => 'extraordinaria', 'mode' => 'virtual', 'title' => 'Portão da garagem',
            'location' => 'meet.google.com/abc-defg-hij', 'first_call_at' => date('Y-m-d 19:00', strtotime('+15 days')), 'second_call_at' => date('Y-m-d 19:30', strtotime('+15 days')),
            'items' => [['title' => 'Troca do portão: orçamento e rateio', 'vote_basis' => 'fraction', 'quorum' => 'simple']]]);
        $id = (int)$created['id'];
        self::assertStringContainsString('Troca do portão: orçamento e rateio', $assemblies->notice($this->admin, $id), 'Modelo com a pauta.');
        $assemblies->saveNotice($this->admin, $id, '<p>Edital ajustado pela equipe, com a pauta e o link.</p>');
        self::assertTrue($assemblies->find($this->admin, $id)['notice_edited']);
        self::assertStringStartsWith('%PDF-', $assemblies->noticePdf($this->admin, $id)['content'], 'Prévia do edital no rascunho.');

        $assemblies->convene($this->admin, $id);
        $announcement = (int)$this->pdo->query('SELECT announcement_id FROM erp_assemblies WHERE id = ' . $id)->fetchColumn();
        self::assertStringContainsString('Edital ajustado pela equipe', (string)$this->pdo->query('SELECT body FROM erp_announcements WHERE id = ' . $announcement)->fetchColumn(),
            'O comunicado do edital sai com o texto ajustado.');
        try {
            $assemblies->saveNotice($this->admin, $id, '<p>Mudou depois da convocação.</p>');
            self::fail('Edital mudou depois de convocar.');
        } catch (DomainException) {
            self::assertTrue(true);
        }
        try {
            $assemblies->saveMinutesNotes($this->admin, $id, '<p>Antes de encerrar.</p>');
            self::fail('Texto da ata antes de encerrar.');
        } catch (DomainException) {
            self::assertTrue(true);
        }

        // Encerrada (direto no banco, como se a votação tivesse terminado): o texto livre entra fora do SHA-256.
        $this->pdo->prepare("UPDATE erp_assemblies SET status = 'closed', opened_at = NOW(), closed_at = NOW(), minutes = 'Ata gerada.', minutes_sha256 = ? WHERE id = ?")
            ->execute([hash('sha256', 'Ata gerada.'), $id]);
        $closed = $assemblies->saveMinutesNotes($this->admin, $id, '<p>O síndico apresentou três orçamentos de empresas de BH.</p>');
        self::assertStringContainsString('três orçamentos', (string)$closed['minutes_notes_html']);
        self::assertSame(hash('sha256', 'Ata gerada.'), $closed['minutes_sha256'], 'A ata gerada não muda.');
        self::assertStringStartsWith('%PDF-', $assemblies->minutesPdf($this->admin, $id)['content']);
    }

    private function tempPdf(): string
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'pdf');
        $fpdf = new \FPDF();
        $fpdf->AddPage();
        $fpdf->SetFont('Arial', '', 12);
        $fpdf->Cell(40, 10, 'Orcamento');
        $fpdf->Output('F', $path);
        return $path;
    }

    private function link(User $user): array
    {
        return (new ResidentLinks($this->pdo))->forUser($user)[0];
    }

    private function unit(int $condominium, string $number): int
    {
        $this->pdo->prepare("INSERT INTO erp_units (condominium_id, number, type) VALUES (?, ?, 'apartamento')")->execute([$condominium, $number]);
        return (int)$this->pdo->lastInsertId();
    }

    /** Também por e-mail (ADR 0736): só com a marcação, só os grupos do comunicado, com o link de descadastro que funciona. */
    public function testMarkedAnnouncementGoesByEmailToItsGroupsWithUnsubscribe(): void
    {
        $service = new Announcements($this->pdo);
        $service->announce($this->admin, ['condominium_id' => $this->alpha, 'subject' => 'Só no app', 'body' => 'Comunicado sem e-mail marcado.']);
        $queued = [];
        $dispatcher = new NotificationDispatcher($this->pdo, 'development', 'sandbox', 'caixa@mailpit.local', function (string $subject, string $body, string $email, string $name) use (&$queued): int {
            $queued[] = compact('subject', 'body', 'email', 'name');
            return count($queued);
        });
        $dispatcher->dispatch();
        self::assertSame([], $queued, 'Sem a marcação, nada vai por e-mail (ADR 0601).');

        $mailed = $service->announce($this->admin, ['condominium_id' => $this->alpha, 'subject' => 'Dedetização da garagem', 'body' => '<p>Dedetização na quinta.</p>',
            'groups' => ['owner', 'resident'], 'send_email' => true]);
        self::assertTrue($mailed['send_email']);
        self::assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_notification_outbox WHERE event_type = 'announcement.email' AND status = 'pending' AND subject_id = " . (int)$mailed['id'])->fetchColumn(), 'Um aviso por unidade.');
        $dispatcher->dispatch();
        self::assertEqualsCanonicalizing(['Ana Proprietária', 'Carla Conselheira'], array_column($queued, 'name'), 'O inquilino fica de fora: o comunicado é de proprietário e morador.');
        foreach ($queued as $mail) {
            self::assertSame('[TESTE] Dedetização da garagem', $mail['subject']);
            self::assertStringContainsString('/descadastrar/', $mail['body']);
            self::assertStringContainsString('<p>Dedetização na quinta.</p>', $mail['body']);
        }

        $ana = (int)$this->pdo->query("SELECT id FROM erp_residents WHERE name = 'Ana Proprietária'")->fetchColumn();
        $unsubscribe = new NoticeUnsubscribe($this->pdo);
        self::assertFalse($unsubscribe->optOut(NoticeUnsubscribe::token($ana) . 'x'));
        self::assertSame(['name' => 'Ana', 'condominium' => 'Residencial Belas Artes', 'opted_out' => false], $unsubscribe->find(NoticeUnsubscribe::token($ana)));
        self::assertTrue($unsubscribe->optOut(NoticeUnsubscribe::token($ana)));
        self::assertSame(1, (int)$this->pdo->query("SELECT notices_opt_out FROM erp_residents WHERE id = {$ana}")->fetchColumn());
        self::assertTrue($unsubscribe->optOut(NoticeUnsubscribe::token($ana)), 'Clicar de novo não quebra.');

        $queued = [];
        $service->announce($this->admin, ['condominium_id' => $this->alpha, 'subject' => 'Segundo comunicado', 'body' => 'Outro comunicado por e-mail.', 'send_email' => true]);
        $dispatcher->dispatch();
        self::assertNotContains('Ana Proprietária', array_column($queued, 'name'), 'Quem descadastrou não recebe mais.');
        self::assertContains('Beto Inquilino', array_column($queued, 'name'));
    }

    private function resident(int $unit, string $name, string $relationship): User
    {
        $userId = $this->createUser();
        $this->pdo->prepare('INSERT INTO erp_residents (condominium_id, unit_id, unit_label, relationship, name, email, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$this->alpha, $unit, (string)$unit, $relationship, $name, 'm' . $userId . '@morador.test', $userId]);
        return (new User())->findById($userId);
    }
}

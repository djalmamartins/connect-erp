<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\VirtualDisk;
use Source\Services\OnboardingAttachments;
use Source\Services\OnboardingChecklist;
use Source\Services\OnboardingComments;
use Source\Services\OnboardingItemNotFound;
use Source\Services\OnboardingValidationError;

/** Checklist de chegada em quadro de equipe (ADR 0694): anexo, app do morador, conversa e Meu Dia. */
final class OnboardingBoardTest extends TestCase
{
    private const TODAY = '2026-11-28';
    private int $condo;
    private int $other;
    private User $admin;
    private int $ana;
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES ('Residencial Aurora', 'active')")->execute();
        $this->condo = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES ('Outro', 'active')")->execute();
        $this->other = (int)$this->pdo->lastInsertId();
        $id = $this->createUser(['level' => 5, 'first_name' => 'Djalma', 'last_name' => 'Teste']);
        (new CondominiumScope($this->pdo))->grant($id, $this->condo);
        $this->admin = (new User())->findById($id);
        $this->ana = $this->createUser(['level' => 5, 'first_name' => 'Ana', 'last_name' => 'Souza']);
        $this->root = sys_get_temp_dir() . '/onb-root-' . bin2hex(random_bytes(4));
        $this->checklist()->start($this->condo);
        $this->checklist()->start($this->other);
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

    public function testAttachmentGoesToVirtualDiskAndResidentApp(): void
    {
        $cnpj = $this->item('cnpj');
        $attachments = $this->attachments();
        $attachment = $attachments->attach($this->admin, $this->condo, $cnpj['id'], $this->pdf('cartao-cnpj.pdf'), []);

        self::assertSame('CNPJ do condomínio', $attachment['title'], 'Sem nome informado, usa o título do item.');
        self::assertSame('documentos', $attachment['folder']);
        self::assertTrue($attachment['shared_with_residents'], 'Documentação já vem marcada para o app.');
        $shared = (new VirtualDisk($this->pdo, null, $this->root, true))->sharedWithResidents($this->condo);
        self::assertSame([$attachment['document_id']], array_column($shared, 'id'), 'O morador vê o arquivo em Documentos do prédio.');

        $item = $this->checklist()->item($this->condo, $cnpj['id']);
        self::assertCount(1, $item['attachments']);

        // O mesmo arquivo de novo não duplica no Disco Virtual nem no item.
        $again = $attachments->attach($this->admin, $this->condo, $cnpj['id'], $this->pdf('cartao-cnpj.pdf'), []);
        self::assertSame($attachment['id'], $again['id']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_documents WHERE condominium_id = {$this->condo}")->fetchColumn());

        $attachments->share($this->admin, $this->condo, $cnpj['id'], $attachment['id'], false);
        self::assertSame([], (new VirtualDisk($this->pdo, null, $this->root, true))->sharedWithResidents($this->condo));

        $attachments->detach($this->admin, $this->condo, $cnpj['id'], $attachment['id']);
        self::assertSame([], $this->checklist()->item($this->condo, $cnpj['id'])['attachments']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_documents WHERE deleted_at IS NULL AND condominium_id = {$this->condo}")->fetchColumn(),
            'Tirar do item não apaga o arquivo do Disco Virtual.');
        self::assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'condominium_onboarding_attachments'")->fetchColumn());
    }

    public function testInternalCategoryStaysOutOfAppAndAtasFolder(): void
    {
        $elevator = $this->itemInCategory('manutencao');
        $internal = $this->attachments()->attach($this->admin, $this->condo, $elevator['id'], $this->pdf('contrato.pdf', 'contrato'), ['title' => 'Contrato do elevador']);
        self::assertFalse($internal['shared_with_residents']);
        self::assertSame('contratos', $internal['folder']);

        $ata = $this->item('ata_sindico');
        self::assertSame('atas', $this->attachments()->attach($this->admin, $this->condo, $ata['id'], $this->pdf('ata.pdf', 'ata'), [])['folder']);
    }

    public function testAttachmentRespectsCondominiumAndRejectsBadFile(): void
    {
        $foreign = $this->checklist()->items($this->other)[0];
        try {
            $this->attachments()->attach($this->admin, $this->condo, $foreign['id'], $this->pdf('x.pdf'), []);
            self::fail('Item de outro condomínio aceito.');
        } catch (OnboardingItemNotFound) {
            self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_documents')->fetchColumn());
        }

        $tmp = (string)tempnam(sys_get_temp_dir(), 'exe');
        file_put_contents($tmp, "MZ\x90\x00binario");
        $this->expectException(OnboardingValidationError::class);
        $this->attachments()->attach($this->admin, $this->condo, $this->item('cnpj')['id'], ['name' => 'virus.pdf', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK], []);
    }

    public function testCommentsAreIsolatedAndValidated(): void
    {
        $cnpj = $this->item('cnpj');
        $comments = new OnboardingComments($this->pdo);
        $comment = $comments->add($this->admin, $this->condo, $cnpj['id'], "  Liguei no cartório <b>ok</b>\r\n");
        self::assertSame('Liguei no cartório <b>ok</b>', $comment['body'], 'Guardado como veio; a tela escapa.');
        self::assertSame('Djalma Teste', $comment['author']);
        self::assertSame(1, $this->checklist()->item($this->condo, $cnpj['id'])['comments_count']);

        try {
            $comments->add($this->admin, $this->condo, $cnpj['id'], '   ');
            self::fail('Mensagem vazia aceita.');
        } catch (OnboardingValidationError $error) {
            self::assertArrayHasKey('body', $error->errors);
        }
        $this->expectException(OnboardingItemNotFound::class);
        $comments->list($this->other, $cnpj['id']);
    }

    public function testResponsibleGetsTaskInMyDayAutomatically(): void
    {
        $cnpj = $this->item('cnpj');
        $item = $this->checklist()->update($this->condo, $cnpj['id'], ['status' => 'action_required', 'responsible_user_id' => (string)$this->ana], (int)$this->admin->id);

        self::assertSame('2026-12-28', $item['due_date']);
        self::assertSame('2026-12-25', $item['work_date'], 'Sem dia escolhido: 3 dias antes do prazo.');
        self::assertTrue($item['in_my_day']);
        $event = $this->event($cnpj['id']);
        self::assertSame(['Checklist: CNPJ do condomínio', '2026-12-25 08:00:00', 'task', 'scheduled', $this->ana, $this->condo],
            [$event['title'], $event['starts_at'], $event['type'], $event['status'], (int)$event['assigned_to'], (int)$event['condominium_id']]);

        $moved = $this->checklist()->update($this->condo, $cnpj['id'], ['work_date' => '2026-12-01'], (int)$this->admin->id);
        self::assertSame('2026-12-01', $moved['work_date']);
        self::assertSame('2026-12-01 08:00:00', $this->event($cnpj['id'])['starts_at'], 'Trocar o dia move a tarefa, sem criar outra.');
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM studio_calendar_events')->fetchColumn());

        $this->checklist()->update($this->condo, $cnpj['id'], ['status' => 'regular'], (int)$this->admin->id);
        self::assertSame('completed', $this->event($cnpj['id'])['status'], 'Item em dia conclui a tarefa do Meu Dia.');

        $this->checklist()->update($this->condo, $cnpj['id'], ['status' => 'in_progress'], (int)$this->admin->id);
        self::assertSame('scheduled', $this->event($cnpj['id'])['status'], 'Reaberto: tarefa nova no Meu Dia.');
        self::assertSame(['completed', 'scheduled'], $this->pdo->query('SELECT status FROM studio_calendar_events ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN));

        $this->checklist()->update($this->condo, $cnpj['id'], ['responsible_user_id' => ''], (int)$this->admin->id);
        $row = $this->pdo->query("SELECT calendar_event_id FROM condominium_onboarding_items WHERE id = {$cnpj['id']}")->fetchColumn();
        self::assertNull($row === false ? null : $row, 'Sem responsável, o item sai do Meu Dia.');
    }

    public function testPendingItemWithoutDayIsNotScheduledAndCancelOnRemovingDay(): void
    {
        $regimento = $this->item('regimento');
        $item = $this->checklist()->update($this->condo, $regimento['id'], ['responsible_user_id' => (string)$this->ana]);
        self::assertNull($item['work_date'], 'A verificar sem dia escolhido não entra sozinho.');
        self::assertFalse($item['in_my_day']);

        $scheduled = $this->checklist()->update($this->condo, $regimento['id'], ['work_date' => '2026-11-30']);
        self::assertTrue($scheduled['in_my_day']);
        $eventId = (int)$this->pdo->query("SELECT calendar_event_id FROM condominium_onboarding_items WHERE id = {$regimento['id']}")->fetchColumn();

        $this->checklist()->update($this->condo, $regimento['id'], ['work_date' => '']);
        self::assertSame('cancelled', $this->pdo->query("SELECT status FROM studio_calendar_events WHERE id = {$eventId}")->fetchColumn());
    }

    public function testTeamMembersEachGetTheirOwnTaskInMyDay(): void
    {
        $bruno = $this->createUser(['level' => 5, 'first_name' => 'Bruno', 'last_name' => 'Lima']);
        $cnpj = $this->item('cnpj');
        $item = $this->checklist()->update($this->condo, $cnpj['id'], ['status' => 'action_required', 'responsible_user_id' => (string)$this->ana,
            'team_user_ids' => [(string)$bruno, (string)$this->ana]], (int)$this->admin->id);

        self::assertSame([$bruno], array_column($item['team'], 'id'), 'O responsável não entra de novo na equipe.');
        self::assertTrue($item['team'][0]['in_my_day']);
        $tasks = $this->pdo->query("SELECT assigned_to, starts_at, status FROM studio_calendar_events ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC);
        self::assertSame([[$this->ana, '2026-12-25 08:00:00', 'scheduled'], [$bruno, '2026-12-25 08:00:00', 'scheduled']],
            array_map(static fn(array $t): array => [(int)$t['assigned_to'], $t['starts_at'], $t['status']], $tasks), 'Cada pessoa tem a própria tarefa no mesmo dia.');

        $this->checklist()->update($this->condo, $cnpj['id'], ['work_date' => '2026-12-02'], (int)$this->admin->id);
        self::assertSame(['2026-12-02 08:00:00'], array_values(array_unique($this->pdo->query('SELECT starts_at FROM studio_calendar_events')->fetchAll(\PDO::FETCH_COLUMN))),
            'Trocar o dia move a tarefa de todos.');

        $this->checklist()->update($this->condo, $cnpj['id'], ['team_user_ids' => []], (int)$this->admin->id);
        self::assertSame('cancelled', $this->pdo->query("SELECT status FROM studio_calendar_events WHERE assigned_to = {$bruno}")->fetchColumn(), 'Quem sai da equipe sai do Meu Dia.');
        self::assertSame([], $this->checklist()->item($this->condo, $cnpj['id'])['team']);

        $this->checklist()->update($this->condo, $cnpj['id'], ['team_user_ids' => [(string)$bruno]], (int)$this->admin->id);
        $this->checklist()->update($this->condo, $cnpj['id'], ['status' => 'regular'], (int)$this->admin->id);
        self::assertSame(['completed'], array_values(array_unique($this->pdo->query("SELECT status FROM studio_calendar_events WHERE status <> 'cancelled'")->fetchAll(\PDO::FETCH_COLUMN))),
            'Item em dia conclui a tarefa de todos.');
    }

    public function testTeamWithoutResponsibleIsScheduledAndValidated(): void
    {
        $bruno = $this->createUser(['level' => 5, 'first_name' => 'Bruno', 'last_name' => 'Lima']);
        $convencao = $this->item('convencao');
        $item = $this->checklist()->update($this->condo, $convencao['id'], ['status' => 'in_progress', 'team_user_ids' => [(string)$bruno]]);
        self::assertNull($item['responsible']);
        self::assertNotNull($item['work_date'], 'Só com equipe, o dia também é escolhido sozinho.');
        self::assertSame($bruno, (int)$this->pdo->query('SELECT assigned_to FROM studio_calendar_events')->fetchColumn());

        foreach ([['abc'], [999999], 'x', array_fill(0, 11, (string)$bruno)] as $bad) {
            try {
                $this->checklist()->update($this->condo, $convencao['id'], ['team_user_ids' => $bad]);
                if (is_array($bad) && count($bad) === 11) {
                    // Repetidos contam uma vez só: 11 vezes a mesma pessoa é uma pessoa.
                    self::assertSame([$bruno], array_column($this->checklist()->item($this->condo, $convencao['id'])['team'], 'id'));
                    continue;
                }
                self::fail('Equipe inválida aceita: ' . json_encode($bad));
            } catch (OnboardingValidationError $error) {
                self::assertArrayHasKey('team_user_ids', $error->errors);
            }
        }
    }

    private function checklist(): OnboardingChecklist
    {
        return new OnboardingChecklist($this->pdo, new DateTimeImmutable(self::TODAY));
    }

    private function attachments(): OnboardingAttachments
    {
        return new OnboardingAttachments($this->pdo, new VirtualDisk($this->pdo, null, $this->root, true));
    }

    /** @return array<string, mixed> */
    private function item(string $code): array
    {
        foreach ($this->checklist()->items($this->condo) as $item) {
            if ($item['code'] === $code) {
                return $item;
            }
        }
        self::fail("Item {$code} não encontrado.");
    }

    /** @return array<string, mixed> */
    private function itemInCategory(string $category): array
    {
        foreach ($this->checklist()->items($this->condo) as $item) {
            if ($item['category'] === $category) {
                return $item;
            }
        }
        self::fail("Nenhum item em {$category}.");
    }

    /** @return array<string, mixed> */
    private function event(int $itemId): array
    {
        $row = $this->pdo->query("SELECT e.* FROM studio_calendar_events e JOIN condominium_onboarding_items i ON i.calendar_event_id = e.id WHERE i.id = {$itemId}")->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($row, 'Item sem tarefa no Meu Dia.');
        return $row;
    }

    /** @return array{name:string, tmp_name:string, error:int} PDF mínimo válido para o finfo. */
    private function pdf(string $name, string $content = 'cnpj'): array
    {
        $tmp = (string)tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($tmp, "%PDF-1.4\n1 0 obj<<>>endobj\n% {$content}\ntrailer<<>>\n%%EOF\n");
        return ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK];
    }
}

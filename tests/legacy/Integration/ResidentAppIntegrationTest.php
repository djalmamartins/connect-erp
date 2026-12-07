<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\DebtCertificateBlocked;
use Source\Services\Erp\UnitDocuments;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Services\Erp\ResidentPortalPermissions;
use Source\Services\Erp\VirtualDisk;
use Source\Services\Resident\ResidentCertificates;
use Source\Services\Resident\ResidentFeatureDisabled;
use Source\Services\Resident\ResidentHousehold;
use Source\Services\Resident\ResidentPetsVehicles;
use Source\Services\Resident\ResidentNotAllowed;
use Source\Services\Resident\ResidentLinks;
use Source\Services\Resident\ResidentPortal;
use Source\Services\Resident\ResidentTicketClosed;
use Source\Services\Resident\ResidentTickets;

/**
 * Aplicativo do morador (ADR 0302): vínculo válido, matriz ligada por padrão (ADR 0769) e desligada nos testes, isolamento por unidade e
 * condomínio, cadastros pelas regras do ERP e auditoria.
 */
final class ResidentAppIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private int $unitA;
    private int $unitB;
    private int $unitBeta;
    private User $admin;
    private User $morador;
    private User $vizinho;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Alpha', 'Beta'] as $name) {
            $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute([$name, 'active']);
        }
        $this->beta = (int)$this->pdo->lastInsertId();
        $this->alpha = $this->beta - 1;
        $this->unitA = $this->unit($this->alpha, '101');
        $this->unitB = $this->unit($this->alpha, '102');
        $this->unitBeta = $this->unit($this->beta, '201');
        $adminId = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($adminId, $this->alpha);
        $this->admin = (new User())->findById($adminId);
        $this->morador = $this->resident($this->alpha, $this->unitA, 'Ana Moradora', 'owner');
        $this->vizinho = $this->resident($this->alpha, $this->unitB, 'Beto Vizinho', 'resident');
        // ADR 0769: o portal começa ligado; aqui os dois condomínios partem com tudo desligado pela equipe, para cada
        // teste ligar só o que usa (o padrão ligado é conferido em testNewCondominiumStartsWithEverythingOn).
        $off = $this->pdo->prepare('INSERT INTO erp_resident_portal_permissions (condominium_id, feature, enabled) VALUES (?, ?, 0)');
        foreach ([$this->alpha, $this->beta] as $condominium) {
            foreach (array_keys(ResidentPortalPermissions::FEATURES) as $feature) {
                $off->execute([$condominium, $feature]);
            }
        }
    }

    public function testNewCondominiumStartsWithEverythingOn(): void
    {
        $this->pdo->prepare('DELETE FROM erp_resident_portal_permissions WHERE condominium_id = ?')->execute([$this->alpha]);
        $features = (new ResidentLinks($this->pdo))->forUser($this->morador)[0]['features'];
        foreach (['boletos', 'reservations', 'announcements', 'documents', 'accountability', 'assemblies'] as $feature) {
            self::assertContains($feature, $features, "ADR 0769: {$feature} começa ligado.");
        }
    }

    public function testLinksAreFailClosed(): void
    {
        $links = new ResidentLinks($this->pdo);
        $staff = (new User())->findById($this->createUser());
        self::assertSame([], $links->forUser($staff), 'Conta sem vínculo não entra no app.');
        $link = $links->forUser($this->morador)[0];
        self::assertSame([$this->alpha, $this->unitA, 'Ana Moradora'], [$link['condominium_id'], $link['unit_id'], $link['name']]);
        self::assertSame([], $link['features'], 'Tudo desligado pela equipe: nada aparece.');

        $this->enable($this->alpha, ['boletos', 'reservations']);
        self::assertSame(['boletos', 'reservations'], $links->forUser($this->morador)[0]['features']);
        self::assertSame(['reservations'], $links->forUser($this->vizinho)[0]['features'], 'Morador sem responsabilidade financeira não vê boletos.');

        $this->pdo->prepare('UPDATE erp_residents SET ends_on = ? WHERE user_id = ?')->execute([date('Y-m-d', strtotime('-1 day')), (int)$this->morador->id]);
        self::assertSame([], $links->forUser($this->morador), 'Vínculo encerrado sai do app.');
        $this->pdo->prepare('UPDATE erp_residents SET ends_on = NULL WHERE user_id = ?')->execute([(int)$this->morador->id]);
        $this->pdo->prepare("UPDATE erp_units SET status = 'inactive' WHERE id = ?")->execute([$this->unitA]);
        self::assertSame([], $links->forUser($this->morador), 'Unidade inativa sai do app.');
    }

    public function testDisabledFeatureIsRefused(): void
    {
        $link = $this->link($this->morador);
        $portal = new ResidentPortal($this->pdo);
        foreach (['charges' => fn () => $portal->charges($link), 'deliveries' => fn () => $portal->deliveries($link), 'documents' => fn () => $portal->documents($link),
            'visits' => fn () => $portal->visits($link), 'assemblies' => fn () => $portal->assemblies($link)] as $what => $call) {
            try {
                $call();
                self::fail("{$what} deveria estar desligado.");
            } catch (ResidentFeatureDisabled) {
                self::assertTrue(true);
            }
        }
        self::assertSame([], $portal->summary($link)['features']);
    }

    public function testChargesOnlyShowTheOwnUnit(): void
    {
        $this->enable($this->alpha, ['boletos']);
        $account = $this->chartAccount();
        $today = date('Y-m-d');
        $mine = $this->entry($account, $this->unitA, 50000, date('Y-m-d', strtotime('-10 days')));
        $this->entry($account, $this->unitA, 50000, date('Y-m-d', strtotime('+20 days')));
        $this->entry($account, $this->unitB, 99900, $today);
        $bank = $this->bankAccount();
        $this->pdo->prepare("INSERT INTO erp_bank_charges (condominium_id, bank_account_id, entry_id, adapter, status, our_number, amount_cents, due_on, digitable_line)
            VALUES (?, ?, ?, 'sandbox', 'registered', '0001', 50000, ?, '23790.00000 00000.000000 00000.000000 1 00000000050000')")
            ->execute([$this->alpha, $bank, $mine, date('Y-m-d', strtotime('-10 days'))]);

        $statement = (new ResidentPortal($this->pdo))->charges($this->link($this->morador), null, null, $today);
        self::assertCount(2, $statement['lines'], 'Só as contas da própria unidade.');
        self::assertSame(['overdue_cents' => 50000, 'open' => 50000], ['overdue_cents' => $statement['totals']['overdue_cents'], 'open' => $statement['totals']['open_cents']]);
        $overdue = array_values(array_filter($statement['lines'], static fn (array $l): bool => $l['situation'] === 'overdue'))[0];
        self::assertStringStartsWith('23790', (string)$overdue['charge']['digitable_line']);
        self::assertFalse($overdue['charge']['pdf_available'], 'Sandbox não tem PDF do banco.');
        $this->expectException(RegistryNotFound::class);
        (new ResidentPortal($this->pdo))->chargePdf($this->link($this->vizinho, ['boletos']), (int)$this->pdo->query('SELECT id FROM erp_bank_charges')->fetchColumn());
    }

    public function testReservationsFollowTheErpRulesAndStayInTheUnit(): void
    {
        $this->enable($this->alpha, ['reservations']);
        $free = $this->area($this->alpha, 'Churrasqueira', 'free');
        $approval = $this->area($this->alpha, 'Salão', 'approval');
        $foreign = $this->area($this->beta, 'Quadra Beta', 'free');
        $portal = new ResidentPortal($this->pdo);
        $date = date('Y-m-d', strtotime('+5 days'));

        $confirmed = $portal->requestReservation($this->morador, $this->link($this->morador), ['common_area_id' => $free, 'reserved_on' => $date, 'starts_time' => '10:00', 'ends_time' => '14:00',
            'unit_id' => $this->unitB, 'condominium_id' => $this->beta]);
        self::assertSame('active', $confirmed['status'], 'Pedido do morador espera o síndico aprovar, mesmo em área livre.');
        $row = $this->pdo->query('SELECT condominium_id, unit_id, resident_name, created_by FROM erp_reservations WHERE id = ' . (int)$confirmed['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame([$this->alpha, $this->unitA, 'Ana Moradora', (int)$this->morador->id], [(int)$row['condominium_id'], (int)$row['unit_id'], $row['resident_name'], (int)$row['created_by']],
            'Condomínio e unidade vêm do vínculo, não do pedido.');

        try {
            $portal->requestReservation($this->vizinho, $this->link($this->vizinho), ['common_area_id' => $free, 'reserved_on' => $date, 'starts_time' => '12:00', 'ends_time' => '16:00']);
            self::fail('Sobreposição deveria ser recusada.');
        } catch (RegistryValidationException $error) {
            self::assertStringContainsString('reservada', implode(' ', $error->errors));
        }
        $pending = $portal->requestReservation($this->vizinho, $this->link($this->vizinho), ['common_area_id' => $approval, 'reserved_on' => $date]);
        self::assertSame('active', $pending['status'], 'Área com aprovação fica aguardando.');
        try {
            $portal->requestReservation($this->morador, $this->link($this->morador), ['common_area_id' => $foreign, 'reserved_on' => $date]);
            self::fail('Área de outro condomínio deveria ser recusada.');
        } catch (RegistryValidationException $error) {
            self::assertArrayHasKey('common_area_id', $error->errors);
        }

        self::assertCount(1, $portal->reservations($this->link($this->morador))['reservations'], 'Cada unidade vê só as suas reservas.');
        try {
            $portal->cancelReservation($this->morador, $this->link($this->morador), (int)$pending['id']);
            self::fail('Cancelar a reserva do vizinho deveria falhar.');
        } catch (RegistryNotFound) {
            self::assertTrue(true);
        }
        $portal->cancelReservation($this->morador, $this->link($this->morador), (int)$confirmed['id']);
        self::assertSame('inactive', $this->pdo->query('SELECT status FROM erp_reservations WHERE id = ' . (int)$confirmed['id'])->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_reservations' AND action = 'update'")->fetchColumn());
        $this->expectException(DomainException::class);
        $portal->cancelReservation($this->morador, $this->link($this->morador), (int)$confirmed['id']);
    }

    public function testAreaAvailabilityShowsOnlyBusyTimes(): void
    {
        $this->enable($this->alpha, ['reservations']);
        $free = $this->area($this->alpha, 'Churrasqueira', 'free');
        $foreign = $this->area($this->beta, 'Quadra Beta', 'free');
        $portal = new ResidentPortal($this->pdo);
        $date = date('Y-m-d', strtotime('+5 days'));
        $month = substr($date, 0, 7);
        $portal->requestReservation($this->vizinho, $this->link($this->vizinho), ['common_area_id' => $free, 'reserved_on' => $date, 'starts_time' => '10:00', 'ends_time' => '14:00']);
        $cancelled = $portal->requestReservation($this->vizinho, $this->link($this->vizinho), ['common_area_id' => $free, 'reserved_on' => $date, 'starts_time' => '18:00', 'ends_time' => '20:00']);
        $portal->cancelReservation($this->vizinho, $this->link($this->vizinho), (int)$cancelled['id']);

        $result = $portal->areaAvailability($this->link($this->morador), $free, $month);
        self::assertSame($month, $result['month']);
        self::assertSame([['date' => $date, 'starts_time' => '10:00', 'ends_time' => '14:00']], $result['busy'],
            'O morador vê o horário tomado pelo vizinho, sem unidade nem nome; a cancelada não conta.');
        self::assertSame(date('Y-m'), $portal->areaAvailability($this->link($this->morador), $free, 'abc')['month'], 'Mês inválido vira o mês atual.');
        $this->expectException(RegistryValidationException::class);
        $portal->areaAvailability($this->link($this->morador), $foreign, $month);
    }

    public function testAnnouncementsDeliveriesVisitsAndDocuments(): void
    {
        $this->enable($this->alpha, ['announcements', 'deliveries', 'visitors', 'documents', 'occurrences']);
        $portal = new ResidentPortal($this->pdo);
        $this->pdo->prepare("INSERT INTO erp_announcements (condominium_id, kind, subject, body, audience, send_at) VALUES (?, 'general', 'Para todos', 'Texto', 'all', NOW() - INTERVAL 1 HOUR),
            (?, 'general', 'Só bloco do vizinho', 'Texto', 'units', NOW() - INTERVAL 1 HOUR), (?, 'general', 'Agendado', 'Texto', 'all', NOW() + INTERVAL 1 DAY),
            (?, 'general', 'Outro condomínio', 'Texto', 'all', NOW() - INTERVAL 1 HOUR)")->execute([$this->alpha, $this->alpha, $this->alpha, $this->beta]);
        $targeted = (int)$this->pdo->query("SELECT id FROM erp_announcements WHERE subject = 'Só bloco do vizinho'")->fetchColumn();
        $this->pdo->prepare("INSERT INTO erp_notification_outbox (condominium_id, event_type, event_key, subject_table, subject_id, payload_json) VALUES (?, 'announcement.published', ?, 'erp_announcements', ?, '{}')")
            ->execute([$this->alpha, "announcement:{$targeted}:{$this->unitB}", $targeted]);
        self::assertSame(['Para todos'], array_column($portal->announcements($this->link($this->morador)), 'subject'));
        self::assertEqualsCanonicalizing(['Para todos', 'Só bloco do vizinho'], array_column($portal->announcements($this->link($this->vizinho)), 'subject'));

        $this->pdo->prepare("INSERT INTO erp_deliveries (condominium_id, unit_id, recipient, carrier, received_on) VALUES (?, ?, 'Ana', 'correios', CURDATE()), (?, ?, 'Beto', 'amazon', CURDATE())")
            ->execute([$this->alpha, $this->unitA, $this->alpha, $this->unitB]);
        self::assertSame(['Ana'], array_column($portal->deliveries($this->link($this->morador)), 'recipient'));
        self::assertSame(1, $portal->summary($this->link($this->morador))['deliveries_waiting']);

        $visit = $portal->authorizeVisit($this->morador, $this->link($this->morador), ['visitor_name' => 'Técnico da internet', 'visitor_document' => '12.345.678-9', 'expected_on' => date('Y-m-d')]);
        $visits = $portal->visits($this->link($this->morador));
        self::assertSame('******789', $visits[0]['visitor_document'], 'Documento do visitante mascarado.');
        self::assertSame('Ana Moradora', $this->pdo->query('SELECT authorized_by FROM erp_visit_forecasts WHERE id = ' . (int)$visit['id'])->fetchColumn());
        self::assertSame([], $portal->visits($this->link($this->vizinho)));
        try {
            $portal->cancelVisit($this->vizinho, $this->link($this->vizinho), (int)$visit['id']);
            self::fail('O vizinho não cancela a visita de outra unidade.');
        } catch (RegistryNotFound) {
            self::assertTrue(true);
        }
        $portal->cancelVisit($this->morador, $this->link($this->morador), (int)$visit['id']);

        $occurrence = $portal->reportOccurrence($this->morador, $this->link($this->morador), ['subject' => 'Vazamento na garagem', 'description' => 'Água no subsolo perto da vaga 12.']);
        self::assertSame([(int)$occurrence['id']], array_column($portal->occurrences($this->link($this->morador)), 'id'));
        self::assertSame([], $portal->occurrences($this->link($this->vizinho)));

        $this->pdo->prepare("INSERT INTO erp_documents (condominium_id, folder, title, original_name, path, mime, size_bytes, sha256, shared_with_residents) VALUES
            (?, 'outros', 'Regimento interno', 'regimento.pdf', '1/2026/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.pdf', 'application/pdf', 100, REPEAT('a', 64), 1),
            (?, 'contratos', 'Contrato de limpeza', 'contrato.pdf', '1/2026/bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.pdf', 'application/pdf', 100, REPEAT('b', 64), 0),
            (?, 'outros', 'Regimento Beta', 'beta.pdf', '2/2026/cccccccccccccccccccccccccccccccc.pdf', 'application/pdf', 100, REPEAT('c', 64), 1)")->execute([$this->alpha, $this->alpha, $this->beta]);
        self::assertSame(['Regimento interno'], array_column($portal->documents($this->link($this->morador)), 'title'), 'Só os marcados do próprio condomínio.');
        $hidden = (int)$this->pdo->query("SELECT id FROM erp_documents WHERE title = 'Contrato de limpeza'")->fetchColumn();
        $this->expectException(RegistryNotFound::class);
        $portal->documentFile($this->link($this->morador), $hidden);
    }

    public function testStaffSharesDocumentWithAudit(): void
    {
        $this->pdo->prepare("INSERT INTO erp_documents (condominium_id, folder, title, original_name, path, mime, size_bytes, sha256) VALUES (?, 'atas', 'Ata AGO', 'ata.pdf', '1/2026/dddddddddddddddddddddddddddddddd.pdf', 'application/pdf', 10, REPEAT('d', 64))")
            ->execute([$this->alpha]);
        $id = (int)$this->pdo->lastInsertId();
        $disk = new \Source\Services\Erp\VirtualDisk($this->pdo);
        self::assertFalse($disk->find($this->admin, $id)['shared_with_residents']);
        self::assertTrue($disk->share($this->admin, $id, true)['shared_with_residents']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_documents' AND action = 'update'")->fetchColumn());
    }

    /** ADR 0782: quem vê cada arquivo no app segue o vínculo (proprietário, inquilino) e o cargo no síndico e conselho. */
    public function testDocumentAudienceFollowsRelationshipAndBoard(): void
    {
        $this->enable($this->alpha, ['documents']);
        $tenant = $this->resident($this->alpha, $this->unitA, 'Caio Inquilino', 'tenant');
        $insert = $this->pdo->prepare("INSERT INTO erp_documents (condominium_id, folder, title, original_name, path, mime, size_bytes, sha256) VALUES (?, ?, ?, 'a.pdf', ?, 'application/pdf', 10, ?)");
        $ids = [];
        foreach (['Ata geral' => 'a', 'Orçamento da pintura' => 'b', 'Contrato da Cemig' => 'c', 'Prestação de outubro' => 'd', 'Planta do subsolo' => 'e'] as $title => $ch) {
            $insert->execute([$this->alpha, $title === 'Prestação de outubro' ? 'notas_fiscais' : 'outros', $title, '1/2026/' . str_repeat($ch, 32) . '.pdf', str_repeat($ch, 64)]);
            $ids[$title] = (int)$this->pdo->lastInsertId();
        }
        $disk = new VirtualDisk($this->pdo);
        $disk->setAudience($this->admin, $ids['Ata geral'], ['all']);
        $saved = $disk->setAudience($this->admin, $ids['Orçamento da pintura'], ['owner', 'sindico', 'conselho']);
        self::assertSame(['sindico', 'conselho', 'owner'], $saved['visible_to']);
        self::assertSame(['Síndico', 'Conselho', 'Proprietários'], $saved['visible_labels']);
        self::assertTrue($saved['shared_with_residents']);
        $disk->setAudience($this->admin, $ids['Contrato da Cemig'], ['sindico']);
        $disk->setAudience($this->admin, $ids['Prestação de outubro'], 'owner,tenant');
        self::assertSame([], $disk->setAudience($this->admin, $ids['Planta do subsolo'], [])['visible_to'], 'Nada marcado = só a equipe.');

        $portal = new ResidentPortal($this->pdo);
        $titles = fn (User $user): array => array_column($portal->documents($this->link($user)), 'title');
        self::assertEqualsCanonicalizing(['Ata geral', 'Orçamento da pintura', 'Prestação de outubro'], $titles($this->morador), 'Proprietário.');
        self::assertEqualsCanonicalizing(['Ata geral', 'Prestação de outubro'], $titles($tenant), 'O inquilino não vê o orçamento.');
        self::assertSame(['Ata geral'], $titles($this->vizinho), 'Morador sem vínculo de proprietário ou inquilino vê só o de todos.');
        $folders = array_column($portal->documents($this->link($tenant)), 'folder', 'title');
        self::assertSame('prestacao_contas', $folders['Prestação de outubro'], 'Nota fiscal aparece em Prestação de contas.');

        // O vizinho vira conselheiro fiscal: passa a ver o orçamento, mas não o contrato só do síndico.
        $this->pdo->prepare("INSERT INTO erp_board_members (condominium_id, role, name, resident_id, term_starts_on, term_ends_on) VALUES (?, 'fiscal', 'Beto Vizinho', ?, CURDATE() - INTERVAL 1 MONTH, CURDATE() + INTERVAL 1 YEAR)")
            ->execute([$this->alpha, (int)$this->link($this->vizinho)['resident_id']]);
        self::assertEqualsCanonicalizing(['Ata geral', 'Orçamento da pintura'], $titles($this->vizinho), 'Conselho.');
        // Mandato vencido não conta.
        $this->pdo->exec("UPDATE erp_board_members SET term_ends_on = CURDATE() - INTERVAL 1 DAY");
        self::assertSame(['Ata geral'], $titles($this->vizinho), 'Mandato vencido.');

        self::assertSame(4, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_documents' AND action = 'update'")->fetchColumn(), 'Cada mudança auditada (a planta já estava só com a equipe).');
        $this->expectException(RegistryNotFound::class);
        $portal->documentFile($this->link($tenant), $ids['Orçamento da pintura']);
    }

    /** ADR 0305: a ocorrência do morador é um chamado; ele vê só os dele, conversa e não responde chamado fechado. */
    public function testResidentOccurrenceIsATicketWithConversation(): void
    {
        $tickets = new ResidentTickets($this->pdo);
        $link = $this->link($this->morador, ['occurrences']);
        $opened = $tickets->open($this->morador, $link, ['subject' => 'Vazamento no banheiro', 'description' => 'Água descendo pela parede do banheiro.', 'priority' => 'alta']);
        $row = $this->pdo->query('SELECT origin, requester_id, condominium_id, unit_id, priority FROM studio_support_tickets WHERE id = ' . (int)$opened['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['residents', (int)$this->morador->id, $this->alpha, $this->unitA, 'high'],
            [$row['origin'], (int)$row['requester_id'], (int)$row['condominium_id'], (int)$row['unit_id'], $row['priority']]);
        self::assertSame(['open', 'alta', 1], [$opened['status'], $opened['priority'], count($opened['messages'])]);
        self::assertStringStartsWith('OCO' . date('Ymd'), $opened['number']);
        $occurrence = (new ResidentPortal($this->pdo))->occurrences($link)[0];
        self::assertSame([$opened['occurrence_id'], $opened['number']], [$occurrence['id'], $occurrence['protocol']]);

        // A equipe responde (pública e nota interna); o morador vê só a pública.
        $team = $this->createUser(['level' => 5]);
        $insert = $this->pdo->prepare('INSERT INTO studio_support_ticket_messages (ticket_id, user_id, message, is_internal) VALUES (?, ?, ?, ?)');
        $insert->execute([$opened['id'], $team, 'Vamos enviar o encanador amanhã.', 0]);
        $insert->execute([$opened['id'], $team, 'Nota interna: cobrar do 201.', 1]);
        $detail = $tickets->show($this->morador, $link, (int)$opened['id']);
        self::assertSame(['morador', 'equipe'], array_column($detail['messages'], 'author'));
        self::assertStringNotContainsString('Nota interna', (string)json_encode($detail, JSON_UNESCAPED_UNICODE));

        $reply = $tickets->reply($this->morador, $link, (int)$opened['id'], 'Obrigada, estarei em casa.');
        self::assertSame('open', $reply['status']);
        self::assertSame(1, $tickets->list($this->morador, $link)['meta']['total']);

        // Vizinho não vê nem responde.
        $other = $this->link($this->vizinho, ['occurrences']);
        self::assertSame(0, $tickets->list($this->vizinho, $other)['meta']['total']);
        try {
            $tickets->show($this->vizinho, $other, (int)$opened['id']);
            self::fail('Chamado de outro morador.');
        } catch (RegistryNotFound) {
            self::assertTrue(true);
        }

        // Fechado no Help Desk: a ocorrência acompanha e o morador não responde mais.
        $this->pdo->prepare("UPDATE studio_support_tickets SET status = 'closed' WHERE id = ?")->execute([$opened['id']]);
        (new \Source\Services\Erp\Occurrences($this->pdo))->followTickets([(int)$opened['id']], $team);
        self::assertSame('done', (new ResidentPortal($this->pdo))->occurrences($link)[0]['status']);
        $this->expectException(ResidentTicketClosed::class);
        $tickets->reply($this->morador, $link, (int)$opened['id'], 'Ainda pingando.');
    }

    public function testResidentChoosesChamadoOrOcorrencia(): void
    {
        $tickets = new ResidentTickets($this->pdo);
        $link = $this->link($this->morador, ['occurrences']);
        $request = $tickets->open($this->morador, $link, ['kind' => 'chamado', 'subject' => 'Segunda via do regimento', 'description' => 'Preciso do regimento interno atualizado.']);
        $problem = $tickets->open($this->morador, $link, ['subject' => 'Barulho no 302', 'description' => 'Som alto depois das 22h ontem.']);
        self::assertSame(['chamado', 'ocorrencia'], [$request['kind'], $problem['kind']]);
        // Pedido de chamado é SAC e ocorrência é OCO, cada um com a sua sequência do dia (ADR 0637).
        self::assertSame(['SAC' . date('Ymd') . '0001', 'OCO' . date('Ymd') . '0001'], [$request['number'], $problem['number']]);
        $categories = $this->pdo->query('SELECT id, category FROM studio_support_tickets WHERE id IN (' . (int)$request['id'] . ',' . (int)$problem['id'] . ') ORDER BY id')->fetchAll(\PDO::FETCH_KEY_PAIR);
        self::assertSame(['Chamado', 'Ocorrência'], array_values($categories));
        // Os dois seguem a regra de toda ocorrência ser chamado (ADR 0305).
        self::assertNotNull($request['occurrence_id']);
        self::assertSame(2, $tickets->list($this->morador, $link)['meta']['total']);
        self::assertSame([$request['id']], array_column($tickets->list($this->morador, $link, 1, 'chamado')['data'], 'id'));
        self::assertSame([$problem['id']], array_column($tickets->list($this->morador, $link, 1, 'ocorrencia')['data'], 'id'));

        $before = (int)$this->pdo->query('SELECT COUNT(*) FROM studio_support_tickets')->fetchColumn();
        try {
            $tickets->open($this->morador, $link, ['kind' => 'reclamacao', 'subject' => 'Teste', 'description' => 'Tipo que não existe.']);
            self::fail('Tipo inválido.');
        } catch (\Source\Services\Erp\Registry\RegistryValidationException $error) {
            self::assertArrayHasKey('kind', $error->errors);
        }
        self::assertSame($before, (int)$this->pdo->query('SELECT COUNT(*) FROM studio_support_tickets')->fetchColumn());
    }

    public function testOwnerAddsAndBlocksTenantInOwnUnitOnly(): void
    {
        $household = new ResidentHousehold($this->pdo);
        $tenantUser = $this->resident($this->alpha, $this->unitA, 'Carla Inquilina', 'tenant');
        $owner = $this->link($this->morador, ['household']);
        $tenant = $this->link($tenantUser, ['household']);

        try {
            $household->list($this->link($this->morador));
            self::fail('Função desligada.');
        } catch (ResidentFeatureDisabled) {
            self::assertTrue(true);
        }
        $list = $household->list($owner, '2026-11-15');
        self::assertSame(['Ana Moradora', 'Carla Inquilina'], array_column($list['data'], 'name'));
        self::assertSame([['tenant', 'resident'], [false, true], [true, false]], [$list['meta']['can_add'], array_column($list['data'], 'can_block'), array_column($list['data'], 'is_me')]);
        self::assertArrayNotHasKey('document', $list['data'][0], 'Sem CPF na lista (LGPD).');

        // O inquilino cadastra morador, mas não outro inquilino, e não bloqueia.
        $kid = $household->add($tenantUser, $tenant, ['relationship' => 'resident', 'name' => 'Davi Filho', 'unit_label' => 'X', 'condominium_id' => $this->beta], '2026-11-15');
        $row = $this->pdo->query('SELECT condominium_id, unit_id, unit_label, created_by FROM erp_residents WHERE id = ' . $kid['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame([$this->alpha, $this->unitA, (int)$tenantUser->id], [(int)$row['condominium_id'], (int)$row['unit_id'], (int)$row['created_by']], 'O vínculo manda.');
        self::assertSame($tenant['unit_label'], $row['unit_label']);
        foreach ([fn () => $household->add($tenantUser, $tenant, ['relationship' => 'tenant', 'name' => 'Outro'], '2026-11-15'),
                fn () => $household->block($tenantUser, $tenant, $kid['id'], '2026-11-15')] as $refused) {
            try {
                $refused();
                self::fail('O inquilino não pode.');
            } catch (ResidentNotAllowed) {
                self::assertTrue(true);
            }
        }
        try {
            $household->add($this->morador, $owner, ['relationship' => 'tenant', 'name' => ''], '2026-11-15');
            self::fail('Nome obrigatório.');
        } catch (RegistryValidationException $error) {
            self::assertArrayHasKey('name', $error->errors);
        }

        // O proprietário bloqueia o inquilino: inativo, fim hoje, sem acesso ao app; e cadastra o novo.
        $carla = array_values(array_filter($list['data'], static fn (array $p): bool => $p['relationship'] === 'tenant'))[0];
        $blocked = $household->block($this->morador, $owner, $carla['id'], '2026-11-15');
        self::assertSame(['blocked', '2026-11-15', false], [$blocked['status'], $blocked['ends_on'], $blocked['can_block']]);
        self::assertSame([], (new ResidentLinks($this->pdo))->forUser($tenantUser, '2026-11-15'));
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_residents' AND action = 'update' AND entity_id = " . $carla['id'])->fetchColumn());
        $new = $household->add($this->morador, $owner, ['relationship' => 'tenant', 'name' => 'Eva Nova Inquilina', 'document' => '529.982.247-25'], '2026-11-15');
        self::assertSame(['tenant', 'active', true], [$new['relationship'], $new['status'], $new['can_block']]);

        // Vizinho de outra unidade não vê nem bloqueia.
        $neighbor = $this->link($this->vizinho, ['household']);
        self::assertNotContains('Eva Nova Inquilina', array_column($household->list($neighbor, '2026-11-15')['data'], 'name'));
        $this->expectException(RegistryNotFound::class);
        $household->block($this->vizinho, ['relationship' => 'owner'] + $neighbor, $new['id'], '2026-11-15');
    }

    /** ADR 0777: proprietário, inquilino e morador cadastram e tiram veículo e pet da própria unidade; o vínculo manda. */
    public function testResidentAddsAndRemovesVehiclesAndPetsInOwnUnitOnly(): void
    {
        $service = new ResidentPetsVehicles($this->pdo);
        $owner = $this->link($this->morador);
        $neighbor = $this->link($this->vizinho);
        self::assertSame(['pets' => [], 'vehicles' => [], 'can_manage' => true], $service->list($owner));

        $car = $service->addVehicle($this->morador, $owner, ['plate' => 'abc-1d23', 'kind' => 'carro', 'model' => 'Fiat Argo', 'color' => 'Prata',
            'parking_spot' => '99', 'condominium_id' => $this->beta, 'unit_id' => $this->unitBeta]);
        self::assertSame(['ABC1D23', 'Carro', null], [$car['plate'], $car['kind_label'], $car['parking_spot']], 'Placa normalizada; vaga fica com a administração.');
        $row = $this->pdo->query('SELECT condominium_id, unit_id, owner_name, created_by FROM erp_vehicles WHERE id = ' . $car['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame([$this->alpha, $this->unitA, 'Ana Moradora', (int)$this->morador->id], [(int)$row['condominium_id'], (int)$row['unit_id'], $row['owner_name'], (int)$row['created_by']]);

        try {
            $service->addVehicle($this->vizinho, $neighbor, ['plate' => 'ABC1D23', 'kind' => 'carro']);
            self::fail('Placa repetida no condomínio.');
        } catch (RegistryValidationException $error) {
            self::assertNotSame([], $error->errors);
        }
        try {
            $service->addVehicle($this->morador, $owner, ['plate' => '123', 'kind' => 'carro']);
            self::fail('Placa inválida.');
        } catch (RegistryValidationException $error) {
            self::assertArrayHasKey('plate', $error->errors);
        }

        $pet = $service->addPet($this->vizinho, $neighbor, ['name' => 'Thor', 'species' => 'cao', 'size' => 'grande', 'vaccinated' => '1']);
        self::assertSame(['Thor', 'Cão', true], [$pet['name'], $pet['species_label'], $pet['vaccinated']]);
        self::assertSame([], $service->list($owner)['pets'], 'O pet do vizinho não aparece para a outra unidade.');

        // Responsável financeiro só vê.
        $payer = $this->resident($this->alpha, $this->unitA, 'Fábio Financeiro', 'financial');
        $payerLink = $this->link($payer);
        self::assertFalse($service->list($payerLink)['can_manage']);
        try {
            $service->addPet($payer, $payerLink, ['name' => 'Mia', 'species' => 'gato']);
            self::fail('Responsável financeiro não cadastra.');
        } catch (ResidentNotAllowed) {
            self::assertTrue(true);
        }

        // Tirar: só da própria unidade, com auditoria.
        try {
            $service->remove($this->vizinho, $neighbor, 'vehicle', $car['id']);
            self::fail('Vizinho não tira o carro de outra unidade.');
        } catch (RegistryNotFound) {
            self::assertTrue(true);
        }
        $service->remove($this->morador, $owner, 'vehicle', $car['id']);
        self::assertSame([], $service->list($owner)['vehicles']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_vehicles' AND action = 'delete' AND entity_id = " . $car['id'])->fetchColumn());
    }

    /** ADR 0638: o morador pede a CND (chamado), a equipe emite no ERP; com débito, ninguém gera a certidão. */
    public function testResidentRequestsCndAndTeamIssuesOnlyWithoutDebt(): void
    {
        $certificates = new ResidentCertificates($this->pdo);
        $documents = new UnitDocuments($this->pdo);
        $owner = $this->link($this->morador, ['boletos']);
        try {
            $certificates->request($this->morador, $this->link($this->morador));
            self::fail('Sem a função boletos.');
        } catch (ResidentFeatureDisabled) {
            self::assertTrue(true);
        }

        // Sem débito: o pedido vira chamado do Help Desk da unidade; repetir não duplica.
        self::assertSame(['blocked' => false, 'request' => null], array_intersect_key($certificates->status($owner), ['blocked' => 1, 'request' => 1]));
        $request = $certificates->request($this->morador, $owner);
        self::assertTrue($request['created']);
        $ticket = $this->pdo->query('SELECT category, origin, unit_id, condominium_id, requester_id, status, area FROM studio_support_tickets WHERE id = ' . $request['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame([ResidentCertificates::CATEGORY, 'residents', $this->unitA, $this->alpha, (int)$this->morador->id, 'open', 'financial'],
            [$ticket['category'], $ticket['origin'], (int)$ticket['unit_id'], (int)$ticket['condominium_id'], (int)$ticket['requester_id'], $ticket['status'], $ticket['area']]);
        $again = $certificates->request($this->morador, $owner);
        self::assertSame([$request['id'], false], [$again['id'], $again['created']]);
        self::assertSame($request['id'], $certificates->status($owner)['request']['id']);
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_unit_documents')->fetchColumn(), 'Pedir não gera documento.');
        self::assertSame('chamado', (new ResidentTickets($this->pdo))->list($this->morador, $this->link($this->morador, ['occurrences']))['data'][0]['kind']);

        // A equipe emite no ERP: o pedido é respondido e resolvido, e a certidão aparece no app.
        $issued = $documents->issue($this->admin, ['kind' => 'debt_certificate', 'unit_id' => $this->unitA]);
        self::assertSame('clear', $issued['result']);
        self::assertSame('resolved', $this->pdo->query('SELECT status FROM studio_support_tickets WHERE id = ' . $request['id'])->fetchColumn());
        $reply = (string)$this->pdo->query('SELECT message FROM studio_support_ticket_messages WHERE is_internal = 0 AND ticket_id = ' . $request['id'])->fetchColumn();
        self::assertStringContainsString($issued['verification_display'], $reply);
        self::assertSame([$issued['id']], array_column($certificates->list($owner), 'id'));
        self::assertNull($certificates->status($owner)['request']);
        self::assertStringStartsWith('%PDF', $certificates->pdf($owner, $issued['id']));

        // Com conta vencida: o app só informa o débito, o pedido é recusado e o ERP não emite.
        $account = $this->chartAccount();
        $this->entry($account, $this->unitA, 50000, date('Y-m-d', strtotime('-40 days')));
        $this->entry($account, $this->unitB, 99900, date('Y-m-d', strtotime('-40 days')));
        $status = $certificates->status($owner);
        self::assertSame([true, 1, 50000], [$status['blocked'], $status['overdue_count'], $status['overdue_cents']], 'Só a conta da própria unidade.');
        self::assertStringContainsString('não é emitida', (string)$status['message']);
        try {
            $certificates->request($this->morador, $owner);
            self::fail('Abriu pedido de CND com débito.');
        } catch (DebtCertificateBlocked $error) {
            self::assertSame(1, $error->overdueCount);
        }
        try {
            $documents->issue($this->admin, ['kind' => 'debt_certificate', 'unit_id' => $this->unitA]);
            self::fail('O ERP emitiu CND com débito.');
        } catch (DebtCertificateBlocked) {
            self::assertTrue(true);
        }
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_unit_documents')->fetchColumn(), 'Nada gerado com débito.');
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM studio_support_tickets WHERE category = 'Pedido de CND'")->fetchColumn());
        self::assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_unit_documents' AND action = 'refuse'")->fetchColumn(), 'Recusas auditadas.');

        // Certidão antiga "com débitos" (antes da regra) não aparece nem baixa no app.
        $this->pdo->prepare("INSERT INTO erp_unit_documents (condominium_id, unit_id, kind, as_of, result, total_cents, payload_json, verification_code, issued_by)
            VALUES (?, ?, 'debt_certificate', ?, 'debts', 50000, '{}', 'ABCDEFGHJKMNPQRS', ?)")->execute([$this->alpha, $this->unitA, date('Y-m-d'), (int)$this->admin->id]);
        $old = (int)$this->pdo->lastInsertId();
        self::assertSame([$issued['id']], array_column($certificates->list($owner), 'id'));
        try {
            $certificates->pdf($owner, $old);
            self::fail('Baixou certidão com débitos.');
        } catch (RegistryNotFound) {
            self::assertTrue(true);
        }

        // Vizinho não lista nem baixa a certidão da outra unidade.
        $neighbor = $this->link($this->vizinho, ['boletos']);
        self::assertSame([], $certificates->list($neighbor));
        $this->expectException(RegistryNotFound::class);
        $certificates->pdf($neighbor, $issued['id']);
    }

    private function link(User $user, array $extraFeatures = []): array
    {
        $link = (new ResidentLinks($this->pdo))->forUser($user)[0];
        $link['features'] = array_values(array_unique(array_merge($link['features'], $extraFeatures)));
        return $link;
    }

    /** @param list<string> $features */
    private function enable(int $condominium, array $features): void
    {
        foreach ($features as $feature) {
            (new ResidentPortalPermissions($this->pdo))->set($this->admin, $condominium, $feature, true);
        }
    }

    private function unit(int $condominium, string $number): int
    {
        $this->pdo->prepare("INSERT INTO erp_units (condominium_id, number, type) VALUES (?, ?, 'apartamento')")->execute([$condominium, $number]);
        return (int)$this->pdo->lastInsertId();
    }

    private function resident(int $condominium, int $unit, string $name, string $relationship): User
    {
        $userId = $this->createUser();
        $this->pdo->prepare("INSERT INTO erp_residents (condominium_id, unit_id, unit_label, relationship, name, email, user_id) VALUES (?, ?, ?, ?, ?, ?, ?)")
            ->execute([$condominium, $unit, (string)$unit, $relationship, $name, 'm' . $userId . '@morador.test', $userId]);
        return (new User())->findById($userId);
    }

    private function area(int $condominium, string $name, string $mode): int
    {
        $this->pdo->prepare("INSERT INTO erp_common_areas (condominium_id, name, booking_mode) VALUES (?, ?, ?)")->execute([$condominium, $name, $mode]);
        return (int)$this->pdo->lastInsertId();
    }

    private function chartAccount(): int
    {
        $this->pdo->prepare("INSERT INTO erp_chart_accounts (condominium_id, code, name, nature, kind) VALUES (?, '1.91', 'Taxa condominial', 'receita', 'analitica')")->execute([$this->alpha]);
        return (int)$this->pdo->lastInsertId();
    }

    private function bankAccount(): int
    {
        $this->pdo->prepare("INSERT INTO erp_bank_accounts (condominium_id, name, bank_code, branch, account_number, kind) VALUES (?, 'Conta', '077', '0001', '1234567-8', 'corrente')")->execute([$this->alpha]);
        return (int)$this->pdo->lastInsertId();
    }

    private function entry(int $account, int $unit, int $cents, string $due): int
    {
        $this->pdo->prepare("INSERT INTO erp_entries (condominium_id, nature, chart_account_id, unit_id, description, amount_cents, competence, due_on) VALUES (?, 'receita', ?, ?, 'Taxa condominial', ?, ?, ?)")
            ->execute([$this->alpha, $account, $unit, $cents, substr($due, 0, 7), $due]);
        return (int)$this->pdo->lastInsertId();
    }
}

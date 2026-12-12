<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Environments;
use Source\Services\Support\TicketError;
use Source\Services\Support\TicketService;

/**
 * Chamados de qualquer origem caem na fila do Help Desk com condomínio, unidade e solicitante,
 * e a troca de ambiente entre hosts usa código de uso único (ADR 0034).
 */
final class TicketIntakeTest extends TestCase
{
    public function testErpTicketLandsInHelpDeskQueueWithCondominiumUnitAndRequester(): void
    {
        $condo = $this->condominium('Residencial Alfa');
        $unit = $this->unit($condo, 'B', '101');
        $agent = $this->user(5);
        $user = $this->user();
        (new CondominiumScope($this->pdo))->grant((int)$user->id, $condo);

        $opened = (new TicketService($this->pdo))->open([
            'subject' => 'Interfone sem funcionar', 'message' => 'O interfone da unidade não toca desde ontem.',
            'priority' => 'high', 'condominium_id' => $condo, 'unit_id' => $unit,
            'requester_name' => 'Maria Moradora', 'requester_email' => 'maria@example.com', 'requester_phone' => '11 98888-7777',
        ], 'erp', $user);

        self::assertSame('SAC' . date('Ymd') . '0001', $opened['protocol']);
        $row = $this->pdo->query('SELECT * FROM studio_support_tickets WHERE id = ' . $opened['id'])->fetch();
        self::assertSame('erp', $row->origin);
        self::assertSame($condo, (int)$row->condominium_id);
        self::assertSame($unit, (int)$row->unit_id);
        self::assertSame('Maria Moradora', $row->requester_name);
        self::assertSame('11 98888-7777', $row->requester_phone);
        self::assertSame((int)$user->id, (int)$row->created_by);
        self::assertSame('high', $row->priority);
        self::assertNotNull($row->access_token, 'Solicitante sem conta recebe código de acompanhamento.');
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM studio_support_ticket_events WHERE ticket_id = {$opened['id']} AND event_type = 'origin' AND new_value = 'erp'")->fetchColumn());

        // A equipe do Help Desk é avisada, com link para a fila no host do Help Desk.
        $notice = $this->pdo->query('SELECT * FROM notifications WHERE users_id = ' . (int)$agent->id)->fetch();
        self::assertNotFalse($notice);
        self::assertStringContainsString('Residencial Alfa', (string)$notice->body);
        self::assertStringContainsString('/helpdesk/tickets?ticket=' . $opened['id'], (string)$notice->link);

        // O ERP lista o chamado com o contexto.
        $list = (new TicketService($this->pdo))->listFor($user);
        self::assertCount(1, $list);
        self::assertSame('Residencial Alfa', $list[0]['condominium']['name']);
        self::assertSame('B - 101', $list[0]['unit']['label']);
        self::assertSame('Maria Moradora', $list[0]['requester']['name']);
    }

    public function testRequesterDefaultsToWhoOpensIt(): void
    {
        $user = $this->user();
        $opened = (new TicketService($this->pdo))->open(['subject' => 'Dúvida geral', 'message' => 'Como emito a segunda via do boleto?'], 'erp', $user);
        $row = $this->pdo->query('SELECT requester_id, access_token, condominium_id FROM studio_support_tickets WHERE id = ' . $opened['id'])->fetch();
        self::assertSame((int)$user->id, (int)$row->requester_id);
        self::assertNull($row->access_token);
        self::assertNull($row->condominium_id);
    }

    public function testCondominiumOutsideScopeAndForeignUnitAreRefused(): void
    {
        $mine = $this->condominium('Meu');
        $other = $this->condominium('Outro');
        $foreignUnit = $this->unit($other, '', '7');
        $user = $this->user();
        (new CondominiumScope($this->pdo))->grant((int)$user->id, $mine);
        $service = new TicketService($this->pdo);
        $base = ['subject' => 'Chamado qualquer', 'message' => 'Descrição suficiente do chamado.'];

        try {
            $service->open($base + ['condominium_id' => $other], 'erp', $user);
            self::fail('Condomínio fora do escopo foi aceito.');
        } catch (TicketError $error) {
            self::assertSame(403, $error->status());
        }
        try {
            $service->open($base + ['condominium_id' => $mine, 'unit_id' => $foreignUnit], 'erp', $user);
            self::fail('Unidade de outro condomínio foi aceita.');
        } catch (TicketError $error) {
            self::assertSame('unit_id', $error->field);
        }
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM studio_support_tickets')->fetchColumn());
    }

    public function testListOnlyShowsTicketsFromScopeOrOwn(): void
    {
        $mine = $this->condominium('Meu');
        $other = $this->condominium('Outro');
        $user = $this->user();
        $stranger = $this->user();
        $scope = new CondominiumScope($this->pdo);
        $scope->grant((int)$user->id, $mine);
        $scope->grant((int)$stranger->id, $other);
        $service = new TicketService($this->pdo);
        $base = ['subject' => 'Chamado qualquer', 'message' => 'Descrição suficiente do chamado.'];
        $visible = $service->open($base + ['condominium_id' => $mine], 'erp', $this->withScope($stranger, $mine));
        $hidden = $service->open($base + ['condominium_id' => $other], 'erp', $stranger);

        $ids = array_column($service->listFor($user), 'id');
        self::assertContains($visible['id'], $ids);
        self::assertNotContains($hidden['id'], $ids);
        self::assertNull($service->findFor($user, $hidden['id']));
        self::assertNotNull($service->findFor($user, $visible['id']));
    }

    /**
     * Pedido do Djalma (11/12/2026, ADR 0830): quem atende vê os chamados sem condomínio (Talk) e os que têm a pessoa
     * como responsável, com ou sem responsável; "Meus" filtra os da própria pessoa. Condomínio fora do escopo segue oculto.
     */
    public function testAttendantSeesTalkTicketsAndAssignedOnesAndMineFilters(): void
    {
        $linked = $this->condominium('Vinculado');
        $other = $this->condominium('Sem vínculo');
        $talk = $this->user();
        $jordane = $this->attendant();
        (new CondominiumScope($this->pdo))->grant((int)$jordane->id, $linked);
        $service = new TicketService($this->pdo);
        $base = ['subject' => 'Chamado do Talk', 'message' => 'Mensagem que chegou pelo WhatsApp.', 'requester_name' => 'Morador', 'requester_phone' => '31999990000'];
        $loose = $service->open($base, 'talk', $talk);
        $assigned = $service->open($base + ['assigned_to' => (int)$jordane->id], 'talk', $talk);
        $inScope = $service->open(['subject' => 'No condomínio dela', 'message' => 'Chamado do condomínio vinculado.', 'condominium_id' => $linked,
            'requester_name' => 'Fulano', 'requester_email' => 'f@exemplo.test'], 'site');
        $elsewhere = $service->open(['subject' => 'Outro condomínio', 'message' => 'Chamado de um condomínio sem vínculo.', 'condominium_id' => $other,
            'requester_name' => 'Fulano', 'requester_email' => 'f@exemplo.test'], 'site');
        $assignedElsewhere = $service->open(['subject' => 'Atribuído a ela', 'message' => 'Chamado de outro condomínio com ela como responsável.',
            'condominium_id' => $other, 'assigned_to' => (int)$jordane->id, 'requester_name' => 'Fulano', 'requester_email' => 'f@exemplo.test'], 'site');

        self::assertTrue(TicketService::attends($jordane));
        // A Atendente (nível 2) também é avisada do chamado novo sem responsável, não só quem tem nível 5+.
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE users_id = {$jordane->id} AND title = 'Novo chamado {$loose['protocol']}'")->fetchColumn());
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE users_id = {$talk->id} AND title LIKE 'Novo chamado%'")->fetchColumn());
        $ids = array_column($service->listFor($jordane), 'id');
        foreach ([$loose, $assigned, $inScope, $assignedElsewhere] as $ticket) {
            self::assertContains($ticket['id'], $ids);
            self::assertNotNull($service->findFor($jordane, $ticket['id']));
        }
        self::assertNotContains($elsewhere['id'], $ids);
        self::assertNull($service->findFor($jordane, $elsewhere['id']));
        self::assertSame([$assignedElsewhere['id'], $assigned['id']], array_column($service->listFor($jordane, ['assigned' => TicketService::MINE]), 'id'));
        $metrics = (new \Source\Services\Support\TicketDesk($this->pdo))->metrics([$linked], (int)$jordane->id, (int)$jordane->id, true);
        self::assertSame([4, 2], [$metrics['total'], $metrics['mine']]);

        // Sem support.manage, o chamado sem condomínio só aparece se for dela.
        $plain = $this->user();
        self::assertFalse(TicketService::attends($plain));
        self::assertSame([], $service->listFor($plain));
        $this->pdo->prepare('UPDATE studio_support_tickets SET assigned_to = ? WHERE id = ?')->execute([(int)$plain->id, $loose['id']]);
        self::assertSame([$loose['id']], array_column($service->listFor($plain), 'id'));
        self::assertNotNull($service->findFor($plain, $loose['id']));
    }

    public function testHandoffCodeIsSingleUseAndBoundToEnvironment(): void
    {
        $user = $this->user();
        $environments = new Environments($this->pdo);
        $token = $environments->issue($user, 'helpdesk');
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM auth_environment_handoffs WHERE token_hash = '{$token}'")->fetchColumn(), 'O banco guarda só o hash.');

        self::assertNull($environments->consume($token, 'studio'), 'Código do Help Desk não abre o Studio.');
        self::assertSame((int)$user->id, $environments->consume($token, 'helpdesk'));
        self::assertNull($environments->consume($token, 'helpdesk'), 'Segundo uso é recusado.');

        $expired = $environments->issue($user, 'erp');
        $this->pdo->exec("UPDATE auth_environment_handoffs SET expires_at = NOW() - INTERVAL 1 SECOND WHERE token_hash = '" . hash('sha256', $expired) . "'");
        self::assertNull($environments->consume($expired, 'erp'), 'Código vencido é recusado.');
        self::assertNull($environments->consume('nao-hex', 'erp'));
    }

    public function testConversationRoundTripBetweenErpAndHelpDesk(): void
    {
        $condo = $this->condominium('Residencial Conversa');
        $agent = $this->user(5);
        $requester = $this->user();
        $outsider = $this->user();
        (new CondominiumScope($this->pdo))->grant((int)$requester->id, $condo);
        $service = new TicketService($this->pdo);
        $opened = $service->open(['subject' => 'Portão travado', 'message' => 'O portão da garagem não abre pelo controle.', 'condominium_id' => $condo, 'assigned_to' => (int)$agent->id], 'erp', $requester);

        // Help Desk responde ao cliente e registra uma nota interna.
        $this->pdo->prepare('INSERT INTO studio_support_ticket_messages (ticket_id, user_id, message, is_internal) VALUES (?, ?, ?, 0), (?, ?, ?, 1)')
            ->execute([$opened['id'], (int)$agent->id, 'Pode testar de novo agora?', $opened['id'], (int)$agent->id, 'Técnico trocou a placa.']);
        $this->pdo->exec("UPDATE studio_support_tickets SET status = 'waiting_customer' WHERE id = {$opened['id']}");
        $service->notifyRequester($opened['id'], 'reply', (int)$agent->id, 'Pode testar de novo agora?');

        // Quem pediu recebe o aviso com o link do chamado no ERP; o autor da resposta não.
        $notice = $this->pdo->query("SELECT * FROM notifications WHERE users_id = {$requester->id} AND title LIKE 'Resposta no chamado%'")->fetch();
        self::assertNotFalse($notice);
        self::assertStringContainsString('Pode testar de novo agora?', (string)$notice->body);
        self::assertSame(0, (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE users_id = {$agent->id} AND title LIKE 'Resposta no chamado%'")->fetchColumn());

        // No ERP a conversa mostra a resposta da equipe, mas não a nota interna.
        $ticket = $service->findFor($requester, $opened['id']);
        self::assertNotNull($ticket);
        $conversation = $service->conversation($ticket);
        self::assertCount(1, $conversation);
        self::assertTrue($conversation[0]['from_team']);
        self::assertSame('Pode testar de novo agora?', $conversation[0]['message']);
        self::assertCount(2, $service->conversation($ticket, true));

        // Quem pediu responde pelo ERP: volta para atendimento e o responsável é avisado.
        $reply = $service->replyAsRequester($requester, $opened['id'], 'Testei e continua travado.');
        self::assertSame('in_progress', $reply['status']);
        self::assertSame('in_progress', (string)$this->pdo->query("SELECT status FROM studio_support_tickets WHERE id = {$opened['id']}")->fetchColumn());
        $teamNotice = $this->pdo->query("SELECT * FROM notifications WHERE users_id = {$agent->id} AND title LIKE 'Nova mensagem no chamado%'")->fetch();
        self::assertNotFalse($teamNotice);
        self::assertStringContainsString('/helpdesk/tickets?ticket=' . $opened['id'], (string)$teamNotice->link);
        $last = $service->conversation($service->findFor($requester, $opened['id']));
        self::assertFalse(end($last)['from_team']);

        // Chamado resolvido é reaberto por uma nova mensagem.
        $this->pdo->exec("UPDATE studio_support_tickets SET status = 'resolved', resolved_at = NOW() WHERE id = {$opened['id']}");
        self::assertSame('open', $service->replyAsRequester($requester, $opened['id'], 'Voltou a travar hoje.')['status']);
        self::assertNull($this->pdo->query("SELECT resolved_at FROM studio_support_tickets WHERE id = {$opened['id']}")->fetchColumn());

        // Mensagem vazia e chamado de outro condomínio são recusados.
        try {
            $service->replyAsRequester($requester, $opened['id'], ' ');
            self::fail('Mensagem vazia não pode ser enviada.');
        } catch (TicketError $error) {
            self::assertSame('message', $error->field);
        }
        try {
            $service->replyAsRequester($outsider, $opened['id'], 'Quero ver este chamado.');
            self::fail('Quem não é do condomínio não responde.');
        } catch (TicketError $error) {
            self::assertSame(404, $error->status());
        }
    }

    public function testNotificationFeedOpensOnlyOwnNotificationsAndMarksThemRead(): void
    {
        $_SERVER['HTTP_HOST'] = 'erp.connect.lab';
        $owner = $this->user();
        $other = $this->user();
        $this->pdo->prepare("INSERT INTO notifications (users_id, category, image, title, body, link, view, severity) VALUES (?, 0, 'images/default.svg', 'Novo chamado', 'Teste', 'https://studio.connect.lab/helpdesk/tickets?ticket=9', 0, 'info'), (?, 0, 'images/default.svg', 'Externo', 'x', 'https://evil.example/', 0, 'info')")
            ->execute([(int)$owner->id, (int)$owner->id]);
        $feed = new \Source\Services\Support\NotificationFeed($this->pdo);
        self::assertSame(2, $feed->unreadCount($owner));
        $items = $feed->latest($owner);
        self::assertCount(2, $items);
        self::assertTrue($items[0]['unread']);

        $helpdesk = (int)$this->pdo->query("SELECT id FROM notifications WHERE title = 'Novo chamado'")->fetchColumn();
        $external = (int)$this->pdo->query("SELECT id FROM notifications WHERE title = 'Externo'")->fetchColumn();
        self::assertSame(['found' => false, 'link' => null], $feed->open($other, $helpdesk));
        self::assertSame(2, $feed->unreadCount($owner), 'Abrir a de outra pessoa não marca nada.');
        $opened = $feed->open($owner, $helpdesk);
        self::assertTrue($opened['found']);
        self::assertStringEndsWith('/ambiente/helpdesk?ir=%2Fhelpdesk%2Ftickets%3Fticket%3D9', (string)$opened['link']);
        self::assertNull($feed->open($owner, $external)['link'], 'Link externo não é seguido.');
        self::assertSame(0, $feed->unreadCount($owner));
    }

    public function testHelpSuggestionsReturnOnlyPublishedArticlesWithSiteLinks(): void
    {
        $_SERVER['HTTP_HOST'] = 'erp.connect.lab';
        $author = $this->user(5);
        $this->pdo->exec("INSERT INTO support_categories (title, uri, icon, status, position) VALUES ('Cobrança', 'cobranca', 'card-outline', 'active', 1), ('Antiga', 'antiga', 'card-outline', 'inactive', 2)");
        $active = (int)$this->pdo->query("SELECT id FROM support_categories WHERE uri = 'cobranca'")->fetchColumn();
        $inactive = (int)$this->pdo->query("SELECT id FROM support_categories WHERE uri = 'antiga'")->fetchColumn();
        $insert = $this->pdo->prepare('INSERT INTO support_articles (category_id, author_id, title, uri, summary, content, status, views, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $insert->execute([$active, (int)$author->id, 'Como emitir a segunda via do boleto', 'segunda-via-boleto', 'Passo a passo', '<p>Abra Cobrança.</p>', 'published', 10, date('Y-m-d H:i:s', strtotime('-1 day'))]);
        $insert->execute([$active, (int)$author->id, 'Boleto em rascunho', 'boleto-rascunho', '', 'boleto', 'draft', 99, date('Y-m-d H:i:s', strtotime('-1 day'))]);
        $insert->execute([$active, (int)$author->id, 'Boleto agendado', 'boleto-futuro', '', 'boleto', 'published', 99, date('Y-m-d H:i:s', strtotime('+2 days'))]);
        $insert->execute([$inactive, (int)$author->id, 'Boleto antigo', 'boleto-antigo', '', 'boleto', 'published', 99, date('Y-m-d H:i:s', strtotime('-1 day'))]);

        $service = new \Source\Services\Support\HelpSuggestions($this->pdo);
        $found = $service->search('Não consigo emitir o boleto', 5, true);
        self::assertCount(1, $found, 'Só publicado, já no ar e de categoria ativa.');
        self::assertSame('Como emitir a segunda via do boleto', $found[0]['title']);
        self::assertSame('Cobrança', $found[0]['category']);
        // ADR 0834: do ERP o link passa pela troca de ambiente, que leva o passe da ajuda da equipe para a Central.
        self::assertStringEndsWith('/ambiente/support?ir=' . rawurlencode('/suporte/cobranca/segunda-via-boleto'), $found[0]['url']);
        self::assertSame([], $service->search('portão garagem', 5, true));
        self::assertSame([], $service->search('a', 5, true), 'Palavra curta não busca.');
        self::assertCount(0, $service->search('boleto portão', 5, false), 'Sem $any, todas as palavras precisam estar no artigo.');
    }

    public function testQueueSummaryCountsOpenOverdueWaitingAndErpTickets(): void
    {
        $user = $this->user();
        $service = new TicketService($this->pdo);
        $first = $service->open(['subject' => 'Chamado urgente', 'message' => 'Descrição suficiente do chamado.', 'priority' => 'urgent'], 'erp', $user);
        $second = $service->open(['subject' => 'Chamado do Help Desk', 'message' => 'Descrição suficiente do chamado.'], 'helpdesk', $user);
        $third = $service->open(['subject' => 'Esperando resposta', 'message' => 'Descrição suficiente do chamado.'], 'erp', $user);
        $this->pdo->exec("UPDATE studio_support_tickets SET due_at = NOW() - INTERVAL 1 HOUR WHERE id = {$second['id']}");
        $this->pdo->exec("UPDATE studio_support_tickets SET status = 'waiting_customer' WHERE id = {$third['id']}");

        $summary = $service->queueSummary();
        self::assertSame(2, $summary['open']);
        self::assertSame(1, $summary['overdue']);
        self::assertSame(1, $summary['waiting']);
        self::assertSame(2, $summary['erp_week']);
        self::assertCount(3, $summary['latest']);
        self::assertSame($first['id'], $summary['latest'][0]['id'], 'Urgente primeiro.');
    }

    private function withScope(User $user, int $condominiumId): User
    {
        (new CondominiumScope($this->pdo))->grant((int)$user->id, $condominiumId);
        return $user;
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare("INSERT INTO condominiums (name, status) VALUES (?, 'active')")->execute([$name]);
        return (int)$this->pdo->lastInsertId();
    }

    private function unit(int $condominiumId, string $block, string $number): int
    {
        $this->pdo->prepare('INSERT INTO erp_units (condominium_id, block, number) VALUES (?, ?, ?)')->execute([$condominiumId, $block, $number]);
        return (int)$this->pdo->lastInsertId();
    }

    /** Conta da equipe com papel que tem support.manage (como o Atendente desde a ADR 0691). */
    private function attendant(): User
    {
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name, description) VALUES ('Atender chamados', 'support.manage', 'Studio', 'Atender chamados')");
        $this->pdo->exec("INSERT INTO access_roles (name, slug, level) VALUES ('Atendente teste', 'attendant_test_" . bin2hex(random_bytes(3)) . "', 2)");
        $role = (int)$this->pdo->lastInsertId();
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name, description) VALUES ('Entrar no ERP', 'erp.access', 'ERP', 'Entrar no ERP')");
        $this->pdo->prepare("INSERT INTO access_role_permissions (role_id, permission_id) SELECT ?, id FROM access_permissions WHERE slug IN ('support.manage', 'erp.access')")->execute([$role]);
        $user = $this->user();
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([(int)$user->id, $role]);
        return $user;
    }

    private function user(int $level = 2): User
    {
        return (new User())->findById($this->createUser(['level' => $level]));
    }
}

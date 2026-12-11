<?php

declare(strict_types=1);

namespace Source\Services\Support;

use PDO;
use Source\Core\Connect;
use Source\Models\Notification\Notification;
use Source\Models\Notification\NotificationCategory;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Environments;
use Source\Services\Resident\ResidentTicketNotices;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Audit;
use Source\Support\Email;
use Source\Support\MailTemplate;
use Source\Support\RichText;

/**
 * Abertura de chamados (ADR 0034): uma porta só para todas as origens.
 *
 * Help Desk (fila interna), ERP (/operacional/chamados), site (widget público), portal dos
 * moradores, API REST (/api/v1/tickets) e Connect Talk (WhatsApp, /api/v1/talk, ADR 0308) gravam pelo mesmo serviço em studio_support_tickets,
 * e todo chamado cai na fila do Help Desk com condomínio, unidade, solicitante e origem.
 *
 * Regras:
 * - assunto (4 a 180) e descrição (10+) obrigatórios; área, prioridade e origem por lista fechada;
 * - condomínio dentro do escopo de quem abre (CondominiumScope), quando há usuário;
 * - unidade só junto com o condomínio e pertencendo a ele;
 * - solicitante: um usuário do sistema ou nome + e-mail (morador, visitante do site); do WhatsApp (origem talk),
 *   nome + telefone, porque a conversa não traz e-mail;
 * - prazo (SLA) pela prioridade; protocolo SAC (chamado) ou OCO (ocorrência) + AAAAMMDD + sequência do dia (ADR 0637,
 *   TicketProtocol). Do Talk, o chamado fica com o mesmo protocolo da conversa quando ele está no formato SAC e livre.
 */
final class TicketService
{
    public const ORIGINS = ['helpdesk', 'erp', 'site', 'residents', 'api', 'talk', 'portaria'];
    public const AREAS = ['general', 'technical', 'financial'];
    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];
    public const STATUSES = ['open', 'in_progress', 'waiting_customer', 'resolved', 'closed'];
    /** Filtro "Meus" da fila (ADR 0830): responsável é quem está vendo. */
    public const MINE = 'mine';
    /** Filtro "tipo" da lista de chamados (ADR 0305): só as ocorrências, ou os outros chamados. */
    public const KIND_LABELS = ['occurrence' => 'Ocorrências', 'other' => 'Outros chamados'];

    public const ORIGIN_LABELS = ['helpdesk' => 'SAC', 'erp' => 'ERP', 'site' => 'Site', 'residents' => 'Portal dos moradores', 'api' => 'API', 'talk' => 'WhatsApp (Connect Talk)', 'portaria' => 'App Portaria'];
    public const AREA_LABELS = ['general' => 'Geral', 'technical' => 'Técnico', 'financial' => 'Financeiro'];
    public const PRIORITY_LABELS = ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta', 'urgent' => 'Urgente'];
    /** Equipe que atende o chamado (ADR 0642): lista fixa, guardada pelo nome. */
    public const TEAMS = ['Administrativo', 'Financeiro', 'Manutenção', 'Geral'];
    public const STATUS_LABELS = ['open' => 'Aberto', 'in_progress' => 'Em atendimento', 'waiting_customer' => 'Aguardando cliente', 'resolved' => 'Resolvido', 'closed' => 'Fechado'];


    private ?PDO $pdo;
    private ?CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo;
        $this->scope = $scope;
    }

    /**
     * Nome da equipe na grafia da lista (regra pura): aceita maiúsculas e sem acento ("manutencao"). Vazio = null;
     * fora da lista = false.
     */
    public static function team(mixed $value): string|false|null
    {
        $text = trim(strip_tags((string)$value));
        if ($text === '') {
            return null;
        }
        $fold = static fn (string $v): string => strtr(mb_strtolower($v), ['ã' => 'a', 'á' => 'a', 'â' => 'a', 'ç' => 'c', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u']);
        foreach (self::TEAMS as $team) {
            if ($fold($team) === $fold($text)) {
                return $team;
            }
        }
        return false;
    }

    public static function slaHours(string $priority): int
    {
        return ['urgent' => 24, 'high' => 48, 'medium' => 72, 'low' => 120][$priority] ?? 72;
    }

    /**
     * Valida e normaliza a entrada. Não consulta o banco.
     *
     * @return array<string, mixed>
     * @throws TicketError
     */
    /**
     * Mensagem do Moves Editor: até 10.000 caracteres de texto e o HTML cabendo na coluna TEXT (ADR 0610).
     * @throws TicketError
     */
    public static function checkSize(string $message): void
    {
        if (mb_strlen(RichText::plain($message)) > 10000 || strlen($message) > 60000) {
            throw new TicketError('message', 'A mensagem ficou grande demais (até 10.000 caracteres). Encurte e envie de novo.');
        }
    }

    public static function normalize(array $input, string $origin): array
    {
        if (!in_array($origin, self::ORIGINS, true)) {
            throw new TicketError('origin', 'Origem do chamado inválida.');
        }
        $text = static fn (string $key, int $max): string => mb_substr(trim(strip_tags((string)($input[$key] ?? ''))), 0, $max);
        $id = static fn (string $key): ?int => ($value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) === false ? null : (int)$value;

        $data = [
            'subject' => $text('subject', 180),
            'message' => RichText::store((string)($input['message'] ?? '')), // Moves Editor (ADR 0610)
            'area' => in_array($input['area'] ?? '', self::AREAS, true) ? $input['area'] : 'general',
            'priority' => in_array($input['priority'] ?? '', self::PRIORITIES, true) ? $input['priority'] : 'medium',
            'origin' => $origin,
            'category' => $text('category', 100) ?: null,
            'condominium_id' => $id('condominium_id'),
            'unit_id' => $id('unit_id'),
            'requester_id' => $id('requester_id'),
            'requester_name' => $text('requester_name', 160) ?: null,
            'requester_email' => mb_strtolower($text('requester_email', 190)) ?: null,
            'requester_phone' => preg_replace('/[^0-9+() -]/', '', $text('requester_phone', 30)) ?: null,
            'assigned_to' => $id('assigned_to'),
            // Protocolo do sistema de origem (Talk, ADR 0308): único por origem, garante que o chamado não duplique.
            'external_ref' => preg_replace('/[^0-9A-Za-z._-]/', '', $text('external_ref', 40)) ?: null,
        ];
        if (mb_strlen($data['subject']) < 4) {
            throw new TicketError('subject', 'Informe um assunto com pelo menos 4 caracteres.');
        }
        if (mb_strlen(RichText::plain($data['message'])) < 10) {
            throw new TicketError('message', 'Descreva o chamado com pelo menos 10 caracteres.');
        }
        self::checkSize($data['message']);
        if ($data['unit_id'] !== null && $data['condominium_id'] === null) {
            throw new TicketError('condominium_id', 'Escolha o condomínio da unidade.');
        }
        if ($data['requester_email'] !== null && !filter_var($data['requester_email'], FILTER_VALIDATE_EMAIL)) {
            throw new TicketError('requester_email', 'Informe um e-mail válido para o solicitante.');
        }
        if ($data['requester_name'] !== null && mb_strlen($data['requester_name']) < 2) {
            throw new TicketError('requester_name', 'Informe o nome do solicitante.');
        }
        return $data;
    }

    /**
     * Abre o chamado. $actor é quem registra (null no site e no portal, que já chegam com o
     * solicitante e, no portal, com condomínio e unidade definidos pelo servidor).
     * $afterInsert roda na mesma transação (ex.: anexos do widget).
     *
     * $kind decide o prefixo do protocolo (ADR 0637): TicketProtocol::KIND_OCCURRENCE só para a ocorrência que nasce
     * com o chamado (Occurrences); a entrada do formulário ou da API nunca escolhe.
     *
     * @return array{id:int,protocol:string,due_at:string,access_token:?string}
     * @throws TicketError
     */
    public function open(array $input, string $origin, ?User $actor = null, ?callable $afterInsert = null, string $kind = TicketProtocol::KIND_TICKET): array
    {
        $data = self::normalize($input, $origin);
        $pdo = $this->pdo();

        if ($data['condominium_id'] !== null) {
            if ($actor !== null && !$this->scope()->canAccess($actor, $data['condominium_id'])) {
                throw new TicketError('condominium_id', 'Condomínio indisponível para a sua conta.', 403);
            }
            $condominium = $pdo->prepare("SELECT id FROM condominiums WHERE id = :id AND status = 'active'");
            $condominium->execute(['id' => $data['condominium_id']]);
            if (!$condominium->fetchColumn()) {
                throw new TicketError('condominium_id', 'Condomínio não encontrado.');
            }
        }
        if ($data['unit_id'] !== null) {
            $unit = $pdo->prepare('SELECT id FROM erp_units WHERE id = :id AND condominium_id = :condominium AND deleted_at IS NULL');
            $unit->execute(['id' => $data['unit_id'], 'condominium' => $data['condominium_id']]);
            if (!$unit->fetchColumn()) {
                throw new TicketError('unit_id', 'A unidade não pertence ao condomínio escolhido.');
            }
        }

        // Solicitante: usuário escolhido, ou nome + e-mail informados, ou quem registra.
        if ($data['requester_id'] !== null) {
            if (!(new User())->findById($data['requester_id'])) {
                throw new TicketError('requester_id', 'Selecione um solicitante válido.');
            }
        } elseif ($data['requester_name'] === null && $actor !== null) {
            $data['requester_id'] = (int)$actor->id;
        }
        // Telefone basta no Talk e quando a equipe registra o pedido de quem ligou ou veio ao escritório (app do SAC, ADR 0661).
        $byPhone = $data['origin'] === 'talk' || ($data['origin'] === 'helpdesk' && $actor !== null);
        // Ocorrência do app Portaria (ADR 0696): quem pede é o porteiro do turno, sem conta; a equipe acompanha pelo SAC.
        $reachable = $data['requester_email'] !== null || ($byPhone && $data['requester_phone'] !== null) || $data['origin'] === 'portaria';
        if ($data['requester_id'] === null && ($data['requester_name'] === null || !$reachable)) {
            throw new TicketError('requester_name', $byPhone ? 'Informe o nome e o telefone ou o e-mail de quem pediu.' : 'Informe nome e e-mail do solicitante.');
        }
        if ($data['assigned_to'] !== null && !(new User())->findById($data['assigned_to'])) {
            $data['assigned_to'] = null;
        }

        $dueAt = date('Y-m-d H:i:s', strtotime('+' . self::slaHours($data['priority']) . ' hours'));
        // Solicitante de fora (sem conta) acompanha o chamado pelo código de acesso.
        $accessToken = $data['requester_id'] === null ? hash('sha256', random_bytes(32)) : null;

        // Dentro da transação de quem chama (ex.: a ocorrência que nasce com o chamado, ADR 0305), o chamado
        // entra nela: se a gravação de quem chama falhar, nenhum dos dois fica.
        $owns = !$pdo->inTransaction();
        try {
            if ($owns) {
                $pdo->beginTransaction();
            }
            // Protocolo dentro da transação: a sequência do dia fica travada até o commit (ADR 0637).
            $talkRef = $data['origin'] === 'talk' && $kind === TicketProtocol::KIND_TICKET ? strtoupper((string)$data['external_ref']) : '';
            $protocol = $talkRef !== '' && TicketProtocol::canAdopt($pdo, $talkRef) ? $talkRef : TicketProtocol::next($pdo, $kind);
            $stmt = $pdo->prepare('INSERT INTO studio_support_tickets
                (protocol, subject, message, area, origin, external_ref, condominium_id, unit_id, category, priority, requester_id, requester_name, requester_email, requester_phone, access_token, assigned_to, created_by, due_at)
                VALUES (:protocol, :subject, :message, :area, :origin, :external, :condominium, :unit, :category, :priority, :requester, :name, :email, :phone, :token, :assigned, :creator, :due)');
            $stmt->execute([
                'protocol' => $protocol, 'subject' => $data['subject'], 'message' => $data['message'],
                'area' => $data['area'], 'origin' => $data['origin'], 'external' => $data['external_ref'], 'condominium' => $data['condominium_id'],
                'unit' => $data['unit_id'], 'category' => $data['category'], 'priority' => $data['priority'],
                'requester' => $data['requester_id'], 'name' => $data['requester_name'], 'email' => $data['requester_email'],
                'phone' => $data['requester_phone'], 'token' => $accessToken, 'assigned' => $data['assigned_to'],
                'creator' => $actor !== null ? (int)$actor->id : null, 'due' => $dueAt,
            ]);
            $ticketId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO studio_support_ticket_events (ticket_id, user_id, event_type, new_value) VALUES (?, ?, ?, ?)')
                ->execute([$ticketId, $actor !== null ? (int)$actor->id : null, 'origin', $data['origin']]);
            if ($afterInsert !== null) {
                $afterInsert($pdo, $ticketId);
            }
            if ($owns) {
                $pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($owns && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }

        Audit::record('create', 'studio_support_tickets', $ticketId, [], [
            'protocol' => $protocol, 'origin' => $data['origin'], 'condominium_id' => $data['condominium_id'],
            'unit_id' => $data['unit_id'], 'priority' => $data['priority'], 'due_at' => $dueAt,
        ]);
        try {
            $this->notifyOpened($ticketId, $protocol, $data + ['created_by' => $actor !== null ? (int)$actor->id : null], $dueAt);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'tickets', ['event_type' => 'ticket_notification_failed', 'ticket_id' => $ticketId]);
        }
        // App do morador (ADR 0642): "Recebemos o seu chamado" com o protocolo, mesmo quando ele mesmo abriu.
        // Dentro da transação de quem chama (mesma conexão): se ela for desfeita, o aviso também é.
        $this->noticeResident($ticketId, $actor);
        return ['id' => $ticketId, 'protocol' => $protocol, 'due_at' => $dueAt, 'access_token' => $accessToken];
    }

    /**
     * Chamados dos condomínios do escopo do usuário (ERP e API), mais os que ele mesmo abriu.
     *
     * @param array{condominium_id?:int,status?:string,q?:string} $filters
     * @return list<array<string, mixed>>
     */
    public function listFor(User $user, array $filters = [], int $limit = 100): array
    {
        $ids = self::seesCondominium($user) ? $this->scope()->allowedIds($user) : [];
        $terms = [];
        // Além do escopo: o que a pessoa abriu, pediu ou tem como responsável; e, para quem atende (support.manage),
        // os chamados sem condomínio, como os que chegam pelo Talk. Pedido do Djalma, 11/12/2026 (ADR 0830).
        $params = ['me' => (int)$user->id, 'me2' => (int)$user->id, 'me3' => (int)$user->id];
        $visible = ['t.created_by = :me', 't.requester_id = :me2', 't.assigned_to = :me3'];
        if (self::attends($user)) {
            $visible[] = 't.condominium_id IS NULL';
        }
        if ($ids !== []) {
            $in = [];
            foreach ($ids as $index => $id) {
                $in[] = ':c' . $index;
                $params['c' . $index] = $id;
            }
            $visible[] = 't.condominium_id IN (' . implode(',', $in) . ')';
        }
        $terms[] = '(' . implode(' OR ', $visible) . ')';
        $condominium = (int)($filters['condominium_id'] ?? 0);
        if ($condominium > 0) {
            $terms[] = 't.condominium_id = :condominium';
            $params['condominium'] = $condominium;
        }
        if (in_array($filters['status'] ?? '', self::STATUSES, true)) {
            $terms[] = 't.status = :status';
            $params['status'] = $filters['status'];
        }
        // Filtros da fila do Help Desk (ADR 0307): prioridade, responsável, prazo e origem.
        if (in_array($filters['priority'] ?? '', self::PRIORITIES, true)) {
            $terms[] = 't.priority = :priority';
            $params['priority'] = $filters['priority'];
        }
        if (($filters['assigned'] ?? '') === 'unassigned') {
            $terms[] = 't.assigned_to IS NULL';
        } elseif (($filters['assigned'] ?? '') === self::MINE) {
            // "Meus": só os chamados com a própria pessoa como responsável (ADR 0830).
            $terms[] = 't.assigned_to = :mine';
            $params['mine'] = (int)$user->id;
        } elseif (ctype_digit((string)($filters['assigned'] ?? '')) && (int)$filters['assigned'] > 0) {
            $terms[] = 't.assigned_to = :assigned';
            $params['assigned'] = (int)$filters['assigned'];
        }
        if (($filters['due'] ?? '') === 'today') {
            $terms[] = "DATE(t.due_at) = CURDATE() AND t.status NOT IN ('resolved', 'closed')";
        } elseif (($filters['due'] ?? '') === 'overdue') {
            $terms[] = "t.due_at < NOW() AND t.status NOT IN ('resolved', 'closed')";
        }
        if (in_array($filters['origin'] ?? '', self::ORIGINS, true)) {
            $terms[] = 't.origin = :origin';
            $params['origin'] = $filters['origin'];
        }
        // Só as ocorrências (ADR 0305): toda ocorrência é um chamado, e esta lista é o lugar único de acompanhar.
        if (($filters['kind'] ?? '') === 'occurrence') {
            $terms[] = 'o.id IS NOT NULL';
        } elseif (($filters['kind'] ?? '') === 'other') {
            $terms[] = 'o.id IS NULL';
        }
        // Só em aberto, direto na consulta, para a página seguinte não vir vazia (ADR 0672).
        if (!empty($filters['open'])) {
            $terms[] = "t.status NOT IN ('resolved', 'closed')";
        }
        // Página seguinte (ADR 0672): os chamados depois do último já recebido, na mesma ordem da lista.
        $before = (int)($filters['before'] ?? 0);
        if ($before > 0) {
            $terms[] = '(t.created_at < (SELECT b1.created_at FROM studio_support_tickets b1 WHERE b1.id = :before1)'
                . ' OR (t.created_at = (SELECT b2.created_at FROM studio_support_tickets b2 WHERE b2.id = :before2) AND t.id < :before3))';
            $params['before1'] = $before;
            $params['before2'] = $before;
            $params['before3'] = $before;
        }
        $search = trim((string)($filters['q'] ?? ''));
        if ($search !== '') {
            // "sac 2026 1116 0008" acha SAC202611160008; protocolos antigos (CH, OC) também (ADR 0637). O número da
            // conversa no Connect Talk (TLK202611160004, em external_ref) também acha o chamado (ADR 0690).
            $terms[] = '(t.subject LIKE :q OR t.protocol LIKE :q2 OR t.external_ref LIKE :q3)';
            $params['q'] = '%' . $search . '%';
            $params['q2'] = '%' . (TicketProtocol::normalize($search) ?? $search) . '%';
            $params['q3'] = '%' . strtoupper((string)preg_replace('/[^0-9A-Za-z._-]/', '', $search)) . '%';
        }
        $stmt = $this->pdo()->prepare(self::SELECT . ' WHERE ' . implode(' AND ', $terms)
            . ' ORDER BY t.created_at DESC, t.id DESC LIMIT ' . max(1, min(200, $limit)));
        $stmt->execute($params);
        return array_map([self::class, 'present'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Um chamado visível para o usuário (mesma regra de listFor), ou null. */
    /**
     * Ver os chamados do condomínio (não só os próprios). A imobiliária parceira tem erp.access e acesso a condomínios, mas a
     * consulta dela é só a tela própria com dados mascarados (ADR 0090); chamados trazem nomes, conversas e anexos, então ela
     * vê só os que ela mesma abriu (ADR 0343).
     */
    public static function seesCondominium(User $user): bool
    {
        return (string)(Access::role($user)->slug ?? '') !== \Source\Services\Erp\PartnerAccess::PARTNER_ROLE;
    }

    /**
     * Quem atende os chamados (support.manage: toda a equipe da Connect desde a ADR 0691) vê também os chamados sem
     * condomínio (Talk, site). A imobiliária nunca (ADR 0343). Os de condomínio seguem o escopo da pessoa (ADR-002).
     */
    public static function attends(User $user): bool
    {
        return self::seesCondominium($user) && Access::can('support.manage', $user);
    }

    public function findFor(User $user, int $id): ?array
    {
        $stmt = $this->pdo()->prepare(self::SELECT . ' WHERE t.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $mine = (int)($row['created_by'] ?? 0) === (int)$user->id || (int)($row['requester_id'] ?? 0) === (int)$user->id
            || (int)($row['assigned_to'] ?? 0) === (int)$user->id
            || ($row['condominium_id'] === null && self::attends($user));
        if (!$mine && ($row['condominium_id'] === null || !self::seesCondominium($user) || !$this->scope()->canAccess($user, (int)$row['condominium_id']))) {
            return null;
        }
        return self::present($row);
    }

    /**
     * Conversa do chamado (ADR 0142). Para o solicitante e o ERP, só o que é público: as notas
     * internas do Help Desk ficam de fora. Cada mensagem diz se veio da equipe ou do solicitante.
     *
     * @return list<array{id:int,author:string,from_team:bool,message:string,internal:bool,created_at:string,attachments:list<array{name:string,url:string}>}>
     */
    public function conversation(array $ticket, bool $includeInternal = false): array
    {
        $ticketId = (int)$ticket['id'];
        $requesterId = (int)($ticket['requester']['user_id'] ?? $ticket['requester_id'] ?? 0);
        $creator = $this->pdo()->prepare('SELECT created_by FROM studio_support_tickets WHERE id = ?');
        $creator->execute([$ticketId]);
        $creatorId = (int)$creator->fetchColumn();
        // No Help Desk e no app do SAC quem registra é a equipe, em nome de quem ligou ou veio ao escritório
        // (ADR 0664): as respostas dela são da equipe, não de quem pediu.
        if (($ticket['origin'] ?? '') === 'helpdesk' && $creatorId !== $requesterId) {
            $creatorId = -1;
        }
        $stmt = $this->pdo()->prepare("SELECT m.id, m.user_id, m.message, m.is_internal, m.created_at,
                NULLIF(TRIM(CONCAT(u.first_name, ' ', u.last_name)), '') AS author
            FROM studio_support_ticket_messages m LEFT JOIN users u ON u.id = m.user_id
            WHERE m.ticket_id = :ticket" . ($includeInternal ? '' : ' AND m.is_internal = 0') . ' ORDER BY m.created_at, m.id');
        $stmt->execute(['ticket' => $ticketId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $files = [];
        if ($rows !== []) {
            $attachments = $this->pdo()->prepare('SELECT id, message_id, original_name FROM studio_support_ticket_attachments WHERE ticket_id = :ticket AND message_id IS NOT NULL ORDER BY id');
            $attachments->execute(['ticket' => $ticketId]);
            foreach ($attachments->fetchAll(PDO::FETCH_ASSOC) as $file) {
                $files[(int)$file['message_id']][] = ['name' => (string)$file['original_name'], 'url' => TicketAttachmentAccess::url((int)$file['id'])];
            }
        }
        $messages = [];
        foreach ($rows as $row) {
            $authorId = (int)($row['user_id'] ?? 0);
            $messages[] = [
                'id' => (int)$row['id'],
                'author' => (string)($row['author'] ?? 'Equipe Connect'),
                'author_id' => $authorId > 0 ? $authorId : null, // foto no avatar (ADR 0699)
                'from_team' => $authorId === 0 || ($authorId !== $requesterId && $authorId !== $creatorId),
                'message' => RichText::plain((string)$row['message']), // texto para API, app, e-mail e Talk
                'message_html' => RichText::html((string)$row['message']), // para as telas (ADR 0610)
                'internal' => (bool)$row['is_internal'],
                'created_at' => (string)$row['created_at'],
                'attachments' => $files[(int)$row['id']] ?? [],
            ];
        }
        return $messages;
    }

    /**
     * Resposta de quem abriu ou pediu o chamado, pelo ERP ou pela API (ADR 0142).
     * Chamado aguardando o cliente volta para atendimento; resolvido ou fechado é reaberto.
     * A equipe (responsável, ou o Help Desk se não houver) é avisada.
     *
     * @return array{message_id:int,status:string}
     * @throws TicketError
     */
    public function replyAsRequester(User $user, int $ticketId, string $message): array
    {
        $ticket = $this->findFor($user, $ticketId);
        if ($ticket === null) {
            throw new TicketError('ticket', 'Chamado não encontrado.', 404);
        }
        $message = RichText::store($message);
        if (mb_strlen(RichText::plain($message)) < 2) {
            throw new TicketError('message', 'Escreva a mensagem antes de enviar.');
        }
        self::checkSize($message);
        $status = match ($ticket['status']) {
            'waiting_customer' => 'in_progress',
            'resolved', 'closed' => 'open',
            default => $ticket['status'],
        };
        $pdo = $this->pdo();
        try {
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO studio_support_ticket_messages (ticket_id, user_id, message, is_internal) VALUES (?, ?, ?, 0)')
                ->execute([$ticketId, (int)$user->id, $message]);
            $messageId = (int)$pdo->lastInsertId();
            if ($status !== $ticket['status']) {
                $pdo->prepare('UPDATE studio_support_tickets SET status = ?, resolved_at = NULL WHERE id = ?')->execute([$status, $ticketId]);
                $pdo->prepare('INSERT INTO studio_support_ticket_events (ticket_id, user_id, event_type, old_value, new_value) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$ticketId, (int)$user->id, 'status', $ticket['status'], $status]);
            }
            $pdo->prepare('INSERT INTO studio_support_ticket_events (ticket_id, user_id, event_type, new_value) VALUES (?, ?, ?, ?)')
                ->execute([$ticketId, (int)$user->id, 'requester_reply', 'erp']);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('reply', 'studio_support_tickets', $ticketId, ['status' => $ticket['status']], ['status' => $status, 'message_id' => $messageId]);
        if ($status !== $ticket['status']) {
            (new \Source\Services\Erp\Occurrences($pdo, $this->scope()))->followTickets([$ticketId], (int)$user->id);
        }
        try {
            $this->notifyTeam($ticket, (int)$user->id, RichText::plain($message), $status !== $ticket['status'] && $status === 'open');
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'tickets', ['event_type' => 'ticket_notification_failed', 'ticket_id' => $ticketId]);
        }
        return ['message_id' => $messageId, 'status' => $status];
    }

    /**
     * Avisa quem pediu o chamado que o Help Desk respondeu ou mudou a situação (ADR 0142).
     * Quem tem conta recebe a notificação (sino do ERP e do Studio) e o e-mail com o link do chamado
     * no ERP; solicitante sem conta recebe só o e-mail com a resposta. Nunca avisa o próprio autor.
     *
     * @param 'reply'|'status' $kind
     */
    public function notifyRequester(int $ticketId, string $kind, int $authorId, ?string $text = null): void
    {
        $stmt = $this->pdo()->prepare(self::SELECT . ' WHERE t.id = :id');
        $stmt->execute(['id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return;
        }
        $ticket = self::present($row);
        $protocol = $ticket['protocol'];
        $statusLabel = self::STATUS_LABELS[$ticket['status']] ?? $ticket['status'];
        $title = $kind === 'reply' ? "Resposta no chamado {$protocol}" : "Chamado {$protocol}: {$statusLabel}";
        $summary = $kind === 'reply'
            ? mb_strimwidth(trim(preg_replace('/\s+/', ' ', (string)$text) ?? ''), 0, 160, '…')
            : "A situação do chamado \"{$ticket['subject']}\" mudou para {$statusLabel}.";
        $category = self::notificationCategory();

        $recipients = array_unique(array_filter([(int)($ticket['requester']['user_id'] ?? 0), (int)($row['created_by'] ?? 0)]));
        foreach ($recipients as $recipientId) {
            if ($recipientId === $authorId) {
                continue;
            }
            $recipient = (new User())->findById($recipientId);
            if (!$recipient) {
                continue;
            }
            $link = self::linkFor($recipient, $ticketId);
            if ($category) {
                $notification = new Notification();
                $notification->users_id = $recipient->id;
                $notification->category = $category->id;
                $notification->image = 'images/default.svg';
                $notification->title = $title;
                $notification->body = $summary;
                $notification->severity = $ticket['status'] === 'waiting_customer' ? 'warning' : 'info';
                // link é obrigatório no modelo; sem ambiente para a pessoa, o clique leva ao início.
                $notification->link = $link ?? '/';
                $notification->view = 0;
                $notification->save();
            }
            // Morador (sem ERP nem Help Desk) não recebe e-mail do chamado (ADR 0601): vê no sino e no app.
            if ($link !== null && is_email((string)$recipient->email)) {
                $body = (new MailTemplate())->render('notice', [
                    'subject' => $title,
                    'preheader' => $summary,
                    'first_name' => (string)$recipient->first_name,
                    'paragraphs' => [$kind === 'reply'
                        ? "A equipe Connect respondeu o chamado {$protocol} ({$ticket['subject']}):"
                        : "O chamado {$protocol} ({$ticket['subject']}) agora está {$statusLabel}."],
                    'quote' => $kind === 'reply' ? (string)$text : '',
                    'button_label' => $link !== null ? 'Ver o chamado e responder' : '',
                    'button_link' => (string)($link ?? ''),
                ]);
                (new Email())->bootstrap("[{$protocol}] {$title}", $body, $recipient->email, $recipient->fullName())
                    ->queue(CONF_MAIL_SENDER['address'], CONF_MAIL_SENDER['name'], date('Y-m-d H:i:s'), null, $recipient->id);
            }
        }
        // Solicitante sem conta que veio do site: só o e-mail, sem link de sistema. Morador informado no ERP não recebe
        // e-mail do chamado (ADR 0601).
        if ($ticket['requester']['user_id'] === null && ($row['origin'] ?? '') === 'site' && is_email((string)$ticket['requester']['email'])) {
            $name = (string)($ticket['requester']['name'] ?? '');
            $body = (new MailTemplate())->render('notice', [
                'subject' => $title,
                'preheader' => $summary,
                'first_name' => $name,
                'paragraphs' => [$kind === 'reply'
                    ? "Temos uma resposta para o seu chamado {$protocol} ({$ticket['subject']}):"
                    : "O seu chamado {$protocol} ({$ticket['subject']}) agora está {$statusLabel}."],
                'quote' => $kind === 'reply' ? (string)$text : '',
                'note' => 'Para responder, use este e-mail ou fale com a administradora informando o protocolo.',
                'footer_note' => 'Mensagem do SAC da ' . (defined('CONF_SITE_NAME') ? CONF_SITE_NAME : 'Connect') . '. Você pode responder a este e-mail.',
            ]);
            (new Email())->bootstrap("[{$protocol}] {$title}", $body, (string)$ticket['requester']['email'], $name !== '' ? $name : (string)$ticket['requester']['email'])
                ->queue(CONF_MAIL_SENDER['address'], CONF_MAIL_SENDER['name'], date('Y-m-d H:i:s'));
        }
    }

    /**
     * Onde a pessoa acompanha o chamado: no ERP (Operacional › Chamados) para quem entra no ERP,
     * no Help Desk para quem só atende, ou null.
     */
    public static function linkFor(User $user, int $ticketId): ?string
    {
        if (Access::can('erp.access', $user)) {
            return Environments::url('erp', self::erpPath($ticketId));
        }
        if (Access::can('support.manage', $user)) {
            return Environments::url('helpdesk', self::helpdeskPath($ticketId));
        }
        return null;
    }

    public static function erpPath(int $ticketId): string
    {
        return '/operacional/chamados/' . $ticketId;
    }

    public static function helpdeskPath(int $ticketId): string
    {
        return '/helpdesk/tickets?ticket=' . $ticketId;
    }

    /** Avisa a equipe de uma resposta do solicitante: o responsável, ou o Help Desk inteiro. */
    private function notifyTeam(array $ticket, int $authorId, string $message, bool $reopened): void
    {
        $recipientIds = [];
        if ($ticket['assigned_to'] !== null) {
            $recipientIds[] = (int)$ticket['assigned_to']['id'];
        } else {
            foreach ($this->supportTeamIds() as $member) {
                $recipientIds[] = $member;
            }
        }
        $category = self::notificationCategory();
        $link = Environments::url('helpdesk', self::helpdeskPath((int)$ticket['id']));
        $title = ($reopened ? 'Chamado reaberto ' : 'Nova mensagem no chamado ') . $ticket['protocol'];
        $summary = mb_strimwidth(trim(preg_replace('/\s+/', ' ', $message) ?? ''), 0, 160, '…');
        (new \Source\Services\Team\TeamPush($this->pdo()))->send(array_values(array_diff(array_map('intval', $recipientIds), [$authorId])), 'sac', $title, $summary, ['path' => '/chamados/' . (int)$ticket['id']]);
        foreach (array_unique(array_filter($recipientIds)) as $recipientId) {
            if ($recipientId === $authorId) {
                continue;
            }
            $recipient = (new User())->findById($recipientId);
            if (!$recipient) {
                continue;
            }
            if ($category) {
                $notification = new Notification();
                $notification->users_id = $recipient->id;
                $notification->category = $category->id;
                $notification->image = 'images/default.svg';
                $notification->title = $title;
                $notification->body = $summary;
                $notification->severity = $reopened ? 'warning' : 'info';
                $notification->link = $link;
                $notification->view = 0;
                $notification->save();
            }
            if (is_email((string)$recipient->email)) {
                $body = (new MailTemplate())->render('notice', [
                    'subject' => $title,
                    'preheader' => $summary,
                    'first_name' => (string)$recipient->first_name,
                    'paragraphs' => ["{$title} ({$ticket['subject']}):"],
                    'quote' => $message,
                    'button_label' => 'Abrir no SAC',
                    'button_link' => (string)$link,
                ]);
                (new Email())->bootstrap("[{$ticket['protocol']}] {$title}", $body, $recipient->email, $recipient->fullName())
                    ->queue(CONF_MAIL_SENDER['address'], CONF_MAIL_SENDER['name'], date('Y-m-d H:i:s'), null, $recipient->id);
            }
        }
    }

    /**
     * Resumo da fila do Help Desk para o painel do Studio (ADR 0153): abertos, vencidos, aguardando
     * o cliente, vindos do ERP nos últimos 7 dias e os 5 abertos mais urgentes.
     *
     * @return array{open:int,overdue:int,waiting:int,erp_week:int,latest:list<array{id:int,protocol:string,subject:string,priority:string,status:string,context:string,due_at:string}>}
     */
    public function queueSummary(): array
    {
        $row = $this->pdo()->query("SELECT
                SUM(status IN ('open','in_progress')) AS open_count,
                SUM(status NOT IN ('resolved','closed') AND due_at < NOW()) AS overdue_count,
                SUM(status = 'waiting_customer') AS waiting_count,
                SUM(origin = 'erp' AND created_at >= (NOW() - INTERVAL 7 DAY)) AS erp_week
            FROM studio_support_tickets")->fetch(PDO::FETCH_ASSOC) ?: [];
        $latest = $this->pdo()->query("SELECT t.id, t.protocol, t.subject, t.priority, t.status, t.due_at, c.name AS condominium_name, u.label AS unit_label
            FROM studio_support_tickets t LEFT JOIN condominiums c ON c.id = t.condominium_id LEFT JOIN erp_units u ON u.id = t.unit_id
            WHERE t.status IN ('open','in_progress','waiting_customer')
            ORDER BY FIELD(t.priority,'urgent','high','medium','low'), t.due_at, t.id LIMIT 5")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return [
            'open' => (int)($row['open_count'] ?? 0),
            'overdue' => (int)($row['overdue_count'] ?? 0),
            'waiting' => (int)($row['waiting_count'] ?? 0),
            'erp_week' => (int)($row['erp_week'] ?? 0),
            'latest' => array_map(static fn (array $item): array => [
                'id' => (int)$item['id'],
                'protocol' => (string)$item['protocol'],
                'subject' => (string)$item['subject'],
                'priority' => (string)$item['priority'],
                'status' => (string)$item['status'],
                'context' => implode(' · ', array_filter([(string)($item['condominium_name'] ?? ''), $item['unit_label'] !== null ? 'Unid. ' . $item['unit_label'] : ''])),
                'due_at' => (string)$item['due_at'],
            ], $latest),
        ];
    }

    /** @return list<array{id:int,label:string}> unidades ativas do condomínio */
    public function units(int $condominiumId): array
    {
        if ($condominiumId <= 0) {
            return [];
        }
        $stmt = $this->pdo()->prepare("SELECT id, label FROM erp_units WHERE condominium_id = :id AND deleted_at IS NULL AND status = 'active' ORDER BY label");
        $stmt->execute(['id' => $condominiumId]);
        return array_map(static fn (array $row): array => ['id' => (int)$row['id'], 'label' => (string)$row['label']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Unidades de vários condomínios, agrupadas por condomínio (seleção dependente no formulário).
     *
     * @param list<int> $condominiumIds
     * @return array<int, list<array{id:int,label:string}>>
     */
    public function unitsByCondominium(array $condominiumIds): array
    {
        $condominiumIds = array_values(array_filter(array_map('intval', $condominiumIds)));
        if ($condominiumIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($condominiumIds), '?'));
        $stmt = $this->pdo()->prepare("SELECT id, condominium_id, label FROM erp_units WHERE condominium_id IN ({$placeholders}) AND deleted_at IS NULL AND status = 'active' ORDER BY label");
        $stmt->execute($condominiumIds);
        $units = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $units[(int)$row['condominium_id']][] = ['id' => (int)$row['id'], 'label' => (string)$row['label']];
        }
        return $units;
    }

    private const SELECT = "SELECT t.id, t.protocol, t.subject, t.message, t.area, t.origin, t.category, t.priority, t.status,
            t.condominium_id, c.name AS condominium_name, t.unit_id, u.label AS unit_label,
            t.requester_id, COALESCE(NULLIF(TRIM(CONCAT(r.first_name, ' ', r.last_name)), ''), t.requester_name) AS requester_name,
            COALESCE(r.email, t.requester_email) AS requester_email, t.requester_phone,
            t.created_by, t.assigned_to, NULLIF(TRIM(CONCAT(a.first_name, ' ', a.last_name)), '') AS assigned_name,
            t.due_at, t.resolved_at, t.created_at, t.updated_at, t.first_response_at, t.work_seconds, t.team, t.tags, o.id AS occurrence_id
        FROM studio_support_tickets t
        LEFT JOIN erp_occurrences o ON o.ticket_id = t.id AND o.deleted_at IS NULL
        LEFT JOIN condominiums c ON c.id = t.condominium_id
        LEFT JOIN erp_units u ON u.id = t.unit_id
        LEFT JOIN users r ON r.id = t.requester_id
        LEFT JOIN users a ON a.id = t.assigned_to";

    /** Linha do banco para a forma pública (telas do ERP e API). */
    public static function present(array $row): array
    {
        return [
            'id' => (int)$row['id'],
            'protocol' => (string)$row['protocol'],
            'subject' => (string)$row['subject'],
            'message' => RichText::plain((string)($row['message'] ?? '')),
            'message_html' => RichText::html((string)($row['message'] ?? '')),
            'area' => (string)$row['area'],
            'origin' => (string)($row['origin'] ?? 'helpdesk'),
            'category' => $row['category'] !== null ? (string)$row['category'] : null,
            'priority' => (string)$row['priority'],
            'status' => (string)$row['status'],
            'condominium' => $row['condominium_id'] !== null ? ['id' => (int)$row['condominium_id'], 'name' => (string)($row['condominium_name'] ?? '')] : null,
            'unit' => $row['unit_id'] !== null ? ['id' => (int)$row['unit_id'], 'label' => (string)($row['unit_label'] ?? '')] : null,
            'requester' => [
                'user_id' => $row['requester_id'] !== null ? (int)$row['requester_id'] : null,
                'name' => $row['requester_name'] !== null ? (string)$row['requester_name'] : null,
                'email' => $row['requester_email'] !== null ? (string)$row['requester_email'] : null,
                'phone' => $row['requester_phone'] !== null ? (string)$row['requester_phone'] : null,
            ],
            // photo: foto do perfil de quem atende (ADR 0699), para o avatar do app do SAC; null mostra as iniciais.
            'assigned_to' => $row['assigned_to'] !== null ? ['id' => (int)$row['assigned_to'], 'name' => (string)($row['assigned_name'] ?? ''), 'photo' => \Source\Support\Avatar::url((int)$row['assigned_to'])] : null,
            'due_at' => (string)$row['due_at'],
            'resolved_at' => $row['resolved_at'] !== null ? (string)$row['resolved_at'] : null,
            'created_at' => (string)$row['created_at'],
            'updated_at' => (string)($row['updated_at'] ?? '') ?: (string)$row['created_at'],
            'first_response_at' => ($row['first_response_at'] ?? null) !== null ? (string)$row['first_response_at'] : null,
            'work_seconds' => (int)($row['work_seconds'] ?? 0),
            'team' => ($row['team'] ?? null) !== null ? (string)$row['team'] : null,
            'tags' => ($row['tags'] ?? null) !== null ? (string)$row['tags'] : null,
            // Ocorrência do ERP ligada a este chamado (ADR 0305), ou null.
            'occurrence_id' => isset($row['occurrence_id']) && $row['occurrence_id'] !== null ? (int)$row['occurrence_id'] : null,
        ];
    }

    /** Categoria "studio" das notificações internas (criada na primeira vez). */
    public static function notificationCategory(): ?NotificationCategory
    {
        $category = (new NotificationCategory())->findByUri('studio');
        if ($category) {
            return $category;
        }
        $category = new NotificationCategory();
        $category->title = 'Studio';
        $category->uri = 'studio';
        $category->description = 'Avisos operacionais do Studio';
        $category->type = 'system';
        return $category->save() ? $category : null;
    }

    private function noticeResident(int $ticketId, ?User $actor): void
    {
        try {
            (new ResidentTicketNotices($this->pdo()))->record($ticketId, 'opened', $actor !== null ? (int)$actor->id : 0);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'tickets', ['event_type' => 'ticket_resident_notice_failed', 'ticket_id' => $ticketId]);
        }
    }

    /**
     * Avisa a equipe do Help Desk (quem atende, ADR 0830), o responsável e o solicitante que trabalha no ERP ou no SAC.
     * Morador que pediu não recebe e-mail nem o link do SAC (ADR 0601): o aviso dele vai para o app (ADR 0642).
     */
    private function notifyOpened(int $ticketId, string $protocol, array $data, string $dueAt): void
    {
        $recipientIds = [$data['assigned_to']];
        if ($data['requester_id'] !== null) {
            $requester = (new User())->findById((int)$data['requester_id']);
            if ($requester && self::linkFor($requester, $ticketId) !== null) {
                $recipientIds[] = (int)$requester->id;
            }
        }
        foreach ($this->supportTeamIds() as $member) {
            $recipientIds[] = $member;
        }
        // App do SAC no celular (ADR 0660): quem é da equipe e tem o app recebe o push; quem pediu, não.
        $team = array_values(array_diff(array_map('intval', array_filter($recipientIds)), [(int)($data['requester_id'] ?? 0), (int)($data['created_by'] ?? 0)]));
        (new \Source\Services\Team\TeamPush($this->pdo()))->send($team, 'sac', "Novo chamado {$protocol}", (string)$data['subject'], ['path' => '/chamados/' . $ticketId]);
        $category = self::notificationCategory();
        $priorityLabel = self::PRIORITY_LABELS[$data['priority']] ?? 'Média';
        $link = Environments::url('helpdesk', self::helpdeskPath($ticketId));
        $where = $this->contextLine($data);
        foreach (array_unique(array_filter($recipientIds)) as $recipientId) {
            $recipient = (new User())->findById((int)$recipientId);
            if (!$recipient) {
                continue;
            }
            if ($category) {
                $notification = new Notification();
                $notification->users_id = $recipient->id;
                $notification->category = $category->id;
                $notification->image = 'images/default.svg';
                $notification->title = "Novo chamado {$protocol}";
                $notification->body = "{$priorityLabel}: {$data['subject']}" . ($where !== '' ? " ({$where})" : '') . '. SLA até ' . date_fmt($dueAt, 'd/m H:i');
                $notification->severity = in_array($data['priority'], ['urgent', 'high'], true) ? 'warning' : 'info';
                $notification->link = $link;
                $notification->view = 0;
                $notification->save();
            }
            if (is_email((string)$recipient->email)) {
                $body = (new MailTemplate())->render('notice', [
                    'subject' => "Novo chamado {$protocol}",
                    'preheader' => (string)$data['subject'],
                    'first_name' => (string)$recipient->first_name,
                    'paragraphs' => array_values(array_filter(["Foi aberto o chamado {$protocol}: {$data['subject']}.", $where])),
                    'facts' => [
                        ['Origem', (string)(self::ORIGIN_LABELS[$data['origin']] ?? $data['origin'])],
                        ['Prioridade', $priorityLabel],
                        ['Prazo de atendimento', date_fmt($dueAt, 'd/m/Y H:i')],
                    ],
                    'button_label' => 'Abrir chamado no SAC',
                    'button_link' => (string)$link,
                ]);
                (new Email())->bootstrap("[{$protocol}] Novo chamado: {$data['subject']}", $body, $recipient->email, $recipient->fullName())
                    ->queue(CONF_MAIL_SENDER['address'], CONF_MAIL_SENDER['name'], date('Y-m-d H:i:s'), null, $recipient->id);
            }
        }
    }

    /**
     * Quem recebe o aviso de chamado novo ou sem responsável: a equipe (TeamMembers, nunca só level >= 5, que deixava
     * de fora o Atendente e o Operador de nível 2) com support.manage. Pedido do Djalma, 11/12/2026 (ADR 0830).
     *
     * @return list<int>
     */
    private function supportTeamIds(): array
    {
        $rows = $this->pdo()->query("SELECT id FROM users WHERE status <> 'trash' AND " . \Source\Support\TeamMembers::sql())->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $ids = [];
        foreach ($rows as $id) {
            $member = (new User())->findById((int)$id);
            // Nível 5+ continua recebendo, como antes; os outros, se atendem chamados.
            if ($member && ((int)$member->level >= \Source\Support\TeamMembers::LEGACY_LEVEL || self::attends($member))) {
                $ids[] = (int)$id;
            }
        }
        return $ids;
    }

    /** "Condomínio X · Unidade Y" para avisos. */
    private function contextLine(array $data): string
    {
        $parts = [];
        if ($data['condominium_id'] !== null) {
            $stmt = $this->pdo()->prepare('SELECT name FROM condominiums WHERE id = ?');
            $stmt->execute([$data['condominium_id']]);
            $name = $stmt->fetchColumn();
            if ($name !== false) {
                $parts[] = 'Condomínio ' . $name;
            }
        }
        if ($data['unit_id'] !== null) {
            $stmt = $this->pdo()->prepare('SELECT label FROM erp_units WHERE id = ?');
            $stmt->execute([$data['unit_id']]);
            $label = $stmt->fetchColumn();
            if ($label !== false) {
                $parts[] = 'Unidade ' . $label;
            }
        }
        return implode(' · ', $parts);
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= Connect::getInstance();
    }

    private function scope(): CondominiumScope
    {
        return $this->scope ??= new CondominiumScope($this->pdo());
    }
}

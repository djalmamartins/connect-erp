<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Support\TicketError;
use Source\Services\Talk\TalkChargeLink;
use Source\Services\Talk\TalkCharges;
use Source\Services\Talk\TalkHelpdesk;
use Source\Support\Audit;

/**
 * Envio dos boletos do mês pelo WhatsApp oficial (ADR 0805, pedido do Djalma em 07/12/2026). O ERP agenda e guarda o
 * resultado; o Connect Talk pega a lista na hora marcada e envia pelo número da API oficial da Meta, com o modelo de
 * utilidade aprovado (PDF + link), no ritmo que a Meta libera.
 *
 * - Agendamento por condomínio e competência (AAAA-MM), com dia e hora. Só um agendado ou enviando por vez.
 * - Quem recebe: o responsável financeiro e, sem ele, o proprietário da unidade, ativo e no período, que foi marcado no
 *   cadastro como "Recebe boleto pelo WhatsApp" (billing_by_whatsapp, opt-in da LGPD). Um destinatário por boleto.
 * - O quê: boletos registrados no banco, em aberto, da competência. A lista é montada quando o Talk pega (claim), não
 *   no agendamento: boleto pago antes da hora não sai. Boleto que já saiu num envio anterior da mesma competência
 *   (enviado, entregue ou lido) não sai de novo: agendar outra vez = reenviar só o que faltou.
 * - Cancelar só antes de o Talk pegar; depois, pausa e cancelamento ficam no Talk, que devolve o resultado.
 * - Resultado: o Talk devolve a situação de cada boleto (enviado, entregue, lido, falhou) e o fim do envio.
 */
final class BillingDispatches
{
    public const STATUSES = ['scheduled' => 'Agendado', 'sending' => 'Enviando', 'done' => 'Concluído', 'canceled' => 'Cancelado'];
    public const ITEM_STATUSES = ['queued' => 'Na fila', 'sent' => 'Enviado', 'delivered' => 'Entregue', 'read' => 'Lido', 'failed' => 'Falhou', 'skipped' => 'Não enviado'];
    /** Ordem das situações: o Talk só faz avançar (entregue não volta para enviado). */
    private const RANK = ['queued' => 0, 'skipped' => 1, 'sent' => 1, 'failed' => 2, 'delivered' => 3, 'read' => 4];
    public const REASONS = [
        'no_consent' => 'Ninguém da unidade autorizou o boleto pelo WhatsApp',
        'invalid_phone' => 'Telefone do cadastro inválido',
        'not_sent' => 'O envio terminou antes deste boleto',
    ];
    public const RELATIONSHIPS = ['financial', 'owner'];
    /** Quanto tempo antes de agora ainda aceita a hora (a tela manda o minuto atual) e até quando dá para agendar. */
    private const PAST_TOLERANCE = 600;
    private const MAX_DAYS_AHEAD = 90;
    /** O link do boleto vale até alguns dias depois do vencimento (e no mínimo o TTL da 2ª via). */
    private const LINK_DAYS_AFTER_DUE = 10;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /** Competência AAAA-MM válida ou null (regra pura). */
    public static function competence(mixed $value): ?string
    {
        return MonthlyBillingPreview::competence($value);
    }

    /** Dia e hora do formulário (AAAA-MM-DDTHH:MM ou com espaço) em AAAA-MM-DD HH:MM:00, ou null (regra pura). */
    public static function sendAt(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?$/', trim($value), $m)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $m[1] . ' ' . $m[2]);
        return $date !== false && $date->format('Y-m-d H:i') === $m[1] . ' ' . $m[2] ? $date->format('Y-m-d H:i:00') : null;
    }

    /** Telefone do cadastro no formato do WhatsApp (55 + DDD + número) ou null (regra pura). */
    public static function whatsappPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string)$phone) ?? '';
        if (strlen($digits) === 10 || strlen($digits) === 11) {
            $digits = '55' . $digits;
        }
        return preg_match('/^55[1-9]\d{9,10}$/', $digits) ? $digits : null;
    }

    /** Primeiro nome para o "Olá, {nome}" da mensagem (regra pura). */
    public static function firstName(string $name): string
    {
        $first = explode(' ', trim(preg_replace('/\s+/', ' ', $name) ?? ''))[0] ?? '';
        return mb_convert_case(mb_strtolower($first), MB_CASE_TITLE);
    }

    /** A situação nova vale? Só avança (regra pura). */
    public static function advances(string $from, string $to): bool
    {
        return isset(self::RANK[$from], self::RANK[$to]) && self::RANK[$to] > self::RANK[$from];
    }

    // ------------------------------------------------------------------ tela e API da equipe

    /**
     * Agenda o envio de um condomínio e competência.
     * @return array<string, mixed> o agendamento, como em one()
     * @throws TicketError 422 dados inválidos ou já existe um agendado/enviando; 404 fora do escopo
     */
    public function schedule(User $user, int $condominiumId, mixed $competence, mixed $sendAt, ?string $now = null): array
    {
        $this->assertCondominium($user, $condominiumId);
        $month = self::competence($competence);
        if ($month === null) {
            throw new TicketError('competence', 'Informe a competência (mês e ano).');
        }
        $when = self::sendAt($sendAt);
        if ($when === null) {
            throw new TicketError('send_at', 'Informe o dia e a hora do envio.');
        }
        $nowTs = strtotime($now ?? date('Y-m-d H:i:s'));
        if (strtotime($when) < $nowTs - self::PAST_TOLERANCE) {
            throw new TicketError('send_at', 'A hora do envio já passou.');
        }
        if (strtotime($when) > $nowTs + self::MAX_DAYS_AHEAD * 86400) {
            throw new TicketError('send_at', 'Agende com no máximo ' . self::MAX_DAYS_AHEAD . ' dias de antecedência.');
        }
        $busy = $this->pdo->prepare("SELECT id FROM erp_billing_dispatches WHERE condominium_id = ? AND competence = ? AND status IN ('scheduled','sending') LIMIT 1");
        $busy->execute([$condominiumId, $month]);
        if ($busy->fetchColumn()) {
            throw new TicketError('competence', 'Já existe um envio agendado ou em andamento para este mês. Cancele o agendado ou espere terminar.');
        }
        $this->pdo->prepare('INSERT INTO erp_billing_dispatches (condominium_id, competence, send_at, status, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$condominiumId, $month, $when, 'scheduled', (int)$user->id]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_billing_dispatches', $id, null, ['condominium_id' => $condominiumId, 'competence' => $month, 'send_at' => $when]);
        return $this->one($user, $id);
    }

    /** Cancela um agendamento que o Talk ainda não pegou. @throws TicketError 404/422 */
    public function cancel(User $user, int $id): array
    {
        $row = $this->row($user, $id);
        if ($row['status'] !== 'scheduled') {
            throw new TicketError('status', $row['status'] === 'sending'
                ? 'O Talk já começou este envio. Para parar, pause ou cancele no Talk (Envio em massa).'
                : 'Este envio já terminou ou foi cancelado.');
        }
        $stmt = $this->pdo->prepare("UPDATE erp_billing_dispatches SET status = 'canceled', canceled_by = ?, canceled_at = NOW() WHERE id = ? AND status = 'scheduled'");
        $stmt->execute([(int)$user->id, $id]);
        if ($stmt->rowCount() === 0) {
            throw new TicketError('status', 'O Talk acabou de pegar este envio. Para parar, pause ou cancele no Talk.');
        }
        Audit::record('update', 'erp_billing_dispatches', $id, ['status' => 'scheduled'], ['status' => 'canceled']);
        return $this->one($user, $id);
    }

    /** Envios do condomínio, mais novos primeiro, com a contagem por situação. @return list<array<string,mixed>> */
    public function list(User $user, int $condominiumId, int $limit = 24): array
    {
        $this->assertCondominium($user, $condominiumId);
        $stmt = $this->pdo->prepare('SELECT d.*, TRIM(CONCAT(COALESCE(u.first_name, \'\'), \' \', COALESCE(u.last_name, \'\'))) AS created_by_name
            FROM erp_billing_dispatches d LEFT JOIN users u ON u.id = d.created_by
            WHERE d.condominium_id = ? ORDER BY d.competence DESC, d.id DESC LIMIT ' . max(1, min(100, $limit)));
        $stmt->execute([$condominiumId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $counts = $this->counts(array_map(static fn (array $r): int => (int)$r['id'], $rows));
        return array_map(fn (array $r): array => $this->shape($r, $counts[(int)$r['id']] ?? []), $rows);
    }

    /** Um envio com os boletos (unidade, quem, telefone mascarado, situação). */
    public function one(User $user, int $id): array
    {
        $row = $this->row($user, $id);
        $stmt = $this->pdo->prepare("SELECT i.id, i.bank_charge_id, i.status, i.reason, i.phone, i.updated_at, r.name AS resident_name,
                un.label AS unit, b.due_on, b.amount_cents
            FROM erp_billing_dispatch_items i
            JOIN erp_bank_charges b ON b.id = i.bank_charge_id
            LEFT JOIN erp_units un ON un.id = i.unit_id
            LEFT JOIN erp_residents r ON r.id = i.resident_id
            WHERE i.dispatch_id = ? ORDER BY FIELD(i.status, 'failed', 'skipped', 'queued', 'sent', 'delivered', 'read'), unit, i.id");
        $stmt->execute([$id]);
        $items = array_map(static fn (array $i): array => [
            'id' => (int)$i['id'], 'bank_charge_id' => (int)$i['bank_charge_id'], 'unit' => (string)$i['unit'],
            'resident_name' => $i['resident_name'] !== null ? (string)$i['resident_name'] : null,
            'phone' => $i['phone'] !== null ? TalkHelpdesk::maskPhone((string)$i['phone']) : null,
            'due_on' => (string)$i['due_on'], 'amount_cents' => (int)$i['amount_cents'], 'status' => (string)$i['status'],
            'reason' => $i['reason'] !== null ? (self::REASONS[$i['reason']] ?? (string)$i['reason']) : null, 'updated_at' => (string)$i['updated_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
        return $this->shape($row, $this->counts([$id])[$id] ?? []) + ['items' => $items];
    }

    /**
     * Prévia de quem receberia agora (a lista de verdade sai na hora do envio): boletos em aberto da competência,
     * quantos têm alguém que autorizou e quais unidades ficam de fora.
     * @return array{competence:string, charges:int, ready:int, already_sent:int, without_consent:list<string>, invalid_phone:list<string>}
     */
    public function preview(User $user, int $condominiumId, mixed $competence): array
    {
        $this->assertCondominium($user, $condominiumId);
        $month = self::competence($competence);
        if ($month === null) {
            throw new TicketError('competence', 'Informe a competência (mês e ano).');
        }
        $out = ['competence' => $month, 'charges' => 0, 'ready' => 0, 'already_sent' => 0, 'without_consent' => [], 'invalid_phone' => []];
        foreach ($this->candidates($condominiumId, $month, null) as $c) {
            $out['charges']++;
            if ($c['already_sent']) {
                $out['already_sent']++;
            } elseif ($c['resident'] === null) {
                $out['without_consent'][] = $c['unit'];
            } elseif ($c['phone'] === null) {
                $out['invalid_phone'][] = $c['unit'];
            } else {
                $out['ready']++;
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ API do Talk

    /**
     * O Talk pega os envios: os agendados que chegaram na hora viram "enviando" e ganham a lista; volta todo envio
     * "enviando" do escopo do token com os boletos ainda na fila (o Talk ignora o que já importou).
     * @return list<array<string,mixed>>
     */
    public function claim(User $agent, ?int $tokenId, ?string $now = null): array
    {
        $allowed = $this->scope->allowedIds($agent);
        if ($allowed === []) {
            return [];
        }
        $now ??= date('Y-m-d H:i:s');
        $marks = implode(',', array_fill(0, count($allowed), '?'));
        $due = $this->pdo->prepare("SELECT id, condominium_id, competence FROM erp_billing_dispatches
            WHERE status = 'scheduled' AND send_at <= ? AND condominium_id IN ({$marks}) ORDER BY send_at, id LIMIT 20");
        $due->execute([$now, ...$allowed]);
        foreach ($due->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $this->pdo->beginTransaction();
            try {
                $take = $this->pdo->prepare("UPDATE erp_billing_dispatches SET status = 'sending', claimed_at = ? WHERE id = ? AND status = 'scheduled'");
                $take->execute([$now, (int)$d['id']]);
                if ($take->rowCount() === 1) {
                    $this->build((int)$d['id'], (int)$d['condominium_id'], (string)$d['competence']);
                }
                $this->pdo->commit();
            } catch (\Throwable $error) {
                $this->pdo->rollBack();
                throw $error;
            }
        }
        $sending = $this->pdo->prepare("SELECT d.id, d.condominium_id, d.competence, d.send_at, c.name AS condominium
            FROM erp_billing_dispatches d JOIN condominiums c ON c.id = d.condominium_id
            WHERE d.status = 'sending' AND d.condominium_id IN ({$marks}) ORDER BY d.send_at, d.id");
        $sending->execute($allowed);
        $out = [];
        foreach ($sending->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $out[] = ['id' => (int)$d['id'], 'condominium_id' => (int)$d['condominium_id'], 'condominium' => (string)$d['condominium'],
                'competence' => (string)$d['competence'], 'send_at' => (string)$d['send_at'], 'items' => $this->queued((int)$d['id'], (string)$d['condominium'], $tokenId, $now)];
        }
        Audit::record('read', 'erp_billing_dispatches', null, null, ['origin' => 'talk', 'action' => 'claim', 'dispatches' => array_column($out, 'id'),
            'items' => array_sum(array_map(static fn (array $d): int => count($d['items']), $out))]);
        return $out;
    }

    /**
     * O Talk devolve a situação dos boletos: [{id, status: sent|delivered|read|failed|skipped, reason?}] e, no fim,
     * finished = true (o que ficou na fila vira "não enviado").
     * @return array<string,mixed> o envio com a contagem nova
     * @throws TicketError 404 fora do escopo; 422 situação desconhecida
     */
    public function results(User $agent, int $id, mixed $items, bool $finished): array
    {
        $row = $this->row($agent, $id);
        if (!in_array($row['status'], ['sending', 'done'], true)) {
            throw new TicketError('status', 'Este envio não está com o Talk.', 404);
        }
        $items = is_array($items) ? array_slice(array_values($items), 0, 1000) : [];
        $current = $this->pdo->prepare('SELECT status FROM erp_billing_dispatch_items WHERE id = ? AND dispatch_id = ?');
        $update = $this->pdo->prepare('UPDATE erp_billing_dispatch_items SET status = ?, reason = ? WHERE id = ? AND dispatch_id = ?');
        $changed = 0;
        foreach ($items as $item) {
            $status = is_array($item) ? (string)($item['status'] ?? '') : '';
            if (!isset(self::ITEM_STATUSES[$status]) || $status === 'queued') {
                throw new TicketError('items', 'Situação desconhecida: use sent, delivered, read, failed ou skipped.');
            }
            $itemId = (int)($item['id'] ?? 0);
            $current->execute([$itemId, $id]);
            $from = $current->fetchColumn();
            if ($from === false || !self::advances((string)$from, $status)) {
                continue;
            }
            $reason = in_array($status, ['failed', 'skipped'], true) ? mb_substr(trim((string)($item['reason'] ?? '')), 0, 120) : '';
            $update->execute([$status, $reason !== '' ? $reason : null, $itemId, $id]);
            $changed++;
        }
        if ($finished && $row['status'] === 'sending') {
            $this->pdo->prepare("UPDATE erp_billing_dispatch_items SET status = 'skipped', reason = 'not_sent' WHERE dispatch_id = ? AND status = 'queued'")->execute([$id]);
            $this->pdo->prepare("UPDATE erp_billing_dispatches SET status = 'done', finished_at = NOW() WHERE id = ? AND status = 'sending'")->execute([$id]);
            Audit::record('update', 'erp_billing_dispatches', $id, ['status' => 'sending'], ['status' => 'done', 'origin' => 'talk']);
        }
        return ['changed' => $changed] + $this->shape($this->row($agent, $id), $this->counts([$id])[$id] ?? []);
    }

    /**
     * PDF de um boleto do envio, para o Talk anexar: o envio tem de estar "enviando", no escopo, o boleto ainda em
     * aberto e registrado, e o morador ainda ativo e com o WhatsApp autorizado. Qualquer dúvida = 404 sem motivo.
     * @throws TicketError 404; \DomainException banco sem PDF; \RuntimeException banco fora
     */
    public function pdf(User $agent, int $dispatchId, int $itemId, ?callable $download = null, ?callable $letter = null): string
    {
        $row = $this->row($agent, $dispatchId);
        $stmt = $this->pdo->prepare("SELECT i.bank_charge_id, e.unit_id FROM erp_billing_dispatch_items i
            JOIN erp_bank_charges b ON b.id = i.bank_charge_id AND b.status = 'registered' AND b.condominium_id = :c
            JOIN erp_entries e ON e.id = b.entry_id AND e.condominium_id = :c2 AND e.paid_on IS NULL AND e.status = 'active' AND e.deleted_at IS NULL
            JOIN erp_residents r ON r.id = i.resident_id AND r.status = 'active' AND r.deleted_at IS NULL AND r.billing_by_whatsapp = 1
            WHERE i.id = :i AND i.dispatch_id = :d AND i.status IN ('queued','sent','failed')");
        $stmt->execute(['c' => (int)$row['condominium_id'], 'c2' => (int)$row['condominium_id'], 'i' => $itemId, 'd' => $dispatchId]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row['status'] !== 'sending' || !is_array($item)) {
            throw new TicketError('item', 'Boleto não encontrado.', 404);
        }
        Audit::record('read', 'erp_bank_charges', (int)$item['bank_charge_id'], null, ['origin' => 'talk', 'action' => 'billing_dispatch_pdf', 'dispatch_id' => $dispatchId]);
        return (new TalkCharges($this->pdo))->file($agent, (int)$item['bank_charge_id'], (int)$row['condominium_id'], (int)$item['unit_id'], $download, $letter);
    }

    // ------------------------------------------------------------------ internos

    private function assertCondominium(User $user, int $condominiumId): void
    {
        if ($condominiumId <= 0 || !$this->scope->canAccess($user, $condominiumId)) {
            throw new TicketError('condominium_id', 'Condomínio não encontrado.', 404);
        }
    }

    /** @return array<string,mixed> */
    private function row(User $user, int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT d.*, c.name AS condominium, TRIM(CONCAT(COALESCE(u.first_name, \'\'), \' \', COALESCE(u.last_name, \'\'))) AS created_by_name
            FROM erp_billing_dispatches d JOIN condominiums c ON c.id = d.condominium_id LEFT JOIN users u ON u.id = d.created_by WHERE d.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new TicketError('id', 'Envio não encontrado.', 404);
        }
        return $row;
    }

    /** @param list<int> $ids @return array<int, array<string,int>> */
    private function counts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT dispatch_id, status, COUNT(*) AS n FROM erp_billing_dispatch_items WHERE dispatch_id IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY dispatch_id, status');
        $stmt->execute($ids);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int)$r['dispatch_id']][(string)$r['status']] = (int)$r['n'];
        }
        return $out;
    }

    /** @param array<string,int> $counts */
    private function shape(array $row, array $counts): array
    {
        $count = static fn (string ...$keys): int => array_sum(array_map(static fn (string $k): int => $counts[$k] ?? 0, $keys));
        return [
            'id' => (int)$row['id'], 'condominium_id' => (int)$row['condominium_id'], 'competence' => (string)$row['competence'],
            'send_at' => (string)$row['send_at'], 'status' => (string)$row['status'], 'status_label' => self::STATUSES[$row['status']] ?? (string)$row['status'],
            'created_by_name' => trim((string)($row['created_by_name'] ?? '')) ?: null, 'claimed_at' => $row['claimed_at'], 'finished_at' => $row['finished_at'],
            'canceled_at' => $row['canceled_at'],
            'totals' => ['items' => array_sum($counts), 'queued' => $count('queued'), 'sent' => $count('sent', 'delivered', 'read'),
                'delivered' => $count('delivered', 'read'), 'read' => $count('read'), 'failed' => $count('failed'), 'skipped' => $count('skipped')],
        ];
    }

    /** Monta a lista na hora em que o Talk pega (dentro da transação do claim). */
    private function build(int $dispatchId, int $condominiumId, string $competence): void
    {
        $notices = null;
        $insert = $this->pdo->prepare('INSERT INTO erp_billing_dispatch_items (dispatch_id, bank_charge_id, unit_id, resident_id, phone, status, reason) VALUES (?, ?, ?, ?, ?, ?, ?)');
        foreach ($this->candidates($condominiumId, $competence, $dispatchId) as $c) {
            if ($c['already_sent']) {
                continue;
            }
            [$status, $reason] = $c['resident'] === null ? ['skipped', 'no_consent'] : ($c['phone'] === null ? ['skipped', 'invalid_phone'] : ['queued', null]);
            $insert->execute([$dispatchId, $c['charge_id'], $c['unit_id'], $c['resident']['id'] ?? null, $c['phone'], $status, $reason]);
            // Aviso "Boleto disponível" no app do morador, com push (ADR 0825): para toda unidade da lista, com ou sem
            // WhatsApp. A chave é a do boleto, então o "Enviar aos moradores" do mesmo boleto não repete o aviso.
            try {
                $notices ??= new \Source\Services\Resident\ResidentBillingNotices($this->pdo);
                $notices->record($condominiumId, $c['unit_id'], 'ready', 'charge.ready:' . $c['charge_id'], ['due_on' => $c['due_on'], 'entry_id' => $c['entry_id']]);
            } catch (\Throwable $error) {
                \Source\Support\AppLogger::exception($error, 'resident_billing_notice', ['event_type' => 'resident_billing_notice_failed', 'charge_id' => $c['charge_id']]);
            }
        }
    }

    /**
     * Boletos em aberto da competência, com o destinatário de cada um (ou null).
     * @return list<array{charge_id:int, unit_id:int, unit:string, resident:?array, due_on:string, entry_id:int, phone:?string, already_sent:bool}>
     */
    private function candidates(int $condominiumId, string $competence, ?int $exceptDispatch): array
    {
        $charges = $this->pdo->prepare("SELECT b.id, b.due_on, e.id AS entry_id, e.unit_id, u.label AS unit,
                EXISTS (SELECT 1 FROM erp_billing_dispatch_items pi JOIN erp_billing_dispatches pd ON pd.id = pi.dispatch_id
                        WHERE pi.bank_charge_id = b.id AND pd.competence = e.competence AND pd.id <> :except AND pi.status IN ('sent','delivered','read')) AS already_sent
            FROM erp_bank_charges b
            JOIN erp_entries e ON e.id = b.entry_id
            JOIN erp_units u ON u.id = e.unit_id AND u.deleted_at IS NULL
            WHERE b.condominium_id = :c AND b.status = 'registered' AND e.condominium_id = :c2 AND e.competence = :m
              AND e.nature = 'receita' AND e.status = 'active' AND e.deleted_at IS NULL AND e.paid_on IS NULL
            ORDER BY unit, b.due_on, b.id");
        $charges->execute(['c' => $condominiumId, 'c2' => $condominiumId, 'm' => $competence, 'except' => $exceptDispatch ?? 0]);
        $rows = $charges->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }
        $units = array_values(array_unique(array_map(static fn (array $r): int => (int)$r['unit_id'], $rows)));
        $today = date('Y-m-d');
        $people = $this->pdo->prepare('SELECT id, unit_id, name, phone FROM erp_residents
            WHERE condominium_id = ? AND unit_id IN (' . implode(',', array_fill(0, count($units), '?')) . ")
              AND relationship IN ('financial','owner') AND billing_by_whatsapp = 1 AND status = 'active' AND deleted_at IS NULL
              AND (starts_on IS NULL OR starts_on <= ?) AND (ends_on IS NULL OR ends_on >= ?)
            ORDER BY FIELD(relationship, 'financial', 'owner'), id");
        $people->execute([$condominiumId, ...$units, $today, $today]);
        $byUnit = [];
        foreach ($people->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $byUnit[(int)$p['unit_id']] ??= $p;   // responsável financeiro primeiro, depois o proprietário
        }
        return array_map(static function (array $r) use ($byUnit): array {
            $resident = $byUnit[(int)$r['unit_id']] ?? null;
            return ['charge_id' => (int)$r['id'], 'unit_id' => (int)$r['unit_id'], 'unit' => (string)$r['unit'], 'resident' => $resident,
                'due_on' => (string)$r['due_on'], 'entry_id' => (int)$r['entry_id'],
                'phone' => $resident !== null ? self::whatsappPhone((string)$resident['phone']) : null, 'already_sent' => (bool)$r['already_sent']];
        }, $rows);
    }

    /** Boletos na fila de um envio, com o que o Talk precisa para a mensagem. @return list<array<string,mixed>> */
    private function queued(int $dispatchId, string $condominium, ?int $tokenId, string $now): array
    {
        $stmt = $this->pdo->prepare("SELECT i.id, i.bank_charge_id, i.resident_id, i.phone, r.name, b.due_on, b.amount_cents, b.digitable_line, b.pix_copy_paste,
                e.competence, u.label AS unit
            FROM erp_billing_dispatch_items i
            JOIN erp_bank_charges b ON b.id = i.bank_charge_id
            JOIN erp_entries e ON e.id = b.entry_id
            JOIN erp_residents r ON r.id = i.resident_id
            LEFT JOIN erp_units u ON u.id = i.unit_id
            WHERE i.dispatch_id = ? AND i.status = 'queued' ORDER BY i.id");
        $stmt->execute([$dispatchId]);
        $nowTs = strtotime($now);
        return array_map(static function (array $i) use ($condominium, $tokenId, $nowTs): array {
            $expires = max($nowTs + TalkChargeLink::TTL, strtotime((string)$i['due_on'] . ' 23:59:59') + self::LINK_DAYS_AFTER_DUE * 86400);
            $line = $i['digitable_line'] !== null && $i['digitable_line'] !== '' ? (string)$i['digitable_line'] : null;
            $token = $tokenId !== null && $line !== null ? TalkChargeLink::token((int)$i['bank_charge_id'], (int)$i['resident_id'], $tokenId, $expires) : null;
            return [
                'id' => (int)$i['id'], 'bank_charge_id' => (int)$i['bank_charge_id'], 'resident_id' => (int)$i['resident_id'],
                'name' => (string)$i['name'], 'first_name' => self::firstName((string)$i['name']), 'phone' => (string)$i['phone'],
                'condominium' => $condominium, 'unit' => (string)$i['unit'], 'competence' => (string)$i['competence'],
                'due_on' => (string)$i['due_on'], 'amount_cents' => (int)$i['amount_cents'], 'digitable_line' => $line,
                'pix_copy_paste' => $i['pix_copy_paste'] !== null && $i['pix_copy_paste'] !== '' ? (string)$i['pix_copy_paste'] : null,
                'pdf_available' => $line !== null,
                // link público assinado (ADR 0757), válido até alguns dias depois do vencimento; link_token = parte final
                // do botão "Ver boleto" do modelo da Meta (URL dinâmica .../boleto/{{1}})
                'link_token' => $token,
                'download_url' => $token !== null ? (function_exists('app_url') ? (string)app_url('/boleto/' . $token) : '/boleto/' . $token) : null,
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}

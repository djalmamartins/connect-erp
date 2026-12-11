<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Banking\BankCharges;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Talk\TalkHelpdesk;
use Source\Support\Audit;

/**
 * Envio dos boletos do mês aos moradores pelo Connect Talk (ADR 0801): e-mail e WhatsApp juntos, em ritmo lento.
 *
 * - A equipe aperta "Enviar aos moradores" na Prévia da cobrança (create): um envio por condomínio e competência, com
 *   uma linha por boleto registrado e em aberto que ainda não foi enviado.
 * - O Talk do Raspberry Pi (atrás da VPN, o ERP não o alcança) pede os próximos itens (claim) pela API
 *   /api/v1/talk/charge-dispatches/claim. O ERP só entrega no ritmo das Configurações (talk.dispatch_*: quantos por
 *   vez, de quanto em quanto tempo e em que horário), somando todos os condomínios: o número do WhatsApp nunca manda
 *   rápido demais. No mesmo momento grava o e-mail "boleto disponível" (charge.ready) na fila do ERP: os dois canais
 *   saem juntos para a mesma unidade.
 * - O Talk devolve a situação do WhatsApp (report): enviado, entregue, lido ou falhou. Sem retorno em LEASE_MINUTES,
 *   o item vira falha ("o Talk não confirmou"): nunca reenviamos sozinhos, para não mandar duas vezes.
 * - WhatsApp só para o responsável pelo pagamento com telefone marcado "É WhatsApp" e sem SAIR (whatsapp_opt_out).
 *   E-mail só para quem autorizou cobrança por e-mail (público 'billing' do NotificationDispatcher).
 * - Pausar, retomar, cancelar e reenviar um item. Tudo no escopo de condomínios do usuário e auditado.
 */
final class ChargeDispatches
{
    public const STATUSES = ['running' => 'Enviando', 'paused' => 'Pausado', 'cancelled' => 'Cancelado', 'finished' => 'Concluído'];
    public const EMAIL_LABELS = ['pending' => 'Na fila', 'queued' => 'Enviando', 'sent' => 'Enviado', 'failed' => 'Falhou',
        'skipped' => 'Sem e-mail', 'cancelled' => 'Não enviado'];
    public const WHATSAPP_LABELS = ['pending' => 'Na fila', 'claimed' => 'Enviando', 'sent' => 'Enviado', 'delivered' => 'Entregue',
        'read' => 'Lido', 'failed' => 'Falhou', 'skipped' => 'Sem WhatsApp', 'cancelled' => 'Não enviado'];
    /** Ordem do WhatsApp: a situação só anda para a frente (um "entregue" atrasado não volta um "lido"). */
    private const WHATSAPP_ORDER = ['pending' => 0, 'claimed' => 1, 'failed' => 2, 'sent' => 3, 'delivered' => 4, 'read' => 5];
    /** Minutos que o Talk tem para dizer se o WhatsApp saiu. */
    public const LEASE_MINUTES = 15;
    /** Teto de itens por pedido do Talk, qualquer que seja a configuração. */
    public const MAX_CLAIM = 10;
    /** Responsável pelo pagamento, pela ordem, conforme a unidade (erp_units.billing_responsible). */
    public const PAYERS = ['inquilino' => ['tenant', 'financial'], 'default' => ['financial', 'owner']];

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    // ---------------------------------------------------------------- regras puras

    /** Ritmo (regra pura) a partir das Configurações, sempre dentro dos limites. @return array{batch:int, every_seconds:int, from_hour:int, to_hour:int} */
    public static function pace(array $settings): array
    {
        $int = static fn (string $key, int $default, int $min, int $max): int => max($min, min($max, (int)($settings[$key] ?? $default)));
        $from = $int('from_hour', 8, 0, 23);
        $to = $int('to_hour', 20, 1, 24);
        return ['batch' => $int('batch', 2, 1, self::MAX_CLAIM), 'every_seconds' => $int('every_seconds', 60, 30, 900),
            'from_hour' => $from, 'to_hour' => $to > $from ? $to : min(24, $from + 1)];
    }

    /** Está no horário de envio? (regra pura; das from_hour às to_hour, sem incluir to_hour) */
    public static function withinHours(int $hour, array $pace): bool
    {
        return $hour >= $pace['from_hour'] && $hour < $pace['to_hour'];
    }

    /**
     * Quantos itens entregar agora e em quantos segundos pedir de novo (regra pura).
     * @return array{0:int, 1:int} [quantidade, segundos até o próximo pedido]
     */
    public static function budget(DateTimeImmutable $now, ?DateTimeImmutable $lastClaim, array $pace, int $asked): array
    {
        $hour = (int)$now->format('G');
        if (!self::withinHours($hour, $pace)) {
            $next = $hour < $pace['from_hour'] ? $now->setTime($pace['from_hour'], 0) : $now->modify('+1 day')->setTime($pace['from_hour'], 0);
            return [0, max(60, $next->getTimestamp() - $now->getTimestamp())];
        }
        if ($lastClaim !== null) {
            $since = $now->getTimestamp() - $lastClaim->getTimestamp();
            if ($since >= 0 && $since < $pace['every_seconds']) {
                return [0, $pace['every_seconds'] - $since];
            }
        }
        return [max(0, min($asked > 0 ? $asked : $pace['batch'], $pace['batch'], self::MAX_CLAIM)), $pace['every_seconds']];
    }

    /** Nova situação do WhatsApp, ou null se o aviso chegou fora de ordem (regra pura). */
    public static function nextWhatsapp(string $current, string $reported): ?string
    {
        if (!in_array($reported, ['sent', 'delivered', 'read', 'failed'], true) || !isset(self::WHATSAPP_ORDER[$current])) {
            return null;
        }
        if ($reported === 'failed') {
            return in_array($current, ['claimed', 'pending'], true) ? 'failed' : null;   // falha depois de enviado não desfaz o envio
        }
        return self::WHATSAPP_ORDER[$reported] > self::WHATSAPP_ORDER[$current] ? $reported : null;
    }

    /**
     * Quem recebe pelo WhatsApp (regra pura): o primeiro responsável pelo pagamento, pela ordem de PAYERS, com telefone
     * marcado "É WhatsApp", válido e sem SAIR. @param list<array{id:int|string, name:string, relationship:string, phone:?string,
     * phone_whatsapp:int|string, whatsapp_opt_out:int|string}> $residents @return ?array{resident_id:int, name:string, phone:string}
     */
    public static function payer(string $billingResponsible, array $residents): ?array
    {
        foreach (self::PAYERS[$billingResponsible] ?? self::PAYERS['default'] as $relationship) {
            foreach ($residents as $r) {
                if ((string)$r['relationship'] !== $relationship || (int)$r['phone_whatsapp'] !== 1 || (int)$r['whatsapp_opt_out'] === 1) {
                    continue;
                }
                $number = WhatsappLink::number(isset($r['phone']) ? (string)$r['phone'] : null);
                if ($number !== null) {
                    return ['resident_id' => (int)$r['id'], 'name' => (string)$r['name'], 'phone' => $number];
                }
            }
        }
        return null;
    }

    /** Texto do WhatsApp (regra pura). O PDF vai anexado pelo Talk. */
    public static function message(array $c): string
    {
        $first = trim((string)strtok(trim((string)($c['name'] ?? '')), ' '));
        $lines = ['Olá' . ($first !== '' ? ', ' . $first : '') . '! O boleto do condomínio ' . $c['condominium'] . ', unidade ' . $c['unit']
            . ', de ' . substr((string)$c['competence'], 5, 2) . '/' . substr((string)$c['competence'], 0, 4) . ' já está disponível.', '',
            'Valor: R$ ' . number_format(((int)$c['amount_cents']) / 100, 2, ',', '.'),
            'Vencimento: ' . date('d/m/Y', (int)strtotime((string)$c['due_on']))];
        if (($c['pix_copy_paste'] ?? '') !== '' && $c['pix_copy_paste'] !== null) {
            array_push($lines, '', 'Pix copia e cola:', (string)$c['pix_copy_paste']);
        }
        if (($c['digitable_line'] ?? '') !== '' && $c['digitable_line'] !== null) {
            array_push($lines, '', 'Linha digitável:', (string)$c['digitable_line']);
        }
        if (($c['portal_url'] ?? '') !== '') {
            array_push($lines, '', 'Ver no aplicativo: ' . $c['portal_url']);
        }
        array_push($lines, '', 'Se já pagou, desconsidere. Para não receber mais a cobrança por aqui, responda SAIR.');
        return implode("\n", $lines);
    }

    public static function competence(mixed $value): string
    {
        $text = is_string($value) ? trim($value) : '';
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $text) === 1 ? $text : throw new InvalidArgumentException('Competência inválida (AAAA-MM).');
    }

    /** Ritmo em vigor, das Configurações (talk.dispatch_*). */
    public function currentPace(): array
    {
        $v = fn (string $key): int => (int)ErpSettings::value($this->pdo, null, 'talk.dispatch_' . $key);
        return self::pace(['batch' => $v('batch'), 'every_seconds' => $v('every_seconds'), 'from_hour' => $v('from_hour'), 'to_hour' => $v('to_hour')]);
    }

    // ---------------------------------------------------------------- equipe

    /** O que dá para enviar na competência e os envios já feitos. */
    public function overview(User $user, int $condominiumId, string $competence): array
    {
        $competence = self::competence($competence);
        $this->assertCondo($user, $condominiumId);
        $charges = $this->eligible($condominiumId, $competence);
        $withEmail = 0;
        $withWhatsapp = 0;
        $none = 0;
        foreach ($charges as $c) {
            $email = $this->hasBillingEmail($condominiumId, (int)$c['unit_id']);
            $wa = $this->payerOf($condominiumId, (int)$c['unit_id']) !== null;
            $withEmail += $email ? 1 : 0;
            $withWhatsapp += $wa ? 1 : 0;
            $none += !$email && !$wa ? 1 : 0;
        }
        $stmt = $this->pdo->prepare('SELECT d.*, u.first_name AS creator FROM erp_charge_dispatches d LEFT JOIN users u ON u.id = d.created_by
            WHERE d.condominium_id = :c AND d.competence = :m ORDER BY d.id DESC LIMIT 20');
        $stmt->execute(['c' => $condominiumId, 'm' => $competence]);
        return ['competence' => $competence, 'condominium_id' => $condominiumId, 'pace' => $this->currentPace(),
            'eligible' => ['charges' => count($charges), 'with_email' => $withEmail, 'with_whatsapp' => $withWhatsapp, 'without_contact' => $none],
            'dispatches' => array_map(fn (array $d): array => $this->presentDispatch($d), $stmt->fetchAll(PDO::FETCH_ASSOC))];
    }

    /** Cria o envio dos boletos ainda não enviados da competência. */
    public function create(User $user, int $condominiumId, string $competence): array
    {
        $competence = self::competence($competence);
        $this->assertCondo($user, $condominiumId);
        $this->pdo->beginTransaction();
        try {
            $open = $this->pdo->prepare("SELECT id FROM erp_charge_dispatches WHERE condominium_id = :c AND competence = :m AND status IN ('running', 'paused') LIMIT 1 FOR UPDATE");
            $open->execute(['c' => $condominiumId, 'm' => $competence]);
            if ($open->fetchColumn() !== false) {
                throw new DomainException('Já existe um envio desta competência em andamento. Retome ou cancele o envio antes de começar outro.');
            }
            $charges = $this->eligible($condominiumId, $competence);
            if ($charges === []) {
                throw new InvalidArgumentException('Nenhum boleto registrado e em aberto desta competência que ainda não foi enviado.');
            }
            $this->pdo->prepare('INSERT INTO erp_charge_dispatches (condominium_id, competence, items_count, created_by) VALUES (:c, :m, :n, :u)')
                ->execute(['c' => $condominiumId, 'm' => $competence, 'n' => count($charges), 'u' => (int)$user->id]);
            $id = (int)$this->pdo->lastInsertId();
            $item = $this->pdo->prepare('INSERT INTO erp_charge_dispatch_items (dispatch_id, condominium_id, unit_id, bank_charge_id) VALUES (:d, :c, :u, :b)');
            foreach ($charges as $c) {
                $item->execute(['d' => $id, 'c' => $condominiumId, 'u' => (int)$c['unit_id'], 'b' => (int)$c['id']]);
            }
            Audit::record('create', 'erp_charge_dispatches', $id, null, ['condominium_id' => $condominiumId, 'competence' => $competence, 'items' => count($charges)]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        return $this->show($user, $id);
    }

    public function show(User $user, int $id): array
    {
        $dispatch = $this->dispatch($user, $id);
        $this->expireLeases();
        $stmt = $this->pdo->prepare("SELECT i.*, u.label AS unit_label, r.name AS resident_name, b.amount_cents, b.due_on, b.status AS charge_status,
                o.status AS outbox_status, o.recipients_count, o.last_error AS outbox_error
            FROM erp_charge_dispatch_items i
            JOIN erp_units u ON u.id = i.unit_id
            JOIN erp_bank_charges b ON b.id = i.bank_charge_id
            LEFT JOIN erp_residents r ON r.id = i.resident_id
            LEFT JOIN erp_notification_outbox o ON o.id = i.email_outbox_id
            WHERE i.dispatch_id = :d ORDER BY u.label, i.id");
        $stmt->execute(['d' => $id]);
        $items = array_map(static function (array $r): array {
            $email = self::emailStatus((string)$r['email_status'], $r['outbox_status'] !== null ? (string)$r['outbox_status'] : null, (int)($r['recipients_count'] ?? 0));
            $first = trim((string)strtok(trim((string)($r['resident_name'] ?? '')), ' '));
            return ['id' => (int)$r['id'], 'unit_id' => (int)$r['unit_id'], 'unit_label' => (string)$r['unit_label'], 'bank_charge_id' => (int)$r['bank_charge_id'],
                'amount_cents' => (int)$r['amount_cents'], 'due_on' => (string)$r['due_on'], 'status' => (string)$r['status'],
                'email_status' => $email, 'email_label' => self::EMAIL_LABELS[$email] ?? $email,
                'email_note' => $email === 'cancelled' && $r['outbox_error'] !== null ? (string)$r['outbox_error'] : null,
                'whatsapp_status' => (string)$r['whatsapp_status'], 'whatsapp_label' => self::WHATSAPP_LABELS[$r['whatsapp_status']] ?? (string)$r['whatsapp_status'],
                'whatsapp_to' => $first !== '' ? $first : null, 'skip_reason' => $r['skip_reason'], 'last_error' => $r['last_error'],
                'sent_at' => $r['sent_at'], 'can_retry' => in_array($r['status'], ['done', 'cancelled'], true) && $r['charge_status'] === 'registered'];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        return $this->presentDispatch($dispatch) + ['items' => $items];
    }

    /** Situação do e-mail para a tela (regra pura): a da fila do ERP quando o e-mail já foi gravado. */
    public static function emailStatus(string $item, ?string $outbox, int $recipients): string
    {
        if ($item !== 'queued' || $outbox === null) {
            return $item;
        }
        return match ($outbox) { 'sent' => $recipients > 0 ? 'sent' : 'skipped', 'failed' => 'failed', 'cancelled' => 'cancelled', default => 'queued' };
    }

    public function pause(User $user, int $id): array
    {
        return $this->transition($user, $id, ['running'], 'paused');
    }

    public function resume(User $user, int $id): array
    {
        return $this->transition($user, $id, ['paused'], 'running');
    }

    /** Cancela o que ainda não saiu; o que já foi enviado fica como está. */
    public function cancel(User $user, int $id): array
    {
        $result = $this->transition($user, $id, ['running', 'paused'], 'cancelled');
        $this->pdo->prepare("UPDATE erp_charge_dispatch_items SET status = 'cancelled', email_status = 'cancelled', whatsapp_status = 'cancelled'
            WHERE dispatch_id = :d AND status = 'queued'")->execute(['d' => $id]);
        return $this->show($user, $id) + ['previous' => $result['status']];
    }

    /** Põe o item de volta na fila (os dois canais). O envio concluído volta a "Enviando". */
    public function retry(User $user, int $itemId): array
    {
        $item = $this->item($user, $itemId);
        if (!in_array($item['status'], ['done', 'cancelled'], true)) {
            throw new DomainException('Este boleto ainda está na fila de envio.');
        }
        if ($item['charge_status'] !== 'registered' || $item['paid_on'] !== null) {
            throw new DomainException('Só dá para reenviar boleto registrado e em aberto.');
        }
        if ($item['dispatch_status'] === 'cancelled') {
            throw new DomainException('O envio foi cancelado. Comece um envio novo.');
        }
        $this->pdo->prepare("UPDATE erp_charge_dispatch_items SET status = 'queued', email_status = 'pending', whatsapp_status = 'pending',
            whatsapp_provider_id = NULL, skip_reason = NULL, last_error = NULL WHERE id = :i")->execute(['i' => $itemId]);
        if ($item['dispatch_status'] === 'finished') {
            $this->pdo->prepare("UPDATE erp_charge_dispatches SET status = 'running', finished_at = NULL WHERE id = :d")->execute(['d' => (int)$item['dispatch_id']]);
        }
        Audit::record('update', 'erp_charge_dispatch_items', $itemId, ['status' => $item['status']], ['status' => 'queued', 'action' => 'retry']);
        return $this->show($user, (int)$item['dispatch_id']);
    }

    // ---------------------------------------------------------------- Talk

    /**
     * Próximos itens para o Talk enviar, no ritmo das Configurações. Grava o e-mail de cada um na fila do ERP.
     * @return array{data:list<array>, meta:array{pace:array, claimed:int, retry_after:int}}
     */
    public function claim(User $agent, int $asked, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $pace = $this->currentPace();
        $allowed = $this->scope->allowedIds($agent);
        $this->expireLeases($now);
        if ($allowed === []) {
            return ['data' => [], 'meta' => ['pace' => $pace, 'claimed' => 0, 'retry_after' => $pace['every_seconds']]];
        }
        $out = [];
        $this->pdo->beginTransaction();
        try {
            // Trava a linha do ritmo: dois pedidos ao mesmo tempo não passam do limite.
            $last = $this->pdo->query("SELECT MAX(claimed_at) FROM erp_charge_dispatch_items FOR UPDATE")->fetchColumn();
            [$take, $retryAfter] = self::budget($now, $last ? new DateTimeImmutable((string)$last) : null, $pace, $asked);
            if ($take > 0) {
                $marks = implode(',', array_fill(0, count($allowed), '?'));
                $stmt = $this->pdo->prepare("SELECT i.id FROM erp_charge_dispatch_items i JOIN erp_charge_dispatches d ON d.id = i.dispatch_id
                    WHERE d.status = 'running' AND i.status = 'queued' AND i.condominium_id IN ({$marks}) ORDER BY d.id, i.id LIMIT {$take} FOR UPDATE");
                $stmt->execute($allowed);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $itemId) {
                    $sent = $this->claimOne((int)$itemId, $now);
                    if ($sent !== null) {
                        $out[] = $sent;
                    }
                }
            }
            $this->finishDone();
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        return ['data' => $out, 'meta' => ['pace' => $pace, 'claimed' => count($out), 'retry_after' => $retryAfter]];
    }

    /** Situação do WhatsApp devolvida pelo Talk: {status: sent|delivered|read|failed, provider_id?, error?}. */
    public function report(User $agent, int $itemId, array $body): array
    {
        $item = $this->item($agent, $itemId);
        $reported = is_string($body['status'] ?? null) ? $body['status'] : '';
        if (!in_array($reported, ['sent', 'delivered', 'read', 'failed'], true)) {
            throw new InvalidArgumentException('status deve ser sent, delivered, read ou failed.');
        }
        $next = self::nextWhatsapp((string)$item['whatsapp_status'], $reported);
        if ($next === null) {
            return ['id' => $itemId, 'whatsapp_status' => (string)$item['whatsapp_status'], 'changed' => false];
        }
        $provider = is_string($body['provider_id'] ?? null) ? mb_substr(trim($body['provider_id']), 0, 120) : null;
        $error = $next === 'failed' ? mb_substr(trim(is_string($body['error'] ?? null) ? $body['error'] : 'O Talk não conseguiu enviar.'), 0, 255) : null;
        $this->pdo->prepare("UPDATE erp_charge_dispatch_items SET whatsapp_status = :s, whatsapp_provider_id = COALESCE(:p, whatsapp_provider_id),
                last_error = :e, sent_at = IF(:s2 IN ('sent','delivered','read'), COALESCE(sent_at, NOW()), sent_at),
                status = IF(status = 'claimed', 'done', status) WHERE id = :i")
            ->execute(['s' => $next, 'p' => $provider !== '' ? $provider : null, 'e' => $error, 's2' => $next, 'i' => $itemId]);
        $this->finishDone();
        Audit::record('update', 'erp_charge_dispatch_items', $itemId, ['whatsapp_status' => $item['whatsapp_status']], ['whatsapp_status' => $next, 'origin' => 'talk']);
        return ['id' => $itemId, 'whatsapp_status' => $next, 'changed' => true];
    }

    /** O morador respondeu SAIR: sem cobrança pelo WhatsApp neste telefone, no escopo do token. */
    public function optOut(User $agent, string $phone): array
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (strlen($digits) < 10 || strlen($digits) > 13) {
            throw new InvalidArgumentException('Informe o telefone com DDD.');
        }
        $allowed = $this->scope->allowedIds($agent);
        $count = 0;
        if ($allowed !== []) {
            $marks = implode(',', array_fill(0, count($allowed), '?'));
            $stmt = $this->pdo->prepare("SELECT id, phone FROM erp_residents WHERE condominium_id IN ({$marks}) AND deleted_at IS NULL AND whatsapp_opt_out = 0
                AND phone IS NOT NULL AND phone LIKE ?");
            $stmt->execute([...$allowed, '%' . substr($digits, -4)]);
            $update = $this->pdo->prepare('UPDATE erp_residents SET whatsapp_opt_out = 1 WHERE id = :id');
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (TalkHelpdesk::samePhone((string)$r['phone'], $digits)) {
                    $update->execute(['id' => (int)$r['id']]);
                    $count++;
                }
            }
        }
        Audit::record('update', 'erp_residents', null, null, ['origin' => 'talk', 'action' => 'whatsapp_opt_out', 'phone' => TalkHelpdesk::maskPhone($digits), 'residents' => $count]);
        return ['opted_out' => $count];
    }

    /** PDF do boleto do item, para o Talk anexar no WhatsApp. */
    public function pdf(User $agent, int $itemId): string
    {
        $item = $this->item($agent, $itemId);
        return (new BankCharges($this->pdo))->pdf($agent, (int)$item['bank_charge_id']);
    }

    // ---------------------------------------------------------------- internos

    /** Um item: confere o boleto, grava o e-mail e escolhe o WhatsApp. Devolve o que o Talk envia, ou null (só e-mail ou cancelado). */
    private function claimOne(int $itemId, DateTimeImmutable $now): ?array
    {
        $stmt = $this->pdo->prepare("SELECT i.*, d.competence, b.status AS charge_status, b.amount_cents, b.due_on, b.digitable_line, b.pix_copy_paste,
                e.paid_on, e.id AS entry_id, e.description, u.label AS unit_label, u.billing_responsible, c.name AS condominium_name
            FROM erp_charge_dispatch_items i
            JOIN erp_charge_dispatches d ON d.id = i.dispatch_id
            JOIN erp_bank_charges b ON b.id = i.bank_charge_id
            JOIN erp_entries e ON e.id = b.entry_id
            JOIN erp_units u ON u.id = i.unit_id
            JOIN condominiums c ON c.id = i.condominium_id
            WHERE i.id = :i");
        $stmt->execute(['i' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $at = $now->format('Y-m-d H:i:s');
        if (!is_array($row) || $row['charge_status'] !== 'registered' || $row['paid_on'] !== null || $row['status'] !== 'queued') {
            $this->pdo->prepare("UPDATE erp_charge_dispatch_items SET status = 'cancelled', email_status = 'cancelled', whatsapp_status = 'cancelled',
                skip_reason = 'Boleto pago ou cancelado antes do envio', claimed_at = :at WHERE id = :i")->execute(['at' => $at, 'i' => $itemId]);
            return null;
        }
        $attempt = (int)$row['attempts'] + 1;
        // E-mail "boleto disponível" na fila do ERP (ADR 0801, 7º e-mail do morador); quem recebe é decidido no envio (público billing).
        $payload = ['unit_id' => (int)$row['unit_id'], 'unit_label' => (string)$row['unit_label'], 'items' => 1, 'amount_cents' => (int)$row['amount_cents'],
            'due_on' => (string)$row['due_on'], 'description' => (string)$row['description'], 'competence' => (string)$row['competence'],
            'digitable_line' => (string)($row['digitable_line'] ?? ''), 'dispatch_item_id' => $itemId];
        $outbox = new NotificationOutbox($this->pdo);
        $key = 'charge.ready:' . $row['bank_charge_id'] . ':' . $itemId . ':' . $attempt;
        $outbox->record('charge.ready', $key, (int)$row['condominium_id'], 'erp_bank_charges', (int)$row['bank_charge_id'], $payload, null);
        // Aviso "Boleto disponível" no app do morador, com push no celular (ADR 0825). Falha aqui não para o envio.
        try {
            (new \Source\Services\Resident\ResidentBillingNotices($this->pdo))->record((int)$row['condominium_id'], (int)$row['unit_id'], 'ready',
                'charge.ready:' . $row['bank_charge_id'], ['due_on' => (string)$row['due_on'], 'entry_id' => (int)$row['entry_id']]);
        } catch (\Throwable $error) {
            \Source\Support\AppLogger::exception($error, 'resident_billing_notice', ['event_type' => 'resident_billing_notice_failed', 'item_id' => $itemId]);
        }
        $outboxId = $this->pdo->prepare('SELECT id FROM erp_notification_outbox WHERE event_key = :k');
        $outboxId->execute(['k' => $key]);
        $payer = $this->payerOf((int)$row['condominium_id'], (int)$row['unit_id'], (string)$row['billing_responsible']);
        $this->pdo->prepare("UPDATE erp_charge_dispatch_items SET status = :st, email_status = 'queued', email_outbox_id = :o, whatsapp_status = :w,
                resident_id = :r, skip_reason = :sk, attempts = :a, claimed_at = :at WHERE id = :i")
            ->execute(['st' => $payer !== null ? 'claimed' : 'done', 'o' => ($outboxId->fetchColumn() ?: null), 'w' => $payer !== null ? 'claimed' : 'skipped',
                'r' => $payer['resident_id'] ?? null, 'sk' => $payer === null ? 'Ninguém responsável pelo pagamento com WhatsApp marcado' : null,
                'a' => min(255, $attempt), 'at' => $at, 'i' => $itemId]);
        if ($payer === null) {
            return null;
        }
        $base = function_exists('app_url') ? rtrim((string)app_url('/boletos'), '/') : '/boletos';
        $charge = ['id' => (int)$row['bank_charge_id'], 'condominium' => (string)$row['condominium_name'], 'unit' => (string)$row['unit_label'],
            'competence' => (string)$row['competence'], 'due_on' => (string)$row['due_on'], 'amount_cents' => (int)$row['amount_cents'],
            'digitable_line' => $row['digitable_line'] !== null && $row['digitable_line'] !== '' ? (string)$row['digitable_line'] : null,
            'pix_copy_paste' => $row['pix_copy_paste'] !== null && $row['pix_copy_paste'] !== '' ? (string)$row['pix_copy_paste'] : null,
            'portal_url' => $base . '/' . (int)$row['entry_id']];
        return ['item_id' => $itemId, 'dispatch_id' => (int)$row['dispatch_id'], 'attempt' => $attempt,
            'whatsapp' => ['phone' => $payer['phone'], 'name' => trim((string)strtok($payer['name'], ' '))],
            'charge' => $charge, 'message' => self::message($charge + ['name' => $payer['name']]),
            'pdf_path' => '/talk/charge-dispatches/items/' . $itemId . '/pdf'];
    }

    /** Item sem retorno do Talk depois de LEASE_MINUTES vira falha (nunca reenviamos sozinhos). */
    private function expireLeases(?DateTimeImmutable $now = null): void
    {
        $limit = ($now ?? new DateTimeImmutable())->modify('-' . self::LEASE_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $this->pdo->prepare("UPDATE erp_charge_dispatch_items SET status = 'done', whatsapp_status = 'failed',
            last_error = 'O Talk não confirmou o envio do WhatsApp. Confira no Talk antes de reenviar.'
            WHERE status = 'claimed' AND whatsapp_status = 'claimed' AND claimed_at < :l")->execute(['l' => $limit]);
        $this->finishDone();
    }

    /** Envio sem nada na fila nem esperando o Talk = concluído. */
    private function finishDone(): void
    {
        $this->pdo->exec("UPDATE erp_charge_dispatches d SET d.status = 'finished', d.finished_at = NOW()
            WHERE d.status = 'running' AND NOT EXISTS (SELECT 1 FROM erp_charge_dispatch_items i WHERE i.dispatch_id = d.id AND i.status IN ('queued', 'claimed'))");
    }

    /** Boletos registrados e em aberto da competência, de unidades, que não estão em outro envio (fora os cancelados). */
    private function eligible(int $condominiumId, string $competence): array
    {
        $stmt = $this->pdo->prepare("SELECT b.id, e.unit_id FROM erp_bank_charges b
            JOIN erp_entries e ON e.id = b.entry_id
            WHERE b.condominium_id = :c AND b.status = 'registered' AND e.condominium_id = :c2 AND e.competence = :m
              AND e.unit_id IS NOT NULL AND e.nature = 'receita' AND e.status = 'active' AND e.deleted_at IS NULL AND e.paid_on IS NULL
              AND NOT EXISTS (SELECT 1 FROM erp_charge_dispatch_items i WHERE i.bank_charge_id = b.id AND i.status IN ('queued', 'claimed', 'done'))
            ORDER BY e.unit_id, b.id");
        $stmt->execute(['c' => $condominiumId, 'c2' => $condominiumId, 'm' => $competence]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function hasBillingEmail(int $condominiumId, int $unitId): bool
    {
        $stmt = $this->pdo->prepare("SELECT email FROM erp_residents WHERE unit_id = :u AND condominium_id = :c AND deleted_at IS NULL
            AND status = 'active' AND billing_by_email = 1 AND email IS NOT NULL AND email <> ''");
        $stmt->execute(['u' => $unitId, 'c' => $condominiumId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $email) {
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return true;
            }
        }
        return false;
    }

    private function payerOf(int $condominiumId, int $unitId, ?string $billingResponsible = null): ?array
    {
        if ($billingResponsible === null) {
            $unit = $this->pdo->prepare('SELECT billing_responsible FROM erp_units WHERE id = :u');
            $unit->execute(['u' => $unitId]);
            $billingResponsible = (string)($unit->fetchColumn() ?: 'nao_definido');
        }
        $today = date('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT id, name, relationship, phone, phone_whatsapp, whatsapp_opt_out FROM erp_residents
            WHERE unit_id = :u AND condominium_id = :c AND deleted_at IS NULL AND status = 'active'
              AND (starts_on IS NULL OR starts_on <= :t) AND (ends_on IS NULL OR ends_on >= :t2) ORDER BY id");
        $stmt->execute(['u' => $unitId, 'c' => $condominiumId, 't' => $today, 't2' => $today]);
        return self::payer($billingResponsible, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private function transition(User $user, int $id, array $from, string $to): array
    {
        $dispatch = $this->dispatch($user, $id);
        if (!in_array($dispatch['status'], $from, true)) {
            throw new DomainException('O envio está ' . mb_strtolower(self::STATUSES[$dispatch['status']] ?? $dispatch['status']) . '.');
        }
        $this->pdo->prepare('UPDATE erp_charge_dispatches SET status = :s, finished_at = IF(:s2 = \'cancelled\', NOW(), finished_at) WHERE id = :id')
            ->execute(['s' => $to, 's2' => $to, 'id' => $id]);
        Audit::record('update', 'erp_charge_dispatches', $id, ['status' => $dispatch['status']], ['status' => $to]);
        return $this->show($user, $id);
    }

    private function dispatch(User $user, int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT d.*, u.first_name AS creator FROM erp_charge_dispatches d LEFT JOIN users u ON u.id = d.created_by WHERE d.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $row;
    }

    private function item(User $user, int $itemId): array
    {
        $stmt = $this->pdo->prepare('SELECT i.*, d.status AS dispatch_status, b.status AS charge_status, e.paid_on FROM erp_charge_dispatch_items i
            JOIN erp_charge_dispatches d ON d.id = i.dispatch_id JOIN erp_bank_charges b ON b.id = i.bank_charge_id JOIN erp_entries e ON e.id = b.entry_id
            WHERE i.id = :i');
        $stmt->execute(['i' => $itemId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $row;
    }

    private function assertCondo(User $user, int $condominiumId): void
    {
        if ($condominiumId <= 0 || !$this->scope->canAccess($user, $condominiumId)) {
            throw new RegistryNotFound();
        }
    }

    private function presentDispatch(array $d): array
    {
        $counts = $this->pdo->prepare("SELECT COUNT(*) AS total, SUM(status = 'queued') AS queued, SUM(status IN ('claimed','done')) AS processed,
                SUM(whatsapp_status IN ('sent','delivered','read')) AS whatsapp_sent, SUM(whatsapp_status = 'failed') AS whatsapp_failed,
                SUM(whatsapp_status = 'skipped') AS whatsapp_skipped, SUM(email_status = 'queued') AS email_queued, SUM(status = 'cancelled') AS cancelled
            FROM erp_charge_dispatch_items WHERE dispatch_id = :d");
        $counts->execute(['d' => (int)$d['id']]);
        $c = array_map('intval', $counts->fetch(PDO::FETCH_ASSOC) ?: []);
        return ['id' => (int)$d['id'], 'condominium_id' => (int)$d['condominium_id'], 'competence' => (string)$d['competence'],
            'status' => (string)$d['status'], 'status_label' => self::STATUSES[$d['status']] ?? (string)$d['status'],
            'created_at' => (string)$d['created_at'], 'created_by' => $d['creator'] !== null ? (string)$d['creator'] : null,
            'finished_at' => $d['finished_at'], 'counts' => $c];
    }
}

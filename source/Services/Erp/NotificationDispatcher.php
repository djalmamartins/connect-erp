<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\AppLogger;
use Source\Support\Audit;
use Source\Support\Email;
use Source\Support\MailTemplate;

/**
 * Fila de envio das notificações do ERP (ADR 0055). Consome a outbox (ADR 0054).
 *
 * Modo de entrega (regra de segurança):
 *  - log (padrão): só registra no log; nada sai.
 *  - sandbox: enfileira na mail_queue, sempre para a caixa de teste ERP_MAIL_SANDBOX_TO (mailpit ou
 *    equivalente do container send). Sem essa caixa no ambiente, cai para log.
 *  - production: só com APP_ENV=production E ERP_MAIL_DELIVERY=production no ambiente; então
 *    enfileira para o morador. A mail_queue é enviada pelo Email::sendQueue existente.
 * Fora de produção, nenhum e-mail sai para morador, qualquer que seja a configuração.
 *
 * Cada evento: modelo de container/send, destinatários pelo tipo do evento, trilha por destinatário
 * (e-mail em hash e mascarado), retentativas com espera crescente e no máximo MAX_ATTEMPTS.
 */
final class NotificationDispatcher
{
    public const MAX_ATTEMPTS = 5;
    /** Prazo da posse de um aviso em 'processing'; vencido, outro processo pode retomá-lo (ADR 0108). */
    public const LEASE_MINUTES = 15;

    /**
     * Aviso por tipo de evento (ADR 0055 e 0056): modelo de container/send, assunto e público.
     * 'unit' = pessoas ativas da unidade com e-mail; 'billing' = só quem autorizou receber cobrança
     * por e-mail no cadastro (billing_by_email, o opt-in), responsável financeiro e proprietário primeiro.
     */
    public const NOTICES = [
        'waitlist.called' => ['template' => 'waitlist-called', 'subject' => 'Sua vez na lista de espera', 'audience' => 'unit'],
        'invoice.issued' => ['template' => 'invoice-issued', 'subject' => 'Nova cobrança do condomínio', 'audience' => 'billing'],
        'bank_charge.issued' => ['template' => 'bank-charge-issued', 'subject' => 'Seu boleto do condomínio', 'audience' => 'billing'],
        'agreement.created' => ['template' => 'agreement-created', 'subject' => 'Seu acordo e as parcelas', 'audience' => 'billing'],
        'agreement.breached' => ['template' => 'agreement-breached', 'subject' => 'Acordo encerrado por falta de pagamento', 'audience' => 'billing'],
        'reservation.approved' => ['template' => 'reservation-approved', 'subject' => 'Reserva aprovada', 'audience' => 'unit'],
        // Comunicação (ADR 0059). 'notices' = pessoas ativas da unidade com e-mail que não recusaram comunicado
        // (notices_opt_out). O assunto e o texto do comunicado vêm de erp_announcements.
        'announcement.published' => ['template' => 'announcement', 'subject' => 'Comunicado do condomínio', 'audience' => 'notices'],
        // Comunicado marcado "Também enviar por e-mail" (ADR 0736): os mesmos destinatários, filtrados pelos grupos do
        // comunicado, e com o link de descadastro de cada pessoa no rodapé.
        'announcement.email' => ['template' => 'announcement', 'subject' => 'Comunicado do condomínio', 'audience' => 'notices'],
        'collection.reminder' => ['template' => 'collection-reminder', 'subject' => 'Aviso de débitos em aberto', 'audience' => 'billing'],
        // Convite de morador (ADR 0090): só o morador convidado; o link leva o token emitido na hora do envio.
        'resident.invitation' => ['template' => 'resident-invitation', 'subject' => 'Convite para o portal do condomínio', 'audience' => 'resident'],
        // Prestação de contas (ADR 0301): o link do mês ou do ano, para as pessoas da unidade que aceitam comunicado.
        'accountability.published' => ['template' => 'accountability-link', 'subject' => 'Prestação de contas do condomínio', 'audience' => 'notices'],
        // Boleto no dia do vencimento e atraso com 10, 15, 30, 45 e 60 dias (ADR 0601, ResidentChargeNotices).
        'charge.due_today' => ['template' => 'charge-due-today', 'subject' => 'Seu boleto do condomínio vence hoje', 'audience' => 'billing'],
        'charge.overdue' => ['template' => 'charge-overdue', 'subject' => 'Boleto do condomínio em atraso', 'audience' => 'billing'],
        // Nota fiscal da taxa (ADR 0764): só para quem pagou (o tomador da nota), uma vez por nota.
        'nfse.issued' => ['template' => 'nfse-issued', 'subject' => 'Nota fiscal da taxa do condomínio', 'audience' => 'resident'],
        // ADR 0801: boleto do mês disponível, gravado quando o Talk pega a unidade no envio "Enviar aos moradores" (soma ao "vence hoje").
        'charge.ready' => ['template' => 'charge-ready', 'subject' => 'Seu boleto do condomínio já está disponível', 'audience' => 'billing'],
    ];

    private PDO $pdo;
    private CondominiumScope $scope;
    private string $mode;
    private ?string $sandboxTo;
    /** @var callable(string, string, string, string): ?int enfileira (assunto, corpo, e-mail, nome) e devolve o id da mail_queue */
    private $enqueue;

    public function __construct(?PDO $pdo = null, ?string $appEnv = null, ?string $configured = null, ?string $sandboxTo = null, ?callable $enqueue = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = new CondominiumScope($this->pdo);
        if ($appEnv === null && $configured === null && $sandboxTo === null) {
            // Processo real: .env + Studio › Configurações › Modo de teste (ADR 0728).
            $state = \Source\Support\TestMode::mail();
            $this->sandboxTo = $state['box'];
            $this->mode = $state['mode'];
        } else {
            $this->sandboxTo = $sandboxTo ?? (getenv('ERP_MAIL_SANDBOX_TO') ?: null);
            $this->mode = self::deliveryMode($appEnv ?? (defined('CONF_APP_ENV') ? (string)CONF_APP_ENV : 'development'),
                $configured ?? (getenv('ERP_MAIL_DELIVERY') ?: 'log'), $this->sandboxTo);
        }
        $this->enqueue = $enqueue ?? fn (string $subject, string $body, string $email, string $name): ?int => $this->queueMail($subject, $body, $email, $name);
    }

    /** Modo efetivo (regra pura): production só em produção e com configuração explícita; sandbox exige a caixa de teste. */
    public static function deliveryMode(string $appEnv, string $configured, ?string $sandboxTo): string
    {
        $configured = strtolower(trim($configured));
        if ($configured === 'production' && $appEnv === 'production') {
            return 'production';
        }
        if (($configured === 'sandbox' || $configured === 'production') && $sandboxTo !== null && filter_var($sandboxTo, FILTER_VALIDATE_EMAIL)) {
            return 'sandbox';
        }
        return 'log';
    }

    /** Espera antes da próxima tentativa (regra pura): 1, 5, 15, 60 e 240 minutos. */
    public static function backoffMinutes(int $attempts): int
    {
        return [1, 5, 15, 60, 240][max(0, min($attempts - 1, 4))];
    }

    /** E-mail mascarado para a trilha (regra pura): "ana@exemplo.com" → "a**@exemplo.com". */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($local, 0, 1) . str_repeat('*', max(1, min(6, mb_strlen($local) - 1))) . '@' . $domain;
    }

    public function mode(): string
    {
        return $this->mode;
    }

    /** @return array{mode:string, processed:int, sent:int, failed:int, retry:int, cancelled:int} */
    public function dispatch(int $limit = 50): array
    {
        $summary = ['mode' => $this->mode, 'processed' => 0, 'sent' => 0, 'failed' => 0, 'retry' => 0, 'cancelled' => 0];
        // Pendentes vencidos e também os presos em 'processing' cujo prazo de posse venceu (ADR 0108):
        // um processo que caiu no meio do envio não deixa o aviso parado para sempre.
        $ids = $this->pdo->query("SELECT id FROM erp_notification_outbox WHERE status IN ('pending', 'processing') AND available_at <= NOW()
            ORDER BY available_at, id LIMIT " . max(1, min($limit, 500)))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            // Posse com prazo: available_at passa a ser o fim da posse enquanto o aviso está em 'processing'.
            $claim = $this->pdo->prepare("UPDATE erp_notification_outbox SET status = 'processing', attempts = attempts + 1,
                available_at = DATE_ADD(NOW(), INTERVAL " . self::LEASE_MINUTES . " MINUTE)
                WHERE id = :id AND status IN ('pending', 'processing') AND available_at <= NOW()");
            $claim->execute(['id' => $id]);
            if ($claim->rowCount() === 0) {
                continue;   // outro processo pegou
            }
            $summary['processed']++;
            $summary[$this->deliver((int)$id)]++;
        }
        return $summary;
    }

    /** Reenvia um aviso que falhou ou foi cancelado (ação explícita, auditada). */
    public function retry(User $user, int $outboxId): array
    {
        $row = $this->row($user, $outboxId);
        if (!in_array($row['status'], ['failed', 'cancelled'], true)) {
            throw new DomainException('Só aviso com falha ou cancelado pode ser reenviado.');
        }
        $update = $this->pdo->prepare("UPDATE erp_notification_outbox SET status = 'pending', attempts = 0, available_at = NOW(), last_error = NULL
            WHERE id = :id AND status IN ('failed', 'cancelled')");
        $update->execute(['id' => $outboxId]);
        if ($update->rowCount() === 0) {
            throw new DomainException('O aviso mudou de situação enquanto o reenvio era pedido.');   // ADR 0108
        }
        Audit::record('update', 'erp_notification_outbox', $outboxId, ['status' => $row['status']], ['status' => 'pending']);
        return $this->find($user, $outboxId);
    }

    /** @return array{data:list<array>, total:int} */
    public function list(User $user, ?int $condominiumId = null, array $filters = []): array
    {
        $ids = array_map('intval', $this->scope->allowedIds($user));
        if ($condominiumId !== null) {
            $ids = in_array($condominiumId, $ids, true) ? [$condominiumId] : [];
        }
        if ($ids === []) {
            return ['data' => [], 'total' => 0];
        }
        $where = 'condominium_id IN (' . implode(',', $ids) . ')';
        $params = [];
        if (in_array($filters['status'] ?? null, ['pending', 'processing', 'sent', 'failed', 'cancelled'], true)) {
            $where .= ' AND status = :s';
            $params['s'] = $filters['status'];
        }
        $stmt = $this->pdo->prepare("SELECT * FROM erp_notification_outbox WHERE {$where} ORDER BY id DESC LIMIT 200");
        $stmt->execute($params);
        $rows = array_map(fn (array $r): array => $this->present($r), $stmt->fetchAll(PDO::FETCH_ASSOC));
        return ['data' => $rows, 'total' => count($rows)];
    }

    public function find(User $user, int $outboxId): array
    {
        $out = $this->present($this->row($user, $outboxId));
        $stmt = $this->pdo->prepare('SELECT delivery_mode, recipient_masked, sent_to, mail_queue_id, created_at FROM erp_notification_deliveries WHERE outbox_id = :id ORDER BY id');
        $stmt->execute(['id' => $outboxId]);
        $out['deliveries'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $out;
    }

    private function deliver(int $id): string
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_notification_outbox WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $event = $stmt->fetch(PDO::FETCH_ASSOC);
        $payload = json_decode((string)$event['payload_json'], true) ?: [];
        // Retomado depois de um processo cair: além do limite de tentativas, encerra como falha (ADR 0108).
        if ((int)$event['attempts'] > self::MAX_ATTEMPTS) {
            return $this->finish($id, 'failed', 0, 'Envio interrompido repetidas vezes; reenvie manualmente.');
        }
        try {
            // Só os e-mails permitidos ao morador saem (ADR 0601); um aviso antigo de outro tipo é cancelado.
            if (!ResidentEmailPolicy::allows((string)$event['event_type'])) {
                return $this->finish($id, 'cancelled', 0, ResidentEmailPolicy::DISABLED_REASON);
            }
            $notice = self::NOTICES[$event['event_type']] ?? null;
            if ($notice === null) {
                return $this->finish($id, 'cancelled', 0, 'Tipo de aviso sem modelo de e-mail.');
            }
            $template = $notice['template'];
            $context = $this->context($event, $payload);
            if (($context['cancelled'] ?? false) === true) {
                return $this->finish($id, 'cancelled', 0, (string)($context['cancel_reason'] ?? 'Comunicado cancelado.'));
            }
            $recipients = $this->recipients($event, $payload, $notice['audience']);
            if ($recipients === []) {
                return $this->finish($id, 'cancelled', 0, match ($notice['audience']) {
                    'billing' => 'Ninguém da unidade autorizou receber cobrança por e-mail.',
                    'notices' => 'Ninguém da unidade com e-mail aceita comunicados.',
                    'resident' => 'O morador convidado não está ativo ou não tem e-mail.',
                    default => 'Nenhum destinatário com e-mail cadastrado.',
                });
            }
            $mail = new MailTemplate();
            $count = 0;
            $done = $this->pdo->prepare('SELECT 1 FROM erp_notification_deliveries WHERE outbox_id = :o AND recipient_hash = :h');
            foreach ($recipients as $recipient) {
                $done->execute(['o' => $id, 'h' => hash('sha256', strtolower($recipient['email']))]);
                if ($done->fetchColumn()) {
                    $count++;   // já entregue numa tentativa anterior: não repete
                    continue;
                }
                $vars = $context;
                if ($notice['audience'] === 'notices' && !empty($recipient['resident_id'])) {
                    $vars['unsubscribe_url'] = NoticeUnsubscribe::url((int)$recipient['resident_id']);
                    $vars['unsubscribe_label'] = 'Não quero mais receber comunicados por e-mail';
                }
                if ($event['event_type'] === ResidentInvitations::EVENT) {
                    // Token novo só para quem ainda não recebeu: o link enviado antes continua valendo (ADR 0090).
                    $token = (new ResidentInvitations($this->pdo))->issueToken((int)($payload['invitation_id'] ?? 0));
                    if ($token === null) {
                        return $this->finish($id, 'cancelled', $count, 'Convite vencido, revogado ou já aceito.');
                    }
                    // Token depois do "#": o navegador não o envia ao servidor, e ele não vai para o log de acesso (ADR 0112).
                    $vars['invitation_link'] = url('/convite') . '#' . $token;
                }
                $body = $mail->render($template, $vars + ['first_name' => strtok($recipient['name'], ' ') ?: $recipient['name']]);
                // Assunto numa linha só, mesmo para dado antigo (ADR 0065).
                $subject = trim((string)preg_replace('/[\r\n\x{2028}\x{2029}]+/u', ' ', (string)($context['subject'] ?? $notice['subject'])));
                $sentTo = null;
                $queueId = null;
                if ($this->mode === 'log') {
                    AppLogger::log('info', 'Aviso do ERP registrado em modo log (nada enviado)', ['event_type' => 'erp_notification_logged',
                        'outbox_id' => $id, 'recipient_hash' => hash('sha256', strtolower($recipient['email']))], 'mail');
                } else {
                    $sentTo = $this->mode === 'sandbox' ? (string)$this->sandboxTo : $recipient['email'];
                    $queueId = ($this->enqueue)($this->mode === 'sandbox' ? "[TESTE] {$subject}" : $subject, $body, $sentTo, $recipient['name']);
                    if ($queueId === null) {
                        throw new \RuntimeException('Não foi possível enfileirar o e-mail.');
                    }
                }
                $this->pdo->prepare('INSERT IGNORE INTO erp_notification_deliveries (outbox_id, delivery_mode, recipient_hash, recipient_masked, sent_to, mail_queue_id)
                    VALUES (:o, :m, :h, :mask, :to, :q)')->execute(['o' => $id, 'm' => $this->mode, 'h' => hash('sha256', strtolower($recipient['email'])),
                    'mask' => self::mask($recipient['email']), 'to' => $sentTo, 'q' => $queueId]);
                $count++;
            }
            return $this->finish($id, 'sent', $count, null);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'mail', ['event_type' => 'erp_notification_failed', 'outbox_id' => $id]);
            $attempts = (int)$event['attempts'];
            if ($attempts >= self::MAX_ATTEMPTS) {
                return $this->finish($id, 'failed', 0, mb_substr($error->getMessage(), 0, 255));
            }
            $this->pdo->prepare("UPDATE erp_notification_outbox SET status = 'pending', last_error = :e, available_at = DATE_ADD(NOW(), INTERVAL :m MINUTE) WHERE id = :id")
                ->execute(['e' => mb_substr($error->getMessage(), 0, 255), 'm' => self::backoffMinutes($attempts), 'id' => $id]);
            return 'retry';
        }
    }

    private function finish(int $id, string $status, int $count, ?string $error): string
    {
        $this->pdo->prepare('UPDATE erp_notification_outbox SET status = :s, delivery_mode = :m, recipients_count = :c, last_error = :e, processed_at = NOW() WHERE id = :id')
            ->execute(['s' => $status, 'm' => $status === 'sent' ? $this->mode : null, 'c' => $count, 'e' => $error, 'id' => $id]);
        Audit::record('update', 'erp_notification_outbox', $id, ['status' => 'processing'], ['status' => $status, 'delivery_mode' => $this->mode, 'recipients' => $count]);
        return $status;
    }

    /** @return list<array{email:string, name:string}> */
    private function recipients(array $event, array $payload, string $audience): array
    {
        if ($audience === 'resident') {
            if (empty($payload['resident_id'])) {
                return [];
            }
            $stmt = $this->pdo->prepare("SELECT name, email FROM erp_residents WHERE id = :r AND condominium_id = :c AND deleted_at IS NULL
                AND status = 'active' AND email IS NOT NULL AND email <> ''");
            $stmt->execute(['r' => (int)$payload['resident_id'], 'c' => (int)$event['condominium_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return is_array($row) && filter_var($row['email'], FILTER_VALIDATE_EMAIL) ? [['email' => (string)$row['email'], 'name' => (string)$row['name']]] : [];
        }
        if (empty($payload['unit_id'])) {
            return [];
        }
        $sql = $audience === 'billing'
            ? "SELECT name, email FROM erp_residents WHERE unit_id = :u AND condominium_id = :c AND deleted_at IS NULL
                AND status = 'active' AND billing_by_email = 1 AND email IS NOT NULL AND email <> ''
                ORDER BY relationship = 'financial' DESC, relationship = 'owner' DESC, id LIMIT 5"
            : "SELECT id, name, email, relationship FROM erp_residents WHERE unit_id = :u AND condominium_id = :c AND deleted_at IS NULL
                AND status = 'active' AND email IS NOT NULL AND email <> ''" . ($audience === 'notices' ? ' AND notices_opt_out = 0' : '')
                . " ORDER BY relationship = 'owner' DESC, id LIMIT 5";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['u' => (int)$payload['unit_id'], 'c' => (int)$event['condominium_id']]);
        $groups = $audience === 'notices' && isset($payload['announcement_id']) ? $this->announcementGroups((int)$payload['announcement_id']) : null;
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (!filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            // Comunicado para alguns grupos (ADR 0735): o e-mail segue a mesma regra do app.
            if ($groups !== null && !Announcements::visibleTo($groups, (string)($row['relationship'] ?? ''), $this->isBoard((int)$event['condominium_id'], (int)$row['id']))) {
                continue;
            }
            $out[strtolower((string)$row['email'])] = ['email' => (string)$row['email'], 'name' => (string)$row['name'],
                'resident_id' => isset($row['id']) ? (int)$row['id'] : null];
        }
        return array_values($out);
    }

    private function announcementGroups(int $announcementId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT audience_groups FROM erp_announcements WHERE id = ?');
        $stmt->execute([$announcementId]);
        $groups = $stmt->fetchColumn();
        return is_string($groups) && $groups !== '' ? $groups : null;
    }

    private function isBoard(int $condominiumId, int $residentId): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM erp_board_members WHERE condominium_id = ? AND resident_id = ? AND status = 'active' AND deleted_at IS NULL
            AND (term_ends_on IS NULL OR term_ends_on >= CURDATE()) LIMIT 1");
        $stmt->execute([$condominiumId, $residentId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Variáveis do modelo a partir do payload (regra pura): "x_cents" vira "x" em reais
     * ("R$ 1.234,56"), data AAAA-MM-DD vira DD/MM/AAAA, competência AAAA-MM vira MM/AAAA; o resto
     * vai como texto. Ids (unit_id, ..._id) não entram no modelo.
     */
    public static function formatPayload(array $payload): array
    {
        $out = [];
        foreach ($payload as $key => $value) {
            if (!is_string($key) || $key === 'id' || str_ends_with($key, '_id')) {
                continue;
            }
            if (str_ends_with($key, '_cents') && is_numeric($value)) {
                $out[substr($key, 0, -6)] = 'R$ ' . number_format(((int)$value) / 100, 2, ',', '.');
                continue;
            }
            $text = (string)($value ?? '');
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m)) {
                $text = "{$m[3]}/{$m[2]}/{$m[1]}";
            } elseif ($key === 'competence' && preg_match('/^(\d{4})-(\d{2})$/', $text, $m)) {
                $text = "{$m[2]}/{$m[1]}";
            }
            $out[$key] = $text;
        }
        return $out;
    }

    private function context(array $event, array $payload): array
    {
        $condo = $this->pdo->prepare('SELECT name FROM condominiums WHERE id = :id');
        $condo->execute(['id' => (int)$event['condominium_id']]);
        $context = self::formatPayload($payload) + ['condominium' => (string)($condo->fetchColumn() ?: 'condomínio')];
        if (isset($payload['common_area_id'])) {
            $area = $this->pdo->prepare('SELECT name FROM erp_common_areas WHERE id = :id AND condominium_id = :c');
            $area->execute(['id' => (int)$payload['common_area_id'], 'c' => (int)$event['condominium_id']]);
            $context['area'] = (string)($area->fetchColumn() ?: 'área comum');
        }
        // Comunicado e aviso de cobrança (ADR 0059): assunto e texto da origem; cancelado não sai.
        if (isset($payload['announcement_id'])) {
            $stmt = $this->pdo->prepare('SELECT subject, body, status FROM erp_announcements WHERE id = :id AND condominium_id = :c');
            $stmt->execute(['id' => (int)$payload['announcement_id'], 'c' => (int)$event['condominium_id']]);
            $announcement = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($announcement) || $announcement['status'] !== 'active') {
                return $context + ['cancelled' => true];
            }
            $context['subject'] = (string)$announcement['subject'];
            $context['body'] = (string)($announcement['body'] ?? '');
            $context['app_link'] = app_url('/comunicados');
        }
        // Boleto no vencimento e em atraso (ADR 0601): o botão leva aos boletos do app do morador.
        if (str_starts_with((string)$event['event_type'], 'charge.')) {
            $context['app_link'] = app_url('/boletos');
        }
        // Prestação de contas (ADR 0301): o endereço vem do link na hora do envio; revogado não sai.
        if (isset($payload['accountability_link_id'])) {
            $stmt = $this->pdo->prepare('SELECT kind, competence, token, status FROM erp_accountability_links WHERE id = :id AND condominium_id = :c');
            $stmt->execute(['id' => (int)$payload['accountability_link_id'], 'c' => (int)$event['condominium_id']]);
            $link = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($link) || $link['status'] !== 'active') {
                return $context + ['cancelled' => true, 'cancel_reason' => 'Link da prestação de contas revogado.'];
            }
            $period = $link['kind'] === 'annual' ? 'de ' . $link['competence'] : 'de ' . CashBookDocument::monthLabel((string)$link['competence']);
            $context['period_label'] = $period;
            $context['annual'] = $link['kind'] === 'annual' ? '1' : '';
            $context['accountability_link'] = AccountabilityLinks::url((string)$link['token']);
            $context['subject'] = ($link['kind'] === 'annual' ? 'Livro anual da prestação de contas ' : 'Prestação de contas ') . $period . ' · ' . $context['condominium'];
        }
        return $context;
    }

    private function queueMail(string $subject, string $body, string $email, string $name): ?int
    {
        $mail = (new Email())->bootstrap($subject, $body, $email, $name);
        if (!$mail->queue()) {
            return null;
        }
        return (int)Connect::getInstance()->lastInsertId() ?: null;
    }

    private function row(User $user, int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_notification_outbox WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $row;
    }

    private function present(array $row): array
    {
        return [
            'id' => (int)$row['id'], 'condominium_id' => (int)$row['condominium_id'], 'event_type' => (string)$row['event_type'],
            'status' => (string)$row['status'], 'delivery_mode' => $row['delivery_mode'] ?? null, 'recipients_count' => (int)($row['recipients_count'] ?? 0),
            'attempts' => (int)$row['attempts'], 'available_at' => $row['available_at'], 'processed_at' => $row['processed_at'],
            'last_error' => $row['last_error'], 'created_at' => $row['created_at'],
        ];
    }
}

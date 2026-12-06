<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\Audit;

/**
 * Comunicação pela outbox (ADR 0059). Nada é enviado aqui: cada unidade vira um evento na outbox
 * (ADR 0054), e a fila do ADR 0055 entrega, só em log ou caixa de teste fora de produção.
 *
 * - announce() (AP-111): comunicado geral para todas as unidades ativas ou as escolhidas. Recebem as
 *   pessoas ativas com e-mail que não recusaram comunicado (notices_opt_out).
 * - collection() (AP-137): aviso de cobrança para as unidades com conta vencida em aberto
 *   (Agreements::delinquency), só para quem autorizou a cobrança por e-mail (billing_by_email). Unidade
 *   avisada nos últimos COLLECTION_COOLDOWN_DAYS dias fica de fora (sem aviso repetido).
 * - send_at (AP-138): agora ou agendado, até MAX_SCHEDULE_DAYS dias; vira o available_at dos eventos.
 *   cancel() cancela o que ainda não saiu.
 * - addresses() (AP-139): quem recebe o quê em cada unidade, com o e-mail mascarado.
 *
 * Escopo por condomínio (ADR-002); tudo auditado.
 */
final class Announcements
{
    public const MAX_SCHEDULE_DAYS = 60;
    public const COLLECTION_COOLDOWN_DAYS = 7;
    /** ADR 0601: o aviso de cobrança manual por e-mail foi desligado. */
    public const COLLECTION_DISABLED = 'O aviso de cobrança manual por e-mail foi desligado. O morador recebe sozinho o aviso de atraso com 10, 15, 30, 45 e 60 dias.';
    /** ADR 0601: comunicado não vai mais por e-mail ao morador; fica no app. */
    public const EMAIL_OFF_NOTICE = 'Comunicado não vai mais por e-mail ao morador: fica no app e no portal.';
    public const MAX_BODY = 5000;
    /** Teto de unidades escolhidas num lote (comunicado e aviso de cobrança). */
    public const MAX_UNITS = 2000;
    /** Teto de comunicados e avisos criados por condomínio em 24 horas (ADR 0065). */
    public const MAX_PER_DAY = 20;
    /** Grupos que podem ver o comunicado (ADR 0735). Vazio = todos. "board" = síndico, subsíndico e conselho ativos. */
    public const GROUPS = ['owner' => 'Proprietário', 'tenant' => 'Inquilino', 'resident' => 'Morador', 'financial' => 'Responsável financeiro',
        'board' => 'Síndico e conselho'];
    /** Condomínios num lote "Enviar para vários condomínios" (ADR 0735). */
    public const MAX_CONDOMINIUMS = 50;
    /** "Fica no app até": no máximo dois anos à frente (ADR 0735). */
    public const MAX_VISIBLE_DAYS = 730;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * Data do envio (regra pura): vazio = agora; "AAAA-MM-DD HH:MM" ou "AAAA-MM-DDTHH:MM" entre agora
     * (1 minuto de folga) e MAX_SCHEDULE_DAYS dias.
     */
    public static function sendAt(mixed $value, ?\DateTimeImmutable $now = null): string
    {
        $now ??= new \DateTimeImmutable();
        if ($value === null || $value === '') {
            return $now->format('Y-m-d H:i:s');
        }
        $text = is_string($value) ? str_replace('T', ' ', trim($value)) : '';
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', substr($text, 0, 16));
        if ($date === false || $date->format('Y-m-d H:i') !== substr($text, 0, 16)) {
            throw new InvalidArgumentException('Data de envio inválida (AAAA-MM-DD HH:MM).');
        }
        if ($date < $now->modify('-1 minute')) {
            throw new InvalidArgumentException('A data de envio não pode estar no passado.');
        }
        if ($date > $now->modify('+' . self::MAX_SCHEDULE_DAYS . ' days')) {
            throw new InvalidArgumentException(sprintf('Agende com até %d dias de antecedência.', self::MAX_SCHEDULE_DAYS));
        }
        return $date->format('Y-m-d H:i:s');
    }

    /** Texto limpo (regra pura): espaços normalizados por linha, sem caracteres de controle. */
    public static function text(mixed $value, int $min, int $max, string $what): string
    {
        $text = is_string($value) ? (string)preg_replace('/[^\P{C}\n]+/u', '', str_replace("\r\n", "\n", $value)) : '';
        $text = trim((string)preg_replace('/[ \t]+/u', ' ', $text));
        if (mb_strlen($text) < $min || mb_strlen($text) > $max) {
            throw new InvalidArgumentException("Informe {$what} ({$min} a {$max} caracteres).");
        }
        return $text;
    }

    /**
     * Texto do Moves Editor, barra "basic" (ADR 0610): HTML limpo pela lista curta; o tamanho vale para o texto
     * visível e o HTML tem de caber na coluna TEXT. Texto sem marcação segue a regra de text().
     */
    public static function richText(mixed $value, int $min, int $max, string $what): string
    {
        if (!is_string($value) || !\Source\Support\RichText::looksLikeHtml($value)) {
            return self::text($value, $min, $max, $what);
        }
        $html = \Source\Support\RichText::store($value);
        $length = mb_strlen(\Source\Support\RichText::plain($html));
        if ($length < $min || $length > $max || strlen($html) > 60000) {
            throw new InvalidArgumentException("Informe {$what} ({$min} a {$max} caracteres).");
        }
        return $html;
    }

    /** Linha única (regra pura): como text(), mas quebras de linha viram espaço. Para assunto e motivo (ADR 0065). */
    public static function line(mixed $value, int $min, int $max, string $what): string
    {
        return self::text(is_string($value) ? (string)preg_replace('/[\r\n\x{2028}\x{2029}]+/u', ' ', $value) : $value, $min, $max, $what);
    }

    /**
     * Unidades escolhidas (regra pura): null quando não informadas; senão ids positivos, sem repetição,
     * de 1 a MAX_UNITS (ADR 0065).
     *
     * @return ?list<int>
     */
    public static function unitIds(mixed $raw): ?array
    {
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw) || count($raw) > self::MAX_UNITS) {
            throw new InvalidArgumentException(sprintf('Escolha de 1 a %d unidades.', self::MAX_UNITS));
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new InvalidArgumentException('Unidade escolhida inválida.');
            }
            $ids[(int)$id] = (int)$id;
        }
        if ($ids === []) {
            throw new InvalidArgumentException(sprintf('Escolha de 1 a %d unidades.', self::MAX_UNITS));
        }
        return array_values($ids);
    }

    /**
     * Grupos escolhidos (regra pura, ADR 0735): null quando nenhum (todos veem) ou todos marcados; senão os códigos
     * de GROUPS, sem repetição, na ordem de GROUPS, separados por vírgula.
     */
    public static function groups(mixed $raw): ?string
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return null;
        }
        $list = is_string($raw) ? explode(',', $raw) : $raw;
        if (!is_array($list)) {
            throw new InvalidArgumentException('Grupos inválidos.');
        }
        $picked = [];
        foreach ($list as $value) {
            $value = is_string($value) ? trim($value) : '';
            if (!isset(self::GROUPS[$value])) {
                throw new InvalidArgumentException('Grupo inválido. Use: ' . implode(', ', self::GROUPS) . '.');
            }
            $picked[$value] = true;
        }
        $ordered = array_values(array_filter(array_keys(self::GROUPS), static fn (string $g): bool => isset($picked[$g])));
        return count($ordered) === count(self::GROUPS) ? null : implode(',', $ordered);
    }

    /** Rótulos dos grupos gravados (regra pura); [] = todos. @return list<string> */
    public static function groupLabels(?string $groups): array
    {
        return $groups === null || $groups === '' ? [] : array_values(array_map(static fn (string $g): string => self::GROUPS[$g] ?? $g, explode(',', $groups)));
    }

    /**
     * A pessoa vê o comunicado? (regra pura, ADR 0735). Sem grupo, todos veem; com grupo, vale o vínculo com a
     * unidade (relationship) ou ser do síndico e conselho ativo do condomínio.
     */
    public static function visibleTo(?string $groups, string $relationship, bool $board): bool
    {
        if ($groups === null || $groups === '') {
            return true;
        }
        $list = explode(',', $groups);
        return in_array($relationship, $list, true) || ($board && in_array('board', $list, true));
    }

    /** "Fica no app até" (regra pura, ADR 0735): vazio = null (fica); data AAAA-MM-DD de hoje até MAX_VISIBLE_DAYS. */
    public static function visibleUntil(mixed $value, ?\DateTimeImmutable $today = null): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $today = ($today ?? new \DateTimeImmutable())->setTime(0, 0);
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', substr(trim($value), 0, 10)) : false;
        if ($date === false || $date->format('Y-m-d') !== substr(trim((string)$value), 0, 10)) {
            throw new InvalidArgumentException('Data de "Fica no app até" inválida (AAAA-MM-DD).');
        }
        if ($date < $today) {
            throw new InvalidArgumentException('"Fica no app até" não pode estar no passado.');
        }
        if ($date > $today->modify('+' . self::MAX_VISIBLE_DAYS . ' days')) {
            throw new InvalidArgumentException('"Fica no app até" pode ser de no máximo dois anos.');
        }
        return $date->format('Y-m-d');
    }

    /**
     * Condomínios do lote (regra pura): condominium_ids quando vem uma lista, senão condominium_id. Ids positivos,
     * sem repetição, de 1 a MAX_CONDOMINIUMS.
     *
     * @return list<int>
     */
    public static function condominiumIds(array $input): array
    {
        $raw = $input['condominium_ids'] ?? null;
        if ($raw === null || $raw === []) {
            $raw = [$input['condominium_id'] ?? null];
        }
        if (!is_array($raw) || count($raw) > self::MAX_CONDOMINIUMS) {
            throw new InvalidArgumentException(sprintf('Escolha de 1 a %d condomínios.', self::MAX_CONDOMINIUMS));
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                throw new RegistryNotFound();
            }
            $ids[(int)$id] = (int)$id;
        }
        return array_values($ids);
    }

    /**
     * Comunicado geral (AP-111). Com condominium_ids (lista), o mesmo comunicado sai para cada condomínio do lote,
     * tudo ou nada, ligado pelo batch_key; a escolha de unidades só vale com um condomínio (ADR 0735).
     *
     * @param array{condominium_id?:mixed, condominium_ids?:mixed, subject?:mixed, body?:mixed, audience?:mixed, unit_ids?:mixed, send_at?:mixed,
     *     groups?:mixed, visible_until?:mixed, print_attachments_only?:mixed, send_email?:mixed} $input
     *
     * send_email (ADR 0736): também por e-mail; cada unidade vira announcement.email na fila em vez de
     * announcement.published (que fica só no histórico, ADR 0601).
     *
     * all_condominiums (ADR 0774, botão "Todos os condomínios"): o servidor pega todos os condomínios ativos do
     * escopo de quem envia, sem o teto de MAX_CONDOMINIUMS, sempre para todas as unidades; os que não têm unidade
     * ativa ficam de fora e voltam em "skipped" (nomes), em vez de barrar o lote inteiro.
     */
    public function announce(User $user, array $input): array
    {
        $all = filter_var($input['all_condominiums'] ?? false, FILTER_VALIDATE_BOOL);
        $condominiums = $all ? $this->scope->allowedIds($user)
            : array_map(fn (int $id): int => $this->condominium($user, $id), self::condominiumIds($input));
        if ($condominiums === []) {
            throw new InvalidArgumentException('Você não tem condomínio ativo no seu acesso.');
        }
        $subject = self::line($input['subject'] ?? null, 5, 120, 'o assunto');
        $body = self::richText($input['body'] ?? null, 10, self::MAX_BODY, 'o texto do comunicado');
        $sendAt = self::sendAt($input['send_at'] ?? null);
        $groups = self::groups($input['groups'] ?? null);
        $until = self::visibleUntil($input['visible_until'] ?? null);
        if ($until !== null && $until < substr($sendAt, 0, 10)) {
            throw new InvalidArgumentException('"Fica no app até" tem de ser no dia da publicação ou depois.');
        }
        $attachmentsOnly = filter_var($input['print_attachments_only'] ?? false, FILTER_VALIDATE_BOOL);
        $email = filter_var($input['send_email'] ?? false, FILTER_VALIDATE_BOOL);
        $audience = ($input['audience'] ?? 'all') === 'units' ? 'units' : 'all';
        if ($audience === 'units' && ($all || count($condominiums) > 1)) {
            throw new InvalidArgumentException('Para escolher unidades, envie para um condomínio só.');
        }
        $targets = [];
        $skipped = [];
        foreach ($condominiums as $condominium) {
            $units = $this->units($condominium, $audience === 'units' ? (self::unitIds($input['unit_ids'] ?? []) ?? []) : null);
            if ($units === [] && $all) {
                $skipped[] = $condominium;
                continue;
            }
            if ($units === []) {
                throw new InvalidArgumentException(count($condominiums) > 1
                    ? 'Um dos condomínios escolhidos não tem unidade ativa. Tire-o do lote.' : 'Não há unidades ativas para o comunicado.');
            }
            $targets[$condominium] = $units;
        }
        if ($targets === []) {
            throw new InvalidArgumentException('Nenhum condomínio do seu acesso tem unidade ativa.');
        }
        $batch = count($targets) > 1 ? bin2hex(random_bytes(16)) : null;
        $created = [];
        $this->pdo->beginTransaction();
        try {
            $outbox = new NotificationOutbox($this->pdo);
            foreach ($targets as $condominium => $units) {
                $this->lock($condominium);
                $id = $this->insert($user, $condominium, 'general', $subject, $body, $audience, $sendAt, count($units),
                    ['audience_groups' => $groups, 'visible_until' => $until, 'print_attachments_only' => $attachmentsOnly ? 1 : 0, 'send_email' => $email ? 1 : 0, 'batch_key' => $batch]);
                foreach ($units as $unit) {
                    $outbox->record($email ? 'announcement.email' : 'announcement.published', "announcement:{$id}:{$unit['id']}", $condominium, 'erp_announcements', $id,
                        ['announcement_id' => $id, 'unit_id' => (int)$unit['id'], 'unit_label' => (string)$unit['label']], (int)$user->id, $sendAt);
                }
                $created[] = [$id, count($units)];
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        foreach ($created as [$id, $count]) {
            Audit::record('create', 'erp_announcements', $id, null, ['kind' => 'general', 'subject' => $subject, 'units' => $count, 'send_at' => $sendAt,
                'groups' => $groups, 'visible_until' => $until, 'batch_key' => $batch]);
        }
        $first = $this->find($user, $created[0][0]);
        if ($batch !== null) {
            $first['batch'] = array_map(fn (array $c): array => ['id' => $c[0], 'condominium_id' => (int)$this->row($user, $c[0])['condominium_id'],
                'condominium_name' => (string)$this->row($user, $c[0])['condominium_name']], $created);
        }
        if ($all) {
            $first['skipped'] = $this->condominiumNames($skipped);
        }
        return $first;
    }

    /**
     * Edita o comunicado (ADR 0735, como no "Alterar Comunicado" dos prints): título, texto, grupos, "fica no app até"
     * e "imprimir só os anexos". Editar não manda aviso de novo. A data de publicação só muda enquanto ainda não saiu,
     * e os avisos pendentes andam junto. Comunicado cancelado ou aviso de cobrança não se editam.
     *
     * @param array{subject?:mixed, body?:mixed, groups?:mixed, visible_until?:mixed, print_attachments_only?:mixed, send_at?:mixed} $input
     */
    public function update(User $user, int $id, array $input): array
    {
        $row = $this->row($user, $id);
        if ($row['kind'] !== 'general') {
            throw new DomainException('O aviso de cobrança não se edita.');
        }
        if ($row['status'] !== 'active') {
            throw new DomainException('Comunicado cancelado não se edita.');
        }
        $subject = self::line($input['subject'] ?? $row['subject'], 5, 120, 'o assunto');
        $body = self::richText($input['body'] ?? $row['body'], 10, self::MAX_BODY, 'o texto do comunicado');
        $groups = array_key_exists('groups', $input) ? self::groups($input['groups']) : ($row['audience_groups'] ?: null);
        $scheduled = (string)$row['send_at'] > date('Y-m-d H:i:s');
        $sendAt = (string)$row['send_at'];
        if ($scheduled && array_key_exists('send_at', $input) && $input['send_at'] !== null) {
            $sendAt = self::sendAt($input['send_at']);
        }
        $until = array_key_exists('visible_until', $input) ? self::visibleUntil($input['visible_until']) : ($row['visible_until'] ?: null);
        if ($until !== null && $until < substr($sendAt, 0, 10)) {
            throw new InvalidArgumentException('"Fica no app até" tem de ser no dia da publicação ou depois.');
        }
        $attachmentsOnly = array_key_exists('print_attachments_only', $input)
            ? filter_var($input['print_attachments_only'], FILTER_VALIDATE_BOOL) : (int)$row['print_attachments_only'] === 1;
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT status FROM erp_announcements WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            if ($lock->fetchColumn() !== 'active') {
                throw new DomainException('O comunicado foi cancelado enquanto você editava.');
            }
            $this->pdo->prepare('UPDATE erp_announcements SET subject = :s, body = :b, audience_groups = :g, visible_until = :v, print_attachments_only = :p,
                send_at = :d, edited_by = :u, edited_at = NOW() WHERE id = :id')->execute(['s' => $subject, 'b' => $body, 'g' => $groups, 'v' => $until,
                'p' => $attachmentsOnly ? 1 : 0, 'd' => $sendAt, 'u' => (int)$user->id, 'id' => $id]);
            if ($sendAt !== (string)$row['send_at']) {
                // Pendentes andam com a data; os já parados pela regra dos e-mails do morador (ADR 0601) também, para o histórico bater.
                $this->pdo->prepare("UPDATE erp_notification_outbox SET available_at = :d WHERE subject_table = 'erp_announcements' AND subject_id = :id
                    AND (status = 'pending' OR (status = 'cancelled' AND last_error = :off))")
                    ->execute(['d' => $sendAt, 'id' => $id, 'off' => ResidentEmailPolicy::DISABLED_REASON]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('update', 'erp_announcements', $id,
            ['subject' => $row['subject'], 'groups' => $row['audience_groups'], 'visible_until' => $row['visible_until'], 'send_at' => $row['send_at'],
                'body_sha256' => hash('sha256', (string)$row['body'])],
            ['subject' => $subject, 'groups' => $groups, 'visible_until' => $until, 'send_at' => $sendAt, 'body_sha256' => hash('sha256', $body)]);
        return $this->find($user, $id);
    }

    /**
     * PDF do comunicado em papel timbrado (ADR 0735), com os anexos no fim; com "imprimir só os anexos", só eles.
     *
     * @return array{content:string, filename:string}
     */
    public function pdf(User $user, int $id, ?AnnouncementAttachments $attachments = null): array
    {
        $row = $this->row($user, $id);
        if ($row['kind'] !== 'general') {
            throw new DomainException('O aviso de cobrança não tem PDF.');
        }
        $attachments ??= new AnnouncementAttachments($this->pdo);
        $content = LetterheadDocument::pdf(self::letterhead($row, $attachments->list($id)), $attachments->files($id), (int)$row['print_attachments_only'] === 1);
        Audit::record('read', 'erp_announcements', $id, null, ['format' => 'pdf']);
        return ['content' => $content, 'filename' => ListDocument::filename('comunicado-' . $id, 'pdf', substr((string)$row['send_at'], 0, 10))];
    }

    /**
     * Dados da folha timbrada do comunicado (regra pura): condomínio, título, data da publicação, texto e a lista dos anexos.
     *
     * @param list<array{name:string}> $attachments
     */
    public static function letterhead(array $row, array $attachments = []): array
    {
        $body = (string)($row['body'] ?? '');
        return ['condominium' => (string)($row['condominium_name'] ?? ''), 'title' => (string)$row['subject'],
            'date' => date('d/m/Y', (int)strtotime((string)$row['send_at'])),
            'body_html' => \Source\Support\RichText::isHtml($body) ? $body : nl2br(htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            'attachments' => array_map(static fn (array $a): string => (string)$a['name'], $attachments)];
    }

    /**
     * Aviso de cobrança (AP-137) para as unidades com conta vencida há pelo menos min_days_late dias
     * na data as_of (padrão hoje). Unidades escolhidas (unit_ids) restringem o lote.
     *
     * @param array{condominium_id?:mixed, as_of?:mixed, min_days_late?:mixed, unit_ids?:mixed, send_at?:mixed} $input
     */
    public function collection(User $user, array $input): array
    {
        $condominium = $this->condominium($user, $input['condominium_id'] ?? null);
        // E-mails do morador limitados (ADR 0601): o aviso de atraso agora é automático, com 10, 15, 30, 45 e 60 dias.
        throw new DomainException(self::COLLECTION_DISABLED);
        $asOf = is_string($input['as_of'] ?? null) && $input['as_of'] !== '' ? $input['as_of'] : date('Y-m-d');
        if ($asOf > date('Y-m-d')) {
            throw new InvalidArgumentException('A data de referência não pode ser futura.');
        }
        $minDays = filter_var($input['min_days_late'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3650]]);
        if ($minDays === false) {
            throw new InvalidArgumentException('Dias mínimos de atraso inválidos (1 a 3650).');
        }
        $sendAt = self::sendAt($input['send_at'] ?? null);
        $only = self::unitIds($input['unit_ids'] ?? null);
        $only = $only === null ? null : array_fill_keys($only, true);
        $delinquency = (new Agreements($this->pdo, $this->scope))->delinquency($user, $condominium, $asOf);
        $this->pdo->beginTransaction();
        try {
            // Trava o condomínio antes de ler os avisos recentes: dois pedidos ao mesmo tempo não avisam
            // a mesma unidade duas vezes (ADR 0065).
            $this->lock($condominium);
            $recent = $this->recentlyReminded($condominium);
            $targets = [];
            $skipped = 0;
            foreach ($delinquency['units'] as $unit) {
                if ($unit['unit_id'] === null || (int)$unit['max_days_late'] < $minDays || ($only !== null && !isset($only[(int)$unit['unit_id']]))) {
                    continue;
                }
                if (isset($recent[(int)$unit['unit_id']])) {
                    $skipped++;
                    continue;
                }
                $targets[] = $unit;
            }
            if ($targets === []) {
                throw new DomainException($skipped > 0
                    ? sprintf('As %d unidade(s) em atraso já foram avisadas nos últimos %d dias.', $skipped, self::COLLECTION_COOLDOWN_DAYS)
                    : 'Nenhuma unidade com conta vencida nesse critério.');
            }
            $id = $this->insert($user, $condominium, 'collection', 'Aviso de débitos em aberto', null, $only === null ? 'all' : 'units', $sendAt, count($targets));
            $outbox = new NotificationOutbox($this->pdo);
            foreach ($targets as $unit) {
                $outbox->record('collection.reminder', "collection:{$id}:{$unit['unit_id']}", $condominium, 'erp_announcements', $id, [
                    'announcement_id' => $id, 'unit_id' => (int)$unit['unit_id'], 'unit_label' => (string)$unit['unit_label'],
                    'entries' => count($unit['entries']), 'amount_cents' => (int)$unit['amount_cents'], 'oldest_due_on' => (string)$unit['oldest_due_on'], 'as_of' => $asOf,
                ], (int)$user->id, $sendAt);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('create', 'erp_announcements', $id, null, ['kind' => 'collection', 'units' => count($targets), 'skipped' => $skipped, 'as_of' => $asOf, 'send_at' => $sendAt]);
        return $this->find($user, $id) + ['skipped_recent' => $skipped];
    }

    /** Cancela o comunicado e os avisos que ainda não saíram; os já enviados ficam como estão. */
    public function cancel(User $user, int $id, mixed $reason): array
    {
        $reason = self::line($reason, 5, 255, 'o motivo do cancelamento');
        $row = $this->row($user, $id);
        if ($row['status'] !== 'active') {
            throw new DomainException('O comunicado já está cancelado.');
        }
        $this->pdo->beginTransaction();
        try {
            // Trava o comunicado e confere de novo (ADR 0109): dois cancelamentos ao mesmo tempo não
            // gravam duas vezes nem deixam duas trilhas de auditoria.
            $lock = $this->pdo->prepare('SELECT status FROM erp_announcements WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            if ($lock->fetchColumn() !== 'active') {
                throw new DomainException('O comunicado já está cancelado.');
            }
            $stmt = $this->pdo->prepare("UPDATE erp_notification_outbox SET status = 'cancelled', last_error = 'Comunicado cancelado.', processed_at = NOW()
                WHERE subject_table = 'erp_announcements' AND subject_id = :id AND status = 'pending'");
            $stmt->execute(['id' => $id]);
            $stopped = $stmt->rowCount();
            $this->pdo->prepare("UPDATE erp_announcements SET status = 'cancelled', cancelled_by = :u, cancelled_at = NOW(), cancel_reason = :r WHERE id = :id AND status = 'active'")
                ->execute(['u' => (int)$user->id, 'r' => $reason, 'id' => $id]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('update', 'erp_announcements', $id, ['status' => 'active'], ['status' => 'cancelled', 'cancel_reason' => $reason, 'stopped' => $stopped]);
        return $this->find($user, $id) + ['stopped' => $stopped];
    }

    /**
     * @param array{kind?:mixed, scheduled?:mixed} $filters scheduled = só os que ainda vão sair (AP-138)
     * @return array{data:list<array>, total:int}
     */
    public function list(User $user, ?int $condominiumId = null, array $filters = []): array
    {
        $ids = $this->ids($user, $condominiumId);
        if ($ids === []) {
            return ['data' => [], 'total' => 0];
        }
        $where = 'a.condominium_id IN (' . implode(',', $ids) . ')';
        $params = [];
        if (in_array($filters['kind'] ?? null, ['general', 'collection'], true)) {
            $where .= ' AND a.kind = :k';
            $params['k'] = $filters['kind'];
        }
        if (filter_var($filters['scheduled'] ?? false, FILTER_VALIDATE_BOOL)) {
            $where .= " AND a.status = 'active' AND a.send_at > NOW()";
        }
        $stmt = $this->pdo->prepare("SELECT a.*, c.name AS condominium_name FROM erp_announcements a JOIN condominiums c ON c.id = a.condominium_id
            WHERE {$where} ORDER BY a.send_at DESC, a.id DESC LIMIT 200");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $stats = $this->stats(array_map(static fn (array $r): int => (int)$r['id'], $rows));
        $data = array_map(fn (array $r): array => $this->present($r, $stats[(int)$r['id']] ?? []), $rows);
        return ['data' => $data, 'total' => count($data)];
    }

    public function find(User $user, int $id): array
    {
        $row = $this->row($user, $id);
        return $this->present($row, $this->stats([$id])[$id] ?? [], true);
    }

    /**
     * Endereços de comunicação (AP-139): por unidade ativa, as pessoas ativas com o e-mail mascarado e
     * se recebem comunicado e cobrança. Unidade sem ninguém para comunicado aparece com aviso.
     */
    public function addresses(User $user, ?int $condominiumId): array
    {
        $ids = $this->ids($user, $condominiumId);
        if ($ids === []) {
            return ['data' => [], 'totals' => ['units' => 0, 'without_notices' => 0, 'without_billing' => 0]];
        }
        $rows = $this->pdo->query("SELECT u.id AS unit_id, u.label, u.condominium_id, c.name AS condominium_name, r.id AS resident_id, r.name, r.relationship,
                r.email, r.billing_by_email, r.notices_opt_out
            FROM erp_units u JOIN condominiums c ON c.id = u.condominium_id
            LEFT JOIN erp_residents r ON r.unit_id = u.id AND r.deleted_at IS NULL AND r.status = 'active'
            WHERE u.condominium_id IN (" . implode(',', $ids) . ") AND u.deleted_at IS NULL AND u.status = 'active'
            ORDER BY c.name, u.label, r.relationship = 'owner' DESC, r.id")->fetchAll(PDO::FETCH_ASSOC);
        $units = [];
        foreach ($rows as $row) {
            $key = (int)$row['unit_id'];
            $units[$key] ??= ['unit_id' => $key, 'unit_label' => (string)$row['label'], 'condominium_id' => (int)$row['condominium_id'],
                'condominium_name' => (string)$row['condominium_name'], 'people' => [], 'notices' => 0, 'billing' => 0];
            if ($row['resident_id'] === null) {
                continue;
            }
            $valid = is_string($row['email']) && filter_var($row['email'], FILTER_VALIDATE_EMAIL) !== false;
            $notices = $valid && (int)$row['notices_opt_out'] === 0;
            $billing = $valid && (int)$row['billing_by_email'] === 1;
            $units[$key]['people'][] = ['resident_id' => (int)$row['resident_id'], 'name' => (string)$row['name'], 'relationship' => (string)$row['relationship'],
                'email' => $valid ? NotificationDispatcher::mask((string)$row['email']) : null, 'valid_email' => $valid, 'notices' => $notices, 'billing' => $billing];
            $units[$key]['notices'] += $notices ? 1 : 0;
            $units[$key]['billing'] += $billing ? 1 : 0;
        }
        $data = array_values($units);
        return ['data' => $data, 'totals' => ['units' => count($data),
            'without_notices' => count(array_filter($data, static fn (array $u): bool => $u['notices'] === 0)),
            'without_billing' => count(array_filter($data, static fn (array $u): bool => $u['billing'] === 0))]];
    }

    /**
     * Unidades avisadas de cobrança nos últimos COLLECTION_COOLDOWN_DAYS dias, que o próximo aviso deixa
     * de fora. A tela AP-137 marca essas unidades antes do envio (ADR 0075).
     *
     * @return array<int, true>
     */
    public function remindedUnits(User $user, int $condominiumId): array
    {
        return $this->recentlyReminded($this->condominium($user, $condominiumId));
    }

    /**
     * Trava o condomínio até o fim da transação e aplica o teto de MAX_PER_DAY comunicados e avisos
     * criados em 24 horas (ADR 0065): um clique repetido ou um script não enchem a fila.
     */
    private function lock(int $condominium): void
    {
        $this->pdo->prepare('SELECT id FROM condominiums WHERE id = :c FOR UPDATE')->execute(['c' => $condominium]);
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM erp_announcements WHERE condominium_id = :c AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)');
        $stmt->execute(['c' => $condominium]);
        if ((int)$stmt->fetchColumn() >= self::MAX_PER_DAY) {
            throw new DomainException(sprintf('Limite de %d comunicados e avisos por condomínio em 24 horas. Tente mais tarde.', self::MAX_PER_DAY));
        }
    }

    /** @param array{audience_groups?:?string, visible_until?:?string, print_attachments_only?:int, batch_key?:?string} $extra */
    private function insert(User $user, int $condominium, string $kind, string $subject, ?string $body, string $audience, string $sendAt, int $units, array $extra = []): int
    {
        $this->pdo->prepare('INSERT INTO erp_announcements (condominium_id, kind, subject, body, audience, audience_groups, send_at, visible_until,
                print_attachments_only, send_email, batch_key, units_count, created_by)
            VALUES (:c, :k, :s, :b, :a, :g, :d, :v, :p, :em, :bk, :n, :u)')->execute(['c' => $condominium, 'k' => $kind, 's' => $subject, 'b' => $body, 'a' => $audience,
            'g' => $extra['audience_groups'] ?? null, 'd' => $sendAt, 'v' => $extra['visible_until'] ?? null, 'p' => (int)($extra['print_attachments_only'] ?? 0),
            'em' => (int)($extra['send_email'] ?? 0), 'bk' => $extra['batch_key'] ?? null, 'n' => $units, 'u' => (int)$user->id]);
        return (int)$this->pdo->lastInsertId();
    }

    /** @return list<array{id:int, label:string}> unidades ativas do condomínio (todas ou as escolhidas) */
    private function units(int $condominium, mixed $only): array
    {
        $sql = "SELECT id, label FROM erp_units WHERE condominium_id = :c AND deleted_at IS NULL AND status = 'active'";
        if ($only !== null) {
            $ids = array_map('intval', (array)$only);
            if ($ids === []) {
                throw new InvalidArgumentException(sprintf('Escolha de 1 a %d unidades.', self::MAX_UNITS));
            }
            $sql .= ' AND id IN (' . implode(',', $ids) . ')';
        }
        $stmt = $this->pdo->prepare($sql . ' ORDER BY label, id');
        $stmt->execute(['c' => $condominium]);
        $units = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($only !== null && count($units) !== count((array)$only)) {
            throw new InvalidArgumentException('Alguma unidade escolhida não existe ativa neste condomínio.');
        }
        return $units;
    }

    /** @return array<int, true> unidades com aviso de cobrança ativo nos últimos COLLECTION_COOLDOWN_DAYS dias */
    private function recentlyReminded(int $condominium): array
    {
        $stmt = $this->pdo->prepare("SELECT o.payload_json FROM erp_notification_outbox o JOIN erp_announcements a ON a.id = o.subject_id
            WHERE o.subject_table = 'erp_announcements' AND o.event_type = 'collection.reminder' AND a.condominium_id = :c AND a.status = 'active'
              AND a.send_at >= DATE_SUB(NOW(), INTERVAL " . self::COLLECTION_COOLDOWN_DAYS . " DAY) AND o.status <> 'cancelled'");
        $stmt->execute(['c' => $condominium]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $json) {
            $unit = (int)((json_decode((string)$json, true) ?: [])['unit_id'] ?? 0);
            if ($unit > 0) {
                $out[$unit] = true;
            }
        }
        return $out;
    }

    /** @param list<int> $ids @return array<int, array<string, int>> contagem dos avisos por situação */
    private function stats(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->pdo->query("SELECT subject_id, status, COUNT(*) AS n, COALESCE(SUM(recipients_count), 0) AS people FROM erp_notification_outbox
            WHERE subject_table = 'erp_announcements' AND subject_id IN (" . implode(',', array_map('intval', $ids)) . ') GROUP BY subject_id, status')->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['subject_id']][(string)$row['status']] = (int)$row['n'];
            $out[(int)$row['subject_id']]['recipients'] = ($out[(int)$row['subject_id']]['recipients'] ?? 0) + (int)$row['people'];
        }
        return $out;
    }

    /** @param list<int> $ids @return list<string> nomes em ordem alfabética */
    private function condominiumNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT name FROM condominiums WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY name');
        $stmt->execute(array_values($ids));
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function condominium(User $user, mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || !$this->scope->canAccess($user, (int)$id)) {
            throw new RegistryNotFound();
        }
        return (int)$id;
    }

    /** Linha do comunicado no escopo de quem pede (404 fora). Usado também pelos anexos e pelo PDF. */
    public function row(User $user, int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT a.*, c.name AS condominium_name FROM erp_announcements a JOIN condominiums c ON c.id = a.condominium_id WHERE a.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $row;
    }

    /** @return list<int> */
    private function ids(User $user, ?int $condominiumId): array
    {
        $ids = array_values(array_filter(array_map('intval', $this->scope->allowedIds($user)), static fn (int $i): bool => $i > 0));
        if ($condominiumId !== null) {
            return in_array($condominiumId, $ids, true) ? [$condominiumId] : [];
        }
        return $ids;
    }

    private function present(array $r, array $stats, bool $withBody = false): array
    {
        $out = [
            'id' => (int)$r['id'], 'condominium_id' => (int)$r['condominium_id'], 'condominium_name' => $r['condominium_name'] ?? null,
            'kind' => (string)$r['kind'], 'subject' => (string)$r['subject'], 'audience' => (string)$r['audience'], 'send_at' => (string)$r['send_at'],
            'scheduled' => $r['status'] === 'active' && (string)$r['send_at'] > date('Y-m-d H:i:s'), 'units_count' => (int)$r['units_count'],
            'status' => (string)$r['status'], 'created_at' => (string)$r['created_at'], 'cancelled_at' => $r['cancelled_at'], 'cancel_reason' => $r['cancel_reason'],
            'groups' => ($r['audience_groups'] ?? null) ?: null, 'group_labels' => self::groupLabels(($r['audience_groups'] ?? null) ?: null),
            'visible_until' => ($r['visible_until'] ?? null) ?: null, 'print_attachments_only' => (int)($r['print_attachments_only'] ?? 0) === 1, 'send_email' => (int)($r['send_email'] ?? 0) === 1,
            'batch_key' => ($r['batch_key'] ?? null) ?: null, 'edited_at' => ($r['edited_at'] ?? null) ?: null,
            'removed' => ($r['visible_until'] ?? null) ? (string)$r['visible_until'] < date('Y-m-d') : false,
            'delivery' => ['pending' => $stats['pending'] ?? 0, 'processing' => $stats['processing'] ?? 0, 'sent' => $stats['sent'] ?? 0,
                'failed' => $stats['failed'] ?? 0, 'cancelled' => $stats['cancelled'] ?? 0, 'recipients' => $stats['recipients'] ?? 0],
        ];
        if ($withBody) {
            $out['body'] = $r['body'] === null ? null : \Source\Support\RichText::plain((string)$r['body']);
            $out['body_html'] = $r['body'] === null ? null : \Source\Support\RichText::html((string)$r['body']);
            $out['body_source'] = $r['body'] === null ? null : (string)$r['body'];
            $out['attachments'] = (new AnnouncementAttachments($this->pdo))->list((int)$r['id']);
        }
        return $out;
    }
}

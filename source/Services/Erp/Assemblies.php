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
 * Assembleia e votação (ADR 0088).
 *
 * - create() (AP-018): rascunho com a pauta; cada item tem a base do voto (fração ideal ou uma unidade,
 *   um voto) e o quórum (simples, absoluto, dois terços ou unanimidade).
 * - convene(): edital pelo comunicado da outbox (ADR 0059), com a antecedência do condomínio até a primeira
 *   convocação (noticeDays: padrão MIN_NOTICE_DAYS; na convocação de urgência, o prazo curto, ADR 0780). Nada é enviado aqui: fora de produção a fila só registra em log ou caixa de teste.
 * - open(), checkIn() (AP-088): presença por unidade, com procuração no Disco Virtual. A unidade com conta
 *   vencida em aberto na abertura fica registrada como presente, mas não vota (Código Civil, art. 1.335, III).
 * - startVoting(), vote(), closeItem() (AP-017): um item em votação por vez; um voto por unidade e item, com
 *   o peso do momento; a apuração usa decide() sobre o total do condomínio.
 * - close() (AP-092): só com todos os itens apurados; gera a ata com o sha256. Depois de fechada, nada muda.
 * - cancel(): rascunho ou convocada; para o edital que ainda não saiu.
 *
 * Escopo por condomínio (ADR-002); toda mudança vai para a auditoria.
 */
final class Assemblies
{
    /** Antecedência padrão do edital; cada condomínio põe a da convenção (condominiums.assembly_notice_days, ADR 0780). */
    public const MIN_NOTICE_DAYS = 8;
    /** Antecedência padrão da convocação de urgência (condominiums.assembly_urgent_notice_days, ADR 0780). */
    public const URGENT_NOTICE_DAYS = 1;
    /** Espera mínima da segunda chamada por formato (ADR 0780): virtual 15 minutos; presencial e híbrida 30. */
    public const SECOND_CALL_MINUTES = ['presencial' => 30, 'virtual' => 15, 'hibrida' => 30];
    public const MAX_ITEMS = 20;
    public const MAX_LIST = 200;
    /** Teto da lista de presença (uma linha por unidade; ADR 0094). */
    public const MAX_ATTENDANCE = 5000;
    /** Pesos em milionésimos: a fração ideal tem 6 casas (decimal 9,6) e "uma unidade" vale 1.000000. */
    public const SCALE = 1000000;
    public const KINDS = ['ordinaria', 'extraordinaria'];
    public const MODES = ['presencial', 'virtual', 'hibrida'];
    public const BASES = ['fraction', 'unit'];
    public const QUORUMS = ['simple', 'absolute', 'two_thirds', 'unanimity'];
    public const CHOICES = ['yes', 'no', 'abstain'];
    public const QUORUM_LABELS = ['simple' => 'maioria simples dos votos', 'absolute' => 'maioria absoluta do condomínio',
        'two_thirds' => 'dois terços do condomínio', 'unanimity' => 'unanimidade'];

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * Apuração (regra pura), com pesos em milionésimos:
     * - simple: mais sim do que não entre os votos (abstenção não conta);
     * - absolute: sim acima da metade do total do condomínio;
     * - two_thirds: sim em pelo menos dois terços do total;
     * - unanimity: sim igual ao total.
     *
     * @return array{approved:bool, yes:int, no:int, abstain:int, total:int, quorum:string}
     */
    public static function decide(int $yes, int $no, int $abstain, int $total, string $quorum): array
    {
        if (!in_array($quorum, self::QUORUMS, true)) {
            throw new InvalidArgumentException('Quórum inválido.');
        }
        if ($yes < 0 || $no < 0 || $abstain < 0 || $total < 0 || $yes + $no + $abstain > $total) {
            throw new InvalidArgumentException('Totais da apuração inconsistentes.');
        }
        $approved = $total > 0 && match ($quorum) {
            'simple' => $yes > $no,
            'absolute' => $yes * 2 > $total,
            'two_thirds' => $yes * 3 >= $total * 2,
            'unanimity' => $yes === $total,
        };
        return ['approved' => $approved, 'yes' => $yes, 'no' => $no, 'abstain' => $abstain, 'total' => $total, 'quorum' => $quorum];
    }

    /** Peso (regra pura) em milionésimos: a fração ideal da unidade, ou 1 por unidade. */
    public static function weight(string $basis, mixed $fraction): int
    {
        if ($basis === 'unit') {
            return self::SCALE;
        }
        $value = is_numeric($fraction) ? (int)round((float)$fraction * self::SCALE) : 0;
        if ($value <= 0 || $value > self::SCALE) {
            throw new DomainException('A unidade não tem fração ideal cadastrada: o item votado por fração não aceita o voto.');
        }
        return $value;
    }

    /** Data e hora (regra pura): "AAAA-MM-DD HH:MM" ou "AAAA-MM-DDTHH:MM". */
    public static function dateTime(mixed $value, string $what): \DateTimeImmutable
    {
        $text = is_string($value) ? substr(str_replace('T', ' ', trim($value)), 0, 16) : '';
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $text);
        if ($date === false || $date->format('Y-m-d H:i') !== $text) {
            throw new InvalidArgumentException("Informe {$what} (AAAA-MM-DD HH:MM).");
        }
        return $date;
    }

    /**
     * Pauta (regra pura): de 1 a MAX_ITEMS itens, cada um com título, descrição opcional, base e quórum.
     *
     * @return list<array{title:string, description:?string, vote_basis:string, quorum:string}>
     */
    public static function agenda(mixed $raw): array
    {
        if (!is_array($raw) || $raw === [] || count($raw) > self::MAX_ITEMS) {
            throw new InvalidArgumentException(sprintf('A pauta precisa de 1 a %d itens.', self::MAX_ITEMS));
        }
        $items = [];
        foreach (array_values($raw) as $i => $item) {
            $item = is_array($item) ? $item : [];
            $n = $i + 1;
            $basis = $item['vote_basis'] ?? null;
            $quorum = $item['quorum'] ?? null;
            if (!in_array($basis, self::BASES, true)) {
                throw new InvalidArgumentException("Item {$n}: escolha a base do voto (fraction ou unit).");
            }
            if (!in_array($quorum, self::QUORUMS, true)) {
                throw new InvalidArgumentException("Item {$n}: escolha o quórum (simple, absolute, two_thirds ou unanimity).");
            }
            $description = $item['description'] ?? null;
            $items[] = [
                'title' => Announcements::line($item['title'] ?? null, 3, 160, "o título do item {$n}"),
                'description' => $description === null || $description === '' ? null : Announcements::text($description, 1, 2000, "a descrição do item {$n}"),
                'vote_basis' => (string)$basis, 'quorum' => (string)$quorum,
            ];
        }
        return $items;
    }

    /** Espera mínima entre a primeira e a segunda chamada, em minutos (regra pura, ADR 0780). */
    public static function secondCallMinutes(string $mode): int
    {
        return self::SECOND_CALL_MINUTES[$mode] ?? 30;
    }

    /** Parágrafo da urgência no edital (regra pura, ADR 0780): vazio se a convocação não for de urgência. */
    public static function urgencyText(array $assembly): string
    {
        if (empty($assembly['urgent'])) {
            return '';
        }
        return 'Convocação de urgência, com prazo reduzido conforme a convenção do condomínio, pelo seguinte motivo: '
            . rtrim(trim((string)($assembly['urgent_reason'] ?? '')), '.') . '.';
    }

    /** Texto do edital (regra pura). */
    public static function noticeText(array $assembly, array $items): string
    {
        $lines = [
            sprintf('Ficam convocados os condôminos para a assembleia geral %s, %s.', $assembly['kind'], $assembly['mode']),
            'Local: ' . $assembly['location'],
            'Primeira convocação: ' . substr((string)$assembly['first_call_at'], 0, 16),
        ];
        if (!empty($assembly['second_call_at'])) {
            $lines[] = 'Segunda convocação: ' . substr((string)$assembly['second_call_at'], 0, 16);
        }
        if (($urgency = self::urgencyText($assembly)) !== '') {
            $lines[] = $urgency;
        }
        $lines[] = '';
        $lines[] = 'Ordem do dia:';
        foreach ($items as $i => $item) {
            $lines[] = sprintf('%d. %s (%s, %s)', $i + 1, $item['title'], $item['vote_basis'] === 'fraction' ? 'voto por fração ideal' : 'um voto por unidade',
                self::QUORUM_LABELS[$item['quorum']]);
        }
        $lines[] = '';
        $lines[] = 'Unidade com conta vencida em aberto pode participar, mas não vota (Código Civil, art. 1.335, III). Procuração deve ser apresentada no início.';
        return implode("\n", $lines);
    }

    /**
     * Edital em texto formatado (regra pura, ADR 0735), no modelo do edital em PDF que o Djalma mandou: saudação,
     * convocação com datas e local em negrito, ordem do dia numerada e as observações de praxe. A equipe ajusta no
     * editor antes de convocar.
     */
    public static function noticeHtml(array $assembly, array $items, string $city = ''): string
    {
        $e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $months = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        $day = static function (string $at) use ($months): string {
            $t = (int)strtotime($at);
            return (int)date('j', $t) . ' de ' . $months[(int)date('n', $t)] . ' de ' . date('Y', $t);
        };
        $hour = static function (string $at): string {
            $t = (int)strtotime($at);
            $m = (int)date('i', $t);
            return (int)date('G', $t) . ' horas' . ($m > 0 ? ' e ' . $m . ' minutos' : '');
        };
        $kind = $assembly['kind'] === 'ordinaria' ? 'Ordinária' : 'Extraordinária';
        $mode = ['presencial' => 'Presencial', 'virtual' => 'Online', 'hibrida' => 'Híbrida'][$assembly['mode']] ?? '';
        $name = 'Assembleia Geral ' . $kind . ($mode !== '' ? ' ' . $mode : '');
        $first = (string)$assembly['first_call_at'];
        $call = 'no dia <strong>' . $e($day($first)) . '</strong>, às <strong>' . $e($hour($first)) . '</strong> em <strong>primeira convocação</strong>, com a presença de no mínimo metade mais um dos votos totais';
        if (!empty($assembly['second_call_at'])) {
            $call .= ', ou às <strong>' . $e($hour((string)$assembly['second_call_at'])) . ' em segunda convocação</strong>, no mesmo dia e local, com qualquer número de presentes (salvo quórum especial exigido por Lei ou Convenção)';
        }
        $html = '<p>Prezados Senhores Condôminos,</p>'
            . '<p>Na qualidade de administradora do condomínio, a <strong>Connect Condomínios</strong> vem por meio desta convocar os Senhores Condôminos para participarem da <strong>'
            . $e($name) . '</strong>, a realizar-se ' . $call . ', ' . ($assembly['mode'] === 'presencial' ? 'em ' : 'no ') . '<strong>' . $e((string)$assembly['location']) . '</strong>.</p>'
            . (($urgency = self::urgencyText($assembly)) !== '' ? '<p><strong>' . $e($urgency) . '</strong></p>' : '')
            . (!empty($assembly['rectified']) ? '<p><strong>Edital retificado:</strong> este edital substitui o anterior. Mudou ' . $e(self::listing((array)$assembly['rectified'])) . '.</p>' : '')
            . '<p>A Assembleia terá a seguinte</p><p>ORDEM DO DIA:</p><ol>';
        foreach ($items as $item) {
            $html .= '<li>' . $e((string)$item['title']) . '.</li>';
        }
        $html .= '</ol><p>OBSERVAÇÕES IMPORTANTES:</p><ul>'
            . '<li>Os condôminos poderão se fazer representar por procurador, condômino ou não, desde que munido de <strong>procuração com poderes específicos</strong>, devidamente preenchida com os dados do outorgante e do outorgado.</li>'
            . '<li>Não poderão votar nas deliberações os condôminos que estiverem inadimplentes com suas obrigações condominiais (Código Civil, art. 1.335, III).</li>'
            . '<li>Inquilinos e moradores poderão participar da assembleia como ouvintes, podendo votar apenas mediante apresentação de procuração do proprietário.</li>'
            . '<li>A Assembleia respeitará estritamente os assuntos constantes na Ordem do Dia.</li>'
            . '<li>A ausência dos senhores condôminos não os desobriga de aceitarem como tácita concordância as deliberações aprovadas.</li></ul>'
            . '<p>' . ($city !== '' ? $e($city) . ', ' : '') . $e($day(date('Y-m-d'))) . '.</p>'
            . '<p>Atenciosamente,</p><p><strong>Connect Condomínios</strong></p>';
        return $html;
    }

    /**
     * Ata (regra pura): o que aconteceu, com presença por unidade e o resultado de cada item. Sem nome nem
     * contato de pessoa: os nomes ficam só no relatório de presença (AP-088).
     */
    public static function minutesText(array $assembly, array $attendance, array $items): string
    {
        $proxies = count(array_filter($attendance, static fn (array $a): bool => (bool)$a['is_proxy']));
        $blocked = array_values(array_filter($attendance, static fn (array $a): bool => !(bool)$a['eligible']));
        $lines = [
            sprintf('Ata da assembleia geral %s "%s" (%s).', $assembly['kind'], $assembly['title'], $assembly['mode']),
            'Local: ' . $assembly['location'],
            'Aberta em ' . substr((string)$assembly['opened_at'], 0, 16) . ' e encerrada em ' . substr((string)$assembly['closed_at'], 0, 16) . '.',
            sprintf('Unidades presentes: %d (%d por procuração). Sem direito a voto por conta vencida: %d%s.', count($attendance), $proxies, count($blocked),
                $blocked === [] ? '' : ' (' . implode(', ', array_map(static fn (array $a): string => (string)$a['unit_label'], $blocked)) . ')'),
            '',
        ];
        foreach ($items as $i => $item) {
            $result = json_decode((string)($item['result_json'] ?? ''), true) ?: [];
            $lines[] = sprintf('%d. %s', $i + 1, $item['title']);
            $lines[] = sprintf('   Base: %s. Quórum: %s.', $item['vote_basis'] === 'fraction' ? 'fração ideal' : 'uma unidade, um voto', self::QUORUM_LABELS[$item['quorum']]);
            $lines[] = sprintf('   Sim: %s. Não: %s. Abstenção: %s. Total do condomínio: %s. Votaram %d unidades.', self::share((int)($result['yes'] ?? 0), $item['vote_basis']),
                self::share((int)($result['no'] ?? 0), $item['vote_basis']), self::share((int)($result['abstain'] ?? 0), $item['vote_basis']),
                self::share((int)($result['total'] ?? 0), $item['vote_basis']), (int)($result['votes'] ?? 0));
            $lines[] = '   Resultado: ' . (!empty($result['approved']) ? 'APROVADO' : 'NÃO APROVADO') . '.';
        }
        return implode("\n", $lines);
    }

    /** Peso legível (regra pura): fração com 6 casas, ou número de unidades. */
    public static function share(int $weight, string $basis): string
    {
        return $basis === 'unit' ? (string)intdiv($weight, self::SCALE) : number_format($weight / self::SCALE, 6, ',', '.');
    }

    /**
     * Campos da assembleia (regra pura), os mesmos na criação e na edição: tipo, formato, título, local, as duas
     * chamadas (a segunda espera secondCallMinutes do formato, ADR 0780), a urgência com o motivo e a pauta.
     *
     * @return array{kind:string, mode:string, title:string, location:string, first:\DateTimeImmutable, second:?\DateTimeImmutable,
     *   urgent:bool, reason:?string, items:list<array{title:string, description:?string, vote_basis:string, quorum:string}>}
     */
    public static function fields(array $input): array
    {
        $kind = $input['kind'] ?? null;
        $mode = $input['mode'] ?? null;
        if (!in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException('Escolha o tipo: ordinaria ou extraordinaria.');
        }
        if (!in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException('Escolha o formato: presencial, virtual ou hibrida.');
        }
        $title = Announcements::line($input['title'] ?? null, 5, 160, 'o título');
        $location = Announcements::line($input['location'] ?? null, 3, 255, 'o local ou o link da sala');
        $first = self::dateTime($input['first_call_at'] ?? null, 'a primeira convocação');
        $second = null;
        if (($input['second_call_at'] ?? null) !== null && $input['second_call_at'] !== '') {
            $second = self::dateTime($input['second_call_at'], 'a segunda convocação');
            $wait = self::secondCallMinutes($mode);
            if ($second < $first->modify('+' . $wait . ' minutes')) {
                throw new InvalidArgumentException(sprintf('A segunda convocação é pelo menos %d minutos depois da primeira%s.', $wait,
                    $mode === 'virtual' ? ' na assembleia virtual' : ''));
            }
        }
        // ADR 0780: convocação de urgência, com prazo curto; o motivo vai no edital.
        $urgent = filter_var($input['urgent'] ?? false, FILTER_VALIDATE_BOOL);
        if ($urgent && $kind !== 'extraordinaria') {
            throw new InvalidArgumentException('A convocação de urgência é só para assembleia extraordinária.');
        }
        $reason = $urgent ? Announcements::line($input['urgent_reason'] ?? null, 10, 500, 'o motivo da urgência') : null;
        $items = self::agenda($input['items'] ?? null);
        return ['kind' => (string)$kind, 'mode' => (string)$mode, 'title' => $title, 'location' => $location, 'first' => $first, 'second' => $second,
            'urgent' => $urgent, 'reason' => $reason, 'items' => $items];
    }

    /**
     * @param array{condominium_id?:mixed, kind?:mixed, mode?:mixed, title?:mixed, location?:mixed, first_call_at?:mixed, second_call_at?:mixed,
     *   urgent?:mixed, urgent_reason?:mixed, items?:mixed} $input
     */
    public function create(User $user, array $input): array
    {
        $condominium = $this->condominium($user, $input['condominium_id'] ?? null);
        ['kind' => $kind, 'mode' => $mode, 'title' => $title, 'location' => $location, 'first' => $first, 'second' => $second, 'urgent' => $urgent,
            'reason' => $reason, 'items' => $items] = self::fields($input);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO erp_assemblies (condominium_id, kind, mode, urgent, urgent_reason, title, location, first_call_at, second_call_at, created_by, updated_by)
                VALUES (:c, :k, :m, :ur, :ug, :t, :l, :f, :s, :u, :u2)')->execute(['c' => $condominium, 'k' => $kind, 'm' => $mode, 'ur' => $urgent ? 1 : 0,
                'ug' => $reason, 't' => $title, 'l' => $location, 'f' => $first->format('Y-m-d H:i:s'), 's' => $second?->format('Y-m-d H:i:s'),
                'u' => (int)$user->id, 'u2' => (int)$user->id]);
            $id = (int)$this->pdo->lastInsertId();
            $insert = $this->pdo->prepare('INSERT INTO erp_assembly_items (assembly_id, position, title, description, vote_basis, quorum) VALUES (:a, :p, :t, :d, :b, :q)');
            foreach ($items as $i => $item) {
                $insert->execute(['a' => $id, 'p' => $i + 1, 't' => $item['title'], 'd' => $item['description'], 'b' => $item['vote_basis'], 'q' => $item['quorum']]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('create', 'erp_assemblies', $id, null, ['kind' => $kind, 'mode' => $mode, 'urgent' => $urgent, 'urgent_reason' => $reason, 'title' => $title,
            'first_call_at' => $first->format('Y-m-d H:i'), 'items' => count($items)]);
        return $this->find($user, $id);
    }

    /** O que mudou no que sai no edital (regra pura, ADR 0780): vazio se só o título mudou. */
    public static function noticeChanges(array $row, array $itemsBefore, array $fields): array
    {
        $at = static fn (mixed $v): string => $v === null || $v === '' ? '' : substr((string)$v, 0, 16);
        $changes = [];
        if ($row['kind'] !== $fields['kind']) {
            $changes[] = 'o tipo';
        }
        if ($row['mode'] !== $fields['mode']) {
            $changes[] = 'o formato';
        }
        if ($row['location'] !== $fields['location']) {
            $changes[] = 'o local';
        }
        if ($at($row['first_call_at']) !== $fields['first']->format('Y-m-d H:i') || $at($row['second_call_at']) !== ($fields['second']?->format('Y-m-d H:i') ?? '')) {
            $changes[] = 'a data ou o horário';
        }
        if ((bool)($row['urgent'] ?? false) !== $fields['urgent'] || (string)($row['urgent_reason'] ?? '') !== (string)($fields['reason'] ?? '')) {
            $changes[] = 'a urgência';
        }
        $agenda = static fn (array $items): array => array_map(static fn (array $i): array => [(string)$i['title'], ($i['description'] ?? null) ?: null,
            (string)$i['vote_basis'], (string)$i['quorum']], array_values($items));
        if ($agenda($itemsBefore) !== $agenda($fields['items'])) {
            $changes[] = 'a pauta';
        }
        return $changes;
    }

    /** "a, b e c" (regra pura). */
    public static function listing(array $parts): string
    {
        $parts = array_values($parts);
        return count($parts) < 2 ? (string)($parts[0] ?? '') : implode(', ', array_slice($parts, 0, -1)) . ' e ' . end($parts);
    }

    /**
     * Edita a assembleia em rascunho ou convocada (ADR 0780). Rascunho: muda tudo, nada sai. Convocada: se mudou o
     * que está no edital (tipo, formato, local, data, urgência ou pauta), todos precisam ser convocados de novo
     * (Código Civil, art. 1.354) com o prazo da convenção contado de hoje: o edital anterior é cancelado e sai um
     * edital retificado. Só o título muda sem novo edital. Aberta, encerrada ou cancelada não muda.
     *
     * @param bool $canAnnounce quem publica o edital retificado precisa de erp.announcements.manage (como no convene)
     */
    public function update(User $user, int $id, array $input, bool $canAnnounce = true, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $row = $this->row($user, $id);
        if (!in_array($row['status'], ['draft', 'convened'], true)) {
            throw new DomainException('Só o rascunho ou a assembleia convocada podem ser editados. Depois de aberta, a assembleia segue a pauta do edital; para mudar, cancele e convoque outra.');
        }
        $f = self::fields($input);
        $changes = self::noticeChanges($row, $this->items($id), $f);
        $republish = $row['status'] === 'convened' && $changes !== [];
        $condominium = (int)$row['condominium_id'];
        if ($republish) {
            if (!$canAnnounce) {
                throw new DomainException('Mudar ' . self::listing($changes) . ' da assembleia convocada publica um novo edital: exige a permissão de enviar comunicados.');
            }
            $days = $this->noticeDays($condominium, $f['urgent']);
            $deadline = $now->modify('+' . $days . ' days');
            if ($f['first'] < $deadline) {
                throw new DomainException(sprintf('Mudou %s: todos precisam ser convocados de novo, com %s de antecedência (convenção do condomínio). Ponha a primeira convocação em %s ou depois%s.',
                    self::listing($changes), self::days($days), $deadline->format('d/m/Y H:i'), $f['urgent'] ? '' : ', ou marque a convocação de urgência se a convenção permitir'));
            }
        }
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT status FROM erp_assemblies WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            if ($lock->fetchColumn() !== $row['status']) {
                throw new DomainException('A assembleia mudou enquanto você editava. Recarregue.');
            }
            $this->pdo->prepare('UPDATE erp_assemblies SET kind = :k, mode = :m, urgent = :ur, urgent_reason = :ug, title = :t, location = :l, first_call_at = :f,
                second_call_at = :s, notice_body = IF(:reset = 1, NULL, notice_body), updated_by = :u WHERE id = :id')->execute(['k' => $f['kind'], 'm' => $f['mode'],
                'ur' => $f['urgent'] ? 1 : 0, 'ug' => $f['reason'], 't' => $f['title'], 'l' => $f['location'], 'f' => $f['first']->format('Y-m-d H:i:s'),
                's' => $f['second']?->format('Y-m-d H:i:s'), 'reset' => $republish ? 1 : 0, 'u' => (int)$user->id, 'id' => $id]);
            if (in_array('a pauta', $changes, true)) {
                // Antes de abrir não há voto: a pauta é trocada inteira.
                $this->pdo->prepare('DELETE FROM erp_assembly_items WHERE assembly_id = :a')->execute(['a' => $id]);
                $insert = $this->pdo->prepare('INSERT INTO erp_assembly_items (assembly_id, position, title, description, vote_basis, quorum) VALUES (:a, :p, :t, :d, :b, :q)');
                foreach ($f['items'] as $i => $item) {
                    $insert->execute(['a' => $id, 'p' => $i + 1, 't' => $item['title'], 'd' => $item['description'], 'b' => $item['vote_basis'], 'q' => $item['quorum']]);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        $notice = null;
        if ($republish) {
            $announcements = new Announcements($this->pdo, $this->scope);
            if ($row['announcement_id'] !== null) {
                try {
                    $announcements->cancel($user, (int)$row['announcement_id'], 'Substituído pelo edital retificado.');
                } catch (DomainException) {
                    // o edital anterior já estava cancelado
                }
            }
            $fresh = $this->row($user, $id) + ['rectified' => $changes];
            try {
                $notice = $announcements->announce($user, ['condominium_id' => $condominium,
                    'subject' => mb_substr('Edital de convocação (retificado): ' . $f['title'], 0, 120),
                    'body' => self::noticeHtml($fresh, $this->items($id), $this->city($condominium))]);
            } catch (\Throwable $error) {
                // Sem edital válido, a assembleia volta a rascunho para ser convocada de novo.
                $this->pdo->prepare("UPDATE erp_assemblies SET status = 'draft', convened_at = NULL, announcement_id = NULL WHERE id = :id AND status = 'convened'")->execute(['id' => $id]);
                throw $error;
            }
            $this->pdo->prepare('UPDATE erp_assemblies SET announcement_id = :n, convened_at = NOW() WHERE id = :id')->execute(['n' => (int)$notice['id'], 'id' => $id]);
        }
        Audit::record('update', 'erp_assemblies', $id, ['kind' => $row['kind'], 'mode' => $row['mode'], 'title' => $row['title'], 'location' => $row['location'],
            'first_call_at' => $row['first_call_at'], 'second_call_at' => $row['second_call_at'], 'urgent' => (bool)($row['urgent'] ?? false)],
            ['kind' => $f['kind'], 'mode' => $f['mode'], 'title' => $f['title'], 'location' => $f['location'], 'first_call_at' => $f['first']->format('Y-m-d H:i'),
            'second_call_at' => $f['second']?->format('Y-m-d H:i'), 'urgent' => $f['urgent'], 'changes' => $changes,
            'rectified_announcement_id' => $notice === null ? null : (int)$notice['id']]);
        return $this->find($user, $id) + ['changes' => $changes, 'rectified' => $republish,
            'notice_stale' => $row['status'] === 'draft' && $changes !== [] && ($row['notice_body'] ?? null) !== null];
    }

    /**
     * Convoca: reserva a assembleia (draft → convened) e depois publica o edital pela outbox. Se o edital
     * falhar, a assembleia volta a rascunho. O comunicado abre a própria transação (ADR 0059).
     */
    public function convene(User $user, int $id, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $assembly = $this->row($user, $id);
        if ($assembly['status'] !== 'draft') {
            throw new DomainException('Só o rascunho pode ser convocado.');
        }
        $urgent = !empty($assembly['urgent']);
        $days = $this->noticeDays((int)$assembly['condominium_id'], $urgent);
        if (new \DateTimeImmutable((string)$assembly['first_call_at']) < $now->modify('+' . $days . ' days')) {
            throw new DomainException(sprintf('O edital %ssai com pelo menos %s de antecedência: mude a data da primeira convocação.',
                $urgent ? 'de urgência ' : '', self::days($days)));
        }
        if (!$this->transition($id, 'draft', 'convened', $user, 'convened_at')) {
            throw new DomainException('A assembleia mudou enquanto você convocava. Recarregue.');
        }
        try {
            $notice = (new Announcements($this->pdo, $this->scope))->announce($user, [
                'condominium_id' => (int)$assembly['condominium_id'],
                'subject' => mb_substr('Edital de convocação: ' . $assembly['title'], 0, 120),
                // ADR 0735: o edital que a equipe ajustou no editor, ou o modelo formatado.
                'body' => ($assembly['notice_body'] ?? null) ?: self::noticeHtml($assembly, $this->items($id), $this->city((int)$assembly['condominium_id'])),
            ]);
        } catch (\Throwable $error) {
            $this->pdo->prepare("UPDATE erp_assemblies SET status = 'draft', convened_at = NULL WHERE id = :id AND status = 'convened' AND announcement_id IS NULL")->execute(['id' => $id]);
            throw $error;
        }
        $this->pdo->prepare('UPDATE erp_assemblies SET announcement_id = :n WHERE id = :id')->execute(['n' => (int)$notice['id'], 'id' => $id]);
        Audit::record('update', 'erp_assemblies', $id, ['status' => 'draft'], ['status' => 'convened', 'announcement_id' => (int)$notice['id']]);
        return $this->find($user, $id);
    }

    /** Abre a assembleia, a partir do horário da primeira convocação. */
    public function open(User $user, int $id, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $assembly = $this->row($user, $id);
        if ($assembly['status'] !== 'convened') {
            throw new DomainException('Só a assembleia convocada pode ser aberta.');
        }
        if ($now < new \DateTimeImmutable((string)$assembly['first_call_at'])) {
            throw new DomainException('A assembleia abre a partir do horário da primeira convocação.');
        }
        if (!$this->transition($id, 'convened', 'open', $user, 'opened_at', $now)) {
            throw new DomainException('A assembleia mudou enquanto você abria. Recarregue.');
        }
        Audit::record('update', 'erp_assemblies', $id, ['status' => 'convened'], ['status' => 'open']);
        return $this->find($user, $id);
    }

    /**
     * Presença (AP-088) de uma unidade ativa do condomínio. A procuração é um arquivo do Disco Virtual do
     * mesmo condomínio. A elegibilidade é conferida aqui: conta de receita vencida e não paga bloqueia o voto.
     *
     * @param array{unit_id?:mixed, attendee_name?:mixed, is_proxy?:mixed, proxy_document_id?:mixed} $input
     * @param bool $withDebt ADR 0095: o valor vencido só volta para quem tem erp.agreements.view; o direito a voto
     *                       e o motivo ("inadimplente") voltam sempre.
     */
    public function checkIn(User $user, int $id, array $input, ?\DateTimeImmutable $now = null, bool $withDebt = false): array
    {
        $now ??= new \DateTimeImmutable();
        $assembly = $this->openRow($user, $id);
        $condominium = (int)$assembly['condominium_id'];
        $unit = $this->unit($condominium, $input['unit_id'] ?? null);
        $name = Announcements::line($input['attendee_name'] ?? null, 3, 160, 'o nome de quem está presente');
        $proxy = filter_var($input['is_proxy'] ?? false, FILTER_VALIDATE_BOOL);
        $document = null;
        if ($proxy) {
            $document = filter_var($input['proxy_document_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $stmt = $this->pdo->prepare('SELECT id FROM erp_documents WHERE id = :d AND condominium_id = :c AND deleted_at IS NULL');
            $stmt->execute(['d' => $document === false ? 0 : (int)$document, 'c' => $condominium]);
            if ($document === false || $stmt->fetchColumn() === false) {
                throw new InvalidArgumentException('Anexe a procuração no Disco Virtual do condomínio e informe o arquivo.');
            }
        }
        $overdue = $this->overdueCents($condominium, (int)$unit['id'], $now->format('Y-m-d'));
        try {
            $this->pdo->prepare('INSERT INTO erp_assembly_attendance (assembly_id, unit_id, attendee_name, is_proxy, proxy_document_id, eligible, overdue_cents, checked_in_at, created_by)
                VALUES (:a, :u, :n, :p, :d, :e, :o, :t, :by)')->execute(['a' => $id, 'u' => (int)$unit['id'], 'n' => $name, 'p' => $proxy ? 1 : 0,
                'd' => $document === null ? null : (int)$document, 'e' => $overdue === 0 ? 1 : 0, 'o' => $overdue, 't' => $now->format('Y-m-d H:i:s'), 'by' => (int)$user->id]);
        } catch (\PDOException $error) {
            if ($error->getCode() === '23000') {
                throw new DomainException('Esta unidade já tem presença registrada.');
            }
            throw $error;
        }
        $attendance = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_assembly_attendance', $attendance, null, ['assembly_id' => $id, 'unit_id' => (int)$unit['id'], 'is_proxy' => $proxy, 'eligible' => $overdue === 0]);
        return ['id' => $attendance, 'unit_id' => (int)$unit['id'], 'unit_label' => (string)$unit['label'], 'is_proxy' => $proxy, 'eligible' => $overdue === 0,
            'reason' => $overdue === 0 ? null : 'inadimplente', 'overdue_cents' => $withDebt ? $overdue : null];
    }

    /** Põe um item em votação; só um por vez. */
    public function startVoting(User $user, int $id, int $itemId): array
    {
        $this->openRow($user, $id);
        $item = $this->item($id, $itemId);
        if ($item['status'] !== 'pending') {
            throw new DomainException('Este item já foi votado ou está em votação.');
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('SELECT id FROM erp_assemblies WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM erp_assembly_items WHERE assembly_id = :a AND status = 'voting'");
            $stmt->execute(['a' => $id]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new DomainException('Já há um item em votação: apure-o antes de abrir outro.');
            }
            $this->pdo->prepare("UPDATE erp_assembly_items SET status = 'voting' WHERE id = :i AND status = 'pending'")->execute(['i' => $itemId]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('update', 'erp_assembly_items', $itemId, ['status' => 'pending'], ['status' => 'voting']);
        return $this->find($user, $id);
    }

    /** Voto de uma unidade presente e quite no item em votação. */
    public function vote(User $user, int $id, int $itemId, mixed $unitId, mixed $choice): array
    {
        $assembly = $this->openRow($user, $id);
        $item = $this->item($id, $itemId);
        if ($item['status'] !== 'voting') {
            throw new DomainException('Este item não está em votação.');
        }
        if (!in_array($choice, self::CHOICES, true)) {
            throw new InvalidArgumentException('Escolha o voto: yes, no ou abstain.');
        }
        $unit = $this->unit((int)$assembly['condominium_id'], $unitId);
        $stmt = $this->pdo->prepare('SELECT eligible FROM erp_assembly_attendance WHERE assembly_id = :a AND unit_id = :u');
        $stmt->execute(['a' => $id, 'u' => (int)$unit['id']]);
        $eligible = $stmt->fetchColumn();
        if ($eligible === false) {
            throw new DomainException('A unidade não tem presença registrada.');
        }
        if ((int)$eligible !== 1) {
            throw new DomainException('Unidade com conta vencida em aberto não vota (Código Civil, art. 1.335, III).');
        }
        $weight = self::weight((string)$item['vote_basis'], $unit['ideal_fraction']);
        // ADR 0107: o item fica travado (compartilhado) até o voto gravar. A apuração trava o item com
        // exclusividade, então espera os votos em andamento e um voto que chega depois vê o item apurado.
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT status FROM erp_assembly_items WHERE id = :i LOCK IN SHARE MODE');
            $lock->execute(['i' => $itemId]);
            if ($lock->fetchColumn() !== 'voting') {
                throw new DomainException('Este item não está em votação.');
            }
            $this->pdo->prepare('INSERT INTO erp_assembly_votes (assembly_id, item_id, unit_id, choice, weight, created_by) VALUES (:a, :i, :u, :c, :w, :by)')
                ->execute(['a' => $id, 'i' => $itemId, 'u' => (int)$unit['id'], 'c' => $choice, 'w' => number_format($weight / self::SCALE, 6, '.', ''), 'by' => (int)$user->id]);
            $vote = (int)$this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($error instanceof \PDOException && $error->getCode() === '23000') {
                throw new DomainException('Esta unidade já votou neste item.');
            }
            throw $error;
        }
        Audit::record('create', 'erp_assembly_votes', $vote, null, ['assembly_id' => $id, 'item_id' => $itemId, 'unit_id' => (int)$unit['id'], 'choice' => $choice]);
        return ['id' => $vote, 'item_id' => $itemId, 'unit_id' => (int)$unit['id'], 'choice' => $choice, 'weight' => self::share($weight, (string)$item['vote_basis'])];
    }

    /** Apura o item em votação contra o total do condomínio (soma das frações ou número de unidades ativas). */
    public function closeItem(User $user, int $id, int $itemId): array
    {
        $assembly = $this->openRow($user, $id);
        $item = $this->item($id, $itemId);
        if ($item['status'] !== 'voting') {
            throw new DomainException('Este item não está em votação.');
        }
        // ADR 0107: trava o item antes de somar, para nenhum voto entrar entre a soma e a apuração.
        $this->pdo->beginTransaction();
        try {
            $lock = $this->pdo->prepare('SELECT status FROM erp_assembly_items WHERE id = :i FOR UPDATE');
            $lock->execute(['i' => $itemId]);
            if ($lock->fetchColumn() !== 'voting') {
                throw new DomainException('O item mudou enquanto você apurava. Recarregue.');
            }
            $stmt = $this->pdo->prepare('SELECT choice, ROUND(SUM(weight) * ' . self::SCALE . ') AS w, COUNT(*) AS n FROM erp_assembly_votes WHERE item_id = :i GROUP BY choice');
            $stmt->execute(['i' => $itemId]);
            $sum = ['yes' => 0, 'no' => 0, 'abstain' => 0];
            $votes = 0;
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $sum[(string)$row['choice']] = (int)$row['w'];
                $votes += (int)$row['n'];
            }
            $total = $this->totalWeight((int)$assembly['condominium_id'], (string)$item['vote_basis']);
            $result = self::decide($sum['yes'], $sum['no'], $sum['abstain'], max($total, $sum['yes'] + $sum['no'] + $sum['abstain']), (string)$item['quorum']) + ['votes' => $votes];
            $this->pdo->prepare("UPDATE erp_assembly_items SET status = 'decided', result_json = :r, decided_at = NOW() WHERE id = :i AND status = 'voting'")
                ->execute(['r' => json_encode($result, JSON_THROW_ON_ERROR), 'i' => $itemId]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('update', 'erp_assembly_items', $itemId, ['status' => 'voting'], ['status' => 'decided', 'result' => $result]);
        return $this->find($user, $id);
    }

    /** Encerra: todos os itens apurados, ata gerada com sha256. A partir daqui a assembleia não muda mais. */
    public function close(User $user, int $id, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $assembly = $this->openRow($user, $id);
        $items = $this->items($id);
        if (array_filter($items, static fn (array $i): bool => $i['status'] !== 'decided') !== []) {
            throw new DomainException('Apure todos os itens da pauta antes de encerrar.');
        }
        $assembly['closed_at'] = $now->format('Y-m-d H:i:s');
        $minutes = self::minutesText($assembly, $this->attendance($id), $items);
        $hash = hash('sha256', $minutes);
        $stmt = $this->pdo->prepare("UPDATE erp_assemblies SET status = 'closed', closed_at = :t, minutes = :m, minutes_sha256 = :h, updated_by = :u WHERE id = :id AND status = 'open'");
        $stmt->execute(['t' => $assembly['closed_at'], 'm' => $minutes, 'h' => $hash, 'u' => (int)$user->id, 'id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('A assembleia mudou enquanto você encerrava. Recarregue.');
        }
        Audit::record('update', 'erp_assemblies', $id, ['status' => 'open'], ['status' => 'closed', 'minutes_sha256' => $hash]);
        return $this->find($user, $id);
    }

    /** Cancela o rascunho ou a assembleia convocada; o edital que ainda não saiu é parado. */
    public function cancel(User $user, int $id, mixed $reason): array
    {
        $reason = Announcements::line($reason, 5, 255, 'o motivo do cancelamento');
        $assembly = $this->row($user, $id);
        if (!in_array($assembly['status'], ['draft', 'convened'], true)) {
            throw new DomainException('Só o rascunho ou a assembleia convocada podem ser cancelados.');
        }
        $stmt = $this->pdo->prepare("UPDATE erp_assemblies SET status = 'cancelled', cancel_reason = :r, updated_by = :u WHERE id = :id AND status = :s");
        $stmt->execute(['r' => $reason, 'u' => (int)$user->id, 'id' => $id, 's' => $assembly['status']]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('A assembleia mudou enquanto você cancelava. Recarregue.');
        }
        $stopped = 0;
        if ($assembly['announcement_id'] !== null) {
            try {
                $stopped = (int)((new Announcements($this->pdo, $this->scope))->cancel($user, (int)$assembly['announcement_id'], $reason)['stopped'] ?? 0);
            } catch (DomainException) {
                // o edital já estava cancelado
            }
        }
        Audit::record('update', 'erp_assemblies', $id, ['status' => $assembly['status']], ['status' => 'cancelled', 'cancel_reason' => $reason, 'notice_stopped' => $stopped]);
        return $this->find($user, $id);
    }

    /** @return array{data:list<array>, total:int} */
    /**
     * Edital do rascunho (ADR 0735): o texto que a equipe ajustou no editor, ou o modelo, para abrir no editor.
     */
    public function notice(User $user, int $id): string
    {
        $row = $this->row($user, $id);
        return ($row['notice_body'] ?? null) ?: self::noticeHtml($row, $this->items($id), $this->city((int)$row['condominium_id']));
    }

    /**
     * Grava o edital ajustado (ADR 0735). Só no rascunho: depois da convocação o edital é o comunicado publicado.
     * Vazio volta ao modelo.
     */
    public function saveNotice(User $user, int $id, mixed $body): array
    {
        $row = $this->row($user, $id);
        if ($row['status'] !== 'draft') {
            throw new DomainException('O edital só muda no rascunho. Depois de convocar, edite o comunicado do edital.');
        }
        $html = $body === null || (is_string($body) && trim(strip_tags($body)) === '') ? null
            : Announcements::richText($body, 10, Announcements::MAX_BODY, 'o texto do edital');
        $this->pdo->prepare('UPDATE erp_assemblies SET notice_body = :b, updated_by = :u WHERE id = :id AND status = \'draft\'')
            ->execute(['b' => $html, 'u' => (int)$user->id, 'id' => $id]);
        Audit::record('update', 'erp_assemblies', $id, ['notice_sha256' => hash('sha256', (string)($row['notice_body'] ?? ''))],
            ['notice_sha256' => hash('sha256', (string)$html)]);
        return $this->find($user, $id);
    }

    /**
     * Texto livre da ata (ADR 0735): observações e o que foi falado, só depois do encerramento. A ata gerada (presença
     * e votação) não muda e o código de conferência continua o dela; o texto livre fica fora do SHA-256, auditado.
     */
    public function saveMinutesNotes(User $user, int $id, mixed $notes): array
    {
        $row = $this->row($user, $id);
        if ($row['status'] !== 'closed') {
            throw new DomainException('O texto da ata entra depois de encerrar a assembleia.');
        }
        $html = $notes === null || (is_string($notes) && trim(strip_tags($notes)) === '') ? null
            : Announcements::richText($notes, 3, 20000, 'o texto da ata');
        $this->pdo->prepare('UPDATE erp_assemblies SET minutes_notes = :n, minutes_notes_by = :u, minutes_notes_at = NOW() WHERE id = :id')
            ->execute(['n' => $html, 'u' => (int)$user->id, 'id' => $id]);
        Audit::record('update', 'erp_assemblies', $id, ['minutes_notes_sha256' => hash('sha256', (string)($row['minutes_notes'] ?? ''))],
            ['minutes_notes_sha256' => hash('sha256', (string)$html)]);
        return $this->find($user, $id);
    }

    /**
     * Edital em PDF timbrado (ADR 0735): depois de convocar, o do comunicado publicado (com os anexos dele); no rascunho,
     * a prévia do texto atual.
     *
     * @return array{content:string, filename:string}
     */
    public function noticePdf(User $user, int $id): array
    {
        $row = $this->row($user, $id);
        if ($row['announcement_id'] !== null) {
            return (new Announcements($this->pdo, $this->scope))->pdf($user, (int)$row['announcement_id']);
        }
        $content = LetterheadDocument::pdf(['condominium' => (string)$row['condominium_name'], 'title' => mb_strtoupper('Edital de convocação: ' . $row['title']),
            'body_html' => $this->notice($user, $id)]);
        return ['content' => $content, 'filename' => ListDocument::filename('edital-' . $id, 'pdf')];
    }

    /**
     * Ata em PDF timbrado (ADR 0735): a ata gerada no encerramento, o texto livre da equipe, as linhas de assinatura e o
     * código de conferência.
     *
     * @return array{content:string, filename:string}
     */
    public function minutesPdf(User $user, int $id): array
    {
        $row = $this->row($user, $id);
        if ($row['status'] !== 'closed' || $row['minutes'] === null) {
            throw new DomainException('A ata sai depois de encerrar a assembleia.');
        }
        $content = LetterheadDocument::pdf(self::minutesSheet($row));
        Audit::record('read', 'erp_assemblies', $id, null, ['format' => 'minutes_pdf']);
        return ['content' => $content, 'filename' => ListDocument::filename('ata-' . $id, 'pdf', substr((string)$row['closed_at'], 0, 10))];
    }

    /** Folha da ata (regra pura, ADR 0735): ata gerada, texto livre, assinaturas e o SHA-256 da ata gerada. */
    public static function minutesSheet(array $row): array
    {
        $kind = $row['kind'] === 'ordinaria' ? 'ORDINÁRIA' : 'EXTRAORDINÁRIA';
        $body = nl2br(htmlspecialchars((string)$row['minutes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        $body = '<p>' . $body . '</p>';
        if (!empty($row['minutes_notes'])) {
            $body .= '<p><strong>Observações e o que foi tratado</strong></p>' . \Source\Support\RichText::html((string)$row['minutes_notes']);
        }
        $body .= '<p>Nada mais havendo a tratar, foi encerrada a assembleia, lavrando-se a presente ata.</p>';
        return ['condominium' => (string)($row['condominium_name'] ?? ''), 'title' => 'ATA DA ASSEMBLEIA GERAL ' . $kind,
            'date' => date('d/m/Y', (int)strtotime((string)$row['closed_at'])), 'body_html' => $body,
            'signatures' => ['Presidente da mesa', 'Secretário(a)'],
            'footnote' => 'Código de conferência da ata gerada (SHA-256): ' . (string)$row['minutes_sha256']];
    }

    /**
     * Folha da ata ou do edital para assinar com certificado digital (ADR 0828): o mesmo texto do PDF timbrado, sem as
     * linhas de assinatura à mão (quem assina entra no quadro das assinaturas digitais).
     *
     * @return array{condominium_id:int, title:string, doc:array}
     */
    public function signable(User $user, string $kind, int $id): array
    {
        $row = $this->row($user, $id);
        if ($kind === 'assembly_minutes') {
            if ($row['status'] !== 'closed' || $row['minutes'] === null) {
                throw new DomainException('A ata sai depois de encerrar a assembleia.');
            }
            $doc = self::minutesSheet($row);
            unset($doc['signatures']);
            return ['condominium_id' => (int)$row['condominium_id'], 'title' => 'Ata: ' . $row['title'], 'doc' => $doc];
        }
        if ($kind === 'assembly_notice') {
            if ($row['status'] === 'cancelled') {
                throw new DomainException('A assembleia foi cancelada.');
            }
            return ['condominium_id' => (int)$row['condominium_id'], 'title' => 'Edital: ' . $row['title'],
                'doc' => ['condominium' => (string)$row['condominium_name'], 'title' => mb_strtoupper('Edital de convocação: ' . $row['title']),
                    'body_html' => $this->notice($user, $id)]];
        }
        throw new InvalidArgumentException('Tipo de documento desconhecido.');
    }

    /**
     * Antecedência mínima do edital, em dias, do condomínio (ADR 0780): a da convenção, cadastrada no condomínio,
     * ou o padrão. Na convocação de urgência, o prazo curto (nunca maior que o normal).
     */
    public function noticeDays(int $condominium, bool $urgent): int
    {
        try {
            $stmt = $this->pdo->prepare('SELECT assembly_notice_days, assembly_urgent_notice_days FROM condominiums WHERE id = ?');
            $stmt->execute([$condominium]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (\PDOException) {
            $row = [];   // banco sem a migration 20261206_2030: vale o padrão
        }
        $normal = max(1, (int)($row['assembly_notice_days'] ?? self::MIN_NOTICE_DAYS));
        return $urgent ? min($normal, max(1, (int)($row['assembly_urgent_notice_days'] ?? self::URGENT_NOTICE_DAYS))) : $normal;
    }

    /** "1 dia", "8 dias" (regra pura). */
    public static function days(int $days): string
    {
        return $days . ($days === 1 ? ' dia' : ' dias');
    }

    /** Cidade do condomínio para o fecho do edital ("Belo Horizonte, 30 de novembro de 2026"); vazio se não houver. */
    private function city(int $condominium): string
    {
        try {
            $stmt = $this->pdo->prepare('SELECT city FROM condominiums WHERE id = ?');
            $stmt->execute([$condominium]);
            return trim((string)$stmt->fetchColumn());
        } catch (\PDOException) {
            return '';
        }
    }

    public function list(User $user, ?int $condominiumId = null): array
    {
        $ids = $this->ids($user, $condominiumId);
        if ($ids === []) {
            return ['data' => [], 'total' => 0];
        }
        $rows = $this->pdo->query('SELECT a.*, c.name AS condominium_name FROM erp_assemblies a JOIN condominiums c ON c.id = a.condominium_id
            WHERE a.condominium_id IN (' . implode(',', $ids) . ') ORDER BY a.first_call_at DESC, a.id DESC LIMIT ' . self::MAX_LIST)->fetchAll(PDO::FETCH_ASSOC);
        $data = array_map(fn (array $r): array => $this->present($r), $rows);
        return ['data' => $data, 'total' => count($data)];
    }

    public function find(User $user, int $id): array
    {
        $row = $this->row($user, $id);
        $out = $this->present($row) + ['items' => array_map(static fn (array $i): array => [
            'id' => (int)$i['id'], 'position' => (int)$i['position'], 'title' => (string)$i['title'], 'description' => $i['description'],
            'vote_basis' => (string)$i['vote_basis'], 'quorum' => (string)$i['quorum'], 'status' => (string)$i['status'],
            'result' => $i['result_json'] === null ? null : json_decode((string)$i['result_json'], true), 'decided_at' => $i['decided_at'],
        ], $this->items($id))];
        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS units, COALESCE(SUM(is_proxy), 0) AS proxies, COALESCE(SUM(eligible = 0), 0) AS blocked FROM erp_assembly_attendance WHERE assembly_id = :a');
        $stmt->execute(['a' => $id]);
        $count = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $out['attendance'] = ['units' => (int)($count['units'] ?? 0), 'proxies' => (int)($count['proxies'] ?? 0), 'without_vote' => (int)($count['blocked'] ?? 0)];
        $out['minutes'] = $row['minutes'];
        $out['minutes_sha256'] = $row['minutes_sha256'];
        $out['notice_edited'] = ($row['notice_body'] ?? null) !== null;
        $out['minutes_notes'] = ($row['minutes_notes'] ?? null) ?: null;
        $out['minutes_notes_html'] = ($row['minutes_notes'] ?? null) ? \Source\Support\RichText::html((string)$row['minutes_notes']) : null;
        $out['minutes_notes_at'] = $row['minutes_notes_at'] ?? null;
        return $out;
    }

    /**
     * Relatório de presença (AP-088): unidade, quem está presente, procuração e direito a voto.
     *
     * @param bool $withDebt ADR 0094: o valor vencido por unidade só aparece para quem tem erp.agreements.view.
     */
    public function attendanceReport(User $user, int $id, bool $withDebt = false): array
    {
        $assembly = $this->row($user, $id);
        $rows = array_map(static fn (array $a): array => [
            'unit_label' => (string)$a['unit_label'], 'attendee_name' => (string)$a['attendee_name'], 'is_proxy' => (bool)$a['is_proxy'],
            'proxy_document_id' => $a['proxy_document_id'] === null ? null : (int)$a['proxy_document_id'], 'eligible' => (bool)$a['eligible'],
            'overdue_cents' => $withDebt ? (int)$a['overdue_cents'] : null, 'checked_in_at' => (string)$a['checked_in_at'],
        ], $this->attendance($id));
        return ['assembly' => $this->present($assembly), 'rows' => $rows, 'totals' => ['units' => count($rows),
            'proxies' => count(array_filter($rows, static fn (array $r): bool => $r['is_proxy'])),
            'without_vote' => count(array_filter($rows, static fn (array $r): bool => !$r['eligible']))]];
    }

    /** Relatório de resultados (AP-092): cada item com a apuração e a ata, se fechada. */
    public function resultsReport(User $user, int $id): array
    {
        $found = $this->find($user, $id);
        $rows = array_map(static fn (array $i): array => [
            'position' => $i['position'], 'title' => $i['title'], 'vote_basis' => $i['vote_basis'], 'quorum' => $i['quorum'], 'status' => $i['status'],
            'yes' => $i['result'] === null ? null : self::share((int)$i['result']['yes'], $i['vote_basis']),
            'no' => $i['result'] === null ? null : self::share((int)$i['result']['no'], $i['vote_basis']),
            'abstain' => $i['result'] === null ? null : self::share((int)$i['result']['abstain'], $i['vote_basis']),
            'total' => $i['result'] === null ? null : self::share((int)$i['result']['total'], $i['vote_basis']),
            'votes' => $i['result']['votes'] ?? null, 'approved' => $i['result']['approved'] ?? null,
        ], $found['items']);
        return ['assembly' => array_diff_key($found, ['items' => 1]), 'rows' => $rows];
    }

    /**
     * Tabela do CSV (regra pura); cada célula de texto passa por CollectionReports::csvCell (ADR 0081).
     *
     * @return array{header:list<string>, rows:list<list<string>>}
     */
    public static function csvTable(string $kind, array $report): array
    {
        $columns = match ($kind) {
            'attendance' => ['Unidade' => 'unit_label', 'Presente' => 'attendee_name', 'Procuração' => 'is_proxy', 'Vota' => 'eligible',
                'Vencido (centavos)' => 'overdue_cents', 'Entrada' => 'checked_in_at'],
            'results' => ['Item' => 'position', 'Título' => 'title', 'Base' => 'vote_basis', 'Quórum' => 'quorum', 'Situação' => 'status',
                'Sim' => 'yes', 'Não' => 'no', 'Abstenção' => 'abstain', 'Total' => 'total', 'Votos' => 'votes', 'Aprovado' => 'approved'],
            default => throw new InvalidArgumentException('Relatório inválido.'),
        };
        $rows = [];
        foreach ($report['rows'] as $row) {
            $rows[] = array_map(static function (string $key) use ($row): string {
                $value = $row[$key] ?? null;
                return CollectionReports::csvCell(is_bool($value) ? ($value ? 'sim' : 'não') : (string)($value ?? ''));
            }, array_values($columns));
        }
        return ['header' => array_keys($columns), 'rows' => $rows];
    }

    /** Muda a situação só se ainda estiver na esperada (sem corrida entre duas abas). */
    private function transition(int $id, string $from, string $to, User $user, string $stamp, ?\DateTimeImmutable $at = null): bool
    {
        $stmt = $this->pdo->prepare("UPDATE erp_assemblies SET status = :to, {$stamp} = :t, updated_by = :u WHERE id = :id AND status = :from");
        $stmt->execute(['to' => $to, 't' => ($at ?? new \DateTimeImmutable())->format('Y-m-d H:i:s'), 'u' => (int)$user->id, 'id' => $id, 'from' => $from]);
        return $stmt->rowCount() === 1;
    }

    /** Soma, em centavos, das receitas da unidade vencidas antes de $asOf e não pagas (a mesma base do ADR 0039). */
    public function overdueCents(int $condominium, int $unit, string $asOf): int
    {
        $stmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount_cents), 0) FROM erp_entries WHERE condominium_id = :c AND unit_id = :u AND nature = 'receita'
            AND status = 'active' AND deleted_at IS NULL AND paid_on IS NULL AND due_on < :d");
        $stmt->execute(['c' => $condominium, 'u' => $unit, 'd' => $asOf]);
        return (int)$stmt->fetchColumn();
    }

    /** Total do condomínio em milionésimos: soma das frações ideais ou número de unidades ativas. */
    public function totalWeight(int $condominium, string $basis): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS n, ROUND(COALESCE(SUM(ideal_fraction), 0) * " . self::SCALE . ") AS f FROM erp_units
            WHERE condominium_id = :c AND deleted_at IS NULL AND status = 'active'");
        $stmt->execute(['c' => $condominium]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return $basis === 'unit' ? (int)($row['n'] ?? 0) * self::SCALE : (int)($row['f'] ?? 0);
    }

    private function unit(int $condominium, mixed $value): array
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $stmt = $this->pdo->prepare("SELECT id, label, ideal_fraction FROM erp_units WHERE id = :id AND condominium_id = :c AND deleted_at IS NULL AND status = 'active'");
        $stmt->execute(['id' => $id === false ? 0 : (int)$id, 'c' => $condominium]);
        $unit = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($unit)) {
            throw new InvalidArgumentException('Unidade não encontrada ativa neste condomínio.');
        }
        return $unit;
    }

    private function item(int $assembly, int $itemId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_assembly_items WHERE id = :i AND assembly_id = :a');
        $stmt->execute(['i' => $itemId, 'a' => $assembly]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($item)) {
            throw new RegistryNotFound();
        }
        return $item;
    }

    /** @return list<array> */
    private function items(int $assembly): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_assembly_items WHERE assembly_id = :a ORDER BY position');
        $stmt->execute(['a' => $assembly]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array> */
    private function attendance(int $assembly): array
    {
        $stmt = $this->pdo->prepare('SELECT t.*, u.label AS unit_label FROM erp_assembly_attendance t JOIN erp_units u ON u.id = t.unit_id
            WHERE t.assembly_id = :a ORDER BY u.label, t.id LIMIT ' . self::MAX_ATTENDANCE);
        $stmt->execute(['a' => $assembly]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function openRow(User $user, int $id): array
    {
        $row = $this->row($user, $id);
        if ($row['status'] !== 'open') {
            throw new DomainException($row['status'] === 'closed' ? 'A assembleia está encerrada: a ata não muda mais.' : 'A assembleia não está aberta.');
        }
        return $row;
    }

    private function condominium(User $user, mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || !$this->scope->canAccess($user, (int)$id)) {
            throw new RegistryNotFound();
        }
        return (int)$id;
    }

    private function row(User $user, int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT a.*, c.name AS condominium_name FROM erp_assemblies a JOIN condominiums c ON c.id = a.condominium_id WHERE a.id = :id');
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

    private function present(array $r): array
    {
        return [
            'id' => (int)$r['id'], 'condominium_id' => (int)$r['condominium_id'], 'condominium_name' => $r['condominium_name'] ?? null,
            'kind' => (string)$r['kind'], 'mode' => (string)$r['mode'], 'urgent' => !empty($r['urgent']),
            'urgent_reason' => ($r['urgent_reason'] ?? null) ?: null, 'title' => (string)$r['title'], 'location' => (string)$r['location'],
            'first_call_at' => (string)$r['first_call_at'], 'second_call_at' => $r['second_call_at'], 'status' => (string)$r['status'],
            'announcement_id' => $r['announcement_id'] === null ? null : (int)$r['announcement_id'], 'convened_at' => $r['convened_at'],
            'opened_at' => $r['opened_at'], 'closed_at' => $r['closed_at'], 'cancel_reason' => $r['cancel_reason'],
        ];
    }

    /** @return list<array{id:int, label:string}> unidades ativas do condomínio ainda sem presença na assembleia */
    public function absentUnits(int $condominium, int $assembly): array
    {
        $stmt = $this->pdo->prepare("SELECT u.id, u.label FROM erp_units u WHERE u.condominium_id = :c AND u.deleted_at IS NULL AND u.status = 'active'
            AND NOT EXISTS (SELECT 1 FROM erp_assembly_attendance t WHERE t.assembly_id = :a AND t.unit_id = u.id) ORDER BY u.label LIMIT " . self::MAX_ATTENDANCE);
        $stmt->execute(['c' => $condominium, 'a' => $assembly]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'label' => (string)$r['label']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array{id:int, label:string}> arquivos do Disco Virtual do condomínio, para a procuração */
    public function documents(int $condominium): array
    {
        $stmt = $this->pdo->prepare('SELECT id, title FROM erp_documents WHERE condominium_id = :c AND deleted_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 200');
        $stmt->execute(['c' => $condominium]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'label' => (string)$r['title']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Unidades presentes com direito a voto e se já votaram no item em votação.
     *
     * @return list<array{id:int, label:string, voted:bool}>
     */
    public function voters(int $assembly, ?int $item): array
    {
        $stmt = $this->pdo->prepare('SELECT u.id, u.label, EXISTS (SELECT 1 FROM erp_assembly_votes v WHERE v.item_id = :i AND v.unit_id = u.id) AS voted
            FROM erp_assembly_attendance t JOIN erp_units u ON u.id = t.unit_id WHERE t.assembly_id = :a AND t.eligible = 1 ORDER BY u.label LIMIT ' . self::MAX_ATTENDANCE);
        $stmt->execute(['a' => $assembly, 'i' => $item ?? 0]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'label' => (string)$r['label'], 'voted' => (bool)$r['voted']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }
}

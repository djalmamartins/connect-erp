<?php

declare(strict_types=1);

namespace Source\Services\Talk;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Support\TicketError;
use Source\Support\AppLogger;
use Source\Support\Audit;

/**
 * Enquetes dos grupos do WhatsApp feitas pelo Connect Talk, guardadas como prova (ADR 0831, escopo polls.write).
 *
 * Pedido do Djalma (11/12/2026): ao criar a enquete no grupo, ligar à votação do ERP para registrar e guardar os
 * votos "em caso de necessidade". Escolha dele no cartão: **registro de prova**, ligado à assembleia e ao item da
 * pauta, que NÃO entra na apuração oficial (erp_assembly_votes): o WhatsApp não confirma a unidade de quem votou,
 * nem presença, procuração ou inadimplência. Cada voto, e cada troca de voto, vira uma linha nova com o hash do que
 * chegou; nada é apagado nem alterado. O telefone é ligado à pessoa e à unidade quando acha no condomínio da enquete.
 */
final class TalkPolls
{
    public const MIN_OPTIONS = 2;
    public const MAX_OPTIONS = 12;
    public const MAX_VOTES = 200;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * Assembleias do condomínio que ainda não encerraram (rascunho, convocada, aberta), com os itens da pauta, para o
     * Talk escolher a que a enquete fica ligada.
     *
     * @return list<array{id:int, title:string, status:string, first_call_at:string, items:list<array{id:int, position:int, title:string}>}>
     */
    public function assemblies(?User $agent, int $condominiumId): array
    {
        $this->assertCondominium($agent, $condominiumId);
        $stmt = $this->pdo->prepare("SELECT id, title, status, first_call_at FROM erp_assemblies
            WHERE condominium_id = ? AND status IN ('draft', 'convened', 'open') ORDER BY first_call_at DESC, id DESC LIMIT 30");
        $stmt->execute([$condominiumId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($rows), '?'));
        $items = $this->pdo->prepare("SELECT id, assembly_id, position, title FROM erp_assembly_items WHERE assembly_id IN ({$marks}) ORDER BY assembly_id, position");
        $items->execute(array_map(static fn (array $r): int => (int)$r['id'], $rows));
        $byAssembly = [];
        foreach ($items->fetchAll(PDO::FETCH_ASSOC) as $i) {
            $byAssembly[(int)$i['assembly_id']][] = ['id' => (int)$i['id'], 'position' => (int)$i['position'], 'title' => (string)$i['title']];
        }
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'title' => (string)$r['title'], 'status' => (string)$r['status'],
            'first_call_at' => (string)$r['first_call_at'], 'items' => $byAssembly[(int)$r['id']] ?? []], $rows);
    }

    /**
     * Registra a enquete que o Talk mandou no grupo. Idempotente por talk_poll_id: a segunda vez devolve a mesma.
     *
     * @return array{created:bool, poll:array{id:int, talk_poll_id:int}}
     * @throws TicketError
     */
    public function register(?User $agent, array $input): array
    {
        $talkId = self::positive($input['talk_poll_id'] ?? null, 'talk_poll_id', 'Informe o id da enquete no Talk.');
        $existing = $this->pdo->prepare('SELECT id, condominium_id FROM erp_talk_polls WHERE talk_poll_id = ?');
        $existing->execute([$talkId]);
        if (is_array($row = $existing->fetch(PDO::FETCH_ASSOC))) {
            $this->assertCondominium($agent, (int)$row['condominium_id']);
            return ['created' => false, 'poll' => ['id' => (int)$row['id'], 'talk_poll_id' => $talkId]];
        }
        $condominium = self::positive($input['condominium_id'] ?? null, 'condominium_id', 'Escolha o condomínio do grupo.');
        $this->assertCondominium($agent, $condominium);
        $assembly = isset($input['assembly_id']) && $input['assembly_id'] !== null && $input['assembly_id'] !== ''
            ? self::positive($input['assembly_id'], 'assembly_id', 'Assembleia inválida.') : null;
        $item = isset($input['item_id']) && $input['item_id'] !== null && $input['item_id'] !== ''
            ? self::positive($input['item_id'], 'item_id', 'Item da pauta inválido.') : null;
        if ($assembly === null) {
            throw new TicketError('assembly_id', 'Escolha a assembleia a que a enquete fica ligada.');
        }
        $check = $this->pdo->prepare('SELECT condominium_id FROM erp_assemblies WHERE id = ?');
        $check->execute([$assembly]);
        if ((int)$check->fetchColumn() !== $condominium) {
            throw new TicketError('assembly_id', 'Assembleia não encontrada neste condomínio.', 404);
        }
        if ($item !== null) {
            $check = $this->pdo->prepare('SELECT assembly_id FROM erp_assembly_items WHERE id = ?');
            $check->execute([$item]);
            if ((int)$check->fetchColumn() !== $assembly) {
                throw new TicketError('item_id', 'Item da pauta não é desta assembleia.', 404);
            }
        }
        $question = self::text($input['question'] ?? null, 255);
        if ($question === null) {
            throw new TicketError('question', 'Informe a pergunta da enquete.');
        }
        $options = self::options($input['options'] ?? null);
        if (count($options) < self::MIN_OPTIONS || count($options) > self::MAX_OPTIONS) {
            throw new TicketError('options', 'A enquete precisa de 2 a 12 opções diferentes, com até 100 caracteres cada.');
        }
        $sentAt = self::stamp($input['sent_at'] ?? null) ?? date('Y-m-d H:i:s');
        $this->pdo->prepare('INSERT INTO erp_talk_polls (condominium_id, assembly_id, item_id, talk_poll_id, group_name, question, options_json, multiple, created_by_name, sent_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$condominium, $assembly, $item, $talkId, self::text($input['group_name'] ?? null, 150), $question,
            json_encode($options, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), !empty($input['multiple']) ? 1 : 0, self::text($input['created_by_name'] ?? null, 160),
            $sentAt, $agent !== null ? (int)$agent->id : null]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_talk_polls', $id, null, ['talk_poll_id' => $talkId, 'condominium_id' => $condominium, 'assembly_id' => $assembly, 'item_id' => $item, 'question' => $question]);
        return ['created' => true, 'poll' => ['id' => $id, 'talk_poll_id' => $talkId]];
    }

    /**
     * Guarda os votos que chegaram no WhatsApp. Idempotente por talk_vote_id; voto repetido conta em duplicates.
     *
     * @param list<array<string,mixed>> $votes
     * @return array{received:int, duplicates:int}
     * @throws TicketError
     */
    public function votes(?User $agent, int $talkPollId, mixed $votes): array
    {
        $poll = $this->poll($talkPollId);
        $this->assertCondominium($agent, (int)$poll['condominium_id']);
        if (!is_array($votes) || $votes === [] || count($votes) > self::MAX_VOTES || !array_is_list($votes)) {
            throw new TicketError('votes', 'Mande de 1 a 200 votos.');
        }
        $allowed = json_decode((string)$poll['options_json'], true) ?: [];
        $clean = [];
        foreach ($votes as $n => $v) {
            if (!is_array($v)) {
                throw new TicketError('votes', "Voto {$n} inválido.");
            }
            $voteId = self::positive($v['talk_vote_id'] ?? null, 'votes', "Voto {$n} sem talk_vote_id.");
            $jid = self::text($v['voter_jid'] ?? null, 80);
            if ($jid === null) {
                throw new TicketError('votes', "Voto {$n} sem quem votou.");
            }
            $chosen = self::options($v['options'] ?? []);
            if (array_diff($chosen, $allowed) !== []) {
                throw new TicketError('votes', "Voto {$n} com opção que não é da enquete.");
            }
            if ((int)$poll['multiple'] === 0 && count($chosen) > 1) {
                throw new TicketError('votes', "Voto {$n} com mais de uma opção numa enquete de escolha única.");
            }
            $phone = preg_replace('/\D/', '', (string)($v['voter_phone'] ?? '')) ?: null;
            $clean[] = ['id' => $voteId, 'jid' => $jid, 'phone' => $phone !== null && strlen($phone) >= 10 && strlen($phone) <= 13 ? $phone : null,
                'name' => self::text($v['voter_name'] ?? null, 160), 'options' => $chosen, 'at' => self::stamp($v['voted_at'] ?? null) ?? date('Y-m-d H:i:s')];
        }
        $insert = $this->pdo->prepare('INSERT IGNORE INTO erp_talk_poll_votes (poll_id, talk_vote_id, voter_jid, voter_phone, voter_name, resident_id, unit_id, unit_label, options_json, voted_at, evidence_sha256)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $received = 0;
        foreach ($clean as $v) {
            $who = $v['phone'] !== null ? $this->resident((int)$poll['condominium_id'], $v['phone']) : null;
            $options = json_encode($v['options'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $hash = hash('sha256', json_encode([(int)$poll['talk_poll_id'], $v['id'], $v['jid'], $v['phone'], $v['options'], $v['at']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $insert->execute([(int)$poll['id'], $v['id'], $v['jid'], $v['phone'], $v['name'], $who['id'] ?? null, $who['unit_id'] ?? null, $who['unit'] ?? null, $options, $v['at'], $hash]);
            $received += $insert->rowCount();
        }
        AppLogger::log('info', 'Connect Talk registrou votos de enquete', ['event_type' => 'talk_poll_votes', 'origin' => 'talk',
            'poll_id' => (int)$poll['id'], 'received' => $received, 'duplicates' => count($clean) - $received], 'integration');
        return ['received' => $received, 'duplicates' => count($clean) - $received];
    }

    /**
     * Enquetes ligadas à assembleia, para a tela (quem pode ver a assembleia vê). Placar com o último voto de cada
     * pessoa e o histórico inteiro, do mais antigo ao mais novo.
     *
     * @return list<array<string,mixed>>
     */
    public function forAssembly(int $assemblyId): array
    {
        $stmt = $this->pdo->prepare('SELECT p.*, i.position AS item_position, i.title AS item_title FROM erp_talk_polls p
            LEFT JOIN erp_assembly_items i ON i.id = p.item_id WHERE p.assembly_id = ? ORDER BY p.sent_at, p.id');
        $stmt->execute([$assemblyId]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $votes = $this->pdo->prepare('SELECT voter_jid, voter_phone, voter_name, unit_label, options_json, voted_at, evidence_sha256
                FROM erp_talk_poll_votes WHERE poll_id = ? ORDER BY voted_at, id');
            $votes->execute([(int)$p['id']]);
            $history = array_map(static fn (array $v): array => ['voter' => (string)($v['voter_name'] ?? ''), 'phone' => $v['voter_phone'],
                'jid' => (string)$v['voter_jid'], 'unit' => $v['unit_label'], 'options' => json_decode((string)$v['options_json'], true) ?: [],
                'voted_at' => (string)$v['voted_at'], 'hash' => (string)$v['evidence_sha256']], $votes->fetchAll(PDO::FETCH_ASSOC));
            $options = json_decode((string)$p['options_json'], true) ?: [];
            $out[] = ['id' => (int)$p['id'], 'question' => (string)$p['question'], 'options' => $options, 'multiple' => (bool)$p['multiple'],
                'group_name' => $p['group_name'], 'created_by_name' => $p['created_by_name'], 'sent_at' => (string)$p['sent_at'],
                'item' => $p['item_id'] !== null ? ['position' => (int)$p['item_position'], 'title' => (string)$p['item_title']] : null,
                'tally' => self::tally($options, $history), 'history' => $history];
        }
        return $out;
    }

    /**
     * Placar (regra pura): vale o último voto de cada pessoa; quem tirou o voto (lista vazia) não conta.
     *
     * @param list<string> $options
     * @param list<array{jid:string, options:list<string>}> $history em ordem de chegada
     * @return array{voters:int, options:array<string,int>}
     */
    public static function tally(array $options, array $history): array
    {
        $last = [];
        foreach ($history as $v) {
            $last[$v['jid']] = $v['options'];
        }
        $count = array_fill_keys($options, 0);
        $voters = 0;
        foreach ($last as $chosen) {
            if ($chosen === []) {
                continue;
            }
            $voters++;
            foreach ($chosen as $o) {
                if (array_key_exists($o, $count)) {
                    $count[$o]++;
                }
            }
        }
        return ['voters' => $voters, 'options' => $count];
    }

    // ------------------------------------------------------------------ internos

    private function poll(int $talkPollId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_talk_polls WHERE talk_poll_id = ?');
        $stmt->execute([$talkPollId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new TicketError('id', 'Enquete não registrada no ERP.', 404);
        }
        return $row;
    }

    private function assertCondominium(?User $agent, int $id): void
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM condominiums WHERE id = ? AND status = 'active'");
        $stmt->execute([$id]);
        if ($stmt->fetchColumn() === false || ($agent !== null && !$this->scope->canAccess($agent, $id))) {
            throw new TicketError('condominium_id', 'Condomínio não encontrado.', 404);
        }
    }

    /** Pessoa ativa do condomínio com este telefone (o vínculo mais recente). @return ?array{id:int, unit_id:?int, unit:?string} */
    private function resident(int $condominiumId, string $phone): ?array
    {
        $variants = TalkHelpdesk::phoneVariants($phone);
        if ($variants === []) {
            return null;
        }
        $marks = implode(',', array_fill(0, count($variants), '?'));
        $stmt = $this->pdo->prepare("SELECT r.id, r.unit_id, COALESCE(u.label, r.unit_label) AS unit FROM erp_residents r
            LEFT JOIN erp_units u ON u.id = r.unit_id AND u.deleted_at IS NULL
            WHERE r.condominium_id = ? AND r.phone IN ({$marks}) AND r.status = 'active' AND r.deleted_at IS NULL ORDER BY r.id DESC LIMIT 1");
        $stmt->execute([$condominiumId, ...$variants]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? ['id' => (int)$row['id'], 'unit_id' => $row['unit_id'] !== null ? (int)$row['unit_id'] : null,
            'unit' => $row['unit'] !== null && $row['unit'] !== '' ? mb_substr((string)$row['unit'], 0, 80) : null] : null;
    }

    private static function positive(mixed $value, string $field, string $message): int
    {
        $n = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($n === false) {
            throw new TicketError($field, $message);
        }
        return (int)$n;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', (string)$value) ?? '');
        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    /** @return list<string> opções sem repetir, com até 100 caracteres */
    private static function options(mixed $value): array
    {
        if (!is_array($value)) {
            throw new TicketError('options', 'Opções inválidas.');
        }
        $out = [];
        foreach ($value as $o) {
            if (!is_scalar($o)) {
                throw new TicketError('options', 'Opções inválidas.');
            }
            $t = trim((string)$o);
            if ($t === '') {
                continue;
            }
            if (mb_strlen($t) > 100) {
                throw new TicketError('options', 'Cada opção pode ter até 100 caracteres.');
            }
            $out[] = $t;
        }
        return array_values(array_unique($out));
    }

    private static function stamp(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        } catch (\Exception) {
            return null;
        }
    }
}

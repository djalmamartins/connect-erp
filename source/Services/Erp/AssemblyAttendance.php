<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Support\Audit;

/**
 * Lista de presença da assembleia (ADR 0825), sobre a assembleia do ADR 0088:
 *  - lista para assinar (presencial e híbrida): uma linha por proprietário e inquilino de cada unidade, com espaço para
 *    a assinatura e os dados da assembleia no alto;
 *  - presença pelo Google Meet (virtual e híbrida): o relatório de presença do Meet é enviado em CSV, cada participante
 *    é ligado ao morador pelo e-mail ou pelo nome (a equipe corrige o que não ligou), e a lista sai no modelo da ata
 *    online com Data, Hora, Tempo de chamada e Votação. A unidade ligada pode virar presença da assembleia aberta.
 * O escopo do condomínio é conferido pelo serviço da assembleia (find), antes de qualquer leitura.
 */
final class AssemblyAttendance
{
    private PDO $pdo;
    private CondominiumScope $scope;
    private Assemblies $assemblies;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->assemblies = new Assemblies($this->pdo, $this->scope);
    }

    /** Assembleia aceita o relatório do Meet? (regra pura): virtual ou híbrida, aberta ou encerrada. */
    public static function acceptsMeet(array $assembly): bool
    {
        return in_array($assembly['mode'] ?? '', ['virtual', 'hibrida'], true) && in_array($assembly['status'] ?? '', ['open', 'closed'], true);
    }

    /** Lista para assinar existe? (regra pura): qualquer formato, menos cancelada. */
    public static function hasSignatureSheet(array $assembly): bool
    {
        return ($assembly['status'] ?? '') !== 'cancelled';
    }

    /** @return array{content:string, filename:string} */
    public function signaturePdf(User $user, int $id): array
    {
        $assembly = $this->assemblies->find($user, $id);
        if (!self::hasSignatureSheet($assembly)) {
            throw new DomainException('Assembleia cancelada não tem lista de presença.');
        }
        $condominium = (int)$assembly['condominium_id'];
        $groups = self::groups($this->units($condominium), $this->people($condominium), [], false);
        $doc = ['title' => AssemblyAttendanceSheet::title($assembly, 'sign', $this->cnpj($condominium), (string)$assembly['first_call_at']),
            'facts' => self::facts($assembly), 'groups' => $groups, 'signatures' => ['Presidente da mesa', 'Secretário(a)']];
        Audit::record('read', 'erp_assemblies', $id, null, ['format' => 'attendance_sign_pdf']);
        return ['content' => AssemblyAttendanceSheet::pdf($doc, 'sign'), 'filename' => ListDocument::filename('lista-de-presenca-' . $id, 'pdf', substr((string)$assembly['first_call_at'], 0, 10))];
    }

    /** @return array{content:string, filename:string} */
    public function onlinePdf(User $user, int $id): array
    {
        $assembly = $this->assemblies->find($user, $id);
        $report = $this->onlineRows($assembly);
        if ($report === []) {
            throw new DomainException('Envie o relatório de presença do Meet antes de gerar a lista.');
        }
        $condominium = (int)$assembly['condominium_id'];
        $voted = $this->votedUnits($id);
        $groups = self::groups($this->units($condominium), $this->people($condominium), $report, true, $voted, $this->hasVotes($id));
        $date = (string)($assembly['opened_at'] ?? $assembly['first_call_at']);
        $doc = ['title' => AssemblyAttendanceSheet::title($assembly, 'online', $this->cnpj($condominium), $date),
            'facts' => [], 'groups' => $groups, 'signatures' => ['Presidente da mesa', 'Secretário(a)']];
        Audit::record('read', 'erp_assemblies', $id, null, ['format' => 'attendance_online_pdf']);
        return ['content' => AssemblyAttendanceSheet::pdf($doc, 'online'), 'filename' => ListDocument::filename('lista-de-presenca-online-' . $id, 'pdf', substr($date, 0, 10))];
    }

    /**
     * Grava o relatório do Meet (troca o anterior). Só assembleia virtual ou híbrida, aberta ou encerrada.
     *
     * @return array{participants:int, linked:int, unlinked:int}
     */
    public function import(User $user, int $id, mixed $content): array
    {
        $assembly = $this->assemblies->find($user, $id);
        if (!self::acceptsMeet($assembly)) {
            throw new DomainException('O relatório do Meet entra na assembleia virtual ou híbrida, depois de aberta.');
        }
        if (!is_string($content) || trim($content) === '') {
            throw new InvalidArgumentException('Escolha o arquivo do relatório de presença do Meet (CSV).');
        }
        $day = substr((string)($assembly['opened_at'] ?? $assembly['first_call_at']), 0, 10);
        $rows = MeetAttendanceFile::parse($content, $day);
        $residents = $this->residents((int)$assembly['condominium_id']);
        $linked = 0;
        $this->pdo->beginTransaction();
        try {
            $before = (int)$this->pdo->query('SELECT COUNT(*) FROM erp_assembly_online_attendance WHERE assembly_id = ' . $id)->fetchColumn();
            $this->pdo->prepare('DELETE FROM erp_assembly_online_attendance WHERE assembly_id = ?')->execute([$id]);
            $insert = $this->pdo->prepare('INSERT INTO erp_assembly_online_attendance (assembly_id, participant_name, email, resident_id, unit_id, match_reason,
                joined_at, left_at, duration_seconds, sessions, created_by, updated_by) VALUES (:a, :n, :e, :r, :u, :m, :j, :l, :d, :s, :by, :by)');
            foreach ($rows as $row) {
                $match = MeetAttendanceFile::match($row, $residents);
                $linked += $match === null ? 0 : 1;
                $insert->execute(['a' => $id, 'n' => $row['name'], 'e' => $row['email'], 'r' => $match['resident_id'] ?? null, 'u' => $match['unit_id'] ?? null,
                    'm' => $match['reason'] ?? null, 'j' => $row['joined_at'], 'l' => $row['left_at'], 'd' => $row['duration_seconds'],
                    's' => min(65535, $row['sessions']), 'by' => (int)$user->id]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        Audit::record('import', 'erp_assembly_online_attendance', $id, $before > 0 ? ['participants' => $before] : null,
            ['assembly_id' => $id, 'participants' => count($rows), 'linked' => $linked]);
        return ['participants' => count($rows), 'linked' => $linked, 'unlinked' => count($rows) - $linked];
    }

    /**
     * Liga (ou desliga) um participante: ao morador (a unidade vem dele) ou só à unidade (procurador, por exemplo).
     *
     * @param array{resident_id?:mixed, unit_id?:mixed} $input
     */
    public function link(User $user, int $id, int $rowId, array $input): array
    {
        $assembly = $this->assemblies->find($user, $id);
        if (!self::acceptsMeet($assembly)) {
            throw new DomainException('O relatório do Meet entra na assembleia virtual ou híbrida, depois de aberta.');
        }
        $condominium = (int)$assembly['condominium_id'];
        $stmt = $this->pdo->prepare('SELECT * FROM erp_assembly_online_attendance WHERE id = ? AND assembly_id = ?');
        $stmt->execute([$rowId, $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new \Source\Services\Erp\Registry\RegistryNotFound();
        }
        $resident = filter_var($input['resident_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $unit = filter_var($input['unit_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $residentId = null;
        $unitId = null;
        if ($resident !== false && $resident !== null) {
            $found = array_values(array_filter($this->residents($condominium), static fn (array $r): bool => $r['id'] === (int)$resident));
            if ($found === []) {
                throw new InvalidArgumentException('Morador não encontrado neste condomínio.');
            }
            [$residentId, $unitId] = [$found[0]['id'], $found[0]['unit_id']];
        } elseif ($unit !== false && $unit !== null) {
            $found = array_values(array_filter($this->units($condominium), static fn (array $u): bool => $u['id'] === (int)$unit));
            if ($found === []) {
                throw new InvalidArgumentException('Unidade não encontrada ativa neste condomínio.');
            }
            $unitId = $found[0]['id'];
        }
        $this->pdo->prepare("UPDATE erp_assembly_online_attendance SET resident_id = :r, unit_id = :u, match_reason = :m, updated_by = :by WHERE id = :id")
            ->execute(['r' => $residentId, 'u' => $unitId, 'm' => $unitId === null ? null : 'manual', 'by' => (int)$user->id, 'id' => $rowId]);
        Audit::record('update', 'erp_assembly_online_attendance', $rowId, ['resident_id' => $row['resident_id'], 'unit_id' => $row['unit_id']],
            ['resident_id' => $residentId, 'unit_id' => $unitId]);
        return ['id' => $rowId, 'resident_id' => $residentId, 'unit_id' => $unitId];
    }

    /**
     * Registra a presença da assembleia aberta para cada unidade ligada no Meet que ainda não tem presença, com o nome
     * do participante (o direito a voto é conferido como no registro à mão).
     *
     * @return array{registered:int, already:int}
     */
    public function checkInLinked(User $user, int $id): array
    {
        $assembly = $this->assemblies->find($user, $id);
        if ($assembly['status'] !== 'open') {
            throw new DomainException('A presença entra com a assembleia aberta.');
        }
        $stmt = $this->pdo->prepare('SELECT o.unit_id, o.participant_name, r.name AS resident_name FROM erp_assembly_online_attendance o
            LEFT JOIN erp_residents r ON r.id = o.resident_id WHERE o.assembly_id = ? AND o.unit_id IS NOT NULL ORDER BY o.joined_at IS NULL, o.joined_at, o.id');
        $stmt->execute([$id]);
        $units = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $units[(int)$r['unit_id']] ??= (string)($r['resident_name'] ?: $r['participant_name']);
        }
        $present = $this->pdo->prepare('SELECT unit_id FROM erp_assembly_attendance WHERE assembly_id = ?');
        $present->execute([$id]);
        $already = array_map('intval', $present->fetchAll(PDO::FETCH_COLUMN));
        $registered = 0;
        foreach ($units as $unit => $name) {
            if (in_array($unit, $already, true)) {
                continue;
            }
            $this->assemblies->checkIn($user, $id, ['unit_id' => $unit, 'attendee_name' => mb_strlen($name) >= 3 ? $name : 'Participante ' . $name]);
            $registered++;
        }
        return ['registered' => $registered, 'already' => count(array_intersect(array_keys($units), $already))];
    }

    /**
     * Participantes do Meet para a tela, com a unidade, o morador, a presença registrada e os votos da unidade.
     *
     * @return array{rows:list<array>, totals:array{participants:int, linked:int, unlinked:int, seconds:int}, items_voted:int, residents:list<array>, units:list<array>}
     */
    public function onlineReport(User $user, int $id): array
    {
        $assembly = $this->assemblies->find($user, $id);
        $condominium = (int)$assembly['condominium_id'];
        $rows = $this->onlineRows($assembly);
        $votes = $this->votedUnits($id);
        $present = $this->pdo->prepare('SELECT unit_id FROM erp_assembly_attendance WHERE assembly_id = ?');
        $present->execute([$id]);
        $presentUnits = array_map('intval', $present->fetchAll(PDO::FETCH_COLUMN));
        $out = array_map(static fn (array $r): array => $r + ['votes' => $r['unit_id'] === null ? 0 : ($votes[$r['unit_id']] ?? 0),
            'checked_in' => $r['unit_id'] !== null && in_array($r['unit_id'], $presentUnits, true)], $rows);
        $linked = count(array_filter($out, static fn (array $r): bool => $r['unit_id'] !== null));
        return ['rows' => $out, 'totals' => ['participants' => count($out), 'linked' => $linked, 'unlinked' => count($out) - $linked,
            'seconds' => array_sum(array_column($out, 'duration_seconds'))], 'items_voted' => $this->itemsVoted($id),
            'residents' => array_map(static fn (array $r): array => ['id' => $r['id'], 'label' => $r['unit_label'] . ' · ' . $r['name']
                . (isset(AssemblyAttendanceSheet::TAGS[$r['relationship']]) ? ' (' . AssemblyAttendanceSheet::TAGS[$r['relationship']] . ')' : '')], $this->residents($condominium)),
            'units' => array_map(static fn (array $u): array => ['id' => $u['id'], 'label' => $u['label']], $this->units($condominium))];
    }

    /**
     * Tabela do CSV/Excel/PDF genérico da presença online (regra pura).
     *
     * @return array{header:list<string>, rows:list<list<string>>}
     */
    public static function csvTable(array $report): array
    {
        $rows = [];
        foreach ($report['rows'] as $r) {
            $rows[] = array_map(static fn (string $v): string => CollectionReports::csvCell($v), [
                (string)($r['unit_label'] ?? ''), (string)($r['resident_name'] ?? ''), $r['participant_name'], (string)($r['email'] ?? ''),
                $r['joined_at'] === null ? '' : date('d/m/Y H:i', (int)strtotime($r['joined_at'])),
                $r['left_at'] === null ? '' : date('d/m/Y H:i', (int)strtotime($r['left_at'])),
                MeetAttendanceFile::clock((int)$r['duration_seconds']), (string)$r['sessions'], $r['checked_in'] ? 'sim' : 'não', (string)$r['votes'],
            ]);
        }
        return ['header' => ['Unidade', 'Morador', 'Nome no Meet', 'E-mail', 'Entrada', 'Saída', 'Tempo de chamada', 'Entradas', 'Presença registrada', 'Votos'],
            'rows' => $rows];
    }

    /**
     * Grupos da folha (regra pura): unidades por bloco, uma linha por proprietário e inquilino (ou uma em branco), com
     * os dados do Meet na lista online; participante ligado só à unidade entra embaixo dela; sem unidade, no fim.
     *
     * @param list<array{id:int, block:string, number:string, type:string, label:string}> $units
     * @param array<int, list<array{id:int, name:string, document:?string, relationship:string}>> $people por unidade
     * @param list<array> $online linhas do Meet (onlineRows)
     * @param array<int, int> $voted votos por unidade
     * @return list<array{block:string, rows:list<array<string,string>>}>
     */
    public static function groups(array $units, array $people, array $online, bool $isOnline, array $voted = [], bool $hasVotes = false): array
    {
        $byResident = [];
        $byUnit = [];
        $loose = [];
        foreach ($online as $o) {
            if ($o['resident_id'] !== null && !isset($byResident[$o['resident_id']])) {
                $byResident[$o['resident_id']] = $o;
            } elseif ($o['unit_id'] !== null) {
                $byUnit[$o['unit_id']][] = $o;
            } else {
                $loose[] = $o;
            }
        }
        $cells = static function (?array $o, ?int $unit) use ($voted, $hasVotes): array {
            if ($o === null) {
                return ['date' => '', 'time' => '', 'duration' => '', 'vote' => ''];
            }
            $at = $o['joined_at'] === null ? false : strtotime((string)$o['joined_at']);
            return ['date' => $at === false ? '' : date('d/m/Y', $at), 'time' => $at === false ? '' : date('H:i', $at),
                'duration' => MeetAttendanceFile::clock((int)$o['duration_seconds']),
                'vote' => !$hasVotes || $unit === null ? '' : (($voted[$unit] ?? 0) > 0 ? 'Sim' : 'Não')];
        };
        $groups = [];
        foreach ($units as $u) {
            $block = trim($u['block']) === '' ? 'Único' : 'Bloco ' . trim($u['block']);
            $label = AssemblyAttendanceSheet::unitLabel($u['type'], $u['number']);
            $list = $people[$u['id']] ?? [];
            $tag = count($list) > 1;
            $rows = [];
            foreach ($list as $p) {
                $rows[] = ['unit' => $label, 'name' => $p['name'], 'tag' => $tag ? (AssemblyAttendanceSheet::TAGS[$p['relationship']] ?? '') : '',
                    'document' => (string)(UnitDocuments::formatDocument($p['document']) ?? '')] + ($isOnline ? $cells($byResident[$p['id']] ?? null, $u['id']) : []);
            }
            foreach ($byUnit[$u['id']] ?? [] as $o) {
                $rows[] = ['unit' => $label, 'name' => (string)$o['participant_name'], 'tag' => 'no Meet', 'document' => ''] + $cells($o, $u['id']);
            }
            if ($rows === []) {
                $rows[] = ['unit' => $label, 'name' => '', 'tag' => '', 'document' => ''] + ($isOnline ? $cells(null, null) : []);
            }
            $groups[$block] ??= ['block' => $block, 'rows' => []];
            array_push($groups[$block]['rows'], ...$rows);
        }
        // Morador ligado a uma unidade que não está na lista (inativa depois) também não some.
        foreach ($byResident as $residentId => $o) {
            $listed = false;
            foreach ($people as $list) {
                foreach ($list as $p) {
                    $listed = $listed || $p['id'] === $residentId;
                }
            }
            if (!$listed) {
                $loose[] = $o;
            }
        }
        if ($isOnline && $loose !== []) {
            $groups['~'] = ['block' => 'Outros participantes do Meet (sem unidade)', 'rows' => array_map(static fn (array $o): array =>
                ['unit' => '', 'name' => (string)$o['participant_name'], 'tag' => '', 'document' => ''] + $cells($o, null), $loose)];
        }
        return array_values($groups);
    }

    /** Fatos do alto da lista para assinar (regra pura). @return list<array{0:string,1:string}> */
    public static function facts(array $assembly): array
    {
        $at = static fn (?string $v): string => $v === null || $v === '' ? '' : date('d/m/Y \à\s H:i', (int)strtotime($v));
        $facts = [['Assembleia', (string)$assembly['title']], ['Primeira convocação', $at($assembly['first_call_at'])]];
        if (!empty($assembly['second_call_at'])) {
            $facts[] = ['Segunda convocação', $at($assembly['second_call_at'])];
        }
        $facts[] = ['Local', (string)$assembly['location']];
        return $facts;
    }

    /** @return list<array{id:int, block:string, number:string, type:string, label:string}> */
    private function units(int $condominium): array
    {
        $stmt = $this->pdo->prepare("SELECT id, COALESCE(block, '') AS block, number, type, label FROM erp_units WHERE condominium_id = ? AND deleted_at IS NULL
            AND status = 'active' ORDER BY COALESCE(block, ''), LENGTH(number), number, id LIMIT " . Assemblies::MAX_ATTENDANCE);
        $stmt->execute([$condominium]);
        return array_map(static fn (array $u): array => ['id' => (int)$u['id'], 'block' => (string)$u['block'], 'number' => (string)$u['number'],
            'type' => (string)$u['type'], 'label' => (string)$u['label']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Proprietários e inquilinos ativos por unidade, proprietário primeiro.
     *
     * @return array<int, list<array{id:int, name:string, document:?string, relationship:string}>>
     */
    private function people(int $condominium): array
    {
        $out = [];
        foreach ($this->residents($condominium) as $r) {
            if (isset(AssemblyAttendanceSheet::TAGS[$r['relationship']])) {
                $out[$r['unit_id']][] = ['id' => $r['id'], 'name' => $r['name'], 'document' => $r['document'], 'relationship' => $r['relationship']];
            }
        }
        return $out;
    }

    /** @return list<array{id:int, unit_id:int, unit_label:string, name:string, email:?string, document:?string, relationship:string}> */
    private function residents(int $condominium): array
    {
        $stmt = $this->pdo->prepare("SELECT r.id, r.unit_id, u.label AS unit_label, r.name, r.email, r.document, r.relationship FROM erp_residents r
            JOIN erp_units u ON u.id = r.unit_id AND u.deleted_at IS NULL AND u.status = 'active'
            WHERE r.condominium_id = :c AND r.deleted_at IS NULL AND r.status = 'active' AND (r.ends_on IS NULL OR r.ends_on >= CURDATE())
            ORDER BY COALESCE(u.block, ''), LENGTH(u.number), u.number, FIELD(r.relationship, 'owner', 'tenant', 'resident', 'financial'), r.name, r.id LIMIT "
            . Assemblies::MAX_ATTENDANCE);
        $stmt->execute(['c' => $condominium]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'unit_id' => (int)$r['unit_id'], 'unit_label' => (string)$r['unit_label'],
            'name' => (string)$r['name'], 'email' => $r['email'] === null || $r['email'] === '' ? null : (string)$r['email'],
            'document' => $r['document'] === null ? null : (string)$r['document'], 'relationship' => (string)$r['relationship']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return list<array> */
    private function onlineRows(array $assembly): array
    {
        $stmt = $this->pdo->prepare('SELECT o.*, u.label AS unit_label, r.name AS resident_name FROM erp_assembly_online_attendance o
            LEFT JOIN erp_units u ON u.id = o.unit_id LEFT JOIN erp_residents r ON r.id = o.resident_id
            WHERE o.assembly_id = ? ORDER BY o.unit_id IS NULL, u.label, o.joined_at, o.id LIMIT ' . MeetAttendanceFile::MAX_ROWS);
        $stmt->execute([(int)$assembly['id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'participant_name' => (string)$r['participant_name'],
            'email' => $r['email'], 'resident_id' => $r['resident_id'] === null ? null : (int)$r['resident_id'],
            'resident_name' => $r['resident_name'], 'unit_id' => $r['unit_id'] === null ? null : (int)$r['unit_id'], 'unit_label' => $r['unit_label'],
            'match_reason' => $r['match_reason'], 'joined_at' => $r['joined_at'], 'left_at' => $r['left_at'],
            'duration_seconds' => (int)$r['duration_seconds'], 'sessions' => (int)$r['sessions']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<int, int> votos por unidade na assembleia */
    private function votedUnits(int $assembly): array
    {
        $stmt = $this->pdo->prepare('SELECT unit_id, COUNT(*) FROM erp_assembly_votes WHERE assembly_id = ? GROUP BY unit_id');
        $stmt->execute([$assembly]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    private function hasVotes(int $assembly): bool
    {
        return $this->itemsVoted($assembly) > 0;
    }

    /** Itens que já abriram votação (em votação ou apurados). */
    private function itemsVoted(int $assembly): int
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM erp_assembly_items WHERE assembly_id = ? AND status IN ('voting', 'decided')");
        $stmt->execute([$assembly]);
        return (int)$stmt->fetchColumn();
    }

    private function cnpj(int $condominium): ?string
    {
        $stmt = $this->pdo->prepare('SELECT document FROM condominiums WHERE id = ?');
        $stmt->execute([$condominium]);
        return UnitDocuments::formatDocument((string)$stmt->fetchColumn());
    }
}

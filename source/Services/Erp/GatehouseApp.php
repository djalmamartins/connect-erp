<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Resident\ResidentPortal;
use Source\Services\Support\TicketProtocol;
use Source\Services\Support\TicketService;
use Source\Support\Audit;

/**
 * O que o porteiro faz no app Portaria (ADR 0696), sempre no condomínio do aparelho e com o porteiro do turno.
 * $shift vem de GatehouseAppAccess::shiftByToken (condominium_id, gatehouse_id, staff_id, staff_name...).
 *
 * Grava nas mesmas tabelas das telas da Portaria do ERP (AP-131 a AP-136), então tudo aparece lá na hora:
 * Registro de acessos (erp_access_logs), Previsão de visita, Entregas, Achados e perdidos e Ocorrências (chamado OCO).
 *
 * LGPD (registro de operações, linha 4): do visitante, só nome, unidade e horário; documento e placa são opcionais;
 * sem foto. O documento volta mascarado (só os 3 últimos). Entradas e saídas e o livro da portaria são apagados depois
 * de RETENTION_DAYS (tools/gatehouse-retention.php, cron diário).
 */
final class GatehouseApp
{
    public const KINDS = ['visitante', 'prestador', 'entregador', 'morador'];
    public const CARRIERS = ['correios', 'mercado_livre', 'amazon', 'outra'];
    public const RETENTION_DAYS = 365;
    public const LOGBOOK_DAYS = 3;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    // ---------------------------------------------------------------- regras puras

    /** Texto curto de um campo: sem controle nem HTML; vazio vira null. */
    public static function text(mixed $value, int $max): ?string
    {
        if (!is_string($value) && !is_int($value)) {
            return null;
        }
        $text = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags((string)$value))));
        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /** Placa no padrão antigo (ABC1234) ou Mercosul (ABC1D23), sem hífen. null = vazia; inválida = exceção. */
    public static function plate(mixed $value): ?string
    {
        $plate = strtoupper((string)preg_replace('/[^A-Za-z0-9]/', '', is_string($value) ? $value : ''));
        if ($plate === '') {
            return null;
        }
        if (preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $plate) !== 1) {
            throw new InvalidArgumentException('Placa inválida. Use ABC1234 ou ABC1D23.');
        }
        return $plate;
    }

    /** Data a partir da qual os registros da portaria ficam guardados (o que é mais antigo é apagado). */
    public static function retentionCutoff(string $today, int $days = self::RETENTION_DAYS): string
    {
        return (new \DateTimeImmutable($today))->modify("-{$days} days")->format('Y-m-d');
    }

    /** Dias que a encomenda está esperando (regra pura). */
    public static function waitingDays(string $receivedOn, string $today): int
    {
        $a = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($receivedOn, 0, 10));
        $b = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($today, 0, 10));
        return $a === false || $b === false || $b < $a ? 0 : (int)$a->diff($b)->days;
    }

    // ---------------------------------------------------------------- leitura

    /** Início: números do turno, reservas do dia, últimas entradas do livro e encomendas mais antigas. */
    public function summary(array $shift, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $c = $shift['condominium_id'];
        $count = function (string $sql, array $params): int {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return (int)$stmt->fetchColumn();
        };
        $reservations = $this->pdo->prepare("SELECT r.id, a.name AS area, u.label AS unit, r.starts_time, r.ends_time, r.status
            FROM erp_reservations r JOIN erp_common_areas a ON a.id = r.common_area_id JOIN erp_units u ON u.id = r.unit_id
            WHERE r.condominium_id = :c AND r.reserved_on = :d AND r.deleted_at IS NULL AND r.status IN ('active','confirmed')
            ORDER BY r.starts_time IS NULL, r.starts_time, r.id LIMIT 20");
        $reservations->execute(['c' => $c, 'd' => $today]);
        return [
            'today' => $today,
            'expected_visits' => $count("SELECT COUNT(*) FROM erp_visit_forecasts WHERE condominium_id = :c AND status = 'active' AND deleted_at IS NULL
                AND expected_on <= :d AND COALESCE(expected_until, expected_on) >= :d2", ['c' => $c, 'd' => $today, 'd2' => $today]),
            'deliveries_waiting' => $count("SELECT COUNT(*) FROM erp_deliveries WHERE condominium_id = :c AND status = 'active' AND deleted_at IS NULL", ['c' => $c]),
            'inside_now' => $count("SELECT COUNT(*) FROM erp_access_logs WHERE condominium_id = :c AND status = 'active' AND deleted_at IS NULL AND left_time IS NULL
                AND entered_on = :d AND kind <> 'morador'", ['c' => $c, 'd' => $today]),
            'open_occurrences' => $count("SELECT COUNT(*) FROM erp_occurrences WHERE condominium_id = :c AND deleted_at IS NULL AND status IN ('active','running')", ['c' => $c]),
            'reservations' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'area' => (string)$r['area'], 'unit' => (string)$r['unit'],
                'starts' => $r['starts_time'] !== null ? substr((string)$r['starts_time'], 0, 5) : null, 'ends' => $r['ends_time'] !== null ? substr((string)$r['ends_time'], 0, 5) : null,
                'confirmed' => $r['status'] === 'confirmed'], $reservations->fetchAll(PDO::FETCH_ASSOC)),
            'oldest_deliveries' => array_slice($this->deliveries($shift, 'waiting', $today), 0, 3),
            'logbook' => array_slice($this->logbook($shift), 0, 3),
        ];
    }

    /** Unidades do condomínio que batem com a busca (bloco e número, ou nome do morador). */
    public function units(array $shift, mixed $query): array
    {
        $q = self::text($query, 60) ?? '';
        $params = ['c' => $shift['condominium_id']];
        $where = '';
        if ($q !== '') {
            $where = " AND (REPLACE(REPLACE(u.label, ' ', ''), '-', '') LIKE :q OR EXISTS (SELECT 1 FROM erp_residents r WHERE r.unit_id = u.id AND r.status = 'active' AND r.deleted_at IS NULL AND r.name LIKE :n))";
            $params['q'] = '%' . str_replace(['%', '_', ' ', '-'], ['\\%', '\\_', '', ''], $q) . '%';
            $params['n'] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        }
        $stmt = $this->pdo->prepare("SELECT u.id, u.label FROM erp_units u WHERE u.condominium_id = :c AND u.deleted_at IS NULL AND u.status = 'active'{$where}
            ORDER BY u.label LIMIT 30");
        $stmt->execute($params);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'label' => (string)$r['label']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Unidade para "Chegou visitante": moradores (só o primeiro nome), visitas previstas para hoje, visitantes liberados
     * e bloqueados. Telefone do morador não vem: o porteiro não precisa ver.
     */
    public function unit(array $shift, int $unitId, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $unit = $this->unitRow($shift, $unitId);
        $residents = $this->pdo->prepare("SELECT name, relationship FROM erp_residents WHERE unit_id = :u AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL
            AND (starts_on IS NULL OR starts_on <= :d) AND (ends_on IS NULL OR ends_on >= :d2) ORDER BY id LIMIT 10");
        $residents->execute(['u' => $unitId, 'c' => $shift['condominium_id'], 'd' => $today, 'd2' => $today]);
        $forecasts = $this->pdo->prepare("SELECT id, visitor_name, visitor_document, expected_on, expected_until, authorized_by, notes FROM erp_visit_forecasts
            WHERE unit_id = :u AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL AND expected_on <= :d AND COALESCE(expected_until, expected_on) >= :d2
            ORDER BY visitor_name LIMIT 30");
        $forecasts->execute(['u' => $unitId, 'c' => $shift['condominium_id'], 'd' => $today, 'd2' => $today]);
        $visitors = $this->pdo->prepare("SELECT id, name, document, permanent_access, valid_until, status, notes FROM erp_visitors
            WHERE unit_id = :u AND condominium_id = :c AND deleted_at IS NULL ORDER BY status, name LIMIT 50");
        $visitors->execute(['u' => $unitId, 'c' => $shift['condominium_id']]);
        $authorized = [];
        $blocked = [];
        foreach ($visitors->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $valid = $v['status'] === 'active' && ((int)$v['permanent_access'] === 1 || ($v['valid_until'] !== null && (string)$v['valid_until'] >= $today));
            $item = ['id' => (int)$v['id'], 'name' => (string)$v['name'], 'document' => ResidentPortal::maskDocument($v['document']),
                'permanent' => (int)$v['permanent_access'] === 1, 'valid_until' => $v['valid_until'], 'notes' => self::text($v['notes'], 140)];
            if ($v['status'] !== 'active') {
                $blocked[] = $item;
            } elseif ($valid) {
                $authorized[] = $item;
            }
        }
        return [
            'id' => $unitId, 'label' => (string)$unit['label'],
            'residents' => array_map(static fn (array $r): array => ['first_name' => explode(' ', trim((string)$r['name']))[0], 'relationship' => $r['relationship']],
                $residents->fetchAll(PDO::FETCH_ASSOC)),
            'expected' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['visitor_name'],
                'document' => ResidentPortal::maskDocument($r['visitor_document']), 'expected_on' => (string)$r['expected_on'], 'expected_until' => $r['expected_until'],
                'authorized_by' => $r['authorized_by'], 'notes' => self::text($r['notes'], 140)], $forecasts->fetchAll(PDO::FETCH_ASSOC)),
            'authorized' => $authorized,
            'blocked' => $blocked,
        ];
    }

    /** Visitas: quem está dentro agora, as previstas para hoje e quantas entradas houve hoje. */
    public function visits(array $shift, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $inside = $this->pdo->prepare("SELECT a.id, a.person_name, a.kind, a.plate, a.entered_time, u.label AS unit FROM erp_access_logs a
            LEFT JOIN erp_units u ON u.id = a.unit_id
            WHERE a.condominium_id = :c AND a.entered_on = :d AND a.left_time IS NULL AND a.status = 'active' AND a.deleted_at IS NULL AND a.kind <> 'morador'
            ORDER BY a.entered_time DESC LIMIT 100");
        $inside->execute(['c' => $shift['condominium_id'], 'd' => $today]);
        $expected = $this->pdo->prepare("SELECT f.id, f.visitor_name, f.expected_on, f.expected_until, f.notes, u.id AS unit_id, u.label AS unit FROM erp_visit_forecasts f
            JOIN erp_units u ON u.id = f.unit_id
            WHERE f.condominium_id = :c AND f.status = 'active' AND f.deleted_at IS NULL AND f.expected_on <= :d AND COALESCE(f.expected_until, f.expected_on) >= :d2
            ORDER BY u.label, f.visitor_name LIMIT 100");
        $expected->execute(['c' => $shift['condominium_id'], 'd' => $today, 'd2' => $today]);
        $total = $this->pdo->prepare("SELECT COUNT(*) FROM erp_access_logs WHERE condominium_id = :c AND entered_on = :d AND status = 'active' AND deleted_at IS NULL");
        $total->execute(['c' => $shift['condominium_id'], 'd' => $today]);
        return [
            'inside' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['person_name'], 'kind' => (string)$r['kind'],
                'plate' => $r['plate'], 'entered_time' => substr((string)$r['entered_time'], 0, 5), 'unit' => $r['unit']], $inside->fetchAll(PDO::FETCH_ASSOC)),
            'expected' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['visitor_name'], 'unit_id' => (int)$r['unit_id'],
                'unit' => (string)$r['unit'], 'expected_until' => $r['expected_until'], 'notes' => self::text($r['notes'], 140)], $expected->fetchAll(PDO::FETCH_ASSOC)),
            'today_total' => (int)$total->fetchColumn(),
        ];
    }

    /** Encomendas: 'waiting' (aguardando, da mais antiga) ou 'today' (retiradas hoje). */
    public function deliveries(array $shift, mixed $filter = 'waiting', ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $picked = $filter === 'today';
        $stmt = $this->pdo->prepare("SELECT d.id, d.recipient, d.carrier, d.tracking_code, d.received_on, d.received_time, d.picked_up_on, d.picked_up_by, d.status,
                u.id AS unit_id, u.label AS unit
            FROM erp_deliveries d JOIN erp_units u ON u.id = d.unit_id
            WHERE d.condominium_id = :c AND d.deleted_at IS NULL AND " . ($picked ? "d.status = 'picked_up' AND d.picked_up_on = :d" : "d.status = 'active' AND :d IS NOT NULL") . "
            ORDER BY " . ($picked ? 'd.updated_at DESC' : 'd.received_on, d.received_time, d.id') . " LIMIT 200");
        $stmt->execute(['c' => $shift['condominium_id'], 'd' => $today]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'unit_id' => (int)$r['unit_id'], 'unit' => (string)$r['unit'],
            'recipient' => (string)$r['recipient'], 'carrier' => (string)$r['carrier'], 'tracking_code' => $r['tracking_code'],
            'received_on' => (string)$r['received_on'], 'received_time' => $r['received_time'] !== null ? substr((string)$r['received_time'], 0, 5) : null,
            'waiting_days' => self::waitingDays((string)$r['received_on'], $today), 'picked_up_by' => $r['picked_up_by'], 'status' => (string)$r['status']],
            $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Livro da portaria: anotações dos últimos LOGBOOK_DAYS dias, da mais nova. */
    public function logbook(array $shift): array
    {
        $stmt = $this->pdo->prepare('SELECT id, staff_name, body, created_at FROM erp_gatehouse_logbook WHERE condominium_id = :c
            AND created_at >= NOW() - INTERVAL ' . self::LOGBOOK_DAYS . ' DAY ORDER BY created_at DESC, id DESC LIMIT 60');
        $stmt->execute(['c' => $shift['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'staff_name' => (string)$r['staff_name'], 'body' => (string)$r['body'],
            'created_at' => (string)$r['created_at']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Ocorrências abertas ou em andamento do condomínio, com o protocolo do chamado. */
    public function occurrences(array $shift): array
    {
        $stmt = $this->pdo->prepare("SELECT o.id, o.subject, o.status, o.occurred_on, t.protocol, u.label AS unit FROM erp_occurrences o
            LEFT JOIN studio_support_tickets t ON t.id = o.ticket_id LEFT JOIN erp_units u ON u.id = o.unit_id
            WHERE o.condominium_id = :c AND o.deleted_at IS NULL AND (o.status IN ('active','running') OR o.occurred_on >= CURDATE() - INTERVAL 7 DAY)
            ORDER BY o.status = 'done', o.id DESC LIMIT 30");
        $stmt->execute(['c' => $shift['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'subject' => (string)$r['subject'], 'status' => (string)$r['status'],
            'occurred_on' => (string)$r['occurred_on'], 'protocol' => $r['protocol'], 'unit' => $r['unit']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Achados e perdidos guardados (e os devolvidos nos últimos 30 dias). */
    public function lostFound(array $shift): array
    {
        $stmt = $this->pdo->prepare("SELECT id, item, location, found_on, returned_on, returned_to, status FROM erp_lost_found WHERE condominium_id = :c AND deleted_at IS NULL
            AND (status = 'active' OR returned_on >= CURDATE() - INTERVAL 30 DAY) ORDER BY status = 'active' DESC, found_on DESC, id DESC LIMIT 100");
        $stmt->execute(['c' => $shift['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'item' => (string)$r['item'], 'location' => $r['location'],
            'found_on' => (string)$r['found_on'], 'returned_on' => $r['returned_on'], 'returned_to' => $r['returned_to'], 'status' => (string)$r['status']],
            $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    // ---------------------------------------------------------------- gravação

    /**
     * Entrada na portaria. Com visita prevista, a previsão vira "realizada". O nome é obrigatório; documento e placa só
     * se o condomínio pedir (o app manda vazio quando não).
     */
    public function enter(array $shift, array $input, ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');
        $kind = in_array($input['kind'] ?? null, self::KINDS, true) ? (string)$input['kind'] : 'visitante';
        $name = self::text($input['person_name'] ?? null, 160);
        if ($name === null || mb_strlen($name) < 2) {
            throw new InvalidArgumentException('Informe o nome de quem está entrando.');
        }
        $unitId = filter_var($input['unit_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $unitId = $unitId === false || $unitId === null ? null : (int)$unitId;
        $forecastId = filter_var($input['visit_forecast_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $forecastId = $forecastId === false || $forecastId === null ? null : (int)$forecastId;
        if ($unitId !== null) {
            $this->unitRow($shift, $unitId);
        } elseif ($kind === 'visitante' && $forecastId === null) {
            // Com visita prevista, a unidade vem da previsão.
            throw new InvalidArgumentException('Escolha a unidade que o visitante vai visitar.');
        }
        $document = self::text($input['person_document'] ?? null, 30);
        $plate = self::plate($input['plate'] ?? null);
        $notes = self::text($input['notes'] ?? null, 500);
        $this->pdo->beginTransaction();
        try {
            if ($forecastId !== null) {
                $check = $this->pdo->prepare("SELECT id, unit_id FROM erp_visit_forecasts WHERE id = :id AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL FOR UPDATE");
                $check->execute(['id' => $forecastId, 'c' => $shift['condominium_id']]);
                $forecast = $check->fetch(PDO::FETCH_ASSOC);
                if (!is_array($forecast)) {
                    throw new DomainException('Esta visita prevista já foi usada ou cancelada.');
                }
                $unitId ??= (int)$forecast['unit_id'];
                $this->pdo->prepare("UPDATE erp_visit_forecasts SET status = 'done' WHERE id = ?")->execute([$forecastId]);
            }
            $this->pdo->prepare('INSERT INTO erp_access_logs (condominium_id, unit_id, person_name, person_document, kind, plate, entered_on, entered_time, gatehouse_id,
                visit_forecast_id, gatehouse_staff_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$shift['condominium_id'], $unitId, $name, $document, $kind, $plate, substr($now, 0, 10), substr($now, 11, 8), $shift['gatehouse_id'],
                    $forecastId, $shift['staff_id'], $notes]);
            $id = (int)$this->pdo->lastInsertId();
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('create', 'erp_access_logs', $id, null, ['condominium_id' => $shift['condominium_id'], 'kind' => $kind, 'unit_id' => $unitId,
            'visit_forecast_id' => $forecastId, 'porteiro' => $shift['staff_name'], 'canal' => 'app_portaria']);
        return ['id' => $id, 'entered_time' => substr($now, 11, 5), 'kind' => $kind];
    }

    /** Saída de quem entrou hoje. */
    public function leave(array $shift, int $entryId, ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare("UPDATE erp_access_logs SET left_time = :t WHERE id = :id AND condominium_id = :c AND left_time IS NULL AND status = 'active'
            AND deleted_at IS NULL AND entered_on = :d AND entered_time <= :t2");
        $stmt->execute(['t' => substr($now, 11, 8), 't2' => substr($now, 11, 8), 'id' => $entryId, 'c' => $shift['condominium_id'], 'd' => substr($now, 0, 10)]);
        if ($stmt->rowCount() !== 1) {
            throw new RegistryNotFound();
        }
        Audit::record('update', 'erp_access_logs', $entryId, ['left_time' => null], ['left_time' => substr($now, 11, 5), 'porteiro' => $shift['staff_name']]);
        return ['id' => $entryId, 'left_time' => substr($now, 11, 5)];
    }

    /** Encomenda recebida na portaria. Aparece na hora no app do morador (Encomendas). */
    public function receive(array $shift, array $input, ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');
        $unitId = (int)(filter_var($input['unit_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        $this->unitRow($shift, $unitId);
        $recipient = self::text($input['recipient'] ?? null, 160);
        if ($recipient === null || mb_strlen($recipient) < 2) {
            throw new InvalidArgumentException('Informe para quem é a encomenda.');
        }
        $carrier = in_array($input['carrier'] ?? null, self::CARRIERS, true) ? (string)$input['carrier'] : 'outra';
        $tracking = self::text($input['tracking_code'] ?? null, 60);
        $tracking = $tracking === null ? null : strtoupper((string)preg_replace('/\s+/', '', $tracking));
        $notes = self::text($input['notes'] ?? null, 500);
        $this->pdo->prepare('INSERT INTO erp_deliveries (condominium_id, unit_id, recipient, carrier, tracking_code, received_on, received_time, gatehouse_id,
            gatehouse_staff_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$shift['condominium_id'], $unitId, $recipient, $carrier, $tracking, substr($now, 0, 10), substr($now, 11, 8), $shift['gatehouse_id'],
                $shift['staff_id'], $notes]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_deliveries', $id, null, ['condominium_id' => $shift['condominium_id'], 'unit_id' => $unitId, 'carrier' => $carrier,
            'porteiro' => $shift['staff_name'], 'canal' => 'app_portaria']);
        return ['id' => $id, 'received_time' => substr($now, 11, 5)];
    }

    /** Retirada da encomenda: quem levou. */
    public function pickUp(array $shift, int $deliveryId, mixed $pickedUpBy, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $name = self::text($pickedUpBy, 160);
        if ($name === null || mb_strlen($name) < 2) {
            throw new InvalidArgumentException('Informe quem retirou a encomenda.');
        }
        $stmt = $this->pdo->prepare("UPDATE erp_deliveries SET status = 'picked_up', picked_up_on = :on, picked_up_by = :by
            WHERE id = :id AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL AND received_on <= :on2");
        $stmt->execute(['on' => $today, 'on2' => $today, 'by' => $name, 'id' => $deliveryId, 'c' => $shift['condominium_id']]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Esta encomenda já foi retirada ou não é deste condomínio.');
        }
        Audit::record('update', 'erp_deliveries', $deliveryId, ['status' => 'active'], ['status' => 'picked_up', 'picked_up_on' => $today, 'porteiro' => $shift['staff_name']]);
        return ['id' => $deliveryId, 'status' => 'picked_up', 'picked_up_on' => $today];
    }

    /** Anotação no livro da portaria. */
    public function note(array $shift, mixed $body): array
    {
        $text = is_string($body) ? trim((string)preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/u', ' ', strip_tags($body))) : '';
        if (mb_strlen($text) < 2 || mb_strlen($text) > 1000) {
            throw new InvalidArgumentException('Escreva a anotação (até 1.000 caracteres).');
        }
        $this->pdo->prepare('INSERT INTO erp_gatehouse_logbook (condominium_id, gatehouse_id, staff_id, staff_name, body) VALUES (?, ?, ?, ?, ?)')
            ->execute([$shift['condominium_id'], $shift['gatehouse_id'], $shift['staff_id'], $shift['staff_name'], $text]);
        return ['id' => (int)$this->pdo->lastInsertId(), 'staff_name' => $shift['staff_name'], 'body' => $text, 'created_at' => date('Y-m-d H:i:s')];
    }

    /**
     * Ocorrência pelo app: grava em Ocorrências (AP-112) e abre o chamado OCO no SAC na mesma transação (ADR 0305),
     * com a origem "portaria" e o porteiro como quem pediu.
     */
    public function report(array $shift, array $input, ?TicketService $tickets = null, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $subject = self::text($input['subject'] ?? null, 160);
        $description = is_string($input['description'] ?? null) ? trim(strip_tags((string)$input['description'])) : '';
        if ($subject === null || mb_strlen($subject) < 4) {
            throw new InvalidArgumentException('Informe o assunto (pelo menos 4 letras).');
        }
        if (mb_strlen($description) < 10 || mb_strlen($description) > 4000) {
            throw new InvalidArgumentException('Conte o que aconteceu (de 10 a 4.000 caracteres).');
        }
        $priority = in_array($input['priority'] ?? null, ['baixa', 'media', 'alta'], true) ? (string)$input['priority'] : 'media';
        $unitId = filter_var($input['unit_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $unitId = $unitId === false || $unitId === null ? null : (int)$unitId;
        if ($unitId !== null) {
            $this->unitRow($shift, $unitId);
        }
        $tickets ??= new TicketService();
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("INSERT INTO erp_occurrences (condominium_id, unit_id, subject, priority, occurred_on, description, status) VALUES (?, ?, ?, ?, ?, ?, 'active')")
                ->execute([$shift['condominium_id'], $unitId, $subject, $priority, $today, $description]);
            $occurrenceId = (int)$this->pdo->lastInsertId();
            $input = Occurrences::ticketInput(['id' => $occurrenceId, 'condominium_id' => $shift['condominium_id'], 'unit_id' => $unitId, 'subject' => $subject,
                'priority' => $priority, 'occurred_on' => $today, 'description' => $description]);
            $input['requester_name'] = 'Portaria · ' . $shift['staff_name'];
            $input['requester_phone'] = $shift['gatehouse_phone'] ?? null;
            $ticket = $tickets->open($input, 'portaria', null, static function (PDO $pdo, int $ticketId) use ($occurrenceId): void {
                $pdo->prepare('UPDATE erp_occurrences SET ticket_id = :t WHERE id = :id AND ticket_id IS NULL')->execute(['t' => $ticketId, 'id' => $occurrenceId]);
            }, TicketProtocol::KIND_OCCURRENCE);
            if ($this->pdo->inTransaction()) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('create', 'erp_occurrences', $occurrenceId, null, ['condominium_id' => $shift['condominium_id'], 'protocol' => (string)$ticket['protocol'],
            'porteiro' => $shift['staff_name'], 'canal' => 'app_portaria']);
        return ['id' => $occurrenceId, 'protocol' => (string)$ticket['protocol'], 'ticket_id' => (int)$ticket['id']];
    }

    /** Item achado guardado na portaria. */
    public function found(array $shift, array $input, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $item = self::text($input['item'] ?? null, 160);
        if ($item === null || mb_strlen($item) < 2) {
            throw new InvalidArgumentException('Diga o que foi achado.');
        }
        $this->pdo->prepare("INSERT INTO erp_lost_found (condominium_id, item, location, found_on, found_by, notes) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$shift['condominium_id'], $item, self::text($input['location'] ?? null, 120), $today, 'Portaria · ' . $shift['staff_name'], self::text($input['notes'] ?? null, 500)]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_lost_found', $id, null, ['condominium_id' => $shift['condominium_id'], 'porteiro' => $shift['staff_name']]);
        return ['id' => $id];
    }

    /** Devolução do item achado. */
    public function giveBack(array $shift, int $itemId, mixed $returnedTo, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $to = self::text($returnedTo, 160);
        if ($to === null || mb_strlen($to) < 2) {
            throw new InvalidArgumentException('Informe a quem o item foi devolvido.');
        }
        $stmt = $this->pdo->prepare("UPDATE erp_lost_found SET status = 'returned', returned_on = :d, returned_to = :to WHERE id = :id AND condominium_id = :c
            AND status = 'active' AND deleted_at IS NULL AND found_on <= :d2");
        $stmt->execute(['d' => $today, 'd2' => $today, 'to' => $to, 'id' => $itemId, 'c' => $shift['condominium_id']]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Este item já foi devolvido ou não é deste condomínio.');
        }
        Audit::record('update', 'erp_lost_found', $itemId, ['status' => 'active'], ['status' => 'returned', 'porteiro' => $shift['staff_name']]);
        return ['id' => $itemId, 'status' => 'returned'];
    }

    // ---------------------------------------------------------------- prazo de guarda (LGPD)

    /**
     * Apaga os dados pessoais antigos da portaria: entradas e saídas com mais de RETENTION_DAYS ficam sem nome,
     * documento, placa e observação (o número de acessos do relatório continua); o livro da portaria é apagado; turnos
     * encerrados há mais de 90 dias saem.
     *
     * @return array{access_logs:int, logbook:int, shifts:int}
     */
    public function purge(?string $today = null, bool $dryRun = false): array
    {
        $cutoff = self::retentionCutoff($today ?? date('Y-m-d'));
        $count = function (string $sql, array $params): int {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            return (int)$stmt->fetchColumn();
        };
        $result = [
            'access_logs' => $count("SELECT COUNT(*) FROM erp_access_logs WHERE entered_on < ? AND person_name <> 'Apagado (LGPD)'", [$cutoff]),
            'logbook' => $count('SELECT COUNT(*) FROM erp_gatehouse_logbook WHERE created_at < ?', [$cutoff . ' 00:00:00']),
            'shifts' => $count('SELECT COUNT(*) FROM erp_gatehouse_shifts WHERE COALESCE(ended_at, expires_at) < NOW() - INTERVAL 90 DAY', []),
        ];
        if ($dryRun) {
            return $result;
        }
        $this->pdo->prepare("UPDATE erp_access_logs SET person_name = 'Apagado (LGPD)', person_document = NULL, plate = NULL, notes = NULL
            WHERE entered_on < ? AND person_name <> 'Apagado (LGPD)'")->execute([$cutoff]);
        $this->pdo->prepare('DELETE FROM erp_gatehouse_logbook WHERE created_at < ?')->execute([$cutoff . ' 00:00:00']);
        $this->pdo->prepare('DELETE FROM erp_gatehouse_shifts WHERE COALESCE(ended_at, expires_at) < NOW() - INTERVAL 90 DAY')->execute();
        return $result;
    }

    private function unitRow(array $shift, int $unitId): array
    {
        $stmt = $this->pdo->prepare("SELECT id, label FROM erp_units WHERE id = ? AND condominium_id = ? AND deleted_at IS NULL");
        $stmt->execute([$unitId, $shift['condominium_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RegistryNotFound();
        }
        return $row;
    }
}

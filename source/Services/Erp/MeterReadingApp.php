<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Inspections\Geo;
use Source\Services\Inspections\PhotoStorage;
use Source\Support\Access;
use Source\Support\Audit;
use Source\Support\Storage\DocumentStores;

/**
 * App Leituras (ADR 0695): o que o celular da equipe precisa para ler os relógios do mês e mandar direto ao ERP.
 *
 * - buildings(): todos os condomínios ativos do escopo, do mais perto para o mais longe pela posição do aparelho e
 *   pelo ponto do condomínio que a vistoria já usa (condominium_geolocations). Sem ponto, vem no fim, sem distância.
 *   Prédio ainda sem relógio também vem (meters = 0, no fim), para o leiturista achar o prédio e o app dizer que
 *   falta cadastrar o relógio no ERP, em vez de sumir da lista (ADR 0783).
 *   "here" = dentro do raio do ponto (mínimo HERE_MIN_M), o prédio que o app abre sozinho.
 * - route(): os relógios ativos de um condomínio na competência, com a leitura anterior, a média dos meses anteriores,
 *   a leitura do mês (se houver) e o que a Conferência das leituras apontaria (MeterReadingReview::classify).
 * - record(): grava pela mesma regra da tela Leituras (MeterReadings::record: consumo, tarifa, mês fechado, cobrada
 *   não muda) e guarda junto a foto do relógio (regravada sem EXIF), o número que o app leu na foto, a observação e a
 *   posição do aparelho. Mandar de novo a mesma leitura corrige, então a fila sem internet do app pode repetir o envio.
 * - markLocation(): guarda a posição do aparelho como ponto do condomínio, só quando ele ainda não tem ponto
 *   (o ponto existente é da vistoria e não é trocado por aqui).
 * Escopo (ADR-002): fora do escopo = RegistryNotFound (404). Nada sai com nome de morador.
 */
final class MeterReadingApp
{
    public const AREA = 'meter-readings';
    public const HERE_MIN_M = 300;
    public const HISTORY_MONTHS = 6;
    public const DEFAULT_RADIUS_M = 150;
    public const NOTES_MAX = 255;

    private PDO $pdo;
    private CondominiumScope $scope;
    private ?PhotoStorage $photos;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null, ?PhotoStorage $photos = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->photos = $photos;
    }

    public static function defaultRoot(): string
    {
        return dirname(__DIR__, 3) . '/storage/private/meter-readings';
    }

    /** Fotos dos relógios: a mesma regravação das fotos da vistoria, em outra pasta privada (ou área do OneDrive). */
    public function photos(): PhotoStorage
    {
        return $this->photos ??= new PhotoStorage(self::defaultRoot(), DocumentStores::make(self::AREA, self::defaultRoot()));
    }

    /** Competência do app: AAAA-MM informada ou o mês atual. */
    public static function competence(mixed $value): string
    {
        if ($value === null || $value === '') {
            return date('Y-m');
        }
        if (!is_string($value) || !RecurringEntries::isCompetence($value)) {
            throw new InvalidArgumentException('Competência inválida. Use AAAA-MM.');
        }
        return $value;
    }

    /**
     * Ordem dos prédios (regra pura): com relógio antes dos sem relógio; dentro de cada grupo, com distância primeiro,
     * do mais perto; sem ponto no fim, pelo nome.
     *
     * @param list<array{name:string, distance_m:?int, meters?:int}> $buildings
     * @return list<array>
     */
    public static function sortByDistance(array $buildings): array
    {
        usort($buildings, static function (array $a, array $b): int {
            $empty = (($a['meters'] ?? 1) === 0) <=> (($b['meters'] ?? 1) === 0);
            if ($empty !== 0) {
                return $empty;
            }
            if ($a['distance_m'] === null || $b['distance_m'] === null) {
                return [$a['distance_m'] === null, $a['name']] <=> [$b['distance_m'] === null, $b['name']];
            }
            return [$a['distance_m'], $a['name']] <=> [$b['distance_m'], $b['name']];
        });
        return $buildings;
    }

    /** O aparelho está no prédio (regra pura): dentro do raio do ponto, com mínimo de HERE_MIN_M para o GPS de subsolo. */
    public static function isHere(?float $distance, int $radius): bool
    {
        return $distance !== null && $distance <= max(self::HERE_MIN_M, $radius);
    }

    /** @return list<array> */
    public function buildings(User $user, mixed $latitude, mixed $longitude, mixed $competence = null): array
    {
        $competence = self::competence($competence);
        $lat = Geo::latitude($latitude);
        $lng = Geo::longitude($longitude);
        if ($lat === null || $lng === null) {
            $lat = $lng = null;
        }
        $ids = array_map('intval', $this->scope->allowedIds($user));
        if ($ids === []) {
            return [];
        }
        $in = implode(',', $ids);
        $rows = $this->pdo->query("SELECT c.id, c.name, c.street, c.number, c.district, c.city, g.latitude, g.longitude, g.radius_m
            FROM condominiums c LEFT JOIN condominium_geolocations g ON g.condominium_id = c.id
            WHERE c.id IN ({$in}) AND c.status = 'active'")
            ->fetchAll(PDO::FETCH_ASSOC);
        $progress = $this->progress(array_map(static fn (array $r): int => (int)$r['id'], $rows), $competence);
        $out = [];
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $hasPoint = $r['latitude'] !== null && $r['longitude'] !== null;
            $distance = $hasPoint && $lat !== null ? Geo::distance($lat, $lng, (float)$r['latitude'], (float)$r['longitude']) : null;
            $radius = $hasPoint ? (int)$r['radius_m'] : self::DEFAULT_RADIUS_M;
            $kinds = $progress[$id] ?? [];
            $out[] = [
                'id' => $id,
                'name' => (string)$r['name'],
                'address' => self::address($r),
                'has_point' => $hasPoint,
                'distance_m' => $distance !== null ? (int)round($distance) : null,
                'here' => self::isHere($distance, $radius),
                'kinds' => $kinds,
                'meters' => array_sum(array_column($kinds, 'total')),
            ];
        }
        return self::sortByDistance($out);
    }

    /** @return array<string, mixed> */
    public function route(User $user, mixed $condominiumId, mixed $competence = null): array
    {
        $competence = self::competence($competence);
        $id = $this->condominium($user, $condominiumId);
        $condo = $this->pdo->prepare('SELECT c.id, c.name, c.street, c.number, c.district, c.city, g.latitude FROM condominiums c
            LEFT JOIN condominium_geolocations g ON g.condominium_id = c.id WHERE c.id = ?');
        $condo->execute([$id]);
        $info = $condo->fetch(PDO::FETCH_ASSOC) ?: [];

        $stmt = $this->pdo->prepare("SELECT m.id, m.kind, m.number, m.notes, m.unit_id, u.label AS unit_label, COALESCE(m.initial_reading, 0) AS initial_reading
            FROM erp_meters m LEFT JOIN erp_units u ON u.id = m.unit_id
            WHERE m.condominium_id = ? AND m.deleted_at IS NULL AND m.status = 'active' ORDER BY m.kind, u.label, m.number, m.id LIMIT " . MeterReadingReview::MAX_METERS);
        $stmt->execute([$id]);
        $meters = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $current = [];
        $stmt = $this->pdo->prepare('SELECT id, meter_id, read_on, previous_reading, reading, consumption, entry_id, source, ocr_reading, notes, photo_path
            FROM erp_meter_readings WHERE condominium_id = ? AND competence = ?');
        $stmt->execute([$id, $competence]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $current[(int)$r['meter_id']] = $r;
        }
        $from = (new DateTimeImmutable($competence . '-01'))->modify('-' . self::HISTORY_MONTHS . ' months')->format('Y-m');
        $history = [];
        $stmt = $this->pdo->prepare('SELECT meter_id, consumption FROM erp_meter_readings WHERE condominium_id = ? AND competence >= ? AND competence < ?');
        $stmt->execute([$id, $from, $competence]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $history[(int)$r['meter_id']][] = (float)$r['consumption'];
        }
        $last = [];
        $stmt = $this->pdo->prepare('SELECT r.meter_id, r.reading, r.read_on FROM erp_meter_readings r WHERE r.condominium_id = ? AND r.competence < ?
            AND r.competence = (SELECT MAX(p.competence) FROM erp_meter_readings p WHERE p.meter_id = r.meter_id AND p.competence < ?)');
        $stmt->execute([$id, $competence, $competence]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $last[(int)$r['meter_id']] = ['reading' => (float)$r['reading'], 'read_on' => (string)$r['read_on']];
        }

        $items = [];
        foreach ($meters as $m) {
            $meterId = (int)$m['id'];
            $previous = $last[$meterId]['reading'] ?? (float)$m['initial_reading'];
            $reading = $current[$meterId] ?? null;
            $check = MeterReadingReview::classify(
                $reading === null ? null : ['previous_reading' => (float)$reading['previous_reading'], 'consumption' => (float)$reading['consumption']],
                $history[$meterId] ?? [],
                $previous,
            );
            $items[] = [
                'meter_id' => $meterId,
                'kind' => (string)$m['kind'],
                'unit' => MeterReadings::unitOf((string)$m['kind']),
                'number' => (string)$m['number'],
                'where' => $m['notes'] !== null ? mb_substr(trim((string)$m['notes']), 0, 120) : null,
                'unit_id' => $m['unit_id'] !== null ? (int)$m['unit_id'] : null,
                'unit_label' => $m['unit_label'] !== null ? (string)$m['unit_label'] : '',
                'previous_reading' => round($previous, 3),
                'previous_read_on' => $last[$meterId]['read_on'] ?? null,
                'average' => $check['average'],
                'reading' => $reading === null ? null : [
                    'id' => (int)$reading['id'],
                    'read_on' => (string)$reading['read_on'],
                    'reading' => (float)$reading['reading'],
                    'consumption' => (float)$reading['consumption'],
                    'billed' => $reading['entry_id'] !== null,
                    'source' => (string)($reading['source'] ?? 'erp'),
                    'ocr_reading' => $reading['ocr_reading'] !== null ? (float)$reading['ocr_reading'] : null,
                    'notes' => $reading['notes'] !== null ? (string)$reading['notes'] : null,
                    'has_photo' => $reading['photo_path'] !== null,
                ],
                'issues' => array_values(array_filter($check['issues'], static fn (string $i): bool => $i !== 'missing')),
            ];
        }
        $kinds = [];
        foreach ($items as $item) {
            $kinds[$item['kind']] ??= ['total' => 0, 'done' => 0];
            $kinds[$item['kind']]['total']++;
            $kinds[$item['kind']]['done'] += $item['reading'] !== null ? 1 : 0;
        }
        return [
            'condominium' => ['id' => $id, 'name' => (string)($info['name'] ?? ''), 'address' => self::address($info), 'has_point' => ($info['latitude'] ?? null) !== null],
            'competence' => $competence,
            'closed' => (new Registry\RegistryService($this->pdo, $this->scope))->isClosed($id, $competence),
            'kinds' => $kinds,
            'meters' => $items,
        ];
    }

    /**
     * Grava a leitura feita pelo app. Campos: meter_id, competence, reading, read_on? (padrão hoje), ocr_reading?,
     * notes?, latitude?, longitude?; $upload = $_FILES['photo'] (opcional).
     *
     * @return array<string, mixed> a leitura como MeterReadings::list devolve, com source, has_photo e ocr_reading
     */
    public function record(User $user, array $input, ?array $upload = null): array
    {
        $meterId = (int)filter_var($input['meter_id'] ?? 0, FILTER_VALIDATE_INT);
        $meter = $this->pdo->prepare("SELECT condominium_id FROM erp_meters WHERE id = ? AND deleted_at IS NULL AND status = 'active'");
        $meter->execute([$meterId]);
        $condominium = $meter->fetchColumn();
        if ($condominium === false || !$this->scope->canAccess($user, (int)$condominium)) {
            throw new RegistryNotFound();
        }
        $ocr = isset($input['ocr_reading']) && $input['ocr_reading'] !== '' ? MeterReadings::parseReading($input['ocr_reading']) : null;
        $notes = trim(is_string($input['notes'] ?? null) ? $input['notes'] : '');
        if (mb_strlen($notes) > self::NOTES_MAX) {
            throw new InvalidArgumentException('A observação passa de ' . self::NOTES_MAX . ' caracteres.');
        }
        $lat = Geo::latitude($input['latitude'] ?? null);
        $lng = Geo::longitude($input['longitude'] ?? null);
        if ($lat === null || $lng === null) {
            $lat = $lng = null;
        }
        $hasUpload = is_array($upload) && (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        // A foto é conferida e gravada antes: foto inválida não deixa leitura pela metade.
        $stored = $hasUpload ? $this->photos()->store($upload, (int)$condominium, $meterId) : null;
        try {
            $saved = (new MeterReadings($this->pdo, $this->scope))->record($user, [
                'meter_id' => $meterId, 'competence' => $input['competence'] ?? null, 'reading' => $input['reading'] ?? null, 'read_on' => $input['read_on'] ?? null,
            ]);
            $old = $this->pdo->prepare('SELECT photo_path FROM erp_meter_readings WHERE id = ?');
            $old->execute([$saved['id']]);
            $oldPhoto = $old->fetchColumn();
            $sets = 'source = :s, ocr_reading = :o, notes = :n, latitude = :la, longitude = :lo';
            $params = ['s' => 'app', 'o' => $ocr !== null ? number_format($ocr, 3, '.', '') : null, 'n' => $notes !== '' ? $notes : null, 'la' => $lat, 'lo' => $lng, 'id' => $saved['id']];
            if ($stored !== null) {
                $sets .= ', photo_path = :p, photo_sha256 = :h';
                $params += ['p' => $stored['path'], 'h' => $stored['sha256']];
            }
            $this->pdo->prepare("UPDATE erp_meter_readings SET {$sets} WHERE id = :id")->execute($params);
        } catch (\Throwable $error) {
            if ($stored !== null) {
                $this->photos()->delete($stored['path']);
            }
            throw $error;
        }
        if ($stored !== null && is_string($oldPhoto) && $oldPhoto !== '' && $oldPhoto !== $stored['path']) {
            $this->photos()->delete($oldPhoto);
        }
        Audit::record('update', 'erp_meter_readings', (int)$saved['id'], null, ['source' => 'app', 'ocr_reading' => $params['o'],
            'photo_sha256' => $stored['sha256'] ?? null, 'has_position' => $lat !== null]);
        return array_replace($saved, ['source' => 'app', 'ocr_reading' => $ocr, 'notes' => $notes !== '' ? $notes : null, 'has_photo' => $stored !== null || (is_string($oldPhoto) && $oldPhoto !== '')]);
    }

    /** @return array{path: string, mime: string, sha256: string} */
    public function photoFile(User $user, int $readingId): array
    {
        $stmt = $this->pdo->prepare('SELECT condominium_id, photo_path, photo_sha256 FROM erp_meter_readings WHERE id = ?');
        $stmt->execute([$readingId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['photo_path'] === null || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        $path = $this->photos()->absolute((string)$row['photo_path']);
        if ($path === null || !is_file($path)) {
            throw new RegistryNotFound();
        }
        return ['path' => $path, 'mime' => 'image/jpeg', 'sha256' => (string)$row['photo_sha256']];
    }

    /** Guarda a posição como ponto do condomínio, só se ele ainda não tem. @return bool true = gravou */
    public function markLocation(User $user, mixed $condominiumId, array $input): bool
    {
        $id = $this->condominium($user, $condominiumId);
        $lat = Geo::latitude($input['latitude'] ?? null);
        $lng = Geo::longitude($input['longitude'] ?? null);
        if ($lat === null || $lng === null) {
            throw new InvalidArgumentException('Posição do aparelho inválida. Ligue a localização e tente de novo.');
        }
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO condominium_geolocations (condominium_id, latitude, longitude, radius_m, updated_by) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$id, $lat, $lng, self::DEFAULT_RADIUS_M, (int)$user->id]);
        if ($stmt->rowCount() === 0) {
            return false;
        }
        Audit::record('create', 'condominium_geolocations', $id, null, ['latitude' => $lat, 'longitude' => $lng, 'radius_m' => self::DEFAULT_RADIUS_M, 'via' => 'app-leituras']);
        return true;
    }

    /** O que o app mostra de permissão em /team/me. */
    public static function abilities(User $user): array
    {
        return [
            'can_view_meters' => Access::can('erp.meter_readings.view', $user),
            'can_record_meters' => Access::can('erp.meter_readings.view', $user) && Access::can('erp.meter_readings.manage', $user),
        ];
    }

    private function condominium(User $user, mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || !$this->scope->canAccess($user, (int)$id)) {
            throw new RegistryNotFound();
        }
        return (int)$id;
    }

    /** @param list<int> $ids @return array<int, array<string, array{total:int, done:int}>> */
    private function progress(array $ids, string $competence): array
    {
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $stmt = $this->pdo->prepare("SELECT m.condominium_id, m.kind, COUNT(*) AS total, COUNT(r.id) AS done FROM erp_meters m
            LEFT JOIN erp_meter_readings r ON r.meter_id = m.id AND r.competence = ?
            WHERE m.condominium_id IN ({$in}) AND m.status = 'active' AND m.deleted_at IS NULL GROUP BY m.condominium_id, m.kind");
        $stmt->execute([$competence]);
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int)$r['condominium_id']][(string)$r['kind']] = ['total' => (int)$r['total'], 'done' => (int)$r['done']];
        }
        return $out;
    }

    private static function address(array $r): string
    {
        $street = trim(implode(', ', array_filter([trim((string)($r['street'] ?? '')), trim((string)($r['number'] ?? ''))], static fn (string $v): bool => $v !== '')));
        return implode(' · ', array_filter([$street, trim((string)($r['district'] ?? '')), trim((string)($r['city'] ?? ''))], static fn (string $v): bool => $v !== ''));
    }
}

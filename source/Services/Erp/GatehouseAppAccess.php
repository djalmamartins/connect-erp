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
 * Aparelhos, porteiros e turnos do app Portaria (ADR 0696).
 *
 * - A equipe (ERP, tela CN-014) cria o aparelho: sai um código de 8 caracteres que vale 24 horas e só aparece uma vez.
 *   No tablet da portaria, o código vira o token do aparelho (gdv_ + 64 hex). O banco guarda só o sha256.
 * - Cada porteiro tem um PIN de 4 números (password_hash), por condomínio. Não é usuário do ERP: não tem e-mail, papel
 *   nem acesso a nenhuma outra tela. PIN errado 5 vezes trava aquele porteiro por 15 minutos.
 * - O PIN certo abre o turno: token gsh_ + 64 hex, que vale 14 horas. O app manda o token do turno nas ações; o do
 *   aparelho só serve para listar os porteiros e abrir o turno.
 * - Desligar o aparelho no ERP derruba o token dele e todos os turnos abertos na hora.
 */
final class GatehouseAppAccess
{
    public const DEVICE_PREFIX = 'gdv_';
    public const SHIFT_PREFIX = 'gsh_';
    public const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    public const CODE_LENGTH = 8;
    public const CODE_HOURS = 24;
    public const SHIFT_HOURS = 14;
    public const PIN_TRIES = 5;
    public const PIN_LOCK_MINUTES = 15;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    // ---------------------------------------------------------------- regras puras

    /** Código de ativação legível (sem 0/O/1/I), em dois blocos: ABCD-EF23. */
    public static function newCode(): string
    {
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }
        return substr($code, 0, 4) . '-' . substr($code, 4);
    }

    /** Código digitado no tablet, sem espaço, hífen nem diferença de maiúsculas. null = formato errado. */
    public static function normalizeCode(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $code = strtoupper((string)preg_replace('/[\s\-]+/', '', $value));
        $pattern = '/^[' . self::CODE_ALPHABET . ']{' . self::CODE_LENGTH . '}$/';
        return preg_match($pattern, $code) === 1 ? $code : null;
    }

    /** PIN aceito: 4 números, sem os fáceis de adivinhar (todos iguais e sequências). null = ok; senão, a mensagem. */
    public static function pinProblem(mixed $pin): ?string
    {
        if (!is_string($pin) || preg_match('/^\d{4}$/', $pin) !== 1) {
            return 'O PIN tem 4 números.';
        }
        if (count(array_unique(str_split($pin))) === 1 || str_contains('0123456789', $pin) || str_contains('9876543210', $pin)) {
            return 'Escolha um PIN menos óbvio (nada de 1111 ou 1234).';
        }
        return null;
    }

    /** Token Bearer de um tipo (aparelho ou turno), ou null. */
    public static function bearer(?string $header, string $prefix): ?string
    {
        if ($header === null || preg_match('/^\s*Bearer\s+(' . preg_quote($prefix, '/') . '[0-9a-f]{64})\s*$/i', $header, $m) !== 1) {
            return null;
        }
        return strtolower($m[1]);
    }

    public static function cleanName(mixed $value): string
    {
        $name = is_string($value) ? trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags($value)))) : '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            throw new InvalidArgumentException('Informe o nome (2 a 80 caracteres).');
        }
        return $name;
    }

    // ---------------------------------------------------------------- ERP (equipe)

    /**
     * Aparelhos e porteiros de um condomínio, para a tela CN-014.
     *
     * @return array{devices: list<array>, staff: list<array>, gatehouses: list<array{id:int, name:string}>}
     */
    public function overview(User $user, int $condominiumId): array
    {
        $this->scope->assertAccess($user, $condominiumId);
        $devices = $this->pdo->prepare("SELECT d.id, d.label, d.gatehouse_id, g.name AS gatehouse_name, d.activation_expires_at, d.activated_at, d.last_seen_at,
                d.revoked_at, d.created_at, (d.activation_code_hash IS NOT NULL) AS waiting
            FROM erp_gatehouse_devices d LEFT JOIN erp_gatehouses g ON g.id = d.gatehouse_id
            WHERE d.condominium_id = :c ORDER BY d.revoked_at IS NOT NULL, d.id DESC LIMIT 100");
        $devices->execute(['c' => $condominiumId]);
        $now = date('Y-m-d H:i:s');
        $deviceRows = array_map(static function (array $r) use ($now): array {
            $state = match (true) {
                $r['revoked_at'] !== null => 'revoked',
                $r['activated_at'] !== null => 'active',
                (string)$r['activation_expires_at'] < $now => 'expired',
                default => 'waiting',
            };
            return ['id' => (int)$r['id'], 'label' => (string)$r['label'], 'gatehouse_id' => $r['gatehouse_id'] !== null ? (int)$r['gatehouse_id'] : null,
                'gatehouse_name' => $r['gatehouse_name'], 'state' => $state, 'activation_expires_at' => $r['activation_expires_at'],
                'activated_at' => $r['activated_at'], 'last_seen_at' => $r['last_seen_at'], 'created_at' => (string)$r['created_at']];
        }, $devices->fetchAll(PDO::FETCH_ASSOC));
        $staff = $this->pdo->prepare("SELECT s.id, s.name, s.status, s.locked_until, (SELECT MAX(started_at) FROM erp_gatehouse_shifts t WHERE t.staff_id = s.id) AS last_shift
            FROM erp_gatehouse_staff s WHERE s.condominium_id = :c ORDER BY s.status, s.name LIMIT 200");
        $staff->execute(['c' => $condominiumId]);
        $gatehouses = $this->pdo->prepare("SELECT id, name FROM erp_gatehouses WHERE condominium_id = :c AND status = 'active' AND deleted_at IS NULL ORDER BY name");
        $gatehouses->execute(['c' => $condominiumId]);
        return [
            'devices' => $deviceRows,
            'staff' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'status' => (string)$r['status'],
                'locked' => $r['locked_until'] !== null && (string)$r['locked_until'] > $now, 'last_shift' => $r['last_shift']], $staff->fetchAll(PDO::FETCH_ASSOC)),
            'gatehouses' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $gatehouses->fetchAll(PDO::FETCH_ASSOC)),
        ];
    }

    /**
     * Novo aparelho: devolve o código de ativação (só agora; o banco guarda o sha256).
     *
     * @return array{id:int, code:string, expires_at:string}
     */
    public function createDevice(User $user, int $condominiumId, mixed $label, mixed $gatehouseId = null): array
    {
        $this->scope->assertAccess($user, $condominiumId);
        $name = self::cleanName(is_string($label) && trim($label) !== '' ? $label : 'Tablet da portaria');
        $gatehouse = null;
        if ($gatehouseId !== null && $gatehouseId !== '') {
            $gatehouse = filter_var($gatehouseId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $check = $this->pdo->prepare("SELECT id FROM erp_gatehouses WHERE id = :id AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL");
            $check->execute(['id' => (int)$gatehouse, 'c' => $condominiumId]);
            if ($gatehouse === false || !$check->fetchColumn()) {
                throw new InvalidArgumentException('Escolha uma portaria ativa deste condomínio.');
            }
        }
        $code = self::newCode();
        $expires = date('Y-m-d H:i:s', time() + self::CODE_HOURS * 3600);
        $this->pdo->prepare('INSERT INTO erp_gatehouse_devices (condominium_id, gatehouse_id, label, activation_code_hash, activation_expires_at, created_by)
            VALUES (?, ?, ?, ?, ?, ?)')->execute([$condominiumId, $gatehouse === null ? null : (int)$gatehouse, $name,
            hash('sha256', (string)self::normalizeCode($code)), $expires, (int)$user->id]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_gatehouse_devices', $id, null, ['condominium_id' => $condominiumId, 'label' => $name, 'gatehouse_id' => $gatehouse]);
        return ['id' => $id, 'code' => $code, 'expires_at' => $expires];
    }

    /** Desliga o aparelho: o token deixa de valer e os turnos abertos terminam. */
    public function revokeDevice(User $user, int $deviceId): void
    {
        $row = $this->device($deviceId);
        $this->scope->assertAccess($user, (int)$row['condominium_id']);
        if ($row['revoked_at'] !== null) {
            throw new DomainException('Este aparelho já está desligado.');
        }
        $this->pdo->prepare('UPDATE erp_gatehouse_devices SET revoked_at = NOW(), token_hash = NULL, activation_code_hash = NULL WHERE id = ?')->execute([$deviceId]);
        $this->pdo->prepare('UPDATE erp_gatehouse_shifts SET ended_at = NOW() WHERE device_id = ? AND ended_at IS NULL')->execute([$deviceId]);
        Audit::record('update', 'erp_gatehouse_devices', $deviceId, ['revoked_at' => null], ['revoked_at' => date('Y-m-d H:i:s'), 'condominium_id' => (int)$row['condominium_id']]);
    }

    /** Porteiro novo com PIN. */
    public function createStaff(User $user, int $condominiumId, mixed $name, mixed $pin): int
    {
        $this->scope->assertAccess($user, $condominiumId);
        $clean = self::cleanName($name);
        if (($problem = self::pinProblem($pin)) !== null) {
            throw new InvalidArgumentException($problem);
        }
        $dup = $this->pdo->prepare("SELECT id FROM erp_gatehouse_staff WHERE condominium_id = ? AND name = ? AND status = 'active'");
        $dup->execute([$condominiumId, $clean]);
        if ($dup->fetchColumn()) {
            throw new DomainException('Já existe um porteiro ativo com este nome neste condomínio. Use um sobrenome ou apelido.');
        }
        $this->pdo->prepare('INSERT INTO erp_gatehouse_staff (condominium_id, name, pin_hash, created_by, updated_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$condominiumId, $clean, password_hash((string)$pin, PASSWORD_DEFAULT), (int)$user->id, (int)$user->id]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_gatehouse_staff', $id, null, ['condominium_id' => $condominiumId, 'name' => $clean]);
        return $id;
    }

    /** Troca o PIN (e destrava). */
    public function resetPin(User $user, int $staffId, mixed $pin): void
    {
        $row = $this->staff($staffId);
        $this->scope->assertAccess($user, (int)$row['condominium_id']);
        if (($problem = self::pinProblem($pin)) !== null) {
            throw new InvalidArgumentException($problem);
        }
        $this->pdo->prepare('UPDATE erp_gatehouse_staff SET pin_hash = ?, failed_attempts = 0, locked_until = NULL, updated_by = ? WHERE id = ?')
            ->execute([password_hash((string)$pin, PASSWORD_DEFAULT), (int)$user->id, $staffId]);
        Audit::record('update', 'erp_gatehouse_staff', $staffId, ['pin' => 'old'], ['pin' => 'new', 'condominium_id' => (int)$row['condominium_id']]);
    }

    /** Ativa ou desativa o porteiro. Desativado sai do app na hora (turnos abertos terminam). */
    public function setStaffStatus(User $user, int $staffId, bool $active): void
    {
        $row = $this->staff($staffId);
        $this->scope->assertAccess($user, (int)$row['condominium_id']);
        $status = $active ? 'active' : 'inactive';
        $this->pdo->prepare('UPDATE erp_gatehouse_staff SET status = ?, failed_attempts = 0, locked_until = NULL, updated_by = ? WHERE id = ?')->execute([$status, (int)$user->id, $staffId]);
        if (!$active) {
            $this->pdo->prepare('UPDATE erp_gatehouse_shifts SET ended_at = NOW() WHERE staff_id = ? AND ended_at IS NULL')->execute([$staffId]);
        }
        Audit::record('update', 'erp_gatehouse_staff', $staffId, ['status' => (string)$row['status']], ['status' => $status]);
    }

    // ---------------------------------------------------------------- app (aparelho e turno)

    /**
     * Ativa o aparelho com o código. Devolve o token (só agora) e os dados do aparelho.
     *
     * @return array{device_token:string, device:array}
     */
    public function activate(mixed $code, mixed $label = null): array
    {
        $normalized = self::normalizeCode($code);
        if ($normalized === null) {
            throw new InvalidArgumentException('Código inválido. Ele tem 8 letras e números, como ABCD-EF23.');
        }
        $stmt = $this->pdo->prepare('SELECT id, condominium_id, activation_expires_at FROM erp_gatehouse_devices
            WHERE activation_code_hash = ? AND revoked_at IS NULL AND activated_at IS NULL');
        $stmt->execute([hash('sha256', $normalized)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || (string)$row['activation_expires_at'] < date('Y-m-d H:i:s')) {
            throw new RegistryNotFound();
        }
        $token = self::DEVICE_PREFIX . bin2hex(random_bytes(32));
        $update = $this->pdo->prepare('UPDATE erp_gatehouse_devices SET token_hash = ?, activation_code_hash = NULL, activation_expires_at = NULL,
            activated_at = NOW(), last_seen_at = NOW() WHERE id = ? AND activated_at IS NULL AND revoked_at IS NULL');
        $update->execute([hash('sha256', $token), (int)$row['id']]);
        if ($update->rowCount() !== 1) {
            throw new RegistryNotFound();
        }
        Audit::record('update', 'erp_gatehouse_devices', (int)$row['id'], ['activated_at' => null], ['activated_at' => date('Y-m-d H:i:s'), 'condominium_id' => (int)$row['condominium_id']]);
        $device = $this->deviceByToken($token);
        return ['device_token' => $token, 'device' => $this->publicDevice((array)$device)];
    }

    /** Aparelho do token (ativo e não desligado), ou null. Marca o último acesso. */
    public function deviceByToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare("SELECT d.id, d.condominium_id, d.gatehouse_id, d.label, c.name AS condominium_name, g.name AS gatehouse_name, g.phone AS gatehouse_phone
            FROM erp_gatehouse_devices d JOIN condominiums c ON c.id = d.condominium_id
            LEFT JOIN erp_gatehouses g ON g.id = d.gatehouse_id AND g.deleted_at IS NULL
            WHERE d.token_hash = ? AND d.revoked_at IS NULL AND c.status = 'active'");
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $this->pdo->prepare('UPDATE erp_gatehouse_devices SET last_seen_at = NOW() WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 1 MINUTE)')->execute([(int)$row['id']]);
        return self::context($row);
    }

    /** Turno aberto do token (aparelho ativo, porteiro ativo, dentro do prazo), ou null. */
    public function shiftByToken(string $token): ?array
    {
        $stmt = $this->pdo->prepare("SELECT t.id AS shift_id, t.started_at, t.expires_at, s.id AS staff_id, s.name AS staff_name,
                d.id, d.condominium_id, d.gatehouse_id, d.label, c.name AS condominium_name, g.name AS gatehouse_name, g.phone AS gatehouse_phone
            FROM erp_gatehouse_shifts t
            JOIN erp_gatehouse_devices d ON d.id = t.device_id AND d.revoked_at IS NULL AND d.token_hash IS NOT NULL
            JOIN erp_gatehouse_staff s ON s.id = t.staff_id AND s.status = 'active' AND s.condominium_id = d.condominium_id
            JOIN condominiums c ON c.id = d.condominium_id AND c.status = 'active'
            LEFT JOIN erp_gatehouses g ON g.id = d.gatehouse_id AND g.deleted_at IS NULL
            WHERE t.token_hash = ? AND t.ended_at IS NULL AND t.expires_at > NOW()");
        $stmt->execute([hash('sha256', $token)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $this->pdo->prepare('UPDATE erp_gatehouse_shifts SET last_seen_at = NOW() WHERE id = ? AND last_seen_at < NOW() - INTERVAL 1 MINUTE')->execute([(int)$row['shift_id']]);
        return self::context($row) + ['shift_id' => (int)$row['shift_id'], 'staff_id' => (int)$row['staff_id'], 'staff_name' => (string)$row['staff_name'],
            'shift_started_at' => (string)$row['started_at'], 'shift_expires_at' => (string)$row['expires_at']];
    }

    /** Porteiros ativos do condomínio do aparelho (só id e nome), para a tela "Quem está no turno?". */
    public function staffFor(array $device): array
    {
        $stmt = $this->pdo->prepare("SELECT id, name FROM erp_gatehouse_staff WHERE condominium_id = ? AND status = 'active' ORDER BY name LIMIT 50");
        $stmt->execute([$device['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Abre o turno com o PIN. Errar 5 vezes trava o porteiro por 15 minutos.
     *
     * @return array{shift_token:string, staff:array{id:int, name:string}, expires_at:string}
     */
    public function startShift(array $device, mixed $staffId, mixed $pin): array
    {
        $id = filter_var($staffId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $stmt = $this->pdo->prepare("SELECT id, name, pin_hash, failed_attempts, locked_until FROM erp_gatehouse_staff WHERE id = ? AND condominium_id = ? AND status = 'active'");
        $stmt->execute([(int)$id, $device['condominium_id']]);
        $staff = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($id === false || !is_array($staff)) {
            throw new RegistryNotFound();
        }
        if ($staff['locked_until'] !== null && (string)$staff['locked_until'] > date('Y-m-d H:i:s')) {
            throw new DomainException('PIN errado muitas vezes. Espere ' . self::PIN_LOCK_MINUTES . ' minutos ou peça à Connect para trocar o PIN.');
        }
        if (!is_string($pin) || preg_match('/^\d{4}$/', $pin) !== 1 || !password_verify($pin, (string)$staff['pin_hash'])) {
            $tries = (int)$staff['failed_attempts'] + 1;
            $lock = $tries >= self::PIN_TRIES ? date('Y-m-d H:i:s', time() + self::PIN_LOCK_MINUTES * 60) : null;
            $this->pdo->prepare('UPDATE erp_gatehouse_staff SET failed_attempts = ?, locked_until = ? WHERE id = ?')->execute([$lock !== null ? 0 : $tries, $lock, (int)$staff['id']]);
            throw new InvalidArgumentException($lock !== null ? 'PIN errado muitas vezes. Espere ' . self::PIN_LOCK_MINUTES . ' minutos.' : 'PIN errado. Tente de novo.');
        }
        $this->pdo->prepare('UPDATE erp_gatehouse_staff SET failed_attempts = 0, locked_until = NULL WHERE id = ?')->execute([(int)$staff['id']]);
        // Um turno aberto por aparelho: quem entra encerra o turno anterior.
        $this->pdo->prepare('UPDATE erp_gatehouse_shifts SET ended_at = NOW() WHERE device_id = ? AND ended_at IS NULL')->execute([$device['device_id']]);
        $token = self::SHIFT_PREFIX . bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + self::SHIFT_HOURS * 3600);
        $this->pdo->prepare('INSERT INTO erp_gatehouse_shifts (device_id, staff_id, token_hash, started_at, last_seen_at, expires_at) VALUES (?, ?, ?, NOW(), NOW(), ?)')
            ->execute([$device['device_id'], (int)$staff['id'], hash('sha256', $token), $expires]);
        $shiftId = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_gatehouse_shifts', $shiftId, null, ['porteiro' => (string)$staff['name'], 'device_id' => $device['device_id'], 'condominium_id' => $device['condominium_id']]);
        return ['shift_token' => $token, 'staff' => ['id' => (int)$staff['id'], 'name' => (string)$staff['name']], 'expires_at' => $expires];
    }

    public function endShift(array $shift): void
    {
        $this->pdo->prepare('UPDATE erp_gatehouse_shifts SET ended_at = NOW() WHERE id = ? AND ended_at IS NULL')->execute([$shift['shift_id']]);
    }

    /** O que o app pode mostrar do aparelho. */
    public function publicDevice(array $device): array
    {
        return ['id' => $device['device_id'], 'label' => $device['label'], 'condominium' => ['id' => $device['condominium_id'], 'name' => $device['condominium_name']],
            'gatehouse' => $device['gatehouse_id'] !== null ? ['id' => $device['gatehouse_id'], 'name' => $device['gatehouse_name']] : null];
    }

    private static function context(array $row): array
    {
        return ['device_id' => (int)$row['id'], 'condominium_id' => (int)$row['condominium_id'], 'condominium_name' => (string)$row['condominium_name'],
            'gatehouse_id' => $row['gatehouse_id'] !== null ? (int)$row['gatehouse_id'] : null, 'gatehouse_name' => $row['gatehouse_name'] !== null ? (string)$row['gatehouse_name'] : null,
            'gatehouse_phone' => $row['gatehouse_phone'] ?? null, 'label' => (string)$row['label']];
    }

    private function device(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT id, condominium_id, revoked_at FROM erp_gatehouse_devices WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RegistryNotFound();
        }
        return $row;
    }

    private function staff(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT id, condominium_id, status FROM erp_gatehouse_staff WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RegistryNotFound();
        }
        return $row;
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Inspections\Geo;
use Source\Services\LoginThrottle;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Audit;
use Source\Support\MailTemplate;
use Source\Support\SecretBox;

/**
 * Ponto dos funcionários pelo app Connect Ponto (ADR 0697), como controle interno (decisão do Djalma, 28/11/2026).
 *
 * Quem bate: o funcionário do condomínio (erp_employees; empregador = o condomínio) e a equipe da Connect (users com
 * erp.access; empregador = a Connect). Cada um usa UM celular, ativado com um código de 6 números que o gestor gera
 * no ERP (24 horas, uso único). Ativar um celular novo desliga o anterior.
 *
 * Onde bate: o funcionário só no prédio do condomínio dele; a equipe no escritório da Connect ou em qualquer prédio
 * do escopo dela. O ponto do prédio é o mesmo da vistoria (condominium_geolocations). A regra de aceitar ou recusar
 * fica em TimeClockRules::evaluate(); a recusa vira tentativa (90 dias), que o gestor vê.
 *
 * Marcações: só inclusão. NSR e sha256 encadeado por empregador. Ajuste é pedido: aprovado, inclui uma marcação nova
 * (method = adjustment) ou desconsidera uma existente, e o original continua guardado.
 *
 * Escopo (ADR-002): funcionário de condomínio fora do escopo = 404; equipe da Connect só para quem tem acesso global.
 */
final class TimeClock
{
    public const ADJUST_REASON_MAX = 255;
    /** Até quantos dias atrás o gestor pode ajustar uma batida no ERP (ADR 0721). */
    public const MANAGER_ADJUST_DAYS = 366;

    private PDO $pdo;
    private CondominiumScope $scope;
    private ?LoginThrottle $throttle;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null, ?LoginThrottle $throttle = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->throttle = $throttle;
    }

    // ---------------------------------------------------------------- celular (app Connect Ponto)

    /**
     * Ativa o celular com CPF e código. Devolve o token (só desta vez; o banco guarda o sha256).
     *
     * @return array{token:string, worker:array}
     */
    public function activate(mixed $cpf, mixed $code, mixed $deviceName, ?string $ip = null, ?DateTimeImmutable $now = null): array
    {
        $now ??= TimeClockRules::now();
        $document = TimeClockRules::cpf($cpf);
        $digits = TimeClockRules::activationCode($code);
        $throttle = $this->throttle ?? new LoginThrottle($this->pdo);
        $subjects = LoginThrottle::subjects('ponto:' . ($document ?? (string)$cpf), $ip);
        if ($throttle->blocked(LoginThrottle::LOGIN, $subjects)) {
            throw new TimeClockError('too_many_attempts', 'Muitas tentativas. Espere 15 minutos e tente de novo.', 429);
        }
        if ($document === null || $digits === null) {
            $throttle->fail(LoginThrottle::LOGIN, $subjects);
            throw new TimeClockError('invalid_activation', 'CPF ou código não conferem. Confira o código com o gestor.', 401);
        }
        $stmt = $this->pdo->prepare("SELECT d.id, d.activation_hash, d.worker_type, d.employee_id, d.user_id
            FROM erp_time_clock_devices d
            LEFT JOIN erp_employees e ON e.id = d.employee_id
            LEFT JOIN users u ON u.id = d.user_id
            WHERE d.token_hash IS NULL AND d.revoked_at IS NULL AND d.activation_hash IS NOT NULL AND d.activation_expires_at > :now
              AND (e.document = :doc OR REGEXP_REPLACE(COALESCE(u.document, ''), '[^0-9]', '') = :doc2)");
        $stmt->execute(['now' => $now->format('Y-m-d H:i:s'), 'doc' => $document, 'doc2' => $document]);
        $found = null;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (hash_equals((string)$row['activation_hash'], hash('sha256', $digits))) {
                $found = $row;
                break;
            }
        }
        if ($found === null) {
            $throttle->fail(LoginThrottle::LOGIN, $subjects);
            throw new TimeClockError('invalid_activation', 'CPF ou código não conferem. Confira o código com o gestor.', 401);
        }
        $throttle->clear(LoginThrottle::LOGIN, $subjects);
        $token = bin2hex(random_bytes(32));
        $name = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$deviceName) ?? ''), 0, 80) ?: null;
        $this->pdo->beginTransaction();
        try {
            // Um celular por pessoa: o anterior para de funcionar.
            $column = $found['worker_type'] === 'employee' ? 'employee_id' : 'user_id';
            $this->pdo->prepare("UPDATE erp_time_clock_devices SET revoked_at = :now, revoked_reason = 'replaced'
                WHERE {$column} = :worker AND id <> :id AND revoked_at IS NULL")
                ->execute(['now' => $now->format('Y-m-d H:i:s'), 'worker' => (int)$found[$column], 'id' => (int)$found['id']]);
            $this->pdo->prepare('UPDATE erp_time_clock_devices SET token_hash = :hash, activation_hash = NULL, activation_code_enc = NULL, activation_expires_at = NULL,
                device_name = :name, activated_at = :now, last_seen_at = :now2 WHERE id = :id')
                ->execute(['hash' => hash('sha256', $token), 'name' => $name, 'now' => $now->format('Y-m-d H:i:s'), 'now2' => $now->format('Y-m-d H:i:s'), 'id' => (int)$found['id']]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        $device = $this->deviceRow((int)$found['id']);
        $worker = $this->worker($device);
        if ($worker === null) {
            throw new TimeClockError('worker_inactive', 'Seu cadastro não está ativo para bater ponto. Fale com o gestor.', 403);
        }
        AppLogger::log('info', 'Celular ativado para o ponto', ['event_type' => 'time_clock_device_activated', 'device_id' => (int)$found['id']], 'erp');
        return ['token' => $token, 'worker' => $this->publicWorker($worker)];
    }

    /** Celular pelo token do cabeçalho. Token desconhecido, desligado ou de pessoa inativa = null. */
    public function authenticate(?string $token, ?DateTimeImmutable $now = null): ?array
    {
        if ($token === null || preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM erp_time_clock_devices WHERE token_hash = :hash AND revoked_at IS NULL LIMIT 1');
        $stmt->execute(['hash' => hash('sha256', $token)]);
        $device = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$device) {
            return null;
        }
        $worker = $this->worker($device);
        if ($worker === null) {
            return null;
        }
        $now ??= TimeClockRules::now();
        if ($device['last_seen_at'] === null || strtotime((string)$device['last_seen_at']) < $now->getTimestamp() - 300) {
            $this->pdo->prepare('UPDATE erp_time_clock_devices SET last_seen_at = :now WHERE id = :id')->execute(['now' => $now->format('Y-m-d H:i:s'), 'id' => (int)$device['id']]);
        }
        return ['device' => $device, 'worker' => $worker];
    }

    /** Sai: o celular é desligado e precisa de um código novo. */
    public function logout(array $session): void
    {
        $this->pdo->prepare("UPDATE erp_time_clock_devices SET revoked_at = :now, revoked_reason = 'logout' WHERE id = :id AND revoked_at IS NULL")
            ->execute(['now' => TimeClockRules::now()->format('Y-m-d H:i:s'), 'id' => (int)$session['device']['id']]);
    }

    /** Tela inicial do app: quem é, onde pode bater, as marcações de hoje e o que o botão faz agora. */
    public function me(array $session, ?DateTimeImmutable $now = null): array
    {
        $now ??= TimeClockRules::now();
        $worker = $session['worker'];
        $recent = $this->effectivePunches($worker, $now->modify('-' . (TimeClockRules::MAX_SHIFT_H + 24) . ' hours'), $now->modify('+1 day'));
        $today = array_values(array_filter($recent, static fn (array $p): bool => substr((string)$p['punched_at'], 0, 10) === $now->format('Y-m-d')));
        return [
            'worker' => $this->publicWorker($worker),
            'places' => array_map(static fn (array $p): array => ['key' => $p['key'], 'name' => $p['name'], 'latitude' => $p['latitude'], 'longitude' => $p['longitude'], 'radius_m' => TimeClockRules::radius($p['radius_m'])], $this->places($worker)),
            'today' => array_map(fn (array $p): array => $this->publicPunch($p), $today),
            'next' => TimeClockRules::nextKind($recent, $now),
            'server_time' => $now->format(DATE_ATOM),
            'rules' => ['max_accuracy_m' => TimeClockRules::MAX_ACCURACY_M, 'qr_max_m' => TimeClockRules::QR_MAX_M],
        ];
    }

    /**
     * Bate o ponto. Recusa = TimeClockError 422 com o motivo (e a tentativa fica registrada). Reenviar o mesmo client_id
     * devolve a mesma marcação (fila sem internet do app).
     */
    public function punch(array $session, array $input, ?DateTimeImmutable $now = null): array
    {
        $now ??= TimeClockRules::now();
        $device = $session['device'];
        $worker = $session['worker'];
        $clientId = is_string($input['client_id'] ?? null) && preg_match('/^[0-9a-fA-F-]{36}$/', $input['client_id']) === 1 ? strtolower($input['client_id']) : null;
        if ($clientId !== null) {
            $same = $this->pdo->prepare('SELECT * FROM erp_time_clock_punches WHERE device_id = :device AND client_id = :client LIMIT 1');
            $same->execute(['device' => (int)$device['id'], 'client' => $clientId]);
            if ($row = $same->fetch(PDO::FETCH_ASSOC)) {
                return $this->receipt($row, $worker) + ['repeated' => true];
            }
        }
        $offline = filter_var($input['offline'] ?? false, FILTER_VALIDATE_BOOL);
        $at = TimeClockRules::punchTime($offline, is_string($input['device_time'] ?? null) ? $input['device_time'] : null, $now);
        if ($at === null) {
            throw new TimeClockError('invalid_time', 'A hora desta marcação feita sem internet não confere. Peça um ajuste ao gestor.', 422);
        }
        $lat = Geo::latitude($input['latitude'] ?? null);
        $lng = Geo::longitude($input['longitude'] ?? null);
        $accuracy = Geo::accuracy($input['accuracy'] ?? null);
        $mocked = filter_var($input['mocked'] ?? false, FILTER_VALIDATE_BOOL);
        $places = $this->places($worker);
        $qrPlace = null;
        if (($input['qr'] ?? null) !== null && $input['qr'] !== '') {
            $qrPlace = $this->qrPlace(TimeClockRules::qrToken($input['qr'])) ?? '';
        }
        $decision = TimeClockRules::evaluate($lat, $lng, $accuracy, $mocked, array_map(static fn (array $p): array => ['key' => $p['key'], 'latitude' => $p['latitude'], 'longitude' => $p['longitude'], 'radius_m' => $p['radius_m']], $places), $qrPlace);
        if (!$decision['ok']) {
            $this->attempt($device, (string)$decision['reason'], $decision['place'], $decision['distance_m'], $accuracy);
            throw new TimeClockError('punch_refused', TimeClockRules::REASONS[$decision['reason']] ?? 'Não foi possível bater o ponto agora.', 422,
                ['reason' => $decision['reason'], 'distance_m' => $decision['distance_m']]);
        }
        $last = $this->pdo->prepare('SELECT punched_at FROM erp_time_clock_punches WHERE ' . $this->workerWhere($worker) . ' ORDER BY punched_at DESC, id DESC LIMIT 1');
        $last->execute($this->workerParams($worker));
        $lastAt = $last->fetchColumn();
        if (!$offline && is_string($lastAt) && abs($at->getTimestamp() - strtotime($lastAt)) < TimeClockRules::DOUBLE_TAP_S) {
            throw new TimeClockError('double_tap', 'Você acabou de bater o ponto. Espere um minuto para bater de novo.', 409);
        }
        [$type, $id] = explode(':', (string)$decision['place']);
        $row = $this->insertPunch($worker, [
            'condominium_id' => $type === 'condo' ? (int)$id : null,
            'office_id' => $type === 'office' ? (int)$id : null,
            'punched_at' => $at, 'received_at' => $now, 'method' => $decision['method'], 'offline' => $offline,
            'latitude' => $lat, 'longitude' => $lng, 'accuracy_m' => $accuracy, 'distance_m' => $decision['distance_m'],
            'device_id' => (int)$device['id'], 'client_id' => $clientId, 'adjustment_id' => null,
        ]);
        return $this->receipt($row, $worker);
    }

    /** Espelho do mês para o próprio funcionário (aba Meu mês do app). */
    public function myMonth(array $session, mixed $month): array
    {
        return $this->monthFor($session['worker'], $month);
    }

    /** Comprovantes do app: as marcações mais recentes da pessoa, com o comprovante de cada uma. */
    public function myReceipts(array $session, int $limit = 60): array
    {
        $worker = $session['worker'];
        $stmt = $this->pdo->prepare('SELECT * FROM erp_time_clock_punches WHERE ' . $this->workerWhere($worker) . ' ORDER BY punched_at DESC, id DESC LIMIT ' . max(1, min(200, $limit)));
        $stmt->execute($this->workerParams($worker));
        return array_map(fn (array $row): array => $this->receipt($row, $worker), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Pedido de ajuste pelo app: incluir uma marcação que faltou ou desconsiderar uma errada. */
    public function requestAdjustment(array $session, array $input, ?DateTimeImmutable $now = null): array
    {
        $now ??= TimeClockRules::now();
        $worker = $session['worker'];
        $kind = in_array($input['kind'] ?? null, ['include', 'disregard'], true) ? $input['kind'] : null;
        $reason = trim((string)($input['reason'] ?? ''));
        if ($kind === null) {
            throw new TimeClockError('validation_failed', 'Escolha incluir uma marcação ou desconsiderar uma errada.');
        }
        if (mb_strlen($reason) < 5) {
            throw new TimeClockError('validation_failed', 'Conte o motivo do ajuste (pelo menos 5 letras).');
        }
        $punchId = null;
        $requested = null;
        if ($kind === 'disregard') {
            $punchId = (int)($input['punch_id'] ?? 0);
            $own = $this->pdo->prepare('SELECT id FROM erp_time_clock_punches WHERE id = :id AND ' . $this->workerWhere($worker));
            $own->execute(['id' => $punchId] + $this->workerParams($worker));
            if (!$own->fetchColumn()) {
                throw TimeClockError::notFound('Marcação');
            }
        } else {
            try {
                $requested = new DateTimeImmutable((string)($input['requested_at'] ?? ''), TimeClockRules::zone());
            } catch (\Exception) {
                $requested = null;
            }
            if ($requested === null || trim((string)($input['requested_at'] ?? '')) === '' || $requested > $now || $requested < $now->modify('-62 days')) {
                throw new TimeClockError('validation_failed', 'Informe o dia e a hora da marcação que faltou (até 2 meses atrás).');
            }
        }
        $this->pdo->prepare('INSERT INTO erp_time_clock_adjustments (kind, worker_type, employee_id, user_id, condominium_id, punch_id, requested_at, reason)
            VALUES (:kind, :type, :employee, :user, :condo, :punch, :requested, :reason)')
            ->execute(['kind' => $kind, 'type' => $worker['type'], 'employee' => $worker['employee_id'], 'user' => $worker['user_id'],
                'condo' => $worker['type'] === 'employee' ? $worker['condominium_id'] : null, 'punch' => $punchId,
                'requested' => $requested?->format('Y-m-d H:i:s'), 'reason' => mb_substr($reason, 0, self::ADJUST_REASON_MAX)]);
        return ['id' => (int)$this->pdo->lastInsertId(), 'status' => 'pending'];
    }

    // ---------------------------------------------------------------- ERP (gestor)

    /**
     * Quem bate ponto: funcionários ativos do condomínio (condominium_id) ou a equipe da Connect (null, só acesso global),
     * com o celular, a última marcação e as tentativas recusadas dos últimos 7 dias.
     */
    public function workers(User $user, ?int $condominiumId): array
    {
        if ($condominiumId !== null) {
            $this->assertCondo($user, $condominiumId);
            $stmt = $this->pdo->prepare("SELECT 'employee' AS type, e.id, e.name, e.job, e.shift, e.document FROM erp_employees e
                WHERE e.condominium_id = :condo AND e.deleted_at IS NULL AND e.status = 'active' AND (e.terminated_on IS NULL OR e.terminated_on >= CURDATE())
                ORDER BY e.name");
            $stmt->execute(['condo' => $condominiumId]);
        } else {
            $this->assertTeam($user);
            $stmt = $this->pdo->query("SELECT 'team' AS type, u.id, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS name, NULL AS job, NULL AS shift, u.document
                FROM users u WHERE u.id IN (SELECT DISTINCT ur.user_id FROM access_user_roles ur JOIN access_roles r ON r.id = ur.role_id
                    WHERE r.slug IN ('super_admin','manager','admin_assistant','financial','operator','attendant'))
                ORDER BY name");
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        // O código de ativação fica à vista na linha (ADR 0721), só para quem pode gerar código.
        $canManage = Access::can('erp.time_clock.manage', $user);
        $nowText = TimeClockRules::now()->format('Y-m-d H:i:s');
        foreach ($rows as $row) {
            $column = $row['type'] === 'employee' ? 'employee_id' : 'user_id';
            $device = $this->pdo->prepare("SELECT id, device_name, activated_at, last_seen_at, activation_expires_at, activation_code_enc, token_hash IS NOT NULL AS active
                FROM erp_time_clock_devices WHERE {$column} = :id AND revoked_at IS NULL ORDER BY id DESC LIMIT 1");
            $device->execute(['id' => (int)$row['id']]);
            $d = $device->fetch(PDO::FETCH_ASSOC) ?: null;
            $last = $this->pdo->prepare("SELECT punched_at FROM erp_time_clock_punches WHERE {$column} = :id ORDER BY punched_at DESC, id DESC LIMIT 1");
            $last->execute(['id' => (int)$row['id']]);
            $refused = $this->pdo->prepare("SELECT COUNT(*) FROM erp_time_clock_attempts a JOIN erp_time_clock_devices d ON d.id = a.device_id
                WHERE d.{$column} = :id AND a.created_at >= :since");
            $refused->execute(['id' => (int)$row['id'], 'since' => TimeClockRules::now()->modify('-7 days')->format('Y-m-d H:i:s')]);
            $out[] = [
                'type' => $row['type'], 'id' => (int)$row['id'], 'name' => (string)$row['name'], 'job' => $row['job'], 'shift' => $row['shift'],
                'document_masked' => TimeClockRules::maskCpf($row['document']),
                'device' => $d === null ? null : ['id' => (int)$d['id'], 'name' => $d['device_name'], 'state' => (int)$d['active'] === 1 ? 'active' : 'waiting',
                    'activated_at' => $d['activated_at'], 'last_seen_at' => $d['last_seen_at'], 'code_expires_at' => $d['activation_expires_at'],
                    'code' => $canManage ? $this->storedCode($d, $row['type'], (int)$row['id']) : null,
                    'code_expired' => (int)$d['active'] !== 1 && $d['activation_expires_at'] !== null && (string)$d['activation_expires_at'] <= $nowText],
                'last_punch_at' => $last->fetchColumn() ?: null,
                'refused_7d' => (int)$refused->fetchColumn(),
            ];
        }
        return $out;
    }

    /** Gera o código de ativação (mostrado uma vez). Códigos ainda não usados da mesma pessoa deixam de valer. */
    public function issueActivation(User $user, string $type, int $id, ?DateTimeImmutable $now = null): array
    {
        $now ??= TimeClockRules::now();
        $condo = $this->assertWorker($user, $type, $id);
        $column = $type === 'employee' ? 'employee_id' : 'user_id';
        if ($type === 'team') {
            $member = (new User())->findById($id);
            if (!$member || !Access::can('erp.access', $member)) {
                throw new TimeClockError('worker_inactive', 'Esta conta não tem acesso ao ERP, então não bate ponto como equipe.', 409);
            }
            if (TimeClockRules::cpf($member->document ?? null) === null) {
                throw new TimeClockError('missing_document', 'Cadastre o CPF desta pessoa antes de ativar o celular.', 409);
            }
        }
        $code = TimeClockRules::newActivationCode();
        $this->pdo->prepare("UPDATE erp_time_clock_devices SET revoked_at = :now, revoked_reason = 'new_code', activation_code_enc = NULL
            WHERE {$column} = :id AND token_hash IS NULL AND revoked_at IS NULL")->execute(['now' => $now->format('Y-m-d H:i:s'), 'id' => $id]);
        $this->pdo->prepare("INSERT INTO erp_time_clock_devices (worker_type, {$column}, condominium_id, activation_hash, activation_code_enc, activation_expires_at, created_by)
            VALUES (:type, :id, :condo, :hash, :enc, :expires, :by)")
            ->execute(['type' => $type, 'id' => $id, 'condo' => $condo, 'hash' => hash('sha256', $code), 'enc' => self::sealCode($code, $type, $id),
                'expires' => $now->modify('+' . TimeClockRules::ACTIVATION_TTL_H . ' hours')->format('Y-m-d H:i:s'), 'by' => (int)$user->id]);
        $deviceId = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_time_clock_devices', $deviceId, null, ['worker_type' => $type, $column => $id]);
        return ['device_id' => $deviceId, 'code' => $code, 'expires_at' => $now->modify('+' . TimeClockRules::ACTIVATION_TTL_H . ' hours')->format(DATE_ATOM)];
    }

    /**
     * Código de ativação guardado cifrado (AES-256-GCM, CONNECT_2FA_KEY), para o gestor ver de novo na linha da
     * pessoa enquanto não é usado (ADR 0721). Sem a chave configurada, não guarda: o código aparece só uma vez.
     */
    private static function sealCode(string $code, string $type, int $id): ?string
    {
        return SecretBox::isConfigured() ? (new SecretBox())->encrypt($code, self::codeContext($type, $id)) : null;
    }

    /** Código ainda valendo (não usado, não vencido), ou null. */
    private function storedCode(array $device, string $type, int $id): ?string
    {
        if ((int)$device['active'] === 1 || empty($device['activation_code_enc']) || !SecretBox::isConfigured()
            || (string)$device['activation_expires_at'] <= TimeClockRules::now()->format('Y-m-d H:i:s')) {
            return null;
        }
        try {
            return (new SecretBox())->decrypt((string)$device['activation_code_enc'], self::codeContext($type, $id));
        } catch (\Throwable) {
            return null;
        }
    }

    private static function codeContext(string $type, int $id): string
    {
        return 'time_clock.activation.' . $type . ':' . $id;
    }

    /** Desliga o celular (perdeu, trocou, saiu da empresa). */
    public function revokeDevice(User $user, int $deviceId): void
    {
        $row = $this->deviceRow($deviceId);
        if ($row === null) {
            throw TimeClockError::notFound('Celular');
        }
        $this->assertWorker($user, (string)$row['worker_type'], (int)($row['employee_id'] ?? $row['user_id']));
        $this->pdo->prepare("UPDATE erp_time_clock_devices SET revoked_at = :now, revoked_reason = 'manager', activation_code_enc = NULL WHERE id = :id AND revoked_at IS NULL")
            ->execute(['now' => TimeClockRules::now()->format('Y-m-d H:i:s'), 'id' => $deviceId]);
        Audit::record('update', 'erp_time_clock_devices', $deviceId, ['revoked_at' => null], ['revoked_reason' => 'manager']);
    }

    /** Espelho do mês de uma pessoa, para o gestor. */
    public function mirrorFor(User $user, string $type, int $id, mixed $month): array
    {
        $this->assertWorker($user, $type, $id);
        $worker = $this->workerFrom($type, $id);
        if ($worker === null) {
            throw TimeClockError::notFound('Funcionário');
        }
        return $this->monthFor($worker, $month) + ['worker' => $this->publicWorker($worker)];
    }

    /** Pedidos de ajuste do condomínio (ou da equipe, com null), os pendentes primeiro. */
    public function adjustments(User $user, ?int $condominiumId, ?string $status = 'pending'): array
    {
        if ($condominiumId !== null) {
            $this->assertCondo($user, $condominiumId);
            $where = "a.worker_type = 'employee' AND a.condominium_id = :condo";
            $params = ['condo' => $condominiumId];
        } else {
            $this->assertTeam($user);
            $where = "a.worker_type = 'team'";
            $params = [];
        }
        if ($status !== null) {
            $where .= ' AND a.status = :status';
            $params['status'] = $status;
        }
        $stmt = $this->pdo->prepare("SELECT a.*, COALESCE(e.name, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, '')))) AS worker_name, p.punched_at AS punch_at,
                TRIM(CONCAT(COALESCE(rb.first_name, ''), ' ', COALESCE(rb.last_name, ''))) AS requested_by_name
            FROM erp_time_clock_adjustments a
            LEFT JOIN users rb ON rb.id = a.requested_by
            LEFT JOIN erp_employees e ON e.id = a.employee_id
            LEFT JOIN users u ON u.id = a.user_id
            LEFT JOIN erp_time_clock_punches p ON p.id = a.punch_id
            WHERE {$where} ORDER BY a.status = 'pending' DESC, a.id DESC LIMIT 200");
        $stmt->execute($params);
        return array_map(static fn (array $r): array => [
            'id' => (int)$r['id'], 'kind' => $r['kind'], 'status' => $r['status'], 'worker_type' => $r['worker_type'],
            'worker_id' => (int)($r['employee_id'] ?? $r['user_id']), 'worker_name' => $r['worker_name'],
            'requested_at' => $r['requested_at'], 'punch_id' => $r['punch_id'] !== null ? (int)$r['punch_id'] : null, 'punch_at' => $r['punch_at'],
            'reason' => $r['reason'], 'decided_at' => $r['decided_at'], 'decision_note' => $r['decision_note'], 'created_at' => $r['created_at'],
            'by_manager' => $r['requested_by'] !== null, 'requested_by_name' => $r['requested_by'] !== null ? ($r['requested_by_name'] ?: 'Gestor') : null,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Aprova ou recusa o ajuste. Aprovar "incluir" grava uma marcação nova; aprovar "desconsiderar" tira a marcação das horas. */
    public function decide(User $user, int $adjustmentId, bool $approve, ?string $note = null, ?DateTimeImmutable $now = null): array
    {
        $now ??= TimeClockRules::now();
        $stmt = $this->pdo->prepare('SELECT * FROM erp_time_clock_adjustments WHERE id = :id');
        $stmt->execute(['id' => $adjustmentId]);
        $adj = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$adj) {
            throw TimeClockError::notFound('Ajuste');
        }
        $workerId = (int)($adj['employee_id'] ?? $adj['user_id']);
        $this->assertWorker($user, (string)$adj['worker_type'], $workerId);
        if ($adj['status'] !== 'pending') {
            throw new TimeClockError('already_decided', 'Este ajuste já foi decidido.', 409);
        }
        $note = $note !== null ? mb_substr(trim($note), 0, self::ADJUST_REASON_MAX) : null;
        $this->pdo->prepare("UPDATE erp_time_clock_adjustments SET status = :status, decided_by = :by, decided_at = :now, decision_note = :note WHERE id = :id AND status = 'pending'")
            ->execute(['status' => $approve ? 'approved' : 'rejected', 'by' => (int)$user->id, 'now' => $now->format('Y-m-d H:i:s'), 'note' => $note ?: null, 'id' => $adjustmentId]);
        $punch = null;
        if ($approve && $adj['kind'] === 'include') {
            $worker = $this->workerFrom((string)$adj['worker_type'], $workerId);
            if ($worker === null) {
                throw TimeClockError::notFound('Funcionário');
            }
            $punch = $this->insertPunch($worker, [
                'condominium_id' => $worker['type'] === 'employee' ? $worker['condominium_id'] : null, 'office_id' => null,
                'punched_at' => new DateTimeImmutable((string)$adj['requested_at'], TimeClockRules::zone()), 'received_at' => $now,
                'method' => 'adjustment', 'offline' => false, 'latitude' => null, 'longitude' => null, 'accuracy_m' => null, 'distance_m' => null,
                'device_id' => null, 'client_id' => null, 'adjustment_id' => $adjustmentId,
            ]);
        }
        Audit::record('update', 'erp_time_clock_adjustments', $adjustmentId, ['status' => 'pending'], ['status' => $approve ? 'approved' : 'rejected']);
        return ['id' => $adjustmentId, 'status' => $approve ? 'approved' : 'rejected', 'punch_id' => $punch['id'] ?? null];
    }

    /**
     * Ajuste feito pelo gestor no ERP (ADR 0721): incluir a batida esquecida, corrigir o horário de uma batida ou
     * desconsiderar uma batida errada. Motivo obrigatório; fica registrado quem fez e quando. Nada é apagado:
     * "corrigir" desconsidera a original e inclui a nova, e a original continua guardada na cadeia de NSR.
     *
     * @param array{kind?:string, punch_id?:int|string, punched_at?:string, reason?:string} $input
     * @return array{adjustment_ids: list<int>, punch_id: ?int}
     */
    public function adjustByManager(User $user, string $type, int $id, array $input, ?DateTimeImmutable $now = null): array
    {
        $now ??= TimeClockRules::now();
        $this->assertWorker($user, $type, $id);
        $worker = $this->workerFrom($type, $id);
        if ($worker === null) {
            throw TimeClockError::notFound('Funcionário');
        }
        $kind = in_array($input['kind'] ?? null, ['include', 'correct', 'disregard'], true) ? (string)$input['kind'] : null;
        if ($kind === null) {
            throw new TimeClockError('validation_failed', 'Escolha incluir uma batida, corrigir o horário ou desconsiderar uma batida.');
        }
        $reason = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($input['reason'] ?? '')) ?? '');
        if (mb_strlen($reason) < 5) {
            throw new TimeClockError('validation_failed', 'Conte o motivo do ajuste (pelo menos 5 letras).', 422, ['reason' => 'Conte o motivo do ajuste.']);
        }
        $reason = mb_substr($reason, 0, self::ADJUST_REASON_MAX);
        $punchId = null;
        if ($kind !== 'include') {
            $punchId = (int)($input['punch_id'] ?? 0);
            $own = $this->pdo->prepare('SELECT p.id FROM erp_time_clock_punches p WHERE p.id = :id AND ' . $this->workerWhere($worker, 'p.') . "
                AND NOT EXISTS (SELECT 1 FROM erp_time_clock_adjustments a WHERE a.punch_id = p.id AND a.kind = 'disregard' AND a.status = 'approved')");
            $own->execute(['id' => $punchId] + $this->workerParams($worker));
            if (!$own->fetchColumn()) {
                throw new TimeClockError('validation_failed', 'Escolha a batida que vai ser corrigida ou desconsiderada.', 422, ['punch_id' => 'Escolha a batida.']);
            }
        }
        $at = null;
        if ($kind !== 'disregard') {
            $raw = trim((string)($input['punched_at'] ?? ''));
            try {
                $at = $raw === '' ? null : new DateTimeImmutable($raw, TimeClockRules::zone());
            } catch (\Exception) {
                $at = null;
            }
            if ($at === null || $at > $now || $at < $now->modify('-' . self::MANAGER_ADJUST_DAYS . ' days')) {
                throw new TimeClockError('validation_failed', 'Informe o dia e a hora certos da batida (até hoje e no máximo 1 ano atrás).', 422, ['punched_at' => 'Informe o dia e a hora.']);
            }
        }
        $insert = $this->pdo->prepare("INSERT INTO erp_time_clock_adjustments (kind, worker_type, employee_id, user_id, condominium_id, punch_id, requested_at, reason,
                status, requested_by, decided_by, decided_at, decision_note)
            VALUES (:kind, :type, :employee, :user, :condo, :punch, :requested, :reason, 'approved', :by, :by2, :now, :note)");
        $base = ['type' => $worker['type'], 'employee' => $worker['employee_id'], 'user' => $worker['user_id'],
            'condo' => $worker['type'] === 'employee' ? $worker['condominium_id'] : null, 'reason' => $reason,
            'by' => (int)$user->id, 'by2' => (int)$user->id, 'now' => $now->format('Y-m-d H:i:s'), 'note' => 'Ajuste feito pelo gestor no ERP'];
        $ids = [];
        $punch = null;
        $this->pdo->beginTransaction();
        try {
            if ($punchId !== null) {
                $insert->execute($base + ['kind' => 'disregard', 'punch' => $punchId, 'requested' => null]);
                $ids[] = (int)$this->pdo->lastInsertId();
            }
            if ($at !== null) {
                $insert->execute($base + ['kind' => 'include', 'punch' => null, 'requested' => $at->format('Y-m-d H:i:s')]);
                $includeId = (int)$this->pdo->lastInsertId();
                $ids[] = $includeId;
                $punch = $this->insertPunch($worker, [
                    'condominium_id' => $worker['type'] === 'employee' ? $worker['condominium_id'] : null, 'office_id' => null,
                    'punched_at' => $at, 'received_at' => $now, 'method' => 'adjustment', 'offline' => false,
                    'latitude' => null, 'longitude' => null, 'accuracy_m' => null, 'distance_m' => null,
                    'device_id' => null, 'client_id' => null, 'adjustment_id' => $includeId,
                ]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
        foreach ($ids as $adjustmentId) {
            Audit::record('create', 'erp_time_clock_adjustments', $adjustmentId, null, ['kind' => $kind, 'by_manager' => (int)$user->id, 'reason' => $reason]);
        }
        return ['adjustment_ids' => $ids, 'punch_id' => $punch['id'] ?? null];
    }

    /** Escritórios da Connect (equipe). */
    public function offices(User $user): array
    {
        $this->assertTeam($user);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => $r['name'], 'latitude' => (float)$r['latitude'], 'longitude' => (float)$r['longitude'],
            'radius_m' => (int)$r['radius_m'], 'active' => (bool)$r['active']], $this->pdo->query('SELECT * FROM erp_time_clock_offices ORDER BY active DESC, name')->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Cadastra ou altera o escritório (nome, ponto no mapa e raio). */
    public function saveOffice(User $user, array $input): int
    {
        $this->assertTeam($user);
        $name = trim((string)($input['name'] ?? ''));
        $lat = Geo::latitude($input['latitude'] ?? null);
        $lng = Geo::longitude($input['longitude'] ?? null);
        if ($name === '' || mb_strlen($name) > 80 || $lat === null || $lng === null) {
            throw new TimeClockError('validation_failed', 'Informe o nome e a latitude e longitude do escritório.');
        }
        $radius = TimeClockRules::radius($input['radius_m'] ?? TimeClockRules::DEFAULT_RADIUS_M);
        $active = !isset($input['active']) || filter_var($input['active'], FILTER_VALIDATE_BOOL);
        $id = (int)($input['id'] ?? 0);
        if ($id > 0) {
            $this->pdo->prepare('UPDATE erp_time_clock_offices SET name = :name, latitude = :lat, longitude = :lng, radius_m = :radius, active = :active, updated_by = :by WHERE id = :id')
                ->execute(['name' => $name, 'lat' => $lat, 'lng' => $lng, 'radius' => $radius, 'active' => $active ? 1 : 0, 'by' => (int)$user->id, 'id' => $id]);
            Audit::record('update', 'erp_time_clock_offices', $id, null, ['name' => $name, 'radius_m' => $radius]);
            return $id;
        }
        $this->pdo->prepare('INSERT INTO erp_time_clock_offices (name, latitude, longitude, radius_m, active, updated_by) VALUES (:name, :lat, :lng, :radius, :active, :by)')
            ->execute(['name' => $name, 'lat' => $lat, 'lng' => $lng, 'radius' => $radius, 'active' => $active ? 1 : 0, 'by' => (int)$user->id]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'erp_time_clock_offices', $id, null, ['name' => $name, 'radius_m' => $radius]);
        return $id;
    }

    /**
     * QR code da portaria do prédio. Devolve o atual ou cria um; renew = troca (o impresso antes deixa de valer).
     *
     * @return array{token:string, content:string, has_point:bool, radius_m:?int}
     */
    public function qrFor(User $user, int $condominiumId, bool $renew = false): array
    {
        $this->assertCondo($user, $condominiumId);
        if ($renew) {
            $this->pdo->prepare('UPDATE erp_time_clock_qr_codes SET revoked_at = :now WHERE condominium_id = :condo AND revoked_at IS NULL')
                ->execute(['now' => TimeClockRules::now()->format('Y-m-d H:i:s'), 'condo' => $condominiumId]);
        }
        $stmt = $this->pdo->prepare('SELECT token FROM erp_time_clock_qr_codes WHERE condominium_id = :condo AND revoked_at IS NULL ORDER BY id DESC LIMIT 1');
        $stmt->execute(['condo' => $condominiumId]);
        $token = $stmt->fetchColumn();
        if (!is_string($token)) {
            $token = TimeClockRules::newQrToken();
            $this->pdo->prepare('INSERT INTO erp_time_clock_qr_codes (condominium_id, token, created_by) VALUES (:condo, :token, :by)')
                ->execute(['condo' => $condominiumId, 'token' => $token, 'by' => (int)$user->id]);
            Audit::record('create', 'erp_time_clock_qr_codes', (int)$this->pdo->lastInsertId(), null, ['condominium_id' => $condominiumId]);
        }
        $point = $this->pdo->prepare('SELECT radius_m FROM condominium_geolocations WHERE condominium_id = :condo');
        $point->execute(['condo' => $condominiumId]);
        $radius = $point->fetchColumn();
        return ['token' => $token, 'content' => 'connectponto:' . $token, 'has_point' => $radius !== false, 'radius_m' => $radius !== false ? TimeClockRules::DEFAULT_RADIUS_M : null];
    }

    /** Tentativas recusadas com mais de 90 dias saem (LGPD: só o necessário). */
    public function purgeAttempts(?DateTimeImmutable $now = null): int
    {
        $now ??= TimeClockRules::now();
        $stmt = $this->pdo->prepare('DELETE FROM erp_time_clock_attempts WHERE created_at < :limit');
        $stmt->execute(['limit' => $now->modify('-' . TimeClockRules::ATTEMPTS_KEEP_DAYS . ' days')->format('Y-m-d H:i:s')]);
        return $stmt->rowCount();
    }

    /** Confere a corrente de um empregador ('condo:12' ou 'connect'). null = íntegra. */
    public function verifyChain(string $employerKey): ?int
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_time_clock_punches WHERE employer_key = :key ORDER BY nsr');
        $stmt->execute(['key' => $employerKey]);
        return TimeClockRules::verify(array_map(fn (array $r): array => $this->hashFields($r) + ['prev_hash' => $r['prev_hash'], 'hash' => $r['hash']], $stmt->fetchAll(PDO::FETCH_ASSOC)));
    }

    // ---------------------------------------------------------------- internos

    private function monthFor(array $worker, mixed $month): array
    {
        $month = TimeClockRules::month($month);
        if ($month === null) {
            throw new TimeClockError('validation_failed', 'Mês inválido. Use AAAA-MM.');
        }
        $start = new DateTimeImmutable($month . '-01 00:00:00', TimeClockRules::zone());
        // Um dia antes e um depois: jornada da noite que começa no fim do mês ou na véspera do dia 1.
        $punches = $this->effectivePunches($worker, $start->modify('-1 day'), $start->modify('+1 month +1 day'));
        $mirror = TimeClockRules::mirror($punches, $month);
        $mirror['days'] = array_map(fn (array $d): array => ['date' => $d['date'], 'minutes' => $d['minutes'], 'hours' => TimeClockRules::hours($d['minutes']),
            'incomplete' => $d['incomplete'], 'punches' => array_map(fn (array $p): array => $this->publicPunch($p), $d['punches'])], $mirror['days']);
        $pending = $this->pdo->prepare("SELECT COUNT(*) FROM erp_time_clock_adjustments WHERE status = 'pending' AND " . $this->workerWhere($worker));
        $pending->execute($this->workerParams($worker));
        // Férias marcadas que caem no mês (ADR 0809): o espelho mostra os dias como Férias.
        $vacations = $worker['type'] === 'employee' ? (new EmployeeVacations($this->pdo, $this->scope))->inMonth((int)$worker['employee_id'], $month) : [];
        return ['month' => $month, 'days' => $mirror['days'], 'minutes' => $mirror['minutes'], 'hours' => TimeClockRules::hours($mirror['minutes']),
            'incomplete_days' => $mirror['incomplete_days'], 'pending_adjustments' => (int)$pending->fetchColumn(),
            'vacations' => array_map(static fn (array $v): array => ['starts_on' => $v['starts_on'], 'ends_on' => $v['ends_on'], 'days' => $v['days']], $vacations),
            'vacation_dates' => array_values(array_merge([], ...array_map(static fn (array $v): array => $v['dates'], $vacations)))];
    }

    /** Marcações valendo (sem as desconsideradas por ajuste aprovado) entre dois instantes. */
    private function effectivePunches(array $worker, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $stmt = $this->pdo->prepare('SELECT p.* FROM erp_time_clock_punches p
            WHERE ' . $this->workerWhere($worker, 'p.') . ' AND p.punched_at >= :from AND p.punched_at < :to
              AND NOT EXISTS (SELECT 1 FROM erp_time_clock_adjustments a WHERE a.punch_id = p.id AND a.kind = \'disregard\' AND a.status = \'approved\')
            ORDER BY p.punched_at, p.id');
        $stmt->execute($this->workerParams($worker) + ['from' => $from->format('Y-m-d H:i:s'), 'to' => $to->format('Y-m-d H:i:s')]);
        return array_map(static fn (array $r): array => $r + ['id' => (int)$r['id']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private function insertPunch(array $worker, array $data): array
    {
        $key = $worker['employer_key'];
        $lock = 'tc:' . $key;
        $got = $this->pdo->prepare('SELECT GET_LOCK(:lock, 10)');
        $got->execute(['lock' => $lock]);
        if ((int)$got->fetchColumn() !== 1) {
            throw new TimeClockError('busy', 'O ponto está ocupado agora. Tente de novo em alguns segundos.', 503);
        }
        try {
            $prev = $this->pdo->prepare('SELECT nsr, hash FROM erp_time_clock_punches WHERE employer_key = :key ORDER BY nsr DESC LIMIT 1');
            $prev->execute(['key' => $key]);
            $last = $prev->fetch(PDO::FETCH_ASSOC) ?: null;
            $row = [
                'employer_key' => $key, 'nsr' => $last === null ? 1 : (int)$last['nsr'] + 1,
                'worker_type' => $worker['type'], 'employee_id' => $worker['employee_id'], 'user_id' => $worker['user_id'], 'worker_document' => $worker['document'],
                'condominium_id' => $data['condominium_id'], 'office_id' => $data['office_id'],
                'punched_at' => $data['punched_at']->setTimezone(TimeClockRules::zone())->format('Y-m-d H:i:s'),
                'received_at' => $data['received_at']->setTimezone(TimeClockRules::zone())->format('Y-m-d H:i:s'),
                'method' => $data['method'], 'offline' => $data['offline'] ? 1 : 0,
                'latitude' => $data['latitude'] !== null ? number_format((float)$data['latitude'], 7, '.', '') : null,
                'longitude' => $data['longitude'] !== null ? number_format((float)$data['longitude'], 7, '.', '') : null,
                'accuracy_m' => $data['accuracy_m'], 'distance_m' => $data['distance_m'],
                'device_id' => $data['device_id'], 'client_id' => $data['client_id'], 'adjustment_id' => $data['adjustment_id'],
                'prev_hash' => $last['hash'] ?? null,
            ];
            $row['hash'] = TimeClockRules::chainHash($row['prev_hash'], $this->hashFields($row));
            $columns = array_keys($row);
            $this->pdo->prepare('INSERT INTO erp_time_clock_punches (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($row);
            $row['id'] = (int)$this->pdo->lastInsertId();
            return $row;
        } finally {
            $this->pdo->prepare('SELECT RELEASE_LOCK(:lock)')->execute(['lock' => $lock]);
        }
    }

    private function hashFields(array $row): array
    {
        $place = $row['condominium_id'] !== null ? 'condo:' . (int)$row['condominium_id'] : ($row['office_id'] !== null ? 'office:' . (int)$row['office_id'] : '');
        return ['employer_key' => (string)$row['employer_key'], 'nsr' => (int)$row['nsr'], 'worker_document' => $row['worker_document'],
            'punched_at' => (string)$row['punched_at'], 'received_at' => (string)$row['received_at'], 'place' => $place,
            'latitude' => $row['latitude'] !== null ? number_format((float)$row['latitude'], 7, '.', '') : null,
            'longitude' => $row['longitude'] !== null ? number_format((float)$row['longitude'], 7, '.', '') : null, 'method' => (string)$row['method']];
    }

    private function attempt(array $device, string $reason, ?string $place, ?float $distance, ?float $accuracy): void
    {
        $condo = $place !== null && str_starts_with($place, 'condo:') ? (int)substr($place, 6) : null;
        $this->pdo->prepare('INSERT INTO erp_time_clock_attempts (device_id, reason, condominium_id, distance_m, accuracy_m) VALUES (:device, :reason, :condo, :distance, :accuracy)')
            ->execute(['device' => (int)$device['id'], 'reason' => $reason, 'condo' => $condo, 'distance' => $distance !== null ? min($distance, 999999999.9) : null, 'accuracy' => $accuracy !== null ? min($accuracy, 9999999.9) : null]);
        if (random_int(1, 50) === 1) {
            $this->purgeAttempts();
        }
    }

    private function qrPlace(?string $token): ?string
    {
        if ($token === null) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT condominium_id, office_id FROM erp_time_clock_qr_codes WHERE token = :token AND revoked_at IS NULL LIMIT 1');
        $stmt->execute(['token' => $token]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        return $row['condominium_id'] !== null ? 'condo:' . (int)$row['condominium_id'] : 'office:' . (int)$row['office_id'];
    }

    /** @return list<array{key:string, name:string, latitude:float, longitude:float, radius_m:int}> */
    private function places(array $worker): array
    {
        if ($worker['type'] === 'employee') {
            $stmt = $this->pdo->prepare('SELECT c.id, c.name, g.latitude, g.longitude, g.radius_m FROM condominiums c JOIN condominium_geolocations g ON g.condominium_id = c.id WHERE c.id = :id');
            $stmt->execute(['id' => $worker['condominium_id']]);
            $condos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $offices = [];
        } else {
            $ids = $this->scope->allowedIds($worker['user']);
            $condos = [];
            if ($ids !== []) {
                $condos = $this->pdo->query('SELECT c.id, c.name, g.latitude, g.longitude, g.radius_m FROM condominiums c JOIN condominium_geolocations g ON g.condominium_id = c.id
                    WHERE c.id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY c.name')->fetchAll(PDO::FETCH_ASSOC);
            }
            $offices = $this->pdo->query('SELECT id, name, latitude, longitude, radius_m FROM erp_time_clock_offices WHERE active = 1 ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
        }
        $places = [];
        foreach ($offices as $o) {
            $places[] = ['key' => 'office:' . (int)$o['id'], 'name' => (string)$o['name'], 'latitude' => (float)$o['latitude'], 'longitude' => (float)$o['longitude'], 'radius_m' => (int)$o['radius_m']];
        }
        foreach ($condos as $c) {
            $places[] = ['key' => 'condo:' . (int)$c['id'], 'name' => (string)$c['name'], 'latitude' => (float)$c['latitude'], 'longitude' => (float)$c['longitude'], 'radius_m' => TimeClockRules::DEFAULT_RADIUS_M];
        }
        return $places;
    }

    private function deviceRow(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_time_clock_devices WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Pessoa do celular, ou null se não pode mais bater ponto (desligada, sem acesso, excluída). */
    private function worker(array $device): ?array
    {
        return $this->workerFrom((string)$device['worker_type'], (int)($device['worker_type'] === 'employee' ? $device['employee_id'] : $device['user_id']));
    }

    private function workerFrom(string $type, int $id): ?array
    {
        if ($type === 'employee') {
            $stmt = $this->pdo->prepare("SELECT e.id, e.name, e.job, e.document, e.condominium_id, c.name AS condo_name, c.legal_name, c.document AS condo_document,
                    CONCAT_WS(', ', NULLIF(CONCAT_WS(', ', c.street, c.number), ''), c.district, NULLIF(CONCAT_WS(' - ', c.city, c.state), '')) AS address
                FROM erp_employees e JOIN condominiums c ON c.id = e.condominium_id
                WHERE e.id = :id AND e.deleted_at IS NULL AND e.status = 'active' AND (e.terminated_on IS NULL OR e.terminated_on >= CURDATE())");
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            return ['type' => 'employee', 'employee_id' => (int)$row['id'], 'user_id' => null, 'condominium_id' => (int)$row['condominium_id'],
                'name' => (string)$row['name'], 'job' => self::jobLabel($row['job']), 'document' => TimeClockRules::cpf($row['document']),
                'employer_key' => 'condo:' . (int)$row['condominium_id'], 'employer_name' => (string)($row['legal_name'] ?: $row['condo_name']),
                'employer_document' => $row['condo_document'], 'employer_address' => $row['address'], 'user' => null];
        }
        $user = (new User())->findById($id);
        if (!$user || ($user->status ?? 'confirmed') === 'blocked' || !Access::can('erp.access', $user)) {
            return null;
        }
        $company = class_exists(MailTemplate::class) ? MailTemplate::defaults() : [];
        return ['type' => 'team', 'employee_id' => null, 'user_id' => (int)$user->id, 'condominium_id' => null,
            'name' => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')), 'job' => 'Equipe Connect', 'document' => TimeClockRules::cpf($user->document ?? null),
            'employer_key' => 'connect', 'employer_name' => (string)($company['site_name'] ?? 'Connect'), 'employer_document' => $company['company_cnpj'] ?? null,
            'employer_address' => $company['company_address'] ?? null, 'user' => $user];
    }

    private static function jobLabel(mixed $job): string
    {
        $text = str_replace(['_', '-'], ' ', trim((string)$job));
        return $text === '' ? 'Funcionário' : mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }

    private function publicWorker(array $worker): array
    {
        return ['type' => $worker['type'], 'name' => $worker['name'], 'job' => $worker['job'], 'document_masked' => TimeClockRules::maskCpf($worker['document']),
            'employer' => $worker['employer_name']];
    }

    private function publicPunch(array $p): array
    {
        return ['id' => (int)$p['id'], 'punched_at' => (new DateTimeImmutable((string)$p['punched_at'], TimeClockRules::zone()))->format(DATE_ATOM),
            'method' => $p['method'], 'offline' => (bool)$p['offline'], 'nsr' => (int)$p['nsr']];
    }

    /** Comprovante: o que a Portaria 671 pede (empregador, local, trabalhador, data e hora, NSR) e o código de conferência. */
    private function receipt(array $row, array $worker): array
    {
        $place = null;
        if ($row['condominium_id'] !== null) {
            $stmt = $this->pdo->prepare('SELECT name FROM condominiums WHERE id = :id');
            $stmt->execute(['id' => (int)$row['condominium_id']]);
            $place = $stmt->fetchColumn() ?: null;
        } elseif ($row['office_id'] !== null) {
            $stmt = $this->pdo->prepare('SELECT name FROM erp_time_clock_offices WHERE id = :id');
            $stmt->execute(['id' => (int)$row['office_id']]);
            $place = $stmt->fetchColumn() ?: null;
        }
        $at = new DateTimeImmutable((string)$row['punched_at'], TimeClockRules::zone());
        return [
            'id' => (int)$row['id'], 'nsr' => (int)$row['nsr'], 'punched_at' => $at->format(DATE_ATOM), 'method' => $row['method'], 'offline' => (bool)$row['offline'],
            'place' => $place, 'distance_m' => $row['distance_m'] !== null ? (float)$row['distance_m'] : null,
            'employer' => ['name' => $worker['employer_name'], 'document' => $worker['employer_document'], 'address' => $worker['employer_address']],
            'worker' => ['name' => $worker['name'], 'document_masked' => TimeClockRules::maskCpf($worker['document'])],
            'hash' => (string)$row['hash'], 'code' => substr((string)$row['hash'], 0, 4) . '…' . substr((string)$row['hash'], -4),
        ];
    }

    private function workerWhere(array $worker, string $alias = ''): string
    {
        return $worker['type'] === 'employee' ? "{$alias}employee_id = :worker_id" : "{$alias}user_id = :worker_id";
    }

    private function workerParams(array $worker): array
    {
        return ['worker_id' => $worker['type'] === 'employee' ? $worker['employee_id'] : $worker['user_id']];
    }

    private function assertCondo(User $user, int $condominiumId): void
    {
        if (!$this->scope->canAccess($user, $condominiumId)) {
            throw TimeClockError::notFound('Condomínio');
        }
    }

    private function assertTeam(User $user): void
    {
        if (!$this->scope->hasGlobalAccess($user)) {
            throw new TimeClockError('forbidden', 'Só quem vê todos os condomínios cuida do ponto da equipe da Connect.', 403);
        }
    }

    /** Confere o escopo da pessoa e devolve o condomínio empregador (null para a equipe). */
    private function assertWorker(User $user, string $type, int $id): ?int
    {
        if ($type === 'employee') {
            $stmt = $this->pdo->prepare('SELECT condominium_id FROM erp_employees WHERE id = :id AND deleted_at IS NULL');
            $stmt->execute(['id' => $id]);
            $condo = $stmt->fetchColumn();
            if ($condo === false || !$this->scope->canAccess($user, (int)$condo)) {
                throw TimeClockError::notFound('Funcionário');
            }
            return (int)$condo;
        }
        if ($type !== 'team') {
            throw new TimeClockError('validation_failed', 'Tipo de pessoa inválido.');
        }
        $this->assertTeam($user);
        return null;
    }
}

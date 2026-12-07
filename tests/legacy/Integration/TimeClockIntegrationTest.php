<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\TimeClock;
use Source\Services\Erp\TimeClockError;
use Source\Services\Erp\TimeClockRules;
use Source\Support\Access;

/**
 * Ponto dos funcionários (ADR 0697) no MariaDB: ativação do celular (código de uso único, um celular por pessoa),
 * marcação no prédio, recusa longe e com local falso (fica como tentativa), QR da portaria, repetição pelo client_id,
 * corrente íntegra, ajuste aprovado sem apagar o original, equipe da Connect no escritório e escopo por condomínio.
 */
final class TimeClockIntegrationTest extends TestCase
{
    private const LAT = -25.4284;
    private const LNG = -49.2733;

    private int $alpha;
    private int $beta;
    private User $manager;
    private TimeClock $clock;
    private int $porter;
    private string $porterCpf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->condominium('Residencial Alfa');
        $this->beta = $this->condominium('Residencial Beta');
        $this->manager = $this->user([$this->alpha]);
        $this->clock = new TimeClock($this->pdo);
        $this->pdo->prepare('INSERT INTO condominium_geolocations (condominium_id, latitude, longitude, radius_m) VALUES (?, ?, ?, 80)')->execute([$this->alpha, self::LAT, self::LNG]);
        $this->porterCpf = self::validCpf();
        $this->porter = $this->employee($this->alpha, 'Carlos Porteiro', $this->porterCpf);
    }

    public function testActivateOncePunchInsideAndOneDevicePerPerson(): void
    {
        $code = $this->clock->issueActivation($this->manager, 'employee', $this->porter)['code'];
        self::assertMatchesRegularExpression('/^\d{6}$/', $code);
        try {
            $this->clock->activate($this->porterCpf, '000000' === $code ? '111111' : '000000', 'iPhone');
            self::fail('Código errado ativou.');
        } catch (TimeClockError $error) {
            self::assertSame('invalid_activation', $error->errorCode);
        }
        $first = $this->clock->activate(substr($this->porterCpf, 0, 3) . '.' . substr($this->porterCpf, 3, 3) . '.' . substr($this->porterCpf, 6, 3) . '-' . substr($this->porterCpf, 9), $code, 'iPhone do Carlos');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first['token']);
        self::assertSame('Carlos Porteiro', $first['worker']['name']);
        self::assertStringNotContainsString($this->porterCpf, json_encode($first['worker']), 'CPF só mascarado.');
        $stored = (string)$this->pdo->query('SELECT token_hash FROM erp_time_clock_devices WHERE token_hash IS NOT NULL')->fetchColumn();
        self::assertSame(hash('sha256', $first['token']), $stored, 'O banco guarda só o hash do token.');
        try {
            $this->clock->activate($this->porterCpf, $code, 'Outro');
            self::fail('Código reutilizado.');
        } catch (TimeClockError $error) {
            self::assertSame('invalid_activation', $error->errorCode, 'Uso único.');
        }

        $session = $this->clock->authenticate($first['token']);
        self::assertNotNull($session);
        $me = $this->clock->me($session);
        self::assertSame('in', $me['next']);
        self::assertSame(['condo:' . $this->alpha], array_column($me['places'], 'key'));
        self::assertSame([30], array_column($me['places'], 'radius_m'), 'O ponto vale a 30 m do prédio, não no raio da vistoria (ADR 0794).');

        $receipt = $this->clock->punch($session, $this->at(self::LAT + 0.0001, self::LNG));
        self::assertSame(1, $receipt['nsr']);
        self::assertSame('Residencial Alfa', $receipt['place']);
        self::assertSame('gps', $receipt['method']);
        self::assertSame('out', $this->clock->me($session)['next']);

        // Celular novo: o anterior para de funcionar.
        $code2 = $this->clock->issueActivation($this->manager, 'employee', $this->porter)['code'];
        $second = $this->clock->activate($this->porterCpf, $code2, 'Android');
        self::assertNull($this->clock->authenticate($first['token']));
        self::assertNotNull($this->clock->authenticate($second['token']));
    }

    /** ADR 0721: o código fica cifrado no banco e à vista na linha da pessoa até ser usado, só para quem gera código. */
    public function testCodeStaysVisibleUntilUsedOnlyForManagers(): void
    {
        $previous = getenv('CONNECT_2FA_KEY');
        putenv('CONNECT_2FA_KEY=' . \Source\Support\SecretBox::generateKey());
        try {
            $this->registerMigrationPermissions();
            $admin = $this->user([$this->alpha], true);
            $code = $this->clock->issueActivation($admin, 'employee', $this->porter)['code'];
            $row = $this->clock->workers($admin, $this->alpha)[0];
            self::assertSame('waiting', $row['device']['state']);
            self::assertSame($code, $row['device']['code'], 'O gestor vê o código de novo.');
            self::assertFalse($row['device']['code_expired']);
            $enc = (string)$this->pdo->query('SELECT activation_code_enc FROM erp_time_clock_devices WHERE revoked_at IS NULL')->fetchColumn();
            self::assertNotSame('', $enc);
            self::assertStringNotContainsString($code, $enc, 'Nunca em texto no banco.');
            self::assertNull($this->clock->workers($this->manager, $this->alpha)[0]['device']['code'], 'Sem erp.time_clock.manage, não vê o código.');

            $code2 = $this->clock->issueActivation($admin, 'employee', $this->porter)['code'];
            self::assertSame($code2, $this->clock->workers($admin, $this->alpha)[0]['device']['code'], 'Código novo substitui o anterior.');
            self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_time_clock_devices WHERE activation_code_enc IS NOT NULL')->fetchColumn());

            $this->pdo->exec("UPDATE erp_time_clock_devices SET activation_expires_at = '2000-01-01 00:00:00' WHERE revoked_at IS NULL");
            $expired = $this->clock->workers($admin, $this->alpha)[0]['device'];
            self::assertNull($expired['code']);
            self::assertTrue($expired['code_expired']);

            $code3 = $this->clock->issueActivation($admin, 'employee', $this->porter)['code'];
            $this->clock->activate($this->porterCpf, $code3, 'iPhone');
            $active = $this->clock->workers($admin, $this->alpha)[0]['device'];
            self::assertSame('active', $active['state']);
            self::assertNull($active['code']);
            self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_time_clock_devices WHERE activation_code_enc IS NOT NULL')->fetchColumn(), 'Some ao ativar e ao trocar.');

            $this->clock->issueActivation($admin, 'employee', $this->porter);
            $waiting = (int)$this->pdo->query('SELECT id FROM erp_time_clock_devices WHERE token_hash IS NULL AND revoked_at IS NULL')->fetchColumn();
            $this->clock->revokeDevice($admin, $waiting);
            self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_time_clock_devices WHERE activation_code_enc IS NOT NULL')->fetchColumn(), 'Some ao desligar.');
        } finally {
            putenv($previous === false ? 'CONNECT_2FA_KEY' : 'CONNECT_2FA_KEY=' . $previous);
        }
    }

    /** ADR 0721: o gestor inclui, corrige e desconsidera batida no ERP; motivo obrigatório, original guardada. */
    public function testManagerAdjustsPunchesKeepingTheOriginal(): void
    {
        $code = $this->clock->issueActivation($this->manager, 'employee', $this->porter)['code'];
        $session = $this->clock->authenticate($this->clock->activate($this->porterCpf, $code, 'iPhone')['token']);
        $first = $this->clock->punch($session, $this->at(self::LAT, self::LNG));
        $month = TimeClockRules::now()->format('Y-m');
        $firstId = (int)$this->pdo->query('SELECT id FROM erp_time_clock_punches ORDER BY id LIMIT 1')->fetchColumn();

        try {
            $this->clock->adjustByManager($this->manager, 'employee', $this->porter, ['kind' => 'include', 'punched_at' => TimeClockRules::now()->modify('-1 hour')->format('Y-m-d H:i:s'), 'reason' => 'ok']);
            self::fail('Ajuste sem motivo.');
        } catch (TimeClockError $error) {
            self::assertSame('validation_failed', $error->errorCode);
        }
        try {
            $this->clock->adjustByManager($this->manager, 'employee', $this->porter, ['kind' => 'include', 'punched_at' => TimeClockRules::now()->modify('+1 day')->format('Y-m-d H:i:s'), 'reason' => 'Esqueceu de bater']);
            self::fail('Batida no futuro.');
        } catch (TimeClockError $error) {
            self::assertSame('validation_failed', $error->errorCode);
        }

        $included = $this->clock->adjustByManager($this->manager, 'employee', $this->porter,
            ['kind' => 'include', 'punched_at' => TimeClockRules::now()->modify('-2 minutes')->format('Y-m-d H:i:s'), 'reason' => 'Esqueceu de bater a saída']);
        self::assertCount(1, $included['adjustment_ids']);
        self::assertNotNull($included['punch_id']);
        self::assertSame(2, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_time_clock_punches')->fetchColumn());

        $fixed = $this->clock->adjustByManager($this->manager, 'employee', $this->porter,
            ['kind' => 'correct', 'punch_id' => $firstId, 'punched_at' => TimeClockRules::now()->modify('-3 hours')->format('Y-m-d H:i:s'), 'reason' => 'Bateu atrasado, chegou às 7h']);
        self::assertCount(2, $fixed['adjustment_ids'], 'Corrigir = desconsiderar a original + incluir a nova.');
        self::assertSame(3, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_time_clock_punches')->fetchColumn(), 'A original continua guardada.');
        $mirrorIds = [];
        foreach ($this->clock->mirrorFor($this->manager, 'employee', $this->porter, $month)['days'] as $day) {
            $mirrorIds = array_merge($mirrorIds, array_column($day['punches'], 'id'));
        }
        self::assertNotContains($firstId, $mirrorIds, 'A original sai das horas.');
        self::assertContains((int)$fixed['punch_id'], $mirrorIds);

        try {
            $this->clock->adjustByManager($this->manager, 'employee', $this->porter, ['kind' => 'disregard', 'punch_id' => $firstId, 'reason' => 'De novo a mesma']);
            self::fail('Desconsiderou duas vezes.');
        } catch (TimeClockError $error) {
            self::assertSame('validation_failed', $error->errorCode);
        }

        $list = $this->clock->adjustments($this->manager, $this->alpha, null);
        self::assertCount(3, $list);
        foreach ($list as $a) {
            self::assertSame('approved', $a['status']);
            self::assertTrue($a['by_manager']);
            self::assertNotNull($a['requested_by_name']);
        }
        self::assertNull($this->clock->verifyChain('condo:' . $this->alpha), 'Cadeia de NSR intacta.');

        $betaWorker = $this->employee($this->beta, 'Beatriz', self::validCpf());
        try {
            $this->clock->adjustByManager($this->manager, 'employee', $betaWorker, ['kind' => 'include', 'punched_at' => TimeClockRules::now()->modify('-1 hour')->format('Y-m-d H:i:s'), 'reason' => 'Outro prédio']);
            self::fail('Ajustou funcionário de outro condomínio.');
        } catch (TimeClockError $error) {
            self::assertContains($error->status, [403, 404]);
        }
        unset($first);
    }

    public function testRefusalsBecomeAttemptsAndQrOnlyNearby(): void
    {
        $session = $this->session();
        // ~55 m do prédio: o raio da vistoria (80 m na tabela) aceitaria; o do ponto (30 m + 5 m de precisão) recusa.
        foreach ([[self::at(self::LAT + 0.0005, self::LNG, 5.0), 'outside'], [self::at(-25.45, self::LNG), 'outside'], [self::at(self::LAT, self::LNG, 5.0, true), 'mocked'], [self::at(self::LAT, self::LNG, 250.0), 'accuracy']] as [$input, $reason]) {
            try {
                $this->clock->punch($session, $input);
                self::fail("Aceitou {$reason}.");
            } catch (TimeClockError $error) {
                self::assertSame(422, $error->status);
                self::assertSame($reason, $error->extra['reason']);
            }
        }
        self::assertSame(4, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_time_clock_attempts')->fetchColumn());
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_time_clock_punches')->fetchColumn());
        self::assertSame(4, $this->clock->workers($this->manager, $this->alpha)[0]['refused_7d']);

        $qr = $this->clock->qrFor($this->manager, $this->alpha);
        self::assertStringStartsWith('connectponto:', $qr['content']);
        self::assertTrue($qr['has_point']);
        $receipt = $this->clock->punch($session, ['qr' => $qr['content']] + self::at(-25.4300, self::LNG, 400.0));
        self::assertSame('qr', $receipt['method'], 'GPS fraco a ~180 m com o QR da portaria.');

        $renewed = $this->clock->qrFor($this->manager, $this->alpha, true);
        self::assertNotSame($qr['token'], $renewed['token']);
        $later = new DateTimeImmutable('+2 minutes', TimeClockRules::zone());
        try {
            $this->clock->punch($session, ['qr' => $qr['content']] + self::at(-25.4300, self::LNG, 400.0), $later);
            self::fail('QR trocado ainda valeu.');
        } catch (TimeClockError $error) {
            self::assertSame('qr_invalid', $error->extra['reason']);
        }
    }

    public function testRepeatDoubleTapChainAndAdjustments(): void
    {
        $session = $this->session();
        $now = TimeClockRules::now();
        $clientId = '0f8b3c3e-1111-4c2a-9a55-2b8d6f0c1a01';
        $a = $this->clock->punch($session, ['client_id' => $clientId] + self::at(self::LAT, self::LNG), $now);
        $again = $this->clock->punch($session, ['client_id' => strtoupper($clientId)] + self::at(self::LAT, self::LNG), $now);
        self::assertSame($a['id'], $again['id'], 'Fila do app reenviando a mesma marcação.');
        self::assertTrue($again['repeated']);
        try {
            $this->clock->punch($session, self::at(self::LAT, self::LNG), $now->modify('+20 seconds'));
            self::fail('Dois toques seguidos.');
        } catch (TimeClockError $error) {
            self::assertSame('double_tap', $error->errorCode);
        }
        // Sem internet: hora do celular, até 7 dias.
        $offline = $this->clock->punch($session, ['offline' => true, 'device_time' => $now->modify('+3 hours')->modify('-3 hours')->modify('-2 days')->format(DATE_ATOM),
            'client_id' => '0f8b3c3e-2222-4c2a-9a55-2b8d6f0c1a02'] + self::at(self::LAT, self::LNG), $now);
        self::assertTrue($offline['offline']);
        $b = $this->clock->punch($session, self::at(self::LAT, self::LNG), $now->modify('+4 hours'));
        self::assertSame(3, $b['nsr']);
        self::assertNull($this->clock->verifyChain('condo:' . $this->alpha));

        // Ajuste: desconsiderar a marcação de 2 dias atrás.
        $req = $this->clock->requestAdjustment($session, ['kind' => 'disregard', 'punch_id' => $offline['id'], 'reason' => 'Bati sem querer no sábado']);
        $pending = $this->clock->adjustments($this->manager, $this->alpha);
        self::assertSame([$req['id']], array_column($pending, 'id'));
        $this->clock->decide($this->manager, $req['id'], true, 'Ok');
        self::assertSame(3, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_time_clock_punches')->fetchColumn(), 'Original continua guardado.');
        $month = $this->clock->mirrorFor($this->manager, 'employee', $this->porter, $offline['punched_at'] !== '' ? substr($offline['punched_at'], 0, 7) : null);
        $ids = array_merge(...array_map(static fn (array $d): array => array_column($d['punches'], 'id'), $month['days']));
        self::assertNotContains($offline['id'], $ids, 'Desconsiderada sai das horas.');
        try {
            $this->clock->decide($this->manager, $req['id'], false);
            self::fail('Decidiu duas vezes.');
        } catch (TimeClockError $error) {
            self::assertSame('already_decided', $error->errorCode);
        }

        // Incluir a saída que faltou: entra como marcação nova, na corrente.
        $missing = $now->modify('-1 day')->setTime(17, 0);
        $inc = $this->clock->requestAdjustment($session, ['kind' => 'include', 'requested_at' => $missing->format('Y-m-d H:i:s'), 'reason' => 'Esqueci a saída ontem']);
        $decided = $this->clock->decide($this->manager, $inc['id'], true);
        self::assertNotNull($decided['punch_id']);
        self::assertSame('adjustment', $this->pdo->query('SELECT method FROM erp_time_clock_punches WHERE id = ' . (int)$decided['punch_id'])->fetchColumn());
        self::assertNull($this->clock->verifyChain('condo:' . $this->alpha));

        // Alguém mexe no banco: a corrente quebra.
        $this->pdo->exec("UPDATE erp_time_clock_punches SET punched_at = DATE_SUB(punched_at, INTERVAL 1 HOUR) WHERE nsr = 2 AND employer_key = 'condo:{$this->alpha}'");
        self::assertSame(2, $this->clock->verifyChain('condo:' . $this->alpha));
    }

    public function testTeamClocksAtTheOfficeAndScopeIsEnforced(): void
    {
        $admin = $this->user([], true);
        $officeId = $this->clock->saveOffice($admin, ['name' => 'Escritório Connect', 'latitude' => -25.44, 'longitude' => -49.27, 'radius_m' => 60]);
        self::assertSame('Escritório Connect', $this->clock->offices($admin)[0]['name']);
        $memberId = $this->member();
        self::assertContains($memberId, array_column($this->clock->workers($admin, null), 'id'));
        $code = $this->clock->issueActivation($admin, 'team', $memberId)['code'];
        $cpf = (string)$this->pdo->query('SELECT document FROM users WHERE id = ' . $memberId)->fetchColumn();
        $session = $this->clock->authenticate($this->clock->activate($cpf, $code, 'iPhone')['token']);
        self::assertNotNull($session);
        $keys = array_column($this->clock->me($session)['places'], 'key');
        self::assertContains('office:' . $officeId, $keys);
        $receipt = $this->clock->punch($session, self::at(-25.44001, -49.27001));
        self::assertSame('Escritório Connect', $receipt['place']);
        self::assertSame(1, $receipt['nsr'], 'Corrente própria da Connect.');
        self::assertNull($this->clock->verifyChain('connect'));

        // Gestor sem acesso global não vê a equipe; gestor do Alfa não vê o Beta.
        foreach ([fn () => $this->clock->workers($this->manager, null), fn () => $this->clock->offices($this->manager)] as $call) {
            try {
                $call();
                self::fail('Viu a equipe sem acesso global.');
            } catch (TimeClockError $error) {
                self::assertSame(403, $error->status);
            }
        }
        $betaWorker = $this->employee($this->beta, 'Maria Zeladora', self::validCpf());
        foreach ([fn () => $this->clock->workers($this->manager, $this->beta), fn () => $this->clock->issueActivation($this->manager, 'employee', $betaWorker),
            fn () => $this->clock->mirrorFor($this->manager, 'employee', $betaWorker, '2026-11')] as $call) {
            try {
                $call();
                self::fail('Viu condomínio fora do escopo.');
            } catch (TimeClockError $error) {
                self::assertSame(404, $error->status);
            }
        }
        // Funcionário do Beta (sem ponto no mapa) não bate em lugar nenhum, nem no Alfa.
        $code = $this->clock->issueActivation($admin, 'employee', $betaWorker)['code'];
        $cpf = (string)$this->pdo->query('SELECT document FROM erp_employees WHERE id = ' . $betaWorker)->fetchColumn();
        $beta = $this->clock->authenticate($this->clock->activate($cpf, $code, null)['token']);
        try {
            $this->clock->punch($beta, self::at(self::LAT, self::LNG));
            self::fail('Bateu sem local de trabalho.');
        } catch (TimeClockError $error) {
            self::assertSame('no_place', $error->extra['reason']);
        }
    }

    private static function at(float $lat, float $lng, ?float $accuracy = 8.0, bool $mocked = false): array
    {
        return ['latitude' => $lat, 'longitude' => $lng, 'accuracy' => $accuracy, 'mocked' => $mocked];
    }

    private function session(): array
    {
        $code = $this->clock->issueActivation($this->manager, 'employee', $this->porter)['code'];
        $session = $this->clock->authenticate($this->clock->activate($this->porterCpf, $code, 'iPhone')['token']);
        self::assertNotNull($session);
        return $session;
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare('INSERT INTO condominiums (name, status, street, number, city) VALUES (?, ?, ?, ?, ?)')->execute([$name, 'active', 'Rua XV', '100', 'Curitiba']);
        return (int)$this->pdo->lastInsertId();
    }

    private function employee(int $condo, string $name, string $cpf): int
    {
        $this->pdo->prepare("INSERT INTO erp_employees (condominium_id, job, name, document, hired_on, status) VALUES (?, 'porteiro', ?, ?, '2025-01-01', 'active')")->execute([$condo, $name, $cpf]);
        return (int)$this->pdo->lastInsertId();
    }

    /** Pessoa da equipe com o papel Operador e erp.access. */
    private function member(): int
    {
        $id = $this->createUser(['level' => 2, 'first_name' => 'Ana', 'last_name' => 'Equipe']);
        $role = (int)($this->pdo->query("SELECT id FROM access_roles WHERE slug = 'operator'")->fetchColumn() ?: 0);
        if ($role === 0) {
            $this->pdo->exec("INSERT INTO access_roles (name, slug, level) VALUES ('Operador', 'operator', 20)");
            $role = (int)$this->pdo->lastInsertId();
        }
        $this->pdo->exec("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('ERP', 'erp.access', 'ERP')");
        $permission = (int)$this->pdo->query("SELECT id FROM access_permissions WHERE slug = 'erp.access'")->fetchColumn();
        $this->pdo->prepare('INSERT IGNORE INTO access_role_permissions (role_id, permission_id) VALUES (?, ?)')->execute([$role, $permission]);
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
        Access::clear();
        return $id;
    }

    /** @param list<int> $condominiums */
    private function user(array $condominiums, bool $global = false): User
    {
        $id = $this->createUser(['level' => 2]);
        $scope = new CondominiumScope($this->pdo);
        foreach ($condominiums as $condominium) {
            $scope->grant($id, $condominium);
        }
        if ($global) {
            $this->pdo->exec("INSERT INTO access_roles (name, slug, level) VALUES ('Dev', 'developer', 100)");
            $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, (int)$this->pdo->lastInsertId()]);
            Access::clear();
        }
        return (new User())->findById($id);
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\AppUsage;
use Source\Services\Erp\Registry\RegistryService;

/**
 * Uso dos aplicativos (CN-019, ADR 0730): quem entrou e quem nunca entrou, por onde (app iPhone/Android, navegador),
 * isolamento por condomínio, gravação do navegador a cada 10 minutos e "usando agora".
 */
final class AppUsageIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private User $admin;
    private int $maria;
    private int $joao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->condominium('Residencial Jardim das Acácias');
        $this->beta = $this->condominium('Edifício Mirante do Lago');
        $this->admin = $this->user([$this->alpha]);
        $registry = new RegistryService($this->pdo);
        $staff = $this->user([$this->alpha, $this->beta]);
        $unit = (int)$registry->save($staff, 'units', ['condominium_id' => $this->alpha, 'number' => '101', 'type' => 'apartamento'])['id'];
        $unit2 = (int)$registry->save($staff, 'units', ['condominium_id' => $this->alpha, 'number' => '102', 'type' => 'apartamento'])['id'];
        $unitBeta = (int)$registry->save($staff, 'units', ['condominium_id' => $this->beta, 'number' => '301', 'type' => 'apartamento'])['id'];
        $this->maria = $this->createUser(['first_name' => 'Maria', 'last_name' => 'Souza']);
        $this->joao = $this->createUser(['first_name' => 'João', 'last_name' => 'Lima']);
        $carlos = $this->createUser(['first_name' => 'Carlos', 'last_name' => 'Pampulha']);
        $resident = function (int $condo, int $unitId, string $name, ?int $userId, string $relationship = 'owner') use ($registry, $staff): void {
            $id = (int)$registry->save($staff, 'residents', ['condominium_id' => $condo, 'unit_id' => $unitId, 'relationship' => $relationship, 'name' => $name])['id'];
            if ($userId !== null) {
                $this->pdo->prepare('UPDATE erp_residents SET user_id = ? WHERE id = ?')->execute([$userId, $id]);
            }
        };
        $resident($this->alpha, $unit, 'Maria Souza', $this->maria);
        $resident($this->alpha, $unit, 'João Lima', $this->joao, 'resident');
        $resident($this->alpha, $unit2, 'Ana Sem Conta', null);
        $resident($this->beta, $unitBeta, 'Carlos Pampulha', $carlos);
        $this->token($this->maria, 'resident', 'App Connect Morador (ios)', '-10 days', '-5 minutes');
        $this->token($carlos, 'resident', 'App Connect Morador (android)', '-3 days', '-1 hour');
    }

    public function testReportCountsWhoEnteredWhoNeverDidAndByWhereOnlyInScope(): void
    {
        $report = (new AppUsage($this->pdo))->report($this->admin, null);
        self::assertSame(['people' => 3, 'with_account' => 2, 'entered' => 1, 'never' => 1, 'no_account' => 1, 'active' => 1, 'ios' => 1, 'android' => 0, 'web' => 0], $report['summary']);
        self::assertCount(3, $report['residents'], 'três moradores no Alfa; o Beta fica fora do escopo');
        self::assertNotContains('Carlos Pampulha', array_column($report['residents'], 'name'));
        $byName = [];
        foreach ($report['residents'] as $row) {
            $byName[$row['name']] = $row;
        }
        self::assertSame('ativo', $byName['Maria Souza']['situation']);
        self::assertSame(['app:morador:ios'], array_keys($byName['Maria Souza']['via']));
        self::assertSame('nunca', $byName['João Lima']['situation']);
        self::assertSame('sem_conta', $byName['Ana Sem Conta']['situation']);
        self::assertSame(1, $report['devices']['morador']['ios']);
        self::assertSame(0, $report['devices']['morador']['android'], 'o Android do Beta não conta');
        self::assertSame(['Maria Souza'], array_column($report['online'], 'name'));

        $never = (new AppUsage($this->pdo))->report($this->admin, $this->alpha, ['situacao' => 'nunca']);
        self::assertSame(['João Lima'], array_column($never['residents'], 'name'));
        $this->expectException(CondominiumAccessDenied::class);
        (new AppUsage($this->pdo))->report($this->admin, $this->beta);
    }

    public function testBrowserAccessIsRecordedAtMostEveryTenMinutesWithTheDeviceType(): void
    {
        $_SESSION = [];
        $joao = (new User())->findById($this->joao);
        AppUsage::touchWeb($joao, 'resident', 'Mozilla/5.0 (Linux; Android 15) Mobile Safari/537.36', $this->pdo);
        $this->pdo->exec("UPDATE erp_web_usage SET last_at = '2026-11-01 10:00:00'");
        AppUsage::touchWeb($joao, 'resident', 'Mozilla/5.0 (Linux; Android 15) Mobile Safari/537.36', $this->pdo);
        self::assertSame('2026-11-01 10:00:00', $this->pdo->query('SELECT last_at FROM erp_web_usage')->fetchColumn(), 'dentro de 10 minutos não grava de novo');
        $_SESSION['app_usage_resident'] = time() - AppUsage::WEB_TOUCH_SECONDS - 1;
        AppUsage::touchWeb($joao, 'resident', 'Mozilla/5.0 (Linux; Android 15) Mobile Safari/537.36', $this->pdo);
        $row = $this->pdo->query('SELECT channel, platform, first_at, last_at FROM erp_web_usage')->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['resident', 'android'], [$row['channel'], $row['platform']]);
        self::assertGreaterThan('2026-11-01 10:00:00', $row['last_at']);

        $report = (new AppUsage($this->pdo))->report($this->admin, $this->alpha);
        self::assertSame(1, $report['summary']['web']);
        $joaoRow = array_values(array_filter($report['residents'], static fn (array $r): bool => $r['name'] === 'João Lima'))[0];
        self::assertSame('ativo', $joaoRow['situation']);
        self::assertSame(['web'], $joaoRow['platforms']);
        self::assertContains('Morador no navegador · Android', array_column($report['online'], 'via'));
    }

    public function testOldAccessIsStoppedNotActive(): void
    {
        $this->pdo->prepare('UPDATE erp_resident_app_tokens SET last_used_at = ? WHERE user_id = ?')->execute([date('Y-m-d H:i:s', strtotime('-45 days')), $this->maria]);
        $report = (new AppUsage($this->pdo))->report($this->admin, $this->alpha, [], new DateTimeImmutable());
        self::assertSame(0, $report['summary']['active']);
        $maria = array_values(array_filter($report['residents'], static fn (array $r): bool => $r['name'] === 'Maria Souza'))[0];
        self::assertSame('parado', $maria['situation']);
        self::assertSame(0, $report['devices']['morador']['active']);
        self::assertSame([], $report['online']);
    }

    private function token(int $userId, string $audience, string $device, string $created, string $used): void
    {
        $this->pdo->prepare('INSERT INTO erp_resident_app_tokens (user_id, audience, token_hash, device_name, created_at, created_at_ms, last_used_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $audience, hash('sha256', random_bytes(16)), $device, date('Y-m-d H:i:s', strtotime($created)), (int)(microtime(true) * 1000),
                date('Y-m-d H:i:s', strtotime($used)), date('Y-m-d H:i:s', strtotime('+60 days'))]);
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare('INSERT INTO condominiums (name, status, street, number, city, state) VALUES (?, ?, ?, ?, ?, ?)')->execute([$name, 'active', 'Rua das Acácias', '480', 'Belo Horizonte', 'MG']);
        return (int)$this->pdo->lastInsertId();
    }

    /** @param list<int> $condominiums */
    private function user(array $condominiums): User
    {
        $id = $this->createUser(['level' => 2]);
        $scope = new CondominiumScope($this->pdo);
        foreach ($condominiums as $condominium) {
            $scope->grant($id, $condominium);
        }
        return (new User())->findById($id);
    }
}

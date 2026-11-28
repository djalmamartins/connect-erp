<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\GatehouseApp;
use Source\Services\Erp\GatehouseAppAccess;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;

/**
 * App Portaria (ADR 0696): ativação do tablet com código de uso único, turno com PIN (trava após 5 erros), unidade com
 * primeiro nome e documento mascarado, entrada com visita prevista, encomenda e retirada, ocorrência que vira chamado OCO,
 * livro, achados e perdidos, isolamento por condomínio, aparelho desligado e a guarda de 1 ano (LGPD).
 */
final class GatehouseAppIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private User $admin;
    private GatehouseAppAccess $access;
    private GatehouseApp $app;
    private int $unit101;
    private int $unitBeta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->condominium('Residencial Alfa');
        $this->beta = $this->condominium('Residencial Beta');
        $this->admin = $this->user([$this->alpha, $this->beta]);
        $this->access = new GatehouseAppAccess($this->pdo);
        $this->app = new GatehouseApp($this->pdo);
        $registry = new RegistryService($this->pdo);
        $this->unit101 = (int)$registry->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => '101', 'type' => 'apartamento'])['id'];
        $this->unitBeta = (int)$registry->save($this->admin, 'units', ['condominium_id' => $this->beta, 'number' => '1', 'type' => 'apartamento'])['id'];
        $registry->save($this->admin, 'residents', ['condominium_id' => $this->alpha, 'unit_id' => $this->unit101, 'relationship' => 'resident',
            'name' => 'Mariana Souza Lima', 'email' => 'mariana@example.test', 'phone' => '11999990000']);
    }

    /** @return array{0: array, 1: array} aparelho e turno do Alfa */
    private function onShift(string $pin = '2580'): array
    {
        $created = $this->access->createDevice($this->admin, $this->alpha, 'Tablet do balcão');
        $activated = $this->access->activate($created['code']);
        $device = $this->access->deviceByToken($activated['device_token']);
        self::assertNotNull($device);
        $staff = $this->access->createStaff($this->admin, $this->alpha, 'José Carlos', $pin);
        $opened = $this->access->startShift($device, $staff, $pin);
        $shift = $this->access->shiftByToken($opened['shift_token']);
        self::assertNotNull($shift);
        return [$device, $shift];
    }

    public function testActivationCodeWorksOnceAndPinLocksAfterFiveErrors(): void
    {
        $created = $this->access->createDevice($this->admin, $this->alpha, 'Tablet');
        self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $created['code']);
        $stored = $this->pdo->query('SELECT activation_code_hash, token_hash FROM erp_gatehouse_devices')->fetch(\PDO::FETCH_ASSOC);
        self::assertStringNotContainsString(str_replace('-', '', $created['code']), (string)$stored['activation_code_hash'], 'Só o hash do código fica no banco.');
        self::assertNull($stored['token_hash']);

        $activated = $this->access->activate(strtolower($created['code']));
        self::assertStringStartsWith('gdv_', $activated['device_token']);
        self::assertSame('Residencial Alfa', $activated['device']['condominium']['name']);
        try {
            $this->access->activate($created['code']);
            self::fail('Código usado duas vezes.');
        } catch (RegistryNotFound) {
            self::assertTrue(true);
        }

        $device = $this->access->deviceByToken($activated['device_token']);
        $staff = $this->access->createStaff($this->admin, $this->alpha, 'Ana Paula', '2580');
        self::assertSame([['id' => $staff, 'name' => 'Ana Paula']], $this->access->staffFor($device));
        for ($i = 1; $i <= 5; $i++) {
            try {
                $this->access->startShift($device, $staff, '1397');
                self::fail('PIN errado entrou.');
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString($i === 5 ? 'muitas vezes' : 'PIN errado', $error->getMessage());
            }
        }
        $this->expectException(DomainException::class);
        $this->access->startShift($device, $staff, '2580');
    }

    public function testWeakPinIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->access->createStaff($this->admin, $this->alpha, 'Ana Paula', '1234');
    }

    public function testUnitShowsOnlyWhatTheGatehouseNeeds(): void
    {
        [, $shift] = $this->onShift();
        $registry = new RegistryService($this->pdo);
        $registry->save($this->admin, 'visitors', ['condominium_id' => $this->alpha, 'unit_id' => $this->unit101, 'name' => 'Pedro Diarista',
            'document' => '12345678909', 'permanent_access' => '1']);
        $blocked = $registry->save($this->admin, 'visitors', ['condominium_id' => $this->alpha, 'unit_id' => $this->unit101, 'name' => 'Ex-inquilino',
            'permanent_access' => '1'])['id'];
        $this->pdo->prepare("UPDATE erp_visitors SET status = 'inactive' WHERE id = ?")->execute([$blocked]);
        $registry->save($this->admin, 'visit_forecasts', ['condominium_id' => $this->alpha, 'unit_id' => $this->unit101, 'visitor_name' => 'Tia Rosa',
            'expected_on' => date('Y-m-d'), 'authorized_by' => 'Mariana']);

        $found = $this->app->units($shift, 'Mariana');
        self::assertSame([$this->unit101], array_column($found, 'id'));
        self::assertSame([], $this->app->units($shift, 'zzz'));

        $unit = $this->app->unit($shift, $this->unit101);
        self::assertSame([['first_name' => 'Mariana', 'relationship' => 'resident']], $unit['residents']);
        $json = json_encode($unit, JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('mariana@example.test', $json);
        self::assertStringNotContainsString('11999990000', $json);
        self::assertStringNotContainsString('12345678909', $json, 'Documento sempre mascarado.');
        self::assertSame(['Pedro Diarista'], array_column($unit['authorized'], 'name'));
        self::assertSame(['Ex-inquilino'], array_column($unit['blocked'], 'name'));
        self::assertSame(['Tia Rosa'], array_column($unit['expected'], 'name'));

        $this->expectException(RegistryNotFound::class);
        $this->app->unit($shift, $this->unitBeta);
    }

    public function testEntryWithForecastExitAndSummary(): void
    {
        [, $shift] = $this->onShift();
        $forecast = (int)(new RegistryService($this->pdo))->save($this->admin, 'visit_forecasts', ['condominium_id' => $this->alpha, 'unit_id' => $this->unit101,
            'visitor_name' => 'Tia Rosa', 'expected_on' => date('Y-m-d')])['id'];
        self::assertSame(1, $this->app->summary($shift)['expected_visits']);

        $entry = $this->app->enter($shift, ['kind' => 'visitante', 'person_name' => 'Tia Rosa', 'visit_forecast_id' => $forecast, 'plate' => 'abc-1d23']);
        $row = $this->pdo->query('SELECT unit_id, plate, gatehouse_staff_id, visit_forecast_id FROM erp_access_logs WHERE id = ' . $entry['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame([$this->unit101, 'ABC1D23', (int)$shift['staff_id'], $forecast], [(int)$row['unit_id'], $row['plate'], (int)$row['gatehouse_staff_id'], (int)$row['visit_forecast_id']]);
        self::assertSame('done', $this->pdo->query('SELECT status FROM erp_visit_forecasts WHERE id = ' . $forecast)->fetchColumn());
        $summary = $this->app->summary($shift);
        self::assertSame([0, 1], [$summary['expected_visits'], $summary['inside_now']]);
        self::assertSame(['Tia Rosa'], array_column($this->app->visits($shift)['inside'], 'name'));

        try {
            $this->app->enter($shift, ['person_name' => 'De novo', 'visit_forecast_id' => $forecast]);
            self::fail('Previsão usada duas vezes.');
        } catch (DomainException) {
            self::assertTrue(true);
        }
        try {
            $this->app->enter($shift, ['person_name' => 'Sem unidade']);
            self::fail('Visitante sem unidade.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->app->leave($shift, $entry['id']);
        self::assertSame([], $this->app->visits($shift)['inside']);
        $audit = $this->pdo->query("SELECT context_json FROM system_audit_logs WHERE entity = 'erp_access_logs' ORDER BY id LIMIT 1")->fetchColumn();
        self::assertStringContainsString('José Carlos', (string)$audit, 'O nome do porteiro fica na auditoria.');
    }

    public function testDeliveryPickupLogbookOccurrenceAndLostFound(): void
    {
        [, $shift] = $this->onShift();
        $delivery = $this->app->receive($shift, ['unit_id' => $this->unit101, 'recipient' => 'Mariana', 'carrier' => 'correios', 'tracking_code' => 'aa 123 br']);
        $waiting = $this->app->deliveries($shift, 'waiting');
        self::assertSame(['AA123BR', 0], [$waiting[0]['tracking_code'], $waiting[0]['waiting_days']]);
        try {
            $this->app->receive($shift, ['unit_id' => $this->unitBeta, 'recipient' => 'Fulano']);
            self::fail('Encomenda em unidade de outro condomínio.');
        } catch (RegistryNotFound) {
            self::assertTrue(true);
        }
        $this->app->pickUp($shift, $delivery['id'], 'Mariana');
        self::assertSame([], $this->app->deliveries($shift, 'waiting'));
        self::assertSame('picked_up', $this->app->deliveries($shift, 'today')[0]['status']);

        $this->app->note($shift, 'Chave do salão com o síndico.');
        self::assertSame('José Carlos', $this->app->logbook($shift)[0]['staff_name']);

        $report = $this->app->report($shift, ['subject' => 'Portão da garagem', 'description' => 'O portão fecha devagar e trava no meio.', 'priority' => 'alta']);
        self::assertStringStartsWith('OCO', $report['protocol']);
        $ticket = $this->pdo->query('SELECT origin, requester_name FROM studio_support_tickets WHERE id = ' . $report['ticket_id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['portaria', 'Portaria · José Carlos'], [$ticket['origin'], $ticket['requester_name']]);
        self::assertSame(['Portão da garagem'], array_column($this->app->occurrences($shift), 'subject'));

        $item = $this->app->found($shift, ['item' => 'Chave com chaveiro azul', 'location' => 'Salão']);
        $this->app->giveBack($shift, $item['id'], 'Mariana · 101');
        self::assertSame('returned', $this->app->lostFound($shift)[0]['status']);
    }

    public function testRevokedDeviceAndEndedShiftStopWorking(): void
    {
        [$device, $shift] = $this->onShift();
        $token = $this->pdo->query('SELECT id FROM erp_gatehouse_shifts')->fetchColumn();
        self::assertNotFalse($token);
        $this->access->endShift($shift);
        self::assertNull($this->access->shiftByToken('gsh_' . str_repeat('0', 64)));
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_gatehouse_shifts WHERE ended_at IS NOT NULL')->fetchColumn());

        $this->access->revokeDevice($this->admin, (int)$device['device_id']);
        $raw = $this->pdo->query('SELECT revoked_at FROM erp_gatehouse_devices')->fetchColumn();
        self::assertNotNull($raw);

        $outsider = $this->user([$this->beta]);
        $other = $this->access->createDevice($this->admin, $this->alpha, 'Outro');
        $this->expectException(CondominiumAccessDenied::class);
        $this->access->revokeDevice($outsider, (int)$other['id']);
    }

    public function testRetentionAnonymizesAccessLogsAfterOneYear(): void
    {
        [, $shift] = $this->onShift();
        $old = $this->app->enter($shift, ['kind' => 'visitante', 'person_name' => 'Visitante antigo', 'unit_id' => $this->unit101, 'person_document' => '123'], '2025-01-10 10:00:00');
        $this->app->enter($shift, ['kind' => 'visitante', 'person_name' => 'Visitante recente', 'unit_id' => $this->unit101], '2026-11-20 10:00:00');

        $dry = $this->app->purge('2026-11-28', true);
        self::assertSame(1, $dry['access_logs']);
        self::assertSame('Visitante antigo', $this->pdo->query('SELECT person_name FROM erp_access_logs WHERE id = ' . $old['id'])->fetchColumn());

        $this->app->purge('2026-11-28');
        $row = $this->pdo->query('SELECT person_name, person_document FROM erp_access_logs WHERE id = ' . $old['id'])->fetch(\PDO::FETCH_ASSOC);
        self::assertSame(['Apagado (LGPD)', null], [$row['person_name'], $row['person_document']]);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_access_logs WHERE person_name = 'Visitante recente'")->fetchColumn());
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare('INSERT INTO condominiums (name, status, street, number, city) VALUES (?, ?, ?, ?, ?)')->execute([$name, 'active', 'Rua das Palmeiras', '120', 'São Paulo']);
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

<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Banking\BankCharges;
use Source\Services\Erp\Invoices;
use Source\Services\Erp\MeterReadings;
use Source\Services\Erp\Registry\RegistryService;

/** ADR 0787 no MariaDB: tarifa fixa + faixa pronta, água e gás no boleto da fatura da unidade e divisão da conta do prédio pelo consumo. */
final class MeterBillBundleIntegrationTest extends TestCase
{
    private int $alpha;
    private User $admin;
    private RegistryService $service;
    private int $fee;
    private int $type;
    private int $bank;
    /** @var array<string, int> */
    private array $units = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Alpha', 'active']);
        $this->alpha = (int)$this->pdo->lastInsertId();
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->alpha);
        $this->admin = (new User())->findById($id);
        $this->service = new RegistryService($this->pdo);
        $this->pdo->exec("INSERT INTO erp_chart_accounts (code, name, nature, kind) VALUES ('1', 'Receitas', 'receita', 'sintetica'), ('1.01', 'Taxa', 'receita', 'analitica'), ('1.05', 'Água e gás', 'receita', 'analitica')");
        $this->fee = (int)$this->pdo->query("SELECT id FROM erp_chart_accounts WHERE code = '1.01'")->fetchColumn();
        $this->type = (int)$this->service->save($this->admin, 'invoice_types', ['condominium_id' => $this->alpha, 'name' => 'Taxa condominial', 'chart_account_id' => $this->fee,
            'recurrence' => 'mensal', 'default_amount_cents' => '500,00'])['id'];
        foreach (['101', '102'] as $number) {
            $this->units[$number] = (int)$this->service->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => $number, 'type' => 'apartamento'])['id'];
        }
        $this->bank = (int)$this->service->save($this->admin, 'bank_accounts', ['condominium_id' => $this->alpha, 'name' => 'Movimento', 'bank_code' => '001',
            'branch' => '1234', 'account_number' => '1111-1', 'kind' => 'corrente'])['id'];
    }

    private function meter(string $unit, string $kind): int
    {
        return (int)$this->service->save($this->admin, 'meters', ['condominium_id' => $this->alpha, 'unit_id' => $this->units[$unit], 'kind' => $kind,
            'number' => strtoupper($kind) . '-' . $unit, 'initial_reading' => '100'])['id'];
    }

    public function testWaterWithFixedTariffGoesIntoTheInvoiceBoleto(): void
    {
        // Copasa (ADR 0787): tarifa fixa de R$ 35,00 + 0 a 5 a R$ 4,00 + 5 a 10 a R$ 6,00, cadastradas só pela faixa pronta.
        $fixed = $this->service->save($this->admin, 'tariffs', ['condominium_id' => $this->alpha, 'kind' => 'agua', 'band' => 'fixa', 'price_cents' => '35,00', 'valid_from' => '2026-01-01']);
        self::assertSame(['Tarifa fixa', 'fixa'], [$fixed['name'], $fixed['band']]);
        $band = $this->service->save($this->admin, 'tariffs', ['condominium_id' => $this->alpha, 'kind' => 'agua', 'band' => '0-5', 'price_cents' => '4,00', 'valid_from' => '2026-01-01']);
        self::assertSame([0.0, 5.0], [(float)$band['from_amount'], (float)$band['to_amount']]);
        $this->service->save($this->admin, 'tariffs', ['condominium_id' => $this->alpha, 'kind' => 'agua', 'band' => '5-10', 'price_cents' => '6,00', 'valid_from' => '2026-01-01']);

        $readings = new MeterReadings($this->pdo);
        $r101 = $readings->record($this->admin, ['meter_id' => $this->meter('101', 'agua'), 'competence' => '2026-11', 'reading' => '108', 'read_on' => '2026-11-05']);
        self::assertSame(3500 + 2000 + 1800, $r101['amount_cents'], '35 + 5×4 + 3×6.');
        $r102 = $readings->record($this->admin, ['meter_id' => $this->meter('102', 'agua'), 'competence' => '2026-11', 'reading' => '100', 'read_on' => '2026-11-05']);
        self::assertSame(3500, $r102['amount_cents'], 'Sem consumo paga a tarifa fixa.');

        $invoices = new Invoices($this->pdo);
        $draft = $invoices->prepare($this->admin, ['condominium_id' => $this->alpha, 'invoice_type_id' => $this->type, 'competence' => '2026-11', 'due_on' => '2030-11-10']);
        $bill = $readings->bill($this->admin, ['condominium_id' => $this->alpha, 'competence' => '2026-11', 'kind' => 'agua',
            'chart_account_id' => (int)$this->pdo->query("SELECT id FROM erp_chart_accounts WHERE code = '1.05'")->fetchColumn(), 'due_on' => '']);
        self::assertSame([$this->type, 2], [$bill['bundle_invoice_type_id'], count($bill['created'])], 'Sem escolher: vai na fatura do mês.');
        self::assertEquals(['2030-11-10', $this->type], array_values($this->pdo->query('SELECT due_on, bundle_invoice_type_id FROM erp_entries WHERE id = ' . $bill['created'][0])->fetch(\PDO::FETCH_NUM)),
            'Vencimento da fatura.');

        $issued = $invoices->issue($this->admin, $draft['id']);
        $byUnit = array_column($issued['items'], 'entry_id', 'unit_id');
        $charge = (new BankCharges($this->pdo))->issue($this->admin, (int)$byUnit[$this->units['101']], $this->bank);
        self::assertSame(50000 + 7300, $charge['amount_cents'], 'Um boleto só: taxa + água da unidade.');
    }

    public function testGasSplitsTheBuildingBillByConsumption(): void
    {
        $readings = new MeterReadings($this->pdo);
        $readings->record($this->admin, ['meter_id' => $this->meter('101', 'gas'), 'competence' => '2026-11', 'reading' => '103', 'read_on' => '2026-11-05']);
        $readings->record($this->admin, ['meter_id' => $this->meter('102', 'gas'), 'competence' => '2026-11', 'reading' => '101', 'read_on' => '2026-11-05']);
        $bill = $readings->bill($this->admin, ['condominium_id' => $this->alpha, 'competence' => '2026-11', 'kind' => 'gas', 'bundle_invoice_type_id' => '0',
            'chart_account_id' => (int)$this->pdo->query("SELECT id FROM erp_chart_accounts WHERE code = '1.05'")->fetchColumn(), 'due_on' => '2030-11-10',
            'split_total_cents' => '1.000,00']);
        self::assertNull($bill['bundle_invoice_type_id'], 'Boleto separado escolhido.');
        $amounts = $this->pdo->query('SELECT amount_cents FROM erp_entries WHERE id IN (' . implode(',', $bill['created']) . ') ORDER BY amount_cents DESC')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame([75000, 25000], array_map('intval', $amounts), '3 m³ e 1 m³ de 4 m³ numa conta de R$ 1.000,00, sem tarifa cadastrada.');
        self::assertSame(100000, (int)$this->pdo->query("SELECT SUM(amount_cents) FROM erp_meter_readings WHERE competence = '2026-11'")->fetchColumn());
    }
}

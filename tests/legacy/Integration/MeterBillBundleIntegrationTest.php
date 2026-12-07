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

    public function testReadingsBilledBeforeTheInvoiceStillGoInOneBoletoPerUnit(): void
    {
        // Caso do Djalma (06/12/2026, ADR 0792): água e gás faturados ANTES de existir a fatura do mês ficaram com
        // vencimento próprio; na emissão, cada unidade precisa sair num boleto só, com o vencimento da fatura.
        $tariff = fn (string $kind, string $price) => $this->service->save($this->admin, 'tariffs', ['condominium_id' => $this->alpha, 'kind' => $kind,
            'band' => '0-5', 'price_cents' => $price, 'valid_from' => '2026-01-01']);
        $tariff('agua', '10,00');
        $tariff('gas', '20,00');
        $readings = new MeterReadings($this->pdo);
        $account = (int)$this->pdo->query("SELECT id FROM erp_chart_accounts WHERE code = '1.05'")->fetchColumn();
        foreach (['101', '102'] as $unit) {
            $readings->record($this->admin, ['meter_id' => $this->meter($unit, 'agua'), 'competence' => '2026-11', 'reading' => '102', 'read_on' => '2026-11-05']);
            $readings->record($this->admin, ['meter_id' => $this->meter($unit, 'gas'), 'competence' => '2026-11', 'reading' => '101', 'read_on' => '2026-11-05']);
        }
        foreach (['agua', 'gas'] as $kind) {
            $bill = $readings->bill($this->admin, ['condominium_id' => $this->alpha, 'competence' => '2026-11', 'kind' => $kind, 'chart_account_id' => $account, 'due_on' => '2030-11-16']);
            self::assertNull($bill['bundle_invoice_type_id'], 'Ainda não há fatura no mês.');
        }
        $invoices = new Invoices($this->pdo);
        $draft = $invoices->prepare($this->admin, ['condominium_id' => $this->alpha, 'invoice_type_id' => $this->type, 'competence' => '2026-11', 'due_on' => '2030-11-10']);
        $issued = $invoices->issue($this->admin, $draft['id']);
        $byUnit = array_column($issued['items'], 'entry_id', 'unit_id');

        $charges = new BankCharges($this->pdo);
        $list = $charges->issuable($this->admin, $this->alpha);
        self::assertCount(2, $list, 'Emitir boleto: uma linha por unidade, a água e o gás não aparecem sozinhos.');
        self::assertSame([50000 + 2000 + 2000], array_values(array_unique(array_column($list, 'amount_cents'))), 'Taxa + água (2 m³ × 10) + gás (1 m³ × 20).');

        // Escolher a água da 102 emite o boleto único da fatura da 102.
        $water102 = (int)$this->pdo->query("SELECT e.id FROM erp_entries e JOIN erp_meter_readings r ON r.entry_id = e.id JOIN erp_meters m ON m.id = r.meter_id
            WHERE m.kind = 'agua' AND m.unit_id = " . $this->units['102'])->fetchColumn();
        $charge = $charges->issue($this->admin, $water102, $this->bank);
        self::assertSame([(int)$byUnit[$this->units['102']], 54000, '2030-11-10'], [(int)$charge['entry_id'], $charge['amount_cents'], $charge['due_on']]);

        // Prévia: emitir as unidades marcadas de uma vez; a 102 já tem boleto e não ganha outro.
        $batch = $charges->issueForUnits($this->admin, $this->alpha, '2026-11', [$this->units['101'], $this->units['102']], $this->bank);
        self::assertSame([1, 0], [count($batch['processed']), $batch['remaining']]);
        self::assertSame(54000, $batch['processed'][0]['amount_cents']);
        self::assertSame(2, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_bank_charges')->fetchColumn(), 'Dois boletos, um por unidade.');
        self::assertSame([], $charges->issuable($this->admin, $this->alpha));
    }

    public function testSeparateBoletoChoiceStaysOutOfTheInvoiceBoleto(): void
    {
        $this->service->save($this->admin, 'tariffs', ['condominium_id' => $this->alpha, 'kind' => 'agua', 'band' => '0-5', 'price_cents' => '10,00', 'valid_from' => '2026-01-01']);
        $readings = new MeterReadings($this->pdo);
        $readings->record($this->admin, ['meter_id' => $this->meter('101', 'agua'), 'competence' => '2026-11', 'reading' => '102', 'read_on' => '2026-11-05']);
        $invoices = new Invoices($this->pdo);
        $draft = $invoices->prepare($this->admin, ['condominium_id' => $this->alpha, 'invoice_type_id' => $this->type, 'competence' => '2026-11', 'due_on' => '2030-11-10']);
        $readings->bill($this->admin, ['condominium_id' => $this->alpha, 'competence' => '2026-11', 'kind' => 'agua', 'bundle_invoice_type_id' => '0',
            'chart_account_id' => (int)$this->pdo->query("SELECT id FROM erp_chart_accounts WHERE code = '1.05'")->fetchColumn(), 'due_on' => '2030-11-20']);
        $issued = $invoices->issue($this->admin, $draft['id']);
        $byUnit = array_column($issued['items'], 'entry_id', 'unit_id');
        $charge = (new BankCharges($this->pdo))->issue($this->admin, (int)$byUnit[$this->units['101']], $this->bank);
        self::assertSame(50000, $charge['amount_cents'], '"Boleto separado" (0) não entra no boleto da fatura.');
    }

    public function testNeverChargesTheSameUnitTwiceForWater(): void
    {
        // Djalma (06/12/2026): "não pode cobrar dobrado". Um relógio ativo por unidade e tipo; com dois ativos e lidos, o Faturar para.
        $this->meter('101', 'agua');
        try {
            $this->meter('101', 'agua');
            self::fail('Segundo relógio de água ativo na mesma unidade.');
        } catch (\Source\Services\Erp\Registry\RegistryValidationException $e) {
            self::assertStringContainsString('já tem um relógio ativo', implode(" ", $e->errors));
        }
        // Dado antigo com dois relógios ativos (criado antes da regra): o Faturar recusa e diz qual unidade.
        $this->pdo->exec("INSERT INTO erp_meters (condominium_id, unit_id, kind, number, initial_reading, status) VALUES ({$this->alpha}, {$this->units['101']}, 'agua', 'AGUA-101-B', 100, 'active')");
        $second = (int)$this->pdo->lastInsertId();
        $first = (int)$this->pdo->query("SELECT id FROM erp_meters WHERE number = 'AGUA-101'")->fetchColumn();
        $this->service->save($this->admin, 'tariffs', ['condominium_id' => $this->alpha, 'kind' => 'agua', 'band' => '0-5', 'price_cents' => '10,00', 'valid_from' => '2026-01-01']);
        $readings = new MeterReadings($this->pdo);
        foreach ([$first, $second] as $meter) {
            $readings->record($this->admin, ['meter_id' => $meter, 'competence' => '2026-11', 'reading' => '101', 'read_on' => '2026-11-05']);
        }
        $bill = ['condominium_id' => $this->alpha, 'competence' => '2026-11', 'kind' => 'agua', 'due_on' => '2030-11-16',
            'chart_account_id' => (int)$this->pdo->query("SELECT id FROM erp_chart_accounts WHERE code = '1.05'")->fetchColumn()];
        try {
            $readings->bill($this->admin, $bill);
            self::fail('Cobrou duas águas da mesma unidade.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('101 tem 2 leituras', $e->getMessage());
        }
        self::assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_entries')->fetchColumn());
        // Excluído o relógio cadastrado errado, fatura uma só.
        $this->service->delete($this->admin, 'meters', $second);
        self::assertCount(1, $readings->bill($this->admin, $bill)['created']);
    }
}

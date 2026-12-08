<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Banking\BankAdapter;
use Source\Services\Erp\Banking\BankAdapters;
use Source\Services\Erp\Banking\BankCharges;
use Source\Services\Erp\Banking\BankReturns;
use Source\Services\Erp\Banking\SandboxBankAdapter;
use Source\Services\Erp\Invoices;
use Source\Services\Erp\MonthClosing;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;

/** Boleto da fatura até a baixa pelo retorno, com idempotência, divergências e escopo (ADR 0035). */
final class BankingIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private User $admin;
    private RegistryService $service;
    private BankCharges $charges;
    private BankReturns $returns;
    private int $bank;
    /** @var list<int> contas a receber geradas pela fatura */
    private array $entries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->alpha = $this->condominium('Alpha');
        $this->beta = $this->condominium('Beta');
        $this->admin = $this->user([$this->alpha, $this->beta], true);
        $this->service = new RegistryService($this->pdo);
        $this->charges = new BankCharges($this->pdo);
        $this->returns = new BankReturns($this->pdo);
        $this->service->save($this->admin, 'chart', ['code' => '1', 'nature' => 'receita', 'kind' => 'sintetica', 'name' => 'Receitas']);
        $fee = $this->service->save($this->admin, 'chart', ['code' => '1.01', 'nature' => 'receita', 'kind' => 'analitica', 'name' => 'Taxa'])['id'];
        $type = $this->service->save($this->admin, 'invoice_types', ['name' => 'Taxa condominial', 'chart_account_id' => $fee, 'recurrence' => 'mensal', 'default_amount_cents' => '500,00'])['id'];
        foreach (['101', '102'] as $number) {
            $this->service->save($this->admin, 'units', ['condominium_id' => $this->alpha, 'number' => $number, 'type' => 'apartamento']);
        }
        $this->bank = $this->service->save($this->admin, 'bank_accounts', ['condominium_id' => $this->alpha, 'name' => 'Movimento', 'bank_code' => '001', 'branch' => '1234', 'account_number' => '5678-9', 'kind' => 'corrente'])['id'];
        $invoices = new Invoices($this->pdo);
        $invoice = $invoices->issue($this->admin, $invoices->prepare($this->admin, ['condominium_id' => $this->alpha, 'invoice_type_id' => $type, 'competence' => '2026-11', 'due_on' => '2026-11-10'])['id']);
        $this->entries = array_column($invoice['items'], 'entry_id');
    }

    protected function tearDown(): void
    {
        BankAdapters::override('sandbox', null);
        parent::tearDown();
    }

    public function testIssueIsIdempotentAndReturnSettlesOnce(): void
    {
        $first = $this->charges->issue($this->admin, $this->entries[0], $this->bank);
        self::assertSame(['registered', '0000000001', 50000], [$first['status'], $first['our_number'], $first['amount_cents']]);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_notification_outbox WHERE event_type = 'bank_charge.issued' AND subject_id = {$first['id']}")->fetchColumn(),
            'Boleto registrado deixa um aviso na outbox (ADR 0056).');
        self::assertSame($first['id'], $this->charges->issue($this->admin, $this->entries[0], $this->bank)['id'], 'Pedir de novo devolve o mesmo título.');
        $second = $this->charges->issue($this->admin, $this->entries[1], $this->bank);
        self::assertSame('0000000002', $second['our_number']);

        $content = SandboxBankAdapter::buildReturn([
            ['event_key' => 'PAG-1', 'kind' => 'paid', 'our_number' => '0000000001', 'amount_cents' => 50000, 'occurred_on' => '2026-11-09'],
            ['event_key' => 'PAG-2', 'kind' => 'paid', 'our_number' => '0000000002', 'amount_cents' => 45000, 'occurred_on' => '2026-11-09'],
            ['event_key' => 'PAG-3', 'kind' => 'paid', 'our_number' => '0000009999', 'amount_cents' => 100, 'occurred_on' => '2026-11-09'],
        ]);
        $result = $this->returns->process($this->admin, $this->bank, 'retorno-1.txt', $content);
        self::assertFalse($result['duplicate_file']);
        self::assertSame(['applied', 'divergence', 'unknown_charge'], array_column($result['events'], 'outcome'));
        self::assertSame([1, 2], [$result['file']['applied_count'], $result['file']['divergence_count']]);

        $entry = $this->service->find($this->admin, 'entries', $this->entries[0]);
        self::assertSame(['2026-11-09', $this->bank], [$entry['paid_on'], $entry['bank_account_id']], 'Baixa com a data e a conta do retorno.');
        self::assertSame('paid', $this->charges->find($this->admin, $first['id'])['status']);
        self::assertNull($this->service->find($this->admin, 'entries', $this->entries[1])['paid_on'], 'Pagamento parcial não dá baixa.');
        self::assertSame('registered', $this->charges->find($this->admin, $second['id'])['status']);

        // Mesmo arquivo de novo: nada muda. Mesmo evento em outro arquivo: ignorado.
        self::assertTrue($this->returns->process($this->admin, $this->bank, 'retorno-1-copia.txt', $content)['duplicate_file']);
        $again = $this->returns->process($this->admin, $this->bank, 'retorno-2.txt', SandboxBankAdapter::buildReturn([
            ['event_key' => 'PAG-1', 'kind' => 'paid', 'our_number' => '0000000001', 'amount_cents' => 50000, 'occurred_on' => '2026-11-09'],
        ]));
        self::assertSame([], $again['events']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_bank_events WHERE event_key = 'PAG-1'")->fetchColumn());

        $queue = $this->returns->divergences($this->admin, $this->alpha);
        self::assertCount(2, $queue);
        $this->returns->resolve($this->admin, $queue[0]['id'], 'Conferido com o extrato do banco');
        self::assertCount(1, $this->returns->divergences($this->admin));

        $this->expectException(DomainException::class);
        $this->charges->cancel($this->admin, $first['id']);   // pago não cancela
    }

    public function testPendingUntilConfirmedAndCancel(): void
    {
        BankAdapters::override('sandbox', new class extends \stdClass implements BankAdapter {
            public function name(): string { return 'sandbox'; }
            public function capabilities(): array { return ['register', 'query', 'cancel', 'return_file']; }
            public function registerCharge(array $charge): array { throw new \RuntimeException('timeout'); }
            public function getCharge(string $ourNumber, ?string $externalId): array { return (new SandboxBankAdapter())->getCharge($ourNumber, $externalId); }
            public function cancelCharge(string $ourNumber, ?string $externalId): array { return ['status' => 'cancelled', 'error' => null]; }
            public function parseReturn(string $content): array { return (new SandboxBankAdapter())->parseReturn($content); }
        });
        $charge = $this->charges->issue($this->admin, $this->entries[0], $this->bank);
        self::assertSame('pending', $charge['status'], 'Timeout não vira registrado.');
        self::assertNotNull($charge['last_error']);
        self::assertSame('registered', $this->charges->refresh($this->admin, $charge['id'])['status']);

        $cancelled = $this->charges->cancel($this->admin, $charge['id']);
        self::assertSame('cancelled', $cancelled['status']);
        self::assertNotSame($charge['id'], $this->charges->issue($this->admin, $this->entries[0], $this->bank)['id'], 'Cancelado libera novo título.');
    }

    /**
     * ADR 0640: a competência da conta pode estar fechada (o pagamento atrasado entra no mês em que foi pago); o mês do
     * pagamento, não. Pago depois do vencimento com multa e juros: baixa pelo valor da conta e a diferença vira receita.
     */
    /** Pix no balcão (ADR 0766): QR Code e copia e cola do boleto registrado, só dentro do escopo. */
    public function testPixForTheCounterWithQrCode(): void
    {
        $charge = $this->charges->issue($this->admin, $this->entries[0], $this->bank);
        self::assertStringStartsWith('SANDBOX-PIX TESTE-NAO-PAGAVEL', (string)$charge['pix_copy_paste'], 'Sandbox interno tem Pix de teste.');
        $pix = $this->charges->pix($this->admin, (int)$charge['id']);
        self::assertSame([(int)$charge['id'], 50000, '2026-11-10', true], [$pix['id'], $pix['amount_cents'], $pix['due_on'], $pix['test']]);
        self::assertSame($charge['pix_copy_paste'], $pix['pix_copy_paste']);
        self::assertStringStartsWith('<svg role="img"', (string)$pix['qr_svg']);
        self::assertSame('101', $pix['unit_label']);

        // Boleto antigo do sandbox, gravado antes do Pix de teste: a tela e o boleto impresso montam o código.
        $this->pdo->exec('UPDATE erp_bank_charges SET pix_copy_paste = NULL WHERE id = ' . (int)$charge['id']);
        self::assertSame($pix['pix_copy_paste'], $this->charges->find($this->admin, (int)$charge['id'])['pix_copy_paste']);

        $outsider = $this->user([$this->beta]);
        try {
            $this->charges->pix($outsider, (int)$charge['id']);
            self::fail('Fora do escopo não vê o Pix.');
        } catch (RegistryNotFound) {
        }
        $this->charges->cancel($this->admin, (int)$charge['id']);
        $this->expectException(\DomainException::class);
        $this->charges->pix($this->admin, (int)$charge['id']);
    }

    /** Boleto impresso do sandbox com código de barras e QR do Pix (correção de 06/12/2026). */
    public function testSandboxLetterHasBarcodeAndPixQr(): void
    {
        $charge = $this->charges->issue($this->admin, $this->entries[0], $this->bank);
        $service = new \Source\Services\Erp\BillingLetter($this->pdo);
        $letter = $service->build($this->admin, (int)$charge['id']);
        self::assertSame(44, strlen($letter['charge']['barcode']));
        $html = $service->html($letter, true);
        self::assertStringContainsString('alt="Código de barras"', $html);
        self::assertStringContainsString('alt="QR code do Pix"', $html);
        self::assertStringStartsWith('%PDF', $service->pdf($letter));
    }

    public function testClosedCompetenceGoesToReviewAndScope(): void
    {
        $charge = $this->charges->issue($this->admin, $this->entries[0], $this->bank);
        $closing = new MonthClosing($this->pdo);
        $closing->close($this->admin, $this->alpha, '2026-11');
        $closing->close($this->admin, $this->alpha, '2026-12');
        $snapshot = fn () => $this->pdo->query("SELECT revenue_cents, open_revenue_cents FROM erp_month_closings WHERE competence = '2026-11' AND condominium_id = {$this->alpha}")->fetch(\PDO::FETCH_ASSOC);
        $november = $snapshot();
        $pay = fn (string $key, int $cents) => $this->returns->process($this->admin, $this->bank, $key . '.txt', SandboxBankAdapter::buildReturn([
            ['event_key' => $key, 'kind' => 'paid', 'our_number' => $charge['our_number'], 'amount_cents' => $cents, 'occurred_on' => '2026-12-02'],
        ]))['events'][0];
        $event = $pay('PAG-9', 50000);
        self::assertSame('divergence', $event['outcome']);
        self::assertStringContainsString('Mês do pagamento (2026-12) fechado', (string)$event['note']);
        self::assertNull($this->service->find($this->admin, 'entries', $this->entries[0])['paid_on']);

        // 22 dias de atraso: multa 2% (1.000) + juros 1% a.m. pro rata (367) = 1.367 a mais.
        $closing->reopen($this->admin, $this->alpha, '2026-12', 'Pagamento atrasado de novembro');
        $event = $pay('PAG-10', 51367);
        self::assertSame('divergence', $event['outcome'], 'Sem a conta 1.03 no plano não baixa.');
        self::assertStringContainsString('Multas e juros', (string)$event['note']);
        $fines = $this->service->save($this->admin, 'chart', ['code' => '1.03', 'nature' => 'receita', 'kind' => 'analitica', 'name' => 'Multas e juros'])['id'];
        $event = $pay('PAG-11', 51367);
        self::assertSame('applied', $event['outcome'], 'Novembro fechado não impede a baixa em dezembro.');
        self::assertSame('2026-12-02', $this->service->find($this->admin, 'entries', $this->entries[0])['paid_on']);
        $fee = $this->pdo->query("SELECT amount_cents, competence, paid_on, bank_account_id, chart_account_id, unit_id FROM erp_entries WHERE document_number = 'ENC-{$charge['our_number']}'")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame([1367, '2026-12', '2026-12-02', $this->bank, (int)$fines], [(int)$fee['amount_cents'], $fee['competence'], $fee['paid_on'], (int)$fee['bank_account_id'], (int)$fee['chart_account_id']]);
        self::assertNotNull($fee['unit_id']);
        self::assertSame(51367, (int)$this->pdo->query('SELECT paid_cents FROM erp_bank_charges WHERE id = ' . (int)$charge['id'])->fetchColumn());
        self::assertSame($november, $snapshot(), 'A foto do fechamento de novembro não muda.');

        $outsider = $this->user([$this->beta]);
        self::assertSame(0, $this->charges->list($outsider)['total']);
        self::assertSame([], $this->returns->divergences($outsider));
        $this->expectException(RegistryNotFound::class);
        $this->returns->process($outsider, $this->bank, 'x.txt', "SANDBOX-RETORNO;v1\nTOTAL;0;0\n");
    }

    private function condominium(string $name): int
    {
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute([$name, 'active']);
        return (int)$this->pdo->lastInsertId();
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
            $slug = 'role_' . $id;
            $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 50)')->execute([$slug, $slug]);
            $role = (int)$this->pdo->lastInsertId();
            $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) VALUES (?, ?)')->execute([$id, $role]);
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES ('Todos', ?, 'ERP')")->execute([CondominiumScope::ALL_PERMISSION]);
            $permission = (int)$this->pdo->query('SELECT id FROM access_permissions WHERE slug = ' . $this->pdo->quote(CondominiumScope::ALL_PERMISSION))->fetchColumn();
            $this->pdo->prepare('INSERT INTO access_role_permissions (role_id, permission_id) VALUES (?, ?)')->execute([$role, $permission]);
        }
        return (new User())->findById($id);
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\DocumentVerification;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\ServiceReceipts;

/**
 * ADR 0827 no MariaDB: recibo de prestação de serviço da despesa (um válido por despesa, cancelar libera, valor da
 * despesa, escopo por condomínio, auditoria) e a conferência pública pelo código.
 */
final class ServiceReceiptsIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private User $staff;
    private int $expense;
    private int $revenue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->exec('DELETE FROM auth_throttle_events');
        $this->pdo->prepare('INSERT INTO condominiums (name, legal_name, document, city, status) VALUES (?, ?, ?, ?, ?)')
            ->execute(['Belas Artes', 'Condomínio Residencial Belas Artes', '11222333000181', 'Conselheiro Lafaiete', 'active']);
        $this->alpha = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Beta', 'active']);
        $this->beta = (int)$this->pdo->lastInsertId();
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->alpha);
        $this->staff = (new User())->findById($id);

        $this->pdo->exec("INSERT INTO erp_chart_accounts (code, name, nature, kind) VALUES ('2.01', 'Jardinagem', 'despesa', 'analitica')");
        $expenseAccount = (int)$this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO erp_chart_accounts (code, name, nature, kind) VALUES ('1.01', 'Taxa', 'receita', 'analitica')");
        $revenueAccount = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO erp_suppliers (legal_name, document, category) VALUES (?, ?, ?)')->execute(['José da Silva', '52998224725', 'servicos']);
        $supplier = (int)$this->pdo->lastInsertId();
        $insert = $this->pdo->prepare("INSERT INTO erp_entries (condominium_id, nature, chart_account_id, supplier_id, description, amount_cents, competence, due_on, paid_on, status)
            VALUES (?, ?, ?, ?, ?, ?, '2026-12', '2026-12-10', ?, 'active')");
        $insert->execute([$this->alpha, 'despesa', $expenseAccount, $supplier, 'Poda das árvores', 65000, '2026-12-10']);
        $this->expense = (int)$this->pdo->lastInsertId();
        $insert->execute([$this->alpha, 'receita', $revenueAccount, null, 'Taxa de dezembro', 50000, null]);
        $this->revenue = (int)$this->pdo->lastInsertId();
    }

    public function testIssueOnePerExpenseCancelFreesAndVerify(): void
    {
        $service = new ServiceReceipts($this->pdo);
        $card = $service->forEntry($this->staff, $this->expense);
        self::assertTrue($card['can_issue']);
        self::assertSame(['provider_name' => 'José da Silva', 'provider_document' => '529.982.247-25', 'service_description' => 'Poda das árvores',
            'paid_on' => '2026-12-10', 'place' => 'Conselheiro Lafaiete', 'amount_cents' => 65000], $card['suggest'], 'Sugestões do fornecedor e do condomínio.');
        self::assertNull($service->forEntry($this->staff, $this->revenue), 'Receita não tem recibo de prestador.');

        $input = ['provider_name' => 'José da Silva', 'provider_document' => '529.982.247-25', 'service_description' => 'Poda das árvores do jardim',
            'paid_on' => '2026-12-10', 'payment_method' => 'pix', 'place' => 'Conselheiro Lafaiete', 'amount_cents' => 1];
        $receipt = $service->issue($this->staff, $this->expense, $input);
        self::assertSame(65000, $receipt['amount_cents'], 'O valor é sempre o da despesa.');
        self::assertSame(['issued', 'Condomínio Residencial Belas Artes', '11222333000181'], [$receipt['status'], $receipt['payer_name'], $receipt['payer_document']]);
        self::assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{16}$/', $receipt['verification_code']);
        self::assertSame(1, (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity = 'erp_service_receipts' AND action = 'create'")->fetchColumn());

        $this->refused(fn () => $service->issue($this->staff, $this->expense, $input), DomainException::class, 'Segundo recibo válido.');
        $this->refused(fn () => $service->issue($this->staff, $this->revenue, $input), DomainException::class, 'Receita.');

        $pdf = $service->pdf($this->staff, $receipt['id']);
        self::assertStringStartsWith('%PDF', $pdf['content']);

        $verification = new DocumentVerification($this->pdo);
        $check = $verification->check(implode('-', str_split($receipt['verification_code'], 4)), '198.51.100.77');
        self::assertTrue($check['ok']);
        self::assertSame('Recibo de prestação de serviço', $check['document']['kind']);
        self::assertSame('Belas Artes', $check['document']['condominium']);

        $this->refused(fn () => $service->cancel($this->staff, $receipt['id'], 'x'), InvalidArgumentException::class, 'Motivo curto.');
        $cancelled = $service->cancel($this->staff, $receipt['id'], 'Nome do prestador errado');
        self::assertSame(['cancelled', 'Nome do prestador errado'], [$cancelled['status'], $cancelled['cancel_reason']]);
        $this->refused(fn () => $service->cancel($this->staff, $receipt['id'], 'De novo, outra vez'), DomainException::class, 'Já cancelado.');
        self::assertFalse($verification->check($receipt['verification_code'], '198.51.100.77')['ok'], 'Cancelado não confere.');

        $second = $service->issue($this->staff, $this->expense, ['provider_name' => 'José da Silva Santos'] + $input);
        self::assertNotSame($receipt['id'], $second['id']);
        $card = $service->forEntry($this->staff, $this->expense);
        self::assertSame([$second['id'], [$receipt['id']], false], [$card['active']['id'], array_column($card['cancelled'], 'id'), $card['can_issue']]);
    }

    public function testOtherCondominiumIsNotFound(): void
    {
        $service = new ServiceReceipts($this->pdo);
        $receipt = $service->issue($this->staff, $this->expense, ['provider_name' => 'José da Silva', 'provider_document' => '52998224725',
            'service_description' => 'Poda', 'paid_on' => '2026-12-10', 'payment_method' => 'dinheiro', 'place' => 'Conselheiro Lafaiete']);
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->beta);
        $outsider = (new User())->findById($id);
        $this->refused(fn () => $service->forEntry($outsider, $this->expense), RegistryNotFound::class, 'Lista de outro condomínio.');
        $this->refused(fn () => $service->find($outsider, $receipt['id']), RegistryNotFound::class, 'Recibo de outro condomínio.');
        $this->refused(fn () => $service->pdf($outsider, $receipt['id']), RegistryNotFound::class, 'PDF de outro condomínio.');
        $this->refused(fn () => $service->cancel($outsider, $receipt['id'], 'Tentativa de fora'), RegistryNotFound::class, 'Cancelar de fora.');
        $this->refused(fn () => $service->issue($outsider, $this->expense, []), RegistryNotFound::class, 'Emitir de fora.');
    }

    public function testCancelledExpenseHasNoReceipt(): void
    {
        $this->pdo->prepare("UPDATE erp_entries SET status = 'inactive' WHERE id = ?")->execute([$this->expense]);
        $service = new ServiceReceipts($this->pdo);
        self::assertFalse($service->forEntry($this->staff, $this->expense)['can_issue']);
        $this->refused(fn () => $service->issue($this->staff, $this->expense, []), DomainException::class, 'Despesa cancelada.');
    }

    private function refused(callable $call, string $class, string $why): void
    {
        try {
            $call();
            self::fail('Esperava ' . $class . ': ' . $why);
        } catch (\Throwable $error) {
            self::assertInstanceOf($class, $error, $why . ' ' . $error->getMessage());
        }
    }
}

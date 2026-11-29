<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DomainException;
use MovesOSTests\TestCase;
use Source\Controllers\Erp\Connect\CompanyFinanceScreens;
use Source\Models\User;
use Source\Services\Erp\CompanyFinance;
use Source\Services\Erp\ManagementFees;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\Access;

/** ADR 0703: Minha empresa no MariaDB. Geração do mês sem duplicar, honorários que acompanham o contrato, pagar, desfazer, cancelar e painel. */
final class CompanyFinanceTest extends TestCase
{
    private User $admin;
    private int $condominium;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute(['Residencial Serra do Curral', 'active']);
        $this->condominium = (int)$this->pdo->lastInsertId();
        $id = $this->createUser(['level' => 2]);
        (new CondominiumScope($this->pdo))->grant($id, $this->condominium);
        $this->admin = (new User())->findById($id);
    }

    public function testMonthIsGeneratedOnceAndFollowsTheBillsAndTheContract(): void
    {
        $service = new CompanyFinance($this->pdo);
        (new ManagementFees($this->pdo))->save($this->admin, $this->condominium, ['monthly_fee' => '2.500,00', 'start_date' => '2026-01-01', 'due_day' => 10]);
        $rent = $service->saveBill($this->admin, null, ['name' => 'Aluguel do escritório', 'category' => 'casa', 'amount' => '3.200,00', 'due_day' => 5, 'payment_method' => 'boleto', 'starts_on' => '2026-10']);
        $power = $service->saveBill($this->admin, null, ['name' => 'Energia (Cemig)', 'category' => 'casa', 'variable_amount' => true, 'due_day' => 31, 'payment_method' => 'debito_automatico', 'starts_on' => '2026-11']);

        $rows = $service->entries('2026-11', null, '2026-11-08');
        $service->entries('2026-11', null, '2026-11-08');
        self::assertCount(3, $rows);
        self::assertSame(3, (int)$this->pdo->query("SELECT COUNT(*) FROM company_entries WHERE competence = '2026-11'")->fetchColumn(), 'Abrir de novo não duplica.');
        $by = array_column($rows, null, 'description');
        self::assertSame([250000, '2026-11-10', 'fee'], [$by['Honorários · Residencial Serra do Curral']['amount_cents'], $by['Honorários · Residencial Serra do Curral']['due_date'], $by['Honorários · Residencial Serra do Curral']['origin']]);
        self::assertSame([null, '2026-11-30', 'debito_automatico'], [$by['Energia (Cemig)']['amount_cents'], $by['Energia (Cemig)']['due_date'], $by['Energia (Cemig)']['payment_method']]);
        self::assertSame([], $service->entries('2027-03', null, '2026-11-08'), 'Mês distante não é gerado.');
        $october = array_column($service->entries('2026-10', null, '2026-11-08'), 'description');
        sort($october);
        self::assertSame(['Aluguel do escritório', 'Honorários · Residencial Serra do Curral'], $october, 'Outubro: aluguel e honorário, sem a Cemig (começa em novembro).');

        // Honorário em aberto acompanha o contrato; suspenso, o em aberto é cancelado.
        (new ManagementFees($this->pdo))->save($this->admin, $this->condominium, ['monthly_fee' => '2.800,00', 'start_date' => '2026-01-01', 'due_day' => 12]);
        $fee = array_values(array_filter($service->entries('2026-11', 'in', '2026-11-08'), static fn (array $r): bool => $r['origin'] === 'fee'))[0];
        self::assertSame([280000, '2026-11-12'], [$fee['amount_cents'], $fee['due_date']]);

        // Conta que varia: pagar sem valor é recusado; confirma o valor e paga.
        $powerEntry = $by['Energia (Cemig)'];
        try {
            $service->pay($this->admin, $powerEntry['id'], ['paid_on' => '2026-11-08']);
            self::fail('Pagou sem valor.');
        } catch (RegistryValidationException $exception) {
            self::assertArrayHasKey('amount', $exception->errors);
        }
        $service->update($this->admin, $powerEntry['id'], ['amount' => '412,37']);
        $paid = $service->pay($this->admin, $powerEntry['id'], ['paid_on' => '2026-11-08']);
        self::assertSame(['paid', 41237, '2026-11-08'], [$paid['status'], $paid['amount_cents'], $paid['paid_on']]);
        try {
            $service->update($this->admin, $powerEntry['id'], ['amount' => '1,00']);
            self::fail('Alterou um pago.');
        } catch (DomainException) {
            self::addToAssertionCount(1);
        }
        $service->pay($this->admin, $fee['id'], ['paid_on' => '2026-11-08']);

        $summary = $service->summary('2026-11', '2026-11-08');
        self::assertSame([280000, 41237, 238763, 320000], [$summary['in_paid_cents'], $summary['out_paid_cents'], $summary['result_cents'], $summary['out_open_cents']]);
        self::assertSame(['total' => 1, 'paid' => 1, 'open_cents' => 0], $summary['fees']);
        self::assertSame(['2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11'], array_column($summary['history'], 'competence'));
        self::assertSame(238763, $summary['history'][5]['result_cents']);
        self::assertSame([$by['Aluguel do escritório']['id']], array_column($summary['attention']['overdue'], 'id'), 'Aluguel do dia 5 em aberto em 08/11 está atrasado.');

        // Desfazer e cancelar: o cancelado não volta.
        $reopened = $service->reopen($this->admin, $powerEntry['id']);
        self::assertSame(['open', 41237], [$reopened['status'], $reopened['amount_cents']]);
        $service->cancel($this->admin, $by['Aluguel do escritório']['id'], 'Pago pelo sócio em outubro');
        $service->entries('2026-11', null, '2026-11-08');
        self::assertSame('cancelled', $service->entry($by['Aluguel do escritório']['id'])['status']);
        self::assertSame(3, (int)$this->pdo->query("SELECT COUNT(*) FROM company_entries WHERE competence = '2026-11'")->fetchColumn());

        // Pausar a conta fixa cancela as em aberto do mês atual em diante (o mês atual do servidor; aqui, dezembro gerado antes).
        $service->entries(date('Y-m'), null, date('Y-m-d'));
        $service->saveBill($this->admin, $rent['id'], ['name' => 'Aluguel do escritório', 'category' => 'casa', 'amount' => '3.300,00', 'due_day' => 5, 'payment_method' => 'pix', 'starts_on' => '2026-10']);
        $current = $this->pdo->prepare('SELECT amount_cents, payment_method, status FROM company_entries WHERE source_key = ?');
        $current->execute([CompanyFinance::billKey($rent['id'], date('Y-m'))]);
        $row = $current->fetch(\PDO::FETCH_ASSOC);
        if ($row !== false && $row['status'] === 'open') {
            self::assertSame([330000, 'pix'], [(int)$row['amount_cents'], $row['payment_method']], 'Conta do mês atual em aberto acompanha a conta fixa.');
        }
        $service->saveBill($this->admin, $rent['id'], ['name' => 'Aluguel do escritório', 'category' => 'casa', 'amount' => '3.300,00', 'due_day' => 5, 'payment_method' => 'pix', 'starts_on' => '2026-10', 'status' => 'paused']);
        $open = $this->pdo->prepare("SELECT COUNT(*) FROM company_entries WHERE bill_id = ? AND status = 'open' AND competence >= ?");
        $open->execute([$rent['id'], date('Y-m')]);
        self::assertSame(0, (int)$open->fetchColumn(), 'Pausada: nenhuma em aberto do mês atual em diante.');

        $audits = (int)$this->pdo->query("SELECT COUNT(*) FROM system_audit_logs WHERE entity IN ('company_entries','company_bills')")->fetchColumn();
        self::assertSame(9, $audits, '4 gravações das contas fixas e 5 dos lançamentos (alterar, pagar 2, desfazer e cancelar); o pagamento recusado não grava.');
        self::assertSame($power['id'], $service->bill($power['id'])['id']);
    }

    public function testManualEntry(): void
    {
        $service = new CompanyFinance($this->pdo);
        $entry = $service->create($this->admin, ['direction' => 'in', 'category' => 'receita', 'description' => 'Assessoria em assembleia', 'amount' => '800,00', 'due_date' => '2026-11-20', 'paid' => true, 'paid_on' => '2026-11-03']);
        self::assertSame(['2026-11', 'paid', '2026-11-03', 'manual'], [$entry['competence'], $entry['status'], $entry['paid_on'], $entry['origin']]);
        $moved = $service->create($this->admin, ['direction' => 'out', 'category' => 'servicos', 'description' => 'Hospedagem do site', 'amount' => '99,90', 'due_date' => '2026-11-28']);
        $moved = $service->update($this->admin, $moved['id'], ['due_date' => '2026-12-02']);
        self::assertSame('2026-12', $moved['competence'], 'Mudar o vencimento muda o mês.');
        try {
            $service->cancel($this->admin, $entry['id'], 'Errado');
            self::fail('Cancelou um recebido.');
        } catch (DomainException) {
            self::addToAssertionCount(1);
        }
        try {
            $service->pay($this->admin, $moved['id'], ['paid_on' => '2099-01-01']);
            self::fail('Pagou no futuro.');
        } catch (RegistryValidationException $exception) {
            self::assertArrayHasKey('paid_on', $exception->errors);
        }
    }

    public function testExpenseThatRepeatsEveryMonthAndChangesOnlyOneMonth(): void
    {
        // ADR 0709: "+ Saída" com Repetir todo mês vira conta fixa; mudar um mês vale só para ele.
        $service = new CompanyFinance($this->pdo);
        $now = date('Y-m');
        $next = CompanyFinance::nextMonth($now);
        $salary = $service->create($this->admin, ['direction' => 'out', 'category' => 'equipe', 'description' => 'Salário da recepcionista',
            'amount' => '2.100,00', 'due_date' => $now . '-05', 'payment_method' => 'pix', 'repeat' => '1']);
        self::assertSame(['bill', 210000, $now . '-05', 'open'], [$salary['origin'], $salary['amount_cents'], $salary['due_date'], $salary['status']]);
        $bill = $service->bill((int)$salary['bill_id']);
        self::assertSame(['Salário da recepcionista', 'equipe', 210000, false, 5, 'pix', $now], [$bill['name'], $bill['category'], $bill['amount_cents'], $bill['variable_amount'], $bill['due_day'], $bill['payment_method'], $bill['starts_on']]);

        $power = $service->create($this->admin, ['direction' => 'out', 'category' => 'casa', 'description' => 'Energia (Cemig)', 'amount' => '412,37',
            'due_date' => $now . '-12', 'repeat' => '1', 'variable_amount' => '1', 'paid' => '1', 'paid_on' => $now . '-01']);
        self::assertSame(['paid', 41237, 'boleto'], [$power['status'], $power['amount_cents'], $power['payment_method']], 'sem forma de pagamento, boleto');
        self::assertTrue($service->bill((int)$power['bill_id'])['variable_amount']);

        $service->prepare($next);
        $nextRows = array_column($service->entries($next), null, 'description');
        self::assertSame(210000, $nextRows['Salário da recepcionista']['amount_cents'], 'mês seguinte nasce da conta fixa');
        self::assertNull($nextRows['Energia (Cemig)']['amount_cents'], 'conta que varia fica a confirmar');
        self::assertCount(2, array_filter($service->entries($now), static fn (array $e): bool => $e['origin'] === 'bill'), 'sem duplicar o mês do cadastro');

        // Imposto maior só num mês: muda aquele lançamento; depois, mudar a conta fixa não o desfaz.
        $only = $service->update($this->admin, $nextRows['Salário da recepcionista']['id'], ['amount' => '2.350,00']);
        self::assertTrue($only['adjusted']);
        $service->saveBill($this->admin, (int)$salary['bill_id'], ['name' => 'Salário da recepcionista', 'category' => 'equipe', 'amount' => '2.200,00',
            'due_day' => 5, 'payment_method' => 'pix', 'starts_on' => $now]);
        self::assertSame(235000, $service->entry($only['id'])['amount_cents'], 'mudado só naquele mês continua');
        self::assertSame(220000, $service->entry($salary['id'])['amount_cents'], 'o outro mês em aberto acompanha a conta fixa');

        // Entrada não repete (conta fixa é só de saída).
        $income = $service->create($this->admin, ['direction' => 'in', 'category' => 'receita', 'description' => 'Assessoria avulsa', 'amount' => '800,00',
            'due_date' => $now . '-20', 'repeat' => '1']);
        self::assertSame('manual', $income['origin']);
    }

    public function testOnlyWhoReachesEveryCondominiumOpensMinhaEmpresa(): void
    {
        // ADR 0709: o Gerente ficou de fora (Djalma, 29/11: "tira o gerente"). Mesmo com as permissões, quem só tem
        // os condomínios ligados não entra; o Administrador global (acesso a todos) entra.
        $permissions = ['erp.access', CompanyFinanceScreens::PERMISSION, CompanyFinanceScreens::MANAGE];
        $manager = $this->userWithRole('manager', $permissions);
        self::assertFalse(CompanyFinanceScreens::allowed($manager, 'view'), 'Gerente com os condomínios dele não entra');
        $admin = $this->userWithRole('super_admin', [...$permissions, CondominiumScope::ALL_PERMISSION]);
        self::assertTrue(CompanyFinanceScreens::allowed($admin, 'manage'));
        $viewer = $this->userWithRole('viewer', ['erp.access', CompanyFinanceScreens::PERMISSION, CondominiumScope::ALL_PERMISSION]);
        self::assertTrue(CompanyFinanceScreens::allowed($viewer, 'view'));
        self::assertFalse(CompanyFinanceScreens::allowed($viewer, 'manage'), 'ver não é gravar');
    }

    private function roleExists(string $slug): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM access_roles WHERE slug = ?');
        $stmt->execute([$slug]);
        return (bool)$stmt->fetchColumn();
    }

    /** @param list<string> $permissions */
    private function userWithRole(string $slug, array $permissions): User
    {
        if (!$this->roleExists($slug)) {
            $this->pdo->prepare('INSERT INTO access_roles (name, slug, level) VALUES (?, ?, 50)')->execute([$slug, $slug]);
        }
        $id = $this->createUser(['level' => 2]);
        $this->pdo->prepare('INSERT INTO access_user_roles (user_id, role_id) SELECT ?, id FROM access_roles WHERE slug = ?')->execute([$id, $slug]);
        foreach ($permissions as $permission) {
            $this->pdo->prepare("INSERT IGNORE INTO access_permissions (name, slug, group_name) VALUES (?, ?, 'ERP')")->execute([$permission, $permission]);
            $this->pdo->prepare('INSERT IGNORE INTO access_role_permissions (role_id, permission_id) SELECT r.id, p.id FROM access_roles r JOIN access_permissions p ON p.slug = ? WHERE r.slug = ?')->execute([$permission, $slug]);
        }
        (new CondominiumScope($this->pdo))->grant($id, $this->condominium);
        Access::clear();
        return (new User())->findById($id);
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\ChargeDispatches;
use Source\Services\Erp\Registry\RegistryNotFound;

/**
 * Envio dos boletos pelo Connect Talk (ADR 0801) no MariaDB: criação, ritmo, e-mail na fila, situação do WhatsApp,
 * reenvio, tempo esgotado, SAIR, cancelamento e escopo de condomínios.
 */
final class ChargeDispatchesIntegrationTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private int $unitA;
    private int $unitB;
    private int $owner;
    private User $staff;
    private User $agent;
    private User $betaAgent;
    private int $chart;
    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Residencial Pampulha', 'Edifício Savassi'] as $name) {
            $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute([$name, 'active']);
        }
        $this->beta = (int)$this->pdo->lastInsertId();
        $this->alpha = $this->beta - 1;
        $unit = $this->pdo->prepare("INSERT INTO erp_units (condominium_id, block, number, type) VALUES (?, 'A', ?, 'apartamento')");
        $unit->execute([$this->alpha, '101']);
        $this->unitA = (int)$this->pdo->lastInsertId();
        $unit->execute([$this->alpha, '102']);
        $this->unitB = (int)$this->pdo->lastInsertId();
        $resident = $this->pdo->prepare("INSERT INTO erp_residents (condominium_id, unit_id, unit_label, relationship, name, email, phone, phone_whatsapp, billing_by_email, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
        $resident->execute([$this->alpha, $this->unitA, 'A - 101', 'owner', 'Maria Proprietária', 'maria@exemplo.test', '31999991111', 1, 1]);
        $this->owner = (int)$this->pdo->lastInsertId();
        $resident->execute([$this->alpha, $this->unitB, 'A - 102', 'owner', 'José Sem Contato', null, null, 0, 0]);
        $this->pdo->prepare("INSERT INTO erp_chart_accounts (code, name, nature, kind) VALUES ('1.1.799', 'Taxa', 'receita', 'analitica')")->execute();
        $this->chart = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_bank_accounts (condominium_id, name, bank_code, branch, account_number) VALUES (?, 'Movimento', '077', '0001', '1234-5')")->execute([$this->alpha]);
        $this->bank = (int)$this->pdo->lastInsertId();

        $scope = new CondominiumScope($this->pdo);
        $id = $this->createUser(['level' => 5, 'first_name' => 'Financeiro', 'last_name' => 'Connect']);
        $scope->grant($id, $this->alpha);
        $this->staff = (new User())->findById($id);
        $id = $this->createUser(['level' => 5, 'first_name' => 'Connect Talk', 'last_name' => 'Integração']);
        $scope->grant($id, $this->alpha);
        $this->agent = (new User())->findById($id);
        $id = $this->createUser(['level' => 5, 'first_name' => 'Talk Beta', 'last_name' => 'Integração']);
        $scope->grant($id, $this->beta);
        $this->betaAgent = (new User())->findById($id);
    }

    private function charge(int $unit, string $status = 'registered', string $competence = '2026-12'): int
    {
        $this->pdo->prepare("INSERT INTO erp_entries (condominium_id, unit_id, nature, chart_account_id, description, amount_cents, competence, due_on)
            VALUES (?, ?, 'receita', ?, 'Taxa de condomínio', 65000, ?, '2027-01-10')")->execute([$this->alpha, $unit, $this->chart, $competence]);
        $entry = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_bank_charges (condominium_id, bank_account_id, entry_id, adapter, status, our_number, amount_cents, due_on, digitable_line, pix_copy_paste)
            VALUES (?, ?, ?, 'sandbox', ?, ?, 65000, '2027-01-10', '00190.00009 01234.567890', '000201PIX')")->execute([$this->alpha, $this->bank, $entry, $status, (string)$entry]);
        return (int)$this->pdo->lastInsertId();
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-08 ' . $time);
    }

    public function testFullFlowWithPaceEmailWhatsappAndRetry(): void
    {
        $this->charge($this->unitA);
        $this->charge($this->unitB);
        $this->charge($this->unitA, 'pending');            // não registrado: fica de fora
        $this->charge($this->unitA, 'registered', '2026-11'); // outra competência
        $service = new ChargeDispatches($this->pdo);

        $overview = $service->overview($this->staff, $this->alpha, '2026-12');
        self::assertSame(['charges' => 2, 'with_email' => 1, 'with_whatsapp' => 1, 'without_contact' => 1], $overview['eligible']);

        $dispatch = $service->create($this->staff, $this->alpha, '2026-12');
        self::assertSame('running', $dispatch['status']);
        self::assertCount(2, $dispatch['items']);
        try {
            $service->create($this->staff, $this->alpha, '2026-12');
            self::fail('Dois envios da mesma competência ao mesmo tempo.');
        } catch (DomainException) {
        }

        // Primeiro pedido: as duas unidades; só a A tem WhatsApp, as duas têm o e-mail gravado na fila.
        // Maria tem conta no app (ADR 0825): recebe o aviso "Boleto disponível" no sininho e no celular.
        $mariaUser = $this->createUser(['first_name' => 'Maria']);
        $this->pdo->prepare('UPDATE erp_residents SET user_id = ? WHERE id = ?')->execute([$mariaUser, $this->owner]);
        $first = $service->claim($this->agent, 2, $this->at('10:00:00'));
        self::assertSame(1, $first['meta']['claimed']);
        self::assertSame([[$mariaUser, 'ready', 'Boleto disponível']],
            $this->pdo->query('SELECT user_id, kind, title FROM resident_billing_notices')->fetchAll(\PDO::FETCH_NUM), 'Aviso no app só para quem tem conta.');
        self::assertSame('5531999991111', $first['data'][0]['whatsapp']['phone']);
        self::assertSame('Maria', $first['data'][0]['whatsapp']['name']);
        self::assertStringContainsString('000201PIX', $first['data'][0]['message']);
        self::assertSame(2, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_notification_outbox WHERE event_type = 'charge.ready' AND status = 'pending'")->fetchColumn(),
            'charge.ready é permitido ao morador: entra pendente, não cancelado.');

        // Ritmo: logo em seguida, nada; fora do horário, nada.
        self::assertSame([], $service->claim($this->agent, 2, $this->at('10:00:20'))['data']);
        self::assertSame(40, $service->claim($this->agent, 2, $this->at('10:00:20'))['meta']['retry_after']);

        $item = $first['data'][0]['item_id'];
        self::assertSame('sent', $service->report($this->agent, $item, ['status' => 'sent', 'provider_id' => 'wamid.1'])['whatsapp_status']);
        self::assertSame('read', $service->report($this->agent, $item, ['status' => 'read'])['whatsapp_status']);
        self::assertFalse($service->report($this->agent, $item, ['status' => 'delivered'])['changed']);
        $shown = $service->show($this->staff, $dispatch['id']);
        self::assertSame('finished', $shown['status'], 'Nada na fila nem esperando o Talk: concluído.');
        $byUnit = array_column($shown['items'], null, 'unit_id');
        self::assertSame('read', $byUnit[$this->unitA]['whatsapp_status']);
        self::assertSame('skipped', $byUnit[$this->unitB]['whatsapp_status']);

        // Escopo: token de outro condomínio não mexe no item.
        try {
            $service->report($this->betaAgent, $item, ['status' => 'failed']);
            self::fail('Item de outro condomínio.');
        } catch (RegistryNotFound) {
        }
        self::assertSame([], $service->claim($this->betaAgent, 2, $this->at('11:00:00'))['data']);

        // Reenvio: volta para a fila, o envio volta a "Enviando" e o e-mail sai de novo com chave nova.
        $again = $service->retry($this->staff, $item);
        self::assertSame('running', $again['status']);
        $second = $service->claim($this->agent, 2, $this->at('12:00:00'));
        self::assertSame(2, $second['data'][0]['attempt']);
        self::assertSame(3, (int)$this->pdo->query("SELECT COUNT(*) FROM erp_notification_outbox WHERE event_type = 'charge.ready'")->fetchColumn());

        // Sem resposta do Talk em 15 minutos: falha, nunca reenviado sozinho.
        $service->claim($this->agent, 2, $this->at('12:16:00'));
        $late = array_column($service->show($this->staff, $dispatch['id'])['items'], null, 'unit_id')[$this->unitA];
        self::assertSame('failed', $late['whatsapp_status']);
        self::assertStringContainsString('não confirmou', (string)$late['last_error']);
    }

    public function testNothingToSendPaidBeforeClaimCancelAndOptOut(): void
    {
        $service = new ChargeDispatches($this->pdo);
        try {
            $service->create($this->staff, $this->alpha, '2026-12');
            self::fail('Sem boleto não há envio.');
        } catch (InvalidArgumentException) {
        }
        try {
            $service->create($this->staff, $this->beta, '2026-12');
            self::fail('Condomínio fora do escopo.');
        } catch (RegistryNotFound) {
        }

        $paid = $this->charge($this->unitA);
        $this->charge($this->unitB);
        $dispatch = $service->create($this->staff, $this->alpha, '2026-12');
        $this->pdo->exec("UPDATE erp_bank_charges SET status = 'paid' WHERE id = {$paid}");
        self::assertSame([], $service->claim($this->agent, 1, $this->at('09:00:00'))['data'], 'Pago antes do envio: não vai.');
        $byCharge = array_column($service->show($this->staff, $dispatch['id'])['items'], null, 'bank_charge_id');
        self::assertSame('cancelled', $byCharge[$paid]['status']);

        $cancelled = $service->cancel($this->staff, $dispatch['id']);
        self::assertSame('cancelled', $cancelled['status']);
        self::assertSame(['cancelled', 'cancelled'], array_column($cancelled['items'], 'status'));

        // SAIR: o telefone deixa de receber cobrança pelo WhatsApp.
        self::assertSame(1, $service->optOut($this->agent, '5531999991111')['opted_out']);
        self::assertSame(1, (int)$this->pdo->query("SELECT whatsapp_opt_out FROM erp_residents WHERE id = {$this->owner}")->fetchColumn());
        self::assertSame(0, $service->optOut($this->betaAgent, '5531999991111')['opted_out'], 'Fora do escopo do token.');
        $this->charge($this->unitA, 'registered', '2027-01');
        self::assertSame(0, $service->overview($this->staff, $this->alpha, '2027-01')['eligible']['with_whatsapp']);
    }
}

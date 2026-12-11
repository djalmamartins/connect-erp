<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\BillingDispatches;
use Source\Services\Support\TicketError;
use Source\Services\Talk\TalkChargeLink;

/**
 * Envio dos boletos do mês pelo WhatsApp oficial (ADR 0805): agendar, cancelar, lista montada na hora em que o Talk
 * pega (só quem autorizou, responsável financeiro primeiro), resultado que só avança, reenvio só do que faltou e PDF.
 */
final class BillingDispatchesTest extends TestCase
{
    private int $alpha;
    private int $beta;
    private int $chart;
    private int $bank;
    private User $user;
    private User $outsider;
    /** @var array<string,int> */
    private array $units = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Alpha', 'Beta'] as $name) {
            $this->pdo->prepare('INSERT INTO condominiums (name, status) VALUES (?, ?)')->execute([$name, 'active']);
        }
        $this->beta = (int)$this->pdo->lastInsertId();
        $this->alpha = $this->beta - 1;
        foreach (['101', '102', '103', '104'] as $number) {
            $this->pdo->prepare("INSERT INTO erp_units (condominium_id, block, number, type) VALUES (?, 'A', ?, 'apartamento')")->execute([$this->alpha, $number]);
            $this->units[$number] = (int)$this->pdo->lastInsertId();
        }
        $this->pdo->prepare("INSERT INTO erp_chart_accounts (code, name, nature, kind) VALUES ('1.77', 'Taxa', 'receita', 'analitica')")->execute();
        $this->chart = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_bank_accounts (condominium_id, name, bank_code, branch, account_number) VALUES (?, 'Movimento', '077', '0001', '1234-5')")->execute([$this->alpha]);
        $this->bank = (int)$this->pdo->lastInsertId();

        $id = $this->createUser(['level' => 5, 'first_name' => 'Ana', 'last_name' => 'Financeiro']);
        (new CondominiumScope($this->pdo))->grant($id, $this->alpha);
        $this->user = (new User())->findById($id);
        $other = $this->createUser(['level' => 5, 'first_name' => 'Outro', 'last_name' => 'Escopo']);
        (new CondominiumScope($this->pdo))->grant($other, $this->beta);
        $this->outsider = (new User())->findById($other);
    }

    private function resident(string $unit, string $relationship, string $name, ?string $phone, bool $whatsapp, string $status = 'active'): int
    {
        $this->pdo->prepare('INSERT INTO erp_residents (condominium_id, unit_id, unit_label, relationship, name, phone, billing_by_whatsapp, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$this->alpha, $this->units[$unit], 'A - ' . $unit, $relationship, $name, $phone, $whatsapp ? 1 : 0, $status]);
        return (int)$this->pdo->lastInsertId();
    }

    private function charge(string $unit, string $competence = '2026-12', ?string $paidOn = null, string $status = 'registered'): int
    {
        $this->pdo->prepare("INSERT INTO erp_entries (condominium_id, unit_id, nature, chart_account_id, description, amount_cents, competence, due_on, paid_on)
            VALUES (?, ?, 'receita', ?, 'Taxa de condomínio', 65000, ?, '2026-12-10', ?)")->execute([$this->alpha, $this->units[$unit], $this->chart, $competence, $paidOn]);
        $entry = (int)$this->pdo->lastInsertId();
        $this->pdo->prepare("INSERT INTO erp_bank_charges (condominium_id, bank_account_id, entry_id, adapter, status, our_number, amount_cents, due_on, digitable_line, pix_copy_paste)
            VALUES (?, ?, ?, 'sandbox', ?, ?, 65000, '2026-12-10', '00190.00009 01234.567890', '000201PIX')")->execute([$this->alpha, $this->bank, $entry, $status, (string)$entry]);
        return (int)$this->pdo->lastInsertId();
    }

    private function error(callable $call): TicketError
    {
        try {
            $call();
        } catch (TicketError $error) {
            return $error;
        }
        self::fail('Devia recusar.');
    }

    public function testPureRules(): void
    {
        self::assertSame('2026-12-08 09:30:00', BillingDispatches::sendAt('2026-12-08T09:30'));
        self::assertSame('2026-12-08 09:30:00', BillingDispatches::sendAt('2026-12-08 09:30:45'));
        foreach (['', '2026-02-30T09:00', '08/12/2026 09:00', '2026-12-08T25:00', null, 42] as $bad) {
            self::assertNull(BillingDispatches::sendAt($bad));
        }
        self::assertSame('5531999998888', BillingDispatches::whatsappPhone('(31) 99999-8888'));
        self::assertSame('553133334444', BillingDispatches::whatsappPhone('31 3333-4444'));
        self::assertSame('5531999998888', BillingDispatches::whatsappPhone('+55 31 99999-8888'));
        self::assertNull(BillingDispatches::whatsappPhone('99999-8888'), 'Sem DDD não dá para mandar.');
        self::assertNull(BillingDispatches::whatsappPhone(null));
        self::assertSame('Maria', BillingDispatches::firstName('  MARIA  da Silva'));
        self::assertTrue(BillingDispatches::advances('queued', 'sent'));
        self::assertTrue(BillingDispatches::advances('sent', 'read'));
        self::assertTrue(BillingDispatches::advances('sent', 'failed'));
        self::assertFalse(BillingDispatches::advances('read', 'delivered'), 'Lido não volta para entregue.');
        self::assertFalse(BillingDispatches::advances('delivered', 'failed'));
        self::assertFalse(BillingDispatches::advances('queued', 'nope'));
    }

    public function testScheduleValidatesAndAllowsOneActivePerMonth(): void
    {
        $svc = new BillingDispatches($this->pdo);
        $now = '2026-12-07 08:00:00';
        self::assertSame('competence', $this->error(fn () => $svc->schedule($this->user, $this->alpha, '12/2026', '2026-12-08T09:00', $now))->field);
        self::assertSame('send_at', $this->error(fn () => $svc->schedule($this->user, $this->alpha, '2026-12', '2026-12-06T09:00', $now))->field, 'Hora que já passou.');
        self::assertSame('send_at', $this->error(fn () => $svc->schedule($this->user, $this->alpha, '2026-12', '2027-06-01T09:00', $now))->field, 'Mais de 90 dias.');
        self::assertSame(404, $this->error(fn () => $svc->schedule($this->outsider, $this->alpha, '2026-12', '2026-12-08T09:00', $now))->status(), 'Fora do escopo.');

        $made = $svc->schedule($this->user, $this->alpha, '2026-12', '2026-12-08T09:00', $now);
        self::assertSame(['scheduled', '2026-12', '2026-12-08 09:00:00', 'Ana Financeiro'], [$made['status'], $made['competence'], $made['send_at'], $made['created_by_name']]);
        self::assertStringContainsString('Já existe', $this->error(fn () => $svc->schedule($this->user, $this->alpha, '2026-12', '2026-12-09T09:00', $now))->getMessage());
        self::assertCount(1, $svc->list($this->user, $this->alpha));
        self::assertSame(404, $this->error(fn () => $svc->list($this->outsider, $this->alpha))->status());
        self::assertSame(404, $this->error(fn () => $svc->one($this->outsider, $made['id']))->status());

        self::assertSame('canceled', $svc->cancel($this->user, $made['id'])['status']);
        self::assertStringContainsString('já terminou', $this->error(fn () => $svc->cancel($this->user, $made['id']))->getMessage());
        self::assertSame('scheduled', $svc->schedule($this->user, $this->alpha, '2026-12', '2026-12-09T09:00', $now)['status'], 'Cancelado libera o mês.');
    }

    public function testClaimBuildsTheListWhenDueOnlyForConsentAndOpenCharges(): void
    {
        $svc = new BillingDispatches($this->pdo);
        $this->resident('101', 'owner', 'Pedro Dono', '31988887777', true);
        $financial = $this->resident('101', 'financial', 'Maria Financeira', '31999998888', true);
        $this->resident('102', 'owner', 'Sem Autorização', '31977776666', false);
        $this->resident('102', 'tenant', 'Inquilino Autorizou', '31966665555', true);   // inquilino não recebe cobrança
        $this->resident('103', 'owner', 'Fone Ruim', '99998888', true);
        $this->resident('104', 'owner', 'Inativo', '31955554444', true, 'inactive');
        $c101 = $this->charge('101');
        $c102 = $this->charge('102');
        $c103 = $this->charge('103');
        $c104 = $this->charge('104');
        $this->charge('101', '2026-12', '2026-12-05');           // já pago
        $this->charge('102', '2026-11');                         // outra competência
        $this->charge('103', '2026-12', null, 'pending');        // não registrado no banco

        $preview = $svc->preview($this->user, $this->alpha, '2026-12');
        self::assertSame([4, 1, 0, ['A - 102', 'A - 104'], ['A - 103']], [$preview['charges'], $preview['ready'], $preview['already_sent'], $preview['without_consent'], $preview['invalid_phone']]);

        // Dono da 102 tem conta no app (ADR 0825): mesmo sem WhatsApp, recebe o "Boleto disponível" quando a lista é montada.
        $appUser = $this->createUser(['first_name' => 'Dono']);
        $this->pdo->prepare("UPDATE erp_residents SET user_id = ? WHERE name = 'Sem Autorização'")->execute([$appUser]);
        $d = $svc->schedule($this->user, $this->alpha, '2026-12', '2026-12-08T09:00', '2026-12-07 08:00:00');
        self::assertSame([], $svc->claim($this->user, 9, '2026-12-08 08:59:00'), 'Antes da hora o Talk não pega nada.');
        self::assertSame('scheduled', $svc->one($this->user, $d['id'])['status']);

        $out = $svc->claim($this->user, 9, '2026-12-08 09:00:00');
        self::assertCount(1, $out);
        self::assertSame([$d['id'], 'Alpha', '2026-12'], [$out[0]['id'], $out[0]['condominium'], $out[0]['competence']]);
        self::assertCount(1, $out[0]['items'], 'Só a 101 vai: 102 e 104 sem autorização válida, 103 com telefone inválido.');
        self::assertSame([[$appUser, 'ready', 'charge.ready:' . $c102]],
            $this->pdo->query('SELECT user_id, kind, event_key FROM resident_billing_notices')->fetchAll(\PDO::FETCH_NUM));
        $item = $out[0]['items'][0];
        self::assertSame([$c101, $financial, 'Maria Financeira', 'Maria', '5531999998888', 'A - 101', 65000, '2026-12-10'],
            [$item['bank_charge_id'], $item['resident_id'], $item['name'], $item['first_name'], $item['phone'], $item['unit'], $item['amount_cents'], $item['due_on']]);
        $link = TalkChargeLink::parse((string)$item['link_token'], strtotime('2026-12-15'));
        self::assertNotNull($link, 'Link assinado vale depois do vencimento.');
        self::assertSame([$c101, $financial, 9], [$link['charge'], $link['resident'], $link['token']]);
        self::assertGreaterThanOrEqual(strtotime('2026-12-20'), $link['expires']);
        self::assertStringEndsWith('/boleto/' . $item['link_token'], (string)$item['download_url']);

        $detail = $svc->one($this->user, $d['id']);
        self::assertSame('sending', $detail['status']);
        self::assertSame(['items' => 4, 'queued' => 1, 'sent' => 0, 'delivered' => 0, 'read' => 0, 'failed' => 0, 'skipped' => 3], $detail['totals']);
        $reasons = array_column($detail['items'], 'reason', 'unit');
        self::assertSame(BillingDispatches::REASONS['no_consent'], $reasons['A - 102']);
        self::assertSame(BillingDispatches::REASONS['invalid_phone'], $reasons['A - 103']);
        self::assertStringNotContainsString('99999-8888', implode(' ', array_filter(array_column($detail['items'], 'phone'))), 'Telefone mascarado na tela.');
        self::assertSame([$c101, $c102, $c103, $c104], array_values(array_intersect([$c101, $c102, $c103, $c104], array_column($detail['items'], 'bank_charge_id'))));

        // Pegar de novo não refaz a lista: volta o mesmo envio com o que está na fila.
        $again = $svc->claim($this->user, 9, '2026-12-08 09:05:00');
        self::assertSame([$d['id']], array_column($again, 'id'));
        self::assertSame(4, (int)$this->pdo->query('SELECT COUNT(*) FROM erp_billing_dispatch_items WHERE dispatch_id = ' . $d['id'])->fetchColumn());
        self::assertSame(1, (int)$this->pdo->query('SELECT COUNT(*) FROM resident_billing_notices')->fetchColumn(), 'O aviso no app não repete.');
        self::assertSame([], $svc->claim($this->outsider, 9, '2026-12-08 09:05:00'), 'Token de outro escopo não vê.');
        self::assertStringContainsString('já começou', $this->error(fn () => $svc->cancel($this->user, $d['id']))->getMessage());
    }

    public function testResultsOnlyMoveForwardAndANewDispatchResendsOnlyWhatFailed(): void
    {
        $svc = new BillingDispatches($this->pdo);
        $this->resident('101', 'owner', 'Ana', '31999990001', true);
        $this->resident('102', 'owner', 'Bia', '31999990002', true);
        $this->resident('103', 'owner', 'Caio', '31999990003', true);
        $this->charge('101');
        $this->charge('102');
        $this->charge('103');
        $d = $svc->schedule($this->user, $this->alpha, '2026-12', '2026-12-08T09:00', '2026-12-07 08:00:00');
        $items = $svc->claim($this->user, 9, '2026-12-08 09:00:00')[0]['items'];
        [$a, $b, $c] = array_column($items, 'id');

        $r = $svc->results($this->user, $d['id'], [['id' => $a, 'status' => 'read'], ['id' => $b, 'status' => 'failed', 'reason' => 'Número sem WhatsApp']], false);
        self::assertSame([2, 'sending'], [$r['changed'], $r['status']]);
        $r = $svc->results($this->user, $d['id'], [['id' => $a, 'status' => 'delivered'], ['id' => 999999, 'status' => 'sent']], false);
        self::assertSame(0, $r['changed'], 'Lido não volta e item de outro envio é ignorado.');
        self::assertSame('items', $this->error(fn () => $svc->results($this->user, $d['id'], [['id' => $a, 'status' => 'queued']], false))->field, 'Talk não devolve "na fila".');
        self::assertSame(404, $this->error(fn () => $svc->results($this->outsider, $d['id'], [], true))->status());

        $r = $svc->results($this->user, $d['id'], [], true);
        self::assertSame('done', $r['status']);
        self::assertSame(['items' => 3, 'queued' => 0, 'sent' => 1, 'delivered' => 1, 'read' => 1, 'failed' => 1, 'skipped' => 1], $r['totals']);
        self::assertSame(BillingDispatches::REASONS['not_sent'], array_column($svc->one($this->user, $d['id'])['items'], 'reason', 'id')[$c]);
        self::assertSame('Número sem WhatsApp', array_column($svc->one($this->user, $d['id'])['items'], 'reason', 'id')[$b]);
        self::assertSame(1, $svc->results($this->user, $d['id'], [['id' => $c, 'status' => 'failed']], false)['changed'], 'Status atrasado da Meta ainda entra depois do fim.');

        // Novo agendamento do mesmo mês: só o que não saiu (b e c); a vai ficar de fora.
        self::assertSame(1, $svc->preview($this->user, $this->alpha, '2026-12')['already_sent']);
        $again = $svc->schedule($this->user, $this->alpha, '2026-12', '2026-12-09T09:00', '2026-12-08 10:00:00');
        $out = $svc->claim($this->user, 9, '2026-12-09 09:00:00');
        self::assertSame($again['id'], $out[0]['id']);
        self::assertSame(['A - 102', 'A - 103'], array_column($out[0]['items'], 'unit'));
    }

    public function testPdfOnlyForAQueuedItemOfASendingDispatchStillOpenAndConsented(): void
    {
        $svc = new BillingDispatches($this->pdo);
        $resident = $this->resident('101', 'owner', 'Ana', '31999990001', true);
        $this->resident('102', 'owner', 'Bia', '31999990002', true);
        $charge = $this->charge('101');
        $this->charge('102');
        $d = $svc->schedule($this->user, $this->alpha, '2026-12', '2026-12-08T09:00', '2026-12-07 08:00:00');
        [$first, $second] = $svc->claim($this->user, 9, '2026-12-08 09:00:00')[0]['items'];
        $calls = [];
        $fake = function (int $id, int $c, int $u) use (&$calls): string {
            $calls[] = [$id, $c, $u];
            return '%PDF-fake';
        };
        self::assertSame('%PDF-fake', $svc->pdf($this->user, $d['id'], $first['id'], $fake));
        self::assertSame([[$charge, $this->alpha, $this->units['101']]], $calls);
        self::assertSame(404, $this->error(fn () => $svc->pdf($this->outsider, $d['id'], $first['id'], $fake))->status(), 'Outro escopo.');
        self::assertSame(404, $this->error(fn () => $svc->pdf($this->user, $d['id'] + 99, $first['id'], $fake))->status());

        $this->pdo->exec('UPDATE erp_residents SET billing_by_whatsapp = 0 WHERE id = ' . $resident);
        self::assertSame(404, $this->error(fn () => $svc->pdf($this->user, $d['id'], $first['id'], $fake))->status(), 'Tirou a autorização: não sai.');
        $this->pdo->exec('UPDATE erp_entries e JOIN erp_bank_charges b ON b.entry_id = e.id SET e.paid_on = CURDATE() WHERE b.id = ' . (int)$second['bank_charge_id']);
        self::assertSame(404, $this->error(fn () => $svc->pdf($this->user, $d['id'], $second['id'], $fake))->status(), 'Pagou antes do envio: não sai.');
        $svc->results($this->user, $d['id'], [], true);
        $this->pdo->exec('UPDATE erp_residents SET billing_by_whatsapp = 1 WHERE id = ' . $resident);
        self::assertSame(404, $this->error(fn () => $svc->pdf($this->user, $d['id'], $first['id'], $fake))->status(), 'Envio concluído não serve mais PDF.');
        self::assertCount(1, $calls);
    }
}

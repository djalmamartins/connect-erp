<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Services\Erp\ChargeDispatches as D;
use Source\Services\Erp\ErpSettings;
use Source\Services\Erp\NotificationDispatcher;
use Source\Services\Talk\TalkTokens;

/** Envio dos boletos pelo Connect Talk (ADR 0801): ritmo, situação do WhatsApp, quem recebe, texto e ligações no código. */
final class ChargeDispatchesTest extends TestCase
{
    private function file(string $path): string
    {
        return (string)file_get_contents(dirname(__DIR__, 3) . '/' . $path);
    }

    public function testPaceStaysWithinLimits(): void
    {
        self::assertSame(['batch' => 2, 'every_seconds' => 60, 'from_hour' => 8, 'to_hour' => 20], D::pace([]));
        self::assertSame(['batch' => 10, 'every_seconds' => 30, 'from_hour' => 0, 'to_hour' => 24], D::pace(['batch' => 99, 'every_seconds' => 1, 'from_hour' => -3, 'to_hour' => 30]));
        self::assertSame(9, D::pace(['from_hour' => 8, 'to_hour' => 6])['to_hour'], 'Fim antes do começo vira uma hora depois do começo.');
    }

    public function testBudgetFollowsIntervalAndHours(): void
    {
        $pace = D::pace(['batch' => 2, 'every_seconds' => 60]);
        $at = static fn (string $t): DateTimeImmutable => new DateTimeImmutable('2026-12-08 ' . $t);
        self::assertSame([2, 60], D::budget($at('10:00:00'), null, $pace, 0), 'Primeiro pedido do dia leva o lote inteiro.');
        self::assertSame([1, 60], D::budget($at('10:00:00'), null, $pace, 1), 'O Talk pode pedir menos.');
        self::assertSame([2, 60], D::budget($at('10:00:00'), null, $pace, 50), 'Nunca mais que o lote.');
        self::assertSame([0, 45], D::budget($at('10:00:15'), $at('10:00:00'), $pace, 2), 'Antes do intervalo: nada e quanto falta.');
        self::assertSame([2, 60], D::budget($at('10:01:00'), $at('10:00:00'), $pace, 2));
        [$take, $wait] = D::budget($at('07:30:00'), null, $pace, 2);
        self::assertSame([0, 1800], [$take, $wait], 'Antes das 8h espera até as 8h.');
        [$take, $wait] = D::budget($at('20:00:00'), null, $pace, 2);
        self::assertSame([0, 12 * 3600], [$take, $wait], 'Às 20h para até as 8h do dia seguinte.');
    }

    public function testWhatsappStatusOnlyMovesForward(): void
    {
        self::assertSame('sent', D::nextWhatsapp('claimed', 'sent'));
        self::assertSame('read', D::nextWhatsapp('sent', 'read'));
        self::assertNull(D::nextWhatsapp('read', 'delivered'), 'Entregue atrasado não desfaz o lido.');
        self::assertNull(D::nextWhatsapp('sent', 'failed'), 'Falha depois de enviado não desfaz o envio.');
        self::assertSame('failed', D::nextWhatsapp('claimed', 'failed'));
        self::assertSame('sent', D::nextWhatsapp('failed', 'sent'), 'Falha por tempo esgotado e o Talk confirma depois: vale o envio.');
        self::assertNull(D::nextWhatsapp('claimed', 'queued'));
        self::assertNull(D::nextWhatsapp('skipped', 'sent'));
    }

    public function testPayerFollowsBillingResponsibleWhatsappAndOptOut(): void
    {
        $r = static fn (int $id, string $rel, ?string $phone, int $wa = 1, int $out = 0): array =>
            ['id' => $id, 'name' => "Pessoa {$id}", 'relationship' => $rel, 'phone' => $phone, 'phone_whatsapp' => $wa, 'whatsapp_opt_out' => $out];
        $people = [$r(1, 'owner', '(31) 99999-1111'), $r(2, 'tenant', '31 98888-2222'), $r(3, 'financial', '31977773333', 0)];
        self::assertSame(['resident_id' => 1, 'name' => 'Pessoa 1', 'phone' => '5531999991111'], D::payer('nao_definido', $people), 'Financeiro sem WhatsApp marcado: vai ao proprietário.');
        self::assertSame(2, D::payer('inquilino', $people)['resident_id'], 'Inquilino paga: vai ao inquilino.');
        self::assertNull(D::payer('proprietario', [$r(1, 'owner', '31999991111', 1, 1)]), 'Respondeu SAIR: não recebe.');
        self::assertNull(D::payer('proprietario', [$r(1, 'owner', '123')]), 'Telefone inválido.');
        self::assertNull(D::payer('proprietario', [$r(4, 'resident', '31999991111')]), 'Morador que não paga não recebe cobrança.');
    }

    public function testMessageHasValueDuePixAndOptOut(): void
    {
        $text = D::message(['name' => 'Maria Silva', 'condominium' => 'Edifício Serra do Curral', 'unit' => 'A - 101', 'competence' => '2026-12',
            'amount_cents' => 65050, 'due_on' => '2027-01-10', 'pix_copy_paste' => '000201PIX', 'digitable_line' => '00190.00009', 'portal_url' => 'https://app.exemplo/boletos/7']);
        foreach (['Olá, Maria!', 'Edifício Serra do Curral', 'unidade A - 101', 'de 12/2026', 'R$ 650,50', '10/01/2027', '000201PIX', '00190.00009', 'https://app.exemplo/boletos/7', 'responda SAIR'] as $needle) {
            self::assertStringContainsString($needle, $text);
        }
        $plain = D::message(['name' => '', 'condominium' => 'X', 'unit' => '1', 'competence' => '2026-12', 'amount_cents' => 100, 'due_on' => '2027-01-10', 'pix_copy_paste' => null, 'digitable_line' => null]);
        self::assertStringStartsWith('Olá! ', $plain);
        self::assertStringNotContainsString('Pix copia e cola', $plain);
    }

    public function testEmailStatusComesFromTheQueue(): void
    {
        self::assertSame('pending', D::emailStatus('pending', null, 0));
        self::assertSame('sent', D::emailStatus('queued', 'sent', 1));
        self::assertSame('skipped', D::emailStatus('queued', 'sent', 0));
        self::assertSame('cancelled', D::emailStatus('queued', 'cancelled', 0), 'Ninguém autorizou cobrança por e-mail.');
        self::assertSame('queued', D::emailStatus('queued', 'pending', 0));
    }

    public function testWiring(): void
    {
        self::assertArrayHasKey('dispatches.write', TalkTokens::SCOPES);
        self::assertNotContains('dispatches.write', TalkTokens::LEGACY_SCOPES, 'Token antigo não ganha o envio sozinho.');
        foreach (['batch', 'every_seconds', 'from_hour', 'to_hour'] as $key) {
            self::assertSame('global', ErpSettings::CATALOG['talk.dispatch_' . $key]['scope']);
        }
        self::assertSame('billing', NotificationDispatcher::NOTICES['charge.ready']['audience']);
        self::assertFileExists(dirname(__DIR__, 3) . '/container/send/default/v1/pages/charge-ready.php');
        $index = $this->file('index.php');
        $talk = ', null, \\Source\\Support\\Middleware\\TalkApiAuthenticated::class);';
        foreach (['post("/talk/charge-dispatches/claim", "Talk:dispatchClaim"', 'post("/talk/charge-dispatches/items/{id}/status", "Talk:dispatchStatus"',
            'get("/talk/charge-dispatches/items/{id}/pdf", "Talk:dispatchPdf"', 'post("/talk/charge-dispatches/opt-out", "Talk:dispatchOptOut"'] as $route) {
            self::assertStringContainsString('$route->' . $route . $talk, $index);
        }
        $api = ', null, \\Source\\Support\\Middleware\\ApiAuthenticated::class);';
        foreach (['get("/charge-dispatches", "ChargeDispatches:overview"', 'post("/charge-dispatches", "ChargeDispatches:store"', 'get("/charge-dispatches/{id}", "ChargeDispatches:show"',
            'post("/charge-dispatches/{id}/cancel", "ChargeDispatches:cancel"', 'post("/charge-dispatches/items/{id}/retry", "ChargeDispatches:retry"'] as $route) {
            self::assertStringContainsString('$route->' . $route . $api, $index);
        }
        self::assertSame(4, substr_count($this->file('source/Controllers/Api/V1/Talk.php'), "agent('dispatches.write')"));
        $openapi = $this->file('docs/api/openapi.yaml');
        foreach (['operationId: talkChargeDispatchClaim', 'operationId: startChargeDispatch', 'operationId: retryChargeDispatchItem', 'dispatches.write]'] as $needle) {
            self::assertStringContainsString($needle, $openapi);
        }
        $page = $this->file('container/erp/connect/v1/pages/finance/billing-preview.php');
        self::assertStringContainsString('data-erp-charge-dispatch', $page);
        self::assertStringContainsString("\$('[data-erp-charge-dispatch]')", $this->file('container/erp/connect/v1/assets/js/erp.js'));
    }
}

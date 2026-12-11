<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\LetterheadDocument;
use Source\Services\Erp\ServiceReceipts;

/** Recibo de prestação de serviço (ADR 0827): valor por extenso, validação do formulário e a folha impressa. */
final class ServiceReceiptsTest extends TestCase
{
    public function testAmountInWords(): void
    {
        $cases = [
            0 => 'zero real', 1 => 'um centavo', 100 => 'um real', 101 => 'um real e um centavo', 250 => 'dois reais e cinquenta centavos',
            10000 => 'cem reais', 10100 => 'cento e um reais', 15000 => 'cento e cinquenta reais', 65000 => 'seiscentos e cinquenta reais',
            100000 => 'mil reais', 110000 => 'mil e cem reais', 102000 => 'mil e vinte reais', 125000 => 'mil duzentos e cinquenta reais',
            1234567 => 'doze mil trezentos e quarenta e cinco reais e sessenta e sete centavos', 21500000 => 'duzentos e quinze mil reais',
            100000000 => 'um milhão de reais', 100050000 => 'um milhão e quinhentos reais', 120000000 => 'um milhão e duzentos mil reais',
            125000000 => 'um milhão duzentos e cinquenta mil reais', 200000000 => 'dois milhões de reais', 1400 => 'quatorze reais',
        ];
        foreach ($cases as $cents => $words) {
            self::assertSame($words, ServiceReceipts::amountInWords($cents), (string)$cents);
        }
        $this->expectException(InvalidArgumentException::class);
        ServiceReceipts::amountInWords(-1);
    }

    public function testValidateAcceptsCpfOrCnpjAndRefusesTheRest(): void
    {
        $ok = ['provider_name' => '  José   da Silva ', 'provider_document' => '529.982.247-25', 'service_description' => 'Poda das árvores do jardim',
            'paid_on' => '2026-12-10', 'payment_method' => 'pix', 'place' => 'Conselheiro Lafaiete'];
        $clean = ServiceReceipts::validate($ok, '2026-12-11');
        self::assertSame(['provider_name' => 'José da Silva', 'provider_document' => '52998224725', 'service_description' => 'Poda das árvores do jardim',
            'paid_on' => '2026-12-10', 'payment_method' => 'pix', 'place' => 'Conselheiro Lafaiete'], $clean);
        self::assertSame('11222333000181', ServiceReceipts::validate(['provider_document' => '11.222.333/0001-81'] + $ok, '2026-12-11')['provider_document']);

        $bad = [
            ['provider_name' => 'Zé'], ['provider_document' => '529.982.247-24'], ['provider_document' => '11.222.333/0001-80'], ['provider_document' => ''],
            ['service_description' => 'x'], ['paid_on' => '2026-12-12'], ['paid_on' => '10/12/2026'], ['paid_on' => '2026-02-30'],
            ['payment_method' => 'cartao'], ['place' => ''],
        ];
        foreach ($bad as $change) {
            try {
                ServiceReceipts::validate($change + $ok, '2026-12-11');
                self::fail('Aceitou ' . json_encode($change));
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testSheetHasTheReceiptTextSignatureAndVerificationCode(): void
    {
        $receipt = ['id' => 7, 'provider_name' => 'José da Silva <b>', 'provider_document' => '52998224725', 'service_description' => 'Troca da boia da caixa d\'água',
            'amount_cents' => 65000, 'paid_on' => '2026-12-10', 'payment_method' => 'pix', 'place' => 'Conselheiro Lafaiete',
            'payer_name' => 'Condomínio Residencial Belas Artes', 'payer_document' => '11222333000181', 'verification_code' => 'ABCDEFGHJKMNPQRS', 'status' => 'issued'];
        $sheet = ServiceReceipts::sheet($receipt, 'https://connectcondominios.com.br');
        self::assertSame('RECIBO DE PRESTAÇÃO DE SERVIÇO', $sheet['title']);
        self::assertSame('Condomínio Residencial Belas Artes', $sheet['condominium']);
        self::assertSame(['José da Silva <b> · CPF 529.982.247-25'], $sheet['signatures']);
        self::assertStringContainsString('R$ 650,00</strong> (seiscentos e cinquenta reais)', $sheet['body_html']);
        self::assertStringContainsString('CNPJ 11.222.333/0001-81', $sheet['body_html']);
        self::assertStringContainsString('Pagamento feito em 10/12/2026, por pix.', $sheet['body_html']);
        self::assertStringContainsString('Conselheiro Lafaiete, 10 de dezembro de 2026.', $sheet['body_html']);
        self::assertStringContainsString('José da Silva &lt;b&gt;', $sheet['body_html'], 'Nome escapado.');
        self::assertStringContainsString('ABCD-EFGH-JKMN-PQRS', $sheet['footnote']);
        self::assertStringContainsString('https://connectcondominios.com.br/verificar-certidao-debitos', $sheet['footnote']);

        $html = LetterheadDocument::html($sheet);
        self::assertStringContainsString('RECIBO DE PRESTAÇÃO DE SERVIÇO', $html);
        self::assertStringContainsString('class="signs"', $html, 'Linha de assinatura do prestador.');
        self::assertStringNotContainsString('<b>', str_replace(['<body>', '<b>Anexos'], '', $html), 'Nada de HTML vindo do nome.');

        $cancelled = ServiceReceipts::sheet(['status' => 'cancelled', 'provider_document' => '11222333000181', 'payer_document' => ''] + $receipt, null);
        self::assertSame('RECIBO DE PRESTAÇÃO DE SERVIÇO (CANCELADO)', $cancelled['title']);
        self::assertStringContainsString('CNPJ 11.222.333/0001-81', $cancelled['signatures'][0]);
        self::assertStringNotContainsString('confira em', $cancelled['footnote'], 'Sem endereço configurado, sai só o código.');
    }
}

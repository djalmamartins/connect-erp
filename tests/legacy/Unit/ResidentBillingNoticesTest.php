<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Resident\ResidentBillingNotices as Notices;
use Source\Services\Resident\ResidentPush;

/** Avisos do boleto no app do morador e push (ADR 0825): texto sem valor e quem recebe. */
final class ResidentBillingNoticesTest extends TestCase
{
    public function testTextsWithoutMoney(): void
    {
        $ready = Notices::describe('ready', '101', '2026-12-10');
        self::assertSame('Boleto disponível', $ready['title']);
        self::assertSame('O boleto do condomínio da unidade 101 já está no aplicativo, com vencimento em 10/12.', $ready['detail']);
        $today = Notices::describe('due_today', '101');
        self::assertSame(['Seu boleto vence hoje', 'warning'], [$today['title'], $today['tone']]);
        $late = Notices::describe('overdue', '101', '2026-12-10', 5);
        self::assertSame(['Boleto em atraso', 'danger'], [$late['title'], $late['tone']]);
        self::assertStringContainsString('5 dias de atraso', $late['detail']);
        self::assertStringContainsString('1 dia de atraso', Notices::describe('overdue', '101', '', 1)['detail']);
        foreach ([$ready, $today, $late] as $text) {
            self::assertStringNotContainsString('R$', $text['detail']);
        }
    }

    public function testRecipientsFollowWhoSeesTheBoletos(): void
    {
        $people = [
            ['user_id' => 1, 'relationship' => 'owner'],
            ['user_id' => 2, 'relationship' => 'tenant'],
            ['user_id' => 3, 'relationship' => 'resident'],
            ['user_id' => 4, 'relationship' => 'financial'],
            ['user_id' => null, 'relationship' => 'owner'],
            ['user_id' => 5, 'relationship' => 'owner', 'ends_on' => '2026-11-30'],
            ['user_id' => 1, 'relationship' => 'owner'],
        ];
        self::assertSame([1, 4], Notices::recipients('proprietario', $people, '2026-12-11'));
        self::assertSame([1, 2, 4], Notices::recipients('inquilino', $people, '2026-12-11'));
        self::assertSame([1, 4], Notices::recipients('nao_definido', $people, '2026-12-11'));
    }

    public function testPushOpensTheBoletos(): void
    {
        $message = ResidentPush::message('ExponentPushToken[xxxxxxxxxxxxxxxxxxxxxx]', ['path' => '/boletos/12', 'title' => 'Seu boleto vence hoje', 'detail' => 'x']);
        self::assertSame('/boletos/12', $message['data']['path']);
        self::assertSame('/chamados/5', ResidentPush::message('ExponentPushToken[xxxxxxxxxxxxxxxxxxxxxx]', ['ticket_id' => 5, 'title' => 'a', 'detail' => 'b'])['data']['path']);
    }
}

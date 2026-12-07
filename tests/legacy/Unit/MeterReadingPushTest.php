<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use Source\Services\Erp\MeterReadingPush;
use Source\Services\Team\TeamPush;

/** Aviso do dia da leitura no app Leituras (ADR 0793): dia 28, ou a sexta antes quando cai no fim de semana. */
final class MeterReadingPushTest extends TestCase
{
    public function testDay28OnAWeekdayStays(): void
    {
        self::assertSame('2026-12-28', MeterReadingPush::reminderDate(2026, 12)->format('Y-m-d')); // segunda
    }

    public function testSaturdayAndSundayMoveToFriday(): void
    {
        self::assertSame('2026-11-27', MeterReadingPush::reminderDate(2026, 11)->format('Y-m-d')); // 28 é sábado
        self::assertSame('2027-02-26', MeterReadingPush::reminderDate(2027, 2)->format('Y-m-d')); // 28 é domingo
        self::assertSame('Fri', MeterReadingPush::reminderDate(2027, 8)->format('D'));
    }

    public function testTextSaysTheMonthAndWhyItIsEarly(): void
    {
        [$title, $body] = MeterReadingPush::text(new DateTimeImmutable('2026-12-28'));
        self::assertSame('Hoje é dia de leitura', $title);
        self::assertStringContainsString('de dezembro', $body);
        [, $early] = MeterReadingPush::text(new DateTimeImmutable('2026-11-27'));
        self::assertStringContainsString('fim de semana', $early);
        self::assertStringContainsString('de novembro', $early);
    }

    public function testNothingIsSentOnOtherDaysOrBeforeEight(): void
    {
        $sent = 0;
        $push = new MeterReadingPush(new PDO('sqlite::memory:'), function () use (&$sent): void {
            $sent++;
        }, static fn (): array => [7]);
        self::assertSame(0, $push->run(new DateTimeImmutable('2026-12-27 09:00:00')));
        self::assertSame(0, $push->run(new DateTimeImmutable('2026-12-28 07:59:00')));
        self::assertSame(0, $push->run(new DateTimeImmutable('2026-11-28 09:00:00')), 'sábado: o aviso já saiu na sexta');
        self::assertSame(0, $sent);
    }

    public function testLeiturasIsATeamPushApp(): void
    {
        self::assertTrue(TeamPush::validApp('leituras'));
        self::assertLessThanOrEqual(10, strlen(MeterReadingPush::APP), 'team_push_devices.app é varchar(10)');
    }
}

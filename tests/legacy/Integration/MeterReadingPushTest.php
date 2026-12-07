<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use DateTimeImmutable;
use MovesOSTests\TestCase;
use Source\Services\Erp\MeterReadingPush;

/** Aviso do dia da leitura (ADR 0793) no MariaDB de teste: um por pessoa por mês, a partir das 8h. */
final class MeterReadingPushTest extends TestCase
{
    public function testSendsOncePerPersonPerMonth(): void
    {
        $a = $this->createUser(['level' => 5]);
        $b = $this->createUser(['level' => 5]);
        $sent = [];
        $push = new MeterReadingPush($this->pdo, function (int $userId, string $title, string $body, array $data) use (&$sent): void {
            $sent[] = [$userId, $title, $data['app']];
        }, static fn (): array => [$a, $b, $a]);

        self::assertSame(2, $push->run(new DateTimeImmutable('2026-12-28 08:00:00')));
        self::assertSame([[$a, 'Hoje é dia de leitura', 'leituras'], [$b, 'Hoje é dia de leitura', 'leituras']], $sent);
        self::assertSame(0, $push->run(new DateTimeImmutable('2026-12-28 08:01:00')), 'o cron do minuto seguinte não repete');
        self::assertSame(2, $push->run(new DateTimeImmutable('2026-11-27 10:00:00')), 'outro mês, outro aviso (sexta antes do sábado 28)');
    }
}

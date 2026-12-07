<?php

declare(strict_types=1);

namespace MovesOSTests\Unit;

use PHPUnit\Framework\TestCase;
use Source\Services\Team\IdempotentRequests;

/** Chave do cabeçalho Idempotency-Key dos apps da equipe sem internet (ADR 0791). */
final class IdempotentRequestsTest extends TestCase
{
    public function testKeyComesFromTheHeaderOnlyWhenValid(): void
    {
        self::assertSame('0f8b3c1e-2a4d-4e8f-9b1a-7c6d5e4f3a2b', IdempotentRequests::keyFrom(['HTTP_IDEMPOTENCY_KEY' => ' 0F8B3C1E-2A4D-4E8F-9B1A-7C6D5E4F3A2B ']));
        self::assertNull(IdempotentRequests::keyFrom([]));
        foreach (['', 'curta', str_repeat('a', 65), "abc'; DROP TABLE x;--", 'chave com espaço'] as $invalid) {
            self::assertNull(IdempotentRequests::keyFrom(['HTTP_IDEMPOTENCY_KEY' => $invalid]), $invalid);
        }
    }

    public function testWithoutKeyTheActionRunsEveryTimeWithoutTouchingTheDatabase(): void
    {
        $pdo = new \PDO('sqlite::memory:');
        $service = new IdempotentRequests($pdo);
        $count = 0;
        $action = static function () use (&$count): array {
            $count++;
            return [201, ['data' => ['id' => $count]]];
        };
        self::assertSame([201, ['data' => ['id' => 1]], false], $service->run(7, 'sac.tickets.store', null, $action));
        self::assertSame([201, ['data' => ['id' => 2]], false], $service->run(7, 'sac.tickets.store', null, $action));
    }
}

<?php

declare(strict_types=1);

namespace MovesOSTests\Integration;

use MovesOSTests\TestCase;
use Source\Services\Support\TicketError;
use Source\Services\Team\IdempotentRequests;

/** Envio repetido dos apps da equipe (ADR 0791): mesma chave = mesma resposta, sem rodar a ação de novo. */
final class IdempotentRequestsIntegrationTest extends TestCase
{
    /** Chave nova a cada teste: a suíte não limpa a tabela entre as execuções. */
    private static function key(): string
    {
        return 'test-' . bin2hex(random_bytes(12));
    }

    public function testSameKeyReplaysTheFirstSuccessAndDoesNotRunAgain(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $service = new IdempotentRequests($this->pdo);
        $runs = 0;
        $action = static function () use (&$runs): array {
            $runs++;
            return [201, ['data' => ['id' => 40 + $runs, 'nome' => 'Marília']]];
        };
        $key = self::key();

        self::assertSame([201, ['data' => ['id' => 41, 'nome' => 'Marília']], false], $service->run($user, 'sac.tickets.store', $key, $action));
        self::assertSame([201, ['data' => ['id' => 41, 'nome' => 'Marília']], true], $service->run($user, 'sac.tickets.store', $key, $action));
        self::assertSame(1, $runs);

        // Outra pessoa ou outra ação com a mesma chave é outro envio.
        self::assertSame(42, $service->run($other, 'sac.tickets.store', $key, $action)[1]['data']['id']);
        self::assertSame(43, $service->run($user, 'sac.tickets.answer.5', $key, $action)[1]['data']['id']);
        self::assertSame(3, $runs);
    }

    public function testErrorIsNotKeptSoTheCorrectedSendRuns(): void
    {
        $user = $this->createUser();
        $service = new IdempotentRequests($this->pdo);
        $key = self::key();
        try {
            $service->run($user, 'sac.tickets.store', $key, static fn (): array => throw new TicketError('requester_name', 'Informe o nome.'));
            self::fail('A exceção devia subir.');
        } catch (TicketError) {
        }
        self::assertSame([422, ['error' => 'x'], false], $service->run($user, 'sac.tickets.store', $key, static fn (): array => [422, ['error' => 'x']]));
        self::assertSame([201, ['data' => 1], false], $service->run($user, 'sac.tickets.store', $key, static fn (): array => [201, ['data' => 1]]));
    }

    public function testRunningReservationAnswersInProgressAndStaleOneIsReleased(): void
    {
        $user = $this->createUser();
        $service = new IdempotentRequests($this->pdo);
        $key = self::key();
        $this->pdo->prepare('INSERT INTO erp_app_idempotency (user_id, scope, idem_key) VALUES (?, ?, ?)')->execute([$user, 'sac.tickets.store', $key]);
        [$status, $body, $replay] = $service->run($user, 'sac.tickets.store', $key, static fn (): array => [201, ['data' => 1]]);
        self::assertSame(409, $status);
        self::assertSame('in_progress', $body['error']['code']);
        self::assertTrue($replay);

        $this->pdo->prepare('UPDATE erp_app_idempotency SET created_at = NOW() - INTERVAL 20 MINUTE WHERE idem_key = ?')->execute([$key]);
        self::assertSame([201, ['data' => 1], false], $service->run($user, 'sac.tickets.store', $key, static fn (): array => [201, ['data' => 1]]));
    }
}

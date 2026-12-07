<?php

declare(strict_types=1);

namespace Source\Services\Team;

use PDO;
use PDOException;
use Source\Core\Connect;

/**
 * Envio repetido dos apps da equipe sem internet (ADR 0789). O app guarda o envio no celular com uma chave única
 * (cabeçalho Idempotency-Key, um UUID) e, se o sinal cai no meio, manda de novo com a mesma chave. O ERP grava a
 * primeira resposta de sucesso e devolve a mesma resposta nas repetições, sem gravar de novo (sem chamado duplicado).
 *
 * - A chave vale por pessoa e por ação (`scope`, ex.: sac.tickets.store). Sem cabeçalho, a ação roda como sempre.
 * - Enquanto a primeira está rodando, a repetição recebe 409 `in_progress` e o app tenta de novo depois.
 *   Uma reserva sem resposta há mais de STALE_SECONDS (o servidor caiu no meio) é liberada para nova tentativa.
 * - Erro (validação, 404, exceção) não fica gravado: a pessoa corrige e manda de novo com a mesma chave.
 * - Guardado por KEEP_DAYS (a resposta pode ter nome e telefone de quem pediu; LGPD, registro linha 21) e apagado
 *   sozinho a cada gravação.
 */
final class IdempotentRequests
{
    public const HEADER = 'HTTP_IDEMPOTENCY_KEY';
    public const KEEP_DAYS = 14;
    public const STALE_SECONDS = 600;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /**
     * Atalho dos controladores: lê o cabeçalho da requisição e marca a repetição com Idempotent-Replayed: true.
     *
     * @param callable():array{0:int,1:array<string,mixed>} $action
     * @return array{0:int,1:array<string,mixed>}
     */
    public static function once(int $userId, string $scope, callable $action): array
    {
        $key = self::keyFrom($_SERVER);
        if ($key === null) {
            return $action();
        }
        [$status, $body, $replay] = (new self())->run($userId, $scope, $key, $action);
        if ($replay && !headers_sent()) {
            header('Idempotent-Replayed: true');
        }
        return [$status, $body];
    }

    /** Chave válida do cabeçalho (8 a 64 letras, números e hífen) ou null. Regra pura. */
    public static function keyFrom(array $server): ?string
    {
        $key = trim((string)($server[self::HEADER] ?? ''));
        return preg_match('/^[A-Za-z0-9-]{8,64}$/', $key) === 1 ? strtolower($key) : null;
    }

    /**
     * Roda a ação uma vez por chave. Devolve [status, corpo] e se é repetição.
     *
     * @param callable():array{0:int,1:array<string,mixed>} $action
     * @return array{0:int,1:array<string,mixed>,2:bool}
     */
    public function run(int $userId, string $scope, ?string $key, callable $action): array
    {
        if ($key === null) {
            [$status, $body] = $action();
            return [$status, $body, false];
        }
        $this->purge();
        if (!$this->reserve($userId, $scope, $key)) {
            $row = $this->find($userId, $scope, $key);
            if ($row !== null && $row['status'] !== null) {
                $body = json_decode((string)$row['response'], true);
                return [(int)$row['status'], is_array($body) ? $body : [], true];
            }
            if ($row !== null && (time() - strtotime((string)$row['created_at'])) < self::STALE_SECONDS) {
                return [409, ['error' => ['code' => 'in_progress', 'message' => 'Este envio ainda está sendo gravado. O app tenta de novo sozinho.']], true];
            }
            // Reserva velha sem resposta: libera e tenta de novo.
            $this->release($userId, $scope, $key);
            if (!$this->reserve($userId, $scope, $key)) {
                return [409, ['error' => ['code' => 'in_progress', 'message' => 'Este envio ainda está sendo gravado. O app tenta de novo sozinho.']], true];
            }
        }
        try {
            [$status, $body] = $action();
        } catch (\Throwable $error) {
            $this->release($userId, $scope, $key);
            throw $error;
        }
        if ($status >= 200 && $status < 300) {
            $stmt = $this->pdo->prepare('UPDATE erp_app_idempotency SET status = :status, response = :response WHERE user_id = :user AND scope = :scope AND idem_key = :idem');
            $stmt->execute(['status' => $status, 'response' => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 'user' => $userId, 'scope' => $scope, 'idem' => $key]);
        } else {
            $this->release($userId, $scope, $key);
        }
        return [$status, $body, false];
    }

    private function reserve(int $userId, string $scope, string $key): bool
    {
        try {
            $stmt = $this->pdo->prepare('INSERT INTO erp_app_idempotency (user_id, scope, idem_key) VALUES (:user, :scope, :idem)');
            $stmt->execute(['user' => $userId, 'scope' => $scope, 'idem' => $key]);
            return true;
        } catch (PDOException $error) {
            if (($error->errorInfo[1] ?? null) === 1062 || $error->getCode() === '23000') {
                return false;
            }
            throw $error;
        }
    }

    /** @return array{status:?int,response:?string,created_at:string}|null */
    private function find(int $userId, string $scope, string $key): ?array
    {
        $stmt = $this->pdo->prepare('SELECT status, response, created_at FROM erp_app_idempotency WHERE user_id = :user AND scope = :scope AND idem_key = :idem');
        $stmt->execute(['user' => $userId, 'scope' => $scope, 'idem' => $key]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return ['status' => $row['status'] === null ? null : (int)$row['status'], 'response' => $row['response'], 'created_at' => (string)$row['created_at']];
    }

    private function release(int $userId, string $scope, string $key): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM erp_app_idempotency WHERE user_id = :user AND scope = :scope AND idem_key = :idem');
        $stmt->execute(['user' => $userId, 'scope' => $scope, 'idem' => $key]);
    }

    private function purge(): void
    {
        $this->pdo->exec('DELETE FROM erp_app_idempotency WHERE created_at < (NOW() - INTERVAL ' . self::KEEP_DAYS . ' DAY) LIMIT 200');
    }
}

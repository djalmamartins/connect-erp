<?php

declare(strict_types=1);

namespace Source\Services;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Support\Audit;

/**
 * Conversa da equipe dentro de cada item do checklist de chegada (ADR 0694).
 *
 * Texto simples (até 2000 caracteres), guardado como veio e escapado na tela. Quem vê o checklist pode
 * conversar; ninguém edita a mensagem de outra pessoa. A conversa é interna: nunca vai para o morador.
 */
final class OnboardingComments
{
    public const MAX = 2000;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /** @return array<int, int> quantidade de mensagens por item */
    public function counts(int $condominiumId): array
    {
        $stmt = $this->pdo->prepare('SELECT item_id, COUNT(*) FROM condominium_onboarding_comments
            WHERE condominium_id = ? AND deleted_at IS NULL GROUP BY item_id');
        $stmt->execute([$condominiumId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
    }

    /** @return list<array{id:int, body:string, author:?string, author_id:?int, created_at:string}> mais antigas primeiro */
    public function list(int $condominiumId, int $itemId): array
    {
        $this->assertItem($condominiumId, $itemId);
        $stmt = $this->pdo->prepare("SELECT c.id, c.body, c.user_id, c.created_at, CONCAT_WS(' ', u.first_name, u.last_name) AS author
            FROM condominium_onboarding_comments c LEFT JOIN users u ON u.id = c.user_id
            WHERE c.condominium_id = ? AND c.item_id = ? AND c.deleted_at IS NULL ORDER BY c.created_at, c.id LIMIT 200");
        $stmt->execute([$condominiumId, $itemId]);
        return array_map(static fn(array $r): array => [
            'id' => (int)$r['id'], 'body' => (string)$r['body'], 'author' => trim((string)$r['author']) ?: null,
            'author_id' => $r['user_id'] !== null ? (int)$r['user_id'] : null, 'created_at' => (string)$r['created_at'],
        ], $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /**
     * @return array{id:int, body:string, author:?string, author_id:?int, created_at:string}
     * @throws OnboardingValidationError|OnboardingItemNotFound
     */
    public function add(User $user, int $condominiumId, int $itemId, string $body): array
    {
        $this->assertItem($condominiumId, $itemId);
        $body = trim(str_replace("\r\n", "\n", $body));
        if ($body === '' || mb_strlen($body) > self::MAX) {
            throw new OnboardingValidationError(['body' => 'Escreva a mensagem (até ' . self::MAX . ' caracteres).']);
        }
        $this->pdo->prepare('INSERT INTO condominium_onboarding_comments (condominium_id, item_id, user_id, body) VALUES (?, ?, ?, ?)')
            ->execute([$condominiumId, $itemId, (int)$user->id, $body]);
        $id = (int)$this->pdo->lastInsertId();
        Audit::record('create', 'condominium_onboarding_comments', $id, null, ['condominium_id' => $condominiumId, 'item_id' => $itemId, 'length' => mb_strlen($body)]);
        foreach ($this->list($condominiumId, $itemId) as $comment) {
            if ($comment['id'] === $id) {
                return $comment;
            }
        }
        throw new OnboardingItemNotFound($itemId);
    }

    private function assertItem(int $condominiumId, int $itemId): void
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM condominium_onboarding_items WHERE id = ? AND condominium_id = ?');
        $stmt->execute([$itemId, $condominiumId]);
        if (!$stmt->fetchColumn()) {
            throw new OnboardingItemNotFound($itemId);
        }
    }
}

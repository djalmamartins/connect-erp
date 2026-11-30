<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use PDO;
use Source\Core\Connect;
use Source\Support\Audit;

/**
 * Descadastro dos comunicados por e-mail (ADR 0736, LGPD): cada e-mail de comunicado leva no rodapé o link da pessoa,
 * /descadastrar/{id}.{assinatura}. A página pede um clique de confirmação (leitores de link de e-mail não descadastram
 * ninguém sozinhos) e marca erp_residents.notices_opt_out = 1, a mesma caixa "Não quer receber comunicados por e-mail"
 * do cadastro. Sem login e sem prazo: o link vale enquanto a pessoa existir. Boleto, atraso, prestação de contas,
 * convite e senha continuam (ADR 0601). Auditado.
 */
final class NoticeUnsubscribe
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /** Token assinado da pessoa (regra pura). */
    public static function token(int $residentId): string
    {
        return $residentId . '.' . substr(hash_hmac('sha256', 'notices-unsubscribe|' . $residentId, self::secret()), 0, 32);
    }

    /** Id da pessoa do token, ou null se a assinatura não bate (regra pura). */
    public static function residentOf(string $token): ?int
    {
        if (!preg_match('/^([1-9]\d{0,9})\.([a-f0-9]{32})$/', $token, $m)) {
            return null;
        }
        return hash_equals(self::token((int)$m[1]), $token) ? (int)$m[1] : null;
    }

    public static function url(int $residentId): string
    {
        return app_url('/descadastrar/' . self::token($residentId));
    }

    /** @return array{name:string, condominium:string, opted_out:bool}|null a pessoa do token (só o primeiro nome) */
    public function find(string $token): ?array
    {
        $id = self::residentOf($token);
        if ($id === null) {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT r.name, r.notices_opt_out, c.name AS condominium FROM erp_residents r JOIN condominiums c ON c.id = r.condominium_id
            WHERE r.id = ? AND r.deleted_at IS NULL');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        return ['name' => (string)(strtok((string)$row['name'], ' ') ?: ''), 'condominium' => (string)$row['condominium'], 'opted_out' => (int)$row['notices_opt_out'] === 1];
    }

    /** Marca a recusa. Devolve false se o token não vale. */
    public function optOut(string $token): bool
    {
        $id = self::residentOf($token);
        if ($id === null || $this->find($token) === null) {
            return false;
        }
        $stmt = $this->pdo->prepare('UPDATE erp_residents SET notices_opt_out = 1 WHERE id = ? AND notices_opt_out = 0');
        $stmt->execute([$id]);
        if ($stmt->rowCount() > 0) {
            Audit::record('update', 'erp_residents', $id, ['notices_opt_out' => 0], ['notices_opt_out' => 1, 'channel' => 'email_unsubscribe']);
        }
        return true;
    }

    private static function secret(): string
    {
        $key = (string)(getenv('CONNECT_2FA_KEY') ?: '');
        return hash('sha256', 'connect-notices|' . $key . '|' . (defined('CONF_DB_NAME') ? CONF_DB_NAME : '') . '|' . (defined('CONF_DB_PASS') ? CONF_DB_PASS : ''));
    }
}

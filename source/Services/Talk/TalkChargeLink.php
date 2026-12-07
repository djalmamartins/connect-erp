<?php

declare(strict_types=1);

namespace Source\Services\Talk;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Support\Access;

/**
 * Link do PDF da 2ª via que o Talk manda no WhatsApp (ADR 0757): abre o boleto sem login no app do morador.
 *
 *   /boleto/{boleto}.{morador}.{token}.{vence}.{assinatura}
 *
 * - Assinado com HMAC (mesmo segredo dos links de descadastro) e válido por TTL segundos (7 dias).
 * - Leva o id do token de integração do Talk que pediu: token revogado ou vencido derruba o link na hora.
 * - Na hora do download o ERP confere tudo de novo, como no GET /talk/charges: morador ativo, proprietário ou responsável
 *   financeiro, boleto ainda em aberto e na lista dele. Boleto pago ou fora da lista = 404.
 */
final class TalkChargeLink
{
    public const TTL = 7 * 86400;

    /** Token assinado (regra pura). */
    public static function token(int $chargeId, int $residentId, int $tokenId, int $expires): string
    {
        $base = $chargeId . '.' . $residentId . '.' . $tokenId . '.' . $expires;
        return $base . '.' . substr(hash_hmac('sha256', 'talk-boleto|' . $base, self::secret()), 0, 32);
    }

    /**
     * Partes do token, se a assinatura confere e ainda vale (regra pura).
     * @return array{charge:int, resident:int, token:int, expires:int}|null
     */
    public static function parse(string $token, ?int $now = null): ?array
    {
        if (!preg_match('/^([1-9]\d{0,9})\.([1-9]\d{0,9})\.([1-9]\d{0,9})\.(\d{10})\.([a-f0-9]{32})$/', $token, $m)) {
            return null;
        }
        if (!hash_equals(self::token((int)$m[1], (int)$m[2], (int)$m[3], (int)$m[4]), $token) || (int)$m[4] <= ($now ?? time())) {
            return null;
        }
        return ['charge' => (int)$m[1], 'resident' => (int)$m[2], 'token' => (int)$m[3], 'expires' => (int)$m[4]];
    }

    /** @param ?int $expires vencimento do link; padrão = agora + TTL (o envio do mês usa até depois do vencimento, ADR 0800) */
    public static function url(int $chargeId, int $residentId, int $tokenId, ?int $now = null, ?int $expires = null): string
    {
        $path = '/boleto/' . self::token($chargeId, $residentId, $tokenId, $expires ?? (($now ?? time()) + self::TTL));
        return function_exists('app_url') ? (string)app_url($path) : $path;
    }

    /**
     * PDF do link, ou null (link inválido, vencido, token do Talk revogado, boleto pago ou fora da lista).
     * @param null|callable(int):string $letter só para teste (carta de cobrança)
     */
    public function pdf(string $token, ?PDO $pdo = null, ?callable $download = null, ?callable $letter = null): ?string
    {
        $link = self::parse($token);
        if ($link === null) {
            return null;
        }
        $pdo ??= Connect::getInstance();
        $agent = self::agent($pdo, $link['token']);
        if ($agent === null) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT phone FROM erp_residents WHERE id = ? AND deleted_at IS NULL');
        $stmt->execute([$link['resident']]);
        $phone = (string)($stmt->fetchColumn() ?: '');
        try {
            return (new TalkCharges($pdo))->pdf($agent, $link['charge'], $link['resident'], $phone, null, $download, $letter);
        } catch (\Source\Services\Support\TicketError) {
            return null;
        }
    }

    /** Usuário do token do Talk, se o token ainda vale e tem charges.read (sem conferir IP: quem abre é o morador). */
    private static function agent(PDO $pdo, int $tokenId): ?User
    {
        $stmt = $pdo->prepare('SELECT user_id, scopes, expires_at, revoked_at, allowed_ips FROM erp_integration_tokens WHERE id = ? AND client = ?');
        $stmt->execute([$tokenId, TalkTokens::CLIENT]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !TalkTokens::usable(['allowed_ips' => ''] + $row, null)
            || !in_array('charges.read', explode(',', (string)$row['scopes']), true)) {
            return null;
        }
        $user = (new User())->findById((int)$row['user_id']);
        return $user && (string)$user->status === 'confirmed' && Access::can(TalkTokens::PERMISSION, $user) ? $user : null;
    }

    private static function secret(): string
    {
        $key = (string)(getenv('CONNECT_2FA_KEY') ?: '');
        return hash('sha256', 'connect-talk-boleto|' . $key . '|' . (defined('CONF_DB_NAME') ? CONF_DB_NAME : '') . '|' . (defined('CONF_DB_PASS') ? CONF_DB_PASS : ''));
    }
}

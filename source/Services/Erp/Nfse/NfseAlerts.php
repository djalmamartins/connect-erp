<?php

declare(strict_types=1);

namespace Source\Services\Erp\Nfse;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Support\Access;

/**
 * Alertas da nota fiscal do condomínio no sininho da equipe (ADR 0764), uma vez por dia pelo cron:
 *  - taxas perto de 80% da receita (abaixo de 85%) ou abaixo de 80% nos últimos 12 meses (pedido do Djalma, 05/12/2026:
 *    "quando atingimos este 80% o sistema deve alertar"); abaixo de 80% o condomínio pode passar a emitir nota das
 *    outras operações (LC 214/2025, art. 26, § 2º, II);
 *  - certificado A1 vencendo em 30 dias ou vencido, nos condomínios que emitem nota.
 * Vai para quem vê as notas (erp.nfse.view) e cuida daquele condomínio. O mesmo aviso não repete em 30 dias para a
 * mesma pessoa. Só sininho da equipe; nada vai para morador.
 */
final class NfseAlerts
{
    public const ROUTE = '/erp/condominios/nota-fiscal';
    public const BELOW_TITLE = 'Taxas abaixo de 80% da receita';
    public const NEAR_TITLE = 'Taxas perto de 80% da receita';
    public const CERT_TITLE = 'Certificado da nota fiscal vencendo';
    public const REPEAT_DAYS = 30;

    private PDO $pdo;
    private NfseProfiles $profiles;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->profiles = new NfseProfiles($this->pdo);
    }

    /** Texto do alerta dos 80% (regra pura). */
    public static function shareMessage(string $condominium, float $percent, string $level): string
    {
        $value = number_format($percent, 1, ',', '.') . '%';
        return $level === 'below'
            ? "{$condominium}: as taxas dos condôminos foram {$value} da receita nos últimos 12 meses, abaixo de 80%. Confira com o contador se o condomínio passa a emitir nota das outras receitas."
            : "{$condominium}: as taxas dos condôminos foram {$value} da receita nos últimos 12 meses, perto do limite de 80%. Acompanhe as outras receitas (aluguéis, antenas, propaganda).";
    }

    /** @return array{condominiums:int, below:int, near:int, certificates:int, notified:int} */
    public function run(?DateTimeImmutable $today = null): array
    {
        $today ??= new DateTimeImmutable('today');
        $result = ['condominiums' => 0, 'below' => 0, 'near' => 0, 'certificates' => 0, 'notified' => 0];
        $alerts = [];
        foreach ($this->pdo->query("SELECT id, name FROM condominiums WHERE status = 'active' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $condo) {
            $result['condominiums']++;
            $share = $this->profiles->revenueShare((int)$condo['id'], $today);
            if (in_array($share['level'], ['below', 'near'], true)) {
                $result[$share['level']]++;
                $alerts[] = ['condominium_id' => (int)$condo['id'], 'title' => $share['level'] === 'below' ? self::BELOW_TITLE : self::NEAR_TITLE,
                    'body' => self::shareMessage((string)$condo['name'], (float)$share['percent'], $share['level']), 'severity' => $share['level'] === 'below' ? 'error' : 'warning'];
            }
        }
        $certs = $this->pdo->prepare("SELECT c.condominium_id, c.expires_on, k.name FROM erp_nfse_certificates c JOIN condominiums k ON k.id = c.condominium_id
            JOIN erp_nfse_profiles p ON p.condominium_id = c.condominium_id
            WHERE k.status = 'active' AND p.situation <> 'not_required' AND c.expires_on <= :limit");
        $certs->execute(['limit' => $today->modify('+' . NfseCertificates::WARN_DAYS . ' days')->format('Y-m-d')]);
        foreach ($certs->fetchAll(PDO::FETCH_ASSOC) as $cert) {
            $result['certificates']++;
            $days = NfseCertificates::daysLeft((string)$cert['expires_on'], $today->format('Y-m-d'));
            $alerts[] = ['condominium_id' => (int)$cert['condominium_id'], 'title' => self::CERT_TITLE, 'severity' => $days < 0 ? 'error' : 'warning',
                'body' => $cert['name'] . ($days < 0 ? ': o certificado A1 venceu em ' : ': o certificado A1 vence em ') . date('d/m/Y', (int)strtotime((string)$cert['expires_on']))
                    . '. Sem ele as notas param. Renove com a certificadora e envie o novo em Condomínios › Nota fiscal.'];
        }
        if ($alerts === []) {
            return $result;
        }
        $category = (int)($this->pdo->query("SELECT id FROM notifications_categories WHERE uri = 'studio' ORDER BY id LIMIT 1")->fetchColumn() ?: 0);
        $scope = new CondominiumScope($this->pdo);
        $sent = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE users_id = :u AND title = :t AND body = :b AND created_at >= :since');
        $insert = $this->pdo->prepare("INSERT INTO notifications (users_id, category, image, title, body, severity, link, view, expires_at)
            VALUES (:u, :c, 'images/default.svg', :t, :b, :s, :l, 0, DATE_ADD(NOW(), INTERVAL 30 DAY))");
        $since = $today->modify('-' . self::REPEAT_DAYS . ' days')->format('Y-m-d 00:00:00');
        $ids = $this->pdo->query("SELECT id FROM users WHERE status <> 'trash' AND " . \Source\Support\TeamMembers::sql() . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) ?: [];
        foreach ($ids as $id) {
            $user = (new User())->findById((int)$id);
            if ($user === null || !Access::can('erp.access', $user) || !Access::can('erp.nfse.view', $user)) {
                continue;
            }
            foreach ($alerts as $alert) {
                if (!$scope->canAccess($user, $alert['condominium_id'])) {
                    continue;
                }
                // Sem o número na comparação: o percentual muda um pouco todo dia e não deve repetir o aviso.
                $body = mb_substr($alert['body'], 0, 500);
                $sent->execute(['u' => (int)$id, 't' => $alert['title'], 'b' => $body, 'since' => $since]);
                if ((int)$sent->fetchColumn() > 0 || $this->sameCondominiumRecently((int)$id, $alert, $since)) {
                    continue;
                }
                $insert->execute(['u' => (int)$id, 'c' => $category, 't' => $alert['title'], 'b' => $body, 's' => $alert['severity'], 'l' => url(self::ROUTE)]);
                $result['notified']++;
            }
        }
        return $result;
    }

    private function sameCondominiumRecently(int $userId, array $alert, string $since): bool
    {
        $name = strtok($alert['body'], ':');
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE users_id = :u AND title = :t AND body LIKE :b AND created_at >= :since');
        $stmt->execute(['u' => $userId, 't' => $alert['title'], 'b' => addcslashes((string)$name, '%_') . ':%', 'since' => $since]);
        return (int)$stmt->fetchColumn() > 0;
    }
}

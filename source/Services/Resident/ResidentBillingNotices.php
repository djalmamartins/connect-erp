<?php

declare(strict_types=1);

namespace Source\Services\Resident;

use PDO;
use Source\Core\Connect;
use Source\Services\Erp\ResidentPortalPermissions;

/**
 * Avisos do boleto no aplicativo do morador (ADR 0825, pedido do Djalma em 11/12/2026). Os mesmos momentos do e-mail:
 *  - boleto disponível: quando o "Enviar aos moradores" da Prévia da cobrança entrega o boleto (ChargeDispatches);
 *  - boleto que vence hoje e atraso com 5, 15, 30, 45 e 60 dias: o cron diário (ResidentChargeNotices).
 * Antes do vencimento não há lembrete: entre o "disponível" e o dia do vencimento o morador não recebe nada.
 *
 * - Cada aviso aparece no sininho do app (web e celular) e, se a pessoa tem o app no celular, sai como push
 *   (ResidentPush::dispatch). Não é e-mail: o e-mail segue a fila de avisos e a ADR 0601.
 * - Recebe quem tem conta no app e vê os boletos da unidade: proprietário e responsável financeiro sempre; inquilino
 *   só quando a unidade marca o inquilino como responsável pelo pagamento. Com Boletos desligado no portal do
 *   condomínio, ninguém recebe.
 * - O texto não leva valor nem linha digitável, porque aparece na tela bloqueada do celular.
 * - A chave do aviso é a mesma do e-mail: rodar de novo não repete.
 */
final class ResidentBillingNotices
{
    public const KINDS = ['ready', 'due_today', 'overdue'];
    public const FEED_DAYS = 30;
    public const FEED_LIMIT = 10;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /**
     * Texto do aviso (regra pura).
     *
     * @return array{title:string, detail:string, tone:string}
     */
    public static function describe(string $kind, string $unitLabel, string $dueOn = '', int $daysLate = 0): array
    {
        $unit = trim($unitLabel) !== '' ? ' da unidade ' . trim($unitLabel) : '';
        $due = $dueOn !== '' && strtotime($dueOn) !== false ? date('d/m', (int)strtotime($dueOn)) : '';
        return match ($kind) {
            'ready' => ['title' => 'Boleto disponível', 'tone' => 'info',
                'detail' => 'O boleto do condomínio' . $unit . ' já está no aplicativo' . ($due !== '' ? ", com vencimento em {$due}." : '.')],
            'due_today' => ['title' => 'Seu boleto vence hoje', 'tone' => 'warning',
                'detail' => 'O boleto do condomínio' . $unit . ' vence hoje. Abra o aplicativo para pagar.'],
            default => ['title' => 'Boleto em atraso', 'tone' => 'danger',
                'detail' => 'O boleto do condomínio' . $unit . ' está com ' . max(1, $daysLate) . ' dia' . ($daysLate === 1 ? '' : 's') . ' de atraso. Abra o aplicativo para pagar.'],
        };
    }

    /**
     * Quem recebe, entre as pessoas da unidade (regra pura): conta no app, vínculo em vigor e que vê os boletos.
     *
     * @param list<array{user_id:int|string|null, relationship:string, starts_on?:?string, ends_on?:?string}> $residents
     * @return list<int>
     */
    public static function recipients(string $billingResponsible, array $residents, string $today): array
    {
        $out = [];
        foreach ($residents as $r) {
            $user = (int)($r['user_id'] ?? 0);
            $relationship = (string)$r['relationship'];
            if ($user < 1 || !in_array($relationship, ResidentLinks::FINANCIAL_RELATIONSHIPS, true)
                || !ResidentLinks::activeOn($r['starts_on'] ?? null, $r['ends_on'] ?? null, $today)) {
                continue;
            }
            if ($relationship === 'tenant' && $billingResponsible !== 'inquilino') {
                continue;
            }
            $out[$user] = $user;
        }
        return array_values($out);
    }

    /**
     * Registra o aviso para quem recebe na unidade. Devolve quantos avisos novos entraram.
     *
     * @param array{due_on?:string, days_late?:int, entry_id?:int} $data
     */
    public function record(int $condominiumId, int $unitId, string $kind, string $eventKey, array $data = []): int
    {
        if (!in_array($kind, self::KINDS, true) || !ResidentPortalPermissions::enabled($this->pdo, $condominiumId, 'boletos')) {
            return 0;
        }
        $unit = $this->pdo->prepare('SELECT label, billing_responsible FROM erp_units WHERE id = :u AND condominium_id = :c');
        $unit->execute(['u' => $unitId, 'c' => $condominiumId]);
        $row = $unit->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return 0;
        }
        $people = $this->pdo->prepare("SELECT user_id, relationship, starts_on, ends_on FROM erp_residents
            WHERE unit_id = :u AND condominium_id = :c AND deleted_at IS NULL AND status = 'active' AND user_id IS NOT NULL");
        $people->execute(['u' => $unitId, 'c' => $condominiumId]);
        $users = self::recipients((string)($row['billing_responsible'] ?? ''), $people->fetchAll(PDO::FETCH_ASSOC), date('Y-m-d'));
        if ($users === []) {
            return 0;
        }
        $text = self::describe($kind, (string)$row['label'], (string)($data['due_on'] ?? ''), (int)($data['days_late'] ?? 0));
        $path = !empty($data['entry_id']) ? '/boletos/' . (int)$data['entry_id'] : '/boletos';
        $tokens = $this->pdo->prepare('SELECT COUNT(*) FROM resident_push_tokens WHERE user_id = ?');
        $insert = $this->pdo->prepare('INSERT IGNORE INTO resident_billing_notices (user_id, condominium_id, unit_id, kind, event_key, title, detail, path, tone, push_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $added = 0;
        foreach ($users as $user) {
            $tokens->execute([$user]);
            $insert->execute([$user, $condominiumId, $unitId, $kind, mb_substr($eventKey, 0, 120), mb_substr($text['title'], 0, 160),
                mb_substr($text['detail'], 0, 255), $path, $text['tone'], (int)$tokens->fetchColumn() > 0 ? 'pending' : 'none']);
            $added += $insert->rowCount();
        }
        return $added;
    }

    /**
     * Avisos do boleto no sininho, para o vínculo escolhido: últimos 30 dias. O atraso já aparece como "Conta vencida"
     * no sininho (ResidentFeed), então aqui só o "disponível" e o "vence hoje".
     *
     * @return list<array{kind:string, title:string, detail:string, at:string, path:string, tone:string}>
     */
    public function feed(int $userId, int $condominiumId, int $unitId, ?string $today = null): array
    {
        $since = (new \DateTimeImmutable($today ?? date('Y-m-d')))->modify('-' . self::FEED_DAYS . ' days')->format('Y-m-d 00:00:00');
        $stmt = $this->pdo->prepare("SELECT title, detail, path, tone, created_at FROM resident_billing_notices
            WHERE user_id = :u AND condominium_id = :c AND unit_id = :un AND kind IN ('ready', 'due_today') AND created_at >= :since
            ORDER BY created_at DESC, id DESC LIMIT " . self::FEED_LIMIT);
        $stmt->execute(['u' => $userId, 'c' => $condominiumId, 'un' => $unitId, 'since' => $since]);
        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $items[] = ['kind' => 'billing', 'title' => (string)$row['title'], 'detail' => (string)$row['detail'], 'at' => (string)$row['created_at'],
                'path' => (string)$row['path'], 'tone' => (string)$row['tone']];
        }
        return $items;
    }
}

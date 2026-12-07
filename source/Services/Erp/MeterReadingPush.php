<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Services\Team\TeamPush;

/**
 * Aviso do dia da leitura no app Leituras (ADR 0793), pelo mesmo cron de cada minuto do Meu Dia (tools/my-day-push.php).
 *
 * Todo mês, no dia 28 a partir das 8h, quem tem o app Leituras no celular recebe "Hoje é dia de leitura". Se o dia 28
 * cair no sábado ou no domingo, o aviso vem antes, na sexta (dia 27 ou 26). Regra do Djalma, 06/12/2026.
 *
 * Cada pessoa recebe um aviso por mês: o registro fica em my_day_push_log (kind 'leituras', ref AAAA-MM), gravado ANTES
 * do envio, como no Meu Dia. O envio é o push da equipe (TeamPush, ADR 0660), que só chama o Expo com
 * TEAM_PUSH_DELIVERY=expo. O texto não tem dado de morador nem valor.
 */
final class MeterReadingPush
{
    public const APP = 'leituras';
    public const KIND = 'leituras';
    public const DAY = 28;
    public const HOUR = 8;

    private const MONTHS = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

    private PDO $pdo;
    /** @var callable(int, string, string, array<string,mixed>): void */
    private $send;
    /** @var callable(): list<int> */
    private $recipients;

    /**
     * @param (callable(int, string, string, array<string,mixed>): void)|null $send userId, título, texto, dados
     * @param (callable(): list<int>)|null $recipients quem tem o app Leituras no celular
     */
    public function __construct(?PDO $pdo = null, ?callable $send = null, ?callable $recipients = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->send = $send ?? static function (int $userId, string $title, string $body, array $data): void {
            (new TeamPush())->send($userId, self::APP, $title, $body, $data);
        };
        $this->recipients = $recipients ?? static fn (): array => (new TeamPush())->usersWithDevices(self::APP);
    }

    /** Dia do aviso no mês: o dia 28, ou a sexta antes dele quando cai no fim de semana (regra pura). */
    public static function reminderDate(int $year, int $month): DateTimeImmutable
    {
        $date = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, self::DAY));
        $weekday = (int)$date->format('N'); // 6 = sábado, 7 = domingo
        return $weekday >= 6 ? $date->modify('-' . ($weekday - 5) . ' days') : $date;
    }

    /** @return array{0:string, 1:string} título e texto do aviso (regra pura) */
    public static function text(DateTimeImmutable $today): array
    {
        $month = self::MONTHS[(int)$today->format('n')];
        $body = (int)$today->format('j') === self::DAY
            ? "Leia os relógios de água e gás de {$month} e confira cada foto antes de enviar."
            : "O dia 28 cai no fim de semana, então as leituras de {$month} começam hoje. Confira cada foto antes de enviar.";
        return ['Hoje é dia de leitura', $body];
    }

    /** Envia o aviso do mês para quem ainda não recebeu. Devolve quantos saíram. */
    public function run(?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable();
        $today = $now->setTime(0, 0);
        $due = self::reminderDate((int)$today->format('Y'), (int)$today->format('n'));
        if ($today->format('Y-m-d') !== $due->format('Y-m-d') || (int)$now->format('G') < self::HOUR) {
            return 0;
        }
        $ref = $today->format('Y-m');
        [$title, $body] = self::text($today);
        $sent = 0;
        foreach (array_unique(array_map('intval', ($this->recipients)())) as $userId) {
            if ($userId <= 0 || !$this->claim($userId, $ref)) {
                continue;
            }
            ($this->send)($userId, $title, $body, ['app' => self::APP, 'kind' => 'reading_day', 'path' => '/']);
            $sent++;
        }
        return $sent;
    }

    /** Grava o aviso antes de enviar; false se a pessoa já recebeu o deste mês. */
    private function claim(int $userId, string $ref): bool
    {
        $stmt = $this->pdo->prepare('INSERT IGNORE INTO my_day_push_log (user_id, kind, ref) VALUES (?, ?, ?)');
        $stmt->execute([$userId, self::KIND, $ref]);
        return $stmt->rowCount() === 1;
    }
}

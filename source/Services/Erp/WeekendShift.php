<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Throwable;

/**
 * Fim de semana e feriado no Meu Dia (ADR 0766, pedido do Djalma em 06/12/2026).
 *
 * - Tarefa, compromisso, visita e manutenção que cairiam no sábado, no domingo ou num feriado são resolvidos no dia
 *   útil ANTERIOR (sábado e domingo → sexta). Quem está com a tarefa pode passar para o próximo dia útil (a segunda)
 *   com um toque. A tarefa "Todo dia" não ganha cópia: o sábado e o domingo simplesmente não entram.
 * - Conta a pagar com vencimento no sábado, no domingo ou num feriado aparece no dia útil SEGUINTE (regra bancária:
 *   segunda). A guia de imposto (forma de pagamento "guia") continua no dia útil anterior, como manda a lei (ADR 0706).
 * - Feriado: os nacionais, os dias sem expediente bancário (Carnaval, Sexta-feira Santa, Corpus Christi) e os do estado e
 *   da cidade do condomínio cadastrados no Livro-caixa (AccountabilityDeadline, LocalHolidays).
 * - A data original fica visível ("Era sáb 12/12"). Nada muda o vencimento gravado na conta.
 */
final class WeekendShift
{
    /** Quantos dias, no máximo, uma data anda (Carnaval: sábado a terça + quarta de cinzas ainda é útil). */
    public const MAX_DAYS = 7;

    private const WEEKDAYS = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

    private PDO $pdo;

    /** @var array<int, bool> */
    private static array $stored = [];
    /** @var array<int, list<string>> */
    private array $cache = [];

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /** Dia útil? (regra pura) @param list<string> $local feriados locais AAAA-MM-DD */
    public static function isBusinessDay(string $date, array $local = []): bool
    {
        return AccountabilityDeadline::isBusinessDay(new DateTimeImmutable($date), $local);
    }

    /** Dia em que a tarefa é resolvida: o próprio dia, se útil; senão, o dia útil anterior (regra pura). */
    public static function taskDay(string $date, array $local = []): string
    {
        return self::walk($date, '-1 day', $local);
    }

    /** Dia em que a conta é paga: o próprio dia, se útil; senão, o seguinte; guia de imposto, o anterior (regra pura). */
    public static function billDay(string $date, ?string $method, array $local = []): string
    {
        return self::walk($date, $method === 'guia' ? '-1 day' : '+1 day', $local);
    }

    /** Próximo dia útil DEPOIS de $date (a "segunda" de quem passa a tarefa para frente). Regra pura. */
    public static function nextBusinessDay(string $date, array $local = []): string
    {
        return self::walk((new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d'), '+1 day', $local);
    }

    /** "sáb 12/12" (regra pura). */
    public static function label(string $date): string
    {
        $day = new DateTimeImmutable($date);
        return self::WEEKDAYS[(int)$day->format('w')] . ' ' . $day->format('d/m');
    }

    /**
     * Campos de data ajustada para a linha do Meu Dia (regra pura): shifted_from (data original ou null) e shift_label.
     *
     * @return array{shifted_from: ?string, shift_label: ?string}
     */
    public static function marks(?string $original, string $shown): array
    {
        if ($original === null || $original === '' || $original === $shown) {
            return ['shifted_from' => null, 'shift_label' => null];
        }
        return ['shifted_from' => $original, 'shift_label' => 'Era ' . self::label($original)];
    }

    /** Feriados do estado e da cidade do condomínio (cache); sem condomínio ou sem cidade/UF: nenhum. @return list<string> */
    /**
     * A coluna studio_calendar_events.shifted_from já existe? (migration 20261206_1600). Enquanto a migration
     * não roda, o Meu Dia segue funcionando sem guardar o dia original, em vez de dar erro 500.
     */
    public static function stored(PDO $pdo): bool
    {
        $key = spl_object_id($pdo);
        if (!isset(self::$stored[$key])) {
            try {
                self::$stored[$key] = $pdo->query("SHOW COLUMNS FROM studio_calendar_events LIKE 'shifted_from'")->fetch() !== false;
            } catch (\Throwable) {
                self::$stored[$key] = false;
            }
        }
        return self::$stored[$key];
    }

    /** Esquece o que sabe da coluna (testes e depois de rodar migrations). */
    public static function forgetStored(): void
    {
        self::$stored = [];
    }

    public function local(?int $condominiumId): array
    {
        if ($condominiumId === null || $condominiumId <= 0) {
            return [];
        }
        if (!isset($this->cache[$condominiumId])) {
            $year = (int)date('Y');
            try {
                $this->cache[$condominiumId] = (new LocalHolidays($this->pdo))->datesForCondominium($condominiumId, $year - 1, $year, $year + 1);
            } catch (Throwable) {
                $this->cache[$condominiumId] = [];   // condomínio sem cidade/UF ou fora do cadastro: só os nacionais
            }
        }
        return $this->cache[$condominiumId];
    }

    private static function walk(string $date, string $step, array $local): string
    {
        $day = new DateTimeImmutable(substr($date, 0, 10));
        for ($i = 0; $i < self::MAX_DAYS && !AccountabilityDeadline::isBusinessDay($day, $local); $i++) {
            $day = $day->modify($step);
        }
        return $day->format('Y-m-d');
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;

/**
 * Regras puras das férias dos funcionários dos condomínios pela CLT (ADR 0809, pedido do Djalma em 09/12/2026: "tem que
 * entrar no Meu Dia e avisar quando estiver chegando o período de férias com 45 dias antes, para comunicar com 30 o
 * funcionário").
 *
 * - Período aquisitivo (art. 130): cada 12 meses desde a admissão. Dias de direito pelas faltas sem justificativa no
 *   período: até 5 = 30 dias; 6 a 14 = 24; 15 a 23 = 18; 24 a 32 = 12; mais de 32 = nenhum.
 * - Período concessivo (art. 134): os 12 meses seguintes ao aquisitivo. As férias têm que começar e terminar dentro dele;
 *   o que passar do fim é pago em dobro (art. 137). "Vencimento" = último dia do concessivo.
 * - Partes (art. 134 §1º): até 3, uma com pelo menos 14 dias corridos e as outras com pelo menos 5.
 * - Início (art. 134 §3º): não pode ser nos 2 dias antes de feriado ou do descanso semanal (domingo, aqui) — vira aviso,
 *   porque na escala 12×36 da portaria o descanso não é sempre no domingo.
 * - Abono pecuniário (art. 143): vender até 1/3 dos dias de direito.
 * - Aviso por escrito ao funcionário (art. 135): pelo menos 30 dias antes do início.
 * - Pagamento (art. 145): férias + 1/3 até 2 dias antes do início.
 * - Meu Dia: o alerta aparece 45 dias antes do início (ou do último dia possível para começar) e o prazo é o dia do aviso
 *   (30 dias antes), para dar tempo de comunicar.
 */
final class EmployeeVacationRules
{
    public const FULL_DAYS = 30;
    public const NOTICE_DAYS = 30;
    public const ALERT_DAYS = 45;
    public const PAY_DAYS_BEFORE = 2;
    public const PAY_ALERT_DAYS = 7;
    public const MAX_PARTS = 3;
    public const MIN_MAIN_PART = 14;
    public const MIN_PART = 5;
    public const MAX_ABSENCES = 366;

    /** Situação do período aquisitivo → rótulo e tom do selo. */
    public const SITUATIONS = [
        'acquiring' => ['Em aquisição', 'plain'],
        'to_schedule' => ['A marcar', 'info'],
        'due_soon' => ['Vence logo', 'warning'],
        'expired' => ['Vencidas (em dobro)', 'danger'],
        'scheduled' => ['Marcadas', 'info'],
        'taken' => ['Tiradas', 'success'],
        'none' => ['Sem direito (faltas)', 'plain'],
    ];

    /** Dias de férias pelas faltas sem justificativa no período aquisitivo (CLT art. 130). */
    public static function entitledDays(int $absences): int
    {
        return match (true) {
            $absences <= 5 => 30,
            $absences <= 14 => 24,
            $absences <= 23 => 18,
            $absences <= 32 => 12,
            default => 0,
        };
    }

    /** Até quantos dias dá para vender (abono pecuniário, 1/3, CLT art. 143). */
    public static function maxSoldDays(int $entitled): int
    {
        return intdiv(max(0, $entitled), 3);
    }

    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value ? $value : null;
    }

    private static function d(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }

    private static function shift(string $date, string $modify): string
    {
        return self::d($date)->modify($modify)->format('Y-m-d');
    }

    /**
     * Período aquisitivo número $n (0 = o primeiro) a partir da admissão.
     *
     * @return array{number:int, accrual_start:string, accrual_end:string, concessive_end:string}
     */
    public static function period(string $hiredOn, int $n): array
    {
        $start = self::d($hiredOn)->modify("+{$n} years");
        return [
            'number' => $n + 1,
            'accrual_start' => $start->format('Y-m-d'),
            'accrual_end' => $start->modify('+1 year -1 day')->format('Y-m-d'),
            'concessive_end' => $start->modify('+2 years -1 day')->format('Y-m-d'),
        ];
    }

    /**
     * Períodos aquisitivos que já começaram até $today (o último pode estar em aquisição), até o desligamento.
     *
     * @return list<array{number:int, accrual_start:string, accrual_end:string, concessive_end:string}>
     */
    public static function periods(string $hiredOn, string $today, ?string $terminatedOn = null): array
    {
        $out = [];
        $limit = $terminatedOn !== null && $terminatedOn < $today ? $terminatedOn : $today;
        for ($n = 0; $n < 80; $n++) {
            $p = self::period($hiredOn, $n);
            if ($p['accrual_start'] > $limit) {
                break;
            }
            $out[] = $p;
        }
        return $out;
    }

    /** O período aquisitivo que começa em $accrualStart existe para esta admissão? Devolve o período ou null. */
    public static function periodStarting(string $hiredOn, string $accrualStart): ?array
    {
        for ($n = 0; $n < 80; $n++) {
            $p = self::period($hiredOn, $n);
            if ($p['accrual_start'] === $accrualStart) {
                return $p;
            }
            if ($p['accrual_start'] > $accrualStart) {
                return null;
            }
        }
        return null;
    }

    public static function endDate(string $start, int $days): string
    {
        return self::shift($start, '+' . max(0, $days - 1) . ' days');
    }

    public static function noticeDeadline(string $start): string
    {
        return self::shift($start, '-' . self::NOTICE_DAYS . ' days');
    }

    public static function paymentDeadline(string $start): string
    {
        return self::shift($start, '-' . self::PAY_DAYS_BEFORE . ' days');
    }

    /** Último dia possível para começar os $remaining dias e terminar dentro do concessivo. */
    public static function latestStart(string $concessiveEnd, int $remaining): string
    {
        return self::shift($concessiveEnd, '-' . max(0, $remaining - 1) . ' days');
    }

    /**
     * Resumo de um período com as partes gravadas (ativas).
     *
     * @param array{accrual_start:string, accrual_end:string, concessive_end:string} $period
     * @param list<array{kind:string, days:int, sold_days:int, absences:int, starts_on:?string, ends_on:?string}> $parts
     * @return array<string, mixed>
     */
    public static function summarize(array $period, array $parts, string $today): array
    {
        $absences = $parts === [] ? 0 : max(array_map(static fn (array $p): int => (int)$p['absences'], $parts));
        $entitled = self::entitledDays($absences);
        $sold = array_sum(array_map(static fn (array $p): int => (int)$p['sold_days'], $parts));
        $used = array_sum(array_map(static fn (array $p): int => (int)$p['days'], $parts));
        $previous = array_filter($parts, static fn (array $p): bool => $p['kind'] === 'previous') !== [];
        $remaining = $previous ? 0 : max(0, $entitled - $sold - $used);
        $complete = $period['accrual_end'] < $today;
        $taken = $parts !== [] && $remaining === 0 && array_filter($parts, static fn (array $p): bool => $p['kind'] !== 'previous' && (string)$p['ends_on'] >= $today) === [];
        $latest = $remaining > 0 ? self::latestStart($period['concessive_end'], $remaining) : null;
        $situation = match (true) {
            $entitled === 0 && $complete => 'none',
            $taken => 'taken',
            $remaining === 0 => 'scheduled',
            !$complete => 'acquiring',
            $period['concessive_end'] < $today || ($latest !== null && $latest < $today) => 'expired',
            $latest !== null && self::shift($latest, '-' . self::ALERT_DAYS . ' days') <= $today => 'due_soon',
            default => 'to_schedule',
        };
        return $period + [
            'absences' => $absences,
            'entitled_days' => $entitled,
            'sold_days' => $sold,
            'scheduled_days' => $used,
            'remaining_days' => $remaining,
            'complete' => $complete,
            'previous' => $previous,
            'latest_start' => $latest,
            'situation' => $situation,
            'situation_label' => self::SITUATIONS[$situation][0],
            'situation_tone' => self::SITUATIONS[$situation][1],
            'parts' => count(array_filter($parts, static fn (array $p): bool => $p['kind'] !== 'previous')),
        ];
    }

    /**
     * Confere uma parte nova das férias contra o período (erros barram; nada é gravado).
     *
     * @param array{accrual_start:string, accrual_end:string, concessive_end:string} $period
     * @param list<array{kind:string, days:int, sold_days:int, absences:int, starts_on:?string, ends_on:?string}> $parts as ativas do período
     * @param array{starts_on:?string, days:int, sold_days:int, absences:int} $new
     * @return list<string> erros
     */
    public static function errors(array $period, array $parts, array $new, ?string $terminatedOn = null): array
    {
        $errors = [];
        $start = self::date($new['starts_on'] ?? null);
        $days = (int)$new['days'];
        $sold = (int)$new['sold_days'];
        $absences = (int)$new['absences'];
        if ($start === null) {
            return ['Informe o dia em que as férias começam.'];
        }
        if (array_filter($parts, static fn (array $p): bool => $p['kind'] === 'previous') !== []) {
            return ['Este período já foi lançado como tirado antes do sistema.'];
        }
        if ($start <= $period['accrual_end']) {
            $errors[] = 'O funcionário ainda não completou o período aquisitivo: ele termina em ' . self::br($period['accrual_end']) . '. As férias começam a partir de ' . self::br(self::shift($period['accrual_end'], '+1 day')) . '.';
        }
        if ($terminatedOn !== null && self::endDate($start, max(1, $days)) > $terminatedOn) {
            $errors[] = 'As férias passam da data de desligamento (' . self::br($terminatedOn) . ').';
        }
        if ($absences < 0 || $absences > self::MAX_ABSENCES) {
            $errors[] = 'Faltas sem justificativa inválidas.';
        }
        if ($parts !== [] && ($sold > 0 || $absences > 0)) {
            $errors[] = 'As faltas e a venda de dias (abono) entram só na primeira parte do período.';
        }
        $entitled = self::entitledDays($parts === [] ? $absences : max(array_map(static fn (array $p): int => (int)$p['absences'], $parts)));
        if ($entitled === 0) {
            return array_merge($errors, ['Com mais de 32 faltas sem justificativa no período aquisitivo, o funcionário perde o direito a estas férias (CLT art. 130).']);
        }
        if ($sold < 0 || $sold > self::maxSoldDays($entitled)) {
            $errors[] = 'Dá para vender no máximo ' . self::maxSoldDays($entitled) . ' dias (1/3 das férias, CLT art. 143).';
        }
        $remaining = $entitled - array_sum(array_map(static fn (array $p): int => (int)$p['sold_days'] + (int)$p['days'], $parts)) - $sold;
        if ($days < self::MIN_PART) {
            $errors[] = 'Cada parte das férias tem pelo menos ' . self::MIN_PART . ' dias corridos (CLT art. 134).';
        } elseif ($days > $remaining) {
            $errors[] = 'Sobram ' . max(0, $remaining) . ' dias neste período; esta parte tem ' . $days . '.';
        } else {
            $count = count($parts) + 1;
            $after = $remaining - $days;
            $lengths = array_merge(array_map(static fn (array $p): int => (int)$p['days'], $parts), [$days]);
            if ($count > self::MAX_PARTS || ($count === self::MAX_PARTS && $after > 0)) {
                $errors[] = 'As férias podem ser divididas em até 3 partes; esta tem que levar os ' . $remaining . ' dias que faltam.';
            } elseif ($after > 0 && $after < self::MIN_PART) {
                $errors[] = 'Sobrariam ' . $after . ' dias, menos que os ' . self::MIN_PART . ' de uma parte. Marque ' . $remaining . ' dias ou deixe pelo menos ' . self::MIN_PART . ' para depois.';
            } elseif (max($lengths) < self::MIN_MAIN_PART && ($after < self::MIN_MAIN_PART || $count >= self::MAX_PARTS)) {
                $errors[] = 'Uma das partes das férias precisa ter pelo menos ' . self::MIN_MAIN_PART . ' dias corridos (CLT art. 134).';
            }
        }
        foreach ($parts as $p) {
            if ($p['kind'] !== 'previous' && $p['starts_on'] !== null && $start <= (string)$p['ends_on'] && self::endDate($start, max(1, $days)) >= (string)$p['starts_on']) {
                $errors[] = 'Esta parte encavala com as férias de ' . self::br((string)$p['starts_on']) . ' a ' . self::br((string)$p['ends_on']) . '.';
            }
        }
        return $errors;
    }

    /**
     * Avisos que não barram: começo perto do descanso ou de feriado, passou do concessivo, menos de 30 dias para avisar.
     *
     * @param list<string> $holidays feriados (nacionais, do estado e da cidade) em AAAA-MM-DD
     * @return list<string>
     */
    public static function warnings(array $period, string $start, int $days, string $today, array $holidays = []): array
    {
        $out = [];
        $d = self::d($start);
        foreach ([1, 2] as $ahead) {
            $next = $d->modify("+{$ahead} days");
            if ($next->format('N') === '7' || in_array($next->format('Y-m-d'), $holidays, true)) {
                $out[] = 'Começa ' . ($ahead === 1 ? 'na véspera' : 'dois dias antes') . ' de ' . ($next->format('N') === '7' ? 'domingo' : 'feriado') . ' (' . self::br($next->format('Y-m-d')) . '): a CLT (art. 134 §3º) não deixa começar nos 2 dias antes do descanso semanal ou de feriado. Confira a escala do funcionário.';
                break;
            }
        }
        $end = self::endDate($start, $days);
        if ($end > $period['concessive_end']) {
            $out[] = 'Passa do fim do período concessivo (' . self::br($period['concessive_end']) . '): os dias depois disso são pagos em dobro (CLT art. 137).';
        }
        if ($start >= $today && self::noticeDeadline($start) < $today) {
            $out[] = 'Faltam menos de 30 dias para o início: a CLT (art. 135) pede o aviso por escrito com 30 dias de antecedência. Combine com o funcionário e registre o aviso.';
        }
        return $out;
    }

    /**
     * Rotinas do Meu Dia de um funcionário (regra pura, ADR 0809): avisar 45 dias antes do início (prazo 30 dias antes),
     * pagar até 2 dias antes e marcar as férias que estão para vencer. Devolve no formato bruto das rotinas.
     *
     * @param array{id:int, name:string, condominium_id:int, hired_on:string, terminated_on:?string} $employee
     * @param list<array<string, mixed>> $vacations todas as partes ativas do funcionário (id, accrual_start, kind, days, sold_days, absences, starts_on, ends_on, notice_on, paid_on)
     * @return list<array<string, mixed>>
     */
    public static function routines(array $employee, array $vacations, string $today): array
    {
        $raw = [];
        $name = (string)$employee['name'];
        $first = self::firstName($name);
        foreach ($vacations as $v) {
            if ($v['kind'] === 'previous' || $v['starts_on'] === null) {
                continue;
            }
            $start = (string)$v['starts_on'];
            $range = self::br($start) . ' a ' . self::br((string)$v['ends_on']) . ' (' . (int)$v['days'] . ' dias)';
            $raw[] = ['routine' => 'vacation_notice', 'period' => 'v' . (int)$v['id'],
                'starts_on' => self::shift($start, '-' . self::ALERT_DAYS . ' days'), 'due_on' => self::noticeDeadline($start),
                'title' => 'Avisar ' . $first . ' das férias', 'auto_done' => !empty($v['notice_on']),
                'detail' => $name . ': férias de ' . $range . '. Aviso por escrito até ' . self::br(self::noticeDeadline($start)) . ' (30 dias antes, CLT art. 135)'];
            $raw[] = ['routine' => 'vacation_payment', 'period' => 'p' . (int)$v['id'],
                'starts_on' => self::shift($start, '-' . self::PAY_ALERT_DAYS . ' days'), 'due_on' => self::paymentDeadline($start),
                'title' => 'Pagar as férias de ' . $first, 'auto_done' => !empty($v['paid_on']),
                'detail' => $name . ': férias de ' . $range . '. Férias + 1/3 até ' . self::br(self::paymentDeadline($start)) . ' (CLT art. 145)'];
        }
        $byPeriod = [];
        foreach ($vacations as $v) {
            $byPeriod[(string)$v['accrual_start']][] = $v;
        }
        foreach (self::periods((string)$employee['hired_on'], $today, $employee['terminated_on'] ?? null) as $p) {
            $s = self::summarize($p, $byPeriod[$p['accrual_start']] ?? [], $today);
            if ($s['remaining_days'] <= 0 || $s['latest_start'] === null || !$s['complete']) {
                continue;
            }
            $latest = (string)$s['latest_start'];
            $raw[] = ['routine' => 'vacation_due', 'period' => 'e' . (int)$employee['id'] . '-' . $s['number'],
                'starts_on' => self::shift($latest, '-' . self::ALERT_DAYS . ' days'), 'due_on' => self::noticeDeadline($latest),
                'title' => 'Marcar as férias de ' . $first,
                'detail' => $name . ': período aquisitivo de ' . self::br($p['accrual_start']) . ' a ' . self::br($p['accrual_end']) . ', ' . $s['remaining_days']
                    . ' dias a tirar. As férias têm que começar até ' . self::br($latest) . ' (vencem em ' . self::br($p['concessive_end']) . '), senão são pagas em dobro'];
        }
        foreach ($raw as $k => $r) {
            $raw[$k] += ['condominium_id' => (int)$employee['condominium_id'], 'count' => 1];
        }
        return $raw;
    }

    public static function firstName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        return $parts[0] ?? $name;
    }

    public static function br(string $date): string
    {
        return substr($date, 8, 2) . '/' . substr($date, 5, 2) . '/' . substr($date, 0, 4);
    }
}

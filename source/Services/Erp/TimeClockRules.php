<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use DateTimeZone;
use Source\Services\Inspections\Geo;

/**
 * Regras puras do ponto dos funcionários (ADR 0697). Sem banco: o TimeClock usa estas funções e os testes de unidade
 * conferem cada uma.
 *
 * - evaluate(): decide se a marcação entra. Recusa local falso (o celular avisa quando a posição é simulada), GPS sem
 *   posição ou impreciso demais e posição fora do raio do local mais perto. O QR code da portaria só substitui o GPS
 *   fraco perto do prédio (até QR_MAX_M), nunca de longe.
 * - mirror(): espelho do mês. As marcações valem em pares (entrada, saída) na ordem do relógio, mesmo quando a jornada
 *   passa da meia-noite (porteiro da noite). Uma entrada sem saída em até MAX_SHIFT_H horas fica "incompleta".
 * - chainHash(): cada marcação guarda o sha256 dela encadeado ao da anterior do mesmo empregador; mexer numa linha
 *   quebra a corrente (verify()).
 */
final class TimeClockRules
{
    public const TIMEZONE = 'America/Sao_Paulo';
    /** Precisão máxima aceita do GPS, em metros. Acima disso só com o QR da portaria. */
    public const MAX_ACCURACY_M = 100.0;
    /** Folga da precisão somada ao raio (nunca mais que isto). */
    public const MAX_TOLERANCE_M = 30.0;
    public const MIN_RADIUS_M = 30;
    /**
     * Raio do ponto: 30 m (decisão do Djalma, 07/12/2026, ADR 0794). Nos prédios vale sempre este raio; o raio de
     * condominium_geolocations é da vistoria e do app Leituras (150 m) e não alarga o ponto. O escritório começa nele.
     */
    public const DEFAULT_RADIUS_M = 30;
    public const MAX_RADIUS_M = 300;
    /** O QR da portaria só vale a até 300 m do local (GPS fraco dentro do prédio ou no subsolo). */
    public const QR_MAX_M = 300.0;
    /** Uma entrada sem saída depois de 16 horas fica sozinha (esqueceu de bater a saída). */
    public const MAX_SHIFT_H = 16;
    /** Marcação feita sem internet: aceita até 7 dias depois e nunca no futuro (2 minutos de folga do relógio). */
    public const OFFLINE_MAX_DAYS = 7;
    public const CLOCK_SKEW_S = 120;
    /** Dois toques seguidos no botão não viram duas marcações. */
    public const DOUBLE_TAP_S = 60;
    public const ACTIVATION_TTL_H = 24;
    public const ATTEMPTS_KEEP_DAYS = 90;
    public const REASONS = [
        'mocked' => 'O celular está usando uma localização falsa. Desligue o app de local falso e tente de novo.',
        'accuracy' => 'O GPS está fraco agora. Vá para perto de uma janela ou use o QR code da portaria.',
        'outside' => 'Você está fora do local de trabalho. O ponto só pode ser batido no prédio.',
        'no_place' => 'Seu local de trabalho ainda não tem o ponto no mapa. Peça ao gestor para cadastrar.',
        'qr_invalid' => 'Este QR code não é do seu local de trabalho ou foi trocado. Peça o novo ao gestor.',
    ];

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(self::TIMEZONE);
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', self::zone());
    }

    /** Raio do local, entre 30 e 300 m (vazio = 30 m). */
    public static function radius(mixed $radius): int
    {
        $value = (int)$radius;
        return max(self::MIN_RADIUS_M, min(self::MAX_RADIUS_M, $value > 0 ? $value : self::DEFAULT_RADIUS_M));
    }

    /**
     * Decide a marcação (regra pura).
     *
     * @param list<array{key:string, latitude:float, longitude:float, radius_m:int}> $places locais onde a pessoa pode bater
     * @param ?string $qrPlace chave do local do QR lido (null = sem QR; '' = QR que não é de nenhum local da pessoa)
     * @return array{ok:bool, reason:?string, place:?string, distance_m:?float, method:string}
     */
    public static function evaluate(?float $lat, ?float $lng, ?float $accuracy, bool $mocked, array $places, ?string $qrPlace = null): array
    {
        $result = static fn (bool $ok, ?string $reason, ?string $place = null, ?float $distance = null, string $method = 'gps'): array
            => ['ok' => $ok, 'reason' => $reason, 'place' => $place, 'distance_m' => $distance, 'method' => $method];
        if ($mocked) {
            return $result(false, 'mocked');
        }
        if ($places === []) {
            return $result(false, 'no_place');
        }
        if ($lat === null || $lng === null) {
            return $result(false, 'accuracy');
        }
        $nearest = null;
        foreach ($places as $place) {
            $distance = round(Geo::distance($lat, $lng, (float)$place['latitude'], (float)$place['longitude']), 1);
            if ($nearest === null || $distance < $nearest['distance']) {
                $nearest = ['key' => $place['key'], 'distance' => $distance, 'radius' => self::radius($place['radius_m'])];
            }
        }
        $byPlace = [];
        foreach ($places as $place) {
            $byPlace[$place['key']] = $place;
        }
        if ($qrPlace !== null) {
            if ($qrPlace === '' || !isset($byPlace[$qrPlace])) {
                return $result(false, 'qr_invalid', $nearest['key'], $nearest['distance']);
            }
            $place = $byPlace[$qrPlace];
            $distance = round(Geo::distance($lat, $lng, (float)$place['latitude'], (float)$place['longitude']), 1);
            return $distance <= self::QR_MAX_M ? $result(true, null, $qrPlace, $distance, 'qr') : $result(false, 'outside', $qrPlace, $distance);
        }
        $precise = $accuracy !== null && $accuracy <= self::MAX_ACCURACY_M;
        if (!$precise) {
            return $result(false, 'accuracy', $nearest['key'], $nearest['distance']);
        }
        $tolerance = min(self::MAX_TOLERANCE_M, $accuracy);
        if ($nearest['distance'] <= $nearest['radius'] + $tolerance) {
            return $result(true, null, $nearest['key'], $nearest['distance']);
        }
        return $result(false, 'outside', $nearest['key'], $nearest['distance']);
    }

    /**
     * Hora da marcação (regra pura). Com internet vale a hora do servidor; sem internet, a hora do celular, se não for
     * no futuro nem de mais de 7 dias atrás. Fora disso = null (recusada).
     */
    public static function punchTime(bool $offline, ?string $deviceTime, DateTimeImmutable $now): ?DateTimeImmutable
    {
        if (!$offline) {
            return $now;
        }
        if ($deviceTime === null || trim($deviceTime) === '') {
            return null;
        }
        try {
            $at = (new DateTimeImmutable($deviceTime))->setTimezone(self::zone());
        } catch (\Exception) {
            return null;
        }
        if ($at->getTimestamp() > $now->getTimestamp() + self::CLOCK_SKEW_S || $at->getTimestamp() < $now->getTimestamp() - self::OFFLINE_MAX_DAYS * 86400) {
            return null;
        }
        return $at;
    }

    /** Código de ativação: 6 números, sem zeros à esquerda perdidos. */
    public static function newActivationCode(): string
    {
        return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /** Código digitado (regra pura): só os números; precisa ter 6. */
    public static function activationCode(mixed $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string)$value) ?? '';
        return strlen($digits) === 6 ? $digits : null;
    }

    public static function cpf(mixed $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string)$value) ?? '';
        return strlen($digits) === 11 ? $digits : null;
    }

    /** CPF no comprovante e na tela, com o meio aparente: ***.456.789-** */
    public static function maskCpf(?string $cpf): string
    {
        $digits = self::cpf($cpf);
        return $digits === null ? '—' : '***.' . substr($digits, 3, 3) . '.' . substr($digits, 6, 3) . '-**';
    }

    /** Conteúdo do QR da portaria: 32 letras e números sem ambiguidade. */
    public static function newQrToken(): string
    {
        return substr(strtr(base64_encode(random_bytes(24)), '+/=', 'xyz'), 0, 32);
    }

    /** O QR lido pode vir como "connectponto:TOKEN" ou só o token. */
    public static function qrToken(mixed $value): ?string
    {
        $text = trim((string)$value);
        if (str_starts_with($text, 'connectponto:')) {
            $text = substr($text, strlen('connectponto:'));
        }
        return preg_match('/^[A-Za-z0-9]{32}$/', $text) === 1 ? $text : null;
    }

    /**
     * sha256 da marcação encadeado ao anterior do mesmo empregador (regra pura).
     *
     * @param array{employer_key:string, nsr:int, worker_document:?string, punched_at:string, received_at:string, place:string, latitude:?string, longitude:?string, method:string} $row
     */
    public static function chainHash(?string $previous, array $row): string
    {
        return hash('sha256', implode('|', [
            $previous ?? '', $row['employer_key'], (string)$row['nsr'], (string)($row['worker_document'] ?? ''),
            $row['punched_at'], $row['received_at'], $row['place'], (string)($row['latitude'] ?? ''), (string)($row['longitude'] ?? ''), $row['method'],
        ]));
    }

    /**
     * Confere a corrente de um empregador (regra pura). Devolve o NSR da primeira linha quebrada, ou null se está íntegra.
     *
     * @param list<array{employer_key:string, nsr:int, worker_document:?string, punched_at:string, received_at:string, place:string, latitude:?string, longitude:?string, method:string, prev_hash:?string, hash:string}> $rows em ordem de NSR
     */
    public static function verify(array $rows): ?int
    {
        $previous = null;
        $expected = 1;
        foreach ($rows as $row) {
            if ((int)$row['nsr'] !== $expected || $row['prev_hash'] !== $previous || !hash_equals(self::chainHash($previous, $row), $row['hash'])) {
                return (int)$row['nsr'];
            }
            $previous = $row['hash'];
            $expected++;
        }
        return null;
    }

    /**
     * Pares de entrada e saída (regra pura). As marcações vêm em ordem; a primeira abre, a seguinte fecha, e assim por
     * diante. Se a seguinte vem mais de 16 horas depois, a entrada fica sozinha e a seguinte abre um novo par.
     *
     * @param list<array{id:int, punched_at:string}> $punches
     * @return list<array{in:array, out:?array, minutes:int}>
     */
    public static function pairs(array $punches): array
    {
        usort($punches, static fn (array $a, array $b): int => [$a['punched_at'], $a['id']] <=> [$b['punched_at'], $b['id']]);
        $pairs = [];
        $open = null;
        foreach ($punches as $punch) {
            if ($open === null) {
                $open = $punch;
                continue;
            }
            $minutes = intdiv(strtotime($punch['punched_at']) - strtotime($open['punched_at']), 60);
            if ($minutes > self::MAX_SHIFT_H * 60) {
                $pairs[] = ['in' => $open, 'out' => null, 'minutes' => 0];
                $open = $punch;
                continue;
            }
            $pairs[] = ['in' => $open, 'out' => $punch, 'minutes' => $minutes];
            $open = null;
        }
        if ($open !== null) {
            $pairs[] = ['in' => $open, 'out' => null, 'minutes' => 0];
        }
        return $pairs;
    }

    /**
     * O que o botão do app faz agora (regra pura): "out" se há uma entrada aberta há menos de 16 horas, senão "in".
     *
     * @param list<array{id:int, punched_at:string}> $recent marcações valendo das últimas 16 horas ou mais
     */
    public static function nextKind(array $recent, DateTimeImmutable $now): string
    {
        $pairs = self::pairs($recent);
        $last = $pairs === [] ? null : $pairs[count($pairs) - 1];
        if ($last === null || $last['out'] !== null) {
            return 'in';
        }
        return $now->getTimestamp() - strtotime($last['in']['punched_at']) <= self::MAX_SHIFT_H * 3600 ? 'out' : 'in';
    }

    /**
     * Espelho do mês (regra pura): um dia por data de entrada, com as marcações, as horas e o aviso de marcação sem par.
     *
     * @param list<array{id:int, punched_at:string}> $punches marcações valendo (sem as desconsideradas)
     * @return array{days:list<array{date:string, punches:list<array>, minutes:int, incomplete:bool}>, minutes:int, incomplete_days:int}
     */
    public static function mirror(array $punches, string $month): array
    {
        $days = [];
        foreach (self::pairs($punches) as $pair) {
            $date = substr((string)$pair['in']['punched_at'], 0, 10);
            if (substr($date, 0, 7) !== $month) {
                continue;
            }
            $days[$date] ??= ['date' => $date, 'punches' => [], 'minutes' => 0, 'incomplete' => false];
            $days[$date]['punches'][] = $pair['in'];
            if ($pair['out'] !== null) {
                $days[$date]['punches'][] = $pair['out'];
                $days[$date]['minutes'] += $pair['minutes'];
            } else {
                $days[$date]['incomplete'] = true;
            }
        }
        ksort($days);
        $list = array_values($days);
        return [
            'days' => $list,
            'minutes' => array_sum(array_column($list, 'minutes')),
            'incomplete_days' => count(array_filter($list, static fn (array $d): bool => $d['incomplete'])),
        ];
    }

    /** 8h05 (regra pura). */
    public static function hours(int $minutes): string
    {
        return intdiv($minutes, 60) . 'h' . str_pad((string)($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    /** Mês AAAA-MM informado ou o atual. Inválido = null. */
    public static function month(mixed $value, ?DateTimeImmutable $now = null): ?string
    {
        if ($value === null || $value === '') {
            return ($now ?? self::now())->format('Y-m');
        }
        return is_string($value) && preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/', $value) === 1 ? $value : null;
    }
}

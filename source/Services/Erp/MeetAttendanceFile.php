<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use InvalidArgumentException;

/**
 * Relatório de presença do Google Meet (ADR 0826), regra pura.
 *
 * O Meet manda ao organizador uma planilha com quem entrou (Workspace Business Standard ou superior, ou Google One
 * Premium). A equipe baixa em CSV e envia aqui. Os títulos mudam com o idioma e com a versão do relatório, então a
 * coluna é achada pelo nome, em português ou inglês: Nome / Sobrenome (ou Nome completo), E-mail, Duração, Horário de
 * entrada e Horário de saída. O mesmo arquivo de uma extensão de presença do Chrome, com nome e tempo, também serve.
 *
 * Quem entrou mais de uma vez vira uma linha só: o tempo é somado, vale a primeira entrada e a última saída.
 */
final class MeetAttendanceFile
{
    public const MAX_BYTES = 1048576;
    public const MAX_ROWS = 3000;

    /** Títulos aceitos, já sem acento e em minúsculas. */
    private const HEADERS = [
        'first' => ['first name', 'nome', 'primeiro nome', 'given name'],
        'last' => ['last name', 'sobrenome', 'ultimo nome', 'family name', 'surname'],
        'full' => ['full name', 'participant name', 'participant', 'participants', 'name', 'display name', 'nome completo', 'participante',
            'participantes', 'nome do participante', 'nome de exibicao'],
        'email' => ['email', 'e-mail', 'email address', 'endereco de e-mail', 'endereco de email', 'e-mail do participante', 'participant email'],
        'duration' => ['duration', 'duracao', 'tempo', 'tempo de chamada', 'tempo na chamada', 'attended duration', 'duracao da participacao',
            'time in call', 'call duration', 'attendance duration', 'tempo total'],
        'joined' => ['time joined', 'joined', 'join time', 'first seen', 'first joined', 'horario de entrada', 'hora de entrada', 'entrada',
            'primeira entrada', 'entrou', 'horario da entrada'],
        'left' => ['time exited', 'exited', 'leave time', 'left', 'last seen', 'last left', 'horario de saida', 'hora de saida', 'saida',
            'ultima saida', 'saiu', 'horario da saida'],
    ];

    /**
     * Linhas do arquivo, uma por pessoa.
     *
     * @param string $day dia da assembleia (AAAA-MM-DD), para o horário que vem sem data
     * @return list<array{name:string, email:?string, duration_seconds:int, joined_at:?string, left_at:?string, sessions:int}>
     */
    public static function parse(string $content, string $day): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Arquivo grande demais: envie só o relatório de presença do Meet (até 1 MB).');
        }
        $content = (string)preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = (string)mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = preg_split('/\r\n|\r|\n/', trim($content)) ?: [];
        $delimiter = self::delimiter($lines);
        $header = null;
        $people = [];
        $order = [];
        $count = 0;
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = array_map(static fn (?string $c): string => trim((string)$c), str_getcsv($line, $delimiter, '"', ''));
            if ($header === null) {
                $header = self::header($cells);   // linhas antes do título (nome da reunião, código) são puladas
                continue;
            }
            if (++$count > self::MAX_ROWS) {
                throw new InvalidArgumentException('Arquivo com mais de ' . self::MAX_ROWS . ' linhas: confira se é o relatório de presença.');
            }
            $row = self::row($cells, $header, $day);
            if ($row === null) {
                continue;
            }
            $key = $row['email'] !== null ? 'e:' . $row['email'] : 'n:' . self::fold($row['name']);
            if (!isset($people[$key])) {
                $people[$key] = $row + ['sessions' => 1];
                $order[] = $key;
                continue;
            }
            $p = &$people[$key];
            $p['duration_seconds'] += $row['duration_seconds'];
            $p['sessions']++;
            if ($row['joined_at'] !== null && ($p['joined_at'] === null || $row['joined_at'] < $p['joined_at'])) {
                $p['joined_at'] = $row['joined_at'];
            }
            if ($row['left_at'] !== null && ($p['left_at'] === null || $row['left_at'] > $p['left_at'])) {
                $p['left_at'] = $row['left_at'];
            }
            unset($p);
        }
        if ($header === null) {
            throw new InvalidArgumentException('Não achei a coluna do nome. Envie o relatório de presença do Meet em CSV (Arquivo > Fazer download > CSV).');
        }
        if ($order === []) {
            throw new InvalidArgumentException('O arquivo não tem nenhum participante.');
        }
        return array_map(static fn (string $k): array => $people[$k], $order);
    }

    /** Nome sem acento, em minúsculas e com um espaço só (regra pura), para comparar nomes. */
    public static function fold(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = strtr($text, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ú' => 'u', 'ù' => 'u',
            'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n']);
        $text = (string)preg_replace('/[^a-z0-9@._+\- ]+/', ' ', $text);
        return trim((string)preg_replace('/\s+/', ' ', $text));
    }

    /**
     * Duração em segundos (regra pura): "01:28:27", "45:10", "1 h 5 min", "1 hr 5 mins", "65 min", "1 hora e 5 minutos", "3600".
     */
    public static function seconds(string $value): int
    {
        if (preg_match('/^(\d+):(\d{1,2})(?::(\d{1,2}))?$/', trim($value), $m)) {
            return isset($m[3]) ? (int)$m[1] * 3600 + (int)$m[2] * 60 + (int)$m[3] : (int)$m[1] * 60 + (int)$m[2];
        }
        $v = self::fold($value);
        if ($v === '') {
            return 0;
        }
        if (preg_match('/^\d+$/', $v)) {
            return (int)$v * 60;   // número solto = minutos
        }
        $total = 0;
        $found = false;
        if (preg_match_all('/(\d+(?:[.,]\d+)?)\s*(h|hr|hrs|hora|horas|hour|hours|m|min|mins|minuto|minutos|minute|minutes|s|seg|sec|secs|segundo|segundos|second|seconds)\b/', $v, $all, PREG_SET_ORDER)) {
            foreach ($all as $m) {
                $n = (float)str_replace(',', '.', $m[1]);
                $unit = $m[2][0];
                $total += (int)round($unit === 'h' ? $n * 3600 : ($unit === 'm' ? $n * 60 : $n));
                $found = true;
            }
        }
        return $found ? $total : 0;
    }

    /**
     * Data e hora em "AAAA-MM-DD HH:MM:SS" (regra pura), ou null. Aceita "19:02", "7:02 PM", "2026-12-09 19:02:10",
     * "09/12/2026 19:02" e "12/9/2026, 7:02:10 PM" (com AM/PM a data é a americana, mês antes do dia).
     */
    public static function dateTime(string $value, string $day): ?string
    {
        $v = trim((string)preg_replace('/\s+/', ' ', str_replace([',', ' às ', ' as ', 'T'], ' ', trim($value))));
        if ($v === '') {
            return null;
        }
        if (!preg_match('/(\d{1,2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?\s*([AaPp]\.?\s?[Mm]\.?)?/', $v, $t, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $hour = (int)$t[1][0];
        $ampm = isset($t[4]) && $t[4][0] !== '' ? strtolower($t[4][0][0]) : null;
        if ($ampm !== null) {
            if ($hour < 1 || $hour > 12) {
                return null;
            }
            $hour = $hour % 12 + ($ampm === 'p' ? 12 : 0);
        }
        $minute = (int)$t[2][0];
        $second = isset($t[3]) && $t[3][0] !== '' ? (int)$t[3][0] : 0;
        if ($hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }
        $datePart = trim(substr($v, 0, (int)$t[0][1]));
        $date = $day;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $datePart, $d)) {
            $date = sprintf('%04d-%02d-%02d', (int)$d[1], (int)$d[2], (int)$d[3]);
        } elseif (preg_match('/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{2,4})$/', $datePart, $d)) {
            $year = (int)$d[3] < 100 ? 2000 + (int)$d[3] : (int)$d[3];
            [$month, $dayOf] = $ampm !== null ? [(int)$d[1], (int)$d[2]] : [(int)$d[2], (int)$d[1]];
            if (!checkdate($month, $dayOf, $year)) {
                return null;
            }
            $date = sprintf('%04d-%02d-%02d', $year, $month, $dayOf);
        } elseif ($datePart !== '') {
            return null;
        }
        return sprintf('%s %02d:%02d:%02d', $date, $hour, $minute, $second);
    }

    /** @param list<string> $lines */
    private static function delimiter(array $lines): string
    {
        $sample = implode("\n", array_slice($lines, 0, 5));
        $counts = [',' => substr_count($sample, ','), ';' => substr_count($sample, ';'), "\t" => substr_count($sample, "\t")];
        arsort($counts);
        return (string)array_key_first($counts);
    }

    /**
     * Posição de cada coluna, ou null se a linha não é o título.
     *
     * @param list<string> $cells
     * @return ?array<string, int>
     */
    private static function header(array $cells): ?array
    {
        $found = [];
        foreach ($cells as $i => $cell) {
            $name = self::fold($cell);
            foreach (self::HEADERS as $key => $names) {
                if (!isset($found[$key]) && in_array($name, $names, true)) {
                    $found[$key] = $i;
                    break;
                }
            }
        }
        // "Nome" sozinho, sem Sobrenome, é o nome inteiro.
        if (isset($found['first']) && !isset($found['last']) && !isset($found['full'])) {
            $found['full'] = $found['first'];
            unset($found['first']);
        }
        return isset($found['full']) || isset($found['first']) ? $found : null;
    }

    /**
     * @param list<string> $cells
     * @param array<string, int> $h
     * @return ?array{name:string, email:?string, duration_seconds:int, joined_at:?string, left_at:?string}
     */
    private static function row(array $cells, array $h, string $day): ?array
    {
        $cell = static fn (string $key): string => isset($h[$key]) ? trim((string)($cells[$h[$key]] ?? '')) : '';
        $name = $cell('full') !== '' ? $cell('full') : trim($cell('first') . ' ' . $cell('last'));
        $name = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1F\x7F]/u', '', $name)));
        if ($name === '') {
            return null;
        }
        $email = mb_strtolower($cell('email'), 'UTF-8');
        $email = filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
        $joined = self::dateTime($cell('joined'), $day);
        $left = self::dateTime($cell('left'), $day);
        $seconds = self::seconds($cell('duration'));
        if ($seconds === 0 && $joined !== null && $left !== null && $left > $joined) {
            $seconds = (int)(strtotime($left) - strtotime($joined));
        }
        return ['name' => mb_substr($name, 0, 160), 'email' => $email !== null ? mb_substr($email, 0, 254) : null,
            'duration_seconds' => $seconds, 'joined_at' => $joined, 'left_at' => $left];
    }

    /** "01:28:27" (regra pura). */
    public static function clock(int $seconds): string
    {
        $seconds = max(0, $seconds);
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * Morador que combina com o participante (regra pura): primeiro o e-mail; depois o nome igual; por fim o primeiro e
     * o último nome iguais, só quando há um único morador assim. Sem certeza, fica sem ligação para a equipe escolher.
     *
     * @param array{name:string, email:?string} $participant
     * @param list<array{id:int, unit_id:int, name:string, email:?string}> $residents
     * @return ?array{resident_id:int, unit_id:int, reason:string}
     */
    public static function match(array $participant, array $residents): ?array
    {
        $email = $participant['email'] ?? null;
        if ($email !== null) {
            $hits = array_values(array_filter($residents, static fn (array $r): bool => $r['email'] !== null && mb_strtolower(trim($r['email'])) === $email));
            if ($hits !== []) {
                return ['resident_id' => $hits[0]['id'], 'unit_id' => $hits[0]['unit_id'], 'reason' => 'email'];
            }
        }
        $name = self::fold($participant['name']);
        if ($name === '') {
            return null;
        }
        $same = array_values(array_filter($residents, static fn (array $r): bool => self::fold($r['name']) === $name));
        if (count(array_unique(array_column($same, 'id'))) === 1) {
            return ['resident_id' => $same[0]['id'], 'unit_id' => $same[0]['unit_id'], 'reason' => 'name'];
        }
        if ($same !== []) {
            return null;   // dois moradores com o mesmo nome: a equipe escolhe
        }
        $ends = static function (string $folded): ?string {
            $parts = explode(' ', $folded);
            return count($parts) < 2 ? null : $parts[0] . ' ' . $parts[count($parts) - 1];
        };
        $key = $ends($name);
        if ($key === null) {
            return null;
        }
        $near = array_values(array_filter($residents, static fn (array $r): bool => $ends(self::fold($r['name'])) === $key));
        return count($near) === 1 ? ['resident_id' => $near[0]['id'], 'unit_id' => $near[0]['unit_id'], 'reason' => 'name'] : null;
    }
}

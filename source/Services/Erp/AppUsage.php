<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Resident\ResidentLinks;
use Source\Support\Access;

/**
 * Uso dos aplicativos e do sistema (CN-019, ADR 0732, pedido do Djalma em 29/11/2026): quem já entrou e quem nunca
 * entrou, por condomínio e unidade, com o último acesso e por onde (app no iPhone, app no Android ou navegador).
 *
 * De onde vem cada coisa, sem coletar nada novo nos apps:
 *  - apps com login (Morador, SAC, Meu Dia, Leituras): erp_resident_app_tokens. Cada app manda no login o nome do
 *    aparelho com o Platform.OS do React Native, ex.: "App Connect Morador (ios)"; o último uso é tocado a cada 5 min;
 *  - Ponto: erp_time_clock_devices ("Connect Ponto (iPhone)"); Portaria: erp_gatehouse_devices (tablet do prédio,
 *    não é uma pessoa, entra só na contagem);
 *  - navegador (ERP da equipe e /app do morador): erp_web_usage, gravada por touchWeb() a partir de 29/11/2026, só com
 *    o tipo de aparelho (sem IP, sem o navegador completo, sem páginas visitadas).
 *
 * Isolamento: moradores só dos condomínios do escopo de quem pede; a equipe só para quem tem erp.users.view.
 */
final class AppUsage
{
    /** Ativo = algum acesso nos últimos 30 dias. */
    public const ACTIVE_DAYS = 30;
    /** Intervalo mínimo entre duas gravações do navegador na mesma sessão. */
    public const WEB_TOUCH_SECONDS = 600;
    /** "Usando agora": acesso nos últimos 15 minutos (o app toca o último uso a cada 5). */
    public const ONLINE_MINUTES = 15;

    public const APPS = ['morador' => 'App do morador', 'sac' => 'SAC', 'meu_dia' => 'Meu Dia', 'leituras' => 'Leituras', 'ponto' => 'Ponto', 'portaria' => 'Portaria'];
    public const PLATFORMS = ['ios' => 'iPhone', 'android' => 'Android', 'web' => 'Navegador'];
    public const WEB_PLATFORMS = ['ios' => 'iPhone', 'android' => 'Android', 'desktop' => 'computador'];
    public const SITUATIONS = ['ativo' => ['Ativo', 'success'], 'parado' => ['Sem acesso há mais de 30 dias', 'warning'], 'nunca' => ['Nunca entrou', 'danger'],
        'sem_conta' => ['Sem conta (convite não aceito)', 'plain']];

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /** Tipo de aparelho pelo navegador (regra pura): 'ios', 'android' ou 'desktop'. */
    public static function platformFromAgent(?string $agent): string
    {
        $agent = (string)$agent;
        if (preg_match('/iPhone|iPad|iPod/i', $agent) || (str_contains($agent, 'Macintosh') && str_contains($agent, 'Mobile/'))) {
            return 'ios';
        }
        return stripos($agent, 'Android') !== false ? 'android' : 'desktop';
    }

    /** Rótulo do aparelho pelo navegador (regra pura), para "Visitantes online": "iPhone · navegador". */
    public static function agentLabel(?string $agent): string
    {
        return ['ios' => 'iPhone', 'android' => 'Android', 'desktop' => 'Computador'][self::platformFromAgent($agent)] . ' · navegador';
    }

    /**
     * App e aparelho pelo nome que o app manda no login (regra pura).
     *
     * @return array{app: string, platform: string} platform: 'ios', 'android', 'web' ou 'outro'
     */
    public static function fromDeviceName(?string $name): array
    {
        $name = mb_strtolower((string)$name);
        $app = match (true) {
            str_contains($name, 'morador') => 'morador',
            str_contains($name, 'sac') => 'sac',
            str_contains($name, 'meu dia') => 'meu_dia',
            str_contains($name, 'leituras') => 'leituras',
            str_contains($name, 'ponto') => 'ponto',
            str_contains($name, 'portaria') => 'portaria',
            default => 'outro',
        };
        $platform = match (true) {
            (bool)preg_match('/\b(ios|iphone|ipad)\b/', $name) => 'ios',
            str_contains($name, 'android') => 'android',
            (bool)preg_match('/\(web\)/', $name) => 'web',
            default => 'outro',
        };
        return ['app' => $app, 'platform' => $platform];
    }

    /** Situação de uma pessoa (regra pura). */
    public static function situation(bool $hasAccount, ?string $lastAt, DateTimeImmutable $now): string
    {
        if (!$hasAccount) {
            return 'sem_conta';
        }
        if ($lastAt === null || $lastAt === '') {
            return 'nunca';
        }
        return new DateTimeImmutable($lastAt) >= $now->modify('-' . self::ACTIVE_DAYS . ' days') ? 'ativo' : 'parado';
    }

    /**
     * Junta os acessos de uma pessoa (regra pura): "por onde" => último acesso, mais o primeiro e o último no geral.
     * Chaves de "por onde": app:{app}:{platform} e web:{channel}:{platform}.
     *
     * @param list<array{device_name:?string, created_at:string, last_used_at:string}> $tokens
     * @param list<array{channel:string, platform:string, first_at:string, last_at:string}> $web
     * @return array{first_at: ?string, last_at: ?string, via: array<string, string>}
     */
    public static function merge(array $tokens, array $web): array
    {
        $via = [];
        $first = $last = null;
        $keep = static function (string $key, string $from, string $to) use (&$via, &$first, &$last): void {
            $via[$key] = max($via[$key] ?? '', $to);
            $first = $first === null ? $from : min($first, $from);
            $last = $last === null ? $to : max($last, $to);
        };
        foreach ($tokens as $t) {
            $d = self::fromDeviceName($t['device_name'] ?? null);
            $keep('app:' . $d['app'] . ':' . $d['platform'], (string)$t['created_at'], (string)$t['last_used_at']);
        }
        foreach ($web as $w) {
            $keep('web:' . $w['channel'] . ':' . $w['platform'], (string)$w['first_at'], (string)$w['last_at']);
        }
        arsort($via);
        return ['first_at' => $first, 'last_at' => $last, 'via' => $via];
    }

    /** Rótulo curto de uma chave de "por onde" (regra pura): "App do morador · iPhone", "ERP · computador". */
    public static function viaLabel(string $key): string
    {
        [$kind, $what, $platform] = array_pad(explode(':', $key, 3), 3, '');
        if ($kind === 'web') {
            return ($what === 'erp' ? 'ERP no navegador' : 'Morador no navegador') . ' · ' . (self::WEB_PLATFORMS[$platform] ?? $platform);
        }
        $label = $platform === 'web' ? 'navegador' : (self::PLATFORMS[$platform] ?? 'aparelho não informado');
        return (self::APPS[$what] ?? 'App') . ' · ' . $label;
    }

    /** Grupo de plataforma de uma chave (regra pura): 'ios', 'android', 'web' ou null (app sem aparelho informado). */
    public static function platformGroup(string $key): ?string
    {
        [$kind, , $platform] = array_pad(explode(':', $key, 3), 3, '');
        if ($kind === 'web' || $platform === 'web') {
            return 'web';
        }
        return in_array($platform, ['ios', 'android'], true) ? $platform : null;
    }

    /**
     * Grava o acesso pelo navegador, no máximo a cada 10 minutos por sessão. Nunca derruba a página: sem a tabela
     * (migration ainda não aplicada) ou sem banco, não faz nada.
     */
    public static function touchWeb(?User $user, string $channel, ?string $agent = null, ?PDO $pdo = null): void
    {
        $userId = (int)($user->id ?? 0);
        if ($userId < 1 || !in_array($channel, ['erp', 'resident'], true) || Connect::databaseDisabled()) {
            return;
        }
        $key = 'app_usage_' . $channel;
        $now = time();
        if (isset($_SESSION[$key]) && (int)$_SESSION[$key] > $now - self::WEB_TOUCH_SECONDS) {
            return;
        }
        $_SESSION[$key] = $now;
        try {
            $at = date('Y-m-d H:i:s', $now);
            ($pdo ?? Connect::getInstance())->prepare('INSERT INTO erp_web_usage (user_id, channel, platform, first_at, last_at) VALUES (:user, :channel, :platform, :at, :at2)
                ON DUPLICATE KEY UPDATE last_at = VALUES(last_at)')
                ->execute(['user' => $userId, 'channel' => $channel, 'platform' => self::platformFromAgent($agent ?? ($_SERVER['HTTP_USER_AGENT'] ?? null)), 'at' => $at, 'at2' => $at]);
        } catch (\Throwable) {
            // Registro de uso é informativo: falhar aqui não pode impedir a pessoa de usar o sistema.
        }
    }

    /**
     * Relatório completo.
     *
     * @param array{situacao?: string, plataforma?: string} $filters
     * @return array<string, mixed>
     */
    public function report(User $user, ?int $condominiumId, array $filters = [], ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $scope = new CondominiumScope($this->pdo);
        if ($condominiumId !== null) {
            $scope->assertAccess($user, $condominiumId);
            $ids = [$condominiumId];
        } else {
            $ids = $scope->allowedIds($user);
        }
        $situationFilter = isset(self::SITUATIONS[$filters['situacao'] ?? '']) ? (string)$filters['situacao'] : '';
        $platformFilter = isset(self::PLATFORMS[$filters['plataforma'] ?? '']) ? (string)$filters['plataforma'] : '';

        $residents = $this->residents($ids, $now);
        $userIds = array_values(array_unique(array_filter(array_column($residents, 'user_id'))));
        $usage = $this->usage($userIds, 'resident', 'resident');
        $rows = [];
        $people = [];
        $byCondo = [];
        foreach ($residents as $r) {
            $u = $r['user_id'] !== null ? ($usage[$r['user_id']] ?? self::merge([], [])) : self::merge([], []);
            $situation = self::situation($r['user_id'] !== null, $u['last_at'], $now);
            $groups = array_values(array_unique(array_filter(array_map([self::class, 'platformGroup'], array_keys($u['via'])))));
            $row = $r + ['situation' => $situation, 'first_at' => $u['first_at'], 'last_at' => $u['last_at'], 'via' => $u['via'], 'platforms' => $groups];
            $c = $r['condominium_id'];
            $byCondo[$c] ??= ['condominium_id' => $c, 'condominium_name' => $r['condominium_name'], 'people' => 0, 'with_account' => 0, 'entered' => 0, 'never' => 0, 'active' => 0, 'ios' => 0, 'android' => 0, 'web' => 0];
            $byCondo[$c]['people']++;
            $byCondo[$c]['with_account'] += $r['user_id'] !== null ? 1 : 0;
            $byCondo[$c]['entered'] += in_array($situation, ['ativo', 'parado'], true) ? 1 : 0;
            $byCondo[$c]['never'] += $situation === 'nunca' ? 1 : 0;
            $byCondo[$c]['active'] += $situation === 'ativo' ? 1 : 0;
            foreach ($groups as $g) {
                $byCondo[$c][$g]++;
            }
            // Pessoas (não vínculos) para os cartões: quem tem duas unidades conta uma vez.
            $person = $r['user_id'] !== null ? 'u' . $r['user_id'] : 'r' . $r['resident_id'];
            $people[$person] = ['situation' => $situation, 'platforms' => $groups];
            if (($situationFilter === '' || $situation === $situationFilter) && ($platformFilter === '' || in_array($platformFilter, $groups, true))) {
                $rows[] = $row;
            }
        }
        $summary = ['people' => count($people), 'with_account' => 0, 'entered' => 0, 'never' => 0, 'no_account' => 0, 'active' => 0, 'ios' => 0, 'android' => 0, 'web' => 0];
        foreach ($people as $p) {
            $summary['with_account'] += $p['situation'] !== 'sem_conta' ? 1 : 0;
            $summary['entered'] += in_array($p['situation'], ['ativo', 'parado'], true) ? 1 : 0;
            $summary['never'] += $p['situation'] === 'nunca' ? 1 : 0;
            $summary['no_account'] += $p['situation'] === 'sem_conta' ? 1 : 0;
            $summary['active'] += $p['situation'] === 'ativo' ? 1 : 0;
            foreach ($p['platforms'] as $g) {
                $summary[$g]++;
            }
        }
        $team = Access::can('erp.users.view', $user) ? $this->team($now) : null;
        return [
            'summary' => $summary,
            'condominiums' => array_values($byCondo),
            'residents' => $rows,
            'team' => $team,
            'devices' => $this->devices($ids, $team !== null),
            'online' => $this->online($ids, $team !== null, $now),
            'web_since' => '2026-11-29',
            'filters' => ['situacao' => $situationFilter, 'plataforma' => $platformFilter],
        ];
    }

    /** @param list<int> $ids @return list<array<string, mixed>> */
    private function residents(array $ids, DateTimeImmutable $now): array
    {
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $stmt = $this->pdo->query("SELECT r.id, r.name, r.relationship, r.user_id, r.starts_on, r.ends_on, c.id AS condominium_id, c.name AS condominium_name,
                COALESCE(u.label, r.unit_label) AS unit_label
            FROM erp_residents r
            JOIN condominiums c ON c.id = r.condominium_id
            LEFT JOIN erp_units u ON u.id = r.unit_id AND u.deleted_at IS NULL
            WHERE r.condominium_id IN ({$in}) AND r.deleted_at IS NULL AND r.status = 'active'
            ORDER BY c.name, unit_label, r.name, r.id");
        $today = $now->format('Y-m-d');
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (!ResidentLinks::activeOn($r['starts_on'] !== null ? (string)$r['starts_on'] : null, $r['ends_on'] !== null ? (string)$r['ends_on'] : null, $today)) {
                continue;
            }
            $out[] = ['resident_id' => (int)$r['id'], 'name' => (string)$r['name'], 'relationship' => (string)$r['relationship'],
                'relationship_label' => ResidentLinks::RELATIONSHIPS[(string)$r['relationship']] ?? (string)$r['relationship'],
                'user_id' => $r['user_id'] !== null ? (int)$r['user_id'] : null, 'condominium_id' => (int)$r['condominium_id'],
                'condominium_name' => (string)$r['condominium_name'], 'unit_label' => (string)$r['unit_label']];
        }
        return $out;
    }

    /**
     * Acessos de várias pessoas de uma vez: tokens dos apps (todos, inclusive os já encerrados) e navegador.
     *
     * @param list<int> $userIds
     * @return array<int, array{first_at: ?string, last_at: ?string, via: array<string, string>}>
     */
    private function usage(array $userIds, string $audience, ?string $channel): array
    {
        if ($userIds === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($userIds, 500) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            $tokens = [];
            $stmt = $this->pdo->prepare("SELECT user_id, device_name, created_at, last_used_at FROM erp_resident_app_tokens WHERE audience = :audience AND user_id IN ({$in})");
            $stmt->execute(['audience' => $audience]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $tokens[(int)$t['user_id']][] = $t;
            }
            $web = [];
            foreach ($this->webRows($in, $channel) as $w) {
                $web[(int)$w['user_id']][] = $w;
            }
            foreach ($chunk as $id) {
                $out[(int)$id] = self::merge($tokens[(int)$id] ?? [], $web[(int)$id] ?? []);
            }
        }
        return $out;
    }

    /** Linhas do navegador; sem a tabela (migration não aplicada), nenhuma. @return list<array<string, mixed>> */
    private function webRows(string $in, ?string $channel): array
    {
        try {
            $sql = "SELECT user_id, channel, platform, first_at, last_at FROM erp_web_usage WHERE user_id IN ({$in})" . ($channel !== null ? ' AND channel = :channel' : '');
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($channel !== null ? ['channel' => $channel] : []);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException) {
            return [];
        }
    }

    /** Equipe da Connect: quem tem um papel que abre o ERP (menos a imobiliária), com os apps e o ERP pelo navegador. */
    private function team(DateTimeImmutable $now): array
    {
        $stmt = $this->pdo->prepare("SELECT u.id, TRIM(CONCAT(u.first_name, ' ', u.last_name)) AS name, GROUP_CONCAT(DISTINCT r.name ORDER BY r.level DESC SEPARATOR ', ') AS roles
            FROM users u
            JOIN access_user_roles ur ON ur.user_id = u.id
            JOIN access_roles r ON r.id = ur.role_id
            WHERE u.status = 'confirmed' AND r.slug <> :partner
              AND (r.slug = 'developer' OR EXISTS (SELECT 1 FROM access_role_permissions rp JOIN access_permissions p ON p.id = rp.permission_id
                  WHERE rp.role_id = r.id AND p.slug = 'erp.access'))
            GROUP BY u.id, u.first_name, u.last_name
            ORDER BY name");
        $stmt->execute(['partner' => PartnerAccess::PARTNER_ROLE]);
        $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $usage = $this->usage(array_map(static fn (array $m): int => (int)$m['id'], $members), 'team', null);
        $rows = [];
        foreach ($members as $m) {
            $u = $usage[(int)$m['id']] ?? self::merge([], []);
            $rows[] = ['user_id' => (int)$m['id'], 'name' => (string)$m['name'], 'roles' => (string)$m['roles'],
                'situation' => self::situation(true, $u['last_at'], $now), 'first_at' => $u['first_at'], 'last_at' => $u['last_at'], 'via' => $u['via']];
        }
        return $rows;
    }

    /**
     * Aparelhos por app e plataforma: quem já ativou (instalou e entrou) e quem está ativo hoje.
     *
     * @param list<int> $ids
     * @return array<string, array{ios: int, android: int, web: int, other: int, active: int}>
     */
    private function devices(array $ids, bool $withTeam): array
    {
        $out = [];
        $add = static function (string $app, string $platform, bool $active) use (&$out): void {
            $out[$app] ??= ['ios' => 0, 'android' => 0, 'web' => 0, 'other' => 0, 'active' => 0];
            $out[$app][isset(self::PLATFORMS[$platform]) ? $platform : 'other']++;
            $out[$app]['active'] += $active ? 1 : 0;
        };
        $in = $ids === [] ? '0' : implode(',', array_map('intval', $ids));
        // Morador: só quem é morador de um condomínio do escopo.
        $stmt = $this->pdo->query("SELECT t.device_name, (t.revoked_at IS NULL AND t.expires_at > NOW() AND t.last_used_at > NOW() - INTERVAL 30 DAY) AS active
            FROM erp_resident_app_tokens t
            WHERE t.audience = 'resident' AND t.user_id IN (SELECT r.user_id FROM erp_residents r WHERE r.condominium_id IN ({$in}) AND r.deleted_at IS NULL AND r.user_id IS NOT NULL)");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $add('morador', self::fromDeviceName($t['device_name'])['platform'], (int)$t['active'] === 1);
        }
        if ($withTeam) {
            foreach ($this->pdo->query("SELECT device_name, (revoked_at IS NULL AND expires_at > NOW() AND last_used_at > NOW() - INTERVAL 30 DAY) AS active
                FROM erp_resident_app_tokens WHERE audience = 'team'")->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $d = self::fromDeviceName($t['device_name']);
                $add($d['app'] === 'outro' ? 'sac' : $d['app'], $d['platform'], (int)$t['active'] === 1);
            }
        }
        try {
            $team = $withTeam ? ' OR condominium_id IS NULL' : '';
            foreach ($this->pdo->query("SELECT device_name, (token_hash IS NOT NULL AND revoked_at IS NULL) AS active FROM erp_time_clock_devices
                WHERE activated_at IS NOT NULL AND (condominium_id IN ({$in}){$team})")->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $add('ponto', self::fromDeviceName($t['device_name'])['platform'], (int)$t['active'] === 1);
            }
            foreach ($this->pdo->query("SELECT (token_hash IS NOT NULL AND revoked_at IS NULL) AS active FROM erp_gatehouse_devices
                WHERE activated_at IS NOT NULL AND condominium_id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC) as $t) {
                $add('portaria', 'outro', (int)$t['active'] === 1);
            }
        } catch (\PDOException) {
            // Ponto e Portaria chegaram em 28/11; num banco sem essas migrations, só os outros apps aparecem.
        }
        return $out;
    }

    /**
     * Quem está usando agora (últimos 15 minutos), com por onde. Moradores do escopo; a equipe só com $withTeam.
     *
     * @param list<int> $ids
     * @return list<array{name: string, via: string, at: string}>
     */
    public function online(array $ids, bool $withTeam, ?DateTimeImmutable $now = null): array
    {
        $now ??= new DateTimeImmutable();
        $since = $now->modify('-' . self::ONLINE_MINUTES . ' minutes')->format('Y-m-d H:i:s');
        $in = $ids === [] ? '0' : implode(',', array_map('intval', $ids));
        $residentsOnly = "user_id IN (SELECT r.user_id FROM erp_residents r WHERE r.condominium_id IN ({$in}) AND r.deleted_at IS NULL AND r.user_id IS NOT NULL)";
        $out = [];
        $stmt = $this->pdo->prepare("SELECT t.user_id, t.audience, t.device_name, t.last_used_at FROM erp_resident_app_tokens t
            WHERE t.revoked_at IS NULL AND t.last_used_at >= :since AND " . ($withTeam ? "(t.audience = 'team' OR t.{$residentsOnly})" : "t.audience = 'resident' AND t.{$residentsOnly}"));
        $stmt->execute(['since' => $since]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) {
            $d = self::fromDeviceName($t['device_name']);
            $out[] = ['user_id' => (int)$t['user_id'], 'via' => self::viaLabel('app:' . $d['app'] . ':' . $d['platform']), 'at' => (string)$t['last_used_at']];
        }
        try {
            $stmt = $this->pdo->prepare("SELECT user_id, channel, platform, last_at FROM erp_web_usage WHERE last_at >= :since AND "
                . ($withTeam ? "(channel = 'erp' OR {$residentsOnly})" : "channel = 'resident' AND {$residentsOnly}"));
            $stmt->execute(['since' => $since]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $w) {
                $out[] = ['user_id' => (int)$w['user_id'], 'via' => self::viaLabel('web:' . $w['channel'] . ':' . $w['platform']), 'at' => (string)$w['last_at']];
            }
        } catch (\PDOException) {
        }
        if ($out === []) {
            return [];
        }
        $names = [];
        $in = implode(',', array_unique(array_column($out, 'user_id')));
        foreach ($this->pdo->query("SELECT id, TRIM(CONCAT(first_name, ' ', last_name)) AS name FROM users WHERE id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $names[(int)$u['id']] = (string)$u['name'];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($b['at'], $a['at']));
        return array_map(static fn (array $o): array => ['name' => $names[$o['user_id']] ?? 'Pessoa', 'via' => $o['via'], 'at' => $o['at']], $out);
    }
}

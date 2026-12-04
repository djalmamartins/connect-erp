<?php

declare(strict_types=1);

namespace Source\Services\Talk;

use Source\Models\User;
use Source\Services\Environments;
use Source\Services\Support\TicketError;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Audit;

/**
 * Login único do Talk com o usuário do ERP (ADR 0359 e a ADR deste login).
 *
 * O ERP emite um código de uso único em GET /ambiente/talk (sessão completa: senha + 2FA) e manda o navegador
 * ao Talk em /ambiente/entrar/talk/{código}. O Talk, com o token de integração (escopo staff.login), troca o
 * código aqui por {id, name, email}. O código vale 60 s, uma vez, só para o ambiente talk.
 *
 * Só entra quem tem a permissão talk.access (papel ou liberação por usuário no cadastro do ERP).
 * O Talk pergunta de tempos em tempos em status() se o acesso continua valendo e encerra a sessão se não.
 * Qualquer recusa responde 404 genérico: não diz se o código existe ou de quem é.
 */
final class TalkStaffLogin
{
    /** Papéis do ERP que entram no Talk como supervisor (vê todos os setores e cuida da equipe). */
    public const ADMIN_ROLES = ['developer', 'super_admin'];

    /** Validade da chave de sessão que o Talk usa para trocar de ambiente (ADR 0759). */
    public const SESSION_TTL_HOURS = 12;

    public function __construct(private ?Environments $environments = null)
    {
    }

    /** @return array{id:int, name:string, email:string} */
    public function exchange(string $code): array
    {
        $code = strtolower(trim($code));
        $userId = preg_match('/^[a-f0-9]{64}$/', $code) ? ($this->environments ?? new Environments())->consume($code, 'talk') : null;
        $user = $userId !== null ? (new User())->findById($userId) : null;
        if (!$this->allowed($user)) {
            AppLogger::log('notice', 'Login do Talk recusado', ['event_type' => 'talk_staff_login_rejected', 'code' => 'TALK_LOGIN_INVALID', 'status' => 'resolved', 'users_id' => $userId], 'authentication');
            throw new TicketError('code', 'Código de acesso inválido ou expirado.', 404);
        }
        Audit::record('login', 'users', (int)$user->id, [], ['origin' => 'talk', 'action' => 'staff_login']);
        return $this->describe($user) + ['session_key' => $this->openSession((int)$user->id)];
    }

    /**
     * Login direto na tela do Talk com o e-mail (ou CPF) e a senha do ERP (ADR 0761). Passa pelas mesmas regras do
     * login do ERP: limite de tentativas por conta e por IP de quem digitou (o Talk manda o IP), mensagem genérica,
     * 2FA (o código do autenticador ou de recuperação vem em otp; sem ele, 428) e talk.access. Quem ainda precisa
     * configurar o 2FA configura no ERP. A resposta é a mesma de exchange().
     *
     * @return array<string, mixed>
     */
    public function passwordLogin(string $login, string $password, ?string $otp, ?string $clientIp, ?\Source\Services\TwoFactorService $twoFactor = null, ?\Source\Services\LoginThrottle $throttle = null): array
    {
        $ip = filter_var(trim((string)$clientIp), FILTER_VALIDATE_IP) ?: null;
        $throttle ??= new \Source\Services\LoginThrottle();
        $subjects = \Source\Services\LoginThrottle::subjects(\Source\Models\Auth::throttleAccount($login), $ip);
        $release = $throttle->hold($subjects);
        try {
            if ($throttle->blocked(\Source\Services\LoginThrottle::LOGIN, $subjects)) {
                throw new TicketError('login', 'Muitas tentativas. Espere alguns minutos e tente de novo.', 429);
            }
            $user = mb_strlen($password) <= 200 ? (new \Source\Models\Auth())->attempt(trim($login), $password) : null;
            if ($user === null || !$this->allowed($user)) {
                $throttle->fail(\Source\Services\LoginThrottle::LOGIN, $subjects);
                AppLogger::log('notice', 'Login do Talk com senha recusado', ['event_type' => 'talk_password_login_rejected', 'code' => 'TALK_LOGIN_INVALID', 'status' => 'resolved', 'identity_hash' => hash('sha256', mb_strtolower(trim($login)))], 'authentication');
                throw new TicketError('login', 'E-mail ou senha inválidos, ou sem acesso ao Talk.', 401);
            }
            $twoFactor ??= new \Source\Services\TwoFactorService();
            if ($twoFactor->isEnabled((int)$user->id)) {
                $code = trim((string)$otp);
                if ($code === '') {
                    throw new TicketError('otp', 'Informe o código do aplicativo autenticador.', 428);
                }
                $valid = preg_match('/^\d{6}$/', preg_replace('/\s/', '', $code) ?? '') ? $twoFactor->verify((int)$user->id, $code) : $twoFactor->verifyRecoveryCode((int)$user->id, $code);
                if (!$valid) {
                    $throttle->fail(\Source\Services\LoginThrottle::LOGIN, $subjects);
                    throw new TicketError('otp', 'Código de verificação inválido.', 401);
                }
            } elseif (\Source\Services\Resident\ResidentTwoFactor::enforcedFor((int)$user->id)) {
                throw new TicketError('two_factor', 'Ative a verificação em duas etapas no ERP e depois entre no Talk.', 403);
            }
            $throttle->clear(\Source\Services\LoginThrottle::LOGIN, $subjects);
            Audit::record('login', 'users', (int)$user->id, [], ['origin' => 'talk', 'action' => 'staff_password_login']);
            return $this->describe($user) + ['session_key' => $this->openSession((int)$user->id)];
        } finally {
            $release();
        }
    }

    /**
     * Troca de ambiente a partir do Talk (ADR 0759): com a chave de sessão do login, o ERP emite o mesmo código de
     * uso único do alternador do ERP e devolve o endereço /ambiente/entrar do ambiente. O ambiente confere a
     * permissão de novo. Qualquer recusa é 404 genérico.
     *
     * @return array{url:string}
     */
    public function handoff(string $sessionKey, string $key, string $erpWebUrl, ?\PDO $pdo = null): array
    {
        $pdo ??= \Source\Core\Connect::getInstance();
        $user = $this->sessionUser($sessionKey, $pdo);
        $userId = $user !== null ? (int)$user->id : null;
        $origin = self::origin($erpWebUrl);
        if (!$this->allowed($user) || $origin === null || $key === 'talk' || !Environments::exists($key) || !Environments::canAccess($user, $key)
            || (($permission = Environments::permission($key)) !== null && !Access::can($permission, $user))) {
            AppLogger::log('notice', 'Troca de ambiente pelo Talk recusada', ['event_type' => 'talk_handoff_rejected', 'code' => 'TALK_HANDOFF_INVALID', 'status' => 'resolved', 'users_id' => $userId], 'authentication');
            throw new TicketError('environment', 'Não foi possível abrir este ambiente.', 404);
        }
        $target = Environments::target($key, $origin['host']);
        $host = $target['host'];
        if (!Environments::needsLogin($key)) {
            return ['url' => $origin['scheme'] . '://' . $host . '/' . ltrim($target['path'], '/')];
        }
        $token = (new Environments($pdo))->issue($user, $key);
        Audit::record('environment_handoff_issued', 'users', (int)$user->id, [], ['origin' => 'talk', 'environment' => $key]);
        return ['url' => $origin['scheme'] . '://' . $host . '/ambiente/entrar/' . $key . '/' . $token];
    }

    /**
     * Endereço do ERP que o navegador usa (o ERP_WEB_URL do Talk): só http(s) com host erp.<domínio> ou um host
     * único sem prefixo de ambiente; nunca o endereço interno (host.docker.internal) pelo qual o Talk chama a API.
     *
     * @return array{scheme:string, host:string}|null
     */
    public static function origin(string $url): ?array
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || trim((string)($parts['path'] ?? ''), '/') !== '') {
            return null;
        }
        $host = strtolower((string)($parts['host'] ?? '')) . (isset($parts['port']) ? ':' . (int)$parts['port'] : '');
        if (!preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+(:\d{1,5})?$/', $host)
            || !in_array(Environments::hostRole($host), ['erp', 'main'], true) || preg_match('/\.internal(:\d+)?$/', $host)) {
            return null;
        }
        return ['scheme' => strtolower((string)$parts['scheme']), 'host' => $host];
    }

    /**
     * Funcionário dono da chave de sessão do login do Talk, se ela vale e ele ainda pode usar o Talk (ADR 0759).
     * É assim que o ERP sabe quem, no Talk, está pedindo (o token de integração é do Talk, não da pessoa).
     */
    public function sessionUser(string $sessionKey, ?\PDO $pdo = null): ?User
    {
        $sessionKey = strtolower(trim($sessionKey));
        if (!preg_match('/^[a-f0-9]{64}$/', $sessionKey)) {
            return null;
        }
        $pdo ??= \Source\Core\Connect::getInstance();
        $stmt = $pdo->prepare('SELECT user_id FROM talk_staff_sessions WHERE key_hash = ? AND expires_at >= NOW()');
        $stmt->execute([hash('sha256', $sessionKey)]);
        $id = (int)$stmt->fetchColumn();
        $user = $id > 0 ? (new User())->findById($id) : null;
        return $this->allowed($user) ? $user : null;
    }

    private function openSession(int $userId): ?string
    {
        try {
            $pdo = \Source\Core\Connect::getInstance();
            $pdo->exec('DELETE FROM talk_staff_sessions WHERE expires_at < NOW()');
            $key = bin2hex(random_bytes(32));
            $pdo->prepare('INSERT INTO talk_staff_sessions (user_id, key_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ' . self::SESSION_TTL_HOURS . ' HOUR)')
                ->execute([$userId, hash('sha256', $key)]);
            return $key;
        } catch (\Throwable $error) {
            // Sem a tabela (migração ainda não rodou): o login segue; o Talk usa o link direto do ERP.
            AppLogger::exception($error, 'authentication', ['event_type' => 'talk_staff_session_failed', 'users_id' => $userId]);
            return null;
        }
    }

    /** @return array{id:int, name:string, email:string, active:bool} */
    public function status(int $id): array
    {
        $user = $id > 0 ? (new User())->findById($id) : null;
        if ($user === null) {
            throw new TicketError('id', 'Usuário não encontrado.', 404);
        }
        return $this->describe($user) + ['active' => $this->allowed($user)];
    }

    /**
     * Quem pode usar o Talk hoje: funcionários com talk.access (papel ou liberação no cadastro), sem conta excluída.
     * A tela Equipe do Talk usa esta lista para trazer nome e e-mail do ERP; papel e setores ficam no Talk.
     *
     * @return list<array{id:int, name:string, email:string}>
     */
    public function staff(?\PDO $pdo = null): array
    {
        $pdo ??= \Source\Core\Connect::getInstance();
        // Candidatos: quem tem papel. Access::can decide (developer, permissão do papel, allow/deny do usuário).
        $rows = $pdo->query("SELECT DISTINCT u.id FROM users u JOIN access_user_roles ur ON ur.user_id = u.id
            WHERE u.status <> 'trash' ORDER BY u.id LIMIT 2000")->fetchAll(\PDO::FETCH_COLUMN);
        $out = [];
        foreach ($rows as $id) {
            $user = (new User())->findById((int)$id);
            if ($this->allowed($user)) {
                $out[] = $this->describe($user);
            }
        }
        usort($out, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        return $out;
    }

    private function allowed(?User $user): bool
    {
        return $user !== null && (string)($user->status ?? '') !== 'trash' && Access::can('talk.access', $user);
    }

    /** @return array{id:int, name:string, email:string} */
    /**
     * Ambientes do alternador do Talk (ADR 0739): os do catálogo do ERP que a pessoa abre, cada um pela própria
     * permissão (studio.access, erp.access, support.manage...). Desenvolvedor passa em todas.
     *
     * @return list<array{key:string, label:string, description:string}>
     */
    public static function environments(User $user): array
    {
        $out = [];
        foreach (Environments::menu($user, 'talk', 'erp.localhost') as $e) {
            $permission = Environments::permission($e['key']);
            if ($permission !== null && !Access::can($permission, $user)) {
                continue;
            }
            $out[] = ['key' => $e['key'], 'label' => $e['label'], 'description' => $e['description']];
        }
        return $out;
    }

    private function describe(User $user): array
    {
        return [
            'id' => (int)$user->id,
            'name' => trim($user->fullName()),
            'email' => mb_strtolower(trim((string)$user->email)),
            // Desenvolvedor e Administrador global entram no Talk como supervisor, vendo tudo (ADR 0739)
            'admin' => in_array((string)(Access::role($user)->slug ?? ''), self::ADMIN_ROLES, true),
            // ambientes que a pessoa abre (mesmo alternador do ERP, cada um com a sua permissão): o Talk mostra só estes
            'environments' => self::environments($user),
            // foto do perfil (ADR 0699) ou null: o Talk mostra as iniciais
            'photo' => \Source\Support\Avatar::url((int)$user->id),
        ];
    }
}

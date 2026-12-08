<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Trava geral contra robôs, chamada no começo do index.php, antes de qualquer rota (ADR 0799).
 *
 * 1. Scanners de ataque (sqlmap, nikto, nuclei, wpscan...) levam 403 em qualquer endereço.
 * 2. Robôs de IA que copiam conteúdo para treinar modelos (GPTBot, ClaudeBot, CCBot, Bytespider...) levam 403 em
 *    qualquer endereço. Os assistentes que buscam a página para uma pessoa (ChatGPT-User, PerplexityBot...) leem o
 *    site e a Central de Ajuda, mas nunca o ERP, o app, o Studio, o Talk ou a API.
 * 3. Sondagem: quem pede endereços que só um robô procura (wp-login.php, phpmyadmin, xmlrpc.php, .env, arquivo
 *    .php solto) recebe 404 e ganha pontos. Scanner ganha mais. Com STRIKE_LIMIT pontos numa hora, o IP fica
 *    bloqueado até a hora fechar.
 * 4. Excesso de pedidos: limite por pessoa logada, por token dos apps ou por IP (sem login), em janelas de 5 minutos.
 *    Folgado para uma portaria ou escritório com muita gente no mesmo IP; um robô copiando o sistema passa dele.
 *
 * Fica de fora: linha de comando, /api/v1/health (monitor), webhook dos bancos, .well-known, o Talk (tem limite
 * próprio por token) e, no laboratório (*.lab, localhost), os limites de quantidade e o bloqueio por pontos.
 * CONNECT_BOT_GUARD=off desliga tudo (só para teste de carga). Os contadores ficam em arquivo (IpRateLimit), com o
 * IP só em sha256.
 */
final class BotGuard
{
    public const STRIKE_LIMIT = 10;
    public const STRIKE_WINDOW = 3600;
    public const WINDOW = 300;

    /** Pedidos por janela de 5 minutos: [chave => máximo]. */
    public const LIMITS = [
        'user' => 1500,   // pessoa logada no navegador (ERP faz várias chamadas à API por tela)
        'token' => 1500,  // app no celular (fila sem internet enviando de uma vez)
        'ip_api' => 600,  // API sem login nem token
        'ip_post' => 120, // formulário sem login (login, senha esquecida, proposta, mensagens)
        'ip_page' => 900, // página sem login
        'ip_any' => 3000, // teto por IP, logado ou não: um robô com muitas contas ou tokens no mesmo IP
    ];

    /** Ferramentas de ataque e varredura. */
    public const SCANNERS = '~sqlmap|nikto|nuclei|acunetix|netsparker|wpscan|joomscan|masscan|zgrab|nmap|dirbuster|gobuster|feroxbuster|ffuf|wfuzz|hydra|openvas|w3af|whatweb|arachni|skipfish|commix|xsstrike|jaeles|zmeu|morfeus|libwww-perl|masscan~i';

    /** Robôs que copiam conteúdo para treinar IA: barrados em todo endereço. */
    public const AI_TRAINING = '~GPTBot|ClaudeBot|Claude-Web|anthropic-ai|CCBot|Bytespider|meta-externalagent|FacebookBot|cohere-ai|cohere-training-data-crawler|Diffbot|ImagesiftBot|Omgili|Timpibot|AI2Bot|Ai2Bot-Dolma|img2dataset|PanguBot|Kangaroo Bot|Sidetrade|iaskspider|webzio-extended|VelenPublicWebCrawler|Scrapy|FirecrawlAgent|Crawl4AI|Brightbot~i';

    /** Assistentes de IA que buscam uma página para uma pessoa: só no site público e na Central de Ajuda. */
    public const AI_ASSISTANTS = '~ChatGPT-User|OAI-SearchBot|Claude-User|Claude-SearchBot|PerplexityBot|Perplexity-User|DuckAssistBot|MistralAI-User|YouBot|Amazonbot|Applebot|meta-externalfetcher|Google-CloudVertexBot|GoogleAgent~i';

    /** Endereços que só robôs procuram (o sistema não tem nenhum deles). */
    public const PROBES = '~^/(?:.*/)?(?:wp-(?:admin|login|content|includes|config|json)|xmlrpc\.php|phpmyadmin|pma|myadmin|adminer|cgi-bin|\.env|\.git|\.aws|\.ssh|\.DS_Store|vendor/phpunit|actuator|HNAP1|boaform|solr|server-status|telescope|_ignition|owa/|ecp/|autodiscover|remote/login|cpanel|webdav|shell|backup\.(?:zip|sql|tar|gz)|(?!index\.php$)[^/]+\.(?:php\d?|phtml|asp|aspx|jsp|cgi|pl))(?:/|$)~i';

    private IpRateLimit $counter;

    public function __construct(?IpRateLimit $counter = null)
    {
        $this->counter = $counter ?? new IpRateLimit();
    }

    /** Decide se o pedido segue. false = a resposta (403, 404 ou 429) já foi enviada. */
    public static function handle(): bool
    {
        if (PHP_SAPI === 'cli' || strtolower((string)(getenv('CONNECT_BOT_GUARD') ?: 'on')) === 'off') {
            return true;
        }
        $path = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        $verdict = (new self())->check($_SERVER, $path, $_SESSION ?? [], ClientIp::resolve(), is_local_host());
        if ($verdict === null) {
            return true;
        }
        self::respond($verdict, $path);
        return false;
    }

    /** Robô pelo nome que ele mesmo manda e pelo endereço pedido: scanner, ai, probe ou null (regra pura). */
    public static function classify(string $userAgent, string $host, string $path): ?string
    {
        $userAgent = trim($userAgent);
        if (preg_match(self::SCANNERS, $userAgent) === 1) {
            return 'scanner';
        }
        if (preg_match(self::AI_TRAINING, $userAgent) === 1) {
            return 'ai';
        }
        if (preg_match(self::AI_ASSISTANTS, $userAgent) === 1 && !SecurityHeaders::indexable($host, $path)) {
            return 'ai';
        }
        if (preg_match(self::PROBES, $path) === 1) {
            return 'probe';
        }
        return null;
    }

    /** Endereços que nunca passam pela trava (regra pura). */
    public static function exempt(string $path): bool
    {
        return $path === '/api/v1/health'
            || str_starts_with($path, '/api/v1/webhooks/bank/')
            || str_starts_with($path, '/api/v1/talk/')
            || str_starts_with($path, '/.well-known/');
    }

    /**
     * Contadores que este pedido usa: [chave, máximo] (regra pura). Logado = pela pessoa; token = pelo token; sem nada
     * = pelo IP, mais apertado em formulário. O teto por IP vale sempre.
     * @param array<string, mixed> $server
     * @param array<string, mixed> $session
     * @return list<array{0:string, 1:int}>
     */
    public static function buckets(array $server, string $path, array $session): array
    {
        $method = strtoupper((string)($server['REQUEST_METHOD'] ?? 'GET'));
        $buckets = [['ip_any', self::LIMITS['ip_any']]];
        $authorization = (string)($server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (preg_match('/^\s*Bearer\s+(\S{16,})/i', $authorization, $m) === 1) {
            $buckets[] = ['token:' . hash('sha256', $m[1]), self::LIMITS['token']];
        } elseif (!empty($session['authUser'])) {
            $buckets[] = ['user:' . (int)$session['authUser'], self::LIMITS['user']];
        } elseif (str_starts_with($path, '/api/')) {
            $buckets[] = ['ip_api', self::LIMITS['ip_api']];
        } elseif (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $buckets[] = ['ip_post', self::LIMITS['ip_post']];
        } else {
            $buckets[] = ['ip_page', self::LIMITS['ip_page']];
        }
        return $buckets;
    }

    /**
     * Confere o pedido e devolve null (segue) ou o motivo da recusa: banned, scanner, ai, probe ou limit:<segundos>.
     * @param array<string, mixed> $server
     * @param array<string, mixed> $session
     */
    public function check(array $server, string $path, array $session, ?string $ip, bool $lab = false, ?int $now = null): ?string
    {
        if (self::exempt($path)) {
            return null;
        }
        $now ??= time();
        $ip = (string)($ip ?? '');
        $useCounters = !$lab && $ip !== '';
        if ($useCounters && $this->counter->count('bot-strikes', $ip, $now) >= self::STRIKE_LIMIT) {
            return 'banned';
        }
        $kind = self::classify((string)($server['HTTP_USER_AGENT'] ?? ''), (string)($server['HTTP_HOST'] ?? ''), $path);
        if ($kind !== null) {
            if ($useCounters && $kind !== 'ai') {
                $points = $kind === 'scanner' ? 3 : 1;
                for ($i = 0; $i < $points; $i++) {
                    $this->counter->hit('bot-strikes', $ip, self::STRIKE_LIMIT, self::STRIKE_WINDOW, $now);
                }
                if ($this->counter->count('bot-strikes', $ip, $now) >= self::STRIKE_LIMIT) {
                    self::log('IP bloqueado por uma hora: varredura de robô', 'BOT_IP_BANNED', $kind, $path);
                }
            }
            return $kind;
        }
        if (!$useCounters) {
            return null;
        }
        foreach (self::buckets($server, $path, $session) as [$key, $limit]) {
            if ($this->counter->hit('bot-rate|' . $key, $ip, $limit, self::WINDOW, $now)) {
                if ($this->counter->count('bot-rate|' . $key, $ip, $now) === $limit + 1) {
                    self::log('Excesso de pedidos em 5 minutos', 'BOT_RATE_LIMIT', explode(':', $key)[0], $path);
                }
                return 'limit:' . max(1, $this->counter->retryAfter('bot-rate|' . $key, $ip, $now));
            }
        }
        return null;
    }

    private static function log(string $message, string $code, string $kind, string $path): void
    {
        AppLogger::log('warning', $message, ['event_type' => 'bot_guard', 'code' => $code, 'kind' => $kind, 'path' => mb_substr($path, 0, 200), 'status' => 'resolved'], 'security');
    }

    private static function respond(string $verdict, string $path): void
    {
        $retry = str_starts_with($verdict, 'limit:') ? (int)substr($verdict, 6) : 0;
        $status = $retry > 0 ? 429 : ($verdict === 'probe' ? 404 : 403);
        if ($verdict === 'banned') {
            $retry = self::STRIKE_WINDOW;
        }
        http_response_code($status);
        header('Cache-Control: no-store');
        if ($retry > 0) {
            header('Retry-After: ' . $retry);
        }
        $text = match (true) {
            $status === 429 => 'Muitos pedidos em pouco tempo. Aguarde alguns minutos e tente de novo.',
            $status === 404 => 'Página não encontrada.',
            default => 'Acesso recusado.',
        };
        if (str_starts_with($path, '/api/')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => ['code' => $status === 429 ? 'too_many_requests' : ($status === 404 ? 'not_found' : 'forbidden'), 'message' => $text]], JSON_UNESCAPED_UNICODE);
            return;
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo $text;
    }
}

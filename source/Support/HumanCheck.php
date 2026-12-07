<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Prova de pessoa nos formulários abertos (ADR 0799): login do ERP/Studio/Help Desk/app web, senha esquecida,
 * pedido de proposta do site e mensagens da Central de Ajuda.
 *
 * Três camadas, nesta ordem:
 * 1. armadilha: um campo "site" escondido da pessoa (fora da tela, sem tab, sem leitor de tela). Robô que preenche
 *    todos os campos cai nele;
 * 2. tempo mínimo: o formulário guardou na sessão a hora em que foi aberto; enviado em menos de MIN_SECONDS, é robô
 *    (uma pessoa não lê, digita e envia em 1,5 s; gerenciador de senha também respeita o clique);
 * 3. Cloudflare Turnstile, quando TURNSTILE_SITE_KEY e TURNSTILE_SECRET_KEY estão no .env. Quase sempre invisível;
 *    a resposta é conferida no servidor a cada envio. Cloudflare fora do ar não tranca ninguém: passa e fica no log.
 *
 * O app nativo (React Native) não usa este formulário: lá valem os limites por conta e IP do LoginThrottle e a
 * trava geral do BotGuard.
 */
final class HumanCheck
{
    public const TRAP_FIELD = 'site_url';
    public const TOKEN_FIELD = 'cf-turnstile-response';
    public const MIN_SECONDS = 1.5;
    private const SESSION_KEY = 'humanCheckOpenedAt';
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** @var null|callable(string, array<string, string>): ?array */
    private $post;

    /** @param null|callable(string, array<string, string>): ?array $post troca a chamada HTTP nos testes */
    public function __construct(?callable $post = null, private ?string $siteKey = null, private ?string $secret = null)
    {
        $this->post = $post;
        $this->siteKey ??= (string)(getenv('TURNSTILE_SITE_KEY') ?: '');
        $this->secret ??= (string)(getenv('TURNSTILE_SECRET_KEY') ?: '');
    }

    public function turnstileEnabled(): bool
    {
        return $this->siteKey !== '' && $this->secret !== '';
    }

    /**
     * Campos que vão dentro do <form>, logo depois do csrf_input(). Marca na sessão a hora em que o formulário abriu.
     * $form: nome curto do formulário (login, forget, proposal, support).
     */
    public function fields(string $form): string
    {
        $form = self::formName($form);
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[self::SESSION_KEY][$form] = microtime(true);
        }
        $trap = '<div class="human-check-trap" aria-hidden="true" style="position:absolute!important;left:-10000px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important">'
            . '<label>Não preencha este campo<input type="text" name="' . self::TRAP_FIELD . '" value="" tabindex="-1" autocomplete="off"></label></div>';
        if (!$this->turnstileEnabled()) {
            return $trap;
        }
        $key = htmlspecialchars($this->siteKey, ENT_QUOTES, 'UTF-8');
        return $trap
            . '<div class="cf-turnstile human-check-turnstile" data-sitekey="' . $key . '" data-action="' . $form . '" data-language="pt-br" data-theme="light" data-size="flexible" data-appearance="interaction-only"></div>'
            . '<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>'
            // O token vale para um envio só: depois de cada envio (os formulários são por AJAX) pede um novo.
            . '<script>document.addEventListener("submit",function(){setTimeout(function(){if(window.turnstile){document.querySelectorAll(".human-check-turnstile").forEach(function(w){try{window.turnstile.reset(w)}catch(e){}})}},800)},true);</script>';
    }

    /**
     * Confere o envio. Devolve null quando passou ou a mensagem para a pessoa quando não passou.
     * @param array<string, mixed> $data
     */
    public function verify(array $data, string $form, ?string $ip = null, ?float $now = null): ?string
    {
        $form = self::formName($form);
        $now ??= microtime(true);
        $trap = $data[self::TRAP_FIELD] ?? '';
        if (!is_string($trap) || trim($trap) !== '') {
            return $this->refuse($form, 'trap');
        }
        $opened = $_SESSION[self::SESSION_KEY][$form] ?? null;
        if (is_numeric($opened) && $now - (float)$opened < self::MIN_SECONDS) {
            return $this->refuse($form, 'too_fast');
        }
        if (!$this->turnstileEnabled()) {
            return null;
        }
        $token = $data[self::TOKEN_FIELD] ?? '';
        if (!is_string($token) || $token === '' || strlen($token) > 2048) {
            return $this->refuse($form, 'turnstile_missing', 'Confirme que você não é um robô e tente de novo.');
        }
        $payload = ['secret' => (string)$this->secret, 'response' => $token];
        if ($ip !== null && $ip !== '') {
            $payload['remoteip'] = $ip;
        }
        $answer = ($this->post ?? [self::class, 'httpPost'])(self::VERIFY_URL, $payload);
        if ($answer === null) {
            // Cloudflare fora do ar: não tranca a equipe fora do sistema; os limites por conta e IP continuam valendo.
            AppLogger::log('warning', 'Turnstile sem resposta; envio aceito sem o desafio', ['event_type' => 'bot_check', 'code' => 'TURNSTILE_UNAVAILABLE', 'form' => $form], 'security');
            return null;
        }
        if (($answer['success'] ?? false) !== true) {
            return $this->refuse($form, 'turnstile_failed', 'Confirme que você não é um robô e tente de novo.');
        }
        return null;
    }

    /** Nome do formulário em letras e números (vai para o HTML e para a sessão). */
    public static function formName(string $form): string
    {
        $clean = (string)preg_replace('/[^a-z0-9_]/', '', strtolower($form));
        return $clean !== '' ? substr($clean, 0, 32) : 'form';
    }

    private function refuse(string $form, string $reason, string $message = 'Não foi possível enviar. Atualize a página e tente de novo.'): string
    {
        AppLogger::log('notice', 'Envio recusado pela proteção contra robôs', ['event_type' => 'bot_check', 'code' => 'BOT_' . strtoupper($reason), 'form' => $form, 'status' => 'resolved'], 'security');
        return $message;
    }

    /**
     * @param array<string, string> $payload
     * @return array<string, mixed>|null
     */
    private static function httpPost(string $url, array $payload): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
        ]);
        $body = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if (!is_string($body) || $status !== 200) {
            return null;
        }
        $json = json_decode($body, true);
        return is_array($json) ? $json : null;
    }
}

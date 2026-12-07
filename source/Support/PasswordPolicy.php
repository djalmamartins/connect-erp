<?php

declare(strict_types=1);

namespace Source\Support;

/**
 * Senha nova não pode ser uma das que os robôs testam primeiro (ADR 0799).
 *
 * Ataque de senhas em massa (credential stuffing) usa listas de senhas vazadas de outros sites. Duas conferências:
 * 1. lista curta, no próprio código, das senhas mais usadas no Brasil e de variações com o nome da Connect;
 * 2. Have I Been Pwned (k-anonimato): só os 5 primeiros caracteres do SHA-1 da senha saem do servidor; a senha e o
 *    hash inteiro nunca. Serviço fora do ar ou sem resposta em 3 s: a senha passa (não tranca a pessoa).
 * Na linha de comando e nos testes a consulta externa fica desligada (a lista curta continua valendo).
 */
final class PasswordPolicy
{
    public const BREACHED_MESSAGE = 'Esta senha aparece em vazamentos de dados na internet e é das primeiras que os robôs testam. Escolha outra.';

    private const COMMON = [
        '12345678', '123456789', '1234567890', '87654321', '11111111', '00000000', '12341234', '11223344', '01234567',
        'password', 'password1', 'senha123', 'senha1234', 'senha12345', 'mudar123', 'trocar123', 'abc12345', 'abcd1234',
        'qwerty123', 'qwertyuiop', 'asdfghjk', 'iloveyou', 'brasil123', 'flamengo', 'corinthians', 'palmeiras',
        'connect123', 'connect1234', 'connect2026', 'condominio', 'condominio123', 'sindico123', 'admin123', 'administrador',
    ];

    /** @var null|callable(string): ?string */
    private $fetch;

    /** @param null|callable(string): ?string $fetch devolve o corpo da faixa do HIBP (troca a chamada HTTP nos testes) */
    public function __construct(?callable $fetch = null, private ?bool $online = null)
    {
        $this->fetch = $fetch;
        $this->online ??= PHP_SAPI !== 'cli';
    }

    /** Mensagem para a pessoa quando a senha nova não serve; null quando serve. Hash já gravado não é conferido. */
    public function problem(string $password): ?string
    {
        if ($password === '' || !empty(password_get_info($password)['algo'])) {
            return null;
        }
        $plain = mb_strtolower(trim($password));
        if (in_array($plain, self::COMMON, true) || preg_match('/^(.)\1+$/u', $plain) === 1) {
            return self::BREACHED_MESSAGE;
        }
        return $this->breachCount($password) > 0 ? self::BREACHED_MESSAGE : null;
    }

    /** Quantas vezes a senha apareceu em vazamentos (0 = nenhuma ou serviço indisponível). */
    public function breachCount(string $password): int
    {
        if (!$this->online && $this->fetch === null) {
            return 0;
        }
        $sha1 = strtoupper(sha1($password));
        $body = ($this->fetch ?? [self::class, 'range'])(substr($sha1, 0, 5));
        if (!is_string($body)) {
            return 0;
        }
        $suffix = substr($sha1, 5);
        foreach (preg_split('/\r?\n/', $body) ?: [] as $line) {
            [$hash, $count] = array_pad(explode(':', trim($line), 2), 2, '0');
            if (hash_equals($suffix, strtoupper($hash))) {
                return (int)$count;
            }
        }
        return 0;
    }

    private static function range(string $prefix): ?string
    {
        if (!function_exists('curl_init') || preg_match('/^[0-9A-F]{5}$/', $prefix) !== 1) {
            return null;
        }
        $curl = curl_init('https://api.pwnedpasswords.com/range/' . $prefix);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            // Respostas com enchimento: o tamanho da resposta não revela a faixa pedida.
            CURLOPT_HTTPHEADER => ['Add-Padding: true', 'User-Agent: Connect-ERP-password-check'],
        ]);
        $body = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        return is_string($body) && $status === 200 ? $body : null;
    }
}

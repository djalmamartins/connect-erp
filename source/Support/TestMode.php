<?php

declare(strict_types=1);

namespace Source\Support;

use PDO;
use Source\Core\Connect;

/**
 * Modo de teste do sistema (ADR 0728): chaves de Studio › Configurações › Modo de teste.
 *
 * As chaves ficam no banco (erp_settings, condomínio NULL, prefixo "system."), nunca no .env: o site não tem permissão
 * de escrita no arquivo dos segredos, e o Docker passa variáveis por cima do .env. O .env continua como trava:
 *  - E-mail: fora de APP_ENV=production nada vai para endereço real, qualquer que seja a chave. Na produção, o envio
 *    real ainda exige ERP_MAIL_DELIVERY=production no .env; a chave da tela só escolhe entre teste e real dentro disso.
 *    Com o modo de teste ligado, todo e-mail (fila e envio direto) vai só para a caixa de teste, com [TESTE].
 *  - Push do morador e da equipe: a chave só desliga. Ligado, vale o .env (expo envia; log só registra).
 *  - Fila de e-mail: a chave pausa o envio da mail_queue; nada sai, nada se perde.
 * Chave nunca gravada = comportamento de antes (só o .env), para a hospedagem não mudar sozinha com a atualização.
 */
final class TestMode
{
    public const MAIL_TEST = 'system.mail_test_mode';
    public const MAIL_TO = 'system.mail_sandbox_to';
    public const MAIL_QUEUE = 'system.mail_queue_send';
    public const RESIDENT_PUSH = 'system.resident_push';
    public const TEAM_PUSH = 'system.team_push';
    /** NFS-e na produção de verdade (ADR 0764); desligada = produção restrita da Receita, o ambiente de teste. */
    public const NFSE_PRODUCTION = 'system.nfse_production';

    /** Chaves aceitas e o tipo. */
    public const KEYS = [self::MAIL_TEST => 'bool', self::MAIL_TO => 'email', self::MAIL_QUEUE => 'bool', self::RESIDENT_PUSH => 'bool', self::TEAM_PUSH => 'bool', self::NFSE_PRODUCTION => 'bool'];

    /** Mudanças que fazem algo sair de verdade: pedem digitar PRODUÇÃO e a senha. */
    public const REAL = [self::MAIL_TEST => false, self::RESIDENT_PUSH => true, self::TEAM_PUSH => true, self::NFSE_PRODUCTION => true];

    /** @var array<string, mixed>|null */
    private static ?array $cache = null;

    /**
     * Estado do e-mail (regra pura).
     *
     * @return array{mode:string, target:?string, box:?string, test:bool, real_allowed:bool, blocked:bool}
     *  mode: production (cada um recebe o seu), sandbox (tudo para a caixa de teste) ou log (avisos do ERP só no log);
     *  target: para onde o envio direto vai no lugar do destinatário (null = o destinatário);
     *  real_allowed: o servidor permite envio real (produção com ERP_MAIL_DELIVERY=production).
     */
    public static function mailState(string $appEnv, string $envDelivery, ?string $envBox, ?bool $studioTest, ?string $studioBox): array
    {
        $valid = static fn (?string $v): ?string => filter_var(trim((string)$v), FILTER_VALIDATE_EMAIL) ? trim((string)$v) : null;
        $box = $valid($studioBox) ?? $valid($envBox);
        $production = strtolower(trim($appEnv)) === 'production';
        $delivery = strtolower(trim($envDelivery));
        $realAllowed = $production && $delivery === 'production';
        if ($studioTest === true) {
            $mode = $box !== null ? 'sandbox' : 'log';
        } elseif ($studioTest === false && $realAllowed) {
            $mode = 'production';
        } elseif ($studioTest === false) {
            $mode = $box !== null ? 'sandbox' : 'log';
        } else {
            // Sem chave gravada: a regra de antes (ADR 0055/0656), só pelo .env.
            $mode = $realAllowed ? 'production' : (in_array($delivery, ['sandbox', 'production'], true) && $box !== null ? 'sandbox' : 'log');
        }
        // Envio direto (senha, boas-vindas, 2FA): no modo de teste vai à caixa; fora da produção, também, sempre que
        // houver caixa de teste, para nenhum e-mail do laboratório ir a um endereço real.
        $target = $mode === 'sandbox' || (!$production && $box !== null) ? $box : null;
        // Modo de teste pedido sem caixa válida: o envio direto é recusado, para não ir ao destinatário real.
        $blocked = $studioTest === true && $box === null;
        return ['mode' => $mode, 'target' => $target, 'box' => $box, 'test' => $mode !== 'production', 'real_allowed' => $realAllowed, 'blocked' => $blocked];
    }

    /** Estado do e-mail do processo atual (.env + chaves do Studio). */
    public static function mail(): array
    {
        $stored = self::stored();
        return self::mailState(defined('CONF_APP_ENV') ? (string)CONF_APP_ENV : 'production', (string)(getenv('ERP_MAIL_DELIVERY') ?: ''),
            getenv('ERP_MAIL_SANDBOX_TO') ?: null, isset($stored[self::MAIL_TEST]) ? (bool)$stored[self::MAIL_TEST] : null,
            isset($stored[self::MAIL_TO]) ? (string)$stored[self::MAIL_TO] : null);
    }

    /** A fila de e-mail pode ser enviada (a chave só pausa; padrão: envia). */
    public static function queueSends(): bool
    {
        return (bool)(self::stored()[self::MAIL_QUEUE] ?? true);
    }

    /** Modo efetivo do push (regra pura): a chave desligada força "log"; ligada, vale o .env. */
    public static function pushMode(string $envMode, ?bool $studio): string
    {
        $envMode = strtolower(trim($envMode)) ?: 'log';
        return $studio === false ? 'log' : $envMode;
    }

    /** Push do processo atual: 'resident' (CONNECT_RESIDENT_PUSH) ou 'team' (TEAM_PUSH_DELIVERY). */
    public static function push(string $which): string
    {
        [$env, $key] = $which === 'team' ? ['TEAM_PUSH_DELIVERY', self::TEAM_PUSH] : ['CONNECT_RESIDENT_PUSH', self::RESIDENT_PUSH];
        $stored = self::stored();
        return self::pushMode((string)(getenv($env) ?: 'log'), isset($stored[$key]) ? (bool)$stored[$key] : null);
    }

    /**
     * As notas fiscais vão para a produção de verdade? (regra pura) Só no servidor de produção e com a chave do Studio
     * ligada; em todo o resto, produção restrita (o ambiente de teste da Receita).
     */
    public static function nfseProductionState(string $appEnv, ?bool $studio): bool
    {
        return $appEnv === 'production' && $studio === true;
    }

    public static function nfseProduction(): bool
    {
        $stored = self::stored()[self::NFSE_PRODUCTION] ?? null;
        return self::nfseProductionState(defined('CONF_APP_ENV') ? (string)CONF_APP_ENV : 'development', is_bool($stored) ? $stored : null);
    }

    /** Valor conferido de uma chave (regra pura). */
    public static function normalize(string $key, mixed $value): bool|string
    {
        $type = self::KEYS[$key] ?? throw new \InvalidArgumentException('Chave desconhecida.');
        if ($type === 'bool') {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }
        $email = mb_strtolower(trim((string)$value));
        if ($email === '' || mb_strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Informe um e-mail válido para a caixa de teste.');
        }
        return $email;
    }

    /** A mudança faz algo sair de verdade (regra pura)? */
    public static function goesReal(string $key, bool|string $value): bool
    {
        return array_key_exists($key, self::REAL) && $value === self::REAL[$key];
    }

    /**
     * Chaves gravadas. Sem banco (ou tabela), devolve [] e vale só o .env.
     *
     * @return array<string, mixed>
     */
    public static function stored(?PDO $pdo = null): array
    {
        if ($pdo === null && self::$cache !== null) {
            return self::$cache;
        }
        $out = [];
        try {
            $pdo ??= Connect::getInstance();
            if ($pdo instanceof PDO) {
                $rows = $pdo->query("SELECT setting_key, value_json FROM erp_settings WHERE condominium_id IS NULL AND setting_key LIKE 'system.%'");
                foreach ($rows ? $rows->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
                    if (isset(self::KEYS[$row['setting_key']])) {
                        $out[(string)$row['setting_key']] = json_decode((string)$row['value_json'], true);
                    }
                }
            }
        } catch (\Throwable) {
            $out = [];
        }
        return self::$cache = $out;
    }

    /** Grava uma chave, com auditoria (quem muda e as regras de acesso ficam no controlador). */
    public static function save(PDO $pdo, int $userId, string $key, mixed $value): bool|string
    {
        $normalized = self::normalize($key, $value);
        $before = self::stored($pdo)[$key] ?? null;
        $pdo->prepare('INSERT INTO erp_settings (condominium_id, setting_key, value_json, updated_by) VALUES (NULL, :k, :v, :u)
            ON DUPLICATE KEY UPDATE value_json = VALUES(value_json), updated_by = VALUES(updated_by)')
            ->execute(['k' => $key, 'v' => json_encode($normalized, JSON_UNESCAPED_UNICODE), 'u' => $userId]);
        $mask = static fn (mixed $v): mixed => is_string($v) && $v !== '' ? MailSandbox::mask($v) : $v;
        Audit::record('update', 'system_test_mode', 0, ['key' => $key, 'value' => $mask($before)], ['key' => $key, 'value' => $mask($normalized)]);
        self::flush();
        return $normalized;
    }

    /** Esquece o que foi lido (depois de gravar, e nos testes). */
    public static function flush(): void
    {
        self::$cache = null;
    }
}

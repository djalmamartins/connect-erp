<?php

declare(strict_types=1);

namespace Source\Services;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Models\User;
use Source\Services\Erp\ErpSettings;
use Source\Support\MailSandbox;
use Source\Support\TestMode;

/**
 * Aba Studio › Configurações › Modo de teste (ADR 0728): o que a tela mostra e a troca de cada chave.
 *
 * Só quem tem system.manage (Admin global) vê e muda. A troca que faz algo sair de verdade (e-mail para as pessoas,
 * push nos celulares, notas fiscais) exige digitar PRODUÇÃO e a senha. Os bancos só aparecem: o sistema ainda não tem
 * a produção de nenhum banco (ADR 0156), e cada banco passa por homologação e aprovação antes.
 */
final class TestModeSettings
{
    public const CONFIRM_WORD = 'PRODUÇÃO';

    /** Nome curto da tela => chave gravada. */
    public const SWITCHES = [
        'mail_test' => TestMode::MAIL_TEST, 'mail_to' => TestMode::MAIL_TO, 'mail_queue' => TestMode::MAIL_QUEUE,
        'resident_push' => TestMode::RESIDENT_PUSH, 'team_push' => TestMode::TEAM_PUSH, 'nfse' => 'nfse.enabled', 'nfse_production' => TestMode::NFSE_PRODUCTION,
    ];

    /** Rótulo de cada banco na lista. */
    public const BANKS = ['inter' => 'Banco Inter', 'sicoob' => 'Sicoob', 'condoconta' => 'CondoConta', 'cora' => 'Cora', 'sandbox' => 'Simulador (sem banco)'];

    public function __construct(private PDO $pdo)
    {
    }

    /** A palavra digitada confere (regra pura): sem diferença de maiúscula e aceita sem acento. */
    public static function confirmed(string $typed): bool
    {
        $typed = mb_strtoupper(trim($typed));
        return $typed === self::CONFIRM_WORD || $typed === 'PRODUCAO';
    }

    /** Tudo que a aba mostra. */
    public function view(): array
    {
        TestMode::flush();
        $stored = TestMode::stored($this->pdo);
        $mail = TestMode::mail();
        $envPush = static fn (string $name): bool => strtolower(trim((string)(getenv($name) ?: 'log'))) === 'expo';
        return [
            'mail' => $mail + ['box_masked' => $mail['box'] !== null ? MailSandbox::mask($mail['box']) : null,
                'box_value' => (string)($stored[TestMode::MAIL_TO] ?? ''), 'box_from_env' => !isset($stored[TestMode::MAIL_TO]) && $mail['box'] !== null,
                'app_env' => defined('CONF_APP_ENV') ? (string)CONF_APP_ENV : 'production'],
            'queue' => TestMode::queueSends(),
            'resident_push' => ['on' => TestMode::push('resident') === 'expo', 'env' => $envPush('CONNECT_RESIDENT_PUSH')],
            'team_push' => ['on' => TestMode::push('team') === 'expo', 'env' => $envPush('TEAM_PUSH_DELIVERY')],
            'nfse' => ErpSettings::value($this->pdo, null, 'nfse.enabled') === true,
            // Ambiente das notas do condomínio (ADR 0764): produção restrita (teste da Receita) ou produção.
            'nfse_production' => TestMode::nfseProduction(),
            'nfse_production_allowed' => defined('CONF_APP_ENV') && CONF_APP_ENV === 'production',
            'banks' => $this->banks(),
        ];
    }

    /** Contas bancárias por banco (só leitura). @return list<array{adapter:string, label:string, accounts:int}> */
    public function banks(): array
    {
        $out = [];
        try {
            $rows = $this->pdo->query("SELECT adapter, COUNT(*) AS n FROM erp_bank_accounts GROUP BY adapter ORDER BY adapter")->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            $rows = [];
        }
        $counts = array_column($rows, 'n', 'adapter');
        foreach (['inter', 'sicoob', 'condoconta'] as $adapter) {
            $out[] = ['adapter' => $adapter, 'label' => self::BANKS[$adapter], 'accounts' => (int)($counts[$adapter] ?? 0)];
        }
        return $out;
    }

    /**
     * Troca uma chave. $confirm e $password só contam na troca que faz algo sair de verdade.
     *
     * @return string texto de sucesso para a tela
     */
    public function change(User $user, string $switch, mixed $value, string $confirm = '', string $password = ''): string
    {
        if (!$user->can('system.manage')) {
            throw new DomainException('Somente o Admin global muda o modo de teste.');
        }
        $key = self::SWITCHES[$switch] ?? throw new InvalidArgumentException('Chave desconhecida.');
        $mail = TestMode::mail();
        if ($key === 'nfse.enabled') {
            $on = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            if ($on) {
                $this->assertConfirmed($user, $confirm, $password);
            }
            (new ErpSettings($this->pdo))->set($user, null, 'nfse.enabled', $on);
            return $on ? 'Notas fiscais ligadas.' : 'Notas fiscais desligadas.';
        }
        $normalized = TestMode::normalize($key, $value);
        if ($key === TestMode::MAIL_TEST && $normalized === false && !$mail['real_allowed']) {
            throw new DomainException(defined('CONF_APP_ENV') && CONF_APP_ENV === 'production'
                ? 'Este servidor ainda não permite e-mail de verdade: falta ERP_MAIL_DELIVERY=production no .env da hospedagem (uma vez só).'
                : 'No laboratório os e-mails sempre vão para a caixa de teste. O envio de verdade só existe no servidor de produção.');
        }
        if ($key === TestMode::MAIL_TEST && $normalized === true && $mail['box'] === null) {
            throw new DomainException('Preencha a caixa de teste antes de ligar o modo de teste.');
        }
        if (in_array($key, [TestMode::RESIDENT_PUSH, TestMode::TEAM_PUSH], true) && $normalized === true
            && strtolower(trim((string)(getenv($key === TestMode::TEAM_PUSH ? 'TEAM_PUSH_DELIVERY' : 'CONNECT_RESIDENT_PUSH') ?: 'log'))) !== 'expo') {
            throw new DomainException('Este servidor não tem o envio de notificações ligado: falta ' . ($key === TestMode::TEAM_PUSH ? 'TEAM_PUSH_DELIVERY' : 'CONNECT_RESIDENT_PUSH') . '=expo no .env.');
        }
        if ($key === TestMode::NFSE_PRODUCTION && $normalized === true && !(defined('CONF_APP_ENV') && CONF_APP_ENV === 'production')) {
            throw new DomainException('No laboratório as notas ficam sempre na produção restrita da Receita (o ambiente de teste). A produção só existe no servidor de produção.');
        }
        if (TestMode::goesReal($key, $normalized)) {
            $this->assertConfirmed($user, $confirm, $password);
        }
        TestMode::save($this->pdo, (int)$user->id, $key, $normalized);
        return match ($key) {
            TestMode::MAIL_TEST => $normalized ? 'Modo de teste ligado: todo e-mail vai só para a caixa de teste.' : 'E-mails em produção: cada e-mail vai para quem deve receber.',
            TestMode::MAIL_TO => 'Caixa de teste salva.',
            TestMode::MAIL_QUEUE => $normalized ? 'Fila de e-mails ligada.' : 'Fila de e-mails pausada: nada sai até ligar de novo.',
            TestMode::NFSE_PRODUCTION => $normalized ? 'Notas fiscais em produção: valem de verdade na Receita.' : 'Notas fiscais na produção restrita (teste da Receita).',
            default => $normalized ? 'Notificações no celular ligadas.' : 'Notificações no celular desligadas: só ficam registradas.',
        };
    }

    private function assertConfirmed(User $user, string $confirm, string $password): void
    {
        if (!self::confirmed($confirm)) {
            throw new InvalidArgumentException('Para confirmar, digite PRODUÇÃO.');
        }
        $stmt = $this->pdo->prepare('SELECT password FROM users WHERE id = :id');
        $stmt->execute(['id' => (int)$user->id]);
        $hash = (string)$stmt->fetchColumn();
        if ($hash === '' || !password_verify($password, $hash)) {
            \Source\Support\Audit::record('update', 'system_test_mode', 0, null, ['denied' => 'senha incorreta']);
            throw new InvalidArgumentException('Senha incorreta.');
        }
    }
}

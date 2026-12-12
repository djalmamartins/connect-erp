<?php

declare(strict_types=1);

namespace Source\Services\Privacy;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Resident\ResidentProfile;
use Source\Services\SessionRevocation;
use Source\Support\Audit;
use Source\Support\TeamMembers;

/**
 * "Excluir minha conta" do morador (ADR 0835): exigência da App Store (regra 5.1.1(v)) e do Google Play (exclusão de
 * conta pelo app e por uma página na web), e direito do titular (LGPD art. 18, VI).
 *
 * O que some na hora, numa transação:
 * - a conta de acesso (users): nome vira "Conta excluída", e-mail, CPF, RG, telefones, nascimento e foto saem, a senha
 *   vira um valor aleatório e a conta fica inativa (ADR 0824). A linha fica, com id, porque a auditoria, os chamados e os
 *   registros do condomínio apontam para ela;
 * - o vínculo da conta com o cadastro de morador (erp_residents.user_id), papéis, liberações pessoais, acesso a
 *   condomínios, verificação em duas etapas, códigos de recuperação, pedidos de senha e avisos no celular;
 * - todas as sessões (celular e navegador) e a foto do perfil.
 *
 * O que fica, por obrigação legal ou do condomínio: o cadastro de proprietário/inquilino da unidade, contas a receber,
 * boletos, acordos, atas e registros da portaria. Para isso o pedido abre um chamado LGPD (categoria LGPD, 15 dias): a
 * equipe anonimiza o cadastro em Configurações > Dados pessoais quando a pessoa sair do condomínio (ADR 0330).
 *
 * Só para morador: conta da equipe da Connect (erp.access) e o usuário principal (id 1) são recusados.
 */
final class AccountClosure
{
    public const CONFIRM_WORD = 'EXCLUIR';
    public const CLOSED_NAME = 'Conta excluída';

    private PDO $pdo;

    public function __construct(?PDO $pdo = null, private ?PrivacyCenter $privacy = null, private ?ResidentProfile $profile = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /** E-mail que a conta recebe depois de excluída (regra pura): único por id e num domínio que não existe (RFC 2606). */
    public static function closedEmail(int $userId): string
    {
        return 'conta-excluida-' . $userId . '@excluida.invalid';
    }

    /** A palavra digitada confirma a exclusão? Aceita minúsculas e espaços em volta (regra pura). */
    public static function confirmed(mixed $word): bool
    {
        return is_string($word) && mb_strtoupper(trim($word)) === self::CONFIRM_WORD;
    }

    /**
     * Exclui a conta de quem está logado. Senha e a palavra EXCLUIR confirmam que é a própria pessoa e que ela quer.
     *
     * @param array<string, mixed> $link vínculo atual (condomínio e unidade vão no chamado LGPD)
     * @return array{deleted:true, protocol:?string}
     */
    public function close(User $user, array $link, mixed $password, mixed $confirm, string $channel): array
    {
        $userId = (int)($user->id ?? 0);
        if ($userId <= 1) {
            throw new DomainException('Esta conta não pode ser excluída por aqui.');
        }
        if (!self::confirmed($confirm)) {
            throw new InvalidArgumentException('Digite ' . self::CONFIRM_WORD . ' para confirmar.');
        }
        $hash = $this->value('SELECT password FROM users WHERE id = ?', $userId);
        if (!is_string($password) || $password === '' || $hash === null || !password_verify($password, $hash)) {
            throw new InvalidArgumentException('Senha incorreta.');
        }
        if ($this->value('SELECT 1 FROM users WHERE id = ? AND ' . TeamMembers::sql('users'), $userId) !== null) {
            throw new DomainException('Conta da equipe da Connect não é excluída pelo app. Fale com a administradora.');
        }

        // O chamado vem antes da anonimização: a equipe precisa saber de quem era o pedido para cuidar do cadastro.
        $protocol = null;
        try {
            $ticket = $this->privacy()->request($user, $link, 'exclusao', 'A pessoa excluiu a própria conta pelo ' . ($channel === 'celular' ? 'aplicativo' : 'portal')
                . ' em ' . date('d/m/Y H:i') . '. O acesso já foi apagado. Falta ver o cadastro de morador: anonimizar quando a pessoa sair do condomínio e não houver conta em aberto.');
            $protocol = $ticket['protocol'];
        } catch (\Throwable $error) {
            \Source\Support\AppLogger::exception($error, 'privacy', ['event_type' => 'account_closure_ticket_failed', 'user_id' => $userId]);
        }

        $this->pdo->beginTransaction();
        try {
            $this->anonymizeUser($userId);
            $this->pdo->prepare('UPDATE erp_residents SET user_id = NULL WHERE user_id = ?')->execute([$userId]);
            foreach (['access_user_roles', 'access_user_overrides', 'user_condominium_access', 'user_two_factor', 'user_recovery_codes',
                'user_password_resets', 'resident_push_tokens'] as $table) {
                $this->deleteFrom($table, $userId);
            }
            $this->pdo->prepare("UPDATE erp_resident_app_tokens SET revoked_at = NOW(), revoke_reason = 'account_closed' WHERE user_id = ? AND revoked_at IS NULL")
                ->execute([$userId]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        (new SessionRevocation($this->pdo))->revokeAll($userId);
        try {
            $this->profile()->forgetAccount($userId);
        } catch (\Throwable $error) {
            \Source\Support\AppLogger::log('warning', 'Foto do morador não apagada com a conta.', ['event_type' => 'resident_photo_orphan', 'user_id' => $userId]);
        }
        Audit::record('privacy.account_closed', 'users', $userId, null, ['channel' => $channel, 'protocol' => $protocol]);
        return ['deleted' => true, 'protocol' => $protocol];
    }

    /** Apaga os dados pessoais da linha de users. Só mexe nas colunas que esta instalação tem (módulos antigos variam). */
    private function anonymizeUser(int $userId): void
    {
        $values = [
            'first_name' => self::CLOSED_NAME, 'last_name' => '', 'email' => self::closedEmail($userId), 'document' => '', 'document_rg' => '',
            'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'forget' => null, 'genre' => 'uninformed', 'datebirth' => null,
            'photo' => null, 'doc_cpf' => null, 'doc_rg' => null, 'phone' => null, 'phone_cell' => null, 'phone_cell_whatsapp' => 0, 'send' => 0,
            'status' => \Source\Models\Auth::STATUS_INACTIVE, 'privacy' => 'reject', 'session_condo' => null,
        ];
        $existing = array_flip($this->columns('users'));
        $values = array_intersect_key($values, $existing);
        $set = implode(', ', array_map(static fn (string $column): string => "`{$column}` = :{$column}", array_keys($values)));
        $this->pdo->prepare("UPDATE users SET {$set} WHERE id = :id")->execute($values + ['id' => $userId]);
    }

    /** @return list<string> */
    private function columns(string $table): array
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            return array_column($this->pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC), 'name');
        }
        return $this->pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
    }

    private function deleteFrom(string $table, int $userId): void
    {
        try {
            $this->pdo->prepare('DELETE FROM `' . $table . '` WHERE user_id = ?')->execute([$userId]);
        } catch (\PDOException $error) {
            // Tabela de um módulo que esta instalação ainda não tem (42S02): nada a apagar. Outro erro desfaz tudo.
            if ($error->getCode() !== '42S02' && !str_contains($error->getMessage(), 'no such table')) {
                throw $error;
            }
        }
    }

    private function value(string $sql, int $userId): ?string
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId]);
        $value = $stmt->fetchColumn();
        return $value === false || $value === null ? null : (string)$value;
    }

    private function privacy(): PrivacyCenter
    {
        return $this->privacy ??= new PrivacyCenter($this->pdo);
    }

    private function profile(): ResidentProfile
    {
        return $this->profile ??= new ResidentProfile($this->pdo);
    }
}

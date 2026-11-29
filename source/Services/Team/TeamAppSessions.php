<?php

declare(strict_types=1);

namespace Source\Services\Team;

use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Erp\PartnerAccess;
use Source\Services\LoginThrottle;
use Source\Services\Resident\ResidentAppSessions;
use Source\Services\Resident\ResidentTwoFactor;
use Source\Services\TwoFactorService;
use Source\Support\Access;

/**
 * Sessões dos apps da equipe no celular (SAC e Meu Dia, ADR 0660). Mesma regra do app do morador (ADR 0303):
 * e-mail ou CPF e senha, mesmo limite de tentativas, 2FA por desafio de uso único, token Bearer de 256 bits guardado
 * só como sha256, 90 dias, cai com 30 dias sem uso e com o logout global. Diferenças: o público é 'team' e só entra
 * quem tem erp.access (a mesma regra da API da equipe). 2FA obrigatório e não configurado = 409 (configurar na web).
 */
final class TeamAppSessions
{
    public const REFUSAL = ['code' => 'not_team', 'message' => 'Esta conta não tem acesso ao ERP. Fale com a administração.'];

    /**
     * Equipe = erp.access e algum papel além do da imobiliária. O erp_partner também tem erp.access (consulta só
     * leitura no ERP, ADR 0111), mas não é equipe: não entra no SAC, no Meu Dia nem nos outros apps (ADR 0717).
     */
    public static function isTeam(User $user, PDO $pdo): bool
    {
        if (!Access::can('erp.access', $user)) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT r.slug FROM access_user_roles ur JOIN access_roles r ON r.id = ur.role_id WHERE ur.user_id = ?');
        $stmt->execute([(int)$user->id]);
        return self::hasStaffRole(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** Sem papel nenhum vale o nível antigo (Access::can já decidiu); só com papéis de imobiliária fica de fora. */
    public static function hasStaffRole(array $slugs): bool
    {
        return $slugs === [] || array_diff($slugs, [PartnerAccess::PARTNER_ROLE]) !== [];
    }

    public static function make(?PDO $pdo = null, ?callable $isTeam = null): ResidentAppSessions
    {
        $pdo ??= Connect::getInstance();
        return new ResidentAppSessions(
            $pdo,
            new TwoFactorService($pdo),
            new LoginThrottle($pdo),
            $isTeam ?? static fn (User $user): bool => self::isTeam($user, $pdo),
            static fn (int $userId): bool => ResidentTwoFactor::enforcedFor($userId, $pdo),
            'team',
            self::REFUSAL,
        );
    }
}

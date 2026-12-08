<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\PartnerAccess;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\ResidentInvitations;
use Source\Services\Erp\ResidentPortalPermissions;
use Source\Support\Access;
use Source\Support\Erp\CondominiumContext;

/**
 * Telas de acesso de imobiliárias e moradores (ADR 0147, sobre o ADR 0090), lidas no servidor pelos mesmos
 * serviços da API (Controllers/Api/V1/AccessAdmin):
 *  - AP-148 Usuários de imobiliárias: imobiliárias com os usuários e os condomínios concedidos; cadastrar,
 *    desativar, vincular usuário comum, conceder e revogar condomínio, desvincular;
 *  - AP-152 Criação de usuários para moradores: convites do condomínio e o convite em lote (exige também
 *    erp.residents.view, como na API);
 *  - AP-153 Permissões de Moradores: a matriz do portal do morador do condomínio, tudo ligado por padrão (ADR 0769).
 * Ver exige erp.access_admin.view; mudar, erp.access_admin.manage. O convite (AP-152) é da equipe que cuida dos
 * moradores (ADR 0769): ver e enviar pedem erp.residents.manage, como as boas-vindas da lista (ADR 0710), e quem
 * pode também cadastra o morador ali mesmo. E-mail, telefone e documento chegam
 * mascarados. Sem banco ou sem permissão, accessReady false = a tela segue com a demonstração.
 */
final class AccessScreens
{
    public const PAGES = ['AP-148' => 'partners', 'AP-152' => 'invitations', 'AP-153' => 'portal'];
    public const EXTRA_PERMISSION = ['AP-152' => 'erp.residents.view'];
    public const INVITATION_STATUS = ['pending' => ['Aguardando aceite', 'warning'], 'accepted' => ['Aceito', 'success'], 'revoked' => ['Revogado', 'plain'],
        'expired' => ['Vencido', 'danger']];
    public const RELATIONSHIPS = ['owner' => 'Proprietário', 'tenant' => 'Inquilino', 'resident' => 'Morador', 'financial' => 'Responsável financeiro'];

    /** @return array<string, string> */
    public static function pagePermissions(): array
    {
        return ['AP-148' => 'erp.access_admin.view', 'AP-152' => self::INVITE_PERMISSION, 'AP-153' => 'erp.access_admin.view'];
    }

    /** ADR 0769 (Djalma, 06/12/2026): Operador e Gerente convidam moradores; antes só o Administrador global via a tela. */
    public const INVITE_PERMISSION = 'erp.residents.manage';

    /** @return array<string, mixed> */
    public function data(User $user, string $id): array
    {
        $kind = self::PAGES[$id] ?? null;
        $extra = self::EXTRA_PERMISSION[$id] ?? null;
        $view = self::pagePermissions()[$id] ?? 'erp.access_admin.view';
        if ($kind === null || Connect::databaseDisabled() || !Access::can($view, $user) || ($extra !== null && !Access::can($extra, $user))) {
            return ['accessReady' => false];
        }
        $context = CondominiumContext::id();
        $canManage = $kind === 'invitations' ? Access::can(self::INVITE_PERMISSION, $user) : Access::can('erp.access_admin.manage', $user);
        $data = ['accessReady' => false, 'accessKind' => $kind, 'accessContext' => $context, 'accessError' => null,
            'accessNeedsCondo' => $kind !== 'partners' && $context === null, 'canManageAccess' => $canManage,
            'canCreateResident' => $kind === 'invitations' && Access::can('erp.residents.manage', $user), 'residentUnits' => []];
        try {
            $pdo = Connect::getInstance();
            if ($kind === 'partners') {
                $data['agencies'] = (new PartnerAccess())->listAgencies($user);
                $data['scopeCondominiums'] = array_column((new CondominiumScope($pdo))->allowed($user), 'name', 'id');
                $data['eligibleUsers'] = $data['canManageAccess'] ? (new PartnerAccess($pdo))->eligibleUsers((int)$user->id) : [];
            } elseif ($context !== null) {
                try {
                    if ($kind === 'invitations') {
                        $data['invitations'] = (new ResidentInvitations())->list($user, $context);
                        $data['invitableResidents'] = (new ResidentInvitations($pdo))->residents($context);
                        if ($data['canCreateResident']) {
                            $data['residentUnits'] = array_values(array_filter((new RegistryService($pdo))->units($user), static fn (array $u): bool => $u['condominium_id'] === $context));
                        }
                    } else {
                        $data['portalMatrix'] = (new ResidentPortalPermissions())->matrix($user, $context);
                    }
                } catch (CondominiumAccessDenied | RegistryNotFound) {
                    $data['accessError'] = 'Condomínio não encontrado no seu escopo.';
                }
            }
        } catch (\Throwable $error) {
            \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'access_screen_failed', 'page' => $id]);
            return ['accessReady' => false];
        }
        $data['accessReady'] = true;
        return $data;
    }

    /** Nome dos condomínios de uma lista de ids (regra pura); id fora do mapa some. @param array<int, string> $names */
    public static function condominiumNames(array $ids, array $names): array
    {
        return array_values(array_filter(array_map(static fn (int $id): ?string => $names[$id] ?? null, $ids), static fn (?string $n): bool => $n !== null));
    }
}

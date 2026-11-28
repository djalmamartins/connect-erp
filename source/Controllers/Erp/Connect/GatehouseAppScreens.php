<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DomainException;
use InvalidArgumentException;
use Source\Core\Connect;
use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\GatehouseAppAccess;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Erp\CondominiumContext;
use Source\Support\Message;

/**
 * ERP v1 — App da portaria (Portaria › App da portaria, CN-014, ADR 0696).
 *
 * GET  /operacional/app-da-portaria                         aparelhos e porteiros do condomínio da barra superior
 * POST /operacional/app-da-portaria/aparelhos               novo aparelho: mostra o código de ativação uma vez (24 h)
 * POST /operacional/app-da-portaria/aparelhos/{id}/desligar desliga o aparelho (o turno aberto cai na hora)
 * POST /operacional/app-da-portaria/porteiros               porteiro novo com PIN de 4 números
 * POST /operacional/app-da-portaria/porteiros/{id}/pin      troca o PIN e destrava
 * POST /operacional/app-da-portaria/porteiros/{id}/situacao ativa ou desativa o porteiro
 * Tudo com CSRF e padrão PRG, pelo GatehouseAppAccess. Permissões: erp.access + erp.gatehouse_app.view (+ .manage).
 */
final class GatehouseAppScreens extends Controller
{
    public const PAGE_ID = 'CN-014';
    public const ROUTE = '/operacional/app-da-portaria';
    private const CODE_KEY = 'gatehouseActivationCode';

    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    public function index(): void
    {
        $user = $this->guard('view');
        if ($user === null) {
            return;
        }
        $session = new Session();
        $code = $_SESSION[self::CODE_KEY] ?? null;
        unset($_SESSION[self::CODE_KEY]);
        $context = CondominiumContext::id();
        $data = ['gatehouseApp' => null, 'gatehouseContext' => $context, 'gatehouseError' => null, 'gatehouseCode' => is_array($code) ? $code : null,
            'canManage' => Access::can('erp.gatehouse_app.manage', $user), 'flash' => $session->flash()];
        if ($context !== null && !Connect::databaseDisabled()) {
            try {
                $data['gatehouseApp'] = (new GatehouseAppAccess())->overview($user, $context);
            } catch (CondominiumAccessDenied) {
                $data['gatehouseError'] = 'Condomínio não encontrado no seu escopo.';
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'gatehouse_app_screen_failed']);
                $data['gatehouseError'] = 'Não foi possível carregar agora. Tente de novo em instantes.';
            }
        }
        header('Cache-Control: no-store, private');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        echo $this->view->render('pages/operational/gatehouse-app', (new Panel())->layoutData($user, self::PAGE_ID, $data));
    }

    public function createDevice(array $data): void
    {
        $this->post($data, function (GatehouseAppAccess $service, User $user, int $condominiumId) use ($data): string {
            $made = $service->createDevice($user, $condominiumId, $data['label'] ?? null, $data['gatehouse_id'] ?? null);
            $_SESSION[self::CODE_KEY] = ['code' => $made['code'], 'expires_at' => $made['expires_at'], 'device_id' => $made['id']];
            return 'Aparelho criado. Digite o código no app Portaria do tablet.';
        });
    }

    public function revokeDevice(array $data): void
    {
        $this->post($data, function (GatehouseAppAccess $service, User $user) use ($data): string {
            $service->revokeDevice($user, self::id($data));
            return 'Aparelho desligado. O app dele volta para a tela de ativação.';
        });
    }

    public function createStaff(array $data): void
    {
        $this->post($data, function (GatehouseAppAccess $service, User $user, int $condominiumId) use ($data): string {
            $service->createStaff($user, $condominiumId, $data['name'] ?? null, $data['pin'] ?? null);
            return 'Porteiro cadastrado. Ele já aparece em "Quem está no turno?" no app.';
        });
    }

    public function resetPin(array $data): void
    {
        $this->post($data, function (GatehouseAppAccess $service, User $user) use ($data): string {
            $service->resetPin($user, self::id($data), $data['pin'] ?? null);
            return 'PIN trocado. Passe o PIN novo só para o porteiro.';
        });
    }

    public function setStatus(array $data): void
    {
        $this->post($data, function (GatehouseAppAccess $service, User $user) use ($data): string {
            $active = ($data['status'] ?? '') === 'active';
            $service->setStaffStatus($user, self::id($data), $active);
            return $active ? 'Porteiro ativado.' : 'Porteiro desativado. Ele não entra mais no app.';
        });
    }

    private function post(array $data, callable $action): void
    {
        $user = $this->guard('manage');
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Tente de novo.')->flash();
            redirect(erp_url(self::ROUTE));
            return;
        }
        $context = CondominiumContext::id();
        try {
            if ($context === null) {
                throw new DomainException('Escolha o condomínio na barra superior.');
            }
            (new Message())->success($action(new GatehouseAppAccess(), $user, $context))->flash();
        } catch (InvalidArgumentException | DomainException $exception) {
            (new Message())->warning(htmlspecialchars($exception->getMessage(), ENT_QUOTES))->flash();
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            (new Message())->error('Não encontrado no seu escopo de condomínios.')->flash();
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'gatehouse_app_action_failed']);
            (new Message())->error('Não foi possível gravar agora. Tente de novo em instantes.')->flash();
        }
        redirect(erp_url(self::ROUTE));
    }

    private static function id(array $data): int
    {
        return (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    private function guard(string $action): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.gatehouse_app.view', $user) || ($action === 'manage' && !Access::can('erp.gatehouse_app.manage', $user))) {
            http_response_code(403);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, self::PAGE_ID, [
                'stateCode' => 403, 'stateTitle' => 'Acesso negado', 'withNavigation' => true,
                'stateMessage' => $action === 'manage' ? 'Você pode ver os aparelhos da portaria, mas não alterar.' : 'Você não tem permissão para o app da portaria.',
            ], 'Acesso negado'));
            return null;
        }
        return $user;
    }
}

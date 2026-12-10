<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DateTimeImmutable;
use Source\Core\Connect;
use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\EmployeeVacationError;
use Source\Services\Erp\EmployeeVacations;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Erp\CondominiumContext;
use Source\Support\Message;

/**
 * ERP v1 — Férias dos funcionários (Operacional › Rotina, CN-027, ADR 0809).
 *
 * Funcionários do condomínio da barra superior (ou de todos do escopo) com o período aquisitivo, o concessivo e o
 * vencimento de cada um, as férias marcadas e o que falta: marcar, avisar (30 dias antes) e pagar (2 dias antes). Toda
 * ação é POST com CSRF e padrão PRG, pelo mesmo serviço da API /api/v1/employee-vacations. O aviso de férias para o
 * funcionário assinar sai pronto para imprimir (/operacional/ferias/{id}/aviso). Permissões: erp.vacations.view e .manage.
 */
final class VacationScreens extends Controller
{
    public const PAGE_ID = 'CN-027';
    public const ROUTE = EmployeeVacations::ROUTE;

    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    /** GET /operacional/ferias  (?funcionario=ID&periodo=AAAA-MM-DD abre o formulário de marcar) */
    public function index(): void
    {
        $user = $this->guard('view');
        if ($user === null) {
            return;
        }
        $data = ['vacationCondo' => CondominiumContext::id(), 'vacationData' => null, 'vacationError' => null,
            'vacationForm' => self::form($_GET), 'canManage' => Access::can('erp.vacations.manage', $user), 'flash' => (new Session())->flash()];
        if (!Connect::databaseDisabled()) {
            try {
                $data['vacationData'] = (new EmployeeVacations())->overview($user, $data['vacationCondo']);
            } catch (EmployeeVacationError $error) {
                $data['vacationError'] = $error->getMessage();
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'vacation_screen_failed']);
                $data['vacationError'] = 'Não foi possível carregar as férias agora. Tente de novo em instantes.';
            }
        }
        self::headers();
        echo $this->view->render('pages/vacations/index', (new Panel())->layoutData($user, self::PAGE_ID, $data));
    }

    /** GET /operacional/ferias/{id}/aviso — aviso de férias para imprimir e o funcionário assinar (CLT art. 135). */
    public function notice(array $data): void
    {
        $user = $this->guard('view');
        if ($user === null) {
            return;
        }
        try {
            $vacation = (new EmployeeVacations())->find($user, (int)($data['id'] ?? 0));
        } catch (EmployeeVacationError) {
            http_response_code(404);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, self::PAGE_ID, [
                'stateCode' => 404, 'stateTitle' => 'Férias não encontradas', 'withNavigation' => true, 'stateMessage' => 'Estas férias não estão no seu escopo.'], 'Férias não encontradas'));
            return;
        }
        if ($vacation['kind'] !== 'scheduled' || $vacation['status'] !== 'active') {
            redirect(erp_url(self::ROUTE));
            return;
        }
        self::headers();
        echo $this->view->render('pages/vacations/notice-document', ['vacation' => $vacation]);
    }

    /** POST /operacional/ferias/marcar (funcionario, periodo, inicio, dias, vender, faltas, obs) */
    public function store(array $data): void
    {
        $this->post($data, function (EmployeeVacations $service, User $user) use ($data): string {
            $result = $service->schedule($user, ['employee_id' => $data['funcionario'] ?? 0, 'accrual_start' => $data['periodo'] ?? null,
                'starts_on' => $data['inicio'] ?? null, 'days' => $data['dias'] ?? 0, 'sold_days' => ($data['vender'] ?? '') === '' ? 0 : $data['vender'],
                'absences' => ($data['faltas'] ?? '') === '' ? 0 : $data['faltas'], 'notes' => $data['obs'] ?? null]);
            $v = $result['vacation'];
            return 'Férias marcadas: ' . date('d/m/Y', (int)strtotime($v['starts_on'])) . ' a ' . date('d/m/Y', (int)strtotime($v['ends_on']))
                . '. Aviso por escrito até ' . date('d/m/Y', (int)strtotime($v['notice_deadline'])) . ' e pagamento até ' . date('d/m/Y', (int)strtotime($v['payment_deadline'])) . '.'
                . ($result['warnings'] !== [] ? ' Atenção: ' . implode(' ', $result['warnings']) : '');
        }, (int)($data['funcionario'] ?? 0));
    }

    /** POST /operacional/ferias/anteriores (funcionario, periodo) — período tirado antes do sistema. */
    public function previous(array $data): void
    {
        $this->post($data, function (EmployeeVacations $service, User $user) use ($data): string {
            $service->previous($user, ['employee_id' => $data['funcionario'] ?? 0, 'accrual_start' => $data['periodo'] ?? null]);
            return 'Período lançado como tirado antes do sistema.';
        }, (int)($data['funcionario'] ?? 0));
    }

    /** POST /operacional/ferias/{id}/aviso (data) — o funcionário recebeu e assinou o aviso. */
    public function noticeGiven(array $data): void
    {
        $this->post($data, function (EmployeeVacations $service, User $user) use ($data): string {
            $r = $service->notice($user, (int)($data['id'] ?? 0), $data['data'] ?? null);
            return 'Aviso registrado. O alerta do Meu Dia sai sozinho.' . ($r['warnings'] !== [] ? ' Atenção: ' . implode(' ', $r['warnings']) : '');
        }, (int)($data['funcionario'] ?? 0));
    }

    /** POST /operacional/ferias/{id}/pagamento (data) */
    public function paid(array $data): void
    {
        $this->post($data, function (EmployeeVacations $service, User $user) use ($data): string {
            $r = $service->payment($user, (int)($data['id'] ?? 0), $data['data'] ?? null);
            return 'Pagamento registrado.' . ($r['warnings'] !== [] ? ' Atenção: ' . implode(' ', $r['warnings']) : '');
        }, (int)($data['funcionario'] ?? 0));
    }

    /** POST /operacional/ferias/{id}/cancelar (motivo) */
    public function cancel(array $data): void
    {
        $this->post($data, function (EmployeeVacations $service, User $user) use ($data): string {
            $service->cancel($user, (int)($data['id'] ?? 0), $data['motivo'] ?? '');
            return 'Férias canceladas. O registro continua guardado com o motivo.';
        }, (int)($data['funcionario'] ?? 0));
    }

    /** Formulário de marcar aberto pela URL (regra pura): ?funcionario=ID&periodo=AAAA-MM-DD. */
    public static function form(array $query): ?array
    {
        $employee = filter_var($query['funcionario'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $period = \Source\Services\Erp\EmployeeVacationRules::date($query['periodo'] ?? null);
        return $employee === false || $employee === null || $period === null ? null : ['employee_id' => (int)$employee, 'accrual_start' => $period];
    }

    /** @param callable(EmployeeVacations, User): string $action */
    private function post(array $data, callable $action, int $employeeId = 0): void
    {
        $back = erp_url(self::ROUTE) . ($employeeId > 0 ? '#funcionario-' . $employeeId : '');
        $user = $this->guard('manage');
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Tente de novo.')->flash();
            redirect($back);
            return;
        }
        try {
            (new Message())->success($action(new EmployeeVacations(), $user))->flash();
        } catch (EmployeeVacationError $error) {
            (new Message())->warning($error->getMessage())->flash();
            if ($error->errorCode === 'validation_failed' && isset($data['funcionario'], $data['periodo']) && ($data['inicio'] ?? null) !== null) {
                $back = erp_url(self::ROUTE) . '?' . http_build_query(['funcionario' => (int)$data['funcionario'], 'periodo' => (string)$data['periodo']]) . '#marcar';
            }
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'vacation_action_failed']);
            (new Message())->error('Não foi possível concluir agora. Tente de novo em instantes.')->flash();
        }
        redirect($back);
    }

    private static function headers(): void
    {
        header('Cache-Control: no-store, private');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
    }

    private function guard(string $action): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.vacations.view', $user) || ($action === 'manage' && !Access::can('erp.vacations.manage', $user))) {
            http_response_code(403);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, self::PAGE_ID, [
                'stateCode' => 403, 'stateTitle' => 'Acesso negado', 'withNavigation' => true,
                'stateMessage' => $action === 'manage' ? 'Você pode consultar as férias, mas não marcar nem mudar.' : 'Você não tem permissão para ver as férias dos funcionários.',
            ], 'Acesso negado'));
            return null;
        }
        return $user;
    }

    /** Hoje (para a tela). */
    public static function today(): string
    {
        return (new DateTimeImmutable('today'))->format('Y-m-d');
    }
}

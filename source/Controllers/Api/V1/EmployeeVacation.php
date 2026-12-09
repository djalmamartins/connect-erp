<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\EmployeeVacationError;
use Source\Services\Erp\EmployeeVacations as Service;
use Source\Support\Access;
use Source\Support\AppLogger;

/**
 * Férias dos funcionários dos condomínios (CN-027, ADR 0809). erp.vacations.view para ver, .manage para mudar; CSRF pelo
 * ApiAuthenticated. Fora do escopo = 404; regra da CLT recusada = 422 (nada é gravado), com errors[].
 *  GET  /api/v1/employee-vacations?condominium_id=          funcionários com os períodos e as férias (sem = todos do escopo)
 *  POST /api/v1/employee-vacations                          {employee_id, accrual_start, starts_on, days, sold_days?, absences?, notes?}
 *  POST /api/v1/employee-vacations/previous                 {employee_id, accrual_start, notes?}  período tirado antes do sistema
 *  GET  /api/v1/employee-vacations/{id}
 *  POST /api/v1/employee-vacations/{id}/notice              {notice_on}   aviso por escrito entregue (CLT art. 135)
 *  POST /api/v1/employee-vacations/{id}/payment             {paid_on}     férias + 1/3 pagas (CLT art. 145)
 *  POST /api/v1/employee-vacations/{id}/cancel              {reason}
 */
final class EmployeeVacation
{
    public function index(): void
    {
        $this->run('view', function (Service $s, User $u): array {
            $id = filter_var($_GET['condominium_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            return [200, ['data' => $s->overview($u, $id === false || $id === null ? null : (int)$id)]];
        });
    }

    public function store(): void
    {
        $this->run('manage', fn (Service $s, User $u): array => [201, ['data' => $s->schedule($u, self::body())]]);
    }

    public function previous(): void
    {
        $this->run('manage', fn (Service $s, User $u): array => [201, ['data' => $s->previous($u, self::body())]]);
    }

    public function show(array $data): void
    {
        $this->run('view', fn (Service $s, User $u): array => [200, ['data' => $s->find($u, (int)($data['id'] ?? 0))]]);
    }

    public function notice(array $data): void
    {
        $this->run('manage', fn (Service $s, User $u): array => [200, ['data' => $s->notice($u, (int)($data['id'] ?? 0), self::body()['notice_on'] ?? null)]]);
    }

    public function payment(array $data): void
    {
        $this->run('manage', fn (Service $s, User $u): array => [200, ['data' => $s->payment($u, (int)($data['id'] ?? 0), self::body()['paid_on'] ?? null)]]);
    }

    public function cancel(array $data): void
    {
        $this->run('manage', fn (Service $s, User $u): array => [200, ['data' => $s->cancel($u, (int)($data['id'] ?? 0), self::body()['reason'] ?? '')]]);
    }

    private static function body(): array
    {
        $json = json_decode((string)file_get_contents('php://input'), true);
        return is_array($json) ? $json : $_POST;
    }

    /** @param callable(Service, User): array{0:int, 1:array} $action */
    private function run(string $ability, callable $action): void
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.vacations.view', $user) || ($ability === 'manage' && !Access::can('erp.vacations.manage', $user))) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sua conta não tem permissão para as férias dos funcionários.']]);
            return;
        }
        header('Cache-Control: no-store, private');
        try {
            [$status, $body] = $action(new Service(), $user);
            JsonResponse::send($status, $body);
        } catch (EmployeeVacationError $error) {
            JsonResponse::send($error->status, ['error' => ['code' => $error->errorCode, 'message' => $error->getMessage()] + $error->extra]);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'vacation_api_failed']);
            JsonResponse::send(500, ['error' => ['code' => 'server_error', 'message' => 'Não foi possível concluir agora. Tente de novo.']]);
        }
    }
}

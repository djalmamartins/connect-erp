<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\TimeClock as Service;
use Source\Services\Erp\TimeClockError;
use Source\Support\Access;
use Source\Support\AppLogger;

/**
 * Ponto dos funcionários para o gestor (ADR 0697), com a sessão do ERP (ou o token da equipe). erp.time_clock.view
 * para ver, .manage para ativar celular, aprovar ajuste, escritório e QR. condominium_id = funcionários do condomínio;
 * sem ele = equipe da Connect (só acesso global). Fora do escopo = 404.
 *  POST /api/v1/time-clock/manual-adjustments  (gestor inclui, corrige ou desconsidera batida; ADR 0719)
 *  GET  /api/v1/time-clock/workers?condominium_id=
 *  GET  /api/v1/time-clock/mirror?type=employee|team&id=&month=AAAA-MM
 *  POST /api/v1/time-clock/devices          {type, id}           -> código de ativação (mostrado uma vez)
 *  POST /api/v1/time-clock/devices/{id}/revoke
 *  GET  /api/v1/time-clock/adjustments?condominium_id=&status=pending|approved|rejected|all
 *  POST /api/v1/time-clock/adjustments/{id}/decide  {approve: bool, note?}
 *  GET  /api/v1/time-clock/offices          POST /api/v1/time-clock/offices {id?, name, latitude, longitude, radius_m, active}
 *  GET  /api/v1/time-clock/qr?condominium_id=&renew=1           -> conteúdo do QR da portaria (renew troca, POST)
 */
final class TimeClock
{
    public function workers(): void
    {
        $this->run('view', fn (Service $s, User $u): array => [200, ['data' => $s->workers($u, self::condo($_GET))]]);
    }

    public function mirror(): void
    {
        $this->run('view', fn (Service $s, User $u): array => [200, ['data' => $s->mirrorFor($u, (string)($_GET['type'] ?? ''), (int)($_GET['id'] ?? 0), $_GET['month'] ?? null)]]);
    }

    public function issue(): void
    {
        $this->run('manage', function (Service $s, User $u): array {
            $body = self::body();
            return [201, ['data' => $s->issueActivation($u, (string)($body['type'] ?? ''), (int)($body['id'] ?? 0))]];
        });
    }

    /** POST /api/v1/time-clock/manual-adjustments {type, id, kind: include|correct|disregard, punch_id?, punched_at?, reason} (ADR 0719) */
    public function manualAdjust(): void
    {
        $this->run('manage', function (Service $s, User $u): array {
            $body = self::body();
            return [201, ['data' => $s->adjustByManager($u, (string)($body['type'] ?? ''), (int)($body['id'] ?? 0), [
                'kind' => (string)($body['kind'] ?? ''), 'punch_id' => (int)($body['punch_id'] ?? 0),
                'punched_at' => (string)($body['punched_at'] ?? ''), 'reason' => (string)($body['reason'] ?? ''),
            ])]];
        });
    }

    public function revoke(array $data): void
    {
        $this->run('manage', function (Service $s, User $u) use ($data): array {
            $s->revokeDevice($u, (int)($data['id'] ?? 0));
            return [200, ['data' => ['revoked' => true]]];
        });
    }

    public function adjustments(): void
    {
        $status = (string)($_GET['status'] ?? 'pending');
        $this->run('view', fn (Service $s, User $u): array => [200, ['data' => $s->adjustments($u, self::condo($_GET), in_array($status, ['pending', 'approved', 'rejected'], true) ? $status : null)]]);
    }

    public function decide(array $data): void
    {
        $this->run('manage', function (Service $s, User $u) use ($data): array {
            $body = self::body();
            return [200, ['data' => $s->decide($u, (int)($data['id'] ?? 0), filter_var($body['approve'] ?? false, FILTER_VALIDATE_BOOL), isset($body['note']) ? (string)$body['note'] : null)]];
        });
    }

    public function offices(): void
    {
        $this->run('view', fn (Service $s, User $u): array => [200, ['data' => $s->offices($u)]]);
    }

    public function saveOffice(): void
    {
        $this->run('manage', fn (Service $s, User $u): array => [200, ['data' => ['id' => $s->saveOffice($u, self::body())]]]);
    }

    public function qr(): void
    {
        $this->run('view', fn (Service $s, User $u): array => [200, ['data' => $s->qrFor($u, (int)($_GET['condominium_id'] ?? 0))]]);
    }

    public function renewQr(): void
    {
        $this->run('manage', function (Service $s, User $u): array {
            $body = self::body();
            return [200, ['data' => $s->qrFor($u, (int)($body['condominium_id'] ?? 0), true)]];
        });
    }

    private static function condo(array $source): ?int
    {
        $id = filter_var($source['condominium_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false || $id === null ? null : (int)$id;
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
        if (!Access::can('erp.access', $user) || !Access::can('erp.time_clock.view', $user) || ($ability === 'manage' && !Access::can('erp.time_clock.manage', $user))) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sua conta não tem permissão para o ponto dos funcionários.']]);
            return;
        }
        header('Cache-Control: no-store, private');
        try {
            [$status, $body] = $action(new Service(), $user);
            JsonResponse::send($status, $body);
        } catch (TimeClockError $error) {
            JsonResponse::send($error->status, ['error' => ['code' => $error->errorCode, 'message' => $error->getMessage()] + $error->extra]);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'time_clock_api_failed']);
            JsonResponse::send(500, ['error' => ['code' => 'server_error', 'message' => 'Não foi possível concluir agora. Tente de novo.']]);
        }
    }
}

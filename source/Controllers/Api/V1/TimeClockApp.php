<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use Source\Services\Erp\TimeClock;
use Source\Services\Erp\TimeClockError;
use Source\Services\Resident\ResidentAppSessions;
use Source\Support\AppLogger;
use Source\Support\ClientIp;

/**
 * App Connect Ponto (ADR 0697). Fora da sessão do ERP: o celular entra com o token do aparelho ("Authorization:
 * Bearer ..."), que só serve para estas rotas e só existe depois da ativação com CPF e o código que o gestor gerou.
 *  POST   /api/v1/time-clock/app/activate      {cpf, code, device_name}       -> {token, worker}   (limite de tentativas)
 *  GET    /api/v1/time-clock/app/me                                           -> pessoa, locais, hoje e o próximo botão
 *  POST   /api/v1/time-clock/app/punches       {latitude, longitude, accuracy, mocked, qr?, offline?, device_time?, client_id}
 *  GET    /api/v1/time-clock/app/month?month=AAAA-MM                          -> espelho do mês
 *  GET    /api/v1/time-clock/app/receipts                                     -> comprovantes
 *  POST   /api/v1/time-clock/app/adjustments   {kind: include|disregard, requested_at? | punch_id?, reason}
 *  DELETE /api/v1/time-clock/app/session                                      -> sai e desliga o celular
 */
final class TimeClockApp
{
    public function activate(): void
    {
        $this->json(function (): array {
            $body = self::body();
            $ip = ClientIp::resolve();
            return [201, ['data' => (new TimeClock())->activate($body['cpf'] ?? null, $body['code'] ?? null, $body['device_name'] ?? null, $ip)]];
        });
    }

    public function me(): void
    {
        $this->withDevice(fn (TimeClock $clock, array $session): array => [200, ['data' => $clock->me($session)]]);
    }

    public function punch(): void
    {
        $this->withDevice(fn (TimeClock $clock, array $session): array => [201, ['data' => $clock->punch($session, self::body())]]);
    }

    public function month(): void
    {
        $this->withDevice(fn (TimeClock $clock, array $session): array => [200, ['data' => $clock->myMonth($session, $_GET['month'] ?? null)]]);
    }

    public function receipts(): void
    {
        $this->withDevice(fn (TimeClock $clock, array $session): array => [200, ['data' => $clock->myReceipts($session)]]);
    }

    public function adjust(): void
    {
        $this->withDevice(fn (TimeClock $clock, array $session): array => [201, ['data' => $clock->requestAdjustment($session, self::body())]]);
    }

    public function logout(): void
    {
        $this->withDevice(function (TimeClock $clock, array $session): array {
            $clock->logout($session);
            return [200, ['data' => ['signed_out' => true]]];
        });
    }

    /** @param callable(TimeClock, array): array{0:int, 1:array} $action */
    private function withDevice(callable $action): void
    {
        $this->json(function () use ($action): array {
            $clock = new TimeClock();
            $session = $clock->authenticate(ResidentAppSessions::bearerFrom(ResidentAppSessions::authorizationHeader()));
            if ($session === null) {
                return [401, ['error' => ['code' => 'unauthenticated', 'message' => 'Este celular não está ativado para o ponto. Peça um código ao gestor.']]];
            }
            return $action($clock, $session);
        });
    }

    /** @param callable(): array{0:int, 1:array} $action */
    private function json(callable $action): void
    {
        header('Cache-Control: no-store, private');
        try {
            [$status, $body] = $action();
            JsonResponse::send($status, $body);
        } catch (TimeClockError $error) {
            JsonResponse::send($error->status, ['error' => ['code' => $error->errorCode, 'message' => $error->getMessage()] + $error->extra]);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'time_clock_app_failed']);
            JsonResponse::send(500, ['error' => ['code' => 'server_error', 'message' => 'Não foi possível falar com o ponto agora. Tente de novo.']]);
        }
    }

    private static function body(): array
    {
        $json = json_decode((string)file_get_contents('php://input'), true);
        return is_array($json) ? $json : $_POST;
    }
}

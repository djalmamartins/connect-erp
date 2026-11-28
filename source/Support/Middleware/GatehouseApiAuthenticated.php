<?php

declare(strict_types=1);

namespace Source\Support\Middleware;

use Connect\Http\JsonResponse;
use Source\Services\Erp\GatehouseAppAccess;
use Source\Services\Resident\ResidentAppSessions;
use Source\Support\AppLogger;
use Source\Support\ClientIp;
use Source\Support\IpRateLimit;

/**
 * Middleware das rotas /api/v1/gatehouse-app (ADR 0696). Entra SÓ com o token do aparelho (gdv_...) ou do turno do
 * porteiro (gsh_...), sem sessão, cookie nem CSRF. O porteiro não é usuário do ERP: nenhuma outra rota da API aceita
 * estes tokens, e estas rotas não aceitam a sessão do ERP. Token errado conta no limite por IP (429).
 * O controlador lê o aparelho ou o turno em self::$device / self::$shift.
 */
final class GatehouseApiAuthenticated
{
    public static ?array $device = null;
    public static ?array $shift = null;

    public function handle(mixed $router): bool
    {
        header('Cache-Control: no-store, private');
        self::$device = null;
        self::$shift = null;
        $ip = ClientIp::resolve() ?? 'unknown';
        $limit = new IpRateLimit();
        $header = ResidentAppSessions::authorizationHeader();
        $access = new GatehouseAppAccess();
        $shiftToken = GatehouseAppAccess::bearer($header, GatehouseAppAccess::SHIFT_PREFIX);
        if ($shiftToken !== null) {
            self::$shift = $access->shiftByToken($shiftToken);
            self::$device = self::$shift;
        } else {
            $deviceToken = GatehouseAppAccess::bearer($header, GatehouseAppAccess::DEVICE_PREFIX);
            self::$device = $deviceToken !== null ? $access->deviceByToken($deviceToken) : null;
        }
        if (self::$device === null) {
            if (PHP_SAPI !== 'cli' && $limit->hit('gatehouse-token', $ip, 30, 900)) {
                header('Retry-After: 900');
                JsonResponse::send(429, ['error' => ['code' => 'too_many_requests', 'message' => 'Muitas tentativas. Tente de novo em 15 minutos.']]);
                return false;
            }
            AppLogger::log('notice', 'Token do app Portaria recusado', ['event_type' => 'gatehouse_token_rejected', 'origin' => 'gatehouse_app'], 'authorization');
            header('WWW-Authenticate: Bearer');
            JsonResponse::send(401, ['error' => ['code' => $shiftToken !== null ? 'shift_ended' : 'unauthenticated',
                'message' => $shiftToken !== null ? 'O turno terminou. Entre de novo com o seu PIN.' : 'Este aparelho não está ativado ou foi desligado no ERP.']]);
            return false;
        }
        return true;
    }
}

<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use InvalidArgumentException;
use Source\Services\Erp\GatehouseApp as Service;
use Source\Services\Erp\GatehouseAppAccess;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Support\TicketError;
use Source\Support\AppLogger;
use Source\Support\ClientIp;
use Source\Support\IpRateLimit;
use Source\Support\Middleware\GatehouseApiAuthenticated as Gate;

/**
 * App Portaria (ADR 0696). Contrato em docs/api/openapi.yaml (tag "App Portaria").
 *
 * Sem token:      POST /api/v1/gatehouse-app/activate {code, label?}            → {device_token, device}
 * Aparelho (gdv): GET  /gatehouse-app/device                                    → {device, staff:[{id,name}]}
 *                 POST /gatehouse-app/shifts {staff_id, pin}                    → {shift_token, staff, expires_at}
 * Turno (gsh):    GET  /gatehouse-app/me · DELETE /gatehouse-app/shifts/current
 *                 GET  /gatehouse-app/summary · /units?q= · /units/{id} · /visits · /deliveries?filter=waiting|today
 *                      /logbook · /occurrences · /lost-found
 *                 POST /gatehouse-app/entries · /entries/{id}/exit · /deliveries · /deliveries/{id}/pickup · /logbook
 *                      /occurrences · /lost-found · /lost-found/{id}/return
 * Tudo fica no condomínio do aparelho; o que não é dele responde 404.
 */
final class GatehouseApp
{
    public function activate(): void
    {
        header('Cache-Control: no-store, private');
        $ip = ClientIp::resolve() ?? 'unknown';
        if (PHP_SAPI !== 'cli' && (new IpRateLimit())->hit('gatehouse-activate', $ip, 10, 900)) {
            header('Retry-After: 900');
            JsonResponse::send(429, ['error' => ['code' => 'too_many_requests', 'message' => 'Muitas tentativas. Tente de novo em 15 minutos.']]);
            return;
        }
        $this->respond(fn (): array => [201, ['data' => (new GatehouseAppAccess())->activate($this->body()['code'] ?? null)]],
            'Código não encontrado ou vencido. Peça um código novo à Connect.');
    }

    public function device(): void
    {
        $this->respond(fn (): array => [200, ['data' => ['device' => (new GatehouseAppAccess())->publicDevice((array)Gate::$device),
            'staff' => (new GatehouseAppAccess())->staffFor((array)Gate::$device), 'shift' => Gate::$shift !== null ? self::shiftData(Gate::$shift) : null]]]);
    }

    public function startShift(): void
    {
        $ip = ClientIp::resolve() ?? 'unknown';
        if (PHP_SAPI !== 'cli' && (new IpRateLimit())->hit('gatehouse-pin', $ip, 30, 900)) {
            header('Retry-After: 900');
            JsonResponse::send(429, ['error' => ['code' => 'too_many_requests', 'message' => 'Muitas tentativas. Tente de novo em 15 minutos.']]);
            return;
        }
        $body = $this->body();
        $this->respond(fn (): array => [201, ['data' => (new GatehouseAppAccess())->startShift((array)Gate::$device, $body['staff_id'] ?? null, $body['pin'] ?? null)]],
            'Porteiro não encontrado neste condomínio.');
    }

    public function me(): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => self::shiftData($s)]]);
    }

    private static function shiftData(array $s): array
    {
        return ['device' => (new GatehouseAppAccess())->publicDevice($s), 'staff' => ['id' => $s['staff_id'], 'name' => $s['staff_name']],
            'started_at' => $s['shift_started_at'], 'expires_at' => $s['shift_expires_at']];
    }

    public function endShift(): void
    {
        $this->shift(function (array $s): array {
            (new GatehouseAppAccess())->endShift($s);
            return [200, ['data' => ['ended' => true]]];
        });
    }

    public function summary(): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->summary($s)]]);
    }

    public function units(): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->units($s, $_GET['q'] ?? '')]]);
    }

    public function unit(array $data): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->unit($s, (int)($data['id'] ?? 0))]], 'Unidade não encontrada neste condomínio.');
    }

    public function visits(): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->visits($s)]]);
    }

    public function enter(): void
    {
        $this->shift(fn (array $s): array => [201, ['data' => (new Service())->enter($s, $this->body())]], 'Unidade não encontrada neste condomínio.');
    }

    public function leave(array $data): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->leave($s, (int)($data['id'] ?? 0))]], 'Entrada de hoje não encontrada (ou a saída já foi marcada).');
    }

    public function deliveries(): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->deliveries($s, $_GET['filter'] ?? 'waiting')]]);
    }

    public function receive(): void
    {
        $this->shift(fn (array $s): array => [201, ['data' => (new Service())->receive($s, $this->body())]], 'Unidade não encontrada neste condomínio.');
    }

    public function pickUp(array $data): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->pickUp($s, (int)($data['id'] ?? 0), $this->body()['picked_up_by'] ?? null)]]);
    }

    public function logbook(): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->logbook($s)]]);
    }

    public function note(): void
    {
        $this->shift(fn (array $s): array => [201, ['data' => (new Service())->note($s, $this->body()['body'] ?? null)]]);
    }

    public function occurrences(): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->occurrences($s)]]);
    }

    public function report(): void
    {
        $this->shift(fn (array $s): array => [201, ['data' => (new Service())->report($s, $this->body())]], 'Unidade não encontrada neste condomínio.');
    }

    public function lostFound(): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->lostFound($s)]]);
    }

    public function found(): void
    {
        $this->shift(fn (array $s): array => [201, ['data' => (new Service())->found($s, $this->body())]]);
    }

    public function giveBack(array $data): void
    {
        $this->shift(fn (array $s): array => [200, ['data' => (new Service())->giveBack($s, (int)($data['id'] ?? 0), $this->body()['returned_to'] ?? null)]]);
    }

    /** Ações do turno: o token do aparelho sozinho não basta. */
    private function shift(callable $action, string $notFound = 'Não encontrado neste condomínio.'): void
    {
        if (Gate::$shift === null) {
            header('WWW-Authenticate: Bearer');
            JsonResponse::send(401, ['error' => ['code' => 'shift_required', 'message' => 'Entre no turno com o seu PIN.']]);
            return;
        }
        $shift = Gate::$shift;
        $this->respond(fn (): array => $action($shift), $notFound);
    }

    /** @param callable(): array{0:int, 1:array} $action */
    private function respond(callable $action, string $notFound = 'Não encontrado neste condomínio.'): void
    {
        try {
            [$status, $body] = $action();
            JsonResponse::send($status, $body);
        } catch (RegistryNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => $notFound]]);
        } catch (InvalidArgumentException $error) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $error->getMessage()]]);
        } catch (DomainException $error) {
            JsonResponse::send(409, ['error' => ['code' => 'conflict', 'message' => $error->getMessage()]]);
        } catch (TicketError $error) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $error->getMessage()]]);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'gatehouse_app', ['event_type' => 'gatehouse_app_failed']);
            JsonResponse::send(500, ['error' => ['code' => 'server_error', 'message' => 'Não foi possível concluir agora. Tente de novo em instantes.']]);
        }
    }

    private function body(): array
    {
        $json = json_decode((string)file_get_contents('php://input'), true);
        return is_array($json) ? $json : (is_array($_POST) ? $_POST : []);
    }
}

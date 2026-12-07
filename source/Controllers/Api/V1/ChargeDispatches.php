<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use InvalidArgumentException;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\ChargeDispatches as Dispatches;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\Access;
use Source\Support\AppLogger;

/**
 * Enviar aos moradores (ADR 0801): os boletos do mês saem por e-mail e pelo WhatsApp do Connect Talk, no ritmo das
 * Configurações (talk.dispatch_*). Ver exige erp.bank_charges.view; criar, pausar, retomar, cancelar e reenviar exigem
 * erp.bank_charges.manage. Fora do escopo = 404. CSRF e sessão no ApiAuthenticated.
 *  GET  /api/v1/charge-dispatches?condominium_id=&competence=AAAA-MM   o que dá para enviar e os envios da competência
 *  POST /api/v1/charge-dispatches {condominium_id, competence}          começa o envio (201)
 *  GET  /api/v1/charge-dispatches/{id}                                  andamento e situação de cada unidade
 *  POST /api/v1/charge-dispatches/{id}/pause | resume | cancel
 *  POST /api/v1/charge-dispatches/items/{id}/retry                      põe a unidade de volta na fila
 */
final class ChargeDispatches
{
    public function overview(): void
    {
        $user = $this->authorize(false);
        if ($user !== null) {
            $this->run(200, static fn (): array => (new Dispatches())->overview($user, (int)($_GET['condominium_id'] ?? 0), (string)($_GET['competence'] ?? '')));
        }
    }

    public function store(): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(201, static fn (): array => (new Dispatches())->create($user, (int)($body['condominium_id'] ?? 0), (string)($body['competence'] ?? '')));
        }
    }

    public function show(array $data): void
    {
        $user = $this->authorize(false);
        if ($user !== null) {
            $this->run(200, static fn (): array => (new Dispatches())->show($user, (int)($data['id'] ?? 0)));
        }
    }

    public function pause(array $data): void
    {
        [$user] = $this->write();
        if ($user !== null) {
            $this->run(200, static fn (): array => (new Dispatches())->pause($user, (int)($data['id'] ?? 0)));
        }
    }

    public function resume(array $data): void
    {
        [$user] = $this->write();
        if ($user !== null) {
            $this->run(200, static fn (): array => (new Dispatches())->resume($user, (int)($data['id'] ?? 0)));
        }
    }

    public function cancel(array $data): void
    {
        [$user] = $this->write();
        if ($user !== null) {
            $this->run(200, static fn (): array => (new Dispatches())->cancel($user, (int)($data['id'] ?? 0)));
        }
    }

    public function retry(array $data): void
    {
        [$user] = $this->write();
        if ($user !== null) {
            $this->run(200, static fn (): array => (new Dispatches())->retry($user, (int)($data['id'] ?? 0)));
        }
    }

    private function run(int $status, callable $action): void
    {
        header('Cache-Control: no-store, private');
        try {
            JsonResponse::send($status, ['data' => $action()]);
        } catch (RegistryNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Registro não encontrado no seu escopo.']]);
        } catch (InvalidArgumentException $error) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $error->getMessage()]]);
        } catch (DomainException $error) {
            JsonResponse::send(409, ['error' => ['code' => 'dispatch_conflict', 'message' => $error->getMessage()]]);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'charge_dispatch_failed']);
            JsonResponse::send(500, ['error' => ['code' => 'internal_error', 'message' => 'Não foi possível concluir agora. Tente de novo em instantes.']]);
        }
    }

    /** @return array{0: ?User, 1: array} */
    private function write(): array
    {
        $user = $this->authorize(true);
        if ($user === null) {
            return [null, []];
        }
        $raw = (string)file_get_contents('php://input');
        $body = trim($raw) === '' ? [] : json_decode($raw, true);
        if (!is_array($body)) {
            JsonResponse::send(400, ['error' => ['code' => 'invalid_json', 'message' => 'Corpo JSON inválido.']]);
            return [null, []];
        }
        return [$user, $body];
    }

    private function authorize(bool $manage): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.bank_charges.view', $user) || ($manage && !Access::can('erp.bank_charges.manage', $user))) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
            return null;
        }
        return $user;
    }
}

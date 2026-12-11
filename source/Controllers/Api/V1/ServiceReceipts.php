<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use InvalidArgumentException;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\ListDocument;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\ServiceReceipts as Service;
use Source\Support\Access;

/**
 * Recibo de prestação de serviço (ADR 0827):
 *  GET  /api/v1/entries/{id}/service-receipts          recibo válido, cancelados e sugestões da despesa (erp.entries.view)
 *  POST /api/v1/entries/{id}/service-receipts          emite {provider_name, provider_document, service_description,
 *                                                       paid_on, payment_method, place} (erp.entries.manage)
 *  GET  /api/v1/service-receipts/{id}                  um recibo (erp.entries.view)
 *  GET  /api/v1/service-receipts/{id}/pdf              PDF em papel timbrado (erp.entries.view)
 *  POST /api/v1/service-receipts/{id}/cancel {reason}  cancela (erp.entries.manage)
 * CSRF e sessão no middleware ApiAuthenticated. Fora do escopo = 404; receita = 404 na lista e 409 ao emitir.
 */
final class ServiceReceipts
{
    public function index(array $data): void
    {
        $user = $this->authorize('view');
        if ($user !== null) {
            $this->run(200, function () use ($user, $data): array {
                $result = (new Service())->forEntry($user, $this->id($data));
                if ($result === null) {
                    throw new RegistryNotFound();
                }
                return $result;
            });
        }
    }

    public function store(array $data): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(201, fn () => (new Service())->issue($user, $this->id($data), $body));
        }
    }

    public function show(array $data): void
    {
        $user = $this->authorize('view');
        if ($user !== null) {
            $this->run(200, fn () => (new Service())->find($user, $this->id($data)));
        }
    }

    public function pdf(array $data): void
    {
        $user = $this->authorize('view');
        if ($user === null) {
            return;
        }
        try {
            $pdf = (new Service())->pdf($user, $this->id($data));
        } catch (RegistryNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Recibo não encontrado no seu escopo.']]);
            return;
        }
        ListDocument::send('pdf', $pdf['content'], $pdf['filename']);
    }

    public function cancel(array $data): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(200, fn () => (new Service())->cancel($user, $this->id($data), $body['reason'] ?? null));
        }
    }

    private function run(int $status, callable $action): void
    {
        try {
            $result = $action();
            header('Cache-Control: no-store, private');
            JsonResponse::send($status, ['data' => $result]);
        } catch (RegistryNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Despesa ou recibo não encontrado no seu escopo.']]);
        } catch (InvalidArgumentException $exception) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $exception->getMessage()]]);
        } catch (DomainException $exception) {
            JsonResponse::send(409, ['error' => ['code' => 'receipt_refused', 'message' => $exception->getMessage()]]);
        }
    }

    /** @return array{0: ?User, 1: array} */
    private function write(): array
    {
        $user = $this->authorize('manage');
        if ($user === null) {
            return [null, []];
        }
        $body = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($body)) {
            JsonResponse::send(400, ['error' => ['code' => 'invalid_json', 'message' => 'Corpo JSON inválido.']]);
            return [null, []];
        }
        return [$user, $body];
    }

    private function authorize(string $action): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.entries.view', $user) || ($action === 'manage' && !Access::can('erp.entries.manage', $user))) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
            return null;
        }
        return $user;
    }

    private function id(array $data): int
    {
        return (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }
}

<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\BillingDispatches as Service;
use Source\Services\Support\TicketError;
use Source\Support\Access;
use Source\Support\AppLogger;

/**
 * Envio dos boletos do mês pelo WhatsApp oficial (CN-026, ADR 0800), para a equipe (sessão + CSRF):
 *   GET  /api/v1/billing-dispatches?condominium_id=          envios do condomínio (erp.bank_charges.view)
 *   GET  /api/v1/billing-dispatches/preview?condominium_id=&competence=AAAA-MM   quem receberia agora
 *   GET  /api/v1/billing-dispatches/{id}                     um envio com cada boleto
 *   POST /api/v1/billing-dispatches {condominium_id, competence, send_at}   agenda (erp.bank_charges.manage)
 *   POST /api/v1/billing-dispatches/{id}/cancel              cancela antes de o Talk pegar
 * Fora do escopo = 404; entrada inválida = 422. O envio em si é do Talk (/api/v1/talk/billing-dispatches/...).
 */
final class BillingDispatches
{
    public function index(): void
    {
        $user = $this->user('erp.bank_charges.view');
        if ($user !== null) {
            $this->run(static fn (): array => [200, (new Service())->list($user, (int)($_GET['condominium_id'] ?? 0))]);
        }
    }

    public function preview(): void
    {
        $user = $this->user('erp.bank_charges.view');
        if ($user !== null) {
            $this->run(static fn (): array => [200, (new Service())->preview($user, (int)($_GET['condominium_id'] ?? 0), $_GET['competence'] ?? null)]);
        }
    }

    public function show(array $data): void
    {
        $user = $this->user('erp.bank_charges.view');
        if ($user !== null) {
            $this->run(static fn (): array => [200, (new Service())->one($user, (int)($data['id'] ?? 0))]);
        }
    }

    public function store(): void
    {
        $user = $this->user('erp.bank_charges.manage');
        if ($user !== null) {
            $this->run(function () use ($user): array {
                $body = $this->body();
                return [201, (new Service())->schedule($user, (int)($body['condominium_id'] ?? 0), $body['competence'] ?? null, $body['send_at'] ?? null)];
            });
        }
    }

    public function cancel(array $data): void
    {
        $user = $this->user('erp.bank_charges.manage');
        if ($user !== null) {
            $this->run(static fn (): array => [200, (new Service())->cancel($user, (int)($data['id'] ?? 0))]);
        }
    }

    private function user(string $permission): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can($permission, $user)) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
            return null;
        }
        return $user;
    }

    private function run(callable $action): void
    {
        try {
            [$status, $data] = $action();
            header('Cache-Control: no-store, private');
            JsonResponse::send($status, ['data' => $data]);
        } catch (TicketError $error) {
            $code = $error->status() === 404 ? 'not_found' : 'validation_failed';
            JsonResponse::send($error->status(), ['error' => ['code' => $code, 'message' => $error->getMessage(),
                'fields' => $code === 'validation_failed' ? [$error->field => $error->getMessage()] : (object)[]]]);
        } catch (\JsonException) {
            JsonResponse::send(400, ['error' => ['code' => 'invalid_json', 'message' => 'Corpo JSON inválido.']]);
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'billing_dispatch_failed']);
            JsonResponse::send(500, ['error' => ['code' => 'internal_error', 'message' => 'Não foi possível concluir agora. Tente de novo em instantes.']]);
        }
    }

    /** @return array<string,mixed> */
    private function body(): array
    {
        $raw = (string)file_get_contents('php://input');
        $body = trim($raw) === '' ? [] : json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        return is_array($body) ? $body : [];
    }
}

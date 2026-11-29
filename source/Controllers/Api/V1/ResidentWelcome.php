<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use InvalidArgumentException;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\ResidentWelcome as Welcome;
use Source\Support\Access;

/**
 * Boas-vindas do proprietário e do inquilino (ADR 0710). Quem cadastra a pessoa manda as boas-vindas: exige
 * erp.residents.view e erp.residents.manage. CSRF e sessão no middleware ApiAuthenticated.
 *  GET  /api/v1/resident-welcome/{id}                     situação do acesso e o que dá para mandar
 *  POST /api/v1/resident-welcome/{id} {channel: email}    convite do app por e-mail (pela fila)
 *  POST /api/v1/resident-welcome/{id} {channel: whatsapp} convite de uso único e o endereço wa.me com o texto pronto
 */
final class ResidentWelcome
{
    public const CHANNELS = ['email', 'whatsapp'];

    /** @param array{id?:string} $data */
    public function show(array $data): void
    {
        $user = $this->authorize();
        if ($user !== null) {
            $this->run(fn (): array => (new Welcome())->one($user, $this->id($data)));
        }
    }

    /** @param array{id?:string} $data */
    public function send(array $data): void
    {
        $user = $this->authorize();
        if ($user === null) {
            return;
        }
        $body = json_decode((string)file_get_contents('php://input'), true);
        $channel = is_array($body) ? ($body['channel'] ?? null) : null;
        if (!in_array($channel, self::CHANNELS, true)) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => 'Escolha como mandar: e-mail ou WhatsApp.']]);
            return;
        }
        if (request_limit('erp_resident_welcome', 30, 600)) {
            JsonResponse::send(429, ['error' => ['code' => 'too_many_attempts', 'message' => 'Muitos envios seguidos. Aguarde alguns minutos.']]);
            return;
        }
        $this->run(fn (): array => $channel === 'email' ? (new Welcome())->email($user, $this->id($data)) : (new Welcome())->whatsapp($user, $this->id($data)));
    }

    private function run(callable $action): void
    {
        try {
            $result = $action();
            header('Cache-Control: no-store, private');
            JsonResponse::send(200, ['data' => $result]);
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Pessoa não encontrada no seu escopo.']]);
        } catch (InvalidArgumentException $exception) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $exception->getMessage()]]);
        } catch (DomainException $exception) {
            JsonResponse::send(409, ['error' => ['code' => 'conflict', 'message' => $exception->getMessage()]]);
        }
    }

    private function authorize(): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return null;
        }
        foreach (['erp.access', 'erp.residents.view', 'erp.residents.manage'] as $permission) {
            if (!Access::can($permission, $user)) {
                JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
                return null;
            }
        }
        return $user;
    }

    /** @param array{id?:string} $data */
    private function id(array $data): int
    {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? 0 : (int)$id;
    }
}

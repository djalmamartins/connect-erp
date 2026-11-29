<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Antivirus\UploadScanUnavailable;
use Source\Services\OnboardingAttachments;
use Source\Services\OnboardingChecklist;
use Source\Services\OnboardingComments;
use Source\Services\OnboardingItemNotFound;
use Source\Services\OnboardingValidationError;
use Source\Services\Erp\FixedBills;
use Source\Support\Access;


/**
 * /api/v1/condominiums/{id}/onboarding — checklist de chegada (ADR 0013).
 *
 * Quadro da equipe (ADR 0694):
 *  POST   .../items/{item}/attachments                multipart file, title?, folder?, shared?  (manage + erp.documents.manage)
 *  PATCH  .../items/{item}/attachments/{attachment}   {shared: bool}                            (manage + erp.documents.manage)
 *  DELETE .../items/{item}/attachments/{attachment}   tira o vínculo; o arquivo fica no Disco   (manage)
 *  GET    .../items/{item}/comments                   conversa da equipe                        (view)
 *  POST   .../items/{item}/comments                   {body}                                    (view)
 *  GET    .../fixed-bills                             contas fixas do condomínio (ADR 0724)    (view + erp.recurring_entries.view)
 *  PATCH  .../items/{item} aceita também work_date (dia no Meu Dia do responsável).
 * Sessão e CSRF (X-CSRF-Token) validados pelo middleware ApiAuthenticated.
 */
final class CondominiumOnboarding
{
    public function index(array $data): void
    {
        $user = $this->authorize('erp.condominiums.view', $data);
        if ($user === null) {
            return;
        }
        $service = new OnboardingChecklist();
        $items = $service->items((int)$data['id']);
        JsonResponse::send(200, ['data' => ['items' => $items, 'summary' => $service->summary((int)$data['id'], $items)]]);
    }

    /**
     * GET .../onboarding/fixed-bills — contas fixas do condomínio (ADR 0724): lançamentos fixos de despesa ativos,
     * o responsável financeiro e as contas comuns de MG que faltam, cada uma com os valores para criar o
     * lançamento fixo em POST /api/v1/recurring-entries. Exige ver o condomínio e os lançamentos fixos.
     */
    public function fixedBills(array $data): void
    {
        $user = $this->authorize('erp.condominiums.view', $data, 'erp.recurring_entries.view');
        if ($user === null) {
            return;
        }
        $service = new FixedBills();
        $result = $service->forCondominium((int)$data['id']);
        $competence = date('Y-m');
        $result['missing'] = array_map(static fn(array $m): array => $m + ['prefill' => $service->prefill((int)$data['id'], $m['key'], $competence)], $result['missing']);
        JsonResponse::send(200, ['data' => $result]);
    }

    public function start(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage', $data);
        if ($user === null) {
            return;
        }
        $service = new OnboardingChecklist();
        $created = $service->start((int)$data['id'], (int)$user->id);
        JsonResponse::send($created > 0 ? 201 : 200, ['data' => ['created' => $created, 'summary' => $service->summary((int)$data['id'])]]);
    }

    public function add(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage', $data);
        if ($user === null) {
            return;
        }
        $body = self::body();
        try {
            $item = (new OnboardingChecklist())->addCustom((int)$data['id'], (string)($body['category'] ?? ''), (string)($body['title'] ?? ''), (int)$user->id);
        } catch (OnboardingValidationError $error) {
            self::invalid($error);
            return;
        }
        JsonResponse::send(201, ['data' => $item]);
    }

    public function update(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage', $data);
        if ($user === null) {
            return;
        }
        $itemId = (int)(filter_var($data['item'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        $input = array_intersect_key(self::body(), array_flip(OnboardingChecklist::EDITABLE));
        try {
            $item = (new OnboardingChecklist())->update((int)$data['id'], $itemId, $input, (int)$user->id);
        } catch (OnboardingItemNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Item não encontrado.']]);
            return;
        } catch (OnboardingValidationError $error) {
            self::invalid($error);
            return;
        }
        JsonResponse::send(200, ['data' => $item]);
    }

    public function attach(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage', $data, 'erp.documents.manage');
        if ($user === null) {
            return;
        }
        $upload = is_array($_FILES['file'] ?? null) ? $_FILES['file'] : [];
        try {
            $attachment = (new OnboardingAttachments())->attach($user, (int)$data['id'], self::itemId($data), $upload, $_POST);
        } catch (OnboardingItemNotFound) {
            self::notFound();
            return;
        } catch (OnboardingValidationError $error) {
            self::invalid($error);
            return;
        } catch (UploadScanUnavailable $error) {
            JsonResponse::send(503, ['error' => ['code' => 'antivirus_unavailable', 'message' => $error->getMessage()]]);
            return;
        }
        JsonResponse::send(201, ['data' => $attachment]);
    }

    public function share(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage', $data, 'erp.documents.manage');
        if ($user === null) {
            return;
        }
        $body = self::body();
        if (!is_bool($body['shared'] ?? null)) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => 'Informe shared como verdadeiro ou falso.']]);
            return;
        }
        try {
            (new OnboardingAttachments())->share($user, (int)$data['id'], self::itemId($data), self::id($data, 'attachment'), $body['shared']);
        } catch (OnboardingItemNotFound) {
            self::notFound();
            return;
        }
        JsonResponse::send(200, ['data' => ['shared_with_residents' => $body['shared']]]);
    }

    public function detach(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage', $data);
        if ($user === null) {
            return;
        }
        try {
            (new OnboardingAttachments())->detach($user, (int)$data['id'], self::itemId($data), self::id($data, 'attachment'));
        } catch (OnboardingItemNotFound) {
            self::notFound();
            return;
        }
        http_response_code(204);
    }

    public function comments(array $data): void
    {
        $user = $this->authorize('erp.condominiums.view', $data);
        if ($user === null) {
            return;
        }
        try {
            JsonResponse::send(200, ['data' => (new OnboardingComments())->list((int)$data['id'], self::itemId($data))]);
        } catch (OnboardingItemNotFound) {
            self::notFound();
        }
    }

    public function comment(array $data): void
    {
        $user = $this->authorize('erp.condominiums.view', $data);
        if ($user === null) {
            return;
        }
        try {
            $comment = (new OnboardingComments())->add($user, (int)$data['id'], self::itemId($data), (string)(self::body()['body'] ?? ''));
        } catch (OnboardingItemNotFound) {
            self::notFound();
            return;
        } catch (OnboardingValidationError $error) {
            self::invalid($error);
            return;
        }
        JsonResponse::send(201, ['data' => $comment]);
    }

    private static function itemId(array $data): int
    {
        return self::id($data, 'item');
    }

    private static function id(array $data, string $key): int
    {
        return (int)(filter_var($data[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    private static function notFound(): void
    {
        JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Item não encontrado.']]);
    }

    /** Permissão da ação + escopo do condomínio (404 fora do escopo, ADR-002). */
    private function authorize(string $permission, array &$data, ?string $also = null): ?User
    {
        $user = Auth::user();
        if (!Access::can('erp.access', $user) || !Access::can($permission, $user) || ($also !== null && !Access::can($also, $user))) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
            return null;
        }
        $id = (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        try {
            (new CondominiumScope())->assertAccess($user, $id);
        } catch (CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Condomínio não encontrado.']]);
            return null;
        }
        $data['id'] = $id;
        return $user;
    }

    /** @return array<string, mixed> corpo JSON (ou formulário) da requisição */
    private static function body(): array
    {
        $raw = (string)file_get_contents('php://input');
        if ($raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }

    private static function invalid(OnboardingValidationError $error): void
    {
        JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => 'Dados inválidos.', 'fields' => $error->errors]]);
    }
}

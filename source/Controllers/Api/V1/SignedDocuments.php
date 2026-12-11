<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use InvalidArgumentException;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\ListDocument;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\SignedDocuments as Service;

/**
 * Atas e editais assinados com certificado digital (CN-032, ADR 0828). Só o Administrador global
 * (erp.signed_documents.manage + todos os condomínios); fail-closed. CSRF e sessão no middleware ApiAuthenticated.
 *  GET  /api/v1/signed-documents?condominium_id=&kind=&source_id=   lista
 *  POST /api/v1/signed-documents {kind, source_id, people[{role, name}]}  gera assinado pela Connect e pelo condomínio;
 *                                                                    devolve os links de quem mais assina (só agora)
 *  GET  /api/v1/signed-documents/{id}                              detalhe com quem assinou e as versões
 *  GET  /api/v1/signed-documents/{id}/pdf[?version=N]              PDF assinado (a versão mais nova)
 *  POST /api/v1/signed-documents/{id}/cancel {reason}
 *  POST /api/v1/signed-documents/signers/{id}/link                 link novo para uma pessoa (o anterior deixa de valer)
 */
final class SignedDocuments
{
    public function index(): void
    {
        $user = $this->authorize();
        if ($user !== null) {
            $kind = isset($_GET['kind']) ? (string)$_GET['kind'] : null;
            $this->run(200, fn () => (new Service())->list($user, $this->int($_GET['condominium_id'] ?? null), $kind, $this->int($_GET['source_id'] ?? null)));
        }
    }

    public function store(): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(201, function () use ($user, $body): array {
                $result = (new Service())->create($user, (string)($body['kind'] ?? ''), $this->int($body['source_id'] ?? null) ?? 0,
                    is_array($body['people'] ?? null) ? array_values($body['people']) : []);
                $result['links'] = array_map(static fn (string $token): string => Service::link($token), $result['links']);
                return $result;
            });
        }
    }

    public function show(array $data): void
    {
        $user = $this->authorize();
        if ($user !== null) {
            $this->run(200, fn () => (new Service())->find($user, $this->int($data['id'] ?? null) ?? 0));
        }
    }

    public function pdf(array $data): void
    {
        $user = $this->authorize();
        if ($user === null) {
            return;
        }
        try {
            $pdf = (new Service())->download($user, $this->int($data['id'] ?? null) ?? 0, $this->int($_GET['version'] ?? null));
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Documento não encontrado.']]);
            return;
        } catch (DomainException $exception) {
            JsonResponse::send(409, ['error' => ['code' => 'signed_document_conflict', 'message' => $exception->getMessage()]]);
            return;
        }
        ListDocument::send('pdf', $pdf['content'], $pdf['filename']);
    }

    public function cancel(array $data): void
    {
        [$user, $body] = $this->write();
        if ($user !== null) {
            $this->run(200, fn () => (new Service())->cancel($user, $this->int($data['id'] ?? null) ?? 0, $body['reason'] ?? null));
        }
    }

    public function renewLink(array $data): void
    {
        [$user] = $this->write();
        if ($user !== null) {
            $this->run(200, fn () => ['link' => Service::link((new Service())->renewLink($user, $this->int($data['id'] ?? null) ?? 0))]);
        }
    }

    private function run(int $status, callable $action): void
    {
        try {
            $result = $action();
            header('Cache-Control: no-store, private');
            JsonResponse::send($status, ['data' => $result]);
        } catch (RegistryNotFound | CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Documento não encontrado.']]);
        } catch (InvalidArgumentException $exception) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $exception->getMessage()]]);
        } catch (DomainException $exception) {
            JsonResponse::send(409, ['error' => ['code' => 'signed_document_conflict', 'message' => $exception->getMessage()]]);
        }
    }

    /** @return array{0: ?User, 1: array} */
    private function write(): array
    {
        $user = $this->authorize();
        if ($user === null) {
            return [null, []];
        }
        $raw = (string)file_get_contents('php://input');
        $body = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($body)) {
            JsonResponse::send(400, ['error' => ['code' => 'invalid_json', 'message' => 'Corpo JSON inválido.']]);
            return [null, []];
        }
        return [$user, $body];
    }

    private function authorize(): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return null;
        }
        if (!(new Service())->allowed($user)) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Só o Administrador global gera atas e editais assinados.']]);
            return null;
        }
        return $user;
    }

    private function int(mixed $value): ?int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $int === false ? null : (int)$int;
    }
}

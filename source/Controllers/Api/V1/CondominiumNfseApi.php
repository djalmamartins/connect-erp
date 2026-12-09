<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\Nfse\CondominiumNfse;
use Source\Services\Erp\Nfse\NfseCertificates;
use Source\Services\Erp\Nfse\NfseProfiles;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\Access;

/**
 * Nota fiscal do condomínio (NFS-e Nacional, ADR 0764, tela CN-024):
 *  GET  /api/v1/condominiums/{id}/nfse     situação fiscal, taxas na receita, certificado (só metadados) e notas (view)
 *  POST /api/v1/nfse-documents/{id}/issue  põe a nota de novo na fila e já tenta emitir (manage)
 * Exige erp.access e erp.nfse.view (+ erp.nfse.manage para emitir); fail-closed. O certificado só é enviado pela tela
 * (arquivo + senha); a API nunca devolve o certificado nem a senha. CPF/CNPJ do tomador vai mascarado.
 * Fora do escopo = 404; notas desligadas ou situação que não permite = 409.
 */
final class CondominiumNfseApi
{
    public function show(array $data): void
    {
        $this->run('view', function (User $user) use ($data): array {
            $id = $this->id($data);
            $profiles = new NfseProfiles();
            $engine = new CondominiumNfse();
            $profile = $profiles->get($user, $id);
            return ['enabled' => $engine->enabled(), 'residents_enabled' => $engine->residentsEnabled(), 'environment' => CondominiumNfse::environment(), 'condominium_id' => $id,
                'profile' => $profile, 'share' => $profiles->revenueShare($id), 'certificate' => (new NfseCertificates())->status($user, $id),
                'documents' => $engine->documents($user, $id), 'counts' => $engine->counts($id)];
        });
    }

    public function issue(array $data): void
    {
        $this->run('manage', fn (User $user): array => (new CondominiumNfse())->retry($user, $this->id($data)));
    }

    private function run(string $level, callable $action): void
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return;
        }
        $allowed = Access::can('erp.access', $user) && Access::can('erp.nfse.view', $user)
            && ($level === 'view' || Access::can('erp.nfse.manage', $user));
        if (!$allowed) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
            return;
        }
        try {
            $result = $action($user);
            header('Cache-Control: no-store, private');
            JsonResponse::send(200, ['data' => $result]);
        } catch (RegistryValidationException $exception) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => 'Dados inválidos.', 'errors' => $exception->errors]]);
        } catch (RegistryNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Não encontrado no seu escopo.']]);
        } catch (DomainException $exception) {
            JsonResponse::send(409, ['error' => ['code' => 'conflict', 'message' => $exception->getMessage()]]);
        }
    }

    private function id(array $data): int
    {
        $id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new RegistryNotFound();
        }
        return (int)$id;
    }
}

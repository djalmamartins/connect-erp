<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use InvalidArgumentException;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\MeterReadingApp as Service;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Inspections\InspectionError;
use Source\Support\Access;

/**
 * App Leituras (ADR 0695), com o token Bearer da equipe (ADR 0660) ou a sessão do ERP. Mesmas permissões da tela
 * Leituras: erp.meter_readings.view para ver, .manage para gravar. Fora do escopo = 404.
 *  GET  /api/v1/meter-readings/app/buildings?latitude=&longitude=&competence=   prédios com relógio, do mais perto
 *  GET  /api/v1/meter-readings/app/route?condominium_id=&competence=            relógios do prédio no mês
 *  POST /api/v1/meter-readings/app/readings   multipart {meter_id, competence, reading, read_on?, ocr_reading?, notes?,
 *        latitude?, longitude?, photo?}   grava a leitura com a foto (mandar de novo corrige)
 *  POST /api/v1/meter-readings/app/buildings/{id}/location {latitude, longitude}  ponto do prédio, só se ainda não tem
 *  GET  /api/v1/meter-readings/{id}/photo     foto do relógio (JPEG sem EXIF), também para a tela Leituras do ERP
 */
final class MeterReadingApp
{
    public function buildings(): void
    {
        $this->run('view', fn (User $user): array => [200, ['data' => (new Service())->buildings($user, $_GET['latitude'] ?? null, $_GET['longitude'] ?? null, $_GET['competence'] ?? null)]]);
    }

    public function route(): void
    {
        $this->run('view', fn (User $user): array => [200, ['data' => (new Service())->route($user, $_GET['condominium_id'] ?? null, $_GET['competence'] ?? null)]]);
    }

    public function store(): void
    {
        $this->run('manage', function (User $user): array {
            $input = $_POST;
            if ($input === []) {
                // Sem foto o app pode mandar JSON.
                $json = json_decode((string)file_get_contents('php://input'), true);
                $input = is_array($json) ? $json : [];
            }
            $photo = is_array($_FILES['photo'] ?? null) ? $_FILES['photo'] : null;
            return [201, ['data' => (new Service())->record($user, $input, $photo)]];
        });
    }

    public function location(array $data): void
    {
        $this->run('manage', function (User $user) use ($data): array {
            $body = json_decode((string)file_get_contents('php://input'), true);
            $saved = (new Service())->markLocation($user, $data['id'] ?? null, is_array($body) ? $body : []);
            return [200, ['data' => ['saved' => $saved]]];
        });
    }

    public function photo(array $data): void
    {
        $user = $this->authorize('view');
        if ($user === null) {
            return;
        }
        try {
            $file = (new Service())->photoFile($user, (int)($data['id'] ?? 0));
        } catch (RegistryNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Foto não encontrada.']]);
            return;
        }
        foreach (Inspections::photoHeaders($file) as $line) {
            header($line);
        }
        readfile($file['path']);
    }

    /** @param callable(User): array{0:int, 1:array} $action */
    private function run(string $ability, callable $action): void
    {
        $user = $this->authorize($ability);
        if ($user === null) {
            return;
        }
        try {
            [$status, $body] = $action($user);
            header('Cache-Control: no-store, private');
            JsonResponse::send($status, $body);
        } catch (RegistryNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Relógio ou condomínio não encontrado no seu escopo.']]);
        } catch (InspectionError $error) {
            JsonResponse::send($error->status, ['error' => ['code' => $error->errorCode, 'message' => $error->getMessage(), 'fields' => $error->errors ?? []]]);
        } catch (InvalidArgumentException $error) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $error->getMessage()]]);
        } catch (DomainException $error) {
            JsonResponse::send(409, ['error' => ['code' => 'reading_conflict', 'message' => $error->getMessage()]]);
        }
    }

    private function authorize(string $ability): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.meter_readings.view', $user) || ($ability === 'manage' && !Access::can('erp.meter_readings.manage', $user))) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sua conta não tem permissão para as leituras.']]);
            return null;
        }
        return $user;
    }
}

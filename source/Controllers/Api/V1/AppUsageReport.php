<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use Source\Models\Auth;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\AppUsage;
use Source\Support\Access;

/**
 * GET /api/v1/reports/app-usage?condominium_id=&situacao=&plataforma=   CN-019 (ADR 0730), somente leitura.
 * Quem já entrou e quem nunca entrou nos apps e no sistema, com o último acesso e por onde. Exige erp.access e
 * erp.residents.view; a lista da equipe só vem com erp.users.view. Moradores só dos condomínios do escopo.
 */
final class AppUsageReport
{
    public function index(): void
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return;
        }
        foreach (['erp.access', 'erp.residents.view'] as $permission) {
            if (!Access::can($permission, $user)) {
                JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
                return;
            }
        }
        $condominium = filter_var($_GET['condominium_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $filters = ['situacao' => is_string($_GET['situacao'] ?? null) ? $_GET['situacao'] : '', 'plataforma' => is_string($_GET['plataforma'] ?? null) ? $_GET['plataforma'] : ''];
        try {
            $data = (new AppUsage())->report($user, $condominium === false ? null : (int)$condominium, $filters);
            header('Cache-Control: no-store, private');
            JsonResponse::send(200, ['data' => $data]);
        } catch (CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Condomínio não encontrado no seu escopo.']]);
        }
    }
}

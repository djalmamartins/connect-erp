<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use InvalidArgumentException;
use Source\Models\Auth;
use Source\Services\CondominiumAccessDenied;
use Source\Services\Erp\TicketServiceTimes as Service;
use Source\Support\Access;

/**
 * Tempo de atendimento dos chamados do condomínio (ADR 0226), somente leitura:
 *  GET /api/v1/reports/ticket-service-times?condominium_id=&from=AAAA-MM-DD&to=AAAA-MM-DD
 * Exige erp.access, a mesma da lista de chamados do ERP (Api\V1\Tickets), e o condomínio no escopo (fail-closed: fora =
 * 404). A imobiliária parceira, que vê só os chamados que abriu (ADR 0343), também recebe 404 (ADR 0731). Entrada inválida = 422. Não grava nem envia nada.
 */
final class TicketServiceTimes
{
    public function show(): void
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return;
        }
        if (!Access::can('erp.access', $user)) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
            return;
        }
        try {
            $data = (new Service())->build($user, $_GET['condominium_id'] ?? null, $_GET['from'] ?? null, $_GET['to'] ?? null);
            header('Cache-Control: no-store, private');
            JsonResponse::send(200, ['data' => $data]);
        } catch (InvalidArgumentException $exception) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => $exception->getMessage()]]);
        } catch (CondominiumAccessDenied) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Condomínio não encontrado no seu escopo.']]);
        }
    }
}

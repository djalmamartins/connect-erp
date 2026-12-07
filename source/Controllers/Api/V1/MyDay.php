<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DateTimeImmutable;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\MyDay as MyDayService;
use Source\Services\Erp\MyDayError;
use Source\Services\Erp\MyDayBills;
use Source\Services\Erp\MyDayRoutines;
use Source\Services\Erp\MyDayRecurrence;
use Source\Services\Erp\VisitCycle;
use Source\Support\Access;
use Source\Services\Team\IdempotentRequests;

/**
 * API REST do Meu Dia (CN-010, ADR 0630; docs/api/openapi.yaml, tag MyDay). As mesmas regras da tela:
 * cada pessoa vê o próprio dia; outra pessoa só com erp.myday.team. Sessão e CSRF no middleware ApiAuthenticated.
 */
final class MyDay
{
    /** GET /api/v1/my-day?date=AAAA-MM-DD&person_id= */
    public function show(): void
    {
        $this->run(function (User $user, MyDayService $service): array {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($_GET['date'] ?? ''));
            if (($_GET['date'] ?? '') !== '' && $date === false) {
                throw MyDayError::invalid(['date' => 'Use a data no formato AAAA-MM-DD.']);
            }
            $owner = $service->owner($user, (int)($_GET['person_id'] ?? 0) ?: null);
            return [200, ['data' => $service->day($owner, $date ?: new DateTimeImmutable('today'))]];
        });
    }

    /** GET /api/v1/my-day/overdue?person_id= — só o que ficou para trás (ADR 0658), para o selo do app e do menu. */
    public function overdue(): void
    {
        $this->run(function (User $user, MyDayService $service): array {
            $owner = $service->owner($user, (int)($_GET['person_id'] ?? 0) ?: null);
            return [200, ['data' => $service->overdue($owner)]];
        });
    }

    /** GET /api/v1/my-day/visit/{condominium_id} */
    public function visit(array $data): void
    {
        $this->run(fn (User $user, MyDayService $service): array => [200, ['data' => $service->visitPanel($user, (int)($data['condominium_id'] ?? 0))]]);
    }

    /** POST /api/v1/my-day/events — com repeat/repeat_until vira tarefa que se repete (ADR 0689). */
    public function store(): void
    {
        // Tarefa guardada no celular sem internet (ADR 0791): a mesma Idempotency-Key não cria outra.
        $this->run(fn (User $user, MyDayService $service): array => IdempotentRequests::once((int)$user->id, 'my-day.events.store',
            fn (): array => [201, ['data' => $service->create($user, $this->body())]]));
    }

    /** GET /api/v1/my-day/recurrences?person_id= — as tarefas que se repetem da pessoa (ADR 0689). */
    public function recurrences(): void
    {
        $this->run(function (User $user, MyDayService $service): array {
            $owner = $service->owner($user, (int)($_GET['person_id'] ?? 0) ?: null);
            return [200, ['data' => (new MyDayRecurrence())->listFor((int)$owner->id)]];
        });
    }

    /** POST /api/v1/my-day/recurrences/{id}/stop — parar de repetir: some das datas futuras (ADR 0689). */
    public function stopRecurrence(array $data): void
    {
        $id = (int)($data['id'] ?? 0);
        $this->run(fn (User $user): array => [200, ['data' => ['id' => $id, 'removed' => (new MyDayRecurrence())->stop($user, $id)]]]);
    }

    /** GET /api/v1/my-day/visit-cycle?period=AAAA-MM-1|2 — visitas da quinzena em todos os prédios (ADR 0689). */
    public function visitCycle(): void
    {
        $this->run(function (User $user): array {
            $key = (string)($_GET['period'] ?? '');
            $date = $key === '' ? new DateTimeImmutable('today') : VisitCycle::fromKey($key);
            if ($date === null) {
                throw MyDayError::invalid(['period' => 'Use a quinzena no formato AAAA-MM-1 ou AAAA-MM-2.']);
            }
            return [200, ['data' => (new VisitCycle())->overview($user, $date)]];
        });
    }

    /** POST /api/v1/my-day/visit-cycle/schedule — agenda os prédios que faltam na quinzena (ADR 0689). */
    public function scheduleVisits(): void
    {
        $this->run(fn (User $user): array => [201, ['data' => (new VisitCycle())->schedule($user, $this->body())]]);
    }

    /** POST /api/v1/my-day/events/{id}/status */
    public function status(array $data): void
    {
        $this->run(function (User $user, MyDayService $service) use ($data): array {
            $service->setEventStatus($user, (int)($data['id'] ?? 0), (string)($this->body()['status'] ?? ''));
            return [200, ['data' => ['id' => (int)($data['id'] ?? 0), 'status' => (string)($this->body()['status'] ?? '')]]];
        });
    }

    /** POST /api/v1/my-day/events/{id}/move — adiar ou mudar o horário (ADR 0668) */
    public function move(array $data): void
    {
        $this->run(fn (User $user, MyDayService $service): array => [200, ['data' => ['id' => (int)($data['id'] ?? 0)] + $service->moveEvent($user, (int)($data['id'] ?? 0), $this->body())]]);
    }

    /** POST /api/v1/my-day/events/{id}/next-business-day — passar para a segunda (ADR 0771) */
    public function pushForward(array $data): void
    {
        $this->run(fn (User $user, MyDayService $service): array => [200, ['data' => ['id' => (int)($data['id'] ?? 0)] + $service->pushForward($user, (int)($data['id'] ?? 0))]]);
    }

    /** GET /api/v1/my-day/team — a equipe para escolher "Para quem" no app Meu Dia (ADR 0659). Exige erp.myday.team. */
    /** POST /api/v1/my-day/bills/{id}/pay — Paguei: baixa a conta (ADR 0706). Corpo: paid_on?, bank_account_id? */
    public function payBill(array $data): void
    {
        $this->run(fn (User $user): array => [200, ['data' => (new MyDayBills())->pay($user, (int)($data['id'] ?? 0), $this->body())]]);
    }

    /** POST /api/v1/my-day/bills/{id}/debit — débito automático caiu (ok=true) ou não caiu (ok=false, note?) (ADR 0706). */
    public function debitBill(array $data): void
    {
        $this->run(fn (User $user): array => [200, ['data' => (new MyDayBills())->debit($user, (int)($data['id'] ?? 0), $this->body())]]);
    }

    /**
     * POST /api/v1/my-day/routines/check — Feito (done=true, padrão) ou desfazer (done=false) de uma rotina automática
     * (ADR 0758): routine, condominium_id e period (AAAA-MM ou AAAA-MM-DD), como vêm em day_routines e overdue.
     */
    public function checkRoutine(): void
    {
        $this->run(function (User $user): array {
            $body = $this->body();
            $done = !array_key_exists('done', $body) || filter_var($body['done'], FILTER_VALIDATE_BOOL);
            return [200, ['data' => (new MyDayRoutines())->check($user, (string)($body['routine'] ?? ''), (int)($body['condominium_id'] ?? 0),
                (string)($body['period'] ?? ''), $done)]];
        });
    }

    public function team(): void
    {
        $this->run(function (User $user, MyDayService $service): array {
            if (!$service->canSeeTeam($user)) {
                throw new MyDayError('person', 'Você só pode marcar tarefas para você.', 403);
            }
            return [200, ['data' => $service->team()]];
        });
    }

    private function run(callable $action): void
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return;
        }
        if (!Access::can('erp.access', $user)) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem acesso ao ERP.']]);
            return;
        }
        try {
            [$status, $payload] = $action($user, new MyDayService());
            JsonResponse::send($status, $payload);
        } catch (MyDayError $error) {
            $body = ['code' => $error->errorCode, 'message' => $error->getMessage()];
            if ($error->errors !== []) {
                $body['fields'] = $error->errors;
            }
            JsonResponse::send($error->status, ['error' => $body]);
        } catch (\JsonException) {
            JsonResponse::send(400, ['error' => ['code' => 'invalid_json', 'message' => 'Corpo JSON inválido.']]);
        }
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        $raw = (string)file_get_contents('php://input');
        if (trim($raw) === '') {
            return [];
        }
        $body = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        return is_array($body) ? $body : [];
    }
}

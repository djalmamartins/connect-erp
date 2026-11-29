<?php

declare(strict_types=1);

namespace Source\Controllers\Api\V1;

use Connect\Http\JsonResponse;
use DomainException;
use Source\Controllers\Erp\Connect\CompanyFinanceScreens;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\CompanyFinance as Service;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;

/**
 * Minha empresa: o financeiro da própria Connect (ADR 0703):
 *  GET  /api/v1/company-finance/summary?competence=AAAA-MM           painel do mês (view)
 *  GET  /api/v1/company-finance/entries?competence=&direction=in|out lançamentos do mês (view)
 *  POST /api/v1/company-finance/entries                              lançamento à mão (manage), 201; repeat=true numa saída vira conta fixa
 *  POST /api/v1/company-finance/entries/{id}                         altera lançamento em aberto (manage)
 *  POST /api/v1/company-finance/entries/{id}/pay {paid_on, amount?}  marca pago/recebido (manage)
 *  POST /api/v1/company-finance/entries/{id}/reopen                  desfaz o pagamento (manage)
 *  POST /api/v1/company-finance/entries/{id}/cancel {reason}         cancela (manage)
 *  GET  /api/v1/company-finance/bills                                contas fixas e impostos (view)
 *  POST /api/v1/company-finance/bills                                cria conta fixa (manage), 201
 *  POST /api/v1/company-finance/bills/{id}                           altera conta fixa (manage)
 * Exige erp.access e erp.company_finance.view (+ .manage para gravar): Administrador global e Gerente (ADR 0709); fail-closed.
 * Não existe = 404; entrada inválida = 422; situação que não permite a ação = 409.
 */
final class CompanyFinance
{
    public function summary(): void
    {
        $this->run('view', fn (Service $s): array => $s->summary(self::query('competence')));
    }

    public function entries(): void
    {
        $this->run('view', fn (Service $s): array => $s->entries(self::query('competence'), self::query('direction')));
    }

    public function create(): void
    {
        $this->run('manage', fn (Service $s, User $u): array => $s->create($u, $this->body()), 201);
    }

    public function update(array $data): void
    {
        $this->run('manage', fn (Service $s, User $u): array => $s->update($u, $this->id($data), $this->body()));
    }

    public function pay(array $data): void
    {
        $this->run('manage', fn (Service $s, User $u): array => $s->pay($u, $this->id($data), $this->body()));
    }

    public function reopen(array $data): void
    {
        $this->run('manage', fn (Service $s, User $u): array => $s->reopen($u, $this->id($data)));
    }

    public function cancel(array $data): void
    {
        $this->run('manage', fn (Service $s, User $u): array => $s->cancel($u, $this->id($data), $this->body()['reason'] ?? null));
    }

    public function bills(): void
    {
        $this->run('view', fn (Service $s): array => $s->bills());
    }

    public function createBill(): void
    {
        $this->run('manage', fn (Service $s, User $u): array => $s->saveBill($u, null, $this->body()), 201);
    }

    public function updateBill(array $data): void
    {
        $this->run('manage', fn (Service $s, User $u): array => $s->saveBill($u, $this->id($data), $this->body()));
    }

    private function run(string $level, callable $action, int $status = 200): void
    {
        $user = Auth::user();
        if ($user === null) {
            JsonResponse::send(401, ['error' => ['code' => 'unauthenticated', 'message' => 'Autenticação necessária.']]);
            return;
        }
        if (!CompanyFinanceScreens::allowed($user, $level)) {
            JsonResponse::send(403, ['error' => ['code' => 'forbidden', 'message' => 'Sem permissão.']]);
            return;
        }
        try {
            $result = $action(new Service(), $user);
            header('Cache-Control: no-store, private');
            JsonResponse::send($status, ['data' => $result]);
        } catch (RegistryValidationException $exception) {
            JsonResponse::send(422, ['error' => ['code' => 'validation_failed', 'message' => 'Dados inválidos.', 'errors' => $exception->errors]]);
        } catch (RegistryNotFound) {
            JsonResponse::send(404, ['error' => ['code' => 'not_found', 'message' => 'Não encontrado.']]);
        } catch (DomainException $exception) {
            JsonResponse::send(409, ['error' => ['code' => 'conflict', 'message' => $exception->getMessage()]]);
        }
    }

    private static function query(string $key): ?string
    {
        return isset($_GET[$key]) && is_string($_GET[$key]) && $_GET[$key] !== '' ? $_GET[$key] : null;
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        $body = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($body)) {
            throw new RegistryValidationException(['_body' => 'Corpo JSON inválido.']);
        }
        return $body;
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

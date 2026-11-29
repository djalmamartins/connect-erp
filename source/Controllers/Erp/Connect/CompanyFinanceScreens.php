<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DomainException;
use Source\Core\Connect;
use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\CompanyFinance;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Message;

/**
 * ERP v1 — Minha empresa: o financeiro da própria Connect (CN-016, CN-017 e CN-018, ADR 0703).
 *
 * GET  /minha-empresa?competencia=AAAA-MM                         painel do mês (entrou, saiu, sobrou, atenção, últimos meses)
 * GET  /minha-empresa/lancamentos?competencia=&tipo=&editar=&novo= entradas e saídas do mês
 * POST /minha-empresa/lancamentos                                 novo lançamento à mão (outra receita ou despesa avulsa)
 * POST /minha-empresa/lancamentos/{id}                            altera um lançamento em aberto (confirmar valor, vencimento)
 * POST /minha-empresa/lancamentos/{id}/pagar | /desfazer | /cancelar
 * GET  /minha-empresa/contas-fixas?editar=&nova=1                 contas fixas e impostos
 * POST /minha-empresa/contas-fixas[/{id}]                         cria ou altera uma conta fixa
 *
 * Tudo pelo CompanyFinance (o mesmo serviço da API /api/v1/company-finance), com CSRF e padrão PRG.
 * Entra só quem tem erp.access + erp.company_finance.view (+ .manage para gravar) E acesso a todos os
 * condomínios (Administrador global): o painel soma os honorários de todos os condomínios.
 */
final class CompanyFinanceScreens extends Controller
{
    public const DASHBOARD_ID = 'CN-016';
    public const ENTRIES_ID = 'CN-017';
    public const BILLS_ID = 'CN-018';
    public const ROUTE = '/minha-empresa';
    public const ENTRIES_ROUTE = '/minha-empresa/lancamentos';
    public const BILLS_ROUTE = '/minha-empresa/contas-fixas';
    public const PERMISSION = 'erp.company_finance.view';
    public const MANAGE = 'erp.company_finance.manage';
    /** ?tipo= da lista de lançamentos => direção. */
    public const TYPES = ['entradas' => 'in', 'saidas' => 'out'];

    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    /** GET /minha-empresa */
    public function dashboard(): void
    {
        $user = $this->guard('view', self::DASHBOARD_ID);
        if ($user === null) {
            return;
        }
        $competence = self::competenceParam($_GET['competencia'] ?? null);
        $data = ['company' => null, 'companyCompetence' => $competence, 'companyError' => null, 'canManage' => Access::can(self::MANAGE, $user)];
        if (!Connect::databaseDisabled()) {
            try {
                $data['company'] = (new CompanyFinance())->summary($competence);
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'company_finance_screen_failed']);
                $data['companyError'] = 'Não foi possível carregar o painel agora. Tente de novo em instantes.';
            }
        }
        $this->render('pages/company/dashboard', $user, self::DASHBOARD_ID, $data);
    }

    /** GET /minha-empresa/lancamentos */
    public function entries(): void
    {
        $user = $this->guard('view', self::ENTRIES_ID);
        if ($user === null) {
            return;
        }
        $competence = self::competenceParam($_GET['competencia'] ?? null);
        $type = is_string($_GET['tipo'] ?? null) && isset(self::TYPES[$_GET['tipo']]) ? $_GET['tipo'] : '';
        $editing = filter_var($_GET['editar'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $new = is_string($_GET['novo'] ?? null) && in_array($_GET['novo'], ['entrada', 'saida'], true) ? $_GET['novo'] : null;
        $canManage = Access::can(self::MANAGE, $user);
        $data = ['companyEntries' => null, 'companyCompetence' => $competence, 'companyType' => $type, 'companyEditing' => null,
            'companyNew' => $canManage ? $new : null, 'companyError' => null, 'canManage' => $canManage];
        if (!Connect::databaseDisabled()) {
            try {
                $service = new CompanyFinance();
                $data['companyEntries'] = $service->entries($competence, $type === '' ? null : self::TYPES[$type]);
                if ($editing !== false && $editing !== null) {
                    try {
                        $data['companyEditing'] = $service->entry((int)$editing);
                    } catch (RegistryNotFound) {
                        $data['companyError'] = 'Lançamento não encontrado.';
                    }
                }
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'company_finance_screen_failed']);
                $data['companyError'] = 'Não foi possível carregar os lançamentos agora. Tente de novo em instantes.';
            }
        }
        $this->render('pages/company/entries', $user, self::ENTRIES_ID, $data);
    }

    /** GET /minha-empresa/contas-fixas */
    public function bills(): void
    {
        $user = $this->guard('view', self::BILLS_ID);
        if ($user === null) {
            return;
        }
        $editing = filter_var($_GET['editar'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $canManage = Access::can(self::MANAGE, $user);
        $data = ['companyBills' => null, 'companyBill' => null, 'companyBillNew' => $canManage && ($_GET['nova'] ?? '') === '1',
            'companyError' => null, 'canManage' => $canManage];
        if (!Connect::databaseDisabled()) {
            try {
                $service = new CompanyFinance();
                $data['companyBills'] = $service->bills();
                if ($editing !== false && $editing !== null) {
                    try {
                        $data['companyBill'] = $service->bill((int)$editing);
                    } catch (RegistryNotFound) {
                        $data['companyError'] = 'Conta fixa não encontrada.';
                    }
                }
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'company_finance_screen_failed']);
                $data['companyError'] = 'Não foi possível carregar as contas fixas agora. Tente de novo em instantes.';
            }
        }
        $this->render('pages/company/bills', $user, self::BILLS_ID, $data);
    }

    /** POST /minha-empresa/lancamentos */
    public function create(array $data): void
    {
        $this->post($data, self::ENTRIES_ID, self::entriesBack($data), function (CompanyFinance $service, User $user) use ($data): string {
            $input = array_intersect_key($data, array_flip(['direction', 'category', 'description', 'amount', 'due_date', 'payment_method', 'notes', 'paid', 'paid_on', 'repeat', 'variable_amount']));
            $entry = $service->create($user, $input);
            if ($entry['bill_id'] !== null) {
                return 'Saída lançada em ' . self::monthLabel($entry['competence']) . ' e repetida todo mês, dia ' . (int)substr($entry['due_date'], 8, 2)
                    . '. Para mudar só um mês, abra o lançamento daquele mês.';
            }
            return ($entry['direction'] === 'in' ? 'Entrada' : 'Saída') . ' lançada em ' . self::monthLabel($entry['competence']) . '.';
        });
    }

    /** POST /minha-empresa/lancamentos/{id} */
    public function update(array $data): void
    {
        $id = self::id($data);
        $this->post($data, self::ENTRIES_ID, self::entriesBack($data), function (CompanyFinance $service, User $user) use ($data, $id): string {
            $service->update($user, $id, array_intersect_key($data, array_flip(['description', 'amount', 'due_date', 'payment_method', 'notes'])));
            return 'Lançamento atualizado.';
        });
    }

    /** POST /minha-empresa/lancamentos/{id}/pagar */
    public function pay(array $data): void
    {
        $id = self::id($data);
        $this->post($data, self::ENTRIES_ID, self::entriesBack($data), function (CompanyFinance $service, User $user) use ($data, $id): string {
            $entry = $service->pay($user, $id, array_intersect_key($data, array_flip(['paid_on', 'amount', 'payment_method'])));
            return $entry['direction'] === 'in' ? 'Recebimento registrado.' : 'Pagamento registrado.';
        });
    }

    /** POST /minha-empresa/lancamentos/{id}/desfazer */
    public function reopen(array $data): void
    {
        $id = self::id($data);
        $this->post($data, self::ENTRIES_ID, self::entriesBack($data), function (CompanyFinance $service, User $user) use ($id): string {
            $service->reopen($user, $id);
            return 'O lançamento voltou para em aberto.';
        });
    }

    /** POST /minha-empresa/lancamentos/{id}/cancelar */
    public function cancel(array $data): void
    {
        $id = self::id($data);
        $this->post($data, self::ENTRIES_ID, self::entriesBack($data), function (CompanyFinance $service, User $user) use ($data, $id): string {
            $service->cancel($user, $id, $data['reason'] ?? null);
            return 'Lançamento cancelado.';
        });
    }

    /** POST /minha-empresa/contas-fixas[/{id}] */
    public function saveBill(array $data): void
    {
        $id = isset($data['id']) ? self::id($data) : null;
        $back = self::BILLS_ROUTE . ($id !== null ? '?editar=' . $id . '#conta' : '');
        $this->post($data, self::BILLS_ID, $back, function (CompanyFinance $service, User $user) use ($data, $id): string {
            $input = array_intersect_key($data, array_flip(['name', 'category', 'amount', 'variable_amount', 'due_day', 'payment_method', 'starts_on', 'ends_on', 'status', 'notes']));
            $input['variable_amount'] = !empty($input['variable_amount']);
            $bill = $service->saveBill($user, $id, $input);
            return $id === null ? 'Conta fixa "' . $bill['name'] . '" cadastrada. Ela aparece todo mês em Entradas e saídas.' : 'Conta fixa atualizada.';
        });
    }

    /** Competência da URL (AAAA-MM), ou o mês atual. */
    public static function competenceParam(mixed $value): string
    {
        return is_string($value) && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value) && (int)substr($value, 0, 4) >= 2000 ? $value : date('Y-m');
    }

    /** "nov/2026" */
    public static function monthLabel(string $competence): string
    {
        $months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        return $months[(int)substr($competence, 5, 2) - 1] . '/' . substr($competence, 0, 4);
    }

    /** Volta para a lista do mês e do filtro de onde veio o POST (campos back_competence e back_type, conferidos). */
    private static function entriesBack(array $data): string
    {
        $query = ['competencia' => self::competenceParam($data['back_competence'] ?? null)];
        if (is_string($data['back_type'] ?? null) && isset(self::TYPES[$data['back_type']])) {
            $query['tipo'] = $data['back_type'];
        }
        return self::ENTRIES_ROUTE . '?' . http_build_query($query);
    }

    private function post(array $data, string $pageId, string $back, callable $action): void
    {
        $user = $this->guard('manage', $pageId);
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Tente de novo.')->flash();
            redirect(erp_url($back));
            return;
        }
        try {
            (new Message())->success($action(new CompanyFinance(), $user))->flash();
        } catch (RegistryValidationException $exception) {
            (new Message())->error(implode(' ', $exception->errors))->flash();
        } catch (RegistryNotFound) {
            (new Message())->error('Não encontrado.')->flash();
        } catch (DomainException $exception) {
            (new Message())->warning($exception->getMessage())->flash();
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'company_finance_action_failed']);
            (new Message())->error('Não foi possível gravar agora. Tente de novo em instantes.')->flash();
        }
        redirect(erp_url($back));
    }

    private function render(string $template, User $user, string $pageId, array $data): void
    {
        header('Cache-Control: no-store, private');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        echo $this->view->render($template, (new Panel())->layoutData($user, $pageId, $data + ['flash' => (new Session())->flash()]));
    }

    private static function id(array $data): int
    {
        return (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    /** Permissão da tela e acesso a todos os condomínios (o painel soma os honorários de todos). */
    public static function allowed(User $user, string $action): bool
    {
        if (!Access::can('erp.access', $user) || !Access::can(self::PERMISSION, $user) || ($action === 'manage' && !Access::can(self::MANAGE, $user))) {
            return false;
        }
        return Connect::databaseDisabled() || (new CondominiumScope())->hasGlobalAccess($user);
    }

    private function guard(string $action, string $pageId): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!self::allowed($user, $action)) {
            http_response_code(403);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, $pageId, [
                'stateCode' => 403, 'stateTitle' => 'Acesso negado', 'withNavigation' => true,
                'stateMessage' => $action === 'manage' ? 'Você pode consultar a Minha empresa, mas não alterar.' : 'A Minha empresa é só para o Administrador global da Connect.',
            ], 'Acesso negado'));
            return null;
        }
        return $user;
    }
}

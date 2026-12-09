<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DomainException;
use Source\Core\Connect;
use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use InvalidArgumentException;
use Source\Services\Erp\ManagementFees;
use Source\Services\Erp\Nfse\CompanyNfse;
use Source\Services\Erp\Nfse\NfseCertificates;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Message;

/**
 * ERP v1 — Honorários (Condomínios › Honorários, CN-008, ADR 0402).
 *
 * GET  /condominios/honorarios?competencia=AAAA-MM[&editar=ID]     contratos, total mensal e nota da competência
 * POST /condominios/honorarios/{id}                                  grava o contrato do condomínio {id}
 * POST /condominios/honorarios/{id}/nota                             pede a nota da competência (exige nfse.enabled)
 * POST /condominios/honorarios/pedidos/{id}/cancelar                 cancela pedido ainda não emitido, com motivo
 * POST /condominios/honorarios/pedidos/{id}/emitir                   envia a nota à NFS-e Nacional agora / tenta de novo (ADR 0808)
 * GET  /condominios/honorarios/pedidos/{id}/dps                      XML da DPS para conferir (sem assinatura)
 * GET  /condominios/honorarios/pedidos/{id}/xml                      XML da nota autorizada
 * POST /condominios/honorarios/connect/dados                         dados fiscais da Connect e "emitir todo mês" (Admin global)
 * POST /condominios/honorarios/connect/certificado[/remover]         certificado A1 da Connect (Admin global)
 * Tudo pelo ManagementFees e pelo CompanyNfse, com CSRF e padrão PRG.
 * Permissões: erp.access + erp.management_fees.view (+ .manage para gravar e emitir). Dados fiscais e certificado
 * da Connect: erp.company_finance.manage (só o Administrador global). A chave geral das notas (nfse.enabled) nasce
 * desligada.
 */
final class ManagementFeeScreens extends Controller
{
    public const PAGE_ID = 'CN-008';
    public const ROUTE = '/condominios/honorarios';
    /**
     * Condomínio aberto para editar. Não pode ser ?condominio=: esse parâmetro é o filtro global da barra
     * superior (CondominiumContext::FILTER_PARAM), que troca o contexto e some da URL antes do dispatch,
     * e o botão Cadastrar/Abrir parecia não fazer nada (relato do Djalma, 27/11/2026).
     */
    public const EDIT_PARAM = 'editar';

    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    public function index(): void
    {
        $user = $this->guard('view');
        if ($user === null) {
            return;
        }
        $competence = is_string($_GET['competencia'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['competencia']) ? $_GET['competencia'] : date('Y-m');
        $editing = filter_var($_GET[self::EDIT_PARAM] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $data = ['fees' => null, 'feesCompetence' => $competence, 'feesEditing' => null, 'feesRequests' => [], 'feesError' => null,
            'canManage' => Access::can('erp.management_fees.manage', $user), 'company' => null,
            'canCompany' => Access::can(CompanyNfse::MANAGE, $user), 'flash' => (new Session())->flash()];
        if (!Connect::databaseDisabled()) {
            try {
                $service = new ManagementFees();
                $data['fees'] = $service->overview($user, $competence);
                $data['company'] = (new CompanyNfse())->settings();
                if ($editing !== false && $editing !== null) {
                    $row = array_values(array_filter($data['fees']['rows'], static fn (array $r): bool => $r['condominium_id'] === (int)$editing))[0] ?? null;
                    if ($row === null) {
                        $data['feesError'] = 'Condomínio não encontrado no seu escopo.';
                    } else {
                        $data['feesEditing'] = $row;
                        $data['feesRequests'] = $service->requests($user, (int)$editing);
                    }
                }
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'management_fees_screen_failed']);
                $data['feesError'] = 'Não foi possível carregar os honorários agora. Tente de novo em instantes.';
            }
        }
        header('Cache-Control: no-store, private');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        echo $this->view->render('pages/condominiums/management-fees', (new Panel())->layoutData($user, self::PAGE_ID, $data));
    }

    public function save(array $data): void
    {
        $id = $this->id($data);
        $this->post($data, self::ROUTE . '?' . self::EDIT_PARAM . '=' . $id . '#contrato', function (ManagementFees $service, User $user) use ($data, $id): string {
            $input = array_intersect_key($data, array_flip(['monthly_fee', 'start_date', 'end_date', 'due_day', 'service_description', 'status', 'notes']));
            $service->save($user, $id, $input);
            return 'Honorários gravados.';
        });
    }

    public function request(array $data): void
    {
        $id = $this->id($data);
        $competence = is_string($data['competence'] ?? null) ? $data['competence'] : '';
        $this->post($data, self::ROUTE . '?competencia=' . rawurlencode($competence), function (ManagementFees $service, User $user) use ($id, $competence): string {
            $service->request($user, $id, $competence);
            return 'Nota solicitada para ' . $competence . '. Ela vai para a Receita na próxima rodada, ou clique em Emitir agora.';
        });
    }

    public function issue(array $data): void
    {
        $id = $this->id($data);
        $back = self::ROUTE . (is_string($data['back'] ?? null) && ctype_digit($data['back']) ? '?' . self::EDIT_PARAM . '=' . $data['back'] . '#pedidos' : '');
        $this->post($data, $back, function (ManagementFees $service, User $user) use ($id): string {
            $result = (new CompanyNfse())->retry($user, $id);
            return match ($result['status']) {
                'issued' => 'Nota emitida.' . ($result['message'] ? ' ' . $result['message'] : ''),
                'blocked' => 'A nota não saiu: ' . $result['message'],
                'rejected' => 'A Receita recusou a nota: ' . $result['message'],
                default => (string)($result['message'] ?? 'A nota vai na próxima rodada.'),
            };
        });
    }

    public function dps(array $data): void
    {
        $this->download($data, static fn (User $user, int $id): array => ['name' => 'dps-honorarios-' . $id . '.xml', 'xml' => (new CompanyNfse())->preview($user, $id)]);
    }

    public function xml(array $data): void
    {
        $this->download($data, static fn (User $user, int $id): array => (new CompanyNfse())->nfseXml($user, $id));
    }

    public function saveCompany(array $data): void
    {
        $this->post($data, self::ROUTE . '#nota-connect', function (ManagementFees $service, User $user) use ($data): string {
            $input = array_intersect_key($data, array_flip(['municipal_registration', 'city_code', 'tax_regime', 'simples_rate', 'iss_rate', 'service_code',
                'nbs_code', 'operation_code', 'cst', 'class_code', 'dps_series', 'issue_day', 'monthly_enabled']));
            $input['monthly_enabled'] ??= false;
            $saved = (new CompanyNfse())->save($user, $input);
            return 'Dados da nota da Connect gravados.' . ($saved['monthly_enabled'] ? ' A nota de cada condomínio sai sozinha a partir do dia ' . $saved['issue_day'] . ' de cada mês.' : '');
        });
    }

    public function saveCompanyCertificate(array $data): void
    {
        $this->post($data, self::ROUTE . '#nota-connect', function (ManagementFees $service, User $user) use ($data): string {
            $upload = is_array($_FILES['certificate'] ?? null) ? $_FILES['certificate'] : [];
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($upload['tmp_name'] ?? ''))) {
                throw new InvalidArgumentException('Escolha o arquivo do certificado A1 (.pfx ou .p12).');
            }
            if (!preg_match('/\.(pfx|p12)$/i', (string)($upload['name'] ?? '')) || (int)($upload['size'] ?? 0) > NfseCertificates::MAX_BYTES) {
                throw new InvalidArgumentException('O certificado A1 é um arquivo .pfx ou .p12 pequeno.');
            }
            $pfx = (string)file_get_contents((string)$upload['tmp_name']);
            @unlink((string)$upload['tmp_name']);
            $settings = (new CompanyNfse())->saveCertificate($user, $pfx, is_string($data['password'] ?? null) ? $data['password'] : '');
            return 'Certificado da Connect salvo. Válido até ' . date('d/m/Y', (int)strtotime((string)$settings['certificate']['expires_on'])) . '.';
        });
    }

    public function removeCompanyCertificate(array $data): void
    {
        $this->post($data, self::ROUTE . '#nota-connect', function (ManagementFees $service, User $user): string {
            (new CompanyNfse())->removeCertificate($user);
            return 'Certificado da Connect removido. As notas dos honorários param até enviar outro.';
        });
    }

    private function download(array $data, callable $load): void
    {
        $user = $this->guard('view');
        if ($user === null) {
            return;
        }
        try {
            $file = $load($user, $this->id($data));
        } catch (RegistryNotFound) {
            http_response_code(404);
            echo 'Não encontrado.';
            return;
        } catch (DomainException $exception) {
            (new Message())->warning($exception->getMessage())->flash();
            redirect(erp_url(self::ROUTE));
            return;
        }
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9.\-]/i', '', $file['name']) . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo $file['xml'];
    }

    public function cancel(array $data): void
    {
        $id = $this->id($data);
        $back = self::ROUTE . (is_string($data['back'] ?? null) && ctype_digit($data['back']) ? '?' . self::EDIT_PARAM . '=' . $data['back'] . '#pedidos' : '');
        $this->post($data, $back, function (ManagementFees $service, User $user) use ($data, $id): string {
            $service->cancel($user, $id, $data['reason'] ?? null);
            return 'Pedido de nota cancelado.';
        });
    }

    private function post(array $data, string $back, callable $action): void
    {
        $user = $this->guard('manage');
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Tente de novo.')->flash();
            redirect(erp_url($back));
            return;
        }
        try {
            (new Message())->success($action(new ManagementFees(), $user))->flash();
        } catch (RegistryValidationException $exception) {
            (new Message())->error(implode(' ', $exception->errors))->flash();
        } catch (RegistryNotFound) {
            (new Message())->error('Não encontrado no seu escopo de condomínios.')->flash();
        } catch (DomainException | InvalidArgumentException $exception) {
            (new Message())->warning($exception->getMessage())->flash();
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'management_fees_action_failed']);
            (new Message())->error('Não foi possível gravar agora. Tente de novo em instantes.')->flash();
        }
        redirect(erp_url($back));
    }

    private function id(array $data): int
    {
        return (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    private function guard(string $action): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.management_fees.view', $user) || ($action === 'manage' && !Access::can('erp.management_fees.manage', $user))) {
            http_response_code(403);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, self::PAGE_ID, [
                'stateCode' => 403, 'stateTitle' => 'Acesso negado', 'withNavigation' => true,
                'stateMessage' => $action === 'manage' ? 'Você pode consultar os honorários, mas não alterar.' : 'Você não tem permissão para ver os honorários.',
            ], 'Acesso negado'));
            return null;
        }
        return $user;
    }
}

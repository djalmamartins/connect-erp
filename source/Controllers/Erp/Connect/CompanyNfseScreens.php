<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DomainException;
use InvalidArgumentException;
use Source\Core\Connect;
use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\ManagementFees;
use Source\Services\Erp\Nfse\CompanyNfse;
use Source\Services\Erp\Nfse\NfseCertificates;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\AppLogger;
use Source\Support\Message;

/**
 * ERP v1 — Minha empresa › nota fiscal da Connect para os condomínios (ADR 0811), em quatro telas leves, só para o
 * Administrador global (as mesmas regras do CompanyFinanceScreens: erp.company_finance.view/.manage e todos os
 * condomínios). O motor é o CompanyNfse (ADR 0808).
 *
 * CN-028 GET  /minha-empresa/notas-fiscais[/p/{page}]?competencia=&situacao=&busca=   notas emitidas e em andamento, 50 por página
 *        POST /minha-empresa/notas-fiscais/{id}/emitir | /cancelar                       enviar de novo / cancelar pedido não emitido
 *        GET  /minha-empresa/notas-fiscais/{id}/dps | /xml                               XML para conferir / nota autorizada
 * CN-029 GET  /minha-empresa/emitir-notas[/p/{page}]?competencia=                       o mês: contratos, pedidos, fila e quem falta
 *        POST /minha-empresa/emitir-notas/pedir | /enviar                               pedir as que faltam / enviar a fila do mês
 *        POST /minha-empresa/emitir-notas/{id}/emitir                                   pedir e emitir a de um condomínio
 * CN-030 GET  /minha-empresa/certificado-digital  e  POST [/remover]                     e-CNPJ A1 da Connect
 * CN-031 GET  /minha-empresa/dados-fiscais  e  POST                                      inscrição, regime, códigos e "emitir todo mês"
 * CSRF e padrão PRG em todo POST.
 */
final class CompanyNfseScreens extends Controller
{
    public const NOTES_ID = 'CN-028';
    public const ISSUE_ID = 'CN-029';
    public const CERT_ID = 'CN-030';
    public const DATA_ID = 'CN-031';
    public const NOTES_ROUTE = '/minha-empresa/notas-fiscais';
    public const ISSUE_ROUTE = '/minha-empresa/emitir-notas';
    public const CERT_ROUTE = '/minha-empresa/certificado-digital';
    public const DATA_ROUTE = '/minha-empresa/dados-fiscais';

    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    /** GET Nota fiscal (lista) */
    public function notes(array $data = []): void
    {
        $user = $this->guard('view', self::NOTES_ID);
        if ($user === null) {
            return;
        }
        $filters = ['competence' => self::competenceParam($_GET['competencia'] ?? null), 'situation' => self::pick($_GET['situacao'] ?? null, array_keys(CompanyNfse::SITUATIONS)),
            'search' => is_string($_GET['busca'] ?? null) ? mb_substr(trim($_GET['busca']), 0, 80) : ''];
        $view = ['notes' => null, 'notesFilters' => $filters, 'company' => null, 'notesError' => null, 'canManage' => CompanyFinanceScreens::allowed($user, 'manage')];
        if (!Connect::databaseDisabled()) {
            try {
                $service = new CompanyNfse();
                $view['notes'] = $service->notes($filters, self::page($data));
                $view['company'] = $service->settings();
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'company_nfse_notes_failed']);
                $view['notesError'] = 'Não foi possível carregar as notas agora. Tente de novo em instantes.';
            }
        }
        $this->render('pages/company/nfse-notes', $user, self::NOTES_ID, $view);
    }

    /** GET Emitir notas */
    public function issuePage(array $data = []): void
    {
        $user = $this->guard('view', self::ISSUE_ID);
        if ($user === null) {
            return;
        }
        $competence = self::competenceParam($_GET['competencia'] ?? null) ?? date('Y-m');
        $view = ['month' => null, 'monthCompetence' => $competence, 'company' => null, 'monthError' => null, 'canManage' => CompanyFinanceScreens::allowed($user, 'manage')];
        if (!Connect::databaseDisabled()) {
            try {
                $service = new CompanyNfse();
                $view['month'] = $service->month($competence, self::page($data));
                $view['company'] = $service->settings();
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'company_nfse_month_failed']);
                $view['monthError'] = 'Não foi possível carregar o mês agora. Tente de novo em instantes.';
            }
        }
        $this->render('pages/company/nfse-issue', $user, self::ISSUE_ID, $view);
    }

    /** GET Certificado digital */
    public function certificate(): void
    {
        $user = $this->guard('view', self::CERT_ID);
        if ($user !== null) {
            $this->render('pages/company/nfse-certificate', $user, self::CERT_ID, $this->settingsView($user));
        }
    }

    /** GET Dados fiscais */
    public function fiscalData(): void
    {
        $user = $this->guard('view', self::DATA_ID);
        if ($user !== null) {
            $this->render('pages/company/nfse-data', $user, self::DATA_ID, $this->settingsView($user));
        }
    }

    public function retry(array $data): void
    {
        $id = self::id($data);
        $this->post($data, self::NOTES_ROUTE . self::back($data), self::NOTES_ID, static fn (User $user): string => self::resultText((new CompanyNfse())->retry($user, $id)));
    }

    public function cancel(array $data): void
    {
        $id = self::id($data);
        $this->post($data, self::NOTES_ROUTE . self::back($data), self::NOTES_ID, static function (User $user) use ($data, $id): string {
            (new ManagementFees())->cancel($user, $id, $data['reason'] ?? null);
            return 'Pedido de nota cancelado.';
        });
    }

    public function dps(array $data): void
    {
        $this->download($data, static fn (User $user, int $id): array => ['name' => 'dps-connect-' . $id . '.xml', 'xml' => (new CompanyNfse())->preview($user, $id)]);
    }

    public function xml(array $data): void
    {
        $this->download($data, static fn (User $user, int $id): array => (new CompanyNfse())->nfseXml($user, $id));
    }

    public function requestMonth(array $data): void
    {
        $competence = self::competenceParam($data['competence'] ?? null) ?? '';
        $this->post($data, self::ISSUE_ROUTE . '?competencia=' . rawurlencode($competence), self::ISSUE_ID, static function (User $user) use ($competence): string {
            $count = (new CompanyNfse())->requestMonthBy($user, $competence);
            return $count === 0 ? 'Todos os condomínios do mês já têm pedido.' : $count . ' pedido(s) de nota criados. Agora clique em Enviar as notas da fila.';
        });
    }

    public function sendMonth(array $data): void
    {
        $competence = self::competenceParam($data['competence'] ?? null) ?? '';
        $this->post($data, self::ISSUE_ROUTE . '?competencia=' . rawurlencode($competence), self::ISSUE_ID, static function (User $user) use ($competence): string {
            $r = (new CompanyNfse())->issueMonth($user, $competence);
            return "Emitidas: {$r['issued']}. Com dado faltando: {$r['blocked']}. Recusadas: {$r['rejected']}. Sem resposta: {$r['failed']}."
                . ($r['blocked'] + $r['rejected'] + $r['failed'] > 0 ? ' Veja o motivo em Minha empresa › Nota fiscal.' : '');
        });
    }

    public function issueOne(array $data): void
    {
        $id = self::id($data);
        $competence = self::competenceParam($data['competence'] ?? null) ?? '';
        $this->post($data, self::ISSUE_ROUTE . '?competencia=' . rawurlencode($competence), self::ISSUE_ID,
            static fn (User $user): string => self::resultText((new CompanyNfse())->requestOne($user, $id, $competence)));
    }

    public function saveCertificate(array $data): void
    {
        $this->post($data, self::CERT_ROUTE, self::CERT_ID, static function (User $user) use ($data): string {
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

    public function removeCertificate(array $data): void
    {
        $this->post($data, self::CERT_ROUTE, self::CERT_ID, static function (User $user): string {
            (new CompanyNfse())->removeCertificate($user);
            return 'Certificado da Connect removido. As notas param até enviar outro.';
        });
    }

    public function saveData(array $data): void
    {
        $this->post($data, self::DATA_ROUTE, self::DATA_ID, static function (User $user) use ($data): string {
            $input = array_intersect_key($data, array_flip(['municipal_registration', 'city_code', 'tax_regime', 'simples_rate', 'iss_rate', 'service_code',
                'nbs_code', 'operation_code', 'cst', 'class_code', 'dps_series', 'issue_day', 'monthly_enabled']));
            $input['monthly_enabled'] ??= false;
            $saved = (new CompanyNfse())->save($user, $input);
            return 'Dados fiscais gravados.' . ($saved['monthly_enabled'] ? ' As notas saem sozinhas a partir do dia ' . $saved['issue_day'] . ' de cada mês.' : '');
        });
    }

    /** Texto do resultado de um envio (regra pura). */
    public static function resultText(array $result): string
    {
        return match ($result['status']) {
            'issued' => 'Nota emitida.' . (!empty($result['message']) ? ' ' . $result['message'] : ''),
            'blocked' => 'A nota não saiu: ' . $result['message'],
            'rejected' => 'A Receita recusou a nota: ' . $result['message'],
            default => (string)($result['message'] ?? 'A nota vai na próxima rodada.'),
        };
    }

    /** AAAA-MM válido ou null (regra pura). */
    public static function competenceParam(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : null;
    }

    private function settingsView(User $user): array
    {
        $view = ['company' => null, 'companyError' => null, 'canManage' => CompanyFinanceScreens::allowed($user, 'manage')];
        if (!Connect::databaseDisabled()) {
            try {
                $view['company'] = (new CompanyNfse())->settings();
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'company_nfse_settings_failed']);
                $view['companyError'] = 'Não foi possível carregar os dados agora. Tente de novo em instantes.';
            }
        }
        return $view;
    }

    private function download(array $data, callable $load): void
    {
        $user = $this->guard('view', self::NOTES_ID);
        if ($user === null) {
            return;
        }
        try {
            $file = $load($user, self::id($data));
        } catch (RegistryNotFound) {
            http_response_code(404);
            echo 'Não encontrado.';
            return;
        } catch (DomainException $exception) {
            (new Message())->warning($exception->getMessage())->flash();
            redirect(erp_url(self::NOTES_ROUTE));
            return;
        }
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9.\-]/i', '', $file['name']) . '"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo $file['xml'];
    }

    private function post(array $data, string $back, string $pageId, callable $action): void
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
            (new Message())->success($action($user))->flash();
        } catch (RegistryValidationException $exception) {
            (new Message())->error(implode(' ', $exception->errors))->flash();
        } catch (RegistryNotFound) {
            (new Message())->error('Não encontrado.')->flash();
        } catch (DomainException | InvalidArgumentException $exception) {
            (new Message())->warning($exception->getMessage())->flash();
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'company_nfse_action_failed']);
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

    /** Volta para a mesma lista (só filtros conhecidos). */
    private static function back(array $data): string
    {
        $query = array_filter(['competencia' => self::competenceParam($data['back_competence'] ?? null), 'situacao' => self::pick($data['back_situation'] ?? null, array_keys(CompanyNfse::SITUATIONS))]);
        return $query === [] ? '' : '?' . http_build_query($query);
    }

    private static function pick(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }

    private static function page(array $data): int
    {
        return max(1, (int)(filter_var($data['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1));
    }

    private static function id(array $data): int
    {
        return (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    private function guard(string $action, string $pageId): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!CompanyFinanceScreens::allowed($user, $action)) {
            http_response_code(403);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, $pageId, [
                'stateCode' => 403, 'stateTitle' => 'Acesso negado', 'withNavigation' => true,
                'stateMessage' => $action === 'manage' ? 'Você pode consultar, mas não alterar.' : 'A nota fiscal da Connect fica em Minha empresa, só para o Administrador global.',
            ], 'Acesso negado'));
            return null;
        }
        return $user;
    }
}

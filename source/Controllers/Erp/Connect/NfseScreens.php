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
use Source\Services\CondominiumScope;
use Source\Services\Erp\ErpSettings;
use Source\Services\Erp\Nfse\CondominiumNfse;
use Source\Services\Erp\Nfse\NfseCertificates;
use Source\Services\Erp\Nfse\NfseProfiles;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Erp\CondominiumContext;
use Source\Support\Message;

/**
 * ERP v1 — Condomínios › Nota fiscal (CN-024, ADR 0764): situação fiscal, conta dos 80%, certificado A1 e notas do
 * condomínio da barra superior. Sem condomínio escolhido, a lista de todos do escopo com a situação de cada um.
 *
 * GET  /condominios/nota-fiscal                               tela
 * POST /condominios/nota-fiscal/{id}/situacao                 grava a situação fiscal e os dados do contador
 * POST /condominios/nota-fiscal/{id}/certificado              envia ou troca o certificado A1 (.pfx/.p12 e senha)
 * POST /condominios/nota-fiscal/{id}/certificado/remover      apaga o certificado
 * POST /condominios/nota-fiscal/notas/{id}/emitir             emite agora / tenta de novo
 * GET  /condominios/nota-fiscal/notas/{id}/dps                XML da DPS que vai para a Receita (conferência, sem assinatura)
 * GET  /condominios/nota-fiscal/notas/{id}/xml                XML da nota autorizada
 * POST /condominios/nota-fiscal/moradores                     liga/desliga a nota para proprietários e inquilinos (ADR 0808)
 * Ver: erp.access + erp.nfse.view. Mudar: erp.nfse.manage. CSRF e padrão PRG; o certificado e a senha nunca voltam.
 */
final class NfseScreens extends Controller
{
    public const PAGE_ID = 'CN-024';
    public const ROUTE = '/condominios/nota-fiscal';
    public const PERMISSION = 'erp.nfse.view';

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
        $data = ['nfse' => null, 'nfseError' => null, 'canManage' => Access::can('erp.nfse.manage', $user), 'flash' => (new Session())->flash()];
        if (!Connect::databaseDisabled()) {
            try {
                $data['nfse'] = self::screen($user, CondominiumContext::id());
            } catch (RegistryNotFound) {
                $data['nfseError'] = 'Condomínio não encontrado no seu escopo.';
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'nfse_screen_failed']);
                $data['nfseError'] = 'Não foi possível carregar a nota fiscal agora. Tente de novo em instantes.';
            }
        }
        header('Cache-Control: no-store, private');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        echo $this->view->render('pages/condominiums/nfse', (new Panel())->layoutData($user, self::PAGE_ID, $data));
    }

    /** Dados da tela (também usados pela API). */
    public static function screen(User $user, ?int $condominiumId): array
    {
        $profiles = new NfseProfiles();
        $engine = new CondominiumNfse();
        $out = ['enabled' => $engine->enabled(), 'residents_enabled' => $engine->residentsEnabled(), 'environment' => CondominiumNfse::environment(),
            'condominium' => null, 'list' => []];
        if ($condominiumId === null) {
            foreach ((new CondominiumScope())->allowed($user) as $row) {
                if (($row['status'] ?? 'active') !== 'active') {
                    continue;
                }
                $id = (int)$row['id'];
                $out['list'][] = ['id' => $id, 'name' => (string)$row['name'], 'profile' => $profiles->load($id), 'share' => $profiles->revenueShare($id),
                    'certificate' => (new NfseCertificates())->status($user, $id)];
            }
            return $out;
        }
        $certificates = new NfseCertificates();
        $out['condominium'] = ['id' => $condominiumId, 'name' => (string)(CondominiumContext::current()['name'] ?? ''), 'profile' => $profiles->get($user, $condominiumId),
            'share' => $profiles->revenueShare($condominiumId), 'certificate' => $certificates->status($user, $condominiumId),
            'documents' => $engine->documents($user, $condominiumId), 'counts' => $engine->counts($condominiumId)];
        return $out;
    }

    public function saveProfile(array $data): void
    {
        $id = $this->id($data);
        $this->post($data, function (User $user) use ($data, $id): string {
            $input = array_intersect_key($data, array_flip(['situation', 'starts_on', 'issue_moment', 'city_code', 'operation_code', 'cst', 'class_code', 'nbs_code', 'dps_series']));
            $profile = (new NfseProfiles())->save($user, $id, $input);
            return 'Situação fiscal gravada: ' . NfseProfiles::SHORT[$profile['situation']] . '.';
        });
    }

    public function saveCertificate(array $data): void
    {
        $id = $this->id($data);
        $this->post($data, function (User $user) use ($data, $id): string {
            $upload = is_array($_FILES['certificate'] ?? null) ? $_FILES['certificate'] : [];
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($upload['tmp_name'] ?? ''))) {
                throw new InvalidArgumentException('Escolha o arquivo do certificado A1 (.pfx ou .p12).');
            }
            if (!preg_match('/\.(pfx|p12)$/i', (string)($upload['name'] ?? ''))) {
                throw new InvalidArgumentException('O certificado A1 é um arquivo .pfx ou .p12.');
            }
            if ((int)($upload['size'] ?? 0) > NfseCertificates::MAX_BYTES) {
                throw new InvalidArgumentException('Arquivo grande demais para um certificado A1.');
            }
            $pfx = (string)file_get_contents((string)$upload['tmp_name']);
            @unlink((string)$upload['tmp_name']);
            $status = (new NfseCertificates())->save($user, $id, $pfx, is_string($data['password'] ?? null) ? $data['password'] : '');
            return 'Certificado salvo. Válido até ' . date('d/m/Y', (int)strtotime($status['expires_on'])) . '.';
        });
    }

    public function removeCertificate(array $data): void
    {
        $id = $this->id($data);
        $this->post($data, function (User $user) use ($id): string {
            (new NfseCertificates())->remove($user, $id);
            return 'Certificado removido. As notas deste condomínio param até enviar outro.';
        });
    }

    /**
     * Chave "Nota para moradores" (ADR 0808): desliga de vez a nota do condomínio para proprietários e inquilinos.
     * Global, então só quem acessa todos os condomínios muda (a mesma regra do ErpSettings).
     */
    public function residents(array $data): void
    {
        $this->post($data, function (User $user) use ($data): string {
            $on = ($data['on'] ?? '') === '1';
            (new ErpSettings())->set($user, null, CondominiumNfse::RESIDENTS_KEY, $on);
            return $on ? 'Nota para moradores ligada. Ela só sai nos condomínios em "Regime regular".'
                : 'Nota para moradores desligada. Nenhuma nota sai para proprietários e inquilinos.';
        });
    }

    public function issue(array $data): void
    {
        $id = $this->id($data);
        $this->post($data, function (User $user) use ($id): string {
            $result = (new CondominiumNfse())->retry($user, $id);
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
        $this->download($data, static function (User $user, int $id): array {
            return ['name' => 'dps-' . $id . '.xml', 'xml' => (new CondominiumNfse())->preview($user, $id)];
        });
    }

    public function xml(array $data): void
    {
        $this->download($data, static fn (User $user, int $id): array => (new CondominiumNfse())->nfseXml($user, $id));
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

    private function post(array $data, callable $action): void
    {
        $back = self::ROUTE;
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
            (new Message())->success($action($user))->flash();
        } catch (RegistryValidationException $exception) {
            (new Message())->error(implode(' ', $exception->errors))->flash();
        } catch (RegistryNotFound) {
            (new Message())->error('Não encontrado no seu escopo de condomínios.')->flash();
        } catch (InvalidArgumentException | DomainException $exception) {
            (new Message())->warning($exception->getMessage())->flash();
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'nfse_action_failed']);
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
        if (!Access::can('erp.access', $user) || !Access::can(self::PERMISSION, $user) || ($action === 'manage' && !Access::can('erp.nfse.manage', $user))) {
            http_response_code(403);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, self::PAGE_ID, [
                'stateCode' => 403, 'stateTitle' => 'Acesso negado', 'withNavigation' => true,
                'stateMessage' => $action === 'manage' ? 'Você pode consultar a nota fiscal, mas não alterar.' : 'Você não tem permissão para ver a nota fiscal dos condomínios.',
            ], 'Acesso negado'));
            return null;
        }
        return $user;
    }
}

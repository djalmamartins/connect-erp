<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Connect;
use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\TimeClock;
use Source\Services\Erp\TimeClockError;
use Source\Services\Erp\TimeClockRules;
use Source\Support\Access;
use Source\Support\AppLogger;
use Source\Support\Erp\CondominiumContext;
use Source\Support\Message;
use Source\Support\QrCode;

/**
 * ERP v1 — Ponto dos funcionários (Operacional › Rotina, CN-015, ADR 0697).
 *
 * Funcionários do condomínio da barra superior (?quem=equipe = equipe da Connect, só acesso global): celular de cada
 * um (gerar código de ativação, desligar), espelho do mês (?pessoa=employee:12&mes=2026-11), pedidos de ajuste para
 * aprovar e recusar, o escritório da Connect e o QR code da portaria para imprimir (?qr=1). Toda ação é POST com CSRF
 * e padrão PRG, pelo mesmo serviço da API /api/v1/time-clock. Permissões: erp.time_clock.view e .manage.
 */
final class TimeClockScreens extends Controller
{
    public const PAGE_ID = 'CN-015';
    public const ROUTE = '/operacional/ponto';

    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    /** GET /operacional/ponto */
    public function index(): void
    {
        $user = $this->guard('view');
        if ($user === null) {
            return;
        }
        $team = ($_GET['quem'] ?? '') === 'equipe';
        $condo = $team ? null : CondominiumContext::id();
        $data = ['clockTeam' => $team, 'clockCondo' => $condo, 'clockWorkers' => [], 'clockAdjustments' => [], 'clockMirror' => null, 'clockPerson' => null,
            'clockMonth' => TimeClockRules::month($_GET['mes'] ?? null) ?? TimeClockRules::now()->format('Y-m'), 'clockOffices' => [], 'clockQr' => null,
            'clockError' => null, 'canManage' => Access::can('erp.time_clock.manage', $user), 'canTeam' => false, 'flash' => (new Session())->flash()];
        if (!Connect::databaseDisabled()) {
            try {
                $service = new TimeClock();
                $data['canTeam'] = (new CondominiumScope())->hasGlobalAccess($user);
                if ($team || $condo !== null) {
                    $data['clockWorkers'] = $service->workers($user, $condo);
                    $data['clockAdjustments'] = $service->adjustments($user, $condo, null);
                }
                if ($team) {
                    $data['clockOffices'] = $service->offices($user);
                } elseif ($condo !== null) {
                    $data['clockQr'] = $service->qrFor($user, $condo);
                }
                $person = self::person($_GET['pessoa'] ?? null);
                if ($person !== null) {
                    $data['clockPerson'] = $person;
                    $data['clockMirror'] = $service->mirrorFor($user, $person[0], $person[1], $data['clockMonth']);
                }
            } catch (TimeClockError $error) {
                $data['clockError'] = $error->getMessage();
            } catch (\Throwable $error) {
                AppLogger::exception($error, 'erp', ['event_type' => 'time_clock_screen_failed']);
                $data['clockError'] = 'Não foi possível carregar o ponto agora. Tente de novo em instantes.';
            }
        }
        header('Cache-Control: no-store, private');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        if (($_GET['qr'] ?? '') === '1' && $data['clockQr'] !== null) {
            echo $this->view->render('pages/time-clock/qr-document', ['qrSvg' => QrCode::svg($data['clockQr']['content'], 320, 'QR code do ponto'), 'qrCondo' => self::condoName($condo), 'qr' => $data['clockQr']]);
            return;
        }
        echo $this->view->render('pages/time-clock/index', (new Panel())->layoutData($user, self::PAGE_ID, $data));
    }

    /** POST /operacional/ponto/celular  (tipo, id) — gera o código de ativação (fica na linha da pessoa até ser usado, ADR 0721). */
    public function issue(array $data): void
    {
        $this->post($data, function (TimeClock $service, User $user) use ($data): string {
            $result = $service->issueActivation($user, (string)($data['tipo'] ?? ''), (int)($data['id'] ?? 0));
            return 'Código de ativação: ' . substr($result['code'], 0, 3) . ' ' . substr($result['code'], 3) . '. Vale por 24 horas e só uma vez. No app Connect Ponto, a pessoa digita o CPF e este código.'
                . (\Source\Support\SecretBox::isConfigured() ? ' Ele fica também na linha da pessoa, aqui embaixo, até ser usado.' : '');
        });
    }

    /** POST /operacional/ponto/ajustar  (pessoa, mes, acao = incluir|corrigir|desconsiderar, marcacao, data, hora, motivo) — ADR 0721. */
    public function adjust(array $data): void
    {
        $person = self::person($data['pessoa'] ?? null);
        $month = TimeClockRules::month($data['mes'] ?? null);
        $query = array_filter(['quem' => ($data['quem'] ?? '') === 'equipe' ? 'equipe' : null,
            'pessoa' => $person !== null ? $person[0] . ':' . $person[1] : null, 'mes' => $month]);
        $suffix = ($query !== [] ? '?' . http_build_query($query) : '') . '#espelho';
        $this->post($data, function (TimeClock $service, User $user) use ($data, $person): string {
            if ($person === null) {
                throw new TimeClockError('validation_failed', 'Escolha a pessoa no quadro e abra o espelho dela.');
            }
            $kind = ['incluir' => 'include', 'corrigir' => 'correct', 'desconsiderar' => 'disregard'][(string)($data['acao'] ?? '')] ?? '';
            $date = trim((string)($data['data'] ?? ''));
            $hour = trim((string)($data['hora'] ?? ''));
            $at = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && preg_match('/^\d{2}:\d{2}$/', $hour) === 1 ? $date . ' ' . $hour . ':00' : '';
            $service->adjustByManager($user, $person[0], $person[1], ['kind' => $kind, 'punch_id' => (int)($data['marcacao'] ?? 0),
                'punched_at' => $at, 'reason' => (string)($data['motivo'] ?? '')]);
            return ['include' => 'Batida incluída.', 'correct' => 'Horário corrigido.', 'disregard' => 'Batida desconsiderada.'][$kind]
                . ' A batida original continua guardada e o ajuste fica registrado com o seu nome e o motivo.';
        }, $suffix);
    }

    /** POST /operacional/ponto/celular/{id}/desligar */
    public function revoke(array $data): void
    {
        $this->post($data, function (TimeClock $service, User $user) use ($data): string {
            $service->revokeDevice($user, (int)($data['id'] ?? 0));
            return 'Celular desligado. Para voltar a bater ponto, gere um código novo.';
        });
    }

    /** POST /operacional/ponto/ajustes/{id}  (decisao = aprovar|recusar, nota) */
    public function decide(array $data): void
    {
        $this->post($data, function (TimeClock $service, User $user) use ($data): string {
            $approve = ($data['decisao'] ?? '') === 'aprovar';
            $service->decide($user, (int)($data['id'] ?? 0), $approve, isset($data['nota']) ? (string)$data['nota'] : null);
            return $approve ? 'Ajuste aprovado. A marcação original continua guardada.' : 'Ajuste recusado.';
        });
    }

    /** POST /operacional/ponto/escritorio */
    public function office(array $data): void
    {
        $this->post($data, function (TimeClock $service, User $user) use ($data): string {
            $service->saveOffice($user, ['id' => $data['id'] ?? null, 'name' => $data['nome'] ?? '', 'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null, 'radius_m' => $data['raio'] ?? TimeClockRules::DEFAULT_RADIUS_M, 'active' => isset($data['ativo'])]);
            return 'Escritório salvo.';
        }, '?quem=equipe');
    }

    /** POST /operacional/ponto/qr — troca o QR da portaria (o impresso antes deixa de valer). */
    public function renewQr(array $data): void
    {
        $this->post($data, function (TimeClock $service, User $user): string {
            $condo = CondominiumContext::id();
            if ($condo === null) {
                throw new TimeClockError('validation_failed', 'Escolha o condomínio na barra de cima.');
            }
            $service->qrFor($user, $condo, true);
            return 'QR code trocado. Imprima o novo e tire o antigo da portaria.';
        });
    }

    /** "employee:12" ou "team:3" (regra pura). */
    public static function person(mixed $value): ?array
    {
        if (!is_string($value) || preg_match('/^(employee|team):([1-9]\d{0,9})$/', $value, $m) !== 1) {
            return null;
        }
        return [$m[1], (int)$m[2]];
    }

    /** @param callable(TimeClock, User): string $action */
    private function post(array $data, callable $action, string $suffix = ''): void
    {
        $back = erp_url(self::ROUTE) . ($suffix !== '' ? $suffix : (($data['quem'] ?? '') === 'equipe' ? '?quem=equipe' : ''));
        $user = $this->guard('manage');
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Tente de novo.')->flash();
            redirect($back);
            return;
        }
        try {
            (new Message())->success($action(new TimeClock(), $user))->flash();
        } catch (TimeClockError $error) {
            (new Message())->warning($error->getMessage())->flash();
        } catch (\Throwable $error) {
            AppLogger::exception($error, 'erp', ['event_type' => 'time_clock_action_failed']);
            (new Message())->error('Não foi possível concluir agora. Tente de novo em instantes.')->flash();
        }
        redirect($back);
    }

    private static function condoName(?int $id): string
    {
        $option = $id !== null ? CondominiumContext::option($id) : null;
        return $option !== null ? (string)$option['name'] : 'Condomínio';
    }

    private function guard(string $action): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can('erp.time_clock.view', $user) || ($action === 'manage' && !Access::can('erp.time_clock.manage', $user))) {
            http_response_code(403);
            echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, self::PAGE_ID, [
                'stateCode' => 403, 'stateTitle' => 'Acesso negado', 'withNavigation' => true,
                'stateMessage' => $action === 'manage' ? 'Você pode consultar o ponto, mas não mudar celulares nem ajustes.' : 'Você não tem permissão para ver o ponto dos funcionários.',
            ], 'Acesso negado'));
            return null;
        }
        return $user;
    }
}

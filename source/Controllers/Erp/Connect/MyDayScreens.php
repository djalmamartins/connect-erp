<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use DateTimeImmutable;
use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\MyDay;
use Source\Services\Erp\MyDayBills;
use Source\Services\Erp\MyDayError;
use Source\Services\Erp\MyDayRecurrence;
use Source\Services\Erp\MyDayRoutines;
use Source\Services\Erp\VisitCycle;
use Source\Services\Support\SacDesk;
use Source\Support\Access;

/**
 * ERP v1 — Meu Dia (CN-010, ADR 0630): agenda do dia e da semana, o que falta agendar e o painel da visita,
 * de quem está logado (ou, com erp.myday.team, de alguém da equipe). Regras em MyDay, as mesmas da API
 * /api/v1/my-day. Formulários com CSRF e padrão PRG, sem depender de JavaScript.
 */
final class MyDayScreens extends Controller
{
    public const PAGE_ID = 'CN-010';
    public const BASE = '/meu-dia';

    private MyDay $service;

    /** O router passa ele mesmo como primeiro argumento (Source\Core\Router): só um MyDay é aproveitado. */
    public function __construct(mixed $service = null)
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
        $this->service = $service instanceof MyDay ? $service : new MyDay();
    }

    /** GET /meu-dia?data=AAAA-MM-DD&pessoa=ID&visao=dia|semana&condominio=ID */
    public function index(): void
    {
        $user = $this->guard();
        if ($user === null) {
            return;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)($_GET['data'] ?? '')) ?: new DateTimeImmutable('today');
        $personId = (int)($_GET['pessoa'] ?? 0) ?: null;
        try {
            $owner = $this->service->owner($user, $personId);
            $day = $this->service->day($owner, $date);
        } catch (MyDayError $error) {
            $this->state($user, $error);
            return;
        }
        // Painel da visita: o condomínio pedido, ou o da primeira vistoria do dia (fora do acesso de quem vê: sem painel).
        $panelId = (int)($_GET['visita'] ?? 0) ?: ($day['day_visits'][0]['condominium_id'] ?? null);
        try {
            $panel = $panelId !== null ? $this->service->visitPanel($user, (int)$panelId) : null;
        } catch (MyDayError) {
            $panel = null;
        }
        $session = new Session();
        if ((int)$owner->id === (int)$user->id) {
            // Selo do menu (ADR 0658) com a mesma conta da tela.
            $session->set('erpMyDayLate', ['user' => (int)$user->id, 'at' => time(), 'count' => (int)$day['summary']['overdue']]);
        }
        $flash = $session->has('erpMyDayFlash') ? (array)$session->erpMyDayFlash : null;
        $errors = $session->has('erpMyDayErrors') ? (array)$session->erpMyDayErrors : [];
        $old = $session->has('erpMyDayOld') ? (array)$session->erpMyDayOld : [];
        $session->unset('erpMyDayFlash');
        $session->unset('erpMyDayErrors');
        $session->unset('erpMyDayOld');
        $this->noCache();
        echo $this->view->render('pages/my-day/index', (new Panel())->layoutData($user, self::PAGE_ID, [
            'day' => $day,
            'panel' => $panel,
            'view' => ($_GET['visao'] ?? '') === 'semana' ? 'semana' : 'dia',
            'team' => $this->service->canSeeTeam($user) ? $this->service->team() : [],
            'condominiums' => (new CondominiumScope())->allowed($user),
            'longDate' => MyDay::longDate($date),
            'flash' => $flash,
            'errors' => $errors,
            'old' => $old,
            'base' => self::BASE,
            'self' => (int)$owner->id === (int)$user->id,
            // "Agendar" num chamado da lista abre o formulário já preenchido com ele.
            // Balão do SAC (ADR 0631): só quem atende escolhe se aparece como online no site.
            'sacPublic' => $this->sacPublic($user),
            'schedule' => array_values(array_filter($day['to_schedule'], static fn (array $t): bool => $t['id'] === (int)($_GET['agendar'] ?? 0)))[0] ?? null,
        ], 'Meu Dia'));
    }

    /** POST /meu-dia/compromissos */
    public function store(): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        $back = $this->backUrl($_POST);
        try {
            $made = $this->service->create($user, $_POST);
        } catch (MyDayError $error) {
            $old = $_POST;
            unset($old['csrf']);
            $session = new Session();
            $session->set('erpMyDayErrors', $error->errors);
            $session->set('erpMyDayOld', $old);
            $this->flash('danger', $error->getMessage());
            redirect($back . '#novo-compromisso');
            return;
        }
        (new Session())->unset('erpMyDayLate');
        $this->flash('success', $made['recurrence_id'] !== null
            ? 'Tarefa que se repete criada: ' . $made['created'] . ($made['created'] === 1 ? ' dia já está' : ' dias já estão') . ' na agenda, e os próximos entram sozinhos.'
            : (!empty($made['shifted_from'])
                ? 'Compromisso marcado para ' . \Source\Services\Erp\WeekendShift::label((string)$made['date']) . ': ' . \Source\Services\Erp\WeekendShift::label((string)$made['shifted_from'])
                    . ' não é dia útil, então fica no dia útil anterior. Se precisar, passe para o próximo dia útil.'
                : 'Compromisso marcado.'));
        redirect($back);
    }

    /** POST /meu-dia/compromissos/{id}/proximo-dia-util — passar para a segunda (ADR 0771). */
    public function pushForward(array $data): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        $id = (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        try {
            $moved = $this->service->pushForward($user, $id);
        } catch (MyDayError $error) {
            $this->flash('danger', $error->errors !== [] ? (string)array_values($error->errors)[0] : $error->getMessage());
            redirect($this->backUrl($_POST));
            return;
        }
        (new Session())->unset('erpMyDayLate');
        $this->flash('success', 'Passou para ' . \Source\Services\Erp\WeekendShift::label(substr($moved['starts_at'], 0, 10)) . '.');
        redirect($this->backUrl($_POST));
    }

    /** POST /meu-dia/repeticoes/{id}/parar — parar de repetir (ADR 0689). */
    public function stopRecurrence(array $data): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        $id = (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        try {
            $removed = (new MyDayRecurrence())->stop($user, $id);
        } catch (MyDayError $error) {
            $this->flash('danger', $error->getMessage());
            redirect($this->backUrl($_POST));
            return;
        }
        $this->flash('success', 'Pronto: não se repete mais.' . ($removed > 0 ? ' ' . $removed . ($removed === 1 ? ' data futura saiu' : ' datas futuras saíram') . ' da agenda.' : ''));
        redirect($this->backUrl($_POST));
    }

    /** GET /meu-dia/visitas?quinzena=AAAA-MM-1|2 — visitas da quinzena em todos os prédios (ADR 0689). */
    public function visits(): void
    {
        $user = $this->guard();
        if ($user === null) {
            return;
        }
        $date = VisitCycle::fromKey((string)($_GET['quinzena'] ?? '')) ?? new DateTimeImmutable('today');
        $cycle = (new VisitCycle())->overview($user, $date);
        $session = new Session();
        $flash = $session->has('erpMyDayFlash') ? (array)$session->erpMyDayFlash : null;
        $errors = $session->has('erpMyDayErrors') ? (array)$session->erpMyDayErrors : [];
        $old = $session->has('erpMyDayOld') ? (array)$session->erpMyDayOld : [];
        $session->unset('erpMyDayFlash');
        $session->unset('erpMyDayErrors');
        $session->unset('erpMyDayOld');
        $this->noCache();
        echo $this->view->render('pages/my-day/visits', (new Panel())->layoutData($user, self::PAGE_ID, [
            'cycle' => $cycle,
            'team' => $this->service->canSeeTeam($user) ? $this->service->team() : [],
            'me' => (int)$user->id,
            'flash' => $flash,
            'errors' => $errors,
            'old' => $old,
            'base' => self::BASE,
        ], 'Visitas da quinzena'));
    }

    /** POST /meu-dia/visitas/agendar — uma visita para cada prédio que falta na quinzena (ADR 0689). */
    public function scheduleVisits(): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        $period = VisitCycle::fromKey((string)($_POST['period'] ?? '')) !== null ? (string)$_POST['period'] : '';
        $back = erp_url(self::BASE . '/visitas' . ($period !== '' ? '?quinzena=' . rawurlencode($period) : ''));
        try {
            $result = (new VisitCycle())->schedule($user, $_POST);
        } catch (MyDayError $error) {
            $old = $_POST;
            unset($old['csrf']);
            $session = new Session();
            $session->set('erpMyDayErrors', $error->errors);
            $session->set('erpMyDayOld', $old);
            $this->flash('danger', $error->errors !== [] ? (string)array_values($error->errors)[0] : $error->getMessage());
            redirect($back);
            return;
        }
        $days = array_map(static fn (string $d): string => date('d/m', (int)strtotime($d)), $result['days']);
        $this->flash('success', $result['created'] . ($result['created'] === 1 ? ' visita agendada' : ' visitas agendadas') . ' em '
            . (count($days) === 1 ? $days[0] : implode(', ', array_slice($days, 0, -1)) . ' e ' . end($days)) . '. Elas já estão no Meu Dia de quem vai.');
        redirect($back);
    }

    /** POST /meu-dia/compromissos/{id}/situacao */
    public function status(array $data): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        $id = (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        $status = (string)($_POST['status'] ?? '');
        try {
            $this->service->setEventStatus($user, $id, $status);
        } catch (MyDayError $error) {
            $this->flash('danger', $error->getMessage());
            redirect($this->backUrl($_POST));
            return;
        }
        (new Session())->unset('erpMyDayLate');
        $this->flash('success', ['completed' => 'Compromisso concluído.', 'cancelled' => 'Compromisso cancelado.'][$status] ?? 'Compromisso reaberto.');
        redirect($this->backUrl($_POST));
    }

    /** POST /meu-dia/contas/{id}/paguei — Paguei: baixa a conta pelo Meu Dia (ADR 0706). */
    public function payBill(array $data): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        $id = (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        try {
            $bill = (new MyDayBills())->pay($user, $id, ['paid_on' => $_POST['paid_on'] ?? '', 'bank_account_id' => $_POST['bank_account_id'] ?? '']);
        } catch (MyDayError $error) {
            $this->flash('danger', $error->errors !== [] ? (string)array_values($error->errors)[0] : $error->getMessage());
            redirect($this->backUrl($_POST));
            return;
        }
        (new Session())->unset('erpMyDayLate');
        $this->flash('success', 'Pronto: ' . $bill['description'] . ' paga em ' . date('d/m', (int)strtotime((string)$bill['paid_on'])) . '. A baixa já está em Contas a pagar.');
        redirect($this->backUrl($_POST));
    }

    /** POST /meu-dia/rotinas/feito — Feito de uma rotina automática (ADR 0758): routine, condominium_id e period. */
    public function checkRoutine(): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        try {
            $result = (new MyDayRoutines())->check($user, (string)($_POST['routine'] ?? ''), (int)($_POST['condominium_id'] ?? 0), (string)($_POST['period'] ?? ''),
                ($_POST['done'] ?? '1') !== '0');
        } catch (MyDayError $error) {
            $this->flash('danger', $error->getMessage());
            redirect($this->backUrl($_POST));
            return;
        }
        (new Session())->unset('erpMyDayLate');
        $this->flash('success', $result['done'] ? 'Feito: ' . $result['title'] . '. Saiu do Meu Dia de quem acompanha também.' : 'Desfeito: ' . $result['title'] . ' voltou para o Meu Dia.');
        redirect($this->backUrl($_POST));
    }

    /** POST /meu-dia/contas/{id}/debito — débito automático caiu (ok=1) ou não caiu (ok=0) (ADR 0706). */
    public function debitBill(array $data): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        $id = (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        $ok = ($_POST['ok'] ?? '') === '1';
        try {
            $bill = (new MyDayBills())->debit($user, $id, ['ok' => $ok, 'note' => $_POST['note'] ?? '']);
        } catch (MyDayError $error) {
            $this->flash('danger', $error->errors !== [] ? (string)array_values($error->errors)[0] : $error->getMessage());
            redirect($this->backUrl($_POST));
            return;
        }
        (new Session())->unset('erpMyDayLate');
        $this->flash('success', $ok
            ? 'Conferido: o débito de ' . $bill['description'] . ' caiu e a conta foi baixada.'
            : 'Registrado: o débito de ' . $bill['description'] . ' não caiu. Os gerentes foram avisados e a conta continua em vermelho até ser paga.');
        redirect($this->backUrl($_POST));
    }

    /** POST /meu-dia/sac: a própria pessoa autoriza (ou retira) aparecer no balão do SAC do site. */
    public function sac(): void
    {
        $user = $this->guardPost();
        if ($user === null) {
            return;
        }
        if (!Access::can('support.manage', $user)) {
            $this->flash('danger', 'Só quem atende chamados aparece no balão do SAC.');
            redirect($this->backUrl($_POST));
            return;
        }
        $public = ($_POST['public'] ?? '') === '1';
        (new SacDesk())->setPublic($user, $public);
        $this->flash('success', $public ? 'Pronto: quando você estiver no sistema, o site mostra seu primeiro nome e foto no balão do SAC.' : 'Pronto: você não aparece mais no balão do SAC.');
        redirect($this->backUrl($_POST));
    }

    /* ---------------------------------------------------------------- internos */

    /** null: a pessoa não atende chamados (sem a escolha na tela). */
    private function sacPublic(User $user): ?bool
    {
        if (!Access::can('support.manage', $user)) {
            return null;
        }
        try {
            return (new SacDesk())->isPublic($user);
        } catch (\Throwable) {
            return null;
        }
    }


    /** Volta para o mesmo dia, pessoa e visão de onde o formulário saiu (só valores validados). */
    private function backUrl(array $input): string
    {
        $query = [];
        if (DateTimeImmutable::createFromFormat('!Y-m-d', (string)($input['back_date'] ?? $input['date'] ?? '')) !== false) {
            $query['data'] = (string)($input['back_date'] ?? $input['date']);
        }
        if (($person = (int)($input['back_person'] ?? 0)) > 0) {
            $query['pessoa'] = $person;
        }
        if (($input['back_view'] ?? '') === 'semana') {
            $query['visao'] = 'semana';
        }
        return erp_url(self::BASE . ($query !== [] ? '?' . http_build_query($query) : ''));
    }

    private function guard(): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!Access::can('erp.access', $user)) {
            $this->state($user, new MyDayError('forbidden', 'Você não tem acesso ao ERP.', 403));
            return null;
        }
        return $user;
    }

    private function guardPost(): ?User
    {
        $user = $this->guard();
        if ($user === null) {
            return null;
        }
        if (!csrf_verify($_POST)) {
            $this->flash('danger', 'Sua sessão expirou. Envie de novo.');
            redirect(erp_url(self::BASE));
            return null;
        }
        return $user;
    }

    private function noCache(): void
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, private');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: same-origin');
        }
    }

    private function flash(string $type, string $text): void
    {
        (new Session())->set('erpMyDayFlash', ['type' => $type, 'text' => $text]);
    }

    private function state(User $user, MyDayError $error): void
    {
        http_response_code($error->status);
        $title = $error->status === 404 ? 'Não encontrado' : ($error->status === 403 ? 'Acesso negado' : 'Não foi possível abrir');
        echo $this->view->render('pages/system/state', (new Panel())->layoutData($user, self::PAGE_ID, [
            'stateCode' => $error->status, 'stateTitle' => $title, 'stateMessage' => $error->getMessage(), 'withNavigation' => true,
        ], $title));
    }
}

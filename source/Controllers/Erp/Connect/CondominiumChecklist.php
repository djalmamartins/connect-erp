<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Controller;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\CondominiumAccessDenied;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Antivirus\UploadScanUnavailable;
use Source\Services\OnboardingAttachments;
use Source\Services\OnboardingChecklist;
use Source\Services\OnboardingComments;
use Source\Services\OnboardingItemNotFound;
use Source\Services\OnboardingValidationError;
use Source\Services\Erp\FixedBills;
use Source\Support\Access;

/**
 * ERP v1 — checklist de chegada do condomínio (ADR 0013).
 *
 * Leitura com erp.condominiums.view; alterações com erp.condominiums.manage e CSRF.
 * O escopo do condomínio é sempre verificado no servidor (CondominiumScope) e, fora
 * dele, a resposta é 404 para não revelar condomínios de outros usuários.
 *
 * Quadro da equipe (ADR 0694): tabela por categoria com a situação colorida, ficha do item ao lado (?item=ID),
 * anexo que vai para Documentos do prédio (e para o app do morador quando marcado), conversa da equipe e o
 * dia de trabalho que entra no Meu Dia do responsável. Anexar exige também erp.documents.manage; conversar
 * exige só ver o checklist.
 */
final class CondominiumChecklist extends Controller
{
    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    public function show(array $data): void
    {
        $user = $this->authorize('erp.condominiums.view');
        $condominium = $user ? $this->condominium($user, $data) : null;
        if ($condominium === null) {
            return;
        }
        $service = new OnboardingChecklist();
        $items = $service->items($condominium['id']);
        $canManage = Access::can('erp.condominiums.manage', $user);
        $editing = (int)($_GET['item'] ?? 0);
        $comments = [];
        if ($editing > 0 && in_array($editing, array_column($items, 'id'), true)) {
            $comments = (new OnboardingComments())->list($condominium['id'], $editing);
        } else {
            $editing = 0;
        }
        echo $this->view->render('pages/condominiums/checklist', $this->layoutData($user, "Checklist de chegada — {$condominium['name']}", [
            'condominium' => $condominium,
            'items' => $items,
            'summary' => $service->summary($condominium['id'], $items),
            'canManage' => $canManage,
            'canCatalog' => Access::can('erp.onboarding.catalog', $user),
            'responsibles' => $canManage ? $service->responsibleOptions() : [],
            'editing' => $editing,
            'comments' => $comments,
            'canAttach' => $canManage && Access::can('erp.documents.manage', $user),
            'filter' => is_string($_GET['ver'] ?? null) ? (string)$_GET['ver'] : 'todos',
            'userId' => (int)$user->id,
            // Contas fixas do condomínio (ADR 0724): a ficha do item mostra os lançamentos fixos e o que falta.
            'fixedBills' => self::isFixedBillsItem($items, $editing) && Access::can('erp.recurring_entries.view', $user) ? (new FixedBills())->forCondominium($condominium['id']) : null,
            'canRecurring' => Access::can('erp.recurring_entries.manage', $user),
        ]));
    }

    public function start(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage');
        $condominium = $user ? $this->condominium($user, $data) : null;
        if ($condominium === null || !$this->csrf($user)) {
            return;
        }
        $created = (new OnboardingChecklist())->start($condominium['id'], (int)$user->id);
        $this->message->success($created > 0 ? "Checklist iniciado com {$created} itens." : 'O checklist já estava atualizado com o catálogo.')->flash();
        redirect($this->checklistUrl($condominium['id']));
    }

    public function update(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage');
        $condominium = $user ? $this->condominium($user, $data) : null;
        if ($condominium === null || !$this->csrf($user)) {
            return;
        }
        $itemId = (int)(filter_var($data['item'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        $input = array_intersect_key($_POST, array_flip(OnboardingChecklist::EDITABLE));
        // Ficha com a equipe (ADR 0698): sem nenhuma caixa marcada, o navegador não manda o campo; o marcador diz que a equipe veio.
        if (isset($_POST['team_present']) && !isset($input['team_user_ids'])) {
            $input['team_user_ids'] = [];
        }
        try {
            $item = (new OnboardingChecklist())->update($condominium['id'], $itemId, $input, (int)$user->id);
        } catch (OnboardingItemNotFound) {
            $this->state($user, 404, 'Item não encontrado', 'O item não existe neste checklist.');
            return;
        } catch (OnboardingValidationError $error) {
            $this->message->error(implode(' ', $error->errors))->flash();
            redirect($this->checklistUrl($condominium['id']) . '?item=' . $itemId . '#item-' . $itemId);
            return;
        }
        $suffix = $item['protocol'] && in_array($item['status'], OnboardingChecklist::OPEN_STATUSES, true) ? " Protocolo {$item['protocol']}." : '';
        $this->message->success("Item “{$item['title']}” atualizado.{$suffix}")->flash();
        // Mudança rápida pela tabela volta para a tabela; a ficha continua aberta quando veio dela.
        redirect($this->checklistUrl($condominium['id']) . (isset($_POST['keep_open']) ? '?item=' . $itemId : '') . '#item-' . $itemId);
    }

    public function attach(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage', 'erp.documents.manage');
        $condominium = $user ? $this->condominium($user, $data) : null;
        if ($condominium === null || !$this->csrf($user)) {
            return;
        }
        $itemId = self::id($data, 'item');
        $upload = is_array($_FILES['file'] ?? null) ? $_FILES['file'] : [];
        $input = array_intersect_key($_POST, array_flip(['title', 'folder']));
        $input['shared'] = ($_POST['shared'] ?? '') === '1';
        try {
            $attachment = (new OnboardingAttachments())->attach($user, $condominium['id'], $itemId, $upload, $input);
            $this->message->success("Arquivo “{$attachment['title']}” guardado em {$attachment['folder_label']}"
                . ($attachment['shared_with_residents'] ? ' e disponível no app do morador.' : '.'))->flash();
        } catch (OnboardingItemNotFound) {
            $this->state($user, 404, 'Item não encontrado', 'O item não existe neste checklist.');
            return;
        } catch (OnboardingValidationError $error) {
            $this->message->error(implode(' ', $error->errors))->flash();
        } catch (UploadScanUnavailable $error) {
            $this->message->error($error->getMessage())->flash();
        }
        redirect($this->checklistUrl($condominium['id']) . '?item=' . $itemId . '#anexos');
    }

    public function share(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage', 'erp.documents.manage');
        $condominium = $user ? $this->condominium($user, $data) : null;
        if ($condominium === null || !$this->csrf($user)) {
            return;
        }
        $itemId = self::id($data, 'item');
        $shared = ($_POST['shared'] ?? '') === '1';
        try {
            (new OnboardingAttachments())->share($user, $condominium['id'], $itemId, self::id($data, 'attachment'), $shared);
        } catch (OnboardingItemNotFound) {
            $this->state($user, 404, 'Anexo não encontrado', 'O anexo não existe neste item.');
            return;
        }
        $this->message->success($shared ? 'O arquivo agora aparece no app do morador.' : 'O arquivo saiu do app do morador.')->flash();
        redirect($this->checklistUrl($condominium['id']) . '?item=' . $itemId . '#anexos');
    }

    public function detach(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage');
        $condominium = $user ? $this->condominium($user, $data) : null;
        if ($condominium === null || !$this->csrf($user)) {
            return;
        }
        $itemId = self::id($data, 'item');
        try {
            (new OnboardingAttachments())->detach($user, $condominium['id'], $itemId, self::id($data, 'attachment'));
        } catch (OnboardingItemNotFound) {
            $this->state($user, 404, 'Anexo não encontrado', 'O anexo não existe neste item.');
            return;
        }
        $this->message->success('Anexo tirado do item. O arquivo continua em Documentos.')->flash();
        redirect($this->checklistUrl($condominium['id']) . '?item=' . $itemId . '#anexos');
    }

    public function comment(array $data): void
    {
        $user = $this->authorize('erp.condominiums.view');
        $condominium = $user ? $this->condominium($user, $data) : null;
        if ($condominium === null || !$this->csrf($user)) {
            return;
        }
        $itemId = self::id($data, 'item');
        try {
            (new OnboardingComments())->add($user, $condominium['id'], $itemId, (string)($_POST['body'] ?? ''));
        } catch (OnboardingItemNotFound) {
            $this->state($user, 404, 'Item não encontrado', 'O item não existe neste checklist.');
            return;
        } catch (OnboardingValidationError $error) {
            $this->message->error(implode(' ', $error->errors))->flash();
        }
        redirect($this->checklistUrl($condominium['id']) . '?item=' . $itemId . '#conversa');
    }

    private static function id(array $data, string $key): int
    {
        return (int)(filter_var($data[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    public function add(array $data): void
    {
        $user = $this->authorize('erp.condominiums.manage');
        $condominium = $user ? $this->condominium($user, $data) : null;
        if ($condominium === null || !$this->csrf($user)) {
            return;
        }
        try {
            $item = (new OnboardingChecklist())->addCustom($condominium['id'], (string)($_POST['category'] ?? ''), (string)($_POST['title'] ?? ''), (int)$user->id);
        } catch (OnboardingValidationError $error) {
            $this->message->error(implode(' ', $error->errors))->flash();
            redirect($this->checklistUrl($condominium['id']) . '#novo-item');
            return;
        }
        $this->message->success("Pendência registrada com o protocolo {$item['protocol']}.")->flash();
        redirect($this->checklistUrl($condominium['id']) . '#item-' . $item['id']);
    }

    /** @return array{id:int,name:string,document:?string,status:string}|null */
    private function condominium(User $user, array $data): ?array
    {
        $id = (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
        $scope = new CondominiumScope();
        try {
            $scope->assertAccess($user, $id);
        } catch (CondominiumAccessDenied) {
            $this->state($user, 404, 'Condomínio não encontrado', 'O condomínio não existe ou não está no seu escopo de acesso.');
            return null;
        }
        foreach ($scope->allowed($user) as $condominium) {
            if ($condominium['id'] === $id) {
                return $condominium;
            }
        }
        $this->state($user, 404, 'Condomínio não encontrado', 'O condomínio não existe ou não está no seu escopo de acesso.');
        return null;
    }

    private function csrf(User $user): bool
    {
        if (csrf_verify($_POST)) {
            return true;
        }
        $this->state($user, 419, 'Sessão expirada', 'Atualize a página e tente novamente.');
        return false;
    }

    /** Mesma regra do módulo Condomínios: sessão com 2FA concluído, erp.access e a permissão da ação. */
    private function authorize(string $permission, ?string $also = null): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect('/studio/login');
            return null;
        }
        if (!Access::can('erp.access', $user) || !Access::can($permission, $user) || ($also !== null && !Access::can($also, $user))) {
            $this->state($user, 403, 'Acesso negado', 'Você não tem permissão para acessar esta área do ERP.');
            return null;
        }
        return $user;
    }

    private function checklistUrl(int $condominiumId): string
    {
        return url("/erp/condominios/{$condominiumId}/checklist");
    }

    private function state(User $user, int $status, string $title, string $description): void
    {
        http_response_code($status);
        echo $this->view->render('pages/errors/state', $this->layoutData($user, $title, [
            'title' => $title, 'description' => $description,
        ]));
    }

    /** Moldura única do ERP (Panel::layoutData), com o menu ativo em Condomínios. */
    private function layoutData(User $user, string $title, array $data): array
    {
        return (new Panel())->layoutData($user, 'AP-004', $data, $title);
    }

    /** @param list<array<string, mixed>> $items */
    private static function isFixedBillsItem(array $items, int $itemId): bool
    {
        foreach ($items as $item) {
            if ($item['id'] === $itemId) {
                return ($item['code'] ?? null) === FixedBills::ITEM_CODE;
            }
        }
        return false;
    }
}

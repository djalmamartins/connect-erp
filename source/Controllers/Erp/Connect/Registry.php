<?php

declare(strict_types=1);

namespace Source\Controllers\Erp\Connect;

use Source\Core\Controller;
use Source\Core\Session;
use Source\Models\Auth;
use Source\Models\User;
use Source\Services\Erp\Registry\RegistryForbidden;
use Source\Services\Erp\Registry\RegistryInUse;
use Source\Services\Erp\Registry\RegistryLocked;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryPaymentLocked;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Services\Erp\FixedBills;
use Source\Services\Erp\ListDocument;
use Source\Services\Erp\ResidentWelcome;
use Source\Services\Erp\ReportExportLimit;
use Source\Services\Erp\VirtualDisk;
use Source\Support\Audit;
use Source\Support\Erp\RegistryExport;
use Source\Support\Access;
use Source\Support\Erp\CondominiumContext;
use Source\Support\Message;

/**
 * ERP v1 — telas dos cadastros (grupo Cadastros), todas pelo mesmo motor:
 * rota → este controller → RegistryService → MariaDB, o mesmo serviço da API
 * /api/v1/<recurso>. Formulários enviados por POST com CSRF e padrão PRG.
 *
 * Permissões: erp.access + erp.<cadastro>.view para ler, erp.<cadastro>.manage para
 * gravar ou excluir. Registro fora do escopo de condomínios responde 404.
 */
final class Registry extends Controller
{
    public function __construct()
    {
        parent::__construct(moves_container_path('erp', CONF_VIEW_ERP) . '/');
    }

    /** GET {rota}: listagem com filtros e paginação no servidor. */
    public function index(string $slug): void
    {
        $definition = RegistryService::definition($slug);
        $user = $this->authorize($definition, 'view');
        if ($user === null) {
            return;
        }
        $service = new RegistryService();
        $filters = [
            // Condomínio da barra superior (ADR 0030); o filtro ?condominio= troca o contexto no index.php.
            'condominium_id' => CondominiumContext::id(),
            // Cadastros com padrão da Connect (escopo optional) mostram o padrão junto (ADR 0032).
            'include_standard' => true,
            'status' => $_GET['situacao'] ?? null,
            'filter' => $_GET['tipo'] ?? null,
            'q' => $_GET['q'] ?? null,
            'page' => $_GET['pagina'] ?? 1,
            // ADR 0310: Ocupação das unidades e itens por página (50 por padrão; 100, 200 ou 500).
            'flag' => $_GET[$definition['flag_filter']['param'] ?? 'ocupacao'] ?? null,
            'per_page' => \Source\Support\Erp\PerPage::current(),
            // Vencimento de/até (teste do manual, 01/12/2026), só nas listas com date_filter.
            'date_from' => isset($definition['date_filter']) ? RegistryService::isoDate($_GET['de'] ?? null) : null,
            'date_to' => isset($definition['date_filter']) ? RegistryService::isoDate($_GET['ate'] ?? null) : null,
        ];
        // Download em PDF, Excel ou CSV com os mesmos filtros (revisão de 15/11 item 18, ADR 0314).
        $format = ListDocument::format($_GET['baixar'] ?? null);
        if ($format !== null) {
            $this->download($user, $definition, $service, $filters, $format);
            return;
        }
        $result = $service->list($user, $slug, $filters);
        echo $this->view->render('pages/registry/index', $this->layoutData($user, $definition, null, [
            'definition' => $definition,
            'result' => $result,
            'welcomeStates' => self::welcomeStates($user, $slug, $result['data']),
            'filters' => $filters,
            'filterField' => $service->filterField($definition),
            'condominiums' => $service->condominiums($user),
            'canManage' => Access::can($definition['permission'] . '.manage', $user),
            'flash' => (new Session())->flash(),
        ]));
    }

    /**
     * Unidades do formulário (revisão de 15/11, ADR 0310): só as do condomínio do registro ou, num registro novo, do
     * condomínio da barra superior. Sem nenhum dos dois, todas as do escopo, filtradas na tela pelo campo Condomínio.
     * @param list<array{id:int,condominium_id:int,label:string}> $units
     */
    public static function formUnits(array $units, array $values): array
    {
        $condominium = filter_var($values['condominium_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $condominium = $condominium !== false && $condominium !== null ? (int)$condominium : CondominiumContext::id();
        return $condominium === null ? $units : Panel::contextUnits($units, $condominium);
    }

    /** GET {rota}/novo */
    public function create(string $slug): void
    {
        $definition = RegistryService::definition($slug);
        $user = $this->authorize($definition, 'manage');
        if ($user === null) {
            return;
        }
        $values = ['status' => 'active', 'condominium_id' => CondominiumContext::id()];
        if ($slug === 'recurring_entries' && CondominiumContext::id() !== null && (isset($_GET['conta']) || isset($_GET['checklist']))) {
            // Contas fixas no checklist de chegada (ADR 0724): cadastro já preenchido e volta para a ficha do item.
            $values = (new FixedBills())->prefill((int)CondominiumContext::id(), is_string($_GET['conta'] ?? null) ? $_GET['conta'] : null, date('Y-m'));
            $values['_return'] = self::checklistReturn((int)CondominiumContext::id(), $_GET['checklist'] ?? null);
        }
        $this->renderForm($user, $definition, null, $values, []);
    }

    /**
     * Volta do cadastro de conta fixa para a ficha do item do checklist (ADR 0724). Só aceita o formato
     * /condominios/{id}/checklist?item={id}, nunca um endereço qualquer.
     */
    public static function checklistReturn(int $condominiumId, mixed $item): ?string
    {
        $item = is_scalar($item) ? (string)$item : '';
        return $condominiumId > 0 && ctype_digit($item) && (int)$item > 0
            ? "/condominios/{$condominiumId}/checklist?item=" . (int)$item . '#ficha' : null;
    }

    /** GET {rota}/{id}: detalhe com edição (somente leitura sem a permissão manage). */
    public function edit(string $slug, array $data): void
    {
        $definition = RegistryService::definition($slug);
        $user = $this->authorize($definition, 'view');
        if ($user === null) {
            return;
        }
        $id = $this->id($data);
        try {
            $record = (new RegistryService())->find($user, $slug, $id);
        } catch (RegistryNotFound) {
            $this->notFound($user, $definition);
            return;
        }
        // Registro de outro condomínio: a barra superior passa a mostrar o dele (ADR 0030).
        $follow = CondominiumContext::follow(isset($record['condominium_id']) ? (int)$record['condominium_id'] : null);
        if ($follow !== null) {
            redirect(url(erp_base() . $follow));
            return;
        }
        $this->renderForm($user, $definition, $id, $record, []);
    }

    /** POST {rota} (criar) e POST {rota}/{id} (alterar). */
    public function save(string $slug, array $data): void
    {
        $definition = RegistryService::definition($slug);
        $user = $this->authorize($definition, 'manage');
        if ($user === null) {
            return;
        }
        $id = isset($data['id']) ? $this->id($data) : null;
        if (!csrf_verify($data)) {
            http_response_code(419);
            $this->renderForm($user, $definition, $id, $data, ['_form' => 'Sua sessão expirou. Confira os dados e envie de novo.']);
            return;
        }
        $service = new RegistryService();
        $many = \Source\Services\Erp\EntryUnits::applies($slug, $data, $id);
        try {
            if ($many) {
                // Várias unidades num único cadastro (ADR 0313): um lançamento por unidade, tudo ou nada.
                $createdMany = (new \Source\Services\Erp\EntryUnits(null, null, $service))->create($user, $slug, $data);
                $many = count($createdMany);
            } else {
                $saved = $service->save($user, $slug, $data, $id);
            }
        } catch (RegistryNotFound) {
            $this->notFound($user, $definition);
            return;
        } catch (RegistryForbidden) {
            $this->state($user, $definition, 403, 'Alteração não permitida', 'Este registro vale para todos os condomínios e só pode ser alterado por quem acessa todos eles.');
            return;
        } catch (RegistryValidationException $exception) {
            http_response_code(422);
            $this->renderForm($user, $definition, $id, $data, $exception->errors);
            return;
        }
        $label = self::upperFirst($definition['entity']);
        // ADR 0710: "Boas-vindas" do cadastro novo de proprietário ou inquilino (desmarcado de começo).
        $welcome = $slug === 'residents' && $id === null && !is_int($many) ? (string)($data['send_welcome'] ?? '') : '';
        $newId = (int)(($saved ?? [])['id'] ?? 0);
        if ($newId > 0 && $welcome === 'email') {
            try {
                (new ResidentWelcome())->email($user, $newId);
                (new Message())->success("{$label} cadastrad{$definition['gender']} e boas-vindas enviadas por e-mail.")->flash();
            } catch (\InvalidArgumentException | \DomainException $error) {
                (new Message())->warning("{$label} cadastrad{$definition['gender']}, mas as boas-vindas não saíram: " . $error->getMessage())->flash();
            }
            redirect(erp_url($definition['route']));
            return;
        }
        if ($newId > 0 && $welcome === 'whatsapp') {
            // O WhatsApp abre no clique de quem cadastrou (o navegador bloqueia janela aberta sozinha): vai para a ficha.
            redirect(erp_url($definition['route'] . '/' . $newId) . '?boas-vindas=whatsapp#boas-vindas');
            return;
        }
        $generated = '';
        if ($slug === 'recurring_entries' && (int)(($saved ?? [])['condominium_id'] ?? 0) > 0) {
            // Teste do manual 8.3: o lançamento fixo gera na hora a conta do mês (e do próximo, depois do dia 20), sem
            // esperar a rotina da madrugada, e ela já aparece em Contas a pagar e no Meu Dia.
            try {
                $count = (new \Source\Services\Erp\RecurringEntries())->generateUpcoming($user, (int)$saved['condominium_id']);
                $generated = $count > 0 ? ($count === 1 ? ' A conta deste mês já foi gerada.' : " {$count} contas já foram geradas.") : '';
            } catch (\Throwable $error) {
                \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'recurring_generate_on_save_failed']);
            }
        }
        // ADR 0749: documento (conta ou nota fiscal) e comprovante escolhidos já no lançamento novo.
        $files = ['attached' => 0, 'problems' => []];
        if ($id === null && isset(EntryAttachmentScreens::SLUGS[$slug]) && Access::can('erp.entries.manage', $user)) {
            $created = is_int($many) ? array_map(static fn (array $r): int => (int)$r['id'], $createdMany ?? []) : ($newId > 0 ? [$newId] : []);
            $files = EntryAttachmentScreens::attachOnCreate($user, $created, $_FILES, $data);
            if ($files['problems'] !== [] && count($created) === 1) {
                (new Message())->warning("{$label} cadastrad{$definition['gender']}, mas faltou anexar: " . implode(' ', $files['problems']) . ' Anexe de novo aqui.')->flash();
                redirect(erp_url($definition['route'] . '/' . $created[0]) . '#anexos');
                return;
            }
        }
        $attachedText = $files['attached'] === 0 ? '' : ($files['attached'] === 1 ? ' O anexo já está no lançamento.' : ' Os anexos já estão no lançamento.');
        $attachedText .= $files['problems'] !== [] ? ' Faltou anexar: ' . implode(' ', $files['problems']) : '';
        (new Message())->{$files['problems'] !== [] ? 'warning' : 'success'}((is_int($many) ? "{$many} lançamentos cadastrados, um para cada unidade escolhida."
            : ($id === null ? "{$label} cadastrad{$definition['gender']} com sucesso." : "{$label} atualizad{$definition['gender']} com sucesso.")) . $generated . $attachedText)->flash();
        $return = is_string($data['_return'] ?? null) ? $data['_return'] : '';
        if ($slug === 'recurring_entries' && preg_match('#^/condominios/(\d+)/checklist\?item=(\d+)\#ficha$#', $return, $m) === 1
            && (int)$m[1] === (int)(($saved ?? [])['condominium_id'] ?? 0)) {
            redirect(erp_url($return));
            return;
        }
        redirect(erp_url($definition['route']));
    }

    /** POST {rota}/{id}/excluir */
    public function destroy(string $slug, array $data): void
    {
        $definition = RegistryService::definition($slug);
        $user = $this->authorize($definition, 'manage');
        if ($user === null) {
            return;
        }
        if (!csrf_verify($data)) {
            (new Message())->error('Sua sessão expirou. Tente excluir de novo.')->flash();
            redirect(erp_url($definition['route']));
            return;
        }
        try {
            (new RegistryService())->delete($user, $slug, $this->id($data));
        } catch (RegistryNotFound) {
            $this->notFound($user, $definition);
            return;
        } catch (RegistryForbidden) {
            $this->state($user, $definition, 403, 'Exclusão não permitida', 'Este registro vale para todos os condomínios e só pode ser excluído por quem acessa todos eles.');
            return;
        } catch (RegistryInUse) {
            // PRG: volta ao registro com o aviso (a API responde 409).
            (new Message())->error(ucfirst($definition['entity']) . ' em uso: há cadastros ativos vinculados. Altere ou exclua esses cadastros antes, ou inative o registro.')->flash();
            redirect(erp_url($definition['route'] . '/' . $this->id($data)));
            return;
        } catch (RegistryLocked $locked) {
            (new Message())->error($locked->getMessage())->flash();
            redirect(erp_url($definition['route'] . '/' . $this->id($data)));
            return;
        } catch (RegistryPaymentLocked $locked) {
            // ADR 0194: conta conciliada ou com boleto pago pelo banco não sai; volta ao registro com o motivo.
            (new Message())->error($locked->getMessage())->flash();
            redirect(erp_url($definition['route'] . '/' . $this->id($data)));
            return;
        }
        (new Message())->success(self::upperFirst($definition['entity']) . " excluíd{$definition['gender']}.")->flash();
        redirect(erp_url($definition['route']));
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $errors
     */
    private function renderForm(User $user, array $definition, ?int $id, array $values, array $errors): void
    {
        $service = new RegistryService();
        $canManage = Access::can($definition['permission'] . '.manage', $user);
        $history = [];
        if ($id !== null) {
            try {
                $history = $service->history($user, $definition['slug'], $id);
            } catch (RegistryNotFound) {
                $this->notFound($user, $definition);
                return;
            }
        }
        $article = $definition['gender'] === 'a' ? 'Nova' : 'Novo';
        $title = $id === null ? $article . ' ' . $definition['entity'] : (string)(($values[$definition['title']] ?? '') !== '' ? $values[$definition['title']] : self::upperFirst($definition['entity']));
        header('Cache-Control: no-store, private');
        $formUnits = RegistryService::hasUnitField($definition) ? self::formUnits($service->units($user), $values) : [];
        echo $this->view->render('pages/registry/form', $this->layoutData($user, $definition, $title, [
            'definition' => $definition,
            'recordId' => $id,
            'values' => $values,
            'errors' => $errors,
            'history' => $history,
            'condominiums' => $service->condominiums($user),
            'units' => $formUnits,
            'refs' => $service->references($user, $definition, $values),
            'canManage' => $canManage && ($id === null || $service->canWrite($user, $definition['slug'], $values)),
            'registryAttachment' => self::attachmentData($user, $definition, $values),
            'entryAttachments' => EntryAttachmentScreens::cardData($user, $definition['slug'], $id),
            // ADR 0827: recibo para o prestador sem nota fiscal assinar, só nas despesas.
            'serviceReceipt' => isset(EntryAttachmentScreens::SLUGS[$definition['slug']]) && ($receiptCard = ServiceReceiptScreens::cardData($user, $id)) !== null
                ? $receiptCard + ['back' => EntryAttachmentScreens::SLUGS[$definition['slug']]] : null,
            // Teste do manual 9.9: conta paga mostra a baixa e o botão de estorno (ADR 0192) para quem grava lançamentos.
            'entrySettlement' => $id !== null && in_array($definition['slug'], ['entries', 'payables', 'receivables'], true)
                && !empty($values['paid_on']) && ($values['status'] ?? 'active') === 'active' && Access::can('erp.entries.manage', $user)
                ? ['entry_id' => $id, 'condominium_id' => (int)($values['condominium_id'] ?? 0), 'paid_on' => (string)$values['paid_on']] : null,
            'occurrenceTicket' => $definition['slug'] === 'occurrences' && $id !== null ? self::ticketData($id, $values, $canManage) : null,
            'recordAction' => $id !== null && $canManage ? self::recordAction($definition['slug'], $id, $values) : null,
            'unitOccupants' => $definition['slug'] === 'units' && $id !== null ? self::occupantsData($user, $id) : null,
            // ADR 0686: síndico e conselho escolhidos entre os moradores do prédio e os síndicos profissionais.
            'boardPicker' => $definition['slug'] === 'board' && $canManage && ($id === null || $service->canWrite($user, 'board', $values)) ? [
                'api' => url('/api/v1/board-members/candidates'),
                'newProfessional' => erp_url('/cadastros/sindicos-profissionais/novo'),
                'residentsAllowed' => Access::can('erp.residents.view', $user),
            ] : null,
            'residentWelcome' => $definition['slug'] === 'residents' && $id !== null && $canManage ? self::welcomeCard($user, $id) : null,
            'welcomeOnSave' => $definition['slug'] === 'residents' && $id === null && $canManage,
            'entryUnits' => $id === null && $canManage && in_array($definition['slug'], \Source\Services\Erp\EntryUnits::SLUGS, true),
            // ADR 0833: janela "Selecionar unidades" com bloco e proprietário/inquilino (nomes só para quem vê moradores).
            'entryUnitRows' => $id === null && $canManage && in_array($definition['slug'], \Source\Services\Erp\EntryUnits::SLUGS, true)
                ? self::entryUnitRows($user, $formUnits) : [],
            // ADR 0749: conta ou nota fiscal e comprovante já no lançamento novo (o cartão de anexos só existe depois de salvo).
            'entryFiles' => $id === null && $canManage && isset(EntryAttachmentScreens::SLUGS[$definition['slug']]) && Access::can('erp.entries.manage', $user)
                ? ['docKind' => $definition['slug'] === 'receivables' ? 'outro' : 'conta'] : null,
        ]));
    }

    /**
     * Boas-vindas na lista de Proprietários e inquilinos (ADR 0710): situação do acesso ao app de cada linha, só para quem
     * pode cadastrar pessoas. Banco sem a migration 20261129_1600 = sem a coluna (a lista segue sem ela).
     *
     * @param list<array> $rows
     * @return array<int, array>|null
     */
    private static function welcomeStates(User $user, string $slug, array $rows): ?array
    {
        if ($slug !== 'residents' || $rows === [] || \Source\Core\Connect::databaseDisabled() || !Access::can('erp.residents.manage', $user)) {
            return null;
        }
        try {
            return (new ResidentWelcome())->states($user, array_column($rows, 'id'));
        } catch (\PDOException $error) {
            \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'resident_welcome_states_failed']);
            return null;
        }
    }

    /** Quadro "Boas-vindas" da ficha (ADR 0710). @return array{residentId:int, api:string, state:array, justSaved:?string}|null */
    private static function welcomeCard(User $user, int $id): ?array
    {
        if (\Source\Core\Connect::databaseDisabled()) {
            return null;
        }
        try {
            $state = (new ResidentWelcome())->one($user, $id);
        } catch (RegistryNotFound) {
            return null;   // inativo ou fora do escopo: sem quadro
        } catch (\PDOException $error) {
            \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'resident_welcome_state_failed']);
            return null;
        }
        return ['residentId' => $id, 'api' => url('/api/v1/resident-welcome/' . $id), 'state' => $state,
            'justSaved' => ($_GET['boas-vindas'] ?? null) === 'whatsapp' ? 'whatsapp' : null];
    }

    /**
     * Inquilino e proprietário na ficha da unidade (ADR 0311): quem está hoje e a troca pela API, só com permissão de
     * alterar pessoas. Alterar faturas exige também erp.entries.manage. null = não mostra o quadro.
     *
     * @return array{unitId:int, owner:list<array>, tenant:list<array>, payer_role:?string, canInvoices:bool}|null
     */
    /** @see \Source\Services\Erp\EntryUnits::pickerRows() */
    private static function entryUnitRows(User $user, array $units): array
    {
        if ($units === [] || \Source\Core\Connect::databaseDisabled()) {
            return array_map(static fn (array $u): array => $u + ['block' => '', 'owner' => '', 'tenant' => ''], $units);
        }
        try {
            return (new \Source\Services\Erp\EntryUnits())->pickerRows($units, Access::can('erp.residents.view', $user));
        } catch (\Throwable $error) {
            \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'entry_unit_rows_failed']);
            return array_map(static fn (array $u): array => $u + ['block' => '', 'owner' => '', 'tenant' => ''], $units);
        }
    }

    private static function occupantsData(User $user, int $id): ?array
    {
        if (\Source\Core\Connect::databaseDisabled() || !Access::can('erp.residents.view', $user) || !Access::can('erp.residents.manage', $user)) {
            return null;
        }
        try {
            return ['unitId' => $id, 'canInvoices' => Access::can('erp.entries.manage', $user)] + (new \Source\Services\Erp\UnitOccupantChange())->current($user, $id);
        } catch (RegistryNotFound) {
            return null;
        }
    }

    /**
     * Continuação do registro pela API do ADR 0053 (ADR 0070), só com a permissão manage:
     *  - reserva cancelada: "Chamar lista de espera" (POST /api/v1/reservations/{id}/call-waitlist);
     *  - manutenção concluída e recorrente: "Gerar próxima" (POST /api/v1/maintenances/{id}/next).
     * O servidor confere de novo a situação, a data livre e se a próxima já foi gerada.
     *
     * @return array{kind:string, title:string, text:string, label:string, api:string, route:string}|null
     */
    public static function recordAction(string $slug, int $id, array $values): ?array
    {
        $status = (string)($values['status'] ?? '');
        if ($slug === 'reservations' && $status === 'inactive') {
            return ['kind' => 'waitlist', 'title' => 'Lista de espera', 'label' => 'Chamar lista de espera',
                'text' => 'A reserva foi cancelada. Chame o primeiro da lista de espera desta área e data; quem for chamado faz a reserva pelas regras da área.',
                'api' => url('/api/v1/reservations/' . $id . '/call-waitlist'), 'route' => erp_url('/operacional/lista-de-espera')];
        }
        if ($slug === 'maintenances' && $status === 'done' && !in_array((string)($values['frequency'] ?? 'unica'), ['', 'unica'], true)) {
            return ['kind' => 'next', 'title' => 'Próxima manutenção', 'label' => 'Gerar próxima',
                'text' => 'Cria a próxima manutenção pela periodicidade, agendada, com o mesmo serviço e fornecedor. Gera uma vez só.',
                'api' => url('/api/v1/maintenances/' . $id . '/next'), 'route' => erp_url('/operacional/manutencoes')];
        }
        return null;
    }

    /**
     * Chamado do Help Desk da ocorrência (ADR 0051 e 0070): o número gravado e o link para a fila do
     * Help Desk (no host do Studio quando há hosts próprios), ou o botão "Abrir chamado", que usa
     * POST /api/v1/occurrences/{id}/ticket. Sem erp.occurrences.manage, só mostra o vínculo.
     *
     * @return array{ticketId:?int, href:?string, hrefPattern:string, api:string, canOpen:bool}
     */
    public static function ticketData(int $id, array $values, bool $canManage): array
    {
        $ticket = filter_var($values['ticket_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ticket = $ticket === false || $ticket === null ? null : (int)$ticket;
        // O chamado da ocorrência abre no próprio ERP, com a conversa e o atalho para o Help Desk (ADR 0142).
        $pattern = erp_url('/operacional/chamados/__ID__');
        return [
            'ticketId' => $ticket,
            'href' => $ticket !== null ? str_replace('__ID__', (string)$ticket, $pattern) : null,
            'hrefPattern' => $pattern,
            'api' => url('/api/v1/occurrences/' . $id . '/ticket'),
            'canOpen' => $canManage && $ticket === null,
        ];
    }

    /**
     * Campo de anexo do Disco Virtual (ADR 0050 e 0052): o arquivo escolhido (título e nome, para
     * mostrar e baixar) e se quem edita pode procurar e enviar arquivos. null = cadastro sem anexo.
     * Arquivo excluído ou fora do escopo aparece só pelo número; o servidor confere ao salvar.
     *
     * @return array{field:string, file:?array, canBrowse:bool, canUpload:bool}|null
     */
    private static function attachmentData(User $user, array $definition, array $values): ?array
    {
        $field = $definition['attachment'] ?? null;
        if (!is_string($field)) {
            return null;
        }
        $data = ['field' => $field, 'file' => null, 'canBrowse' => Access::can('erp.documents.view', $user), 'canUpload' => Access::can('erp.documents.manage', $user)];
        $id = filter_var($values[$field] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id !== false && $id !== null && $data['canBrowse'] && !\Source\Core\Connect::databaseDisabled()) {
            try {
                $data['file'] = (new VirtualDisk())->find($user, (int)$id);
            } catch (RegistryNotFound) {
                $data['file'] = null;
            } catch (\Throwable $error) {
                \Source\Support\AppLogger::exception($error, 'erp', ['event_type' => 'registry_attachment_failed']);
            }
        }
        return $data;
    }

    private function authorize(array $definition, string $action): ?User
    {
        $user = Auth::user();
        if ($user === null) {
            redirect(erp_url('/login'));
            return null;
        }
        if (!Access::can('erp.access', $user)) {
            $this->state($user, $definition, 403, 'Acesso negado', 'Sua conta não tem permissão para acessar o ERP. Fale com o administrador da Connect.');
            return null;
        }
        if (!Access::can($definition['permission'] . '.view', $user) || ($action === 'manage' && !Access::can($definition['permission'] . '.manage', $user))) {
            $this->state($user, $definition, 403, 'Acesso negado', $action === 'manage' ? 'Você pode consultar, mas não alterar este cadastro.' : 'Você não tem permissão para acessar este cadastro.');
            return null;
        }
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        return $user;
    }

    private function id(array $data): int
    {
        return (int)(filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0);
    }

    private function notFound(User $user, array $definition): void
    {
        $this->state($user, $definition, 404, 'Registro não encontrado', 'O registro não existe, foi excluído ou não está no seu escopo de condomínios.');
    }

    /** Junta as páginas da lista (até RegistryExport::MAX_ROWS), gera o arquivo e registra na auditoria. */
    private function download(User $user, array $definition, RegistryService $service, array $filters, string $format): void
    {
        try {
            (new ReportExportLimit())->assertAllowed($user);   // ADR 0087 (B5): o mesmo limite dos relatórios
        } catch (\DomainException $exception) {
            $this->state($user, $definition, 429, 'Limite de downloads', $exception->getMessage());
            return;
        }
        $rows = [];
        $filters['per_page'] = 500;
        for ($page = 1; ; $page++) {
            $result = $service->list($user, $definition['slug'], ['page' => $page] + $filters);
            array_push($rows, ...$result['data']);
            if ($page >= $result['pages'] || count($rows) >= RegistryExport::MAX_ROWS) {
                break;
            }
        }
        $rows = array_slice($rows, 0, RegistryExport::MAX_ROWS);
        $condominium = filter_var($filters['condominium_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $condominium = $condominium === false || $condominium === null || $definition['scope'] === 'none' ? null : (int)$condominium;
        $status = $definition['status'][(string)($filters['status'] ?? '')] ?? null;
        $title = $definition['label'] . ($status !== null ? ' - ' . $status : '');
        $content = ListDocument::render($format, RegistryExport::table($definition, $rows), ListDocument::meta(null, $title, $condominium));
        Audit::record('export', 'erp_reports', 0, null, ['report' => 'registry_' . $definition['slug'], 'condominium_id' => $condominium,
            'format' => $format, 'rows' => count($rows), 'bytes' => strlen($content)]);
        ListDocument::send($format, $content, ListDocument::filename($definition['label'], $format));
    }

    private function state(User $user, array $definition, int $code, string $title, string $message): void
    {
        http_response_code($code);
        echo $this->view->render('pages/system/state', $this->layoutData($user, $definition, $title, [
            'stateCode' => $code,
            'stateTitle' => $title,
            'stateMessage' => $message,
            'withNavigation' => true,
        ]));
    }

    private function layoutData(User $user, array $definition, ?string $title, array $data): array
    {
        return (new Panel())->layoutData($user, $definition['page'], $data, $title);
    }

    /** Primeira letra maiúscula com acento ("área" vira "Área"); ucfirst() não trata multibyte. */
    private static function upperFirst(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
    }
}

<?php

declare(strict_types=1);

namespace Source\Services\Erp\Registry;

use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\NotificationOutbox;
use Source\Support\Audit;
use Source\Support\AuditMask;
use Source\Support\Erp\PerPage;

/**
 * Serviço único dos cadastros do ERP: listagem, leitura, gravação e exclusão lógica,
 * sempre limitadas no servidor ao escopo de condomínios do usuário (ADR-002) e com
 * auditoria em system_audit_logs. Usado pelas telas (/cadastros/*) e pela API
 * (/api/v1/<recurso>), para que as duas apliquem as mesmas regras.
 *
 * Permissões (view/manage) são verificadas nos controllers; aqui fica o escopo.
 */
final class RegistryService
{
    public const PER_PAGE = 25;

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * 'notify' (ADR 0056): aviso na outbox quando a situação passa de uma das 'from' para 'to'
     * (ex.: reserva aguardando aprovação → confirmada). Regra pura: devolve o evento e o payload,
     * com as colunas de 'payload' renomeadas (coluna => chave), ou null se não há aviso.
     *
     * @return array{event:string, payload:array<string, mixed>}|null
     */
    public static function notification(array $definition, ?array $before, array $values): ?array
    {
        $rule = $definition['notify'] ?? null;
        if ($rule === null || $before === null || ($values['status'] ?? null) !== $rule['to']
            || !in_array((string)($before['status'] ?? ''), $rule['from'], true)) {
            return null;
        }
        $payload = [];
        foreach ($rule['payload'] as $column => $key) {
            $value = $values[$column] ?? $before[$column] ?? null;
            $payload[$key] = is_string($value) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $value) ? substr($value, 0, 5) : $value;
        }
        return ['event' => (string)$rule['event'], 'payload' => $payload];
    }

    /** @return array<string, mixed> */
    public static function definition(string $slug): array
    {
        $definition = Definitions::get($slug);
        if ($definition === null) {
            throw new InvalidArgumentException("Cadastro desconhecido: {$slug}");
        }
        return $definition;
    }

    /** Data AAAA-MM-DD válida do filtro, ou null (regra pura). */
    public static function isoDate(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $value));
        return checkdate($m, $d, $y) ? $value : null;
    }

    /**
     * @param array{condominium_id?: mixed, include_standard?: bool, prefer_condominium?: bool, status?: mixed, q?: mixed, page?: mixed, filter?: mixed} $filters
     * @return array{data: list<array<string, mixed>>, total: int, page: int, per_page: int, pages: int}
     */
    public function list(User $user, string $slug, array $filters = []): array
    {
        $definition = self::definition($slug);
        [$where, $params] = $this->scopeWhere($user, $definition);

        $condominium = filter_var($filters['condominium_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($condominium !== false && $condominium !== null && $definition['scope'] !== 'none') {
            // 'include_standard' (telas do ERP, ADR 0032): com um condomínio em contexto, os
            // cadastros de escopo optional mostram também o padrão da Connect (sem condomínio),
            // que esse condomínio usa (plano de contas, tipos de faturas, centros de custo).
            $withStandard = $definition['scope'] === 'optional' && !empty($filters['include_standard']);
            $where[] = $withStandard
                ? '(t.condominium_id = :f_condominium OR t.condominium_id IS NULL)'
                : 't.condominium_id = :f_condominium';
            $params['f_condominium'] = $condominium;
            // ADR 0163: 'prefer_condominium' (API) com 'override' na definição: o registro do condomínio
            // com o mesmo valor da coluna (ex.: o nome do tipo de fatura) prevalece sobre o padrão.
            $override = $definition['override'] ?? null;
            if ($withStandard && !empty($filters['prefer_condominium']) && is_string($override) && isset($definition['fields'][$override])) {
                $where[] = "NOT (t.condominium_id IS NULL AND EXISTS (SELECT 1 FROM `{$definition['table']}` o
                    WHERE o.condominium_id = :f_override AND o.deleted_at IS NULL AND o.`{$override}` = t.`{$override}`))";
                $params['f_override'] = $condominium;
            }
        }
        $status = (string)($filters['status'] ?? '');
        if (array_key_exists($status, $definition['status'])) {
            $where[] = 't.status = :f_status';
            $params['f_status'] = $status;
        }
        $filterField = $this->filterField($definition);
        $filterValue = (string)($filters['filter'] ?? '');
        if ($filterField !== null && array_key_exists($filterValue, $definition['fields'][$filterField]['options'])) {
            $where[] = "t.`{$filterField}` = :f_option";
            $params['f_option'] = $filterValue;
        }
        // Filtro de marca da definição (ADR 0310: Ocupação das unidades, ?ocupacao=vazias|ocupadas).
        $flag = $definition['flag_filter'] ?? null;
        $flagValue = (string)($filters['flag'] ?? '');
        if (is_array($flag) && isset($flag['options'][$flagValue])) {
            $match = $flag['options'][$flagValue][1];
            // Pagas / Em aberto em Lançamentos (pedido do Djalma, 04/12/2026, ADR 0753): 'filled' e 'empty' testam se o campo tem valor.
            if ($match === 'filled' || $match === 'empty') {
                $where[] = "t.`{$flag['field']}` IS " . ($match === 'filled' ? 'NOT NULL' : 'NULL');
            } else {
                $where[] = "t.`{$flag['field']}` = :f_flag";
                $params['f_flag'] = (int)$match;
            }
        }
        // Filtro de datas da definição (teste do manual, 01/12/2026): vencimento de/até em Lançamentos e contas a pagar/receber.
        $dateFilter = $definition['date_filter'] ?? null;
        if (is_array($dateFilter)) {
            foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
                $value = self::isoDate($filters[$key] ?? null);
                if ($value !== null) {
                    $where[] = "t.`{$dateFilter['field']}` {$operator} :f_{$key}";
                    $params['f_' . $key] = $value;
                }
            }
        }
        $q = trim(mb_substr((string)($filters['q'] ?? ''), 0, 100));
        if ($q !== '') {
            $like = [];
            $i = 0;
            $digits = preg_replace('/\D+/', '', $q);
            foreach ($definition['fields'] as $name => $field) {
                if (!$field['search']) {
                    continue;
                }
                $isNumeric = in_array($field['type'], ['cpf', 'cnpj', 'document', 'phone'], true);
                if ($isNumeric && $digits === '') {
                    continue;
                }
                $like[] = "t.`{$name}` LIKE :q{$i}";
                $params["q{$i}"] = '%' . addcslashes($isNumeric ? $digits : ($field['type'] === 'plate' ? strtoupper((string)preg_replace('/[^0-9A-Za-z]/', '', $q)) : $q), '%_\\') . '%';
                $i++;
            }
            // Unidades (pedido do Djalma, 10/11): a pesquisa também acha pelo nome ou CPF/CNPJ do
            // proprietário ou do inquilino vinculado. Só para quem pode ver o cadastro de pessoas.
            $people = $this->peopleFor($user, $definition);
            if ($people !== null) {
                $like[] = 'EXISTS (SELECT 1 FROM `' . $people['table'] . '` pq WHERE ' . self::peopleMatch('pq') . " AND pq.relationship IN ('"
                    . implode("', '", array_keys($people['roles'])) . "') AND (pq.name LIKE :q_people" . ($digits !== '' ? ' OR pq.document LIKE :q_people_doc' : '') . '))';
                $params['q_people'] = '%' . addcslashes($q, '%_\\') . '%';
                if ($digits !== '') {
                    $params['q_people_doc'] = '%' . addcslashes($digits, '%_\\') . '%';
                }
            }
            $where[] = $like === [] ? '1 = 0' : '(' . implode(' OR ', $like) . ')';
        }

        $whereSql = implode(' AND ', $where);
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM `{$definition['table']}` t WHERE {$whereSql}");
        $count->execute($params);
        $total = (int)$count->fetchColumn();

        // Itens por página (ADR 0310): 50, 100, 200 ou 500; sem 'per_page' fica o PER_PAGE de sempre (API e serviços).
        $perPage = isset($filters['per_page']) ? PerPage::from($filters['per_page']) : self::PER_PAGE;
        $pages = max(1, (int)ceil($total / $perPage));
        $page = min($pages, max(1, (int)(filter_var($filters['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1)));
        $offset = ($page - 1) * $perPage;
        $stmt = $this->pdo->prepare($this->select($definition) . " WHERE {$whereSql} ORDER BY {$definition['order_sql']}, t.id LIMIT " . $perPage . " OFFSET {$offset}");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $names = $this->peopleNames($user, $definition, array_map(static fn (array $r): int => (int)$r['id'], $rows));

        return [
            'data' => array_map(function (array $row) use ($definition, $names): array {
                $out = $this->present($definition, $row);
                if ($names !== null) {
                    foreach ($definition['people']['roles'] as $role => $column) {
                        $out[$column] = $names[(int)$row['id']][$role] ?? [];
                    }
                }
                return $out;
            }, $rows),
            'total' => $total, 'page' => $page, 'per_page' => $perPage, 'pages' => $pages,
        ];
    }

    /**
     * 'people' na definição (unidades): pessoas vinculadas listadas com o registro. Null quando a
     * definição não tem ou quando o usuário não pode ver o cadastro de pessoas (LGPD: quem só vê
     * unidades não recebe nomes nem busca por eles).
     *
     * @return array{table: string, see: string, roles: array<string, string>}|null
     */
    private function peopleFor(User $user, array $definition): ?array
    {
        $people = $definition['people'] ?? null;
        return is_array($people) && $user->can($people['see']) ? $people : null;
    }

    /**
     * Vínculo ativo de uma pessoa com a unidade t: pela unidade escolhida (unit_id) ou, em cadastro
     * antigo sem unit_id, pelo texto da unidade no mesmo condomínio. Vínculo encerrado (fim no
     * passado), inativo ou excluído não conta.
     */
    private static function peopleMatch(string $alias): string
    {
        return "({$alias}.unit_id = t.id OR ({$alias}.unit_id IS NULL AND {$alias}.condominium_id = t.condominium_id AND {$alias}.unit_label = t.label))"
            . " AND {$alias}.deleted_at IS NULL AND {$alias}.status = 'active' AND ({$alias}.ends_on IS NULL OR {$alias}.ends_on >= CURDATE())";
    }

    /**
     * Nomes por unidade e papel, para a página atual da listagem (uma consulta só).
     *
     * @param list<int> $ids
     * @return array<int, array<string, list<string>>>|null
     */
    private function peopleNames(User $user, array $definition, array $ids): ?array
    {
        $people = $this->peopleFor($user, $definition);
        if ($people === null) {
            return null;
        }
        if ($ids === []) {
            return [];
        }
        $in = implode(', ', array_map('intval', $ids));
        $roles = "'" . implode("', '", array_keys($people['roles'])) . "'";
        $stmt = $this->pdo->query("SELECT t.id AS unit_id, p.relationship, p.name FROM `{$definition['table']}` t
            JOIN `{$people['table']}` p ON " . self::peopleMatch('p') . " AND p.relationship IN ({$roles})
            WHERE t.id IN ({$in}) ORDER BY p.name, p.id");
        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $list = &$out[(int)$row['unit_id']][(string)$row['relationship']];
            $list ??= [];
            if (!in_array($row['name'], $list, true)) {
                $list[] = (string)$row['name'];
            }
            unset($list);
        }
        return $out;
    }

    /** @return array<string, mixed> */
    public function find(User $user, string $slug, int $id): array
    {
        $definition = self::definition($slug);
        $row = $this->row($user, $definition, $id);
        if ($row === null) {
            throw new RegistryNotFound();
        }
        return $this->present($definition, $row);
    }

    /**
     * Cria (sem $id) ou altera um registro.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed> registro gravado
     */
    public function save(User $user, string $slug, array $input, ?int $id = null): array
    {
        return $this->persist($user, $slug, $input, $id, null);
    }

    /**
     * Cadastro feito pelo morador no aplicativo (ADR 0302): só os cadastros e campos da lista, sempre um
     * registro novo, com o condomínio e a unidade do vínculo do morador (nunca os do pedido). Passa pelas
     * mesmas validações e regras do ERP (antecedência e horário da área, sobreposição, unidade ativa,
     * duplicidade) e pela mesma auditoria. O escopo de condomínio da equipe não se aplica: quem chama já
     * conferiu o vínculo (ResidentLinks) e a matriz do portal.
     *
     * @param array<string, mixed> $input
     */
    public function createForResident(User $user, string $slug, array $input, int $condominiumId, int $unitId, string $ticketKind = \Source\Services\Support\TicketProtocol::KIND_OCCURRENCE): array
    {
        $fields = self::RESIDENT_FIELDS[$slug] ?? null;
        if ($fields === null || $condominiumId < 1 || $unitId < 1) {
            throw new \InvalidArgumentException('Cadastro não disponível no aplicativo do morador.');
        }
        $input = array_intersect_key($input, array_flip($fields));
        $input['condominium_id'] = $condominiumId;
        $input['unit_id'] = $unitId;
        return $this->persist($user, $slug, $input, null, ['condominium_id' => $condominiumId, 'unit_id' => $unitId], $ticketKind);
    }

    /** Campos que o morador preenche em cada cadastro do aplicativo (ADR 0302). */
    public const RESIDENT_FIELDS = [
        'reservations' => ['common_area_id', 'reserved_on', 'starts_time', 'ends_time', 'notes', 'resident_name'],
        'waitlist' => ['common_area_id', 'desired_on', 'notes', 'resident_name'],
        'occurrences' => ['subject', 'priority', 'occurred_on', 'description'],
        'visit_forecasts' => ['visitor_name', 'visitor_document', 'expected_on', 'expected_until', 'notes', 'authorized_by'],
        // Etapa 4 da revisão de 15/11: o vínculo (inquilino ou morador) é conferido antes, em ResidentHousehold.
        'residents' => ['relationship', 'name', 'document', 'email', 'phone', 'starts_on', 'unit_label', 'notes'],
        // ADR 0777: veículos e pets da unidade; quem pode é conferido antes, em ResidentPetsVehicles. A vaga fica com a administração.
        'vehicles' => ['plate', 'kind', 'model', 'color', 'owner_name', 'unit_label', 'notes'],
        'pets' => ['name', 'species', 'size', 'breed', 'tutor_name', 'vaccinated', 'unit_label', 'notes'],
    ];

    /**
     * @param array{condominium_id:int, unit_id:int}|null $resident vínculo do morador (createForResident)
     * @param string $ticketKind prefixo do protocolo do chamado que nasce com a ocorrência (ADR 0637): OCO, ou SAC
     *        quando o morador pediu "chamado" no aplicativo
     */
    private function persist(User $user, string $slug, array $input, ?int $id, ?array $resident, string $ticketKind = \Source\Services\Support\TicketProtocol::KIND_OCCURRENCE): array
    {
        $definition = self::definition($slug);
        $before = null;
        if ($id !== null) {
            $before = $this->row($user, $definition, $id);
            if ($before === null) {
                throw new RegistryNotFound();
            }
            $this->assertWritable($user, $definition, $before);
        }

        $input = $this->inherit($user, $definition, $input);
        if (isset($definition['prepare']) && is_callable($definition['prepare'])) {
            $input = ($definition['prepare'])($input);   // ex.: faixa pronta da tarifa preenche De e Até (ADR 0787)
        }
        [$values, $errors] = RegistryValidator::validate($definition, $input);
        // ADR 0686: o limite de 'max_years' vale para o mandato novo ou alterado; registro antigo editado sem mexer nas
        // datas (ex.: só o telefone) continua gravando, mesmo com mandato anterior à regra.
        if ($before !== null) {
            foreach ($definition['fields'] as $name => $field) {
                $from = $field['max_years']['from'] ?? null;
                if (is_string($from) && isset($errors[$name]) && (string)($before[$name] ?? '') === (string)($values[$name] ?? '')
                    && (string)($before[$from] ?? '') === (string)($values[$from] ?? '')) {
                    unset($errors[$name]);
                }
            }
        }
        // 'fixed' (ADR 0024): colunas que a visão grava sempre com o mesmo valor (ex.: natureza
        // despesa em contas a pagar). Não vêm do formulário e não podem ser trocadas pela entrada.
        $values = array_merge($values, $definition['fixed'] ?? []);
        if ($resident !== null) {
            // O vínculo manda: condomínio e unidade nunca vêm do pedido do morador.
            $values = array_merge($values, $resident);
            unset($errors['condominium_id'], $errors['unit_id']);
        } elseif ($definition['scope'] !== 'none' && !isset($errors['condominium_id'])) {
            $condominium = $values['condominium_id'] ?? null;
            if ($condominium !== null && !$this->scope->canAccess($user, (int)$condominium)) {
                $errors['condominium_id'] = 'Condomínio fora do seu escopo de acesso.';
            } elseif ($condominium === null && $definition['scope'] === 'optional' && !$this->scope->hasGlobalAccess($user)) {
                $errors['condominium_id'] = sprintf('Somente quem acessa todos os condomínios pode cadastrar %s %s para todos. Selecione um condomínio.', $definition['gender'] === 'a' ? 'uma' : 'um', $definition['entity']);
            }
        }
        if ($errors === []) {
            $errors = $this->unitRules($definition, $values);
        }
        if ($errors === []) {
            $errors = $this->refRules($definition, $values, $before);
        }
        if ($errors === []) {
            $errors = $this->attachmentRules($definition, $values);
        }
        if ($errors === []) {
            $errors = $this->reservationRules($definition, $values, $id, $resident !== null);
        }
        if ($errors === []) {
            $errors = $this->businessRules($definition, $values, $id);
        }
        // Registro gerado por outro módulo (ADR 0033/0039, fatura ou acordo): só a baixa muda aqui.
        if ($errors === [] && $before !== null && isset($definition['origin_lock']) && Definitions::lockedByOrigin($definition, $before)) {
            foreach ($definition['origin_lock']['columns'] as $column) {
                if (array_key_exists($column, $values) && (string)($values[$column] ?? '') !== (string)($before[$column] ?? '')) {
                    $errors[isset($definition['fields'][$column]) ? $column : '_form'] = $definition['origin_lock']['message'];
                }
            }
        }
        // Conta com recibo válido (ADR 0057): estornar ou mudar a baixa exige cancelar o recibo antes.
        if ($errors === [] && $before !== null && isset($definition['receipt_lock']) && $this->hasValidReceipt($id)) {
            foreach ($definition['receipt_lock']['columns'] as $column) {
                if (array_key_exists($column, $values) && (string)($values[$column] ?? '') !== (string)($before[$column] ?? '')) {
                    $errors[isset($definition['fields'][$column]) ? $column : '_form'] = $definition['receipt_lock']['message'];
                }
            }
        }
        // Estorno da baixa (ADR 0193): conta conciliada com o extrato (ADR 0058) ou com boleto pago pelo banco não volta para
        // "em aberto" pelo formulário, com a mesma regra e mensagem do estorno em lote (ADR 0192).
        if ($errors === [] && $before !== null && ($definition['table'] ?? '') === 'erp_entries' && ($before['paid_on'] ?? null) !== null
            && array_key_exists('paid_on', $values) && ($values['paid_on'] ?? null) === null) {
            $lock = \Source\Services\Erp\PaymentLocks::find($this->pdo, [(int)$id])[(int)$id] ?? null;
            if ($lock !== null) {
                $errors['paid_on'] = $lock['message'];
            }
        }
        // Cancelamento (ADR 0194): conta conciliada com o extrato ou com boleto pago pelo banco não vira inactive pelo formulário.
        if ($errors === [] && $before !== null && ($definition['table'] ?? '') === 'erp_entries' && ($before['status'] ?? null) === 'active'
            && ($values['status'] ?? null) === 'inactive') {
            $lock = \Source\Services\Erp\PaymentLocks::removal($this->pdo, (int)$id);
            if ($lock !== null) {
                $errors['_form'] = $lock['message'];
            }
        }
        // Ocorrência com chamado (ADR 0305): a situação segue o chamado do Help Desk, não o formulário.
        if ($errors === [] && $before !== null && !empty($definition['helpdesk_ticket'])) {
            $lock = (new \Source\Services\Erp\Occurrences($this->pdo, $this->scope))->statusLockMessage($before, $values);
            if ($lock !== null) {
                $errors['status'] = $lock;
            }
        }
        if ($errors !== []) {
            throw new RegistryValidationException($errors);
        }

        $columns = array_keys($values);
        $notify = self::notification($definition, $before, $values);
        // Toda ocorrência nasce com o chamado (ADR 0305), na mesma transação: sem chamado, sem ocorrência.
        $ticket = $id === null && !empty($definition['helpdesk_ticket']);
        // Competência fechada (ADR 0031) é conferida na mesma transação da gravação, com leitura travada
        // (ADR 0100): quem fecha o mês ao mesmo tempo espera esta gravação, ou esta vê o mês já fechado.
        $own = ($notify !== null || $ticket || isset($definition['closing_lock'])) && !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();   // gravação e aviso juntos: se um falhar, nenhum fica
        }
        try {
            // Fechamento mensal (ADR 0031): não grava em competência fechada, nem tira um registro dela.
            if (isset($definition['closing_lock'])) {
                $field = $definition['closing_lock'];
                // ADR 0640: a baixa (só a data do pagamento e a conta bancária, numa conta em aberto) vale em competência
                // fechada, porque a foto do fechamento não muda; quem não pode estar fechado é o mês do pagamento.
                $settlement = self::isSettlementOnly($before, $values);
                if ($settlement !== null && $this->isClosed($before['condominium_id'] ?? null, $settlement)) {
                    throw new RegistryValidationException(['paid_on' => "O mês do pagamento ({$settlement}) está fechado. Reabra o fechamento mensal para baixar."]);
                }
                foreach ($settlement !== null ? [] : array_filter([$before, $values]) as $state) {
                    if ($this->isClosed($state['condominium_id'] ?? null, $state[$field] ?? null)) {
                        throw new RegistryValidationException([$field => (new RegistryLocked((string)$state[$field]))->getMessage()]);
                    }
                }
            }
            if ($id === null) {
                $values['created_by'] = (int)$user->id;
                $values['updated_by'] = (int)$user->id;
                $columns = array_keys($values);
                $sql = sprintf(
                    'INSERT INTO `%s` (%s) VALUES (%s)',
                    $definition['table'],
                    implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns)),
                    implode(', ', array_map(static fn (string $c): string => ":{$c}", $columns))
                );
                $this->pdo->prepare($sql)->execute($values);
                $id = (int)$this->pdo->lastInsertId();
            } else {
                $values['updated_by'] = (int)$user->id;
                $sets = implode(', ', array_map(static fn (string $c): string => "`{$c}` = :{$c}", array_keys($values)));
                $this->pdo->prepare("UPDATE `{$definition['table']}` SET {$sets} WHERE id = :id AND deleted_at IS NULL")
                    ->execute($values + ['id' => $id]);
            }
            if ($ticket) {
                try {
                    (new \Source\Services\Erp\Occurrences($this->pdo, $this->scope))->openForNew($user, $id, $values, $resident !== null, $ticketKind);
                } catch (\Source\Services\Support\TicketError $error) {
                    $field = ['subject' => 'subject', 'message' => 'description', 'unit_id' => 'unit_id', 'condominium_id' => 'condominium_id'][$error->field] ?? '_form';
                    throw new RegistryValidationException([$field => 'O chamado da ocorrência não abriu: ' . $error->getMessage()]);
                }
            }
            if ($notify !== null) {
                (new NotificationOutbox($this->pdo))->record($notify['event'], $notify['event'] . ':' . $id, (int)$values['condominium_id'],
                    $definition['table'], $id, $notify['payload'], (int)$user->id);
            }
            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }

        $after = $this->rawRow($definition, $id);
        Audit::record($before === null ? 'create' : 'update', $definition['table'], $id, $before ? $this->auditable($definition, $before, $columns) : null, $this->auditable($definition, $after ?? [], $columns));
        $this->propagateInherited($definition, $id, $before, $after);
        return $this->present($definition, $after ?? []);
    }

    /** A conta está coberta por um recibo emitido e não cancelado (AP-040)? */
    private function hasValidReceipt(?int $entryId): bool
    {
        if ($entryId === null) {
            return false;
        }
        $stmt = $this->pdo->prepare("SELECT 1 FROM erp_unit_document_entries de JOIN erp_unit_documents d ON d.id = de.document_id
            WHERE de.entry_id = :e AND d.status = 'issued' LIMIT 1");
        $stmt->execute(['e' => $entryId]);
        return $stmt->fetchColumn() !== false;
    }

    /** Exclusão lógica (deleted_at), preservando o histórico de auditoria. */
    public function delete(User $user, string $slug, int $id): void
    {
        $definition = self::definition($slug);
        $row = $this->row($user, $definition, $id);
        if ($row === null) {
            throw new RegistryNotFound();
        }
        $this->assertWritable($user, $definition, $row);
        if (isset($definition['closing_lock']) && $this->isClosed($row['condominium_id'] ?? null, $row[$definition['closing_lock']] ?? null)) {
            throw new RegistryLocked((string)$row[$definition['closing_lock']]);
        }
        // Gerado por outro módulo (fatura ou acordo, ADR 0033/0039): exclui-se pela origem.
        if (isset($definition['origin_lock']) && Definitions::lockedByOrigin($definition, $row)) {
            throw new RegistryInUse();
        }
        // Conta com recibo válido (ADR 0057) não sai: cancele o recibo antes.
        if (isset($definition['receipt_lock']) && $this->hasValidReceipt($id)) {
            throw new RegistryInUse();
        }
        // Conta conciliada com o extrato ou com boleto pago pelo banco não sai (ADR 0194).
        if (($definition['table'] ?? '') === 'erp_entries' && ($lock = \Source\Services\Erp\PaymentLocks::removal($this->pdo, $id)) !== null) {
            throw new RegistryPaymentLocked($lock['code'], $lock['message']);
        }
        // Unidade com cadastros ativos vinculados não sai (eles perderiam a unidade escolhida).
        foreach ($definition['referenced_by'] ?? [] as $table) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE unit_id = :id AND deleted_at IS NULL");
            $stmt->execute(['id' => $id]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RegistryInUse();
            }
        }
        // Registro apontado por campo 'ref' de outro cadastro ativo também não sai (ADR 0020).
        foreach (Definitions::all() as $other) {
            foreach ($other['fields'] as $name => $field) {
                if ($field['type'] !== 'ref' || ($field['ref'] ?? null) !== $slug) {
                    continue;
                }
                $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `{$other['table']}` WHERE `{$name}` = :id AND deleted_at IS NULL");
                $stmt->execute(['id' => $id]);
                if ((int)$stmt->fetchColumn() > 0) {
                    throw new RegistryInUse();
                }
            }
        }
        // Conta com contas-filhas ativas (mesmo plano) não sai (ADR 0018).
        if (isset($definition['hierarchy'])) {
            $field = $definition['hierarchy']['field'];
            $separator = $definition['hierarchy']['separator'];
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `{$definition['table']}` WHERE deleted_at IS NULL AND id <> :id AND `{$field}` LIKE :prefix
                AND (condominium_id <=> :condominium OR :condominium_is_null = 1)");
            $stmt->execute([
                'id' => $id,
                'prefix' => addcslashes((string)$row[$field] . $separator, '%_\\') . '%',
                'condominium' => $row['condominium_id'],
                'condominium_is_null' => $row['condominium_id'] === null ? 1 : 0,
            ]);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RegistryInUse();
            }
        }
        $own = isset($definition['closing_lock']) && !$this->pdo->inTransaction();
        if ($own) {
            $this->pdo->beginTransaction();
        }
        try {
            // Reconfere a competência com leitura travada, junto da exclusão (ADR 0100).
            if (isset($definition['closing_lock']) && $this->isClosed($row['condominium_id'] ?? null, $row[$definition['closing_lock']] ?? null)) {
                throw new RegistryLocked((string)$row[$definition['closing_lock']]);
            }
            $this->pdo->prepare("UPDATE `{$definition['table']}` SET deleted_at = CURRENT_TIMESTAMP, updated_by = :user WHERE id = :id AND deleted_at IS NULL")
                ->execute(['id' => $id, 'user' => (int)$user->id]);
            if ($own) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if ($own && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('delete', $definition['table'], $id, ['status' => $row['status']], ['status' => 'deleted']);
    }

    /**
     * Histórico do registro (auditoria). Valores sensíveis já chegam mascarados pelo Audit.
     *
     * @return list<array{action: string, user: ?string, created_at: string, fields: list<string>}>
     */
    public function history(User $user, string $slug, int $id): array
    {
        $definition = self::definition($slug);
        if ($this->row($user, $definition, $id) === null) {
            throw new RegistryNotFound();
        }
        $stmt = $this->pdo->prepare("SELECT l.action, l.context_json, l.created_at, CONCAT_WS(' ', u.first_name, u.last_name) AS user_name
            FROM system_audit_logs l LEFT JOIN users u ON u.id = l.users_id
            WHERE l.entity = :entity AND l.entity_id = :id ORDER BY l.id DESC LIMIT 50");
        $stmt->execute(['entity' => $definition['table'], 'id' => $id]);
        $labels = [];
        foreach ($definition['fields'] as $name => $field) {
            $labels[$name] = $field['label'];
        }
        $labels['status'] = 'Situação';
        return array_map(static function (array $row) use ($labels): array {
            $context = json_decode((string)$row['context_json'], true);
            $fields = array_map(static fn (string $f): string => $labels[$f] ?? $f, (array)($context['changed_fields'] ?? []));
            return ['action' => (string)$row['action'], 'user' => $row['user_name'] ?: null, 'created_at' => (string)$row['created_at'], 'fields' => array_values(array_filter($fields, static fn (string $f): bool => !in_array($f, ['created_by', 'updated_by'], true)))];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Pode alterar este registro? (contato compartilhado exige acesso a todos os condomínios) */
    public function canWrite(User $user, string $slug, array $record): bool
    {
        $definition = self::definition($slug);
        return $definition['scope'] !== 'optional' || ($record['condominium_id'] ?? null) !== null || $this->scope->hasGlobalAccess($user);
    }

    /** @return list<array{id:int,name:string,document:?string,status:string}> condomínios para filtros e formulários */
    /**
     * Quantidade de registros do cadastro no escopo do usuário, opcionalmente só de um
     * condomínio (dashboard, ADR 0030). Registros sem condomínio (escopo optional) só entram
     * na visão de todos os condomínios.
     */
    public function count(User $user, string $slug, ?int $condominiumId = null): int
    {
        $definition = self::definition($slug);
        [$where, $params] = $this->scopeWhere($user, $definition);
        if ($condominiumId !== null && $definition['scope'] !== 'none') {
            $where[] = 't.condominium_id = :f_condominium';
            $params['f_condominium'] = $condominiumId;
        }
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM `{$definition['table']}` t WHERE " . implode(' AND ', $where));
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    public function condominiums(User $user): array
    {
        return $this->scope->allowed($user);
    }

    /**
     * Unidades ativas dos condomínios do escopo, para os campos do tipo 'unit' (ADR 0017).
     *
     * @return list<array{id:int,condominium_id:int,label:string}>
     */
    public function units(User $user): array
    {
        $ids = $this->scope->allowedIds($user);
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $rows = $this->pdo->query("SELECT id, condominium_id, label FROM erp_units WHERE deleted_at IS NULL AND status = 'active' AND condominium_id IN ({$in}) ORDER BY condominium_id, CHAR_LENGTH(COALESCE(block, '')), COALESCE(block, ''), CHAR_LENGTH(number), number, id")->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'condominium_id' => (int)$r['condominium_id'], 'label' => (string)$r['label']], $rows);
    }

    /**
     * Opções dos campos 'ref' (ADR 0020): registros ativos do cadastro apontado, com os filtros
     * 'ref_where', dentro do escopo do usuário (registros sem condomínio valem para todos).
     *
     * @return array<string, list<array{id:int,condominium_id:?int,label:string}>> por nome do campo
     */
    public function references(User $user, array $definition, array $values = []): array
    {
        $options = [];
        foreach ($definition['fields'] as $name => $field) {
            if ($field['type'] !== 'ref') {
                continue;
            }
            $target = self::definition((string)$field['ref']);
            [$where, $params] = $this->scopeWhere($user, $target);
            if (!empty($field['ref_lazy'])) {
                // ADR 0686: sem lista; só o registro já vinculado (mesmo inativo), para o formulário mostrar o nome.
                $current = filter_var($values[$name] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($current === false || $current === null) {
                    $options[$name] = [];
                    continue;
                }
                $where[] = 't.id = :lazy_id';
                $params['lazy_id'] = $current;
            } else {
                $where[] = "t.status = 'active'";
            }
            foreach ($field['ref_where'] ?? [] as $column => $value) {
                [$sql, $bound] = self::refCondition("t.`{$column}`", "w_{$column}", $value);
                $where[] = $sql;
                $params += $bound;
            }
            $labels = implode(', ', array_map(static fn (string $c): string => "t.`{$c}`", $field['ref_label'] ?? ['id']));
            $condominium = $target['scope'] === 'none' ? 'NULL' : 't.condominium_id';
            // ADR 0152: as colunas de 'ref_match' vão junto, para o formulário mostrar só as opções que
            // combinam com o campo do registro (ex.: só contas de despesa num lançamento de despesa).
            $match = '';
            foreach (array_keys($field['ref_match'] ?? []) as $column) {
                $match .= ", t.`{$column}` AS `m_{$column}`";
            }
            $stmt = $this->pdo->prepare("SELECT t.id, {$condominium} AS condominium_id, CONCAT_WS(' — ', {$labels}) AS label{$match}
                FROM `{$target['table']}` t WHERE " . implode(' AND ', $where) . " ORDER BY {$target['order_sql']}, t.id");
            $stmt->execute($params);
            $options[$name] = array_map(static function (array $r) use ($field): array {
                $option = [
                    'id' => (int)$r['id'],
                    'condominium_id' => $r['condominium_id'] === null ? null : (int)$r['condominium_id'],
                    'label' => (string)$r['label'],
                ];
                foreach ($field['ref_match'] ?? [] as $column => $ownField) {
                    $option['match'][$ownField] = (string)$r["m_{$column}"];
                }
                return $option;
            }, $stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        return $options;
    }

    /**
     * A gravação é só a baixa de uma conta em aberto (regra pura, ADR 0640)? Devolve o mês do pagamento (AAAA-MM) quando
     * paid_on passa de vazio para uma data e nenhum outro campo muda além da conta bancária; senão null.
     */
    public static function isSettlementOnly(?array $before, array $values): ?string
    {
        if ($before === null || ($before['paid_on'] ?? null) !== null || !is_string($values['paid_on'] ?? null) || $values['paid_on'] === '') {
            return null;
        }
        foreach ($values as $column => $value) {
            if (in_array($column, ['paid_on', 'bank_account_id', 'updated_by', 'created_by'], true) || !array_key_exists($column, $before)) {
                continue;
            }
            if ((string)($value ?? '') !== (string)($before[$column] ?? '')) {
                return null;
            }
        }
        return substr($values['paid_on'], 0, 7);
    }

    /** Competência fechada no fechamento mensal (ADR 0031)? Sem condomínio ou competência, não. */
    public function isClosed(mixed $condominiumId, mixed $competence): bool
    {
        if ($condominiumId === null || $competence === null || $competence === '') {
            return false;
        }
        // Dentro de uma transação, a leitura é travada (ADR 0100): enxerga o fechamento já gravado por outra
        // sessão e segura a linha (ou o intervalo, se ainda não há linha) até o fim da gravação, de modo que
        // MonthClosing::close espere. Fora de transação, é a leitura simples de antes. A trava é sintaxe do
        // MariaDB: no SQLite dos testes de unidade (que já serializa as gravações) ela fica de fora.
        $lock = $this->pdo->inTransaction() && $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' LOCK IN SHARE MODE' : '';
        $stmt = $this->pdo->prepare("SELECT status FROM erp_month_closings WHERE condominium_id = :c AND competence = :m{$lock}");
        $stmt->execute(['c' => (int)$condominiumId, 'm' => (string)$competence]);
        return $stmt->fetchColumn() === 'closed';
    }

    /** O cadastro tem algum campo de unidade? (a tela só carrega a lista quando precisa) */
    public static function hasUnitField(array $definition): bool
    {
        foreach ($definition['fields'] as $field) {
            if ($field['type'] === 'unit') {
                return true;
            }
        }
        return false;
    }

    /** Campo de seleção usado como filtro rápido na listagem (o primeiro com 'filter'). */
    public function filterField(array $definition): ?string
    {
        foreach ($definition['fields'] as $name => $field) {
            if ($field['filter'] && $field['type'] === 'select') {
                return $name;
            }
        }
        return null;
    }

    /** @return array{0: list<string>, 1: array<string, mixed>} */
    private function scopeWhere(User $user, array $definition): array
    {
        $where = ['t.deleted_at IS NULL'];
        $params = [];
        // 'base_where' (ADR 0024): visão filtrada de outra tabela (ex.: contas a pagar = despesas em
        // aberto de erp_entries). null = IS NULL. Vale para listagem, leitura, edição e exclusão.
        foreach ($definition['base_where'] ?? [] as $column => $value) {
            if ($value === null) {
                $where[] = "t.`{$column}` IS NULL";
            } else {
                $where[] = "t.`{$column}` = :bw_{$column}";
                $params["bw_{$column}"] = $value;
            }
        }
        if ($definition['scope'] === 'none') {
            return [$where, $params];
        }
        $ids = $this->scope->allowedIds($user);
        $in = $ids === [] ? 'NULL' : implode(',', array_map('intval', $ids));
        $where[] = $definition['scope'] === 'optional'
            ? "(t.condominium_id IS NULL OR t.condominium_id IN ({$in}))"
            : "t.condominium_id IN ({$in})";
        return [$where, $params];
    }

    private function select(array $definition): string
    {
        $join = $definition['scope'] === 'none' ? '' : ' LEFT JOIN condominiums c ON c.id = t.condominium_id';
        $name = $definition['scope'] === 'none' ? 'NULL' : 'c.name';
        return "SELECT t.*, {$name} AS condominium_name FROM `{$definition['table']}` t{$join}";
    }

    /** Registro visível ao usuário (escopo aplicado) ou null. */
    private function row(User $user, array $definition, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        [$where, $params] = $this->scopeWhere($user, $definition);
        $stmt = $this->pdo->prepare($this->select($definition) . ' WHERE ' . implode(' AND ', $where) . ' AND t.id = :id');
        $stmt->execute($params + ['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function rawRow(array $definition, int $id): ?array
    {
        $stmt = $this->pdo->prepare($this->select($definition) . ' WHERE t.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function assertWritable(User $user, array $definition, array $row): void
    {
        if ($definition['scope'] === 'optional' && $row['condominium_id'] === null && !$this->scope->hasGlobalAccess($user)) {
            throw new RegistryForbidden();
        }
    }

    /**
     * Campos do tipo 'unit' (ADR 0017): a unidade precisa existir, estar ativa e ser do mesmo
     * condomínio do registro. Com unidade escolhida, unit_label passa a ser o texto dela; sem
     * unidade e com texto, liga automaticamente à unidade de mesmo texto, se existir.
     *
     * @param array<string, mixed> $values alterado por referência
     * @return array<string, string>
     */
    private function unitRules(array $definition, array &$values): array
    {
        $errors = [];
        $condominium = $values['condominium_id'] ?? null;
        foreach ($definition['fields'] as $name => $field) {
            if ($field['type'] !== 'unit') {
                continue;
            }
            $hasText = array_key_exists('unit_label', $values);
            if ($values[$name] !== null) {
                $stmt = $this->pdo->prepare("SELECT condominium_id, label FROM erp_units WHERE id = :id AND deleted_at IS NULL AND status = 'active'");
                $stmt->execute(['id' => $values[$name]]);
                $unit = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($unit) || $condominium === null || (int)$unit['condominium_id'] !== (int)$condominium) {
                    $errors[$name] = 'Escolha uma unidade ativa do condomínio selecionado.';
                    continue;
                }
                if ($hasText) {
                    $values['unit_label'] = mb_substr((string)$unit['label'], 0, 40);
                }
            } elseif ($hasText && $values['unit_label'] !== null && $condominium !== null) {
                $stmt = $this->pdo->prepare("SELECT MIN(id) FROM erp_units WHERE condominium_id = :c AND label = :l AND deleted_at IS NULL AND status = 'active'");
                $stmt->execute(['c' => $condominium, 'l' => $values['unit_label']]);
                $match = $stmt->fetchColumn();
                $values[$name] = $match !== null && $match !== false ? (int)$match : null;
            }
        }
        return $errors;
    }

    /**
     * Campos 'ref' (ADR 0020): o registro apontado precisa existir ativo, atender aos filtros
     * 'ref_where' e valer para o condomínio do registro (sem condomínio no apontado = vale para
     * todos; registro sem condomínio só aponta para registros sem condomínio).
     *
     * @return array<string, string>
     */
    /**
     * 'attachment' (ADR 0050): o campo aponta para um arquivo do Disco Virtual (erp_documents) que
     * existe, não foi excluído e é do mesmo condomínio do registro. O download continua pela API do
     * Disco Virtual, com a permissão e o escopo dela.
     *
     * @return array<string, string>
     */
    private function attachmentRules(array $definition, array $values): array
    {
        $field = $definition['attachment'] ?? null;
        if ($field === null || ($values[$field] ?? null) === null) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT condominium_id FROM erp_documents WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => (int)$values[$field]]);
        $owner = $stmt->fetchColumn();
        if ($owner === false || (int)$owner !== (int)($values['condominium_id'] ?? 0)) {
            return [$field => 'Arquivo não encontrado no Disco Virtual deste condomínio.'];
        }
        return [];
    }

    /**
     * Filtro de 'ref_where': valor único (=) ou lista de valores aceitos (IN), ADR 0152.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function refCondition(string $column, string $param, mixed $value): array
    {
        if (!is_array($value)) {
            return ["{$column} = :{$param}", [$param => $value]];
        }
        $names = [];
        $params = [];
        foreach (array_values($value) as $i => $item) {
            $names[] = ":{$param}_{$i}";
            $params["{$param}_{$i}"] = $item;
        }
        return ["{$column} IN (" . implode(', ', $names) . ')', $params];
    }

    private function refRules(array $definition, array $values, ?array $before = null): array
    {
        $errors = [];
        foreach ($definition['fields'] as $name => $field) {
            if ($field['type'] !== 'ref' || $values[$name] === null) {
                continue;
            }
            // ADR 0686: vínculo 'ref_lazy' que não mudou continua valendo mesmo se a pessoa ficou inativa (o morador saiu
            // do prédio), para o mandato antigo poder ser editado e encerrado. Vínculo novo é conferido inteiro.
            if (!empty($field['ref_lazy']) && $before !== null && (string)($before[$name] ?? '') === (string)$values[$name]
                && (string)($before['condominium_id'] ?? '') === (string)($values['condominium_id'] ?? '')) {
                continue;
            }
            $target = self::definition((string)$field['ref']);
            // 'ref_match' => [coluna do apontado => campo deste registro] (ex.: natureza da conta = natureza do lançamento).
            $columns = array_unique(array_merge(['status'], array_keys($field['ref_where'] ?? []), array_keys($field['ref_match'] ?? []), $target['scope'] === 'none' ? [] : ['condominium_id']));
            $stmt = $this->pdo->prepare('SELECT ' . implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns))
                . " FROM `{$target['table']}` WHERE id = :id AND deleted_at IS NULL");
            $stmt->execute(['id' => $values[$name]]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $message = $field['ref_message'] ?? 'Escolha uma opção válida da lista.';
            if (!is_array($row) || $row['status'] !== 'active') {
                $errors[$name] = $message;
                continue;
            }
            foreach ($field['ref_where'] ?? [] as $column => $expected) {
                if (!in_array((string)$row[$column], array_map('strval', (array)$expected), true)) {
                    $errors[$name] = $message;
                    continue 2;
                }
            }
            foreach ($field['ref_match'] ?? [] as $column => $ownField) {
                if ((string)$row[$column] !== (string)($values[$ownField] ?? '')) {
                    $errors[$name] = $field['ref_match_message'] ?? $message;
                    continue 2;
                }
            }
            if ($target['scope'] !== 'none' && $row['condominium_id'] !== null) {
                $own = $values['condominium_id'] ?? null;
                if ($own === null || (int)$row['condominium_id'] !== (int)$own) {
                    $errors[$name] = 'Esta opção pertence a outro condomínio.';
                }
            }
        }
        return $errors;
    }

    /** Nome comparável (regra pura): sem acento, caixa e espaços repetidos. "Ana  Souza" = "ana souza". */
    public static function personKey(string $name): string
    {
        $plain = function_exists('iconv') ? (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) : $name;
        return trim((string)preg_replace('/\s+/', ' ', mb_strtolower($plain !== '' ? $plain : $name)));
    }

    /**
     * 'inherit' (ADR 0688): com a caixa marcada (ex.: caixinha), os campos vêm do registro apontado do mesmo
     * cadastro e do mesmo condomínio (ex.: banco, agência e conta da conta corrente), nunca do formulário. Sem
     * registro válido, os campos ficam vazios e o validador e a conferência do 'ref' explicam o erro.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function inherit(User $user, array $definition, array $input): array
    {
        $rule = $definition['inherit'] ?? null;
        if (!is_array($rule) || !filter_var($input[$rule['when']] ?? false, FILTER_VALIDATE_BOOL)) {
            return $input;
        }
        foreach ($rule['fields'] as $field) {
            $input[$field] = null;
        }
        $parent = filter_var($input[$rule['from']] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $condominium = filter_var($input['condominium_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($parent === false || $condominium === false) {
            return $input;
        }
        [$where, $params] = $this->scopeWhere($user, $definition);
        $where[] = 't.id = :inherit_id';
        $where[] = 't.condominium_id = :inherit_condo';
        $columns = implode(', ', array_map(static fn (string $c): string => "t.`{$c}`", $rule['fields']));
        $stmt = $this->pdo->prepare("SELECT {$columns} FROM `{$definition['table']}` t WHERE " . implode(' AND ', $where) . ' LIMIT 1');
        $stmt->execute($params + ['inherit_id' => $parent, 'inherit_condo' => $condominium]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? $input : array_merge($input, $row);
    }

    /**
     * 'inherit' (ADR 0688): quando a conta apontada muda (ex.: a conta corrente troca de agência), os registros
     * marcados que herdam dela (as caixinhas) acompanham, com auditoria.
     */
    private function propagateInherited(array $definition, int $id, ?array $before, ?array $after): void
    {
        $rule = $definition['inherit'] ?? null;
        if (!is_array($rule) || $before === null || $after === null) {
            return;
        }
        $changed = array_values(array_filter($rule['fields'], static fn (string $f): bool => (string)($before[$f] ?? '') !== (string)($after[$f] ?? '')));
        if ($changed === []) {
            return;
        }
        $stmt = $this->pdo->prepare("SELECT id FROM `{$definition['table']}` WHERE `{$rule['from']}` = :p AND `{$rule['when']}` = 1 AND deleted_at IS NULL");
        $stmt->execute(['p' => $id]);
        $children = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if ($children === []) {
            return;
        }
        $sets = implode(', ', array_map(static fn (string $c): string => "`{$c}` = :{$c}", $rule['fields']));
        $values = array_intersect_key($after, array_flip($rule['fields']));
        $update = $this->pdo->prepare("UPDATE `{$definition['table']}` SET {$sets} WHERE id = :id");
        foreach ($children as $child) {
            $update->execute($values + ['id' => $child]);
            Audit::record('update', $definition['table'], $child, array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)));
        }
    }

    /** @return array<string, string> */
    private function businessRules(array $definition, array $values, ?int $id): array
    {
        $errors = [];
        foreach ($definition['unique'] as $rule) {
            $where = ['deleted_at IS NULL'];
            if (isset($rule['where'])) {
                $where[] = $rule['where'];   // condição fixa da definição (ex.: só relógios ativos, ADR 0792), nunca dado do usuário
            }
            $params = [];
            $complete = true;
            // ADR 0688: 'unless' => campo bool. Marcado, não compara; os registros marcados não contam.
            if (isset($rule['unless'])) {
                if (!empty($values[$rule['unless']])) {
                    continue;
                }
                $where[] = "COALESCE(`{$rule['unless']}`, 0) = 0";
            }
            foreach ($rule['fields'] as $field) {
                if ($values[$field] === null) {
                    // 'nullable': vazio conta como valor (ex.: unidade "101" sem bloco).
                    if (in_array($field, $rule['nullable'] ?? [], true)) {
                        $where[] = "(`{$field}` IS NULL OR `{$field}` = '')";
                        continue;
                    }
                    $complete = false;
                    break;
                }
                $where[] = "`{$field}` = :{$field}";
                $params[$field] = $values[$field];
            }
            if (!$complete) {
                continue;
            }
            if ($id !== null) {
                $where[] = 'id <> :self';
                $params['self'] = $id;
            }
            $stmt = $this->pdo->prepare("SELECT 1 FROM `{$definition['table']}` WHERE " . implode(' AND ', $where) . ' LIMIT 1');
            $stmt->execute($params);
            if ($stmt->fetchColumn()) {
                $errors[end($rule['fields'])] = $rule['message'];
            }
        }
        // ADR 0311 (revisão de 15/11): o mesmo CPF/CNPJ é a mesma pessoa. Ele pode aparecer em várias unidades e
        // vínculos, mas não com outro nome (dois cadastros diferentes com o mesmo documento). O nome da outra pessoa
        // não sai na mensagem (pode ser de outro condomínio, LGPD).
        $person = $definition['same_person'] ?? null;
        if (is_array($person) && ($values[$person['document']] ?? null) !== null && ($values[$person['name']] ?? null) !== null) {
            $sql = "SELECT `{$person['name']}` FROM `{$definition['table']}` WHERE deleted_at IS NULL AND `{$person['document']}` = :d" . ($id !== null ? ' AND id <> :self' : '') . ' LIMIT 50';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['d' => $values[$person['document']]] + ($id !== null ? ['self' => $id] : []));
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $other) {
                if (self::personKey((string)$other) !== self::personKey((string)$values[$person['name']])) {
                    $errors[$person['document']] = $person['message'];
                    break;
                }
            }
        }
        foreach ($definition['single_active'] as $rule) {
            if ($values[$rule['field']] !== $rule['value'] || $values['status'] !== 'active') {
                continue;
            }
            $sql = "SELECT 1 FROM `{$definition['table']}` WHERE deleted_at IS NULL AND status = 'active' AND `{$rule['field']}` = :value AND `{$rule['per']}` = :per";
            $params = ['value' => $rule['value'], 'per' => $values[$rule['per']]];
            if ($id !== null) {
                $sql .= ' AND id <> :self';
                $params['self'] = $id;
            }
            $stmt = $this->pdo->prepare($sql . ' LIMIT 1');
            $stmt->execute($params);
            if ($stmt->fetchColumn()) {
                $errors[$rule['field']] = $rule['message'];
            }
        }
        if (isset($definition['hierarchy']) && !isset($errors[$definition['hierarchy']['field']])) {
            $errors += $this->hierarchyRules($definition, $values);
        }
        // 'no_overlap' (ADR 0051): mesmo recurso (campos 'per') não pode ter dois registros válidos com
        // horário sobreposto. Sem horário ('start'/'end' ausentes ou vazios), qualquer outro conflita.
        foreach ($definition['no_overlap'] ?? [] as $rule) {
            $ignored = $rule['ignore_status'] ?? [];
            if (in_array($values['status'] ?? 'active', $ignored, true)) {
                continue;
            }
            $where = ['deleted_at IS NULL'];
            $params = [];
            foreach ($rule['per'] as $field) {
                if (($values[$field] ?? null) === null) {
                    continue 2;
                }
                $where[] = "`{$field}` = :p_{$field}";
                $params["p_{$field}"] = $values[$field];
            }
            foreach (array_values($ignored) as $i => $status) {
                $where[] = "status <> :ig{$i}";
                $params["ig{$i}"] = $status;
            }
            $start = $rule['start'] ?? null;
            $end = $rule['end'] ?? null;
            if ($start !== null && $end !== null && ($values[$start] ?? null) !== null && ($values[$end] ?? null) !== null) {
                // Sobreposição: começa antes do fim do outro e termina depois do começo dele; registro sem horário ocupa o dia.
                $where[] = "((`{$start}` IS NULL OR `{$end}` IS NULL) OR (`{$start}` < :o_end AND `{$end}` > :o_start))";
                $params['o_end'] = $values[$end];
                $params['o_start'] = $values[$start];
            }
            if ($id !== null) {
                $where[] = 'id <> :self';
                $params['self'] = $id;
            }
            $stmt = $this->pdo->prepare("SELECT 1 FROM `{$definition['table']}` WHERE " . implode(' AND ', $where) . ' LIMIT 1');
            $stmt->execute($params);
            if ($stmt->fetchColumn()) {
                $errors[$start ?? end($rule['per'])] = $rule['message'];
            }
        }
        return $errors;
    }

    /**
     * 'reservation' (ADR 0051): regras da área comum (AP-008) na reserva. Área bloqueada ou não
     * reservável recusa; data dentro da antecedência mínima e máxima (só ao criar); horário dentro do
     * funcionamento; taxa vazia = taxa da área; área de reserva livre já nasce confirmada.
     *
     * @return array<string, string>
     */
    private function reservationRules(array $definition, array &$values, ?int $id, bool $byResident = false): array
    {
        $rule = $definition['reservation'] ?? null;
        if ($rule === null || ($values[$rule['area']] ?? null) === null) {
            return [];
        }
        $stmt = $this->pdo->prepare('SELECT booking_mode, booking_fee_cents, min_advance_days, max_advance_days, opening_time, closing_time
            FROM erp_common_areas WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => (int)$values[$rule['area']]]);
        $area = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($area)) {
            return [$rule['area'] => 'Escolha uma área comum ativa deste condomínio.'];
        }
        if (in_array($area['booking_mode'], ['blocked', 'none'], true)) {
            return [$rule['area'] => $area['booking_mode'] === 'blocked' ? 'A área está bloqueada para reservas.' : 'Esta área não aceita reservas.'];
        }
        $errors = [];
        $date = (string)($values[$rule['date']] ?? '');
        if ($id === null && $date !== '' && ($values['status'] ?? 'active') !== 'inactive') {
            $days = (int)(new \DateTimeImmutable('today'))->diff(new \DateTimeImmutable($date))->format('%r%a');
            if ($days < 0) {
                $errors[$rule['date']] = 'Escolha uma data a partir de hoje.';
            } elseif ($area['min_advance_days'] !== null && $days < (int)$area['min_advance_days']) {
                $errors[$rule['date']] = sprintf('Esta área exige %d dia(s) de antecedência.', (int)$area['min_advance_days']);
            } elseif ($area['max_advance_days'] !== null && (int)$area['max_advance_days'] > 0 && $days > (int)$area['max_advance_days']) {
                $errors[$rule['date']] = sprintf('Esta área aceita reservas com até %d dia(s) de antecedência.', (int)$area['max_advance_days']);
            }
        }
        $start = $values[$rule['start']] ?? null;
        $end = $values[$rule['end']] ?? null;
        $open = $area['opening_time'] !== null ? substr((string)$area['opening_time'], 0, 5) : null;
        $close = $area['closing_time'] !== null ? substr((string)$area['closing_time'], 0, 5) : null;
        if (($open !== null && $start !== null && substr((string)$start, 0, 5) < $open) || ($close !== null && $end !== null && substr((string)$end, 0, 5) > $close)) {
            $errors[$rule['start']] = sprintf('Fora do horário da área (%s às %s).', $open ?? '—', $close ?? '—');
        }
        if (($values[$rule['fee']] ?? null) === null && $area['booking_fee_cents'] !== null) {
            $values[$rule['fee']] = (int)$area['booking_fee_cents'];
        }
        // Pedido do morador (app ou portal) sempre espera o síndico aprovar, mesmo em área livre
        // (pedido do Djalma, 14/11/2026); só a administradora confirma na hora em área livre.
        if (!$byResident && $id === null && $area['booking_mode'] === 'free' && ($values['status'] ?? 'active') === 'active') {
            $values['status'] = 'confirmed';
        }
        return $errors;
    }

    /**
     * Código hierárquico (plano de contas, ADR 0018): a conta-pai (código sem o último segmento)
     * precisa existir ativa no mesmo plano ou no plano padrão, ser do tipo indicado e ter o
     * mesmo valor em 'same' (natureza). Conta de condomínio não repete código do plano padrão.
     *
     * @return array<string, string>
     */
    private function hierarchyRules(array $definition, array $values): array
    {
        $rule = $definition['hierarchy'];
        $field = $rule['field'];
        $code = (string)$values[$field];
        $condominium = $values['condominium_id'] ?? null;
        $table = $definition['table'];

        if ($condominium !== null) {
            $stmt = $this->pdo->prepare("SELECT 1 FROM `{$table}` WHERE deleted_at IS NULL AND condominium_id IS NULL AND `{$field}` = :code LIMIT 1");
            $stmt->execute(['code' => $code]);
            if ($stmt->fetchColumn()) {
                return [$field => 'Este código já existe no plano padrão da Connect. Use outro código para a conta do condomínio.'];
            }
        }

        $segments = explode($rule['separator'], $code);
        if (count($segments) < 2) {
            return [];
        }
        $parentCode = implode($rule['separator'], array_slice($segments, 0, -1));
        [$kindField, $kindValue] = $rule['parent_kind'];
        $same = $rule['same'];
        $stmt = $this->pdo->prepare("SELECT `{$kindField}` AS kind, `{$same}` AS same_value FROM `{$table}`
            WHERE deleted_at IS NULL AND status = 'active' AND `{$field}` = :code AND (condominium_id IS NULL OR condominium_id <=> :condominium)
            ORDER BY condominium_id IS NULL LIMIT 1");
        $stmt->execute(['code' => $parentCode, 'condominium' => $condominium]);
        $parent = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($parent)) {
            return [$field => "A conta-pai {$parentCode} não existe neste plano. Cadastre-a antes."];
        }
        if ($parent['kind'] !== $kindValue) {
            return [$field => "A conta-pai {$parentCode} é analítica e não pode ter contas abaixo dela."];
        }
        if ($parent['same_value'] !== ($values[$same] ?? null)) {
            return [$same => 'A natureza precisa ser a mesma da conta-pai ' . $parentCode . '.'];
        }
        return [];
    }

    /** @return array<string, mixed> */
    /** Colunas gravadas, com os campos pessoais (documento, e-mail, telefone) mascarados (ADR 0087, A1). */
    private function auditable(array $definition, array $row, array $columns): array
    {
        return AuditMask::fields(array_intersect_key($row, array_flip($columns)), $definition['fields']);
    }

    /**
     * Registro com tipos do contrato da API (inteiros, booleanos, datas ISO, valores em centavos).
     *
     * @return array<string, mixed>
     */
    private function present(array $definition, array $row): array
    {
        $out = ['id' => (int)($row['id'] ?? 0)];
        foreach ($definition['fields'] as $name => $field) {
            $value = $row[$name] ?? null;
            $out[$name] = match (true) {
                $value === null => $field['type'] === 'bool' ? false : null,
                $field['type'] === 'bool' => (bool)$value,
                in_array($field['type'], ['condominium', 'unit', 'ref', 'money', 'int'], true) => (int)$value,
                $field['type'] === 'time' => substr((string)$value, 0, 5),
                in_array($field['type'], ['percent', 'decimal'], true) => (float)$value,
                default => (string)$value,
            };
        }
        // Colunas geradas pelo banco, somente leitura (ex.: erp_units.label).
        foreach ($definition['computed'] ?? [] as $column) {
            $out[$column] = isset($row[$column]) ? (string)$row[$column] : null;
        }
        if ($definition['scope'] !== 'none') {
            $out['condominium_name'] = $row['condominium_name'] ?? null;
        }
        $out['status'] = (string)($row['status'] ?? 'active');
        $out['created_at'] = $row['created_at'] ?? null;
        $out['updated_at'] = $row['updated_at'] ?? null;
        return $out;
    }
}

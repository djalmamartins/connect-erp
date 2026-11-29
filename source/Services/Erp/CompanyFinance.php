<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DateTimeImmutable;
use DomainException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryValidationException;
use Source\Support\Audit;

/**
 * Minha empresa: o financeiro da própria Connect (ADR 0703).
 *
 * É o caixa da administradora única (ADR-002), separado do dinheiro dos condomínios: as tabelas não têm
 * condominium_id e nada daqui aparece no financeiro, na prestação de contas ou no app do morador. Quem entra
 * é o Administrador global (permissões erp.company_finance.*), conferido no controller e na API.
 *
 * - Entradas: os honorários (erp_management_contracts) ativos viram, em cada mês, uma entrada prevista com o
 *   valor do contrato, no dia de vencimento; outras receitas entram à mão.
 * - Contas fixas e impostos (company_bills): cadastradas uma vez, viram a conta de cada mês. A de valor que
 *   varia (luz, água) nasce sem valor, para confirmar.
 * - Painel do mês: entrou, saiu, sobrou, o que falta receber e pagar, por categoria, o que precisa de atenção
 *   e os últimos 6 meses.
 *
 * A competência é o mês do vencimento (visão de caixa, não contábil). A geração do mês é idempotente
 * (source_key único) e só vai até o mês seguinte ao atual: nada é criado para o futuro distante. Uma conta
 * cancelada não volta. Toda gravação feita por uma pessoa é auditada.
 */
final class CompanyFinance
{
    public const DIRECTIONS = ['in' => 'Entrada', 'out' => 'Saída'];
    public const CATEGORIES = [
        'honorarios' => 'Honorários', 'receita' => 'Outras receitas',
        'casa' => 'Contas da casa', 'imposto' => 'Impostos', 'equipe' => 'Equipe (salários e encargos)',
        'servicos' => 'Serviços e sistemas', 'outros' => 'Outras despesas',
    ];
    /** Categorias que cada direção aceita num lançamento feito à mão (honorários só vêm dos contratos). */
    public const MANUAL_CATEGORIES = ['in' => ['receita'], 'out' => ['casa', 'imposto', 'equipe', 'servicos', 'outros']];
    public const BILL_CATEGORIES = ['casa', 'imposto', 'equipe', 'servicos', 'outros'];
    public const PAYMENT_METHODS = ['boleto' => 'Boleto', 'debito_automatico' => 'Débito automático', 'pix' => 'Pix',
        'transferencia' => 'Transferência', 'cartao' => 'Cartão', 'dinheiro' => 'Dinheiro'];
    public const STATUSES = ['open' => 'Em aberto', 'paid' => 'Pago', 'cancelled' => 'Cancelado'];
    public const BILL_STATUSES = ['active' => 'Ativa', 'paused' => 'Pausada'];
    /**
     * Sugestões do campo Nome (Minas Gerais, pedido do Djalma em 29/11/2026). São só sugestões: o regime
     * tributário da Connect ainda vai ser informado, e cada conta é cadastrada por quem conhece a guia.
     */
    public const SUGGESTIONS = [
        'Aluguel do escritório', 'Condomínio do escritório', 'Energia (Cemig)', 'Água (Copasa)', 'Telefone e internet',
        'Escritório de contabilidade', 'Sistemas e assinaturas', 'Salários da equipe', 'FGTS (FGTS Digital)',
        'INSS (GPS / DCTFWeb)', 'DAS (Simples Nacional)', 'ISS do município', 'IRPJ', 'CSLL', 'PIS', 'COFINS',
        'Anuidade do CRA-MG', 'Alvará e taxas do município', 'IPTU do escritório (PBH)', 'Gás (Gasmig)', 'Vale-transporte',
        'Vale-alimentação', 'Tarifas bancárias', 'Seguro do escritório', 'Material de escritório e limpeza',
    ];
    /** Meses do quadro "últimos meses" do painel. */
    public const HISTORY_MONTHS = 6;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    // ---------------------------------------------------------------- leitura

    /**
     * Painel do mês: totais, por categoria, o que precisa de atenção e os últimos meses.
     *
     * @return array<string, mixed>
     */
    public function summary(?string $competence = null, ?string $today = null): array
    {
        $competence = self::competence($competence ?? date('Y-m'));
        $today = $today ?? date('Y-m-d');
        $this->prepare($competence, $today);
        $rows = $this->rows($competence);
        $history = [];
        foreach (self::previousMonths($competence, self::HISTORY_MONTHS) as $month) {
            $history[$month] = ['in_paid_cents' => 0, 'out_paid_cents' => 0];
        }
        $first = array_key_first($history);
        $stmt = $this->pdo->prepare("SELECT competence, direction, COALESCE(SUM(amount_cents), 0) AS total FROM company_entries
            WHERE status = 'paid' AND competence BETWEEN :first AND :last GROUP BY competence, direction");
        $stmt->execute(['first' => $first, 'last' => $competence]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $history[(string)$row['competence']][$row['direction'] === 'in' ? 'in_paid_cents' : 'out_paid_cents'] = (int)$row['total'];
        }
        return self::summarize($competence, $rows, $today) + ['history' => self::history($history)];
    }

    /**
     * Lançamentos da competência (gera os do mês antes), com filtro opcional de direção.
     *
     * @return list<array<string, mixed>>
     */
    public function entries(?string $competence = null, ?string $direction = null, ?string $today = null): array
    {
        $competence = self::competence($competence ?? date('Y-m'));
        $this->prepare($competence, $today ?? date('Y-m-d'));
        $rows = $this->rows($competence);
        if ($direction !== null && isset(self::DIRECTIONS[$direction])) {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => $r['direction'] === $direction));
        }
        return $rows;
    }

    public function entry(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT e.*, b.name AS bill_name, c.name AS condominium_name FROM company_entries e
            LEFT JOIN company_bills b ON b.id = e.bill_id
            LEFT JOIN erp_management_contracts m ON m.id = e.contract_id
            LEFT JOIN condominiums c ON c.id = m.condominium_id WHERE e.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RegistryNotFound();
        }
        return self::entryRow($row);
    }

    /** @return list<array<string, mixed>> */
    public function bills(): array
    {
        $rows = $this->pdo->query("SELECT * FROM company_bills ORDER BY status = 'paused', FIELD(category, 'imposto', 'casa', 'equipe', 'servicos', 'outros'), name, id")->fetchAll(PDO::FETCH_ASSOC);
        return array_map([self::class, 'billRow'], $rows);
    }

    public function bill(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM company_bills WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            throw new RegistryNotFound();
        }
        return self::billRow($row);
    }

    // ---------------------------------------------------------------- gravação

    /**
     * Lançamento feito à mão (outra receita ou uma despesa avulsa). A competência é o mês do vencimento.
     *
     * @param array<string, mixed> $input direction, category, description, amount, due_date, payment_method?, notes?, paid?,
     *        repeat? (saída que se repete todo mês, ADR 0709), variable_amount? (o valor muda de um mês para o outro)
     */
    public function create(User $user, array $input): array
    {
        $data = self::validateEntry($input, true);
        if (self::repeats($input) && $data['direction'] === 'out') {
            return $this->createRepeating($user, $data, $input);
        }
        $this->pdo->prepare('INSERT INTO company_entries (competence, direction, category, description, amount_cents, due_date, status, paid_on, payment_method, notes, created_by, updated_by)
            VALUES (:competence, :direction, :category, :description, :amount_cents, :due_date, :status, :paid_on, :payment_method, :notes, :u, :u)')->execute([
            'competence' => substr($data['due_date'], 0, 7), 'direction' => $data['direction'], 'category' => $data['category'],
            'description' => $data['description'], 'amount_cents' => $data['amount_cents'], 'due_date' => $data['due_date'],
            'status' => $data['paid_on'] === null ? 'open' : 'paid', 'paid_on' => $data['paid_on'], 'payment_method' => $data['payment_method'],
            'notes' => $data['notes'], 'u' => (int)$user->id,
        ]);
        $entry = $this->entry((int)$this->pdo->lastInsertId());
        Audit::record('create', 'company_entries', $entry['id'], null, self::auditEntry($entry));
        return $entry;
    }

    /** O formulário pediu para repetir todo mês? (regra pura) */
    public static function repeats(array $input): bool
    {
        return filter_var($input['repeat'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Saída que se repete todo mês (ADR 0709): vira uma conta fixa (o dia do vencimento é o dia de todo mês) e o
     * lançamento deste mês já nasce dela, com o valor informado, pago se marcado. Os próximos meses aparecem sozinhos.
     *
     * @param array<string, mixed> $data validateEntry() @param array<string, mixed> $input
     */
    private function createRepeating(User $user, array $data, array $input): array
    {
        $competence = substr($data['due_date'], 0, 7);
        $variable = filter_var($input['variable_amount'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $data['payment_method'] ??= 'boleto';
        $bill = $this->saveBill($user, null, [
            'name' => $data['description'], 'category' => $data['category'], 'amount_cents' => $data['amount_cents'],
            'variable_amount' => $variable, 'due_day' => (int)substr($data['due_date'], 8, 2),
            'payment_method' => $data['payment_method'], 'starts_on' => $competence, 'notes' => $data['notes'],
        ]);
        $key = self::billKey($bill['id'], $competence);
        $this->pdo->prepare("INSERT IGNORE INTO company_entries (competence, direction, category, description, amount_cents, due_date, payment_method, bill_id, source_key, notes, created_by, updated_by)
            VALUES (:competence, 'out', :category, :description, :amount, :due_date, :method, :bill, :source, :notes, :u, :u)")->execute([
            'competence' => $competence, 'category' => $data['category'], 'description' => $data['description'], 'amount' => $data['amount_cents'],
            'due_date' => $data['due_date'], 'method' => $data['payment_method'], 'bill' => $bill['id'], 'source' => $key, 'notes' => $data['notes'], 'u' => (int)$user->id,
        ]);
        $stmt = $this->pdo->prepare('SELECT id FROM company_entries WHERE source_key = ?');
        $stmt->execute([$key]);
        $id = (int)$stmt->fetchColumn();
        // Conta que varia: o lançamento deste mês fica com o valor informado (os próximos ficam a confirmar).
        $this->pdo->prepare("UPDATE company_entries SET amount_cents = :amount, due_date = :due_date WHERE id = :id AND status = 'open'")
            ->execute(['amount' => $data['amount_cents'], 'due_date' => $data['due_date'], 'id' => $id]);
        $entry = $this->entry($id);
        Audit::record('create', 'company_entries', $id, null, self::auditEntry($entry) + ['bill_id' => $bill['id']]);
        if ($data['paid_on'] !== null) {
            $entry = $this->pay($user, $id, ['paid_on' => min($data['paid_on'], date('Y-m-d')), 'amount' => $data['amount_cents']]);
        }
        return $entry;
    }

    /**
     * Altera um lançamento em aberto: valor (confirmar o da conta que varia), vencimento, descrição e observações.
     * Mudar o vencimento para outro mês muda a competência. Pago ou cancelado não muda (desfaça o pagamento antes).
     *
     * @param array<string, mixed> $input amount?, due_date?, description?, payment_method?, notes?
     */
    public function update(User $user, int $id, array $input): array
    {
        $before = $this->entry($id);
        if ($before['status'] !== 'open') {
            throw new DomainException($before['status'] === 'paid' ? 'Lançamento já pago. Desfaça o pagamento para alterar.' : 'Lançamento cancelado não muda.');
        }
        $data = self::validateEntry([
            'direction' => $before['direction'], 'category' => $before['category'],
            'description' => $input['description'] ?? $before['description'],
            'amount' => array_key_exists('amount', $input) ? $input['amount'] : $before['amount_cents'],
            'due_date' => $input['due_date'] ?? $before['due_date'],
            'payment_method' => $input['payment_method'] ?? $before['payment_method'],
            'notes' => array_key_exists('notes', $input) ? $input['notes'] : $before['notes'],
        ], false);
        // Lançamento de conta fixa mudado à mão vale só para este mês: a conta fixa não o sobrescreve mais (ADR 0709).
        $stmt = $this->pdo->prepare("UPDATE company_entries SET competence = :competence, description = :description, amount_cents = :amount_cents, due_date = :due_date,
            payment_method = :payment_method, notes = :notes, adjusted = IF(bill_id IS NULL, 0, 1), updated_by = :u WHERE id = :id AND status = 'open'");
        $stmt->execute(['competence' => substr($data['due_date'], 0, 7), 'description' => $data['description'], 'amount_cents' => $data['amount_cents'],
            'due_date' => $data['due_date'], 'payment_method' => $data['payment_method'], 'notes' => $data['notes'], 'u' => (int)$user->id, 'id' => $id]);
        $after = $this->entry($id);
        Audit::record('update', 'company_entries', $id, self::auditEntry($before), self::auditEntry($after));
        return $after;
    }

    /**
     * Marca pago (saída) ou recebido (entrada), com a data e, se vier, o valor efetivo.
     *
     * @param array<string, mixed> $input paid_on?, amount?, payment_method?
     */
    public function pay(User $user, int $id, array $input): array
    {
        $before = $this->entry($id);
        if ($before['status'] !== 'open') {
            throw new DomainException($before['status'] === 'paid' ? 'Este lançamento já está pago.' : 'Lançamento cancelado não pode ser pago.');
        }
        $errors = [];
        $paidOn = self::date($input['paid_on'] ?? date('Y-m-d'));
        if ($paidOn === null) {
            $errors['paid_on'] = 'Informe a data do pagamento (AAAA-MM-DD).';
        } elseif ($paidOn > date('Y-m-d', strtotime('+1 day'))) {
            $errors['paid_on'] = 'A data do pagamento não pode ser no futuro.';
        }
        $raw = $input['amount'] ?? null;
        $amount = $raw === null || $raw === '' ? $before['amount_cents'] : Invoices::cents(is_int($raw) ? $raw : (string)$raw);
        if ($amount === null) {
            $errors['amount'] = $raw === null || $raw === '' ? 'Confirme o valor antes de marcar como pago.' : 'Valor inválido.';
        }
        $method = $input['payment_method'] ?? $before['payment_method'];
        if ($method !== null && $method !== '' && !isset(self::PAYMENT_METHODS[$method])) {
            $errors['payment_method'] = 'Forma de pagamento inválida.';
        }
        if ($errors !== []) {
            throw new RegistryValidationException($errors);
        }
        $stmt = $this->pdo->prepare("UPDATE company_entries SET status = 'paid', paid_on = :paid_on, amount_cents = :amount, payment_method = :method, updated_by = :u
            WHERE id = :id AND status = 'open'");
        $stmt->execute(['paid_on' => $paidOn, 'amount' => $amount, 'method' => $method === '' ? null : $method, 'u' => (int)$user->id, 'id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('O lançamento mudou de situação. Atualize a página.');
        }
        $after = $this->entry($id);
        Audit::record('update', 'company_entries', $id, self::auditEntry($before), self::auditEntry($after));
        return $after;
    }

    /** Desfaz o pagamento (volta para em aberto, mantendo o valor). */
    public function reopen(User $user, int $id): array
    {
        $before = $this->entry($id);
        $stmt = $this->pdo->prepare("UPDATE company_entries SET status = 'open', paid_on = NULL, updated_by = :u WHERE id = :id AND status = 'paid'");
        $stmt->execute(['u' => (int)$user->id, 'id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Só um lançamento pago pode voltar para em aberto.');
        }
        $after = $this->entry($id);
        Audit::record('update', 'company_entries', $id, self::auditEntry($before), self::auditEntry($after));
        return $after;
    }

    /** Cancela um lançamento em aberto, com motivo. O da conta fixa ou do honorário não volta a ser gerado no mês. */
    public function cancel(User $user, int $id, mixed $reason): array
    {
        $before = $this->entry($id);
        $text = self::text($reason);
        if (mb_strlen($text) < 3 || mb_strlen($text) > 255) {
            throw new RegistryValidationException(['reason' => 'Informe o motivo do cancelamento (3 a 255 caracteres).']);
        }
        $stmt = $this->pdo->prepare("UPDATE company_entries SET status = 'cancelled', cancel_reason = :reason, updated_by = :u WHERE id = :id AND status = 'open'");
        $stmt->execute(['reason' => $text, 'u' => (int)$user->id, 'id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException($before['status'] === 'paid' ? 'Lançamento pago: desfaça o pagamento antes de cancelar.' : 'Este lançamento já está cancelado.');
        }
        $after = $this->entry($id);
        Audit::record('update', 'company_entries', $id, self::auditEntry($before), self::auditEntry($after) + ['cancel_reason' => $text]);
        return $after;
    }

    /**
     * Cria ou altera uma conta fixa / imposto. As contas em aberto do mês atual em diante, geradas por ela,
     * acompanham a mudança (nome, vencimento, forma de pagamento e, se o valor é fixo, o valor).
     *
     * @param array<string, mixed> $input name, category, amount?, variable_amount?, due_day, payment_method, starts_on, ends_on?, status?, notes?
     */
    public function saveBill(User $user, ?int $id, array $input): array
    {
        $data = self::validateBill($input);
        $before = $id === null ? null : $this->bill($id);
        $params = $data + ['u' => (int)$user->id];
        if ($before === null) {
            $this->pdo->prepare('INSERT INTO company_bills (name, category, amount_cents, variable_amount, due_day, payment_method, starts_on, ends_on, status, notes, created_by, updated_by)
                VALUES (:name, :category, :amount_cents, :variable_amount, :due_day, :payment_method, :starts_on, :ends_on, :status, :notes, :u, :u)')->execute($params);
            $id = (int)$this->pdo->lastInsertId();
        } else {
            $this->pdo->prepare('UPDATE company_bills SET name = :name, category = :category, amount_cents = :amount_cents, variable_amount = :variable_amount, due_day = :due_day,
                payment_method = :payment_method, starts_on = :starts_on, ends_on = :ends_on, status = :status, notes = :notes, updated_by = :u WHERE id = :id')->execute($params + ['id' => $id]);
            $this->syncBillEntries($this->bill($id), date('Y-m'));
        }
        $after = $this->bill($id);
        Audit::record($before === null ? 'create' : 'update', 'company_bills', $id, $before === null ? null : self::auditBill($before), self::auditBill($after));
        return $after;
    }

    // ---------------------------------------------------------------- geração do mês

    /**
     * Gera, sem duplicar, as contas do mês a partir das contas fixas ativas e as entradas dos honorários ativos,
     * e acompanha o valor dos honorários ainda em aberto. Só até o mês seguinte ao de hoje.
     */
    public function prepare(string $competence, ?string $today = null): void
    {
        $competence = self::competence($competence);
        $today = $today ?? date('Y-m-d');
        if ($competence > self::nextMonth(substr($today, 0, 7))) {
            return;
        }
        $insert = $this->pdo->prepare("INSERT IGNORE INTO company_entries (competence, direction, category, description, amount_cents, due_date, payment_method, bill_id, contract_id, source_key)
            VALUES (:competence, :direction, :category, :description, :amount, :due_date, :method, :bill, :contract, :source)");
        $bills = $this->pdo->prepare("SELECT * FROM company_bills WHERE status = 'active' AND starts_on <= :c AND (ends_on IS NULL OR ends_on >= :c)");
        $bills->execute(['c' => $competence]);
        foreach ($bills->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $bill = self::billRow($row);
            $insert->execute(['competence' => $competence, 'direction' => 'out', 'category' => $bill['category'], 'description' => $bill['name'],
                'amount' => $bill['variable_amount'] ? null : $bill['amount_cents'], 'due_date' => self::dueDate($competence, $bill['due_day']),
                'method' => $bill['payment_method'], 'bill' => $bill['id'], 'contract' => null, 'source' => self::billKey($bill['id'], $competence)]);
        }
        $contracts = $this->pdo->query("SELECT m.id, m.monthly_fee_cents, m.start_date, m.end_date, m.due_day, m.status, c.name FROM erp_management_contracts m
            JOIN condominiums c ON c.id = m.condominium_id")->fetchAll(PDO::FETCH_ASSOC);
        $sync = $this->pdo->prepare("UPDATE company_entries SET amount_cents = :amount, due_date = :due_date, description = :description
            WHERE source_key = :source AND status = 'open'");
        $drop = $this->pdo->prepare("UPDATE company_entries SET status = 'cancelled', cancel_reason = 'O contrato de honorários não está ativo neste mês.'
            WHERE source_key = :source AND status = 'open'");
        foreach ($contracts as $row) {
            $source = self::feeKey((int)$row['id'], $competence);
            $contract = ['start_date' => (string)$row['start_date'], 'end_date' => $row['end_date'] === null ? null : (string)$row['end_date']];
            if ($row['status'] !== 'active' || !ManagementFees::billable($contract, $competence)) {
                $drop->execute(['source' => $source]);
                continue;
            }
            $values = ['amount' => (int)$row['monthly_fee_cents'], 'due_date' => self::dueDate($competence, (int)$row['due_day']),
                'description' => self::feeDescription((string)$row['name'])];
            $insert->execute(['competence' => $competence, 'direction' => 'in', 'category' => 'honorarios', 'description' => $values['description'],
                'amount' => $values['amount'], 'due_date' => $values['due_date'], 'method' => 'boleto', 'bill' => null, 'contract' => (int)$row['id'], 'source' => $source]);
            $sync->execute($values + ['source' => $source]);
        }
    }

    /** As contas em aberto geradas pela conta fixa, do mês $from em diante, acompanham a conta (pausada = canceladas). */
    private function syncBillEntries(array $bill, string $from): void
    {
        $stmt = $this->pdo->prepare("SELECT id, competence, adjusted FROM company_entries WHERE bill_id = :b AND status = 'open' AND competence >= :from");
        $stmt->execute(['b' => $bill['id'], 'from' => $from]);
        $update = $this->pdo->prepare("UPDATE company_entries SET description = :description, category = :category, due_date = :due_date, payment_method = :method,
            amount_cents = COALESCE(:amount, amount_cents) WHERE id = :id AND status = 'open'");
        $cancel = $this->pdo->prepare("UPDATE company_entries SET status = 'cancelled', cancel_reason = 'A conta fixa foi pausada ou encerrada.' WHERE id = :id AND status = 'open'");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $competence = (string)$row['competence'];
            if ($bill['status'] !== 'active' || $bill['starts_on'] > $competence || ($bill['ends_on'] !== null && $bill['ends_on'] < $competence)) {
                $cancel->execute(['id' => (int)$row['id']]);
                continue;
            }
            if ((int)$row['adjusted'] === 1) {
                continue; // mudado só naquele mês (ADR 0709)
            }
            $update->execute(['description' => $bill['name'], 'category' => $bill['category'], 'due_date' => self::dueDate($competence, $bill['due_day']),
                'method' => $bill['payment_method'], 'amount' => $bill['variable_amount'] ? null : $bill['amount_cents'], 'id' => (int)$row['id']]);
        }
    }

    /** @return list<array<string, mixed>> */
    private function rows(string $competence): array
    {
        $stmt = $this->pdo->prepare('SELECT e.*, b.name AS bill_name, c.name AS condominium_name FROM company_entries e
            LEFT JOIN company_bills b ON b.id = e.bill_id
            LEFT JOIN erp_management_contracts m ON m.id = e.contract_id
            LEFT JOIN condominiums c ON c.id = m.condominium_id
            WHERE e.competence = :c ORDER BY e.direction, e.due_date, e.description, e.id');
        $stmt->execute(['c' => $competence]);
        return array_map([self::class, 'entryRow'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    // ---------------------------------------------------------------- regras puras

    /**
     * Totais do mês a partir das linhas (regra pura). Cancelado não conta; sem valor conta só como "a confirmar".
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, mixed>
     */
    public static function summarize(string $competence, array $rows, string $today): array
    {
        $totals = ['in_expected_cents' => 0, 'in_paid_cents' => 0, 'out_expected_cents' => 0, 'out_paid_cents' => 0];
        $byCategory = [];
        foreach (array_keys(self::CATEGORIES) as $key) {
            $byCategory[$key] = ['expected_cents' => 0, 'paid_cents' => 0, 'count' => 0];
        }
        $attention = ['overdue' => [], 'no_amount' => [], 'due_soon' => []];
        $fees = ['total' => 0, 'paid' => 0, 'open_cents' => 0];
        $soon = (new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d');
        foreach ($rows as $row) {
            if ($row['status'] === 'cancelled') {
                continue;
            }
            $amount = (int)($row['amount_cents'] ?? 0);
            $side = $row['direction'] === 'in' ? 'in' : 'out';
            $paid = $row['status'] === 'paid';
            $totals[$side . '_expected_cents'] += $amount;
            $byCategory[$row['category']]['expected_cents'] += $amount;
            $byCategory[$row['category']]['count']++;
            if ($paid) {
                $totals[$side . '_paid_cents'] += $amount;
                $byCategory[$row['category']]['paid_cents'] += $amount;
            }
            if ($row['category'] === 'honorarios') {
                $fees['total']++;
                $fees['paid'] += $paid ? 1 : 0;
                $fees['open_cents'] += $paid ? 0 : $amount;
            }
            if ($paid) {
                continue;
            }
            if ($row['amount_cents'] === null) {
                $attention['no_amount'][] = $row;
            }
            if ($row['due_date'] < $today) {
                $attention['overdue'][] = $row;
            } elseif ($row['due_date'] <= $soon) {
                $attention['due_soon'][] = $row;
            }
        }
        $result = $totals['in_paid_cents'] - $totals['out_paid_cents'];
        return ['competence' => $competence, 'today' => $today] + $totals + [
            'result_cents' => $result,
            'expected_result_cents' => $totals['in_expected_cents'] - $totals['out_expected_cents'],
            'in_open_cents' => $totals['in_expected_cents'] - $totals['in_paid_cents'],
            'out_open_cents' => $totals['out_expected_cents'] - $totals['out_paid_cents'],
            'margin_percent' => $totals['in_paid_cents'] > 0 ? round($result * 100 / $totals['in_paid_cents'], 1) : null,
            'by_category' => array_filter($byCategory, static fn (array $c): bool => $c['count'] > 0),
            'attention' => $attention, 'fees' => $fees,
        ];
    }

    /**
     * @param array<string, array{in_paid_cents:int,out_paid_cents:int}> $months
     * @return list<array{competence:string,in_paid_cents:int,out_paid_cents:int,result_cents:int}>
     */
    public static function history(array $months): array
    {
        $out = [];
        foreach ($months as $competence => $m) {
            $out[] = ['competence' => (string)$competence, 'in_paid_cents' => $m['in_paid_cents'], 'out_paid_cents' => $m['out_paid_cents'],
                'result_cents' => $m['in_paid_cents'] - $m['out_paid_cents']];
        }
        return $out;
    }

    /**
     * Entrada de um lançamento validada (regra pura). Na criação, honorários não entram à mão.
     *
     * @return array{direction:string,category:string,description:string,amount_cents:?int,due_date:string,payment_method:?string,notes:?string,paid_on:?string}
     */
    public static function validateEntry(array $input, bool $creating): array
    {
        $errors = [];
        $direction = (string)($input['direction'] ?? '');
        if (!isset(self::DIRECTIONS[$direction])) {
            $errors['direction'] = 'Escolha entrada ou saída.';
        }
        $category = (string)($input['category'] ?? '');
        $allowed = $creating ? (self::MANUAL_CATEGORIES[$direction] ?? []) : array_keys(self::CATEGORIES);
        if (!in_array($category, $allowed, true)) {
            $errors['category'] = 'Categoria inválida para ' . ($direction === 'in' ? 'uma entrada.' : 'uma saída.');
        }
        $description = self::text($input['description'] ?? '');
        if (mb_strlen($description) < 3 || mb_strlen($description) > 160) {
            $errors['description'] = 'Descrição de 3 a 160 caracteres.';
        }
        $raw = $input['amount'] ?? $input['amount_cents'] ?? null;
        $amount = $raw === null || $raw === '' ? null : Invoices::cents(is_int($raw) ? $raw : (string)$raw);
        if ($raw !== null && $raw !== '' && $amount === null) {
            $errors['amount'] = 'Valor inválido (maior que zero).';
        } elseif ($amount === null && $creating) {
            $errors['amount'] = 'Informe o valor.';
        }
        $due = self::date($input['due_date'] ?? null);
        if ($due === null) {
            $errors['due_date'] = 'Informe o vencimento (AAAA-MM-DD).';
        } elseif ($due < '2000-01-01') {
            $errors['due_date'] = 'Vencimento inválido.';
        }
        $method = $input['payment_method'] ?? null;
        $method = $method === '' ? null : $method;
        if ($method !== null && !isset(self::PAYMENT_METHODS[$method])) {
            $errors['payment_method'] = 'Forma de pagamento inválida.';
        }
        $notes = self::text($input['notes'] ?? '');
        if (mb_strlen($notes) > 500) {
            $errors['notes'] = 'Observações com no máximo 500 caracteres.';
        }
        $paidOn = null;
        if ($creating && !empty($input['paid'])) {
            $paidOn = self::date($input['paid_on'] ?? null) ?? $due;
            if ($paidOn !== null && $paidOn > date('Y-m-d', strtotime('+1 day'))) {
                $errors['paid_on'] = 'A data do pagamento não pode ser no futuro.';
            }
        }
        if ($errors !== []) {
            throw new RegistryValidationException($errors);
        }
        return ['direction' => $direction, 'category' => $category, 'description' => $description, 'amount_cents' => $amount, 'due_date' => (string)$due,
            'payment_method' => $method === null ? null : (string)$method, 'notes' => $notes === '' ? null : $notes, 'paid_on' => $paidOn];
    }

    /**
     * Entrada de uma conta fixa validada (regra pura).
     *
     * @return array{name:string,category:string,amount_cents:?int,variable_amount:int,due_day:int,payment_method:string,starts_on:string,ends_on:?string,status:string,notes:?string}
     */
    public static function validateBill(array $input): array
    {
        $errors = [];
        $name = self::text($input['name'] ?? '');
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $errors['name'] = 'Nome de 3 a 120 caracteres.';
        }
        $category = (string)($input['category'] ?? '');
        if (!in_array($category, self::BILL_CATEGORIES, true)) {
            $errors['category'] = 'Escolha a categoria.';
        }
        $variable = filter_var($input['variable_amount'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $raw = $input['amount'] ?? $input['amount_cents'] ?? null;
        $amount = $raw === null || $raw === '' ? null : Invoices::cents(is_int($raw) ? $raw : (string)$raw);
        if ($raw !== null && $raw !== '' && $amount === null) {
            $errors['amount'] = 'Valor inválido (maior que zero).';
        } elseif ($amount === null && $variable === 0) {
            $errors['amount'] = 'Informe o valor de todo mês ou marque que o valor varia.';
        }
        $due = filter_var($input['due_day'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 31]]);
        if ($due === false) {
            $errors['due_day'] = 'Dia de vencimento de 1 a 31.';
        }
        $method = (string)($input['payment_method'] ?? 'boleto');
        if (!isset(self::PAYMENT_METHODS[$method])) {
            $errors['payment_method'] = 'Forma de pagamento inválida.';
        }
        $starts = $input['starts_on'] ?? null;
        $starts = is_string($starts) && self::isCompetence($starts) ? $starts : null;
        if ($starts === null) {
            $errors['starts_on'] = 'Informe o primeiro mês (AAAA-MM).';
        }
        $endsRaw = $input['ends_on'] ?? null;
        $ends = is_string($endsRaw) && self::isCompetence($endsRaw) ? $endsRaw : null;
        if ($endsRaw !== null && $endsRaw !== '' && $ends === null) {
            $errors['ends_on'] = 'Último mês inválido (AAAA-MM).';
        } elseif ($ends !== null && $starts !== null && $ends < $starts) {
            $errors['ends_on'] = 'O último mês não pode ser antes do primeiro.';
        }
        $status = (string)($input['status'] ?? 'active');
        if (!isset(self::BILL_STATUSES[$status])) {
            $errors['status'] = 'Situação inválida.';
        }
        $notes = self::text($input['notes'] ?? '');
        if (mb_strlen($notes) > 500) {
            $errors['notes'] = 'Observações com no máximo 500 caracteres.';
        }
        if ($errors !== []) {
            throw new RegistryValidationException($errors);
        }
        return ['name' => $name, 'category' => $category, 'amount_cents' => $amount, 'variable_amount' => $variable, 'due_day' => (int)$due,
            'payment_method' => $method, 'starts_on' => (string)$starts, 'ends_on' => $ends, 'status' => $status, 'notes' => $notes === '' ? null : $notes];
    }

    /** Vencimento no mês: o dia pedido, ou o último dia do mês quando ele é mais curto (regra pura). */
    public static function dueDate(string $competence, int $day): string
    {
        $last = (int)(new DateTimeImmutable($competence . '-01'))->format('t');
        return $competence . '-' . str_pad((string)min(max(1, $day), $last), 2, '0', STR_PAD_LEFT);
    }

    /** Competência AAAA-MM válida (regra pura). */
    public static function competence(mixed $value): string
    {
        if (!is_string($value) || !self::isCompetence($value)) {
            throw new RegistryValidationException(['competence' => 'Competência inválida (AAAA-MM).']);
        }
        return $value;
    }

    /** @return list<string> os $count meses que terminam em $competence, do mais antigo ao mais novo */
    public static function previousMonths(string $competence, int $count): array
    {
        $base = new DateTimeImmutable($competence . '-01');
        $out = [];
        for ($i = $count - 1; $i >= 0; $i--) {
            $out[] = $base->modify("-{$i} month")->format('Y-m');
        }
        return $out;
    }

    public static function nextMonth(string $competence): string
    {
        return (new DateTimeImmutable($competence . '-01'))->modify('+1 month')->format('Y-m');
    }

    public static function billKey(int $billId, string $competence): string
    {
        return 'bill:' . $billId . ':' . $competence;
    }

    public static function feeKey(int $contractId, string $competence): string
    {
        return 'fee:' . $contractId . ':' . $competence;
    }

    public static function feeDescription(string $condominium): string
    {
        return mb_substr('Honorários · ' . $condominium, 0, 160);
    }

    private static function isCompetence(string $value): bool
    {
        return (bool)preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value) && (int)substr($value, 0, 4) >= 2000;
    }

    private static function entryRow(array $row): array
    {
        return ['id' => (int)$row['id'], 'competence' => (string)$row['competence'], 'direction' => (string)$row['direction'], 'category' => (string)$row['category'],
            'description' => (string)$row['description'], 'amount_cents' => $row['amount_cents'] === null ? null : (int)$row['amount_cents'],
            'due_date' => (string)$row['due_date'], 'status' => (string)$row['status'], 'paid_on' => $row['paid_on'] === null ? null : (string)$row['paid_on'],
            'payment_method' => $row['payment_method'] === null ? null : (string)$row['payment_method'],
            'bill_id' => $row['bill_id'] === null ? null : (int)$row['bill_id'], 'contract_id' => $row['contract_id'] === null ? null : (int)$row['contract_id'],
            'origin' => $row['contract_id'] !== null ? 'fee' : ($row['bill_id'] !== null ? 'bill' : 'manual'),
            'adjusted' => !empty($row['adjusted']),
            'condominium_name' => isset($row['condominium_name']) ? (string)$row['condominium_name'] : null,
            'notes' => $row['notes'] === null ? null : (string)$row['notes'], 'cancel_reason' => $row['cancel_reason'] === null ? null : (string)$row['cancel_reason'],
            'updated_at' => (string)$row['updated_at']];
    }

    private static function billRow(array $row): array
    {
        return ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'category' => (string)$row['category'],
            'amount_cents' => $row['amount_cents'] === null ? null : (int)$row['amount_cents'], 'variable_amount' => (bool)$row['variable_amount'],
            'due_day' => (int)$row['due_day'], 'payment_method' => (string)$row['payment_method'], 'starts_on' => (string)$row['starts_on'],
            'ends_on' => $row['ends_on'] === null ? null : (string)$row['ends_on'], 'status' => (string)$row['status'],
            'notes' => $row['notes'] === null ? null : (string)$row['notes'], 'updated_at' => (string)$row['updated_at']];
    }

    private static function auditEntry(array $entry): array
    {
        return array_intersect_key($entry, array_flip(['competence', 'direction', 'category', 'amount_cents', 'due_date', 'status', 'paid_on', 'payment_method']));
    }

    private static function auditBill(array $bill): array
    {
        return array_intersect_key($bill, array_flip(['name', 'category', 'amount_cents', 'variable_amount', 'due_day', 'payment_method', 'starts_on', 'ends_on', 'status']));
    }

    private static function date(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim((string)preg_replace('/[\p{C}]+/u', ' ', $value)) : '';
    }
}

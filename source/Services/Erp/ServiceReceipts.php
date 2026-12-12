<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use DomainException;
use InvalidArgumentException;
use PDO;
use PDOException;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\CondominiumScope;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Support\Audit;
use Source\Support\Erp\BrDocument;

/**
 * Recibo de prestação de serviço (ADR 0827, pedido do Djalma em 11/12/2026): o prestador que atende o condomínio e não
 * emite nota fiscal assina um recibo gerado pelo ERP a partir da despesa.
 *
 * - Sai de uma despesa válida (erp_entries, natureza despesa, não cancelada) do condomínio no escopo. O valor é o da
 *   despesa, sem digitar: o recibo nunca diverge do que foi lançado.
 * - O nome e o CPF/CNPJ do prestador vêm do fornecedor da despesa, quando há, e podem ser trocados (o prestador nem
 *   sempre está cadastrado). CPF ou CNPJ precisa ser válido.
 * - Um recibo válido por despesa (coluna gerada active_entry_id com chave única). Cancelar exige motivo e libera a
 *   despesa para outro recibo. Emitido não muda: o conteúdo fica gravado, com o condomínio da data da emissão.
 * - Código de verificação no mesmo formato dos documentos da unidade (UnitDocuments::newCode), conferido na página
 *   pública de verificação, que mostra só o tipo, a data e o condomínio (DocumentVerification).
 * - O recibo é a folha para o prestador assinar. A cópia assinada entra no lançamento como anexo "Recibo"
 *   (EntryAttachments), que é o que vai para o livro caixa e a prestação de contas.
 * - Escopo por condomínio (ADR-002): fora do escopo = RegistryNotFound (404). Emitir, cancelar e baixar o PDF ficam
 *   na auditoria.
 */
final class ServiceReceipts
{
    public const PAYMENT_METHODS = [
        'pix' => 'Pix',
        'transferencia' => 'Transferência bancária',
        'dinheiro' => 'Dinheiro',
        'cheque' => 'Cheque',
        'boleto' => 'Boleto',
        'outro' => 'Outro',
    ];
    public const KIND_LABEL = 'Recibo de prestação de serviço';

    private PDO $pdo;
    private CondominiumScope $scope;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
    }

    /**
     * Valor por extenso em reais (regra pura): 125000 → "mil duzentos e cinquenta reais"; 101 → "um real e um centavo".
     */
    public static function amountInWords(int $cents): string
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('Valor negativo.');
        }
        $reais = intdiv($cents, 100);
        $centavos = $cents % 100;
        $parts = [];
        if ($reais > 0) {
            $words = self::integerInWords($reais);
            // "um milhão de reais", "dois milhões de reais": milhão/bilhão redondo pede "de".
            $de = $reais >= 1_000_000 && $reais % 1_000_000 === 0 ? ' de' : '';
            $parts[] = $words . $de . ($reais === 1 ? ' real' : ' reais');
        }
        if ($centavos > 0) {
            $parts[] = self::integerInWords($centavos) . ($centavos === 1 ? ' centavo' : ' centavos');
        }
        return $parts === [] ? 'zero real' : implode(' e ', $parts);
    }

    /** Número inteiro por extenso (regra pura), até 999.999.999.999. */
    public static function integerInWords(int $number): string
    {
        if ($number === 0) {
            return 'zero';
        }
        if ($number < 0 || $number > 999_999_999_999) {
            throw new InvalidArgumentException('Número fora da faixa.');
        }
        $scales = [[1_000_000_000, 'bilhão', 'bilhões'], [1_000_000, 'milhão', 'milhões'], [1000, 'mil', 'mil']];
        $groups = [];
        $rest = $number;
        foreach ($scales as [$size, $one, $many]) {
            $value = intdiv($rest, $size);
            $rest %= $size;
            if ($value === 0) {
                continue;
            }
            if ($size === 1000) {
                $groups[] = ['text' => $value === 1 ? 'mil' : self::hundreds($value) . ' mil', 'coef' => $value];
            } else {
                $groups[] = ['text' => self::hundreds($value) . ' ' . ($value === 1 ? $one : $many), 'coef' => $value];
            }
        }
        if ($rest > 0) {
            $groups[] = ['text' => self::hundreds($rest), 'coef' => $rest];
        }
        // Liga com "e" o último grupo quando o número dele é menor que 100 ou centena redonda ("mil e cem", "mil e vinte",
        // "um milhão e duzentos mil"); senão vai só o espaço ("mil duzentos e cinquenta", "um milhão duzentos e cinquenta mil").
        $out = '';
        foreach ($groups as $i => $group) {
            if ($i === 0) {
                $out = $group['text'];
                continue;
            }
            $last = $i === count($groups) - 1;
            $coef = $group['coef'];
            $joinE = $last && ($coef < 100 || $coef % 100 === 0);
            $out .= ($joinE ? ' e ' : ' ') . $group['text'];
        }
        return $out;
    }

    /** 1 a 999 por extenso (regra pura). */
    private static function hundreds(int $n): string
    {
        $units = ['', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez', 'onze', 'doze', 'treze',
            'quatorze', 'quinze', 'dezesseis', 'dezessete', 'dezoito', 'dezenove'];
        $tens = ['', '', 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'];
        $hundreds = ['', 'cento', 'duzentos', 'trezentos', 'quatrocentos', 'quinhentos', 'seiscentos', 'setecentos', 'oitocentos', 'novecentos'];
        if ($n === 100) {
            return 'cem';
        }
        $words = [];
        if ($n >= 100) {
            $words[] = $hundreds[intdiv($n, 100)];
            $n %= 100;
        }
        if ($n >= 20) {
            $words[] = $tens[intdiv($n, 10)];
            $n %= 10;
        }
        if ($n > 0) {
            $words[] = $units[$n];
        }
        return implode(' e ', $words);
    }

    /**
     * Dados para o formulário da despesa: a despesa, o recibo válido (se houver), os cancelados e as sugestões de
     * preenchimento. null = lançamento que não é despesa (receita não tem recibo de prestador).
     */
    public function forEntry(User $user, int $entryId): ?array
    {
        $entry = $this->entry($user, $entryId);
        if ($entry['nature'] !== 'despesa') {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT * FROM erp_service_receipts WHERE entry_id = :e ORDER BY id DESC');
        $stmt->execute(['e' => $entryId]);
        $rows = array_map([self::class, 'present'], $stmt->fetchAll(PDO::FETCH_ASSOC));
        $active = null;
        $cancelled = [];
        foreach ($rows as $row) {
            if ($row['status'] === 'issued' && $active === null) {
                $active = $row;
            } else {
                $cancelled[] = $row;
            }
        }
        return [
            'entry_id' => $entryId,
            'active' => $active,
            'cancelled' => $cancelled,
            'can_issue' => $active === null && $entry['status'] === 'active',
            'suggest' => [
                'provider_name' => (string)($entry['supplier_name'] ?? ''),
                'provider_document' => BrDocument::format((string)($entry['supplier_document'] ?? '')),
                'service_description' => (string)$entry['description'],
                'paid_on' => (string)($entry['paid_on'] ?? date('Y-m-d')),
                'place' => (string)($entry['condominium_city'] ?? ''),
                'amount_cents' => (int)$entry['amount_cents'],
            ],
        ];
    }

    /**
     * Emite o recibo da despesa.
     *
     * @param array{provider_name?:mixed, provider_document?:mixed, service_description?:mixed, paid_on?:mixed, payment_method?:mixed, place?:mixed} $input
     */
    public function issue(User $user, int $entryId, array $input): array
    {
        $entry = $this->entry($user, $entryId);
        if ($entry['nature'] !== 'despesa') {
            throw new DomainException('O recibo de prestação de serviço sai só de despesa.');
        }
        if ($entry['status'] !== 'active') {
            throw new DomainException('Esta despesa está cancelada. Não é possível emitir o recibo.');
        }
        $clean = self::validate($input);
        $condominium = $this->condominium((int)$entry['condominium_id']);

        $this->pdo->beginTransaction();
        try {
            // Trava a despesa: dois cliques ao mesmo tempo não geram dois recibos (a chave única também segura).
            $lock = $this->pdo->prepare('SELECT id FROM erp_entries WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $entryId]);
            $exists = $this->pdo->prepare("SELECT id FROM erp_service_receipts WHERE entry_id = :e AND status = 'issued' LIMIT 1");
            $exists->execute(['e' => $entryId]);
            if ($exists->fetchColumn()) {
                throw new DomainException('Esta despesa já tem um recibo válido. Cancele o recibo antes de emitir outro.');
            }
            $id = $this->insert($user, $entry, $condominium, $clean);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($error instanceof PDOException && str_contains($error->getMessage(), 'uq_erp_service_receipts_active_entry')) {
                throw new DomainException('Esta despesa já tem um recibo válido. Cancele o recibo antes de emitir outro.');
            }
            throw $error;
        }
        Audit::record('create', 'erp_service_receipts', $id, null, [
            'entry_id' => $entryId, 'provider_name' => $clean['provider_name'], 'provider_document' => $clean['provider_document'],
            'amount_cents' => (int)$entry['amount_cents'], 'paid_on' => $clean['paid_on'], 'payment_method' => $clean['payment_method'],
        ]);
        return $this->find($user, $id);
    }

    /** Cancela o recibo (motivo obrigatório). A despesa fica livre para outro recibo. */
    public function cancel(User $user, int $receiptId, mixed $reason): array
    {
        $receipt = $this->find($user, $receiptId);
        $reason = is_string($reason) ? trim((string)preg_replace('/\s+/u', ' ', $reason)) : '';
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new InvalidArgumentException('Informe o motivo do cancelamento (5 a 255 caracteres).');
        }
        if ($receipt['status'] !== 'issued') {
            throw new DomainException('Este recibo já está cancelado.');
        }
        $stmt = $this->pdo->prepare("UPDATE erp_service_receipts SET status = 'cancelled', cancelled_by = :u, cancelled_at = NOW(), cancel_reason = :r
            WHERE id = :id AND status = 'issued'");
        $stmt->execute(['u' => (int)$user->id, 'r' => $reason, 'id' => $receiptId]);
        if ($stmt->rowCount() !== 1) {
            throw new DomainException('Este recibo já está cancelado.');
        }
        Audit::record('update', 'erp_service_receipts', $receiptId, ['status' => 'issued'], ['status' => 'cancelled', 'cancel_reason' => $reason]);
        return $this->find($user, $receiptId);
    }

    /** Um recibo no escopo do usuário. */
    public function find(User $user, int $receiptId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM erp_service_receipts WHERE id = :id');
        $stmt->execute(['id' => $receiptId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row) || !$this->scope->canAccess($user, (int)$row['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return self::present($row);
    }

    /**
     * PDF em papel timbrado para imprimir e o prestador assinar. Recibo cancelado sai com a marca CANCELADO no título.
     *
     * @return array{content:string, filename:string}
     */
    public function pdf(User $user, int $receiptId): array
    {
        $receipt = $this->find($user, $receiptId);
        $content = LetterheadDocument::pdf(self::sheet($receipt, DocumentVerification::configuredBase()));
        Audit::record('read', 'erp_service_receipts', $receiptId, null, ['format' => 'pdf']);
        return ['content' => $content, 'filename' => ListDocument::filename('recibo-prestacao-servico-' . $receiptId, 'pdf', (string)$receipt['paid_on'])];
    }

    /**
     * Folha do recibo (regra pura) para LetterheadDocument: texto do recibo, linha de assinatura do prestador e o rodapé
     * com o código de verificação.
     *
     * @return array{condominium:string, title:string, date:string, body_html:string, signatures:list<string>, footnote:string}
     */
    public static function sheet(array $receipt, ?string $base): array
    {
        $e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $amount = 'R$ ' . number_format((int)$receipt['amount_cents'] / 100, 2, ',', '.');
        $paid = \DateTimeImmutable::createFromFormat('!Y-m-d', (string)$receipt['paid_on']) ?: new \DateTimeImmutable('today');
        $payer = '<strong>' . $e((string)$receipt['payer_name']) . '</strong>'
            . ((string)$receipt['payer_document'] !== '' ? ', inscrito no CNPJ ' . $e(BrDocument::format((string)$receipt['payer_document'])) . ',' : '');
        $providerDoc = BrDocument::format((string)$receipt['provider_document']);
        $docLabel = strlen((string)$receipt['provider_document']) === 11 ? 'CPF' : 'CNPJ';
        $body = '<p style="text-align:right;font-size:13px"><strong>' . $e($amount) . '</strong></p>'
            . '<p>Eu, <strong>' . $e((string)$receipt['provider_name']) . '</strong>, ' . $docLabel . ' ' . $e($providerDoc) . ', recebi do ' . $payer
            . ' a importância de <strong>' . $e($amount) . '</strong> (' . $e(self::amountInWords((int)$receipt['amount_cents'])) . '), referente a: '
            . $e((string)$receipt['service_description']) . '.</p>'
            . '<p>Pagamento feito em ' . $e($paid->format('d/m/Y')) . ', por ' . $e(mb_strtolower(self::PAYMENT_METHODS[$receipt['payment_method']] ?? 'outro meio')) . '.</p>'
            . '<p>Para clareza, firmo o presente recibo, dando plena quitação do valor acima.</p>'
            . '<p>' . $e((string)$receipt['place']) . ', ' . $e(self::longDate($paid)) . '.</p>';
        $footer = DocumentVerification::footer((string)$receipt['verification_code'], $base);
        $code = DocumentVerification::formatCode((string)$receipt['verification_code']) ?? '';
        $footnote = 'Recibo nº ' . (int)$receipt['id'] . ' · código de verificação ' . $code
            . ($footer !== null ? ' · confira em ' . $footer['address'] : '');
        $title = 'RECIBO DE PRESTAÇÃO DE SERVIÇO' . ($receipt['status'] === 'cancelled' ? ' (CANCELADO)' : '');
        return [
            'condominium' => (string)$receipt['payer_name'],
            'title' => $title,
            'date' => $paid->format('d/m/Y'),
            'body_html' => $body,
            'signatures' => [(string)$receipt['provider_name'] . ' · ' . $docLabel . ' ' . $providerDoc],
            'footnote' => $footnote,
        ];
    }

    /** "11 de dezembro de 2026" (regra pura). */
    public static function longDate(\DateTimeImmutable $date): string
    {
        $months = [1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        return (int)$date->format('j') . ' de ' . $months[(int)$date->format('n')] . ' de ' . $date->format('Y');
    }

    /**
     * Campos do formulário, validados (regra pura).
     *
     * @return array{provider_name:string, provider_document:string, service_description:string, paid_on:string, payment_method:string, place:string}
     */
    public static function validate(array $input, ?string $today = null): array
    {
        $text = static fn (mixed $v): string => is_string($v) ? trim((string)preg_replace('/\s+/u', ' ', $v)) : '';
        $name = $text($input['provider_name'] ?? null);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 160) {
            throw new InvalidArgumentException('Informe o nome de quem prestou o serviço (3 a 160 caracteres).');
        }
        $document = BrDocument::digits($text($input['provider_document'] ?? null));
        if (!(strlen($document) === 11 && BrDocument::isCpf($document)) && !(strlen($document) === 14 && BrDocument::isCnpj($document))) {
            throw new InvalidArgumentException('Informe um CPF ou CNPJ válido de quem prestou o serviço.');
        }
        $service = $text($input['service_description'] ?? null);
        if (mb_strlen($service) < 3 || mb_strlen($service) > 500) {
            throw new InvalidArgumentException('Descreva o serviço prestado (3 a 500 caracteres).');
        }
        $today ??= date('Y-m-d');
        $paid = $text($input['paid_on'] ?? null);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $paid);
        if ($date === false || $date->format('Y-m-d') !== $paid || $paid > $today) {
            throw new InvalidArgumentException('Informe a data do pagamento (até hoje).');
        }
        $method = $text($input['payment_method'] ?? null);
        if (!isset(self::PAYMENT_METHODS[$method])) {
            throw new InvalidArgumentException('Escolha a forma de pagamento.');
        }
        $place = $text($input['place'] ?? null);
        if (mb_strlen($place) < 2 || mb_strlen($place) > 100) {
            throw new InvalidArgumentException('Informe a cidade do recibo.');
        }
        return ['provider_name' => $name, 'provider_document' => $document, 'service_description' => $service, 'paid_on' => $paid,
            'payment_method' => $method, 'place' => $place];
    }

    private function insert(User $user, array $entry, array $condominium, array $clean): int
    {
        $insert = $this->pdo->prepare('INSERT INTO erp_service_receipts (condominium_id, entry_id, supplier_id, provider_name, provider_document,
                service_description, amount_cents, paid_on, payment_method, place, payer_name, payer_document, verification_code, issued_by)
            VALUES (:c, :e, :s, :n, :d, :sv, :a, :p, :m, :pl, :pn, :pd, :code, :u)');
        $params = [
            'c' => (int)$entry['condominium_id'], 'e' => (int)$entry['id'], 's' => $entry['supplier_id'] !== null ? (int)$entry['supplier_id'] : null,
            'n' => $clean['provider_name'], 'd' => $clean['provider_document'], 'sv' => $clean['service_description'],
            'a' => (int)$entry['amount_cents'], 'p' => $clean['paid_on'], 'm' => $clean['payment_method'], 'pl' => $clean['place'],
            'pn' => $condominium['name'], 'pd' => $condominium['document'], 'u' => (int)$user->id,
        ];
        // Código único também entre os documentos da unidade (a página de verificação consulta as duas tabelas).
        for ($try = 0; $try < 5; $try++) {
            $code = UnitDocuments::newCode();
            $taken = $this->pdo->prepare('SELECT 1 FROM erp_unit_documents WHERE verification_code = :c');
            $taken->execute(['c' => $code]);
            if ($taken->fetchColumn()) {
                continue;
            }
            try {
                $insert->execute($params + ['code' => $code]);
                return (int)$this->pdo->lastInsertId();
            } catch (PDOException $error) {
                if (!str_contains($error->getMessage(), 'uq_erp_service_receipts_code')) {
                    throw $error;
                }
            }
        }
        throw new \RuntimeException('Não foi possível gerar o código de verificação.');
    }

    /** Despesa no escopo do usuário, com o fornecedor e a cidade do condomínio. */
    private function entry(User $user, int $entryId): array
    {
        $stmt = $this->pdo->prepare('SELECT e.id, e.condominium_id, e.nature, e.status, e.description, e.amount_cents, e.paid_on, e.supplier_id,
                s.legal_name AS supplier_name, s.document AS supplier_document, c.city AS condominium_city
            FROM erp_entries e JOIN condominiums c ON c.id = e.condominium_id LEFT JOIN erp_suppliers s ON s.id = e.supplier_id AND s.deleted_at IS NULL
            WHERE e.id = :id AND e.deleted_at IS NULL');
        $stmt->execute(['id' => $entryId]);
        $entry = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($entry) || !$this->scope->canAccess($user, (int)$entry['condominium_id'])) {
            throw new RegistryNotFound();
        }
        return $entry;
    }

    /** @return array{name:string, document:?string} */
    private function condominium(int $id): array
    {
        $stmt = $this->pdo->prepare('SELECT name, legal_name, document FROM condominiums WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['name' => '', 'legal_name' => null, 'document' => null];
        $name = trim((string)($row['legal_name'] ?? '')) !== '' ? (string)$row['legal_name'] : (string)$row['name'];
        $document = BrDocument::digits((string)($row['document'] ?? ''));
        return ['name' => $name, 'document' => $document !== '' ? $document : null];
    }

    private static function present(array $row): array
    {
        return [
            'id' => (int)$row['id'], 'condominium_id' => (int)$row['condominium_id'], 'entry_id' => (int)$row['entry_id'],
            'supplier_id' => $row['supplier_id'] !== null ? (int)$row['supplier_id'] : null,
            'provider_name' => (string)$row['provider_name'], 'provider_document' => (string)$row['provider_document'],
            'service_description' => (string)$row['service_description'], 'amount_cents' => (int)$row['amount_cents'],
            'paid_on' => (string)$row['paid_on'], 'payment_method' => (string)$row['payment_method'],
            'payment_method_label' => self::PAYMENT_METHODS[$row['payment_method']] ?? (string)$row['payment_method'],
            'place' => (string)$row['place'], 'payer_name' => (string)$row['payer_name'], 'payer_document' => (string)($row['payer_document'] ?? ''),
            'verification_code' => (string)$row['verification_code'], 'status' => (string)$row['status'],
            'issued_by' => $row['issued_by'] !== null ? (int)$row['issued_by'] : null, 'issued_at' => (string)$row['created_at'],
            'cancelled_at' => $row['cancelled_at'] !== null ? (string)$row['cancelled_at'] : null,
            'cancel_reason' => $row['cancel_reason'] !== null ? (string)$row['cancel_reason'] : null,
        ];
    }
}

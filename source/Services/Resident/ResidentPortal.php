<?php

declare(strict_types=1);

namespace Source\Services\Resident;

use DomainException;
use InvalidArgumentException;
use PDO;
use Source\Core\Connect;
use Source\Models\User;
use Source\Services\Erp\Banking\BankCharges;
use Source\Services\Erp\Registry\RegistryNotFound;
use Source\Services\Erp\Registry\RegistryService;
use Source\Services\Erp\UnitStatement;
use Source\Services\Erp\VirtualDisk;
use Source\Support\Audit;

/**
 * Dados do aplicativo do morador (ADR 0302). Cada leitura fica presa ao condomínio e à unidade do
 * vínculo (ResidentLinks) e exige a função ligada na matriz do portal. Nada aqui usa o escopo da equipe:
 * o morador nunca escolhe condomínio nem unidade, só o vínculo, que o servidor confere.
 *
 * Cadastros (reserva, lista de espera, ocorrência, visita) passam pelo motor do ERP
 * (RegistryService::createForResident), com as mesmas regras e a mesma auditoria. Cancelar a própria
 * reserva ou visita é um UPDATE condicionado à unidade e à situação, também auditado.
 *
 * @phpstan-type Link array{resident_id:int, name:string, relationship:string, condominium_id:int, unit_id:int, unit_label:string, features:list<string>}
 */
final class ResidentPortal
{
    public const STATEMENT_MONTHS_BACK = 12;
    public const STATEMENT_MONTHS_AHEAD = 3;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
    }

    /** A função está ligada para o vínculo? Senão, ResidentFeatureDisabled. */
    public static function assertFeature(array $link, string $feature): void
    {
        if (!in_array($feature, $link['features'] ?? [], true)) {
            throw new ResidentFeatureDisabled($feature);
        }
    }

    /** Período do extrato: do 1º dia de 12 meses atrás ao último dia de daqui a 3 meses (regra pura). */
    /**
     * Contas que o vínculo enxerga (ADR 0683): o inquilino só vê o que ele paga, isto é, a conta com ele como pagador
     * gravado ou, sem pagador gravado, a da unidade cujo "Responsável pela cobrança" é o inquilino. Proprietário e
     * responsável financeiro veem todas as contas da unidade. Devolve o trecho SQL (com AND na frente) e os parâmetros.
     *
     * @return array{0:string, 1:array<string, int>}
     */
    public static function payerFilter(array $link, string $alias = 'e'): array
    {
        if (($link['relationship'] ?? '') !== 'tenant') {
            return ['', []];
        }
        return [" AND ({$alias}.payer_resident_id = :payer OR ({$alias}.payer_resident_id IS NULL AND EXISTS (SELECT 1 FROM erp_units pu"
            . " WHERE pu.id = {$alias}.unit_id AND pu.billing_responsible = 'inquilino')))", ['payer' => (int)$link['resident_id']]];
    }

    public static function defaultPeriod(string $today): array
    {
        $base = new \DateTimeImmutable(substr($today, 0, 7) . '-01');
        return [$base->modify('-' . self::STATEMENT_MONTHS_BACK . ' months')->format('Y-m-d'),
            $base->modify('+' . (self::STATEMENT_MONTHS_AHEAD + 1) . ' months')->modify('-1 day')->format('Y-m-d')];
    }

    /** Data AAAA-MM-DD válida ou null (regra pura). */
    public static function date(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $parsed !== false && $parsed->format('Y-m-d') === $value ? $value : null;
    }

    /** Resumo da tela inicial, só com as funções ligadas. */
    public function summary(array $link, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $features = $link['features'] ?? [];
        $out = ['features' => $features];
        if (in_array('boletos', $features, true)) {
            [$payerSql, $payer] = self::payerFilter($link);
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(e.amount_cents), 0) AS total, MIN(e.due_on) AS next_due,
                    COALESCE(SUM(CASE WHEN e.due_on < :t THEN e.amount_cents ELSE 0 END), 0) AS overdue
                FROM erp_entries e WHERE e.unit_id = :u AND e.condominium_id = :c AND e.nature = 'receita' AND e.status = 'active'
                  AND e.deleted_at IS NULL AND e.paid_on IS NULL{$payerSql}");
            $stmt->execute(['t' => $today, 'u' => $link['unit_id'], 'c' => $link['condominium_id']] + $payer);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['charges'] = ['open_count' => (int)($row['n'] ?? 0), 'open_cents' => (int)($row['total'] ?? 0),
                'overdue_cents' => (int)($row['overdue'] ?? 0), 'next_due_on' => $row['next_due'] ?? null, 'next_entry_id' => null, 'next_code' => null];
            // A conta em aberto mais antiga: é dela a "2ª via" e o "Copiar código" do cartão do Início.
            $next = $this->pdo->prepare("SELECT e.id, b.digitable_line, b.pix_copy_paste FROM erp_entries e
                LEFT JOIN erp_bank_charges b ON b.id = COALESCE((SELECT d.id FROM erp_bank_charges d WHERE d.entry_id = e.id AND d.active_key = 1 LIMIT 1),
                (SELECT ce.charge_id FROM erp_bank_charge_entries ce JOIN erp_bank_charges x ON x.id = ce.charge_id AND x.active_key = 1
                WHERE ce.entry_id = e.id LIMIT 1))
                WHERE e.unit_id = :u AND e.condominium_id = :c AND e.nature = 'receita' AND e.status = 'active'
                  AND e.deleted_at IS NULL AND e.paid_on IS NULL{$payerSql} ORDER BY e.due_on, e.id LIMIT 1");
            $next->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id']] + $payer);
            if (is_array($n = $next->fetch(PDO::FETCH_ASSOC))) {
                $out['charges']['next_entry_id'] = (int)$n['id'];
                $out['charges']['next_code'] = ($n['digitable_line'] ?? '') !== '' ? (string)$n['digitable_line'] : (($n['pix_copy_paste'] ?? '') !== '' ? (string)$n['pix_copy_paste'] : null);
            }
        }
        if (in_array('deliveries', $features, true)) {
            $out['deliveries_waiting'] = $this->count("SELECT COUNT(*) FROM erp_deliveries WHERE unit_id = :u AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL", $link);
        }
        if (in_array('reservations', $features, true)) {
            $out['next_reservations'] = array_slice($this->reservationRows($link, $today, true), 0, 3);
        }
        if (in_array('visitors', $features, true)) {
            $out['visits_today'] = $this->count("SELECT COUNT(*) FROM erp_visit_forecasts WHERE unit_id = :u AND condominium_id = :c AND status = 'active'
                AND deleted_at IS NULL AND expected_on <= CURDATE() AND COALESCE(expected_until, expected_on) >= CURDATE()", $link);
        }
        if (in_array('announcements', $features, true)) {
            $out['announcements'] = array_slice($this->announcements($link), 0, 3);
        }
        if (in_array('assemblies', $features, true)) {
            $out['assemblies'] = array_values(array_filter($this->assemblies($link), static fn (array $a): bool => in_array($a['status'], ['convened', 'open'], true)));
        }
        // Banners do topo do app (AP-156): cadastrados em ERP › Configurações › Banners, para o condomínio ou para todos.
        $out['banners'] = $this->banners($link, $today);
        return $out;
    }

    public const MAX_BANNERS = 5;

    /**
     * Banners no ar hoje para o condomínio da unidade (AP-156): ativos, dentro do período, do condomínio ou para
     * todos (condominium_id vazio), na ordem cadastrada. Só texto: título e mensagem, sem link nem HTML.
     *
     * @return list<array{id:int,title:string,message:string,ends_on:string}>
     */
    public function banners(array $link, ?string $today = null): array
    {
        $stmt = $this->pdo->prepare("SELECT id, title, message, ends_on FROM erp_banners
            WHERE (condominium_id = :c OR condominium_id IS NULL) AND status = 'active' AND deleted_at IS NULL
              AND starts_on <= :t AND ends_on >= :t2
            ORDER BY position, starts_on, id LIMIT " . self::MAX_BANNERS);
        $day = $today ?? date('Y-m-d');
        $stmt->execute(['c' => (int)$link['condominium_id'], 't' => $day, 't2' => $day]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'title' => (string)$r['title'],
            'message' => (string)$r['message'], 'ends_on' => (string)$r['ends_on']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Extrato da unidade com o boleto de cada conta (função boletos). */
    public function charges(array $link, mixed $from = null, mixed $to = null, ?string $today = null): array
    {
        self::assertFeature($link, 'boletos');
        $today ??= date('Y-m-d');
        [$defaultFrom, $defaultTo] = self::defaultPeriod($today);
        $from = self::date($from) ?? $defaultFrom;
        $to = self::date($to) ?? $defaultTo;
        if ($from > $to) {
            throw new InvalidArgumentException('A data inicial precisa ser antes da final.');
        }
        [$payerSql, $payer] = self::payerFilter($link);
        $stmt = $this->pdo->prepare("SELECT e.id, e.description, e.competence, e.due_on, e.paid_on, e.amount_cents, e.status, e.agreement_role,
                b.id AS charge_id, b.status AS charge_status, b.adapter, b.external_id, b.digitable_line, b.barcode, b.pix_copy_paste
            FROM erp_entries e
            LEFT JOIN erp_bank_charges b ON b.id = COALESCE((SELECT d.id FROM erp_bank_charges d WHERE d.entry_id = e.id AND d.active_key = 1 LIMIT 1),
                (SELECT ce.charge_id FROM erp_bank_charge_entries ce JOIN erp_bank_charges x ON x.id = ce.charge_id AND x.active_key = 1
                WHERE ce.entry_id = e.id LIMIT 1))
            WHERE e.unit_id = :u AND e.condominium_id = :c AND e.nature = 'receita' AND e.deleted_at IS NULL
              AND (e.status = 'active' OR (e.status = 'inactive' AND e.agreement_role = 'original'))
              AND e.due_on BETWEEN :f AND :t{$payerSql}
            ORDER BY e.due_on DESC, e.id DESC LIMIT 500");
        $stmt->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id'], 'f' => $from, 't' => $to] + $payer);
        $lines = [];
        $totals = ['open_cents' => 0, 'overdue_cents' => 0, 'paid_cents' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $situation = UnitStatement::situation(['status' => (string)$row['status'], 'paid_on' => $row['paid_on'], 'due_on' => (string)$row['due_on'],
                'agreement_role' => $row['agreement_role']], $today);
            $amount = (int)$row['amount_cents'];
            match ($situation) {
                'paid' => $totals['paid_cents'] += $amount,
                'overdue' => $totals['overdue_cents'] += $amount,
                'open' => $totals['open_cents'] += $amount,
                default => null,
            };
            $charge = null;
            if ($row['charge_id'] !== null && $situation !== 'renegotiated') {
                $charge = ['id' => (int)$row['charge_id'], 'status' => (string)$row['charge_status'],
                    'digitable_line' => $row['digitable_line'], 'barcode' => $row['barcode'], 'pix_copy_paste' => $row['pix_copy_paste'],
                    'pdf_available' => in_array($row['adapter'], \Source\Services\Erp\Banking\BankAdapters::REAL, true) && !empty($row['external_id']) && in_array($row['charge_status'], ['registered', 'paid'], true)];
            }
            $lines[] = ['entry_id' => (int)$row['id'], 'description' => (string)$row['description'], 'competence' => (string)$row['competence'],
                'due_on' => (string)$row['due_on'], 'paid_on' => $row['paid_on'], 'amount_cents' => $amount, 'situation' => $situation, 'charge' => $charge];
        }
        return ['unit_label' => $link['unit_label'], 'from' => $from, 'to' => $to, 'as_of' => $today, 'totals' => $totals, 'lines' => $lines];
    }

    /** Há contas da unidade com vencimento antes desta data? (fim da rolagem infinita dos boletos) */
    public function hasChargesBefore(array $link, string $date): bool
    {
        self::assertFeature($link, 'boletos');
        [$payerSql, $payer] = self::payerFilter($link);
        $stmt = $this->pdo->prepare("SELECT 1 FROM erp_entries e WHERE e.unit_id = :u AND e.condominium_id = :c AND e.nature = 'receita' AND e.deleted_at IS NULL
            AND (e.status = 'active' OR (e.status = 'inactive' AND e.agreement_role = 'original')) AND e.due_on < :d{$payerSql} LIMIT 1");
        $stmt->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id'], 'd' => $date] + $payer);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Janela anterior da rolagem infinita dos boletos (regra pura): os 6 meses que terminam no dia antes de $from.
     *
     * @return array{0:string,1:string}
     */
    public static function previousWindow(string $from, int $months = 6): array
    {
        $end = (new \DateTimeImmutable($from))->modify('-1 day');
        return [$end->modify('first day of this month')->modify('-' . ($months - 1) . ' months')->format('Y-m-d'), $end->format('Y-m-d')];
    }

    /**
     * Situação de cada dia do mês no calendário de uma área (regra pura). past = já passou; out = fora do prazo da
     * área (antecedência mínima/máxima); blocked = reservas suspensas; busy = dia todo tomado; partial = há horários
     * tomados; free = livre.
     *
     * @param array{booking_mode:string, min_advance_days:?int, max_advance_days:?int, opening_time:?string, closing_time:?string} $area
     * @param list<array{date:string, starts_time:?string, ends_time:?string}> $busy
     * @return array<string, string> data => situação
     */
    public static function calendar(array $area, array $busy, string $month, string $today): array
    {
        $byDay = [];
        foreach ($busy as $b) {
            $byDay[$b['date']][] = $b;
        }
        $first = new \DateTimeImmutable($month . '-01');
        $min = (new \DateTimeImmutable($today))->modify('+' . (int)($area['min_advance_days'] ?? 0) . ' days')->format('Y-m-d');
        $max = $area['max_advance_days'] !== null ? (new \DateTimeImmutable($today))->modify('+' . (int)$area['max_advance_days'] . ' days')->format('Y-m-d') : null;
        $open = $area['opening_time'] ?? '00:00';
        $close = $area['closing_time'] ?? '23:59';
        $out = [];
        for ($d = $first; $d->format('Y-m') === $month; $d = $d->modify('+1 day')) {
            $day = $d->format('Y-m-d');
            if ($day < $today) {
                $out[$day] = 'past';
            } elseif ($area['booking_mode'] === 'blocked') {
                $out[$day] = 'blocked';
            } elseif ($day < $min || ($max !== null && $day > $max)) {
                $out[$day] = 'out';
            } elseif (!isset($byDay[$day])) {
                $out[$day] = 'free';
            } else {
                $out[$day] = self::coversDay($byDay[$day], $open, $close) ? 'busy' : 'partial';
            }
        }
        return $out;
    }

    /** Os horários tomados cobrem o funcionamento inteiro da área? Reserva sem horário = dia todo (regra pura). */
    private static function coversDay(array $taken, string $open, string $close): bool
    {
        usort($taken, static fn (array $a, array $b): int => strcmp((string)$a['starts_time'], (string)$b['starts_time']));
        $cursor = $open;
        foreach ($taken as $t) {
            if ($t['starts_time'] === null || $t['ends_time'] === null) {
                return true;
            }
            if ($t['starts_time'] > $cursor) {
                return false;
            }
            $cursor = max($cursor, $t['ends_time']);
        }
        return $cursor >= $close;
    }

    /**
     * Uma conta da unidade (função boletos), com o boleto e, se paga, os dados do recibo. Conta de outra unidade ou
     * condomínio = RegistryNotFound.
     */
    public function entry(array $link, int $entryId, ?string $today = null): array
    {
        self::assertFeature($link, 'boletos');
        $today ??= date('Y-m-d');
        [$payerSql, $payer] = self::payerFilter($link);
        $stmt = $this->pdo->prepare("SELECT e.id, e.description, e.competence, e.due_on, e.paid_on, e.amount_cents, e.status, e.agreement_role,
                b.id AS charge_id, b.status AS charge_status, b.adapter, b.external_id, b.digitable_line, b.barcode, b.pix_copy_paste,
                c.name AS condominium_name, c.document AS condominium_document
            FROM erp_entries e
            JOIN condominiums c ON c.id = e.condominium_id
            LEFT JOIN erp_bank_charges b ON b.id = COALESCE((SELECT d.id FROM erp_bank_charges d WHERE d.entry_id = e.id AND d.active_key = 1 LIMIT 1),
                (SELECT ce.charge_id FROM erp_bank_charge_entries ce JOIN erp_bank_charges x ON x.id = ce.charge_id AND x.active_key = 1
                WHERE ce.entry_id = e.id LIMIT 1))
            WHERE e.id = :id AND e.unit_id = :u AND e.condominium_id = :c AND e.nature = 'receita' AND e.deleted_at IS NULL
              AND (e.status = 'active' OR (e.status = 'inactive' AND e.agreement_role = 'original')){$payerSql}");
        $stmt->execute(['id' => $entryId, 'u' => $link['unit_id'], 'c' => $link['condominium_id']] + $payer);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RegistryNotFound();
        }
        $situation = UnitStatement::situation(['status' => (string)$row['status'], 'paid_on' => $row['paid_on'], 'due_on' => (string)$row['due_on'],
            'agreement_role' => $row['agreement_role']], $today);
        $charge = null;
        if ($row['charge_id'] !== null && $situation !== 'renegotiated') {
            $charge = ['id' => (int)$row['charge_id'], 'status' => (string)$row['charge_status'],
                'digitable_line' => $row['digitable_line'], 'barcode' => $row['barcode'], 'pix_copy_paste' => $row['pix_copy_paste'],
                'pdf_available' => in_array($row['adapter'], \Source\Services\Erp\Banking\BankAdapters::REAL, true) && !empty($row['external_id']) && in_array($row['charge_status'], ['registered', 'paid'], true)];
        }
        $entry = ['entry_id' => (int)$row['id'], 'description' => (string)$row['description'], 'competence' => (string)$row['competence'],
            'due_on' => (string)$row['due_on'], 'paid_on' => $row['paid_on'], 'amount_cents' => (int)$row['amount_cents'],
            'situation' => $situation, 'charge' => $charge, 'receipt' => null];
        if ($situation === 'paid') {
            $entry['receipt'] = ['number' => self::receiptNumber((int)$row['id'], (string)$row['paid_on']),
                'condominium_name' => (string)$row['condominium_name'], 'condominium_document' => $row['condominium_document'] !== null ? (string)$row['condominium_document'] : null,
                'unit_label' => (string)$link['unit_label'], 'payer' => (string)$link['name'], 'paid_on' => (string)$row['paid_on'],
                'amount_cents' => (int)$row['amount_cents'], 'description' => (string)$row['description'], 'competence' => (string)$row['competence'],
                'issued_at' => date('Y-m-d H:i:s')];
        }
        return $entry;
    }

    /** Número do recibo (regra pura): ano do pagamento + id da conta, para a administração achar a conta. */
    public static function receiptNumber(int $entryId, string $paidOn): string
    {
        return substr($paidOn, 0, 4) . '-' . str_pad((string)$entryId, 6, '0', STR_PAD_LEFT);
    }

    /** Recibo de uma conta paga da unidade (função boletos), auditado. Conta em aberto = DomainException. */
    public function receipt(array $link, int $entryId, ?string $today = null): array
    {
        $entry = $this->entry($link, $entryId, $today);
        if ($entry['receipt'] === null) {
            throw new DomainException('Esta conta ainda não foi paga, então não tem recibo.');
        }
        Audit::record('read', 'erp_entries', $entryId, null, ['channel' => 'resident_app', 'document' => 'receipt']);
        return $entry['receipt'];
    }

    /** Dados da pessoa no cadastro do morador (qualquer vínculo válido): documento mascarado. */
    public function profile(array $link, User $user): array
    {
        $stmt = $this->pdo->prepare('SELECT name, document, email, phone, starts_on FROM erp_residents WHERE id = :id AND user_id = :u AND deleted_at IS NULL');
        $stmt->execute(['id' => $link['resident_id'], 'u' => (int)$user->id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['name' => (string)($row['name'] ?? $link['name']), 'document' => self::maskDocument($row['document'] ?? null),
            'email' => (string)(($row['email'] ?? '') !== '' ? $row['email'] : ($user->email ?? '')), 'phone' => $row['phone'] ?? null,
            'login_email' => (string)($user->email ?? ''), 'since' => $row['starts_on'] ?? null];
    }

    /** PDF do boleto da unidade (função boletos). */
    public function chargePdf(array $link, int $chargeId, ?BankCharges $charges = null): string
    {
        self::assertFeature($link, 'boletos');
        [$payerSql, $payer] = self::payerFilter($link);
        if ($payerSql !== '') {
            // Inquilino: só o boleto de uma conta que ele paga (o mesmo filtro do extrato).
            $stmt = $this->pdo->prepare("SELECT 1 FROM erp_bank_charges b JOIN erp_entries e ON e.id = b.entry_id OR e.id IN
                (SELECT ce.entry_id FROM erp_bank_charge_entries ce WHERE ce.charge_id = b.id)
                WHERE b.id = :id AND e.unit_id = :u AND e.condominium_id = :c AND e.deleted_at IS NULL{$payerSql} LIMIT 1");
            $stmt->execute(['id' => $chargeId, 'u' => $link['unit_id'], 'c' => $link['condominium_id']] + $payer);
            if ($stmt->fetchColumn() === false) {
                throw new RegistryNotFound();
            }
        }
        return ($charges ?? new BankCharges($this->pdo))->residentPdf($chargeId, $link['condominium_id'], $link['unit_id']);
    }

    /** Links públicos da prestação de contas do condomínio (função accountability). */
    public function accountability(array $link): array
    {
        self::assertFeature($link, 'accountability');
        $stmt = $this->pdo->prepare("SELECT id, kind, competence, token, version, generated_at FROM erp_accountability_links
            WHERE condominium_id = :c AND status = 'active' ORDER BY competence DESC, kind LIMIT 36");
        $stmt->execute(['c' => $link['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'kind' => (string)$r['kind'], 'competence' => (string)$r['competence'],
            'version' => (int)$r['version'], 'generated_at' => (string)$r['generated_at'], 'url' => url('/prestacao/' . $r['token'])],
            $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Comunicados que chegaram à unidade (função announcements): os para todos e os enviados à unidade,
     * já liberados (send_at no passado) e não cancelados. O aviso de cobrança não entra aqui.
     * ADR 0735: só os do grupo da pessoa (Proprietário, Inquilino, Morador, Responsável financeiro ou Síndico e
     * conselho; sem grupo = todos) e até o dia do "fica no app até". Vêm com o texto formatado e os anexos.
     */
    public function announcements(array $link): array
    {
        self::assertFeature($link, 'announcements');
        $board = $this->isBoard($link);
        $out = [];
        foreach ($this->visibleAnnouncements($link) as $r) {
            if (!\Source\Services\Erp\Announcements::visibleTo(($r['audience_groups'] ?? null) ?: null, (string)$link['relationship'], $board)) {
                continue;
            }
            $attachments = (new \Source\Services\Erp\AnnouncementAttachments($this->pdo))->list((int)$r['id']);
            $out[] = ['id' => (int)$r['id'], 'subject' => (string)$r['subject'], 'body' => \Source\Support\RichText::plain((string)($r['body'] ?? '')),
                'body_html' => \Source\Support\RichText::html((string)($r['body'] ?? '')), 'published_at' => (string)$r['send_at'],
                'visible_until' => ($r['visible_until'] ?? null) ?: null,
                'attachments' => array_values(array_map(static fn (array $a): array => ['id' => $a['id'], 'name' => $a['name'], 'mime' => $a['mime'], 'size_bytes' => $a['size_bytes']],
                    array_filter($attachments, static fn (array $a): bool => $a['downloadable'])))];
        }
        return $out;
    }

    /**
     * Comunicado que a pessoa vê (mesmas regras da lista), ou 404. Para o anexo e o PDF (ADR 0735).
     */
    public function announcement(array $link, int $id): array
    {
        foreach ($this->announcements($link) as $a) {
            if ($a['id'] === $id) {
                return $a;
            }
        }
        throw new RegistryNotFound();
    }

    /** Anexo do comunicado que a pessoa vê (ADR 0735). @return array{path:string, mime:string, name:string, size:int} */
    public function announcementFile(array $link, int $id, int $attachmentId, ?\Source\Services\Erp\AnnouncementAttachments $attachments = null): array
    {
        $this->announcement($link, $id);
        $file = ($attachments ?? new \Source\Services\Erp\AnnouncementAttachments($this->pdo))->fileOf($id, $attachmentId);
        Audit::record('read', 'erp_announcement_attachments', $attachmentId, null, ['channel' => 'resident_app', 'announcement_id' => $id]);
        return $file;
    }

    /** PDF timbrado do comunicado que a pessoa vê, com os anexos (ADR 0735). */
    public function announcementPdf(array $link, int $id, ?\Source\Services\Erp\AnnouncementAttachments $attachments = null): string
    {
        $this->announcement($link, $id);
        $stmt = $this->pdo->prepare('SELECT a.*, c.name AS condominium_name FROM erp_announcements a JOIN condominiums c ON c.id = a.condominium_id WHERE a.id = ?');
        $stmt->execute([$id]);
        $row = (array)$stmt->fetch(PDO::FETCH_ASSOC);
        $attachments ??= new \Source\Services\Erp\AnnouncementAttachments($this->pdo);
        return \Source\Services\Erp\LetterheadDocument::pdf(\Source\Services\Erp\Announcements::letterhead($row, $attachments->list($id)), $attachments->files($id),
            (int)($row['print_attachments_only'] ?? 0) === 1);
    }

    /** @return list<array<string, mixed>> */
    private function visibleAnnouncements(array $link): array
    {
        $stmt = $this->pdo->prepare("SELECT a.id, a.subject, a.body, a.send_at, a.audience_groups, a.visible_until FROM erp_announcements a
            WHERE a.condominium_id = :c AND a.kind = 'general' AND a.status = 'active' AND a.send_at <= NOW()
              AND (a.visible_until IS NULL OR a.visible_until >= CURDATE())
              AND (a.audience = 'all' OR EXISTS (SELECT 1 FROM erp_notification_outbox o
                    WHERE o.event_key = CONCAT('announcement:', a.id, ':', :u) AND o.status <> 'cancelled'))
            ORDER BY a.send_at DESC, a.id DESC LIMIT 50");
        $stmt->execute(['c' => $link['condominium_id'], 'u' => $link['unit_id']]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** A pessoa é do síndico e conselho ativo do condomínio? (grupo "board", ADR 0735) */
    private function isBoard(array $link): bool
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM erp_board_members WHERE condominium_id = ? AND resident_id = ? AND status = 'active' AND deleted_at IS NULL
            AND (term_ends_on IS NULL OR term_ends_on >= CURDATE()) LIMIT 1");
        $stmt->execute([(int)$link['condominium_id'], (int)$link['resident_id']]);
        return $stmt->fetchColumn() !== false;
    }

    /** Áreas comuns com as regras (função reservations). Área sem reserva não aparece. */
    public function commonAreas(array $link): array
    {
        self::assertFeature($link, 'reservations');
        $stmt = $this->pdo->prepare("SELECT id, name, booking_mode, capacity, booking_fee_cents, min_advance_days, max_advance_days, opening_time, closing_time, rules
            FROM erp_common_areas WHERE condominium_id = :c AND status = 'active' AND deleted_at IS NULL AND booking_mode <> 'none' ORDER BY name");
        $stmt->execute(['c' => $link['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'booking_mode' => (string)$r['booking_mode'],
            'capacity' => $r['capacity'] !== null ? (int)$r['capacity'] : null, 'fee_cents' => $r['booking_fee_cents'] !== null ? (int)$r['booking_fee_cents'] : null,
            'min_advance_days' => $r['min_advance_days'] !== null ? (int)$r['min_advance_days'] : null,
            'max_advance_days' => $r['max_advance_days'] !== null ? (int)$r['max_advance_days'] : null,
            'opening_time' => $r['opening_time'] !== null ? substr((string)$r['opening_time'], 0, 5) : null,
            'closing_time' => $r['closing_time'] !== null ? substr((string)$r['closing_time'], 0, 5) : null,
            'rules' => (string)($r['rules'] ?? '')], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Horários já tomados de uma área comum num mês, para o calendário do app. Mostra só data e horário
     * (aguardando aprovação ou confirmada): nunca a unidade nem o nome de quem reservou.
     *
     * @return array{area_id:int, month:string, busy:list<array{date:string, starts_time:?string, ends_time:?string}>}
     */
    public function areaAvailability(array $link, int $areaId, ?string $month = null): array
    {
        self::assertFeature($link, 'reservations');
        $this->assertAreaOf($link, $areaId);
        $month = is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 ? $month : date('Y-m');
        $first = $month . '-01';
        $last = (new \DateTimeImmutable($first))->modify('last day of this month')->format('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT reserved_on, starts_time, ends_time FROM erp_reservations
            WHERE common_area_id = :a AND condominium_id = :c AND deleted_at IS NULL AND status IN ('active','confirmed')
              AND reserved_on BETWEEN :f AND :l ORDER BY reserved_on, starts_time");
        $stmt->execute(['a' => $areaId, 'c' => $link['condominium_id'], 'f' => $first, 'l' => $last]);
        return ['area_id' => $areaId, 'month' => $month, 'busy' => array_map(static fn (array $r): array => [
            'date' => (string)$r['reserved_on'],
            'starts_time' => $r['starts_time'] !== null ? substr((string)$r['starts_time'], 0, 5) : null,
            'ends_time' => $r['ends_time'] !== null ? substr((string)$r['ends_time'], 0, 5) : null,
        ], $stmt->fetchAll(PDO::FETCH_ASSOC))];
    }

    /** Reservas e inscrições na lista de espera da unidade, de 30 dias atrás em diante. */
    public function reservations(array $link, ?string $today = null): array
    {
        self::assertFeature($link, 'reservations');
        $today ??= date('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT w.id, w.desired_on, w.status, a.name AS area FROM erp_waitlist w JOIN erp_common_areas a ON a.id = w.common_area_id
            WHERE w.unit_id = :u AND w.condominium_id = :c AND w.deleted_at IS NULL AND w.status = 'active' AND w.desired_on >= :t ORDER BY w.desired_on, w.id");
        $stmt->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id'], 't' => $today]);
        return ['reservations' => $this->reservationRows($link, (new \DateTimeImmutable($today))->modify('-30 days')->format('Y-m-d'), false),
            'waitlist' => array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'area' => (string)$r['area'], 'desired_on' => (string)$r['desired_on']],
                $stmt->fetchAll(PDO::FETCH_ASSOC))];
    }

    public function requestReservation(User $user, array $link, array $input, ?RegistryService $registry = null): array
    {
        self::assertFeature($link, 'reservations');
        $input['resident_name'] = $link['name'];
        $area = filter_var($input['common_area_id'] ?? null, FILTER_VALIDATE_INT);
        if ($area !== false && $area !== null) {
            $this->assertAreaOf($link, (int)$area);
        }
        return ($registry ?? new RegistryService($this->pdo))->createForResident($user, 'reservations', $input, $link['condominium_id'], $link['unit_id']);
    }

    public function joinWaitlist(User $user, array $link, array $input, ?RegistryService $registry = null): array
    {
        self::assertFeature($link, 'reservations');
        $input['resident_name'] = $link['name'];
        $area = filter_var($input['common_area_id'] ?? null, FILTER_VALIDATE_INT);
        if ($area !== false && $area !== null) {
            $this->assertAreaOf($link, (int)$area);
        }
        return ($registry ?? new RegistryService($this->pdo))->createForResident($user, 'waitlist', $input, $link['condominium_id'], $link['unit_id']);
    }

    /**
     * Cancela a própria reserva, de hoje em diante: aguardando aprovação sempre; confirmada só sem taxa já
     * cobrada (cobrança extra ativa ligada à reserva). Depois disso, só a administradora.
     */
    public function cancelReservation(User $user, array $link, int $id, ?string $today = null): void
    {
        self::assertFeature($link, 'reservations');
        $today ??= date('Y-m-d');
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT id, status, reserved_on FROM erp_reservations WHERE id = :id AND unit_id = :u AND condominium_id = :c AND deleted_at IS NULL FOR UPDATE");
            $stmt->execute(['id' => $id, 'u' => $link['unit_id'], 'c' => $link['condominium_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new RegistryNotFound();
            }
            if (!in_array($row['status'], ['active', 'confirmed'], true) || (string)$row['reserved_on'] < $today) {
                throw new DomainException('Esta reserva não pode mais ser cancelada pelo aplicativo.');
            }
            $billed = $this->pdo->prepare("SELECT 1 FROM erp_extra_charges WHERE reservation_id = :r AND status = 'active' LIMIT 1");
            $billed->execute(['r' => $id]);
            if ($billed->fetchColumn()) {
                throw new DomainException('A taxa desta reserva já foi cobrada. Para cancelar, fale com a administração.');
            }
            $this->pdo->prepare("UPDATE erp_reservations SET status = 'inactive', updated_by = :by WHERE id = :id AND status IN ('active','confirmed')")
                ->execute(['by' => (int)$user->id, 'id' => $id]);
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
        Audit::record('update', 'erp_reservations', $id, ['status' => (string)$row['status']], ['status' => 'inactive', 'channel' => 'resident_app']);
    }

    /** Ocorrências da unidade (função occurrences). */
    public function occurrences(array $link): array
    {
        self::assertFeature($link, 'occurrences');
        // Toda ocorrência é um chamado (ADR 0305): o protocolo identifica o atendimento; a situação segue o chamado.
        $stmt = $this->pdo->prepare("SELECT o.id, o.subject, o.priority, o.occurred_on, o.description, o.status, o.ticket_id, o.created_at, t.protocol
            FROM erp_occurrences o LEFT JOIN studio_support_tickets t ON t.id = o.ticket_id
            WHERE o.unit_id = :u AND o.condominium_id = :c AND o.deleted_at IS NULL ORDER BY o.occurred_on DESC, o.id DESC LIMIT 100");
        $stmt->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'subject' => (string)$r['subject'], 'priority' => (string)$r['priority'],
            'occurred_on' => (string)$r['occurred_on'], 'description' => (string)$r['description'], 'status' => (string)$r['status'],
            'has_ticket' => $r['ticket_id'] !== null, 'protocol' => $r['protocol'] !== null ? (string)$r['protocol'] : null], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** $ticketKind: prefixo do protocolo (ADR 0637), OCO para ocorrência e SAC quando o morador pediu chamado. */
    public function reportOccurrence(User $user, array $link, array $input, ?string $today = null, ?RegistryService $registry = null, string $ticketKind = \Source\Services\Support\TicketProtocol::KIND_OCCURRENCE): array
    {
        self::assertFeature($link, 'occurrences');
        $input['occurred_on'] = ($input['occurred_on'] ?? '') !== '' ? $input['occurred_on'] : ($today ?? date('Y-m-d'));
        $input['priority'] = in_array($input['priority'] ?? null, ['baixa', 'media', 'alta'], true) ? $input['priority'] : 'media';
        return ($registry ?? new RegistryService($this->pdo))->createForResident($user, 'occurrences', $input, $link['condominium_id'], $link['unit_id'], $ticketKind);
    }

    /** Encomendas da unidade: as que aguardam retirada e as dos últimos 90 dias (função deliveries). */
    public function deliveries(array $link): array
    {
        self::assertFeature($link, 'deliveries');
        $stmt = $this->pdo->prepare("SELECT id, recipient, carrier, tracking_code, received_on, received_time, picked_up_on, picked_up_by, status FROM erp_deliveries
            WHERE unit_id = :u AND condominium_id = :c AND deleted_at IS NULL AND status <> 'inactive'
              AND (status = 'active' OR received_on >= (CURDATE() - INTERVAL 90 DAY))
            ORDER BY (status = 'active') DESC, received_on DESC, id DESC LIMIT 100");
        $stmt->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'recipient' => (string)$r['recipient'], 'carrier' => (string)$r['carrier'],
            'tracking_code' => $r['tracking_code'], 'received_on' => (string)$r['received_on'],
            'received_time' => $r['received_time'] !== null ? substr((string)$r['received_time'], 0, 5) : null,
            'picked_up_on' => $r['picked_up_on'], 'picked_up_by' => $r['picked_up_by'], 'status' => (string)$r['status']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Visitas avisadas pela unidade, de 30 dias atrás em diante (função visitors). */
    public function visits(array $link, ?string $today = null): array
    {
        self::assertFeature($link, 'visitors');
        $since = (new \DateTimeImmutable($today ?? date('Y-m-d')))->modify('-30 days')->format('Y-m-d');
        $stmt = $this->pdo->prepare("SELECT id, visitor_name, visitor_document, expected_on, expected_until, notes, status FROM erp_visit_forecasts
            WHERE unit_id = :u AND condominium_id = :c AND deleted_at IS NULL AND COALESCE(expected_until, expected_on) >= :s
            ORDER BY expected_on DESC, id DESC LIMIT 100");
        $stmt->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id'], 's' => $since]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'visitor_name' => (string)$r['visitor_name'],
            'visitor_document' => self::maskDocument($r['visitor_document']), 'expected_on' => (string)$r['expected_on'],
            'expected_until' => $r['expected_until'], 'notes' => (string)($r['notes'] ?? ''), 'status' => (string)$r['status']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function authorizeVisit(User $user, array $link, array $input, ?RegistryService $registry = null): array
    {
        self::assertFeature($link, 'visitors');
        $input['authorized_by'] = $link['name'];
        return ($registry ?? new RegistryService($this->pdo))->createForResident($user, 'visit_forecasts', $input, $link['condominium_id'], $link['unit_id']);
    }

    public function cancelVisit(User $user, array $link, int $id): void
    {
        self::assertFeature($link, 'visitors');
        $stmt = $this->pdo->prepare("UPDATE erp_visit_forecasts SET status = 'inactive', updated_by = :by
            WHERE id = :id AND unit_id = :u AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL");
        $stmt->execute(['by' => (int)$user->id, 'id' => $id, 'u' => $link['unit_id'], 'c' => $link['condominium_id']]);
        if ($stmt->rowCount() !== 1) {
            throw new RegistryNotFound();
        }
        Audit::record('update', 'erp_visit_forecasts', $id, ['status' => 'active'], ['status' => 'inactive', 'channel' => 'resident_app']);
    }

    /** Assembleias convocadas, abertas e encerradas do condomínio (função assemblies). Rascunho e cancelada não aparecem. */
    public function assemblies(array $link): array
    {
        self::assertFeature($link, 'assemblies');
        $stmt = $this->pdo->prepare("SELECT id, kind, mode, title, location, first_call_at, second_call_at, status FROM erp_assemblies
            WHERE condominium_id = :c AND status IN ('convened','open','closed') ORDER BY first_call_at DESC, id DESC LIMIT 30");
        $stmt->execute(['c' => $link['condominium_id']]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'kind' => (string)$r['kind'], 'mode' => (string)$r['mode'],
            'title' => (string)$r['title'], 'location' => (string)$r['location'], 'first_call_at' => (string)$r['first_call_at'],
            'second_call_at' => $r['second_call_at'], 'status' => (string)$r['status']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function assembly(array $link, int $id): array
    {
        self::assertFeature($link, 'assemblies');
        $stmt = $this->pdo->prepare("SELECT id, kind, mode, title, location, first_call_at, second_call_at, status, minutes FROM erp_assemblies
            WHERE id = :id AND condominium_id = :c AND status IN ('convened','open','closed')");
        $stmt->execute(['id' => $id, 'c' => $link['condominium_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw new RegistryNotFound();
        }
        $items = $this->pdo->prepare('SELECT position, title, description, status, result_json, vote_basis, quorum FROM erp_assembly_items WHERE assembly_id = :a ORDER BY position');
        $items->execute(['a' => $id]);
        return ['id' => (int)$row['id'], 'kind' => (string)$row['kind'], 'mode' => (string)$row['mode'], 'title' => (string)$row['title'],
            'location' => (string)$row['location'], 'first_call_at' => (string)$row['first_call_at'], 'second_call_at' => $row['second_call_at'],
            'status' => (string)$row['status'], 'minutes' => $row['status'] === 'closed' ? (string)($row['minutes'] ?? '') : null,
            'items' => array_map(static function (array $r): array {
                $result = $r['status'] === 'decided' ? json_decode((string)($r['result_json'] ?? ''), true) : null;
                return ['position' => (int)$r['position'], 'title' => (string)$r['title'], 'description' => (string)($r['description'] ?? ''),
                    'status' => (string)$r['status'], 'approved' => is_array($result) && array_key_exists('approved', $result) ? (bool)$result['approved'] : null,
                    'vote_basis' => (string)$r['vote_basis'], 'quorum' => (string)$r['quorum'],
                    'quorum_label' => \Source\Services\Erp\Assemblies::QUORUM_LABELS[$r['quorum']] ?? (string)$r['quorum']];
            }, $items->fetchAll(PDO::FETCH_ASSOC))];
    }

    /** Documentos liberados para esta pessoa (função documents): todos os moradores, o vínculo dela ou o cargo dela no síndico e conselho (ADR 0782). */
    public function documents(array $link, ?VirtualDisk $disk = null): array
    {
        self::assertFeature($link, 'documents');
        $disk ??= new VirtualDisk($this->pdo);
        return $disk->sharedWithResidents((int)$link['condominium_id'], $this->documentViewer($link, $disk));
    }

    /** Vínculo e cargos ativos de quem abre os documentos (ADR 0782). @return array{relationship:string, roles:list<string>} */
    private function documentViewer(array $link, VirtualDisk $disk): array
    {
        return ['relationship' => (string)($link['relationship'] ?? ''), 'roles' => $disk->boardRoles((int)$link['condominium_id'], (int)($link['resident_id'] ?? 0))];
    }

    /** @return array{path:string, mime:string, name:string, size:int} */
    public function documentFile(array $link, int $id, ?VirtualDisk $disk = null): array
    {
        self::assertFeature($link, 'documents');
        $disk ??= new VirtualDisk($this->pdo);
        $file = $disk->sharedFile($id, (int)$link['condominium_id'], $this->documentViewer($link, $disk));
        if ($file === null) {
            throw new RegistryNotFound();
        }
        Audit::record('read', 'erp_documents', $id, null, ['channel' => 'resident_app']);
        return $file;
    }

    /** Pets e veículos cadastrados na unidade (qualquer vínculo válido, só leitura). */
    public function petsVehicles(array $link): array
    {
        $pets = $this->pdo->prepare("SELECT name, species, size, breed, vaccinated FROM erp_pets WHERE unit_id = :u AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL ORDER BY name");
        $pets->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id']]);
        $cars = $this->pdo->prepare("SELECT plate, kind, model, color, parking_spot FROM erp_vehicles WHERE unit_id = :u AND condominium_id = :c AND status = 'active' AND deleted_at IS NULL ORDER BY plate");
        $cars->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id']]);
        return ['pets' => array_map(static fn (array $r): array => ['name' => (string)$r['name'], 'species' => (string)$r['species'], 'size' => $r['size'],
                'breed' => $r['breed'], 'vaccinated' => (int)$r['vaccinated'] === 1], $pets->fetchAll(PDO::FETCH_ASSOC)),
            'vehicles' => array_map(static fn (array $r): array => ['plate' => (string)$r['plate'], 'kind' => (string)$r['kind'], 'model' => $r['model'],
                'color' => $r['color'], 'parking_spot' => $r['parking_spot']], $cars->fetchAll(PDO::FETCH_ASSOC))];
    }

    /** Documento do visitante mascarado: só os 3 últimos caracteres (regra pura, LGPD). */
    public static function maskDocument(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return null;
        }
        $length = mb_strlen($value);
        return $length <= 3 ? str_repeat('*', $length) : str_repeat('*', $length - 3) . mb_substr($value, -3);
    }

    private function reservationRows(array $link, string $since, bool $upcomingOnly): array
    {
        $status = $upcomingOnly ? "AND r.status IN ('active','confirmed')" : '';
        $stmt = $this->pdo->prepare("SELECT r.id, r.reserved_on, r.starts_time, r.ends_time, r.fee_cents, r.status, a.name AS area
            FROM erp_reservations r JOIN erp_common_areas a ON a.id = r.common_area_id
            WHERE r.unit_id = :u AND r.condominium_id = :c AND r.deleted_at IS NULL AND r.reserved_on >= :s {$status}
            ORDER BY r.reserved_on " . ($upcomingOnly ? 'ASC' : 'DESC') . ', r.id LIMIT 100');
        $stmt->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id'], 's' => $since]);
        return array_map(static fn (array $r): array => ['id' => (int)$r['id'], 'area' => (string)$r['area'], 'reserved_on' => (string)$r['reserved_on'],
            'starts_time' => $r['starts_time'] !== null ? substr((string)$r['starts_time'], 0, 5) : null,
            'ends_time' => $r['ends_time'] !== null ? substr((string)$r['ends_time'], 0, 5) : null,
            'fee_cents' => $r['fee_cents'] !== null ? (int)$r['fee_cents'] : null, 'status' => (string)$r['status']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** A área precisa ser do condomínio do vínculo (o motor confere o condomínio da referência, isto deixa a mensagem clara). */
    private function assertAreaOf(array $link, int $areaId): void
    {
        $stmt = $this->pdo->prepare("SELECT 1 FROM erp_common_areas WHERE id = :id AND condominium_id = :c AND deleted_at IS NULL AND status = 'active'");
        $stmt->execute(['id' => $areaId, 'c' => $link['condominium_id']]);
        if (!$stmt->fetchColumn()) {
            throw new \Source\Services\Erp\Registry\RegistryValidationException(['common_area_id' => 'Escolha uma área comum do seu condomínio.']);
        }
    }

    private function count(string $sql, array $link): int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['u' => $link['unit_id'], 'c' => $link['condominium_id']]);
        return (int)$stmt->fetchColumn();
    }
}

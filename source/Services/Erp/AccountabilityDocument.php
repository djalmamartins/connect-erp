<?php

declare(strict_types=1);

namespace Source\Services\Erp;

use Dompdf\Dompdf;
use Dompdf\Options;
use PDO;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Source\Core\Connect;
use Source\Core\View;
use Source\Models\User;
use Source\Services\CondominiumScope;

/**
 * Prestação de contas no padrão do PDF de outubro (revisão de 15/11 item 21, ADR 0314), montada sobre o livro caixa
 * do mês (CashBook, ADR 0174), sem dado novo:
 *
 * 1. capa (condomínio e período);
 * 2. termo de abertura (dados do condomínio);
 * 3. parecer do síndico e do conselho (nomes do cadastro Síndico e conselho, com linhas para assinar);
 * 4. demonstrativo: receitas e despesas pagas no mês por grupo (conta-pai do plano) e conta, com cada pagamento,
 *    o total do grupo e o total geral; resumo (receitas, despesas e resultado) e resumo das contas bancárias;
 * 5. relatório de lançamentos: as despesas pagas no mês e, para cada uma, a linha do lançamento seguida dos
 *    anexos na ordem nota fiscal, conta, comprovante, recibo e outros (ADR 0749): foto dentro da folha e PDF nas
 *    páginas logo depois; foto que vem depois de um PDF também vira página, para a ordem não inverter.
 *
 * 6. extrato bancário do mês (ADR 0756): para cada conta, as linhas do extrato do banco importadas (API do Inter ou
 *    OFX) com o saldo corrido; sem extrato importado, os movimentos lançados na conta, com o aviso.
 *
 * "Ocultar unidade" (item 19) tira a unidade das receitas. O documento não altera nada: só lê.
 */
final class AccountabilityDocument
{
    /** Meses na lista da tela. */
    public const MONTHS = 12;
    /** Contas do plano usadas pelas colunas do relatório de lançamentos (ADR 0167 e 0169). */
    public const RESERVE_CODE = '8.2';
    public const SURPLUS_CODE = '9.1';
    public const COUNCIL_ROLES = ['fiscal', 'consultivo', 'subsindico'];
    /** Linhas de extrato bancário no documento do mês (todas as contas juntas). */
    public const MAX_STATEMENT_LINES = 3000;

    private PDO $pdo;
    private CondominiumScope $scope;
    private string $theme;
    private ?CashBookDocument $cash;

    public function __construct(?PDO $pdo = null, ?CondominiumScope $scope = null, ?string $theme = null, ?CashBookDocument $cash = null)
    {
        $this->pdo = $pdo ?? Connect::getInstance();
        $this->scope = $scope ?? new CondominiumScope($this->pdo);
        $this->theme = rtrim($theme ?? moves_container_path('erp', CONF_VIEW_ERP), '/') . '/';
        $this->cash = $cash;
    }

    /** "2026-10" → "1 de out. de 2026 - 31 de out. de 2026" (regra pura, como no modelo). */
    public static function periodLabel(string $competence): string
    {
        $short = ['jan.', 'fev.', 'mar.', 'abr.', 'mai.', 'jun.', 'jul.', 'ago.', 'set.', 'out.', 'nov.', 'dez.'];
        [$from, $to] = CashBook::period($competence);
        $fmt = static fn (string $d): string => (int)substr($d, 8, 2) . ' de ' . $short[(int)substr($d, 5, 2) - 1] . ' de ' . substr($d, 0, 4);
        return $fmt($from) . ' - ' . $fmt($to);
    }

    /** Código do grupo (regra pura): a conta-pai pelo código ("3.02.01" → "3.02"); sem pai, o próprio código. */
    public static function parentCode(string $code): string
    {
        $pos = strrpos($code, '.');
        return $pos === false ? $code : substr($code, 0, $pos);
    }

    /**
     * Demonstrativo (regra pura): receitas e despesas por grupo e conta, na ordem do código.
     *
     * @param list<array> $lines linhas do livro (nature, account_code, account_name, paid_on, description, amount_cents, counterpart)
     * @param array<string, string> $groupNames nome do grupo por código
     * @return array{receita:array, despesa:array, result_cents:int}
     */
    public static function demonstrative(array $lines, array $groupNames, bool $hideUnit = false): array
    {
        $out = [];
        foreach (['receita' => '( + ) Receitas', 'despesa' => '( - ) Despesas'] as $nature => $label) {
            $out[$nature] = ['label' => $label, 'total_cents' => 0, 'groups' => []];
        }
        foreach ($lines as $line) {
            $nature = $line['nature'] === 'receita' ? 'receita' : 'despesa';
            $code = (string)$line['account_code'];
            $parent = self::parentCode($code);
            $amount = (int)$line['amount_cents'];
            $group = &$out[$nature]['groups'][$parent];
            $group ??= ['code' => $parent, 'name' => $groupNames[$parent] ?? (string)$line['account_name'], 'total_cents' => 0, 'accounts' => []];
            $group['accounts'][$code] ??= ['code' => $code, 'name' => (string)$line['account_name'], 'total_cents' => 0, 'items' => []];
            $counterpart = $line['counterpart'] ?? null;
            $isUnit = is_string($counterpart) && str_starts_with($counterpart, 'Unidade ');
            $description = (string)$line['description'] . ($nature === 'receita' && $isUnit && !$hideUnit ? ' - ' . $counterpart : '');
            $group['accounts'][$code]['items'][] = ['paid_on' => (string)$line['paid_on'], 'description' => $description, 'amount_cents' => $amount];
            $group['accounts'][$code]['total_cents'] += $amount;
            $group['total_cents'] += $amount;
            $out[$nature]['total_cents'] += $amount;
            unset($group);
        }
        foreach ($out as &$section) {
            ksort($section['groups'], SORT_STRING);
            foreach ($section['groups'] as &$group) {
                ksort($group['accounts'], SORT_STRING);
                $group['accounts'] = array_values($group['accounts']);
            }
            unset($group);
            $section['groups'] = array_values($section['groups']);
        }
        unset($section);
        return $out + ['result_cents' => $out['receita']['total_cents'] - $out['despesa']['total_cents']];
    }

    /**
     * Lista dos meses (os últimos MONTHS até o mês atual): situação do fechamento e quantos pagamentos houve.
     * @return list<array{competence:string, label:string, status:string, payments:int}>
     */
    public function months(User $user, int $condominiumId, ?string $current = null): array
    {
        $this->scope->assertAccess($user, $condominiumId);
        $current ??= date('Y-m');
        $first = (new \DateTimeImmutable($current . '-01'))->modify('-' . (self::MONTHS - 1) . ' months');
        $stmt = $this->pdo->prepare("SELECT DATE_FORMAT(paid_on, '%Y-%m') AS m, COUNT(*) AS n FROM erp_entries
            WHERE condominium_id = :c AND deleted_at IS NULL AND status = 'active' AND paid_on >= :f GROUP BY m");
        $stmt->execute(['c' => $condominiumId, 'f' => $first->format('Y-m-d')]);
        $payments = array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
        $stmt = $this->pdo->prepare('SELECT competence, status FROM erp_month_closings WHERE condominium_id = :c AND competence >= :f');
        $stmt->execute(['c' => $condominiumId, 'f' => $first->format('Y-m')]);
        $closings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $months = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $m = $first->modify("+{$i} months")->format('Y-m');
            $months[] = ['competence' => $m, 'label' => CashBookDocument::monthLabel($m), 'status' => (string)($closings[$m] ?? 'open'), 'payments' => $payments[$m] ?? 0];
        }
        return array_reverse($months);
    }

    /** Documento do mês ($forPdf: caminhos dos anexos para pôr as imagens dentro do PDF). */
    public function build(User $user, int $condominiumId, string $competence, bool $hideUnit = false, bool $forPdf = false): array
    {
        $cash = $this->cash ?? new CashBookDocument(null, $this->theme);
        $book = (new CashBook($this->pdo, $this->scope))->build($user, $condominiumId, $competence, $forPdf);
        $book = $forPdf ? $cash->prepare($book) : $book;
        $stmt = $this->pdo->prepare('SELECT name, legal_name, document, street, number, complement, district, city, state FROM condominiums WHERE id = ?');
        $stmt->execute([$condominiumId]);
        $condo = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $codes = array_values(array_unique(array_map(static fn (array $l): string => self::parentCode((string)$l['account_code']), $book['lines'])));
        $groupNames = [];
        if ($codes !== []) {
            $marks = implode(',', array_fill(0, count($codes), '?'));
            $stmt = $this->pdo->prepare("SELECT code, name FROM erp_chart_accounts WHERE deleted_at IS NULL AND (condominium_id = ? OR condominium_id IS NULL)
                AND code IN ({$marks}) ORDER BY condominium_id IS NULL");
            $stmt->execute(array_merge([$condominiumId], $codes));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $groupNames[(string)$row['code']] ??= mb_strtoupper((string)$row['name']);
            }
        }

        $stmt = $this->pdo->prepare("SELECT role, name FROM erp_board_members WHERE condominium_id = ? AND deleted_at IS NULL AND status = 'active'
            AND (term_ends_on IS NULL OR term_ends_on >= ?) ORDER BY FIELD(role, 'sindico', 'subsindico', 'fiscal', 'consultivo', 'suplente'), name");
        $stmt->execute([$condominiumId, $book['from']]);
        $board = ['sindico' => null, 'council' => []];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $member) {
            if ($member['role'] === 'sindico') {
                $board['sindico'] ??= (string)$member['name'];
            } elseif (in_array($member['role'], self::COUNCIL_ROLES, true)) {
                $board['council'][] = (string)$member['name'];
            }
        }

        $annexesByLine = [];
        foreach ($book['annexes'] as $annex) {
            $annexesByLine[(int)$annex['line']][] = $annex;
        }
        $expenses = [];
        foreach ($book['lines'] as $line) {
            if ($line['nature'] !== 'receita') {
                $expenses[] = $line + ['annexes' => $annexesByLine[(int)$line['seq']] ?? []];
            }
        }
        $expenses = $this->withFunds($condominiumId, $expenses);
        $place = implode(' / ', array_filter([trim((string)($condo['city'] ?? '')), trim((string)($condo['district'] ?? ''))]));
        return [
            'condominium' => $book['condominium'] + [
                'label' => (string)($condo['name'] ?? '') . ($place !== '' ? " ({$place})" : ''),
                'street' => trim((string)($condo['street'] ?? '')), 'number' => trim((string)($condo['number'] ?? '')),
                'city' => trim((string)($condo['city'] ?? '')), 'state' => trim((string)($condo['state'] ?? '')),
            ],
            'competence' => $competence, 'from' => $book['from'], 'to' => $book['to'], 'period' => self::periodLabel($competence),
            'closed' => $book['closed'], 'hide_unit' => $hideUnit, 'board' => $board,
            'demonstrative' => self::demonstrative($book['lines'], $groupNames, $hideUnit),
            'banks' => $book['banks'],
            // ADR 0756: extrato bancário do mês de cada conta, no fim do documento.
            'bank_statements' => $this->bankStatements($user, $condominiumId, $book['banks'], $book['from'], $book['to']),
            'expenses' => $expenses,
            'expense_total_cents' => array_sum(array_column($expenses, 'amount_cents')),
            'surplus_total_cents' => array_sum(array_column($expenses, 'surplus_cents')),
            'reserve_total_cents' => array_sum(array_column($expenses, 'reserve_cents')),
            'missing_proof' => count($book['missing_proof']),
        ];
    }

    /**
     * Extrato de cada conta bancária do mês (ADR 0756). As linhas vêm de erp_bank_statement_lines (importadas pela API
     * do banco ou por OFX, todas, inclusive as ignoradas na conciliação, porque estão no extrato do banco); sem linha
     * importada no mês, entram os movimentos lançados na conta (AP-056), com o aviso de que o extrato não foi importado.
     * @param list<array> $banks resumo das contas do livro (id, name, opening_cents, closing_cents)
     * @return list<array>
     */
    private function bankStatements(User $user, int $condominiumId, array $banks, string $from, string $to): array
    {
        if ($banks === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map(static fn (array $b): int => (int)$b['id'], $banks)));
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $info = $this->pdo->prepare("SELECT id, bank_code, branch, account_number FROM erp_bank_accounts WHERE condominium_id = ? AND id IN ({$marks})");
        $info->execute(array_merge([$condominiumId], $ids));
        $accounts = [];
        foreach ($info->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $accounts[(int)$row['id']] = $row;
        }
        $stmt = $this->pdo->prepare("SELECT bank_account_id, posted_on, memo, amount_cents FROM erp_bank_statement_lines
            WHERE condominium_id = ? AND bank_account_id IN ({$marks}) AND posted_on BETWEEN ? AND ? ORDER BY posted_on, id LIMIT " . (self::MAX_STATEMENT_LINES + 1));
        $stmt->execute(array_merge([$condominiumId], $ids, [$from, $to]));
        $lines = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lines[(int)$row['bank_account_id']][] = ['on_date' => (string)$row['posted_on'], 'description' => (string)($row['memo'] ?? ''), 'amount_cents' => (int)$row['amount_cents']];
        }
        $reports = new ManagementReports($this->pdo, $this->scope);
        $out = [];
        foreach ($banks as $bank) {
            $id = (int)$bank['id'];
            $ledger = [];
            if (($lines[$id] ?? []) === []) {
                try {
                    $ledger = $reports->accountStatement($user, $id, $from, $to)['rows'];
                } catch (\Throwable) {
                    $ledger = [];
                }
            }
            $out[] = self::statement($bank + ['account' => $accounts[$id] ?? []], $lines[$id] ?? [], $ledger);
        }
        return $out;
    }

    /**
     * Extrato de uma conta (regra pura): com linhas do banco, saldo corrido a partir do saldo anterior do livro e a
     * diferença entre o saldo final do banco e o do livro; sem elas, os movimentos lançados (source 'ledger').
     * @param list<array{on_date:string, description:string, amount_cents:int}> $bankLines
     * @param list<array{on_date:string, description:string, amount_cents:int, balance_cents?:int}> $ledger
     */
    public static function statement(array $bank, array $bankLines, array $ledger): array
    {
        $opening = (int)($bank['opening_cents'] ?? 0);
        $source = $bankLines !== [] ? 'bank' : 'ledger';
        $rows = ManagementReports::runningBalance($opening, $source === 'bank' ? $bankLines : $ledger);
        $in = array_sum(array_map(static fn (array $r): int => max(0, (int)$r['amount_cents']), $rows));
        $out = array_sum(array_map(static fn (array $r): int => max(0, -(int)$r['amount_cents']), $rows));
        $closing = $opening + $in - $out;
        $account = $bank['account'] ?? [];
        $number = implode(' · ', array_filter([
            trim((string)($account['bank_code'] ?? '')) !== '' ? 'Banco ' . trim((string)$account['bank_code']) : '',
            trim((string)($account['branch'] ?? '')) !== '' ? 'Agência ' . trim((string)$account['branch']) : '',
            trim((string)($account['account_number'] ?? '')) !== '' ? 'Conta ' . trim((string)$account['account_number']) : '',
        ]));
        return ['id' => (int)($bank['id'] ?? 0), 'name' => (string)($bank['name'] ?? ''), 'number' => $number, 'source' => $source,
            'opening_cents' => $opening, 'in_cents' => $in, 'out_cents' => $out, 'closing_cents' => $closing, 'rows' => $rows,
            'difference_cents' => $source === 'bank' ? $closing - (int)($bank['closing_cents'] ?? $closing) : 0];
    }

    public function html(array $doc, bool $forPdf = false, ?string $back = null): string
    {
        return (new View($this->theme))->render('pages/reports/accountability-document', [
            'doc' => $doc, 'forPdf' => $forPdf, 'back' => $back, 'issuer' => ListDocument::issuer(),
            'logo' => ListDocument::logo(), 'today' => date('d/m/Y'), 'longToday' => self::longDate(date('Y-m-d')),
            'imageSrc' => static fn (array $annex): string => $forPdf ? CashBookDocument::imageData((string)($annex['absolute'] ?? '')) : '',
        ]);
    }

    /**
     * PDF do documento. Os comprovantes em PDF (ADR 0323) entram logo depois da folha da despesa: o dompdf marca em que
     * página cada folha termina (callback begin_frame no marcador data-annex-anchor) e o FPDI junta as páginas. O PDF
     * que o FPDI gratuito não lê (compactado, PDF 1.5+ com object streams) ou protegido fica citado, como antes.
     */
    public function pdf(array $doc): string
    {
        \Source\Support\PdfTime::extend();
        $doc = $this->mergeable($doc);
        $anchors = [];
        $options = new Options();
        $options->set('tempDir', sys_get_temp_dir());
        $options->set('chroot', $this->theme);
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->setCallbacks([['event' => 'begin_frame', 'f' => static function ($frame, $canvas) use (&$anchors): void {
            $node = $frame->get_node();
            if ($node instanceof \DOMElement && $node->hasAttribute('data-annex-anchor')) {
                $anchors[(int)$node->getAttribute('data-annex-anchor')] = $canvas->get_page_number();
            }
        }]]);
        $dompdf->loadHtml($this->html($doc, true), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');   // retrato, "de comprido" (ADR 0652)
        $dompdf->render();
        $files = [];
        foreach ($doc['expenses'] as $line) {
            foreach ($line['annexes'] as $annex) {
                if (($annex['placement'] ?? null) === 'merge' && isset($anchors[(int)$line['seq']])) {
                    $files[$anchors[(int)$line['seq']]][] = (string)($annex['merge_path'] ?? $annex['absolute']);
                }
            }
        }
        ListDocument::footer($dompdf, false, $files === []);
        $pdf = (string)$dompdf->output();
        return $files === [] ? $pdf : self::merge($pdf, $files, ListDocument::issuer()['site']);
    }

    /**
     * Marca como 'merge' os anexos que entram como páginas depois da folha da despesa (ADR 0323 e 0749): todo PDF que o
     * FPDI lê, direto ou pela cópia do PdfAnnexPages ('merge_path'), e toda foto que vem depois de um PDF juntado, para
     * a ordem do lançamento (a conta e logo em seguida o comprovante) valer também em anexos mistos.
     */
    public function mergeable(array $doc): array
    {
        foreach ($doc['expenses'] as $i => $line) {
            $doc['expenses'][$i]['annexes'] = self::arrange($line['annexes'], [PdfAnnexPages::class, 'readablePdf'], [PdfAnnexPages::class, 'jpeg']);
        }
        return $doc;
    }

    /**
     * Regra de montagem dos anexos de uma despesa (pura quando as funções são puras): PDF legível vira 'merge'; foto
     * 'embed' depois do primeiro 'merge' vira 'merge' também (página própria), se o GD conseguir preparar a imagem.
     * @param list<array> $annexes na ordem do lançamento
     * @param callable(string):?string $pdf caminho legível do PDF ou null
     * @param callable(string):?string $image caminho do JPEG da foto ou null
     * @return list<array>
     */
    public static function arrange(array $annexes, callable $pdf, callable $image): array
    {
        $merged = false;
        foreach ($annexes as $j => $annex) {
            $placement = $annex['placement'] ?? null;
            $path = (string)($annex['absolute'] ?? '');
            if ($placement === 'package' && (string)($annex['mime'] ?? '') === 'application/pdf' && ($readable = $pdf($path)) !== null) {
                $annexes[$j]['placement'] = 'merge';
                $annexes[$j]['merge_path'] = $readable;
                $merged = true;
            } elseif ($placement === 'embed' && $merged && ($jpeg = $image($path)) !== null) {
                $annexes[$j]['placement'] = 'merge';
                $annexes[$j]['merge_path'] = $jpeg;
                $annexes[$j]['merge_image'] = true;
            }
        }
        return $annexes;
    }

    public static function readablePdf(string $path): bool
    {
        return PdfAnnexPages::readable($path);
    }

    /**
     * Junta o PDF do dompdf com os comprovantes (regra de montagem): depois da página $after entram as páginas de cada
     * arquivo, no tamanho original. O número da página vai em todas, no lugar do rodapé do dompdf.
     * @param array<int, list<string>> $after página do documento => arquivos que entram depois dela
     */
    public static function merge(string $main, array $after, string $site): string
    {
        $fpdi = new Fpdi();
        $fpdi->SetAutoPageBreak(false);
        $stamp = static function (Fpdi $fpdi, array $size, bool $annex) use ($site): void {
            [$w, $h] = [$size['width'], $size['height']];
            $fpdi->SetTextColor(17, 17, 17);
            $fpdi->SetFont('Helvetica', '', 8);
            if ($annex) {
                // Página do comprovante: faixa branca embaixo para o rodapé não cair em cima do conteúdo.
                $fpdi->SetFillColor(255, 255, 255);
                $fpdi->Rect(0, $h - 12, $w, 12, 'F');
                $fpdi->SetDrawColor(34, 34, 34);
                $fpdi->Line(10.6, $h - 12.7, $w - 10.6, $h - 12.7);
                $fpdi->Text(10.6, $h - 8.5, $site);
            }
            $number = (string)$fpdi->PageNo();
            $fpdi->Text($w - 10.6 - $fpdi->GetStringWidth($number), $h - 8.5, $number);
        };
        $stream = StreamReader::createByString($main);
        $pages = $fpdi->setSourceFile($stream);
        for ($p = 1; $p <= $pages; $p++) {
            $tpl = $fpdi->importPage($p);
            $size = $fpdi->getTemplateSize($tpl);
            $fpdi->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $fpdi->useTemplate($tpl);
            $stamp($fpdi, $size, false);
            foreach ($after[$p] ?? [] as $file) {
                $photo = @getimagesize($file);
                if (is_array($photo) && ($photo[2] ?? 0) === IMAGETYPE_JPEG) {
                    // Foto depois de um PDF (ADR 0749): página A4 própria, com a foto inteira.
                    $box = PdfAnnexPages::fit((int)$photo[0], (int)$photo[1]);
                    $fpdi->AddPage('P', [210, 297]);
                    $fpdi->Image($file, $box['x'], $box['y'], $box['w'], $box['h'], 'JPG');
                    $stamp($fpdi, ['width' => 210.0, 'height' => 297.0], true);
                    continue;
                }
                try {
                    $count = $fpdi->setSourceFile($file);
                    for ($q = 1; $q <= $count; $q++) {
                        $annexTpl = $fpdi->importPage($q);
                        $annexSize = $fpdi->getTemplateSize($annexTpl);
                        $fpdi->AddPage($annexSize['orientation'], [$annexSize['width'], $annexSize['height']]);
                        $fpdi->useTemplate($annexTpl);
                        $stamp($fpdi, $annexSize, true);
                    }
                } catch (\Throwable) {
                    continue;   // conferido no mergeable(); se falhar aqui, o comprovante só fica citado
                }
                $fpdi->setSourceFile($stream);   // volta ao documento principal
            }
        }
        return $fpdi->Output('S');
    }

    /**
     * Quanto de cada despesa saiu das sobras de rateio e do fundo de reserva (revisão de 15/11, colunas do PDF de
     * outubro, ADR 0323). Vem dos lançamentos patrimoniais ligados à despesa (ADR 0169): "usar o fundo" debita 8.2
     * Fundo de reserva (ou subconta) e "usar as sobras" debita 9.1 Resultados acumulados. O estorno credita a mesma
     * conta, então original e estorno se anulam.
     * @param list<array{linked_entry_id:int|string, debit_code:string, credit_code:string, amount_cents:int|string}> $rows
     * @return array<int, array{surplus_cents:int, reserve_cents:int}> por despesa
     */
    public static function fundsByExpense(array $rows): array
    {
        $in = static fn (string $code, string $root): bool => $code === $root || str_starts_with($code, $root . '.');
        $out = [];
        foreach ($rows as $row) {
            $entry = (int)$row['linked_entry_id'];
            $amount = (int)$row['amount_cents'];
            $out[$entry] ??= ['surplus_cents' => 0, 'reserve_cents' => 0];
            foreach (['reserve_cents' => self::RESERVE_CODE, 'surplus_cents' => self::SURPLUS_CODE] as $key => $root) {
                $out[$entry][$key] += ($in((string)$row['debit_code'], $root) ? $amount : 0) - ($in((string)$row['credit_code'], $root) ? $amount : 0);
            }
        }
        return $out;
    }

    /** @param list<array> $expenses @return list<array> as despesas com surplus_cents e reserve_cents */
    private function withFunds(int $condominiumId, array $expenses): array
    {
        $ids = array_values(array_filter(array_map(static fn (array $l): int => (int)($l['entry_id'] ?? 0), $expenses)));
        $funds = [];
        if ($ids !== []) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->pdo->prepare("SELECT pe.linked_entry_id, d.code AS debit_code, c.code AS credit_code, pe.amount_cents
                FROM erp_patrimonial_entries pe
                JOIN erp_chart_accounts d ON d.id = pe.debit_account_id
                JOIN erp_chart_accounts c ON c.id = pe.credit_account_id
                WHERE pe.condominium_id = ? AND pe.linked_entry_id IN ({$marks})");
            $stmt->execute(array_merge([$condominiumId], $ids));
            $funds = self::fundsByExpense($stmt->fetchAll(PDO::FETCH_ASSOC));
        }
        return array_map(static fn (array $l): array => $l + ($funds[(int)($l['entry_id'] ?? 0)] ?? ['surplus_cents' => 0, 'reserve_cents' => 0]), $expenses);
    }

    /** Nome do arquivo (regra pura): prestacao-de-contas-<condomínio>-<AAAA-MM>.pdf */
    public static function filename(array $doc): string
    {
        return 'prestacao-de-contas-' . substr(ListDocument::filename((string)$doc['condominium']['name'], 'pdf', (string)$doc['competence']), 0, -4) . '.pdf';
    }

    /** "2026-11-15" → "domingo, 15 de novembro de 2026" (regra pura). */
    public static function longDate(string $date): string
    {
        $days = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
        $d = new \DateTimeImmutable($date);
        return $days[(int)$d->format('w')] . ', ' . (int)$d->format('j') . ' de ' . explode(' de ', CashBookDocument::monthLabel($d->format('Y-m')))[0] . ' de ' . $d->format('Y');
    }
}

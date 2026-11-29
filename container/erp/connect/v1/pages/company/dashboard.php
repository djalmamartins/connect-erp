<?php
/**
 * Minha empresa › Painel do mês (CN-016, ADR 0703): o financeiro da própria Connect. Entrou, saiu, sobrou,
 * o que falta receber e pagar, por categoria, o que precisa de atenção e os últimos meses. Só leitura;
 * os lançamentos ficam em Entradas e saídas (CN-017). Valores de company_entries (CompanyFinance::summary).
 * @var array $currentPage @var ?array $company @var string $companyCompetence @var ?string $companyError @var bool $canManage
 */
use Source\Controllers\Erp\Connect\CompanyFinanceScreens as Screens;
use Source\Services\Erp\CompanyFinance;

$this->layout('default');
$brl = static fn (?int $cents): string => $cents === null ? 'a confirmar' : ($cents < 0 ? '- ' : '') . 'R$ ' . number_format(abs($cents) / 100, 2, ',', '.');
$day = static fn (?string $v): string => $v ? date('d/m/Y', (int)strtotime($v)) : '—';
$entriesUrl = static fn (array $q = []): string => erp_url(Screens::ENTRIES_ROUTE) . '?' . http_build_query(['competencia' => $companyCompetence] + $q);
$month = Screens::monthLabel($companyCompetence);

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'O dinheiro da própria Connect, separado do dinheiro dos condomínios: quanto entrou, quanto saiu e quanto sobrou no mês.',
    'pageActions' => '<a class="erp-btn" href="' . $this->e($entriesUrl()) . '">Entradas e saídas</a>',
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : 'danger' ?>" role="<?= $ok ? 'status' : 'alert' ?>"><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($companyError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($companyError) ?></div></div>
<?php endif; ?>

<form method="get" action="<?= $this->e(erp_url(Screens::ROUTE)) ?>" class="erp-filters" style="margin-bottom:16px">
    <div class="erp-field erp-field--compact"><label for="company-month">Mês</label><input class="erp-input" type="month" id="company-month" name="competencia" value="<?= $this->e($companyCompetence) ?>" min="2000-01" required></div>
    <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Ver</button></div>
</form>

<?php if ($company === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('trend-up') ?></span><strong>Painel indisponível</strong><p>Sem conexão com o banco de dados, o financeiro da Connect não pode ser lido.</p></div></section>
<?php else: $c = $company; $fees = $c['fees']; $att = $c['attention']; ?>
<div class="erp-grid erp-grid--kpi" data-company-summary>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Entrou', 'value' => $brl((int)$c['in_paid_cents']), 'meta' => $fees['total'] > 0 ? $fees['paid'] . ' de ' . $fees['total'] . ' honorário(s) recebido(s)' : 'Nenhum honorário previsto no mês', 'icon' => 'arrow-down', 'tone' => '', 'trend' => null]]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Saiu', 'value' => $brl((int)$c['out_paid_cents']), 'meta' => 'Contas, impostos e equipe já pagos', 'icon' => 'arrow-up', 'tone' => 'warning', 'trend' => null], 'delay' => 60]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Sobrou', 'value' => $brl((int)$c['result_cents']), 'meta' => $c['margin_percent'] !== null ? number_format((float)$c['margin_percent'], 1, ',', '.') . '% do que entrou' : 'Entrou menos saiu', 'icon' => 'wallet', 'tone' => (int)$c['result_cents'] < 0 ? 'danger' : 'info', 'trend' => null], 'delay' => 120]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Previsto no mês', 'value' => $brl((int)$c['expected_result_cents']), 'meta' => 'Falta receber ' . $brl((int)$c['in_open_cents']) . ' · pagar ' . $brl((int)$c['out_open_cents']), 'icon' => 'calendar', 'tone' => '', 'trend' => null], 'delay' => 180]); ?>
</div>

<div class="erp-grid erp-grid--main" style="margin-top:16px">
    <section class="erp-card" aria-labelledby="company-cat-title">
        <div class="erp-card__head"><div><h2 id="company-cat-title">Por categoria em <?= $this->e($month) ?></h2><p>O previsto do mês e quanto já foi pago ou recebido. Cancelados não entram.</p></div></div>
        <?php if ($c['by_category'] === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('receipt') ?></span><strong>Nada lançado neste mês</strong><p>Cadastre as <a href="<?= $this->e(erp_url(Screens::BILLS_ROUTE)) ?>">contas fixas e impostos</a> e os honorários dos condomínios em Condomínios › Honorários: eles aparecem aqui sozinhos.</p></div>
        <?php else: ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="company-cat-title" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Categoria</th><th scope="col" class="is-num">Previsto</th><th scope="col" class="is-num">Pago / recebido</th><th scope="col" class="is-num">Falta</th></tr></thead>
                <tbody>
                <?php foreach (['in' => 'Entradas', 'out' => 'Saídas'] as $side => $label):
                    $cats = array_filter($c['by_category'], static fn (string $k): bool => in_array($k, $side === 'in' ? ['honorarios', 'receita'] : CompanyFinance::BILL_CATEGORIES, true), ARRAY_FILTER_USE_KEY);
                    if ($cats === []) { continue; } ?>
                    <tr><th scope="rowgroup" colspan="4"><?= $label ?></th></tr>
                    <?php foreach ($cats as $key => $row): ?><tr>
                        <td><a href="<?= $this->e($entriesUrl(['tipo' => $side === 'in' ? 'entradas' : 'saidas'])) ?>"><?= $this->e(CompanyFinance::CATEGORIES[$key]) ?></a> <span class="erp-muted">(<?= (int)$row['count'] ?>)</span></td>
                        <td class="is-num erp-nowrap"><?= $this->e($brl((int)$row['expected_cents'])) ?></td>
                        <td class="is-num erp-nowrap"><?= $this->e($brl((int)$row['paid_cents'])) ?></td>
                        <td class="is-num erp-nowrap"><?= $this->e($brl((int)$row['expected_cents'] - (int)$row['paid_cents'])) ?></td>
                    </tr><?php endforeach; ?>
                    <tr><td><strong>Total de <?= mb_strtolower($label) ?></strong></td><td class="is-num erp-nowrap"><strong><?= $this->e($brl((int)$c[$side . '_expected_cents'])) ?></strong></td><td class="is-num erp-nowrap"><strong><?= $this->e($brl((int)$c[$side . '_paid_cents'])) ?></strong></td><td class="is-num erp-nowrap"><strong><?= $this->e($brl((int)$c[$side . '_open_cents'])) ?></strong></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <aside class="erp-card" aria-labelledby="company-att-title">
        <div class="erp-card__head"><div><h2 id="company-att-title">Precisa de atenção</h2><p>Atrasados, a vencer em 7 dias e contas sem valor.</p></div></div>
        <?php $items = [];
        foreach ($att['overdue'] as $r) { $items[$r['id']] = [$r, 'danger', 'Atrasado desde ' . $day($r['due_date'])]; }
        foreach ($att['no_amount'] as $r) { $items[$r['id']] ??= [$r, 'info', 'Confirmar o valor']; }
        foreach ($att['due_soon'] as $r) { $items[$r['id']] ??= [$r, 'warning', 'Vence ' . $day($r['due_date'])]; } ?>
        <?php if ($items === []): ?>
            <p class="erp-muted">Nada pendente neste mês.</p>
        <?php else: ?>
            <ul class="erp-list" style="list-style:none;margin:0;padding:0;display:grid;gap:10px">
                <?php foreach (array_slice($items, 0, 12, true) as $id => [$r, $tone, $label]): ?>
                    <li style="display:flex;justify-content:space-between;gap:8px;align-items:center">
                        <span><a href="<?= $this->e($entriesUrl(['editar' => $id])) ?>#lancamento"><?= $this->e($r['description']) ?></a><br><span class="erp-muted"><?= $r['direction'] === 'in' ? 'Receber' : 'Pagar' ?> <?= $this->e($brl($r['amount_cents'])) ?></span></span>
                        <span class="erp-badge erp-badge--<?= $tone ?>"><?= $this->e($label) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($items) > 12): ?><p class="erp-muted">E mais <?= count($items) - 12 ?>. Veja em <a href="<?= $this->e($entriesUrl()) ?>">Entradas e saídas</a>.</p><?php endif; ?>
        <?php endif; ?>
    </aside>
</div>

<section class="erp-card" aria-labelledby="company-hist-title" style="margin-top:16px">
    <div class="erp-card__head"><div><h2 id="company-hist-title">Últimos <?= count($c['history']) ?> meses</h2><p>Só o que foi de fato recebido e pago em cada mês.</p></div></div>
    <div class="erp-table-wrap" role="region" aria-labelledby="company-hist-title" tabindex="0"><table class="erp-table">
        <thead><tr><th scope="col">Mês</th><th scope="col" class="is-num">Entrou</th><th scope="col" class="is-num">Saiu</th><th scope="col" class="is-num">Sobrou</th></tr></thead>
        <tbody><?php foreach (array_reverse($c['history']) as $h): ?><tr<?= $h['competence'] === $companyCompetence ? ' class="is-selected"' : '' ?>>
            <td><a href="<?= $this->e(erp_url(Screens::ROUTE) . '?competencia=' . rawurlencode($h['competence'])) ?>"><?= $this->e(Screens::monthLabel($h['competence'])) ?></a></td>
            <td class="is-num erp-nowrap"><?= $this->e($brl($h['in_paid_cents'])) ?></td>
            <td class="is-num erp-nowrap"><?= $this->e($brl($h['out_paid_cents'])) ?></td>
            <td class="is-num erp-nowrap"><?= $h['result_cents'] < 0 ? '<span style="color:var(--erp-danger)">' . $this->e($brl($h['result_cents'])) . '</span>' : $this->e($brl($h['result_cents'])) ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <p class="erp-muted" style="margin-top:8px">É o controle de caixa da Connect, não substitui a contabilidade oficial. A divisão do que sobra entre reserva (capital de giro) e sócios entra na próxima etapa.</p>
</section>
<?php endif; ?>

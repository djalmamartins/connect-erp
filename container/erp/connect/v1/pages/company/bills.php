<?php
/**
 * Minha empresa › Contas fixas e impostos (CN-018, ADR 0703): água, luz, telefone, aluguel, folha e impostos da
 * Connect, cadastrados uma vez. Cada conta ativa vira a conta do mês em Entradas e saídas (CN-017) no mês em que
 * vence; a de valor que varia nasce sem valor, para confirmar. ?nova=1 abre o cadastro e ?editar={id} a conta.
 * Gravar é POST com CSRF (CompanyFinanceScreens::saveBill).
 * @var array $currentPage @var ?list<array> $companyBills @var ?array $companyBill @var bool $companyBillNew
 * @var ?string $companyError @var bool $canManage
 */
use Source\Controllers\Erp\Connect\CompanyFinanceScreens as Screens;
use Source\Services\Erp\CompanyFinance;

$this->layout('default');
$route = erp_url(Screens::BILLS_ROUTE);
$brl = static fn (?int $cents): string => $cents === null ? '—' : 'R$ ' . number_format($cents / 100, 2, ',', '.');
$rows = $companyBills ?? [];
$active = array_filter($rows, static fn (array $b): bool => $b['status'] === 'active');
$monthly = array_sum(array_map(static fn (array $b): int => $b['variable_amount'] ? 0 : (int)$b['amount_cents'], $active));
$form = $canManage && ($companyBillNew || $companyBill !== null);
$b = $companyBill;

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Cadastre uma vez o que a Connect paga todo mês. Cada conta aparece sozinha em Entradas e saídas no mês em que vence.',
    'pageActions' => $canManage ? '<a class="erp-btn erp-btn--primary" href="' . $this->e($route . '?nova=1') . '#conta">' . $icon('plus', 'erp-icon--sm') . 'Nova conta fixa</a>' : '',
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>"><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($companyError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($companyError) ?></div></div>
<?php endif; ?>

<?php if ($companyBills === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('repeat') ?></span><strong>Contas fixas indisponíveis</strong><p>Sem conexão com o banco de dados, as contas da Connect não podem ser lidas.</p></div></section>
<?php else: ?>
<div class="erp-grid erp-grid--3">
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Contas ativas', 'value' => (string)count($active), 'meta' => count($rows) - count($active) . ' pausada(s)', 'icon' => 'repeat', 'tone' => '', 'trend' => null]]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Fixo por mês', 'value' => $brl($monthly), 'meta' => 'Soma das contas de valor fixo', 'icon' => 'wallet', 'tone' => '', 'trend' => null], 'delay' => 60]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Valor que varia', 'value' => (string)count(array_filter($active, static fn (array $x): bool => $x['variable_amount'])), 'meta' => 'Confirmar o valor todo mês', 'icon' => 'info', 'tone' => 'info', 'trend' => null], 'delay' => 120]); ?>
</div>

<div class="erp-grid<?= $form || $b !== null ? ' erp-grid--main' : '' ?>" style="margin-top:16px">
    <section class="erp-card" aria-labelledby="bills-title">
        <div class="erp-card__head"><div><h2 id="bills-title">Contas cadastradas</h2><p>Impostos primeiro, depois as contas da casa, a equipe e os serviços.</p></div></div>
        <?php if ($rows === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('repeat') ?></span><strong>Nenhuma conta fixa ainda</strong><p>Comece pelas contas que chegam todo mês: aluguel, Cemig, Copasa, telefone, contador e os impostos da Connect.</p></div>
        <?php else: ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="bills-title" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Conta</th><th scope="col" class="is-num">Valor</th><th scope="col">Vence</th><th scope="col">Forma</th><th scope="col">Situação</th><th scope="col" class="is-num">Ações</th></tr></thead>
                <tbody><?php foreach ($rows as $r): ?><tr<?= ($b['id'] ?? null) === $r['id'] ? ' class="is-selected"' : '' ?>>
                    <td><strong><?= $this->e($r['name']) ?></strong><br><span class="erp-muted"><?= $this->e(CompanyFinance::CATEGORIES[$r['category']] ?? $r['category']) ?> · desde <?= $this->e(Screens::monthLabel($r['starts_on'])) ?><?= $r['ends_on'] !== null ? ' até ' . $this->e(Screens::monthLabel($r['ends_on'])) : '' ?></span></td>
                    <td class="is-num erp-nowrap"><?= $r['variable_amount'] ? '<span class="erp-muted">varia</span>' . ($r['amount_cents'] !== null ? '<br><span class="erp-muted">cerca de ' . $this->e($brl($r['amount_cents'])) . '</span>' : '') : $this->e($brl($r['amount_cents'])) ?></td>
                    <td class="erp-nowrap">dia <?= (int)$r['due_day'] ?></td>
                    <td><?= $this->e(CompanyFinance::PAYMENT_METHODS[$r['payment_method']] ?? $r['payment_method']) ?></td>
                    <td><span class="erp-badge erp-badge--<?= $r['status'] === 'active' ? 'success' : 'plain' ?>"><?= $this->e(CompanyFinance::BILL_STATUSES[$r['status']]) ?></span></td>
                    <td class="is-num"><a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '?editar=' . (int)$r['id']) ?>#conta" aria-label="Abrir <?= $this->e($r['name']) ?>">Abrir</a></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <?php if ($form): ?>
        <aside class="erp-card" id="conta" tabindex="-1" aria-labelledby="bill-form-title">
            <div class="erp-card__head"><div><h2 id="bill-form-title"><?= $b === null ? 'Nova conta fixa' : $this->e($b['name']) ?></h2><p><?= $b === null ? 'Ela aparece em Entradas e saídas a partir do primeiro mês.' : 'Mudanças valem para as contas em aberto deste mês em diante.' ?></p></div></div>
            <form method="post" action="<?= $this->e($route . ($b !== null ? '/' . (int)$b['id'] : '')) ?>" class="erp-form">
                <?= csrf_input() ?>
                <div class="erp-form__grid">
                    <div class="erp-field"><label for="bill-name">Nome</label><input class="erp-input" id="bill-name" name="name" required minlength="3" maxlength="120" list="bill-suggestions" value="<?= $this->e($b['name'] ?? '') ?>" placeholder="Ex.: Energia (Cemig)">
                        <datalist id="bill-suggestions"><?php foreach (CompanyFinance::SUGGESTIONS as $s): ?><option value="<?= $this->e($s) ?>"></option><?php endforeach; ?></datalist></div>
                    <div class="erp-field"><label for="bill-category">Categoria</label><select class="erp-select" id="bill-category" name="category" required><?php foreach (CompanyFinance::BILL_CATEGORIES as $key): ?><option value="<?= $key ?>"<?= ($b['category'] ?? 'casa') === $key ? ' selected' : '' ?>><?= $this->e(CompanyFinance::CATEGORIES[$key]) ?></option><?php endforeach; ?></select></div>
                    <div class="erp-field"><label for="bill-amount">Valor de todo mês (R$)</label><input data-erp-money class="erp-input" id="bill-amount" name="amount" inputmode="decimal" placeholder="0,00" value="<?= $b !== null && $b['amount_cents'] !== null ? $this->e(number_format($b['amount_cents'] / 100, 2, ',', '.')) : '' ?>"></div>
                    <div class="erp-field"><label class="erp-check"><input type="checkbox" name="variable_amount" value="1"<?= !empty($b['variable_amount']) ? ' checked' : '' ?>> O valor varia (luz, água)</label></div>
                    <div class="erp-field"><label for="bill-due">Dia de vencimento</label><input class="erp-input" type="number" id="bill-due" name="due_day" min="1" max="31" required value="<?= (int)($b['due_day'] ?? 10) ?>"></div>
                    <div class="erp-field"><label for="bill-method">Forma de pagamento</label><select class="erp-select" id="bill-method" name="payment_method"><?php foreach (CompanyFinance::PAYMENT_METHODS as $key => $label): ?><option value="<?= $key ?>"<?= ($b['payment_method'] ?? 'boleto') === $key ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
                    <div class="erp-field"><label for="bill-start">Primeiro mês</label><input class="erp-input" type="month" id="bill-start" name="starts_on" required min="2000-01" value="<?= $this->e($b['starts_on'] ?? date('Y-m')) ?>"></div>
                    <div class="erp-field"><label for="bill-end">Último mês (opcional)</label><input class="erp-input" type="month" id="bill-end" name="ends_on" min="2000-01" value="<?= $this->e($b['ends_on'] ?? '') ?>"></div>
                    <div class="erp-field"><label for="bill-status">Situação</label><select class="erp-select" id="bill-status" name="status"><?php foreach (CompanyFinance::BILL_STATUSES as $key => $label): ?><option value="<?= $key ?>"<?= ($b['status'] ?? 'active') === $key ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="erp-field"><label for="bill-notes">Observações</label><textarea class="erp-textarea" id="bill-notes" name="notes" maxlength="500" rows="2" placeholder="Ex.: código do cliente, quem recebe a guia"><?= $this->e($b['notes'] ?? '') ?></textarea></div>
                <p class="erp-muted">Valor que varia: a conta nasce sem valor, para confirmar quando a fatura chegar. Dia 29, 30 ou 31 cai no último dia dos meses curtos.</p>
                <div class="erp-form__actions"><a class="erp-btn" href="<?= $this->e($route) ?>">Fechar</a><button type="submit" class="erp-btn erp-btn--primary"><?= $b === null ? 'Cadastrar conta' : 'Salvar conta' ?></button></div>
            </form>
        </aside>
    <?php elseif ($b !== null): ?>
        <aside class="erp-card" id="conta" tabindex="-1" aria-labelledby="bill-view-title">
            <div class="erp-card__head"><div><h2 id="bill-view-title"><?= $this->e($b['name']) ?></h2></div></div>
            <p><?= $b['variable_amount'] ? 'Valor que varia' : $this->e($brl($b['amount_cents'])) . ' por mês' ?>, vence dia <?= (int)$b['due_day'] ?>, <?= $this->e(mb_strtolower(CompanyFinance::PAYMENT_METHODS[$b['payment_method']] ?? '')) ?>.</p>
            <?php if ($b['notes'] !== null): ?><p class="erp-muted"><?= $this->e($b['notes']) ?></p><?php endif; ?>
        </aside>
    <?php endif; ?>
</div>
<?php endif; ?>

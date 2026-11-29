<?php
/**
 * Minha empresa › Entradas e saídas (CN-017, ADR 0703): os lançamentos do mês da Connect. Honorários e contas
 * fixas aparecem sozinhos; outras receitas e despesas entram por "+ Entrada" (verde) / "+ Saída" (vermelho claro) (?novo=).
 * Saída com "Repetir todo mês" vira conta fixa (ADR 0709); mudar o lançamento de um mês vale só para aquele mês.
 * ?editar={id} abre o lançamento para confirmar o valor, mudar o vencimento, pagar, desfazer ou cancelar.
 * Toda ação é POST com CSRF (CompanyFinanceScreens); o mês e o filtro voltam por back_competence/back_type.
 * @var array $currentPage @var ?list<array> $companyEntries @var string $companyCompetence @var string $companyType
 * @var ?array $companyEditing @var ?string $companyNew @var ?string $companyError @var bool $canManage
 */
use Source\Controllers\Erp\Connect\CompanyFinanceScreens as Screens;
use Source\Services\Erp\CompanyFinance;

$this->layout('default');
$route = erp_url(Screens::ENTRIES_ROUTE);
$brl = static fn (?int $cents): string => $cents === null ? 'a confirmar' : 'R$ ' . number_format($cents / 100, 2, ',', '.');
$money = static fn (?int $cents): string => $cents === null ? '' : number_format($cents / 100, 2, ',', '.');
$day = static fn (?string $v): string => $v ? date('d/m/Y', (int)strtotime($v)) : '—';
$today = date('Y-m-d');
$url = static fn (array $q = []): string => $route . '?' . http_build_query(array_filter(['competencia' => $companyCompetence, 'tipo' => $companyType] + $q, static fn ($v): bool => $v !== '' && $v !== null));
$back = '<input type="hidden" name="back_competence" value="' . $this->e($companyCompetence) . '"><input type="hidden" name="back_type" value="' . $this->e($companyType) . '">';
$tones = ['open' => 'warning', 'paid' => 'success', 'cancelled' => 'plain'];
$rows = $companyEntries ?? [];
$visible = array_filter($rows, static fn (array $r): bool => $r['status'] !== 'cancelled');
$sum = static fn (string $dir, ?string $status = null): int => array_sum(array_map(static fn (array $r): int => (int)$r['amount_cents'],
    array_filter($visible, static fn (array $r): bool => $r['direction'] === $dir && ($status === null || $r['status'] === $status))));
$statusLabel = static fn (array $r): string => $r['status'] === 'paid' ? ($r['direction'] === 'in' ? 'Recebido' : 'Pago') : CompanyFinance::STATUSES[$r['status']];

$actions = $canManage ? '<a class="erp-btn erp-btn--income" href="' . $this->e($url(['novo' => 'entrada'])) . '#lancamento">' . $icon('plus', 'erp-icon--sm') . 'Entrada</a> <a class="erp-btn erp-btn--expense" href="' . $this->e($url(['novo' => 'saida'])) . '#lancamento">' . $icon('plus', 'erp-icon--sm') . 'Saída</a>' : '';
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Os honorários dos condomínios e as contas fixas aparecem aqui sozinhos todo mês. Confirme o valor, marque o que foi pago ou recebido e lance o que for avulso.',
    'pageActions' => $actions,
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>"><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($companyError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($companyError) ?></div></div>
<?php endif; ?>

<?php if ($companyEntries === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('receipt') ?></span><strong>Lançamentos indisponíveis</strong><p>Sem conexão com o banco de dados, o financeiro da Connect não pode ser lido.</p></div></section>
<?php else: ?>
<div class="erp-grid erp-grid--3">
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Entradas do mês', 'value' => $brl($sum('in')), 'meta' => 'Recebido ' . $brl($sum('in', 'paid')), 'icon' => 'arrow-down', 'tone' => '', 'trend' => null]]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Saídas do mês', 'value' => $brl($sum('out')), 'meta' => 'Pago ' . $brl($sum('out', 'paid')), 'icon' => 'arrow-up', 'tone' => 'warning', 'trend' => null], 'delay' => 60]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Sem valor', 'value' => (string)count(array_filter($visible, static fn (array $r): bool => $r['amount_cents'] === null)), 'meta' => 'Contas para confirmar o valor', 'icon' => 'info', 'tone' => 'info', 'trend' => null], 'delay' => 120]); ?>
</div>

<div class="erp-grid<?= ($companyEditing !== null || $companyNew !== null) ? ' erp-grid--main' : '' ?>" style="margin-top:16px">
    <section class="erp-card" aria-labelledby="entries-title">
        <div class="erp-card__head">
            <div><h2 id="entries-title"><?= $this->e(Screens::monthLabel($companyCompetence)) ?></h2>
                <p><a href="<?= $this->e($url(['tipo' => null])) ?>"<?= $companyType === '' ? ' aria-current="page"' : '' ?>>Tudo</a> · <a href="<?= $this->e($url(['tipo' => 'entradas'])) ?>"<?= $companyType === 'entradas' ? ' aria-current="page"' : '' ?>>Entradas</a> · <a href="<?= $this->e($url(['tipo' => 'saidas'])) ?>"<?= $companyType === 'saidas' ? ' aria-current="page"' : '' ?>>Saídas</a></p></div>
            <form method="get" action="<?= $this->e($route) ?>" class="erp-filters">
                <?php if ($companyType !== ''): ?><input type="hidden" name="tipo" value="<?= $this->e($companyType) ?>"><?php endif; ?>
                <div class="erp-field erp-field--compact"><label for="entries-month">Mês</label><input class="erp-input" type="month" id="entries-month" name="competencia" value="<?= $this->e($companyCompetence) ?>" min="2000-01" required></div>
                <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Ver</button></div>
            </form>
        </div>
        <?php if ($rows === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('receipt') ?></span><strong>Nenhum lançamento neste mês</strong><p>Cadastre as <a href="<?= $this->e(erp_url(Screens::BILLS_ROUTE)) ?>">contas fixas e impostos</a>: elas aparecem aqui todo mês. Os meses além do próximo só ganham as contas quando chegarem perto.</p></div>
        <?php else: ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="entries-title" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Vence</th><th scope="col">Descrição</th><th scope="col" class="is-num">Valor</th><th scope="col">Situação</th><th scope="col" class="is-num">Ações</th></tr></thead>
                <tbody><?php foreach ($rows as $r): $id = (int)$r['id']; $late = $r['status'] === 'open' && $r['due_date'] < $today; ?><tr<?= ($companyEditing['id'] ?? null) === $id ? ' class="is-selected"' : '' ?>>
                    <td class="erp-nowrap"><?= $this->e($day($r['due_date'])) ?></td>
                    <td><strong><?= $this->e($r['description']) ?></strong><br><span class="erp-muted"><?= $r['direction'] === 'in' ? 'Entrada' : 'Saída' ?> · <?= $this->e(CompanyFinance::CATEGORIES[$r['category']] ?? $r['category']) ?><?= $r['origin'] === 'bill' ? ' · conta fixa' : ($r['origin'] === 'fee' ? ' · contrato de honorários' : '') ?></span></td>
                    <td class="is-num erp-nowrap"><?= $r['direction'] === 'out' && $r['amount_cents'] !== null ? '- ' : '' ?><?= $this->e($brl($r['amount_cents'])) ?></td>
                    <td><span class="erp-badge erp-badge--<?= $late ? 'danger' : $tones[$r['status']] ?>"><?= $this->e($late ? 'Atrasado' : $statusLabel($r)) ?></span><?php if ($r['paid_on'] !== null): ?><br><span class="erp-muted">em <?= $this->e($day($r['paid_on'])) ?></span><?php endif; ?></td>
                    <td class="is-num"><div class="erp-table__actions">
                        <a class="erp-btn erp-btn--sm" href="<?= $this->e($url(['editar' => $id])) ?>#lancamento" aria-label="Abrir <?= $this->e($r['description']) ?>">Abrir</a>
                        <?php if ($canManage && $r['status'] === 'open' && $r['amount_cents'] !== null): ?>
                            <form method="post" action="<?= $this->e($route . '/' . $id . '/pagar') ?>" data-erp-confirm="Marcar <?= $this->e($r['description']) ?> (<?= $this->e($brl($r['amount_cents'])) ?>) como <?= $r['direction'] === 'in' ? 'recebido' : 'pago' ?> hoje?" data-confirm-undo="sim" data-confirm-undo-text="Dá para desfazer o pagamento depois."><?= csrf_input() ?><?= $back ?><input type="hidden" name="paid_on" value="<?= $this->e($today) ?>"><button type="submit" class="erp-btn erp-btn--sm erp-btn--primary"><?= $r['direction'] === 'in' ? 'Recebido' : 'Pago' ?></button></form>
                        <?php endif; ?>
                    </div></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <?php if ($companyNew !== null): $dir = $companyNew === 'entrada' ? 'in' : 'out'; ?>
        <aside class="erp-card" id="lancamento" tabindex="-1" aria-labelledby="entry-new-title">
            <div class="erp-card__head"><div><h2 id="entry-new-title"><?= $dir === 'in' ? 'Nova entrada' : 'Nova saída' ?></h2><p><?= $dir === 'in' ? 'Uma receita além dos honorários (assessoria, serviço extra).' : 'Uma despesa da Connect. Marque Repetir todo mês para salário, impostos, aluguel e contas da casa.' ?></p></div></div>
            <form method="post" action="<?= $this->e($route) ?>" class="erp-form">
                <?= csrf_input() ?><?= $back ?><input type="hidden" name="direction" value="<?= $dir ?>">
                <div class="erp-form__grid">
                    <div class="erp-field"><label for="entry-category">Categoria</label><select class="erp-select" id="entry-category" name="category"><?php foreach (CompanyFinance::MANUAL_CATEGORIES[$dir] as $key): ?><option value="<?= $key ?>"><?= $this->e(CompanyFinance::CATEGORIES[$key]) ?></option><?php endforeach; ?></select></div>
                    <div class="erp-field"><label for="entry-description">Descrição</label><input class="erp-input" id="entry-description" name="description" required minlength="3" maxlength="160"<?= $dir === 'out' ? ' list="entry-suggestions" placeholder="Ex.: Condomínio do escritório"' : '' ?>>
                        <?php if ($dir === 'out'): ?><datalist id="entry-suggestions"><?php foreach (CompanyFinance::SUGGESTIONS as $s): ?><option value="<?= $this->e($s) ?>"></option><?php endforeach; ?></datalist><?php endif; ?></div>
                    <div class="erp-field"><label for="entry-amount">Valor (R$)</label><input data-erp-money class="erp-input" id="entry-amount" name="amount" inputmode="decimal" required placeholder="0,00"></div>
                    <div class="erp-field"><label for="entry-due">Vencimento</label><input class="erp-input" type="date" id="entry-due" name="due_date" required value="<?= $this->e(substr($today, 0, 7) === $companyCompetence ? $today : $companyCompetence . '-01') ?>"></div>
                    <div class="erp-field"><label for="entry-method">Forma de pagamento</label><select class="erp-select" id="entry-method" name="payment_method"><option value="">—</option><?php foreach (CompanyFinance::PAYMENT_METHODS as $key => $label): ?><option value="<?= $key ?>"><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
                    <div class="erp-field"><label class="erp-check"><input type="checkbox" name="paid" value="1"> Já foi <?= $dir === 'in' ? 'recebido' : 'pago' ?> (no vencimento)</label></div>
                    <?php if ($dir === 'out'): ?>
                        <div class="erp-field"><label class="erp-check"><input type="checkbox" name="repeat" value="1"> Repetir todo mês, no mesmo dia</label></div>
                        <div class="erp-field"><label class="erp-check"><input type="checkbox" name="variable_amount" value="1"> O valor muda de um mês para o outro (luz, água)</label></div>
                    <?php endif; ?>
                </div>
                <?php if ($dir === 'out'): ?><p class="erp-muted">Ao repetir, os próximos meses aparecem sozinhos. Se o valor de um mês mudar (um imposto maior, por exemplo), abra o lançamento daquele mês e mude só ele. Para mudar todos os meses, use <a href="<?= $this->e(erp_url(Screens::BILLS_ROUTE)) ?>">Contas fixas e impostos</a>.</p><?php endif; ?>
                <div class="erp-field"><label for="entry-notes">Observações</label><textarea class="erp-textarea" id="entry-notes" name="notes" maxlength="500" rows="2"></textarea></div>
                <div class="erp-form__actions"><a class="erp-btn" href="<?= $this->e($url()) ?>">Fechar</a><button type="submit" class="erp-btn erp-btn--primary">Lançar</button></div>
            </form>
        </aside>
    <?php elseif ($companyEditing !== null): $e = $companyEditing; $eid = (int)$e['id']; $open = $e['status'] === 'open'; ?>
        <aside class="erp-card" id="lancamento" tabindex="-1" aria-labelledby="entry-edit-title">
            <div class="erp-card__head"><div><h2 id="entry-edit-title"><?= $this->e($e['description']) ?></h2><p><?= $e['direction'] === 'in' ? 'Entrada' : 'Saída' ?> · <?= $this->e(CompanyFinance::CATEGORIES[$e['category']] ?? $e['category']) ?> · <span class="erp-badge erp-badge--<?= $tones[$e['status']] ?>"><?= $this->e($statusLabel($e)) ?></span></p></div></div>
            <?php if ($e['origin'] === 'fee'): ?><p class="erp-muted">Vem do contrato de honorários<?= $e['condominium_name'] !== null ? ' de ' . $this->e($e['condominium_name']) : '' ?>. O valor acompanha o contrato enquanto estiver em aberto: para mudar, ajuste em <a href="<?= $this->e(erp_url('/condominios/honorarios')) ?>">Condomínios › Honorários</a>.</p><?php endif; ?>
            <?php if ($e['origin'] === 'bill'): ?><p class="erp-muted">Vem de uma <a href="<?= $this->e(erp_url(Screens::BILLS_ROUTE) . '?editar=' . (int)$e['bill_id']) ?>#conta">conta fixa</a>. Mudar aqui vale só para este mês.<?= !empty($e['adjusted']) ? ' <span class="erp-badge erp-badge--info">Mudado só neste mês</span>' : '' ?></p><?php endif; ?>
            <?php if ($e['status'] === 'cancelled'): ?><p>Cancelado<?= $e['cancel_reason'] !== null ? ': ' . $this->e($e['cancel_reason']) : '' ?>.</p><?php endif; ?>
            <?php if ($canManage && $open): ?>
                <form method="post" action="<?= $this->e($route . '/' . $eid) ?>" class="erp-form">
                    <?= csrf_input() ?><?= $back ?>
                    <div class="erp-form__grid">
                        <div class="erp-field"><label for="edit-amount">Valor (R$)</label><input data-erp-money class="erp-input" id="edit-amount" name="amount" inputmode="decimal" placeholder="a confirmar" value="<?= $this->e($money($e['amount_cents'])) ?>"<?= $e['origin'] === 'fee' ? ' readonly' : '' ?>></div>
                        <div class="erp-field"><label for="edit-due">Vencimento</label><input class="erp-input" type="date" id="edit-due" name="due_date" required value="<?= $this->e($e['due_date']) ?>"></div>
                        <div class="erp-field"><label for="edit-description">Descrição</label><input class="erp-input" id="edit-description" name="description" required minlength="3" maxlength="160" value="<?= $this->e($e['description']) ?>"></div>
                        <div class="erp-field"><label for="edit-method">Forma de pagamento</label><select class="erp-select" id="edit-method" name="payment_method"><option value="">—</option><?php foreach (CompanyFinance::PAYMENT_METHODS as $key => $label): ?><option value="<?= $key ?>"<?= $e['payment_method'] === $key ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div class="erp-field"><label for="edit-notes">Observações</label><textarea class="erp-textarea" id="edit-notes" name="notes" maxlength="500" rows="2"><?= $this->e($e['notes'] ?? '') ?></textarea></div>
                    <div class="erp-form__actions"><button type="submit" class="erp-btn">Salvar</button></div>
                </form>
                <h3 style="margin-top:16px">Marcar como <?= $e['direction'] === 'in' ? 'recebido' : 'pago' ?></h3>
                <form method="post" action="<?= $this->e($route . '/' . $eid . '/pagar') ?>" class="erp-form">
                    <?= csrf_input() ?><?= $back ?>
                    <div class="erp-form__grid">
                        <div class="erp-field"><label for="pay-date">Data</label><input class="erp-input" type="date" id="pay-date" name="paid_on" required max="<?= $this->e($today) ?>" value="<?= $this->e($today) ?>"></div>
                        <div class="erp-field"><label for="pay-amount">Valor <?= $e['direction'] === 'in' ? 'recebido' : 'pago' ?> (R$)</label><input data-erp-money class="erp-input" id="pay-amount" name="amount" inputmode="decimal" required value="<?= $this->e($money($e['amount_cents'])) ?>"></div>
                    </div>
                    <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $e['direction'] === 'in' ? 'Registrar recebimento' : 'Registrar pagamento' ?></button></div>
                </form>
                <h3 style="margin-top:16px">Cancelar</h3>
                <form method="post" action="<?= $this->e($route . '/' . $eid . '/cancelar') ?>" class="erp-form" data-erp-confirm="Cancelar <?= $this->e($e['description']) ?>?" data-confirm-undo="nao" data-confirm-undo-text="<?= $e['origin'] === 'manual' ? 'Para voltar, lance de novo.' : 'Ele não volta a aparecer neste mês.' ?>">
                    <?= csrf_input() ?><?= $back ?>
                    <div class="erp-field"><label for="cancel-reason">Motivo</label><input class="erp-input" id="cancel-reason" name="reason" required minlength="3" maxlength="255" placeholder="Ex.: conta paga em outro mês"></div>
                    <div class="erp-form__actions"><button type="submit" class="erp-btn">Cancelar lançamento</button></div>
                </form>
            <?php else: ?>
                <p><?= $this->e($brl($e['amount_cents'])) ?>, vence em <?= $this->e($day($e['due_date'])) ?><?= $e['paid_on'] !== null ? ', ' . ($e['direction'] === 'in' ? 'recebido' : 'pago') . ' em ' . $this->e($day($e['paid_on'])) : '' ?>.</p>
                <?php if ($e['notes'] !== null): ?><p class="erp-muted"><?= $this->e($e['notes']) ?></p><?php endif; ?>
                <?php if ($canManage && $e['status'] === 'paid'): ?>
                    <form method="post" action="<?= $this->e($route . '/' . $eid . '/desfazer') ?>" data-erp-confirm="Desfazer o <?= $e['direction'] === 'in' ? 'recebimento' : 'pagamento' ?> de <?= $this->e($e['description']) ?>?" data-confirm-undo="sim" data-confirm-undo-text="Ele volta para em aberto, com o mesmo valor."><?= csrf_input() ?><?= $back ?><button type="submit" class="erp-btn">Desfazer <?= $e['direction'] === 'in' ? 'recebimento' : 'pagamento' ?></button></form>
                <?php endif; ?>
            <?php endif; ?>
            <p style="margin-top:12px"><a href="<?= $this->e($url()) ?>">Fechar</a></p>
        </aside>
    <?php endif; ?>
</div>
<?php endif; ?>

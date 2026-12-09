<?php
/**
 * Férias dos funcionários (CN-027, ADR 0809): período aquisitivo, concessivo e vencimento de cada funcionário do
 * condomínio da barra superior (ou de todos do escopo), as férias marcadas e o que falta — marcar, avisar (30 dias antes,
 * CLT art. 135) e pagar (2 dias antes, art. 145). Ações em POST com CSRF (VacationScreens).
 * @var array $currentPage @var ?int $vacationCondo @var ?array $vacationData @var ?string $vacationError
 * @var ?array $vacationForm @var bool $canManage
 */
use Source\Services\Erp\EmployeeVacationRules as Rules;

$this->layout('default');
$route = erp_url($currentPage['route']);
$br = static fn (?string $d): string => $d ? date('d/m/Y', (int)strtotime($d)) : '—';
$today = $vacationData['today'] ?? date('Y-m-d');
$employees = $vacationData['employees'] ?? [];
$summary = $vacationData['summary'] ?? [];
$allCondos = $vacationCondo === null;

// Formulário de marcar aberto pela URL: confere se o funcionário e o período estão na lista.
$formEmployee = null;
$formPeriod = null;
if ($vacationForm !== null && $canManage) {
    foreach ($employees as $e) {
        if ($e['id'] === $vacationForm['employee_id']) {
            foreach ($e['periods'] as $p) {
                if ($p['accrual_start'] === $vacationForm['accrual_start'] && $p['remaining_days'] > 0) {
                    [$formEmployee, $formPeriod] = [$e, $p];
                }
            }
        }
    }
}
$vacations = [];
foreach ($employees as $e) {
    foreach ($e['vacations'] as $v) {
        $vacations[] = $v + ['employee_name' => $e['name'], 'condominium' => $e['condominium']];
    }
}
$upcoming = array_values(array_filter($vacations, static fn (array $v): bool => $v['ends_on'] >= $today));
usort($upcoming, static fn (array $a, array $b): int => strcmp($a['starts_on'], $b['starts_on']));
$past = array_slice(array_values(array_filter($vacations, static fn (array $v): bool => $v['ends_on'] < $today)), 0, 20);

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Férias dos funcionários dos condomínios pela CLT: quando cada um ganha o direito, até quando precisa tirar e o que falta fazer. O Meu Dia do Financeiro avisa 45 dias antes, para entregar o aviso ao funcionário com 30 dias de antecedência.',
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>" data-vacation-flash><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($vacationError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($vacationError) ?></div></div>
<?php endif; ?>

<?php if ($vacationData !== null): ?>
<section class="erp-grid erp-grid--kpi" aria-label="Resumo das férias">
    <?php foreach ([
        ['Funcionários', (string)($summary['employees'] ?? 0), $allCondos ? 'em todos os condomínios' : 'neste condomínio', 'users', ''],
        ['Vencem logo', (string)($summary['due_soon'] ?? 0), 'marcar em até 45 dias', 'clock', ($summary['due_soon'] ?? 0) > 0 ? 'warning' : ''],
        ['Vencidas', (string)($summary['expired'] ?? 0), 'pagas em dobro (art. 137)', 'alert', ($summary['expired'] ?? 0) > 0 ? 'danger' : ''],
        ['Aviso ou pagamento', (string)(($summary['notice_pending'] ?? 0) + ($summary['payment_pending'] ?? 0)), 'pendentes nas férias marcadas', 'calendar', ''],
    ] as $i => [$label, $value, $meta, $kpiIcon, $tone]): ?>
        <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => $label, 'value' => $value, 'meta' => $meta, 'icon' => $kpiIcon, 'tone' => $tone, 'trend' => null], 'delay' => $i * 60]); ?>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($formEmployee !== null): $p = $formPeriod; $first = $p['parts'] === 0; ?>
<section class="erp-card" id="marcar" tabindex="-1" aria-labelledby="vacation-form-title" data-vacation-form>
    <div class="erp-card__head"><div><h2 id="vacation-form-title">Marcar férias de <?= $this->e($formEmployee['name']) ?></h2>
        <p>Período aquisitivo de <?= $this->e($br($p['accrual_start'])) ?> a <?= $this->e($br($p['accrual_end'])) ?>. As férias têm que acabar até <?= $this->e($br($p['concessive_end'])) ?>; o que passar disso é pago em dobro. Faltam <strong><?= (int)$p['remaining_days'] ?> dias</strong>.</p></div></div>
    <form method="post" action="<?= $this->e($route . '/marcar') ?>" class="erp-form"><?= csrf_input() ?>
        <input type="hidden" name="funcionario" value="<?= (int)$formEmployee['id'] ?>"><input type="hidden" name="periodo" value="<?= $this->e($p['accrual_start']) ?>">
        <div class="erp-form__grid">
            <label class="erp-field erp-col-4"><span>Começa em</span><input class="erp-input" type="date" name="inicio" required min="<?= $this->e(date('Y-m-d', (int)strtotime($p['accrual_end'] . ' +1 day'))) ?>"></label>
            <label class="erp-field erp-col-4"><span>Dias de descanso</span><input class="erp-input" type="number" name="dias" required min="<?= Rules::MIN_PART ?>" max="<?= (int)$p['remaining_days'] ?>" value="<?= (int)$p['remaining_days'] ?>"></label>
            <?php if ($first): ?>
                <label class="erp-field erp-col-4"><span>Faltas sem justificativa no período</span><input class="erp-input" type="number" name="faltas" min="0" max="<?= Rules::MAX_ABSENCES ?>" value="0"><small class="erp-field__hint">Mais de 5 diminui os dias (CLT art. 130).</small></label>
                <label class="erp-field erp-col-4"><span>Dias vendidos (abono)</span><input class="erp-input" type="number" name="vender" min="0" max="<?= Rules::maxSoldDays((int)$p['entitled_days']) ?>" value="0"><small class="erp-field__hint">Até 1/3 dos dias, se o funcionário pedir.</small></label>
            <?php endif; ?>
            <label class="erp-field erp-col-<?= $first ? '8' : '4' ?>"><span>Observação</span><input class="erp-input" name="obs" maxlength="255" placeholder="Ex.: combinado com o síndico; cobertura pelo folguista"></label>
        </div>
        <p class="erp-field__hint">Dá para dividir em até 3 partes: uma com pelo menos 14 dias e as outras com pelo menos 5. Evite começar na sexta, no sábado ou na véspera de feriado (art. 134 §3º).</p>
        <div class="erp-form__actions"><a class="erp-btn erp-btn--ghost" href="<?= $this->e($route) ?>">Cancelar</a><button type="submit" class="erp-btn erp-btn--primary">Marcar férias</button></div>
    </form>
</section>
<?php endif; ?>

<?php if ($vacationData !== null && $upcoming !== []): ?>
<section class="erp-card" aria-labelledby="vacation-upcoming-title">
    <div class="erp-card__head"><div><h2 id="vacation-upcoming-title">Férias marcadas</h2><p>Registre o aviso quando o funcionário assinar e o pagamento quando sair. Os alertas do Meu Dia saem sozinhos.</p></div></div>
    <div class="erp-table-wrap" role="region" aria-labelledby="vacation-upcoming-title" tabindex="0"><table class="erp-table">
        <thead><tr><th scope="col">Funcionário</th><th scope="col">Férias</th><th scope="col">Aviso (30 dias antes)</th><th scope="col">Pagamento (2 dias antes)</th><th scope="col" class="is-num">Ações</th></tr></thead>
        <tbody><?php foreach ($upcoming as $v): $now = $v['starts_on'] <= $today; ?><tr data-vacation-row="<?= (int)$v['id'] ?>">
            <td><strong><?= $this->e($v['employee_name']) ?></strong><?php if ($allCondos): ?><br><span class="erp-muted"><?= $this->e($v['condominium']) ?></span><?php endif; ?></td>
            <td class="erp-nowrap"><?= $this->e($br($v['starts_on'])) ?> a <?= $this->e($br($v['ends_on'])) ?><br><span class="erp-muted"><?= (int)$v['days'] ?> dias<?= $v['sold_days'] > 0 ? ' + ' . (int)$v['sold_days'] . ' vendidos' : '' ?> · volta em <?= $this->e($br($v['returns_on'])) ?></span>
                <?php if ($now): ?><br><span class="erp-badge erp-badge--info">De férias</span><?php endif; ?></td>
            <td><?php if ($v['notice_on'] !== null): ?><span class="erp-badge erp-badge--success">Avisado em <?= $this->e($br($v['notice_on'])) ?></span>
                <?php else: ?><span class="erp-badge erp-badge--<?= $v['notice_deadline'] < $today ? 'danger' : 'warning' ?>">Até <?= $this->e($br($v['notice_deadline'])) ?></span>
                    <?php if ($canManage): ?><form method="post" action="<?= $this->e($route . '/' . (int)$v['id'] . '/aviso') ?>" class="erp-inline-form"><?= csrf_input() ?><input type="hidden" name="funcionario" value="<?= (int)$v['employee_id'] ?>"><input class="erp-input" style="min-width:150px" type="date" name="data" required max="<?= $this->e($today) ?>" value="<?= $this->e($today) ?>" aria-label="Dia em que o funcionário recebeu o aviso"><button type="submit" class="erp-btn erp-btn--sm">Registrar aviso</button></form><?php endif; ?>
                <?php endif; ?>
                <br><a class="erp-link" href="<?= $this->e($route . '/' . (int)$v['id'] . '/aviso') ?>" target="_blank" rel="noopener">Imprimir o aviso de férias</a></td>
            <td><?php if ($v['paid_on'] !== null): ?><span class="erp-badge erp-badge--success">Pago em <?= $this->e($br($v['paid_on'])) ?></span>
                <?php else: ?><span class="erp-badge erp-badge--<?= $v['payment_deadline'] < $today ? 'danger' : 'warning' ?>">Até <?= $this->e($br($v['payment_deadline'])) ?></span>
                    <?php if ($canManage): ?><form method="post" action="<?= $this->e($route . '/' . (int)$v['id'] . '/pagamento') ?>" class="erp-inline-form"><?= csrf_input() ?><input type="hidden" name="funcionario" value="<?= (int)$v['employee_id'] ?>"><input class="erp-input" style="min-width:150px" type="date" name="data" required max="<?= $this->e($today) ?>" value="<?= $this->e($today) ?>" aria-label="Dia do pagamento das férias"><button type="submit" class="erp-btn erp-btn--sm">Registrar pagamento</button></form><?php endif; ?>
                <?php endif; ?></td>
            <td class="is-num"><?php if ($canManage): ?><form method="post" action="<?= $this->e($route . '/' . (int)$v['id'] . '/cancelar') ?>" class="erp-inline-form" data-erp-confirm="Cancelar as férias de <?= $this->e($v['employee_name']) ?> de <?= $this->e($br($v['starts_on'])) ?>? O registro fica guardado com o motivo." data-confirm-tone="danger"><?= csrf_input() ?><input type="hidden" name="funcionario" value="<?= (int)$v['employee_id'] ?>"><input class="erp-input" name="motivo" required minlength="3" maxlength="255" placeholder="Motivo" aria-label="Motivo do cancelamento"><button type="submit" class="erp-btn erp-btn--sm erp-btn--ghost">Cancelar</button></form><?php endif; ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>

<?php if ($vacationData !== null): ?>
<section class="erp-card" aria-labelledby="vacation-periods-title">
    <div class="erp-card__head"><div><h2 id="vacation-periods-title">Períodos de cada funcionário</h2>
        <p><strong>Aquisitivo</strong>: os 12 meses de trabalho que dão direito às férias. <strong>Concessivo</strong>: os 12 meses seguintes, em que as férias têm que ser tiradas. Depois do vencimento, são pagas em dobro.</p></div></div>
    <?php if ($employees === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('user') ?></span><strong>Nenhum funcionário</strong><p>Cadastre os funcionários do condomínio em Cadastros › Funcionários, com a data de admissão.</p></div>
    <?php else: ?>
        <div class="erp-table-wrap" role="region" aria-labelledby="vacation-periods-title" tabindex="0"><table class="erp-table">
            <thead><tr><th scope="col">Funcionário</th><th scope="col">Período aquisitivo</th><th scope="col">Tirar até (vencimento)</th><th scope="col">Situação</th><th scope="col">Dias</th><th scope="col" class="is-num">Ações</th></tr></thead>
            <tbody><?php foreach ($employees as $e): foreach ($e['periods'] as $i => $p): $canSchedule = $canManage && $p['remaining_days'] > 0 && ($p['complete'] || $p['accrual_end'] <= date('Y-m-d', (int)strtotime($today . ' +90 days'))); ?><tr<?= $i === 0 ? ' id="funcionario-' . (int)$e['id'] . '"' : '' ?>>
                <td><?php if ($i === 0): ?><strong><?= $this->e($e['name']) ?></strong><br><span class="erp-muted"><?= $this->e($e['job']) ?> · admissão <?= $this->e($br($e['hired_on'])) ?><?= $e['terminated_on'] !== null ? ' · desligado em ' . $this->e($br($e['terminated_on'])) : '' ?><?= $allCondos ? ' · ' . $this->e($e['condominium']) : '' ?></span>
                    <?php if ($e['on_vacation']): ?><br><span class="erp-badge erp-badge--info">De férias hoje</span><?php endif; ?><?php if ($e['hidden_periods'] > 0): ?><br><span class="erp-muted"><?= (int)$e['hidden_periods'] ?> período(s) mais antigo(s) já resolvido(s)</span><?php endif; ?>
                <?php else: ?><span class="erp-sr-only"><?= $this->e($e['name']) ?></span><?php endif; ?></td>
                <td class="erp-nowrap"><?= $this->e($br($p['accrual_start'])) ?> a <?= $this->e($br($p['accrual_end'])) ?></td>
                <td class="erp-nowrap"><?= $this->e($br($p['concessive_end'])) ?><?php if ($p['latest_start'] !== null && $p['complete']): ?><br><span class="erp-muted">começar até <?= $this->e($br($p['latest_start'])) ?></span><?php endif; ?></td>
                <td><span class="erp-badge erp-badge--<?= $this->e($p['situation_tone']) ?>"><?= $this->e($p['situation_label']) ?></span><?= $p['previous'] ? '<br><span class="erp-muted">antes do sistema</span>' : '' ?></td>
                <td><?php if ($p['previous']): ?>—<?php else: ?><?= (int)$p['entitled_days'] ?> dias<?= $p['sold_days'] > 0 ? ' · ' . (int)$p['sold_days'] . ' vendidos' : '' ?><br><span class="erp-muted">faltam <?= (int)$p['remaining_days'] ?></span><?php endif; ?></td>
                <td class="is-num"><div class="erp-table__actions"><?php if ($canSchedule): ?>
                    <a class="erp-btn erp-btn--sm erp-btn--primary" href="<?= $this->e($route . '?' . http_build_query(['funcionario' => $e['id'], 'periodo' => $p['accrual_start']])) ?>#marcar">Marcar férias</a>
                    <?php if ($p['complete'] && $p['parts'] === 0 && $p['situation'] === 'expired'): ?><form method="post" action="<?= $this->e($route . '/anteriores') ?>" data-erp-confirm="Lançar o período de <?= $this->e($br($p['accrual_start'])) ?> a <?= $this->e($br($p['accrual_end'])) ?> de <?= $this->e($e['name']) ?> como férias já tiradas antes do sistema?" data-confirm-tone="primary"><?= csrf_input() ?><input type="hidden" name="funcionario" value="<?= (int)$e['id'] ?>"><input type="hidden" name="periodo" value="<?= $this->e($p['accrual_start']) ?>"><button type="submit" class="erp-btn erp-btn--sm erp-btn--ghost">Já tirou</button></form><?php endif; ?>
                <?php endif; ?></div></td>
            </tr><?php endforeach; endforeach; ?></tbody>
        </table></div>
        <p class="erp-field__hint">"Já tirou" lança como tiradas as férias de um período antigo, de antes do sistema, para ele sair dos vencidos.</p>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($past !== []): ?>
<section class="erp-card" aria-labelledby="vacation-past-title">
    <div class="erp-card__head"><div><h2 id="vacation-past-title">Férias já tiradas</h2><p>As últimas, da mais recente para a mais antiga.</p></div></div>
    <div class="erp-table-wrap" role="region" aria-labelledby="vacation-past-title" tabindex="0"><table class="erp-table">
        <thead><tr><th scope="col">Funcionário</th><th scope="col">Férias</th><th scope="col">Aviso</th><th scope="col">Pagamento</th></tr></thead>
        <tbody><?php foreach ($past as $v): ?><tr>
            <td><?= $this->e($v['employee_name']) ?></td>
            <td class="erp-nowrap"><?= $this->e($br($v['starts_on'])) ?> a <?= $this->e($br($v['ends_on'])) ?> (<?= (int)$v['days'] ?> dias)</td>
            <td><?= $this->e($br($v['notice_on'])) ?></td>
            <td><?= $this->e($br($v['paid_on'])) ?></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>

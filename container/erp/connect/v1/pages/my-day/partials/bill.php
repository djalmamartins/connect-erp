<?php
/**
 * Uma conta a pagar no Meu Dia (ADR 0706): descrição, condomínio, valor e as ações Paguei / Caiu / Não caiu.
 * Conta da Connect (source company, ADR 0707): só o link para dar a baixa em Minha empresa.
 * Conta fixa prevista (source forecast, ADR 0746): mês que ainda não foi gerado; sem baixa, link para o lançamento fixo.
 * @var array<string, mixed> $bill MyDayBills::present() (ou item kind=bill do que ficou para trás)
 * @var string $base @var callable $back campos ocultos (CSRF e volta) @var string $today AAAA-MM-DD
 * @var bool $late item do que ficou para trás
 * @var ?array $responsible quem está com a conta no que ficou para trás (ADR 0772): vai na linha tracejada de baixo
 */
$late ??= false;
$money = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$paid = ($bill['paid_on'] ?? null) !== null;
$title = (string)($bill['description'] ?? $bill['title'] ?? '');
$due = (string)$bill['due_on'];
$canCheck = !$paid && $due <= $today;
$hasBank = ($bill['bank_account_id'] ?? null) !== null;
$company = ($bill['source'] ?? 'condominium') === 'company';
$pending = !empty($bill['amount_pending']);
$forecast = ($bill['source'] ?? 'condominium') === 'forecast';
?>
<?php $responsible ??= null; ?>
<li class="md-bill<?= $responsible !== null ? ' has-owner' : '' ?><?= $paid ? ' is-paid' : '' ?><?= $late || !empty($bill['overdue']) ? ' is-late' : '' ?><?= !empty($bill['automatic']) ? ' is-auto' : '' ?>">
    <div class="md-bill__body">
        <strong><?= $this->e($title) ?></strong>
        <small>
            <?= $this->e((string)$bill['condominium']) ?>
            <?php if (!empty($bill['payment_label'])): ?> · <?= $this->e((string)$bill['payment_label']) ?><?php endif; ?>
            <?php if ($late): ?> · venceu em <?= $this->e(date('d/m', (int)strtotime($due))) ?><?php endif; ?>
            <?php if (!empty($bill['shifted_from'])): ?> · <span class="erp-badge erp-badge--warning" title="Vencimento no fim de semana ou feriado: paga no dia útil seguinte (guia de imposto, no anterior)">Vence <?= $this->e(\Source\Services\Erp\WeekendShift::label((string)$bill['shifted_from'])) ?></span><?php endif; ?>
        </small>
        <span class="md-bill__tags">
            <?php if ($forecast): ?><span class="erp-badge">Conta fixa prevista</span><?php endif; ?>
            <?php if ($paid): ?><span class="erp-badge erp-badge--success">Pago em <?= $this->e(date('d/m', (int)strtotime((string)$bill['paid_on']))) ?></span><?php endif; ?>
            <?php if (!$paid && !$forecast && !empty($bill['automatic'])): ?><span class="erp-badge erp-badge--warning">Débito automático: conferir no extrato</span><?php endif; ?>
            <?php if (!empty($bill['debit_failed'])): ?><span class="erp-badge erp-badge--danger">Débito não caiu</span><?php endif; ?>
            <?php if ($pending && !$paid): ?><span class="erp-badge erp-badge--warning">Falta o valor do mês</span><?php endif; ?>
            <?php if (!empty($bill['above_average_pct'])): ?><span class="erp-badge erp-badge--danger"><?= (int)$bill['above_average_pct'] ?>% acima da média</span><?php endif; ?>
        </span>
    </div>
    <strong class="md-bill__amount"><?= $pending ? '—' : $money((int)$bill['amount_cents']) ?></strong>
    <?php if ($responsible !== null): ?><div class="md-late-foot"><?php $this->insert('pages/my-day/partials/owner', ['responsible' => $responsible, 'place' => 'foot']); ?><?php endif; ?>
    <?php if ($forecast): ?>
        <div class="md-event__actions md-bill__actions">
            <a class="erp-btn erp-btn--sm erp-btn--ghost" href="<?= erp_url((string)$bill['link']) ?>">Ver conta fixa</a>
        </div>
    <?php elseif (!$paid && $company): ?>
        <div class="md-event__actions md-bill__actions">
            <a class="erp-btn erp-btn--sm erp-btn--ghost" href="<?= erp_url((string)($bill['link'] ?? '/minha-empresa/lancamentos')) ?>"><?= $pending ? 'Informar o valor' : 'Dar baixa' ?></a>
        </div>
    <?php elseif (!$paid): ?>
        <div class="md-event__actions md-bill__actions">
            <?php if (!empty($bill['automatic']) && $canCheck): ?>
                <form method="post" action="<?= erp_url($base . '/contas/' . (int)$bill['id'] . '/debito') ?>"><?= $back() ?><input type="hidden" name="ok" value="1"><button class="erp-btn erp-btn--sm" type="submit"><?= $icon('check', 'erp-icon--sm') ?>Caiu, conferido</button></form>
                <form method="post" action="<?= erp_url($base . '/contas/' . (int)$bill['id'] . '/debito') ?>"><?= $back() ?><input type="hidden" name="ok" value="0"><button class="erp-btn erp-btn--sm erp-btn--ghost" type="submit">Não caiu</button></form>
            <?php elseif (empty($bill['automatic']) && $hasBank): ?>
                <form method="post" action="<?= erp_url($base . '/contas/' . (int)$bill['id'] . '/paguei') ?>"><?= $back() ?><button class="erp-btn erp-btn--sm" type="submit"><?= $icon('check', 'erp-icon--sm') ?>Paguei hoje</button></form>
            <?php endif; ?>
            <a class="erp-btn erp-btn--sm erp-btn--ghost" href="<?= erp_url('/financeiro/contas-a-pagar/' . (int)$bill['id']) . ($hasBank || !empty($bill['automatic']) ? '' : '#f-paid_on') ?>"><?= $hasBank || !empty($bill['automatic']) ? 'Abrir' : 'Dar baixa' ?></a>
        </div>
    <?php endif; ?>
    <?php if ($responsible !== null): ?></div><?php endif; ?>
</li>

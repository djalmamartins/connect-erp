<?php
/**
 * Uma rotina automática no Meu Dia (ADR 0758): o que fazer, o condomínio, o prazo e o Feito (só nas que o sistema não
 * vê sozinho e só para quem tem a área como dele). Quem só acompanha vê "Acompanhar" e o link, sem o Feito.
 * @var array<string, mixed> $routine MyDayRoutines::present() (ou item kind=routine do que ficou para trás)
 * @var string $base @var callable $back campos ocultos (CSRF e volta) @var callable $icon
 * @var bool $late item do que ficou para trás
 * @var ?array $responsible quem está com a rotina no que ficou para trás (ADR 0772)
 */
$late ??= false;
$responsible ??= null;
$overdue = $late || !empty($routine['overdue']);
$mode = (string)($routine['mode'] ?? 'own');
$due = (string)$routine['due_on'];
$dueLabel = date('d/m', (int)strtotime($due));
?>
<li class="md-routine<?= $responsible !== null ? ' has-owner' : '' ?> md-routine--<?= $this->e((string)$routine['area']) ?><?= $overdue ? ' is-late' : '' ?><?= !empty($routine['done']) ? ' is-done' : '' ?>">
    <div class="md-routine__body">
        <a href="<?= erp_url((string)$routine['link']) ?>"><strong><?= $this->e((string)$routine['title']) ?></strong></a>
        <small>
            <?= $this->e((string)$routine['area_label']) ?><?= !empty($routine['condominium']) ? ' · ' . $this->e((string)$routine['condominium']) : '' ?>
            <?php if (($routine['detail'] ?? '') !== ''): ?> · <?= $this->e((string)$routine['detail']) ?><?php endif; ?>
        </small>
        <span class="md-routine__tags">
            <?php if (!empty($routine['done'])): ?><span class="erp-badge erp-badge--success">Feito</span>
            <?php elseif ($overdue): ?><span class="erp-badge erp-badge--danger">Atrasada desde <?= $this->e($dueLabel) ?> (<?= (int)$routine['days_late'] ?> <?= (int)$routine['days_late'] === 1 ? 'dia' : 'dias' ?>)</span>
            <?php elseif ($due !== ($routine['starts_on'] ?? $due)): ?><span class="erp-badge erp-badge--warning">Prazo <?= $this->e($dueLabel) ?></span><?php endif; ?>
            <?php if ($mode !== 'own'): ?><span class="erp-badge erp-badge--info">Acompanhar</span><?php endif; ?>
        </span>
    </div>
    <?php if ($responsible !== null): $this->insert('pages/my-day/partials/owner', ['responsible' => $responsible, 'place' => 'top']); ?><div class="md-late-foot"><?php $this->insert('pages/my-day/partials/owner', ['responsible' => $responsible, 'place' => 'foot']); endif; ?>
    <?php if (!empty($routine['can_check'])): ?>
        <div class="md-event__actions">
            <form method="post" action="<?= erp_url($base . '/rotinas/feito') ?>"><?= $back() ?>
                <input type="hidden" name="routine" value="<?= $this->e((string)$routine['routine']) ?>">
                <input type="hidden" name="condominium_id" value="<?= (int)$routine['condominium_id'] ?>">
                <input type="hidden" name="period" value="<?= $this->e((string)$routine['period']) ?>">
                <button class="erp-btn erp-btn--sm" type="submit"><?= $icon('check', 'erp-icon--sm') ?>Feito</button>
            </form>
        </div>
    <?php endif; ?>
    <?php if ($responsible !== null): ?></div><?php endif; ?>
</li>

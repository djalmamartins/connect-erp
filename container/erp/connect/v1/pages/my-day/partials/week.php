<?php
/**
 * Meu Dia, visão Semana: o que cada dia da semana tem (compromissos, vistorias, prazos de chamado, as manutenções
 * agendadas dos condomínios, ADR 0750, o prazo das rotinas automáticas por papel, ADR 0758, e, ADR 0706, as contas a
 * pagar com as ações Paguei / Caiu / Não caiu).
 * @var array<string, mixed> $day MyDay::day() @var callable $link @var callable $fmt
 * @var string $base @var callable $back @var callable $icon
 */
$weekBills = $day['summary']['week_bills'] ?? ['count' => 0];
$week = [];
foreach ($day['week'] as $weekDay) {
    $week[$weekDay['date']] = ['info' => $weekDay];
}
?>
<?php if ($weekBills['count'] > 0): ?>
    <p class="md-bills__head"><strong>Contas da semana:</strong> <span><?= (int)$weekBills['count'] ?> contas, <?= (int)$weekBills['open'] ?> em aberto · R$ <?= number_format(((int)$weekBills['open_cents']) / 100, 2, ',', '.') ?> a pagar<?= (int)$weekBills['automatic'] > 0 ? ' · ' . (int)$weekBills['automatic'] . ' em débito automático' : '' ?><?= (int)$weekBills['failed'] > 0 ? ' · ' . (int)$weekBills['failed'] . ' débito não caiu' : '' ?></span></p>
<?php endif; ?>
<ol class="md-weeklist">
    <?php foreach ($week as $date => $entry):
        $events = array_values(array_filter($day['week_events'] ?? [], static fn (array $e): bool => substr($e['starts_at'], 0, 10) === $date && $e['status'] !== 'cancelled'));
        $visits = array_values(array_filter($day['visits'], static fn (array $v): bool => $v['due_on'] === $date));
        $deadlines = array_values(array_filter($day['to_schedule'], static fn (array $t): bool => $t['due_on'] === $date));
        $bills = array_values(array_filter($day['bills'] ?? [], static fn (array $b): bool => $b['due_on'] === $date));
        $maintenances = array_values(array_filter($day['maintenances'] ?? [], static fn (array $m): bool => $m['planned_on'] === $date));
        $routines = array_values(array_filter($day['routines'] ?? [], static fn (array $r): bool => $r['due_on'] === $date)); ?>
        <li class="md-weeklist__day<?= $entry['info']['today'] ? ' is-today' : '' ?>">
            <a class="md-weeklist__date" href="<?= $link(['data' => $date, 'visao' => null]) ?>"><strong><?= $this->e($entry['info']['weekday']) ?> <?= $fmt($date) ?></strong><?= $entry['info']['today'] ? ' <span class="erp-badge erp-badge--success">Hoje</span>' : '' ?></a>
            <?php if ($events === [] && $visits === [] && $deadlines === [] && $bills === [] && $maintenances === [] && $routines === []): ?>
                <small class="erp-muted">Livre</small>
            <?php else: ?>
                <ul>
                    <?php foreach ($events as $event): ?><li><time><?= $this->e($event['start']) ?></time> <?= $this->e($event['title']) ?><?= $event['condominium'] ? ' · <small>' . $this->e($event['condominium']) . '</small>' : '' ?><?= $event['status'] === 'completed' ? ' <span class="erp-badge erp-badge--success">Feito</span>' : '' ?><?= !empty($event['overdue']) ? ' <span class="erp-badge erp-badge--danger">Atrasada</span>' : '' ?></li><?php endforeach; ?>
                    <?php foreach ($visits as $visit): ?><li><time>Dia</time> Vistoria – <?= $this->e($visit['condominium']) ?></li><?php endforeach; ?>
                    <?php foreach ($maintenances as $maintenance): ?><li><time>Dia</time> <a href="<?= erp_url($maintenance['link']) ?>">Manutenção: <?= $this->e($maintenance['service']) ?></a> · <small><?= $this->e($maintenance['condominium']) ?></small><?= $maintenance['done'] ? ' <span class="erp-badge erp-badge--success">Feita</span>' : ($maintenance['overdue'] ? ' <span class="erp-badge erp-badge--danger">Atrasada</span>' : '') ?></li><?php endforeach; ?>
                    <?php foreach ($deadlines as $ticket): ?><li><time>Prazo</time> <?= $this->e($ticket['subject']) ?></li><?php endforeach; ?>
                    <?php foreach ($routines as $routine): ?><li><time>Prazo</time> <a href="<?= erp_url($routine['link']) ?>"><?= $this->e($routine['title']) ?></a><?= $routine['condominium'] ? ' · <small>' . $this->e($routine['condominium']) . '</small>' : '' ?><?= $routine['mode'] !== 'own' ? ' <span class="erp-badge erp-badge--info">Acompanhar</span>' : '' ?><?= $routine['done'] ? ' <span class="erp-badge erp-badge--success">Feito</span>' : ($routine['overdue'] ? ' <span class="erp-badge erp-badge--danger">Atrasada</span>' : '') ?></li><?php endforeach; ?>
                </ul>
                <?php if ($bills !== []): ?>
                    <ul class="md-bill-list">
                        <?php foreach ($bills as $bill): $this->insert('pages/my-day/partials/bill', ['bill' => $bill, 'base' => $base, 'back' => $back, 'today' => $day['today'], 'icon' => $icon]); endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>

<?php
/**
 * Visitas da quinzena (CN-010, ADR 0689): todos os prédios do acesso, quais já tiveram visita na quinzena, quais estão
 * agendados e quais faltam, com "Agendar os que faltam" e o fechamento das quinzenas que já passaram.
 * @var array<string, mixed> $cycle VisitCycle::overview()
 * @var list<array{id:int,name:string}> $team vazio quando a pessoa só agenda para ela
 * @var int $me @var string $base
 * @var ?array{type:string,text:string} $flash @var array<string,string> $errors @var array<string,mixed> $old
 */
use Source\Services\Erp\VisitCycle;

$this->layout('default');
$asset = static function (string $path): string {
    $file = dirname(__DIR__, 2) . $path;
    return themeErp($path) . '?v=' . (is_file($file) ? filemtime($file) : 0);
};
$period = $cycle['period'];
$summary = $cycle['summary'];
$fmt = static fn (string $ymd): string => date('d/m', strtotime($ymd));
$value = static fn (string $key, $default = '') => $old[$key] ?? $default;
$error = static fn (string $key): string => (string)($errors[$key] ?? '');
$link = static fn (string $key): string => erp_url($base . '/visitas?quinzena=' . rawurlencode($key));
$tone = ['done' => 'success', 'in_progress' => 'info', 'scheduled' => 'plain', 'late' => 'danger', 'missing' => 'warning', 'missed' => 'danger'];
?>
<link rel="stylesheet" href="<?= $asset('/assets/css/my-day.css') ?>">
<?php if (!empty($flash)): ?>
    <div class="erp-alert erp-alert--<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> md-flash" role="<?= $flash['type'] === 'success' ? 'status' : 'alert' ?>"><?= $this->e($flash['text']) ?></div>
<?php endif; ?>
<?php ob_start(); ?>
    <a class="erp-btn" href="<?= erp_url($base) ?>"><?= $icon('calendar', 'erp-icon--sm') ?>Meu Dia</a>
    <a class="erp-btn md-icon-btn" href="<?= $link($period['previous']) ?>" aria-label="Quinzena anterior"><?= $icon('chevron-left', 'erp-icon--sm') ?></a>
    <a class="erp-btn md-icon-btn" href="<?= $link($period['next']) ?>" aria-label="Próxima quinzena"><?= $icon('chevron-right', 'erp-icon--sm') ?></a>
    <?php if (!$period['current']): ?><a class="erp-btn" href="<?= erp_url($base . '/visitas') ?>">Quinzena atual</a><?php endif; ?>
    <?php if ($cycle['can_schedule']): ?>
        <button class="erp-btn erp-btn--primary" type="button" data-erp-modal-open="md-visits"><?= $icon('plus', 'erp-icon--sm') ?>Agendar os que faltam</button>
    <?php endif; ?>
<?php $actions = (string)ob_get_clean();
$this->insert('components/layout/page-head', [
    'pageEyebrow' => 'Meu Dia',
    'pageTitle' => 'Visitas da quinzena',
    'pageLead' => $period['label'],
    'pageActions' => $actions,
]);
?>

<section class="md-kpis" aria-label="Resumo da quinzena">
    <?php foreach ([
        ['Visitados', $summary['done'] . ' de ' . $summary['total'], $summary['percent'] . '% dos prédios', 'check', $summary['total'] > 0 && $summary['done'] === $summary['total'] ? 'success' : ''],
        ['Agendados', (string)$summary['scheduled'], $summary['in_progress'] > 0 ? $summary['in_progress'] . ' em andamento' : 'visita marcada', 'calendar', ''],
        ['Atrasados', (string)$summary['late'], 'dia marcado passou', 'alert', $summary['late'] > 0 ? 'danger' : ''],
        [$period['closed'] ? 'Ficaram sem visita' : 'Faltam', (string)$summary['missing'], $period['closed'] ? 'quinzena encerrada' : 'sem visita marcada', 'building', $summary['missing'] > 0 ? 'warning' : ''],
        ['Dias úteis', (string)$period['business_days_left'], $period['closed'] ? 'quinzena encerrada' : 'até ' . $fmt($period['end']), 'clock', ''],
    ] as $i => [$label, $number, $meta, $kpiIcon, $kpiTone]):
        $this->insert('components/cards/kpi', ['kpi' => ['label' => $label, 'value' => $number, 'meta' => $meta, 'icon' => $kpiIcon, 'tone' => $kpiTone, 'trend' => null], 'delay' => $i * 40]);
    endforeach; ?>
</section>

<section class="erp-card md-cycle" aria-labelledby="md-cycle-title">
    <div class="md-col__head">
        <h2 id="md-cycle-title"><?= $period['closed'] ? 'Fechamento da quinzena' : 'Prédios da carteira' ?></h2>
        <?php if ($summary['total'] > 0): $pct = (int)$summary['percent']; ?>
            <div class="md-progress md-cycle__progress" aria-label="Prédios visitados">
                <span class="md-progress__bar"><span style="width: <?= $pct ?>%"></span></span>
                <small><?= (int)$summary['done'] ?> de <?= (int)$summary['total'] ?> visitados (<?= $pct ?>%)</small>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($cycle['rows'] === []): ?>
        <?php $this->insert('components/feedback/empty', ['emptyIcon' => 'building', 'emptyTitle' => 'Nenhum condomínio no seu acesso',
            'emptyText' => 'Quando você tiver condomínios ativos liberados, eles aparecem aqui para a visita da quinzena.']); ?>
    <?php else: ?>
        <div class="erp-table-wrap" role="region" aria-labelledby="md-cycle-title" tabindex="0">
            <table class="erp-table">
                <thead><tr><th scope="col">Condomínio</th><th scope="col">Situação</th><th scope="col">Visita</th><th scope="col">Última visita</th><th scope="col"><span class="erp-sr-only">Ações</span></th></tr></thead>
                <tbody>
                <?php foreach ($cycle['rows'] as $row): $visit = $row['visit']; ?>
                    <tr>
                        <td><strong><?= $this->e($row['condominium']) ?></strong><?php if ($row['address'] !== ''): ?><br><small class="erp-muted"><?= $this->e($row['address']) ?></small><?php endif; ?></td>
                        <td><span class="erp-badge erp-badge--<?= $tone[$row['status']] ?>"><?= $this->e($row['status_label']) ?></span></td>
                        <td>
                            <?php if ($row['status'] === 'done' && $row['done_at']): ?>
                                Feita em <?= date('d/m', strtotime($row['done_at'])) ?>
                            <?php elseif ($visit !== null): ?>
                                <?= $fmt($visit['date']) ?> às <?= $this->e($visit['start']) ?><?= $visit['person'] ? ' · ' . $this->e($visit['person']) : '' ?>
                            <?php else: ?>
                                <span class="erp-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $row['last_visit_at'] ? date('d/m/Y', strtotime($row['last_visit_at'])) . ' <small class="erp-muted">(' . (int)$row['days_since_last'] . ' dias)</small>' : '<span class="erp-muted">nunca</span>' ?></td>
                        <td class="md-cycle__actions">
                            <?php if ($row['inspection_id']): ?>
                                <a class="erp-btn erp-btn--sm" href="<?= erp_url('/operacional/vistorias/' . (int)$row['inspection_id']) ?>">Ver vistoria</a>
                            <?php elseif ($row['open_inspection_id']): ?>
                                <a class="erp-btn erp-btn--sm" href="<?= erp_url('/operacional/vistorias/' . (int)$row['open_inspection_id']) ?>">Continuar</a>
                            <?php elseif (!$period['closed']): ?>
                                <a class="erp-btn erp-btn--sm" href="<?= erp_url('/operacional/vistorias/nova?condominio=' . (int)$row['condominium_id']) ?>">Iniciar visita</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <p class="erp-muted md-cycle__note">Conta como feita a vistoria concluída no condomínio dentro da quinzena, ou a visita marcada no Meu Dia e concluída. Concluir a vistoria conclui a visita marcada.</p>
</section>

<?php if ($cycle['can_schedule']): ?>
<dialog class="erp-modal" id="md-visits" aria-labelledby="md-visits-title"<?= $errors !== [] ? ' data-erp-modal-auto' : '' ?>>
<form class="erp-form" method="post" action="<?= erp_url($base . '/visitas/agendar') ?>" novalidate>
    <div class="erp-modal__head">
        <div><h2 id="md-visits-title">Agendar os que faltam</h2><p class="erp-muted"><?= (int)$summary['missing'] ?> <?= $summary['missing'] === 1 ? 'prédio' : 'prédios' ?> nos <?= (int)$period['business_days_left'] ?> dias úteis que restam da quinzena (sem fim de semana nem feriado).</p></div>
        <button type="button" class="erp-icon-button" data-erp-modal-close aria-label="Fechar"><?= $icon('close') ?></button>
    </div>
    <?= csrf_input() ?>
    <input type="hidden" name="period" value="<?= $this->e($period['key']) ?>">
    <div class="erp-modal__body">
    <div class="erp-form__grid">
        <?php if ($team !== []): ?>
            <div class="erp-field erp-col-12">
                <label for="mv-assignee">Quem vai</label>
                <select class="erp-select" id="mv-assignee" name="assigned_to">
                    <?php foreach ($team as $member): ?><option value="<?= (int)$member['id'] ?>"<?= (int)$value('assigned_to', $me) === (int)$member['id'] ? ' selected' : '' ?>><?= $this->e($member['name']) ?></option><?php endforeach; ?>
                </select>
                <span class="erp-field__error"><?= $this->e($error('assigned_to')) ?></span>
            </div>
        <?php endif; ?>
        <div class="erp-field erp-col-4">
            <label for="mv-start">Primeira visita às</label>
            <input class="erp-input" type="time" id="mv-start" name="start" required value="<?= $this->e((string)$value('start', VisitCycle::DEFAULT_START)) ?>">
            <span class="erp-field__error"><?= $this->e($error('start')) ?></span>
        </div>
        <div class="erp-field erp-col-4">
            <label for="mv-per-day">Visitas por dia</label>
            <input class="erp-input" type="number" id="mv-per-day" name="per_day" min="1" max="8" value="<?= (int)$value('per_day', VisitCycle::DEFAULT_PER_DAY) ?>">
            <span class="erp-field__error"><?= $this->e($error('per_day')) ?></span>
        </div>
        <div class="erp-field erp-col-4">
            <label for="mv-minutes">Minutos em cada</label>
            <input class="erp-input" type="number" id="mv-minutes" name="minutes" min="15" max="240" step="15" value="<?= (int)$value('minutes', VisitCycle::DEFAULT_MINUTES) ?>">
            <span class="erp-field__error"><?= $this->e($error('minutes')) ?></span>
        </div>
    </div>
    <p class="erp-field__hint">Entre uma visita e outra ficam 30 minutos para o deslocamento. Se não couber, o sistema põe mais visitas por dia. Dá para adiar cada uma depois no Meu Dia.</p>
    </div>
    <div class="erp-modal__foot">
        <button type="button" class="erp-btn" data-erp-modal-close>Cancelar</button>
        <button class="erp-btn erp-btn--primary" type="submit">Agendar</button>
    </div>
</form>
</dialog>
<?php endif; ?>

<?php
/**
 * Vistoria em quadro, igual ao checklist de chegada (ADR 0723; quadro do checklist: ADR 0694/0698).
 *
 * - Tabela por seção do modelo: situação colorida com menu flutuante (A verificar, Conforme, Com problema,
 *   Em andamento, Resolvido, Não se aplica), equipe, "Resolver até" / Meu Dia, fotos e observação.
 * - Ficha do item ao lado (?item=ID): situação, observação, foto, responsável, equipe, datas e conversa.
 * - Filtros pequenos (?ver=): todos, a verificar, com problema, conforme, falta foto e comigo.
 * - Concluída: os problemas seguem no quadro com a equipe até ficarem Resolvido.
 *
 * @var array $inspection InspectionService::get()
 * @var array<string, string> $errors
 * @var bool $canPerform @var string $base
 * @var int $editing @var list<array> $comments @var string $filter @var int $userId
 * @var list<array{id:int,name:string}> $staff
 */
use Source\Services\Inspections\InspectionBoard;
use Source\Services\Inspections\InspectionService;

$this->layout('default');
$this->insert('pages/inspections/partials/assets', ['flash' => $flash]);
$chkCss = dirname(__DIR__, 2) . '/assets/css/checklist.css';
$editing ??= 0;
$comments ??= [];
$filter ??= 'todos';
$userId ??= 0;
$staff ??= [];
$id = (int)$inspection['id'];
$url = static fn(string $path = ''): string => erp_url($base . '/' . $id . $path);
$status = (string)$inspection['status'];
$completed = $status === 'completed';
$checkin = $inspection['checkin'];
$items = $inspection['items'];
$total = count($items);
$answered = $total - (int)$inspection['counts']['pending'];
$situations = InspectionBoard::SITUATIONS;
$sit = $inspection['situations'] ?? [];
$openIssues = (int)($sit['issue'] ?? 0) + (int)($sit['in_progress'] ?? 0);
$statusLabels = ['in_progress' => ['Em andamento', 'info'], 'completed' => ['Concluída', 'success'], 'cancelled' => ['Cancelada', 'plain']];
[$statusLabel, $statusTone] = $statusLabels[$status];
$checkinTone = ['inside' => 'success', 'no_reference' => 'info', 'outside' => 'warning', 'no_signal' => 'warning'][$checkin['status']];
$date = static fn(?string $value): string => $value ? date('d/m/Y', strtotime($value)) : '—';
$short = static fn(?string $value): string => $value ? date('d/m', strtotime($value)) : '';
$today = date('Y-m-d');
$list = static function (array $names): string {
    $names = array_values($names);
    return count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' e ' . end($names) : (string)($names[0] ?? '');
};
\Source\Support\Avatar::preload(array_merge(
    array_map(static fn(array $i): ?int => $i['responsible']['id'] ?? null, $items),
    array_merge([], ...array_map(static fn(array $i): array => array_column($i['team'], 'id'), $items)),
    array_column($comments, 'author_id'),
    array_column($staff, 'id'),
    [$inspection['inspector_id']],
));
$avatar = static fn(?int $uid, string $name, string $class = 'chk-avatar', string $tip = ''): string => \Source\Support\Avatar::forUser($uid, $name, $class, $tip);

// Filtros pequenos, como no checklist de chegada.
$mine = static fn(array $i): bool => ($i['responsible']['id'] ?? 0) === $userId || in_array($userId, array_column($i['team'], 'id'), true);
$needsPhoto = static fn(array $i): bool => $i['requires_photo'] && $i['result'] !== 'not_applicable' && $i['photos'] === [];
$filters = [
    'todos' => ['Todos', static fn(array $i): bool => true],
    'a-verificar' => ['A verificar', static fn(array $i): bool => $i['situation'] === 'pending'],
    'problemas' => [$completed ? 'Problemas em aberto' : 'Com problema', static fn(array $i): bool => in_array($i['situation'], ['issue', 'in_progress'], true)],
    'conforme' => ['Conforme', static fn(array $i): bool => in_array($i['situation'], ['ok', 'resolved', 'not_applicable'], true)],
    'falta-foto' => ['Falta foto', $needsPhoto],
    'comigo' => ['Comigo', $mine],
];
$filter = isset($filters[$filter]) ? $filter : 'todos';
$visible = array_values(array_filter($items, $filters[$filter][1]));
$keep = $filter !== 'todos' ? ['ver' => $filter] : [];
$link = static fn(array $params): string => $url($params ? '?' . http_build_query($params) : '');
$sections = [];
foreach ($items as $item) {
    $sections[$item['section']] ??= count($sections);
}
$grouped = [];
foreach ($visible as $item) {
    $grouped[$item['section']][] = $item;
}
$palette = ['#07884c', '#18587d', '#6a4fb3', '#d92d36', '#a8861f', '#4b5a53', '#0f7b8a', '#b4532a'];
$selected = null;
foreach ($items as $item) {
    if ($item['id'] === $editing) {
        $selected = $item;
    }
}
$people = [];
if ($inspection['inspector_id']) {
    $people[(int)$inspection['inspector_id']] = $inspection['inspector'] ?: 'Vistoriador';
}
foreach ($items as $item) {
    if ($item['responsible']) {
        $people[$item['responsible']['id']] = $item['responsible']['name'];
    }
    foreach ($item['team'] as $member) {
        $people[$member['id']] = $member['name'];
    }
}
$pct = $total ? (int)floor($answered * 100 / $total) : 0;
$circ = 2 * M_PI * 20;
/** Opções do menu da situação para o item. */
$choices = static fn(array $i): array => $completed ? array_intersect_key($situations, array_flip(InspectionBoard::FOLLOW_UP)) : $situations;

ob_start(); ?>
    <a class="erp-btn" href="<?= erp_url($base) ?>"><?= $icon('chevron-left', 'erp-icon--sm') ?>Vistorias</a>
    <a class="erp-btn" href="<?= $url('/relatorio') ?>"><?= $icon('eye', 'erp-icon--sm') ?>Relatório</a>
    <a class="erp-btn" href="<?= $url('/relatorio/pdf') ?>" target="_blank" rel="noopener"><?= $icon('file', 'erp-icon--sm') ?>PDF</a>
    <?php if ($inspection['editable']): ?><a class="erp-btn erp-btn--primary" href="#concluir"><?= $icon('check', 'erp-icon--sm') ?>Concluir vistoria</a><?php endif; ?>
<?php $actions = (string)ob_get_clean();
$this->insert('components/layout/page-head', [
    'pageEyebrow' => 'Vistoria nº ' . $id . ' · ' . $inspection['template'],
    'pageTitle' => $inspection['condominium'],
    'pageLead' => 'A equipe trabalha junta aqui: cada item tem situação, fotos, quem resolve e o dia no Meu Dia de cada um.',
    'pageActions' => $actions,
]);
?>
<link rel="stylesheet" href="<?= themeErp('/assets/css/checklist.css') . '?v=' . (is_file($chkCss) ? filemtime($chkCss) : 0) ?>">

<section class="erp-card insp-head">
    <dl class="erp-detail-grid">
        <div><dt>Situação</dt><dd><span class="erp-badge erp-badge--<?= $statusTone ?>"><?= $statusLabel ?></span></dd></div>
        <div><dt>Vistoriador</dt><dd><?= $this->e($inspection['inspector'] ?: '—') ?></dd></div>
        <div><dt>Check-in</dt><dd><?= date('d/m/Y H:i', strtotime($checkin['at'])) ?></dd></div>
        <div><dt>Localização</dt><dd><span class="erp-badge erp-badge--<?= $checkinTone ?>"><?= $this->e(InspectionService::CHECKIN[$checkin['status']]) ?></span>
            <?php if ($checkin['distance_m'] !== null): ?><small class="insp-muted"><?= number_format((float)$checkin['distance_m'], 0, ',', '.') ?> m</small><?php endif; ?></dd></div>
    </dl>
    <?php if (!empty($checkin['note'])): ?>
        <div class="erp-alert erp-alert--warning" style="margin-top:12px"><div><strong>Justificativa do check-in</strong><?= $this->e((string)$checkin['note']) ?></div></div>
    <?php endif; ?>
</section>

<?php if ($status === 'in_progress' && !$inspection['editable']): ?>
    <div class="erp-alert erp-alert--info" role="status">Esta vistoria está sendo feita por <?= $this->e($inspection['inspector'] ?: 'outro usuário') ?>. Você mexe só nos itens em que está na equipe.</div>
<?php endif; ?>

<section class="chk-top" aria-label="Resumo da vistoria">
    <div class="chk-ring" role="img" aria-label="<?= $pct ?>% verificado">
        <svg viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="20" class="chk-ring__bg"/><circle cx="24" cy="24" r="20" class="chk-ring__fg" stroke-dasharray="<?= round($circ * $pct / 100, 2) ?> <?= round($circ, 2) ?>"/></svg>
    </div>
    <div class="chk-top__text">
        <strong><?= $pct ?>% verificado</strong>
        <span><?= $answered ?> de <?= $total ?> itens vistos<?php if ($openIssues > 0): ?> · <b class="chk-red"><?= $openIssues ?> <?= $openIssues === 1 ? 'problema' : 'problemas' ?> em aberto</b><?php endif; ?><?php if (!empty($sit['resolved'])): ?> · <?= (int)$sit['resolved'] ?> resolvido(s)<?php endif; ?></span>
    </div>
    <?php if ($people !== []): ?>
        <div class="chk-team" aria-label="Equipe da vistoria">
            <?php foreach (array_slice($people, 0, 6, true) as $personId => $name): ?><?= $avatar((int)$personId, $name, 'chk-avatar', $name) ?><?php endforeach; ?>
            <span class="chk-team__label"><?= count($people) ?> na equipe</span>
        </div>
    <?php endif; ?>
</section>

<nav class="chk-filters" aria-label="Filtrar itens">
    <?php foreach ($filters as $key => [$label, $test]): ?>
        <?php $count = count(array_filter($items, $test)); ?>
        <a class="chk-chip<?= $filter === $key ? ' is-on' : '' ?>" href="<?= $link($key === 'todos' ? [] : ['ver' => $key]) ?>"<?= $filter === $key ? ' aria-current="true"' : '' ?>><?= $this->e($label) ?> <b><?= $count ?></b></a>
    <?php endforeach; ?>
</nav>

<div class="chk-board<?= $selected ? ' has-panel' : '' ?>">
    <div class="chk-groups">
        <?php if ($visible === []): ?>
            <section class="erp-card chk-empty" role="status"><p>Nenhum item neste filtro.</p><a class="erp-btn" href="<?= $link([]) ?>">Ver todos</a></section>
        <?php endif; ?>
        <?php foreach ($grouped as $section => $groupItems): ?>
            <?php $gc = $palette[$sections[$section] % count($palette)]; $sid = 'insp-sec-' . $sections[$section]; ?>
            <section class="chk-group" style="--gc:<?= $gc ?>" aria-labelledby="<?= $sid ?>">
                <h2 class="chk-group__title" id="<?= $sid ?>"><?= $this->e($section) ?> <span><?= count($groupItems) ?> <?= count($groupItems) === 1 ? 'item' : 'itens' ?></span></h2>
                <div class="chk-table-wrap">
                    <table class="chk-table insp-table">
                        <colgroup><col class="c-item"><col class="c-who"><col class="c-status"><col class="c-date"><col class="c-photos"><col class="c-note"></colgroup>
                        <thead><tr><th scope="col">Item</th><th scope="col">Equipe</th><th scope="col">Situação</th><th scope="col">Resolver até / Meu Dia</th><th scope="col">Fotos</th><th scope="col">Observação</th></tr></thead>
                        <tbody>
                        <?php foreach ($groupItems as $item): ?>
                            <?php
                            $open = $link(['item' => $item['id']] + $keep);
                            $crew = array_merge($item['responsible'] ? [$item['responsible'] + ['lead' => true]] : [], $item['team']);
                            $itemError = $errors['item_' . $item['id']] ?? '';
                            $late = $item['due_date'] && $item['due_date'] < $today && in_array($item['situation'], ['issue', 'in_progress'], true);
                            ?>
                            <tr id="item-<?= (int)$item['id'] ?>"<?= $item['id'] === $editing ? ' class="is-selected" aria-current="true"' : '' ?>>
                                <th scope="row" class="chk-name">
                                    <a href="<?= $open ?>#ficha"><?= $this->e($item['label']) ?></a>
                                    <span class="chk-name__meta"><?php if ($item['comments_count'] > 0): ?><span class="chk-talk" title="Mensagens da equipe"><?= $icon('megaphone', 'erp-icon--sm') ?><?= (int)$item['comments_count'] ?></span><?php endif; ?><?php if ($item['requires_photo']): ?><span class="insp-need">foto obrigatória</span><?php endif; ?><?php if ($itemError): ?><span class="chk-red" role="alert"><?= $this->e($itemError) ?></span><?php endif; ?></span>
                                </th>
                                <td class="chk-who"><?php if ($crew !== []): ?><span class="chk-crew"><?php foreach (array_slice($crew, 0, 3) as $p): ?><?= $avatar((int)$p['id'], (string)$p['name'], 'chk-avatar' . (!empty($p['lead']) ? ' chk-avatar--lead' : ''), (string)$p['name'] . (!empty($p['lead']) ? ' (responsável)' : ' (equipe)')) ?><?php endforeach; ?><?php if (count($crew) > 3): ?><span class="chk-avatar chk-avatar--more" title="<?= $this->e(implode(', ', array_column(array_slice($crew, 3), 'name'))) ?>">+<?= count($crew) - 3 ?></span><?php endif; ?></span><span class="erp-sr-only"><?= $this->e(implode(', ', array_column($crew, 'name'))) ?></span><?php else: ?><span class="chk-nobody" title="Ninguém no item"><?= $icon('user', 'erp-icon--sm') ?><span class="erp-sr-only">Ninguém no item</span></span><?php endif; ?></td>
                                <td class="chk-status chk-s-<?= $this->e($item['situation']) ?>">
                                    <?php if ($item['editable']): ?>
                                        <details class="chk-status__menu" data-erp-float>
                                            <summary><?= $this->e($item['situation_label']) ?><span class="erp-sr-only">: trocar a situação</span></summary>
                                            <form method="post" action="<?= $url('/itens/' . (int)$item['id'] . '/situacao') ?>" class="chk-status__list" data-erp-float-menu>
                                                <?= csrf_input() ?>
                                                <?php if ($keep): ?><input type="hidden" name="ver" value="<?= $this->e($filter) ?>"><?php endif; ?>
                                                <?php foreach ($choices($item) as $value => $text): ?>
                                                    <button type="submit" name="situation" value="<?= $value ?>" class="chk-s-<?= $value ?><?= $item['situation'] === $value ? ' is-current' : '' ?>"><?= $this->e($text) ?></button>
                                                <?php endforeach; ?>
                                            </form>
                                        </details>
                                    <?php else: ?>
                                        <span><?= $this->e($item['situation_label']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="chk-date<?= $late ? ' chk-red' : '' ?>">
                                    <?= $date($item['due_date']) ?>
                                    <?php if (($item['in_my_day'] || in_array(true, array_column($item['team'], 'in_my_day'), true)) && $item['work_date'] && !in_array($item['situation'], ['ok', 'resolved', 'not_applicable'], true) && $status !== 'cancelled'): ?>
                                        <span class="chk-myday" title="Dia no Meu Dia de <?= $this->e($list(array_column($crew, 'name'))) ?>"><?= $icon('calendar', 'erp-icon--sm') ?>Meu Dia <?= $item['work_date'] === $today ? 'hoje' : $short($item['work_date']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="insp-photos-cell">
                                    <?php if ($item['photos'] !== []): ?>
                                        <a class="insp-thumbs" href="<?= $open ?>#fotos" aria-label="<?= count($item['photos']) ?> foto(s) de <?= $this->e($item['label']) ?>">
                                            <?php foreach (array_slice($item['photos'], 0, 3) as $photo): ?><img src="<?= $url('/fotos/' . (int)$photo['id']) ?>" alt="" width="28" height="28" loading="lazy"><?php endforeach; ?>
                                            <?php if (count($item['photos']) > 3): ?><b>+<?= count($item['photos']) - 3 ?></b><?php endif; ?>
                                        </a>
                                    <?php elseif ($needsPhoto($item)): ?>
                                        <a class="insp-need" href="<?= $open ?>#fotos">falta foto</a>
                                    <?php elseif ($item['editable'] && !$completed): ?>
                                        <a class="chk-attach" href="<?= $open ?>#fotos"><?= $icon('plus', 'erp-icon--sm') ?>foto</a>
                                    <?php else: ?>—<?php endif; ?>
                                </td>
                                <td class="insp-note-cell"><span title="<?= $this->e((string)$item['note']) ?>"><?= $item['note'] ? $this->e((string)$item['note']) : '—' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                        <?php
                        $counts = array_count_values(array_column($groupItems, 'situation'));
                        $withPhoto = count(array_filter($groupItems, static fn(array $i): bool => $i['photos'] !== []));
                        ?>
                        <tr>
                            <td></td><td></td>
                            <td><span class="chk-battery" role="img" aria-label="<?= $this->e(implode(', ', array_map(static fn(string $s, int $n): string => "{$n} " . mb_strtolower($situations[$s] ?? $s), array_keys($counts), $counts))) ?>">
                                <?php foreach (['ok', 'resolved', 'not_applicable', 'in_progress', 'pending', 'issue'] as $s): ?>
                                    <?php if (!empty($counts[$s])): ?><i class="chk-s-<?= $s ?>" style="width:<?= round($counts[$s] * 100 / count($groupItems), 2) ?>%"></i><?php endif; ?>
                                <?php endforeach; ?>
                            </span></td>
                            <td></td>
                            <td class="chk-foot"><?= $withPhoto ?> de <?= count($groupItems) ?> com foto</td>
                            <td></td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        <?php endforeach; ?>
    </div>

    <?php if ($selected !== null): ?>
        <?php $s = $selected; $itemUrl = $url('/itens/' . (int)$s['id']); $err = $errors['item_' . $s['id']] ?? ''; ?>
        <aside class="erp-card chk-panel" id="ficha" aria-labelledby="insp-ficha-title">
            <header class="chk-panel__head">
                <div>
                    <span class="chk-panel__eyebrow"><?= $this->e($s['section']) ?><?= $s['requires_photo'] ? ' · foto obrigatória' : '' ?></span>
                    <h2 id="insp-ficha-title"><?= $this->e($s['label']) ?></h2>
                    <p><?= $this->e($inspection['template']) ?> nº <?= $id ?><?= $s['resolved_at'] ? ' · resolvido em ' . date('d/m/Y', strtotime((string)$s['resolved_at'])) : '' ?></p>
                </div>
                <a class="chk-panel__close" href="<?= $link($keep) ?>#item-<?= (int)$s['id'] ?>" aria-label="Fechar a ficha"><?= $icon('close', 'erp-icon--sm') ?></a>
            </header>
            <?php if ($err): ?><div class="erp-alert erp-alert--danger" role="alert" style="margin:12px 20px 0"><?= $this->e($err) ?></div><?php endif; ?>

            <?php if ($s['editable']): ?>
                <form method="post" action="<?= $itemUrl ?>/ficha" class="chk-panel__form" enctype="multipart/form-data" data-insp-item-form>
                    <?= csrf_input() ?>
                    <?php if ($keep): ?><input type="hidden" name="ver" value="<?= $this->e($filter) ?>"><?php endif; ?>
                    <input type="hidden" name="latitude" value=""><input type="hidden" name="longitude" value="">
                    <fieldset class="chk-seg">
                        <legend>Situação</legend>
                        <?php foreach ($choices($s) as $value => $text): ?>
                            <label class="chk-s-<?= $value ?>"><input type="radio" name="situation" value="<?= $value ?>"<?= $s['situation'] === $value ? ' checked' : '' ?>><span><?= $this->e($text) ?></span></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label class="chk-wide">Observação <span class="chk-muted">(obrigatória com problema)</span>
                        <textarea class="erp-textarea" name="note" rows="3" maxlength="1000"><?= $this->e((string)$s['note']) ?></textarea>
                    </label>
                    <div class="chk-grid">
                        <label>Responsável
                            <select class="erp-select" name="responsible_user_id">
                                <option value="">Ninguém</option>
                                <?php foreach ($staff as $person): ?>
                                    <option value="<?= $person['id'] ?>"<?= ($s['responsible']['id'] ?? 0) === $person['id'] ? ' selected' : '' ?>><?= $this->e($person['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Resolver até
                            <input class="erp-input" type="date" name="due_date" value="<?= $this->e((string)$s['due_date']) ?>">
                        </label>
                        <fieldset class="chk-crew-pick chk-wide">
                            <legend>Equipe do item <span>quem trabalha junto, além do responsável</span></legend>
                            <input type="hidden" name="team_present" value="1">
                            <?php $teamIds = array_column($s['team'], 'id'); ?>
                            <?php foreach ($staff as $person): ?>
                                <label class="chk-person"><input type="checkbox" name="team_user_ids[]" value="<?= $person['id'] ?>"<?= in_array($person['id'], $teamIds, true) ? ' checked' : '' ?>><?= $avatar((int)$person['id'], (string)$person['name'], 'chk-avatar chk-avatar--sm') ?><?= $this->e($person['name']) ?></label>
                            <?php endforeach; ?>
                        </fieldset>
                        <label>Fazer em (Meu Dia)
                            <input class="erp-input" type="date" name="work_date" value="<?= $this->e((string)$s['work_date']) ?>">
                        </label>
                    </div>
                    <p class="chk-myday-note"><?= $icon('calendar', 'erp-icon--sm') ?>
                        <?php
                        $scheduled = array_merge($s['in_my_day'] && $s['responsible'] ? [$s['responsible']['name']] : [],
                            array_column(array_filter($s['team'], static fn(array $m): bool => $m['in_my_day']), 'name'));
                        ?>
                        <?php if ($scheduled !== [] && $s['work_date'] && !in_array($s['situation'], ['ok', 'resolved', 'not_applicable'], true)): ?>
                            Está no Meu Dia de <?= $this->e($list($scheduled)) ?> em <?= $date($s['work_date']) ?>. Se o dia passar sem resolver, volta em vermelho para hoje.
                        <?php else: ?>
                            Com responsável ou equipe, o problema entra sozinho no Meu Dia de cada pessoa: no dia escolhido ou 3 dias antes do "Resolver até".
                        <?php endif; ?>
                    </p>
                    <?php if (!$completed && count($s['photos']) < InspectionService::MAX_PHOTOS_PER_ITEM): ?>
                        <label class="chk-wide">Foto (opcional)
                            <input class="erp-input" type="file" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment">
                        </label>
                    <?php endif; ?>
                    <div class="chk-actions">
                        <button type="submit" class="erp-btn erp-btn--primary">Salvar</button>
                        <a class="erp-btn" href="<?= $link($keep) ?>#item-<?= (int)$s['id'] ?>">Fechar</a>
                    </div>
                </form>
            <?php else: ?>
                <dl class="chk-facts">
                    <div><dt>Situação</dt><dd><?= $this->e($s['situation_label']) ?></dd></div>
                    <div><dt>Resolver até</dt><dd><?= $date($s['due_date']) ?></dd></div>
                    <div><dt>Responsável</dt><dd><?= $s['responsible'] ? $this->e($s['responsible']['name']) : '—' ?></dd></div>
                    <div><dt>Equipe</dt><dd><?= $s['team'] !== [] ? $this->e($list(array_column($s['team'], 'name'))) : '—' ?></dd></div>
                    <?php if ($s['note']): ?><div class="chk-wide"><dt>Observação</dt><dd><?= nl2br($this->e((string)$s['note'])) ?></dd></div><?php endif; ?>
                </dl>
            <?php endif; ?>

            <section class="chk-panel__section" id="fotos" aria-labelledby="insp-fotos">
                <h3 id="insp-fotos"><?= $icon('eye', 'erp-icon--sm') ?>Fotos (<?= count($s['photos']) ?> de <?= InspectionService::MAX_PHOTOS_PER_ITEM ?>)</h3>
                <?php if ($s['photos'] !== []): ?>
                    <div class="insp-photos">
                        <?php foreach ($s['photos'] as $photo): ?>
                            <figure>
                                <a href="<?= $url('/fotos/' . (int)$photo['id']) ?>" target="_blank" rel="noopener"><img src="<?= $url('/fotos/' . (int)$photo['id']) ?>" alt="Foto de <?= $this->e($s['label']) ?>" width="96" height="96" loading="lazy"></a>
                                <?php if ($s['editable'] && $status === 'in_progress'): ?>
                                    <form method="post" action="<?= $url('/fotos/' . (int)$photo['id'] . '/excluir') ?>" data-erp-confirm="Remover esta foto? Ela sai da vistoria e o arquivo é apagado." data-confirm-undo="nao" data-confirm-undo-text="Para repor, tire a foto de novo." data-confirm-action="Remover foto">
                                        <?= csrf_input() ?><input type="hidden" name="item" value="<?= (int)$s['id'] ?>">
                                        <button type="submit" aria-label="Remover foto">×</button>
                                    </form>
                                <?php endif; ?>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="chk-muted"><?= $s['requires_photo'] && $s['result'] !== 'not_applicable' ? 'Este item pede pelo menos uma foto para concluir a vistoria.' : 'Nenhuma foto neste item.' ?></p>
                <?php endif; ?>
                <p class="chk-muted">Cada foto guarda a hora e a posição do aparelho e vai no relatório em PDF.</p>
            </section>

            <section class="chk-panel__section" id="conversa" aria-labelledby="insp-conversa">
                <h3 id="insp-conversa"><?= $icon('megaphone', 'erp-icon--sm') ?>Conversa da equipe</h3>
                <?php if ($comments === []): ?><p class="chk-muted">Ninguém escreveu ainda. Combine aqui quem faz o quê.</p><?php endif; ?>
                <ol class="chk-talk-list">
                    <?php foreach ($comments as $c): ?>
                        <li>
                            <?= $avatar($c['author_id'] ?? null, (string)($c['author'] ?? '?'), 'chk-avatar chk-avatar--sm') ?>
                            <div><b><?= $this->e($c['author'] ?? 'Usuário removido') ?></b> <time datetime="<?= $this->e($c['created_at']) ?>"><?= date('d/m H:i', strtotime($c['created_at'])) ?></time>
                                <p><?= nl2br($this->e($c['body'])) ?></p></div>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <?php if ($canPerform && $status !== 'cancelled'): ?>
                    <form method="post" action="<?= $itemUrl ?>/conversa" class="chk-talk-form">
                        <?= csrf_input() ?>
                        <?php if ($keep): ?><input type="hidden" name="ver" value="<?= $this->e($filter) ?>"><?php endif; ?>
                        <label class="erp-sr-only" for="insp-body">Mensagem para a equipe</label>
                        <textarea class="erp-textarea" id="insp-body" name="body" rows="2" maxlength="2000" required placeholder="Escreva uma atualização para a equipe"></textarea>
                        <button type="submit" class="erp-btn">Enviar</button>
                    </form>
                <?php endif; ?>
            </section>
        </aside>
    <?php endif; ?>
</div>

<?php if ($inspection['editable']): ?>
    <section class="erp-card" id="concluir">
        <div class="erp-card__head"><div><h2>Concluir vistoria</h2><p>Todos os itens vistos e foto nos itens que pedem foto. Depois de concluída, os itens com problema continuam no quadro com a equipe até ficarem Resolvido.</p></div></div>
        <?php if (!empty($errors) && array_filter(array_keys($errors), static fn($k) => str_starts_with((string)$k, 'item_'))): ?>
            <div class="erp-alert erp-alert--danger" role="alert"><div><strong>Faltam itens</strong>
                <ul style="margin:6px 0 0;padding-left:18px"><?php foreach ($errors as $key => $message): if (!str_starts_with((string)$key, 'item_')) { continue; } ?>
                    <li><a href="#<?= $this->e(str_replace('item_', 'item-', (string)$key)) ?>"><?= $this->e($message) ?></a></li>
                <?php endforeach; ?></ul></div></div>
        <?php endif; ?>
        <form class="erp-form" method="post" action="<?= $url('/concluir') ?>">
            <?= csrf_input() ?>
            <div class="erp-field">
                <label for="insp-summary">Resumo para o relatório</label>
                <textarea class="erp-textarea" id="insp-summary" name="summary" rows="4" maxlength="4000" placeholder="Principais pontos, combinados com o zelador, próximos passos"><?= $this->e((string)($inspection['summary'] ?? '')) ?></textarea>
                <?php if (isset($errors['summary'])): ?><span class="erp-field__error"><?= $this->e($errors['summary']) ?></span><?php endif; ?>
            </div>
            <div class="insp-actions"><button class="erp-btn erp-btn--primary" type="submit"><?= $icon('check', 'erp-icon--sm') ?>Concluir vistoria</button></div>
        </form>
        <details id="cancelar" style="margin-top:16px">
            <summary class="insp-muted">Cancelar esta vistoria</summary>
            <form class="erp-form" method="post" action="<?= $url('/cancelar') ?>" style="margin-top:8px">
                <?= csrf_input() ?>
                <div class="erp-field">
                    <label for="insp-reason">Motivo</label>
                    <input class="erp-input" id="insp-reason" name="reason" maxlength="1000" required>
                    <?php if (isset($errors['reason'])): ?><span class="erp-field__error"><?= $this->e($errors['reason']) ?></span><?php endif; ?>
                </div>
                <div class="insp-actions"><button class="erp-btn erp-btn--danger" type="submit">Cancelar vistoria</button></div>
            </form>
        </details>
    </section>
    <div class="insp-sticky">
        <span class="insp-muted"><?= $answered ?>/<?= $total ?> vistos</span>
        <a class="erp-btn erp-btn--primary" href="#concluir">Ir para conclusão</a>
    </div>
<?php elseif ($completed): ?>
    <?php if (!empty($inspection['summary'])): ?>
        <section class="erp-card"><div class="erp-card__head"><h2>Resumo</h2></div><p><?= nl2br($this->e((string)$inspection['summary'])) ?></p></section>
    <?php endif; ?>
    <section class="erp-card" id="enviar">
        <div class="erp-card__head"><div><h2>Enviar relatório</h2><p>O PDF com fotos vai anexado. Use vírgulas para separar até 10 e-mails (síndico, conselho, zelador).</p></div></div>
        <?php if ($canPerform): ?>
            <form class="erp-form" method="post" action="<?= $url('/enviar') ?>">
                <?= csrf_input() ?>
                <div class="erp-field">
                    <label for="insp-recipients">Destinatários</label>
                    <input class="erp-input" id="insp-recipients" name="recipients" type="text" inputmode="email" autocomplete="off" data-cx-suggest="email" data-cx-suggest-multiple data-cx-suggest-condominium="<?= (int)$inspection['condominium_id'] ?>" placeholder="sindico@exemplo.com, conselho@exemplo.com" required<?= isset($errors['recipients']) ? ' aria-invalid="true"' : '' ?>>
                    <?php if (isset($errors['recipients'])): ?><span class="erp-field__error"><?= $this->e($errors['recipients']) ?></span><?php endif; ?>
                </div>
                <div class="erp-field">
                    <label for="insp-message">Mensagem (opcional)</label>
                    <textarea class="erp-textarea" id="insp-message" name="message" rows="3" maxlength="2000"></textarea>
                </div>
                <div class="insp-actions"><button class="erp-btn erp-btn--primary" type="submit">Enviar relatório</button></div>
            </form>
        <?php endif; ?>
        <?php if ($inspection['deliveries'] !== []): ?>
            <h3 style="margin-top:16px;font-size:14px">Envios</h3>
            <ul class="insp-muted">
                <?php foreach ($inspection['deliveries'] as $delivery): ?>
                    <li><?= $this->e($delivery['recipient_email']) ?> · <?= date('d/m/Y H:i', strtotime((string)$delivery['queued_at'])) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
<?php endif; ?>

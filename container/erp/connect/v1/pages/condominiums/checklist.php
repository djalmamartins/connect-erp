<?php
/**
 * Checklist de chegada do condomínio (ADR 0013) em quadro de equipe (ADR 0694, proposta B escolhida pelo Djalma).
 *
 * - Tabela por categoria: situação colorida na célula (troca com um clique), responsável, prazo e dia no Meu Dia,
 *   linha do tempo, documento e se está no app do morador; resumo colorido por grupo.
 * - Ficha do item ao lado (?item=ID): situação, datas, responsável, observação, anexos e conversa da equipe.
 * - Filtros pequenos (?ver=): todos, pendentes, vencendo, em dia, sem anexo e comigo.
 *
 * @var array{id:int,name:string,document:?string,status:string} $condominium
 * @var list<array<string,mixed>> $items
 * @var array{total:int,done:int,open:int,pending:int,attention:int,progress:int,by_situation:array<string,int>} $summary
 * @var bool $canManage
 * @var bool $canAttach
 * @var list<array{id:int,name:string}> $responsibles
 * @var int $editing
 * @var list<array<string,mixed>> $comments
 * @var string $filter
 * @var int $userId
 * @var array{bills:list<array<string,mixed>>,finance_owner:?string,missing:list<array{key:string,label:string}>,total_cents:int}|null $fixedBills
 * @var bool $canRecurring
 */

use Source\Controllers\Erp\Connect\OperationScreens;
use Source\Services\Erp\VirtualDisk;
use Source\Services\OnboardingAttachments;
use Source\Services\OnboardingChecklist;

$this->layout('default');
$cssFile = dirname(__DIR__, 2) . '/assets/css/checklist.css';
$categories = OnboardingChecklist::CATEGORY_LABELS;
$situations = OnboardingChecklist::SITUATION_LABELS;
$statuses = OnboardingChecklist::STATUS_LABELS;
$canAttach ??= false;
$comments ??= [];
$userId ??= 0;
$items = array_map(static fn(array $i): array => $i + ['team' => []], $items);
$filter ??= 'todos';
$base = erp_url('/condominios/' . (int)$condominium['id'] . '/checklist');
$date = static fn(?string $value): string => $value ? date('d/m/Y', strtotime($value)) : '—';
$short = static fn(?string $value): string => $value ? date('d/m', strtotime($value)) : '';
$list = static function (array $names): string {
    $names = array_values($names);
    return count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' e ' . end($names) : (string)($names[0] ?? '');
};
// Foto do perfil ou as iniciais (avatar único, ADR 0699); as fotos da página saem numa consulta só.
\Source\Support\Avatar::preload(array_merge(
    array_map(static fn(array $i): ?int => $i['responsible']['id'] ?? null, $items),
    array_merge([], ...array_map(static fn(array $i): array => array_column($i['team'] ?? [], 'id'), $items)),
    array_column($comments, 'author_id'),
    array_column($responsibles ?? [], 'id'),
));
$avatar = static fn(?int $userId, string $name, string $class = 'chk-avatar', bool $title = true, ?string $tip = null): string => \Source\Support\Avatar::forUser($userId, $name, $class, $tip ?? ($title ? $name : ''));
$today = date('Y-m-d');
$days = static fn(string $from, string $to): int => (int)(new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a');

// Filtros pequenos no lugar da barra grande (pedido do Djalma, 28/11).
$filters = [
    'todos' => ['Todos', static fn(array $i): bool => true],
    'pendentes' => ['Pendentes', static fn(array $i): bool => in_array($i['status'], ['pending', 'action_required', 'in_progress'], true)],
    'vencendo' => ['Vencendo ou vencidos', static fn(array $i): bool => in_array($i['situation'], ['expiring', 'expired', 'overdue'], true)],
    'em-dia' => ['Em dia', static fn(array $i): bool => in_array($i['status'], ['regular', 'not_applicable'], true)],
    'sem-anexo' => ['Sem anexo', static fn(array $i): bool => $i['attachments'] === [] && $i['status'] !== 'not_applicable'],
    'comigo' => ['Comigo', static fn(array $i): bool => ($i['responsible']['id'] ?? 0) === $userId
        || in_array($userId, array_column($i['team'], 'id'), true)],
];
$filter = isset($filters[$filter]) ? $filter : 'todos';
$visible = array_values(array_filter($items, $filters[$filter][1]));
$grouped = [];
foreach ($visible as $item) {
    $grouped[$item['category']][] = $item;
}
$selected = null;
foreach ($items as $item) {
    if ($item['id'] === $editing) {
        $selected = $item;
    }
}
$link = static fn(array $params): string => $base . ($params ? '?' . http_build_query($params) : '');
$keep = $filter !== 'todos' ? ['ver' => $filter] : [];

/** Linha do tempo de um item (cor, largura e texto). */
$timeline = static function (array $i) use ($today, $days): array {
    if ($i['situation'] === 'overdue') {
        return ['bad', 100, 'atrasado ' . abs($days($today, (string)$i['due_date'])) . ' dias'];
    }
    if ($i['situation'] === 'expired') {
        return ['bad', 100, 'venceu há ' . abs($days($today, (string)$i['expires_at'])) . ' dias'];
    }
    if ($i['situation'] === 'expiring') {
        $left = $days($today, (string)$i['expires_at']);
        return ['warn', 90, $left === 0 ? 'vence hoje' : 'vence em ' . $left . ($left === 1 ? ' dia' : ' dias')];
    }
    if (in_array($i['status'], OnboardingChecklist::OPEN_STATUSES, true) && $i['due_date']) {
        $left = $days($today, (string)$i['due_date']);
        return [$i['status'] === 'in_progress' ? 'progress' : 'action', max(8, min(92, 100 - $left * 100 / 30)), $left === 0 ? 'prazo hoje' : 'faltam ' . $left . ($left === 1 ? ' dia' : ' dias')];
    }
    if ($i['status'] === 'regular') {
        return ['ok', 100, 'em dia'];
    }
    return ['', 0, ''];
};
?>
<link rel="stylesheet" href="<?= themeErp('/assets/css/checklist.css') . '?v=' . (is_file($cssFile) ? filemtime($cssFile) : 0) ?>">

<?php
ob_start();
if ($canCatalog ?? false): ?><a class="erp-btn" href="<?= erp_url('/checklist/catalogo') ?>"><?= $icon('settings', 'erp-icon--sm') ?>Itens do catálogo</a><?php endif;
if ($items !== [] && $canManage): ?>
    <form method="post" action="<?= $base ?>/iniciar" class="chk-sync">
        <?= csrf_input() ?>
        <button type="submit" class="erp-btn"><?= $icon('download', 'erp-icon--sm') ?>Atualizar com o catálogo</button>
    </form>
    <a class="erp-btn erp-btn--primary" href="#novo-item"><?= $icon('plus', 'erp-icon--sm') ?>Nova pendência</a>
<?php endif;
$actions = (string)ob_get_clean();
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $condominium['name'],
    'pageTitle' => 'Checklist de chegada',
    'pageLead' => 'Tudo o que o ' . $condominium['name'] . ' precisa ter em ordem. A equipe trabalha junta aqui: cada item tem responsável, dia no Meu Dia, documento e conversa.',
    'pageActions' => $actions,
]);
?>

<?= flash() ?>

<?php if ($items === []): ?>
    <section class="erp-card chk-start" role="status">
        <?= $icon('clipboard') ?>
        <h2>Checklist ainda não iniciado</h2>
        <p>Ao iniciar, os itens do catálogo da Connect (CNPJ, convenção, AVCB, extintores, seguro e outros) são criados para este condomínio como “A verificar”.</p>
        <?php if ($canManage): ?>
            <form method="post" action="<?= $base ?>/iniciar">
                <?= csrf_input() ?>
                <button type="submit" class="erp-btn erp-btn--primary"><?= $icon('check', 'erp-icon--sm') ?>Iniciar checklist de chegada</button>
            </form>
        <?php else: ?>
            <p>Peça a quem gerencia condomínios para iniciar o checklist.</p>
        <?php endif; ?>
    </section>
<?php else: ?>
    <?php
    $pct = (int)$summary['progress'];
    $circ = 2 * M_PI * 20;
    $people = [];
    foreach ($items as $item) {
        if ($item['responsible']) {
            $people[$item['responsible']['id']] = $item['responsible']['name'];
        }
        foreach ($item['team'] as $member) {
            $people[$member['id']] = $member['name'];
        }
    }
    ?>
    <section class="chk-top" aria-label="Resumo do checklist">
        <div class="chk-ring" role="img" aria-label="<?= $pct ?>% em ordem">
            <svg viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="20" class="chk-ring__bg"/><circle cx="24" cy="24" r="20" class="chk-ring__fg" stroke-dasharray="<?= round($circ * $pct / 100, 2) ?> <?= round($circ, 2) ?>"/></svg>
        </div>
        <div class="chk-top__text">
            <strong><?= $pct ?>% em ordem</strong>
            <span><?= (int)$summary['done'] ?> de <?= (int)$summary['total'] ?> itens resolvidos<?php if ($summary['attention'] > 0): ?> · <b class="chk-red"><?= (int)$summary['attention'] ?> vencido(s) ou vencendo</b><?php endif; ?></span>
        </div>
        <?php if ($people !== []): ?>
            <div class="chk-team" aria-label="Equipe com itens neste checklist">
                <?php foreach (array_slice($people, 0, 6, true) as $personId => $name): ?><?= $avatar((int)$personId, $name) ?><?php endforeach; ?>
                <span class="chk-team__label"><?= count($people) ?> na equipe</span>
            </div>
        <?php endif; ?>
    </section>

    <nav class="chk-filters" aria-label="Filtrar itens">
        <?php foreach ($filters as $key => [$label, $test]): ?>
            <?php $count = count(array_filter($items, $test)); ?>
            <a class="chk-chip<?= $filter === $key ? ' is-on' : '' ?>" href="<?= $link($key === 'todos' ? [] : ['ver' => $key]) ?>"<?= $filter === $key ? ' aria-current="true"' : '' ?>><?= $this->e($label) ?> <b><?= $count ?></b></a>
        <?php endforeach; ?>
        <a class="chk-chip chk-chip--link" href="<?= erp_url('/documentos/disco-virtual?condominio=' . (int)$condominium['id'] . '&pasta=documentos') ?>"><?= $icon('file', 'erp-icon--sm') ?>Documentos do prédio</a>
    </nav>

    <div class="chk-board<?= $selected ? ' has-panel' : '' ?>">
        <div class="chk-groups">
            <?php if ($visible === []): ?>
                <section class="erp-card chk-empty" role="status"><p>Nenhum item neste filtro.</p><a class="erp-btn" href="<?= $base ?>">Ver todos</a></section>
            <?php endif; ?>
            <?php foreach ($categories as $category => $label): ?>
                <?php if (empty($grouped[$category])) { continue; } ?>
                <?php $groupItems = $grouped[$category]; ?>
                <section class="chk-group chk-cat-<?= $this->e($category) ?>" aria-labelledby="chk-<?= $category ?>">
                    <h2 class="chk-group__title" id="chk-<?= $category ?>"><?= $this->e($label) ?> <span><?= count($groupItems) ?> <?= count($groupItems) === 1 ? 'item' : 'itens' ?></span></h2>
                    <div class="chk-table-wrap">
                        <table class="chk-table">
                            <colgroup><col class="c-item"><col class="c-who"><col class="c-status"><col class="c-date"><col class="c-time"><col class="c-doc"><col class="c-app"></colgroup>
                            <thead><tr><th scope="col">Item</th><th scope="col">Responsável</th><th scope="col">Situação</th><th scope="col">Prazo / Meu Dia</th><th scope="col">Linha do tempo</th><th scope="col">Documento</th><th scope="col">No app</th></tr></thead>
                            <tbody>
                            <?php foreach ($groupItems as $item): ?>
                                <?php
                                [$tlClass, $tlWidth, $tlText] = $timeline($item);
                                $open = $link(['item' => $item['id']] + $keep);
                                $shared = array_filter($item['attachments'], static fn(array $a): bool => $a['shared_with_residents']);
                                $itemDate = $item['status'] === 'regular' ? $item['expires_at'] : $item['due_date'];
                                ?>
                                <tr id="item-<?= (int)$item['id'] ?>"<?= $item['id'] === $editing ? ' class="is-selected" aria-current="true"' : '' ?>>
                                    <th scope="row" class="chk-name">
                                        <a href="<?= $open ?>#ficha"><?= $this->e($item['title']) ?></a>
                                        <span class="chk-name__meta">
                                            <?php if ($item['comments_count'] > 0): ?><span class="chk-talk" title="Mensagens da equipe"><?= $icon('megaphone', 'erp-icon--sm') ?><?= (int)$item['comments_count'] ?></span><?php endif; ?>
                                            <?php if ($item['protocol']): ?><code><?= $this->e($item['protocol']) ?></code><?php endif; ?>
                                        </span>
                                    </th>
                                    <?php $crew = array_merge($item['responsible'] ? [$item['responsible'] + ['lead' => true]] : [], $item['team']); ?>
                                    <td class="chk-who"><?php if ($crew !== []): ?><span class="chk-crew"><?php foreach (array_slice($crew, 0, 3) as $p): ?><?= $avatar((int)$p['id'], (string)$p['name'], 'chk-avatar' . (!empty($p['lead']) ? ' chk-avatar--lead' : ''), false, (string)$p['name'] . (!empty($p['lead']) ? ' (responsável)' : ' (equipe)')) ?><?php endforeach; ?><?php if (count($crew) > 3): ?><span class="chk-avatar chk-avatar--more" title="<?= $this->e(implode(', ', array_column(array_slice($crew, 3), 'name'))) ?>">+<?= count($crew) - 3 ?></span><?php endif; ?></span><span class="erp-sr-only"><?= $this->e(implode(', ', array_column($crew, 'name'))) ?></span><?php else: ?><span class="chk-nobody" title="Sem responsável"><?= $icon('user', 'erp-icon--sm') ?><span class="erp-sr-only">Sem responsável</span></span><?php endif; ?></td>
                                    <td class="chk-status chk-s-<?= $this->e($item['situation']) ?>">
                                        <?php if ($canManage): ?>
                                            <details class="chk-status__menu" data-erp-float>
                                                <summary><?= $this->e($situations[$item['situation']] ?? $item['situation']) ?><span class="erp-sr-only">: trocar a situação</span></summary>
                                                <form method="post" action="<?= $base ?>/itens/<?= (int)$item['id'] ?>" class="chk-status__list" data-erp-float-menu>
                                                    <?= csrf_input() ?>
                                                    <?php foreach ($statuses as $value => $text): ?>
                                                        <button type="submit" name="status" value="<?= $value ?>" class="chk-s-<?= $value ?><?= $item['status'] === $value ? ' is-current' : '' ?>"><?= $this->e($text) ?></button>
                                                    <?php endforeach; ?>
                                                </form>
                                            </details>
                                        <?php else: ?>
                                            <span><?= $this->e($situations[$item['situation']] ?? $item['situation']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="chk-date<?= in_array($item['situation'], ['overdue', 'expired'], true) ? ' chk-red' : '' ?>">
                                        <?= $date($itemDate) ?>
                                        <?php if (($item['in_my_day'] || in_array(true, array_column($item['team'], 'in_my_day'), true)) && $item['work_date'] && !in_array($item['status'], ['regular', 'not_applicable'], true)): ?>
                                            <span class="chk-myday" title="Dia no Meu Dia de <?= $this->e($list(array_column($crew, 'name'))) ?>"><?= $icon('calendar', 'erp-icon--sm') ?>Meu Dia <?= $item['work_date'] === $today ? 'hoje' : $short($item['work_date']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="chk-time"><span class="chk-bar chk-bar--<?= $tlClass ?>"><i style="width:<?= (int)$tlWidth ?>%"></i><span><?= $this->e($tlText) ?></span></span></td>
                                    <td class="chk-doc">
                                        <?php if ($item['attachments'] !== []): ?>
                                            <?php $first = $item['attachments'][0]; ?>
                                            <a class="chk-file" href="<?= $open ?>#anexos" title="<?= $this->e($first['original_name']) ?>"><?= $icon('file', 'erp-icon--sm') ?><span><?= $this->e($first['title']) ?></span><?php if (count($item['attachments']) > 1): ?><b>+<?= count($item['attachments']) - 1 ?></b><?php endif; ?></a>
                                        <?php elseif ($canAttach && $item['status'] !== 'not_applicable'): ?>
                                            <a class="chk-attach" href="<?= $open ?>#anexos"><?= $icon('plus', 'erp-icon--sm') ?>anexar</a>
                                        <?php else: ?>—<?php endif; ?>
                                    </td>
                                    <td class="chk-app"><?php if ($shared !== []): ?><span class="chk-app__on" title="Disponível no app do morador"><?= $icon('check', 'erp-icon--sm') ?><span class="erp-sr-only">Sim</span></span><?php else: ?><span aria-label="Não">—</span><?php endif; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                            <?php
                            $counts = array_count_values(array_column($groupItems, 'situation'));
                            $withFile = count(array_filter($groupItems, static fn(array $i): bool => $i['attachments'] !== []));
                            ?>
                            <tr>
                                <td><?php if ($canManage): ?><a class="chk-add" href="<?= $link(['novo' => $category]) ?>#novo-item"><?= $icon('plus', 'erp-icon--sm') ?>Adicionar item</a><?php endif; ?></td>
                                <td></td>
                                <td><span class="chk-battery" role="img" aria-label="<?= $this->e(implode(', ', array_map(static fn(string $s, int $n): string => "{$n} " . mb_strtolower($situations[$s] ?? $s), array_keys($counts), $counts))) ?>">
                                    <?php foreach (['regular', 'not_applicable', 'in_progress', 'expiring', 'pending', 'action_required', 'overdue', 'expired'] as $s): ?>
                                        <?php if (!empty($counts[$s])): ?><i class="chk-s-<?= $s ?>" style="width:<?= round($counts[$s] * 100 / count($groupItems), 2) ?>%"></i><?php endif; ?>
                                    <?php endforeach; ?>
                                </span></td>
                                <td></td><td></td>
                                <td class="chk-foot"><?= $withFile ?> de <?= count($groupItems) ?> com arquivo</td>
                                <td></td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </section>
            <?php endforeach; ?>

            <?php if ($canManage): ?>
                <section class="erp-card chk-new" id="novo-item" aria-labelledby="chk-novo">
                    <h2 id="chk-novo">Nova pendência</h2>
                    <p>Algo fora do catálogo que precisa de protocolo e prazo.</p>
                    <form method="post" action="<?= $base ?>/itens" class="chk-form">
                        <?= csrf_input() ?>
                        <label>Categoria
                            <select class="erp-select" name="category" required>
                                <?php foreach ($categories as $value => $text): ?>
                                    <option value="<?= $value ?>"<?= ($_GET['novo'] ?? '') === $value ? ' selected' : '' ?>><?= $this->e($text) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="chk-wide">O que precisa ser feito
                            <input class="erp-input" type="text" name="title" maxlength="160" required placeholder="Ex.: Portão da garagem sem contrato de manutenção">
                        </label>
                        <div class="chk-actions"><button type="submit" class="erp-btn erp-btn--primary">Registrar e gerar protocolo</button></div>
                    </form>
                </section>
            <?php endif; ?>
        </div>

        <?php if ($selected !== null): ?>
            <?php $s = $selected; $itemUrl = $base . '/itens/' . (int)$s['id']; ?>
            <aside class="erp-card chk-panel" id="ficha" aria-labelledby="chk-ficha-title">
                <header class="chk-panel__head">
                    <div>
                        <span class="chk-panel__eyebrow"><?= $this->e($categories[$s['category']] ?? '') ?><?php if ($s['protocol']): ?> · <code><?= $this->e($s['protocol']) ?></code><?php endif; ?></span>
                        <h2 id="chk-ficha-title"><?= $this->e($s['title']) ?></h2>
                        <?php if ($s['description']): ?><p><?= $this->e($s['description']) ?></p><?php endif; ?>
                    </div>
                    <a class="chk-panel__close" href="<?= $link($keep) ?>#item-<?= (int)$s['id'] ?>" aria-label="Fechar a ficha"><?= $icon('close', 'erp-icon--sm') ?></a>
                </header>

                <?php if ($canManage): ?>
                    <form method="post" action="<?= $itemUrl ?>" class="chk-panel__form">
                        <?= csrf_input() ?>
                        <input type="hidden" name="keep_open" value="1">
                        <fieldset class="chk-seg">
                            <legend>Situação</legend>
                            <?php foreach ($statuses as $value => $text): ?>
                                <label class="chk-s-<?= $value ?>"><input type="radio" name="status" value="<?= $value ?>"<?= $s['status'] === $value ? ' checked' : '' ?>><span><?= $this->e($text) ?></span></label>
                            <?php endforeach; ?>
                        </fieldset>
                        <div class="chk-grid">
                            <label>Prazo para regularizar
                                <input class="erp-input" type="date" name="due_date" value="<?= $this->e((string)$s['due_date']) ?>">
                            </label>
                            <label>Validade do documento
                                <input class="erp-input" type="date" name="expires_at" value="<?= $this->e((string)$s['expires_at']) ?>">
                            </label>
                            <label>Responsável
                                <select class="erp-select" name="responsible_user_id">
                                    <option value="">Ninguém</option>
                                    <?php foreach ($responsibles as $person): ?>
                                        <option value="<?= $person['id'] ?>"<?= ($s['responsible']['id'] ?? 0) === $person['id'] ? ' selected' : '' ?>><?= $this->e($person['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <fieldset class="chk-crew-pick chk-wide">
                                <legend>Equipe do item <span>quem trabalha junto, além do responsável</span></legend>
                                <input type="hidden" name="team_present" value="1">
                                <?php $teamIds = array_column($s['team'], 'id'); ?>
                                <?php foreach ($responsibles as $person): ?>
                                    <label class="chk-person"><input type="checkbox" name="team_user_ids[]" value="<?= $person['id'] ?>"<?= in_array($person['id'], $teamIds, true) ? ' checked' : '' ?>><?= $avatar((int)$person['id'], (string)$person['name'], 'chk-avatar chk-avatar--sm', false) ?><?= $this->e($person['name']) ?></label>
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
                            <?php if ($scheduled !== [] && $s['work_date'] && !in_array($s['status'], ['regular', 'not_applicable'], true)): ?>
                                Está no Meu Dia de <?= $this->e($list($scheduled)) ?> em <?= $date($s['work_date']) ?>. Se o dia passar sem conclusão, volta em vermelho para hoje.
                            <?php else: ?>
                                Com responsável ou equipe, o item entra sozinho no Meu Dia de cada pessoa: no dia escolhido ou 3 dias antes do prazo.
                            <?php endif; ?>
                        </p>
                        <label class="chk-wide">Observação
                            <textarea class="erp-textarea" name="notes" rows="3" maxlength="2000"><?= $this->e((string)$s['notes']) ?></textarea>
                        </label>
                        <div class="chk-actions">
                            <button type="submit" class="erp-btn erp-btn--primary">Salvar</button>
                            <a class="erp-btn" href="<?= $link($keep) ?>#item-<?= (int)$s['id'] ?>">Fechar</a>
                        </div>
                    </form>
                <?php else: ?>
                    <dl class="chk-facts">
                        <div><dt>Situação</dt><dd><?= $this->e($situations[$s['situation']] ?? $s['situation']) ?></dd></div>
                        <div><dt>Prazo</dt><dd><?= $date($s['due_date']) ?></dd></div>
                        <div><dt>Validade</dt><dd><?= $date($s['expires_at']) ?></dd></div>
                        <div><dt>Responsável</dt><dd><?= $s['responsible'] ? $this->e($s['responsible']['name']) : '—' ?></dd></div>
                        <div><dt>Equipe</dt><dd><?= $s['team'] !== [] ? $this->e($list(array_column($s['team'], 'name'))) : '—' ?></dd></div>
                        <?php if ($s['notes']): ?><div class="chk-wide"><dt>Observação</dt><dd><?= nl2br($this->e($s['notes'])) ?></dd></div><?php endif; ?>
                    </dl>
                <?php endif; ?>

                <?php if (($fixedBills ?? null) !== null): ?>
                    <?php
                    // Contas fixas do condomínio (ADR 0724): os lançamentos fixos de despesa e as contas comuns que faltam.
                    $fbNew = static fn(?string $key): string => erp_url('/financeiro/lancamentos-fixos/novo') . '?' . http_build_query(array_filter([
                        'condominio' => (int)$condominium['id'], 'conta' => $key, 'checklist' => (int)$s['id']], static fn($v): bool => $v !== null));
                    $fbMoney = static fn(int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
                    ?>
                    <section class="chk-panel__section chk-bills" id="contas-fixas" aria-labelledby="chk-contas">
                        <h3 id="chk-contas"><?= $icon('calendar', 'erp-icon--sm') ?>Contas fixas cadastradas</h3>
                        <p class="chk-bills__lead">
                            Cada conta vira um lançamento fixo e aparece no Meu Dia, no dia do vencimento,
                            <?= ($fixedBills['finance_owner'] ?? null) !== null ? 'de ' . $this->e($fixedBills['finance_owner']) . ', ' : '' ?>de quem está marcado neste item
                            (responsável e equipe) e de todos do Financeiro e do Auxiliar administrativo.
                            Débito automático aparece no dia para conferir se caiu. Sem baixa até o meio-dia, a administração é avisada.
                        </p>
                        <?php if ($fixedBills['bills'] === []): ?>
                            <p class="chk-bills__empty">Nenhuma conta fixa cadastrada neste condomínio ainda.</p>
                        <?php else: ?>
                            <ul class="chk-bills__list">
                                <?php foreach ($fixedBills['bills'] as $bill): ?>
                                    <li>
                                        <a href="<?= erp_url('/financeiro/lancamentos-fixos/' . (int)$bill['id']) ?>"><?= $this->e($bill['description']) ?></a>
                                        <span><?= $this->e($bill['due_label']) ?><?= $bill['payment_label'] ? ' · ' . $this->e($bill['payment_label']) : '' ?></span>
                                        <b><?= $fbMoney((int)$bill['amount_cents']) ?><?= $bill['amount_varies'] ? ' <small>previsto</small>' : '' ?></b>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <p class="chk-bills__total"><?= count($fixedBills['bills']) ?> <?= count($fixedBills['bills']) === 1 ? 'conta' : 'contas' ?> · <?= $fbMoney((int)$fixedBills['total_cents']) ?> por mês</p>
                        <?php endif; ?>
                        <?php if ($canRecurring ?? false): ?>
                            <?php if ($fixedBills['missing'] !== []): ?>
                                <p class="chk-bills__hint">Falta cadastrar? Toque na conta para abrir o cadastro já preenchido:</p>
                                <div class="chk-bills__chips">
                                    <?php foreach ($fixedBills['missing'] as $miss): ?>
                                        <a class="erp-btn erp-btn--sm" href="<?= $this->e($fbNew($miss['key'])) ?>"><?= $icon('plus', 'erp-icon--sm') ?><?= $this->e($miss['label']) ?></a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <a class="erp-btn erp-btn--primary erp-btn--sm" href="<?= $this->e($fbNew(null)) ?>"><?= $icon('plus', 'erp-icon--sm') ?>Outra conta fixa</a>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <section class="chk-panel__section" id="anexos" aria-labelledby="chk-anexos">
                    <h3 id="chk-anexos"><?= $icon('file', 'erp-icon--sm') ?>Documentos</h3>
                    <?php foreach ($s['attachments'] as $a): ?>
                        <div class="chk-attachment">
                            <span class="chk-attachment__type"><?= $this->e(strtoupper(VirtualDisk::extension($a['original_name']) ?: 'ARQ')) ?></span>
                            <div class="chk-attachment__body">
                                <strong><?= $this->e($a['title']) ?></strong>
                                <small><?= $this->e(OperationScreens::fileSize($a['size_bytes'])) ?> · <?= $this->e($a['folder_label']) ?><?= $a['shared_with_residents'] ? ' · <span class="chk-app-pill">no app do morador</span>' : ' · só equipe' ?></small>
                            </div>
                            <div class="chk-attachment__actions">
                                <?php if ($a['downloadable']): ?><a class="erp-btn erp-btn--sm" href="<?= url('/api/v1/documents/' . (int)$a['document_id'] . '/download') ?>" download aria-label="Baixar <?= $this->e($a['title']) ?>"><?= $icon('download', 'erp-icon--sm') ?></a><?php endif; ?>
                                <?php if ($canAttach): ?>
                                    <form method="post" action="<?= $itemUrl ?>/anexos/<?= (int)$a['id'] ?>/app">
                                        <?= csrf_input() ?><input type="hidden" name="shared" value="<?= $a['shared_with_residents'] ? '0' : '1' ?>">
                                        <button type="submit" class="erp-btn erp-btn--sm"><?= $a['shared_with_residents'] ? 'Tirar do app' : 'Mostrar no app' ?></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canManage): ?>
                                    <form method="post" action="<?= $itemUrl ?>/anexos/<?= (int)$a['id'] ?>/remover">
                                        <?= csrf_input() ?>
                                        <button type="submit" class="erp-btn erp-btn--sm" aria-label="Tirar <?= $this->e($a['title']) ?> do item"><?= $icon('trash', 'erp-icon--sm') ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($canAttach): ?>
                        <?php $defaultFolder = OnboardingAttachments::folderFor($s['category'], $s['code']); ?>
                        <form method="post" action="<?= $itemUrl ?>/anexos" enctype="multipart/form-data" class="chk-upload">
                            <?= csrf_input() ?>
                            <label class="chk-wide">Arquivo (PDF ou imagem, até 20 MB)
                                <input class="erp-input" type="file" name="file" data-cx-upload-size="compact" required accept=".pdf,.png,.jpg,.jpeg,.webp,.docx,.xlsx,.odt,.ods">
                            </label>
                            <label>Nome que aparece
                                <input class="erp-input" type="text" name="title" maxlength="160" value="<?= $this->e($s['title']) ?>">
                            </label>
                            <label>Pasta em Documentos
                                <select class="erp-select" name="folder">
                                    <?php foreach (VirtualDisk::FOLDERS as $value => $text): ?>
                                        <option value="<?= $value ?>"<?= $value === $defaultFolder ? ' selected' : '' ?>><?= $this->e($text) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="chk-check chk-wide"><input type="checkbox" name="shared" value="1"<?= OnboardingAttachments::sharedByDefault($s['category']) ? ' checked' : '' ?>> Mostrar no app do morador (para download, sem aviso por e-mail)</label>
                            <div class="chk-actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('upload', 'erp-icon--sm') ?>Anexar e guardar</button></div>
                        </form>
                    <?php elseif ($s['attachments'] === []): ?>
                        <p class="chk-muted">Nenhum documento anexado.</p>
                    <?php endif; ?>
                </section>

                <section class="chk-panel__section" id="conversa" aria-labelledby="chk-conversa">
                    <h3 id="chk-conversa"><?= $icon('megaphone', 'erp-icon--sm') ?>Conversa da equipe</h3>
                    <?php if ($comments === []): ?><p class="chk-muted">Ninguém escreveu ainda. Combine aqui quem faz o quê.</p><?php endif; ?>
                    <ol class="chk-talk-list">
                        <?php foreach ($comments as $c): ?>
                            <li>
                                <?= $avatar($c['author_id'] ?? null, (string)($c['author'] ?? '?'), 'chk-avatar chk-avatar--sm', false) ?>
                                <div><b><?= $this->e($c['author'] ?? 'Usuário removido') ?></b> <time datetime="<?= $this->e($c['created_at']) ?>"><?= date('d/m H:i', strtotime($c['created_at'])) ?></time>
                                    <p><?= nl2br($this->e($c['body'])) ?></p></div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <form method="post" action="<?= $itemUrl ?>/conversa" class="chk-talk-form">
                        <?= csrf_input() ?>
                        <label class="erp-sr-only" for="chk-body">Mensagem para a equipe</label>
                        <textarea class="erp-textarea" id="chk-body" name="body" rows="2" maxlength="2000" required placeholder="Escreva uma atualização para a equipe"></textarea>
                        <button type="submit" class="erp-btn">Enviar</button>
                    </form>
                </section>
            </aside>
        <?php endif; ?>
    </div>
<?php endif; ?>

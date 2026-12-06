<?php
/**
 * Disco Virtual (AP-122, ADR 0047, 0049 e 0782) com dados reais, no contexto da barra superior: cartões das pastas
 * com quantidade e tamanho ($diskSummary), lista na largura toda ($diskFiles de OperationScreens::virtualDiskData),
 * ações só com ícone (a dica vem do aria-label, ADR 0765), "Enviar arquivo" numa janela e "Quem vê no app" com
 * chavinhas (todos os moradores, síndico, conselho, proprietários, inquilinos). Enviar, quem vê, baixar e excluir
 * usam a API /api/v1/documents (erp.js, data-erp-virtual-disk). O tipo é conferido pelo conteúdo no servidor.
 * @var array $currentPage @var array $diskFiles @var ?string $diskFolder @var string $diskQuery @var ?array $diskSummary
 * @var list<array{id:int,name:string}> $diskCondominiums @var bool $canManageFiles
 */
$this->layout('default');
$route = erp_url($currentPage['route']);
$folders = \Source\Services\Erp\VirtualDisk::SCREEN_FOLDERS;
$audiences = \Source\Services\Erp\VirtualDisk::AUDIENCES;
$size = static fn (int $bytes): string => \Source\Controllers\Erp\Connect\Panel::fileSize($bytes);
$canManageFiles ??= false;
$diskSummary ??= null;
$context = \Source\Support\Erp\CondominiumContext::id();
$contextName = null;
foreach ($diskCondominiums as $c) {
    if ((int)$c['id'] === (int)$context) {
        $contextName = (string)$c['name'];
    }
}
$rows = $diskFiles['data'] ?? [];
$query = static function (array $changes) use ($diskFolder, $diskQuery): string {
    $params = array_filter(array_merge(['pasta' => $diskFolder, 'q' => $diskQuery], $changes), static fn ($v): bool => $v !== null && $v !== '');
    return $params === [] ? '' : '?' . http_build_query($params);
};
$typeLabel = static function (string $mime, string $name): string {
    $ext = strtoupper(pathinfo($name, PATHINFO_EXTENSION));
    return $ext !== '' ? $ext : ($mime === 'application/pdf' ? 'PDF' : $mime);
};
$items = static fn (int $n): string => $n === 1 ? '1 item' : $n . ' itens';
$accept = '.pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.odt,.ods,.csv,.txt,.xml';
$api = url('/api/v1/documents');
/* Chavinhas de quem vê (ADR 0782): caixas de marcar com role="switch"; sem JavaScript continuam caixas. */
$switches = function (string $prefix, array $on = []) use ($audiences): string {
    $html = '<div class="erp-disk-audience">';
    foreach ($audiences as $key => $label) {
        $html .= '<label class="erp-switch"><input type="checkbox" role="switch" name="visible_to" value="' . $key . '" id="' . $prefix . '-' . $key . '"'
            . (in_array($key, $on, true) ? ' checked' : '') . ($key === 'all' ? ' data-disk-audience-all' : '') . '><span class="erp-switch__track" aria-hidden="true"></span><span>' . $this->e($label) . '</span></label>';
    }
    return $html . '</div>';
};
$audienceHint = 'Ligue quem pode ver no app do morador. "Todos os moradores" vale por todos. Síndico e conselho vêm do cadastro Síndico e conselho, com mandato em dia. Nada ligado = só a equipe da Connect vê.';

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => ($contextName !== null ? 'Arquivos do ' . $contextName . '.' : 'Arquivos de todos os condomínios do seu acesso.') . ' Escolha quem vê cada arquivo no app: síndico, conselho, proprietários, inquilinos ou todos os moradores. Os arquivos ficam guardados fora do site.',
    'pageActions' => '',
]);
?>
<div class="erp-stack" data-erp-virtual-disk data-api="<?= $this->e($api) ?>">
    <?= csrf_input() ?>
    <div class="erp-disk-top">
        <p class="erp-disk-usage"><?= $icon('folder', 'erp-icon--sm') ?><span><strong><?= $this->e($size((int)($diskSummary['bytes'] ?? 0))) ?></strong> guardados <?= $contextName !== null ? 'neste condomínio' : 'em todos os condomínios' ?> · <?= $this->e($items((int)($diskSummary['count'] ?? 0))) ?></span></p>
        <?php if ($canManageFiles): ?>
            <button type="button" class="erp-btn erp-btn--primary" data-disk-upload-open><?= $icon('upload', 'erp-icon--sm') ?>Enviar arquivo</button>
        <?php endif; ?>
    </div>

    <nav class="erp-disk-folders" aria-label="Pastas">
        <a class="erp-disk-folder<?= $diskFolder === null ? ' is-active' : '' ?>" href="<?= $this->e($route . $query(['pasta' => null, 'pagina' => null])) ?>"<?= $diskFolder === null ? ' aria-current="page"' : '' ?>>
            <span class="erp-disk-folder__icon"><?= $icon('folder') ?></span><strong>Todos</strong><small><?= $this->e($items((int)($diskSummary['count'] ?? 0))) ?> · <?= $this->e($size((int)($diskSummary['bytes'] ?? 0))) ?></small>
        </a>
        <?php foreach ($folders as $key => $label): $f = $diskSummary['folders'][$key] ?? ['count' => 0, 'bytes' => 0]; ?>
            <a class="erp-disk-folder<?= $diskFolder === $key ? ' is-active' : '' ?>" href="<?= $this->e($route . $query(['pasta' => $key, 'pagina' => null])) ?>"<?= $diskFolder === $key ? ' aria-current="page"' : '' ?>>
                <span class="erp-disk-folder__icon"><?= $icon('folder') ?></span><strong><?= $this->e($label) ?></strong><small><?= $this->e($items((int)$f['count'])) ?> · <?= $this->e($size((int)$f['bytes'])) ?></small>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="erp-card erp-disk-list" aria-labelledby="disk-list-title">
        <div class="erp-card__head">
            <div><h2 id="disk-list-title"><?= $this->e($diskFolder !== null ? ($folders[$diskFolder] ?? 'Arquivos') : 'Todos os arquivos') ?></h2><p><?= (int)($diskFiles['total'] ?? 0) ?> arquivo(s)<?= $diskQuery !== '' ? ' com "' . $this->e($diskQuery) . '"' : '' ?>.</p></div>
            <form class="erp-disk-search" method="get" action="<?= $this->e($route) ?>" role="search">
                <?php if ($diskFolder !== null): ?><input type="hidden" name="pasta" value="<?= $this->e($diskFolder) ?>"><?php endif; ?>
                <label class="erp-sr-only" for="disk-q">Buscar arquivos</label>
                <input class="erp-input" type="search" id="disk-q" name="q" value="<?= $this->e($diskQuery) ?>" maxlength="100" placeholder="Buscar por título ou nome">
                <button type="submit" class="erp-btn"><?= $icon('search', 'erp-icon--sm') ?>Buscar</button>
            </form>
        </div>
        <?php if ($rows === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('folder') ?></span><strong><?= $diskQuery !== '' ? 'Nenhum arquivo encontrado' : 'Pasta vazia' ?></strong><p><?= $diskQuery !== '' ? 'Tente outro termo ou limpe a busca.' : ($canManageFiles ? 'Use o botão Enviar arquivo.' : 'Os arquivos enviados aparecem aqui.') ?></p></div>
        <?php else: ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="disk-list-title" tabindex="0"><table class="erp-table erp-disk-table">
                <thead><tr><th>Arquivo</th><?php if ($diskFolder === null || $diskFolder === 'prestacao_contas'): ?><th>Pasta</th><?php endif; ?><th>Quem vê no app</th><th class="is-num">Tamanho</th><th>Enviado em</th><th class="is-num">Ações</th></tr></thead>
                <tbody><?php foreach ($rows as $f): $who = $f['visible_to'] ?? (!empty($f['shared_with_residents']) ? ['all'] : []); $title = (string)$f['title']; ?><tr>
                    <td class="erp-disk-name"><strong class="erp-disk-title"><?= $this->e($title) ?></strong><span class="erp-muted"><?= $this->e((string)$f['original_name']) ?></span><?php if (!empty($f['condominium_name'])): ?><br><span class="erp-disk-condo"><?= $icon('building', 'erp-icon--sm') ?><?= $this->e((string)$f['condominium_name']) ?></span><?php endif; ?></td>
                    <?php if ($diskFolder === null || $diskFolder === 'prestacao_contas'): ?><td><?= $this->e((string)$f['folder_label']) ?></td><?php endif; ?>
                    <td><div class="erp-disk-who"><?php if ($who === []): ?><span class="erp-disk-tag erp-disk-tag--staff">Só a equipe</span><?php else: foreach ($who as $a): ?><span class="erp-disk-tag<?= $a === 'all' ? ' erp-disk-tag--all' : '' ?>"><?= $this->e($audiences[$a] ?? $a) ?></span><?php endforeach; endif; ?></div></td>
                    <td class="is-num erp-nowrap"><?= $this->e($size((int)$f['size_bytes'])) ?><br><span class="erp-muted"><?= $this->e($typeLabel((string)$f['mime'], (string)$f['original_name'])) ?></span></td>
                    <td class="erp-nowrap"><?= $this->e($f['uploaded_at'] ? date('d/m/Y', (int)strtotime((string)$f['uploaded_at'])) : '—') ?><br><span class="erp-muted"><?= $this->e($f['uploaded_at'] ? date('H:i', (int)strtotime((string)$f['uploaded_at'])) : '') ?></span></td>
                    <td class="is-num is-actions"><div class="erp-table__actions">
                        <a class="erp-icon-button" href="<?= $this->e($api . '/' . (int)$f['id'] . '/download') ?>" download aria-label="Baixar: <?= $this->e($title) ?>"><?= $icon('download', 'erp-icon--sm') ?></a>
                        <?php if ($canManageFiles): ?>
                            <button type="button" class="erp-icon-button" data-disk-audience="<?= (int)$f['id'] ?>" data-visible="<?= $this->e(implode(',', $who)) ?>" data-label="<?= $this->e($title) ?>" aria-label="Quem vê no app: <?= $this->e($title) ?>"><?= $icon('eye', 'erp-icon--sm') ?></button>
                            <button type="button" class="erp-icon-button erp-icon-button--danger" data-disk-delete="<?= (int)$f['id'] ?>" data-label="<?= $this->e($title) ?>" aria-label="Excluir: <?= $this->e($title) ?>"><?= $icon('trash', 'erp-icon--sm') ?></button>
                        <?php endif; ?>
                    </div></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
            <?php if (($diskFiles['pages'] ?? 0) > 1): ?>
                <nav class="erp-pagination" aria-label="Paginação">
                    <span>Página <?= (int)$diskFiles['page'] ?> de <?= (int)$diskFiles['pages'] ?></span>
                    <div class="erp-pagination__pages">
                        <?php if ($diskFiles['page'] > 1): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($route . $query(['pagina' => $diskFiles['page'] - 1])) ?>" rel="prev">Anterior</a><?php endif; ?>
                        <?php if ($diskFiles['page'] < $diskFiles['pages']): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($route . $query(['pagina' => $diskFiles['page'] + 1])) ?>" rel="next">Próxima</a><?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <?php if ($canManageFiles): ?>
    <dialog class="erp-modal erp-modal--wide" id="disk-upload" aria-labelledby="disk-upload-title">
        <form class="erp-form" data-disk-upload novalidate>
            <div class="erp-modal__head"><h2 id="disk-upload-title">Enviar arquivo</h2><button type="button" class="erp-btn erp-btn--ghost erp-btn--sm" data-erp-modal-close aria-label="Fechar"><?= $icon('close', 'erp-icon--sm') ?></button></div>
            <div class="erp-modal__body erp-form__grid">
                <?php if ($context === null): ?>
                    <div class="erp-field erp-col-12"><label for="disk-condo">Condomínio</label><select class="erp-select" id="disk-condo" name="condominium_id" required><option value="">Selecione</option><?php foreach ($diskCondominiums as $c): ?><option value="<?= (int)$c['id'] ?>"><?= $this->e((string)$c['name']) ?></option><?php endforeach; ?></select></div>
                <?php else: ?>
                    <div class="erp-field erp-col-12"><span class="erp-field__label">Condomínio</span><p class="erp-disk-condo-name"><strong><?= $this->e((string)$contextName) ?></strong></p><input type="hidden" name="condominium_id" value="<?= (int)$context ?>"></div>
                <?php endif; ?>
                <div class="erp-field erp-col-6"><label for="disk-folder">Pasta</label><select class="erp-select" id="disk-folder" name="folder" required><?php foreach ($folders as $key => $label): ?><option value="<?= $key ?>"<?= $key === ($diskFolder ?? 'atas') ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
                <div class="erp-field erp-col-6"><label for="disk-title">Título <span class="erp-muted">(opcional)</span></label><input class="erp-input" id="disk-title" name="title" maxlength="160" placeholder="Vazio = nome do arquivo"></div>
                <div class="erp-field erp-col-12"><label for="disk-file">Arquivo</label><input class="erp-input" type="file" id="disk-file" name="file" accept="<?= $accept ?>" required data-max-bytes="<?= \Source\Services\Erp\VirtualDisk::MAX_BYTES ?>"></div>
                <fieldset class="erp-field erp-col-12 erp-disk-who-field" aria-describedby="disk-upload-who-hint"><legend>Quem vê no app do morador</legend><?= $switches('disk-up') ?><small class="erp-field__hint" id="disk-upload-who-hint"><?= $this->e($audienceHint) ?></small></fieldset>
            </div>
            <div class="erp-modal__foot"><button type="button" class="erp-btn" data-erp-modal-close>Cancelar</button><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('upload', 'erp-icon--sm') ?>Enviar</button></div>
        </form>
    </dialog>

    <dialog class="erp-modal" id="disk-audience" aria-labelledby="disk-audience-title">
        <form data-disk-audience-form>
            <div class="erp-modal__head"><h2 id="disk-audience-title">Quem vê no app</h2><button type="button" class="erp-btn erp-btn--ghost erp-btn--sm" data-erp-modal-close aria-label="Fechar"><?= $icon('close', 'erp-icon--sm') ?></button></div>
            <div class="erp-modal__body">
                <p><strong data-disk-audience-label></strong></p>
                <fieldset class="erp-field erp-disk-who-field" aria-describedby="disk-audience-hint"><legend class="erp-sr-only">Quem vê no app do morador</legend><?= $switches('disk-who') ?><small class="erp-field__hint" id="disk-audience-hint"><?= $this->e($audienceHint) ?></small></fieldset>
            </div>
            <div class="erp-modal__foot"><button type="button" class="erp-btn" data-erp-modal-close>Voltar</button><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('check', 'erp-icon--sm') ?>Salvar</button></div>
        </form>
    </dialog>

    <dialog class="erp-modal" id="disk-delete" aria-labelledby="disk-delete-title">
        <form data-disk-delete-form>
            <div class="erp-modal__head"><h2 id="disk-delete-title">Excluir arquivo</h2><button type="button" class="erp-btn erp-btn--ghost erp-btn--sm" data-erp-modal-close aria-label="Fechar"><?= $icon('close', 'erp-icon--sm') ?></button></div>
            <div class="erp-modal__body">
                <p><strong data-disk-delete-label></strong></p>
                <p class="erp-muted">O arquivo sai do Disco Virtual e do app do morador. A exclusão fica registrada na auditoria e o arquivo continua guardado para consulta da administração.</p>
            </div>
            <div class="erp-modal__foot"><button type="button" class="erp-btn" data-erp-modal-close>Voltar</button><button type="submit" class="erp-btn erp-btn--danger">Excluir</button></div>
        </form>
    </dialog>
    <?php endif; ?>
</div>
<p class="erp-muted erp-trace">Ficha: <?= $this->e($currentPage['spec']) ?></p>

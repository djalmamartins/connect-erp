<?php
/**
 * Minha empresa › Nota fiscal (CN-028, ADR 0811): as notas da Connect para os condomínios (honorários), 50 por
 * página em /p/N, com competência, situação e busca por condomínio ou número. Enviar de novo, cancelar pedido não
 * emitido, conferir o XML e baixar a nota: POST com CSRF (CompanyNfseScreens).
 * @var array $currentPage @var ?array $notes @var array $notesFilters @var ?array $company @var ?string $notesError @var bool $canManage
 */
use Source\Controllers\Erp\Connect\CompanyNfseScreens as Screens;
use Source\Services\Erp\ManagementFees;

$this->layout('default');
$route = erp_url(Screens::NOTES_ROUTE);
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$day = static fn (?string $v): string => $v ? date('d/m/Y', (int)strtotime($v)) : '—';
$tones = ['requested' => 'info', 'blocked' => 'warning', 'issued' => 'success', 'rejected' => 'danger', 'failed' => 'warning', 'cancelled' => 'plain'];
$sendable = ['requested', 'blocked', 'failed', 'rejected'];
$filters = ['competencia' => $notesFilters['competence'] ?? null, 'situacao' => $notesFilters['situation'] ?? null, 'busca' => $notesFilters['search'] ?? ''];
$query = static function () use ($filters): string {
    $params = array_filter($filters, static fn ($v): bool => $v !== null && $v !== '');
    return $params === [] ? '' : '?' . http_build_query($params);
};
$pageUrl = static fn (int $page): string => $route . ($page > 1 ? '/p/' . $page : '') . $query();
$rows = $notes['data'] ?? [];
$counts = $notes['counts'] ?? [];

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ' · Nota fiscal da Connect',
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'As notas da Connect para os condomínios, pelos honorários. Filtre por mês, situação ou condomínio.',
    'pageActions' => '<a class="erp-btn erp-btn--primary" href="' . $this->e(erp_url(Screens::ISSUE_ROUTE)) . '">' . $icon('receipt', 'erp-icon--sm') . 'Emitir notas do mês</a>',
]);
$this->insert('pages/company/_nfse-status', ['company' => $company, 'flash' => $flash ?? null, 'icon' => $icon]);
?>
<?php if ($notesError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($notesError) ?></div></div>
<?php elseif ($notes === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('receipt') ?></span><strong>Notas indisponíveis</strong><p>Sem conexão com o banco de dados, as notas não podem ser lidas.</p></div></section>
<?php else: ?>
<div class="erp-grid erp-grid--3" style="margin-top:16px">
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Emitidas', 'value' => (string)(int)($counts['issued'] ?? 0), 'meta' => 'No filtro de mês e busca', 'icon' => 'check', 'tone' => 'success', 'trend' => null]]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Em andamento', 'value' => (string)array_sum(array_map(static fn (string $s): int => (int)($counts[$s] ?? 0), $sendable)), 'meta' => 'Solicitadas, com dado faltando, recusadas ou sem resposta', 'icon' => 'clock', 'tone' => 'warning', 'trend' => null], 'delay' => 60]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Valor da lista', 'value' => $brl((int)$notes['amount_cents']), 'meta' => (int)$notes['total'] . ' nota(s)', 'icon' => 'wallet', 'tone' => '', 'trend' => null], 'delay' => 120]); ?>
</div>

<section class="erp-card" style="margin-top:16px" aria-labelledby="notes-title">
    <div class="erp-card__head">
        <div><h2 id="notes-title">Notas</h2><p>50 por página, da competência mais nova para a mais antiga.</p></div>
        <form method="get" action="<?= $this->e($route) ?>" class="erp-filters">
            <div class="erp-field erp-field--compact"><label for="notes-month">Competência</label><input class="erp-input" type="month" id="notes-month" name="competencia" value="<?= $this->e((string)($filters['competencia'] ?? '')) ?>"></div>
            <div class="erp-field erp-field--compact"><label for="notes-status">Situação</label><select class="erp-select" id="notes-status" name="situacao"><option value="">Todas</option><?php foreach (['abertas' => 'Em andamento', 'emitidas' => 'Emitidas', 'canceladas' => 'Canceladas'] as $key => $label): ?><option value="<?= $key ?>"<?= ($filters['situacao'] ?? '') === $key ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
            <div class="erp-field erp-field--compact"><label for="notes-search">Condomínio ou número</label><input class="erp-input" type="search" id="notes-search" name="busca" maxlength="80" value="<?= $this->e((string)$filters['busca']) ?>"></div>
            <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Ver</button></div>
        </form>
    </div>
    <?php if ($rows === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('receipt') ?></span><strong>Nenhuma nota neste filtro</strong><p>As notas aparecem aqui quando são pedidas em Emitir notas do mês ou sozinhas, no dia escolhido em Dados fiscais.</p></div>
    <?php else: ?>
        <div class="erp-table-wrap" role="region" aria-labelledby="notes-title" tabindex="0"><table class="erp-table">
            <thead><tr><th scope="col">Condomínio</th><th scope="col">Competência</th><th scope="col" class="is-num">Valor</th><th scope="col">Situação</th><th scope="col" class="is-num">Ações</th></tr></thead>
            <tbody><?php foreach ($rows as $n): $id = (int)$n['id']; ?><tr>
                <td><strong><?= $this->e($n['condominium_name']) ?></strong><br><span class="erp-muted">pedida em <?= $this->e($day($n['requested_at'])) ?><?= $n['origin'] === 'monthly' ? ' · automática' : '' ?></span></td>
                <td><?= $this->e(substr($n['competence'], 5, 2) . '/' . substr($n['competence'], 0, 4)) ?></td>
                <td class="is-num erp-nowrap"><?= $this->e($brl($n['amount_cents'])) ?></td>
                <td><span class="erp-badge erp-badge--<?= $tones[$n['status']] ?? 'plain' ?>"><?= $this->e(ManagementFees::REQUEST_STATUSES[$n['status']] ?? $n['status']) ?></span>
                    <?php if (!empty($n['nfse_number'])): ?><br><span class="erp-muted">Nº <?= $this->e((string)$n['nfse_number']) ?><?= $n['environment'] !== 'production' ? ' (teste)' : '' ?> · <?= $this->e($day($n['issued_at'])) ?></span><?php endif; ?>
                    <?php if (!empty($n['cancel_reason'])): ?><br><span class="erp-muted"><?= $this->e((string)$n['cancel_reason']) ?></span><?php elseif (!empty($n['message']) && $n['status'] !== 'issued'): ?><br><span class="erp-muted"><?= $this->e((string)$n['message']) ?></span><?php endif; ?></td>
                <td class="is-num"><div class="erp-table__actions">
                    <?php if ($n['status'] === 'issued'): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '/' . $id . '/xml') ?>" aria-label="Baixar o XML da nota de <?= $this->e($n['condominium_name']) ?>">XML</a><?php endif; ?>
                    <?php if (in_array($n['status'], $sendable, true)): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '/' . $id . '/dps') ?>" aria-label="Conferir o XML que vai para a Receita, nota de <?= $this->e($n['condominium_name']) ?>">Conferir</a><?php endif; ?>
                    <?php if ($canManage && in_array($n['status'], $sendable, true)): ?>
                        <form method="post" action="<?= $this->e($route . '/' . $id . '/emitir') ?>" data-erp-confirm="Enviar agora a nota de <?= $this->e($n['condominium_name']) ?> para a Receita?" data-confirm-undo="nao" data-confirm-undo-text="Nota autorizada só se cancela no Emissor Nacional."><?= csrf_input() ?><input type="hidden" name="back_competence" value="<?= $this->e((string)($filters['competencia'] ?? '')) ?>"><input type="hidden" name="back_situation" value="<?= $this->e((string)($filters['situacao'] ?? '')) ?>"><button type="submit" class="erp-btn erp-btn--sm erp-btn--primary"><?= $n['status'] === 'requested' ? 'Emitir' : 'Tentar de novo' ?></button></form>
                        <form method="post" action="<?= $this->e($route . '/' . $id . '/cancelar') ?>" class="erp-table__actions" data-erp-confirm="Cancelar o pedido de nota de <?= $this->e($n['condominium_name']) ?>?" data-confirm-undo="nao" data-confirm-undo-text="Para pedir de novo, use Emitir notas do mês."><?= csrf_input() ?><label class="erp-sr-only" for="reason-<?= $id ?>">Motivo</label><input class="erp-input erp-input--sm" id="reason-<?= $id ?>" name="reason" required minlength="3" maxlength="255" placeholder="Motivo"><button type="submit" class="erp-btn erp-btn--sm">Cancelar</button></form>
                    <?php endif; ?>
                </div></td>
            </tr><?php endforeach; ?></tbody>
        </table></div>
        <?php if ((int)$notes['pages'] > 1): ?>
            <nav class="erp-pagination" aria-label="Paginação">
                <span>Página <?= (int)$notes['page'] ?> de <?= (int)$notes['pages'] ?> · <?= (int)$notes['total'] ?> nota(s)</span>
                <div class="erp-pagination__pages">
                    <?php if ($notes['page'] > 1): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($pageUrl((int)$notes['page'] - 1)) ?>" rel="prev">Anterior</a><?php endif; ?>
                    <?php if ($notes['page'] < $notes['pages']): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($pageUrl((int)$notes['page'] + 1)) ?>" rel="next">Próxima</a><?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

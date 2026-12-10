<?php
/**
 * Minha empresa › Emitir notas do mês (CN-029, ADR 0811): na competência, quantos contratos ativos, quantos já têm
 * pedido, quantos estão na fila e a lista (50 por página, /p/N) dos que ainda não têm. Pedir as que faltam, enviar a
 * fila e emitir a de um condomínio: POST com CSRF (CompanyNfseScreens).
 * @var array $currentPage @var ?array $month @var string $monthCompetence @var ?array $company @var ?string $monthError @var bool $canManage
 */
use Source\Controllers\Erp\Connect\CompanyNfseScreens as Screens;

$this->layout('default');
$route = erp_url(Screens::ISSUE_ROUTE);
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$label = substr($monthCompetence, 5, 2) . '/' . substr($monthCompetence, 0, 4);
$pageUrl = static fn (int $page): string => $route . ($page > 1 ? '/p/' . $page : '') . '?competencia=' . rawurlencode($monthCompetence);
$enabled = (bool)($company['enabled'] ?? false);

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ' · Nota fiscal da Connect',
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Peça e envie de uma vez as notas do mês de todos os condomínios com contrato ativo. Com "Emitir sozinha todo mês" ligado em Dados fiscais, isto acontece sozinho no dia escolhido.',
    'pageActions' => '<a class="erp-btn" href="' . $this->e(erp_url(Screens::NOTES_ROUTE) . '?competencia=' . rawurlencode($monthCompetence)) . '">Ver as notas do mês</a>',
]);
$this->insert('pages/company/_nfse-status', ['company' => $company, 'flash' => $flash ?? null, 'icon' => $icon]);
?>
<?php if ($monthError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($monthError) ?></div></div>
<?php elseif ($month === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('receipt') ?></span><strong>Mês indisponível</strong><p>Sem conexão com o banco de dados, os contratos não podem ser lidos.</p></div></section>
<?php else: ?>
<section class="erp-card" style="margin-top:16px" aria-labelledby="month-title">
    <div class="erp-card__head">
        <div><h2 id="month-title">Notas de <?= $this->e($label) ?></h2><p><?= (int)$month['contracts'] ?> contrato(s) ativo(s) no mês.</p></div>
        <form method="get" action="<?= $this->e($route) ?>" class="erp-filters">
            <div class="erp-field erp-field--compact"><label for="issue-month">Competência</label><input class="erp-input" type="month" id="issue-month" name="competencia" value="<?= $this->e($monthCompetence) ?>" required></div>
            <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Ver</button></div>
        </form>
    </div>
    <div class="erp-grid erp-grid--3">
        <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Sem pedido', 'value' => (string)(int)$month['missing_total'], 'meta' => 'Ainda não pedidas', 'icon' => 'receipt', 'tone' => $month['missing_total'] > 0 ? 'warning' : '', 'trend' => null]]); ?>
        <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Na fila', 'value' => (string)(int)$month['queued'], 'meta' => 'Pedidas e ainda não emitidas', 'icon' => 'clock', 'tone' => $month['queued'] > 0 ? 'info' : '', 'trend' => null], 'delay' => 60]); ?>
        <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Emitidas', 'value' => (string)(int)$month['issued'], 'meta' => 'De ' . (int)$month['contracts'] . ' contrato(s)', 'icon' => 'check', 'tone' => 'success', 'trend' => null], 'delay' => 120]); ?>
    </div>
    <?php if ($canManage && $enabled): ?>
    <div class="erp-form__actions" style="margin-top:12px">
        <?php if ($month['missing_total'] > 0): ?>
        <form method="post" action="<?= $this->e($route . '/pedir') ?>" data-erp-confirm="Pedir a nota de <?= $this->e($label) ?> dos <?= (int)$month['missing_total'] ?> condomínio(s) sem pedido?" data-confirm-undo="sim" data-confirm-undo-text="Enquanto não forem emitidos, os pedidos podem ser cancelados em Nota fiscal."><?= csrf_input() ?><input type="hidden" name="competence" value="<?= $this->e($monthCompetence) ?>"><button type="submit" class="erp-btn">1. Pedir as que faltam</button></form>
        <?php endif; ?>
        <?php if ($month['queued'] > 0): ?>
        <form method="post" action="<?= $this->e($route . '/enviar') ?>" data-erp-confirm="Enviar para a Receita as <?= (int)$month['queued'] ?> nota(s) da fila de <?= $this->e($label) ?>? Vão até 50 por vez." data-confirm-undo="nao" data-confirm-undo-text="Nota autorizada só se cancela no Emissor Nacional."><?= csrf_input() ?><input type="hidden" name="competence" value="<?= $this->e($monthCompetence) ?>"><button type="submit" class="erp-btn erp-btn--primary">2. Enviar as notas da fila</button></form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</section>

<section class="erp-card" style="margin-top:16px" aria-labelledby="missing-title">
    <div class="erp-card__head"><div><h2 id="missing-title">Condomínios sem nota de <?= $this->e($label) ?></h2><p>50 por página. Clique em Emitir para pedir e enviar a de um condomínio só.</p></div></div>
    <?php if ($month['missing'] === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('check') ?></span><strong>Todos os contratos do mês já têm pedido</strong><p>Acompanhe a situação em Nota fiscal.</p></div>
    <?php else: ?>
        <div class="erp-table-wrap" role="region" aria-labelledby="missing-title" tabindex="0"><table class="erp-table">
            <thead><tr><th scope="col">Condomínio</th><th scope="col" class="is-num">Honorários</th><th scope="col" class="is-num">Ações</th></tr></thead>
            <tbody><?php foreach ($month['missing'] as $m): ?><tr>
                <td><strong><?= $this->e($m['condominium_name']) ?></strong><?php if (!$m['has_cnpj']): ?><br><span class="erp-badge erp-badge--warning">Sem CNPJ no cadastro</span><?php endif; ?></td>
                <td class="is-num erp-nowrap"><?= $this->e($brl($m['amount_cents'])) ?></td>
                <td class="is-num"><?php if ($canManage && $enabled): ?><form method="post" action="<?= $this->e($route . '/' . (int)$m['condominium_id'] . '/emitir') ?>" data-erp-confirm="Pedir e enviar agora a nota de <?= $this->e($label) ?> de <?= $this->e($m['condominium_name']) ?>?" data-confirm-undo="nao" data-confirm-undo-text="Nota autorizada só se cancela no Emissor Nacional."><?= csrf_input() ?><input type="hidden" name="competence" value="<?= $this->e($monthCompetence) ?>"><button type="submit" class="erp-btn erp-btn--sm erp-btn--primary">Emitir</button></form><?php endif; ?></td>
            </tr><?php endforeach; ?></tbody>
        </table></div>
        <?php if ((int)$month['pages'] > 1): ?>
            <nav class="erp-pagination" aria-label="Paginação">
                <span>Página <?= (int)$month['page'] ?> de <?= (int)$month['pages'] ?> · <?= (int)$month['missing_total'] ?> condomínio(s)</span>
                <div class="erp-pagination__pages">
                    <?php if ($month['page'] > 1): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($pageUrl((int)$month['page'] - 1)) ?>" rel="prev">Anterior</a><?php endif; ?>
                    <?php if ($month['page'] < $month['pages']): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($pageUrl((int)$month['page'] + 1)) ?>" rel="next">Próxima</a><?php endif; ?>
                </div>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

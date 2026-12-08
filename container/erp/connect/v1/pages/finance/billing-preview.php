<?php
/**
 * Financeiro › Prévia da cobrança do mês (CN-025, ADR 0786): quanto cada unidade paga na competência, uma coluna por
 * fatura, água, gás, energia e cobranças extras, com o total, o que já foi emitido, o que falta emitir e o mês anterior.
 * Dados de MonthlyBillingPreview::build() (BillingPreviewScreens). ?unidade=ID abre o detalhe da unidade.
 * Imprimir pela base única (?imprimir=1, ADR 0635). ADR 0792: marcar as unidades e emitir os boletos de uma vez
 * ($previewCanIssue = erp.bank_charges.manage), um boleto único por unidade pela API /api/v1/bank-charges/units.
 * ADR 0801: "Enviar aos moradores" manda os boletos registrados por e-mail e pelo WhatsApp do Connect Talk, no ritmo das
 * Configurações, com o andamento de cada unidade (API /api/v1/charge-dispatches; $previewCanDispatch = erp.bank_charges.view).
 * @var array $currentPage @var ?array $preview @var string $previewCompetence @var ?int $previewUnit @var ?int $previewContext @var ?string $previewError @var bool $previewCanIssue @var bool $previewCanDispatch
 */
use Source\Services\Erp\MonthlyBillingPreview;

$this->layout('default');
$route = erp_url($currentPage['route']);
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$month = static fn (string $value): string => substr($value, 5, 2) . '/' . substr($value, 0, 4);
$date = static fn (?string $value): string => $value ? date('d/m/Y', (int)strtotime($value)) : '—';
$link = static fn (array $params): string => $route . '?' . http_build_query($params);
$previewCanIssue ??= false;
$previewCanDispatch ??= false;
ob_start(); ?>
    <button type="button" class="erp-btn" data-erp-print><?= $icon('printer', 'erp-icon--sm') ?>Imprimir</button>
<?php $actions = (string)ob_get_clean();
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ($currentPage['section'] ? ' · ' . $currentPage['section'] : ''),
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Quanto cada unidade vai pagar no mês: cada fatura, a água, o gás e as cobranças extras, com o total. Mostra também o que ainda não foi emitido, para conferir antes de gerar os boletos.',
    'pageActions' => $actions,
]);
?>
<form class="erp-filters" method="get" action="<?= $this->e($route) ?>" aria-label="Filtros">
    <div class="erp-field erp-field--compact"><label for="bp-month">Competência</label><input class="erp-input" type="month" id="bp-month" name="competencia" value="<?= $this->e($previewCompetence) ?>" required></div>
    <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Ver</button></div>
</form>
<?php if ($previewContext === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('building') ?></span><strong>Escolha um condomínio</strong><p>Selecione o condomínio na barra superior para ver quanto cada unidade paga no mês.</p></div></section>
<?php elseif ($previewError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($previewError) ?></div></div>
<?php elseif ($preview === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('chart') ?></span><strong>Prévia indisponível</strong><p>Sem conexão com o banco de dados.</p></div></section>
<?php else: $s = $preview['summary']; $cols = array_column($preview['columns'], 'name'); ?>
<section class="erp-grid erp-grid--kpi" aria-label="Resumo do mês">
    <?php foreach ([
        ['Total do mês', $brl($s['total_cents']), $s['units'] . ' unidade(s) em ' . $month($preview['competence']), 'wallet', ''],
        ['Já emitido', $brl($s['issued_cents']), 'Já está em Contas a receber', 'check', 'success'],
        ['Falta emitir', $brl($s['pending_cents']), $s['with_pending'] . ' unidade(s) com fatura em preparação ou leitura não cobrada', 'clock', $s['pending_cents'] > 0 ? 'warning' : ''],
        ['Sem cobrança', (string)$s['without_charge'], 'Unidades ativas sem nada no mês', 'alert', $s['without_charge'] > 0 ? 'danger' : ''],
        ['Mudou muito', (string)$s['big_changes'], 'Mais de ' . MonthlyBillingPreview::ALERT_PERCENT . '% de diferença de ' . $month($preview['previous_competence']), 'chart', $s['big_changes'] > 0 ? 'warning' : ''],
        ['Em dobro?', (string)$s['duplicates'], 'Unidades com duas cobranças iguais no mesmo item', 'alert', $s['duplicates'] > 0 ? 'danger' : ''],
    ] as $i => [$label, $value, $meta, $ico, $tone]): $this->insert('components/cards/kpi', ['kpi' => ['label' => $label, 'value' => $value, 'meta' => $meta, 'icon' => $ico, 'tone' => $tone, 'trend' => null], 'delay' => $i * 40]); endforeach; ?>
</section>

<?php $attention = $s['without_charge'] + $s['with_pending'] + $s['big_changes'] + $s['duplicates']; ?>
<?php if ($preview['units'] !== [] && $attention === 0): ?>
    <div class="erp-alert erp-alert--success" role="status" style="margin-top:16px"><?= $icon('check') ?><div><strong>Tudo conferido.</strong> Todas as unidades têm cobrança, nada ficou para emitir e nenhuma mudou mais de <?= MonthlyBillingPreview::ALERT_PERCENT ?>%. <a href="<?= $this->e(erp_url('/cobranca/boletos')) ?>">Gerar os boletos</a></div></div>
<?php elseif ($preview['units'] !== []): ?>
    <div class="erp-alert erp-alert--warning" role="status" style="margin-top:16px"><?= $icon('alert') ?><div><strong>Confira antes de gerar os boletos:</strong>
        <?= $this->e(implode('; ', array_filter([
            $s['without_charge'] > 0 ? $s['without_charge'] . ' unidade(s) sem cobrança' : '',
            $s['with_pending'] > 0 ? $s['with_pending'] . ' com fatura em preparação ou leitura não cobrada' : '',
            $s['duplicates'] > 0 ? $s['duplicates'] . ' com possível cobrança em dobro' : '',
            $s['big_changes'] > 0 ? $s['big_changes'] . ' com diferença de mais de ' . MonthlyBillingPreview::ALERT_PERCENT . '% do mês anterior' : '',
        ]))) ?>. Só as unidades com aviso precisam de atenção.
        <?php if ($s['with_pending'] > 0): ?><a href="<?= $this->e(erp_url('/financeiro/faturas') . '?' . http_build_query(['competencia' => $preview['competence']])) ?>">Emitir em Faturas</a><?php else: ?><a href="<?= $this->e(erp_url('/cobranca/boletos')) ?>">Gerar os boletos</a><?php endif; ?></div></div>
<?php endif; ?>
<?php $detail = null; foreach ($preview['units'] as $u) { if ($u['unit_id'] === $previewUnit) { $detail = $u; } } ?>
<?php if ($detail !== null): ?>
<section class="erp-card" aria-labelledby="bp-detail" style="margin-top:16px">
    <div class="erp-card__head"><div><h2 id="bp-detail">Unidade <?= $this->e($detail['unit_label']) ?> · <?= $this->e($month($preview['competence'])) ?></h2><p>Tudo o que a unidade paga no mês. O boleto único junta as contas emitidas da mesma unidade e competência.</p></div>
        <a class="erp-btn erp-btn--sm" href="<?= $this->e($link(['competencia' => $preview['competence']])) ?>"><?= $icon('close', 'erp-icon--sm') ?>Fechar</a></div>
    <?php if ($detail['items'] === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('alert') ?></span><strong>Nada para esta unidade no mês</strong><p>Nenhuma fatura, leitura ou cobrança extra. Confira em Faturas se ela participa do rateio.</p></div>
    <?php else: ?>
    <div class="erp-table-wrap" role="region" aria-labelledby="bp-detail" tabindex="0"><table class="erp-table erp-report-table">
        <thead><tr><th scope="col">Item</th><th scope="col">Descrição</th><th scope="col">Situação</th><th scope="col">Vencimento</th><th scope="col" class="is-num">Valor</th></tr></thead>
        <tbody><?php foreach ($detail['items'] as $it): ?>
            <tr><td><?= $this->e($it['column']) ?></td><td><?= $this->e($it['description']) ?></td>
                <td><?php if ($it['source'] === 'issued'): ?><span class="erp-badge erp-badge--<?= $it['paid'] ? 'success' : 'plain' ?>"><?= $it['paid'] ? 'Emitida e paga' : 'Emitida' ?></span><?php else: ?><span class="erp-badge erp-badge--warning"><?= $this->e(MonthlyBillingPreview::SOURCES[$it['source']]) ?></span>
                    <?php if ($it['source'] === 'reading'): ?><a class="erp-nowrap" href="<?= $this->e(erp_url('/operacional/leituras') . '?' . http_build_query(['competencia' => $preview['competence'], 'tipo' => $it['kind'] ?? 'agua'])) ?>">Faturar em Leituras</a><?php else: ?><a class="erp-nowrap" href="<?= $this->e(erp_url('/financeiro/faturas') . '?' . http_build_query(['competencia' => $preview['competence']])) ?>">Emitir em Faturas</a><?php endif; ?><?php endif; ?></td>
                <td class="erp-nowrap"><?= $this->e($date($it['due_on'])) ?></td><td class="is-num erp-nowrap"><?= $this->e($brl($it['amount_cents'])) ?></td></tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr><th scope="row" colspan="4">Total da unidade</th><td class="is-num erp-nowrap"><strong><?= $this->e($brl($detail['total_cents'])) ?></strong></td></tr></tfoot>
    </table></div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php $canIssue = $previewCanIssue && $preview['units'] !== []; ?>
<div<?php if ($canIssue): ?> data-erp-billing-issue data-api="<?= $this->e(url('/api/v1/bank-charges/units')) ?>" data-accounts-api="<?= $this->e(url('/api/v1/bank-accounts')) ?>" data-condominium="<?= (int)$preview['condominium_id'] ?>" data-competence="<?= $this->e($preview['competence']) ?>"<?php endif; ?>>
<?php if ($canIssue): ?><?= csrf_input() ?><?php endif; ?>
<section class="erp-card" aria-labelledby="bp-units" style="margin-top:16px">
    <div class="erp-card__head"><div><h2 id="bp-units">Unidades em <?= $this->e($month($preview['competence'])) ?></h2><p>Clique na unidade para ver cada item. Em amarelo, o que ainda não foi emitido.<?php if ($canIssue): ?> Marque as unidades conferidas e emita os boletos: um boleto só por unidade, com o valor final e o vencimento da fatura.<?php endif; ?></p></div>
        <?php if ($canIssue): ?><div><button type="button" class="erp-btn erp-btn--primary" data-billing-issue-open disabled><?= $icon('barcode', 'erp-icon--sm') ?>Emitir boletos (<span data-billing-issue-count>0</span>)</button></div><?php endif; ?></div>
    <?php if ($preview['units'] === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('building') ?></span><strong>Nenhuma unidade ativa</strong><p>Cadastre as unidades em Condomínios › Unidades.</p></div>
    <?php else: ?>
    <div class="erp-table-wrap" role="region" aria-labelledby="bp-units" tabindex="0"><table class="erp-table erp-report-table">
        <thead><tr><?php if ($canIssue): ?><th scope="col" class="is-check"><input type="checkbox" data-billing-issue-all aria-label="Marcar todas as unidades prontas"></th><?php endif; ?><th scope="col">Unidade</th><?php foreach ($cols as $c): ?><th scope="col" class="is-num"><?= $this->e($c) ?></th><?php endforeach; ?><th scope="col" class="is-num">Total</th><th scope="col" class="is-num">Falta emitir</th><th scope="col" class="is-num"><?= $this->e($month($preview['previous_competence'])) ?></th></tr></thead>
        <tbody><?php foreach ($preview['units'] as $u): ?>
            <tr<?= $u['unit_id'] === $previewUnit ? ' aria-current="true"' : '' ?>>
                <?php if ($canIssue): $ready = $u['issued_cents'] > 0 && $u['pending_cents'] === 0;
                    $why = $u['issued_cents'] === 0 ? 'Nada emitido ainda: emita a fatura e fature as leituras' : ($u['pending_cents'] > 0 ? 'Ainda falta emitir: emita a fatura e fature as leituras antes' : ''); ?>
                <td class="is-check"><input type="checkbox" value="<?= (int)$u['unit_id'] ?>" data-billing-issue-unit<?= $ready ? '' : ' disabled' ?> aria-label="<?= $this->e('Unidade ' . $u['unit_label'] . ($why !== '' ? ' — ' . $why : '')) ?>"<?= $why !== '' ? ' title="' . $this->e($why) . '"' : '' ?>></td>
                <?php endif; ?>
                <th scope="row" class="erp-nowrap"><a href="<?= $this->e($link(['competencia' => $preview['competence'], 'unidade' => $u['unit_id']])) ?>#bp-detail"><?= $this->e($u['unit_label']) ?></a><?php if (!$u['active']): ?> <span class="erp-badge">Inativa</span><?php endif; ?><?php if ($u['duplicates'] !== []): ?> <span class="erp-badge erp-badge--danger" title="<?= $this->e('Duas cobranças iguais em: ' . implode(', ', $u['duplicates'])) ?>">Em dobro?</span><?php endif; ?></th>
                <?php foreach ($cols as $c): ?><td class="is-num erp-nowrap"><?= isset($u['cells'][$c]) ? $this->e($brl($u['cells'][$c])) : '<span class="erp-muted">—</span>' ?></td><?php endforeach; ?>
                <td class="is-num erp-nowrap"><?php if ($u['total_cents'] === 0): ?><span class="erp-badge erp-badge--danger">Sem cobrança</span><?php else: ?><strong><?= $this->e($brl($u['total_cents'])) ?></strong><?php endif; ?></td>
                <td class="is-num erp-nowrap"><?= $u['pending_cents'] > 0 ? '<span class="erp-badge erp-badge--warning">' . $this->e($brl($u['pending_cents'])) . '</span>' : '<span class="erp-muted">—</span>' ?></td>
                <td class="is-num erp-nowrap"><?= $u['previous_cents'] === null ? '<span class="erp-muted">—</span>' : $this->e($brl($u['previous_cents'])) ?><?php if ($u['big_change']): ?> <span class="erp-badge erp-badge--warning" title="Diferença em relação ao mês anterior"><?= $this->e(($u['variation_percent'] > 0 ? '+' : '') . number_format($u['variation_percent'], 0, ',', '.') . '%') ?></span><?php endif; ?></td>
            </tr>
        <?php endforeach; ?></tbody>
        <tfoot><tr><?php if ($canIssue): ?><td></td><?php endif; ?><th scope="row">Total</th><?php foreach ($preview['columns'] as $c): ?><td class="is-num erp-nowrap"><?= $this->e($brl($c['total_cents'])) ?></td><?php endforeach; ?><td class="is-num erp-nowrap"><strong><?= $this->e($brl($s['total_cents'])) ?></strong></td><td class="is-num erp-nowrap"><?= $this->e($brl($s['pending_cents'])) ?></td><td class="is-num erp-nowrap"><?= $this->e($brl($s['previous_total_cents'])) ?></td></tr></tfoot>
    </table></div>
    <?php endif; ?>
</section>
<?php if ($canIssue): ?>
<dialog class="erp-modal" id="billing-issue" aria-labelledby="billing-issue-title">
    <form method="dialog" data-billing-issue-form>
        <div class="erp-modal__head"><h2 id="billing-issue-title">Emitir boletos de <?= $this->e($month($preview['competence'])) ?></h2><button type="button" class="erp-btn erp-btn--ghost erp-btn--sm" data-erp-modal-close aria-label="Fechar"><?= $icon('close', 'erp-icon--sm') ?></button></div>
        <div class="erp-modal__body">
            <p data-billing-issue-label></p>
            <div class="erp-field"><label for="bi-account">Conta bancária de cobrança</label><select class="erp-select" id="bi-account" name="bank_account_id" required data-billing-issue-accounts><option value="">Carregando…</option></select></div>
            <p class="erp-field__hint">Cada unidade recebe um boleto só, com a fatura, a água, o gás e o rateio somados e o vencimento da fatura. Unidade que já tem boleto não ganha outro.</p>
            <div data-billing-issue-progress aria-live="polite"></div>
        </div>
        <div class="erp-modal__foot"><button type="button" class="erp-btn" data-erp-modal-close>Fechar</button><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('barcode', 'erp-icon--sm') ?>Emitir</button></div>
    </form>
</dialog>
<?php endif; ?>
</div>
<?php if ($previewCanDispatch && $preview['units'] !== []): ?>
<section class="erp-card" aria-labelledby="bp-dispatch" style="margin-top:16px" data-erp-charge-dispatch data-api="<?= $this->e(url('/api/v1/charge-dispatches')) ?>"
    data-condominium="<?= (int)$preview['condominium_id'] ?>" data-competence="<?= $this->e($preview['competence']) ?>" data-can-manage="<?= $previewCanIssue ? '1' : '0' ?>">
    <?= csrf_input() ?>
    <div class="erp-card__head"><div><h2 id="bp-dispatch">Enviar aos moradores</h2><p>Os boletos registrados de <?= $this->e($month($preview['competence'])) ?> saem por e-mail e pelo WhatsApp do Connect Talk, juntos para cada unidade e aos poucos, para o WhatsApp não ser bloqueado.</p></div>
        <?php if ($previewCanIssue): ?><div><button type="button" class="erp-btn erp-btn--primary" data-dispatch-start hidden><?= $icon('mail', 'erp-icon--sm') ?>Enviar aos moradores</button></div><?php endif; ?></div>
    <div data-dispatch-body aria-live="polite"><p class="erp-muted">Carregando…</p></div>
</section>
<?php endif; ?>
<p class="erp-muted" style="margin-top:12px">De onde vem: contas a receber da competência (faturas emitidas, leituras cobradas, cobranças extras, multas e acordos), faturas em preparação e leituras com valor ainda não cobradas (tarifa fixa mais o consumo; o relógio sem leitura no mês entra só com a tarifa fixa). Nada aqui gera cobrança: para emitir, use Faturas e Leituras.</p>
<?php endif; ?>

<?php
/**
 * Baixa do lançamento na ficha (teste do manual 9.9, 01/12/2026): conta paga mostra quando e em que conta foi paga e o
 * botão "Estornar a baixa", que pede o motivo e usa o estorno em lote (POST /api/v1/entries/unsettle, ADR 0192), com as
 * mesmas travas: competência fechada, recibo emitido, conciliação com o extrato e boleto pago pelo banco.
 * Só para quem grava lançamentos (erp.entries.manage); a API confere de novo.
 * @var array{entry_id:int, condominium_id:int, paid_on:string} $settlement
 */
$paid = date('d/m/Y', (int)strtotime($settlement['paid_on']));
?>
<section class="erp-card" aria-labelledby="entry-settlement-title" data-erp-entry-actions data-settle-api="<?= $this->e(url('/api/v1/entries/settle')) ?>" data-unsettle-api="<?= $this->e(url('/api/v1/entries/unsettle')) ?>">
    <?= csrf_input() ?>
    <div class="erp-card__head"><div><h2 id="entry-settlement-title">Baixa</h2><p>Pago em <?= $this->e($paid) ?>. Se a baixa foi lançada errada (data, conta ou valor), estorne: a conta volta para em aberto.</p></div></div>
    <button type="button" class="erp-btn erp-btn--danger-text" data-entry-unsettle="<?= (int)$settlement['entry_id'] ?>" data-condominium="<?= (int)$settlement['condominium_id'] ?>"><?= $icon('repeat', 'erp-icon--sm') ?>Estornar a baixa</button>
</section>

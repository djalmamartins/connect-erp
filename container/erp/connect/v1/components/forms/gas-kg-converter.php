<?php
/**
 * Conversor de kg para m³ do gás (ADR 0787, pedido do Djalma em 06/12/2026): no formulário de Tarifas, o GLP vem
 * cobrado por kg e a tarifa do sistema é por m³. Valor por kg × peso por m³ = valor por m³; "Aplicar" preenche o campo
 * Valor (em centavos, arredondado). Só aparece no tipo Gás (erp.js, data-erp-kg-converter).
 * @var callable $icon
 */
?>
<div class="erp-field erp-col-12" data-erp-kg-converter hidden>
    <button type="button" class="erp-btn erp-btn--sm" data-kg-open data-erp-modal-open="kg-converter"><?= $icon('wallet', 'erp-icon--sm') ?>Conversor de kg para m³</button>
    <p class="erp-field__hint">Gás em botijão ou cilindro (GLP) é vendido por kg. Converta o preço do kg para o valor do m³.</p>
    <dialog class="erp-modal" id="kg-converter" aria-labelledby="kg-converter-title">
        <div class="erp-modal__head"><h2 id="kg-converter-title">Conversor de kg para m³</h2><button type="button" class="erp-btn erp-btn--ghost erp-btn--sm" data-erp-modal-close aria-label="Fechar"><?= $icon('close', 'erp-icon--sm') ?></button></div>
        <div class="erp-modal__body">
            <div class="erp-form__grid">
                <div class="erp-field erp-col-6"><label for="kg-price">Valor por kg (R$)</label><input class="erp-input" type="text" inputmode="decimal" id="kg-price" data-kg-price placeholder="Ex.: 5,75"></div>
                <div class="erp-field erp-col-6"><label for="kg-weight">Peso por m³ (kg)</label><input class="erp-input" type="text" inputmode="decimal" id="kg-weight" data-kg-weight placeholder="Ex.: 2,50"></div>
                <div class="erp-field erp-col-12"><label for="kg-result">Valor por m³</label><input class="erp-input" type="text" id="kg-result" data-kg-result readonly aria-live="polite"></div>
            </div>
            <p class="erp-field__hint">Valor por kg × peso por m³. Exemplo: R$ 5,75 × 2,50 kg = R$ 14,375 por m³ (vai como R$ 14,38). O peso por m³ vem na nota ou no contrato da distribuidora do gás.</p>
        </div>
        <div class="erp-modal__foot"><button type="button" class="erp-btn" data-erp-modal-close>Cancelar</button><button type="button" class="erp-btn erp-btn--primary" data-kg-apply>Aplicar</button></div>
    </dialog>
</div>

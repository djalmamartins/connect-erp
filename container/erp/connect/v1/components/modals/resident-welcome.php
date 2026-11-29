<?php
/**
 * Janela "Enviar boas-vindas" da lista de Proprietários e inquilinos (ADR 0710). erp.js (data-erp-welcome-list) preenche o
 * nome e a situação da linha clicada e chama POST /api/v1/resident-welcome/{id} com o canal escolhido.
 */
?>
<dialog class="erp-modal" id="welcome-dialog" aria-labelledby="welcome-dialog-title">
    <div class="erp-modal__head">
        <h2 id="welcome-dialog-title">Enviar boas-vindas</h2>
        <button type="button" class="erp-icon-button" data-erp-modal-close aria-label="Fechar"><?= $icon('close') ?></button>
    </div>
    <div class="erp-modal__body">
        <p class="erp-welcome__who"><strong data-welcome-name></strong> · <span data-welcome-status></span></p>
        <p class="erp-field__hint">A pessoa recebe o convite para criar a conta no app do morador. O link vale 7 dias e só funciona uma vez; mandar de novo cancela o anterior.</p>
        <p class="erp-field__hint" data-welcome-note hidden></p>
        <div data-welcome-result aria-live="polite"></div>
        <div class="erp-welcome__actions">
            <button type="button" class="erp-btn erp-btn--primary" data-welcome-send="email"><?= $icon('mail', 'erp-icon--sm') ?>Enviar por e-mail</button>
            <button type="button" class="erp-btn" data-welcome-send="whatsapp"><?= $icon('chat', 'erp-icon--sm') ?>Abrir no WhatsApp</button>
        </div>
    </div>
    <div class="erp-modal__foot"><button type="button" class="erp-btn" data-erp-modal-close>Fechar</button></div>
</dialog>

<?php
/**
 * Boas-vindas do proprietário ou inquilino (ADR 0710) na ficha de Proprietários e inquilinos: em que pé está o acesso ao
 * app e os botões "Enviar por e-mail" e "Abrir no WhatsApp". O e-mail é o convite de sempre (ADR 0090); o WhatsApp
 * abre a conversa de quem clicou com o texto pronto. erp.js (data-erp-welcome) chama POST /api/v1/resident-welcome/{id}.
 * @var array{residentId:int, api:string, state:array, justSaved:?string} $welcome
 */
$state = $welcome['state'];
$justSaved = $welcome['justSaved'] ?? null;
?>
<section class="erp-card" aria-labelledby="welcome-title" data-erp-welcome data-api="<?= $this->e($welcome['api']) ?>"<?= $justSaved === 'whatsapp' ? ' id="boas-vindas"' : '' ?>>
    <?= csrf_input() ?>
    <div class="erp-card__head"><div><h2 id="welcome-title">Boas-vindas</h2><p>Convite para criar a conta no app do morador</p></div>
        <span class="erp-badge erp-badge--<?= $this->e($state['tone']) ?>" data-welcome-badge><?= $this->e($state['label']) ?></span></div>
    <?php if ($justSaved === 'whatsapp' && $state['whatsapp']): ?>
        <div class="erp-alert erp-alert--success" role="status"><?= $icon('check') ?><div><strong>Cadastro salvo.</strong>Agora clique em <em>Abrir no WhatsApp</em> para mandar as boas-vindas.</div></div>
    <?php endif; ?>
    <?php if ($state['state'] === 'pending' && $state['expires_at'] !== null): ?>
        <p class="erp-field__hint">O convite vale até <?= $this->e(date_fmt($state['expires_at'], 'd/m/Y H:i')) ?>. Mandar de novo cancela o anterior e começa outros 7 dias.</p>
    <?php elseif ($state['state'] === 'expired'): ?>
        <p class="erp-field__hint">O convite venceu sem ser usado. Mande de novo.</p>
    <?php elseif ($state['state'] === 'none'): ?>
        <p class="erp-field__hint">Ninguém recebe nada só por estar cadastrado. A pessoa só é convidada quando você clica abaixo. O link vale 7 dias e só funciona uma vez.</p>
    <?php endif; ?>
    <?php if ($state['missing'] !== null): ?>
        <p class="erp-field__hint"><?= $this->e($state['missing']) ?></p>
    <?php else: ?>
        <div data-welcome-result aria-live="polite"></div>
        <div class="erp-welcome__actions">
            <button type="button" class="erp-btn erp-btn--primary erp-btn--block" data-welcome-send="email"><?= $icon('mail', 'erp-icon--sm') ?>Enviar por e-mail</button>
            <button type="button" class="erp-btn erp-btn--block" data-welcome-send="whatsapp"<?= $state['whatsapp'] ? '' : ' disabled aria-describedby="welcome-wa-hint"' ?>><?= $icon('chat', 'erp-icon--sm') ?>Abrir no WhatsApp</button>
        </div>
        <?php if (!$state['whatsapp']): ?><p class="erp-field__hint" id="welcome-wa-hint"><?= $this->e((string)$state['whatsapp_missing']) ?></p>
        <?php else: ?><p class="erp-field__hint">O WhatsApp abre no seu celular ou computador, já na conversa e com o texto pronto. Confira e aperte enviar.</p><?php endif; ?>
    <?php endif; ?>
</section>

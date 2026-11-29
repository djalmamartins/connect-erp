<?php
/**
 * Tela do catálogo que ainda não funciona com dados reais (ADR 0717): em vez do modelo com dados inventados, que
 * parece funcionar e não funciona, diz o que falta e para onde ir enquanto isso. Sem nenhum dado simulado.
 * @var array $currentPage @var string $notReadyReason @var ?array $notReadyLink
 */
$this->layout('default');
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ($currentPage['section'] ? ' · ' . $currentPage['section'] : ''),
    'pageTitle' => $currentPage['name'],
    'pageLead' => $currentPage['note'] !== '' ? $currentPage['note'] : null,
]);
?>
<section class="erp-card" data-erp-not-ready>
    <div class="erp-empty">
        <span class="erp-empty__icon"><?= $icon('lock') ?></span>
        <span class="erp-eyebrow">Ainda não disponível</span>
        <h3>Esta tela ainda não funciona</h3>
        <p><?= $this->e($notReadyReason) ?></p>
        <?php if (!empty($notReadyLink)): ?>
            <a class="erp-btn erp-btn--primary" href="<?= erp_url((string)$notReadyLink['route']) ?>"><?= $this->e((string)$notReadyLink['label']) ?></a>
        <?php endif; ?>
    </div>
</section>

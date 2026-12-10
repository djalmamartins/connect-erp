<?php
/**
 * Faixa comum das telas da nota fiscal da Connect (ADR 0811): flash, ligada/desligada, ambiente e o que falta.
 * @var ?array $company @var ?object $flash
 */
$production = ($company['environment'] ?? 'restricted') === 'production';
$enabled = (bool)($company['enabled'] ?? false);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>"><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($company !== null): ?>
<div class="erp-alert<?= $enabled ? ($production ? ' erp-alert--success' : ' erp-alert--warning') : '' ?>" role="note" data-nfse-enabled="<?= $enabled ? '1' : '0' ?>" data-nfse-environment="<?= $this->e($company['environment'] ?? 'restricted') ?>"><?= $icon($enabled ? 'check' : 'info') ?><div>
    <strong>Notas fiscais <?= $enabled ? 'ligadas' . ($production ? ', em produção.' : ', em teste (produção restrita da Receita, sem valor fiscal).') : 'desligadas.' ?></strong>
    <?= $enabled ? '' : 'Nenhuma nota sai. O Administrador global liga em Studio › Configurações › Modo de teste.' ?>
    <?php if (($company['missing'] ?? []) !== []): ?><br><strong>Falta para emitir:</strong> <?= $this->e(implode('; ', $company['missing'])) ?>.<?php endif; ?>
</div></div>
<?php endif; ?>

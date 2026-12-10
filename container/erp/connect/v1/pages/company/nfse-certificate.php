<?php
/**
 * Minha empresa › Certificado digital (CN-030, ADR 0811): o e-CNPJ A1 da Connect que assina as notas. Enviar, trocar
 * e remover são POST com CSRF; o arquivo e a senha ficam cifrados (BankVault) e nunca voltam para a tela.
 * @var array $currentPage @var ?array $company @var ?string $companyError @var bool $canManage
 */
use Source\Controllers\Erp\Connect\CompanyNfseScreens as Screens;

$this->layout('default');
$route = erp_url(Screens::CERT_ROUTE);
$day = static fn (?string $v): string => $v ? date('d/m/Y', (int)strtotime($v)) : '—';
$cert = $company['certificate'] ?? null;

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ' · Nota fiscal da Connect',
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'O certificado digital A1 (e-CNPJ) da Connect, que assina as notas dos honorários. O CNPJ do certificado precisa ser o da Connect.',
    'pageActions' => '',
]);
$this->insert('pages/company/_nfse-status', ['company' => $company, 'flash' => $flash ?? null, 'icon' => $icon]);
?>
<?php if ($companyError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($companyError) ?></div></div>
<?php elseif ($company === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('lock') ?></span><strong>Certificado indisponível</strong><p>Sem conexão com o banco de dados, o certificado não pode ser lido.</p></div></section>
<?php else: ?>
<section class="erp-card" style="margin-top:16px" aria-labelledby="cert-title">
    <div class="erp-card__head"><div><h2 id="cert-title"><?= $cert === null ? 'Sem certificado' : 'Certificado atual' ?></h2><p>CNPJ da Connect: <?= $this->e($company['provider_cnpj'] ?? 'não cadastrado em Studio › Configurações') ?></p></div></div>
    <?php if ($cert !== null): $tone = ['valid' => 'success', 'expiring' => 'warning', 'expired' => 'danger'][$cert['state']]; ?>
        <div class="erp-alert erp-alert--<?= $tone ?>" data-company-certificate="<?= $this->e($cert['state']) ?>"><?= $icon($cert['state'] === 'valid' ? 'lock' : 'alert') ?><div>
            <strong><?= $this->e($cert['holder_name']) ?></strong> · CNPJ <?= $this->e((string)$cert['holder_document']) ?><br>
            Válido até <?= $this->e($day($cert['expires_on'])) ?><?= $cert['state'] !== 'valid' ? ($cert['days_left'] < 0 ? ' (vencido)' : ' (faltam ' . (int)$cert['days_left'] . ' dias)') : '' ?><?= $cert['issuer_name'] ? ' · emitido por ' . $this->e((string)$cert['issuer_name']) : '' ?>
        </div></div>
    <?php else: ?>
        <p class="erp-muted">Envie o arquivo .pfx ou .p12 do e-CNPJ A1 da Connect e a senha.</p>
    <?php endif; ?>
    <?php if ($canManage): ?>
    <form method="post" action="<?= $this->e($route) ?>" enctype="multipart/form-data" class="erp-form" style="margin-top:12px">
        <?= csrf_input() ?>
        <div class="erp-form__grid">
            <div class="erp-field"><label for="cert-file">Arquivo do certificado (.pfx ou .p12)</label><input class="erp-input" type="file" id="cert-file" name="certificate" accept=".pfx,.p12" required></div>
            <div class="erp-field"><label for="cert-pass">Senha do certificado</label><input class="erp-input" type="password" id="cert-pass" name="password" autocomplete="off" required></div>
        </div>
        <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $cert === null ? 'Enviar certificado' : 'Trocar certificado' ?></button></div>
    </form>
    <?php if ($cert !== null): ?>
        <form method="post" action="<?= $this->e($route . '/remover') ?>" data-erp-confirm="Remover o certificado da Connect? As notas param até enviar outro." data-confirm-undo="nao" data-confirm-undo-text="Para voltar, envie o certificado de novo."><?= csrf_input() ?><button type="submit" class="erp-btn erp-btn--sm">Remover certificado</button></form>
    <?php endif; ?>
    <?php endif; ?>
    <div class="erp-alert" role="note" style="margin-top:12px"><?= $icon('shield') ?><div>O certificado e a senha ficam cifrados no sistema e nunca voltam para a tela; não existe "exportar". Guarde uma cópia e a senha com a Connect. O sistema avisa quando faltarem 30 dias para vencer.</div></div>
</section>
<?php endif; ?>

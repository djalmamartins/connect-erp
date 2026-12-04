<?php
/**
 * Cabeçalho do relatório (base única de impressão, ADR 0635) no papel timbrado padrão (ADR 0754): logo dourada
 * à esquerda, razão social e CNPJ à direita e fio dourado fino; depois o grupo e o título da tela e, embaixo, o
 * condomínio da barra superior, quando e por quem foi emitido. Os filtros da tela entram em
 * [data-erp-report-params] pelo erp.js (De, Até, Unidade...), como linha de parâmetros.
 * @var string $reportTitle @var ?string $reportEyebrow @var ?string $reportLead
 */
use Source\Support\Erp\ReportSheet;
use Source\Support\Letterhead;

$reportCondo = \Source\Support\Erp\CondominiumContext::current();
$reportCompany = Letterhead::company();
$reportLogo = Letterhead::logo();
$reportIssuer = ReportSheet::issuer($user ?? null);
?>
<header class="erp-report-head">
    <div class="erp-report-letterhead">
        <?php if ($reportLogo !== ''): ?><img class="erp-report-letterhead__logo" src="<?= $reportLogo ?>" alt="Connect Condomínios" width="180" height="60"><?php endif; ?>
        <div class="erp-report-letterhead__company">
            <strong><?= $this->e($reportCompany['name']) ?></strong>
            <span>CNPJ <?= $this->e($reportCompany['document']) ?></span>
        </div>
    </div>
    <div class="erp-report-title">
        <?php if (!empty($reportEyebrow)): ?><span><?= $this->e($reportEyebrow) ?></span><?php endif; ?>
        <h1><?= $this->e($reportTitle) ?></h1>
    </div>
    <dl class="erp-report-meta">
        <div class="erp-report-meta__wide"><dt>Condomínio</dt><dd><?= $this->e($reportCondo !== null ? (string)$reportCondo['name'] : 'Todos os condomínios do seu acesso') ?></dd></div>
        <div><dt>Emitido em</dt><dd><?= $this->e(ReportSheet::issuedAt()) ?></dd></div>
        <?php if ($reportIssuer !== ''): ?><div><dt>Emitido por</dt><dd><?= $this->e($reportIssuer) ?></dd></div><?php endif; ?>
    </dl>
    <dl class="erp-report-meta erp-report-meta--params" data-erp-report-params hidden></dl>
    <?php if (!empty($reportLead)): ?><p class="erp-report-lead"><?= $this->e($reportLead) ?></p><?php endif; ?>
</header>

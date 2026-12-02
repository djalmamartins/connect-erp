<?php
/**
 * Folha do relatório (base única de impressão, ADR 0635): a moldura do ERP no modo ?imprimir=1. Sem menu
 * nem barra superior; a barra de cima (Voltar e "Imprimir ou salvar em PDF") some na impressão. A folha
 * tem o tamanho de uma A4 na tela, para a pessoa ver o PDF antes de imprimir. O cabeçalho vem do
 * page-head da própria tela (components/report/head); o rodapé é o do papel timbrado padrão (ADR 0746): razão social
 * e CNPJ, endereço, telefone, e-mail e site, com a marca da Connect clarinha no canto da folha.
 * @var string $reportContent HTML da seção 'content' da tela
 */
$reportFooter = \Source\Support\Letterhead::footerLines();
?>
<div class="erp-report-toolbar" role="toolbar" aria-label="Relatório para imprimir">
    <button type="button" class="erp-btn" data-erp-report-close><?= $icon('chevron-left', 'erp-icon--sm') ?>Voltar</button>
    <span class="erp-report-toolbar__hint">Prévia do relatório. Para gerar o PDF, escolha "Salvar como PDF" no destino da impressão.</span>
    <button type="button" class="erp-btn erp-btn--primary" data-erp-report-print><?= $icon('printer', 'erp-icon--sm') ?>Imprimir ou salvar em PDF</button>
</div>
<main id="erp-main" class="erp-main erp-report-sheet" tabindex="-1">
    <img class="erp-report-mark" src="<?= \Source\Support\Letterhead::mark() ?>" alt="" aria-hidden="true">
    <?= $reportContent ?>
    <footer class="erp-report-foot">
        <?php foreach ($reportFooter as $line): ?><span><?= $this->e($line) ?></span><?php endforeach; ?>
        <span class="erp-report-foot__note">Relatório gerado pelo ERP Connect Condomínios com os dados do momento da emissão.</span>
    </footer>
</main>

<?php
/**
 * Moldura única do Connect ERP v1 (sem layouts/ paralelos).
 * As páginas chamam $this->layout('default') e preenchem a seção 'content'.
 * Dados vêm de Erp\Connect\Panel::layoutData(): $head, $title, $user, $catalog,
 * $currentPageId, $currentGroup, $breadcrumbs, $demo, $notifications, $icon, $anchor.
 */
// Usa o bundle do MovesCode Compress (Services/Minify/Erp.php) quando está atualizado;
// senão, o arquivo-fonte do design system.
$erpAsset = static function (string $source, string $bundle): string {
    $path = is_file(__DIR__ . $bundle) && is_file(__DIR__ . $source) && filemtime(__DIR__ . $bundle) >= filemtime(__DIR__ . $source) ? $bundle : $source;
    return themeErp($path) . '?v=' . (is_file(__DIR__ . $path) ? filemtime(__DIR__ . $path) : 0);
};
// Base única de relatório (ADR 0635): ?imprimir=1 mostra a tela como folha A4 para imprimir ou salvar em PDF.
$reportMode = ($withNavigation ?? true) && \Source\Support\Erp\ReportSheet::active();
$searchIndex = [];
foreach ($catalog['pages'] as $id => $page) {
    if (!$canSee($id)) {
        continue;
    }
    $searchIndex[] = ['n' => $page['name'], 'g' => $catalog['groups'][$page['group']]['label'] . ($page['section'] ? ' · ' . $page['section'] : ''), 'u' => erp_url($page['route'])];
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <?= $head ?? '' ?>
    <?php /* Favicon do ERP: verde-escuro com a marca dourada (favicons por sistema, 15/11/2026). */ ?>
    <link rel="icon" type="image/svg+xml" href="<?= themeErp('/assets/images/favicon.svg') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= themeErp('/assets/images/favicon-32.png') ?>">
    <link rel="apple-touch-icon" href="<?= themeErp('/assets/images/favicon-180.png') ?>">
    <link rel="stylesheet" href="<?= $erpAsset('/assets/css/erp.css', '/assets/erp.min.css') ?>">
    <?= connect_fields_assets('css') /* upload e datas padrão (ADR 0628) */ ?>
    <?php /* Alternador de ambientes único (ADR 0627), o mesmo do Studio e do Help Desk. */ $envswitchDir = dirname(__DIR__, 3) . '/shared/assets/envswitch'; ?>
    <link rel="stylesheet" href="<?= url('/container/shared/assets/envswitch/envswitch.css') . '?v=' . filemtime($envswitchDir . '/envswitch.css') ?>">
    <?php /* Avatar único: foto do perfil ou iniciais (ADR 0699). */ ?>
    <link rel="stylesheet" href="<?= url('/container/shared/assets/avatar/avatar.css') . '?v=' . filemtime(dirname(__DIR__, 3) . '/shared/assets/avatar/avatar.css') ?>">
    <?php
    // Moves Editor (ADR 0610) só nas telas que têm campo de texto formatado.
    $movesEditorDir = dirname(__DIR__, 3) . '/shared/assets/moves-editor';
    $movesEditorOn = str_contains((string)$this->section('content'), 'data-moves-editor');
    if ($movesEditorOn): ?>
    <link rel="stylesheet" href="<?= url('/container/shared/assets/moves-editor/moves-editor.css') . '?v=' . filemtime($movesEditorDir . '/moves-editor.css') ?>">
    <?php endif; ?>
</head>
<body class="erp-body<?= !empty($showTrace) ? ' erp-body--trace' : '' ?><?= $reportMode ? ' erp-report-mode' : '' ?>"<?php $cxCondominium = \Source\Support\Erp\CondominiumContext::booted() ? \Source\Support\Erp\CondominiumContext::id() : null; ?><?= $cxCondominium ? ' data-cx-condominium="' . (int)$cxCondominium . '"' : '' /* sugestões do condomínio da barra superior (ADR 0687) */ ?>>
<a class="erp-skip-link" href="#erp-main">Ir para o conteúdo</a>
<?php if ($reportMode): ?>
<?php $this->insert('components/report/sheet', ['reportContent' => $this->section('content')]); ?>
<?php elseif ($withNavigation ?? true): ?>
<div class="erp-shell" data-erp-shell>
    <?php $this->insert('components/sidebar/sidebar'); ?>
    <div class="erp-content">
        <?php $this->insert('components/navbar/navbar'); ?>
        <main id="erp-main" class="erp-main" tabindex="-1">
            <?php if ($erpFlash = flash()): ?><div class="erp-flash" role="status"><?= $erpFlash ?></div><?php endif; ?>
            <?php if (!empty($setupGuide) && $setupGuide['current'] !== null): ?><?php $this->insert('components/layout/setup-guide', ['guide' => $setupGuide]); ?><?php endif; ?>
            <?= $this->section('content') ?>
        </main>
    </div>
    <?php /* Versão do sistema no canto inferior direito (ADR 0715). */ ?>
    <p class="erp-version erp-no-print">Versão <?= htmlspecialchars(erp_version(), ENT_QUOTES) ?></p>
</div>
<?php else: ?>
<main id="erp-main" class="erp-main" tabindex="-1"><?= $this->section('content') ?></main>
<?php endif; ?>
<div class="erp-toasts" data-erp-toasts role="status" aria-live="polite"></div>
<script type="application/json" id="erp-search-index"><?= json_encode($searchIndex, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?= connect_fields_assets('js') /* antes do erp.js, que usa o ConnectUpload */ ?>
<script src="<?= $erpAsset('/assets/js/erp.js', '/assets/erp.min.js') ?>" defer></script>
<script src="<?= url('/container/shared/assets/envswitch/envswitch.js') . '?v=' . filemtime($envswitchDir . '/envswitch.js') ?>" defer></script>
<?php if ($movesEditorOn): ?>
<script src="<?= url('/container/shared/assets/moves-editor/moves-editor.js') . '?v=' . filemtime($movesEditorDir . '/moves-editor.js') ?>"></script>
<script src="<?= url('/container/shared/assets/moves-editor/moves-editor-boot.js') . '?v=' . filemtime($movesEditorDir . '/moves-editor-boot.js') ?>"></script>
<?php endif; ?>
<?= $this->section('scripts') ?>
<script src="<?= url('/container/shared/assets/avatar/photo-edit.js') . '?v=' . filemtime(dirname(__DIR__, 3) . '/shared/assets/avatar/photo-edit.js') ?>" defer></script>
</body>
</html>

<?php $this->layout('layouts/theme'); ?>
<?php
/*
 * Página criada no Studio (Conteúdo > Páginas do site), ADR 0712. O conteúdo já passou pelo RichHtml::clean ao
 * ser gravado e as marcações {{empresa}} e {{identificacao}} foram trocadas por LegalPages::render().
 * @var \Source\Models\Post\Page $page
 */
?>
<section class="legal-hero"><div class="container"><span><?= htmlspecialchars(mb_strtoupper(CONF_SITE_NAME)) ?></span><h1><?= htmlspecialchars($page->title) ?></h1></div></section>
<section class="legal-page"><article class="container legal-page__content">
    <?php if (!empty($page->cover) && ($cover = image($page->cover, 1200))): ?><img class="site-page__cover" src="<?= htmlspecialchars($cover) ?>" alt="<?= htmlspecialchars($page->title) ?>" loading="lazy"><?php endif; ?>
    <?= $content ?>
</article></section>

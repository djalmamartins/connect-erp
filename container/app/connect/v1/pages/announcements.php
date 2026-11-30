<?php
/** Comunicados do condomínio para a unidade (ADR 0302). @var list<array> $announcements */
use Source\Controllers\App\Resident\Format as F;

$this->layout('default');
?>
<header class="app-page-head"><?php if (!empty($link)): ?><span class="app-eyebrow"><?= $this->e($link["condominium_name"]) ?></span><?php endif; ?><h1>Comunicados</h1><p>Avisos da administração e do síndico.</p></header>
<?php if ($announcements === []): ?>
    <?php $this->insert('partials/empty', ['icon' => 'megaphone', 'text' => 'Nenhum comunicado por enquanto.']) ?>
<?php endif; ?>
<div class="app-notices">
<?php foreach ($announcements as $n): $long = mb_strlen($n['body']) > 360; $html = (string)($n['body_html'] ?? nl2br($this->e($n['body']))); /* já limpo (ADR 0610/0735) */ ?>
    <article class="app-card app-notice" id="c<?= (int)$n['id'] ?>">
        <div class="app-notice__head">
            <span class="app-notice__icon" aria-hidden="true"><svg><use href="#i-megaphone"></use></svg></span>
            <div><h2><?= $this->e($n['subject']) ?></h2><small><?= F::dateTime($n['published_at']) ?></small></div>
        </div>
        <?php if ($long): ?>
            <details class="app-notice__more"><summary><span class="app-notice__body app-notice__body--clip"><?= nl2br($this->e(mb_substr($n['body'], 0, 320))) ?>…</span><span class="app-link-button">Ler tudo</span></summary>
                <div class="app-notice__body app-rich-text"><?= $html ?></div></details>
        <?php else: ?>
            <div class="app-notice__body app-rich-text"><?= $html ?></div>
        <?php endif; ?>
        <?php /* Anexos e a folha em PDF timbrado (ADR 0735). */ ?>
        <p class="app-notice__files">
            <?php foreach ($n['attachments'] ?? [] as $file): ?>
                <a class="app-link-button" href="<?= $this->e(app_url('/comunicados/' . (int)$n['id'] . '/anexos/' . (int)$file['id'])) ?>" target="_blank" rel="noopener"><?= $this->e($file['name']) ?></a>
            <?php endforeach; ?>
            <a class="app-link-button" href="<?= $this->e(app_url('/comunicados/' . (int)$n['id'] . '/pdf')) ?>" target="_blank" rel="noopener">Ver em PDF</a>
        </p>
    </article>
<?php endforeach; ?>
</div>

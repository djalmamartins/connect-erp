<?php
/**
 * Ata da assembleia (ADR 0088 e 0735): a ata gerada no encerramento, que não muda, o texto livre da equipe (observações
 * e o que foi tratado) e o PDF em papel timbrado com as linhas de assinatura. Usado na Assembleia Virtual e no Parecer.
 * @var array $a @var callable $api @var bool $canManageAssembly @var callable $icon @var bool $canSign (ADR 0828: só o Administrador global)
 */
use Source\Controllers\Erp\Connect\AssemblyScreens as Screens;
?>
<section class="erp-card" aria-labelledby="as-minutes-title-<?= (int)$a['id'] ?>">
    <div class="erp-card__head"><div><h2 id="as-minutes-title-<?= (int)$a['id'] ?>">Ata</h2><p><?= ($a['minutes'] ?? null) !== null ? 'Gerada no encerramento em ' . $this->e(Screens::stamp($a['closed_at'])) : 'A ata é gerada quando a assembleia é encerrada.' ?></p></div>
        <?php if (($a['minutes'] ?? null) !== null && ($canSign ?? false)): ?><div><a class="erp-btn" href="<?= $this->e($api('/' . (int)$a['id'] . '/minutes/pdf')) ?>" target="_blank" rel="noopener"><?= $icon('printer', 'erp-icon--sm') ?>Ver a ata em PDF</a>
            <a class="erp-btn erp-btn--primary" href="<?= $this->e(erp_url(\Source\Controllers\Erp\Connect\SignedDocumentScreens::ROUTE . '?tipo=assembly_minutes&assembleia=' . (int)$a['id']) . '#gerar') ?>">Assinar digitalmente</a></div><?php endif; ?></div>
    <?php if (($a['minutes'] ?? null) !== null): ?>
        <div class="erp-comm-body"><?= nl2br($this->e((string)$a['minutes'])) ?></div>
        <p class="erp-field__hint">Código de conferência (SHA-256): <code><?= $this->e((string)$a['minutes_sha256']) ?></code></p>
        <?php if ($canManageAssembly): ?>
            <form class="erp-form" data-assembly-minutes data-api="<?= $this->e($api('/' . (int)$a['id'] . '/minutes-notes')) ?>" novalidate>
                <div class="erp-form__grid"><div class="erp-field erp-col-12"><label for="as-minutes-notes-<?= (int)$a['id'] ?>">Observações e o que foi tratado</label>
                    <textarea class="erp-textarea" data-moves-editor="basic" data-editor-height="240" id="as-minutes-notes-<?= (int)$a['id'] ?>" name="notes" maxlength="20000"><?= $this->e((string)($a['minutes_notes'] ?? '')) ?></textarea>
                    <small class="erp-field__hint">Entra no PDF da ata, depois da votação. A presença e o resultado acima não mudam, e o código de conferência continua o da ata gerada.<?= !empty($a['minutes_notes_at']) ? ' Salvo em ' . $this->e(Screens::stamp($a['minutes_notes_at'])) . '.' : '' ?></small></div></div>
                <div data-form-error aria-live="assertive"></div>
                <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar o texto da ata</button></div>
            </form>
        <?php elseif ($a['minutes_notes_html']): ?>
            <h3 class="erp-comm-subtitle">Observações e o que foi tratado</h3>
            <div class="erp-comm-body erp-rich-text"><?= $a['minutes_notes_html'] /* já limpo (RichText) */ ?></div>
        <?php endif; ?>
        <p class="erp-field__hint"><?= ($canSign ?? false) ? 'Assinar digitalmente gera o PDF já assinado pela Connect e pelo condomínio, com link para a mesa assinar. Depois, guarde a ata em Documentos › Disco Virtual, na pasta Atas.' : 'O PDF da ata, com a assinatura do síndico e da Connect, sai só pelo Administrador global.' ?></p>
    <?php endif; ?>
</section>

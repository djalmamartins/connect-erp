<?php
/**
 * Conta ou nota fiscal e comprovante já no lançamento novo (ADR 0749, pedido do Djalma em 04/12/2026). Os arquivos
 * vão para o Disco Virtual pelo mesmo serviço do cartão "Notas e comprovantes" (EntryAttachments, ADR 0174) e saem
 * na prestação de contas nesta ordem: o documento e logo em seguida o comprovante.
 * @var array{docKind:string} $files @var bool $hadErrors
 */
use Source\Controllers\Erp\Connect\EntryAttachmentScreens;
use Source\Services\Erp\EntryAttachments;

$accept = '.pdf,.jpg,.jpeg,.png,.webp,.xml';
?>
<fieldset class="erp-fieldset erp-col-12 erp-entry-files" id="f-entry-files">
    <legend>Conta e comprovante</legend>
    <p class="erp-field__hint" id="f-entry-files-hint">Saem na prestação de contas nesta ordem: o documento e logo em seguida o comprovante. Ex.: a conta da Copasa e o comprovante do pagamento no banco. Se ainda não pagou, anexe o comprovante depois, na ficha ou no Dar baixa.</p>
    <?php if ($hadErrors): ?><p class="erp-field__hint"><strong>Se você tinha escolhido arquivos, escolha de novo:</strong> o navegador não guarda o arquivo quando o formulário volta com erro.</p><?php endif; ?>
    <div class="erp-form__grid">
        <div class="erp-field erp-col-4"><label for="f-attach_doc_kind">Tipo do documento</label>
            <select class="erp-select" id="f-attach_doc_kind" name="attach_doc_kind">
                <?php foreach (EntryAttachmentScreens::DOCUMENT_KINDS as $kind): ?><option value="<?= $this->e($kind) ?>"<?= $kind === $files['docKind'] ? ' selected' : '' ?>><?= $this->e(EntryAttachments::KINDS[$kind]) ?></option><?php endforeach; ?>
            </select></div>
        <div class="erp-field erp-col-8"><label for="f-attach_doc">Documento (boleto, conta ou nota fiscal)</label>
            <input class="erp-input" type="file" id="f-attach_doc" name="attach_doc" accept="<?= $accept ?>" data-max-mb="20" aria-describedby="f-entry-files-hint"></div>
        <div class="erp-field erp-col-12"><label for="f-attach_proof">Comprovante de pagamento</label>
            <input class="erp-input" type="file" id="f-attach_proof" name="attach_proof" accept=".pdf,.jpg,.jpeg,.png,.webp" data-max-mb="20" aria-describedby="f-entry-files-hint"></div>
    </div>
    <p class="erp-field__hint">PDF ou foto (JPG, PNG, WebP), até 20 MB cada. Os dois são opcionais.</p>
</fieldset>

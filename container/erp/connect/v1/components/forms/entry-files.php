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
<?php // ADR 0829 (pedido do Djalma, 11/12/2026): os dois campos lado a lado, compactos; um embaixo do outro em tela estreita. ?>
<fieldset class="erp-fieldset erp-col-12 erp-entry-files" id="f-entry-files">
    <legend>Conta e comprovante <span class="erp-entry-files__optional">opcionais</span></legend>
    <?php if ($hadErrors): ?><p class="erp-field__hint"><strong>Se você tinha escolhido arquivos, escolha de novo:</strong> o navegador não guarda o arquivo quando o formulário volta com erro.</p><?php endif; ?>
    <div class="erp-entry-files__pair">
        <div class="erp-entry-files__slot">
            <div class="erp-entry-files__head">
                <label for="f-attach_doc">Documento</label>
                <select class="erp-select erp-entry-files__kind" id="f-attach_doc_kind" name="attach_doc_kind" aria-label="Tipo do documento">
                    <?php foreach (EntryAttachmentScreens::DOCUMENT_KINDS as $kind): ?><option value="<?= $this->e($kind) ?>"<?= $kind === $files['docKind'] ? ' selected' : '' ?>><?= $this->e(EntryAttachments::KINDS[$kind]) ?></option><?php endforeach; ?>
                </select>
            </div>
            <input class="erp-input" type="file" id="f-attach_doc" name="attach_doc" accept="<?= $accept ?>" data-max-mb="20" data-cx-upload-size="compact" aria-describedby="f-entry-files-hint">
        </div>
        <div class="erp-entry-files__slot">
            <div class="erp-entry-files__head"><label for="f-attach_proof">Comprovante de pagamento</label></div>
            <input class="erp-input" type="file" id="f-attach_proof" name="attach_proof" accept=".pdf,.jpg,.jpeg,.png,.webp" data-max-mb="20" data-cx-upload-size="compact" aria-describedby="f-entry-files-hint">
        </div>
    </div>
    <p class="erp-field__hint" id="f-entry-files-hint">Na prestação de contas sai o documento e logo depois o comprovante (ex.: a conta da Copasa e o Pix). Ainda não pagou? Anexe o comprovante depois, no Dar baixa. PDF ou foto, até 20 MB.</p>
</fieldset>

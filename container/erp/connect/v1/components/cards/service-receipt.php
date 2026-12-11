<?php
/**
 * Recibo do prestador na ficha da despesa (ADR 0827): para quem prestou serviço ao condomínio e não emite nota fiscal.
 * Gera o recibo em papel timbrado para o prestador assinar; a cópia assinada entra em "Notas e comprovantes" como Recibo.
 * Emitir e cancelar por formulário com CSRF (ServiceReceiptScreens); o PDF abre numa aba nova.
 * @var array{entry_id:int, active:?array, cancelled:list<array>, can_issue:bool, suggest:array, canManage:bool, methods:array<string,string>, back:string} $receipt
 */
$base = erp_url('/financeiro/lancamentos/' . (int)$receipt['entry_id'] . '/recibo-prestador');
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$day = static fn (string $date): string => date('d/m/Y', (int)strtotime($date));
$s = $receipt['suggest'];
$active = $receipt['active'];
?>
<section class="erp-card erp-service-receipt" id="recibo-prestador" aria-labelledby="service-receipt-title">
    <div class="erp-card__head"><div><h2 id="service-receipt-title">Recibo do prestador</h2><p>Para quem prestou o serviço e não emite nota fiscal</p></div></div>
    <?php if ($active !== null): ?>
        <ul class="erp-list">
            <li><span class="erp-list__icon"><?= $icon('receipt', 'erp-icon--sm') ?></span>
                <div class="erp-list__body"><strong>Recibo nº <?= (int)$active['id'] ?> · <?= $this->e($brl((int)$active['amount_cents'])) ?></strong>
                    <small><?= $this->e($active['provider_name']) ?> · pago em <?= $this->e($day($active['paid_on'])) ?> · <?= $this->e($active['payment_method_label']) ?></small></div>
                <span class="erp-list__meta"><a class="erp-btn erp-btn--sm" href="<?= $this->e($base . '/' . (int)$active['id']) ?>" target="_blank" rel="noopener"><?= $icon('printer', 'erp-icon--sm') ?>Imprimir</a></span></li>
        </ul>
        <p class="erp-field__hint">Imprima, peça a assinatura do prestador e anexe a foto ou o PDF assinado em <a href="#anexos">Notas e comprovantes</a>, no tipo <strong>Recibo</strong>. É a cópia assinada que entra no livro caixa e na prestação de contas.</p>
        <?php if ($receipt['canManage']): ?>
            <details class="erp-reverse" style="margin-top:8px"><summary class="erp-btn erp-btn--sm erp-btn--danger-text">Cancelar recibo</summary>
                <form class="erp-form" method="post" action="<?= $this->e($base . '/' . (int)$active['id'] . '/cancelar') ?>" style="margin-top:8px">
                    <?= csrf_input() ?><input type="hidden" name="voltar" value="<?= $this->e($receipt['back']) ?>">
                    <div class="erp-field"><label for="sr-cancel-reason">Motivo do cancelamento</label>
                        <input class="erp-input" id="sr-cancel-reason" name="reason" minlength="5" maxlength="255" required placeholder="Ex.: nome do prestador errado"></div>
                    <button type="submit" class="erp-btn erp-btn--danger erp-btn--block">Cancelar recibo nº <?= (int)$active['id'] ?></button>
                </form>
            </details>
        <?php endif; ?>
    <?php elseif ($receipt['can_issue'] && $receipt['canManage']): ?>
        <form class="erp-form" method="post" action="<?= $this->e($base) ?>">
            <?= csrf_input() ?><input type="hidden" name="voltar" value="<?= $this->e($receipt['back']) ?>">
            <div class="erp-field"><label for="sr-name">Nome de quem prestou o serviço</label>
                <input class="erp-input" id="sr-name" name="provider_name" value="<?= $this->e($s['provider_name']) ?>" minlength="3" maxlength="160" required autocomplete="off"></div>
            <div class="erp-field"><label for="sr-document">CPF/CNPJ</label>
                <input class="erp-input" id="sr-document" name="provider_document" value="<?= $this->e($s['provider_document']) ?>" inputmode="numeric" maxlength="18" data-mask="document" required></div>
            <div class="erp-field"><label for="sr-service">Serviço prestado</label>
                <textarea class="erp-input" id="sr-service" name="service_description" rows="3" minlength="3" maxlength="500" required aria-describedby="sr-service-hint"><?= $this->e($s['service_description']) ?></textarea>
                <span class="erp-field__hint" id="sr-service-hint">Ex.: troca da boia da caixa d'água do bloco A.</span></div>
            <div class="erp-field"><span class="erp-field__label">Valor</span><strong><?= $this->e($brl((int)$s['amount_cents'])) ?></strong>
                <span class="erp-field__hint">O valor é o da despesa. Para mudar, altere a despesa antes.</span></div>
            <div class="erp-field"><label for="sr-paid">Data do pagamento</label>
                <input class="erp-input" type="date" id="sr-paid" name="paid_on" value="<?= $this->e($s['paid_on']) ?>" max="<?= $this->e(date('Y-m-d')) ?>" required></div>
            <div class="erp-field"><label for="sr-method">Forma de pagamento</label>
                <select class="erp-input" id="sr-method" name="payment_method" required>
                    <?php foreach ($receipt['methods'] as $value => $label): ?><option value="<?= $this->e($value) ?>"><?= $this->e($label) ?></option><?php endforeach; ?>
                </select></div>
            <div class="erp-field"><label for="sr-place">Cidade</label>
                <input class="erp-input" id="sr-place" name="place" value="<?= $this->e($s['place']) ?>" maxlength="100" required></div>
            <button type="submit" class="erp-btn erp-btn--primary erp-btn--block"><?= $icon('receipt', 'erp-icon--sm') ?>Gerar recibo</button>
        </form>
    <?php elseif ($receipt['can_issue']): ?>
        <p class="erp-field__hint">Nenhum recibo emitido. Quem grava lançamentos pode gerar o recibo para o prestador assinar.</p>
    <?php else: ?>
        <p class="erp-field__hint">Despesa cancelada: não tem recibo.</p>
    <?php endif; ?>
    <?php if ($receipt['cancelled'] !== []): ?>
        <p class="erp-field__hint" style="margin-top:8px">Cancelados:
            <?php foreach ($receipt['cancelled'] as $i => $old): ?><?= $i > 0 ? ' · ' : '' ?><a href="<?= $this->e($base . '/' . (int)$old['id']) ?>" target="_blank" rel="noopener">nº <?= (int)$old['id'] ?></a> (<?= $this->e((string)$old['cancel_reason']) ?>)<?php endforeach; ?></p>
    <?php endif; ?>
</section>

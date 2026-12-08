<?php
/**
 * Boleto do mês disponível (ADR 0801). Sai pelo envio "Enviar aos moradores", junto com o WhatsApp do Connect Talk, para
 * quem autorizou cobrança por e-mail. Soma ao e-mail do dia do vencimento (charge-due-today).
 * Variáveis: $first_name, $unit_label, $condominium, $amount, $due_on, $description, $competence, $digitable_line, $app_link.
 */
$this->layout('default', ['subject' => 'Seu boleto do condomínio já está disponível', 'preheader' => 'O boleto da unidade ' . ($unit_label ?? '') . ' já pode ser pago.']);
?>
<p style="margin:0 0 16px;">Olá, <?= $this->e($first_name) ?>.</p>
<p style="margin:0 0 16px;">O boleto<?php if (($competence ?? '') !== ''): ?> de <strong><?= $this->e($competence) ?></strong><?php endif; ?> da unidade <?= $this->e($unit_label ?? '') ?> do <?= $this->e($condominium) ?> <strong>já está disponível</strong>.</p>
<?php $this->insert('partials/box', ['rows' => array_values(array_filter([
    ($description ?? '') !== '' ? ['Descrição', $description] : null, ['Valor', $amount ?? ''], ['Vencimento', $due_on ?? ''],
]))]); ?>
<?php if (($digitable_line ?? '') !== ''): ?>
<p style="margin:0 0 8px;">Linha digitável para pagar no aplicativo do seu banco:</p>
<?php $this->insert('partials/box', ['rows' => [['Linha digitável', $digitable_line]], 'mono' => true]); ?>
<?php endif; ?>
<?php if (($app_link ?? '') !== ''): ?>
<?php $this->insert('partials/button', ['label' => 'Ver o boleto e o Pix no app', 'href' => $app_link]); ?>
<?php endif; ?>
<p style="margin:0 0 16px;">Se já pagou, desconsidere este aviso. Confira sempre o nome do beneficiário antes de pagar.</p>
<?php $this->insert('partials/note', ['text' => 'Você recebe este aviso porque autorizou receber a cobrança por e-mail. Para deixar de receber, fale com a administração.']); ?>

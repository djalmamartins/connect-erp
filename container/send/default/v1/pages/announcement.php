<?php
/** Comunicado geral (AP-111, ADR 0059). Variáveis: $first_name, $subject, $body, $condominium, $app_link e $unsubscribe_url (ADR 0736). Texto do Moves Editor limpo pelo RichText (ADR 0610); texto antigo é escapado e as quebras viram <br>. */
$this->layout('default', ['subject' => $subject ?? 'Comunicado do condomínio', 'preheader' => 'Comunicado da administração do condomínio.']);
?>
<p style="margin:0 0 16px;">Olá, <?= $this->e($first_name) ?>.</p>
<div style="margin:0 0 16px;"><?= \Source\Support\RichText::html((string)($body ?? '')) ?></div>
<?php if (($app_link ?? '') !== ''): ?><p style="margin:0 0 16px;">Os anexos e a versão em PDF estão no <a href="<?= $this->e($app_link) ?>" style="color:#8a6d1c;font-weight:bold;">aplicativo do morador</a>.</p><?php endif; ?>
<?php $this->insert('partials/note', ['text' => "Comunicado do {$condominium}. " . (($unsubscribe_url ?? '') !== '' ? 'Para deixar de receber comunicados por e-mail, use o link no fim desta mensagem.' : 'Para deixar de receber comunicados por e-mail, fale com a administração.')]); ?>

<?php
/** Conta nova da equipe criada no ERP (ADR 0691). Variáveis: $first_name, $role_name, $forget_link, $valid_hours. */
$this->layout('default', ['subject' => 'Sua conta na equipe', 'preheader' => 'Crie a sua senha para entrar no sistema.', 'heading' => 'Crie a sua senha']);
?>
<p style="margin:0 0 16px;">Olá, <?= $this->e($first_name) ?>.</p>
<p style="margin:0 0 20px;">Sua conta na equipe foi criada com o perfil <strong><?= $this->e($role_name) ?></strong>. Para entrar, crie a sua senha no botão abaixo:</p>
<?php $this->insert('partials/button', ['label' => 'Criar minha senha', 'href' => $forget_link]); ?>
<?php $this->insert('partials/link-fallback', ['href' => $forget_link]); ?>
<?php $this->insert('partials/note', ['text' => 'O link vale por ' . (int)$valid_hours . ' horas e só pode ser usado uma vez. Se ele vencer, peça um novo a quem criou a sua conta.']); ?>

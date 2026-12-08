<?php
/**
 * Aba Modo de teste das Configurações (ADR 0728). Só aparece para o Admin global (system.manage).
 * Cada chave é um formulário pequeno (action=test_mode). A troca que faz algo sair de verdade abre a modal
 * #test-mode-confirm, que pede PRODUÇÃO e a senha antes de enviar.
 *
 * @var array $testMode
 * @var string $adminBase
 */
$mail = $testMode['mail'];
$isProduction = $mail['app_env'] === 'production';
$h = static fn (?string $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$tag = static function (string $text, string $tone): string {
    $colors = ['test' => 'background:#fff1cc;color:#8a5a00', 'real' => 'background:#dff3e8;color:#07612f', 'off' => 'background:#eceff1;color:#56626b'];
    return '<em style="font-style:normal;font-size:.68em;font-weight:700;padding:3px 9px;border-radius:20px;white-space:nowrap;' . $colors[$tone] . '">' . $text . '</em>';
};
$switch = static function (string $name, bool $checked, bool $realWhen, ?bool $locked = false, string $lockReason = '') use ($adminBase): string {
    $attrs = $locked ? ' disabled title="' . htmlspecialchars($lockReason, ENT_QUOTES, 'UTF-8') . '"' : '';
    return '<form action="' . url($adminBase . '/settings') . '" method="post" data-test-mode-form>' . csrf_input()
        . '<input type="hidden" name="action" value="test_mode"><input type="hidden" name="switch" value="' . $name . '">'
        . '<input type="hidden" name="value" value="' . ($checked ? '1' : '0') . '"><input type="hidden" name="confirm_word" value=""><input type="hidden" name="confirm_password" value="">'
        . '<label class="studio-switch"' . ($locked ? ' style="opacity:.45;cursor:not-allowed"' : '') . '><input type="checkbox" aria-label="Ligar ou desligar" data-real-when="' . ($realWhen ? '1' : '0') . '"'
        . ($checked ? ' checked' : '') . $attrs . '><span></span></label></form>';
};
?>
<section class="studio-panel studio-settings-modules" data-settings-panel="testmode"><header><div><small>E-MAILS</small><h2>E-mails do sistema</h2><p>Vale para todos: convites e boas-vindas, criação e recuperação de senha, código de 2FA, boletos, avisos, chamados e propostas. Nada disso depende do .env: a chave fica guardada aqui, com auditoria.</p></div><ion-icon name="flask-outline"></ion-icon></header>
<div style="margin:0 0 6px;padding:11px 14px;border-radius:10px;font-size:.78em;<?= $mail['test'] ? 'background:#fff8e6;border:1px solid #f0d58a' : 'background:#eaf7f0;border:1px solid #b7e2c8' ?>">
<?php if ($mail['mode'] === 'sandbox'): ?><strong>Modo de teste ligado.</strong> Todo e-mail do sistema vai só para <?= $h($mail['box_masked']) ?>, com [TESTE] no assunto.
<?php elseif ($mail['mode'] === 'production'): ?><strong>E-mails em produção.</strong> Cada e-mail vai para quem deve receber.
<?php else: ?><strong>Sem caixa de teste.</strong> Os avisos do ERP só ficam no registro e nada sai para as pessoas. Preencha a caixa de teste abaixo.<?php endif; ?></div>
<div>
<article><i><ion-icon name="flask-outline"></ion-icon></i><div><strong>Modo de teste dos e-mails</strong><small>Ligado: tudo vai só para a caixa de teste. Desligado: cada e-mail vai para quem deve receber.<?= !$mail['real_allowed'] ? ($isProduction ? ' Para desligar, ponha uma vez ERP_MAIL_DELIVERY=production no .env da hospedagem.' : ' No laboratório fica sempre ligado: nenhum e-mail vai para endereço real.') : '' ?></small></div>
<?= $mail['test'] ? $tag('TESTE', 'test') : $tag('PRODUÇÃO', 'real') ?><?= $switch('mail_test', $mail['test'], false, !$mail['real_allowed'] && $mail['test'], 'O servidor não permite envio real.') ?></article>
<article><i><ion-icon name="mail-unread-outline"></ion-icon></i><div><strong>Caixa de teste</strong><small>Para onde vão os e-mails enquanto o modo de teste estiver ligado.<?= $mail['box_from_env'] ? ' Hoje vem do .env (ERP_MAIL_SANDBOX_TO); salvando aqui, vale a daqui.' : '' ?></small></div>
<form action="<?= url($adminBase . '/settings') ?>" method="post" style="display:flex;gap:8px;align-items:center"><?= csrf_input() ?><input type="hidden" name="action" value="test_mode"><input type="hidden" name="switch" value="mail_to"><input type="email" name="value" required maxlength="254" style="width:280px" value="<?= $h($mail['box_value'] !== '' ? $mail['box_value'] : (string)$mail['box']) ?>" placeholder="caixa.de.teste@connectcondominios.com.br" aria-label="Caixa de teste"><button class="studio-btn" type="submit"><ion-icon name="save-outline"></ion-icon>Salvar</button></form></article>
<article><i><ion-icon name="layers-outline"></ion-icon></i><div><strong>Enviar a fila de e-mails</strong><small>Desligado, os e-mails ficam na fila (Studio › Notificações) e nada sai. Ligando de novo, saem na ordem.</small></div>
<?= $testMode['queue'] ? $tag('LIGADO', 'real') : $tag('PAUSADO', 'off') ?><?= $switch('mail_queue', $testMode['queue'], false) ?></article>
</div><footer><ion-icon name="information-circle-outline"></ion-icon>Todo e-mail enviado, pela fila ou direto, aparece em Studio › Notificações.</footer></section>

<section class="studio-panel studio-settings-modules" data-settings-panel="testmode"><header><div><small>BANCOS</small><h2>Cobrança bancária</h2><p>Cada banco tem a sua chave. Produção só depois da homologação do banco e da sua aprovação.</p></div><ion-icon name="card-outline"></ion-icon></header><div>
<?php foreach ($testMode['banks'] as $bank): ?>
<article><i><ion-icon name="business-outline"></ion-icon></i><div><strong><?= $h($bank['label']) ?></strong><small>Sandbox<?= $bank['accounts'] > 0 ? ' em ' . $bank['accounts'] . ($bank['accounts'] === 1 ? ' conta' : ' contas') : '' ?>. A produção deste banco ainda não existe no sistema: falta o certificado de produção, a homologação e o seu ok.</small></div>
<?= $tag('SANDBOX', 'test') ?><?= $switch('bank_' . $bank['adapter'], true, false, true, 'Produção ainda não existe para este banco.') ?></article>
<?php endforeach; ?>
</div><footer><ion-icon name="lock-closed-outline"></ion-icon>As credenciais de cada conta continuam em ERP › Integrações.</footer></section>

<section class="studio-panel studio-settings-modules" data-settings-panel="testmode"><header><div><small>OUTRAS CHAVES</small><h2>Outros envios e recursos</h2><p>Desligado aqui, nada sai, mesmo que o servidor esteja pronto.</p></div><ion-icon name="toggle-outline"></ion-icon></header><div>
<?php foreach (['resident_push' => ['Notificações no celular do morador', 'App do morador: chamados e avisos.', 'CONNECT_RESIDENT_PUSH'], 'team_push' => ['Notificações nos apps da equipe', 'Meu Dia, SAC, Portaria, Leituras e Ponto.', 'TEAM_PUSH_DELIVERY']] as $name => $info): $push = $testMode[$name]; ?>
<article><i><ion-icon name="notifications-outline"></ion-icon></i><div><strong><?= $info[0] ?></strong><small><?= $info[1] ?> Desligado: só registra, nada chega no celular.<?= !$push['env'] ? ' Este servidor ainda não tem o envio ligado (' . $info[2] . '=expo no .env).' : '' ?></small></div>
<?= $push['on'] ? $tag('ENVIANDO', 'real') : $tag('SÓ REGISTRO', 'off') ?><?= $switch($name, $push['on'], true, !$push['env'], 'O servidor não tem o envio ligado.') ?></article>
<?php endforeach; ?>
<article><i><ion-icon name="receipt-outline"></ion-icon></i><div><strong>Notas fiscais (NFS-e)</strong><small>Permite emitir as notas dos condomínios (Condomínios › Nota fiscal) e pedir as dos honorários. A mesma chave de ERP › Configurações › Financeiro.</small></div>
<?= $testMode['nfse'] ? $tag('LIGADA', 'real') : $tag('DESLIGADA', 'off') ?><?= $switch('nfse', $testMode['nfse'], true) ?></article>
<article><i><ion-icon name="document-lock-outline"></ion-icon></i><div><strong>Notas fiscais em produção</strong><small>Desligado: as notas dos condomínios vão para a produção restrita da Receita, o ambiente de teste, sem valor fiscal. Ligado: valem de verdade.<?= empty($testMode['nfse_production_allowed']) ? ' No laboratório fica sempre na produção restrita.' : '' ?></small></div>
<?= !empty($testMode['nfse_production']) ? $tag('PRODUÇÃO', 'real') : $tag('PRODUÇÃO RESTRITA', 'test') ?><?= $switch('nfse_production', !empty($testMode['nfse_production']), true, empty($testMode['nfse_production_allowed']) && empty($testMode['nfse_production']), 'Só no servidor de produção.') ?></article>
</div><footer><ion-icon name="shield-checkmark-outline"></ion-icon>Só o Admin global vê e muda esta tela. Toda mudança fica na auditoria. Ligar algo que sai de verdade pede PRODUÇÃO e a sua senha.</footer></section>

<div class="studio-modal" id="test-mode-confirm" data-studio-modal aria-hidden="true"><div class="studio-modal-dialog"><header class="studio-modal-header"><h2 class="studio-modal-title">Passar para produção?</h2><button class="studio-modal-close" type="button" data-studio-modal-close aria-label="Fechar">×</button></header>
<form class="studio-form studio-modal-body ajax_off" data-test-mode-confirm><p data-test-mode-text>A partir de agora isto sai de verdade, para os moradores e a equipe.</p><label class="studio-field studio-label">Digite PRODUÇÃO<input class="studio-input" name="word" autocomplete="off" required></label><label class="studio-field studio-label">Sua senha<input class="studio-input" type="password" name="password" autocomplete="current-password" required></label>
<footer class="studio-modal-footer"><button class="studio-btn" type="button" data-studio-modal-close>Cancelar</button><button class="studio-btn danger" type="submit">Passar para produção</button></footer></form></div></div>

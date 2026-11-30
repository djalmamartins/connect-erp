<?php
/** Descadastro dos comunicados por e-mail (ADR 0736). @var ?array $person @var string $token @var bool $done */
$this->layout('partials/bare');
?>
<main class="app-login" id="app-main">
    <img class="app-login__logo" src="<?= $this->e(site_logo_url()) ?>" alt="Connect Condomínios" width="180" height="48">
    <h1>Comunicados por e-mail</h1>
    <?php if ($person === null): ?>
        <p class="app-login__lead">Este link não vale mais. Para deixar de receber comunicados por e-mail, fale com a administração do condomínio.</p>
    <?php elseif ($person['opted_out']): ?>
        <p class="app-login__lead"><?= $person['name'] !== '' ? $this->e($person['name']) . ', você' : 'Você' ?> não recebe mais comunicados do <?= $this->e($person['condominium']) ?> por e-mail.</p>
        <p class="app-login__note">Os comunicados continuam no aplicativo e no portal do morador. O boleto, os avisos de atraso, a prestação de contas, o convite e a recuperação de senha continuam chegando por e-mail. Para voltar a receber, fale com a administração.</p>
    <?php else: ?>
        <p class="app-login__lead"><?= $person['name'] !== '' ? $this->e($person['name']) . ', quer' : 'Quer' ?> deixar de receber os comunicados do <?= $this->e($person['condominium']) ?> por e-mail?</p>
        <form method="post" action="<?= $this->e(app_url('/descadastrar/' . $token)) ?>" class="app-form app-card">
            <?= csrf_input() ?>
            <button type="submit" class="app-button app-button--block">Não quero mais receber por e-mail</button>
        </form>
        <p class="app-login__note">Os comunicados continuam no aplicativo e no portal. Boleto, atraso, prestação de contas, convite e senha continuam por e-mail.</p>
    <?php endif; ?>
</main>

<?php
/**
 * Assinar a ata ou o edital pelo link (ADR 0828). @var ?array $view @var string $token @var ?array $result @var ?string $error
 */
$this->layout('partials/bare');
$doc = $view['document'] ?? null;
$signer = $view['signer'] ?? null;
?>
<main class="app-login" id="app-main">
    <img class="app-login__logo" src="<?= $this->e(site_logo_url()) ?>" alt="Connect Condomínios" width="180" height="48">
    <h1>Assinatura digital</h1>
    <?php if ($result !== null): ?>
        <p class="app-login__lead">Pronto, <?= $this->e($result['signer']) ?>. Recebemos o documento com a sua assinatura digital.</p>
        <p class="app-login__note"><?= $result['complete'] ? 'Todas as assinaturas foram feitas. A Connect fica com o documento final.' : 'Ainda faltam outras assinaturas. A Connect cuida do resto.' ?> Obrigado!</p>
    <?php elseif ($view === null): ?>
        <p class="app-login__lead">Este link não vale mais. Ele pode ter vencido, já ter sido usado ou o documento foi cancelado. Peça um link novo à Connect.</p>
    <?php elseif ($signer['status'] === 'signed'): ?>
        <p class="app-login__lead">Você já assinou este documento. Obrigado!</p>
    <?php else: ?>
        <p class="app-login__lead"><?= $this->e($signer['name']) ?>, a Connect pede a sua assinatura digital como <strong><?= $this->e(mb_strtolower($signer['role'])) ?></strong> em:</p>
        <p class="app-card"><strong><?= $this->e($doc['title']) ?></strong><br><?= $this->e($doc['condominium_name']) ?></p>
        <?php if ($error !== null): ?><div class="app-flash" role="alert"><div class="error"><?= $this->e($error) ?></div></div><?php endif; ?>
        <ol class="app-steps">
            <li><a href="<?= $this->e(app_url('/assinar/' . $token . '/pdf')) ?>" target="_blank" rel="noopener">Baixe o PDF</a>. Ele já está assinado pela Connect e pelo condomínio.</li>
            <li>Assine o PDF <strong>sem editar</strong>: pelo gov.br, em <a href="https://assinador.iti.br" target="_blank" rel="noopener noreferrer">assinador.iti.br</a> (é de graça, com a conta gov.br nível prata ou ouro), ou com o seu certificado digital (por exemplo, no Adobe Reader).</li>
            <li>Envie aqui o PDF que o assinador devolveu.</li>
        </ol>
        <form method="post" action="<?= $this->e(app_url('/assinar/' . $token)) ?>" class="app-form app-card" enctype="multipart/form-data">
            <?= csrf_input() ?>
            <label class="app-field"><span>PDF assinado</span><input type="file" name="pdf" accept="application/pdf,.pdf" required></label>
            <button type="submit" class="app-button app-button--block">Enviar o PDF assinado</button>
        </form>
        <p class="app-login__note">O sistema confere se o arquivo é o mesmo que você baixou, sem mudança, e se a sua assinatura é válida. O seu certificado e a sua senha nunca passam pela Connect.</p>
    <?php endif; ?>
</main>

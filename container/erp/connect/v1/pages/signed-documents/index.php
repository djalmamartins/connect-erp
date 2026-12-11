<?php
/**
 * Documentos assinados (CN-032, ADR 0828): ata e edital da assembleia, certidão de débitos e declaração de quitação do
 * inquilino (aberta pelo botão no documento da unidade, $signedUnitDocument) em PDF já assinado com o certificado A1 da Connect
 * e do condomínio, os links de quem mais assina (gov.br ou certificado próprio) e o andamento. Só o Administrador global.
 * Ações em POST com CSRF (SignedDocumentScreens).
 * @var array $currentPage @var ?int $signedCondo @var list<array> $signedDocuments @var list<array> $signedAssemblies
 * @var list<array> $signedLinks @var ?string $signedError @var array $signedForm @var ?array $signedUnitDocument
 */
use Source\Controllers\Erp\Connect\SignedDocumentScreens as Screens;
use Source\Services\Erp\SignedDocuments;

$this->layout('default');
$route = erp_url($currentPage['route']);
$stamp = static fn (?string $d): string => $d ? date('d/m/Y H:i', (int)strtotime($d)) : '—';
$statusLabel = ['waiting' => ['Falta assinar', 'warning'], 'complete' => ['Assinado por todos', 'success'], 'cancelled' => ['Cancelado', 'plain']];
$typeLabel = ['icp_brasil' => 'certificado ICP-Brasil', 'gov_br' => 'gov.br', 'other' => 'outro certificado'];
$form = $signedForm;
$unitDoc = $signedUnitDocument ?? null;

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Ata, edital, certidão de débitos e declaração de quitação do inquilino em PDF já assinados com o certificado digital da Connect e do condomínio. Quem mais precisa assinar, como o presidente e o secretário da mesa, recebe um link e assina pelo gov.br ou com o próprio certificado. Só o Administrador global gera.',
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>"><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($signedError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($signedError) ?></div></div>
<?php endif; ?>

<?php if ($signedLinks !== []): ?>
<section class="erp-card" aria-labelledby="signed-links-title" data-signed-links>
    <div class="erp-card__head"><div><h2 id="signed-links-title">Links para assinar</h2>
        <p>Mande cada link só para a pessoa dele. O link aparece só agora; se perder, gere um link novo na lista abaixo. Vale por <?= SignedDocuments::LINK_DAYS ?> dias.</p></div></div>
    <div class="erp-form__grid">
        <?php foreach ($signedLinks as $i => $link): ?>
            <div class="erp-field erp-col-12">
                <label for="signed-link-<?= (int)$i ?>"><?= $this->e($link['role']) ?>: <?= $this->e($link['name']) ?></label>
                <input class="erp-input" id="signed-link-<?= (int)$i ?>" type="text" readonly value="<?= $this->e($link['link']) ?>">
                <small class="erp-field__hint"><a href="<?= $this->e('https://wa.me/?text=' . rawurlencode(Screens::whatsappText($link))) ?>" target="_blank" rel="noopener noreferrer">Mandar pelo WhatsApp</a></small>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="erp-card" id="gerar" tabindex="-1" aria-labelledby="signed-form-title">
    <div class="erp-card__head"><div><h2 id="signed-form-title">Gerar documento assinado</h2>
        <p>O PDF sai no papel timbrado, assinado com o certificado A1 da Connect (o da nota fiscal da Connect) e o do condomínio (o da nota fiscal do condomínio, que representa o síndico). Os dois ficam guardados cifrados e nunca aparecem na tela.</p></div></div>
    <?php if ($unitDoc !== null): ?>
    <form method="post" action="<?= $this->e($route) ?>" class="erp-form"><?= csrf_input() ?>
        <input type="hidden" name="tipo" value="<?= $this->e($form['kind']) ?>"><input type="hidden" name="documento" value="<?= (int)$unitDoc['id'] ?>">
        <dl class="erp-detail-grid">
            <div><dt>Documento</dt><dd><?= $this->e($unitDoc['kind_label'] . ' nº ' . (int)$unitDoc['id']) ?></dd></div>
            <div><dt>Condomínio</dt><dd><?= $this->e((string)$unitDoc['condominium_name']) ?></dd></div>
            <div><dt>Unidade</dt><dd><?= $this->e((string)$unitDoc['unit_label']) ?></dd></div>
            <div><dt>Data de referência</dt><dd><?= $this->e(date('d/m/Y', (int)strtotime((string)$unitDoc['as_of']))) ?></dd></div>
        </dl>
        <?php if ($form['kind'] === 'debt_certificate'): ?><p class="erp-field__hint">A certidão só sai assinada se a unidade continuar sem conta vencida em aberto hoje.</p><?php endif; ?>
        <fieldset class="erp-fieldset">
            <legend>Quem mais assina (pelo link, opcional)</legend>
            <p class="erp-field__hint">O certificado do condomínio já assina pelo síndico. Preencha o nome só se o síndico também for assinar em nome próprio, pelo gov.br ou com o certificado dele. Sem nome, ninguém mais assina.</p>
            <div class="erp-form__grid">
                <?php foreach ($form['people'] as $i => [$role, $name]): ?>
                    <label class="erp-field erp-col-4"><span>Papel <?= $i + 1 ?></span><input class="erp-input" name="papel[]" maxlength="80" value="<?= $this->e($role) ?>"></label>
                    <label class="erp-field erp-col-8"><span>Nome completo, como no certificado</span><input class="erp-input" name="nome[]" maxlength="160" value="<?= $this->e($name) ?>" autocomplete="off"></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Gerar e assinar</button></div>
    </form>
    <?php elseif ($signedAssemblies === []): ?>
        <p class="erp-muted">Nenhuma assembleia <?= $signedCondo === null ? 'no seu escopo' : 'neste condomínio' ?>. A ata sai depois de encerrar a assembleia; o edital, desde o rascunho. A certidão de débitos e a declaração de quitação do inquilino saem pelo botão Assinar digitalmente no documento emitido.</p>
    <?php else: ?>
    <form method="post" action="<?= $this->e($route) ?>" class="erp-form"><?= csrf_input() ?>
        <div class="erp-form__grid">
            <label class="erp-field erp-col-4"><span>Documento</span>
                <select class="erp-select" name="tipo" required>
                    <?php foreach (array_diff_key(SignedDocuments::KINDS, array_flip(SignedDocuments::UNIT_KINDS)) as $value => $label): ?><option value="<?= $this->e($value) ?>"<?= $form['kind'] === $value ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?>
                </select></label>
            <label class="erp-field erp-col-8"><span>Assembleia</span>
                <select class="erp-select" name="assembleia" required>
                    <option value="">Escolha a assembleia</option>
                    <?php foreach ($signedAssemblies as $a): ?>
                        <option value="<?= (int)$a['id'] ?>"<?= $form['assembly_id'] === (int)$a['id'] ? ' selected' : '' ?>><?= $this->e(($signedCondo === null ? $a['condominium_name'] . ' · ' : '') . $a['title'] . ' · ' . date('d/m/Y', (int)strtotime($a['first_call_at'])) . ($a['status'] === 'closed' ? ' · encerrada' : '')) ?></option>
                    <?php endforeach; ?>
                </select></label>
        </div>
        <fieldset class="erp-fieldset">
            <legend>Quem mais assina (pelo link)</legend>
            <p class="erp-field__hint">Na ata, normalmente o presidente e o secretário da mesa, como manda a convenção. Deixe em branco quem não assina. A pessoa assina com o próprio certificado ou pelo gov.br; o certificado pessoal dela nunca passa pelo sistema.</p>
            <div class="erp-form__grid">
                <?php foreach ($form['people'] as $i => [$role, $name]): ?>
                    <label class="erp-field erp-col-4"><span>Papel <?= $i + 1 ?></span><input class="erp-input" name="papel[]" maxlength="80" value="<?= $this->e($role) ?>"></label>
                    <label class="erp-field erp-col-8"><span>Nome completo, como no certificado</span><input class="erp-input" name="nome[]" maxlength="160" value="<?= $this->e($name) ?>" autocomplete="off"></label>
                <?php endforeach; ?>
            </div>
        </fieldset>
        <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Gerar e assinar</button></div>
    </form>
    <?php endif; ?>
</section>

<section class="erp-card" aria-labelledby="signed-list-title">
    <div class="erp-card__head"><div><h2 id="signed-list-title">Documentos</h2>
        <p>Cada assinatura cria uma versão nova do PDF; nenhuma versão é apagada. Confira as assinaturas no leitor de PDF ou em validar.iti.gov.br.</p></div></div>
    <?php if ($signedDocuments === []): ?>
        <p class="erp-muted">Nenhum documento assinado ainda.</p>
    <?php else: ?>
    <div class="erp-table-wrap"><table class="erp-table">
        <thead><tr><th scope="col">Documento</th><th scope="col">Situação</th><th scope="col">Assinaturas</th><th scope="col">Ações</th></tr></thead>
        <tbody>
        <?php foreach ($signedDocuments as $d): [$label, $tone] = $statusLabel[$d['status']] ?? [$d['status'], 'plain']; ?>
            <tr id="documento-<?= (int)$d['id'] ?>">
                <td><strong><?= $this->e($d['title']) ?></strong><br><span class="erp-muted"><?= $this->e($d['kind_label'] . ' · ' . $d['condominium_name'] . ' · ' . $stamp($d['created_at'])) ?></span></td>
                <td><span class="erp-badge erp-badge--<?= $tone ?>"><?= $this->e($label) ?></span><?php if ($d['status'] === 'cancelled' && $d['cancelled_reason']): ?><br><span class="erp-muted"><?= $this->e($d['cancelled_reason']) ?></span><?php endif; ?></td>
                <td>
                    <?php foreach ($d['signers'] as $s): ?>
                        <div><?= $s['status'] === 'signed' ? $icon('check', 'erp-icon--sm') : $icon('clock', 'erp-icon--sm') ?>
                            <?= $this->e($s['role'] . ': ' . $s['name']) ?>
                            <?php if ($s['status'] === 'signed'): ?>
                                <span class="erp-muted">· <?= $this->e($stamp($s['signed_at']) . ($s['certificate_type'] ? ', ' . ($typeLabel[$s['certificate_type']] ?? '') : '')) ?></span>
                                <?php if ($s['name_matches'] === false): ?><span class="erp-badge erp-badge--warning">Confira: assinou <?= $this->e((string)$s['certificate_name']) ?></span><?php endif; ?>
                            <?php elseif ($d['status'] === 'waiting'): ?>
                                <form method="post" action="<?= $this->e($route . '/pessoa/' . (int)$s['id'] . '/link') ?>" class="erp-inline-form"><?= csrf_input() ?>
                                    <input type="hidden" name="papel" value="<?= $this->e($s['role']) ?>"><input type="hidden" name="nome" value="<?= $this->e($s['name']) ?>">
                                    <input type="hidden" name="titulo" value="<?= $this->e($d['title']) ?>"><input type="hidden" name="condominio" value="<?= $this->e($d['condominium_name']) ?>">
                                    <button type="submit" class="erp-btn erp-btn--sm">Link novo</button></form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </td>
                <td>
                    <a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '/' . (int)$d['id'] . '/pdf') ?>" target="_blank" rel="noopener"><?= $icon('printer', 'erp-icon--sm') ?>Ver o PDF assinado</a>
                    <?php if ($d['status'] !== 'cancelled'): ?>
                        <details class="erp-assembly-cancel"><summary class="erp-btn erp-btn--sm erp-btn--danger">Cancelar</summary>
                            <form method="post" action="<?= $this->e($route . '/' . (int)$d['id'] . '/cancelar') ?>" class="erp-form"><?= csrf_input() ?>
                                <label class="erp-field"><span>Motivo</span><input class="erp-input" name="motivo" minlength="3" maxlength="255" required></label>
                                <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--danger">Confirmar o cancelamento</button></div>
                            </form></details>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

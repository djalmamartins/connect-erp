<?php
/**
 * Acesso de imobiliárias e moradores com dados reais (ADR 0147, sobre o ADR 0090): AP-148 Usuários de
 * imobiliárias, AP-152 Criação de usuários para moradores (convites) e AP-153 Permissões de Moradores (portal).
 * Toda mudança vai pela API de AccessAdmin (erp.js, data-erp-access), com CSRF no cabeçalho; a API confere de
 * novo permissão e escopo. Contatos chegam mascarados.
 * @var array $currentPage @var string $accessKind @var ?int $accessContext @var ?string $accessError @var bool $accessNeedsCondo @var bool $canManageAccess
 * @var list<array> $agencies @var array<int, string> $scopeCondominiums @var list<array> $eligibleUsers
 * @var list<array> $invitations @var list<array> $invitableResidents @var list<array> $portalMatrix
 * @var bool $canCreateResident @var list<array{id:int,condominium_id:int,label:string}> $residentUnits (ADR 0769)
 */
use Source\Controllers\Erp\Connect\AccessScreens as Screens;
use Source\Controllers\Erp\Connect\ReportScreens as RS;
use Source\Services\Erp\ResidentInvitations;

$this->layout('default');
$kind = $accessKind;
$condo = \Source\Support\Erp\CondominiumContext::current();
$condoName = (string)($condo['name'] ?? 'o condomínio');
$api = static fn (string $path): string => url('/api/v1' . $path);
$leads = [
    'partners' => 'Imobiliárias parceiras e os usuários delas. O parceiro só consulta unidades e moradores dos condomínios concedidos, com contatos mascarados; nada de financeiro.',
    'invitations' => 'Convite por e-mail para o morador criar a própria conta. O convite vale ' . ResidentInvitations::VALID_DAYS . ' dias e é de uso único.',
    'portal' => 'O que o portal do morador mostra neste condomínio. Tudo começa ligado.',
];
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ($currentPage['section'] ? ' · ' . $currentPage['section'] : ''),
    'pageTitle' => $currentPage['name'],
    'pageLead' => $leads[$kind],
    'pageActions' => '',
]);
?>
<?php if ($accessNeedsCondo): ?>
    <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('building') ?></span><strong>Escolha um condomínio</strong><p><?= $kind === 'portal' ? 'O portal do morador é configurado por condomínio.' : 'Os convites são de um condomínio.' ?> Escolha o condomínio na barra superior.</p></div>
<?php else: ?>
<div class="erp-stack" data-erp-access data-condominium="<?= (int)($accessContext ?? 0) ?>">
    <?= csrf_input() ?>
    <?php if ($accessError !== null): ?>
        <div class="erp-alert erp-alert--warning" role="alert"><?= $icon('alert') ?><div><strong><?= $this->e($accessError) ?></strong></div></div>
    <?php endif; ?>

    <?php if ($kind === 'partners'): ?>
        <?php if ($canManageAccess): ?>
            <form class="erp-card erp-form" data-access-form data-api="<?= $this->e($api('/partner-agencies')) ?>" data-done="Imobiliária cadastrada." aria-labelledby="ac-agency-title" novalidate>
                <div class="erp-card__head"><div><h2 id="ac-agency-title">Nova imobiliária</h2><p>Depois de cadastrar, vincule os usuários dela. A conta de cada usuário é criada em Studio › Usuários.</p></div></div>
                <div class="erp-form__grid">
                    <div class="erp-field erp-col-6"><label for="ac-name">Nome</label><input class="erp-input" id="ac-name" name="name" minlength="3" maxlength="160" required></div>
                    <div class="erp-field erp-col-6"><label for="ac-document">CNPJ</label><input class="erp-input" id="ac-document" name="document" inputmode="numeric" maxlength="18" required data-mask="cnpj"></div>
                    <div class="erp-field erp-col-6"><label for="ac-email">E-mail</label><input class="erp-input" type="email" id="ac-email" name="email" maxlength="254"></div>
                    <div class="erp-field erp-col-6"><label for="ac-phone">Telefone</label><input class="erp-input" type="tel" id="ac-phone" name="phone" maxlength="20" data-mask="phone"></div>
                </div>
                <div data-form-error aria-live="assertive"></div>
                <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('plus', 'erp-icon--sm') ?>Cadastrar imobiliária</button></div>
            </form>
        <?php endif; ?>

        <?php if ($agencies === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('users') ?></span><strong>Nenhuma imobiliária ainda</strong><p>Cadastre a imobiliária parceira para dar acesso de consulta aos condomínios.</p></div>
        <?php endif; ?>
        <?php foreach ($agencies as $ag): $active = $ag['status'] === 'active'; ?>
            <section class="erp-card" aria-labelledby="ac-ag-<?= (int)$ag['id'] ?>">
                <div class="erp-card__head"><div><h2 id="ac-ag-<?= (int)$ag['id'] ?>"><?= $this->e($ag['name']) ?></h2><p>CNPJ <?= $this->e((string)$ag['document']) ?><?= $ag['email'] !== '' ? ' · ' . $this->e((string)$ag['email']) : '' ?><?= $ag['phone'] !== '' ? ' · ' . $this->e((string)$ag['phone']) : '' ?></p></div>
                    <span class="erp-badge erp-badge--<?= $active ? 'success' : 'plain' ?>"><?= $active ? 'Ativa' : 'Inativa' ?></span></div>
                <?php if ($ag['users'] === []): ?>
                    <p class="erp-muted">Nenhum usuário vinculado.</p>
                <?php else: ?>
                    <div class="erp-table-wrap" role="region" aria-labelledby="ac-ag-<?= (int)$ag['id'] ?>" tabindex="0"><table class="erp-table">
                        <thead><tr><th scope="col">Usuário</th><th scope="col">E-mail</th><th scope="col">Condomínios</th><?php if ($canManageAccess): ?><th scope="col" class="is-num">Ações</th><?php endif; ?></tr></thead>
                        <tbody><?php foreach ($ag['users'] as $u): $available = array_diff_key($scopeCondominiums, array_flip($u['condominium_ids'])); ?><tr>
                            <td><?= $this->e($u['name']) ?></td>
                            <td><?= $this->e((string)$u['email']) ?></td>
                            <td><?php if ($u['condominium_ids'] === []): ?><span class="erp-muted">Nenhum</span><?php else: ?><div class="erp-chips"><?php foreach ($u['condominium_ids'] as $cid): if (!isset($scopeCondominiums[$cid])) continue; ?>
                                <span class="erp-chip"><?= $this->e($scopeCondominiums[$cid]) ?><?php if ($canManageAccess): ?> <button type="button" data-access-post data-api="<?= $this->e($api('/partner-users/' . (int)$u['user_id'] . '/condominiums/revoke')) ?>" data-body="<?= $this->e(json_encode(['condominium_id' => $cid])) ?>"
                                    data-confirm="Revogar o acesso de <?= $this->e($u['name']) ?> a <?= $this->e($scopeCondominiums[$cid]) ?>?" data-confirm-undo="sim" data-confirm-undo-text="Dá para dar o acesso de novo nesta tela." data-confirm-tone="danger" data-done="Acesso revogado." aria-label="Revogar <?= $this->e($scopeCondominiums[$cid]) ?>">×</button><?php endif; ?></span>
                            <?php endforeach; ?></div><?php endif; ?></td>
                            <?php if ($canManageAccess): ?><td class="is-num">
                                <?php if ($active && $available !== []): ?>
                                    <form class="erp-inline-form" data-access-form data-api="<?= $this->e($api('/partner-users/' . (int)$u['user_id'] . '/condominiums')) ?>" data-int="condominium_id" data-done="Condomínio concedido." novalidate>
                                        <label class="erp-sr-only" for="ac-grant-<?= (int)$u['user_id'] ?>">Condomínio para <?= $this->e($u['name']) ?></label>
                                        <select class="erp-select erp-select--sm" id="ac-grant-<?= (int)$u['user_id'] ?>" name="condominium_id" required><option value="">Conceder condomínio</option><?php foreach ($available as $cid => $cname): ?><option value="<?= (int)$cid ?>"><?= $this->e($cname) ?></option><?php endforeach; ?></select>
                                        <button type="submit" class="erp-btn erp-btn--sm">Conceder</button>
                                    </form>
                                <?php endif; ?>
                                <button type="button" class="erp-btn erp-btn--sm erp-btn--ghost" data-access-post data-api="<?= $this->e($api('/partner-users/' . (int)$u['user_id'] . '/unlink')) ?>" data-body="{}"
                                    data-confirm="Desvincular <?= $this->e($u['name']) ?>? A conta perde o papel de parceiro e todo o acesso a condomínios." data-confirm-undo="sim" data-confirm-undo-text="Para voltar, vincule a conta de novo e libere os condomínios." data-confirm-tone="danger" data-done="Usuário desvinculado.">Desvincular</button>
                            </td><?php endif; ?>
                        </tr><?php endforeach; ?></tbody>
                    </table></div>
                <?php endif; ?>
                <?php if ($canManageAccess && $active): ?>
                    <div class="erp-form__actions erp-access-agency-actions">
                        <?php if ($eligibleUsers !== []): ?>
                            <form class="erp-inline-form" data-access-form data-api="<?= $this->e($api('/partner-agencies/' . (int)$ag['id'] . '/users')) ?>" data-int="user_id" data-done="Usuário vinculado." novalidate>
                                <label class="erp-sr-only" for="ac-link-<?= (int)$ag['id'] ?>">Usuário para vincular a <?= $this->e($ag['name']) ?></label>
                                <select class="erp-select erp-select--sm" id="ac-link-<?= (int)$ag['id'] ?>" name="user_id" required><option value="">Vincular usuário</option><?php foreach ($eligibleUsers as $eu): ?><option value="<?= (int)$eu['id'] ?>"><?= $this->e($eu['label']) ?></option><?php endforeach; ?></select>
                                <button type="submit" class="erp-btn erp-btn--sm">Vincular</button>
                                <div data-form-error aria-live="assertive"></div>
                            </form>
                        <?php else: ?>
                            <span class="erp-muted">Nenhum usuário comum livre para vincular. Crie a conta em Studio › Usuários, sem papel.</span>
                        <?php endif; ?>
                        <button type="button" class="erp-btn erp-btn--sm erp-btn--danger" data-access-post data-api="<?= $this->e($api('/partner-agencies/' . (int)$ag['id'] . '/deactivate')) ?>" data-body="{}"
                            data-confirm="Desativar <?= $this->e($ag['name']) ?>? Todos os usuários dela perdem o acesso." data-confirm-tone="danger" data-done="Imobiliária desativada.">Desativar imobiliária</button>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($kind === 'invitations' && $accessError === null): $pendingIds = array_column(array_filter($invitations, static fn (array $i): bool => $i['status'] === 'pending'), 'resident_id'); ?>
        <?php if ($canManageAccess): ?>
            <form class="erp-card erp-form" data-access-form data-api="<?= $this->e($api('/resident-invitations')) ?>" data-condo-field data-done="Convites enviados para a fila." aria-labelledby="ac-invite-title" novalidate>
                <div class="erp-card__head"><div><h2 id="ac-invite-title">Convidar moradores</h2><p><?= $this->e($condoName) ?> · só morador ativo com e-mail e CPF/CNPJ válido no cadastro. Um convite novo substitui o pendente. Até <?= ResidentInvitations::MAX_PER_DAY ?> convites por dia.</p></div>
                    <?php if ($canCreateResident): ?><button type="button" class="erp-btn erp-btn--primary erp-btn--sm" data-erp-modal-open="ac-new-resident"><?= $icon('plus', 'erp-icon--sm') ?>Novo morador</button><?php endif; ?></div>
                <?php if ($invitableResidents === []): ?>
                    <p class="erp-field__hint">O condomínio não tem morador ativo.<?= $canCreateResident ? ' Cadastre pelo botão Novo morador.' : ' Cadastre em Cadastros › Proprietários e inquilinos.' ?></p>
                <?php else: $withEmail = count(array_filter($invitableResidents, static fn (array $r): bool => $r['has_email'])); ?>
                    <div class="erp-access-bulk">
                        <strong>Moradores <span class="erp-muted" data-access-count>(0 marcados)</span></strong>
                        <div class="erp-access-bulk__actions">
                            <button type="button" class="erp-btn erp-btn--sm" data-access-check="all"><?= $icon('check', 'erp-icon--sm') ?>Marcar todos (<?= $withEmail ?>)</button>
                            <button type="button" class="erp-btn erp-btn--sm erp-btn--ghost" data-access-check="none">Desmarcar todos</button>
                        </div>
                    </div>
                    <div class="erp-table-wrap erp-access-invite-list" role="region" aria-label="Moradores para convidar" tabindex="0"><table class="erp-table">
                        <thead><tr><th scope="col" class="is-check"><input type="checkbox" data-access-check="toggle" aria-label="Marcar todos os moradores com e-mail"></th><th scope="col">Unidade</th><th scope="col">Morador</th><th scope="col">Vínculo</th><th scope="col">E-mail</th><th scope="col">Situação</th></tr></thead>
                        <tbody><?php foreach ($invitableResidents as $r): $rid = (int)$r['id']; $pending = in_array($r['id'], $pendingIds, true); ?><tr<?= $r['has_email'] ? '' : ' class="erp-muted"' ?>>
                            <td class="is-check"><input type="checkbox" id="ac-res-<?= $rid ?>" name="resident_ids[]" value="<?= $rid ?>"<?= $r['has_email'] ? '' : ' disabled' ?>></td>
                            <td class="erp-nowrap"><label for="ac-res-<?= $rid ?>"><?= $this->e($r['unit_label']) ?></label></td>
                            <td><label for="ac-res-<?= $rid ?>"><?= $this->e($r['name']) ?></label></td>
                            <td><?= $this->e(Screens::RELATIONSHIPS[$r['relationship']] ?? $r['relationship']) ?></td>
                            <td><?= $r['has_email'] ? $this->e($r['email']) : 'sem e-mail' ?></td>
                            <td><?php if (!$r['has_email']): ?><span class="erp-badge erp-badge--plain">Sem e-mail</span><?php elseif ($pending): ?><span class="erp-badge erp-badge--warning">Convite pendente</span><?php else: ?><span class="erp-muted">—</span><?php endif; ?></td>
                        </tr><?php endforeach; ?></tbody>
                    </table></div>
                    <p class="erp-field__hint">Quem está sem e-mail fica de fora: complete o cadastro para convidar. O convite sai pela fila de avisos. Fora de produção, os e-mails vão só para o log ou para a caixa de teste.</p>
                    <div data-form-error aria-live="assertive"></div>
                    <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('megaphone', 'erp-icon--sm') ?>Enviar convites</button></div>
                <?php endif; ?>
            </form>
            <?php if ($canCreateResident): ?>
                <dialog class="erp-modal erp-modal--wide" id="ac-new-resident" aria-labelledby="ac-new-resident-title">
                    <form data-access-form data-api="<?= $this->e($api('/residents')) ?>" data-condo-field data-int="unit_id" data-remember-new data-done="Morador cadastrado e já marcado para o convite." novalidate>
                        <div class="erp-modal__head"><h2 id="ac-new-resident-title">Novo morador</h2><button type="button" class="erp-btn erp-btn--ghost erp-btn--sm" data-erp-modal-close aria-label="Fechar"><?= $icon('close', 'erp-icon--sm') ?></button></div>
                        <div class="erp-modal__body">
                            <p><?= $this->e($condoName) ?> · o cadastro é o mesmo de Cadastros › Proprietários e inquilinos. Com e-mail e CPF/CNPJ, a pessoa já volta marcada na lista para receber o convite.</p>
                            <div class="erp-form__grid">
                                <?php if ($residentUnits !== []): ?>
                                    <div class="erp-field erp-col-6"><label for="ac-nr-unit">Unidade</label><select class="erp-select" id="ac-nr-unit" name="unit_id" required><option value="">Selecione</option><?php foreach ($residentUnits as $u): ?><option value="<?= (int)$u['id'] ?>"><?= $this->e($u['label']) ?></option><?php endforeach; ?></select></div>
                                <?php else: ?>
                                    <div class="erp-field erp-col-6"><label for="ac-nr-unit-label">Unidade</label><input class="erp-input" id="ac-nr-unit-label" name="unit_label" maxlength="40" required><span class="erp-field__hint">Nenhuma unidade cadastrada ainda: digite a unidade.</span></div>
                                <?php endif; ?>
                                <div class="erp-field erp-col-6"><label for="ac-nr-rel">Vínculo</label><select class="erp-select" id="ac-nr-rel" name="relationship" required><?php foreach (Screens::RELATIONSHIPS as $key => $label): ?><option value="<?= $this->e($key) ?>"><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
                                <div class="erp-field erp-col-12"><label for="ac-nr-name">Nome completo ou razão social</label><input class="erp-input" id="ac-nr-name" name="name" minlength="2" maxlength="160" required autocomplete="off"></div>
                                <div class="erp-field erp-col-6"><label for="ac-nr-doc">CPF/CNPJ</label><input class="erp-input" id="ac-nr-doc" name="document" inputmode="numeric" maxlength="18" data-mask="document" required></div>
                                <div class="erp-field erp-col-6"><label for="ac-nr-phone">Telefone</label><input class="erp-input" type="tel" id="ac-nr-phone" name="phone" maxlength="20" data-mask="phone"></div>
                                <div class="erp-field erp-col-12"><label for="ac-nr-email">E-mail</label><input class="erp-input" type="email" id="ac-nr-email" name="email" maxlength="254" required><span class="erp-field__hint">O convite vai para este e-mail.</span></div>
                            </div>
                            <div data-form-error aria-live="assertive"></div>
                        </div>
                        <div class="erp-modal__foot"><button type="button" class="erp-btn" data-erp-modal-close>Cancelar</button><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('plus', 'erp-icon--sm') ?>Cadastrar morador</button></div>
                    </form>
                </dialog>
            <?php endif; ?>
        <?php endif; ?>
        <section class="erp-card" aria-labelledby="ac-inv-title">
            <div class="erp-card__head"><div><h2 id="ac-inv-title">Convites</h2><p><?= $this->e($condoName) ?> · <?= count($invitations) ?> convite(s).</p></div></div>
            <?php if ($invitations === []): ?>
                <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('users') ?></span><strong>Nenhum convite ainda</strong><p>Os convites enviados aparecem aqui com a situação.</p></div>
            <?php else: ?>
                <div class="erp-table-wrap" role="region" aria-labelledby="ac-inv-title" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Morador</th><th scope="col">E-mail</th><th scope="col">Enviado em</th><th scope="col">Vale até</th><th scope="col">Situação</th><?php if ($canManageAccess): ?><th scope="col" class="is-num">Ações</th><?php endif; ?></tr></thead>
                    <tbody><?php foreach ($invitations as $i): [$label, $tone] = Screens::INVITATION_STATUS[$i['status']] ?? [$i['status'], 'plain']; ?><tr>
                        <td><?= $this->e($i['name']) ?></td><td><?= $this->e((string)$i['email']) ?></td>
                        <td class="erp-nowrap"><?= $this->e(RS::brDate($i['created_at'], true)) ?></td><td class="erp-nowrap"><?= $this->e(RS::brDate($i['expires_at'], true)) ?></td>
                        <td><span class="erp-badge erp-badge--<?= $tone ?>"><?= $label ?></span><?= $i['accepted_at'] ? '<br><span class="erp-muted">em ' . $this->e(RS::brDate((string)$i['accepted_at'], true)) . '</span>' : '' ?></td>
                        <?php if ($canManageAccess): ?><td class="is-num"><?php if ($i['status'] === 'pending'): ?><button type="button" class="erp-btn erp-btn--sm" data-access-post data-api="<?= $this->e($api('/resident-invitations/' . (int)$i['id'] . '/revoke')) ?>" data-body="{}"
                            data-confirm="Revogar o convite de <?= $this->e($i['name']) ?>?" data-confirm-undo="sim" data-confirm-undo-text="O link enviado deixa de funcionar; dá para mandar um convite novo." data-confirm-tone="danger" data-done="Convite revogado." aria-label="Revogar o convite de <?= $this->e($i['name']) ?>">Revogar</button><?php else: ?><span class="erp-muted">—</span><?php endif; ?></td><?php endif; ?>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($kind === 'portal' && $accessError === null): ?>
        <section class="erp-card" aria-labelledby="ac-portal-title" data-portal-api="<?= $this->e($api('/resident-portal-permissions')) ?>">
            <div class="erp-card__head"><div><h2 id="ac-portal-title">Portal do morador</h2><p><?= $this->e($condoName) ?> · cada função muda na hora e fica na auditoria.</p></div>
                <?php if ($canManageAccess): ?><div class="erp-access-bulk__actions">
                    <button type="button" class="erp-btn erp-btn--sm" data-portal-all="1"><?= $icon('check', 'erp-icon--sm') ?>Ligar todas</button>
                    <button type="button" class="erp-btn erp-btn--sm erp-btn--ghost" data-portal-all="0" data-confirm="Desligar todas as funções do portal neste condomínio? Os moradores deixam de ver boletos, reservas, comunicados e o resto no app." data-confirm-undo="sim" data-confirm-undo-text="Dá para ligar de novo nesta tela, uma a uma ou com Ligar todas." data-confirm-tone="danger">Desligar todas</button>
                </div><?php endif; ?></div>
            <div class="erp-table-wrap" role="region" aria-labelledby="ac-portal-title" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Função</th><th scope="col">No portal</th><th scope="col">Alterado em</th></tr></thead>
                <tbody><?php foreach ($portalMatrix as $f): ?><tr>
                    <td><?= $this->e($f['label']) ?></td>
                    <td><label class="erp-check"><input type="checkbox" data-portal-feature="<?= $this->e($f['feature']) ?>"<?= $f['enabled'] ? ' checked' : '' ?><?= $canManageAccess ? '' : ' disabled' ?>> <span data-portal-state><?= $f['enabled'] ? 'Ligado' : 'Desligado' ?></span><span class="erp-sr-only"> — <?= $this->e($f['label']) ?></span></label></td>
                    <td class="erp-nowrap"><?= $f['updated_at'] ? $this->e(RS::brDate((string)$f['updated_at'], true)) : '<span class="erp-muted">—</span>' ?></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
            <p class="erp-field__hint">Toda função começa ligada; desligue só o que o condomínio não quer mostrar aos moradores.</p>
        </section>
    <?php endif; ?>
</div>
<?php endif; ?>

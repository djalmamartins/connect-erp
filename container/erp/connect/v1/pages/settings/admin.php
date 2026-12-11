<?php
/**
 * Administração, relatórios enviados, usuários e permissões do ERP com dados reais (ADR 0150, sobre o ADR 0168):
 * AP-091 Administração, AP-100 Relatórios Enviados, AP-149 Usuários do Sistema e AP-150 Permissões de Usuários.
 * Toda mudança vai pela API de ErpAdmin (erp.js, data-erp-access), com CSRF no cabeçalho; a API confere de novo
 * permissão, nível do papel e escopo. E-mail e IP chegam mascarados. Desde a ADR 0691 a conta da equipe, o papel, o link de senha, o 2FA e os
 * acessos ao SAC, ao Talk e às partes do Studio também saem daqui.
 * @var array $currentPage @var string $adminKind @var ?string $adminError @var bool $canManageAdmin
 * @var array $overview @var ?array $sent @var array<int, string> $scopeCondominiums @var array $erpUsers
 * @var array $matrix @var ?int $selectedUser @var ?array $userPermissions
 */
use Source\Controllers\Erp\Connect\AdminScreens as Screens;
use Source\Controllers\Erp\Connect\ReportScreens as RS;

$this->layout('default');
$kind = $adminKind;
$condo = \Source\Support\Erp\CondominiumContext::current();
$api = static fn (string $path): string => url('/api/v1' . $path);
$route = erp_url($currentPage['route']);
$leads = [
    'admin' => 'Os dados da administradora e um resumo dos condomínios do seu escopo.',
    'sent' => 'Os relatórios exportados em CSV no período, lidos da auditoria. É o mesmo registro que conta o limite de exportações por hora.',
    'users' => 'As contas da equipe: crie a conta, escolha o papel e os condomínios e libere, pessoa a pessoa, o SAC, o Talk e cada parte do Studio. Ninguém precisa entrar no Studio para isso.',
    'permissions' => 'O que cada papel pode fazer no ERP e as exceções de cada usuário. Tudo começa fechado: sem papel ou sem permissão, a pessoa não entra.',
];
ob_start(); ?>
    <?php if (in_array($kind, ['admin', 'sent'], true)): ?><button type="button" class="erp-btn" data-erp-print><?= $icon('printer', 'erp-icon--sm') ?>Imprimir</button><?php endif; ?>
<?php $actions = (string)ob_get_clean();
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ($currentPage['section'] ? ' · ' . $currentPage['section'] : ''),
    'pageTitle' => $currentPage['name'],
    'pageLead' => $leads[$kind],
    'pageActions' => $actions,
]);
?>
<div class="erp-stack" data-erp-access data-condominium="<?= (int)($condo['id'] ?? 0) ?>">
    <?= csrf_input() ?>
    <?php if ($adminError !== null): ?>
        <div class="erp-alert erp-alert--warning" role="alert"><?= $icon('alert') ?><div><strong><?= $this->e($adminError) ?></strong></div></div>
    <?php endif; ?>

    <?php if ($kind === 'admin'): $a = $overview['administrator']; $s = $overview['summary']; ?>
        <section class="erp-card" aria-labelledby="ad-admin-title">
            <div class="erp-card__head"><div><h2 id="ad-admin-title">Administradora</h2><p>Os dados vêm de <a href="<?= $this->e(erp_url('/configuracoes/administrativo')) ?>">Configurações › Administrativo</a>.</p></div></div>
            <dl class="erp-detail-grid">
                <div><dt>Nome exibido</dt><dd><?= $this->e($a['display_name'] !== '' ? $a['display_name'] : '—') ?></dd></div>
                <div><dt>E-mail de atendimento</dt><dd><?= $this->e($a['support_email'] !== '' ? $a['support_email'] : '—') ?></dd></div>
                <div><dt>Telefone de atendimento</dt><dd><?= $this->e($a['support_phone'] !== '' ? $a['support_phone'] : '—') ?></dd></div>
            </dl>
        </section>
        <section class="erp-grid erp-grid--kpi" aria-label="Resumo do escopo">
            <?php foreach ([['Condomínios', $s['condominiums'], 'building'], ['Unidades ativas', $s['units'], 'building'], ['Moradores ativos', $s['residents'], 'users'], ['Usuários com acesso', $s['users'], 'user'],
                ['Contas bancárias ativas', $s['bank_accounts'], 'wallet'], ['Fechados em ' . $overview['previous_month'], $s['closed_previous_month'], 'lock'], ['Em aberto em ' . $overview['previous_month'], $s['open_previous_month'], 'calendar']] as $i => [$label, $value, $kpiIcon]):
                $this->insert('components/cards/kpi', ['kpi' => ['label' => $label, 'value' => number_format((int)$value, 0, ',', '.'), 'meta' => $overview['global_access'] ? 'Todos os condomínios' : 'Condomínios do seu escopo',
                    'icon' => $kpiIcon, 'tone' => str_starts_with($label, 'Em aberto') && (int)$value > 0 ? 'warning' : '', 'trend' => null], 'delay' => $i * 40]);
            endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($kind === 'sent' && $sent !== null): $t = $sent['totals']; ?>
        <form class="erp-filters" method="get" action="<?= $this->e($route) ?>" aria-label="Filtros do relatório">
            <div class="erp-field erp-field--compact"><label for="ad-de">De</label><input class="erp-input" type="date" id="ad-de" name="de" value="<?= $this->e($sent['from']) ?>" required></div>
            <div class="erp-field erp-field--compact"><label for="ad-ate">Até</label><input class="erp-input" type="date" id="ad-ate" name="ate" value="<?= $this->e($sent['to']) ?>" required></div>
            <div class="erp-field erp-field--compact"><label for="ad-relatorio">Relatório</label><select class="erp-select" id="ad-relatorio" name="relatorio"><option value="">Todos</option>
                <?php foreach (array_keys($t['by_report']) as $rep): if ($rep === '') continue; ?><option value="<?= $this->e($rep) ?>"<?= $sent['report'] === $rep ? ' selected' : '' ?>><?= $this->e($rep) ?></option><?php endforeach; ?>
                <?php if ($sent['report'] !== null && !isset($t['by_report'][$sent['report']])): ?><option value="<?= $this->e($sent['report']) ?>" selected><?= $this->e($sent['report']) ?></option><?php endif; ?>
            </select></div>
            <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Gerar</button></div>
        </form>
        <div class="erp-alert" role="note"><?= $icon('lock') ?><div>Nome e IP aparecem mascarados. Quem não acessa todos os condomínios vê só as exportações dos condomínios do seu escopo e as próprias.</div></div>
        <?php if ($sent['truncated']): ?>
            <div class="erp-alert erp-alert--warning" role="alert"><?= $icon('alert') ?><div><strong>Lista cortada</strong>O período tem mais exportações do que a tela mostra. Diminua o período.</div></div>
        <?php endif; ?>
        <section class="erp-card" aria-labelledby="ad-sent-title">
            <div class="erp-card__head"><div><h2 id="ad-sent-title">Exportações</h2><p>De <?= $this->e(RS::brDate($sent['from'])) ?> a <?= $this->e(RS::brDate($sent['to'])) ?> · <?= (int)$t['exports'] ?> exportação(ões) · <?= $this->e(Screens::size((int)$t['bytes'])) ?></p></div></div>
            <?php if ($sent['rows'] === []): ?>
                <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('file') ?></span><strong>Nada neste período</strong><p>Nenhum relatório foi exportado nos filtros escolhidos.</p></div>
            <?php else: ?>
                <div class="erp-table-wrap" role="region" aria-labelledby="ad-sent-title" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Data</th><th scope="col">Usuário</th><th scope="col">Relatório</th><th scope="col">Condomínio</th><th scope="col" class="is-num">Tamanho</th><th scope="col">IP</th></tr></thead>
                    <tbody><?php foreach ($sent['rows'] as $r): ?><tr>
                        <td class="erp-nowrap"><?= $this->e(RS::brDate($r['created_at'], true)) ?></td>
                        <td><?= $this->e($r['user_name']) ?></td>
                        <td><?= $this->e($r['report'] !== '' ? $r['report'] : $r['entity']) ?></td>
                        <td><?= $r['condominium_id'] !== null ? $this->e($scopeCondominiums[$r['condominium_id']] ?? ('Condomínio nº ' . $r['condominium_id'])) : '<span class="erp-muted">—</span>' ?></td>
                        <td class="is-num erp-nowrap"><?= $this->e(Screens::size($r['bytes'])) ?></td>
                        <td class="erp-nowrap"><?= $this->e((string)$r['ip']) ?></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($kind === 'users'): $rows = $erpUsers['rows']; $staff = $staff ?? null; $staffRoles = $staffRoles ?? []; ?>
        <?php if ($canManageAdmin && $staffRoles !== []): ?>
            <details class="erp-card"<?= $rows === [] ? ' open' : '' ?>>
                <summary class="erp-card__head"><div><h2 id="ad-new-title">Nova conta da equipe</h2><p>Cria a conta, o papel e os condomínios. A pessoa recebe um e-mail para criar a própria senha (o link vale 72 horas). Com o celular marcado como WhatsApp, dá para mandar o link também pelo WhatsApp na ficha.</p></div></summary>
                <form class="erp-form" data-access-form data-api="<?= $this->e($api('/erp-users')) ?>" data-done="Conta criada e e-mail de senha enviado. Se não chegar, abra a ficha e use Enviar boas-vindas." aria-labelledby="ad-new-title" novalidate>
                    <div class="erp-form__grid">
                        <div class="erp-field erp-col-6"><label for="ad-new-first">Nome</label><input class="erp-input" id="ad-new-first" name="first_name" maxlength="100" required autocomplete="off"></div>
                        <div class="erp-field erp-col-6"><label for="ad-new-last">Sobrenome</label><input class="erp-input" id="ad-new-last" name="last_name" maxlength="100" required autocomplete="off"></div>
                        <div class="erp-field erp-col-6"><label for="ad-new-email">E-mail (é o login)</label><input class="erp-input" type="email" id="ad-new-email" name="email" maxlength="254" required autocomplete="off"></div>
                        <div class="erp-field erp-col-3"><label for="ad-new-cpf">CPF</label><input class="erp-input" id="ad-new-cpf" name="document" inputmode="numeric" maxlength="14" required autocomplete="off"></div>
                        <div class="erp-field erp-col-3"><label for="ad-new-phone">Celular <span class="erp-muted">(opcional)</span></label><input class="erp-input" type="tel" id="ad-new-phone" name="phone_cell" maxlength="16" autocomplete="off">
                            <label class="erp-check"><input type="checkbox" name="phone_cell_whatsapp" value="1"> É WhatsApp</label></div>
                        <div class="erp-field erp-col-6"><label for="ad-new-role">Papel</label><select class="erp-select" id="ad-new-role" name="role" required><option value="">Escolha</option>
                            <?php foreach ($staffRoles as $r): ?><option value="<?= $this->e($r['slug']) ?>"><?= $this->e($r['name'] . ($r['description'] !== '' ? ' — ' . $r['description'] : '')) ?></option><?php endforeach; ?>
                        </select><p class="erp-field__hint">Todos os papéis da equipe entram no ERP, no SAC e no Talk. O Studio é liberado por pessoa, depois de criar a conta.</p></div>
                    </div>
                    <?php if ($scopeCondominiums !== []): ?>
                    <fieldset class="erp-field erp-charge-units"><legend>Condomínios <span class="erp-muted" data-access-count>(0 marcados)</span></legend>
                        <div class="erp-charge-units__grid erp-charge-units__grid--people"><?php foreach ($scopeCondominiums as $cid => $cname): ?><label class="erp-check"><input type="checkbox" name="condominium_ids[]" value="<?= (int)$cid ?>"<?= (int)($condo['id'] ?? 0) === (int)$cid ? ' checked' : '' ?>> <?= $this->e($cname) ?></label><?php endforeach; ?></div>
                    </fieldset>
                    <?php endif; ?>
                    <div data-form-error aria-live="assertive"></div>
                    <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('plus', 'erp-icon--sm') ?>Criar conta</button></div>
                </form>
            </details>
        <?php endif; ?>

        <?php if ($staff !== null): $sid = (int)$staff['id']; $editStaff = $canManageAdmin && $staff['manageable']; $seeStaff = $editStaff || !empty($staff['show_personal']); $editAccess = $editStaff && ($canManageAccess ?? false);
            $staffName = trim($staff['first_name'] . ' ' . $staff['last_name']); ?>
            <section class="erp-card erp-staff-card" id="ficha" aria-labelledby="ad-staff-title">
                <?php // ADR 0730: cabeçalho da pessoa com a câmera no avatar (trocar/remover a foto) e a ficha em abas, como no Studio.
                $roleLabel = null; foreach ($staffRoles as $r) { if ($r['slug'] === $staff['role']) { $roleLabel = $r['name']; } } $roleLabel ??= ($staff['role_name'] ?? '') !== '' ? $staff['role_name'] : null;
                $addr = $staff['address'] ?? null; ?>
                <div class="erp-person-head">
                    <?php if ($editStaff): ?>
                        <?= \Source\Support\PhotoEditor::html(['name' => $staffName, 'photo' => $staff['photo'] ?? null, 'class' => 'erp-avatar erp-avatar--head', 'tone' => 'erp',
                            'csrf' => csrf_input(), 'api' => $api('/erp-users/' . $sid . '/photo'), 'remove_api' => $api('/erp-users/' . $sid . '/photo/remove')]) ?>
                    <?php else: ?>
                        <?= \Source\Support\Avatar::html($staffName, $staff['photo'] ?? null, 'erp-avatar erp-avatar--head') ?>
                    <?php endif; ?>
                    <div class="erp-person-head__text">
                        <h2 id="ad-staff-title"><?= $this->e($staffName) ?><?php if ($roleLabel !== null): ?> <span class="erp-badge erp-badge--success"><?= $this->e($roleLabel) ?></span><?php endif; ?><?= $staff['blocked'] ? ' <span class="erp-badge erp-badge--danger">Conta bloqueada</span>' : '' ?></h2>
                        <p><?= $this->e($seeStaff ? $staff['email'] : \Source\Services\Erp\RegistryReports::maskEmail($staff['email'])) ?><?= $seeStaff && $staff['phone_cell'] !== '' ? ' · ' . $this->e(preg_replace('/^(\d{2})(\d{4,5})(\d{4})$/', '($1) $2-$3', $staff['phone_cell'])) : '' ?><?= ($staff['since'] ?? '') !== '' ? ' · Membro desde ' . $this->e(date('d/m/Y', strtotime($staff['since']))) : '' ?></p>
                        <?php if ($editStaff): ?><small>Para trocar ou remover a foto, clique na câmera.</small><?php endif; ?>
                    </div>
                    <a class="erp-btn erp-btn--ghost erp-btn--sm" href="<?= $this->e($route) ?>">Fechar</a>
                </div>
                <?php if (!$editStaff): ?><p class="erp-field__hint">Papel igual ou acima do seu, protegido ou a sua própria conta: só consulta. A sua própria foto e senha ficam em <a href="<?= $this->e(erp_url('/seguranca')) ?>">Meu perfil</a>.</p><?php endif; ?>
                <?php // ADR 0819: boas-vindas também para quem não se edita (ex.: outro Administrador global), só o link de criar a senha. ?>
                <?php if (!$editStaff && $canManageAdmin && !empty($staff['welcome'])): ?><div class="erp-form__actions">
                    <button type="button" class="erp-btn" data-access-post data-api="<?= $this->e($api('/erp-users/' . $sid . '/password-link')) ?>" data-body="{}"
                        data-confirm="Enviar as boas-vindas para <?= $this->e($staffName) ?>? Chega o e-mail com o link para criar ou trocar a senha, que vale 72 horas." data-done="Boas-vindas enviadas. O e-mail chega em poucos minutos."><?= $icon('mail', 'erp-icon--sm') ?>Enviar boas-vindas</button>
                    <button type="button" class="erp-btn" data-whatsapp-post data-api="<?= $this->e($api('/erp-users/' . $sid . '/password-link/whatsapp')) ?>"<?= !empty($staff['phone_cell_whatsapp']) ? '' : ' disabled title="Celular sem a marca É WhatsApp."' ?>><?= $icon('chat', 'erp-icon--sm') ?>Boas-vindas pelo WhatsApp</button>
                </div><?php endif; ?>

                <div class="erp-tabs erp-staff-tabs" role="tablist" aria-label="Ficha de <?= $this->e($staffName) ?>" data-staff-tabs>
                    <button type="button" role="tab" id="ad-tab-dados" aria-controls="ad-panel-dados" aria-selected="true">Dados</button>
                    <button type="button" role="tab" id="ad-tab-endereco" aria-controls="ad-panel-endereco" aria-selected="false" tabindex="-1">Endereço</button>
                    <?php if ($scopeCondominiums !== []): ?><button type="button" role="tab" id="ad-tab-condominios" aria-controls="ad-panel-condominios" aria-selected="false" tabindex="-1">Condomínios</button><?php endif; ?>
                    <button type="button" role="tab" id="ad-tab-acessos" aria-controls="ad-panel-acessos" aria-selected="false" tabindex="-1">Acessos por sistema</button>
                    <?php if ($editStaff): ?><button type="button" role="tab" id="ad-tab-conta" aria-controls="ad-panel-conta" aria-selected="false" tabindex="-1">Senha e conta</button><?php endif; ?>
                </div>

                <div role="tabpanel" id="ad-panel-dados" aria-labelledby="ad-tab-dados">
                <form class="erp-form" data-access-form data-api="<?= $this->e($api('/erp-users/' . $sid . '/profile')) ?>" data-done="Dados salvos." aria-label="Dados e papel" novalidate>
                    <div class="erp-form__grid">
                        <div class="erp-field erp-col-6"><label for="ad-st-first">Nome</label><input class="erp-input" id="ad-st-first" name="first_name" maxlength="100" required value="<?= $this->e($staff['first_name']) ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-6"><label for="ad-st-last">Sobrenome</label><input class="erp-input" id="ad-st-last" name="last_name" maxlength="100" required value="<?= $this->e($staff['last_name']) ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-6"><label for="ad-st-email">E-mail (é o login)</label><input class="erp-input" type="email" id="ad-st-email" name="email" maxlength="254" required value="<?= $this->e($seeStaff ? $staff['email'] : \Source\Services\Erp\RegistryReports::maskEmail($staff['email'])) ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-3"><label for="ad-st-cpf">CPF</label><input class="erp-input" id="ad-st-cpf" name="document" inputmode="numeric" maxlength="14" required value="<?= $this->e($seeStaff ? $staff['document'] : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-3"><label for="ad-st-phone">Celular</label><input class="erp-input" type="tel" id="ad-st-phone" name="phone_cell" maxlength="16" value="<?= $this->e($seeStaff ? $staff['phone_cell'] : '') ?>"<?= $editStaff ? '' : ' disabled' ?>>
                            <label class="erp-check"><input type="checkbox" name="phone_cell_whatsapp" value="1"<?= !empty($staff['phone_cell_whatsapp']) ? ' checked' : '' ?><?= $editStaff ? '' : ' disabled' ?>> É WhatsApp</label></div>
                        <div class="erp-field erp-col-6"><label for="ad-st-role">Papel</label><select class="erp-select" id="ad-st-role" name="role" required<?= $editStaff ? '' : ' disabled' ?>>
                            <?php $known = false; foreach ($staffRoles as $r): $known = $known || $r['slug'] === $staff['role']; ?><option value="<?= $this->e($r['slug']) ?>"<?= $r['slug'] === $staff['role'] ? ' selected' : '' ?>><?= $this->e($r['name']) ?></option><?php endforeach; ?>
                            <?php if (!$known): ?><option value="" selected><?= $this->e($staff['role'] !== null ? (($staff['role_name'] ?? '') !== '' ? $staff['role_name'] : 'Papel atual fora da equipe') : 'Sem papel') ?></option><?php endif; ?>
                        </select></div>
                        <div class="erp-field erp-col-3"><label for="ad-st-birth">Data de nascimento <span class="erp-muted">(opcional)</span></label><input class="erp-input" type="date" id="ad-st-birth" name="datebirth" min="1900-01-01" max="<?= date('Y-m-d') ?>" value="<?= $this->e($seeStaff ? ($staff['datebirth'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-3"><label for="ad-st-genre">Gênero</label><select class="erp-select" id="ad-st-genre" name="genre"<?= $editStaff ? '' : ' disabled' ?>>
                            <?php foreach (\Source\Services\Erp\StaffAccounts::GENRES as $gv => $gl): ?><option value="<?= $gv ?>"<?= ($staff['genre'] ?? 'uninformed') === $gv ? ' selected' : '' ?>><?= $gl ?></option><?php endforeach; ?>
                        </select></div>
                    </div>
                    <div data-form-error aria-live="assertive"></div>
                    <?php if ($editStaff): ?><div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar dados</button></div><?php endif; ?>
                </form>
                </div>

                <div role="tabpanel" id="ad-panel-endereco" aria-labelledby="ad-tab-endereco" hidden>
                <form class="erp-form" data-access-form data-api="<?= $this->e($api('/erp-users/' . $sid . '/address')) ?>" data-done="Endereço salvo." aria-label="Endereço" novalidate>
                    <p class="erp-field__hint">O endereço principal da pessoa, o mesmo do Studio.<?= $addr === null ? ' Ainda não cadastrado.' : '' ?></p>
                    <div class="erp-form__grid">
                        <div class="erp-field erp-col-3"><label for="ad-ad-cep">CEP</label><input class="erp-input" id="ad-ad-cep" name="code" inputmode="numeric" maxlength="9" placeholder="00000-000" required value="<?= $this->e($seeStaff ? ($addr['code'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-6"><label for="ad-ad-street">Rua</label><input class="erp-input" id="ad-ad-street" name="street" maxlength="255" required value="<?= $this->e($seeStaff ? ($addr['street'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-3"><label for="ad-ad-number">Número</label><input class="erp-input" id="ad-ad-number" name="number" maxlength="255" required value="<?= $this->e($seeStaff ? ($addr['number'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-6"><label for="ad-ad-compl">Complemento <span class="erp-muted">(opcional)</span></label><input class="erp-input" id="ad-ad-compl" name="complement" maxlength="255" value="<?= $this->e($seeStaff ? ($addr['complement'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-6"><label for="ad-ad-district">Bairro</label><input class="erp-input" id="ad-ad-district" name="district" maxlength="255" required value="<?= $this->e($seeStaff ? ($addr['district'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-6"><label for="ad-ad-city">Cidade</label><input class="erp-input" id="ad-ad-city" name="city" maxlength="255" required value="<?= $this->e($seeStaff ? ($addr['city'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-3"><label for="ad-ad-uf">UF</label><input class="erp-input" id="ad-ad-uf" name="state" maxlength="2" placeholder="MG" required value="<?= $this->e($seeStaff ? ($addr['state'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                        <div class="erp-field erp-col-3"><label for="ad-ad-desc">Identificação <span class="erp-muted">(opcional)</span></label><input class="erp-input" id="ad-ad-desc" name="description" maxlength="255" placeholder="Casa, trabalho ou endereço principal" value="<?= $this->e($seeStaff ? ($addr['description'] ?? '') : '') ?>"<?= $editStaff ? '' : ' disabled' ?>></div>
                    </div>
                    <div data-form-error aria-live="assertive"></div>
                    <?php if ($editStaff): ?><div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar endereço</button></div><?php endif; ?>
                </form>
                </div>

                <?php if ($scopeCondominiums !== []): ?>
                <div role="tabpanel" id="ad-panel-condominios" aria-labelledby="ad-tab-condominios" hidden>
                <form class="erp-form" data-access-form data-api="<?= $this->e($api('/erp-users/' . $sid . '/condominiums')) ?>" data-done="Condomínios salvos." aria-label="Condomínios" novalidate>
                    <fieldset class="erp-field erp-charge-units"><legend>Marque os condomínios que a pessoa vê <span class="erp-muted" data-access-count>(0 marcados)</span></legend>
                        <div class="erp-charge-units__grid erp-charge-units__grid--people"><?php foreach ($scopeCondominiums as $cid => $cname): ?><label class="erp-check"><input type="checkbox" name="condominium_ids[]" value="<?= (int)$cid ?>"<?= in_array((int)$cid, $staff['condominiums'], true) ? ' checked' : '' ?><?= $editStaff ? '' : ' disabled' ?>> <?= $this->e($cname) ?></label><?php endforeach; ?></div>
                    </fieldset>
                    <?php if ($staff['role'] === 'super_admin'): ?><p class="erp-field__hint">O Administrador global vê todos os condomínios, marcados ou não.</p><?php endif; ?>
                    <div data-form-error aria-live="assertive"></div>
                    <?php if ($editStaff): ?><div class="erp-form__actions"><button type="submit" class="erp-btn">Salvar condomínios</button></div><?php endif; ?>
                </form>
                </div>
                <?php endif; ?>

                <div role="tabpanel" id="ad-panel-acessos" aria-labelledby="ad-tab-acessos" hidden>
                <h3 id="ad-st-access-title" class="erp-sr-only">Acessos por sistema</h3>
                <p class="erp-field__hint">"Segue o papel" usa o que o papel dá. "Liberar" e "Bloquear" valem só para esta pessoa; bloquear sempre vence. Liberar uma parte do Studio libera também a entrada no Studio. Para as telas do ERP, use <a href="<?= $this->e(erp_url('/configuracoes/permissoes-de-usuarios') . '?usuario=' . $sid) ?>">Permissões de Usuários</a>.</p>
                <div class="erp-table-wrap" role="region" aria-labelledby="ad-st-access-title" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Acesso</th><th scope="col">Pelo papel</th><th scope="col">Para esta pessoa</th><th scope="col">Vale</th></tr></thead>
                    <tbody><?php $group = null; foreach ($staff['access'] as $a): if ($a['group'] !== $group): $group = $a['group']; ?><tr><th scope="colgroup" colspan="4"><?= $this->e($group) ?></th></tr><?php endif; $effect = Screens::effect($a['override']); ?><tr>
                        <th scope="row"><?= $this->e($a['name']) ?><br><small class="erp-muted"><?= $this->e($a['description']) ?></small></th>
                        <td><?= $a['role'] ? 'Sim' : '<span class="erp-muted">Não</span>' ?></td>
                        <td><label class="erp-sr-only" for="ad-st-ac-<?= $this->e($a['slug']) ?>"><?= $this->e($a['name']) ?> para esta pessoa</label><select class="erp-select erp-select--sm" id="ad-st-ac-<?= $this->e($a['slug']) ?>" data-api-select data-api="<?= $this->e($api('/erp-users/' . $sid . '/access')) ?>" data-body="<?= $this->e(json_encode(['permission' => $a['slug']])) ?>"<?= $editAccess ? '' : ' disabled' ?>>
                            <?php foreach (Screens::EFFECTS as $value => $label): ?><option value="<?= $value ?>"<?= $effect === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                        </select></td>
                        <td><span class="erp-badge erp-badge--<?= $a['effective'] ? 'success' : 'plain' ?>"><?= $a['effective'] ? 'Liberado' : 'Fechado' ?></span></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
                <p class="erp-field__hint">A coluna "Vale" mostra o que valia ao abrir a ficha; atualize a página para ver o efeito das mudanças.</p>
                </div>

                <?php if ($editStaff): ?>
                <div role="tabpanel" id="ad-panel-conta" aria-labelledby="ad-tab-conta" hidden>
                <p class="erp-field__hint">Link para criar ou trocar a senha (vale 72 horas), 2FA e bloqueio da conta inteira.</p>
                <div class="erp-form__actions">
                    <button type="button" class="erp-btn" data-access-post data-api="<?= $this->e($api('/erp-users/' . $sid . '/password-link')) ?>" data-body="{}"
                        data-confirm="Enviar as boas-vindas para <?= $this->e($staffName) ?>? Chega o e-mail com o link para criar ou trocar a senha, que vale 72 horas." data-done="Boas-vindas enviadas."><?= $icon('mail', 'erp-icon--sm') ?>Enviar boas-vindas</button>
                    <?php // ADR 0710: o mesmo link de senha (72 horas) pelo WhatsApp, com o celular marcado como WhatsApp. ?>
                    <button type="button" class="erp-btn" data-whatsapp-post data-api="<?= $this->e($api('/erp-users/' . $sid . '/password-link/whatsapp')) ?>"<?= !empty($staff['phone_cell_whatsapp']) ? '' : ' disabled title="Cadastre o celular e marque É WhatsApp nos dados acima."' ?>><?= $icon('chat', 'erp-icon--sm') ?>Enviar pelo WhatsApp</button>
                    <?php if (!empty($staff['two_factor'])): ?><button type="button" class="erp-btn" data-access-post data-api="<?= $this->e($api('/erp-users/' . $sid . '/two-factor/reset')) ?>" data-body="{}"
                        data-confirm="Zerar o 2FA de <?= $this->e($staffName) ?>? No próximo login a pessoa configura de novo." data-confirm-tone="danger" data-done="2FA zerado.">Zerar 2FA</button><?php endif; ?>
                    <?php if ($canManageAccess ?? false): ?>
                        <?php if ($staff['blocked']): ?><button type="button" class="erp-btn" data-access-post data-api="<?= $this->e($api('/erp-users/' . $sid . '/unblock')) ?>" data-body="{}"
                            data-confirm="Desbloquear a conta de <?= $this->e($staffName) ?>? Tudo volta a seguir o papel." data-done="Conta desbloqueada.">Desbloquear conta</button>
                        <?php else: ?><button type="button" class="erp-btn erp-btn--ghost" data-access-post data-api="<?= $this->e($api('/erp-users/' . $sid . '/block')) ?>" data-body="{}"
                            data-confirm="Bloquear a conta de <?= $this->e($staffName) ?>? Fecha ERP, SAC, Talk e Studio e encerra as sessões abertas." data-confirm-undo="sim" data-confirm-undo-text="Dá para desbloquear nesta mesma ficha." data-confirm-tone="danger" data-done="Conta bloqueada.">Bloquear conta</button><?php endif; ?>
                    <?php endif; ?>
                </div>
                </div>
                <?php endif; ?>
                <script>
                // Ficha em abas (ADR 0730): a aba aberta fica no endereço (#aba-endereco) e volta depois de salvar.
                (function () {
                  var list = document.querySelector('[data-staff-tabs]');
                  if (!list) return;
                  var tabs = Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
                  var show = function (tab) { tabs.forEach(function (t) { var on = t === tab; t.setAttribute('aria-selected', String(on)); t.tabIndex = on ? 0 : -1; var p = document.getElementById(t.getAttribute('aria-controls')); if (p) p.hidden = !on; }); };
                  var wanted = (location.hash.match(/^#aba-([a-z]+)$/) || [])[1];
                  tabs.forEach(function (t) {
                    if (wanted && t.id === 'ad-tab-' + wanted) show(t);
                    t.addEventListener('click', function () { if (history.replaceState) history.replaceState(null, '', '#aba-' + t.id.replace('ad-tab-', '')); });
                  });
                })();
                </script>
            </section>
        <?php endif; ?>

        <section class="erp-card" aria-labelledby="ad-users-title">
            <div class="erp-card__head"><div><h2 id="ad-users-title">Usuários</h2><p><?= $this->e($condo !== null ? (string)$condo['name'] : 'Todos os condomínios do seu escopo') ?> · <?= count($rows) ?> usuário(s). Abra a ficha para mudar papel, condomínios e acessos.</p></div></div>
            <?php if ($erpUsers['truncated']): ?><div class="erp-alert erp-alert--warning" role="alert"><?= $icon('alert') ?><div><strong>Lista cortada</strong>Escolha um condomínio na barra superior para ver todos os usuários dele.</div></div><?php endif; ?>
            <?php if ($rows === []): ?>
                <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('users') ?></span><strong>Nenhum usuário com acesso</strong><p>Crie uma conta da equipe acima para ela aparecer aqui.</p></div>
            <?php else: ?>
                <div class="erp-table-wrap" role="region" aria-labelledby="ad-users-title" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Usuário</th><th scope="col">E-mail</th><th scope="col">Papel</th><th scope="col">Condomínios</th><th scope="col" class="is-num">Ações</th></tr></thead>
                    <tbody><?php foreach ($rows as $u): $can = $canManageAdmin && $u['manageable']; $welcome = $canManageAdmin && !empty($u['welcome']); ?><tr<?= $staff !== null && (int)$staff['id'] === (int)$u['id'] ? ' aria-current="true"' : '' ?>>
                        <td><?= $this->e($u['name']) ?><?php // ADR 0824: inativa não entra; fica ativa quando a pessoa cria a senha pelo link de boas-vindas. ?><?php if (($u['status'] ?? 'confirmed') !== 'confirmed'): ?> <span class="erp-badge erp-badge--warning" title="Não entra no sistema. Fica ativa quando a pessoa criar a senha pelo link de boas-vindas.">Inativa</span><?php endif; ?></td>
                        <td><?= $this->e((string)$u['email']) ?></td>
                        <td><?= $u['role_name'] !== null ? $this->e((string)$u['role_name']) : '<span class="erp-muted">Sem papel</span>' ?></td>
                        <td><?php if ($u['condominiums'] === []): ?><span class="erp-muted">Nenhum ainda</span><?php endif; ?><div class="erp-chips"><?php foreach ($u['condominiums'] as $c): ?><span class="erp-chip"><?= $this->e($c['name']) ?><?php if ($can): ?> <button type="button" data-access-post data-api="<?= $this->e($api('/erp-users/' . (int)$u['id'] . '/deactivate')) ?>" data-body="<?= $this->e(json_encode(['condominium_id' => (int)$c['id']])) ?>"
                            data-confirm="Tirar o acesso de <?= $this->e($u['name']) ?> a <?= $this->e($c['name']) ?>?" data-confirm-undo="sim" data-confirm-undo-text="Dá para dar o acesso de novo nesta tela." data-confirm-tone="danger" data-done="Acesso retirado." aria-label="Tirar o acesso a <?= $this->e($c['name']) ?>">×</button><?php endif; ?></span><?php endforeach; ?></div></td>
                        <td class="is-num"><div class="erp-table__actions">
                            <?php // Pedido de 29/11/2026: reenviar as boas-vindas (o e-mail de criar a senha, 72 horas) e chamar no WhatsApp direto da lista. ?>
                            <?php if ($welcome): ?><button type="button" class="erp-btn erp-btn--sm" data-access-post data-api="<?= $this->e($api('/erp-users/' . (int)$u['id'] . '/password-link')) ?>" data-body="{}"
                                data-confirm="Reenviar as boas-vindas para <?= $this->e($u['name']) ?>? Chega o e-mail com o link para criar ou trocar a senha, que vale 72 horas." data-done="Boas-vindas reenviadas. O e-mail chega em poucos minutos."><?= $icon('mail', 'erp-icon--sm') ?>Reenviar boas-vindas</button><?php endif; ?>
                            <?php if ($welcome && !empty($u['whatsapp'])): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e((string)$u['whatsapp']) ?>" target="_blank" rel="noopener noreferrer" title="Chamar no WhatsApp" aria-label="Chamar <?= $this->e($u['name']) ?> no WhatsApp"><?= $icon('chat', 'erp-icon--sm') ?></a><?php endif; ?>
                            <a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '?usuario=' . (int)$u['id'] . '#ficha') ?>"><?= $can ? 'Abrir ficha' : 'Ver' ?></a>
                        </div></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>

        <?php if ($canManageAdmin && $scopeCondominiums !== []): ?>
            <details class="erp-card">
                <summary class="erp-card__head"><div><h2 id="ad-invite-title">Dar acesso a uma conta que já existe</h2><p>Para quem já tem conta (por exemplo, criada antes no Studio): escolha só os condomínios.</p></div></summary>
                <form class="erp-form" data-access-form data-api="<?= $this->e($api('/erp-users/invite')) ?>" data-done="Acesso concedido." aria-labelledby="ad-invite-title" novalidate>
                    <div class="erp-form__grid">
                        <div class="erp-field erp-col-6"><label for="ad-email">E-mail da conta</label><input class="erp-input" type="email" id="ad-email" name="email" maxlength="254" required autocomplete="off" data-cx-suggest="email" data-cx-suggest-sources="team"></div>
                    </div>
                    <fieldset class="erp-field erp-charge-units"><legend>Condomínios <span class="erp-muted" data-access-count>(0 marcados)</span></legend>
                        <div class="erp-charge-units__grid erp-charge-units__grid--people"><?php foreach ($scopeCondominiums as $cid => $cname): ?><label class="erp-check"><input type="checkbox" name="condominium_ids[]" value="<?= (int)$cid ?>"<?= (int)($condo['id'] ?? 0) === (int)$cid ? ' checked' : '' ?>> <?= $this->e($cname) ?></label><?php endforeach; ?></div>
                    </fieldset>
                    <div data-form-error aria-live="assertive"></div>
                    <div class="erp-form__actions"><button type="submit" class="erp-btn"><?= $icon('plus', 'erp-icon--sm') ?>Dar acesso</button></div>
                </form>
            </details>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($kind === 'permissions'): $roles = $matrix['roles']; $perms = $matrix['permissions']; $editRoles = $canManageAdmin && $matrix['editable_roles']; ?>
        <section class="erp-card" aria-labelledby="ad-matrix-title">
            <div class="erp-card__head"><div><h2 id="ad-matrix-title">Permissões por papel</h2><p>Cada caixa grava na hora e fica na auditoria.<?= $canManageAdmin && !$matrix['editable_roles'] ? ' O papel vale para todos os condomínios: só quem acessa todos pode mudar.' : '' ?></p></div></div>
            <?php if ($roles === [] || $perms === []): ?>
                <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('shield') ?></span><strong>Nada para mostrar</strong><p>Não há papéis ou permissões do ERP visíveis para o seu nível.</p></div>
            <?php else: ?>
                <div class="erp-table-wrap" role="region" aria-labelledby="ad-matrix-title" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Permissão</th><?php foreach ($roles as $r): ?><th scope="col"><?= $this->e($r['name']) ?></th><?php endforeach; ?></tr></thead>
                    <tbody><?php $group = null; foreach ($perms as $p): if ($p['group'] !== $group): $group = $p['group']; ?><tr><th scope="colgroup" colspan="<?= count($roles) + 1 ?>"><?= $this->e($group) ?></th></tr><?php endif; ?><tr>
                        <th scope="row"><?= $this->e($p['name']) ?><br><small class="erp-muted"><?= $this->e($p['slug']) ?></small></th>
                        <?php foreach ($roles as $r): $on = in_array($p['slug'], $r['permissions'], true); ?><td><label class="erp-check"><input type="checkbox" data-api-toggle data-api="<?= $this->e($api('/erp-permissions')) ?>" data-body="<?= $this->e(json_encode(['role' => $r['slug'], 'permission' => $p['slug']])) ?>"<?= $on ? ' checked' : '' ?><?= $editRoles && $r['editable'] ? '' : ' disabled' ?>><span class="erp-sr-only"><?= $this->e($p['name'] . ' — ' . $r['name']) ?></span></label></td><?php endforeach; ?>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>

        <section class="erp-card" aria-labelledby="ad-user-perm-title">
            <div class="erp-card__head"><div><h2 id="ad-user-perm-title">Exceções por usuário</h2><p>Libera ou bloqueia uma permissão só para uma pessoa, acima do papel. Bloquear sempre vence.</p></div></div>
            <form class="erp-filters" method="get" action="<?= $this->e($route) ?>" aria-label="Escolher usuário">
                <div class="erp-field erp-field--compact"><label for="ad-usuario">Usuário</label><select class="erp-select" id="ad-usuario" name="usuario"><option value="">Escolha</option>
                    <?php foreach ($erpUsers['rows'] as $u): ?><option value="<?= (int)$u['id'] ?>"<?= $selectedUser === (int)$u['id'] ? ' selected' : '' ?>><?= $this->e($u['name'] . ' · ' . $u['email']) ?></option><?php endforeach; ?>
                </select></div>
                <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('search', 'erp-icon--sm') ?>Ver</button></div>
            </form>
            <?php if ($userPermissions !== null): $editUser = $canManageAdmin && $userPermissions['manageable']; ?>
                <?php if ($canManageAdmin && !$userPermissions['manageable']): ?><p class="erp-field__hint">Este usuário tem papel igual ou acima do seu, protegido ou é você: só consulta.</p><?php endif; ?>
                <div class="erp-table-wrap" role="region" aria-label="Permissões do usuário" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Permissão</th><th scope="col">Pelo papel</th><th scope="col">Exceção</th><th scope="col">Vale</th></tr></thead>
                    <tbody><?php foreach ($userPermissions['rows'] as $p): $effect = Screens::effect($p['override']); ?><tr>
                        <th scope="row"><?= $this->e($p['name']) ?><br><small class="erp-muted"><?= $this->e($p['slug']) ?></small></th>
                        <td><?= $p['role'] ? 'Sim' : '<span class="erp-muted">Não</span>' ?></td>
                        <td><label class="erp-sr-only" for="ad-ov-<?= $this->e($p['slug']) ?>">Exceção de <?= $this->e($p['name']) ?></label><select class="erp-select erp-select--sm" id="ad-ov-<?= $this->e($p['slug']) ?>" data-api-select data-api="<?= $this->e($api('/erp-users/' . (int)$userPermissions['user_id'] . '/permissions')) ?>" data-body="<?= $this->e(json_encode(['permission' => $p['slug']])) ?>"<?= $editUser ? '' : ' disabled' ?>>
                            <?php foreach (Screens::EFFECTS as $value => $label): ?><option value="<?= $value ?>"<?= $effect === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
                        </select></td>
                        <td><span class="erp-badge erp-badge--<?= $p['effective'] ? 'success' : 'plain' ?>"><?= $p['effective'] ? 'Liberada' : 'Fechada' ?></span></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
                <p class="erp-field__hint">A coluna "Vale" mostra o que valia ao abrir a tela; depois de mudar uma exceção, atualize a página para ver o efeito.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

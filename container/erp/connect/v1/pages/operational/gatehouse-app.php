<?php
/**
 * App da portaria (CN-014, ADR 0696): aparelhos (tablet ou celular) e porteiros do condomínio da barra superior.
 * O código de ativação aparece uma vez, logo depois de criar o aparelho. Os porteiros entram no app com um PIN de 4
 * números e não são usuários do ERP. Ações com CSRF (GatehouseAppScreens).
 * @var array $currentPage @var ?array $gatehouseApp @var ?int $gatehouseContext @var ?string $gatehouseError
 * @var ?array $gatehouseCode @var bool $canManage
 */
$this->layout('default');
$route = erp_url($currentPage['route']);
$when = static fn (?string $v): string => $v ? date('d/m/Y H:i', (int)strtotime($v)) : '—';
$states = ['active' => ['Ativo', 'success'], 'waiting' => ['Esperando o código', 'warning'], 'expired' => ['Código vencido', 'plain'], 'revoked' => ['Desligado', 'plain']];
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ($currentPage['section'] ? ' · ' . $currentPage['section'] : ''),
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'O tablet ou celular que fica na portaria do prédio e os porteiros que usam o app Portaria. Porteiro não ganha conta no ERP: ele entra no app com um PIN de 4 números.',
    'pageActions' => '',
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>"><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($gatehouseCode !== null): ?>
    <section class="erp-card" aria-labelledby="gh-code" data-gatehouse-code>
        <div class="erp-card__head"><div><h2 id="gh-code">Código de ativação</h2><p>Abra o app Portaria no aparelho e digite este código. Ele só aparece agora e vale até <?= $this->e($when($gatehouseCode['expires_at'])) ?>.</p></div></div>
        <p style="font-size:34px;font-weight:700;letter-spacing:6px;margin:8px 0 4px;font-variant-numeric:tabular-nums"><?= $this->e((string)$gatehouseCode['code']) ?></p>
        <p class="erp-muted">Perdeu o código? Desligue este aparelho e crie outro.</p>
    </section>
<?php endif; ?>
<?php if ($gatehouseError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($gatehouseError) ?></div></div>
<?php endif; ?>
<?php if ($gatehouseContext === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('building') ?></span><strong>Escolha um condomínio</strong><p>Os aparelhos e os porteiros são de cada prédio. Escolha o condomínio na barra superior.</p></div></section>
<?php elseif ($gatehouseApp === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('shield') ?></span><strong>App da portaria indisponível</strong><p>Sem conexão com o banco de dados, os aparelhos não podem ser lidos.</p></div></section>
<?php else: $devices = $gatehouseApp['devices']; $staff = $gatehouseApp['staff']; ?>
<div class="erp-grid erp-grid--3">
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Aparelhos ativos', 'value' => (string)count(array_filter($devices, static fn (array $d): bool => $d['state'] === 'active')), 'meta' => 'Tablet ou celular na portaria', 'icon' => 'shield', 'tone' => '', 'trend' => null]]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Porteiros ativos', 'value' => (string)count(array_filter($staff, static fn (array $s): bool => $s['status'] === 'active')), 'meta' => 'Entram com PIN', 'icon' => 'users', 'tone' => '', 'trend' => null], 'delay' => 40]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'PIN travado', 'value' => (string)count(array_filter($staff, static fn (array $s): bool => $s['locked'])), 'meta' => '5 erros travam 15 minutos', 'icon' => 'alert', 'tone' => count(array_filter($staff, static fn (array $s): bool => $s['locked'])) > 0 ? 'warning' : '', 'trend' => null], 'delay' => 80]); ?>
</div>

<div class="erp-grid erp-grid--2" style="margin-top:16px">
    <section class="erp-card" aria-labelledby="gh-devices">
        <div class="erp-card__head"><div><h2 id="gh-devices">Aparelhos</h2><p>Cada aparelho fica preso a este condomínio.</p></div></div>
        <?php if ($canManage): ?>
        <form method="post" action="<?= $this->e($route . '/aparelhos') ?>" class="erp-filters" style="margin-bottom:12px">
            <?= csrf_input() ?>
            <div class="erp-field"><label for="gh-label">Nome do aparelho</label><input class="erp-input" id="gh-label" name="label" maxlength="80" placeholder="Tablet do balcão"></div>
            <?php if ($gatehouseApp['gatehouses'] !== []): ?>
            <div class="erp-field"><label for="gh-gate">Portaria</label><select class="erp-select" id="gh-gate" name="gatehouse_id"><option value="">Sem portaria definida</option><?php foreach ($gatehouseApp['gatehouses'] as $g): ?><option value="<?= (int)$g['id'] ?>"><?= $this->e($g['name']) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('plus', 'erp-icon--sm') ?>Criar aparelho e gerar código</button></div>
        </form>
        <?php endif; ?>
        <?php if ($devices === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('shield') ?></span><strong>Nenhum aparelho</strong><p>Crie o aparelho e digite o código no app Portaria.</p></div>
        <?php else: ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="gh-devices" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Aparelho</th><th scope="col">Situação</th><th scope="col">Último uso</th><?php if ($canManage): ?><th scope="col" class="is-num">Ações</th><?php endif; ?></tr></thead>
                <tbody><?php foreach ($devices as $d): [$label, $tone] = $states[$d['state']]; ?><tr<?= $d['state'] === 'revoked' ? ' class="erp-muted"' : '' ?>>
                    <td><strong><?= $this->e($d['label']) ?></strong><?= $d['gatehouse_name'] ? '<div class="erp-muted">' . $this->e($d['gatehouse_name']) . '</div>' : '' ?></td>
                    <td><span class="erp-badge erp-badge--<?= $tone ?>"><?= $label ?></span></td>
                    <td class="erp-nowrap"><?= $this->e($when($d['last_seen_at'])) ?></td>
                    <?php if ($canManage): ?><td class="is-num"><?php if ($d['state'] !== 'revoked'): ?>
                        <form method="post" action="<?= $this->e($route . '/aparelhos/' . $d['id'] . '/desligar') ?>" data-erp-confirm="Desligar este aparelho? O app dele volta para a tela de ativação." data-confirm-undo="nao" data-confirm-undo-text="Para usar de novo, crie outro aparelho e digite o código novo."><?= csrf_input() ?><button type="submit" class="erp-btn erp-btn--ghost erp-btn--sm">Desligar</button></form>
                    <?php endif; ?></td><?php endif; ?>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <section class="erp-card" aria-labelledby="gh-staff">
        <div class="erp-card__head"><div><h2 id="gh-staff">Porteiros</h2><p>Nome curto e PIN. O PIN não aparece de novo depois de gravado.</p></div></div>
        <?php if ($canManage): ?>
        <form method="post" action="<?= $this->e($route . '/porteiros') ?>" class="erp-filters" style="margin-bottom:12px" autocomplete="off">
            <?= csrf_input() ?>
            <div class="erp-field"><label for="gh-name">Nome</label><input class="erp-input" id="gh-name" name="name" maxlength="80" required placeholder="Carlos"></div>
            <div class="erp-field"><label for="gh-pin">PIN (4 números)</label><input class="erp-input" id="gh-pin" name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" required autocomplete="new-password"></div>
            <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('plus', 'erp-icon--sm') ?>Cadastrar porteiro</button></div>
        </form>
        <?php endif; ?>
        <?php if ($staff === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('users') ?></span><strong>Nenhum porteiro</strong><p>Cadastre quem trabalha na portaria deste prédio.</p></div>
        <?php else: ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="gh-staff" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Porteiro</th><th scope="col">Situação</th><th scope="col">Último turno</th><?php if ($canManage): ?><th scope="col" class="is-num">Ações</th><?php endif; ?></tr></thead>
                <tbody><?php foreach ($staff as $s): ?><tr<?= $s['status'] !== 'active' ? ' class="erp-muted"' : '' ?>>
                    <td><strong><?= $this->e($s['name']) ?></strong></td>
                    <td><span class="erp-badge erp-badge--<?= $s['status'] !== 'active' ? 'plain' : ($s['locked'] ? 'warning' : 'success') ?>"><?= $s['status'] !== 'active' ? 'Desativado' : ($s['locked'] ? 'PIN travado' : 'Ativo') ?></span></td>
                    <td class="erp-nowrap"><?= $this->e($when($s['last_shift'])) ?></td>
                    <?php if ($canManage): ?><td class="is-num"><div style="display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap">
                        <?php if ($s['status'] === 'active'): ?>
                        <form method="post" action="<?= $this->e($route . '/porteiros/' . $s['id'] . '/pin') ?>" style="display:flex;gap:6px" autocomplete="off"><?= csrf_input() ?><label class="erp-sr-only" for="pin-<?= (int)$s['id'] ?>">PIN novo de <?= $this->e($s['name']) ?></label><input class="erp-input" style="width:90px" id="pin-<?= (int)$s['id'] ?>" name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" required placeholder="PIN novo" autocomplete="new-password"><button type="submit" class="erp-btn erp-btn--ghost erp-btn--sm">Trocar PIN</button></form>
                        <?php endif; ?>
                        <form method="post" action="<?= $this->e($route . '/porteiros/' . $s['id'] . '/situacao') ?>"><?= csrf_input() ?><input type="hidden" name="status" value="<?= $s['status'] === 'active' ? 'inactive' : 'active' ?>"><button type="submit" class="erp-btn erp-btn--ghost erp-btn--sm"><?= $s['status'] === 'active' ? 'Desativar' : 'Ativar' ?></button></form>
                    </div></td><?php endif; ?>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>
</div>
<div class="erp-alert" role="note" style="margin-top:16px"><?= $icon('info') ?><div><strong>O que o porteiro faz no app.</strong> Registra visitante, prestador e entregador (vai para Registro de acessos), recebe e entrega encomendas (Entregas), escreve no livro da portaria, guarda achados e perdidos e abre ocorrência, que vira chamado OCO no SAC. Entradas e saídas e o livro são apagados depois de 1 ano (LGPD).</div></div>
<?php endif; ?>

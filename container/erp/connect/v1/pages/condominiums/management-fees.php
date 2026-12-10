<?php
/**
 * Honorários (CN-008, ADR 0402): contrato de administração da Connect com cada condomínio do escopo, total
 * mensal dos contratos ativos e, na competência escolhida, o pedido da nota fiscal (NFS-e). ?editar={id}
 * abre o contrato para editar e o histórico de pedidos. Gravar, pedir e cancelar são POST com CSRF
 * (ManagementFeeScreens). ADR 0811 (ERP 1.11.1): pedir, emitir e cancelar as notas, os dados fiscais e o
 * certificado A1 da Connect ficam em Minha empresa (só o Administrador global); aqui a nota aparece só para leitura,
 * com o atalho para Minha empresa › Nota fiscal.
 * @var array $currentPage @var ?array $fees @var string $feesCompetence @var ?array $feesEditing
 * @var list<array> $feesRequests @var ?string $feesError @var bool $canManage @var ?array $company @var bool $canCompany
 */
use Source\Services\Erp\ManagementFees;
use Source\Controllers\Erp\Connect\CompanyNfseScreens;

$this->layout('default');
$route = erp_url($currentPage['route']);
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$day = static fn (?string $v): string => $v ? date('d/m/Y', (int)strtotime($v)) : '—';
$tones = ['active' => 'success', 'suspended' => 'warning', 'ended' => 'plain', 'requested' => 'info', 'blocked' => 'warning', 'issued' => 'success', 'rejected' => 'danger', 'failed' => 'warning', 'cancelled' => 'plain'];
$notesUrl = erp_url(CompanyNfseScreens::NOTES_ROUTE);
$company = $company ?? null;
$canCompany = (bool)($canCompany ?? false);
$production = ($company['environment'] ?? 'restricted') === 'production';
$enabled = (bool)($fees['nfse_enabled'] ?? false);
$rows = $fees['rows'] ?? [];

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'O valor mensal que cada condomínio paga à Connect pela administração. Daqui você acompanha o total do mês e vê a nota fiscal da Connect de cada condomínio. As notas são emitidas em Minha empresa › Nota fiscal.',
    'pageActions' => $canCompany ? '<a class="erp-btn" href="' . $this->e($notesUrl) . '">Notas fiscais da Connect</a>' : '',
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>"><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($feesError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($feesError) ?></div></div>
<?php endif; ?>

<?php if ($fees === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('wallet') ?></span><strong>Honorários indisponíveis</strong><p>Sem conexão com o banco de dados, os contratos não podem ser lidos.</p></div></section>
<?php else: ?>
<div class="erp-alert<?= $enabled ? ($production ? ' erp-alert--success' : ' erp-alert--warning') : '' ?>" role="note" data-nfse-enabled="<?= $enabled ? '1' : '0' ?>" data-nfse-environment="<?= $this->e($company['environment'] ?? 'restricted') ?>"><?= $icon($enabled ? 'check' : 'info') ?><div><strong>Notas fiscais <?= $enabled ? 'ligadas' . ($production ? ', em produção.' : ', em teste (produção restrita da Receita).') : 'desligadas.' ?></strong> <?= $enabled
    ? ($production ? 'As notas emitidas valem de verdade.' : 'As notas vão para o ambiente de teste da Receita e não têm valor fiscal.')
    : 'Nenhuma nota é pedida nem emitida. O Administrador global liga em Studio › Configurações › Modo de teste.' ?>
    A nota da Connect sai pelo Emissor Nacional (NFS-e Nacional) e é emitida em <?php if ($canCompany): ?><a href="<?= $this->e($notesUrl) ?>">Minha empresa › Nota fiscal</a><?php else: ?>Minha empresa › Nota fiscal, pelo Administrador global<?php endif; ?>.</div></div>

<div class="erp-grid erp-grid--3" style="margin-top:16px">
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Total mensal dos contratos ativos', 'value' => $brl((int)$fees['monthly_total_cents']), 'meta' => 'Soma dos honorários', 'icon' => 'wallet', 'tone' => '', 'trend' => null]]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Contratos ativos', 'value' => (string)(int)$fees['active_contracts'], 'meta' => count($rows) . ' condomínio(s) no seu escopo', 'icon' => 'building', 'tone' => '', 'trend' => null], 'delay' => 60]); ?>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Notas pedidas na competência', 'value' => (string)count(array_filter($rows, static fn (array $r): bool => $r['request'] !== null)), 'meta' => 'Competência ' . $feesCompetence, 'icon' => 'receipt', 'tone' => 'info', 'trend' => null], 'delay' => 120]); ?>
</div>

<div class="erp-grid<?= $feesEditing !== null ? ' erp-grid--main' : '' ?>" style="margin-top:16px">
    <section class="erp-card" aria-labelledby="fees-title">
        <div class="erp-card__head">
            <div><h2 id="fees-title">Contratos</h2><p>Valor, situação e nota da competência de cada condomínio.</p></div>
            <form method="get" action="<?= $this->e($route) ?>" class="erp-filters">
                <div class="erp-field erp-field--compact"><label for="fees-month">Competência</label><input class="erp-input" type="month" id="fees-month" name="competencia" value="<?= $this->e($feesCompetence) ?>" min="2000-01" required></div>
                <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Ver</button></div>
            </form>
        </div>
        <?php if ($rows === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('building') ?></span><strong>Nenhum condomínio no seu escopo</strong><p>Os condomínios que você administra aparecem aqui.</p></div>
        <?php else: ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="fees-title" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Condomínio</th><th scope="col" class="is-num">Valor mensal</th><th scope="col">Situação</th><th scope="col">Nota de <?= $this->e($feesCompetence) ?></th><th scope="col" class="is-num">Ações</th></tr></thead>
                <tbody><?php foreach ($rows as $r): $c = $r['contract']; $id = (int)$r['condominium_id']; ?><tr<?= ($feesEditing['condominium_id'] ?? null) === $id ? ' class="is-selected"' : '' ?>>
                    <td><strong><?= $this->e($r['condominium_name']) ?></strong><?php if ($c !== null): ?><br><span class="erp-muted">desde <?= $this->e($day($c['start_date'])) ?> · vence dia <?= (int)$c['due_day'] ?></span><?php endif; ?></td>
                    <td class="is-num erp-nowrap"><?= $c !== null ? $this->e($brl($c['monthly_fee_cents'])) : '—' ?></td>
                    <td><?php if ($c === null): ?><span class="erp-muted">Sem contrato</span><?php else: ?><span class="erp-badge erp-badge--<?= $tones[$c['status']] ?>"><?= $this->e(ManagementFees::STATUSES[$c['status']]) ?></span><?php endif; ?></td>
                    <td><?php if ($r['request'] !== null): ?><span class="erp-badge erp-badge--<?= $tones[$r['request']['status']] ?? 'plain' ?>"><?= $this->e(ManagementFees::REQUEST_STATUSES[$r['request']['status']] ?? $r['request']['status']) ?></span><?php if (!empty($r['request']['nfse_number'])): ?><br><span class="erp-muted">Nº <?= $this->e((string)$r['request']['nfse_number']) ?></span><?php elseif (!empty($r['request']['message']) && $r['request']['status'] !== 'issued'): ?><br><span class="erp-muted"><?= $this->e((string)$r['request']['message']) ?></span><?php endif; ?><?php elseif ($c !== null && !$r['billable']): ?><span class="erp-muted">Fora do contrato</span><?php else: ?><span class="erp-muted">Não pedida</span><?php endif; ?></td>
                    <td class="is-num"><div class="erp-table__actions">
                        <a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '?' . http_build_query(['competencia' => $feesCompetence, 'editar' => $id])) ?>#contrato" aria-label="<?= $c === null ? 'Cadastrar' : 'Abrir' ?> os honorários de <?= $this->e($r['condominium_name']) ?>"><?= $c === null ? 'Cadastrar' : 'Abrir' ?></a>
                    </div></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <?php if ($feesEditing !== null): $e = $feesEditing; $c = $e['contract']; $cid = (int)$e['condominium_id']; ?>
        <aside class="erp-card" id="contrato" tabindex="-1" aria-labelledby="fees-edit-title">
            <div class="erp-card__head"><div><h2 id="fees-edit-title"><?= $this->e($e['condominium_name']) ?></h2><p><?= $c === null ? 'Ainda sem contrato de honorários.' : 'Atualizado em ' . $this->e($day($c['updated_at'])) . '.' ?></p></div></div>
            <?php if ($canManage): ?>
            <form method="post" action="<?= $this->e($route . '/' . $cid) ?>" class="erp-form">
                <?= csrf_input() ?>
                <div class="erp-form__grid">
                    <div class="erp-field"><label for="fee-value">Valor mensal (R$)</label><input data-erp-money class="erp-input" id="fee-value" name="monthly_fee" inputmode="decimal" required placeholder="1.500,00" value="<?= $c !== null ? $this->e(number_format($c['monthly_fee_cents'] / 100, 2, ',', '.')) : '' ?>"></div>
                    <div class="erp-field"><label for="fee-due">Dia de vencimento</label><input class="erp-input" type="number" id="fee-due" name="due_day" min="1" max="28" required value="<?= $c !== null ? (int)$c['due_day'] : 10 ?>"></div>
                    <div class="erp-field"><label for="fee-start">Início do contrato</label><input class="erp-input" type="date" id="fee-start" name="start_date" required value="<?= $this->e($c['start_date'] ?? '') ?>"></div>
                    <div class="erp-field"><label for="fee-end">Fim (opcional)</label><input class="erp-input" type="date" id="fee-end" name="end_date" value="<?= $this->e($c['end_date'] ?? '') ?>"></div>
                    <div class="erp-field"><label for="fee-status">Situação</label><select class="erp-select" id="fee-status" name="status"><?php foreach (ManagementFees::STATUSES as $key => $label): ?><option value="<?= $key ?>"<?= ($c['status'] ?? 'active') === $key ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
                    <div class="erp-field"><label for="fee-service">Descrição do serviço na nota</label><input class="erp-input" id="fee-service" name="service_description" maxlength="255" value="<?= $this->e($c['service_description'] ?? ManagementFees::DEFAULT_SERVICE) ?>"></div>
                </div>
                <div class="erp-field"><label for="fee-notes">Observações</label><textarea class="erp-textarea" id="fee-notes" name="notes" maxlength="500" rows="2"><?= $this->e($c['notes'] ?? '') ?></textarea></div>
                <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar honorários</button></div>
            </form>
            <?php elseif ($c !== null): ?>
                <p><?= $this->e($brl($c['monthly_fee_cents'])) ?> por mês, vence dia <?= (int)$c['due_day'] ?>. <?= $this->e($c['service_description']) ?></p>
            <?php endif; ?>

            <h3 id="pedidos" style="margin-top:16px">Notas fiscais da Connect</h3>
            <?php if ($canCompany): ?><p><a href="<?= $this->e($notesUrl . '?' . http_build_query(['busca' => $e['condominium_name']])) ?>">Emitir, conferir ou cancelar em Minha empresa › Nota fiscal</a></p><?php endif; ?>
            <?php if ($feesRequests === []): ?>
                <p class="erp-muted">Nenhum pedido de nota ainda.</p>
            <?php else: ?>
                <div class="erp-table-wrap" role="region" aria-labelledby="pedidos" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Competência</th><th scope="col" class="is-num">Valor</th><th scope="col">Situação</th></tr></thead>
                    <tbody><?php foreach ($feesRequests as $q): ?><tr>
                        <td><?= $this->e($q['competence']) ?><br><span class="erp-muted">pedida em <?= $this->e($day($q['requested_at'])) ?></span></td>
                        <td class="is-num erp-nowrap"><?= $this->e($brl($q['amount_cents'])) ?></td>
                        <td><span class="erp-badge erp-badge--<?= $tones[$q['status']] ?? 'plain' ?>"><?= $this->e(ManagementFees::REQUEST_STATUSES[$q['status']] ?? $q['status']) ?></span><?php if (($q['origin'] ?? 'manual') === 'monthly'): ?> <span class="erp-muted">automática</span><?php endif; ?>
                            <?php if (!empty($q['nfse_number'])): ?><br><span class="erp-muted">Nº <?= $this->e((string)$q['nfse_number']) ?><?= ($q['environment'] ?? 'restricted') !== 'production' ? ' (teste)' : '' ?></span><?php endif; ?>
                            <?php if (!empty($q['cancel_reason'])): ?><br><span class="erp-muted"><?= $this->e((string)$q['cancel_reason']) ?></span><?php elseif (!empty($q['message']) && $q['status'] !== 'issued'): ?><br><span class="erp-muted"><?= $this->e((string)$q['message']) ?></span><?php endif; ?></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </aside>
    <?php endif; ?>
</div>

<?php endif; ?>

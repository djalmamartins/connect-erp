<?php
/**
 * Honorários (CN-008, ADR 0402): contrato de administração da Connect com cada condomínio do escopo, total
 * mensal dos contratos ativos e, na competência escolhida, o pedido da nota fiscal (NFS-e). ?editar={id}
 * abre o contrato para editar e o histórico de pedidos. Gravar, pedir e cancelar são POST com CSRF
 * (ManagementFeeScreens). Sem a chave nfse.enabled ligada, o botão "Solicitar nota" não aparece.
 * ADR 0808: a nota sai pela NFS-e Nacional com o certificado A1 da Connect (Emitir agora ou sozinha todo mês) e o
 * quadro "Nota fiscal da Connect" (dados fiscais e certificado) aparece só para o Administrador global.
 * @var array $currentPage @var ?array $fees @var string $feesCompetence @var ?array $feesEditing
 * @var list<array> $feesRequests @var ?string $feesError @var bool $canManage @var ?array $company @var bool $canCompany
 */
use Source\Services\Erp\ManagementFees;
use Source\Services\Erp\Nfse\CompanyDpsXml;

$this->layout('default');
$route = erp_url($currentPage['route']);
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$day = static fn (?string $v): string => $v ? date('d/m/Y', (int)strtotime($v)) : '—';
$tones = ['active' => 'success', 'suspended' => 'warning', 'ended' => 'plain', 'requested' => 'info', 'blocked' => 'warning', 'issued' => 'success', 'rejected' => 'danger', 'failed' => 'warning', 'cancelled' => 'plain'];
$sendable = ['requested', 'blocked', 'failed', 'rejected'];
$company = $company ?? null;
$canCompany = (bool)($canCompany ?? false);
$production = ($company['environment'] ?? 'restricted') === 'production';
$enabled = (bool)($fees['nfse_enabled'] ?? false);
$rows = $fees['rows'] ?? [];

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'O valor mensal que cada condomínio paga à Connect pela administração. Daqui você acompanha o total do mês e emite a nota fiscal da Connect para cada condomínio, pela NFS-e Nacional.',
    'pageActions' => '',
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
    . ($company !== null && $company['missing'] !== [] ? ' Para a nota da Connect sair, falta: ' . $this->e(implode('; ', $company['missing'])) . '.' : '')
    : 'Nenhuma nota é pedida nem emitida. O Administrador global liga em Studio › Configurações › Modo de teste.' ?>
    A nota da Connect sai pelo Emissor Nacional (NFS-e Nacional): em Conselheiro Lafaiete, desde 1º/11/2026, a empresa do Simples não emite mais pelo sistema da prefeitura.</div></div>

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
                        <?php if ($canManage && $enabled && $c !== null && $c['status'] === 'active' && $r['billable'] && $r['request'] === null): ?>
                            <form method="post" action="<?= $this->e($route . '/' . $id . '/nota') ?>" data-erp-confirm="Solicitar a nota de <?= $this->e($feesCompetence) ?> de <?= $this->e($r['condominium_name']) ?> no valor de <?= $this->e($brl($c['monthly_fee_cents'])) ?>?" data-confirm-undo="sim" data-confirm-undo-text="Enquanto a nota não for emitida, dá para cancelar o pedido."><?= csrf_input() ?><input type="hidden" name="competence" value="<?= $this->e($feesCompetence) ?>"><button type="submit" class="erp-btn erp-btn--sm erp-btn--primary">Solicitar nota</button></form>
                        <?php endif; ?>
                        <?php if ($canManage && $enabled && $r['request'] !== null && in_array($r['request']['status'], $sendable, true)): ?>
                            <form method="post" action="<?= $this->e($route . '/pedidos/' . (int)$r['request']['id'] . '/emitir') ?>" data-erp-confirm="Enviar agora a nota de <?= $this->e($feesCompetence) ?> de <?= $this->e($r['condominium_name']) ?> para a Receita?" data-confirm-undo="nao" data-confirm-undo-text="Nota autorizada só se cancela na Receita (Emissor Nacional)."><?= csrf_input() ?><button type="submit" class="erp-btn erp-btn--sm erp-btn--primary">Emitir agora</button></form>
                        <?php endif; ?>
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

            <h3 id="pedidos" style="margin-top:16px">Pedidos de nota</h3>
            <?php if ($feesRequests === []): ?>
                <p class="erp-muted">Nenhum pedido de nota ainda.</p>
            <?php else: ?>
                <div class="erp-table-wrap" role="region" aria-labelledby="pedidos" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Competência</th><th scope="col" class="is-num">Valor</th><th scope="col">Situação</th><th scope="col" class="is-num">Ações</th></tr></thead>
                    <tbody><?php foreach ($feesRequests as $q): ?><tr>
                        <td><?= $this->e($q['competence']) ?><br><span class="erp-muted">pedida em <?= $this->e($day($q['requested_at'])) ?></span></td>
                        <td class="is-num erp-nowrap"><?= $this->e($brl($q['amount_cents'])) ?></td>
                        <td><span class="erp-badge erp-badge--<?= $tones[$q['status']] ?? 'plain' ?>"><?= $this->e(ManagementFees::REQUEST_STATUSES[$q['status']] ?? $q['status']) ?></span><?php if (($q['origin'] ?? 'manual') === 'monthly'): ?> <span class="erp-muted">automática</span><?php endif; ?>
                            <?php if (!empty($q['nfse_number'])): ?><br><span class="erp-muted">Nº <?= $this->e((string)$q['nfse_number']) ?><?= ($q['environment'] ?? 'restricted') !== 'production' ? ' (teste)' : '' ?></span><?php endif; ?>
                            <?php if (!empty($q['cancel_reason'])): ?><br><span class="erp-muted"><?= $this->e((string)$q['cancel_reason']) ?></span><?php elseif (!empty($q['message']) && $q['status'] !== 'issued'): ?><br><span class="erp-muted"><?= $this->e((string)$q['message']) ?></span><?php endif; ?></td>
                        <td class="is-num"><div class="erp-table__actions">
                            <?php if ($q['status'] === 'issued'): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '/pedidos/' . (int)$q['id'] . '/xml') ?>" aria-label="Baixar o XML da nota de <?= $this->e($q['competence']) ?>">XML</a><?php endif; ?>
                            <?php if (in_array($q['status'], $sendable, true)): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '/pedidos/' . (int)$q['id'] . '/dps') ?>" aria-label="Conferir o XML que vai para a Receita, competência <?= $this->e($q['competence']) ?>">Conferir</a><?php endif; ?>
                            <?php if ($canManage && $enabled && in_array($q['status'], $sendable, true)): ?>
                            <form method="post" action="<?= $this->e($route . '/pedidos/' . (int)$q['id'] . '/emitir') ?>" data-erp-confirm="Enviar agora a nota de <?= $this->e($q['competence']) ?> para a Receita?" data-confirm-undo="nao" data-confirm-undo-text="Nota autorizada só se cancela na Receita (Emissor Nacional)."><?= csrf_input() ?><input type="hidden" name="back" value="<?= $cid ?>"><button type="submit" class="erp-btn erp-btn--sm erp-btn--primary"><?= $q['status'] === 'requested' ? 'Emitir agora' : 'Tentar de novo' ?></button></form>
                            <?php endif; ?>
                        </div><?php if ($canManage && in_array($q['status'], $sendable, true)): ?>
                            <form method="post" action="<?= $this->e($route . '/pedidos/' . (int)$q['id'] . '/cancelar') ?>" class="erp-table__actions" data-erp-confirm="Cancelar o pedido de nota de <?= $this->e($q['competence']) ?>?" data-confirm-undo="nao" data-confirm-undo-text="Para pedir de novo, faça outro pedido de nota."><?= csrf_input() ?><input type="hidden" name="back" value="<?= $cid ?>"><label class="erp-sr-only" for="reason-<?= (int)$q['id'] ?>">Motivo</label><input class="erp-input" id="reason-<?= (int)$q['id'] ?>" name="reason" required minlength="3" maxlength="255" placeholder="Motivo"><button type="submit" class="erp-btn erp-btn--sm">Cancelar</button></form>
                        <?php endif; ?></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </aside>
    <?php endif; ?>
</div>

<?php if ($canCompany && $company !== null): $co = $company; $cert = $co['certificate']; ?>
<section class="erp-card" id="nota-connect" tabindex="-1" style="margin-top:16px" aria-labelledby="company-nfse-title">
    <div class="erp-card__head"><div><h2 id="company-nfse-title">Nota fiscal da Connect</h2><p>Dados da Connect como prestadora e o certificado A1 que assina as notas dos honorários. Só o Administrador global vê este quadro.</p></div></div>
    <div class="erp-alert erp-alert--info" role="note"><?= $icon('info') ?><div>
        <strong>CNPJ:</strong> <?= $this->e($co['provider_cnpj'] ?? 'não cadastrado') ?><?= $co['provider_name'] ? ' · ' . $this->e($co['provider_name']) : '' ?>. O CNPJ e a razão social vêm de Studio › Configurações.
        <?php if ($co['missing'] !== []): ?><br><strong>Falta para emitir:</strong> <?= $this->e(implode('; ', $co['missing'])) ?>.<?php else: ?><br><strong>Tudo pronto para emitir.</strong><?php endif; ?>
    </div></div>
    <form method="post" action="<?= $this->e($route . '/connect/dados') ?>" class="erp-form" style="margin-top:12px">
        <?= csrf_input() ?>
        <div class="erp-form__grid">
            <div class="erp-field"><label for="co-im">Inscrição municipal (Conselheiro Lafaiete)</label><input class="erp-input" id="co-im" name="municipal_registration" maxlength="15" value="<?= $this->e((string)($co['municipal_registration'] ?? '')) ?>"></div>
            <div class="erp-field"><label for="co-regime">Regime tributário</label><select class="erp-select" id="co-regime" name="tax_regime"><option value="">Escolha</option><?php foreach (CompanyDpsXml::REGIMES as $key => $label): ?><option value="<?= $key ?>"<?= $co['tax_regime'] === $key ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
            <div class="erp-field"><label for="co-sn">Alíquota do Simples (%, opcional)</label><input class="erp-input" id="co-sn" name="simples_rate" inputmode="decimal" placeholder="6,00" value="<?= $this->e($co['simples_rate'] !== null ? str_replace('.', ',', (string)$co['simples_rate']) : '') ?>"></div>
            <div class="erp-field"><label for="co-iss">Alíquota do ISS (%, opcional)</label><input class="erp-input" id="co-iss" name="iss_rate" inputmode="decimal" placeholder="2,00" value="<?= $this->e($co['iss_rate'] !== null ? str_replace('.', ',', (string)$co['iss_rate']) : '') ?>"></div>
            <div class="erp-field"><label for="co-city">Código IBGE do município</label><input class="erp-input" id="co-city" name="city_code" inputmode="numeric" maxlength="7" required value="<?= $this->e($co['city_code']) ?>"></div>
            <div class="erp-field"><label for="co-service">Código do serviço (cTribNac)</label><input class="erp-input" id="co-service" name="service_code" inputmode="numeric" maxlength="6" required value="<?= $this->e($co['service_code']) ?>"></div>
            <div class="erp-field"><label for="co-nbs">Código NBS (opcional)</label><input class="erp-input" id="co-nbs" name="nbs_code" inputmode="numeric" maxlength="9" value="<?= $this->e((string)($co['nbs_code'] ?? '')) ?>"></div>
            <div class="erp-field"><label for="co-series">Série da DPS</label><input class="erp-input" id="co-series" name="dps_series" inputmode="numeric" maxlength="5" required value="<?= $this->e($co['dps_series']) ?>"></div>
            <div class="erp-field"><label for="co-op">cIndOp (IBS/CBS, opcional)</label><input class="erp-input" id="co-op" name="operation_code" inputmode="numeric" maxlength="6" value="<?= $this->e((string)($co['operation_code'] ?? '')) ?>"></div>
            <div class="erp-field"><label for="co-cst">CST (IBS/CBS, opcional)</label><input class="erp-input" id="co-cst" name="cst" inputmode="numeric" maxlength="3" value="<?= $this->e((string)($co['cst'] ?? '')) ?>"></div>
            <div class="erp-field"><label for="co-class">cClassTrib (IBS/CBS, opcional)</label><input class="erp-input" id="co-class" name="class_code" inputmode="numeric" maxlength="6" value="<?= $this->e((string)($co['class_code'] ?? '')) ?>"></div>
            <div class="erp-field"><label for="co-day">Dia de emitir todo mês</label><input class="erp-input" type="number" id="co-day" name="issue_day" min="1" max="28" required value="<?= (int)$co['issue_day'] ?>"></div>
        </div>
        <div class="erp-field"><label class="erp-check"><input type="checkbox" name="monthly_enabled" value="1"<?= $co['monthly_enabled'] ? ' checked' : '' ?>> Emitir sozinha todo mês a nota de cada condomínio com contrato ativo</label></div>
        <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar dados da nota</button></div>
    </form>

    <h3 style="margin-top:16px">Certificado digital A1 da Connect</h3>
    <?php if ($cert !== null): $certTone = ['valid' => 'success', 'expiring' => 'warning', 'expired' => 'danger'][$cert['state']]; ?>
        <div class="erp-alert erp-alert--<?= $certTone ?>" data-company-certificate="<?= $this->e($cert['state']) ?>"><?= $icon($cert['state'] === 'valid' ? 'lock' : 'alert') ?><div>
            <strong><?= $this->e($cert['holder_name']) ?></strong> · CNPJ <?= $this->e((string)$cert['holder_document']) ?> · válido até <?= $this->e($day($cert['expires_on'])) ?><?= $cert['state'] !== 'valid' ? ($cert['days_left'] < 0 ? ' (vencido)' : ' (faltam ' . (int)$cert['days_left'] . ' dias)') : '' ?>
        </div></div>
    <?php else: ?>
        <p class="erp-muted">Ainda sem certificado. Envie o e-CNPJ A1 da Connect (arquivo .pfx ou .p12 e a senha).</p>
    <?php endif; ?>
    <form method="post" action="<?= $this->e($route . '/connect/certificado') ?>" enctype="multipart/form-data" class="erp-form">
        <?= csrf_input() ?>
        <div class="erp-form__grid">
            <div class="erp-field"><label for="co-cert">Arquivo do certificado (.pfx ou .p12)</label><input class="erp-input" type="file" id="co-cert" name="certificate" accept=".pfx,.p12" required></div>
            <div class="erp-field"><label for="co-pass">Senha do certificado</label><input class="erp-input" type="password" id="co-pass" name="password" autocomplete="off" required></div>
        </div>
        <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $cert === null ? 'Enviar certificado' : 'Trocar certificado' ?></button></div>
    </form>
    <?php if ($cert !== null): ?>
        <form method="post" action="<?= $this->e($route . '/connect/certificado/remover') ?>" data-erp-confirm="Remover o certificado da Connect? As notas dos honorários param até enviar outro." data-confirm-undo="nao" data-confirm-undo-text="Para voltar, envie o certificado de novo."><?= csrf_input() ?><button type="submit" class="erp-btn erp-btn--sm">Remover certificado</button></form>
    <?php endif; ?>
    <div class="erp-alert" role="note" style="margin-top:12px"><?= $icon('shield') ?><div>O certificado fica cifrado no sistema e nunca volta para a tela. Guarde uma cópia e a senha com a Connect.</div></div>
</section>
<?php endif; ?>
<?php endif; ?>

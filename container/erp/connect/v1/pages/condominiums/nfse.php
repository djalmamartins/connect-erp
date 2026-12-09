<?php
/**
 * Condomínios › Nota fiscal (CN-024, ADR 0764): situação fiscal, conta dos 80%, certificado A1 e notas do condomínio da
 * barra superior. Sem condomínio escolhido, a lista do escopo com a situação de cada um. Gravar, enviar o certificado e
 * emitir são POST com CSRF (NfseScreens). O arquivo e a senha do certificado nunca voltam para a tela.
 * @var array $currentPage @var ?array $nfse @var ?string $nfseError @var bool $canManage
 */
use Source\Services\Erp\Nfse\CondominiumNfse;
use Source\Services\Erp\Nfse\NfseProfiles;

$this->layout('default');
$route = erp_url($currentPage['route']);
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$day = static fn (?string $v): string => $v ? date('d/m/Y', (int)strtotime($v)) : '—';
$pct = static fn (?float $v): string => $v === null ? '—' : number_format($v, 1, ',', '.') . '%';
$levelTone = ['below' => 'danger', 'near' => 'warning', 'ok' => 'success', 'empty' => 'plain'];
$levelText = ['below' => 'Abaixo de 80%', 'near' => 'Perto de 80%', 'ok' => 'Acima de 85%', 'empty' => 'Sem receita no período'];
$statusTone = ['waiting' => 'info', 'pending' => 'info', 'blocked' => 'warning', 'issued' => 'success', 'rejected' => 'danger', 'failed' => 'warning', 'cancelled' => 'plain'];
$certTone = ['valid' => 'success', 'expiring' => 'warning', 'expired' => 'danger'];

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Situação fiscal de cada condomínio, a conta dos 80%, o certificado digital A1 e as notas fiscais (NFS-e) emitidas para quem paga a taxa.',
    'pageActions' => '',
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>"><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($nfseError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($nfseError) ?></div></div>
<?php endif; ?>

<?php if ($nfse === null): ?>
    <?php if ($nfseError === null): ?><section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('receipt') ?></span><strong>Nota fiscal indisponível</strong><p>Sem conexão com o banco de dados, a situação fiscal não pode ser lida.</p></div></section><?php endif; ?>
<?php else: $production = $nfse['environment'] === 'production'; ?>
<div class="erp-alert<?= $nfse['enabled'] ? ($production ? ' erp-alert--success' : ' erp-alert--warning') : '' ?>" role="note" data-nfse-enabled="<?= $nfse['enabled'] ? '1' : '0' ?>" data-nfse-environment="<?= $this->e($nfse['environment']) ?>"><?= $icon($nfse['enabled'] ? 'check' : 'info') ?><div>
    <strong>Notas fiscais <?= $nfse['enabled'] ? 'ligadas' : 'desligadas' ?><?= $nfse['enabled'] ? ($production ? ', em produção.' : ', em teste (produção restrita da Receita).') : '.' ?></strong>
    <?= $nfse['enabled'] ? ($production ? 'As notas emitidas valem de verdade.' : 'As notas vão para o ambiente de teste da Receita e não têm valor fiscal. O pagador recebe o e-mail marcado como teste (e, no laboratório, só a caixa de teste recebe).')
        : 'Nenhuma nota sai. O Admin global liga em Studio › Configurações › Modo de teste.' ?>
    Desde 27/11/2026 a Receita e o CGIBS esclareceram que só emite nota o condomínio que optou pelo regime regular ou cujas taxas ficaram abaixo de 80% da receita.
</div></div>

<?php $residentsOn = (bool)($nfse['residents_enabled'] ?? false); ?>
<section class="erp-card" style="margin-top:16px" aria-labelledby="nfse-residents-title" data-nfse-residents="<?= $residentsOn ? '1' : '0' ?>">
    <div class="erp-card__head">
        <div><h2 id="nfse-residents-title">Nota para moradores: <?= $residentsOn ? 'ligada' : 'desligada' ?></h2>
            <p>Nota do condomínio para proprietários e inquilinos. <?= $residentsOn
                ? 'Sai só nos condomínios em "Regime regular". Desligue para que nenhuma nota saia para morador.'
                : 'Nenhuma nota sai para proprietários e inquilinos, em nenhum condomínio, mesmo com a situação fiscal preenchida.' ?></p></div>
        <?php if ($canManage): ?>
        <form method="post" action="<?= $this->e($route . '/moradores') ?>" data-erp-confirm="<?= $residentsOn ? 'Desligar a nota para moradores? Nenhuma nota sai para proprietários e inquilinos.' : 'Ligar a nota para moradores? Ela só é devida no condomínio que optou pelo regime regular do IBS/CBS. Confira com o contador antes.' ?>" data-confirm-undo="sim" data-confirm-undo-text="Dá para mudar de novo aqui mesmo.">
            <?= csrf_input() ?><input type="hidden" name="on" value="<?= $residentsOn ? '0' : '1' ?>">
            <button type="submit" class="erp-btn<?= $residentsOn ? '' : ' erp-btn--primary' ?>" aria-pressed="<?= $residentsOn ? 'true' : 'false' ?>"><?= $residentsOn ? 'Desligar' : 'Ligar' ?></button>
        </form>
        <?php endif; ?>
    </div>
    <p class="erp-muted">Quando é devida: só quando o condomínio optou pelo regime regular do IBS/CBS (aí todas as cobranças têm nota, inclusive as taxas). Com as taxas abaixo de 80% da receita, a nota é só das outras receitas (aluguel de loja, antena, propaganda), para quem aluga, e não para o morador. Nos demais casos, nenhuma nota (LC 214/2025, art. 26; Receita e CGIBS, 27/11/2026).</p>
</section>

<?php if ($nfse['condominium'] === null): $list = $nfse['list']; ?>
<section class="erp-card" style="margin-top:16px" aria-labelledby="nfse-list-title">
    <div class="erp-card__head"><div><h2 id="nfse-list-title">Condomínios</h2><p>Escolha um condomínio na barra de cima, ou clique em Abrir, para ver o certificado e as notas.</p></div></div>
    <?php if ($list === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('building') ?></span><strong>Nenhum condomínio no seu escopo</strong><p>Os condomínios que você administra aparecem aqui.</p></div>
    <?php else: ?>
    <div class="erp-table-wrap" role="region" aria-labelledby="nfse-list-title" tabindex="0"><table class="erp-table">
        <thead><tr><th scope="col">Condomínio</th><th scope="col">Situação fiscal</th><th scope="col" class="is-num">Taxas na receita (12 meses)</th><th scope="col">Certificado A1</th><th scope="col" class="is-num">Ações</th></tr></thead>
        <tbody><?php foreach ($list as $row): $s = $row['share']; $c = $row['certificate']; ?><tr data-nfse-share="<?= $this->e($s['level']) ?>">
            <td><strong><?= $this->e($row['name']) ?></strong></td>
            <td><?= $this->e(NfseProfiles::SHORT[$row['profile']['situation']]) ?></td>
            <td class="is-num erp-nowrap"><?= $this->e($pct($s['percent'])) ?> <span class="erp-badge erp-badge--<?= $levelTone[$s['level']] ?>"><?= $this->e($levelText[$s['level']]) ?></span></td>
            <td><?= $c === null ? '<span class="erp-muted">Sem certificado</span>' : '<span class="erp-badge erp-badge--' . $certTone[$c['state']] . '">até ' . $this->e($day($c['expires_on'])) . '</span>' ?></td>
            <td class="is-num"><a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '?condominio=' . (int)$row['id']) ?>" aria-label="Abrir a nota fiscal de <?= $this->e($row['name']) ?>">Abrir</a></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php else: $condo = $nfse['condominium']; $cid = (int)$condo['id']; $p = $condo['profile']; $s = $condo['share']; $cert = $condo['certificate']; ?>

<div class="erp-grid erp-grid--main" style="margin-top:16px">
<section class="erp-card" aria-labelledby="nfse-share-title" data-nfse-share="<?= $this->e($s['level']) ?>">
    <div class="erp-card__head"><div><h2 id="nfse-share-title">Taxas na receita</h2><p>Receitas pagas de <?= $this->e($day($s['from'])) ?> a <?= $this->e($day($s['to'])) ?>: o que veio das unidades (taxas e demais valores dos condôminos) sobre todas as receitas.</p></div>
        <span class="erp-badge erp-badge--<?= $levelTone[$s['level']] ?>"><?= $this->e($levelText[$s['level']]) ?></span></div>
    <p style="font-size:2rem;font-weight:700;margin:4px 0"><?= $this->e($pct($s['percent'])) ?></p>
    <div aria-hidden="true" style="position:relative;height:10px;border-radius:6px;background:var(--erp-border,#e3e7e5);overflow:visible;margin:6px 0 4px">
        <div style="height:10px;border-radius:6px;width:<?= max(0, min(100, (float)($s['percent'] ?? 0))) ?>%;background:var(--erp-<?= $s['level'] === 'below' ? 'danger' : ($s['level'] === 'near' ? 'warning' : 'success') ?>,#2e7d5b)"></div>
        <span style="position:absolute;left:80%;top:-4px;height:18px;border-left:2px dashed #333" title="Limite de 80%"></span>
    </div>
    <p class="erp-muted" style="margin:0 0 10px">A linha tracejada é o limite de 80%. Abaixo dela (menos de 80%; exatamente 80% não conta) o condomínio passa a emitir nota das outras receitas.</p>
    <?php $this->insert('components/cards/kpi', ['kpi' => ['label' => 'Das unidades (taxas)', 'value' => $brl((int)$s['unit_cents']), 'meta' => 'Outras receitas: ' . $brl((int)$s['other_cents']) . ' · Total: ' . $brl((int)$s['total_cents']), 'icon' => 'wallet', 'tone' => '', 'trend' => null]]); ?>
    <p class="erp-muted" style="margin-top:10px">É um termômetro para a equipe e o contador. O sistema avisa no sininho quando fica abaixo de 85% e quando passa abaixo de 80%. A situação fiscal ao lado é quem decide se o condomínio emite.</p>
</section>

<section class="erp-card" aria-labelledby="nfse-profile-title" id="situacao">
    <div class="erp-card__head"><div><h2 id="nfse-profile-title">Situação fiscal</h2><p><?= $p['saved'] ? 'Atualizada em ' . $this->e($day($p['updated_at'])) . '.' : 'Ainda não gravada: o condomínio está como não obrigado.' ?></p></div></div>
    <?php if ($canManage): ?>
    <form method="post" action="<?= $this->e($route . '/' . $cid . '/situacao') ?>" class="erp-form">
        <?= csrf_input() ?>
        <fieldset class="erp-field"><legend>O condomínio emite nota?</legend>
            <?php foreach (NfseProfiles::SITUATIONS as $key => $label): ?>
                <label style="display:flex;gap:8px;align-items:flex-start;margin:4px 0"><input type="radio" name="situation" value="<?= $key ?>"<?= $p['situation'] === $key ? ' checked' : '' ?> required> <span><?= $this->e($label) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <div class="erp-form__grid">
            <div class="erp-field"><label for="nf-start">Notas dos pagamentos a partir de</label><input class="erp-input" type="date" id="nf-start" name="starts_on" required value="<?= $this->e($p['starts_on']) ?>"></div>
            <div class="erp-field"><label for="nf-moment">Quando a nota sai</label><select class="erp-select" id="nf-moment" name="issue_moment"><?php foreach (NfseProfiles::MOMENTS as $key => $label): ?><option value="<?= $key ?>"<?= $p['issue_moment'] === $key ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
            <div class="erp-field"><label for="nf-city">Código IBGE do município</label><input class="erp-input" id="nf-city" name="city_code" inputmode="numeric" maxlength="7" placeholder="3106200" value="<?= $this->e((string)$p['city_code']) ?>"><span class="erp-field__hint">Belo Horizonte = 3106200</span></div>
            <div class="erp-field"><label for="nf-series">Série da DPS</label><input class="erp-input" id="nf-series" name="dps_series" inputmode="numeric" maxlength="5" value="<?= $this->e(ltrim($p['dps_series'], '0') ?: '1') ?>"><span class="erp-field__hint">Próximo número: <?= (int)$p['next_dps_number'] ?></span></div>
        </div>
        <p class="erp-muted" style="margin:8px 0 4px"><strong>Dados do contador</strong> (vêm das tabelas da Receita; sem eles a nota fica parada com o aviso do que falta):</p>
        <div class="erp-form__grid">
            <div class="erp-field"><label for="nf-op">cIndOp</label><input class="erp-input" id="nf-op" name="operation_code" inputmode="numeric" maxlength="6" value="<?= $this->e((string)$p['operation_code']) ?>"></div>
            <div class="erp-field"><label for="nf-cst">CST do IBS/CBS</label><input class="erp-input" id="nf-cst" name="cst" inputmode="numeric" maxlength="3" value="<?= $this->e((string)$p['cst']) ?>"></div>
            <div class="erp-field"><label for="nf-class">cClassTrib</label><input class="erp-input" id="nf-class" name="class_code" inputmode="numeric" maxlength="6" value="<?= $this->e((string)$p['class_code']) ?>"></div>
            <div class="erp-field"><label for="nf-nbs">NBS (opcional)</label><input class="erp-input" id="nf-nbs" name="nbs_code" inputmode="numeric" maxlength="9" value="<?= $this->e((string)$p['nbs_code']) ?>"></div>
        </div>
        <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar situação fiscal</button></div>
    </form>
    <?php else: ?>
        <p><strong><?= $this->e(NfseProfiles::SHORT[$p['situation']]) ?></strong>. <?= $this->e(NfseProfiles::SITUATIONS[$p['situation']]) ?></p>
    <?php endif; ?>
    <?php if ($p['situation'] === 'below_80'): ?>
        <div class="erp-alert erp-alert--warning" role="note"><?= $icon('info') ?><div>Neste caso as taxas continuam sem nota. A nota é das outras receitas (aluguel de loja, antena, propaganda), que têm outro código de serviço: por enquanto emita essas pelo Emissor Nacional (gov.br/nfse) com o mesmo certificado.</div></div>
    <?php endif; ?>
</section>
</div>

<section class="erp-card" style="margin-top:16px" aria-labelledby="nfse-cert-title" id="certificado">
    <div class="erp-card__head"><div><h2 id="nfse-cert-title">Certificado digital A1</h2><p>O e-CNPJ do condomínio, usado para assinar e enviar as notas à Receita.</p></div></div>
    <div class="erp-alert erp-alert--info" role="note"><?= $icon('info') ?><div><strong>Como funciona.</strong> O certificado fica guardado cifrado no sistema e permite emitir as notas deste condomínio de qualquer computador. Extensões aceitas: pfx e p12. O CNPJ do certificado precisa ser o do condomínio.</div></div>
    <?php if ($cert !== null): $tone = $certTone[$cert['state']]; ?>
        <div class="erp-alert erp-alert--<?= $tone ?>" data-nfse-certificate="<?= $this->e($cert['state']) ?>" style="align-items:center"><?= $icon($cert['state'] === 'valid' ? 'lock' : 'alert') ?><div>
            <strong style="font-size:1.1em"><?= $cert['state'] === 'expired' ? 'Certificado vencido em ' : 'Certificado válido até ' ?><?= $this->e($day($cert['expires_on'])) ?></strong><?= $cert['state'] === 'expiring' ? ' · faltam ' . (int)$cert['days_left'] . ' dias' : '' ?><br>
            Titular: <?= $this->e($cert['holder_name']) ?><br>
            CNPJ: <?= $this->e((string)($cert['holder_document'] ?? 'não informado no certificado')) ?><br>
            Emitido por: <?= $this->e((string)($cert['issuer_name'] ?? '—')) ?> · válido desde <?= $this->e($day($cert['valid_from'])) ?><?= $cert['serial_hint'] ? ' · série ' . $this->e($cert['serial_hint']) : '' ?><br>
            <span class="erp-muted">Enviado ou trocado em <?= $this->e($day($cert['updated_at'])) ?>.</span>
        </div></div>
    <?php else: ?>
        <div class="erp-empty" data-nfse-certificate="none"><span class="erp-empty__icon"><?= $icon('lock') ?></span><strong>Sem certificado</strong><p>Envie o A1 do condomínio para as notas poderem sair.</p></div>
    <?php endif; ?>
    <?php if ($canManage): ?>
        <details<?= $cert === null ? ' open' : '' ?> style="margin-top:12px"><summary class="erp-btn erp-btn--sm<?= $cert === null ? ' erp-btn--primary' : '' ?>" style="display:inline-flex"><?= $cert === null ? 'Enviar certificado' : 'Trocar certificado' ?></summary>
            <form method="post" action="<?= $this->e($route . '/' . $cid . '/certificado') ?>" enctype="multipart/form-data" class="erp-form" style="margin-top:12px" autocomplete="off">
                <?= csrf_input() ?>
                <div class="erp-form__grid">
                    <div class="erp-field"><label for="nf-cert">Arquivo do certificado (.pfx ou .p12)</label><input class="erp-input" type="file" id="nf-cert" name="certificate" accept=".pfx,.p12,application/x-pkcs12" data-max-bytes="65536" required></div>
                    <div class="erp-field"><label for="nf-pass">Senha do certificado</label><input class="erp-input" type="password" id="nf-pass" name="password" autocomplete="new-password" required><span class="erp-field__hint">Fornecida pela certificadora. O sistema não mostra nem recupera a senha.</span></div>
                </div>
                <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar</button></div>
            </form>
        </details>
        <?php if ($cert !== null): ?>
            <form method="post" action="<?= $this->e($route . '/' . $cid . '/certificado/remover') ?>" style="display:inline-block;margin-top:8px" data-erp-confirm="Remover o certificado de <?= $this->e($condo['name']) ?>? As notas deste condomínio param até enviar outro." data-confirm-undo="nao" data-confirm-undo-text="Para voltar, envie o certificado de novo." data-confirm-tone="danger"><?= csrf_input() ?><button type="submit" class="erp-btn erp-btn--sm">Remover certificado</button></form>
        <?php endif; ?>
    <?php endif; ?>
    <div class="erp-alert" role="note" style="margin-top:12px"><?= $icon('shield') ?><div><strong>Atenção.</strong> Guarde uma cópia do certificado e a senha com o síndico ou a administração: o sistema não devolve o arquivo nem a senha (por segurança não existe "exportar certificado").</div></div>
</section>

<section class="erp-card" style="margin-top:16px" aria-labelledby="nfse-docs-title" id="notas">
    <div class="erp-card__head"><div><h2 id="nfse-docs-title">Notas do condomínio</h2><p>Uma nota por boleto pago, para quem pagou (o proprietário ou o inquilino). Emitidas: <?= (int)$condo['counts']['issued'] ?> · paradas por falta de dado: <?= (int)$condo['counts']['blocked'] ?> · recusadas: <?= (int)$condo['counts']['rejected'] ?>.</p></div></div>
    <?php if ($condo['documents'] === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('receipt') ?></span><strong>Nenhuma nota ainda</strong><p><?= $p['situation'] === 'regular_opt_in' ? 'As notas aparecem aqui quando os boletos forem pagos, a partir de ' . $this->e($day($p['starts_on'])) . '.' : 'Este condomínio não emite nota das taxas na situação fiscal atual.' ?></p></div>
    <?php else: ?>
    <div class="erp-table-wrap" role="region" aria-labelledby="nfse-docs-title" tabindex="0"><table class="erp-table">
        <thead><tr><th scope="col">Pago em</th><th scope="col">Unidade</th><th scope="col">Tomador</th><th scope="col" class="is-num">Valor</th><th scope="col">Situação</th><th scope="col">Nota</th><th scope="col" class="is-num">Ações</th></tr></thead>
        <tbody><?php foreach ($condo['documents'] as $d): ?><tr data-nfse-status="<?= $this->e($d['status']) ?>">
            <td class="erp-nowrap"><?= $this->e($day($d['paid_on'])) ?></td>
            <td><?= $this->e($d['unit_label']) ?></td>
            <td><?= $this->e((string)($d['taker_name'] ?? '—')) ?><?php if ($d['taker_document']): ?><br><span class="erp-muted"><?= $this->e($d['taker_document']) ?></span><?php endif; ?></td>
            <td class="is-num erp-nowrap"><?= $this->e($brl($d['amount_cents'])) ?></td>
            <td><span class="erp-badge erp-badge--<?= $statusTone[$d['status']] ?? 'plain' ?>"><?= $this->e($d['status_label']) ?></span><?= $d['environment'] !== 'production' ? ' <span class="erp-badge erp-badge--plain">teste</span>' : '' ?><?php if ($d['message']): ?><br><span class="erp-muted"><?= $this->e($d['message']) ?></span><?php endif; ?></td>
            <td><?php if ($d['status'] === 'issued'): ?>Nº <?= $this->e((string)($d['nfse_number'] ?? '—')) ?><br><span class="erp-muted" style="word-break:break-all"><?= $this->e((string)$d['access_key']) ?></span><?= $d['emailed'] ? '<br><span class="erp-muted">e-mail ao pagador na fila</span>' : '' ?><?php elseif ($d['dps']): ?><span class="erp-muted">DPS <?= $this->e($d['dps']) ?></span><?php else: ?>—<?php endif; ?></td>
            <td class="is-num"><div class="erp-table__actions">
                <?php if ($d['status'] === 'issued'): ?>
                    <a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '/notas/' . (int)$d['id'] . '/xml') ?>">Baixar XML</a>
                <?php else: ?>
                    <a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '/notas/' . (int)$d['id'] . '/dps') ?>" title="O XML que vai para a Receita, sem a assinatura">Ver DPS</a>
                <?php endif; ?>
                <?php if ($canManage && in_array($d['status'], ['waiting', 'rejected', 'failed', 'blocked'], true)): ?>
                    <form method="post" action="<?= $this->e($route . '/notas/' . (int)$d['id'] . '/emitir') ?>"><?= csrf_input() ?><button type="submit" class="erp-btn erp-btn--sm erp-btn--primary"><?= $d['status'] === 'waiting' ? 'Emitir' : 'Tentar de novo' ?></button></form>
                <?php endif; ?>
            </div></td>
        </tr><?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php endif; ?>

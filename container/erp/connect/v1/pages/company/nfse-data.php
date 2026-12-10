<?php
/**
 * Minha empresa › Dados fiscais (CN-031, ADR 0811): inscrição municipal, regime, alíquotas, códigos da nota, série e
 * "Emitir sozinha todo mês". Gravar é POST com CSRF (CompanyNfseScreens::saveData).
 * @var array $currentPage @var ?array $company @var ?string $companyError @var bool $canManage
 */
use Source\Controllers\Erp\Connect\CompanyNfseScreens as Screens;
use Source\Services\Erp\Nfse\CompanyDpsXml;

$this->layout('default');
$route = erp_url(Screens::DATA_ROUTE);
$co = $company;
$rate = static fn (?string $v): string => $v !== null ? str_replace('.', ',', $v) : '';
$off = $canManage ? '' : ' disabled';

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ' · Nota fiscal da Connect',
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Os dados da Connect que vão em cada nota. O CNPJ e a razão social vêm de Studio › Configurações. Confira os códigos com o contador.',
    'pageActions' => '',
]);
$this->insert('pages/company/_nfse-status', ['company' => $company, 'flash' => $flash ?? null, 'icon' => $icon]);
?>
<?php if ($companyError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($companyError) ?></div></div>
<?php elseif ($co === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('file') ?></span><strong>Dados indisponíveis</strong><p>Sem conexão com o banco de dados, os dados fiscais não podem ser lidos.</p></div></section>
<?php else: ?>
<form method="post" action="<?= $this->e($route) ?>" class="erp-form">
    <?= csrf_input() ?>
    <section class="erp-card" style="margin-top:16px" aria-labelledby="data-company">
        <div class="erp-card__head"><div><h2 id="data-company">A Connect</h2><p>CNPJ <?= $this->e($co['provider_cnpj'] ?? 'não cadastrado') ?><?= $co['provider_name'] ? ' · ' . $this->e($co['provider_name']) : '' ?></p></div></div>
        <div class="erp-form__grid">
            <div class="erp-field"><label for="co-im">Inscrição municipal (Conselheiro Lafaiete)</label><input class="erp-input" id="co-im" name="municipal_registration" maxlength="15" value="<?= $this->e((string)($co['municipal_registration'] ?? '')) ?>"<?= $off ?>></div>
            <div class="erp-field"><label for="co-regime">Regime tributário</label><select class="erp-select" id="co-regime" name="tax_regime"<?= $off ?>><option value="">Escolha</option><?php foreach (CompanyDpsXml::REGIMES as $key => $label): ?><option value="<?= $key ?>"<?= $co['tax_regime'] === $key ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
            <div class="erp-field"><label for="co-sn">Alíquota do Simples (%, opcional)</label><input class="erp-input" id="co-sn" name="simples_rate" inputmode="decimal" placeholder="6,00" value="<?= $this->e($rate($co['simples_rate'])) ?>"<?= $off ?>></div>
            <div class="erp-field"><label for="co-iss">Alíquota do ISS (%, opcional)</label><input class="erp-input" id="co-iss" name="iss_rate" inputmode="decimal" placeholder="2,00" value="<?= $this->e($rate($co['iss_rate'])) ?>"<?= $off ?>></div>
        </div>
    </section>
    <section class="erp-card" style="margin-top:16px" aria-labelledby="data-codes">
        <div class="erp-card__head"><div><h2 id="data-codes">Códigos da nota</h2><p>Já vêm preenchidos para Conselheiro Lafaiete e administração de condomínios. Mude só se o contador pedir.</p></div></div>
        <div class="erp-form__grid">
            <div class="erp-field"><label for="co-city">Código IBGE do município</label><input class="erp-input" id="co-city" name="city_code" inputmode="numeric" maxlength="7" required value="<?= $this->e($co['city_code']) ?>"<?= $off ?>></div>
            <div class="erp-field"><label for="co-service">Código do serviço (cTribNac)</label><input class="erp-input" id="co-service" name="service_code" inputmode="numeric" maxlength="6" required value="<?= $this->e($co['service_code']) ?>"<?= $off ?>></div>
            <div class="erp-field"><label for="co-nbs">Código NBS (opcional)</label><input class="erp-input" id="co-nbs" name="nbs_code" inputmode="numeric" maxlength="9" value="<?= $this->e((string)($co['nbs_code'] ?? '')) ?>"<?= $off ?>></div>
            <div class="erp-field"><label for="co-series">Série da nota (DPS)</label><input class="erp-input" id="co-series" name="dps_series" inputmode="numeric" maxlength="5" required value="<?= $this->e($co['dps_series']) ?>"<?= $off ?>></div>
            <div class="erp-field"><label for="co-op">cIndOp (IBS/CBS, opcional)</label><input class="erp-input" id="co-op" name="operation_code" inputmode="numeric" maxlength="6" value="<?= $this->e((string)($co['operation_code'] ?? '')) ?>"<?= $off ?>></div>
            <div class="erp-field"><label for="co-cst">CST (IBS/CBS, opcional)</label><input class="erp-input" id="co-cst" name="cst" inputmode="numeric" maxlength="3" value="<?= $this->e((string)($co['cst'] ?? '')) ?>"<?= $off ?>></div>
            <div class="erp-field"><label for="co-class">cClassTrib (IBS/CBS, opcional)</label><input class="erp-input" id="co-class" name="class_code" inputmode="numeric" maxlength="6" value="<?= $this->e((string)($co['class_code'] ?? '')) ?>"<?= $off ?>></div>
        </div>
    </section>
    <section class="erp-card" style="margin-top:16px" aria-labelledby="data-monthly">
        <div class="erp-card__head"><div><h2 id="data-monthly">Todo mês</h2><p>No dia escolhido o sistema pede e envia a nota de cada condomínio com contrato ativo.</p></div></div>
        <div class="erp-form__grid">
            <div class="erp-field"><label for="co-day">Dia de emitir</label><input class="erp-input" type="number" id="co-day" name="issue_day" min="1" max="28" required value="<?= (int)$co['issue_day'] ?>"<?= $off ?>></div>
        </div>
        <div class="erp-field"><label class="erp-check"><input type="checkbox" name="monthly_enabled" value="1"<?= $co['monthly_enabled'] ? ' checked' : '' ?><?= $off ?>> Emitir sozinha todo mês</label></div>
        <?php if ($canManage): ?><div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar dados fiscais</button></div><?php endif; ?>
    </section>
</form>
<?php endif; ?>

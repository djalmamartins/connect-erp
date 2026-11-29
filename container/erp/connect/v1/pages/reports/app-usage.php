<?php
/**
 * Relatórios › Uso dos aplicativos (CN-019, ADR 0730): quem já entrou e quem nunca entrou nos apps e no sistema, por
 * condomínio e unidade, com o último acesso e por onde (iPhone, Android ou navegador). Dados de AppUsage::report().
 * Imprimir pela base única (?imprimir=1, ADR 0635).
 * @var array $currentPage @var ?array $usage @var ?int $usageContext @var ?string $usageError
 */
use Source\Services\Erp\AppUsage;

$this->layout('default');
$route = erp_url($currentPage['route']);
$when = static fn (?string $v): string => $v ? date('d/m/Y H:i', (int)strtotime($v)) : '—';
$fmt = static fn (int $n): string => number_format($n, 0, ',', '.');
$condo = \Source\Support\Erp\CondominiumContext::current();
$scopeLabel = $condo === null ? 'Todos os condomínios do seu escopo' : (string)$condo['name'];
$badge = function (string $situation): string {
    [$label, $tone] = AppUsage::SITUATIONS[$situation] ?? [$situation, 'plain'];
    return '<span class="erp-badge erp-badge--' . $tone . '">' . $this->e($label) . '</span>';
};
$vias = function (array $via): string {
    if ($via === []) {
        return '<span class="erp-muted">—</span>';
    }
    $out = [];
    foreach ($via as $key => $at) {
        $out[] = '<span class="erp-badge" title="Último acesso ' . $this->e(date('d/m/Y H:i', (int)strtotime((string)$at))) . '">' . $this->e(AppUsage::viaLabel((string)$key)) . '</span>';
    }
    return implode(' ', $out);
};
$f = $usage['filters'] ?? ['situacao' => '', 'plataforma' => ''];
ob_start(); ?>
    <button type="button" class="erp-btn" data-erp-print><?= $icon('printer', 'erp-icon--sm') ?>Imprimir</button>
<?php $actions = (string)ob_get_clean();
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ($currentPage['section'] ? ' · ' . $currentPage['section'] : ''),
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Quem já entrou e quem nunca entrou nos aplicativos e no sistema, com o último acesso e por onde: app no iPhone, app no Android ou navegador.',
    'pageActions' => $actions,
]);
?>
<?php if ($usageError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($usageError) ?></div></div>
<?php elseif ($usage === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('chart') ?></span><strong>Relatório indisponível</strong><p>Sem conexão com o banco de dados.</p></div></section>
<?php else: $s = $usage['summary']; ?>
<section class="erp-grid erp-grid--kpi" aria-label="Resumo dos moradores">
    <?php foreach ([
        ['Moradores', $s['people'], $scopeLabel, 'users', ''],
        ['Já entraram', $s['entered'], $fmt($s['active']) . ' ativos nos últimos 30 dias', 'check', 'success'],
        ['Nunca entraram', $s['never'], 'Têm conta e nunca abriram', 'alert', $s['never'] > 0 ? 'warning' : ''],
        ['Sem conta', $s['no_account'], 'Convite não enviado ou não aceito', 'mail', ''],
        ['iPhone', $s['ios'], 'Moradores que usaram o app no iPhone', 'user', ''],
        ['Android', $s['android'], 'Moradores que usaram o app no Android', 'user', ''],
        ['Navegador', $s['web'], 'Moradores que entraram pelo navegador', 'eye', ''],
    ] as $i => [$label, $value, $meta, $ico, $tone]): $this->insert('components/cards/kpi', ['kpi' => ['label' => $label, 'value' => $fmt((int)$value), 'meta' => $meta, 'icon' => $ico, 'tone' => $tone, 'trend' => null], 'delay' => $i * 40]); endforeach; ?>
</section>

<section class="erp-card" aria-labelledby="au-apps" style="margin-top:16px">
    <div class="erp-card__head"><div><h2 id="au-apps">Aparelhos por aplicativo</h2><p>Cada aparelho que já entrou no app (instalou e fez login) e quantos estão ativos agora, sem sair e com uso nos últimos 30 dias.</p></div></div>
    <?php if ($usage['devices'] === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('user') ?></span><strong>Nenhum aparelho ainda</strong><p>Ninguém entrou pelos apps de celular neste escopo.</p></div>
    <?php else: ?>
    <div class="erp-table-wrap" role="region" aria-labelledby="au-apps" tabindex="0"><table class="erp-table erp-report-table">
        <thead><tr><th scope="col">Aplicativo</th><th scope="col" class="is-num">iPhone</th><th scope="col" class="is-num">Android</th><th scope="col" class="is-num">Outro / não informado</th><th scope="col" class="is-num">Total</th><th scope="col" class="is-num">Ativos</th></tr></thead>
        <tbody><?php foreach (AppUsage::APPS as $app => $label): if (!isset($usage['devices'][$app])) { continue; } $d = $usage['devices'][$app]; ?>
            <tr><th scope="row"><?= $this->e($label) ?></th><td class="is-num"><?= $fmt($d['ios']) ?></td><td class="is-num"><?= $fmt($d['android']) ?></td><td class="is-num"><?= $fmt($d['other'] + $d['web']) ?></td><td class="is-num"><?= $fmt($d['ios'] + $d['android'] + $d['other'] + $d['web']) ?></td><td class="is-num"><?= $fmt($d['active']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <p class="erp-muted" style="margin-top:8px">A Portaria é o tablet ou celular do prédio, não uma pessoa. O acesso pelo navegador começou a ser registrado em <?= $this->e(date('d/m/Y', (int)strtotime($usage['web_since']))) ?>.</p>
    <?php endif; ?>
</section>

<?php if ($usage['online'] !== []): ?>
<section class="erp-card" aria-labelledby="au-online" style="margin-top:16px">
    <div class="erp-card__head"><div><h2 id="au-online">Usando agora</h2><p>Quem usou nos últimos <?= AppUsage::ONLINE_MINUTES ?> minutos.</p></div><span class="erp-badge erp-badge--success"><?= count($usage['online']) ?></span></div>
    <div class="erp-table-wrap" role="region" aria-labelledby="au-online" tabindex="0"><table class="erp-table">
        <thead><tr><th scope="col">Nome</th><th scope="col">Por onde</th><th scope="col">Às</th></tr></thead>
        <tbody><?php foreach ($usage['online'] as $o): ?><tr><td><?= $this->e($o['name']) ?></td><td><span class="erp-badge"><?= $this->e($o['via']) ?></span></td><td class="erp-nowrap"><?= $this->e(date('H:i', (int)strtotime($o['at']))) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>

<?php if ($usageContext === null && count($usage['condominiums']) > 1): ?>
<section class="erp-card" aria-labelledby="au-condos" style="margin-top:16px">
    <div class="erp-card__head"><div><h2 id="au-condos">Por condomínio</h2><p>Moradores de cada prédio e quantos já usam o app.</p></div></div>
    <div class="erp-table-wrap" role="region" aria-labelledby="au-condos" tabindex="0"><table class="erp-table erp-report-table">
        <thead><tr><th scope="col">Condomínio</th><th scope="col" class="is-num">Moradores</th><th scope="col" class="is-num">Com conta</th><th scope="col" class="is-num">Já entraram</th><th scope="col" class="is-num">Nunca entraram</th><th scope="col" class="is-num">iPhone</th><th scope="col" class="is-num">Android</th><th scope="col" class="is-num">Navegador</th></tr></thead>
        <tbody><?php foreach ($usage['condominiums'] as $c): ?>
            <tr><td><?= $this->e($c['condominium_name']) ?></td><td class="is-num"><?= $fmt($c['people']) ?></td><td class="is-num"><?= $fmt($c['with_account']) ?></td><td class="is-num"><?= $fmt($c['entered']) ?></td><td class="is-num"><?= $fmt($c['never']) ?></td><td class="is-num"><?= $fmt($c['ios']) ?></td><td class="is-num"><?= $fmt($c['android']) ?></td><td class="is-num"><?= $fmt($c['web']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>

<section class="erp-card" aria-labelledby="au-residents" style="margin-top:16px">
    <div class="erp-card__head"><div><h2 id="au-residents">Moradores</h2><p><?= $this->e($scopeLabel) ?> · <?= count($usage['residents']) ?> linha(s) · emitido em <?= date('d/m/Y H:i') ?></p></div></div>
    <form class="erp-filters" method="get" action="<?= $this->e($route) ?>" aria-label="Filtros">
        <div class="erp-field erp-field--compact"><label for="au-sit">Situação</label><select class="erp-select" id="au-sit" name="situacao"><option value="">Todas</option><?php foreach (AppUsage::SITUATIONS as $k => [$label]): ?><option value="<?= $k ?>"<?= $f['situacao'] === $k ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
        <div class="erp-field erp-field--compact"><label for="au-plat">Por onde</label><select class="erp-select" id="au-plat" name="plataforma"><option value="">Todos</option><?php foreach (AppUsage::PLATFORMS as $k => $label): ?><option value="<?= $k ?>"<?= $f['plataforma'] === $k ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?></select></div>
        <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Filtrar</button></div>
    </form>
    <?php if ($usage['residents'] === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('users') ?></span><strong>Nada neste filtro</strong><p>Nenhum morador ativo com a situação escolhida.</p></div>
    <?php else: ?>
    <div class="erp-table-wrap" role="region" aria-labelledby="au-residents" tabindex="0"><table class="erp-table erp-report-table">
        <thead><tr><?php if ($usageContext === null): ?><th scope="col">Condomínio</th><?php endif; ?><th scope="col">Unidade</th><th scope="col">Nome</th><th scope="col">Vínculo</th><th scope="col">Situação</th><th scope="col">Primeiro acesso</th><th scope="col">Último acesso</th><th scope="col">Por onde</th></tr></thead>
        <tbody><?php foreach ($usage['residents'] as $r): ?>
            <tr><?php if ($usageContext === null): ?><td><?= $this->e($r['condominium_name']) ?></td><?php endif; ?><td class="erp-nowrap"><?= $this->e($r['unit_label']) ?></td><td><?= $this->e($r['name']) ?></td><td><?= $this->e($r['relationship_label']) ?></td><td><?= $badge($r['situation']) ?></td><td class="erp-nowrap"><?= $this->e($when($r['first_at'])) ?></td><td class="erp-nowrap"><?= $this->e($when($r['last_at'])) ?></td><td><?= $vias($r['via']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php if ($usage['team'] !== null): ?>
<section class="erp-card" aria-labelledby="au-team" style="margin-top:16px">
    <div class="erp-card__head"><div><h2 id="au-team">Equipe da Connect</h2><p>ERP pelo navegador e os apps SAC, Meu Dia e Leituras. Só aparece para quem vê os usuários do sistema.</p></div></div>
    <?php if ($usage['team'] === []): ?>
        <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('users') ?></span><strong>Nenhuma pessoa da equipe</strong><p>Cadastre a equipe em Configurações › Usuários do sistema.</p></div>
    <?php else: ?>
    <div class="erp-table-wrap" role="region" aria-labelledby="au-team" tabindex="0"><table class="erp-table erp-report-table">
        <thead><tr><th scope="col">Nome</th><th scope="col">Papel</th><th scope="col">Situação</th><th scope="col">Último acesso</th><th scope="col">Por onde</th></tr></thead>
        <tbody><?php foreach ($usage['team'] as $t): ?>
            <tr><td><?= $this->e($t['name']) ?></td><td><?= $this->e($t['roles']) ?></td><td><?= $badge($t['situation']) ?></td><td class="erp-nowrap"><?= $this->e($when($t['last_at'])) ?></td><td><?= $vias($t['via']) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php endif; ?>
<p class="erp-muted" style="margin-top:12px">LGPD: o relatório mostra só o nome, a unidade, as datas e o tipo de aparelho. Não guardamos IP, localização nem as páginas visitadas.</p>
<?php endif; ?>

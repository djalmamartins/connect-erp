<?php

declare(strict_types=1);

/**
 * Smoke de renderização do tema ERP sem banco: monta os dados da moldura pelo próprio
 * Panel::layoutData() e renderiza dashboard, visões gerais, todas as páginas do catálogo,
 * estados e o login (view do Studio). Qualquer aviso PHP vira falha.
 *
 * Uso: VENDOR=/caminho/vendor [SMOKE_HOST=erp.connect.lab] php tests/erp/render-smoke.php [--out=dir]
 * SMOKE_HOST=erp.connect.lab verifica o ERP no host próprio (rotas na raiz).
 * (o vendor fica no checkout principal; não é versionado no worktree).
 */

$root = dirname(__DIR__, 2);
$vendor = getenv('VENDOR') ?: $root . '/vendor';
// Só os namespaces necessários: o autoload do Composer carrega Boot/Settings.php, que exige o banco.
$psr4 = ['Source\\' => $root . '/source/', 'MovesCode\\View\\' => $vendor . '/movescode/view/src/', 'BaconQrCode\\' => $vendor . '/bacon/bacon-qr-code/src/', 'DASPRiD\\Enum\\' => $vendor . '/dasprid/enum/src/'];
spl_autoload_register(static function (string $class) use ($psr4): void {
    foreach ($psr4 as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) require $file;
            return;
        }
    }
});

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    if (!(error_reporting() & $no)) return false;
    throw new ErrorException($msg, 0, $no, $file, $line);
});

$smokeHost = getenv('SMOKE_HOST') ?: 'www.connect.lab';
$_SERVER['HTTP_HOST'] = $smokeHost;
$_SERVER['HTTPS'] = 'on';
$_SERVER['SCRIPT_NAME'] = '/index.php';
foreach ([
    'CONF_VIEW_ERP' => 'connect', 'CONF_VIEW_THEME' => 'default', 'CONF_VIEW_EXT' => 'php', 'CONF_VIEW_PATH' => $root,
    'CONF_URL_LOCAL' => 'https://www.connect.lab', 'CONF_URL_SSL' => true, 'CONF_URL_BASE' => 'https://www.connect.lab', 'CONF_URL_TEST' => 'https://www.connect.lab',
    'CONF_SITE_NAME' => 'Connect', 'CONF_SITE_DESC' => 'Connect', 'CONF_SITE_LANG' => 'pt_BR', 'CONF_SITE_DOMAIN' => 'connect.lab',
    'CONF_SOCIAL_TWITTER_CREATOR' => '', 'CONF_SOCIAL_TWITTER_PUBLISHER' => '', 'CONF_SOCIAL_FACEBOOK_APP' => '', 'CONF_SOCIAL_FACEBOOK_PAGE' => '', 'CONF_SOCIAL_FACEBOOK_AUTHOR' => '',
    'CONF_SES_PATH' => sys_get_temp_dir() . '/erp-smoke-sessions/',
] as $name => $value) {
    if (!defined($name)) define($name, $value);
}
@mkdir(CONF_SES_PATH, 0700, true);
require_once $root . '/source/Boot/Helpers.php';
$erpRoot = 'https://' . $smokeHost . erp_base();
$erpPrefix = erp_base();

$out = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--out=')) $out = substr($arg, 6);
}
if ($out) @mkdir($out, 0777, true);

putenv('ERP_DEMO_DATA=true');

// Usuário com todas as permissões do ERP; o caso sem permissão é verificado mais abaixo.
$user = new class extends Source\Models\User {
    public array $granted = ['*'];
    public function can(string $permission): bool { return in_array('*', $this->granted, true) || in_array($permission, $this->granted, true); }
};
foreach (['id' => 1, 'first_name' => 'Ana', 'last_name' => 'Exemplo', 'email' => 'ana@example.invalid', 'level' => 5] as $k => $v) {
    $user->$k = $v;
}

$seo = new class { public function render(string $t, string $d, string $u, string $i, bool $f = true): string { return '<title>' . htmlspecialchars($t) . '</title>'; } };
$reflection = new ReflectionClass(Source\Controllers\Erp\Connect\Panel::class);
$panel = $reflection->newInstanceWithoutConstructor();
$set = static function (string $prop, mixed $value) use ($reflection, $panel): void {
    $p = $reflection->getProperty($prop);
    $p->setValue($panel, $value);
};
$theme = $root . '/container/erp/connect/v1/';
$catalog = require $theme . 'components/layout/catalog.php';
$set('catalog', $catalog);
$set('seo', $seo);
// Escopo de condomínios fixo (sem banco) para o seletor da navbar.
$set('condominiumOptions', [['id' => 7, 'name' => 'Residencial Exemplo'], ['id' => 9, 'name' => 'Edifício <Exemplo>']]);
$layoutData = $reflection->getMethod('layoutData');

$render = static function (string $template, array $data) use ($theme): string {
    // Mesmo caminho do controller: Source\Core\View compartilha os dados com a moldura.
    return (new Source\Core\View($theme, 'php'))->render($template, $data);
};

$checks = 0; $failures = [];
$assert = static function (bool $ok, string $label) use (&$checks, &$failures): void {
    $checks++;
    if (!$ok) $failures[] = $label;
};
$save = static function (string $name, string $html) use ($out): void {
    if ($out) file_put_contents($out . '/' . $name . '.html', $html);
};
$common = static function (string $html, string $label, string $title) use ($assert): void {
    $assert(str_contains($html, '<aside class="erp-sidebar"'), "$label: sidebar");
    $assert(str_contains($html, 'class="erp-navbar"'), "$label: navbar");
    $assert(str_contains($html, 'class="erp-breadcrumbs"'), "$label: breadcrumbs");
    $assert(str_contains($html, 'aria-current="page"'), "$label: item ativo");
    $assert(str_contains($html, htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')), "$label: título '$title'");
    $assert(substr_count($html, '<main') === 1, "$label: um <main>");
    $assert((bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html), "$label: logout com CSRF");
};

// Dashboard com dados reais (ADR 0157): financeiro, agenda e atividades vêm do serviço, sem demonstração.
$dashMonths = array_map(static fn (string $m): array => ['competence' => $m, 'label' => Source\Services\Erp\FinancialDashboard::monthLabel($m),
    'revenue_cents' => 1000000, 'revenue_received_cents' => 800000, 'expense_cents' => 700000, 'expense_paid_cents' => 650000], Source\Services\Erp\FinancialDashboard::window('2026-11'));
$dashFinance = ['competence' => '2026-11', 'as_of' => '2026-11-10', 'months' => $dashMonths,
    'month' => ['revenue_cents' => 1000000, 'revenue_received_cents' => 800000, 'expense_cents' => 700000, 'expense_paid_cents' => 900000, 'label' => 'novembro de 2026',
        'result_cents' => -100000, 'balance_cents' => 300000, 'received_rate' => 80.0, 'previous_revenue_cents' => 1000000, 'previous_expense_cents' => 700000],
    'delinquency' => ['open_cents' => 250000, 'buckets' => [['key' => '1-30', 'label' => 'Até 30 dias', 'amount_cents' => 150000], ['key' => '31-60', 'label' => '31 a 60 dias', 'amount_cents' => 0],
        ['key' => '61-90', 'label' => '61 a 90 dias', 'amount_cents' => 0], ['key' => '90+', 'label' => 'Acima de 90 dias', 'amount_cents' => 100000]]],
    'condominiums' => [['id' => 7, 'name' => 'Residencial <Exemplo>', 'city' => 'Campinas/SP', 'units' => 12, 'revenue_cents' => 1000000, 'received_cents' => 800000,
        'overdue_cents' => 200000, 'expense_cents' => 700000, 'received_rate' => 80.0, 'delinquency_rate' => 20.0, 'status' => 'Crítico']]];
$dashAgenda = [['date' => '2026-11-12', 'time' => '19:00', 'kind' => 'assembly', 'title' => 'AGO <anual>', 'text' => 'Residencial Exemplo · assembleia ordinária virtual', 'href' => '/comunicacao/assembleia-virtual']];
$dashActivities = [['at' => '2026-11-10 09:00:00', 'icon' => 'receipt', 'title' => 'Lançamento cadastrado', 'text' => '#5 · Residencial Exemplo · Ana', 'href' => '/financeiro/lancamentos']];
$data = $layoutData->invoke($panel, $user, 'AP-001', ['finance' => $dashFinance, 'agenda' => $dashAgenda, 'activities' => $dashActivities, 'competence' => '2026-11',
    'summary' => [['label' => 'Unidades', 'count' => 12, 'href' => '/condominios/unidades', 'icon' => 'building']], 'condoTotal' => 1]);
$html = $render('pages/dashboard/index', $data);
$common($html, 'dashboard', 'Dashboard');
$assert(str_contains($html, 'data-erp-condo-switch') && str_contains($html, '<option value="7"') && str_contains($html, 'Edifício &lt;Exemplo&gt;') && str_contains($html, 'Todos os condomínios'), 'navbar: seletor de condomínio com o escopo, escapado');
$assert((bool)preg_match('~action="[^"]*/contexto/condominio"~', $html), 'navbar: seletor envia para /contexto/condominio');
$assert(str_contains($html, 'data-erp-navsearch-toggle') && str_contains($html, 'id="erp-navsearch-panel" role="search" hidden'), 'navbar: busca em ícone, fechada por padrão');
$css = (string)file_get_contents($theme . 'assets/css/erp.css');
$assert(str_contains($css, '.erp-icon-button.erp-navbar__menu { display: none; }'), 'css: hambúrguer escondido no desktop');
$assert(str_contains((string)file_get_contents($theme . 'assets/js/erp.js'), "Acordeão"), 'js: menu em acordeão');
$erpJs = (string)file_get_contents($theme . 'assets/js/erp.js');
$assert(str_contains($erpJs, 'Pesquisar condomínio') && str_contains($erpJs, "role=\"combobox\"") && str_contains($erpJs, "'role', 'option'"), 'js: seletor de condomínio com pesquisa (ADR 0741)');
$assert(str_contains($css, '.erp-condo-picker {') && str_contains($css, '.erp-condo-picker__list'), 'css: lista do seletor de condomínio (ADR 0741)');
$assert(str_contains($html, 'data-erp-dashboard-finance') && str_contains($html, 'erp-bars') && str_contains($html, 'erp-donut'), 'dashboard: gráficos reais');
$assert(str_contains($html, 'R$ 8.000,00') && str_contains($html, '− R$ 1.000,00') && str_contains($html, 'R$ 2.500,00') && str_contains($html, '<dt>Acima de 90 dias</dt><dd>R$ 1.000,00</dd>'), 'dashboard: mês do balancete e inadimplência por atraso');
$assert(str_contains($html, 'data-erp-table') && str_contains($html, 'Residencial &lt;Exemplo&gt;') && str_contains($html, 'erp-badge--danger">Crítico'), 'dashboard: quadro por condomínio escapado');
$assert(str_contains($html, 'AGO &lt;anual&gt;') && str_contains($html, 'Lançamento cadastrado') && str_contains($html, 'erp-summary--side'), 'dashboard: agenda, atividades e cadastros na lateral');
$assert(str_contains($html, 'name="competencia"') && str_contains($html, 'value="2026-11" selected') && str_contains($html, 'balancete-verificacao?de=2026-11&amp;ate=2026-11'), 'dashboard: competência e link do balancete');
$assert(!str_contains($html, 'Dados de demonstração') && !str_contains($html, '<dialog class="erp-modal" id="dash-quick-notice"') && !str_contains($html, 'R$ 1.284.530'), 'dashboard: sem demonstração');
$assert(strpos($html, 'dash-cash-title') < strpos($html, 'dash-summary-title'), 'dashboard: financeiro antes dos cadastros');
$save('dashboard', $html);

// ADR 0030: com um condomínio na barra superior, os links levam o slug e o dashboard mostra o resumo dele.
Source\Support\Erp\CondominiumContext::use([['id' => 7, 'name' => 'Residencial Exemplo'], ['id' => 9, 'name' => 'Edifício <Exemplo>']], 7);
$data = $layoutData->invoke($panel, $user, 'AP-001', ['finance' => $dashFinance, 'agenda' => $dashAgenda, 'summary' => [['label' => 'Síndico e conselho', 'count' => 4, 'href' => '/cadastros/sindico-e-conselho', 'icon' => 'user']], 'condoTotal' => 2]);
$html = $render('pages/dashboard/index', $data);
$assert(str_contains($html, '<option value="7" selected'), 'contexto: condomínio selecionado na navbar');
$assert(str_contains($html, 'Situação do Residencial Exemplo') && str_contains($html, 'dash-summary-title'), 'contexto: cadastros do condomínio no dashboard');
$assert((bool)preg_match('~href="[^"]*/residencial-exemplo/cadastros/sindico-e-conselho"~', $html), 'contexto: links com o slug do condomínio');
$assert((bool)preg_match('~action="[^"]*/contexto/condominio"~', $html) && !str_contains($html, 'residencial-exemplo/contexto'), 'contexto: troca de condomínio sem slug');
$assert(!str_contains($html, 'dash-condos-title'), 'contexto: tabela de todos os condomínios some com um condomínio escolhido');
$assert(!str_contains($html, 'residencial-exemplo/sair') && !str_contains($html, 'residencial-exemplo/seguranca'), 'contexto: sair e segurança sem slug');
$save('dashboard-condominio', $html);
Source\Support\Erp\CondominiumContext::reset();

// Visões gerais
$pageRoutes = array_column($catalog['pages'], 'route');
foreach ($catalog['groups'] as $key => $group) {
    if ($group['prefix'] === '' || in_array($group['prefix'], $pageRoutes, true)) continue;
    $pages = array_filter($catalog['pages'], static fn (array $p): bool => $p['group'] === $key);
    $data = $layoutData->invoke($panel, $user, null, ['hubGroup' => $key, 'hubPages' => $pages], $group['label']);
    $html = $render('pages/system/hub', $data);
    $common($html, "hub $key", $group['label']);
    foreach ($pages as $p) $assert(str_contains($html, 'href="' . $erpRoot . $p['route'] . '"'), "hub $key: link {$p['route']}");
    $save('hub-' . $key, $html);
}

// Todas as páginas do catálogo, com o template do seu tipo
$hrefs = [];
$kinds = [];
foreach ($catalog['pages'] as $id => $page) {
    if ($id === 'AP-001') continue;
    if ($id === 'CN-001') {
        // Vistoria presencial: páginas próprias (pages/inspections), com dados de exemplo e escape.
        $evil = '<b>Residencial</b>';
        $item = static fn (int $n, string $result, array $photos = []): array => ['id' => $n, 'position' => $n, 'section' => 'Portaria', 'label' => "Item <i>{$n}</i>", 'requires_photo' => $n === 2, 'result' => $result, 'note' => $result === 'issue' ? 'Nota <script>' : null, 'answered_at' => null, 'photos' => $photos,
            'situation' => $result, 'situation_label' => \Source\Services\Inspections\InspectionBoard::SITUATIONS[$result], 'responsible' => $n === 2 ? ['id' => 1, 'name' => 'Ana <b>'] : null,
            'team' => $n === 2 ? [['id' => 2, 'name' => 'Rafael', 'in_my_day' => true]] : [], 'due_date' => $n === 2 ? '2026-12-10' : null, 'work_date' => $n === 2 ? '2099-12-07' : null,
            'in_my_day' => $n === 2, 'resolved_at' => null, 'comments_count' => $n === 2 ? 1 : 0, 'editable' => true];
        $inspection = ['id' => 5, 'condominium_id' => 7, 'condominium' => $evil, 'template_id' => 1, 'template' => 'Ronda semanal', 'plan_id' => 1, 'inspector_id' => 1, 'inspector' => 'Ana Exemplo', 'status' => 'in_progress',
            'checkin' => ['at' => '2026-11-08 09:00:00', 'status' => 'outside', 'latitude' => -22.9, 'longitude' => -47.06, 'accuracy_m' => 12.0, 'distance_m' => 480.0, 'note' => 'GPS <ruim>'],
            'summary' => null, 'completed_at' => null, 'counts' => ['pending' => 1, 'ok' => 1, 'issue' => 1, 'not_applicable' => 0],
            'situations' => ['pending' => 1, 'ok' => 1, 'issue' => 1, 'in_progress' => 0, 'resolved' => 0, 'not_applicable' => 0], 'issues_ticket_id' => null,
            'items' => [$item(1, 'ok'), $item(2, 'issue', [['id' => 3, 'width' => 10, 'height' => 10, 'latitude' => null, 'longitude' => null, 'created_at' => '2026-11-08 09:05:00']]), $item(3, 'pending')],
            'deliveries' => [], 'editable' => true];
        $cnCommon = ['flash' => ['type' => 'success', 'text' => 'Ok <x>'], 'base' => '/operacional/vistorias'];
        $pagesToRender = [
            'index' => ['pages/inspections/index', ['board' => [['plan_id' => 1, 'condominium_id' => 7, 'condominium' => $evil, 'template_id' => 1, 'template' => 'Ronda', 'frequency' => 'weekly', 'last_completed_at' => null, 'next_due_on' => '2026-11-01', 'status' => 'overdue', 'open_inspection_id' => null]],
                'recent' => [['id' => 5, 'condominium_id' => 7, 'condominium' => $evil, 'template' => 'Ronda', 'status' => 'completed', 'inspector' => 'Ana', 'checkin_at' => '2026-11-08 09:00:00', 'checkin_status' => 'outside', 'completed_at' => null, 'items' => 3, 'issues' => 1, 'pending' => 0]],
                'filters' => ['condominium_id' => 0, 'status' => ''], 'condominiums' => [['id' => 7, 'name' => $evil, 'document' => null, 'status' => 'active']], 'canPerform' => true, 'canManage' => true], 'Vistorias'],
            'create' => ['pages/inspections/create', ['condominiums' => [['id' => 7, 'name' => $evil, 'document' => null, 'status' => 'active']], 'templates' => [['id' => 1, 'name' => 'Ronda', 'description' => null, 'frequency' => 'weekly', 'status' => 'active', 'items' => 3]],
                'geolocations' => [7 => ['latitude' => -22.9, 'longitude' => -47.06, 'radius_m' => 150]], 'selected' => ['condominium_id' => 7, 'template_id' => 1], 'old' => [], 'errors' => ['checkin_note' => 'Explique']], 'Nova vistoria'],
            'show' => ['pages/inspections/show', ['inspection' => $inspection, 'errors' => ['item_3' => 'Responda: Item 3'], 'canPerform' => true, 'editing' => 2, 'userId' => 1,
                'comments' => [['id' => 1, 'author_id' => 2, 'author' => 'Rafael', 'body' => 'Liguei <script>', 'created_at' => '2026-11-08 10:00:00']], 'staff' => [['id' => 1, 'name' => 'Ana <b>'], ['id' => 2, 'name' => 'Rafael']]], $evil],
            'show-done' => ['pages/inspections/show', ['inspection' => ['status' => 'completed', 'editable' => false, 'summary' => 'Resumo <b>',
                'items' => [$item(1, 'ok'), $item(2, 'issue')]] + $inspection, 'errors' => [], 'canPerform' => true], $evil],
            'settings' => ['pages/inspections/settings', ['templates' => [['id' => 1, 'name' => 'Ronda <x>', 'description' => null, 'frequency' => 'weekly', 'status' => 'active', 'items' => 3]], 'editing' => null, 'editingText' => '',
                'plans' => [['id' => 1, 'condominium_id' => 7, 'condominium' => $evil, 'template_id' => 1, 'template' => 'Ronda', 'frequency' => 'weekly', 'starts_on' => '2026-11-01', 'status' => 'active']],
                'condominiums' => [['id' => 7, 'name' => $evil, 'document' => null, 'status' => 'active']], 'geolocations' => [], 'old' => [], 'errors' => ['items' => 'Informe']], 'Configurar vistorias'],
        ];
        foreach ($pagesToRender as $name => [$template, $pageData, $title]) {
            $html = $render($template, $layoutData->invoke($panel, $user, 'CN-001', $pageData + $cnCommon, $title));
            $assert(str_contains($html, '<aside class="erp-sidebar"') && substr_count($html, '<main') === 1, "CN-001 $name: moldura");
            $assert(!str_contains($html, '<b>Residencial') && !str_contains($html, '<script>') && !str_contains($html, '<i>') && !str_contains($html, 'Ok <x>'), "CN-001 $name: escape");
            $assert(str_contains($html, 'inspections.css') && str_contains($html, 'inspections.js'), "CN-001 $name: assets do módulo");
            $save('cn-001-' . $name, $html);
        }
        $show = $render('pages/inspections/show', $layoutData->invoke($panel, $user, 'CN-001', $pagesToRender['show'][1] + $cnCommon, 'x'));
        $assert(substr_count($show, 'enctype="multipart/form-data"') === 1 && str_contains($show, 'capture="environment"') && str_contains($show, '/operacional/vistorias/5/fotos/3'), 'CN-001: ficha do item com foto pela câmera e foto servida por rota autorizada');
        $assert(substr_count($show, "name='csrf'") >= 6, 'CN-001: formulários com CSRF');
        // Quadro igual ao checklist de chegada (ADR 0723): menu flutuante, seis situações, ficha, equipe e Meu Dia.
        $assert(substr_count($show, 'data-erp-float>') === 3 && str_contains($show, '/operacional/vistorias/5/itens/2/situacao') && str_contains($show, 'value="resolved"')
            && str_contains($show, 'id="ficha"') && str_contains($show, '/itens/2/ficha') && str_contains($show, '/itens/2/conversa') && str_contains($show, 'name="team_user_ids[]"')
            && str_contains($show, 'Meu Dia 07/12') && str_contains($show, 'chk-ring') && !str_contains($show, 'Ana <b>') && !str_contains($show, 'Liguei <script>'), 'CN-001: vistoria em quadro com ficha, equipe e Meu Dia');
        $done = $render('pages/inspections/show', $layoutData->invoke($panel, $user, 'CN-001', $pagesToRender['show-done'][1] + $cnCommon, 'x'));
        $assert(!str_contains($done, 'multipart/form-data') && str_contains($done, 'id="enviar"'), 'CN-001: concluída não recebe foto e oferece envio');
        $assert(substr_count($done, 'data-erp-float>') === 2 && !str_contains($done, 'value="ok" class="chk-s-ok') && str_contains($done, 'value="resolved"'), 'CN-001: concluída, o problema segue até Resolvido');
        continue;
    }
    if ($id === 'CN-010') {
        // Meu Dia (ADR 0630): faixa dos dias com o dia no meio, agenda, Para agendar, painel da visita, escape e CSRF.
        $evil = '<b>Residencial</b>';
        $week = [];
        foreach (range(23, 29) as $i => $d) {
            $week[] = ['date' => "2026-11-{$d}", 'weekday' => ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'][$i], 'day' => $d, 'count' => $d === 25 ? 2 : 0, 'today' => $d === 25, 'selected' => $d === 25];
        }
        $event = ['id' => 9, 'title' => 'Visita <script>', 'description' => '', 'starts_at' => '2026-11-25 09:00:00', 'ends_at' => '2026-11-25 10:30:00', 'start' => '09:00', 'end' => '10:30', 'minutes' => 90,
            'type' => 'meeting', 'type_label' => 'Compromisso', 'status' => 'scheduled', 'condominium_id' => 7, 'condominium' => $evil, 'ticket_id' => 3, 'protocol' => 'CH261109ABCD'];
        $ticket = ['id' => 3, 'protocol' => 'CH261109ABCD', 'subject' => 'Portão <i>quebrado</i>', 'priority' => 'urgent', 'priority_label' => 'Urgente', 'tag' => 'Urgente', 'status' => 'open', 'status_label' => 'Aberto',
            'category' => '', 'due_at' => '2026-11-24 10:00:00', 'due_on' => '2026-11-24', 'overdue' => true, 'due_today' => false, 'condominium_id' => 7, 'condominium' => $evil, 'scheduled_event_id' => null];
        $visit = ['plan_id' => 1, 'condominium_id' => 7, 'condominium' => $evil, 'address' => 'Rua <x>', 'template_id' => 1, 'template' => 'Ronda', 'frequency' => 'biweekly', 'frequency_label' => 'Quinzenal',
            'due_on' => '2026-11-25', 'overdue' => false, 'last_completed_at' => null, 'open_inspection_id' => null];
        $myDay = ['date' => '2026-11-25', 'today' => '2026-11-25', 'person' => ['id' => 1, 'name' => 'Ana'],
            'summary' => ['commitments' => 1, 'commitment_minutes' => 90, 'done' => 0, 'to_schedule' => 1, 'waiting' => 0, 'overdue' => 1, 'overdue_oldest' => '2026-11-24', 'unassigned' => 1, 'week_visits' => 1, 'week_condominiums' => 1],
            'week' => $week, 'strip' => array_map(static fn (int $d): array => ['date' => "2026-11-{$d}", 'weekday' => 'Dia', 'day' => $d, 'count' => $d === 25 ? 2 : 0, 'today' => $d === 25, 'selected' => $d === 25, 'overdue' => $d === 24 ? 1 : 0, 'carried' => $d === 25 ? 1 : 0], range(22, 28)), 'events' => [$event], 'week_events' => [$event], 'day_visits' => [$visit], 'day_deadlines' => [], 'to_schedule' => [$ticket], 'waiting' => [], 'visits' => [$visit],
            'deadlines' => [['id' => 4, 'title' => 'AVCB <b>', 'date' => '2026-12-20', 'days' => 25, 'label' => 'Vence em 25 dias', 'condominium_id' => 7, 'condominium' => $evil]],
            // ADR 0658: o que ficou para trás e os chamados do SAC sem responsável.
            'overdue' => [['kind' => 'event', 'id' => 11, 'title' => 'Ligar <script>', 'due_on' => '2026-11-24', 'days_late' => 1, 'time' => '15:00', 'condominium_id' => 7, 'condominium' => $evil, 'ticket_id' => null, 'protocol' => null, 'status' => 'scheduled']],
            'unassigned' => [['protocol' => 'SAC202611250001', 'subject' => 'Sem dono <i>', 'id' => 12] + $ticket],
            // ADR 0689: tarefas que se repetem.
            'recurrences' => [['id' => 21, 'title' => 'Boletos <script>', 'type' => 'task', 'start' => '08:00', 'end' => null, 'frequency' => 'monthly', 'label' => 'Todo dia 28 do mês',
                'starts_on' => '2026-11-28', 'ends_on' => null, 'next_on' => '2026-11-28', 'condominium_id' => null, 'condominium' => null]]];
        $myDay['events'][0]['repeat_label'] = 'Toda <b>semana';
        $panelData = ['condominium' => ['id' => 7, 'name' => $evil, 'address' => 'Rua <x>'], 'tickets' => [$ticket], 'urgent' => 1, 'documents' => [], 'pending_from_last_visit' => [],
            'last_visit' => ['id' => 5, 'template' => 'Ronda', 'completed_at' => '2026-11-10 10:00:00', 'issues' => 2]];
        foreach (['dia' => [$panelData, null], 'semana' => [null, $ticket]] as $view => [$visitPanel, $schedule]) {
            $html = $render('pages/my-day/index', $layoutData->invoke($panel, $user, 'CN-010', [
                'day' => $myDay, 'panel' => $visitPanel, 'view' => $view, 'team' => [['id' => 1, 'name' => 'Ana'], ['id' => 2, 'name' => 'Bia <i>']],
                'condominiums' => [['id' => 7, 'name' => $evil]], 'longDate' => 'Quarta-feira, 25 de novembro de 2026', 'flash' => ['type' => 'success', 'text' => 'Ok <x>'],
                'errors' => $view === 'semana' ? ['title' => 'Diga <b>'] : [], 'old' => [], 'base' => '/meu-dia', 'self' => true, 'schedule' => $schedule,
            ], 'Meu Dia'));
            $assert(str_contains($html, '<aside class="erp-sidebar"') && substr_count($html, '<main') === 1 && str_contains($html, 'my-day.css'), "CN-010 $view: moldura e assets");
            $assert(!str_contains($html, '<b>Residencial') && !str_contains($html, '<script>') && !str_contains($html, '<i>') && !str_contains($html, 'Ok <x>') && !str_contains($html, 'Rua <x>'), "CN-010 $view: escape");
            $assert(preg_match_all('/class="md-week__day[ "]/', $html) === 7 && str_contains($html, 'is-today') && str_contains($html, 'aria-current="date"') && str_contains($html, '<em>Hoje</em>') && substr_count($html, 'md-week__nav') === 2, "CN-010 $view: faixa dos dias com hoje no meio");
            $assert(substr_count($html, "name='csrf'") >= substr_count($html, 'method="post"'), "CN-010 $view: formulários com CSRF");
            $assert(str_contains($html, 'agendar=3') && str_contains($html, 'id="md-person"') && str_contains($html, '/meu-dia/compromissos'), "CN-010 $view: agendar, pessoa e novo compromisso");
            if ($view === 'dia') {
                $assert(str_contains($html, 'md-late-box') && str_contains($html, 'Atrasada desde 24/11 (1 dia)') && str_contains($html, '/meu-dia/compromissos/11/situacao'), 'CN-010: quadro Ficou para trás com Concluir');
                $assert(substr_count($html, 'has-late') === 2 && str_contains($html, 'md-week__dot--late'), 'CN-010: dia atrasado e hoje em vermelho na faixa');
                $assert(str_contains($html, 'Sem responsável no SAC') && str_contains($html, '/operacional/chamados/12'), 'CN-010: chamados sem responsável');
            }
            $save('cn-010-' . $view, $html);
        }
        $assert(str_contains($html, 'name="ticket_id" value="3"') && str_contains($html, 'data-erp-modal-auto'), 'CN-010: Agendar abre o formulário com o chamado');
        $assert(!str_contains($html, 'Iniciar visita'), 'CN-010: sem painel, sem Iniciar visita');
        $assert(!str_contains($html, 'id="md-repeat"'), 'CN-010: horário de chamado não se repete');
        $dia = $render('pages/my-day/index', $layoutData->invoke($panel, $user, 'CN-010', [
            'day' => $myDay, 'panel' => null, 'view' => 'dia', 'team' => [], 'condominiums' => [], 'longDate' => 'x', 'flash' => null,
            'errors' => [], 'old' => [], 'base' => '/meu-dia', 'self' => true, 'schedule' => null,
        ], 'Meu Dia'));
        $assert(str_contains($dia, 'id="md-repeat"') && str_contains($dia, 'value="every_15_days"') && !str_contains($dia, 'value="monthly"') && str_contains($dia, 'name="repeat_until"'), 'CN-010: Repetir no Novo compromisso (ADR 0689)');
        $assert(str_contains($dia, 'Tarefas que se repetem') && str_contains($dia, '/meu-dia/repeticoes/21/parar') && str_contains($dia, 'Toda &lt;b&gt;semana') && !str_contains($dia, 'Boletos <script>'), 'CN-010: lista das tarefas que se repetem com Parar e escape');
        $assert(str_contains($dia, '/meu-dia/visitas'), 'CN-010: link para Visitas da quinzena');
        // Visitas da quinzena (ADR 0689).
        $cycleRow = static fn (string $status, ?array $visit, ?int $inspection = null): array => ['condominium_id' => 7, 'condominium' => $evil, 'address' => 'Rua <x>', 'status' => $status,
            'status_label' => $status, 'done_at' => $inspection ? '2026-11-18 10:00:00' : null, 'inspection_id' => $inspection, 'open_inspection_id' => null, 'visit' => $visit,
            'last_visit_at' => '2026-11-02 10:00:00', 'days_since_last' => 23];
        $cycle = ['period' => ['key' => '2026-11-2', 'half' => 2, 'start' => '2026-11-16', 'end' => '2026-11-30', 'label' => '2ª quinzena de novembro de 2026 (16/11 a 30/11)',
                'previous' => '2026-11-1', 'next' => '2026-12-1', 'closed' => false, 'current' => true, 'business_days_left' => 3],
            'summary' => ['total' => 3, 'done' => 1, 'in_progress' => 0, 'scheduled' => 1, 'late' => 0, 'missing' => 1, 'percent' => 33],
            'rows' => [$cycleRow('missing', null), $cycleRow('scheduled', ['id' => 1, 'starts_at' => '2026-11-27 09:00:00', 'date' => '2026-11-27', 'start' => '09:00', 'person_id' => 2, 'person' => 'Bia <i>']), $cycleRow('done', null, 5)],
            'can_schedule' => true, 'can_schedule_team' => true];
        $visits = $render('pages/my-day/visits', $layoutData->invoke($panel, $user, 'CN-010', [
            'cycle' => $cycle, 'team' => [['id' => 1, 'name' => 'Ana'], ['id' => 2, 'name' => 'Bia <i>']], 'me' => 1, 'flash' => ['type' => 'success', 'text' => 'Ok <x>'],
            'errors' => [], 'old' => [], 'base' => '/meu-dia',
        ], 'Visitas da quinzena'));
        $assert(str_contains($visits, '<aside class="erp-sidebar"') && substr_count($visits, '<main') === 1 && str_contains($visits, 'my-day.css'), 'CN-010 visitas: moldura e assets');
        $assert(!str_contains($visits, '<b>Residencial') && !str_contains($visits, '<i>') && !str_contains($visits, 'Ok <x>') && !str_contains($visits, 'Rua <x>'), 'CN-010 visitas: escape');
        $assert(str_contains($visits, '/meu-dia/visitas/agendar') && str_contains($visits, 'name="period" value="2026-11-2"') && substr_count($visits, "name='csrf'") >= substr_count($visits, 'method="post"'), 'CN-010 visitas: agendar com CSRF');
        $assert(str_contains($visits, 'quinzena=2026-11-1') && str_contains($visits, 'quinzena=2026-12-1') && str_contains($visits, '1 de 3') && str_contains($visits, '/operacional/vistorias/5'), 'CN-010 visitas: navegação, resumo e vistoria feita');
        $save('cn-010-visitas', $visits);
        continue;
    }
    if ($id === 'CN-004') {
        // Chamados (ADR 0034): abertura para o Help Desk com condomínio, unidade e solicitante.
        $evil = '<b>Residencial</b>';
        $ticket = ['id' => 3, 'protocol' => 'CH261109ABCD', 'subject' => 'Interfone <script>', 'message' => 'x', 'area' => 'general', 'origin' => 'erp', 'category' => null,
            'priority' => 'high', 'status' => 'open', 'condominium' => ['id' => 7, 'name' => $evil], 'unit' => ['id' => 2, 'label' => 'B - 101'],
            'requester' => ['user_id' => null, 'name' => 'Maria', 'email' => 'm@example.com', 'phone' => null], 'assigned_to' => null, 'due_at' => '2026-11-10 10:00:00', 'resolved_at' => null, 'created_at' => '2026-11-09 10:00:00',
            'updated_at' => '2026-11-09 11:00:00', 'first_response_at' => null, 'work_seconds' => 0, 'team' => null, 'tags' => null, 'occurrence_id' => 4];
        $metrics = ['by_status' => ['open' => 1, 'in_progress' => 0, 'waiting_customer' => 0, 'resolved' => 0, 'closed' => 0], 'total' => 1, 'overdue' => 1, 'due_today' => 0, 'unassigned' => 1, 'open_total' => 1];
        $html = $render('pages/tickets/index', $layoutData->invoke($panel, $user, 'CN-004', [
            'base' => '/operacional/chamados', 'flash' => ['type' => 'success', 'text' => 'Ok <x>', 'protocol' => 'CH261109ABCD'], 'errors' => ['unit_id' => 'Unidade <i>'],
            'old' => ['condominium_id' => 7, 'unit_id' => 2], 'condominiums' => [['id' => 7, 'name' => $evil]], 'unitsByCondominium' => [7 => [['id' => 2, 'label' => 'B - 101']]],
            'tickets' => [$ticket], 'filters' => ['condominium_id' => 0, 'status' => '', 'q' => '', 'kind' => '', 'priority' => '', 'assigned' => '', 'due' => '', 'origin' => ''],
            'helpdeskUrl' => 'https://studio.connect.lab/ambiente/helpdesk', 'metrics' => $metrics, 'canAttend' => true, 'agents' => [['id' => 9, 'name' => 'Ana <Equipe>']],
        ]));
        $common($html, $id, 'Chamados');
        $assert(!str_contains($html, '<b>Residencial') && !str_contains($html, 'Interfone <script>') && !str_contains($html, 'Ok <x>') && !str_contains($html, 'Unidade <i>'), 'CN-004: escape');
        $assert(str_contains($html, 'name="condominium_id"') && str_contains($html, 'name="unit_id"') && str_contains($html, 'name="requester_name"') && str_contains($html, '<option value="2" data-condominium="7" selected>') && str_contains($html, 'id="tk-me"'), 'CN-004: condomínio, unidade e solicitante no formulário');
        $assert(str_contains($html, 'CH261109ABCD') && str_contains($html, 'Unid. B - 101') && str_contains($html, '/ambiente/helpdesk'), 'CN-004: lista com contexto e link do SAC');
        $assert(str_contains($html, 'cx-envswitch') && str_contains($html, 'Ambientes Connect') && str_contains($html, 'Central de Ajuda e tutoriais') && str_contains($html, 'target="_blank" rel="noopener"'), 'sidebar: alternador de ambientes (sem banco: só Suporte e Site, em nova aba, ADR 0740)');
        $assert(str_contains($html, 'SLA vencido') && str_contains($html, 'Vencido') && str_contains($html, '/operacional/chamados/lote') && str_contains($html, 'Ana &lt;Equipe&gt;')
            && str_contains($html, 'Ocorrência #4'), 'CN-004: fila como no Help Desk (contadores, SLA, lote, responsável)');
        $save('cn-004', $html);
        // Atendimento (ADR 0307): cronômetro, nota interna, triagem e histórico para quem atende.
        $showData = ['base' => '/operacional/chamados', 'ticket' => $ticket, 'messages' => [['id' => 1, 'author' => 'Ana', 'from_team' => true, 'message' => 'Nota <x>', 'internal' => true,
            'created_at' => '2026-11-09 10:30:00', 'attachments' => []]], 'flash' => null, 'errors' => [], 'old' => [], 'helpdeskUrl' => null, 'canAttend' => true,
            'facts' => ['first_response_at' => '2026-11-09 10:30:00', 'work_seconds' => 3725, 'team' => null, 'tags' => null, 'updated_at' => '2026-11-09 11:00:00', 'replies' => 1, 'internal_notes' => 1],
            'events' => [['type' => 'status', 'label' => 'Situação', 'old' => 'Aberto', 'new' => 'Em atendimento', 'author' => 'Ana', 'created_at' => '2026-11-09 10:30:00']],
            'templates' => [['id' => 1, 'title' => 'Bom dia', 'body' => 'Olá <b>']], 'agents' => [['id' => 9, 'name' => 'Ana']]];
        $html = $render('pages/tickets/show', $layoutData->invoke($panel, $user, 'CN-004', $showData, 'Chamado'));
        $assert(str_contains($html, 'data-erp-ticket-composer') && str_contains($html, '01:02:05') && str_contains($html, 'erp-ticket-msg--internal') && str_contains($html, '/atender')
            && str_contains($html, 'Histórico de alterações') && !str_contains($html, 'Nota <x>') && !str_contains($html, 'Olá <b>'), 'CN-004: atendimento com cronômetro, nota interna, triagem e histórico');
        $html = $render('pages/tickets/show', $layoutData->invoke($panel, $user, 'CN-004', ['canAttend' => false, 'messages' => [], 'events' => [], 'templates' => [], 'agents' => []] + $showData, 'Chamado'));
        $assert(!str_contains($html, 'data-erp-ticket-composer') && !str_contains($html, '/atender') && str_contains($html, '/responder'), 'CN-004: quem pediu só responde');
        continue;
    }
    if ($id === 'CN-026') {
        // Envio pelo WhatsApp (ADR 0805): prévia, agendar, lista, detalhe e cancelar só no agendado, com escape.
        $evil = '<b>Zé</b>';
        $totals = static fn (array $over = []): array => $over + ['items' => 0, 'queued' => 0, 'sent' => 0, 'delivered' => 0, 'read' => 0, 'failed' => 0, 'skipped' => 0];
        $row = static fn (array $over): array => $over + ['condominium_id' => 7, 'competence' => '2026-12', 'send_at' => '2026-12-08 09:00:00', 'status' => 'scheduled', 'status_label' => 'Agendado',
            'created_by_name' => $evil, 'claimed_at' => null, 'finished_at' => null, 'canceled_at' => null, 'totals' => $totals()];
        $wd = static fn (array $over = []): array => $over + ['dispatchReady' => true, 'dispatchContext' => 7, 'dispatchCompetence' => '2026-12', 'dispatchCanManage' => true, 'dispatchError' => null,
            'dispatchPreview' => ['competence' => '2026-12', 'charges' => 3, 'ready' => 1, 'already_sent' => 0, 'without_consent' => ['A - <102>'], 'invalid_phone' => ['A - 103']],
            'dispatchList' => [$row(['id' => 2]), $row(['id' => 1, 'competence' => '2026-11', 'status' => 'done', 'status_label' => 'Concluído', 'totals' => $totals(['items' => 3, 'sent' => 2, 'delivered' => 2, 'read' => 1, 'failed' => 1])])],
            'dispatchDetail' => $row(['id' => 1, 'competence' => '2026-11', 'status' => 'done', 'status_label' => 'Concluído', 'totals' => $totals(['items' => 2, 'sent' => 1, 'read' => 1, 'failed' => 1]), 'items' => [
                ['id' => 5, 'bank_charge_id' => 9, 'unit' => 'A - 101', 'resident_name' => $evil, 'phone' => '(31) 9****-8888', 'due_on' => '2026-11-10', 'amount_cents' => 65000, 'status' => 'read', 'reason' => null, 'updated_at' => '2026-11-08 09:01:00'],
                ['id' => 6, 'bank_charge_id' => 10, 'unit' => 'A - 102', 'resident_name' => null, 'phone' => null, 'due_on' => '2026-11-10', 'amount_cents' => 65000, 'status' => 'skipped', 'reason' => 'Ninguém da unidade autorizou o boleto pelo WhatsApp', 'updated_at' => '2026-11-08 09:01:00'],
            ]])];
        $html = $render('pages/collections/whatsapp-dispatch', $layoutData->invoke($panel, $user, 'CN-026', $wd()));
        $common($html, $id, 'Envio pelo WhatsApp');
        $save('cn-026', $html);
        $assert(!str_contains($html, '<b>Zé') && !str_contains($html, 'A - <102>'), 'CN-026: escape');
        $assert(str_contains($html, 'data-erp-api-forms') && str_contains($html, "name='csrf'") && str_contains($html, '/api/v1/billing-dispatches"') && str_contains($html, 'name="send_at"'), 'CN-026: agendar pela API com CSRF');
        $assert(substr_count($html, '/api/v1/billing-dispatches/2/cancel') === 1 && !str_contains($html, '/api/v1/billing-dispatches/1/cancel'), 'CN-026: cancelar só o agendado');
        $assert(str_contains($html, 'Sem autorização') && str_contains($html, 'Telefone inválido') && str_contains($html, 'Lido') && str_contains($html, 'Ninguém da unidade autorizou'), 'CN-026: prévia e detalhe');
        $html = $render('pages/collections/whatsapp-dispatch', $layoutData->invoke($panel, $user, 'CN-026', $wd(['dispatchCanManage' => false, 'dispatchDetail' => null])));
        $assert(!str_contains($html, 'name="send_at"') && !str_contains($html, '/cancel'), 'CN-026: sem manage, só consulta');
        $html = $render('pages/collections/whatsapp-dispatch', $layoutData->invoke($panel, $user, 'CN-026', $wd(['dispatchContext' => null])));
        $assert(str_contains($html, 'Escolha um condomínio') && !str_contains($html, 'name="send_at"'), 'CN-026: pede o condomínio');
        continue;
    }
    if ($id === 'CN-032') {
        // Documentos assinados (ADR 0828): links uma vez só, formulário, lista com Confira, link novo, cancelar, escape e CSRF.
        $evil = '<b>Zé</b>';
        $sData = static fn (array $over = []): array => $over + ['signedCondo' => 3, 'signedError' => null, 'flash' => null,
            'signedForm' => \Source\Controllers\Erp\Connect\SignedDocumentScreens::form(['tipo' => 'assembly_minutes', 'assembleia' => '5']),
            'signedAssemblies' => [['id' => 5, 'title' => 'AGO 2027', 'condominium_name' => 'Residencial Belas Artes', 'first_call_at' => '2026-12-10 19:00:00', 'status' => 'closed']],
            'signedLinks' => [['role' => 'Presidente da mesa', 'name' => $evil, 'link' => 'https://app.connect.lab/assinar/abc', 'title' => 'Ata: AGO 2027', 'condominium' => 'Residencial Belas Artes']],
            'signedDocuments' => [['id' => 9, 'condominium_id' => 3, 'condominium_name' => 'Residencial Belas Artes', 'kind' => 'assembly_minutes', 'kind_label' => 'Ata da assembleia', 'source_id' => 5,
                'title' => 'Ata: AGO 2027', 'status' => 'waiting', 'created_at' => '2026-12-11 22:00:00', 'completed_at' => null, 'cancelled_reason' => null, 'versions' => [],
                'signers' => [
                    ['id' => 1, 'kind' => 'connect', 'role' => 'Administradora', 'name' => 'CONNECT ADMINISTRACAO', 'status' => 'signed', 'signed_at' => '2026-12-11 22:00:00', 'certificate_name' => 'CONNECT', 'certificate_type' => 'icp_brasil', 'name_matches' => true, 'link_expires_at' => null],
                    ['id' => 3, 'kind' => 'person', 'role' => 'Secretário(a) da mesa', 'name' => 'Ana Lúcia', 'status' => 'signed', 'signed_at' => '2026-12-11 23:00:00', 'certificate_name' => 'JOSE DA SILVA', 'certificate_type' => 'gov_br', 'name_matches' => false, 'link_expires_at' => null],
                    ['id' => 4, 'kind' => 'person', 'role' => 'Presidente da mesa', 'name' => $evil, 'status' => 'pending', 'signed_at' => null, 'certificate_name' => null, 'certificate_type' => null, 'name_matches' => null, 'link_expires_at' => '2027-01-10 22:00:00'],
                ]]]];
        $html = $render('pages/signed-documents/index', $layoutData->invoke($panel, $user, 'CN-032', $sData()));
        $common($html, $id, 'Documentos assinados');
        $save('cn-032', $html);
        $assert(!str_contains($html, '<b>Zé') && str_contains($html, '&lt;b&gt;Zé'), 'CN-032: escape');
        $assert(str_contains($html, 'https://app.connect.lab/assinar/abc') && str_contains($html, 'https://wa.me/?text='), 'CN-032: link e WhatsApp');
        $assert(str_contains($html, 'Presidente da mesa') && str_contains($html, 'Secretário(a) da mesa') && str_contains($html, 'name="papel[]"') && str_contains($html, 'value="5" selected'), 'CN-032: formulário da ata');
        $assert(str_contains($html, 'Confira: assinou JOSE DA SILVA') && str_contains($html, '/comunicacao/documentos-assinados/pessoa/4/link') && !str_contains($html, '/pessoa/3/link')
            && str_contains($html, '/comunicacao/documentos-assinados/9/pdf') && str_contains($html, '/comunicacao/documentos-assinados/9/cancelar'), 'CN-032: lista, link novo, PDF e cancelar');
        $assert(substr_count($html, "name='csrf'") >= substr_count($html, 'method="post"'), 'CN-032: todo POST com CSRF');
        // Certidão aberta pelo botão Assinar digitalmente no documento da unidade (ADR 0828).
        $html = $render('pages/signed-documents/index', $layoutData->invoke($panel, $user, 'CN-032', $sData([
            'signedForm' => \Source\Controllers\Erp\Connect\SignedDocumentScreens::form(['tipo' => 'debt_certificate', 'documento' => '42']), 'signedLinks' => [],
            'signedUnitDocument' => ['id' => 42, 'kind' => 'debt_certificate', 'kind_label' => 'Certidão de Débitos', 'condominium_name' => 'Residencial Belas Artes', 'unit_label' => $evil, 'as_of' => '2026-12-11']])));
        $assert(str_contains($html, 'name="documento" value="42"') && str_contains($html, 'value="debt_certificate"') && !str_contains($html, 'name="assembleia"')
            && str_contains($html, 'Certidão de Débitos nº 42') && !str_contains($html, '<b>Zé'), 'CN-032: formulário da certidão');
        $html = $render('pages/signed-documents/index', $layoutData->invoke($panel, $user, 'CN-032', $sData(['signedLinks' => [], 'signedDocuments' => [], 'signedAssemblies' => []])));
        $assert(!str_contains($html, '/assinar/') && str_contains($html, 'Nenhuma assembleia') && str_contains($html, 'Nenhum documento assinado'), 'CN-032: vazio');
        continue;
    }
    if ($id === 'CN-027') {
        // Férias dos funcionários (ADR 0809): resumo, marcadas com aviso/pagamento/cancelar, períodos, formulário, escape e CSRF.
        $evil = '<b>Zé</b>';
        $period = static fn (array $over = []): array => $over + ['number' => 1, 'accrual_start' => '2025-03-02', 'accrual_end' => '2026-03-01', 'concessive_end' => '2027-03-01', 'absences' => 0,
            'entitled_days' => 30, 'sold_days' => 0, 'scheduled_days' => 0, 'remaining_days' => 30, 'complete' => true, 'previous' => false, 'latest_start' => '2027-01-31',
            'situation' => 'due_soon', 'situation_label' => 'Vence logo', 'situation_tone' => 'warning', 'parts' => 0];
        $vac = ['id' => 11, 'employee_id' => 7, 'condominium_id' => 3, 'accrual_start' => '2024-03-02', 'kind' => 'scheduled', 'starts_on' => '2027-01-04', 'ends_on' => '2027-02-02', 'returns_on' => '2027-02-03',
            'days' => 30, 'sold_days' => 0, 'absences' => 0, 'notice_on' => null, 'notice_deadline' => '2026-12-05', 'notice_pending' => true, 'paid_on' => null, 'payment_deadline' => '2027-01-02',
            'payment_pending' => true, 'notes' => null, 'status' => 'active'];
        $vData = static fn (array $over = []): array => $over + ['vacationCondo' => 3, 'vacationError' => null, 'vacationForm' => null, 'canManage' => true, 'flash' => null,
            'vacationData' => ['today' => '2026-12-17', 'summary' => ['employees' => 1, 'due_soon' => 1, 'expired' => 0, 'notice_pending' => 1, 'payment_pending' => 1, 'on_vacation' => 0],
                'employees' => [['id' => 7, 'name' => $evil, 'job' => 'Porteiro', 'shift' => null, 'condominium_id' => 3, 'condominium' => 'Edifício Serra do Curral', 'hired_on' => '2023-03-02', 'terminated_on' => null,
                    'on_vacation' => false, 'hidden_periods' => 1, 'periods' => [$period(['situation' => 'expired', 'situation_label' => 'Vencidas (em dobro)', 'situation_tone' => 'danger', 'accrual_start' => '2023-03-02']), $period()], 'vacations' => [$vac]]]]];
        $html = $render('pages/vacations/index', $layoutData->invoke($panel, $user, 'CN-027', $vData()));
        $common($html, $id, 'Férias dos funcionários');
        $save('cn-027', $html);
        $assert(!str_contains($html, '<b>Zé') && str_contains($html, '&lt;b&gt;Zé'), 'CN-027: escape');
        $assert(str_contains($html, 'Vence logo') && str_contains($html, 'Vencidas (em dobro)') && str_contains($html, 'começar até 31/01/2027') && str_contains($html, 'id="funcionario-7"'), 'CN-027: períodos e situação');
        $assert(str_contains($html, '/operacional/ferias/11/aviso') && str_contains($html, '/operacional/ferias/11/pagamento') && str_contains($html, '/operacional/ferias/11/cancelar')
            && str_contains($html, 'Até 05/12/2026') && str_contains($html, 'Imprimir o aviso de férias') && str_contains($html, '/operacional/ferias/anteriores'), 'CN-027: aviso, pagamento, cancelar e já tirou');
        $assert(substr_count($html, "name='csrf'") >= substr_count($html, 'method="post"'), 'CN-027: todo POST com CSRF');
        $html = $render('pages/vacations/index', $layoutData->invoke($panel, $user, 'CN-027', $vData(['vacationForm' => ['employee_id' => 7, 'accrual_start' => '2025-03-02']])));
        $assert(str_contains($html, 'id="marcar"') && str_contains($html, 'name="faltas"') && str_contains($html, 'name="vender"') && str_contains($html, '/operacional/ferias/marcar'), 'CN-027: formulário de marcar');
        $html = $render('pages/vacations/index', $layoutData->invoke($panel, $user, 'CN-027', $vData(['canManage' => false, 'vacationForm' => ['employee_id' => 7, 'accrual_start' => '2025-03-02']])));
        $assert(!str_contains($html, '/operacional/ferias/11/aviso" class') && !str_contains($html, '/operacional/ferias/11/cancelar') && !str_contains($html, 'id="marcar"') && !str_contains($html, 'Marcar férias</a>'), 'CN-027: sem manage, só consulta');
        $html = $render('pages/vacations/index', $layoutData->invoke($panel, $user, 'CN-027', $vData(['vacationData' => ['today' => '2026-12-17', 'summary' => [], 'employees' => []]])));
        $assert(str_contains($html, 'Nenhum funcionário'), 'CN-027: vazio');
        continue;
    }
    if ($id === 'CN-015') {
        // Ponto dos funcionários (ADR 0697): celular, espelho, ajustes, QR da portaria e escritório, com escape e CSRF.
        $evil = '<b>Zé</b>';
        $worker = static fn (array $over = []): array => $over + ['type' => 'employee', 'id' => 5, 'name' => $evil, 'job' => 'Zelador', 'shift' => 'Dia', 'document_masked' => '***.456.789-**',
            'device' => ['id' => 9, 'name' => 'iPhone', 'state' => 'active', 'activated_at' => '2026-11-27 08:00:00', 'last_seen_at' => '2026-11-28 08:00:00', 'code_expires_at' => null],
            'last_punch_at' => '2026-11-28 07:58:00', 'refused_7d' => 2];
        $clock = static fn (array $over = []): array => $over + ['clockTeam' => false, 'clockCondo' => 7, 'clockWorkers' => [$worker(), $worker(['id' => 6, 'name' => 'Ana', 'device' => null, 'refused_7d' => 0])],
            'clockAdjustments' => [['id' => 3, 'kind' => 'include', 'status' => 'pending', 'worker_type' => 'employee', 'worker_id' => 5, 'worker_name' => $evil, 'requested_at' => '2026-11-26 12:00:00',
                'punch_id' => null, 'punch_at' => null, 'reason' => 'Esqueci <x>', 'decided_at' => null, 'decision_note' => null, 'created_at' => '2026-11-26 18:00:00']],
            'clockMirror' => null, 'clockPerson' => null, 'clockMonth' => '2026-11', 'clockOffices' => [], 'clockQr' => ['token' => str_repeat('a', 32), 'content' => 'connectponto:' . str_repeat('a', 32), 'has_point' => false, 'radius_m' => null],
            'clockError' => null, 'canManage' => true, 'canTeam' => true, 'flash' => null];
        $html = $render('pages/time-clock/index', $layoutData->invoke($panel, $user, 'CN-015', $clock()));
        $assert(!str_contains($html, '<b>Zé') && !str_contains($html, 'Esqueci <x>'), 'CN-015: escape');
        $assert(str_contains($html, '/operacional/ponto/celular/9/desligar') && str_contains($html, 'Ativar celular') && str_contains($html, '2 recusa(s) em 7 dias'), 'CN-015: celular ativo, sem celular e recusas');
        $assert(str_contains($html, '/operacional/ponto/ajustes/3') && str_contains($html, 'value="aprovar"') && substr_count($html, "name='csrf'") >= substr_count($html, 'method="post"'), 'CN-015: ajuste com CSRF');
        $assert(str_contains($html, 'ainda não tem ponto no mapa') && str_contains($html, '?qr=1') && str_contains($html, 'Equipe da Connect'), 'CN-015: QR e prédio sem ponto');
        $mirror = ['month' => '2026-11', 'hours' => '17h32', 'minutes' => 1052, 'incomplete_days' => 1, 'pending_adjustments' => 1, 'worker' => ['name' => $evil],
            'days' => [['date' => '2026-11-26', 'hours' => '9h32', 'minutes' => 572, 'incomplete' => false, 'punches' => [['id' => 1, 'punched_at' => '2026-11-26T07:58:00-03:00', 'method' => 'gps', 'offline' => false, 'nsr' => 1], ['id' => 2, 'punched_at' => '2026-11-26T17:30:00-03:00', 'method' => 'adjustment', 'offline' => false, 'nsr' => 2]]],
                ['date' => '2026-11-27', 'hours' => '0h00', 'minutes' => 0, 'incomplete' => true, 'punches' => [['id' => 3, 'punched_at' => '2026-11-27T19:00:00-03:00', 'method' => 'qr', 'offline' => true, 'nsr' => 3]]]]];
        $html = $render('pages/time-clock/index', $layoutData->invoke($panel, $user, 'CN-015', $clock(['clockMirror' => $mirror, 'clockPerson' => ['employee', 5], 'canManage' => false])));
        $assert(str_contains($html, 'data-clock-mirror') && str_contains($html, 'E 07:58') && str_contains($html, 'S 17:30') && str_contains($html, 'sem saída') && str_contains($html, '17h32'), 'CN-015: espelho');
        $assert(!str_contains($html, '/celular"') && !str_contains($html, 'value="aprovar"'), 'CN-015: sem manage, só consulta');
        // Férias no espelho (ADR 0809): o dia sem marcação entra como Férias.
        $html = $render('pages/time-clock/index', $layoutData->invoke($panel, $user, 'CN-015', $clock(['clockMirror' => $mirror + ['vacations' => [['starts_on' => '2026-11-28', 'ends_on' => '2026-12-27', 'days' => 30]],
            'vacation_dates' => ['2026-11-28', '2026-11-29', '2026-11-30']], 'clockPerson' => ['employee', 5]])));
        $assert(str_contains($html, 'data-clock-vacation') && str_contains($html, 'Férias de 28/11/2026 a 27/12/2026') && substr_count($html, 'class="is-vacation"') === 3, 'CN-015: férias no espelho');
        $html = $render('pages/time-clock/index', $layoutData->invoke($panel, $user, 'CN-015', $clock(['clockTeam' => true, 'clockCondo' => null, 'clockQr' => null,
            'clockOffices' => [['id' => 1, 'name' => 'Escritório', 'latitude' => -25.4, 'longitude' => -49.2, 'radius_m' => 80, 'active' => true]]])));
        $assert(str_contains($html, '/operacional/ponto/escritorio') && str_contains($html, 'Cadastrar escritório') && !str_contains($html, '?qr=1'), 'CN-015: escritório da equipe');
        $html = $render('pages/time-clock/index', $layoutData->invoke($panel, $user, 'CN-015', $clock(['clockCondo' => null, 'clockWorkers' => [], 'clockAdjustments' => [], 'clockQr' => null])));
        $assert(str_contains($html, 'Escolha o condomínio'), 'CN-015: sem condomínio');
        $save('cn-015', $html);
        continue;
    }
    if ($id === 'CN-005') {
        // Fila de avisos (ADR 0055 e 0072): situação, trilha mascarada e reenviar.
        $notice = static fn (array $over = []): array => $over + ['id' => 11, 'condominium_id' => 7, 'event_type' => 'waitlist.called', 'status' => 'failed', 'delivery_mode' => null,
            'recipients_count' => 0, 'attempts' => 5, 'available_at' => '2026-11-09 10:00:00', 'processed_at' => '2026-11-09 10:05:00', 'last_error' => 'SMTP <recusou>', 'created_at' => '2026-11-09 09:00:00'];
        $queueData = static fn (array $over = []): array => $over + ['queue' => ['data' => [$notice(), $notice(['id' => 12, 'status' => 'sent', 'delivery_mode' => 'sandbox', 'recipients_count' => 1, 'attempts' => 1, 'last_error' => null]),
            $notice(['id' => 13, 'status' => 'pending', 'attempts' => 2, 'last_error' => null])], 'total' => 3],
            'queueStatus' => null, 'queueMode' => 'sandbox', 'queueDetail' => null, 'queueError' => null, 'canRetry' => true, 'flash' => null];
        $detail = Source\Controllers\Erp\Connect\NotificationQueue::maskDetail($notice(['id' => 12, 'status' => 'sent', 'delivery_mode' => 'sandbox', 'recipients_count' => 1, 'attempts' => 1, 'last_error' => null,
            'deliveries' => [['delivery_mode' => 'sandbox', 'recipient_masked' => 'a***@exemplo.com', 'sent_to' => 'caixa.teste@connect.lab', 'mail_queue_id' => 99, 'created_at' => '2026-11-09 10:05:00']]]));
        $html = $render('pages/notifications/index', $layoutData->invoke($panel, $user, 'CN-005', $queueData(['queueDetail' => $detail])));
        $common($html, $id, 'Fila de avisos');
        $save('cn-005', $html);
        $assert(str_contains($html, 'Lista de espera chamada') && str_contains($html, 'Falhou') && str_contains($html, 'Enviado') && str_contains($html, 'Pendente') && str_contains($html, 'SMTP &lt;recusou&gt;')
            && substr_count($html, '/reenviar"') === 1 && str_contains($html, '/configuracoes/fila-de-avisos/11/reenviar') && str_contains($html, 'Caixa de teste') && str_contains($html, 'data-queue-detail'), 'CN-005: lista com situação e reenviar só no que falhou');
        $assert(str_contains($html, 'a***@exemplo.com') && str_contains($html, 'c******@connect.lab') && !str_contains($html, 'caixa.teste@') && str_contains($html, 'fila de e-mail nº 99'), 'CN-005: trilha com endereços mascarados');
        $html = $render('pages/notifications/index', $layoutData->invoke($panel, $user, 'CN-005', $queueData(['canRetry' => false, 'queueMode' => 'log'])));
        $assert(!str_contains($html, '/reenviar') && str_contains($html, 'Nenhum e-mail sai'), 'CN-005: sem manage não reenvia; modo log');
        $html = $render('pages/notifications/index', $layoutData->invoke($panel, $user, 'CN-005', $queueData(['queue' => ['data' => [], 'total' => 0], 'queueStatus' => 'failed'])));
        $assert(str_contains($html, 'Nenhum aviso nesta situação') && str_contains($html, 'aria-current="page">Falhou'), 'CN-005: filtro sem avisos');
        $html = $render('pages/notifications/index', $layoutData->invoke($panel, $user, 'CN-005', $queueData(['queue' => null])));
        $assert(str_contains($html, 'Fila indisponível'), 'CN-005: sem banco');
        continue;
    }
    if (in_array($id, ['CN-028', 'CN-029', 'CN-030', 'CN-031'], true)) {
        // Nota fiscal da Connect em Minha empresa (ADR 0811): lista paginada, emitir do mês, certificado e dados fiscais.
        $company = ['provider_cnpj' => '11.222.333/0001-81', 'provider_name' => 'Connect <b>Adm</b>', 'municipal_registration' => '123', 'city_code' => '3118304', 'tax_regime' => 'simples',
            'simples_rate' => '6.00', 'iss_rate' => null, 'service_code' => '171201', 'nbs_code' => null, 'operation_code' => null, 'cst' => null, 'class_code' => null, 'dps_series' => '00001',
            'next_dps_number' => 1, 'monthly_enabled' => true, 'issue_day' => 5, 'certificate' => ['holder_name' => 'CONNECT <b>X</b>', 'holder_document' => '11.222.333/0001-81', 'issuer_name' => 'AC',
            'serial_hint' => '1234', 'valid_from' => '2026-01-01', 'expires_on' => '2027-01-01', 'days_left' => 23, 'state' => 'expiring', 'updated_at' => '2026-12-09'], 'missing' => ['o regime tributário da Connect'],
            'enabled' => true, 'environment' => 'restricted'];
        if ($id === 'CN-028') {
            $note = static fn (array $over = []): array => $over + ['id' => 6, 'condominium_id' => 7, 'condominium_name' => '<b>Residencial</b> Ouro Preto', 'competence' => '2026-11', 'amount_cents' => 250000,
                'status' => 'issued', 'origin' => 'monthly', 'environment' => 'restricted', 'nfse_number' => '42', 'message' => null, 'cancel_reason' => null, 'issued_at' => '2026-11-05 08:10:00', 'requested_at' => '2026-11-05 08:00:00'];
            $notesData = static fn (array $over = []): array => $over + ['notes' => ['data' => [$note(), $note(['id' => 7, 'status' => 'blocked', 'nfse_number' => null, 'issued_at' => null, 'message' => 'Falta o certificado A1 da Connect.'])],
                'total' => 120, 'page' => 2, 'pages' => 3, 'per_page' => 50, 'counts' => ['issued' => 100, 'blocked' => 20], 'amount_cents' => 30000000],
                'notesFilters' => ['competence' => '2026-11', 'situation' => null, 'search' => ''], 'company' => $company, 'notesError' => null, 'canManage' => true, 'flash' => null];
            $html = $render('pages/company/nfse-notes', $layoutData->invoke($panel, $user, 'CN-028', $notesData()));
            $common($html, $id, 'Nota fiscal');
            $save('cn-028', $html);
            $assert(str_contains($html, 'notas-fiscais/6/xml') && !str_contains($html, 'notas-fiscais/6/emitir') && str_contains($html, 'notas-fiscais/7/emitir') && str_contains($html, 'notas-fiscais/7/dps')
                && str_contains($html, 'notas-fiscais/7/cancelar') && str_contains($html, '/p/3?competencia=2026-11') && str_contains($html, 'notas-fiscais?competencia=2026-11')
                && !str_contains($html, '<b>Residencial') && str_contains($html, 'Página 2 de 3') && str_contains($html, 'o regime tributário da Connect')
                && substr_count($html, "name='csrf'") >= substr_count($html, '<form method="post"'), 'CN-028: lista, ações por situação, /p/N, escape e CSRF');
            $html = $render('pages/company/nfse-notes', $layoutData->invoke($panel, $user, 'CN-028', $notesData(['canManage' => false])));
            $assert(!str_contains($html, '/emitir"') && !str_contains($html, '/cancelar"') && str_contains($html, '/6/xml'), 'CN-028: sem manage só consulta e baixa');
            $html = $render('pages/company/nfse-notes', $layoutData->invoke($panel, $user, 'CN-028', $notesData(['notes' => null, 'company' => null])));
            $assert(str_contains($html, 'Notas indisponíveis'), 'CN-028: sem banco');
            continue;
        }
        if ($id === 'CN-029') {
            $monthData = static fn (array $over = []): array => $over + ['month' => ['competence' => '2026-12', 'contracts' => 80, 'requested' => 30, 'issued' => 25, 'queued' => 5, 'missing_total' => 50,
                'missing' => [['condominium_id' => 9, 'condominium_name' => '<i>Gama</i> BH', 'has_cnpj' => true, 'amount_cents' => 180000], ['condominium_id' => 10, 'condominium_name' => 'Delta', 'has_cnpj' => false, 'amount_cents' => 90000]],
                'page' => 1, 'pages' => 2], 'monthCompetence' => '2026-12', 'company' => $company, 'monthError' => null, 'canManage' => true, 'flash' => null];
            $html = $render('pages/company/nfse-issue', $layoutData->invoke($panel, $user, 'CN-029', $monthData()));
            $common($html, $id, 'Emitir notas do mês');
            $save('cn-029', $html);
            $assert(str_contains($html, 'emitir-notas/pedir') && str_contains($html, 'emitir-notas/enviar') && str_contains($html, 'emitir-notas/9/emitir') && !str_contains($html, '<i>Gama')
                && str_contains($html, '/p/2?competencia=2026-12') && substr_count($html, "name='csrf'") >= substr_count($html, '<form method="post"'), 'CN-029: pedir, enviar, emitir um, /p/N, escape e CSRF');
            $html = $render('pages/company/nfse-issue', $layoutData->invoke($panel, $user, 'CN-029', $monthData(['canManage' => false])));
            $assert(!str_contains($html, 'emitir-notas/pedir') && !str_contains($html, 'emitir-notas/enviar') && !str_contains($html, '/9/emitir'), 'CN-029: sem manage não emite');
            $html = $render('pages/company/nfse-issue', $layoutData->invoke($panel, $user, 'CN-029', $monthData(['company' => ['enabled' => false] + $company])));
            $assert(!str_contains($html, 'emitir-notas/pedir') && str_contains($html, 'desligadas'), 'CN-029: chave desligada não pede nem envia');
            $html = $render('pages/company/nfse-issue', $layoutData->invoke($panel, $user, 'CN-029', $monthData(['month' => null, 'company' => null])));
            $assert(str_contains($html, 'indisponível'), 'CN-029: sem banco');
            continue;
        }
        $settingsData = static fn (array $over = []): array => $over + ['company' => $company, 'companyError' => null, 'canManage' => true, 'flash' => null];
        if ($id === 'CN-030') {
            $html = $render('pages/company/nfse-certificate', $layoutData->invoke($panel, $user, 'CN-030', $settingsData()));
            $common($html, $id, 'Certificado digital');
            $save('cn-030', $html);
            $assert(str_contains($html, 'certificado-digital/remover') && str_contains($html, 'enctype="multipart/form-data"') && str_contains($html, 'faltam 23 dias') && !str_contains($html, 'CONNECT <b>')
                && !str_contains($html, 'name="pfx"') && substr_count($html, "name='csrf'") >= substr_count($html, '<form method="post"'), 'CN-030: certificado, trocar, remover, escape e CSRF');
            $html = $render('pages/company/nfse-certificate', $layoutData->invoke($panel, $user, 'CN-030', $settingsData(['canManage' => false])));
            $assert(!str_contains($html, 'name="certificate"') && !str_contains($html, '/remover'), 'CN-030: sem manage só consulta');
            $html = $render('pages/company/nfse-certificate', $layoutData->invoke($panel, $user, 'CN-030', $settingsData(['company' => null])));
            $assert(str_contains($html, 'indisponível'), 'CN-030: sem banco');
            continue;
        }
        $html = $render('pages/company/nfse-data', $layoutData->invoke($panel, $user, 'CN-031', $settingsData()));
        $common($html, $id, 'Dados fiscais');
        $save('cn-031', $html);
        $assert(str_contains($html, 'name="municipal_registration"') && str_contains($html, 'value="3118304"') && str_contains($html, 'name="monthly_enabled" value="1" checked') && !str_contains($html, 'Connect <b>Adm')
            && substr_count($html, "name='csrf'") >= substr_count($html, '<form method="post"'), 'CN-031: dados fiscais, emitir todo mês, escape e CSRF');
        $html = $render('pages/company/nfse-data', $layoutData->invoke($panel, $user, 'CN-031', $settingsData(['canManage' => false])));
        $assert(!str_contains($html, 'Salvar dados fiscais') && str_contains($html, 'disabled'), 'CN-031: sem manage só consulta');
        $html = $render('pages/company/nfse-data', $layoutData->invoke($panel, $user, 'CN-031', $settingsData(['company' => null])));
        $assert(str_contains($html, 'Dados indisponíveis'), 'CN-031: sem banco');
        continue;
    }
    if (in_array($id, ['CN-016', 'CN-017', 'CN-018'], true)) {
        // Minha empresa (ADR 0703): painel, lançamentos e contas fixas da Connect, com escape, CSRF e sem manage só consulta.
        $entry = static fn (array $over = []): array => $over + ['id' => 11, 'competence' => '2026-11', 'direction' => 'out', 'category' => 'casa', 'description' => 'Energia <b>Cemig</b>',
            'amount_cents' => null, 'due_date' => '2026-11-12', 'status' => 'open', 'paid_on' => null, 'payment_method' => 'debito_automatico', 'bill_id' => 4, 'contract_id' => null,
            'origin' => 'bill', 'condominium_name' => null, 'notes' => null, 'cancel_reason' => null, 'updated_at' => '2026-11-01 10:00:00'];
        $fee = $entry(['id' => 12, 'direction' => 'in', 'category' => 'honorarios', 'description' => 'Honorários · <i>Alpha</i>', 'amount_cents' => 250000, 'due_date' => '2026-11-10',
            'status' => 'paid', 'paid_on' => '2026-11-10', 'bill_id' => null, 'contract_id' => 3, 'origin' => 'fee', 'condominium_name' => '<i>Alpha</i>']);
        if ($id === 'CN-016') {
            $summary = Source\Services\Erp\CompanyFinance::summarize('2026-11', [$entry(), $fee, $entry(['id' => 13, 'category' => 'imposto', 'description' => 'DAS', 'amount_cents' => 40000, 'status' => 'paid'])], '2026-11-08')
                + ['history' => Source\Services\Erp\CompanyFinance::history(['2026-10' => ['in_paid_cents' => 100, 'out_paid_cents' => 300], '2026-11' => ['in_paid_cents' => 250000, 'out_paid_cents' => 40000]])];
            $html = $render('pages/company/dashboard', $layoutData->invoke($panel, $user, 'CN-016', ['company' => $summary, 'companyCompetence' => '2026-11', 'companyError' => null, 'canManage' => true, 'flash' => null]));
            $common($html, $id, 'Painel do mês');
            $save('cn-016', $html);
            $assert(str_contains($html, 'R$ 2.100,00') && str_contains($html, '1 de 1 honorário(s) recebido(s)') && str_contains($html, 'Confirmar o valor') && str_contains($html, '- R$ 2,00')
                && !str_contains($html, '<b>Cemig') && str_contains($html, 'Contas da casa') && str_contains($html, 'out/2026'), 'CN-016: totais, atenção, histórico e escape');
            $html = $render('pages/company/dashboard', $layoutData->invoke($panel, $user, 'CN-016', ['company' => null, 'companyCompetence' => '2026-11', 'companyError' => null, 'canManage' => true, 'flash' => null]));
            $assert(str_contains($html, 'Painel indisponível'), 'CN-016: sem banco');
            continue;
        }
        if ($id === 'CN-017') {
            $entriesData = static fn (array $over = []): array => $over + ['companyEntries' => [$fee, $entry(), $entry(['id' => 14, 'description' => 'Aluguel', 'amount_cents' => 320000])],
                'companyCompetence' => '2026-11', 'companyType' => '', 'companyEditing' => null, 'companyNew' => null, 'companyError' => null, 'canManage' => true, 'flash' => null];
            $html = $render('pages/company/entries', $layoutData->invoke($panel, $user, 'CN-017', $entriesData()));
            $common($html, $id, 'Entradas e saídas');
            $save('cn-017', $html);
            $assert(substr_count($html, '/minha-empresa/lancamentos/14/pagar') === 1 && !str_contains($html, '/lancamentos/11/pagar') && !str_contains($html, '/lancamentos/12/pagar')
                && str_contains($html, 'a confirmar') && !str_contains($html, '<b>Cemig') && !str_contains($html, '<i>Alpha') && str_contains($html, 'erp-btn--income') && str_contains($html, 'erp-btn--expense'), 'CN-017: pagar só com valor e em aberto, escape');
            $html = $render('pages/company/entries', $layoutData->invoke($panel, $user, 'CN-017', $entriesData(['companyEditing' => $entry()])));
            $assert(str_contains($html, '/minha-empresa/lancamentos/11/cancelar') && str_contains($html, 'name="back_competence" value="2026-11"') && str_contains($html, 'Registrar pagamento')
                && substr_count($html, "name='csrf'") >= substr_count($html, '<form method="post"'), 'CN-017: editar, pagar e cancelar com CSRF');
            $html = $render('pages/company/entries', $layoutData->invoke($panel, $user, 'CN-017', $entriesData(['companyEditing' => $fee])));
            $assert(str_contains($html, '/lancamentos/12/desfazer') && str_contains($html, 'Desfazer recebimento') && str_contains($html, 'contrato de honorários'), 'CN-017: recebido desfaz');
            $html = $render('pages/company/entries', $layoutData->invoke($panel, $user, 'CN-017', $entriesData(['companyNew' => 'entrada'])));
            $assert(str_contains($html, 'name="direction" value="in"') && str_contains($html, 'value="receita"') && !str_contains($html, 'value="honorarios"'), 'CN-017: nova entrada sem honorários à mão');
            $html = $render('pages/company/entries', $layoutData->invoke($panel, $user, 'CN-017', $entriesData(['canManage' => false, 'companyEditing' => $entry()])));
            $assert(!str_contains($html, '/pagar"') && !str_contains($html, 'Nova saída') && !str_contains($html, '/cancelar"'), 'CN-017: sem manage só consulta');
            $html = $render('pages/company/entries', $layoutData->invoke($panel, $user, 'CN-017', $entriesData(['companyEntries' => null])));
            $assert(str_contains($html, 'Lançamentos indisponíveis'), 'CN-017: sem banco');
            continue;
        }
        $bill = ['id' => 4, 'name' => 'Energia <b>Cemig</b>', 'category' => 'casa', 'amount_cents' => null, 'variable_amount' => true, 'due_day' => 12, 'payment_method' => 'debito_automatico',
            'starts_on' => '2026-11', 'ends_on' => null, 'status' => 'active', 'notes' => null, 'updated_at' => '2026-11-01 10:00:00'];
        $billsData = static fn (array $over = []): array => $over + ['companyBills' => [$bill, ['id' => 5, 'name' => 'Aluguel', 'variable_amount' => false, 'amount_cents' => 320000, 'status' => 'paused'] + $bill],
            'companyBill' => null, 'companyBillNew' => false, 'companyError' => null, 'canManage' => true, 'flash' => null];
        $html = $render('pages/company/bills', $layoutData->invoke($panel, $user, 'CN-018', $billsData()));
        $common($html, $id, 'Contas fixas e impostos');
        $save('cn-018', $html);
        $assert(str_contains($html, 'varia') && str_contains($html, 'Débito automático') && str_contains($html, 'Pausada') && !str_contains($html, '<b>Cemig') && str_contains($html, 'Nova conta fixa'), 'CN-018: lista e escape');
        $html = $render('pages/company/bills', $layoutData->invoke($panel, $user, 'CN-018', $billsData(['companyBill' => $bill])));
        $assert(str_contains($html, 'action="' . $erpRoot . '/minha-empresa/contas-fixas/4"') && str_contains($html, 'name="variable_amount" value="1" checked') && str_contains($html, 'Água (Copasa)')
            && substr_count($html, "name='csrf'") >= substr_count($html, '<form method="post"'), 'CN-018: editar com CSRF e sugestões de MG');
        $html = $render('pages/company/bills', $layoutData->invoke($panel, $user, 'CN-018', $billsData(['canManage' => false, 'companyBill' => $bill])));
        $assert(!str_contains($html, '/minha-empresa/contas-fixas/4"') && !str_contains($html, 'name="variable_amount"') && !str_contains($html, 'Nova conta fixa'), 'CN-018: sem manage só consulta');
        continue;
    }
    if ($id === 'CN-024') {
        // Nota fiscal do condomínio (ADR 0764): lista, conta dos 80%, certificado sem segredo, notas com tomador mascarado, CSRF e escape.
        $nfProfile = static fn (array $over = []): array => $over + ['saved' => true, 'condominium_id' => 7, 'situation' => 'regular_opt_in', 'starts_on' => '2027-01-01',
            'issue_moment' => 'payment', 'city_code' => '3106200', 'operation_code' => '000001', 'cst' => '410', 'class_code' => '410999', 'nbs_code' => null,
            'dps_series' => '00001', 'next_dps_number' => 3, 'updated_at' => '2026-12-05 10:00:00'];
        $nfShare = static fn (array $over = []): array => $over + ['from' => '2025-12-01', 'to' => '2026-11-30', 'unit_cents' => 7000000, 'other_cents' => 3000000,
            'total_cents' => 10000000, 'percent' => 70.0, 'level' => 'below'];
        $nfCert = ['holder_name' => 'CONDOMINIO <b>BELAS ARTES</b>', 'holder_document' => '12.345.678/0001-95', 'issuer_name' => 'AC Teste', 'serial_hint' => '…ABCD1234',
            'valid_from' => '2026-01-10', 'expires_on' => '2027-01-10', 'days_left' => 36, 'state' => 'valid', 'updated_at' => '2026-12-05 10:00:00'];
        $nfDocs = [['id' => 11, 'unit_label' => 'Apto 101', 'environment' => 'restricted', 'amount_cents' => 115000, 'paid_on' => '2026-12-04', 'status' => 'issued',
            'status_label' => 'Emitida', 'dps' => '00001-1', 'access_key' => str_repeat('3', 50), 'nfse_number' => '77', 'message' => null, 'taker_name' => 'Maria <i>Teste</i>',
            'taker_document' => '***.456.789-**', 'issued_at' => '2026-12-04 10:00:00', 'emailed' => true],
            ['id' => 12, 'unit_label' => 'Apto 102', 'environment' => 'restricted', 'amount_cents' => 98000, 'paid_on' => '2026-12-04', 'status' => 'blocked',
            'status_label' => 'Falta dado', 'dps' => null, 'access_key' => null, 'nfse_number' => null, 'message' => 'Tomador sem CPF.', 'taker_name' => null,
            'taker_document' => null, 'issued_at' => null, 'emailed' => false]];
        $nfCondo = ['id' => 7, 'name' => 'Residencial <b>Belas Artes</b>', 'profile' => $nfProfile(), 'share' => $nfShare(), 'certificate' => $nfCert, 'documents' => $nfDocs,
            'counts' => ['waiting' => 0, 'pending' => 0, 'blocked' => 1, 'issued' => 1, 'rejected' => 0, 'failed' => 0, 'cancelled' => 0]];
        $nfData = static fn (array $over = []): array => $over + ['nfse' => ['enabled' => true, 'environment' => 'restricted', 'condominium' => $nfCondo, 'list' => []],
            'nfseError' => null, 'canManage' => true, 'flash' => null];
        $html = $render('pages/condominiums/nfse', $layoutData->invoke($panel, $user, 'CN-024', $nfData()));
        $common($html, $id, 'Nota fiscal');
        $save('cn-024', $html);
        $assert(str_contains($html, 'produção restrita') && str_contains($html, 'Abaixo de 80%') && str_contains($html, 'Certificado válido até') && str_contains($html, '10/01/2027')
            && !str_contains($html, '<b>BELAS') && !str_contains($html, '<i>Teste') && str_contains($html, '***.456.789-**') && !str_contains($html, 'name="password" value'), 'CN-024: 80%, certificado, tomador mascarado e escape');
        $assert(str_contains($html, '/notas/11/xml') && str_contains($html, '/notas/12/emitir') && str_contains($html, 'type="file"') && str_contains($html, 'enctype="multipart/form-data"')
            && substr_count($html, "name='csrf'") >= substr_count($html, '<form method="post"') && !str_contains($html, 'Exportar'), 'CN-024: ações, envio do certificado com CSRF e sem exportar');
        $html = $render('pages/condominiums/nfse', $layoutData->invoke($panel, $user, 'CN-024', $nfData(['canManage' => false])));
        $assert(!str_contains($html, '/notas/12/emitir') && !str_contains($html, 'type="file"') && !str_contains($html, '/nota-fiscal/moradores'), 'CN-024: sem manage só consulta');
        $html = $render('pages/condominiums/nfse', $layoutData->invoke($panel, $user, 'CN-024', $nfData()));
        $assert(str_contains($html, 'data-nfse-residents="0"') && str_contains($html, 'Nota para moradores: desligada') && str_contains($html, '/condominios/nota-fiscal/moradores')
            && str_contains($html, 'name="on" value="1"'), 'CN-024: nota para moradores nasce desligada, com botão Ligar (ADR 0808)');
        $html = $render('pages/condominiums/nfse', $layoutData->invoke($panel, $user, 'CN-024', $nfData(['nfse' => ['enabled' => true, 'residents_enabled' => true, 'environment' => 'restricted', 'condominium' => $nfCondo, 'list' => []]])));
        $assert(str_contains($html, 'data-nfse-residents="1"') && str_contains($html, 'name="on" value="0"') && str_contains($html, 'Desligar'), 'CN-024: chave ligada mostra Desligar');
        $html = $render('pages/condominiums/nfse', $layoutData->invoke($panel, $user, 'CN-024', $nfData(['nfse' => ['enabled' => false, 'environment' => 'restricted', 'condominium' => null,
            'list' => [['id' => 7, 'name' => 'Residencial <b>Belas Artes</b>', 'profile' => $nfProfile(), 'share' => $nfShare(['percent' => 82.0, 'level' => 'near']), 'certificate' => null]]]])));
        $assert(str_contains($html, 'Notas fiscais desligadas') && str_contains($html, '?condominio=7') && str_contains($html, 'Perto de 80%') && !str_contains($html, '<b>Belas'), 'CN-024: lista e chave desligada');
        $html = $render('pages/condominiums/nfse', $layoutData->invoke($panel, $user, 'CN-024', $nfData(['nfse' => null])));
        $assert(str_contains($html, 'Nota fiscal indisponível'), 'CN-024: sem banco');
        continue;
    }
    if ($id === 'CN-008') {
        // Honorários (ADR 0402): total mensal, contrato, pedido da nota só com a chave ligada, escape e CSRF.
        $contract = static fn (array $over = []): array => $over + ['id' => 3, 'condominium_id' => 7, 'monthly_fee_cents' => 250000, 'start_date' => '2026-01-01', 'end_date' => null,
            'due_day' => 10, 'service_description' => 'Honorários <b>x</b>', 'status' => 'active', 'notes' => null, 'updated_at' => '2026-11-14 10:00:00'];
        $feeRows = [['condominium_id' => 7, 'condominium_name' => '<b>Residencial</b>', 'contract' => $contract(), 'billable' => true, 'request' => null],
            ['condominium_id' => 8, 'condominium_name' => 'Beta', 'contract' => null, 'billable' => false, 'request' => null],
            ['condominium_id' => 9, 'condominium_name' => 'Gama', 'contract' => $contract(['id' => 4, 'condominium_id' => 9]), 'billable' => true,
                'request' => ['id' => 5, 'status' => 'requested', 'amount_cents' => 250000, 'requested_at' => '2026-11-14 10:00:00']]];
        $feesData = static fn (array $over = []): array => $over + ['fees' => ['competence' => '2026-11', 'nfse_enabled' => true, 'monthly_total_cents' => 500000, 'active_contracts' => 2, 'rows' => $feeRows],
            'feesCompetence' => '2026-11', 'feesEditing' => null, 'feesRequests' => [], 'feesError' => null, 'canManage' => true, 'flash' => null];
        $html = $render('pages/condominiums/management-fees', $layoutData->invoke($panel, $user, 'CN-008', $feesData()));
        $common($html, $id, 'Honorários');
        $save('cn-008', $html);
        // ADR 0811: Honorários só mostra a nota (pedir, emitir e cancelar ficam em Minha empresa › Nota fiscal).
        $assert(str_contains($html, 'R$ 5.000,00') && !str_contains($html, '/condominios/honorarios/7/nota') && !str_contains($html, '/emitir"')
            && !str_contains($html, '<b>Residencial') && str_contains($html, 'Notas fiscais ligadas') && str_contains($html, 'Solicitada'), 'CN-008: total, nota só para leitura e escape');
        $html = $render('pages/condominiums/management-fees', $layoutData->invoke($panel, $user, 'CN-008', $feesData(['fees' => ['nfse_enabled' => false] + $feesData()['fees']])));
        $assert(str_contains($html, 'Notas fiscais desligadas') && str_contains($html, 'Modo de teste'), 'CN-008: chave desligada');
        $issuedRequests = [['id' => 6, 'competence' => '2026-11', 'amount_cents' => 250000, 'status' => 'issued', 'cancel_reason' => null, 'requested_at' => '2026-11-05 08:00:00', 'origin' => 'monthly',
            'nfse_number' => '42', 'environment' => 'restricted', 'message' => null], ['id' => 7, 'competence' => '2026-12', 'amount_cents' => 250000, 'status' => 'blocked', 'cancel_reason' => null,
            'requested_at' => '2026-12-05 08:00:00', 'origin' => 'monthly', 'nfse_number' => null, 'environment' => 'restricted', 'message' => 'Falta o certificado A1 da Connect.']];
        $html = $render('pages/condominiums/management-fees', $layoutData->invoke($panel, $user, 'CN-008', $feesData(['feesEditing' => $feeRows[0], 'feesRequests' => $issuedRequests, 'canCompany' => true])));
        $assert(str_contains($html, 'name="monthly_fee"') && str_contains($html, 'value="2.500,00"') && str_contains($html, 'Falta o certificado A1') && str_contains($html, 'automática')
            && !str_contains($html, '/pedidos/') && !str_contains($html, 'id="nota-connect"') && !str_contains($html, '/honorarios/connect/') && str_contains($html, 'notas-fiscais?busca=') && str_contains($html, 'Notas fiscais da Connect</a>')
            && substr_count($html, "name='csrf'") >= substr_count($html, '<form method="post"') && !str_contains($html, 'Honorários <b>'), 'CN-008: contrato, histórico só leitura e atalho para Minha empresa');
        $html = $render('pages/condominiums/management-fees', $layoutData->invoke($panel, $user, 'CN-008', $feesData(['feesEditing' => $feeRows[0], 'feesRequests' => $issuedRequests, 'canCompany' => false])));
        $assert(!str_contains($html, 'Notas fiscais da Connect</a>') && !str_contains($html, 'notas-fiscais?busca'), 'CN-008: atalho de Minha empresa só para o Admin global');
        $html = $render('pages/condominiums/management-fees', $layoutData->invoke($panel, $user, 'CN-008', $feesData(['fees' => null])));
        $assert(str_contains($html, 'Honorários indisponíveis'), 'CN-008: sem banco');
        continue;
    }
    if ($id === 'CN-019') {
        // Uso dos aplicativos (ADR 0732): cartões, aparelhos por app, moradores com por onde, equipe só com permissão, escape.
        $resident = static fn (array $over = []): array => $over + ['resident_id' => 1, 'name' => 'Maria <b>Souza</b>', 'relationship' => 'owner', 'relationship_label' => 'Proprietário',
            'user_id' => 9, 'condominium_id' => 7, 'condominium_name' => 'Residencial Jardim das Acácias', 'unit_label' => 'A-101', 'situation' => 'ativo',
            'first_at' => '2026-11-10 08:00:00', 'last_at' => '2026-11-29 09:00:00', 'via' => ['app:morador:ios' => '2026-11-29 09:00:00', 'web:resident:desktop' => '2026-11-20 10:00:00'], 'platforms' => ['ios', 'web']];
        $usageData = static fn (array $over = []): array => $over + ['usageContext' => 7, 'usageError' => null, 'usage' => [
            'summary' => ['people' => 3, 'with_account' => 2, 'entered' => 1, 'never' => 1, 'no_account' => 1, 'active' => 1, 'ios' => 1, 'android' => 0, 'web' => 1],
            'condominiums' => [], 'residents' => [$resident(), $resident(['resident_id' => 2, 'name' => 'João Lima', 'situation' => 'nunca', 'first_at' => null, 'last_at' => null, 'via' => [], 'platforms' => []])],
            'team' => [['user_id' => 3, 'name' => 'Rafael Equipe', 'roles' => 'Operador', 'situation' => 'ativo', 'first_at' => '2026-11-01 08:00:00', 'last_at' => '2026-11-29 08:00:00', 'via' => ['app:sac:android' => '2026-11-29 08:00:00']]],
            'devices' => ['morador' => ['ios' => 1, 'android' => 2, 'web' => 0, 'other' => 0, 'active' => 2], 'portaria' => ['ios' => 0, 'android' => 0, 'web' => 0, 'other' => 1, 'active' => 1]],
            'online' => [['name' => 'Maria Souza', 'via' => 'App do morador · iPhone', 'at' => '2026-11-29 09:00:00']],
            'web_since' => '2026-11-29', 'filters' => ['situacao' => '', 'plataforma' => '']]];
        $html = $render('pages/reports/app-usage', $layoutData->invoke($panel, $user, 'CN-019', $usageData()));
        $common($html, $id, 'Uso dos aplicativos');
        $save('cn-019', $html);
        $assert(str_contains($html, 'App do morador · iPhone') && str_contains($html, 'Morador no navegador · computador') && str_contains($html, 'Nunca entrou')
            && str_contains($html, 'SAC · Android') && str_contains($html, 'id="au-team"') && !str_contains($html, 'Maria <b>') && str_contains($html, 'data-erp-print'), 'CN-019: por onde, situação, equipe, escape e imprimir');
        $html = $render('pages/reports/app-usage', $layoutData->invoke($panel, $user, 'CN-019', $usageData(['usage' => ['team' => null] + $usageData()['usage']])));
        $assert(!str_contains($html, 'id="au-team"'), 'CN-019: equipe só com erp.users.view');
        $html = $render('pages/reports/app-usage', $layoutData->invoke($panel, $user, 'CN-019', $usageData(['usage' => null, 'usageError' => 'Condomínio não encontrado no seu escopo.'])));
        $assert(str_contains($html, 'Condomínio não encontrado'), 'CN-019: fora do escopo');
        continue;
    }
    if ($id === 'CN-025') {
        // Prévia da cobrança do mês (ADR 0786): colunas, falta emitir, sem cobrança, variação, detalhe com links e escape.
        $item = static fn (array $over = []): array => $over + ['unit_id' => 1, 'source' => 'issued', 'column' => 'Taxa <condominial>', 'description' => 'Taxa 2026-12 — <b>101</b>',
            'amount_cents' => 50000, 'due_on' => '2026-12-10', 'paid' => false, 'entry_id' => 9];
        $assembled = \Source\Services\Erp\MonthlyBillingPreview::assemble([1 => ['label' => 'A-101', 'active' => true], 2 => ['label' => 'A-102', 'active' => true]],
            [$item(), $item(['source' => 'reading', 'column' => 'Água', 'kind' => 'agua', 'amount_cents' => 4000, 'description' => 'Água 2026-12', 'due_on' => null, 'entry_id' => null])], [1 => 40000]);
        $pvData = static fn (array $over = []): array => $over + ['previewReady' => true, 'previewContext' => 7, 'previewError' => null, 'previewCompetence' => '2026-12', 'previewUnit' => 1,
            'preview' => ['condominium_id' => 7, 'competence' => '2026-12', 'previous_competence' => '2026-11'] + $assembled];
        $html = $render('pages/finance/billing-preview', $layoutData->invoke($panel, $user, 'CN-025', $pvData()));
        $common($html, $id, 'Prévia da cobrança do mês');
        $save('cn-025', $html);
        $assert(str_contains($html, 'Taxa &lt;condominial&gt;') && !str_contains($html, '<b>101</b>') && str_contains($html, 'R$ 540,00') && str_contains($html, 'Sem cobrança')
            && str_contains($html, '+35%') && str_contains($html, 'Faturar em Leituras') && str_contains($html, 'tipo=agua') && str_contains($html, 'id="bp-detail"')
            && str_contains($html, 'unidade=2') && str_contains($html, 'data-erp-print'), 'CN-025: colunas, total, sem cobrança, variação, detalhe com link e escape');
        $html = $render('pages/finance/billing-preview', $layoutData->invoke($panel, $user, 'CN-025', $pvData(['previewContext' => null, 'preview' => null])));
        $assert(str_contains($html, 'Escolha um condomínio'), 'CN-025: pede o condomínio da barra');
        $html = $render('pages/finance/billing-preview', $layoutData->invoke($panel, $user, 'CN-025', $pvData()));
        $assert(str_contains($html, 'Confira antes de gerar os boletos') && str_contains($html, '1 unidade(s) sem cobrança') && str_contains($html, 'Emitir em Faturas'), 'CN-025: aviso do que conferir antes dos boletos');
        $okPreview = \Source\Services\Erp\MonthlyBillingPreview::assemble([1 => ['label' => 'A-101', 'active' => true]], [$item()], [1 => 50000]);
        $html = $render('pages/finance/billing-preview', $layoutData->invoke($panel, $user, 'CN-025', $pvData(['preview' => ['condominium_id' => 7, 'competence' => '2026-12', 'previous_competence' => '2026-11'] + $okPreview])));
        $assert(str_contains($html, 'Tudo conferido.') && str_contains($html, '/cobranca/boletos'), 'CN-025: tudo certo leva para gerar os boletos');
        $dupPreview = \Source\Services\Erp\MonthlyBillingPreview::assemble([1 => ['label' => 'A-101', 'active' => true]], [$item(), $item(['source' => 'draft', 'entry_id' => null])], []);
        $html = $render('pages/finance/billing-preview', $layoutData->invoke($panel, $user, 'CN-025', $pvData(['preview' => ['condominium_id' => 7, 'competence' => '2026-12', 'previous_competence' => '2026-11'] + $dupPreview])));
        $assert(str_contains($html, 'Em dobro?') && str_contains($html, 'possível cobrança em dobro'), 'CN-025: possível cobrança em dobro na unidade');
        $html = $render('pages/finance/billing-preview', $layoutData->invoke($panel, $user, 'CN-025', $pvData()));
        $assert(!str_contains($html, 'data-erp-billing-issue') && !str_contains($html, 'Emitir boletos'), 'CN-025: sem erp.bank_charges.manage, sem emissão em lote');
        $issuePreview = \Source\Services\Erp\MonthlyBillingPreview::assemble([1 => ['label' => 'A-101', 'active' => true], 2 => ['label' => 'A-102', 'active' => true]],
            [$item(), $item(['unit_id' => 2, 'source' => 'draft', 'entry_id' => null])], []);
        $html = $render('pages/finance/billing-preview', $layoutData->invoke($panel, $user, 'CN-025', $pvData(['previewCanIssue' => true,
            'preview' => ['condominium_id' => 7, 'competence' => '2026-12', 'previous_competence' => '2026-11'] + $issuePreview])));
        $assert(str_contains($html, 'data-erp-billing-issue data-api=') && str_contains($html, '/api/v1/bank-charges/units') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html)
            && str_contains($html, 'data-billing-issue-all') && str_contains($html, 'id="billing-issue"') && substr_count($html, 'data-billing-issue-unit') === 2
            && (bool)preg_match('~value="2" data-billing-issue-unit disabled~', $html) && !preg_match('~value="1" data-billing-issue-unit disabled~', $html),
            'CN-025: marcar unidades e emitir os boletos de uma vez; unidade com algo a emitir não marca (ADR 0792)');
        $html = $render('pages/finance/billing-preview', $layoutData->invoke($panel, $user, 'CN-025', $pvData(['previewUnit' => null])));
        $assert(!str_contains($html, 'id="bp-detail"'), 'CN-025: detalhe só com ?unidade');
        continue;
    }
    if ($id === 'CN-014') {
        // App da portaria (ADR 0696): aparelhos e porteiros, código de ativação uma vez, escape e CSRF.
        $ghData = static fn (array $over = []): array => $over + ['gatehouseContext' => 7, 'gatehouseError' => null, 'canManage' => true, 'flash' => null,
            'gatehouseCode' => ['code' => 'ABCD-EF23', 'expires_at' => '2026-11-29 10:00:00', 'device_id' => 1],
            'gatehouseApp' => ['gatehouses' => [['id' => 3, 'name' => 'Portaria <b>principal</b>']],
                'devices' => [['id' => 1, 'label' => 'Tablet <script>', 'state' => 'active', 'gatehouse_name' => 'Portaria <b>principal</b>', 'last_seen_at' => '2026-11-28 09:00:00'],
                    ['id' => 2, 'label' => 'Celular', 'state' => 'revoked', 'gatehouse_name' => null, 'last_seen_at' => null]],
                'staff' => [['id' => 5, 'name' => 'José <i>Carlos</i>', 'status' => 'active', 'locked' => true, 'last_shift' => '2026-11-28 07:00:00']]]];
        $html = $render('pages/operational/gatehouse-app', $layoutData->invoke($panel, $user, 'CN-014', $ghData()));
        $common($html, $id, 'App da portaria');
        $save('cn-014', $html);
        $assert(str_contains($html, 'ABCD-EF23') && !str_contains($html, 'Tablet <script>') && !str_contains($html, 'José <i>') && !str_contains($html, 'Portaria <b>')
            && substr_count($html, "name='csrf'") >= substr_count($html, 'method="post"') && substr_count($html, 'method="post"') >= 3, 'CN-014: código, escape e CSRF');
        $html = $render('pages/operational/gatehouse-app', $layoutData->invoke($panel, $user, 'CN-014', $ghData(['gatehouseCode' => null, 'canManage' => false])));
        $assert(!str_contains($html, 'ABCD-EF23') && !str_contains($html, 'app-da-portaria/aparelhos') && !str_contains($html, 'app-da-portaria/porteiros')
            && str_contains($html, 'Tablet &lt;script&gt;'), 'CN-014: sem gerenciar, só leitura');
        $html = $render('pages/operational/gatehouse-app', $layoutData->invoke($panel, $user, 'CN-014', $ghData(['gatehouseContext' => null, 'gatehouseApp' => null, 'gatehouseCode' => null])));
        $assert(str_contains($html, 'Escolha um condomínio'), 'CN-014: sem condomínio na barra');
        continue;
    }
    if ($id === 'CN-012') {
        // Unidades da imobiliária (ADR 0684): só leitura, situação de pagamento, contato mascarado e escape.
        $pay = static fn (array $over = []): array => $over + ['situation' => 'em_dia', 'overdue_count' => 0, 'overdue_cents' => 0, 'oldest_overdue_on' => null, 'open_cents' => 0, 'last_paid_on' => '2026-11-08'];
        $partnerData = static fn (array $over = []): array => $over + ['partnerError' => null, 'partnerAsOf' => '2026-11-20', 'partner' => [
            ['id' => 7, 'name' => '<b>Residencial</b>', 'condominium_id' => 7, 'as_of' => '2026-11-20',
                'units' => [['id' => 1, 'label' => 'A-101', 'type' => 'apartamento', 'status' => 'active', 'payment' => $pay(['situation' => 'em_atraso', 'overdue_count' => 2, 'overdue_cents' => 130000, 'oldest_overdue_on' => '2026-09-10'])],
                    ['id' => 2, 'label' => 'A-102', 'type' => 'apartamento', 'status' => 'active', 'payment' => $pay()]],
                'residents' => [['unit_id' => 1, 'name' => 'Bia <i>', 'relationship' => 'tenant', 'email' => 'b**@x.test', 'phone' => '*******4321', 'document' => null]]],
            ['id' => 8, 'name' => 'Beta', 'condominium_id' => 8, 'as_of' => '2026-11-20', 'units' => [], 'residents' => []]]];
        $html = $render('pages/condominiums/partner-units', $layoutData->invoke($panel, $user, 'CN-012', $partnerData()));
        $common($html, $id, 'Unidades da imobiliária');
        $save('cn-012', $html);
        $assert(str_contains($html, 'Em atraso') && str_contains($html, 'Em dia') && str_contains($html, 'R$ 1.300,00') && str_contains($html, '10/09/2026')
            && str_contains($html, '*******4321') && !str_contains($html, '<b>Residencial') && !str_contains($html, 'Bia <i>') && !str_contains($html, 'action="' . $erpRoot . '/condominios/imobiliaria')
            && str_contains($html, 'Nenhuma unidade ligada à sua imobiliária'), 'CN-012: situação, máscara, escape e só leitura');
        $html = $render('pages/condominiums/partner-units', $layoutData->invoke($panel, $user, 'CN-012', $partnerData(['partner' => null])));
        $assert(str_contains($html, 'Unidades indisponíveis'), 'CN-012: sem banco');
        continue;
    }
    if ($id === 'CN-011') {
        // Propostas (ADR 0644 e 0653): lista com alerta de novas, filtros, escape, o detalhe com gerar/enviar e a nova proposta.
        $row = ['id' => 7, 'protocol' => 'PROP-261122-ABC123', 'name' => '<b>Ana</b>', 'email' => 'ana@example.test', 'whatsapp' => '(11) 99999-0000', 'condominium' => 'Residencial <i>Teste</i>',
            'units' => 40, 'profile' => 'sindico', 'profile_label' => 'Síndico', 'message' => "Quero <script>x</script>\nproposta", 'status' => 'new', 'status_label' => 'Nova', 'assigned_to' => null,
            'source_url' => null, 'origin' => 'site', 'origin_label' => 'Site (Solicite uma proposta)', 'created_by' => null,
            'quote' => \Source\Services\Proposals\ProposalComposer::quote(40, 1250, null, 60000), 'marketing_consent' => false, 'contacted_at' => null, 'created_at' => '2026-11-22 10:00:00'];
        $listData = static fn (array $over = []): array => $over + ['proposalSearch' => '', 'proposalStatus' => '', 'proposalError' => null, 'flash' => null,
            'proposalStats' => ['total' => 3, 'new' => 2, 'progress' => 1, 'won' => 0], 'proposalList' => ['data' => [$row], 'total' => 1, 'page' => 1, 'pages' => 1, 'per_page' => 20]];
        $html = $render('pages/communication/proposals', $layoutData->invoke($panel, $user, 'CN-011', $listData()));
        $common($html, $id, 'Propostas');
        $save('cn-011', $html);
        $assert(str_contains($html, 'comunicacao/propostas/nova"') && !str_contains($html, 'Abrir no Studio'), 'CN-011: botão Nova proposta, sem Studio');
        $assert(str_contains($html, 'data-erp-proposal-alert') && str_contains($html, '2 propostas novas aguardando contato') && str_contains($html, 'comunicacao/propostas/7"')
            && !str_contains($html, '<b>Ana') && !str_contains($html, '<i>Teste') && str_contains($html, 'class="is-new"'), 'CN-011: alerta, link do pedido e escape');
        $html = $render('pages/communication/proposals', $layoutData->invoke($panel, $user, 'CN-011', $listData(['proposalStats' => ['total' => 1, 'new' => 0, 'progress' => 0, 'won' => 1],
            'proposalList' => ['data' => [], 'total' => 0, 'page' => 1, 'pages' => 1, 'per_page' => 20]])));
        $assert(!str_contains($html, 'data-erp-proposal-alert') && str_contains($html, 'Nenhuma proposta encontrada'), 'CN-011: sem novas, sem alerta');
        $html = $render('pages/communication/proposals', $layoutData->invoke($panel, $user, 'CN-011', $listData(['proposalError' => 'Sem banco.', 'proposalList' => null, 'proposalStats' => null])));
        $assert(str_contains($html, 'Propostas indisponíveis'), 'CN-011: sem banco');
        $reply = \Source\Services\Proposals\ProposalComposer::defaults($row);
        $html = $render('pages/communication/proposal', $layoutData->invoke($panel, $user, 'CN-011', ['proposal' => $row, 'proposalTeam' => [['id' => 3, 'name' => 'Equipe <x>']],
            'proposalResponses' => [['id' => 1, 'subject' => 'Proposta <x>', 'template_type' => 'syndic', 'status' => 'sent', 'has_pdf' => true, 'queued_at' => null, 'created_at' => '2026-11-22 11:00:00']],
            'proposalReply' => $reply, 'proposalErrors' => [], 'flash' => null]));
        $assert(str_contains($html, 'action="' . erp_url('/comunicacao/propostas/7') . '"') && substr_count($html, "name='csrf'") >= substr_count($html, 'method="post"')
            && !str_contains($html, '<script>x') && !str_contains($html, 'Equipe <x>') && !str_contains($html, 'Proposta <x>') && !str_contains($html, '/studio/proposals/7')
            && str_contains($html, 'name="assigned_to"') && str_contains($html, 'action="' . erp_url('/comunicacao/propostas/7/resposta') . '"') && str_contains($html, 'enctype="multipart/form-data"')
            && str_contains($html, 'name="pdf_administrator"') && str_contains($html, 'name="pdf_syndic"') && str_contains($html, 'value="save" data-erp-no-confirm') && str_contains($html, 'value="send"')
            && str_contains($html, erp_url('/comunicacao/propostas/7/pdf/1')) && str_contains($html, erp_url('/comunicacao/propostas/7/reenviar')) && str_contains($html, 'Síndico profissional'), 'CN-011: detalhe com CSRF, escape, anexar/enviar e PDFs');
        $assert(str_contains($html, erp_url('/comunicacao/propostas/7/calculo')) && str_contains($html, 'value="12,50"') && str_contains($html, 'R$ 500,00') && str_contains($html, 'R$ 6.000,00')
            && str_contains($html, 'Não, abaixo do mínimo') && str_contains($html, 'data-proposal-quote'), 'CN-011: conta da proposta');
        $html = $render('pages/communication/proposal', $layoutData->invoke($panel, $user, 'CN-011', ['proposal' => $row, 'proposalTeam' => [], 'proposalResponses' => [],
            'proposalReply' => ['subject' => ''] + $reply, 'proposalErrors' => ['subject' => 'Preencha o assunto do e-mail.', 'pdf' => 'Anexe pelo menos um PDF.'], 'flash' => null]));
        $assert(str_contains($html, 'Preencha o assunto do e-mail.') && str_contains($html, 'aria-invalid="true"') && str_contains($html, 'Nenhum PDF anexado'), 'CN-011: erro do formulário da proposta');
        $html = $render('pages/communication/proposal-new', $layoutData->invoke($panel, $user, 'CN-011', ['proposalForm' => ['name' => '<b>Zé</b>', 'origin' => 'whatsapp'], 'proposalErrors' => ['email' => 'Informe um e-mail válido.']]));
        $assert(str_contains($html, 'action="' . erp_url('/comunicacao/propostas/nova') . '"') && substr_count($html, "name='csrf'") >= substr_count($html, 'method="post"')
            && !str_contains($html, '<b>Zé') && str_contains($html, 'name="requested"') && str_contains($html, 'value="whatsapp" selected') && str_contains($html, 'Informe um e-mail válido.'), 'CN-011: nova proposta com CSRF, escape e aceite');
        continue;
    }
    if ($id === 'CN-009') {
        // Dados pessoais (LGPD, ADR 0332): busca por POST com CSRF, relatório, prévia da anonimização e bloqueios.
        $report = ['total' => 3, 'account' => null, 'residents' => ['rows' => [['id' => 4, 'name' => '<b>Ana</b>', 'condominium' => 'Residencial Teste', 'unit_label' => 'A-101',
            'relationship' => 'tenant', 'status' => 'inactive', 'ends_on' => '2026-10-31', 'deleted_at' => null]], 'truncated' => false],
            'invitations' => ['rows' => [], 'truncated' => false], 'visitors' => ['rows' => [['id' => 1]], 'truncated' => false], 'vehicles' => ['rows' => [], 'truncated' => false],
            'pets' => ['rows' => [], 'truncated' => false], 'receivables' => ['rows' => [['id' => 9]], 'truncated' => false], 'tickets' => ['rows' => [], 'truncated' => false]];
        $plan = ['residents' => [4], 'invitations' => [], 'visitors' => [1], 'vehicles' => [], 'pets' => [], 'tickets' => [], 'kept' => ['receivables' => 1]];
        $privacyData = static fn (array $over = []): array => $over + ['privacyDocument' => '529.982.247-25', 'privacyEmail' => '', 'privacyReport' => null, 'privacyPreview' => null,
            'privacyError' => null, 'canAnonymize' => true, 'privacyDatabase' => true, 'flash' => null];
        $html = $render('pages/settings/privacy', $layoutData->invoke($panel, $user, 'CN-009', $privacyData()));
        $common($html, $id, 'Dados pessoais (LGPD)');
        $assert(str_contains($html, 'data-privacy-search') && !str_contains($html, 'data-privacy-report') && str_contains($html, 'configuracoes/dados-pessoais"') && !str_contains($html, '/dados-pessoais/anonimizar'), 'CN-009: só o formulário de busca');
        $html = $render('pages/settings/privacy', $layoutData->invoke($panel, $user, 'CN-009', $privacyData(['privacyReport' => $report, 'privacyPreview' => ['confirmed' => false, 'blockers' => [], 'plan' => $plan]])));
        $save('cn-009', $html);
        $assert(str_contains($html, 'data-privacy-report') && str_contains($html, '/configuracoes/dados-pessoais/baixar') && str_contains($html, '/configuracoes/dados-pessoais/anonimizar')
            && str_contains($html, 'data-confirm-undo="nao"') && !str_contains($html, '<b>Ana') && str_contains($html, 'Inquilino')
            && substr_count($html, "name='csrf'") >= substr_count($html, 'method="post"'), 'CN-009: relatório, baixar, anonimizar com confirmação, escape e CSRF');
        $html = $render('pages/settings/privacy', $layoutData->invoke($panel, $user, 'CN-009', $privacyData(['privacyReport' => $report, 'privacyPreview' => ['confirmed' => false,
            'blockers' => [['code' => 'open_receivable', 'id' => 9, 'message' => 'A conta #9 ainda está em aberto com essa pessoa como pagadora.']], 'plan' => $plan]])));
        $assert(!str_contains($html, '/dados-pessoais/anonimizar') && str_contains($html, 'A conta #9 ainda está em aberto'), 'CN-009: bloqueio esconde o botão');
        $html = $render('pages/settings/privacy', $layoutData->invoke($panel, $user, 'CN-009', $privacyData(['privacyReport' => $report, 'canAnonymize' => false, 'privacyPreview' => ['confirmed' => false, 'blockers' => [], 'plan' => $plan]])));
        $assert(!str_contains($html, '/dados-pessoais/anonimizar') && str_contains($html, '/dados-pessoais/baixar'), 'CN-009: sem erp.users.manage não anonimiza');
        $html = $render('pages/settings/privacy', $layoutData->invoke($panel, $user, 'CN-009', $privacyData(['privacyDatabase' => false])));
        $assert(str_contains($html, 'Dados pessoais indisponíveis'), 'CN-009: sem banco');
        continue;
    }
    if ($id === 'AP-004') {
        // /erp/condominios usa dados reais (Condominiums + CondominiumScope); aqui, amostra fixa.
        $template = 'pages/condominiums/index';
        $data = $layoutData->invoke($panel, $user, 'AP-004', ['condominiums' => [
            ['id' => 7, 'name' => '<b>Residencial</b> Exemplo', 'document' => '12345678000195', 'status' => 'active'],
            ['id' => 9, 'name' => 'Edifício Exemplo', 'document' => null, 'status' => 'inactive'],
        ]], 'Condomínios');
        $html = $render($template, $data);
        $common($html, $id, 'Condomínios');
        $assert(str_contains($html, '&lt;b&gt;Residencial') && str_contains($html, '12.345.678/0001-95') && str_contains($html, $erpRoot . '/condominios/7'), 'AP-004: dados reais escapados e com link de detalhe');
        $show = $render('pages/condominiums/show', $layoutData->invoke($panel, $user, 'AP-004', ['condominium' => ['id' => 9, 'name' => 'Edifício Exemplo', 'document' => null, 'status' => 'inactive']], 'Edifício Exemplo'));
        $assert(str_contains($show, 'Inativo') && str_contains($show, 'Cadastros do condomínio') && str_contains($show, '<a href="' . $erpRoot . '/condominios">Condomínios</a>'), 'AP-004: detalhe com cadastros vinculados e trilha de volta');
        $user->granted = ['erp.access'];
        $denied = $render('pages/condominiums/index', $layoutData->invoke($panel, $user, 'AP-004', ['condominiums' => []], 'Condomínios'));
        $assert(!str_contains($denied, '<a href="' . $erpRoot . '/condominios"'), 'sem erp.condominiums.view: item some do menu');
        $user->granted = ['*'];
        continue;
    }
    [$template, $data] = $panel->pageView($user, $id);
    $html = $render($template, $data);
    if ($template === 'pages/system/not-ready') {
        // Tela que ainda não funciona (ADR 0717): diz o motivo, sem o modelo com dados inventados.
        $assert(isset(\Source\Controllers\Erp\Connect\Panel::NOT_READY[$id]), "$id: só telas listadas em NOT_READY");
        $assert(str_contains($html, 'Esta tela ainda não funciona') && !str_contains($html, 'registros de demonstração'), "$id: estado honesto, sem demonstração");
        $common($html, $id, $page['name']);
        continue;
    }
    $kinds[$page['kind']] = ($kinds[$page['kind']] ?? 0) + 1;
    $common($html, $id, $page['name']);
    $assert($template === 'pages/modules/' . $page['kind'], "$id: template do tipo {$page['kind']}");
    $assert(!str_contains($html, 'Interface em construção'), "$id: não usa a página genérica");
    $assert(str_contains($html, $page['spec']), "$id: rastreabilidade da ficha");
    preg_match_all('~\sid="([^"]+)"~', $html, $ids);
    $dupes = array_keys(array_filter(array_count_values($ids[1]), static fn (int $n): bool => $n > 1));
    $assert($dupes === [], "$id: ids duplicados " . implode(',', $dupes));
    $expect = [
        'list' => ['data-erp-table data-per-page', 'role="tablist"', '-delete"', 'class="erp-filters"'],
        'report' => ['data-erp-table data-per-page', 'Parâmetros do relatório', 'Exportar'],
        'form' => ['data-erp-validate', 'data-erp-summary', 'Confirmar'],
        'import' => ['type="file"', 'erp-steps', 'Pré-visualização'],
        'settings' => ['Salvar configurações', 'Histórico de alterações'],
        'document' => ['Emitir documento', 'erp-doc-preview'],
        'chart' => ['erp-bars', '<caption>'],
        'closing' => ['Fechar competência', 'Checklist do fechamento'],
        'dashboard' => ['erp-kpi', 'erp-bars'],
    ][$page['kind']] ?? [];
    foreach ($expect as $needle) $assert(str_contains($html, $needle), "$id ({$page['kind']}): contém $needle");
    if ($page['kind'] === 'report' && str_contains(json_encode($data['spec']['columns']), ':money')) $assert(str_contains($html, '<tfoot>'), "$id: total no rodapé");
    $assert((bool)preg_match('~<a href="' . preg_quote($erpRoot . $page['route'], '~') . '" aria-current="page"~', $html) || in_array($page['group'], ['relatorios', 'operacional', 'configuracoes', 'financeiro'], true), "$id: link ativo na sidebar");
    preg_match_all('~href="' . preg_quote('https://' . $smokeHost, '~') . '(' . preg_quote($erpPrefix, '~') . '/[^"#]*)~', $html, $m);
    foreach ($m[1] as $h) $hrefs[$h] = true;
    $save('page-' . strtolower($id), $html);
}

// Links internos apontam para rotas registradas
$registered = [$erpPrefix . '/seguranca' => true, $erpPrefix . '/dashboard' => true, $erpPrefix . '/configuracoes' => true, $erpPrefix . '/login' => true, $erpPrefix . '/sair' => true];
foreach ($catalog['pages'] as $p) $registered[$erpPrefix . $p['route']] = true;
foreach ($catalog['groups'] as $g) if ($g['prefix'] !== '') $registered[$erpPrefix . $g['prefix']] = true;
$registered['/studio/seguranca/2fa'] = true; // registrada também no host do ERP (index.php)
// Alternador de ambiente (ADR 0034): /ambiente/{environment} vale em qualquer host, sem o prefixo do ERP (index.php).
foreach (Source\Services\Environments::keys() as $environment) $registered['/ambiente/' . $environment] = true;
foreach (array_keys($hrefs) as $h) if (!str_starts_with($h, '/container/')) $assert(isset($registered[$h]), "link sem rota: $h");

// Estados
foreach ([[403, false], [404, true]] as [$code, $nav]) {
    $data = $layoutData->invoke($panel, $user, null, ['stateCode' => $code, 'stateTitle' => "Estado $code", 'stateMessage' => 'Mensagem', 'withNavigation' => $nav], "Estado $code");
    $html = $render('pages/system/state', $data);
    $assert(str_contains($html, "Erro $code"), "estado $code");
    $assert($nav === str_contains($html, 'erp-sidebar"'), "estado $code: navegação " . ($nav ? 'visível' : 'oculta'));
}
// Fechamento mensal (AP-030) com dados reais ($closing de FinanceScreens::closingData, ADR 0032): um condomínio
// aberto, fechado e reaberto, sem permissão de fechar, e "Todos" (só consulta).
$closingRow = static fn (array $over = []): array => $over + [
    'condominium_id' => 7, 'condominium_name' => 'Residencial <Exemplo>', 'status' => 'open', 'closed_at' => null, 'reopened_at' => null, 'reopen_reason' => null,
    'revenue_cents' => 9632000, 'expense_cents' => 8894715, 'open_revenue_cents' => 120000, 'open_expense_cents' => 0, 'result_cents' => 737285, 'entries' => 41,
];
$closingPage = static function (?int $condominium, array $rows, bool $manage, string $name = '') use ($panel, $user, $layoutData, $render, $save): string {
    $closing = ['competence' => '2026-10', 'condominium_id' => $condominium, 'rows' => $rows, 'totals' => Source\Services\Erp\MonthClosing::overviewTotals($rows)];
    $html = $render('pages/modules/closing', $layoutData->invoke($panel, $user, 'AP-030', ['closing' => $closing, 'closingCompetence' => '2026-10', 'canManageClosing' => $manage]));
    if ($name !== '') $save('page-ap-030-' . $name, $html);
    return $html;
};
$html = $closingPage(7, [$closingRow()], true, 'open');
$assert(str_contains($html, 'action="' . $erpRoot . '/financeiro/fechamento-mensal/fechar"') && str_contains($html, 'name="competence" value="2026-10"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, 'data-erp-confirm='), 'AP-030: aberta oferece Fechar (POST com CSRF, competência e confirmação)');
$assert(str_contains($html, 'R$ 96.320,00') && str_contains($html, 'R$ 7.372,85') && str_contains($html, 'Residencial &lt;Exemplo&gt;') && str_contains($html, 'Ainda há lançamentos em aberto') && !str_contains($html, '/reabrir') && !str_contains($html, 'Checklist do fechamento'), 'AP-030: resumo real escapado, sem demonstração e sem Reabrir');
$html = $closingPage(7, [$closingRow(['status' => 'closed', 'closed_at' => '2026-11-02 10:30:00', 'revenue_cents' => 100000, 'expense_cents' => 150000, 'result_cents' => -50000, 'open_revenue_cents' => 0])], true, 'closed');
$assert(str_contains($html, 'Fechada em 02/11/2026 10:30') && str_contains($html, '-R$ 500,00') && str_contains($html, 'action="' . $erpRoot . '/financeiro/fechamento-mensal/reabrir"') && str_contains($html, 'name="reason" minlength="5" maxlength="255" required') && !str_contains($html, '/fechamento-mensal/fechar"'), 'AP-030: fechada oferece Reabrir com motivo de 5 a 255 caracteres');
$html = $closingPage(7, [$closingRow(['status' => 'reopened', 'reopened_at' => '2026-11-03 08:00:00', 'reopen_reason' => 'Energia <errada>'])], true);
$assert(str_contains($html, 'Reaberta em 03/11/2026 08:00') && str_contains($html, 'Energia &lt;errada&gt;') && str_contains($html, '/fechamento-mensal/fechar"'), 'AP-030: reaberta mostra o motivo e permite fechar de novo');
$html = $closingPage(7, [$closingRow()], false);
$assert(str_contains($html, 'R$ 96.320,00') && !str_contains($html, '/fechamento-mensal/fechar"') && !str_contains($html, '/reabrir"'), 'AP-030: sem erp.closing.manage só consulta');
$html = $closingPage(null, [$closingRow(['status' => 'closed']), $closingRow(['condominium_id' => 9, 'condominium_name' => 'Edifício Dois'])], false, 'all');
$assert(str_contains($html, '1 de 2 fechados') && str_contains($html, 'Edifício Dois') && str_contains($html, 'escolha um condomínio na barra superior') && !str_contains($html, 'method="post" action="' . $erpRoot . '/financeiro'), 'AP-030: em Todos lista cada condomínio e pede para escolher um antes de fechar');

// ADR 0313: mês anterior em aberto vira alerta com link e trava o botão Fechar; em "Todos" aparece por condomínio.
$html = $closingPage(7, [$closingRow(['pending_before' => ['2026-08', '2026-09']])], true, 'order');
$assert(str_contains($html, 'data-closing-order') && str_contains($html, 'Há 2 meses anteriores em aberto') && str_contains($html, '?competencia=2026-08">08/2026</a>') && (bool)preg_match('~<button type="submit" class="erp-btn erp-btn--primary" disabled~', $html), 'AP-030: meses anteriores abertos alertam e travam o Fechar');
$html = $closingPage(7, [$closingRow()], true);
$assert(!str_contains($html, 'data-closing-order') && !(bool)preg_match('~erp-btn--primary" disabled~', $html), 'AP-030: sem mês anterior aberto, sem alerta');
$html = $closingPage(null, [$closingRow(['pending_before' => ['2026-09']]), $closingRow(['condominium_id' => 9, 'condominium_name' => 'Edifício Dois'])], false);
$assert(str_contains($html, '1 condomínio(s) com mês anterior em aberto') && str_contains($html, 'antes: 09/2026'), 'AP-030: em Todos mostra quem tem mês anterior aberto');

// Faturas (AP-032) com dados reais ($invoices de FinanceScreens::invoiceData, ADR 0033): lista, ações pela API e estados.
$invoiceRow = static fn (array $over = []): array => $over + [
    'id' => 5, 'condominium_id' => 7, 'condominium_name' => 'Residencial <Exemplo>', 'invoice_type_id' => 2, 'type_name' => 'Taxa <condominial>',
    'competence' => '2026-11', 'due_on' => '2026-11-10', 'status' => 'draft', 'status_label' => 'Em preparação', 'units_count' => 48, 'amount_cents' => 4320000,
    'notes' => null, 'issued_at' => null, 'cancelled_at' => null, 'cancel_reason' => null,
];
$invoicePage = static function (array $rows, bool $manage, string $name = '') use ($panel, $user, $layoutData, $render, $save): string {
    $invoices = ['data' => $rows, 'total' => count($rows), 'page' => 1, 'per_page' => 25, 'pages' => count($rows) > 0 ? 2 : 0];
    $html = $render('pages/finance/invoices', $layoutData->invoke($panel, $user, 'AP-032', ['invoices' => $invoices, 'canManageInvoices' => $manage]));
    if ($name !== '') $save('page-ap-032-' . $name, $html);
    return $html;
};
$html = $invoicePage([$invoiceRow(), $invoiceRow(['id' => 6, 'status' => 'issued', 'status_label' => 'Emitida']), $invoiceRow(['id' => 8, 'status' => 'cancelled', 'status_label' => 'Cancelada', 'cancel_reason' => 'Rateio <revisto>'])], true, 'list');
$common($html, 'AP-032', 'Faturas');
$assert(str_contains($html, 'data-erp-invoices data-api="https://' . $smokeHost . '/api/v1/invoices"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html), 'AP-032: tela real fala com /api/v1/invoices e leva o CSRF');
$assert(str_contains($html, 'Taxa &lt;condominial&gt;') && str_contains($html, 'Rateio &lt;revisto&gt;') && str_contains($html, 'R$ 43.200,00') && str_contains($html, '10/11/2026') && !str_contains($html, 'Interface proposta'), 'AP-032: lista real escapada, sem demonstração');
$assert(substr_count($html, 'data-invoice-issue=') === 1 && substr_count($html, 'data-invoice-cancel=') === 2 && substr_count($html, 'data-invoice-open=') === 3, 'AP-032: emitir só em preparação, cancelar fora das canceladas, itens em todas');
$assert(str_contains($html, 'id="invoice-prepare"') && str_contains($html, 'name="reason" minlength="5" maxlength="255" required') && str_contains($html, 'value="fraction"') && str_contains($html, 'rel="next"'), 'AP-032: preparar, cancelar com motivo, rateio e paginação');
preg_match_all('~\sid="([^"]+)"~', $html, $ids);
$assert(array_keys(array_filter(array_count_values($ids[1]), static fn (int $n): bool => $n > 1)) === [], 'AP-032: sem ids duplicados');
$html = $invoicePage([$invoiceRow()], false);
$assert(str_contains($html, 'data-invoice-open=') && !str_contains($html, 'data-invoice-issue=') && !str_contains($html, 'data-invoice-cancel=') && !str_contains($html, 'id="invoice-prepare"'), 'AP-032: sem erp.invoices.manage só consulta');
$html = $render('pages/finance/invoices', $layoutData->invoke($panel, $user, 'AP-032', ['invoices' => ['data' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'pages' => 0], 'canManageInvoices' => true,
    'unbilledReadings' => [['competence' => '2026-11', 'kind' => 'agua', 'label' => 'Água', 'units' => 3, 'amount_cents' => 12345]]]));
$assert(str_contains($html, 'Água de 11/2026 ainda não cobrada') && str_contains($html, 'R$ 123,45') && str_contains($html, 'competencia=2026-11&amp;tipo=agua'), 'AP-032: aviso da água não cobrada com link para as Leituras (ADR 0786)');
$html = $invoicePage([], true, 'empty');
$assert(str_contains($html, 'Nenhuma fatura encontrada') && str_contains($html, 'Preparar fatura'), 'AP-032: lista vazia orienta a preparar');

// Cobrança bancária (AP-035, AP-036, AP-038; ADR 0035 e 0038) com dados reais, só sandbox.
$chargeRow = static fn (array $over = []): array => $over + [
    'id' => 11, 'condominium_id' => 7, 'bank_account_id' => 3, 'entry_id' => 90, 'adapter' => 'sandbox', 'status' => 'registered', 'status_label' => 'Registrado',
    'our_number' => '0000000001', 'amount_cents' => 90000, 'due_on' => '2026-11-10', 'external_id' => 'SBX-1', 'digitable_line' => 'SANDBOX <0001>', 'barcode' => 'SANDBOX',
    'last_error' => null, 'paid_cents' => null, 'paid_on' => null, 'registered_at' => '2026-11-01 10:00:00', 'cancelled_at' => null,
    'unit_label' => '101', 'payer_name' => 'Rafael Albuquerque',
];
$bankPage = static function (string $id, string $template, array $data, string $name = '') use ($panel, $user, $layoutData, $render, $save): string {
    $html = $render($template, $layoutData->invoke($panel, $user, $id, $data + ['spec' => ['fileLabel' => 'Arquivo de retorno bancário']]));
    if ($name !== '') $save('page-' . strtolower($id) . '-' . $name, $html);
    return $html;
};
$charges = [$chargeRow(), $chargeRow(['id' => 12, 'status' => 'pending', 'status_label' => 'Aguardando banco', 'digitable_line' => null, 'last_error' => 'Sem resposta do <banco>']),
    $chargeRow(['id' => 13, 'status' => 'paid', 'status_label' => 'Pago', 'paid_cents' => 85000, 'paid_on' => '2026-11-09']), $chargeRow(['id' => 14, 'status' => 'cancelled', 'status_label' => 'Cancelado'])];
$html = $bankPage('AP-035', 'pages/finance/bank-charges', ['bankCharges' => ['data' => $charges, 'total' => 4, 'page' => 1, 'per_page' => 25, 'pages' => 2], 'bankReady' => true, 'canManageCharges' => true], 'list');
$common($html, 'AP-035', 'Boletos');
$assert(str_contains($html, 'data-erp-bank-charges data-api="https://' . $smokeHost . '/api/v1/bank-charges"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, 'Ambiente de testes'), 'AP-035: tela real fala com /api/v1/bank-charges, leva o CSRF e avisa que é sandbox');
$assert(str_contains($html, 'SANDBOX &lt;0001&gt;') && str_contains($html, 'Sem resposta do &lt;banco&gt;') && str_contains($html, 'R$ 900,00') && str_contains($html, 'pago R$ 850,00') && !str_contains($html, 'Interface proposta'), 'AP-035: lista real escapada, pago com valor diferente, sem demonstração');
$assert(substr_count($html, 'data-charge-refresh=') === 2 && substr_count($html, 'data-charge-cancel=') === 2 && substr_count($html, 'data-charge-copy=') === 1 && str_contains($html, 'id="charge-issue"') && str_contains($html, 'rel="next"'), 'AP-035: consultar e cancelar só aguardando ou registrado, copiar a linha, emitir e paginação');
preg_match_all('~\sid="([^"]+)"~', $html, $ids);
$assert(array_keys(array_filter(array_count_values($ids[1]), static fn (int $n): bool => $n > 1)) === [], 'AP-035: sem ids duplicados');
$assert(str_contains($html, 'name="busca"') && str_contains($html, '/cobranca/boletos/p/2') && !str_contains($html, 'pagina=') && str_contains($html, 'boleto nº 12'), 'AP-035: busca, paginação em /p/N e número do boleto na linha');
$html = $bankPage('AP-035', 'pages/finance/bank-charges', ['bankCharges' => ['data' => $charges, 'total' => 4, 'page' => 1, 'per_page' => 25, 'pages' => 1], 'bankReady' => true, 'canManageCharges' => false]);
$assert(str_contains($html, 'data-charge-copy=') && !str_contains($html, 'data-charge-refresh=') && !str_contains($html, 'data-charge-cancel=') && !str_contains($html, 'id="charge-issue"'), 'AP-035: sem erp.bank_charges.manage só consulta');
$html = $bankPage('AP-035', 'pages/finance/bank-charges', ['bankCharges' => ['data' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'pages' => 0], 'bankReady' => true, 'canManageCharges' => true], 'empty');
$assert(str_contains($html, 'Nenhum boleto encontrado') && str_contains($html, 'Emitir boleto'), 'AP-035: lista vazia orienta a emitir');

$html = $bankPage('AP-036', 'pages/finance/bank-return-import', ['bankReady' => true, 'canManageCharges' => true], 'form');
$common($html, 'AP-036', 'Arquivo de Retorno');
$assert(str_contains($html, 'data-erp-bank-return data-api="https://' . $smokeHost . '/api/v1/bank-returns"') && str_contains($html, 'type="file" id="ret-file" name="file" accept=".ret,.txt" required') && str_contains($html, 'data-return-accounts') && str_contains($html, 'SANDBOX-RETORNO;v1'), 'AP-036: importa pela API com conta bancária e arquivo, avisa o formato do sandbox');
$html = $bankPage('AP-036', 'pages/finance/bank-return-import', ['bankReady' => true, 'canManageCharges' => false]);
$assert(!str_contains($html, 'data-bank-return-form') && str_contains($html, 'Importar exige permissão'), 'AP-036: sem erp.bank_charges.manage não oferece importar');

$event = static fn (array $over = []): array => $over + ['id' => 31, 'condominium_id' => 7, 'bank_account_id' => 3, 'return_file_id' => 2, 'charge_id' => 11, 'event_key' => 'E1', 'kind' => 'paid',
    'our_number' => '0000000001', 'amount_cents' => 85000, 'occurred_on' => '2026-11-09', 'outcome' => 'divergence', 'outcome_label' => 'Divergência', 'note' => 'Valor pago (85000) diferente do título <90000>.', 'resolved_at' => null];
$returnFile = ['id' => 2, 'condominium_id' => 7, 'bank_account_id' => 3, 'adapter' => 'sandbox', 'filename' => 'retorno <nov>.txt', 'sha256' => 'x', 'events_count' => 3, 'applied_count' => 1,
    'divergence_count' => 1, 'other_count' => 1, 'total_cents' => 175000, 'created_at' => '2026-11-09 10:30:00', 'bank_account_name' => 'Conta movimento', 'condominium_name' => 'Residencial Exemplo'];
$html = $bankPage('AP-038', 'pages/finance/bank-divergences', ['bankDivergences' => [$event(), $event(['id' => 32, 'charge_id' => null, 'outcome' => 'unknown_charge', 'outcome_label' => 'Título não encontrado', 'our_number' => '0000000099'])],
    'bankReturnFiles' => ['data' => [$returnFile, ['divergence_count' => 0, 'other_count' => 0, 'id' => 3] + $returnFile], 'total' => 30, 'page' => 1, 'per_page' => 25, 'pages' => 2], 'bankReady' => true, 'canManageCharges' => true], 'list');
$assert(str_contains($html, 'retorno &lt;nov&gt;.txt') && str_contains($html, '1 divergência(s)') && str_contains($html, '>Conciliado<') && str_contains($html, '1 repetida(s)') && str_contains($html, '09/11/2026 10:30') && str_contains($html, 'rel="next"'), 'AP-038: arquivos importados com conciliação e paginação');
$common($html, 'AP-038', 'Retornos');
$assert(str_contains($html, 'data-erp-bank-divergences data-api="https://' . $smokeHost . '/api/v1/bank-events"') && substr_count($html, 'data-divergence-resolve=') === 2 && str_contains($html, 'name="note" minlength="5" maxlength="255" required'), 'AP-038: fila de divergências com "revisada" e nota de 5 a 255');
$assert(str_contains($html, 'título &lt;90000&gt;') && str_contains($html, 'Título não encontrado') && str_contains($html, 'R$ 850,00'), 'AP-038: motivo escapado e título desconhecido');
$html = $bankPage('AP-038', 'pages/finance/bank-divergences', ['bankDivergences' => [$event()], 'bankReady' => true, 'canManageCharges' => false]);
$assert(!str_contains($html, 'data-divergence-resolve=') && !str_contains($html, 'id="divergence-resolve"'), 'AP-038: sem erp.bank_charges.manage só consulta');
$html = $bankPage('AP-038', 'pages/finance/bank-divergences', ['bankDivergences' => [], 'bankReturnFiles' => ['data' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'pages' => 0], 'bankReady' => true, 'canManageCharges' => true], 'empty');
$assert(str_contains($html, 'Nenhuma divergência pendente') && str_contains($html, 'Nenhum arquivo de retorno importado'), 'AP-038: fila e arquivos vazios');

// Inadimplência e acordos (AP-033, AP-034; ADR 0039 e 0041) com dados reais.
$agreementRow = static fn (array $over = []): array => $over + ['id' => 4, 'condominium_id' => 7, 'condominium_name' => 'Residencial Exemplo', 'unit_id' => 12, 'unit_label' => 'Apto <101>', 'status' => 'active',
    'chart_account_id' => 5, 'original_cents' => 180000, 'fees_cents' => 3600, 'discount_cents' => 0, 'total_cents' => 183600, 'installments' => 3, 'first_due_on' => '2026-11-20', 'notes' => null,
    'cancelled_at' => null, 'cancel_reason' => null, 'created_at' => '2026-11-09 09:00:00', 'paid_installments' => 0, 'paid_cents' => 0, 'open_cents' => 183600, 'settled' => false];
$delinquency = ['as_of' => '2026-11-09', 'units' => [
    ['condominium_id' => 7, 'condominium_name' => 'Residencial Exemplo', 'unit_id' => 12, 'unit_label' => 'Apto <101>', 'amount_cents' => 180000, 'oldest_due_on' => '2026-07-10', 'max_days_late' => 122,
        'entries' => [['id' => 90, 'description' => 'Taxa <julho>', 'competence' => '2026-07', 'due_on' => '2026-07-10', 'amount_cents' => 90000, 'days_late' => 122, 'bucket' => '90+'], ['id' => 91, 'description' => 'Taxa agosto', 'competence' => '2026-08', 'due_on' => '2026-08-10', 'amount_cents' => 90000, 'days_late' => 91, 'bucket' => '90+']]],
    ['condominium_id' => 7, 'condominium_name' => 'Residencial Exemplo', 'unit_id' => null, 'unit_label' => 'Sem unidade', 'amount_cents' => 5000, 'oldest_due_on' => '2026-11-01', 'max_days_late' => 8, 'entries' => [['id' => 95, 'description' => 'Avulso', 'competence' => '2026-11', 'due_on' => '2026-11-01', 'amount_cents' => 5000, 'days_late' => 8, 'bucket' => '1-30']]],
], 'totals' => ['units' => 2, 'entries' => 3, 'amount_cents' => 185000, 'charges_cents' => 9300, 'total_cents' => 194300, 'missing_index' => ['2026-10'], 'buckets' => ['1-30' => 5000, '31-60' => 0, '61-90' => 0, '90+' => 180000]]];
$delinquency['units'][0] += ['charges_cents' => 9200, 'total_cents' => 189200];
$delinquency['units'][1] += ['charges_cents' => 100, 'total_cents' => 5100];
$agreementPage = static function (string $id, string $template, array $data, string $name = '') use ($panel, $user, $layoutData, $render, $save): string {
    $html = $render($template, $layoutData->invoke($panel, $user, $id, $data));
    if ($name !== '') $save('page-' . strtolower($id) . '-' . $name, $html);
    return $html;
};
$agreementList = ['data' => [$agreementRow(), $agreementRow(['id' => 5, 'status' => 'cancelled', 'cancel_reason' => 'Desistiu <do acordo>']), $agreementRow(['id' => 6, 'paid_installments' => 3, 'settled' => true]),
    $agreementRow(['id' => 7, 'paid_installments' => 1, 'breach' => ['due' => true, 'overdue_installments' => 2, 'max_days_late' => 40, 'reasons' => ['2 parcelas vencidas em aberto']]]),
    $agreementRow(['id' => 8, 'status' => 'breached', 'breach_reason' => 'Parou de <pagar>'])], 'total' => 5, 'page' => 1, 'per_page' => 25, 'pages' => 1];
$html = $agreementPage('AP-033', 'pages/finance/agreements', ['delinquency' => $delinquency, 'agreements' => $agreementList, 'canManageAgreements' => true], 'list');
$common($html, 'AP-033', 'Acordos');
$assert(str_contains($html, 'data-erp-agreements data-api="https://' . $smokeHost . '/api/v1/agreements"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, 'R$ 1.850,00') && str_contains($html, '122 dias') && !str_contains($html, 'Interface proposta'), 'AP-033: inadimplência real com faixas, API e CSRF');
$assert(substr_count($html, 'data-agreement-unit=') === 1 && str_contains($html, 'Sem unidade') && str_contains($html, 'Taxa &lt;julho&gt;') && !str_contains($html, 'Taxa <julho>'), 'AP-033: fazer acordo só em unidade identificada, dados escapados');
$assert(substr_count($html, 'data-agreement-breach=') === 1 && str_contains($html, '2 parcelas vencidas em aberto') && str_contains($html, 'Quebrado') && str_contains($html, 'Parou de &lt;pagar&gt;') && str_contains($html, 'id="agreement-breach"')
    && str_contains($html, 'R$ 1.892,00') && str_contains($html, '+ R$ 92,00 de encargos') && str_contains($html, 'Faltam meses do IPCA') && str_contains($html, '10/2026'), 'AP-033: encargos calculados, aviso de IPCA e quebra só quando a regra indica');
$assert(substr_count($html, 'data-agreement-cancel=') === 1 && substr_count($html, 'data-agreement-open=') === 5 && str_contains($html, 'Desistiu &lt;do acordo&gt;') && str_contains($html, 'Quitado') && str_contains($html, 'id="agreement-create"') && str_contains($html, 'name="reason" minlength="5" maxlength="255" required'), 'AP-033: cancelar só ativo sem parcela paga, ver todos, quitado e cancelado');
preg_match_all('~\sid="([^"]+)"~', $html, $ids);
$assert(array_keys(array_filter(array_count_values($ids[1]), static fn (int $n): bool => $n > 1)) === [], 'AP-033: sem ids duplicados');
$html = $agreementPage('AP-033', 'pages/finance/agreements', ['delinquency' => $delinquency, 'agreements' => $agreementList, 'canManageAgreements' => false]);
$assert(!str_contains($html, 'data-agreement-breach=') && !str_contains($html, 'data-agreement-unit=') && !str_contains($html, 'data-agreement-cancel=') && !str_contains($html, 'id="agreement-create"') && str_contains($html, 'data-agreement-open='), 'AP-033: sem erp.agreements.manage só consulta');
$html = $agreementPage('AP-033', 'pages/finance/agreements', ['delinquency' => ['as_of' => '2026-11-09', 'units' => [], 'totals' => ['units' => 0, 'entries' => 0, 'amount_cents' => 0, 'buckets' => []]], 'agreements' => ['data' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'pages' => 0], 'canManageAgreements' => true], 'empty');
$assert(str_contains($html, 'Nenhuma conta vencida') && str_contains($html, 'Nenhum acordo'), 'AP-033: sem inadimplência nem acordos');
$parcels = Source\Controllers\Erp\Connect\Panel::flattenParcels([$agreementRow() + ['parcels' => [
    ['number' => 1, 'entry_id' => 100, 'description' => 'p1', 'competence' => '2026-10', 'due_on' => '2026-10-20', 'amount_cents' => 61200, 'paid_on' => '2026-10-19', 'status' => 'active'],
    ['number' => 2, 'entry_id' => 101, 'description' => 'p2', 'competence' => '2026-11', 'due_on' => '2026-11-05', 'amount_cents' => 61200, 'paid_on' => null, 'status' => 'active'],
    ['number' => 3, 'entry_id' => 102, 'description' => 'p3', 'competence' => '2026-12', 'due_on' => '2026-12-05', 'amount_cents' => 61200, 'paid_on' => null, 'status' => 'active'],
]]], '2026-11-09');
$assert(array_column($parcels, 'state') === ['late', 'open', 'paid'], 'AP-034: parcelas vencidas, a vencer e pagas, nesta ordem');
$html = $agreementPage('AP-034', 'pages/finance/agreement-parcels', ['agreements' => ['data' => [$agreementRow()], 'total' => 1, 'page' => 1, 'per_page' => 25, 'pages' => 1], 'agreementParcels' => $parcels, 'canManageAgreements' => true], 'list');
$common($html, 'AP-034', 'Parcelas de Acordo');
$assert(str_contains($html, 'Vencida') && str_contains($html, 'A vencer') && str_contains($html, 'paga 19/10/2026') && str_contains($html, '2/3') && str_contains($html, 'Apto &lt;101&gt;') && !str_contains($html, 'Interface proposta'), 'AP-034: parcelas reais com situação');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-033', ['delinquency' => null]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-034', ['agreementParcels' => []]) === 'pages/finance/agreement-parcels', 'acordos: sem dados segue a demonstração');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-035', ['bankCharges' => null]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-036', ['bankReady' => false]) === null
    && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-038', ['bankDivergences' => []]) === 'pages/finance/bank-divergences', 'cobrança: sem dados segue a demonstração; com dados, tela própria');

// Relatórios financeiros (AP-079 balancete, AP-051 demonstrativo; ADR 0037) com dados reais.
$reportPage = static function (string $id, string $template, array $data, string $name = '') use ($panel, $user, $layoutData, $render, $save): string {
    $html = $render($template, $layoutData->invoke($panel, $user, $id, $data + ['reportError' => null]));
    if ($name !== '') $save('page-' . strtolower($id) . '-' . $name, $html);
    return $html;
};
$tbRows = Source\Services\Erp\FinancialReports::rollup([
    ['code' => '1.1.1', 'name' => 'Taxa <condominial>', 'nature' => 'receita', 'planned_cents' => 4320000, 'realized_cents' => 4000000, 'open_cents' => 320000],
    ['code' => '2.1.1', 'name' => 'Energia', 'nature' => 'despesa', 'planned_cents' => 500000, 'realized_cents' => 500000, 'open_cents' => 0],
], ['1' => 'Receitas', '1.1' => 'Ordinárias', '2' => 'Despesas', '2.1' => 'Consumo']);
$tbTotals = Source\Services\Erp\FinancialReports::totals([['nature' => 'receita', 'planned_cents' => 4320000, 'realized_cents' => 4000000, 'open_cents' => 320000], ['nature' => 'despesa', 'planned_cents' => 500000, 'realized_cents' => 500000, 'open_cents' => 0]]);
$html = $reportPage('AP-079', 'pages/reports/trial-balance', ['trialBalance' => ['from' => '2026-10', 'to' => '2026-11', 'rows' => $tbRows, 'totals' => $tbTotals], 'reportPeriod' => ['from' => '2026-10', 'to' => '2026-11']], 'real');
$common($html, 'AP-079', 'Balancete');
$assert(str_contains($html, 'Taxa &lt;condominial&gt;') && str_contains($html, 'Ordinárias') && str_contains($html, 'R$ 43.200,00') && str_contains($html, 'R$ 35.000,00') && str_contains($html, 'name="de" value="2026-10"') && !str_contains($html, 'Interface proposta'), 'AP-079: balancete real escapado, sintéticas, resultado e período, sem demonstração');
$html = $reportPage('AP-079', 'pages/reports/trial-balance', ['trialBalance' => null, 'reportError' => 'Intervalo máximo de 24 competências.', 'reportPeriod' => ['from' => '2020-01', 'to' => '2026-11']]);
$assert(str_contains($html, 'Intervalo máximo de 24 competências.') && str_contains($html, 'erp-alert--danger'), 'AP-079: período inválido mostra o erro');
$stTotals = Source\Services\Erp\FinancialReports::reconcile(4000000, 500000, 3400000);
$html = $reportPage('AP-051', 'pages/reports/statement', ['statement' => ['from' => '2026-11-01', 'to' => '2026-11-30',
    'accounts' => [['code' => '1.1.1', 'name' => 'Taxa <condominial>', 'nature' => 'receita', 'total_cents' => 4000000], ['code' => '2.1.1', 'name' => 'Energia', 'nature' => 'despesa', 'total_cents' => 500000]],
    'banks' => [['id' => 3, 'condominium_id' => 7, 'condominium_name' => 'Residencial <Exemplo>', 'name' => 'Conta movimento'] + Source\Services\Erp\FinancialReports::bankMovement(1000000, 3900000, 500000)],
    'totals' => $stTotals], 'reportPeriod' => ['from' => '2026-11-01', 'to' => '2026-11-30']], 'real');
$common($html, 'AP-051', 'Demonstrativo');
$assert(str_contains($html, 'Diferença de R$ 1.000,00') && str_contains($html, 'R$ 44.000,00') && str_contains($html, 'Residencial &lt;Exemplo&gt;') && str_contains($html, 'name="de" value="2026-11-01"') && !str_contains($html, 'Interface proposta'), 'AP-051: demonstrativo real com diferença exposta, saldo final e período');
$html = $reportPage('AP-051', 'pages/reports/statement', ['statement' => ['accounts' => [], 'banks' => [], 'totals' => Source\Services\Erp\FinancialReports::reconcile(0, 0, 0)], 'reportPeriod' => ['from' => '2026-11-01', 'to' => '2026-11-09']], 'empty');
$assert(str_contains($html, 'Conciliado') && str_contains($html, 'Nada recebido nem pago'), 'AP-051: período vazio conciliado');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-079', ['trialBalance' => null, 'reportError' => null]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-051', ['statement' => null, 'reportError' => 'x']) === 'pages/reports/statement', 'relatórios: sem permissão segue a demonstração; erro de período usa a tela real');

// Regra de cobrança e índices (AP-165, ADR 0040 e 0043) com dados reais.
$billingRule = Source\Services\Erp\LateCharges::DEFAULT_RULE + ['condominium_id' => null, 'source' => 'default'];
$html = $agreementPage('AP-165', 'pages/finance/billing-rules', ['billingRule' => $billingRule, 'priceIndexes' => [['competence' => '2026-10', 'rate_percent' => 0.44], ['competence' => '2026-09', 'rate_percent' => -0.1]], 'canManageBilling' => true], 'manage');
$common($html, 'AP-165', 'Índices');
$assert(str_contains($html, 'name="merge_owner_units"') && str_contains($html, 'Cada unidade tem o seu boleto.'), 'AP-165: chave do boleto único por responsável, desligada por padrão');
$assert(str_contains($html, 'data-erp-billing data-rules-api="https://' . $smokeHost . '/api/v1/billing-rules"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, 'value="2.00"') && str_contains($html, 'value="1.00"') && str_contains($html, 'Padrão da Connect') && str_contains($html, '0,44%') && str_contains($html, '-0,10%') && str_contains($html, 'data-index-import') && str_contains($html, 'Salvar regra'), 'AP-165: regra padrão, índices e formulários para quem gerencia');
$html = $agreementPage('AP-165', 'pages/finance/billing-rules', ['billingRule' => $billingRule, 'priceIndexes' => [], 'canManageBilling' => false]);
$assert(!str_contains($html, 'Salvar regra') && !str_contains($html, 'data-index-form') && str_contains($html, 'disabled') && str_contains($html, 'Nenhum mês do IPCA lançado'), 'AP-165: sem erp.billing_rules.manage só consulta');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-165', ['billingRule' => null]) === null, 'AP-165: sem permissão segue a demonstração');

// Documentos da unidade (AP-123/124/125/130, ADR 0044 e 0046) com dados reais.
$docRow = static fn (array $over = []): array => $over + ['id' => 31, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 9, 'unit_label' => 'Apto <101>',
    'kind' => 'debt_certificate', 'kind_label' => 'Certidão de Débitos', 'as_of' => '2026-11-09', 'reference' => null, 'result' => 'debts', 'total_cents' => 52345,
    'verification_code' => 'ABCDEFGHJKMNPQRS', 'verification_display' => 'ABCD-EFGH-JKMN-PQRS', 'status' => 'issued', 'issued_at' => '2026-11-09 10:00:00', 'cancelled_at' => null, 'cancel_reason' => null];
$docUnits = [['id' => 9, 'condominium_id' => 1, 'label' => 'Apto <101>', 'condominium_name' => 'Residencial Aurora'], ['id' => 10, 'condominium_id' => 2, 'label' => 'Casa 2', 'condominium_name' => 'Vila Sol']];
$docList = ['data' => [$docRow(), $docRow(['id' => 32, 'result' => 'clear', 'total_cents' => 0, 'status' => 'cancelled', 'cancelled_at' => '2026-11-09 11:00:00', 'cancel_reason' => 'Data errada'])], 'total' => 2, 'page' => 1, 'per_page' => 25, 'pages' => 1];
$docData = static fn (string $kind, array $over = []): array => $over + ['documentKind' => $kind, 'unitDocuments' => $docList, 'unitDocument' => null, 'documentUnits' => $docUnits, 'documentError' => null, 'canManageDocuments' => true];
// Revisão de 15/11 (ADR 0310): a unidade só é escolhida com um condomínio na barra superior.
Source\Support\Erp\CondominiumContext::use([['id' => 1, 'name' => 'Residencial Aurora']], 1);
foreach (Source\Controllers\Erp\Connect\Panel::UNIT_DOCUMENT_PAGES as $docPage => $docKind) {
    $html = $agreementPage($docPage, 'pages/documents/unit-document', $docData($docKind), 'list');
    $common($html, $docPage, 'Emitir');
    $assert(str_contains($html, 'data-erp-unit-documents data-api="https://' . $smokeHost . '/api/v1/unit-documents" data-kind="' . $docKind . '"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html)
        && str_contains($html, '<optgroup label="Vila Sol">') && str_contains($html, 'Apto &lt;101&gt;') && str_contains($html, 'ABCD-EFGH-JKMN-PQRS') && str_contains($html, 'data-unit-document-verify')
        && substr_count($html, 'data-unit-document-cancel="') === 1 && str_contains($html, '?documento=31'), "{$docPage}: emitir, conferir, lista com código e cancelar só o emitido");
    $assert(str_contains($html, 'name="until_competence"') === ($docKind === 'quittance') && str_contains($html, 'name="purpose"') === ($docKind === 'consent_letter'), "{$docPage}: campos próprios do tipo");
}
$html = $agreementPage('AP-123', 'pages/documents/unit-document', $docData('debt_certificate', ['canManageDocuments' => false]));
$assert(!str_contains($html, 'data-unit-document-form') && !str_contains($html, 'data-unit-document-cancel') && str_contains($html, 'data-unit-document-verify'), 'AP-123: sem erp.unit_documents.manage só consulta e confere');
$docContent = ['overdue' => [['entry_id' => 1, 'description' => 'Taxa <out>', 'competence' => '2026-09', 'due_on' => '2026-09-10', 'amount_cents' => 50000, 'days_late' => 60, 'correction_cents' => 220, 'fine_cents' => 1004, 'interest_cents' => 1121, 'charges_cents' => 2345, 'total_cents' => 52345, 'missing_index' => ['2026-10']]],
    'upcoming' => [['entry_id' => 2, 'description' => 'Taxa nov', 'competence' => '2026-11', 'due_on' => '2026-11-20', 'amount_cents' => 50000]], 'overdue_cents' => 50000, 'charges_cents' => 2345, 'upcoming_cents' => 50000, 'missing_index' => ['2026-10']];
$html = $agreementPage('AP-123', 'pages/documents/unit-document', $docData('debt_certificate', ['unitDocument' => $docRow(['content' => $docContent])]), 'doc');
$assert(str_contains($html, 'Certidão de Débitos nº 31') && str_contains($html, 'Taxa &lt;out&gt;') && str_contains($html, 'R$ 523,45') && str_contains($html, 'R$ 10,04') && str_contains($html, 'Sem IPCA lançado de 10/2026')
    && str_contains($html, 'Contas a vencer em aberto') && str_contains($html, 'data-erp-print') && str_contains($html, 'erp-unit-doc__code">ABCD-EFGH-JKMN-PQRS') && str_contains($html, 'Cancelar documento') && !str_contains($html, 'data-unit-document-form'), 'AP-123: certidão com débitos, encargos, código e imprimir');
// ADR 0160: o link usa só CONF_URL_SSL. Aqui ela não é URL (true), então o rodapé mostra o código sem link,
// e nunca um link montado com o Host da requisição ($smokeHost).
$assert(str_contains($html, 'erp-unit-doc__code">ABCD-EFGH-JKMN-PQRS') && !str_contains($html, $smokeHost . '/verificar') && !str_contains($html, '/verificar?'),
    'AP-123: rodapé com o código; link só com a URL configurada, nunca com o Host (ADR 0099 e 0160)');
$assert(str_contains($html, 'data-unit-document-signatures') && str_contains($html, 'Síndico(a)') && str_contains($html, 'Responsável pela emissão'), 'AP-123: linhas de assinatura do síndico e da administradora (ADR 0115)');
$html = $agreementPage('AP-123', 'pages/documents/unit-document', $docData('debt_certificate', ['unitDocument' => $docRow(['result' => 'clear', 'total_cents' => 0, 'status' => 'cancelled', 'cancelled_at' => '2026-11-09 11:00:00', 'cancel_reason' => 'Data <errada>', 'content' => ['overdue' => [], 'upcoming' => []]])]));
$assert(str_contains($html, 'Nada consta.') && str_contains($html, 'erp-unit-doc is-cancelled') && str_contains($html, 'Data &lt;errada&gt;') && !str_contains($html, 'data-unit-document-cancel="'), 'AP-123: nada consta cancelado, sem cancelar de novo');
// ADR 0828: Assinar digitalmente só para quem pode (Admin global), só na certidão nada consta válida.
$assert(!str_contains($html, 'Assinar digitalmente'), 'AP-123: cancelada não assina');
$html = $agreementPage('AP-123', 'pages/documents/unit-document', $docData('debt_certificate', ['canSignDocuments' => true, 'unitDocument' => $docRow(['result' => 'clear', 'total_cents' => 0, 'content' => ['overdue' => [], 'upcoming' => []]])]));
$assert(str_contains($html, 'Assinar digitalmente') && str_contains($html, 'documentos-assinados?tipo=debt_certificate&amp;documento=31#gerar'), 'AP-123: nada consta com Assinar digitalmente');
$html = $agreementPage('AP-123', 'pages/documents/unit-document', $docData('debt_certificate', ['canSignDocuments' => false, 'unitDocument' => $docRow(['result' => 'clear', 'total_cents' => 0, 'content' => ['overdue' => [], 'upcoming' => []]])]));
$assert(!str_contains($html, 'Assinar digitalmente'), 'AP-123: sem ser Admin global, sem o botão');
$html = $agreementPage('AP-123', 'pages/documents/unit-document', $docData('debt_certificate', ['canSignDocuments' => true, 'unitDocument' => $docRow(['content' => $docContent])]));
$assert(!str_contains($html, 'Assinar digitalmente'), 'AP-123: certidão com débito não assina');
$html = $agreementPage('AP-125', 'pages/documents/unit-document', $docData('quittance', ['unitDocument' => $docRow(['kind' => 'quittance', 'kind_label' => 'Comprovante de Quitação', 'reference' => '2026-10', 'result' => 'clear', 'total_cents' => 600000, 'content' => ['until_competence' => '2026-10', 'paid_entries' => 12, 'paid_cents' => 600000]])]), 'doc');
$assert(str_contains($html, 'competência até <strong>10/2026</strong>') && str_contains($html, '12 conta(s), no total de R$ 6.000,00'), 'AP-125: quitação até a competência');
$html = $agreementPage('AP-130', 'pages/documents/unit-document', $docData('consent_letter', ['unitDocument' => $docRow(['kind' => 'consent_letter', 'kind_label' => 'Carta de Anuência', 'reference' => 'venda <da unidade>', 'result' => 'clear', 'total_cents' => 0, 'content' => ['overdue' => [], 'upcoming' => $docContent['upcoming']]])]), 'doc');
$assert(str_contains($html, 'para fins de <strong>venda &lt;da unidade&gt;</strong>') && !str_contains($html, 'Contas a vencer em aberto'), 'AP-130: carta com a finalidade escapada, sem contas a vencer');
$html = $agreementPage('AP-124', 'pages/documents/unit-document', $docData('delinquency_declaration', ['documentError' => 'Documento não encontrado no seu escopo.']));
$assert(str_contains($html, 'Documento não encontrado no seu escopo.') && str_contains($html, 'data-unit-document-form'), 'AP-124: documento fora do escopo avisa e mantém a lista');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-130', ['unitDocuments' => null]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-124', ['unitDocuments' => ['data' => []]]) === 'pages/documents/unit-document', 'documentos: sem permissão segue a demonstração');

// Recibo (AP-040, ADR 0057 e 0073): mesma tela dos documentos, com as contas pagas para marcar.
$receiptPaid = [['id' => 71, 'description' => 'Taxa <out>', 'competence' => '2026-10', 'due_on' => '2026-10-10', 'paid_on' => '2026-10-09', 'amount_cents' => 50000],
    ['id' => 72, 'description' => 'Taxa nov', 'competence' => '2026-11', 'due_on' => '2026-11-10', 'paid_on' => '2026-11-08', 'amount_cents' => 52000]];
$html = $agreementPage('AP-040', 'pages/documents/unit-document', $docData('receipt', ['receiptUnit' => 9, 'receiptEntries' => $receiptPaid, 'unitDocuments' => ['data' => [$docRow(['kind' => 'receipt', 'kind_label' => 'Recibo', 'result' => 'clear', 'total_cents' => 102000])], 'total' => 1, 'page' => 1, 'pages' => 1]]), 'issue');
$common($html, 'AP-040', 'Recibos');
$assert(str_contains($html, 'data-kind="receipt"') && str_contains($html, 'data-receipt-form') && substr_count($html, 'name="entry_ids"') === 2 && str_contains($html, 'Taxa &lt;out&gt;') && str_contains($html, 'data-cents="52000"')
    && str_contains($html, '<input type="hidden" name="unit_id" value="9">') && str_contains($html, 'name="unidade" data-erp-autosubmit') && str_contains($html, '>Pago</span>') && !str_contains($html, 'name="until_competence"'), 'AP-040: unidade, contas pagas para marcar e lista com Pago');
$html = $agreementPage('AP-040', 'pages/documents/unit-document', $docData('receipt', ['receiptUnit' => null, 'receiptEntries' => []]));
$assert(!str_contains($html, 'data-receipt-form') && str_contains($html, 'Escolha a unidade para ver as contas pagas'), 'AP-040: sem unidade escolhida, só o seletor');
$html = $agreementPage('AP-040', 'pages/documents/unit-document', $docData('receipt', ['receiptUnit' => 9, 'receiptEntries' => []]));
$assert(str_contains($html, 'Nenhuma conta paga sem recibo') && str_contains($html, 'Apto &lt;101&gt;'), 'AP-040: unidade sem conta paga livre');
Source\Support\Erp\CondominiumContext::reset();
$html = $agreementPage('AP-040', 'pages/documents/unit-document', $docData('receipt', ['documentUnits' => [], 'receiptUnit' => null, 'receiptEntries' => []]));
$assert(str_contains($html, 'data-needs-condominium') && !str_contains($html, 'name="unidade"'), 'AP-040: sem condomínio na barra superior, sem filtro de unidade (ADR 0310)');
$html = $agreementPage('AP-123', 'pages/documents/unit-document', $docData('debt_certificate', ['documentUnits' => []]));
$assert(str_contains($html, 'data-needs-condominium') && !str_contains($html, 'name="unit_id"'), 'AP-123: sem condomínio na barra superior, sem campo de unidade (ADR 0310)');
$html = $agreementPage('AP-040', 'pages/documents/unit-document', $docData('receipt', ['unitDocument' => $docRow(['kind' => 'receipt', 'kind_label' => 'Recibo', 'result' => 'clear', 'total_cents' => 102000,
    'content' => ['entries' => [['entry_id' => 71, 'description' => 'Taxa <out>', 'competence' => '2026-10', 'due_on' => '2026-10-10', 'paid_on' => '2026-10-09', 'amount_cents' => 50000, 'bank_account' => 'Conta <Itaú>'],
        ['entry_id' => 72, 'description' => 'Taxa nov', 'competence' => '2026-11', 'due_on' => '2026-11-10', 'paid_on' => '2026-11-08', 'amount_cents' => 52000, 'bank_account' => null]], 'paid_cents' => 102000]])]), 'doc');
$assert(str_contains($html, 'Recibo nº 31') && str_contains($html, 'a quantia de <strong>R$ 1.020,00</strong>') && str_contains($html, 'às 2 contas abaixo') && str_contains($html, 'Conta &lt;Itaú&gt;') && str_contains($html, 'ABCD-EFGH-JKMN-PQRS'), 'AP-040: recibo com as contas e o código');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-040', ['unitDocuments' => ['data' => []]]) === 'pages/documents/unit-document' && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-040', ['unitDocuments' => null]) === null, 'AP-040: sem permissão segue a demonstração');

// Lançamentos avulsos (AP-026 a AP-029, ADR 0057 e 0073).
$Shortcut = Source\Controllers\Erp\Connect\EntryShortcutScreens::class;
$receivable = static fn (array $over = []): array => $over + ['id' => 81, 'condominium_id' => 1, 'description' => 'Taxa <nov>', 'competence' => '2026-11', 'due_on' => '2026-11-10', 'amount_cents' => 50000, 'unit_id' => 9, 'document_number' => 'FAT-3', 'status' => 'active'];
$shortcutBase = ['shortcutReady' => true, 'shortcutError' => null, 'shortcutCanManage' => true, 'shortcutContext' => 1];
$html = $agreementPage('AP-026', 'pages/finance/discount', $shortcutBase + ['discountQuery' => '', 'discountUnits' => [9 => 'Apto <101>'],
    'discountEntries' => ['data' => [$receivable(), $receivable(['id' => 82, 'unit_id' => null, 'due_on' => '2020-01-10', 'document_number' => null])], 'total' => 2, 'page' => 1, 'pages' => 1]], 'list');
$common($html, 'AP-026', 'Lançar Desconto');
$assert(str_contains($html, 'data-erp-shortcuts data-kind="discount"') && substr_count($html, 'data-discount-open="') === 2 && str_contains($html, 'data-amount="50000"') && str_contains($html, 'Taxa &lt;nov&gt; · Apto &lt;101&gt;')
    && str_contains($html, '/api/v1/entries/__ID__/discount') && str_contains($html, '>Vencida</span>') && str_contains($html, 'data-form-error') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html), 'AP-026: contas em aberto com Desconto e diálogo');
$html = $agreementPage('AP-026', 'pages/finance/discount', ['shortcutCanManage' => false, 'discountQuery' => 'x<y', 'discountUnits' => [], 'discountEntries' => ['data' => [], 'total' => 0, 'page' => 1, 'pages' => 1]] + $shortcutBase);
$assert(!str_contains($html, 'discount-dialog') && str_contains($html, 'Nenhuma conta encontrada') && str_contains($html, 'value="x&lt;y"'), 'AP-026: sem manage e busca vazia');

$chargeRow = static fn (array $over = []): array => $over + ['id' => 5, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'kind' => 'extra', 'kind_label' => 'Cobrança extra', 'description' => 'Fundo <obras>',
    'chart_account_id' => 3, 'method' => 'fraction', 'total_cents' => 300000, 'units_count' => 3, 'competence' => '2026-11', 'due_on' => '2026-11-30', 'related_entry_id' => null, 'reason' => null,
    'status' => 'active', 'created_at' => '2026-11-09 10:00:00', 'cancelled_at' => null, 'cancel_reason' => null];
$chargeData = static fn (string $kind, array $over = []): array => $over + $shortcutBase + ['chargeKind' => $kind, 'chargeStatus' => null, 'chargeDetail' => null,
    'charges' => ['data' => [$chargeRow(['kind' => $kind]), $chargeRow(['id' => 6, 'kind' => $kind, 'status' => 'cancelled', 'cancel_reason' => 'Duplicada'])], 'total' => 2],
    'chargeUnits' => [['id' => 9, 'condominium_id' => 1, 'label' => 'Apto <101>', 'condominium_name' => 'Residencial Aurora'], ['id' => 10, 'condominium_id' => 1, 'label' => 'Apto 102', 'condominium_name' => 'Residencial Aurora']],
    'chargeAccounts' => [['id' => 3, 'condominium_id' => null, 'label' => '3.1.2 — Receitas <extras>']]];
$html = $agreementPage('AP-028', 'pages/finance/extra-charges', $chargeData('extra'), 'list');
$common($html, 'AP-028', 'Cobranças Extras');
$assert(str_contains($html, 'data-charge-form') && str_contains($html, 'data-charge-kind="extra"') && str_contains($html, 'data-condominium="1"') && substr_count($html, 'name="unit_ids"') === 2 && str_contains($html, 'data-charge-method')
    && str_contains($html, 'Receitas &lt;extras&gt;') && str_contains($html, 'Fundo &lt;obras&gt;') && substr_count($html, 'data-cancel-open') === 1 && str_contains($html, '/api/v1/extra-charges/5/cancel') && str_contains($html, 'id="shortcut-cancel"')
    && str_contains($html, '?cobranca=5') && !str_contains($html, 'name="reason" minlength="5" maxlength="255" required placeholder="Ex.: art.'), 'AP-028: lançar para várias unidades, lista e cancelar só a ativa');
$html = $agreementPage('AP-027', 'pages/finance/extra-charges', $chargeData('fine', ['charges' => ['data' => [$chargeRow(['kind' => 'fine', 'kind_label' => 'Multa avulsa', 'method' => 'fixed', 'reason' => 'Barulho <22h>', 'units_count' => 1])], 'total' => 1]]), 'list');
$common($html, 'AP-027', 'Lançar Multa');
$assert(str_contains($html, 'data-charge-kind="fine"') && str_contains($html, 'name="unit_id" required') && !str_contains($html, 'name="unit_ids"') && !str_contains($html, 'data-charge-method') && str_contains($html, 'id="charge-reason"') && str_contains($html, 'Barulho &lt;22h&gt;'), 'AP-027: multa de uma unidade com motivo');
// Nova Receita (AP-025, ADR 0313): modelo 8 no layout do Connect ERP, gravação pela API.
$revenueData = static fn (array $over = []): array => $over + ['shortcutReady' => true, 'shortcutCanManage' => true, 'shortcutContext' => 7, 'shortcutError' => null,
    'revenueAccounts' => [['id' => 3, 'condominium_id' => null, 'label' => '1.08 Receitas <diversas>']], 'revenueCostCenters' => [['id' => 4, 'condominium_id' => 7, 'label' => 'CC Portaria']],
    'revenueRelatedAccounts' => [['id' => 5, 'condominium_id' => null, 'label' => '2.05 Obras <fachada>']],
    'revenueInvoiceTypes' => [['id' => 6, 'label' => 'Taxa <condominial>']],
    'revenueUnits' => [['id' => 11, 'label' => 'Apto <101>', 'exempt' => false], ['id' => 12, 'label' => 'Apto 102', 'exempt' => true]], 'revenueCanApportion' => true];
$html = $agreementPage('AP-025', 'pages/finance/new-revenue', $revenueData(), 'form');
$assert(str_contains($html, 'data-revenue-form') && str_contains($html, '/api/v1/revenues') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, 'Apto &lt;101&gt;') && str_contains($html, '1.08 Receitas &lt;diversas&gt;')
    && str_contains($html, 'value="chosen"') && str_contains($html, 'value="custom"') && str_contains($html, 'name="reserve_percent"') && str_contains($html, 'name="repeat"') && str_contains($html, 'value="tenant"')
    && str_contains($html, '1 unidade(s) isenta(s) de rateio') && str_contains($html, 'data-exempt="1"')
    && str_contains($html, 'name="related_account_id"') && str_contains($html, '2.05 Obras &lt;fachada&gt;') && str_contains($html, 'name="repeat_start"') && str_contains($html, 'name="repeat_total"') && str_contains($html, 'name="invoice_type_id"') && str_contains($html, 'Taxa &lt;condominial&gt;') && str_contains($html, 'Nenhum: boleto próprio'), 'AP-025: Nova Receita com rateio, valor de cada unidade, fundo, cobrar de, conta relacionada e repetição com índices');
$html = $agreementPage('AP-025', 'pages/finance/new-revenue', $revenueData(['revenueCanApportion' => false]));
$assert(str_contains($html, 'data-revenue-form') && !str_contains($html, 'value="chosen"') && str_contains($html, 'Ratear exige permissão'), 'AP-025: sem permissão de cobrança, só receita sem rateio');
$html = $agreementPage('AP-025', 'pages/finance/new-revenue', $revenueData(['shortcutContext' => null]));
$assert(!str_contains($html, 'data-revenue-form') && str_contains($html, 'Escolha um condomínio na barra superior'), 'AP-025: em Todos pede o condomínio');
$html = $agreementPage('AP-025', 'pages/finance/new-revenue', $revenueData(['shortcutCanManage' => false]));
$assert(!str_contains($html, 'data-revenue-form') && str_contains($html, 'somente para consulta'), 'AP-025: sem permissão só consulta');
$html = $agreementPage('AP-027', 'pages/finance/extra-charges', $chargeData('fine', ['shortcutContext' => null, 'chargeUnits' => [], 'chargeAccounts' => []]));
$assert(!str_contains($html, 'data-charge-form') && str_contains($html, 'Escolha um condomínio na barra superior para lançar'), 'AP-027: em todos os condomínios pede a escolha');
$html = $agreementPage('AP-028', 'pages/finance/extra-charges', $chargeData('extra', ['chargeAccounts' => []]));
$assert(!str_contains($html, 'data-charge-form') && str_contains($html, 'Falta uma conta de receita'), 'AP-028: sem conta de receita não lança');
$html = $agreementPage('AP-028', 'pages/finance/extra-charges', $chargeData('extra', ['chargeDetail' => $chargeRow() + ['entries' => [
    ['entry_id' => 91, 'unit_id' => 9, 'unit_label' => 'Apto <101>', 'amount_cents' => 100000, 'status' => 'active', 'paid_on' => '2026-11-20'],
    ['entry_id' => 92, 'unit_id' => 10, 'unit_label' => 'Apto 102', 'amount_cents' => 200000, 'status' => 'active', 'paid_on' => null]]]]), 'detail');
$assert(str_contains($html, 'Cobrança extra nº 5') && str_contains($html, '>Paga</span>') && str_contains($html, '>Em aberto</span>') && str_contains($html, '/financeiro/lancamentos/91') && str_contains($html, 'Total rateado pela fração ideal') && !str_contains($html, 'data-charge-form'), 'AP-028: detalhe com as contas por unidade');
$html = $agreementPage('AP-028', 'pages/finance/extra-charges', $chargeData('extra', ['shortcutCanManage' => false, 'charges' => ['data' => [], 'total' => 0], 'chargeStatus' => 'cancelled']));
$assert(!str_contains($html, 'data-charge-form') && !str_contains($html, 'shortcut-cancel') && str_contains($html, 'Nenhuma cobrança extra nesta situação') && str_contains($html, 'aria-current="page">Canceladas'), 'AP-028: sem manage, filtro vazio');

$transferRow = static fn (array $over = []): array => $over + ['id' => 4, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'from_bank_account_id' => 1, 'from_name' => 'Corrente <Itaú>', 'to_bank_account_id' => 2, 'to_name' => 'Poupança',
    'amount_cents' => 1000000, 'transferred_on' => '2026-11-05', 'description' => 'Aplicação <reserva>', 'status' => 'active', 'created_at' => '2026-11-05 10:00:00', 'cancelled_at' => null, 'cancel_reason' => null];
$transferData = static fn (array $over = []): array => $over + $shortcutBase + ['transferStatus' => null, 'transfers' => ['data' => [$transferRow(), $transferRow(['id' => 3, 'status' => 'cancelled', 'cancel_reason' => 'Valor <errado>'])], 'total' => 2],
    'transferAccounts' => [['id' => 1, 'condominium_id' => 1, 'label' => 'Corrente <Itaú>'], ['id' => 2, 'condominium_id' => 1, 'label' => 'Poupança']]];
$html = $agreementPage('AP-029', 'pages/finance/bank-transfers', $transferData(), 'list');
$common($html, 'AP-029', 'Outros Lançamentos');
$assert(str_contains($html, 'data-transfer-form') && str_contains($html, 'name="from_bank_account_id"') && str_contains($html, 'Corrente &lt;Itaú&gt;') && str_contains($html, 'R$ 10.000,00') && substr_count($html, 'data-cancel-open') === 1
    && str_contains($html, '/api/v1/bank-transfers/4/cancel') && str_contains($html, 'Cancelada: Valor &lt;errado&gt;') && str_contains($html, 'max="' . date('Y-m-d') . '"'), 'AP-029: registrar, lista e cancelar só a ativa');
$html = $agreementPage('AP-029', 'pages/finance/bank-transfers', $transferData(['transferAccounts' => [['id' => 1, 'condominium_id' => 1, 'label' => 'Corrente']]]));
$assert(!str_contains($html, 'data-transfer-form') && str_contains($html, 'duas contas bancárias ativas'), 'AP-029: com uma conta só não registra');
$assert($Shortcut::forContext([['id' => 1, 'condominium_id' => null, 'label' => 'a'], ['id' => 2, 'condominium_id' => 1, 'label' => 'b'], ['id' => 3, 'condominium_id' => 2, 'label' => 'c']], 1) === [['id' => 1, 'condominium_id' => null, 'label' => 'a'], ['id' => 2, 'condominium_id' => 1, 'label' => 'b']]
    && $Shortcut::forContext([['id' => 1, 'condominium_id' => null, 'label' => 'a']], null) === [], 'atalhos: opções do padrão e do condomínio em contexto');
// Gráficos (AP-102 a AP-109; ADR 0083 e 0078).
$CH = Source\Controllers\Erp\Connect\ChartScreens::class;
$chData = static function (string $id, ?array $chart, array $over = []) use ($CH): array {
    $kind = $CH::PAGES[$id];
    $filters = $over['chartFilters'] ?? ['de' => '2026-09', 'ate' => '2026-11', 'natureza' => 'despesa', 'unidade' => $kind === 'consumption-unit' ? 5 : null];
    return $over + ['chartReady' => true, 'chartKind' => $kind, 'chartFilters' => $filters, 'chartError' => null, 'chartNeedsUnit' => false,
        'chartUnits' => [['id' => 5, 'condominium_id' => 1, 'label' => 'Apto <101>'], ['id' => 6, 'condominium_id' => 1, 'label' => 'Apto 102']],
        'chartPanels' => $chart === null ? [] : $CH::panels($chart, $kind), 'chartTable' => $chart === null ? null : $CH::table($chart)];
};
$chMonths = ['2026-09', '2026-10', '2026-11'];
$chCharts = [
    'AP-102' => ['labels' => $chMonths, 'unit' => 'cents', 'series' => [['key' => 'receita', 'label' => 'Receitas', 'data' => [500000, 520000, 510000]], ['key' => 'despesa', 'label' => 'Despesas', 'data' => [450000, 600000, 480000]],
        ['key' => 'result', 'label' => 'Resultado', 'data' => [50000, -80000, 30000]], ['key' => 'overdue', 'label' => 'Vencido em aberto', 'data' => [20000, 15000, 0]]]],
    'AP-103' => ['labels' => $chMonths, 'unit' => 'cents', 'nature' => 'despesa', 'series' => [['key' => '2.1', 'label' => '2.1 <Pessoal>', 'data' => [300000, 300000, 310000]],
        ['key' => '2.2', 'label' => '2.2 Manutenção', 'data' => [80000, 150000, 90000]], ['key' => 'others', 'label' => 'Outras', 'data' => [20000, 10000, 5000]]]],
    'AP-104' => ['labels' => $chMonths, 'unit' => 'consumption', 'unit_id' => 5, 'series' => [['key' => 'agua', 'label' => 'Água', 'data' => [12.5, 11.25, 13.0]], ['key' => 'gas', 'label' => 'Gás', 'data' => [2.0, 2.5, 1.75]]]],
    'AP-105' => ['labels' => $chMonths, 'unit' => 'consumption', 'unit_id' => null, 'series' => [['key' => 'agua', 'label' => 'Água', 'data' => [412.5, 398.0, 420.125]]]],
    'AP-106' => ['labels' => $chMonths, 'unit' => 'cents', 'series' => [['key' => 'received', 'label' => 'Recebido', 'data' => [480000, 500000, 470000]], ['key' => 'paid', 'label' => 'Pago', 'data' => [450000, 610000, 400000]],
        ['key' => 'net', 'label' => 'Saldo do mês', 'data' => [30000, -110000, 70000]]]],
    'AP-107' => ['labels' => $chMonths, 'unit' => 'cents', 'series' => [['key' => 'billed', 'label' => 'Cobrado das unidades', 'data' => [400000, 400000, 0]], ['key' => 'overdue', 'label' => 'Vencido em aberto hoje', 'data' => [40000, 20000, 0]],
        ['key' => 'rate', 'label' => 'Inadimplência (%)', 'unit' => 'percent', 'data' => [10.0, 5.0, null]]]],
    'AP-108' => ['labels' => $chMonths, 'unit' => 'cents', 'series' => [['key' => 'b1', 'label' => 'Corrente <Itaú>', 'data' => [30000, -20000, 10000]], ['key' => 'b2', 'label' => 'Poupança', 'data' => [5000, 5000, 5000]]]],
    'AP-109' => ['labels' => $chMonths, 'unit' => 'count', 'series' => [['key' => 'a1', 'label' => 'Salão de festas', 'data' => [4, 6, 3]], ['key' => 'a2', 'label' => 'Churrasqueira', 'data' => [2, 3, 5]]]],
];
foreach ($chCharts as $chPage => $chChart) {
    $html = $agreementPage($chPage, 'pages/reports/chart', $chData($chPage, $chChart), 'real');
    $common($html, $chPage, $catalog['pages'][$chPage]['name']);
    $assert(str_contains($html, 'class="erp-vchart"') && str_contains($html, 'Tabela do gráfico') && str_contains($html, 'name="de" value="2026-09"') && str_contains($html, 'name="ate" value="2026-11"')
        && str_contains($html, 'set/26') && !str_contains($html, 'Junho a novembro de 2026'), "{$chPage}: gráfico com tabela e período");
}
$html = $agreementPage('AP-102', 'pages/reports/chart', $chData('AP-102', $chCharts['AP-102']));
$assert(str_contains($html, 'erp-vchart__zero') && str_contains($html, 'is-negative') && str_contains($html, '−R$ 800,00') && str_contains($html, 'R$ 15.300,00') && substr_count($html, 'erp-vchart-card') === 1, 'AP-102: um painel, linha do zero e resultado negativo');
$html = $agreementPage('AP-103', 'pages/reports/chart', $chData('AP-103', $chCharts['AP-103']));
$assert(str_contains($html, 'name="natureza"') && str_contains($html, '2.1 &lt;Pessoal&gt;') && str_contains($html, 'erp-swatch--other') && str_contains($html, 'is-stacked'), 'AP-103: contas empilhadas, "Outras" neutra');
$html = $agreementPage('AP-104', 'pages/reports/chart', $chData('AP-104', $chCharts['AP-104']));
$assert(str_contains($html, 'name="unidade"') && str_contains($html, '<option value="5" selected>Apto &lt;101&gt;</option>') && substr_count($html, 'erp-vchart-card') === 2 && str_contains($html, '12,500'), 'AP-104: um painel por tipo de consumo');
$html = $agreementPage('AP-104', 'pages/reports/chart', $chData('AP-104', null, ['chartNeedsUnit' => true, 'chartFilters' => ['de' => '2026-09', 'ate' => '2026-11', 'natureza' => 'despesa', 'unidade' => null]]));
$assert(str_contains($html, 'Escolha a unidade') && !str_contains($html, 'class="erp-vchart"'), 'AP-104: pede a unidade antes do gráfico');
// Base única de relatório (ADR 0635): o Imprimir abre a mesma tela com ?imprimir=1, como folha A4 no modelo do Livro caixa.
$html = $agreementPage('AP-104', 'pages/reports/chart', $chData('AP-104', $chCharts['AP-104']));
$assert(str_contains($html, 'data-erp-print') && !str_contains($html, 'onclick="window.print()"') && !str_contains($html, 'erp-report-mode'), 'relatório: botão Imprimir abre o modo relatório, tela normal sem a folha');
$_GET['imprimir'] = '1';
$html = $agreementPage('AP-104', 'pages/reports/chart', $chData('AP-104', $chCharts['AP-104']));
$save('report-mode-ap-104', $html);
$assert(str_contains($html, ' erp-report-mode">') && !str_contains($html, '<aside class="erp-sidebar"') && !str_contains($html, 'class="erp-navbar"') && substr_count($html, '<main') === 1, 'relatório: sem menu e sem barra superior, um <main>');
$assert(str_contains($html, 'class="erp-report-letterhead"') && str_contains($html, 'CNPJ 43.346.552/0001-69') && !str_contains($html, 'erp-report-mark') && str_contains($html, '<h1>Gráfico de consumo (unidade)</h1>') && str_contains($html, 'data-erp-report-params') && str_contains($html, 'Emitido em') && str_contains($html, 'class="erp-report-foot"') && str_contains($html, 'sac@connectcondominios.com.br'), 'relatório: papel timbrado (ADR 0754), título, parâmetros, emissão e rodapé com contatos');
$assert(str_contains($html, 'data-erp-report-print') && str_contains($html, 'data-erp-report-close') && !str_contains($html, 'class="erp-page-head"') && !str_contains($html, 'erp-page-intro'), 'relatório: barra de imprimir, sem cabeçalho de tela e sem Sobre esta tela');
$assert(substr_count($html, 'erp-vchart-card') === 2 && str_contains($html, '12,500') && str_contains($html, 'name="unidade"'), 'relatório: mesmo conteúdo da tela (filtros escondidos pelo CSS, lidos pelo erp.js)');
unset($_GET['imprimir']);
$assert(str_contains($css, '.erp-report-sheet .erp-filters') && str_contains($css, '@page { size: A4;') && str_contains($css, 'border-bottom: 1px solid #c5a131; }') && !str_contains($css, 'erp-report-band'), 'css: folha A4, fio dourado fino do papel timbrado e filtros fora do relatório');
$assert(!preg_match('~onclick="window\.print\(\)"~', implode('', array_map('file_get_contents', array_filter(glob($theme . 'pages/*/*.php'), static fn (string $f): bool => !preg_match('~-document\.php$|/public/~', $f))))), 'relatório: nenhum Imprimir de tela do ERP chama window.print direto');
$html = $agreementPage('AP-107', 'pages/reports/chart', $chData('AP-107', $chCharts['AP-107']));
$assert(substr_count($html, 'erp-vchart-card') === 2 && str_contains($html, 'Inadimplência (%)') && str_contains($html, '10,00%') && str_contains($html, '<span class="erp-muted">—</span>'), 'AP-107: taxa em painel próprio, sem total');
$html = $agreementPage('AP-109', 'pages/reports/chart', $chData('AP-109', ['labels' => $chMonths, 'unit' => 'count', 'series' => []]));
$assert(str_contains($html, 'Sem dados no período') && !str_contains($html, 'class="erp-vchart"'), 'AP-109: vazio');
$html = $agreementPage('AP-106', 'pages/reports/chart', $chData('AP-106', null, ['chartError' => 'No máximo 24 competências.']));
$assert(str_contains($html, 'No máximo 24 competências.') && !str_contains($html, 'Tabela do gráfico'), 'AP-106: erro de período');
foreach (array_keys($CH::PAGES) as $chPage) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($chPage, ['chartReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($chPage, ['chartReady' => true]) === 'pages/reports/chart', "{$chPage}: tela própria só com dados");
}

// Relatórios de cobrança (AP-047, AP-048, AP-057 a AP-061, AP-071 e AP-072; ADR 0081 e 0077).
$CR = Source\Controllers\Erp\Connect\CollectionReportScreens::class;
$crData = static function (string $id, array $rows, array $over = []) use ($CR): array {
    [$kind, $variant] = $CR::PAGES[$id];
    $variant = $over['cReportVariant'] ?? $variant;
    $filters = ['de' => '2026-01-01', 'ate' => '2026-11-09', 'referencia' => '2026-11-09', 'situacao' => null, 'agrupar' => $id === 'AP-072' ? $variant : null];
    return $over + ['cReportReady' => true, 'cReportKind' => $kind, 'cReportVariant' => $variant, 'cReportFilters' => $filters, 'cReportError' => null, 'cReport' => [],
        'cReportColumns' => $CR::columns($kind, $variant), 'cReportRows' => $rows, 'cReportCsv' => $CR::csvUrl($kind, $variant, $filters, 1)];
};
$agr = static fn (array $over = []): array => $over + ['id' => 5, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 5, 'unit_label' => 'Apto <101>', 'status' => 'active',
    'created_on' => '2026-10-01', 'installments' => 6, 'paid_installments' => 2, 'original_cents' => 180000, 'fees_cents' => 20000, 'discount_cents' => 5000, 'total_cents' => 195000,
    'paid_cents' => 65000, 'open_cents' => 130000, 'overdue_installments' => 1, 'overdue_cents' => 32500, 'next_due_on' => '2026-11-10'];
$html = $agreementPage('AP-047', 'pages/reports/collection-report', $crData('AP-047', [$agr(), $agr(['id' => 6, 'status' => 'cancelled', 'total_cents' => 100000])]), 'list');
$common($html, 'AP-047', 'Relatório de acordos');
$assert(str_contains($html, 'Apto &lt;101&gt;') && str_contains($html, '>Ativo</span>') && str_contains($html, '>Cancelado</span>') && str_contains($html, '2 de 6') && str_contains($html, '<tfoot>')
    && str_contains($html, 'Total (sem cancelados)') && str_contains($html, 'R$ 1.950,00</td>') && str_contains($html, '/api/v1/reports/agreements?format=csv&amp;condominium_id=1&amp;from=2026-01-01&amp;to=2026-11-09')
    && str_contains($html, 'name="situacao"') && str_contains($html, 'name="de" value="2026-01-01"'), 'AP-047: acordos com situação, rodapé sem cancelados e CSV');
$assert(!str_contains($html, 'name="inicio"'), 'AP-047: sem data inicial de inadimplência');
$html = $agreementPage('AP-057', 'pages/reports/collection-report', $crData('AP-057', [], ['cReportFilters' => ['de' => '2026-01-01', 'ate' => '2026-11-09', 'referencia' => '2026-11-09', 'inicio' => '2026-03-01', 'situacao' => null, 'agrupar' => null]]));
$assert(str_contains($html, 'name="inicio" value="2026-03-01"') && str_contains($html, '(opcional)') && str_contains($html, 'vencidas desde 01/03/2026'), 'AP-057: data inicial opcional (ADR 0314)');
$html = $agreementPage('AP-048', 'pages/reports/collection-report', $crData('AP-048', [['condominium_id' => 1, 'condominium_name' => 'Residencial <Aurora>', 'agreements' => 3, 'cancelled' => 1,
    'original_cents' => 500000, 'fees_cents' => 40000, 'discount_cents' => 10000, 'net_fees_cents' => 30000, 'total_cents' => 530000]]));
$assert(str_contains($html, 'Residencial &lt;Aurora&gt;') && str_contains($html, 'Encargos líquidos') && str_contains($html, 'R$ 300,00') && !str_contains($html, 'name="situacao"'), 'AP-048: taxas por condomínio');
$unitRow = ['condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 5, 'unit_label' => 'Apto 101', 'entries' => 2, 'amount_cents' => 185000, 'charges_cents' => 4200,
    'total_cents' => 189200, 'oldest_due_on' => '2026-07-10', 'max_days_late' => 122];
foreach (['AP-057' => [['condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'units' => 2, 'entries' => 4, 'amount_cents' => 370000, 'charges_cents' => 8400, 'total_cents' => 378400, 'max_days_late' => 122]],
    'AP-058' => [$unitRow], 'AP-059' => [$unitRow + ['entry_id' => 70, 'description' => 'Taxa <julho>', 'competence' => '2026-07', 'due_on' => '2026-07-10', 'days_late' => 122, 'bucket' => '90+']],
    'AP-060' => [['condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'account' => '1.1 Taxa condominial', 'units' => 2, 'entries' => 4, 'amount_cents' => 370000, 'charges_cents' => 8400, 'total_cents' => 378400]],
    'AP-061' => [$unitRow + ['responsible' => ['name' => 'Ana <Souza>', 'document' => '*********01', 'email' => 'ana@x.com', 'phone' => '11 9999', 'relationship' => 'owner']], $unitRow + ['unit_label' => 'Apto 102', 'responsible' => null]]] as $crPage => $crRows) {
    $html = $agreementPage($crPage, 'pages/reports/collection-report', $crData($crPage, $crRows), 'list');
    $common($html, $crPage, $catalog['pages'][$crPage]['name']);
    $assert(str_contains($html, 'name="referencia" value="2026-11-09"') && !str_contains($html, 'name="de"') && str_contains($html, 'view=' . $CR::PAGES[$crPage][1]) && str_contains($html, '<tfoot>')
        && str_contains($html, '122 dia(s)') === ($crPage !== 'AP-060'), "{$crPage}: inadimplentes na data de referência");
}
$assert(str_contains($html, 'Ana &lt;Souza&gt;') && str_contains($html, '*********01') && str_contains($html, 'o documento aparece mascarado') && str_contains($html, '<span class="erp-muted">—</span>'), 'AP-061: responsável mascarado e aviso de dados pessoais');
$html = $agreementPage('AP-071', 'pages/reports/collection-report', $crData('AP-071', [['entry_id' => 9, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_label' => 'Apto 101', 'description' => '=CMD()',
    'competence' => '2026-10', 'due_on' => '2026-10-10', 'paid_on' => '2026-10-15', 'amount_cents' => 92500, 'days_late' => 5, 'bank_account_id' => 3, 'bank_account' => 'Corrente', 'chart_account' => '1.1 Taxa']]), 'list');
$common($html, 'AP-071', 'Recebimentos');
$assert(str_contains($html, '15/10/2026') && str_contains($html, '5 dia(s)') && str_contains($html, 'group=entry') && !str_contains($html, 'name="agrupar"'), 'AP-071: recebimentos em linhas');
$html = $agreementPage('AP-072', 'pages/reports/collection-report', $crData('AP-072', [['condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'account' => 'Corrente <Itaú>', 'entries' => 3, 'amount_cents' => 277500, 'late' => 1]],
    ['cReportVariant' => 'chart_account']), 'list');
$assert(str_contains($html, 'name="agrupar"') && str_contains($html, '<option value="chart_account" selected>') && str_contains($html, 'Corrente &lt;Itaú&gt;') && str_contains($html, 'group=chart_account'), 'AP-072: agrupado pela conta escolhida');
$html = $agreementPage('AP-071', 'pages/reports/collection-report', $crData('AP-071', [], ['cReportError' => 'O período passa de 366 dias.']));
$assert(str_contains($html, 'O período passa de 366 dias.') && !str_contains($html, 'Exportar CSV'), 'AP-071: erro de período sem exportar');
$html = $agreementPage('AP-071', 'pages/reports/collection-report', $crData('AP-071', []));
$assert(str_contains($html, 'Nada neste filtro') && !str_contains($html, 'Exportar CSV'), 'AP-071: vazio sem exportar');
$assert($CR::date('2026-02-30') === null && $CR::date('2026-02-28') === '2026-02-28' && $CR::permissions('AP-061') === ['erp.agreements.view', 'erp.residents.view'] && $CR::permissions('AP-072') === ['erp.entries.view'], 'relatórios de cobrança: regras puras');
foreach (array_keys($CR::PAGES) as $crPage) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($crPage, ['cReportReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($crPage, ['cReportReady' => true]) === 'pages/reports/collection-report', "{$crPage}: tela própria só com dados");
}

// Cobrança e multas (AP-116, AP-117 e AP-039; ADR 0080 e 0076).
$Coll = Source\Controllers\Erp\Connect\CollectionScreens::class;
$collBase = ['collReady' => true, 'collContext' => 1, 'collError' => null, 'collCanManage' => true];
$fine = static fn (array $over = []): array => $over + ['id' => 12, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 5, 'unit_label' => 'Apto <101>', 'description' => 'Multa <barulho>',
    'reason' => 'Art. 12 <regulamento>', 'entry_id' => 90, 'amount_cents' => 25000, 'due_on' => '2026-10-10', 'paid_on' => null, 'state' => 'overdue', 'occurrence_id' => 44, 'reservation_id' => null];
$html = $agreementPage('AP-116', 'pages/collections/pending-fines', $collBase + ['finesPaid' => false, 'fines' => ['data' => [$fine(), $fine(['id' => 13, 'state' => 'open', 'occurrence_id' => null, 'reservation_id' => 8, 'due_on' => '2026-12-10']),
    $fine(['id' => 14, 'state' => 'open', 'occurrence_id' => null])], 'totals' => ['fines' => 3, 'open_cents' => 75000, 'overdue' => 1]]], 'list');
$common($html, 'AP-116', 'Multas Pendentes');
$assert(str_contains($html, 'Multa &lt;barulho&gt;') && str_contains($html, 'Art. 12 &lt;regulamento&gt;') && str_contains($html, '/operacional/ocorrencias/44') && str_contains($html, 'Reserva nº 8') && str_contains($html, 'Não registrada')
    && str_contains($html, '>Vencida</span>') && str_contains($html, 'em aberto R$ 750,00') && str_contains($html, '/financeiro/lancar-multa-avulsa?cobranca=12') && str_contains($html, '?pagas=1'), 'AP-116: multas com origem, situação e totais');
$html = $agreementPage('AP-116', 'pages/collections/pending-fines', $collBase + ['finesPaid' => true, 'fines' => ['data' => [], 'totals' => ['fines' => 0, 'open_cents' => 0, 'overdue' => 0]]]);
$assert(str_contains($html, 'Nenhuma multa pendente') && str_contains($html, '?pagas=1" aria-current="page"'), 'AP-116: vazio com o filtro das pagas');

$deskRow = static fn (array $over = []): array => $over + ['condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 5, 'unit_label' => 'Apto <101>', 'entries' => 2, 'amount_cents' => 185000, 'total_cents' => 190000,
    'max_days_late' => 122, 'last_contact' => ['id' => 3, 'at' => '2026-11-01 10:00:00', 'channel' => 'phone', 'outcome' => 'promise', 'promise_on' => '2026-11-05', 'next_action_on' => '2026-11-08'],
    'promise_broken' => true, 'action_due' => true, 'legal_case' => null];
$deskData = $collBase + ['desk' => ['as_of' => '2026-11-09', 'data' => [$deskRow(), $deskRow(['unit_id' => 6, 'unit_label' => 'Apto 102', 'last_contact' => null, 'promise_broken' => false, 'action_due' => false, 'legal_case' => ['id' => 9, 'status' => 'filed']])],
    'totals' => ['units' => 2, 'entries' => 4, 'amount_cents' => 370000, 'promise_broken' => 1, 'action_due' => 1, 'without_contact' => 1]], 'deskUnit' => null, 'deskContacts' => null];
$html = $agreementPage('AP-117', 'pages/collections/desk', $deskData, 'list');
$common($html, 'AP-117', 'Atendimento Cobrança');
$assert(str_contains($html, 'Apto &lt;101&gt;') && str_contains($html, '>Promessa quebrada</span>') && str_contains($html, 'Promessa de pagamento para 05/11/2026') && str_contains($html, '08/11/2026 (vencida)')
    && str_contains($html, 'Caso judicial: Ajuizado') && str_contains($html, '?unidade=5#atender') && str_contains($html, 'R$ 3.700,00') && !str_contains($html, 'data-contact-form'), 'AP-117: fila com promessa quebrada, ação vencida e caso');
$html = $agreementPage('AP-117', 'pages/collections/desk', ['deskUnit' => $deskRow(), 'deskContacts' => [['id' => 3, 'unit_id' => 5, 'channel' => 'phone', 'outcome' => 'promise', 'outcome_label' => 'Promessa de pagamento', 'contact_name' => 'Ana <S>',
    'promise_on' => '2026-11-05', 'promise_cents' => 50000, 'next_action_on' => '2026-11-08', 'note' => "Disse que <paga>\nsexta", 'open_cents' => 185000, 'created_by' => 1, 'created_at' => '2026-11-01 10:00:00']]] + $deskData, 'unit');
$assert(str_contains($html, 'id="atender"') && str_contains($html, 'data-contact-form data-api="https://' . $smokeHost . '/api/v1/collection-contacts" data-unit="5"') && str_contains($html, 'Disse que &lt;paga&gt;<br />') && str_contains($html, 'Ana &lt;S&gt;')
    && str_contains($html, '(R$ 500,00)') && str_contains($html, '?abrir=5#abrir-caso') && str_contains($html, 'aria-current="true"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html), 'AP-117: histórico e registrar contato');
$assert(strpos($html, 'Histórico de atendimento') < strpos($html, 'data-contact-form') && str_contains($html, 'data-contact-template') && str_contains($html, 'data-contact-empty hidden')
    && str_contains($html, '<td data-row-last>') && str_contains($html, 'data-row-next') && str_contains($html, 'contact-next-hint'), 'AP-117: histórico em destaque antes do formulário e ganchos para salvar sem recarregar');
$html = $agreementPage('AP-117', 'pages/collections/desk', ['collCanManage' => false, 'deskUnit' => $deskRow(), 'deskContacts' => []] + $deskData);
$assert(!str_contains($html, 'data-contact-form') && !str_contains($html, '?abrir=') && str_contains($html, 'Nenhum contato registrado') && !str_contains($html, 'data-contact-empty hidden'), 'AP-117: sem permissão só consulta');

$caseRow = static fn (array $over = []): array => $over + ['id' => 9, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 6, 'unit_label' => 'Apto 102', 'lawyer_id' => 3, 'lawyer_name' => 'Dra. <Lima>',
    'status' => 'filed', 'status_label' => 'Ajuizado', 'case_number' => '0001234-56.2026.8.26.0100', 'court' => '2ª Vara Cível', 'opened_on' => '2026-10-01', 'claimed_cents' => 185000, 'closed_on' => null, 'close_reason' => null,
    'next_statuses' => ['suspended', 'agreement', 'closed']];
$lateUnit = ['condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 5, 'unit_label' => 'Apto <101>', 'amount_cents' => 185000, 'max_days_late' => 122, 'oldest_due_on' => '2026-07-10',
    'entries' => [['id' => 70, 'description' => 'Taxa <julho>', 'competence' => '2026-07', 'due_on' => '2026-07-10', 'amount_cents' => 92500, 'days_late' => 122], ['id' => 71, 'description' => 'Taxa agosto', 'competence' => '2026-08', 'due_on' => '2026-08-10', 'amount_cents' => 92500, 'days_late' => 91]]];
$caseData = $collBase + ['caseStatus' => null, 'cases' => ['data' => [$caseRow(), $caseRow(['id' => 10, 'status' => 'closed', 'lawyer_name' => null, 'case_number' => null, 'court' => null])], 'total' => 2],
    'caseDetail' => null, 'caseOpenUnit' => null, 'caseOpenUnits' => [$lateUnit], 'caseLawyers' => [['id' => 3, 'name' => 'Dra. <Lima>', 'oab' => 'SP 123456']]];
$html = $agreementPage('AP-039', 'pages/collections/legal-cases', $caseData, 'list');
$common($html, 'AP-039', 'Cobrança Judicial');
$assert(str_contains($html, 'Só acompanhamento: nada é enviado') && str_contains($html, 'name="abrir"') && str_contains($html, 'Apto &lt;101&gt; · R$ 1.850,00') && str_contains($html, '>Ajuizado</span>') && str_contains($html, 'Dra. &lt;Lima&gt;')
    && str_contains($html, '?caso=9') && str_contains($html, '?situacao=closed') && !str_contains($html, 'data-case-open-form'), 'AP-039: lista, filtro e escolher a unidade');
$html = $agreementPage('AP-039', 'pages/collections/legal-cases', ['caseOpenUnit' => $lateUnit] + $caseData, 'open');
$assert(str_contains($html, 'data-case-open-form data-api="https://' . $smokeHost . '/api/v1/legal-cases" data-unit="5"') && substr_count($html, 'name="entry_ids"') === 2 && str_contains($html, 'Taxa &lt;julho&gt;')
    && str_contains($html, 'id="abrir-caso"') && str_contains($html, 'Dra. &lt;Lima&gt; · OAB SP 123456') && !str_contains($html, 'name="abrir"'), 'AP-039: abrir caso com as contas da unidade');
$detail = $caseRow() + ['still_open_cents' => 92500, 'entries' => [['entry_id' => 70, 'description' => 'Taxa <julho>', 'due_on' => '2026-07-10', 'claimed_cents' => 92500, 'amount_cents' => 92500, 'paid_on' => '2026-11-02', 'status' => 'active'],
    ['entry_id' => 71, 'description' => 'Taxa agosto', 'due_on' => '2026-08-10', 'claimed_cents' => 92500, 'amount_cents' => 92500, 'paid_on' => null, 'status' => 'active']],
    'events' => [['id' => 1, 'kind' => 'opened', 'from_status' => null, 'to_status' => 'preparing', 'note' => 'Aberto <nota>', 'happened_on' => '2026-10-01', 'created_by' => 1, 'created_at' => '2026-10-01 09:00:00'],
        ['id' => 2, 'kind' => 'status', 'from_status' => 'preparing', 'to_status' => 'filed', 'note' => 'Protocolado', 'happened_on' => '2026-10-15', 'created_by' => 1, 'created_at' => '2026-10-15 09:00:00']]];
$html = $agreementPage('AP-039', 'pages/collections/legal-cases', ['caseDetail' => $detail] + $caseData, 'detail');
$assert(str_contains($html, 'Caso judicial nº 9') && str_contains($html, 'Ainda em aberto') && str_contains($html, 'R$ 925,00') && str_contains($html, 'Paga em 02/11/2026') && str_contains($html, 'Em preparação → Ajuizado')
    && str_contains($html, 'Aberto &lt;nota&gt;') && str_contains($html, '/api/v1/legal-cases/9/events') && str_contains($html, '<option value="closed">Encerrado</option>') && str_contains($html, 'value="3" selected')
    && str_contains($html, 'min="2026-10-01"') && !str_contains($html, 'name="abrir"'), 'AP-039: detalhe com contas, andamento e transições');
$html = $agreementPage('AP-039', 'pages/collections/legal-cases', ['caseDetail' => ['status' => 'closed', 'closed_on' => '2026-11-01', 'close_reason' => 'Acordo <pago>', 'next_statuses' => []] + $detail] + $caseData);
$assert(!str_contains($html, 'data-case-event-form') && str_contains($html, 'Acordo &lt;pago&gt;') && str_contains($html, 'Encerrado em'), 'AP-039: encerrado não recebe andamento');
$html = $agreementPage('AP-039', 'pages/collections/legal-cases', ['collContext' => null, 'caseOpenUnits' => []] + $caseData);
$assert(str_contains($html, 'Escolha um condomínio na barra superior para abrir um caso') && str_contains($html, 'Residencial Aurora'), 'AP-039: todos os condomínios');
$assert($Coll::fineBadge('overdue') === ['Vencida', 'danger'] && $Coll::caseBadge('closed')[0] === 'Encerrado' && $Coll::eventTitle(['kind' => 'closed']) === 'Encerrado', 'cobrança: regras puras');
foreach ($Coll::PAGES as $collPage => $collTemplate) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($collPage, ['collReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($collPage, ['collReady' => true]) === $collTemplate, "{$collPage}: tela própria só com dados");
}

// Comunicação (AP-111, AP-137, AP-138 e AP-139; ADR 0059 e 0075).
$Comm = Source\Controllers\Erp\Connect\CommunicationScreens::class;
$future = date('Y-m-d H:i:s', strtotime('+3 days'));
$annRow = static fn (array $over = []): array => $over + ['id' => 31, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'kind' => 'general', 'subject' => 'Obra na <garagem>', 'audience' => 'all',
    'send_at' => '2026-11-08 10:00:00', 'scheduled' => false, 'units_count' => 12, 'status' => 'active', 'created_at' => '2026-11-08 09:58:00', 'cancelled_at' => null, 'cancel_reason' => null,
    'delivery' => ['pending' => 0, 'processing' => 0, 'sent' => 12, 'failed' => 0, 'cancelled' => 0, 'recipients' => 19]];
$commData = static fn (array $over = []): array => $over + ['commReady' => true, 'commContext' => 1, 'commError' => null, 'commCanManage' => true, 'commKind' => 'general', 'announcementDetail' => null,
    'commUnits' => [['id' => 5, 'condominium_id' => 1, 'label' => 'Apto <101>'], ['id' => 6, 'condominium_id' => 1, 'label' => 'Apto 102']],
    'announcements' => ['data' => [$annRow(), $annRow(['id' => 32, 'subject' => 'Assembleia', 'send_at' => $future, 'scheduled' => true, 'delivery' => ['pending' => 12, 'processing' => 0, 'sent' => 0, 'failed' => 0, 'cancelled' => 0, 'recipients' => 0]]),
        $annRow(['id' => 33, 'status' => 'cancelled', 'delivery' => ['pending' => 0, 'processing' => 0, 'sent' => 2, 'failed' => 0, 'cancelled' => 10, 'recipients' => 3]])], 'total' => 3]];
$html = $agreementPage('AP-111', 'pages/communication/announcements', $commData(), 'list');
$common($html, 'AP-111', 'Comunicados Gerais');
$assert(str_contains($html, 'data-comm-delivery-notice') && str_contains($html, 'nenhum e-mail sai') && str_contains($html, 'data-delivery-mode="log"'), 'AP-111: modo só registro avisado na tela (teste da main, item 10)');
$assert(str_contains($html, 'data-erp-communication') && str_contains($html, 'data-announce-form data-api="https://' . $smokeHost . '/api/v1/announcements" data-condominium="1"') && str_contains($html, 'maxlength="5000"')
    && str_contains($html, 'Apto &lt;101&gt;') && str_contains($html, 'Todas as unidades ativas (2)') && str_contains($html, 'type="datetime-local"') && str_contains($html, 'Obra na &lt;garagem&gt;')
    && str_contains($html, '>Enviado</span>') && str_contains($html, '>Agendado</span>') && str_contains($html, '>Cancelado</span>') && substr_count($html, 'data-cancel-open') === 1
    && str_contains($html, '/api/v1/announcements/32/cancel') && str_contains($html, 'id="shortcut-cancel"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html), 'AP-111: enviar, lista com situação e cancelar só o que não saiu');
// Enviar para (ADR 0775): botão Escolher / Todos os condomínios e campo de tags sobre as caixas (que seguem sem JavaScript).
$manyCondos = [['id' => 1, 'name' => 'Residencial Aurora', 'status' => 'active'], ['id' => 2, 'name' => 'Edifício <Savassi>', 'status' => 'active'], ['id' => 3, 'name' => 'Lafayette', 'status' => 'active']];
$html = $agreementPage('AP-111', 'pages/communication/announcements', $commData(['commCondominiums' => $manyCondos]), 'many');
$assert(str_contains($html, 'data-comm-target') && str_contains($html, 'name="comm_target" value="pick" checked') && str_contains($html, 'Todos os condomínios (3)')
    && str_contains($html, 'data-erp-tags ') && str_contains($html, 'name="condominium_ids" value="1" checked') && str_contains($html, 'Edifício &lt;Savassi&gt;')
    && str_contains($html, 'data-comm-all hidden') && str_contains($html, 'Vai para todos os 3 condomínios') && !str_contains($html, 'data-comm-many'), 'AP-111: Enviar para com tags e Todos os condomínios (ADR 0775)');
$html = $agreementPage('AP-111', 'pages/communication/announcements', $commData(['commCondominiums' => [$manyCondos[0]]]));
$assert(!str_contains($html, 'data-comm-target') && str_contains($html, 'erp-comm-condo'), 'AP-111: com um condomínio só, sem a escolha');
$html = $agreementPage('AP-111', 'pages/communication/announcements', $commData(['commContext' => null, 'commUnits' => []]));
$assert(!str_contains($html, 'data-announce-form') && str_contains($html, 'Escolha um condomínio na barra superior para enviar') && str_contains($html, '<th scope="col">Condomínio</th>'), 'AP-111: em todos os condomínios pede a escolha');
$html = $agreementPage('AP-111', 'pages/communication/announcements', $commData(['commCanManage' => false]));
$assert(!str_contains($html, 'data-announce-form') && !str_contains($html, 'data-cancel-open') && !str_contains($html, 'id="shortcut-cancel"'), 'AP-111: sem permissão de gravar só consulta');
$html = $agreementPage('AP-111', 'pages/communication/announcements', $commData(['announcementDetail' => $annRow(['id' => 32, 'send_at' => $future, 'scheduled' => true, 'body' => "Linha 1\n<script>x</script>",
    'delivery' => ['pending' => 12, 'processing' => 0, 'sent' => 0, 'failed' => 0, 'cancelled' => 0, 'recipients' => 0]])]), 'detail');
$assert(str_contains($html, 'Comunicado nº 32') && str_contains($html, 'Linha 1<br />') && str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>x') && str_contains($html, 'Cancelar o que não saiu')
    && str_contains($html, 'Sai em') && !str_contains($html, 'data-announce-form'), 'AP-111: detalhe com texto escapado e cancelar');
$html = $agreementPage('AP-111', 'pages/communication/announcements', $commData(['announcementDetail' => $annRow(['status' => 'cancelled', 'cancelled_at' => '2026-11-08 11:00:00', 'cancel_reason' => 'Data <errada>', 'body' => 'Texto'])]));
$assert(str_contains($html, 'Cancelado em 08/11/2026 11:00') && str_contains($html, 'Data &lt;errada&gt;') && !str_contains($html, 'Cancelar o que não saiu'), 'AP-111: cancelado mostra o motivo');

$late = static fn (array $over = []): array => $over + ['condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 5, 'unit_label' => 'Apto <101>', 'entries' => [['id' => 1], ['id' => 2]],
    'amount_cents' => 185000, 'charges_cents' => 0, 'total_cents' => 185000, 'oldest_due_on' => '2026-07-10', 'max_days_late' => 122];
$collData = $commData(['commKind' => 'collection', 'collectionAsOf' => '2026-11-09', 'collectionUnits' => [$late(), $late(['unit_id' => 6, 'unit_label' => 'Apto 102', 'max_days_late' => 3]), $late(['unit_id' => 7, 'unit_label' => 'Apto 103'])],
    'collectionReminded' => [7 => true], 'collectionBilling' => [5 => 2, 6 => 0, 7 => 1],
    'announcements' => ['data' => [$annRow(['kind' => 'collection', 'subject' => 'Aviso de débitos em aberto', 'audience' => 'units'])], 'total' => 1]]);
$html = $agreementPage('AP-137', 'pages/communication/announcements', $collData, 'collection');
$common($html, 'AP-137', 'Cobrança');
$assert(str_contains($html, 'R$ 1.850,00') && str_contains($html, 'data-days="122"') && str_contains($html, 'Avisada nos últimos 7 dias')
    && str_contains($html, 'Ninguém recebe cobrança por e-mail') && str_contains($html, '2 pessoa(s)') && str_contains($html, 'name="referencia" value="2026-11-09"')
    && !str_contains($html, 'data-announce-form') && str_contains($html, 'Avisos enviados'), 'AP-137: unidades em atraso e avisadas');
// ADR 0601: o aviso de cobrança manual por e-mail foi desligado; a tela explica o aviso automático.
$assert(!str_contains($html, 'Enviar aviso de cobrança') && !str_contains($html, 'name="min_days_late"') && !str_contains($html, 'name="unit_ids"')
    && str_contains($html, 'data-resident-email-policy') && str_contains($html, '5, 15, 30, 45 e 60 dias'), 'AP-137: sem envio manual, com o aviso automático explicado');
$html = $agreementPage('AP-137', 'pages/communication/announcements', ['collectionUnits' => [], 'commError' => 'Data de referência inválida ou futura. Mostrando a de hoje.'] + $collData);
$assert(str_contains($html, 'Nenhuma unidade em atraso') && str_contains($html, 'Data de referência inválida'), 'AP-137: sem atraso e data inválida');

$html = $agreementPage('AP-138', 'pages/communication/announcements', $commData(['commKind' => null, 'announcements' => ['data' => [$annRow(['id' => 32, 'kind' => 'collection', 'subject' => 'Aviso de débitos em aberto', 'send_at' => $future, 'scheduled' => true,
    'delivery' => ['pending' => 4, 'processing' => 0, 'sent' => 0, 'failed' => 0, 'cancelled' => 0, 'recipients' => 0]])], 'total' => 1]]), 'list');
$common($html, 'AP-138', 'Agendada');
$assert(str_contains($html, 'Ainda vão sair') && str_contains($html, 'Aviso de cobrança') && !str_contains($html, 'data-announce-form') && !str_contains($html, 'data-collection-form') && substr_count($html, 'data-cancel-open') === 1, 'AP-138: agendados com cancelar');
$html = $agreementPage('AP-138', 'pages/communication/announcements', $commData(['commKind' => null, 'announcements' => ['data' => [], 'total' => 0]]));
$assert(str_contains($html, 'Nenhum envio agendado'), 'AP-138: vazio');

$person = static fn (array $over = []): array => $over + ['resident_id' => 21, 'name' => 'Ana <Souza>', 'relationship' => 'owner', 'email' => 'a***@e***.com', 'valid_email' => true, 'notices' => true, 'billing' => true];
$addrData = ['commReady' => true, 'commContext' => 1, 'commError' => null, 'commCanManage' => true, 'addressFilter' => null, 'addresses' => ['data' => [
    ['unit_id' => 5, 'unit_label' => 'Apto <101>', 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'people' => [$person(), $person(['resident_id' => 22, 'name' => 'Bruno', 'relationship' => 'tenant', 'notices' => false, 'billing' => false])], 'notices' => 1, 'billing' => 1],
    ['unit_id' => 6, 'unit_label' => 'Apto 102', 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'people' => [$person(['resident_id' => 23, 'name' => 'Carla', 'email' => null, 'valid_email' => false, 'notices' => false, 'billing' => false])], 'notices' => 0, 'billing' => 0],
    ['unit_id' => 7, 'unit_label' => 'Apto 103', 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'people' => [], 'notices' => 0, 'billing' => 0]],
    'totals' => ['units' => 3, 'without_notices' => 2, 'without_billing' => 2]], 'addressRelationships' => $Comm::RELATIONSHIPS];
$addrData['addressUnits'] = $addrData['addresses']['data'];
$html = $agreementPage('AP-139', 'pages/communication/addresses', $addrData, 'list');
$common($html, 'AP-139', 'Endereços');
$assert(str_contains($html, 'Ana &lt;Souza&gt;') && str_contains($html, 'a***@e***.com') && str_contains($html, 'Proprietário') && str_contains($html, 'Inquilino') && str_contains($html, '>Recusou</span>') && str_contains($html, '>Não autorizou</span>')
    && str_contains($html, 'Sem e-mail válido') && str_contains($html, 'Nenhuma pessoa ativa nesta unidade') && str_contains($html, '/cadastros/proprietarios-e-inquilinos/21') && str_contains($html, 'rowspan="2"')
    && str_contains($html, '<th scope="row"') && str_contains($html, '3 unidade(s).'), 'AP-139: pessoas por unidade, e-mail mascarado e o que recebem');
$html = $agreementPage('AP-139', 'pages/communication/addresses', ['addressFilter' => 'comunicado', 'addressUnits' => $Comm::filterAddresses($addrData['addresses']['data'], 'comunicado')] + $addrData);
$assert(str_contains($html, '2 unidade(s) no filtro') && !str_contains($html, 'Ana &lt;Souza&gt;') && str_contains($html, '?sem=comunicado" aria-current="page"'), 'AP-139: filtro sem comunicado');
$assert($Comm::statusOf(['status' => 'active', 'scheduled' => false, 'delivery' => ['failed' => 1]]) === ['Com falha', 'danger'] && $Comm::cancellable(['status' => 'active', 'delivery' => ['pending' => 1]])
    && !$Comm::cancellable(['status' => 'cancelled', 'delivery' => ['pending' => 1]]) && $Comm::referenceDate('2999-01-01') === null, 'comunicação: regras puras');
foreach (array_keys($Comm::PAGES) as $commPage) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($commPage, ['commReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($commPage, ['commReady' => true]) === $Comm::PAGES[$commPage], "{$commPage}: tela própria só com dados");
}

// Importações (AP-140, AP-142 a AP-146 e AP-044; ADR 0058 e 0074).
$Imp = Source\Controllers\Erp\Connect\ImportScreens::class;
$importRow = static fn (array $over = []): array => $over + ['id' => 41, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'kind' => 'entries', 'kind_label' => 'Lançamentos (planilha)', 'page' => 'AP-144',
    'bank_account_id' => null, 'original_name' => 'lancamentos <nov>.xlsx', 'sha256' => str_repeat('a', 64), 'size_bytes' => 2048, 'status' => 'applied', 'rows_count' => 12, 'error_count' => 0,
    'summary' => ['rows' => 12, 'errors' => 0, 'total_cents' => 1250000, 'applied' => ['entries' => 12]], 'created_at' => '2026-11-09 09:00:00', 'applied_at' => '2026-11-09 09:05:00'];
$importData = static fn (string $kind, array $over = []): array => $over + ['importReady' => true, 'importKind' => $kind, 'importContext' => 1, 'importDetail' => null, 'importError' => null,
    'importBankAccounts' => [], 'pendingLines' => null, 'lineDetail' => null, 'canImport' => true, 'canResolveLines' => true,
    'imports' => ['data' => [$importRow(['kind' => $kind]), $importRow(['id' => 42, 'kind' => $kind, 'status' => 'previewed', 'error_count' => 3, 'applied_at' => null])], 'total' => 2]];
$html = $agreementPage('AP-144', 'pages/imports/import', $importData('entries'), 'list');
$common($html, 'AP-144', 'Lançamentos (Planilha)');
$assert(str_contains($html, 'data-erp-imports data-kind="entries"') && str_contains($html, 'data-import-form data-condominium="1"') && str_contains($html, 'accept=".csv,.xlsx"') && str_contains($html, '<code>natureza</code>')
    && str_contains($html, '<code>pago_em</code>') && str_contains($html, 'download="modelo-entries.csv"') && str_contains($html, 'natureza%3Bdescricao%3Bvalor') && str_contains($html, '/api/v1/imports/preview')
    && str_contains($html, 'data-import-preview') && str_contains($html, 'lancamentos &lt;nov&gt;.xlsx') && str_contains($html, '>Prévia com erros</span>') && str_contains($html, '>Aplicada</span>') && str_contains($html, '?importacao=42')
    && !str_contains($html, 'Linhas pendentes') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html), 'AP-144: enviar, modelo, prévia e lista');
// NF-e em XML (AP-141; ADR 0086 e 0079): só quando o tipo existe no serviço (ciclo 35 do Avançar).
if (isset(Source\Services\Erp\Imports\Imports::KINDS['nfe'])) {
    $html = $agreementPage('AP-141', 'pages/imports/import', $importData('nfe', ['importExpenseAccounts' => [['id' => 9, 'condominium_id' => 1, 'label' => '2.2 Manutenção <predial>']]]), 'list');
    $common($html, 'AP-141', 'Importação NF-e (xml)');
    $assert(str_contains($html, 'data-kind="nfe"') && str_contains($html, 'accept=".xml"') && str_contains($html, 'name="chart_account_id" required') && str_contains($html, '2.2 Manutenção &lt;predial&gt;') && str_contains($html, 'name="due_on"') && str_contains($html, 'data-max-bytes="1000000"') && str_contains($html, 'até 1 MB')
        && !str_contains($html, 'Baixar modelo CSV') && !str_contains($html, '5.000 linhas'), 'AP-141: XML com a conta de despesa, sem modelo');
    $html = $agreementPage('AP-141', 'pages/imports/import', $importData('nfe', ['importExpenseAccounts' => []]));
    $assert(!str_contains($html, 'data-import-form') && str_contains($html, 'não tem conta de despesa analítica ativa'), 'AP-141: sem conta de despesa não envia');
}
$html = $agreementPage('AP-143', 'pages/imports/import', $importData('fractions', ['importContext' => null]));
$assert(!str_contains($html, 'data-import-form') && str_contains($html, 'Escolha um condomínio na barra superior para importar'), 'AP-143: em todos os condomínios pede a escolha');
$html = $agreementPage('AP-145', 'pages/imports/import', $importData('unit_entries', ['canImport' => false, 'imports' => ['data' => [], 'total' => 0]]));
$assert(!str_contains($html, 'data-import-form') && str_contains($html, 'Nenhuma importação') && str_contains($html, 'As importações enviadas aparecem aqui.'), 'AP-145: sem permissão de gravar só consulta');
$html = $agreementPage('AP-144', 'pages/imports/import', $importData('entries', ['importDetail' => $importRow(['status' => 'previewed', 'applied_at' => null, 'summary' => ['rows' => 12, 'errors' => 0, 'total_cents' => 1250000]])]), 'detail');
$assert(str_contains($html, 'Importação nº 41') && str_contains($html, 'data-import-apply="41"') && str_contains($html, 'R$ 12.500,00') && str_contains($html, 'envie o mesmo arquivo') && !str_contains($html, 'data-import-form'), 'AP-144: detalhe em prévia com Aplicar');
$html = $agreementPage('AP-144', 'pages/imports/import', $importData('entries', ['importDetail' => $importRow()]));
$assert(!str_contains($html, 'data-import-apply="41"') && str_contains($html, 'Lançamentos: 12'), 'AP-144: aplicada mostra o que gravou, sem aplicar de novo');

$stmtLine = static fn (array $over = []): array => $over + ['id' => 7, 'fitid' => 'F<1>', 'kind' => 'debit', 'posted_on' => '2026-11-03', 'amount_cents' => -45000, 'memo' => 'PAG <BOLETO>', 'status' => 'unmatched', 'entry_id' => null, 'transfer_id' => null, 'note' => null,
    'bank_account_id' => 3, 'bank_account' => 'Corrente <Itaú>'];
$ofxData = $importData('ofx', ['importBankAccounts' => [['id' => 3, 'condominium_id' => 1, 'label' => 'Corrente <Itaú>']],
    'imports' => ['data' => [$importRow(['kind' => 'ofx', 'kind_label' => 'Extrato bancário (OFX)', 'original_name' => 'extrato.ofx'])], 'total' => 1],
    'pendingLines' => ['data' => [$stmtLine(), $stmtLine(['id' => 8, 'amount_cents' => 120000, 'kind' => 'credit', 'memo' => 'PIX RECEBIDO'])], 'total' => 2],
    'lineDetail' => ['line' => ['id' => 7, 'condominium_id' => 1, 'bank_account_id' => 3, 'bank_account' => 'Corrente <Itaú>', 'fitid' => 'F1', 'kind' => 'debit', 'posted_on' => '2026-11-03', 'amount_cents' => -45000, 'memo' => 'PAG <BOLETO>', 'status' => 'unmatched'],
        'candidates' => [['id' => 61, 'description' => 'Elevador <manutenção>', 'paid_on' => '2026-11-02', 'amount_cents' => 45000, 'unit_label' => null, 'document_number' => 'NF 12', 'days' => 1],
            ['id' => 62, 'description' => 'Limpeza', 'paid_on' => '2026-11-03', 'amount_cents' => 45000, 'unit_label' => null, 'document_number' => null, 'days' => 0]]]]);
$html = $agreementPage('AP-140', 'pages/imports/import', $ofxData, 'pending');
$common($html, 'AP-140', 'Extrato Bancário (OFX)');
$assert(str_contains($html, 'name="bank_account_id" required') && str_contains($html, 'accept=".ofx"') && !str_contains($html, 'download="modelo-') && str_contains($html, 'Linhas pendentes') && str_contains($html, 'PAG &lt;BOLETO&gt;')
    && str_contains($html, '− R$ 450,00') && str_contains($html, 'R$ 1.200,00') && str_contains($html, '?linha=8#conciliar') && str_contains($html, 'id="conciliar"') && str_contains($html, '/api/v1/bank-statement-lines/7/resolve')
    && substr_count($html, 'name="choice"') === 3 && str_contains($html, 'Elevador &lt;manutenção&gt;') && str_contains($html, '(1 dia(s) de diferença)') && str_contains($html, '(mesmo dia)') && str_contains($html, 'value="ignore"')
    && !str_contains($html, 'value="ignore" checked'), 'AP-140: fila de pendentes e resolver com candidatos ou ignorar');
$html = $agreementPage('AP-140', 'pages/imports/import', ['lineDetail' => ['line' => $ofxData['lineDetail']['line'], 'candidates' => []], 'canResolveLines' => true] + $ofxData);
$assert(str_contains($html, 'Nenhum lançamento pago desta conta') && str_contains($html, 'value="ignore" checked') && str_contains($html, 'lance a conta paga nesta conta bancária'), 'AP-140: sem candidato, ignorar já marcado');
$html = $agreementPage('AP-140', 'pages/imports/import', ['canResolveLines' => false, 'pendingLines' => ['data' => [], 'total' => 0]] + $ofxData);
$assert(!str_contains($html, 'data-line-form') && str_contains($html, 'Sua conta pode ver, mas não resolver') && str_contains($html, 'Nenhuma linha pendente'), 'AP-140: sem permissão não resolve; fila vazia');
$html = $agreementPage('AP-140', 'pages/imports/import', $importData('ofx', ['importDetail' => $importRow(['kind' => 'ofx', 'kind_label' => 'Extrato bancário (OFX)', 'original_name' => 'extrato.ofx',
    'summary' => ['rows' => 3, 'errors' => 0, 'from' => '2026-11-01', 'to' => '2026-11-05', 'credits_cents' => 120000, 'debits_cents' => 45000, 'already' => 0,
        'balance_check' => ['bank_cents' => 500000, 'system_cents' => 480000, 'difference_cents' => 20000, 'matches' => false], 'applied' => ['lines' => 3, 'matched' => 1, 'unmatched' => 2, 'already' => 0]],
    'lines' => [$stmtLine(['status' => 'matched', 'entry_id' => 61, 'note' => null]), $stmtLine(['id' => 8, 'status' => 'unmatched']), $stmtLine(['id' => 9, 'status' => 'ignored', 'note' => 'Tarifa <já lançada>'])]])]), 'ofx-detail');
$assert(str_contains($html, 'O saldo do banco não confere') && str_contains($html, 'diferença R$ 200,00') && str_contains($html, '>Conferida</span>') && str_contains($html, '>Ignorada</span>') && str_contains($html, 'Tarifa &lt;já lançada&gt;')
    && str_contains($html, '?linha=8#conciliar') && str_contains($html, 'Conferidas: 1') && str_contains($html, '01/11/2026 a 05/11/2026'), 'AP-140: detalhe do extrato com saldo e linhas');
$assert($Imp::pages() == ['AP-140' => 'ofx', 'AP-144' => 'entries', 'AP-145' => 'unit_entries', 'AP-146' => 'payables', 'AP-143' => 'fractions', 'AP-142' => 'delinquents', 'AP-044' => 'readings']
        + (isset(Source\Services\Erp\Imports\Imports::KINDS['nfe']) ? ['AP-141' => 'nfe'] : [])
    && $Imp::templateHeader('fractions') === 'unidade;fracao' && $Imp::templateHeader('ofx') === null, 'importações: páginas e modelo');
foreach (array_keys($Imp::pages()) as $importPage) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($importPage, ['importReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($importPage, ['importReady' => true]) === 'pages/imports/import', "{$importPage}: tela própria só com dados");
}
foreach (['AP-026', 'AP-027', 'AP-028', 'AP-029'] as $shortcutPage) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($shortcutPage, ['shortcutReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($shortcutPage, ['shortcutReady' => true]) === $Shortcut::PAGES[$shortcutPage], "{$shortcutPage}: tela própria só com dados");
}

// Leituras do mês (AP-042, ADR 0045 e 0047) com dados reais.
$mrReading = static fn (array $over = []): array => $over + ['id' => 1, 'condominium_id' => 1, 'meter_id' => 1, 'kind' => 'agua', 'meter_number' => 'A-1', 'unit_id' => 9, 'unit_label' => 'Apto 101',
    'competence' => '2026-11', 'read_on' => '2026-11-05', 'previous_reading' => 100.0, 'reading' => 112.5, 'consumption' => 12.5, 'amount_cents' => 8750, 'tariff_valid_from' => '2026-01-01', 'entry_id' => null, 'billed' => false];
$mrMeters = [['id' => 1, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 9, 'number' => 'A-1', 'initial_reading' => 0.0],
    ['id' => 2, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 10, 'number' => 'A-<2>', 'initial_reading' => 50.0],
    ['id' => 3, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 11, 'number' => 'A-3', 'initial_reading' => 0.0],
    ['id' => 4, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'unit_id' => 12, 'number' => 'A-4', 'initial_reading' => 0.0]];
$mrSheet = Source\Controllers\Erp\Connect\Panel::readingSheet($mrMeters, [9 => 'Apto 101', 10 => 'Apto <102>', 11 => 'Apto 103', 12 => 'Apto 104'], [
    $mrReading(), $mrReading(['id' => 2, 'meter_id' => 3, 'unit_label' => 'Apto 103', 'entry_id' => 55, 'billed' => true, 'amount_cents' => 4000]),
    $mrReading(['id' => 3, 'meter_id' => 4, 'unit_label' => 'Apto 104', 'tariff_valid_from' => null, 'amount_cents' => 0]),
    $mrReading(['id' => 4, 'meter_id' => 2, 'competence' => '2026-10', 'reading' => 77.25]),
], '2026-11');
$mrBy = array_column($mrSheet, null, 'meter_id');
$assert(array_column($mrSheet, 'unit_label') === ['Apto 101', 'Apto 103', 'Apto 104', 'Apto <102>'] && $mrBy[2]['previous'] === 77.25 && $mrBy[2]['reading'] === null && $mrBy[1]['previous'] === 100.0 && $mrBy[3]['reading']['billed'] === true, 'AP-042: folha com a leitura anterior de cada relógio');
$mrPage = static fn (array $over = []): array => $over + ['meterSheet' => $mrSheet, 'meterCompetence' => '2026-11', 'meterKind' => 'agua', 'canManageReadings' => true];
$html = $agreementPage('AP-042', 'pages/operational/meter-readings', $mrPage(), 'manage');
$common($html, 'AP-042', 'Leituras');
$assert(str_contains($html, 'data-erp-meter-readings data-api="https://' . $smokeHost . '/api/v1/meter-readings"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, 'data-competence="2026-11" data-kind="agua"')
    && substr_count($html, 'name="reading"') === 3 && str_contains($html, 'Apto &lt;102&gt;') && str_contains($html, 'A-&lt;2&gt;') && str_contains($html, '12,500 m³') && str_contains($html, 'R$ 87,50')
    && str_contains($html, 'Cobrada') && str_contains($html, 'Sem tarifa') && str_contains($html, '1 leitura(s) sem tarifa vigente') && str_contains($html, 'Faturar 2 unidade(s)') && str_contains($html, 'Escolha um condomínio na barra superior para faturar'), 'AP-042: folha com leituras, cobrada travada, sem tarifa e faturar (a sem tarifa entra pela divisão da conta, ADR 0787)');
$assert(substr_count($html, 'erp-meter-kind erp-meter-kind--agua') === 4, 'AP-042: gota da água na frente de cada unidade');
foreach (['gas' => 'erp-meter-kind--gas', 'energia' => 'erp-meter-kind--energia'] as $mrKind => $mrClass) {
    $mrHtml = $agreementPage('AP-042', 'pages/operational/meter-readings', $mrPage(['meterKind' => $mrKind]), 'manage');
    $assert(substr_count($mrHtml, $mrClass) === 4 && !str_contains($mrHtml, 'erp-meter-kind--agua'), "AP-042: ícone do {$mrKind} na frente de cada unidade");
}
$html = $agreementPage('AP-042', 'pages/operational/meter-readings', $mrPage(['canManageReadings' => false]));
$assert(!str_contains($html, 'name="reading"') && !str_contains($html, 'data-meter-bill') && !str_contains($html, 'Salvar leituras') && str_contains($html, '112,500'), 'AP-042: sem erp.meter_readings.manage só consulta');
$html = $agreementPage('AP-042', 'pages/operational/meter-readings', $mrPage(['meterSheet' => [], 'meterKind' => 'energia']));
$assert(str_contains($html, 'Nenhum relógio de energia ativo') && str_contains($html, '0,000 kWh'), 'AP-042: sem relógios do tipo');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-042', ['meterSheet' => null]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-042', ['meterSheet' => []]) === 'pages/operational/meter-readings', 'AP-042: sem permissão segue a demonstração');

// Disco Virtual (AP-122, ADR 0047, 0049 e 0782) com dados reais.
$diskRow = static fn (array $over = []): array => $over + ['id' => 7, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'folder' => 'atas', 'folder_label' => 'Atas',
    'title' => 'Ata <AGO> 2026', 'original_name' => 'ata-ago.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1572864, 'sha256' => str_repeat('a', 64), 'uploaded_at' => '2026-11-09 10:00:00',
    'shared_with_residents' => true, 'visible_to' => ['sindico', 'owner']];
$diskData = static fn (array $over = []): array => $over + ['diskFiles' => ['data' => [$diskRow(), $diskRow(['id' => 8, 'folder' => 'plantas', 'folder_label' => 'Plantas', 'title' => 'Planta', 'original_name' => 'planta.png', 'mime' => 'image/png', 'size_bytes' => 900, 'shared_with_residents' => false, 'visible_to' => []])], 'total' => 2, 'page' => 1, 'per_page' => 50, 'pages' => 1],
    'diskFolder' => null, 'diskQuery' => '', 'diskCondominiums' => [['id' => 1, 'name' => 'Residencial Aurora'], ['id' => 2, 'name' => 'Vila <Sol>']], 'canManageFiles' => true,
    'diskSummary' => ['folders' => ['atas' => ['label' => 'Atas', 'count' => 1, 'bytes' => 1572864], 'plantas' => ['label' => 'Plantas', 'count' => 1, 'bytes' => 900]], 'count' => 2, 'bytes' => 1573764]];
$html = $agreementPage('AP-122', 'pages/documents/virtual-disk', $diskData(), 'manage');
$common($html, 'AP-122', 'Disco Virtual');
$assert(str_contains($html, 'data-erp-virtual-disk data-api="https://' . $smokeHost . '/api/v1/documents"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, 'data-disk-upload')
    && str_contains($html, 'Vila &lt;Sol&gt;') && str_contains($html, 'Ata &lt;AGO&gt; 2026') && str_contains($html, '1,5 MB') && str_contains($html, '900 B') && str_contains($html, '/api/v1/documents/7/download')
    && substr_count($html, 'data-disk-delete="') === 2 && str_contains($html, '<th>Pasta</th>') && str_contains($html, 'aria-current="page"'), 'AP-122: enviar, lista com baixar e excluir');
$assert(str_contains($html, 'data-disk-upload-open') && str_contains($html, 'id="disk-upload"') && str_contains($html, 'id="disk-audience"') && substr_count($html, 'role="switch" name="visible_to"') === 10
    && str_contains($html, '>Síndico</span><span class="erp-disk-tag">Proprietários<') && str_contains($html, 'Só a equipe') && str_contains($html, 'data-visible="sindico,owner"')
    && str_contains($html, 'aria-label="Baixar: Ata &lt;AGO&gt; 2026"') && str_contains($html, 'aria-label="Quem vê no app: Planta"') && str_contains($html, 'Prestação de contas')
    && !str_contains($html, '>Notas fiscais<') && str_contains($html, '1 item · 1,5 MB') && str_contains($html, '2 itens'), 'AP-122: janela Enviar, chavinhas de quem vê, cartões das pastas e ações só com ícone (ADR 0782)');
$html = $agreementPage('AP-122', 'pages/documents/virtual-disk', $diskData(['canManageFiles' => false, 'diskFolder' => 'atas', 'diskQuery' => 'ata']));
$assert(!str_contains($html, 'data-disk-upload') && !str_contains($html, 'data-disk-delete') && str_contains($html, '/api/v1/documents/7/download') && !str_contains($html, '<th>Pasta</th>') && str_contains($html, 'com "ata"') && str_contains($html, 'name="pasta" value="atas"'), 'AP-122: sem erp.documents.manage só consulta e baixa');
$html = $agreementPage('AP-122', 'pages/documents/virtual-disk', $diskData(['diskFiles' => ['data' => [], 'total' => 0, 'page' => 1, 'per_page' => 50, 'pages' => 0]]));
$assert(str_contains($html, 'Pasta vazia'), 'AP-122: pasta vazia');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-122', ['diskFiles' => null]) === null && Source\Controllers\Erp\Connect\Panel::fileSize(1023) === '1023 B' && Source\Controllers\Erp\Connect\Panel::fileSize(1536) === '1,5 KB', 'AP-122: sem permissão segue a demonstração; tamanhos legíveis');

// Anexo do Disco Virtual nos cadastros AP-126 a 129 (ADR 0050 e 0052): formulário com o seletor.
$attachForm = static fn (array $attachment, array $values = []): string => $render('pages/registry/form', $layoutData->invoke($panel, $user, 'AP-127', [
    'title' => 'Nova cópia de cheque', 'definition' => Source\Services\Erp\Registry\Definitions::get('check_copies'), 'recordId' => null,
    'values' => $values + ['condominium_id' => 1], 'errors' => [], 'history' => [], 'condominiums' => [['id' => 1, 'name' => 'Residencial Aurora'], ['id' => 2, 'name' => 'Vila Sol']],
    'units' => [], 'refs' => [], 'canManage' => true,
    'registryAttachment' => $attachment + ['field' => 'document_id', 'file' => null, 'canBrowse' => true, 'canUpload' => true],
], 'Nova cópia de cheque'));
$html = $attachForm(['file' => ['id' => 12, 'title' => 'Cheque <123>', 'original_name' => 'cheque.jpg']], ['document_id' => 12]);
$save('page-ap-127-attach', $html);
$assert(str_contains($html, 'data-erp-attachment data-api="https://' . $smokeHost . '/api/v1/documents"') && str_contains($html, 'Cheque &lt;123&gt;') && str_contains($html, '/api/v1/documents/12/download')
    && str_contains($html, 'data-attachment-send') && str_contains($html, '<label for="f-document_id-pick">') && substr_count($html, 'data-erp-attachment ') === 1, 'AP-127: anexo com seletor e envio do Disco Virtual');
$html = $attachForm(['canBrowse' => false, 'canUpload' => false]);
$assert(!str_contains($html, 'data-attachment-open') && str_contains($html, 'Nenhum arquivo anexado'), 'AP-127: sem acesso ao Disco Virtual não oferece escolher');

// Agendamentos Pendentes (AP-114, ADR 0051 e 0070): reservas aguardando aprovação.
$pendingRow = static fn (array $over = []): array => $over + ['id' => 31, 'condominium_id' => 1, 'condominium_name' => 'Residencial Aurora', 'common_area_id' => 4, 'unit_id' => 9,
    'resident_name' => 'Ana <Souza>', 'reserved_on' => '2026-11-14', 'starts_time' => '14:00', 'ends_time' => '18:00', 'fee_cents' => 15000, 'notes' => null, 'status' => 'active'];
$pendingData = static fn (array $over = []): array => $over + ['pendingReservations' => ['data' => [$pendingRow(), $pendingRow(['id' => 32, 'starts_time' => null, 'ends_time' => null, 'fee_cents' => null, 'common_area_id' => 99])], 'total' => 2, 'page' => 1, 'per_page' => 50, 'pages' => 1],
    'pendingAreas' => [4 => 'Salão de festas'], 'pendingUnits' => [9 => 'Bloco A 101'], 'canDecideReservations' => true, 'flash' => null];
$html = $agreementPage('AP-114', 'pages/operational/pending-reservations', $pendingData(), 'manage');
$common($html, 'AP-114', 'Agendamentos Pendentes');
$assert(str_contains($html, 'Salão de festas') && str_contains($html, 'Área nº 99') && str_contains($html, 'Bloco A 101') && str_contains($html, 'Ana &lt;Souza&gt;') && str_contains($html, '14:00 às 18:00')
    && str_contains($html, 'Dia inteiro') && str_contains($html, 'R$ 150,00') && str_contains($html, '/operacional/agendamentos-pendentes/31/confirmar') && str_contains($html, '/operacional/agendamentos-pendentes/32/recusar')
    && substr_count($html, 'data-erp-confirm=') === 2 && str_contains($html, '/operacional/reservas-areas-comuns/31') && str_contains($html, 'sábado'), 'AP-114: pendentes com confirmar e recusar');
$html = $agreementPage('AP-114', 'pages/operational/pending-reservations', $pendingData(['canDecideReservations' => false]));
$assert(!str_contains($html, '/confirmar') && !str_contains($html, '/recusar') && str_contains($html, '/operacional/reservas-areas-comuns/31'), 'AP-114: sem manage só consulta');
$html = $agreementPage('AP-114', 'pages/operational/pending-reservations', $pendingData(['pendingReservations' => ['data' => [], 'total' => 0, 'page' => 1, 'per_page' => 50, 'pages' => 0]]));
$assert(str_contains($html, 'Nenhuma reserva pendente'), 'AP-114: sem pendentes');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-114', ['pendingReservations' => null]) === null, 'AP-114: sem dados segue a demonstração');

// Integrações (AP-171, ADR 0161): só leitura, com o bloco do antivírus.
$integrationData = static fn (array $av): array => ['integrations' => [
    'bank' => ['adapters' => [['adapter' => 'sandbox', 'available' => true, 'production' => false]], 'note' => 'Banco real só depois de homologação.'],
    'mail' => ['mode' => 'sandbox', 'sandbox_inbox_configured' => true, 'reaches_residents' => false],
    'price_indexes' => [['code' => 'IPCA', 'last_competence' => '2026-10', 'state' => 'ok'], ['code' => 'IGPM', 'last_competence' => null, 'state' => 'missing']],
    'outbox' => ['pending' => 3, 'failed' => 1],
    'antivirus' => $av,
]];
$html = $agreementPage('AP-171', 'pages/settings/integrations', $integrationData(Source\Services\Erp\IntegrationStatus::antivirus('off', false, ['clean' => 2, 'unscanned' => 7, 'error' => 1])), 'antivirus');
$common($html, 'AP-171', 'Integrações');
$assert(str_contains($html, 'data-integrations-antivirus') && str_contains($html, 'Antivírus desligado') && str_contains($html, '8 arquivo(s) aguardando reverificação')
    && substr_count($html, 'data-scan-status=') === 4 && str_contains($html, 'Nunca carregado') && str_contains($html, '/configuracoes/fila-de-avisos'), 'AP-171: antivírus, índices e fila');
$html = $agreementPage('AP-171', 'pages/settings/integrations', $integrationData(Source\Services\Erp\IntegrationStatus::antivirus('enforce', false, [])));
$assert(str_contains($html, 'Antivírus ligado sem endereço configurado'), 'AP-171: ligado sem antivírus configurado avisa');
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-171', ['integrations' => null]) === null && Source\Controllers\Erp\Connect\Panel::pagePermissions()['AP-171'] === 'erp.settings.view', 'AP-171: sem dados segue a demonstração; exige erp.settings.view');

// Ocorrência (AP-112): chamado no Help Desk no formulário.
$occurrenceForm = static fn (array $values, bool $canManage = true): string => $render('pages/registry/form', $layoutData->invoke($panel, $user, 'AP-112', [
    'title' => 'Vazamento', 'definition' => Source\Services\Erp\Registry\Definitions::get('occurrences'), 'recordId' => 5,
    'values' => $values + ['id' => 5, 'condominium_id' => 1, 'subject' => 'Vazamento', 'priority' => 'alta', 'occurred_on' => '2026-11-08', 'description' => 'Vazamento na garagem', 'status' => 'active'],
    'errors' => [], 'history' => [], 'condominiums' => [['id' => 1, 'name' => 'Residencial Aurora']], 'units' => [], 'refs' => [], 'canManage' => $canManage,
    'registryAttachment' => null, 'occurrenceTicket' => Source\Controllers\Erp\Connect\Registry::ticketData(5, $values, $canManage),
], 'Vazamento'));
$html = $occurrenceForm(['ticket_id' => null]);
$save('page-ap-112-ticket', $html);
$assert(str_contains($html, 'data-erp-occurrence-ticket data-api="https://' . $smokeHost . '/api/v1/occurrences/5/ticket"') && str_contains($html, 'data-ticket-open') && str_contains($html, 'Operacional · Ocorrências'), 'AP-112: abrir chamado no Help Desk');
$html = $occurrenceForm(['ticket_id' => '77']);
$assert(!str_contains($html, 'data-ticket-open') && str_contains($html, 'nº 77') && str_contains($html, '/operacional/chamados/77'), 'AP-112: chamado aberto com link');
$html = $occurrenceForm(['ticket_id' => null], false);
$assert(!str_contains($html, 'data-ticket-open') && str_contains($html, 'Nenhum chamado aberto'), 'AP-112: sem manage não abre chamado');

// Dashboard com cards e alertas reais (ADR 0053 e 0070).
$operationalCards = ['maintenances_late' => 2, 'maintenances_week' => 1, 'insurances_renewal' => 0, 'insurances_expired' => 1, 'contracts_renewal' => 0, 'contracts_expired' => 0,
    'reservations_pending' => 3, 'occurrences_open' => 4, 'deliveries_waiting' => 0, 'receivables_overdue_cents' => 1234567, 'receivables_week_cents' => 50000, 'payables_week_cents' => 0, 'waitlist_to_call' => 1];
$operationalAlerts = [['kind' => 'maintenances_late', 'severity' => 'danger', 'count' => 2, 'message' => 'Manutenções atrasadas', 'route' => '/operacional/manutencoes'],
    ['kind' => 'reservations_pending', 'severity' => 'info', 'count' => 3, 'message' => 'Reservas <aguardando> aprovação', 'route' => '/operacional/agendamentos-pendentes']];
$data = $layoutData->invoke($panel, $user, 'AP-001', ['operational' => ['as_of' => '2026-11-09', 'condominium_id' => null, 'cards' => $operationalCards, 'alerts' => $operationalAlerts]]);
$html = $render('pages/dashboard/index', $data);
$save('dashboard-real', $html);
$assert(str_contains($html, 'data-erp-dashboard-real') && str_contains($html, 'R$ 12.345,67') && str_contains($html, 'Vence em 7 dias: R$ 500,00') && str_contains($html, '1 prevista para os próximos 7 dias')
    && str_contains($html, '3 reservas aguardando aprovação') && !str_contains($html, 'R$ 1.284.530') && str_contains($html, 'Reservas &lt;aguardando&gt; aprovação')
    && str_contains($html, '/operacional/agendamentos-pendentes') && substr_count($html, 'Alertas</h2>') === 1, 'dashboard: cards e alertas reais no lugar da demonstração');
putenv('ERP_DEMO_DATA=false');
$data = $layoutData->invoke($panel, $user, 'AP-001', ['operational' => ['as_of' => '2026-11-09', 'condominium_id' => null, 'cards' => $operationalCards, 'alerts' => []]]);
$html = $render('pages/dashboard/index', $data);
$assert(str_contains($html, 'data-erp-dashboard-real') && str_contains($html, 'Nada pendente') && !str_contains($html, 'Indicadores ainda indisponíveis'), 'dashboard: sem demonstração mostra os dados reais');
putenv('ERP_DEMO_DATA=true');

// Relatórios com serviço e API numa tela única (ADR 0143): cada página com uma linha de exemplo.
$RS = Source\Controllers\Erp\Connect\ReportScreens::class;
$rsSample = static function (array $columns) use ($RS): array {
    $row = ['level' => 2, 'analytic' => true];
    foreach ($columns as [, $field, $type]) {
        $value = match (true) {
            in_array($type, ['money', 'signed'], true) => -123456,
            $type === 'date' => '2026-10-05',
            $type === 'datetime' => '2026-10-05 14:30:00',
            in_array($type, ['int', 'days'], true) => 7,
            $type === 'number' => 12.5,
            $type === 'percent' => 3.5,
            $type === 'bool' => true,
            str_starts_with($type, 'label:') => (string)array_key_first($RS::LABELS[substr($type, 6)]),
            default => 'Valor <' . $field . '>',
        };
        if (str_contains($field, '.')) {
            [$a, $b] = explode('.', $field, 2);
            $row[$a][(int)$b] = $value;
        } else {
            $row[$field] = $value;
        }
    }
    return $row;
};
$rsData = static function (string $id, array $rows, array $over = []) use ($RS): array {
    $filters = $RS::filters($id, [], '2026-11-10');
    return $over + ['reportReady' => true, 'reportPage' => $RS::PAGES[$id], 'reportFilters' => $filters, 'reportError' => null, 'reportNotice' => null,
        'report' => ['rows' => $rows, 'totals' => ['amount_cents' => -123456]], 'reportRows' => $rows, 'reportCsv' => $RS::csvUrl($id, $filters, 1), 'reportNeedsCondo' => false,
        'reportOptions' => ['bank_account' => [['id' => 3, 'label' => 'Corrente <Itaú>']], 'unit' => [['id' => 5, 'label' => 'Apto 101']]]];
};
$assert(count($RS::PAGES) === 41, 'relatórios: 41 páginas na tela única (ADR 0751: CN-020 a CN-022; ADR 0755: CN-023)');
foreach ($RS::PAGES as $rsPage => $rsDef) {
    $assert(isset($catalog['pages'][$rsPage]), "{$rsPage}: está no catálogo");
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($rsPage, ['reportReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($rsPage, ['reportReady' => true]) === 'pages/reports/report', "{$rsPage}: tela própria só com dados");
    $assert(Source\Controllers\Erp\Connect\Panel::pagePermissions()[$rsPage] === $rsDef['perms'][0], "{$rsPage}: permissão do menu igual à da API");
    $html = $agreementPage($rsPage, 'pages/reports/report', $rsData($rsPage, [$rsSample($rsDef['columns'])]), 'real');
    $common($html, $rsPage, $catalog['pages'][$rsPage]['name']);
    $assert(str_contains($html, 'erp-report-table') && substr_count($html, '<th scope="col"') === count($rsDef['columns']) && str_contains($html, '/api/v1/reports/' . $rsDef['api'] . '?format=csv')
        && str_contains($html, '/api/v1/reports/' . $rsDef['api'] . '?format=pdf') && str_contains($html, '/api/v1/reports/' . $rsDef['api'] . '?format=xlsx') && str_contains($html, '&amp;title=')
        && !str_contains($html, 'Valor <') && !str_contains($html, 'Interface proposta'), "{$rsPage}: tabela real, escapada, com CSV da API");
}
$html = $agreementPage('AP-052', 'pages/reports/report', $rsData('AP-052', [$rsSample($RS::PAGES['AP-052']['columns'])]));
$assert(str_contains($html, '−R$ 1.234,56') && str_contains($html, 'name="de" value="2026-01"') && str_contains($html, 'type="month"') && str_contains($html, 'view=accounts') && str_contains($html, 'erp-kpi'), 'AP-052: competências, valores e totais');
// Ocultar unidade (ADR 0314): sem a coluna na tela e no download; caixa só nos demonstrativos.
$hideF = $RS::filters('AP-069', ['ocultar_unidade' => '1'], '2026-11-10');
$html = $agreementPage('AP-069', 'pages/reports/report', $rsData('AP-069', [$rsSample($RS::PAGES['AP-069']['columns'])], ['reportFilters' => $hideF, 'reportCsv' => $RS::csvUrl('AP-069', $hideF, 1)]));
$assert(str_contains($html, 'name="ocultar_unidade" value="1" checked') && !str_contains($html, '<th scope="col">Unidade</th>') && str_contains($html, 'hide_unit=1')
    && substr_count($html, '<th scope="col"') === count($RS::PAGES['AP-069']['columns']) - 1, 'AP-069: ocultar unidade (ADR 0314)');
$assert(!str_contains($agreementPage('AP-086', 'pages/reports/report', $rsData('AP-086', [$rsSample($RS::PAGES['AP-086']['columns'])])), 'name="ocultar_unidade"'), 'AP-086: lista de unidades sem ocultar unidade');
$html = $agreementPage('AP-080', 'pages/reports/report', $rsData('AP-080', [['analytic' => false] + $rsSample($RS::PAGES['AP-080']['columns'])], ['report' => ['rows' => [], 'totals' => ['revenue_months_cents' => array_fill(0, 12, 1000), 'expense_months_cents' => array_fill(0, 12, 400), 'result_months_cents' => array_fill(0, 12, 600), 'revenue_cents' => 12000, 'expense_cents' => 4800, 'result_cents' => 7200]]]));
$assert(str_contains($html, 'Total de receitas') && str_contains($html, 'R$ 72,00') && str_contains($html, 'erp-report-synthetic') && str_contains($html, 'name="ano" value="2026"') && str_contains($html, 'year=2026&amp;basis=competence'), 'AP-080: balancete anual com meses, rodapé e base');
$html = $agreementPage('AP-062', 'pages/reports/report', $rsData('AP-062', [], ['reportNeedsCondo' => true]));
$assert(str_contains($html, 'Escolha um condomínio') && !str_contains($html, 'erp-report-table') && !str_contains($html, 'Exportar CSV'), 'AP-062: rateio pede o condomínio');
$html = $agreementPage('AP-062', 'pages/reports/report', $rsData('AP-062', [], ['reportNotice' => 'Há unidades sem fração ideal: o rateio não é calculado. Unidades sem fração: Apto <9>.']));
$assert(str_contains($html, 'Rateio não calculado') && str_contains($html, 'Apto &lt;9&gt;') && str_contains($html, 'Nada neste filtro'), 'AP-062: rateio bloqueado por fração');
$html = $agreementPage('AP-097', 'pages/reports/report', $rsData('AP-097', [], ['reportError' => 'Este relatório exige acesso a todos os condomínios.']));
$assert(str_contains($html, 'exige acesso a todos') && !str_contains($html, 'Exportar CSV') && str_contains($html, 'name="acao"'), 'AP-097: logs sem acesso global');
$html = $agreementPage('AP-056', 'pages/reports/report', $rsData('AP-056', [$rsSample($RS::PAGES['AP-056']['columns'])], ['reportFilters' => ['conta' => 3] + $RS::filters('AP-056', [], '2026-11-10')]));
$assert(str_contains($html, '<option value="3" selected>Corrente &lt;Itaú&gt;</option>'), 'AP-056: escolhe a conta bancária');
$f = $RS::filters('AP-068', ['de' => '2026-13', 'ate' => '2026-05', 'natureza' => 'x', 'situacao' => 'overdue'], '2026-11-10');
$assert($f['de'] === '2026-01' && $f['ate'] === '2026-05' && $f['natureza'] === '' && $f['situacao'] === 'overdue', 'relatórios: filtros inválidos voltam ao padrão');
$assert($RS::csvUrl('AP-063', $RS::filters('AP-063', [], '2026-01-15'), 4) === '/api/v1/reports/apportionment?format=csv&condominium_id=4&view=compare&competence=2026-01&compare_with=2025-12', 'relatórios: CSV do rateio comparativo');
$assert($RS::csvUrl('AP-089', $RS::filters('AP-089', [], '2026-11-10'), null) === '/api/v1/reports/condominiums?format=csv', 'relatórios: CSV sem filtros');
// Relatórios que faltavam (ADR 0751): protocolo com assunto e espaços para assinar; unidades com filtro de vazias.
$protF = $RS::filters('CN-021', ['assunto' => 'Convite da <b>assembleia</b>', 'protocolo' => 'tenant'], '2026-11-10');
$html = $agreementPage('CN-021', 'pages/reports/report', $rsData('CN-021', [$rsSample($RS::PAGES['CN-021']['columns'])], ['reportFilters' => $protF, 'reportCsv' => $RS::csvUrl('CN-021', $protF, 1)]));
$assert(str_contains($html, 'name="assunto"') && str_contains($html, 'Assunto: Convite da assembleia') && str_contains($html, '____/____/______')
    && str_contains($html, '<option value="tenant" selected>Só inquilinos</option>') && str_contains($html, 'relationship=tenant'), 'CN-021: assunto, quem assina e espaços em branco');
$html = $agreementPage('CN-021', 'pages/reports/report', $rsData('CN-021', [], ['reportNeedsCondo' => true]));
$assert(str_contains($html, 'Escolha um condomínio'), 'CN-021: pede o condomínio');
// Comparativo mês a mês (ADR 0755): uma coluna por mês da faixa, Total e Média; título do bloco sem valores.
$cmpCols = $RS::monthlyColumns(['2026-01', '2026-02', '2026-03']);
$cmpRows = Source\Services\Erp\ManagementReports::monthlyRows(['2026-01', '2026-02', '2026-03'], [['code' => '2.10', 'name' => 'Copasa <água>', 'nature' => 'despesa', 'month' => '2026-02', 'cents' => 45000]],
    ['3' => ['name' => 'Inter conta corrente', 'opening' => [100000, 100000, 55000], 'closing' => [100000, 55000, 55000]]]);
$html = $agreementPage('CN-023', 'pages/reports/report', $rsData('CN-023', $cmpRows, ['reportPage' => ['columns' => $cmpCols] + $RS::PAGES['CN-023']]));
$assert(substr_count($html, '<th scope="col"') === 6 && str_contains($html, '<th scope="col" class="is-num">02/26</th>') && str_contains($html, '<th scope="col" class="is-num">Média</th>')
    && str_contains($html, 'Copasa &lt;água&gt;') && str_contains($html, 'R$ 450,00') && str_contains($html, 'R$ 150,00') && str_contains($html, '(=) Saldo atual') && str_contains($html, 'erp-report-synthetic'),
    'CN-023: meses da faixa, total, média e blocos');
$html = $agreementPage('AP-086', 'pages/reports/report', $rsData('AP-086', [$rsSample($RS::PAGES['AP-086']['columns'])], ['reportFilters' => $RS::filters('AP-086', ['inquilino' => 'sem'], '2026-11-10')]));
$assert(str_contains($html, '<option value="sem" selected>Sem inquilino (vazias)</option>') && str_contains($html, '<th scope="col">Proprietário</th>'), 'AP-086: proprietário, inquilino e salas vazias');

// Configurações com serviço e API (ADR 0144): parâmetros por página, saldo inicial e previsão orçamentária.
$SS = Source\Controllers\Erp\Connect\SettingsScreens::class;
$ssSetting = static fn (array $over): array => $over + ['key' => 'x.y', 'label' => 'Rótulo <x>', 'type' => 'text', 'scope' => 'condominium', 'options' => null, 'min' => null, 'max' => null,
    'default' => '', 'value' => '', 'source' => 'code', 'editable_here' => true];
$ssData = static fn (string $id, array $over = []): array => $over + ['settingsReady' => true, 'settingsKind' => $SS::PAGES[$id], 'settingsContext' => 1, 'settingsError' => null,
    'settingsNeedsCondo' => false, 'canManageSettings' => true, 'canEditDefault' => true];
foreach ($SS::PAGES as $ssPage => $ssKind) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($ssPage, ['settingsReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($ssPage, ['settingsReady' => true]) === $SS::template($ssPage), "{$ssPage}: tela própria só com dados");
    $assert(Source\Controllers\Erp\Connect\Panel::pagePermissions()[$ssPage] === 'erp.settings.view', "{$ssPage}: permissão do menu");
}
$html = $agreementPage('AP-159', 'pages/settings/parameters', $ssData('AP-159', ['settingsGroup' => ['page' => 'AP-159', 'group' => 'Alertas', 'settings' => [
    $ssSetting(['key' => 'alerts.overdue_days', 'type' => 'int', 'min' => 1, 'max' => 365, 'value' => 45, 'default' => 30, 'source' => 'condominium']),
    $ssSetting(['key' => 'alerts.low_balance_cents', 'type' => 'money', 'value' => 150000, 'default' => 0, 'source' => 'connect']),
    $ssSetting(['key' => 'statement.group_by', 'type' => 'enum', 'options' => ['chart' => 'Conta do plano', 'cost_center' => 'Centro <de> custo'], 'value' => 'cost_center', 'default' => 'chart']),
    $ssSetting(['key' => 'app.notices_enabled', 'type' => 'bool', 'value' => false, 'default' => true]),
    $ssSetting(['key' => 'admin.support_email', 'type' => 'email', 'scope' => 'global', 'editable_here' => false]),
]]]), 'real');
$common($html, 'AP-159', 'Alertas');
$assert(substr_count($html, 'data-setting-form') === 5 && str_contains($html, 'data-erp-settings') && str_contains($html, '/api/v1/settings') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html)
    && str_contains($html, 'value="45"') && str_contains($html, 'min="1"') && str_contains($html, 'value="1500,00"') && str_contains($html, '<option value="cost_center" selected>Centro &lt;de&gt; custo</option>')
    && str_contains($html, '<option value="0" selected>Não</option>') && substr_count($html, 'data-setting-reset') === 1 && str_contains($html, 'Próprio do condomínio') && str_contains($html, 'Rótulo &lt;x&gt;')
    && str_contains($html, 'ajuste com "Todos os condomínios"') && !str_contains($html, 'Interface proposta'), 'AP-159: parâmetros reais, origem, salvar e voltar ao padrão');
$html = $agreementPage('AP-166', 'pages/settings/parameters', $ssData('AP-166', ['settingsContext' => null, 'canEditDefault' => false, 'settingsGroup' => ['page' => 'AP-166', 'group' => 'Parâmetros',
    'settings' => [$ssSetting(['key' => 'params.report_max_rows', 'type' => 'int', 'scope' => 'global', 'value' => 5000])]]]));
$assert(str_contains($html, 'só muda com acesso a todos') && str_contains($html, ' disabled') && !str_contains($html, '>Salvar</button>'), 'AP-166: padrão da Connect sem acesso global fica só leitura');
$html = $agreementPage('AP-162', 'pages/settings/openings', $ssData('AP-162', ['openings' => ['condominium_id' => 1, 'total_cents' => -5000, 'rows' => [['cost_center_id' => 2, 'code' => '01', 'name' => 'Obras <A>',
    'opened_on' => '2026-01-01', 'amount_cents' => -5000, 'notes' => null, 'updated_at' => '2026-11-09 10:00:00']]], 'costCenters' => [['id' => 2, 'label' => '01 Obras <A>']]]), 'real');
$common($html, 'AP-162', 'Saldo inicial (centro de custo)');
$assert(str_contains($html, 'data-opening-form') && str_contains($html, '/api/v1/cost-center-openings') && str_contains($html, '−R$ 50,00') && str_contains($html, 'Obras &lt;A&gt;') && str_contains($html, '<option value="2">01 Obras &lt;A&gt;</option>'), 'AP-162: saldos e formulário');
$html = $agreementPage('AP-162', 'pages/settings/openings', $ssData('AP-162', ['settingsNeedsCondo' => true, 'settingsContext' => null]));
$assert(str_contains($html, 'Escolha um condomínio') && !str_contains($html, 'data-opening-form'), 'AP-162: pede o condomínio');
$html = $agreementPage('AP-163', 'pages/settings/budget', $ssData('AP-163', ['budgetYear' => 2026, 'budgetAccounts' => [['id' => 7, 'label' => '2.01 Limpeza (despesa)']], 'budget' => ['condominium_id' => 1, 'year' => 2026,
    'rows' => [['chart_account_id' => 7, 'code' => '2.01', 'name' => 'Limpeza', 'nature' => 'despesa', 'budget' => array_fill(1, 12, 10000), 'actual' => array_fill(1, 12, 0), 'budget_total' => 120000, 'actual_total' => 90000, 'difference_cents' => -30000, 'percent' => -25.0]]]]), 'real');
$common($html, 'AP-163', 'Previsão Orçamentária');
$assert(substr_count($html, 'name="month"') === 12 && str_contains($html, 'data-budget-edit="7"') && str_contains($html, '100,00') && str_contains($html, 'R$ 1.200,00') && str_contains($html, '-25,00%') && str_contains($html, 'name="ano" min="2000"') && str_contains($html, 'value="2026"'), 'AP-163: previsão com 12 meses e edição');
$assert($SS::year('1999', 2026) === 2026 && $SS::year('2031', 2026) === 2031 && $SS::year('2032', 2026) === 2026, 'configurações: ano do filtro');

// Assembleias com dados reais (ADR 0145): AP-018 gestão, AP-017 votação, AP-088 presenças e AP-092 parecer.
$AS = Source\Controllers\Erp\Connect\AssemblyScreens::class;
$asRow = static fn (array $over = []): array => $over + ['id' => 9, 'condominium_id' => 1, 'condominium_name' => 'Residencial <Teste>', 'kind' => 'ordinaria', 'mode' => 'virtual',
    'title' => 'AGO <2026>', 'location' => 'https://sala.exemplo/abc', 'first_call_at' => '2026-12-01 19:00:00', 'second_call_at' => '2026-12-01 19:30:00', 'status' => 'open',
    'announcement_id' => 3, 'convened_at' => '2026-11-10 10:00:00', 'opened_at' => '2026-12-01 19:05:00', 'closed_at' => null, 'cancel_reason' => null];
$asItem = static fn (array $over = []): array => $over + ['id' => 31, 'position' => 1, 'title' => 'Aprovar contas <2025>', 'description' => 'Balancete anual', 'vote_basis' => 'fraction',
    'quorum' => 'simple', 'status' => 'pending', 'result' => null, 'decided_at' => null];
$asDetail = static fn (array $over = [], array $items = []): array => $asRow($over) + ['items' => $items ?: [$asItem()], 'attendance' => ['units' => 3, 'proxies' => 1, 'without_vote' => 1],
    'minutes' => null, 'minutes_sha256' => null];
$asData = static fn (string $kind, array $over = []): array => $over + ['assemblyReady' => true, 'assemblyKind' => $kind, 'assemblyContext' => 1, 'assemblyError' => null,
    'canManageAssembly' => true, 'canConvene' => true, 'assemblies' => ['data' => [$asRow(), $asRow(['id' => 8, 'status' => 'closed', 'title' => 'AGE obra'])], 'total' => 2],
    'assemblyDetail' => null, 'assemblyReport' => null, 'assemblyUnits' => [], 'assemblyVoters' => [], 'assemblyDocuments' => []];
foreach ($AS::PAGES as $asPage => $asKind) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($asPage, ['assemblyReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($asPage, ['assemblyReady' => true]) === 'pages/assemblies/assembly', "{$asPage}: tela própria só com dados");
    $assert(Source\Controllers\Erp\Connect\Panel::pagePermissions()[$asPage] === 'erp.assemblies.view', "{$asPage}: permissão do menu");
}
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage'), 'real');
$common($html, 'AP-018', 'Assembleia Virtual');
$assert(str_contains($html, 'data-erp-assemblies') && str_contains($html, 'data-assembly-form') && str_contains($html, 'data-agenda-template') && str_contains($html, '/api/v1/assemblies')
    && str_contains($html, 'AGO &lt;2026&gt;') && str_contains($html, '?assembleia=9') && str_contains($html, 'Em andamento') && !str_contains($html, 'Interface proposta'), 'AP-018: lista e nova assembleia');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyContext' => null]));
$assert(!str_contains($html, 'data-assembly-form') && str_contains($html, 'Escolha um condomínio') && str_contains($html, 'Residencial &lt;Teste&gt;'), 'AP-018: sem condomínio não cria');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyDetail' => $asDetail(['status' => 'draft'])]));
$assert(str_contains($html, '/api/v1/assemblies/9/convene') && str_contains($html, 'data-assembly-cancel') && !str_contains($html, '/api/v1/assemblies/9/open'), 'AP-018: rascunho convoca ou cancela');
// ADR 0780: Editar no rascunho e na convocada (com o aviso do edital retificado), erro ao convocar com Editar, urgência e prazos do condomínio.
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyNoticeDays' => ['normal' => 10, 'urgent' => 2], 'assemblyDetail' => $asDetail(['status' => 'draft', 'kind' => 'extraordinaria', 'urgent' => true, 'urgent_reason' => 'Prumada <B> rompida'])]));
$assert(str_contains($html, '/api/v1/assemblies/9/edit') && str_contains($html, 'data-assembly-edit-box') && str_contains($html, 'data-assembly-action-error') && str_contains($html, 'data-mode="edit"')
    && str_contains($html, 'Aprovar contas &lt;2025&gt;') && str_contains($html, 'Prumada &lt;B&gt; rompida') && str_contains($html, 'pelo menos 2 dias até a primeira convocação (convocação de urgência)')
    && str_contains($html, 'value="2026-12-01T19:00"') && !str_contains($html, 'edital retificado'), 'AP-018: rascunho com Editar, urgência e prazo do condomínio');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyDetail' => $asDetail(['status' => 'convened'])]));
$assert(str_contains($html, '/api/v1/assemblies/9/edit') && str_contains($html, 'edital retificado') && str_contains($html, 'art. 1.354'), 'AP-018: convocada edita com edital retificado');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyDetail' => $asDetail()]), 'open');
$assert(!str_contains($html, '/api/v1/assemblies/9/edit'), 'AP-018: aberta não edita');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['canConvene' => false, 'assemblyDetail' => $asDetail(['status' => 'draft'])]));
$assert(!str_contains($html, '/convene') && str_contains($html, 'permissão de enviar comunicados'), 'AP-018: convocar exige enviar comunicados');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyDetail' => $asDetail(), 'assemblyUnits' => [['id' => 4, 'label' => 'Apto <101>']], 'assemblyDocuments' => [['id' => 6, 'label' => 'Procuração <A>']]]), 'open');
$assert(str_contains($html, 'data-assembly-checkin') && str_contains($html, '<option value="4">Apto &lt;101&gt;</option>') && str_contains($html, 'Procuração &lt;A&gt;') && str_contains($html, '/api/v1/assemblies/9/close')
    && !str_contains($html, 'data-assembly-cancel'), 'AP-018: aberta registra presença e encerra');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['canManageAssembly' => false, 'canConvene' => false, 'assemblyDetail' => $asDetail()]));
$assert(!str_contains($html, 'data-assembly-checkin') && !str_contains($html, 'data-assembly-action'), 'AP-018: só leitura sem erp.assemblies.manage');
$html = $agreementPage('AP-017', 'pages/assemblies/assembly', $asData('voting', ['assemblyDetail' => $asDetail([], [$asItem(['status' => 'voting']), $asItem(['id' => 32, 'position' => 2, 'title' => 'Obra'])]),
    'assemblyVoters' => [['id' => 4, 'label' => 'Apto 101', 'voted' => true], ['id' => 5, 'label' => 'Apto <102>', 'voted' => false]]]), 'real');
$common($html, 'AP-017', 'Votação');
$assert(str_contains($html, 'data-assembly-vote') && str_contains($html, '/api/v1/assemblies/9/items/31/votes') && str_contains($html, '/items/31/close') && !str_contains($html, '/items/32/start')
    && str_contains($html, '<option value="5">Apto &lt;102&gt;</option>') && !str_contains($html, '<option value="4">') && str_contains($html, '1 de 2 unidade(s) já votaram') && substr_count($html, 'name="choice"') === 3, 'AP-017: voto no item em votação');
$html = $agreementPage('AP-017', 'pages/assemblies/assembly', $asData('voting', ['assemblies' => ['data' => [$asRow(['status' => 'closed'])], 'total' => 1]]));
$assert(str_contains($html, 'Nenhuma assembleia aberta') && !str_contains($html, 'data-assembly-vote'), 'AP-017: sem assembleia aberta');
$html = $agreementPage('AP-088', 'pages/assemblies/assembly', $asData('attendance', ['assemblyDetail' => $asDetail(), 'assemblyReport' => ['assembly' => $asRow(), 'rows' => [
    ['unit_label' => 'Apto <101>', 'attendee_name' => 'Ana <Souza>', 'is_proxy' => true, 'proxy_document_id' => 6, 'eligible' => false, 'overdue_cents' => 12345, 'checked_in_at' => '2026-12-01 19:10:00']],
    'totals' => ['units' => 1, 'proxies' => 1, 'without_vote' => 1]]]), 'real');
$common($html, 'AP-088', 'Listagem de presenças');
$assert(str_contains($html, 'Ana &lt;Souza&gt;') && str_contains($html, 'Não vota') && str_contains($html, 'R$ 123,45') && str_contains($html, '/api/v1/assemblies/9/attendance-report?format=csv') && str_contains($html, '01/12/2026 19:10'), 'AP-088: presenças, vencido e CSV');
// Lista de presença para assinar e pelo Google Meet (ADR 0826).
$asMeet = ['rows' => [
    ['id' => 51, 'participant_name' => 'Celular <da Ana>', 'email' => 'ana@exemplo.com.br', 'resident_id' => 7, 'resident_name' => 'Ana Souza', 'unit_id' => 4, 'unit_label' => '101',
        'match_reason' => 'email', 'joined_at' => '2026-12-01 19:02:00', 'left_at' => '2026-12-01 20:30:00', 'duration_seconds' => 5307, 'sessions' => 2, 'votes' => 1, 'checked_in' => true,
        'source' => 'meet', 'document' => null, 'voted' => null],
    ['id' => 52, 'participant_name' => 'Visitante <X>', 'email' => null, 'resident_id' => null, 'resident_name' => null, 'unit_id' => null, 'unit_label' => null,
        'match_reason' => null, 'joined_at' => null, 'left_at' => null, 'duration_seconds' => 300, 'sessions' => 1, 'votes' => 0, 'checked_in' => false,
        'source' => 'manual', 'document' => null, 'voted' => 0]],
    'totals' => ['participants' => 2, 'linked' => 1, 'unlinked' => 1, 'seconds' => 5607], 'items_voted' => 1,
    'residents' => [['id' => 7, 'label' => '101 · Ana Souza (Proprietário)']], 'units' => [['id' => 4, 'label' => '101']]];
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyDetail' => $asDetail(), 'assemblyMeet' => $asMeet]), 'meet');
$assert(str_contains($html, '/api/v1/assemblies/9/attendance-sheet/pdf') && str_contains($html, 'data-assembly-online-add') && str_contains($html, 'data-assembly-meet-import') && str_contains($html, 'data-replace="1"')
    && str_contains($html, 'Celular &lt;da Ana&gt;') && str_contains($html, '<option value="r:7" selected>') && str_contains($html, '01:28:27') && str_contains($html, 'entrou 2 vezes')
    && str_contains($html, 'Pelo sistema: Sim') && str_contains($html, '<option value="nao" selected>') && str_contains($html, '1 participante(s) sem unidade') && str_contains($html, '/api/v1/assemblies/9/online/check-in')
    && str_contains($html, '/api/v1/assemblies/9/online/pdf') && str_contains($html, '/api/v1/assemblies/9/online/52/vote') && str_contains($html, '/api/v1/assemblies/9/online/52/delete')
    && substr_count($html, 'value="r:7"') === 2, 'AP-018: lista de presença online à mão, votação e Meet opcional');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyDetail' => $asDetail(['mode' => 'presencial', 'status' => 'convened'])]));
$assert(str_contains($html, '/api/v1/assemblies/9/attendance-sheet/pdf') && !str_contains($html, 'data-assembly-meet-import'), 'AP-018: presencial só a lista para assinar');
$html = $agreementPage('AP-088', 'pages/assemblies/assembly', $asData('attendance', ['canManageAssembly' => false, 'assemblyDetail' => $asDetail(), 'assemblyMeet' => $asMeet,
    'assemblyReport' => ['assembly' => $asRow(), 'rows' => [], 'totals' => ['units' => 0, 'proxies' => 0, 'without_vote' => 0]]]));
$assert(str_contains($html, 'Lista de presença online') && !str_contains($html, 'data-assembly-online-link') && !str_contains($html, 'data-assembly-online-add') && !str_contains($html, 'data-assembly-meet-import')
    && str_contains($html, '101 · Ana Souza') && str_contains($html, '>Não</span>'), 'AP-088: lista online só leitura sem manage');
$html = $agreementPage('AP-018', 'pages/assemblies/assembly', $asData('manage', ['assemblyDetail' => $asDetail(['status' => 'cancelled', 'cancel_reason' => 'x'])]));
$assert(!str_contains($html, 'attendance-sheet/pdf'), 'AP-018: cancelada sem lista de presença');
$html = $agreementPage('AP-092', 'pages/assemblies/assembly', $asData('results', ['assemblyDetail' => $asDetail(['status' => 'closed', 'closed_at' => '2026-12-01 21:00:00', 'minutes' => "ATA <AGO>\nItem 1 aprovado", 'minutes_sha256' => str_repeat('a', 64)]),
    'assemblyReport' => ['assembly' => $asRow(), 'rows' => [['position' => 1, 'title' => 'Aprovar <contas>', 'vote_basis' => 'fraction', 'quorum' => 'simple', 'status' => 'decided', 'yes' => '0,600000', 'no' => '0,100000',
    'abstain' => '0,000000', 'total' => '1,000000', 'votes' => 3, 'approved' => true]]]]), 'real');
$common($html, 'AP-092', 'Parecer');
$assert(str_contains($html, 'Aprovar &lt;contas&gt;') && str_contains($html, '0,600000') && str_contains($html, 'Aprovado') && str_contains($html, 'ATA &lt;AGO&gt;<br') && str_contains($html, str_repeat('a', 64))
    && str_contains($html, '/api/v1/assemblies/9/results?format=csv'), 'AP-092: resultados, ata e CSV');
$assert($AS::selected(null, [['id' => 3, 'status' => 'draft'], ['id' => 2, 'status' => 'closed'], ['id' => 1, 'status' => 'open']], ['open']) === 1 && $AS::selected('7', [], ['open']) === 7
    && $AS::selected('x', [['id' => 2, 'status' => 'draft']], ['open']) === null, 'assembleias: escolha da assembleia');
$assert($AS::actions('draft', true, false) === ['cancel'] && $AS::actions('convened', true, true) === ['open', 'cancel'] && $AS::actions('open', false, false) === [] && $AS::actions('closed', true, true) === [], 'assembleias: ações por situação');
$assert($AS::resultText($asItem(['vote_basis' => 'unit', 'result' => ['yes' => 3000000, 'no' => 1000000, 'abstain' => 0, 'total' => 5000000]])) === 'Sim 3 · Não 1 · Abstenção 0 de 5 unidades', 'assembleias: texto do resultado');

// Ciclo 55 com dados reais (ADR 0146): AP-161 saldo inicial do plano, AP-136 registros de entregas e AP-101 prestação de contas.
$html = $agreementPage('AP-161', 'pages/settings/chart-openings', $ssData('AP-161', ['openingAccounts' => [['id' => 7, 'label' => '2.01 Limpeza <x> (despesa)']],
    'chartOpenings' => ['condominium_id' => 1, 'totals' => ['revenue_cents' => 0, 'expense_cents' => -5000, 'total_cents' => -5000], 'rows' => [
        ['code' => '2', 'name' => 'Despesas', 'nature' => 'despesa', 'level' => 1, 'analytic' => false, 'chart_account_id' => null, 'opened_on' => null, 'notes' => null, 'amount_cents' => -5000],
        ['code' => '2.01', 'name' => 'Limpeza <x>', 'nature' => 'despesa', 'level' => 2, 'analytic' => true, 'chart_account_id' => 7, 'opened_on' => '2026-01-01', 'notes' => 'Nota <n>', 'amount_cents' => -5000]]]]), 'real');
$common($html, 'AP-161', 'Saldo inicial (plano de contas)');
$assert(str_contains($html, 'data-chart-opening-form') && str_contains($html, '/api/v1/chart-account-openings') && str_contains($html, '<option value="7">2.01 Limpeza &lt;x&gt; (despesa)</option>')
    && str_contains($html, 'erp-report-synthetic') && str_contains($html, '--erp-level: 1') && str_contains($html, 'Nota &lt;n&gt;') && substr_count($html, '−R$ 50,00') >= 3 && str_contains($html, '>soma<'), 'AP-161: árvore do saldo inicial e formulário');
$html = $agreementPage('AP-161', 'pages/settings/chart-openings', $ssData('AP-161', ['settingsNeedsCondo' => true, 'settingsContext' => null]));
$assert(str_contains($html, 'Escolha um condomínio') && !str_contains($html, 'data-chart-opening-form'), 'AP-161: pede o condomínio');

$DS = Source\Controllers\Erp\Connect\DeliveryScreens::class;
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-136', ['deliveryReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-136', ['deliveryReady' => true]) === 'pages/operational/deliveries'
    && Source\Controllers\Erp\Connect\Panel::pagePermissions()['AP-136'] === 'erp.deliveries.view', 'AP-136: tela própria só com dados');
$dsRow = static fn (array $over = []): array => $over + ['id' => 3, 'condominium_id' => 1, 'condominium_name' => 'Alpha', 'unit_id' => 4, 'unit_label' => 'Apto <101>', 'recipient' => 'Ana <A>',
    'carrier' => 'mercado_livre', 'tracking_code' => 'BR123', 'received_on' => '2026-11-01', 'received_time' => '09:30:00', 'received_by_user_id' => 1, 'picked_up_on' => null, 'picked_up_by' => null,
    'status' => 'active', 'waiting_days' => 9];
$dsData = static fn (array $over = []): array => $over + ['deliveryReady' => true, 'deliveryContext' => 1, 'deliveryFilters' => $DS::filters([]), 'deliveryError' => null,
    'deliveryUnits' => [['id' => 4, 'label' => 'Apto <101>']], 'canPickUp' => true, 'deliveryLog' => ['truncated' => false, 'rows' => [$dsRow(),
    $dsRow(['id' => 5, 'status' => 'picked_up', 'picked_up_on' => '2026-11-03', 'picked_up_by' => 'Porteiro <B>', 'waiting_days' => null])],
    'summary' => ['waiting' => 1, 'picked_up' => 1, 'cancelled' => 0, 'average_pickup_days' => 2.0, 'oldest_waiting_days' => 9]]];
$html = $agreementPage('AP-136', 'pages/operational/deliveries', $dsData(), 'real');
$common($html, 'AP-136', 'Registros de Entregas');
$assert(str_contains($html, 'data-erp-deliveries') && str_contains($html, '/api/v1/delivery-pickups') && substr_count($html, 'data-pickup-open') === 1 && str_contains($html, 'data-received="2026-11-01"')
    && str_contains($html, 'Ana &lt;A&gt;') && str_contains($html, 'Porteiro &lt;B&gt;') && str_contains($html, '9 dia(s) esperando') && str_contains($html, '2,0 dia(s)') && str_contains($html, 'id="delivery-pickup"')
    && str_contains($html, '>Mercado Livre<') && !str_contains($html, 'Interface proposta'), 'AP-136: entregas, resumo e baixa');
$html = $agreementPage('AP-136', 'pages/operational/deliveries', $dsData(['canPickUp' => false, 'deliveryContext' => null]));
$assert(!str_contains($html, 'data-pickup-open') && !str_contains($html, 'id="delivery-pickup"') && str_contains($html, '>Alpha<'), 'AP-136: sem baixa sem erp.deliveries.manage');
$html = $agreementPage('AP-136', 'pages/operational/deliveries', $dsData(['deliveryError' => 'Período máximo de 366 dias.', 'deliveryLog' => null]));
$assert(str_contains($html, 'Período máximo de 366 dias.') && !str_contains($html, 'Resumo das entregas'), 'AP-136: erro do filtro');
$f = $DS::filters(['situacao' => 'picked_up', 'de' => '2026-11-01', 'ate' => 'x', 'unidade' => '0']);
$assert($f === ['situacao' => 'picked_up', 'de' => null, 'ate' => null, 'unidade' => null], 'entregas: filtros');

$PC = Source\Controllers\Erp\Connect\AccountabilityScreens::class;
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-101', ['accountabilityReady' => true]) === 'pages/reports/accountability' && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-101', []) === null, 'AP-101: tela própria só com dados');
$pcData = ['accountabilityReady' => true, 'accountabilityMonth' => '2026-10', 'accountabilityNeedsCondo' => false, 'accountabilityError' => null, 'accountability' => [
    'condominium_id' => 1, 'competence' => '2026-10', 'from' => '2026-10-01', 'to' => '2026-10-31', 'truncated' => false,
    'closing' => ['status' => 'open', 'closed_at' => null, 'closed_by' => null, 'reopened_at' => null, 'reopen_reason' => null],
    'trial_balance' => ['rows' => [], 'totals' => []],
    'income_statement' => ['rows' => [['code' => '1', 'name' => 'Receitas', 'nature' => 'receita', 'level' => 1, 'analytic' => false, 'amount_cents' => 100000],
        ['code' => '1.01', 'name' => 'Taxa <cond>', 'nature' => 'receita', 'level' => 2, 'analytic' => true, 'amount_cents' => 100000]], 'totals' => []],
    'bank_accounts' => ['accounts' => [['name' => 'Corrente <Itaú>', 'opening_cents' => 5000, 'received_cents' => 90000, 'paid_cents' => 40000, 'closing_cents' => 55000]], 'totals' => []],
    'delinquency' => ['as_of' => '2026-10-31', 'truncated' => false, 'units' => [['unit_id' => 4, 'unit_label' => 'Apto <101>', 'entries' => 2, 'amount_cents' => 30000, 'charges_cents' => 0, 'total_cents' => 30000,
        'oldest_due_on' => '2026-09-10', 'max_days_late' => 51]], 'totals' => ['units' => 1, 'entries' => 2, 'amount_cents' => 30000, 'charges_cents' => 0, 'total_cents' => 30000, 'buckets' => []]],
    'summary' => ['revenue_cents' => 100000, 'expense_cents' => 40000, 'result_cents' => 60000, 'cash_in_cents' => 90000, 'cash_out_cents' => 40000, 'bank_opening_cents' => 5000,
        'bank_closing_cents' => 55000, 'open_revenue_cents' => 10000, 'open_expense_cents' => 0, 'delinquent_cents' => 30000],
    'warnings' => [['code' => 'month_open', 'message' => 'O mês ainda não foi fechado: os números podem mudar.']]]];
$html = $agreementPage('AP-101', 'pages/reports/accountability', $pcData, 'real');
$common($html, 'AP-101', 'Prestação de contas');
$assert(str_contains($html, 'Outubro de 2026') && str_contains($html, 'Mês em aberto') && str_contains($html, 'O mês ainda não foi fechado') && str_contains($html, 'Taxa &lt;cond&gt;')
    && str_contains($html, 'Corrente &lt;Itaú&gt;') && str_contains($html, 'Apto &lt;101&gt;') && str_contains($html, '51 dia(s)') && str_contains($html, 'R$ 600,00') && str_contains($html, 'name="mes"')
    && str_contains($html, 'erp-report-synthetic') && !str_contains($html, 'Interface proposta'), 'AP-101: pacote do mês');
$html = $agreementPage('AP-101', 'pages/reports/accountability', ['accountabilityNeedsCondo' => true, 'accountability' => null] + $pcData);
$assert(str_contains($html, 'Escolha um condomínio') && !str_contains($html, 'name="mes"'), 'AP-101: pede o condomínio');
// Lista dos meses e documento no padrão do PDF de outubro (ADR 0314, item 21) e ocultar unidade (item 19).
$html = $agreementPage('AP-101', 'pages/reports/accountability', ['accountabilityMonths' => [['competence' => '2026-11', 'label' => 'novembro de 2026', 'status' => 'open', 'payments' => 3],
    ['competence' => '2026-10', 'label' => 'outubro de 2026', 'status' => 'closed', 'payments' => 12]]] + $pcData);
$assert(str_contains($html, 'data-accountability-months') && str_contains($html, 'Novembro de 2026') && str_contains($html, '>Fechado</span>') && str_contains($html, 'aria-current="true"')
    && str_contains($html, '/prestacao-de-contas/prestacao-de-contas/documento?mes=2026-10') && str_contains($html, '/prestacao-de-contas/prestacao-de-contas/pdf?mes=2026-10')
    && str_contains($html, 'Visualizar documento') && str_contains($html, 'Abrir PDF') && str_contains($html, 'target="_blank" rel="noopener" data-accountability-pdf') && str_contains($html, 'name="ocultar_unidade"') && str_contains($html, 'Apto &lt;101&gt;'), 'AP-101: meses, documento e PDF (ADR 0314)');
$_GET['ocultar_unidade'] = '1';
$html = $agreementPage('AP-101', 'pages/reports/accountability', ['accountabilityMonths' => [['competence' => '2026-10', 'label' => 'outubro de 2026', 'status' => 'closed', 'payments' => 12]]] + $pcData);
unset($_GET['ocultar_unidade']);
$assert(!str_contains($html, 'Apto &lt;101&gt;') && str_contains($html, 'pdf?mes=2026-10&amp;ocultar_unidade=1') && str_contains($html, 'name="ocultar_unidade" value="1" checked'), 'AP-101: ocultar unidade (ADR 0314)');
$assert($PC::month('2026-13', '2026-11-10') === '2026-10' && $PC::month('2026-11', '2026-11-10') === '2026-11' && $PC::month('2026-12', '2026-11-10') === '2026-10'
    && $PC::month(null, '2026-01-05') === '2025-12' && $PC::monthLabel('2026-03') === 'Março de 2026', 'prestação de contas: mês');

// Balanço Patrimonial com dados reais (ADR 0148, sobre o ADR 0167): AP-081.
$BP = Source\Controllers\Erp\Connect\BalanceSheetScreens::class;
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-081', ['balanceReady' => true]) === 'pages/reports/balance-sheet' && Source\Controllers\Erp\Connect\Panel::ownTemplate('AP-081', []) === null
    && Source\Controllers\Erp\Connect\Panel::pagePermissions()['AP-081'] === 'erp.entries.view', 'AP-081: tela própria só com dados');
$bpReport = ['condominium_id' => 1, 'truncated' => false] + Source\Services\Erp\BalanceSheet::compose([
    ['code' => '7', 'name' => 'Ativo', 'nature' => 'asset', 'kind' => 'sintetica', 'opening_cents' => null],
    ['code' => '8.2', 'name' => 'Fundo de reserva <F>', 'nature' => 'liability', 'kind' => 'analitica', 'opening_cents' => 20000],
], ['banks' => [['name' => 'Corrente <Itaú>', 'closing_cents' => 100000], ['name' => 'CDB', 'kind' => 'aplicacao', 'closing_cents' => 50000]], 'receivable_cents' => 30000, 'receivable_overdue_cents' => 12000, 'payable_cents' => 10000,
    'payable_overdue_cents' => 0, 'retained_prior_cents' => 0, 'current_result_cents' => 100000], '2026-11-10');
$bpData = ['balanceReady' => true, 'balanceDate' => '2026-11-10', 'balanceNeedsCondo' => false, 'balanceError' => null, 'balance' => $bpReport];
$html = $agreementPage('AP-081', 'pages/reports/balance-sheet', $bpData, 'real');
$common($html, 'AP-081', 'Balanço Patrimonial');
$assert(str_contains($html, 'Balanço em 10/11/2026') && str_contains($html, 'Corrente &lt;Itaú&gt;') && str_contains($html, 'Fundo de reserva &lt;F&gt;') && str_contains($html, 'R$ 120,00')
    && str_contains($html, 'Contas a receber') && str_contains($html, 'Resultado do exercício') && str_contains($html, 'name="data"') && str_contains($html, 'condominium_id=1&amp;date=2026-11-10&amp;format=csv')
    && str_contains($html, 'erp-report-synthetic') && str_contains($html, 'Patrimônio líquido') && !str_contains($html, 'Interface proposta'), 'AP-081: balanço com contas, bancos e vencido');
$assert(($bpReport['balanced'] && str_contains($html, '>Fechado<')) || (!$bpReport['balanced'] && str_contains($html, 'Diferença de')), 'AP-081: selo de fechamento');
$html = $agreementPage('AP-081', 'pages/reports/balance-sheet', ['balanceNeedsCondo' => true, 'balance' => null] + $bpData);
$assert(str_contains($html, 'Escolha um condomínio') && !str_contains($html, 'name="data"') && !str_contains($html, 'format=csv'), 'AP-081: pede o condomínio');
$html = $agreementPage('AP-081', 'pages/reports/balance-sheet', ['balanceError' => 'Informe a data do balanço (AAAA-MM-DD).', 'balance' => null] + $bpData);
$assert(str_contains($html, 'Informe a data do balanço') && !str_contains($html, 'Totais do balanço'), 'AP-081: erro');
$assert($BP::date('2026-02-30', '2026-11-10') === '2026-11-10' && $BP::date('2026-12-01', '2026-11-10') === '2026-11-10' && $BP::date('2026-06-30', '2026-11-10') === '2026-06-30'
    && $BP::date(null, '2026-11-10') === '2026-11-10', 'balanço: data');
$bpRows = $BP::rows($bpReport['assets']);
$assert(in_array('Corrente <Itaú>', array_column($bpRows, 'name'), true) && count(array_filter($bpRows, static fn ($r) => !empty($r['detail']))) === 2 && in_array('CDB (aplicação)', array_column($bpRows, 'name'), true), 'balanço: linhas dos bancos');

// Lançamentos patrimoniais com dados reais (ADR 0149, sobre o ADR 0169): CN-006.
$PE = Source\Controllers\Erp\Connect\PatrimonialEntryScreens::class;
$assert(Source\Controllers\Erp\Connect\Panel::ownTemplate('CN-006', ['patrimonialReady' => true]) === 'pages/finance/patrimonial-entries' && Source\Controllers\Erp\Connect\Panel::ownTemplate('CN-006', []) === null
    && Source\Controllers\Erp\Connect\Panel::pagePermissions()['CN-006'] === 'erp.entries.view', 'CN-006: tela própria só com dados');
$peRow = static fn (array $over = []): array => $over + ['id' => 5, 'condominium_id' => 1, 'condominium_name' => 'Alpha <A>', 'entry_date' => '2026-11-02', 'description' => 'Apropriação <fundo>',
    'amount_cents' => 50000, 'debit' => ['code' => '9.2', 'name' => 'Resultado do exercício'], 'credit' => ['code' => '8.2', 'name' => 'Fundo de reserva <F>'], 'status' => 'active',
    'reversal_of_id' => null, 'reversal_reason' => null, 'bank_account_id' => null, 'linked_entry_id' => null, 'created_by' => 1];
$peData = static fn (array $over = []): array => $over + ['patrimonialReady' => true, 'patrimonialContext' => 1, 'patrimonialFilters' => ['de' => '2026-01-01', 'ate' => '2026-11-10'],
    'patrimonialError' => null, 'canManagePatrimonial' => true, 'canImportPatrimonial' => true, 'patrimonialAccounts' => [['id' => 8, 'label' => '8.2 Fundo de reserva <F> (passivo)'], ['id' => 9, 'label' => '9.2 Resultado do exercício (PL)']],
    'patrimonialBanks' => [['id' => 3, 'label' => 'Poupança <P> (poupança)']],
    'patrimonialList' => ['condominium_id' => 1, 'from' => '2026-01-01', 'to' => '2026-11-10', 'truncated' => false, 'totals' => ['entries' => 3, 'amount_cents' => 80000], 'rows' => [
        $peRow(), $peRow(['id' => 6, 'status' => 'reversed', 'description' => 'Lançado errado', 'amount_cents' => 15000]),
        $peRow(['id' => 7, 'reversal_of_id' => 6, 'description' => 'Estorno: Lançado errado', 'reversal_reason' => 'Valor <errado>', 'amount_cents' => 15000])]]];
$html = $agreementPage('CN-006', 'pages/finance/patrimonial-entries', $peData(), 'real');
$common($html, 'CN-006', 'Lançamentos patrimoniais');
$assert(str_contains($html, 'data-erp-api-forms') && str_contains($html, 'data-api="' . url('/api/v1/patrimonial-entries') . '"') && str_contains($html, '<option value="8">8.2 Fundo de reserva &lt;F&gt; (passivo)</option>')
    && str_contains($html, 'Poupança &lt;P&gt;') && str_contains($html, 'Apropriação &lt;fundo&gt;') && str_contains($html, '/api/v1/patrimonial-entries/5/reverse')
    && !str_contains($html, '/patrimonial-entries/6/reverse') && !str_contains($html, '/patrimonial-entries/7/reverse') && str_contains($html, '>Estornado<') && str_contains($html, '>Estorno<')
    && str_contains($html, 'Motivo: Valor &lt;errado&gt;') && str_contains($html, 'R$ 800,00') && str_contains($html, 'data-condo-field') && !str_contains($html, 'Interface proposta'), 'CN-006: lista, formulário e estorno');
$assert(str_contains($html, 'data-patrimonial-import') && str_contains($html, 'data-preview-api="' . url('/api/v1/patrimonial-imports') . '"') && str_contains($html, 'data%2Cdescricao') === false
    && str_contains($html, rawurlencode('data;descricao;valor;conta_debito;conta_credito;conta_bancaria;lancamento_origem')) && str_contains($html, 'accept=".csv,.xlsx"'), 'CN-006: importação por planilha');
$html = $agreementPage('CN-006', 'pages/finance/patrimonial-entries', $peData(['canManagePatrimonial' => false, 'canImportPatrimonial' => false, 'patrimonialContext' => null]));
$assert(!str_contains($html, 'data-access-form') && str_contains($html, 'escolha o condomínio na barra superior') && str_contains($html, '>Alpha &lt;A&gt;<'), 'CN-006: sem condomínio só lista');
$html = $agreementPage('CN-006', 'pages/finance/patrimonial-entries', $peData(['canManagePatrimonial' => false, 'canImportPatrimonial' => false]));
$assert(!str_contains($html, 'data-access-form') && !str_contains($html, '/reverse') && !str_contains($html, 'data-patrimonial-import'), 'CN-006: só leitura sem erp.entries.manage');
$html = $agreementPage('CN-006', 'pages/finance/patrimonial-entries', $peData(['patrimonialError' => 'O período pode ter no máximo 366 dias.', 'patrimonialList' => null]));
$assert(str_contains($html, 'no máximo 366 dias') && !str_contains($html, 'pe-list-title'), 'CN-006: erro do período');
$assert($PE::filters(['de' => '2026-02-30', 'ate' => '2026-06-30'], '2026-11-10') === ['de' => '2026-01-01', 'ate' => '2026-06-30'], 'lançamentos patrimoniais: período');
$assert($PE::situation(['reversal_of_id' => 3, 'status' => 'active'])[0] === 'Estorno' && $PE::situation(['reversal_of_id' => null, 'status' => 'reversed'])[2] === false
    && $PE::situation(['reversal_of_id' => null, 'status' => 'active'])[2] === true, 'lançamentos patrimoniais: situação');

// Acessos com dados reais (ADR 0147): AP-148 imobiliárias, AP-152 convites de moradores e AP-153 portal do morador.
$AC = Source\Controllers\Erp\Connect\AccessScreens::class;
foreach ($AC::PAGES as $acPage => $acKind) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($acPage, ['accessReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($acPage, ['accessReady' => true]) === 'pages/settings/access'
        && Source\Controllers\Erp\Connect\Panel::pagePermissions()[$acPage] === ($acPage === 'AP-152' ? 'erp.residents.manage' : 'erp.access_admin.view'), "{$acPage}: tela própria só com dados");
}
$acData = static fn (string $kind, array $over = []): array => $over + ['accessReady' => true, 'accessKind' => $kind, 'accessContext' => 1, 'accessError' => null, 'accessNeedsCondo' => false,
    'canManageAccess' => true, 'agencies' => [], 'scopeCondominiums' => [], 'eligibleUsers' => [], 'invitations' => [], 'invitableResidents' => [], 'portalMatrix' => [],
    'canCreateResident' => false, 'residentUnits' => []];
$html = $agreementPage('AP-148', 'pages/settings/access', $acData('partners', ['scopeCondominiums' => [1 => 'Alpha <A>', 2 => 'Beta'], 'eligibleUsers' => [['id' => 9, 'label' => 'Caio <C> · c***@x.com']],
    'agencies' => [['id' => 3, 'name' => 'Imob <Sul>', 'document' => '12.***.***/0001-**', 'email' => 'c***@imob.com', 'phone' => '(11) ****-1234', 'status' => 'active',
        'users' => [['user_id' => 7, 'name' => 'Duda <D>', 'email' => 'd***@imob.com', 'condominium_ids' => [1]]]],
        ['id' => 4, 'name' => 'Imob Antiga', 'document' => '98.***', 'email' => '', 'phone' => '', 'status' => 'inactive', 'users' => []]]]), 'real');
$common($html, 'AP-148', 'Usuários de imobiliárias');
$assert(str_contains($html, 'data-erp-access') && str_contains($html, '/api/v1/partner-agencies') && str_contains($html, 'Imob &lt;Sul&gt;') && str_contains($html, 'Duda &lt;D&gt;')
    && str_contains($html, '/api/v1/partner-users/7/condominiums/revoke') && str_contains($html, '<option value="2">Beta</option>') && !str_contains($html, '<option value="1">Alpha')
    && str_contains($html, '/api/v1/partner-agencies/3/users') && str_contains($html, 'Caio &lt;C&gt;') && str_contains($html, '/api/v1/partner-agencies/3/deactivate')
    && !str_contains($html, '/api/v1/partner-agencies/4/deactivate') && str_contains($html, 'Inativa') && !str_contains($html, 'Interface proposta'), 'AP-148: imobiliárias, usuários e concessões');
$html = $agreementPage('AP-148', 'pages/settings/access', $acData('partners', ['canManageAccess' => false, 'scopeCondominiums' => [1 => 'Alpha'],
    'agencies' => [['id' => 3, 'name' => 'Imob', 'document' => '1', 'email' => '', 'phone' => '', 'status' => 'active', 'users' => [['user_id' => 7, 'name' => 'Duda', 'email' => '', 'condominium_ids' => [1]]]]]]));
$assert(!str_contains($html, 'data-access-form') && !str_contains($html, 'data-access-post') && str_contains($html, 'Alpha'), 'AP-148: só leitura sem erp.access_admin.manage');
$html = $agreementPage('AP-152', 'pages/settings/access', $acData('invitations', ['invitableResidents' => [
    ['id' => 5, 'name' => 'Eva <E>', 'unit_label' => '101', 'relationship' => 'owner', 'email' => 'e***@x.com', 'has_email' => true],
    ['id' => 6, 'name' => 'Fabio', 'unit_label' => '102', 'relationship' => 'tenant', 'email' => '', 'has_email' => false]],
    'invitations' => [['id' => 11, 'resident_id' => 5, 'name' => 'Eva <E>', 'email' => 'e***@x.com', 'status' => 'pending', 'expires_at' => '2026-11-17 10:00:00', 'accepted_at' => null, 'created_at' => '2026-11-10 10:00:00'],
        ['id' => 12, 'resident_id' => 7, 'name' => 'Gil', 'email' => 'g***@x.com', 'status' => 'expired', 'expires_at' => '2026-11-01 10:00:00', 'accepted_at' => null, 'created_at' => '2026-10-25 10:00:00']],
    'canCreateResident' => true, 'residentUnits' => [['id' => 31, 'condominium_id' => 1, 'label' => 'Bloco <A> - 101']]]), 'real');
$common($html, 'AP-152', 'Criação de usuários para moradores');
$assert(str_contains($html, '/api/v1/resident-invitations') && str_contains($html, 'name="resident_ids[]" value="5"') && str_contains($html, 'value="6" disabled') && str_contains($html, 'Convite pendente')
    && str_contains($html, 'data-access-check="all"') && str_contains($html, 'data-access-check="none"') && str_contains($html, 'data-access-check="toggle"') && str_contains($html, 'Marcar todos (1)')
    && str_contains($html, 'data-erp-modal-open="ac-new-resident"') && str_contains($html, 'id="ac-new-resident"') && str_contains($html, '/api/v1/residents"') && str_contains($html, 'data-remember-new')
    && str_contains($html, '<option value="31">Bloco &lt;A&gt; - 101</option>') && str_contains($html, '<option value="tenant">Inquilino</option>')
    && str_contains($html, '/api/v1/resident-invitations/11/revoke') && !str_contains($html, '/resident-invitations/12/revoke') && str_contains($html, 'Vencido') && str_contains($html, 'Eva &lt;E&gt;'), 'AP-152: convites e convite em lote');
$html = $agreementPage('AP-152', 'pages/settings/access', $acData('invitations', ['invitableResidents' => [['id' => 5, 'name' => 'Eva', 'unit_label' => '101', 'relationship' => 'owner', 'email' => 'e***@x.com', 'has_email' => true]]]));
$assert(str_contains($html, 'data-access-check="all"') && !str_contains($html, 'ac-new-resident') && !str_contains($html, '/api/v1/residents"'), 'AP-152: sem erp.residents.manage não cadastra morador');
$html = $agreementPage('AP-152', 'pages/settings/access', $acData('invitations', ['accessNeedsCondo' => true, 'accessContext' => null]));
$assert(str_contains($html, 'Escolha um condomínio') && !str_contains($html, 'data-erp-access'), 'AP-152: pede o condomínio');
$html = $agreementPage('AP-153', 'pages/settings/access', $acData('portal', ['portalMatrix' => [['feature' => 'boletos', 'label' => 'Boletos e segunda via', 'enabled' => true, 'updated_at' => '2026-11-09 08:00:00'],
    ['feature' => 'documents', 'label' => 'Documentos do condomínio', 'enabled' => false, 'updated_at' => null]]]), 'real');
$common($html, 'AP-153', 'Permissões de Moradores');
$assert(str_contains($html, 'data-portal-api') && str_contains($html, '/api/v1/resident-portal-permissions') && str_contains($html, 'data-portal-feature="boletos" checked') && str_contains($html, 'data-portal-feature="documents">')
    && str_contains($html, 'Ligado') && str_contains($html, 'Desligado') && str_contains($html, 'data-portal-all="1"') && str_contains($html, 'data-portal-all="0"'), 'AP-153: matriz do portal');
$html = $agreementPage('AP-153', 'pages/settings/access', $acData('portal', ['canManageAccess' => false, 'portalMatrix' => [['feature' => 'boletos', 'label' => 'Boletos', 'enabled' => false, 'updated_at' => null]]]));
$assert(str_contains($html, 'data-portal-feature="boletos" disabled') && !str_contains($html, 'data-portal-all'), 'AP-153: só leitura sem erp.access_admin.manage');
$assert($AC::condominiumNames([2, 9, 1], [1 => 'A', 2 => 'B']) === ['B', 'A'], 'acessos: nomes dos condomínios');

// Administração, relatórios enviados, usuários e permissões do ERP com dados reais (ADR 0150, sobre o ADR 0168).
$AD = Source\Controllers\Erp\Connect\AdminScreens::class;
foreach ($AD::PAGES as $adPage => $adKind) {
    $assert(Source\Controllers\Erp\Connect\Panel::ownTemplate($adPage, ['adminReady' => false]) === null && Source\Controllers\Erp\Connect\Panel::ownTemplate($adPage, ['adminReady' => true]) === 'pages/settings/admin'
        && Source\Controllers\Erp\Connect\Panel::pagePermissions()[$adPage] === $AD::VIEW[$adPage], "{$adPage}: tela própria só com dados");
}
$adData = static fn (string $kind, array $over = []): array => $over + ['adminReady' => true, 'adminKind' => $kind, 'adminError' => null, 'canManageAdmin' => true, 'scopeCondominiums' => [1 => 'Alpha <A>', 2 => 'Beta']];
$html = $agreementPage('AP-091', 'pages/settings/admin', $adData('admin', ['canManageAdmin' => false, 'overview' => ['administrator' => ['display_name' => 'Connect <Adm>', 'support_email' => 'atende@example.invalid', 'support_phone' => ''],
    'global_access' => true, 'previous_month' => '2026-10', 'summary' => ['condominiums' => 3, 'units' => 1240, 'residents' => 980, 'users' => 7, 'bank_accounts' => 4, 'closed_previous_month' => 2, 'open_previous_month' => 1]]]), 'real');
$common($html, 'AP-091', 'Administração');
$assert(str_contains($html, 'Connect &lt;Adm&gt;') && str_contains($html, '1.240') && str_contains($html, 'Em aberto em 2026-10') && str_contains($html, 'erp-kpi--warning') && !str_contains($html, 'Interface proposta'), 'AP-091: administradora e resumo');
$html = $agreementPage('AP-100', 'pages/settings/admin', $adData('sent', ['canManageAdmin' => false, 'sent' => ['from' => '2026-11-01', 'to' => '2026-11-10', 'report' => null, 'truncated' => true,
    'rows' => [['id' => 9, 'created_at' => '2026-11-09 10:00:00', 'user_name' => 'A*** <B>', 'entity' => 'erp_reports', 'ip' => '10.0.*.*', 'report' => 'delinquency', 'condominium_id' => 1, 'bytes' => 2048],
        ['id' => 8, 'created_at' => '2026-11-08 10:00:00', 'user_name' => 'Sistema', 'entity' => 'erp_units', 'ip' => '', 'report' => '', 'condominium_id' => null, 'bytes' => null]],
    'totals' => ['exports' => 2, 'bytes' => 2048, 'by_report' => ['' => 1, 'delinquency' => 1]]]]), 'real');
$common($html, 'AP-100', 'Relatórios Enviados');
$assert(str_contains($html, 'A*** &lt;B&gt;') && str_contains($html, 'Alpha &lt;A&gt;') && str_contains($html, '2,0 KB') && str_contains($html, 'erp_units') && str_contains($html, '<option value="delinquency">')
    && str_contains($html, 'Lista cortada') && str_contains($html, 'name="de" value="2026-11-01"'), 'AP-100: exportações da auditoria');
$adUsers = ['condominium_id' => null, 'truncated' => false, 'rows' => [
    ['id' => 5, 'name' => 'Eva <E>', 'email' => 'e***@x.com', 'status' => 'confirmed', 'role' => 'operator', 'role_name' => 'Operador', 'manageable' => true, 'condominiums' => [['id' => 1, 'name' => 'Alpha <A>']]],
    ['id' => 6, 'name' => 'Chefe', 'email' => 'c***@x.com', 'status' => 'confirmed', 'role' => 'super_admin', 'role_name' => 'Super', 'manageable' => false, 'condominiums' => [['id' => 2, 'name' => 'Beta']]]]];
$html = $agreementPage('AP-149', 'pages/settings/admin', $adData('users', ['erpUsers' => $adUsers]), 'real');
$common($html, 'AP-149', 'Usuários do Sistema');
$assert(str_contains($html, 'data-erp-access') && str_contains($html, '/api/v1/erp-users/invite') && str_contains($html, 'name="condominium_ids[]" value="2"') && str_contains($html, 'Eva &lt;E&gt;')
    && str_contains($html, '/api/v1/erp-users/5/deactivate') && !str_contains($html, '/api/v1/erp-users/6/deactivate') && str_contains($html, 'Operador'), 'AP-149: usuários, convite e retirada só de quem é gerenciável');
$html = $agreementPage('AP-149', 'pages/settings/admin', $adData('users', ['canManageAdmin' => false, 'erpUsers' => $adUsers]));
$assert(!str_contains($html, 'data-access-form') && !str_contains($html, 'data-access-post') && str_contains($html, 'Chefe'), 'AP-149: só leitura sem erp.users.manage');
// Ficha da pessoa (ADR 0730): câmera no avatar pela API, nascimento, gênero, endereço e abas.
$adStaff = ['id' => 5, 'first_name' => 'Eva', 'last_name' => '<E>', 'email' => 'eva@x.com', 'document' => '52998224725', 'phone_cell' => '31988880000', 'phone_cell_whatsapp' => true,
    'role' => 'operator', 'manageable' => true, 'condominiums' => [1], 'access' => [], 'blocked' => false, 'two_factor' => false, 'datebirth' => '1990-05-12', 'genre' => 'female',
    'since' => '2026-11-29', 'photo' => 'https://erp.connect.lab/storage/cache/eva.jpg', 'address' => ['id' => '3', 'description' => 'Casa', 'code' => '30140071', 'street' => 'Rua <Bahia>',
    'number' => '10', 'complement' => '', 'district' => 'Centro', 'city' => 'Belo Horizonte', 'state' => 'MG']];
$html = $agreementPage('AP-149', 'pages/settings/admin', $adData('users', ['erpUsers' => $adUsers, 'staff' => $adStaff, 'staffRoles' => [['slug' => 'operator', 'name' => 'Operador', 'description' => '']], 'canManageAccess' => true]), 'real');
$assert(str_contains($html, '/api/v1/erp-users/5/photo"') && str_contains($html, '/api/v1/erp-users/5/photo/remove"') && str_contains($html, 'data-photo-api=') && str_contains($html, 'Remover a foto')
    && str_contains($html, 'name="datebirth"') && str_contains($html, 'value="1990-05-12"') && str_contains($html, '<option value="female" selected>') && str_contains($html, '/api/v1/erp-users/5/address')
    && str_contains($html, 'Rua &lt;Bahia&gt;') && str_contains($html, 'role="tablist"') && str_contains($html, 'Membro desde 29/11/2026') && str_contains($html, '(31) 98888-0000') && !str_contains($html, 'Eva <E>'), 'AP-149: ficha com câmera no avatar, nascimento, gênero, endereço e abas');
$html = $agreementPage('AP-149', 'pages/settings/admin', $adData('users', ['canManageAdmin' => false, 'erpUsers' => $adUsers, 'staff' => ['manageable' => false] + $adStaff, 'staffRoles' => []]), 'real');
$assert(!str_contains($html, 'data-photo-edit') && !str_contains($html, '30140071') && str_contains($html, '<img src="https://erp.connect.lab/storage/cache/eva.jpg"'), 'AP-149: ficha só leitura sem câmera e sem o endereço');
$adMatrix = ['editable_roles' => true, 'roles' => [['slug' => 'manager', 'name' => 'Gerente', 'level' => 3, 'editable' => true, 'permissions' => ['erp.access']], ['slug' => 'super_admin', 'name' => 'Super', 'level' => 9, 'editable' => false, 'permissions' => ['erp.access', 'erp.units.view']]],
    'permissions' => [['slug' => 'erp.access', 'name' => 'Acessar o ERP', 'group' => 'ERP', 'description' => null], ['slug' => 'erp.units.view', 'name' => 'Ver unidades', 'group' => 'ERP Cadastros', 'description' => null]]];
$html = $agreementPage('AP-150', 'pages/settings/admin', $adData('permissions', ['matrix' => $adMatrix, 'erpUsers' => $adUsers, 'selectedUser' => 5, 'userPermissions' => ['user_id' => 5, 'role' => 'operator', 'manageable' => true,
    'rows' => [['slug' => 'erp.access', 'name' => 'Acessar o ERP', 'group' => 'ERP', 'description' => null, 'role' => true, 'override' => null, 'effective' => true],
        ['slug' => 'erp.units.view', 'name' => 'Ver unidades', 'group' => 'ERP Cadastros', 'description' => null, 'role' => false, 'override' => 'deny', 'effective' => false]]]]), 'real');
$common($html, 'AP-150', 'Permissões de Usuários');
$assert(str_contains($html, 'data-api-toggle') && str_contains($html, '/api/v1/erp-permissions') && substr_count($html, 'data-api-toggle') === 4 && substr_count($html, ' disabled>') >= 2
    && str_contains($html, '/api/v1/erp-users/5/permissions') && str_contains($html, '<option value="deny" selected>') && str_contains($html, '<option value="5" selected>') && str_contains($html, 'Fechada'), 'AP-150: matriz por papel e exceção por usuário');
$html = $agreementPage('AP-150', 'pages/settings/admin', $adData('permissions', ['canManageAdmin' => false, 'matrix' => $adMatrix, 'erpUsers' => $adUsers, 'selectedUser' => null, 'userPermissions' => null]));
$assert(substr_count($html, 'data-api-toggle') === 4 && substr_count($html, 'data-api-toggle') === substr_count($html, '"disabled') + substr_count($html, ' disabled>') && !str_contains($html, 'data-api-select'), 'AP-150: só leitura sem erp.permissions.manage');
$assert($AD::selected('5', $adUsers['rows']) === 5 && $AD::selected('7', $adUsers['rows']) === null && $AD::selected('x', $adUsers['rows']) === null, 'AP-150: usuário escolhido só do escopo');
$assert($AD::effect(null) === 'inherit' && $AD::effect('deny') === 'deny' && $AD::effect('bogus') === 'inherit' && $AD::size(null) === '—' && $AD::size(512) === '512 B' && $AD::size(1048576) === '1,0 MB'
    && $AD::report('delinquency') === 'delinquency' && $AD::report('../x') === null, 'administração: regras puras');

// Continuações do Operacional no formulário: chamar lista de espera e gerar a próxima manutenção.
$actionForm = static fn (string $slug, string $page, array $values): string => $render('pages/registry/form', $layoutData->invoke($panel, $user, $page, [
    'title' => 'Registro', 'definition' => Source\Services\Erp\Registry\Definitions::get($slug), 'recordId' => 8, 'values' => $values + ['id' => 8, 'condominium_id' => 1],
    'errors' => [], 'history' => [], 'condominiums' => [['id' => 1, 'name' => 'Residencial Aurora']], 'units' => [], 'refs' => [], 'canManage' => true,
    'registryAttachment' => null, 'occurrenceTicket' => null, 'recordAction' => Source\Controllers\Erp\Connect\Registry::recordAction($slug, 8, $values),
], 'Registro'));
// Busca do CNPJ com mapa de campos (ADR 0312): fornecedores, advogados e pessoas.
foreach ([['suppliers', 'AP-010', '{&quot;legal_name&quot;:&quot;razao_social&quot;,&quot;trade_name&quot;:&quot;nome_fantasia&quot;'], ['lawyers', 'AP-016', '{&quot;firm&quot;:&quot;razao_social&quot;'], ['residents', 'AP-005', '{&quot;name&quot;:&quot;razao_social&quot;']] as [$cnpjSlug, $cnpjPage, $cnpjMap]) {
    $cnpjHtml = $render('pages/registry/form', $layoutData->invoke($panel, $user, $cnpjPage, ['title' => 'Novo', 'definition' => Source\Services\Erp\Registry\Definitions::get($cnpjSlug), 'recordId' => null,
        'values' => ['condominium_id' => 1], 'errors' => [], 'history' => [], 'condominiums' => [['id' => 1, 'name' => 'Residencial Aurora']], 'units' => [], 'refs' => [], 'canManage' => true,
        'registryAttachment' => null, 'occurrenceTicket' => null, 'recordAction' => null], 'Novo'));
    $assert(preg_match('/name="document"[^>]*data-erp-cnpj-lookup data-cnpj-map="' . preg_quote($cnpjMap, '/') . '/', $cnpjHtml) === 1, "{$cnpjPage}: CNPJ busca na Receita e preenche os campos do cadastro (ADR 0312)");
}
$cnpjHtml = $render('pages/registry/form', $layoutData->invoke($panel, $user, 'AP-010', ['title' => 'Fornecedor', 'definition' => Source\Services\Erp\Registry\Definitions::get('suppliers'), 'recordId' => 3,
    'values' => ['id' => 3], 'errors' => [], 'history' => [], 'condominiums' => [], 'units' => [], 'refs' => [], 'canManage' => false, 'registryAttachment' => null, 'occurrenceTicket' => null, 'recordAction' => null], 'Fornecedor'));
$assert(!str_contains($cnpjHtml, 'data-erp-cnpj-lookup'), 'AP-010: somente leitura, sem busca do CNPJ');
$tariffHtml = $render('pages/registry/form', $layoutData->invoke($panel, $user, 'AP-043', ['title' => 'Nova tarifa', 'definition' => Source\Services\Erp\Registry\Definitions::get('tariffs'), 'recordId' => null,
    'values' => ['condominium_id' => 1, 'kind' => 'gas'], 'errors' => [], 'history' => [], 'condominiums' => [['id' => 1, 'name' => 'Residencial Aurora']], 'units' => [], 'refs' => [], 'canManage' => true,
    'registryAttachment' => null, 'occurrenceTicket' => null, 'recordAction' => null], 'Nova tarifa'));
$assert(str_contains($tariffHtml, 'data-erp-kg-converter') && str_contains($tariffHtml, 'id="kg-converter"') && str_contains($tariffHtml, 'data-kg-apply'), 'AP-043: conversor de kg para m³ do gás no formulário de Tarifas (ADR 0787)');
$assert(str_contains($tariffHtml, 'name="band"'), 'AP-043: faixa pronta (Tarifa fixa, 0 a 5...) no formulário de Tarifas (ADR 0787)');

// Recibo do prestador na despesa (ADR 0827): formulário com o fornecedor sugerido, recibo emitido com Imprimir e Cancelar,
// e só leitura para quem não grava lançamentos.
$srBase = ['entry_id' => 41, 'cancelled' => [], 'back' => '/financeiro/contas-a-pagar', 'methods' => Source\Services\Erp\ServiceReceipts::PAYMENT_METHODS,
    'suggest' => ['provider_name' => 'José da Silva', 'provider_document' => '529.982.247-25', 'service_description' => 'Poda das árvores', 'paid_on' => '2026-12-10', 'place' => 'Conselheiro Lafaiete', 'amount_cents' => 65000]];
$srForm = static fn (array $receipt): string => $render('pages/registry/form', $layoutData->invoke($panel, $user, 'AP-022', ['title' => 'Despesa', 'definition' => Source\Services\Erp\Registry\Definitions::get('payables'), 'recordId' => 41,
    'values' => ['id' => 41, 'condominium_id' => 1], 'errors' => [], 'history' => [], 'condominiums' => [['id' => 1, 'name' => 'Residencial Aurora']], 'units' => [], 'refs' => [], 'canManage' => true,
    'registryAttachment' => null, 'occurrenceTicket' => null, 'recordAction' => null, 'serviceReceipt' => $receipt], 'Despesa'));
$srHtml = $srForm($srBase + ['active' => null, 'can_issue' => true, 'canManage' => true]);
$assert(str_contains($srHtml, 'id="recibo-prestador"') && str_contains($srHtml, 'action="' . erp_url('/financeiro/lancamentos/41/recibo-prestador') . '"')
    && str_contains($srHtml, 'value="José da Silva"') && str_contains($srHtml, 'name="provider_document" value="529.982.247-25"') && str_contains($srHtml, 'R$ 650,00')
    && str_contains($srHtml, 'name="payment_method"') && str_contains($srHtml, 'value="/financeiro/contas-a-pagar"') && str_contains($srHtml, 'Gerar recibo'), 'AP-022: formulário do recibo do prestador com o fornecedor e o valor da despesa (ADR 0827)');
$srIssued = ['id' => 9, 'amount_cents' => 65000, 'provider_name' => 'José da Silva', 'paid_on' => '2026-12-10', 'payment_method_label' => 'Pix'];
$srHtml = $srForm(['active' => $srIssued, 'can_issue' => false, 'canManage' => true, 'cancelled' => [['id' => 8, 'cancel_reason' => 'Nome errado']]] + $srBase);
$assert(str_contains($srHtml, 'Recibo nº 9') && str_contains($srHtml, 'href="' . erp_url('/financeiro/lancamentos/41/recibo-prestador/9') . '"') && str_contains($srHtml, '/recibo-prestador/9/cancelar')
    && str_contains($srHtml, 'nº 8</a> (Nome errado)') && !str_contains($srHtml, 'Gerar recibo</button>'), 'AP-022: recibo emitido com Imprimir, Cancelar e os cancelados (ADR 0827)');
$srHtml = $srForm(['active' => $srIssued, 'can_issue' => false, 'canManage' => false] + $srBase);
$assert(str_contains($srHtml, 'Imprimir') && !str_contains($srHtml, '/cancelar"') && !str_contains($srHtml, 'name="provider_name"'), 'AP-022: recibo do prestador só leitura sem erp.entries.manage (ADR 0827)');

// Várias unidades num lançamento (ADR 0313), pela janela "Selecionar unidades" (ADR 0833): só ao criar, com as unidades do escopo,
// bloco e proprietário/inquilino, o resumo no campo, os campos escondidos e a forma de divisão.
$entryUnitRows = [['id' => 5, 'condominium_id' => 1, 'label' => '01', 'block' => 'A', 'owner' => 'Maria <Dona>', 'tenant' => ''],
    ['id' => 6, 'condominium_id' => 1, 'label' => '<303>', 'block' => '', 'owner' => '', 'tenant' => 'João']];
$entryUnitsForm = static fn (bool $entryUnits, array $values = [], array $errors = []): string => $render('pages/registry/form', $layoutData->invoke($panel, $user, 'AP-023', ['title' => 'Nova', 'definition' => Source\Services\Erp\Registry\Definitions::get('receivables'), 'recordId' => null,
    'values' => $values + ['condominium_id' => 1], 'errors' => $errors, 'history' => [], 'condominiums' => [['id' => 1, 'name' => 'Residencial Aurora']], 'units' => [['id' => 5, 'condominium_id' => 1, 'label' => '01'], ['id' => 6, 'condominium_id' => 1, 'label' => '<303>']],
    'refs' => [], 'canManage' => true, 'registryAttachment' => null, 'occurrenceTicket' => null, 'recordAction' => null, 'entryUnits' => $entryUnits, 'entryUnitRows' => $entryUnits ? $entryUnitRows : []], 'Nova'));
$html = $entryUnitsForm(true, ['unit_id' => '5', 'extra_unit_ids' => ['6'], 'unit_amount_mode' => 'split'], ['extra_unit_ids' => 'Unidade <303>: inválida']);
$assert(str_contains($html, 'data-entry-units') && str_contains($html, 'id="entry-units-dialog"') && str_contains($html, 'value="6" data-label="&lt;303&gt;" data-entry-unit checked')
    && str_contains($html, 'name="extra_unit_ids[]" value="6"') && str_contains($html, 'name="unit_id" value="5"') && str_contains($html, '01, &lt;303&gt;')
    && str_contains($html, 'Maria &lt;Dona&gt;') && str_contains($html, 'Inquilino: João') && str_contains($html, 'value="split" selected')
    && str_contains($html, 'Unidade &lt;303&gt;: inválida') && str_contains($html, 'href="#f-extra_unit_ids">Unidades</a>') && substr_count($html, 'name="unit_id"') === 1,
    'AP-023: janela Selecionar unidades com as marcadas, escapadas, resumo, campos escondidos, forma de divisão e o erro no resumo');
$html = $entryUnitsForm(true);
$assert(str_contains($html, 'Nenhuma unidade') && str_contains($html, 'data-entry-units-mode hidden') && !str_contains($html, 'name="extra_unit_ids[]"'),
    'AP-023: sem unidade escolhida, campo vazio e sem forma de divisão');
$assert(str_contains($entryUnitsForm(false), '<select class="erp-select" id="f-unit_id" name="unit_id"'), 'AP-023: ao editar, o campo Unidade continua o de sempre');
$assert(!str_contains($entryUnitsForm(false), 'data-entry-units'), 'AP-023: sem a opção ao editar ou sem permissão');

// Inquilino e proprietário na ficha da unidade (ADR 0311): busca, nova pessoa, faturas e datas.
$occupantsForm = static fn (?array $occupants): string => $render('pages/registry/form', $layoutData->invoke($panel, $user, 'AP-006', [
    'title' => '101', 'definition' => Source\Services\Erp\Registry\Definitions::get('units'), 'recordId' => 8, 'values' => ['id' => 8, 'condominium_id' => 1, 'number' => '101', 'type' => 'apartamento', 'status' => 'active'],
    'errors' => [], 'history' => [], 'condominiums' => [['id' => 1, 'name' => 'Residencial Aurora']], 'units' => [], 'refs' => [], 'canManage' => true,
    'registryAttachment' => null, 'occurrenceTicket' => null, 'recordAction' => null, 'unitOccupants' => $occupants,
], '101'));
$html = $occupantsForm(['unitId' => 8, 'owner' => [['id' => 3, 'name' => 'Dona <Ana>', 'starts_on' => '2025-02-01']], 'tenant' => [], 'payer_role' => 'owner', 'canInvoices' => false]);
$assert(str_contains($html, 'data-erp-unit-occupants') && str_contains($html, '/api/v1/units/8/occupant-change') && str_contains($html, 'Dona &lt;Ana&gt;') && str_contains($html, 'desde 01/02/2025')
    && str_contains($html, 'data-unit-occupant-open="tenant" data-has-current="0"') && str_contains($html, 'Informar inquilino') && str_contains($html, 'Trocar proprietário')
    && str_contains($html, 'value="next_only" disabled') && str_contains($html, 'value="none" checked') && str_contains($html, 'name="person_document" inputmode="numeric" maxlength="18" data-mask="document" data-erp-cnpj-lookup') && str_contains($html, 'Registrar histórico de entrada/saída')
    && str_contains($html, 'saem em nome do o proprietário') === false && str_contains($html, 'Código CIB'), 'AP-006: inquilino e proprietário na ficha da unidade (ADR 0311)');
$html = $occupantsForm(null);
$assert(!str_contains($html, 'data-erp-unit-occupants'), 'AP-006: sem permissão em pessoas, sem o quadro de inquilino e proprietário');

$html = $actionForm('reservations', 'AP-113', ['status' => 'inactive']);
$save('page-ap-113-waitlist', $html);
$assert(str_contains($html, 'data-erp-record-action data-kind="waitlist" data-api="https://' . $smokeHost . '/api/v1/reservations/8/call-waitlist"') && str_contains($html, 'Chamar lista de espera'), 'AP-113: reserva cancelada chama a lista de espera');
$assert(!str_contains($actionForm('reservations', 'AP-113', ['status' => 'confirmed']), 'data-erp-record-action'), 'AP-113: reserva válida não chama a lista');
$html = $actionForm('maintenances', 'AP-110', ['status' => 'done', 'frequency' => 'mensal']);
$save('page-ap-110-next', $html);
$assert(str_contains($html, 'data-kind="next" data-api="https://' . $smokeHost . '/api/v1/maintenances/8/next"') && str_contains($html, 'Gerar próxima'), 'AP-110: manutenção concluída recorrente gera a próxima');
$assert(!str_contains($actionForm('maintenances', 'AP-110', ['status' => 'done', 'frequency' => 'unica']), 'data-erp-record-action') && !str_contains($actionForm('maintenances', 'AP-110', ['status' => 'active', 'frequency' => 'mensal']), 'data-erp-record-action'), 'AP-110: única ou não concluída não gera próxima');

// Painéis do condomínio (AP-002) e da unidade (AP-003), ADR 0054 e 0071.
$condoPanel = ['condominium' => ['id' => 7, 'name' => 'Residencial <Aurora>', 'status' => 'active'], 'as_of' => '2026-11-09',
    'occupancy' => ['units' => 40, 'occupied' => 36, 'vacant' => 4, 'rate' => 90.0],
    'finance' => ['bank_balance_cents' => 4567890, 'bank_accounts' => [['id' => 1, 'name' => 'Itaú <principal>', 'is_main' => true, 'received_cents' => 100000, 'paid_cents' => 50000, 'balance_cents' => 4567890]],
        'delinquency_cents' => 300000, 'delinquency_charges_cents' => 12345, 'delinquent_units' => 3, 'buckets' => ['1-30' => 100000, '31-60' => 0, '61-90' => 50000, '90+' => 150000],
        'competence' => '2026-11', 'closing_status' => 'open', 'competence_result_cents' => -2000],
    'operations' => ['as_of' => '2026-11-09', 'condominium_id' => 7, 'cards' => $operationalCards, 'alerts' => $operationalAlerts]];
// O painel do condomínio (AP-002) foi fundido na visão geral (ADR 0154): mesmos números dentro de show.
$html = $render('pages/condominiums/show', $layoutData->invoke($panel, $user, 'AP-004', ['condominium' => ['id' => 7, 'name' => 'Residencial <Aurora>', 'document' => null, 'status' => 'active'],
    'condoPanel' => $condoPanel, 'condoPanelError' => null], 'Residencial <Aurora>'));
$save('page-ap-004-overview-panel', $html);
$assert(str_contains($html, 'data-erp-condo-panel') && str_contains($html, '36 ocupadas · 4 vagas (90,0%)') && str_contains($html, 'R$ 45.678,90') && str_contains($html, 'Itaú &lt;principal&gt;')
    && str_contains($html, 'encargos R$ 123,45') && str_contains($html, 'Resultado de 11/2026') && str_contains($html, 'Competência Aberta') && str_contains($html, 'Acima de 90 dias')
    && str_contains($html, 'Manutenções atrasadas') && str_contains($html, 'Identificação') && str_contains($html, 'Cadastros do condomínio') && str_contains($html, 'Rotina'), 'AP-004: visão geral com ocupação, financeiro, alertas e identificação');
$html = $render('pages/condominiums/show', $layoutData->invoke($panel, $user, 'AP-004', ['condominium' => ['id' => 7, 'name' => 'Residencial Aurora', 'document' => null, 'status' => 'active'],
    'condoPanel' => null, 'condoPanelError' => 'Seu perfil não tem permissão para todos os indicadores do condomínio (financeiro e fechamento).'], 'Residencial Aurora'));
$assert(!str_contains($html, 'data-erp-condo-panel') && str_contains($html, 'permissão para todos os indicadores') && str_contains($html, 'Identificação'), 'AP-004: sem financeiro, aviso no lugar dos indicadores');
$assert(!isset($catalog['pages']['AP-002']), 'AP-002 fundido na visão geral: fora do menu');

$unitPanel = ['unit' => ['id' => 9, 'condominium_id' => 7, 'condominium_name' => 'Residencial Aurora', 'label' => 'A-101', 'block' => 'A', 'number' => '101', 'type' => 'apartamento', 'ideal_fraction' => 0.025, 'address' => 'Rua das Flores, 10 · unidade A-101 · Campinas/SP'], 'as_of' => '2026-11-09',
    'people' => [['id' => 1, 'name' => 'Ana <Souza>', 'relationship' => 'owner', 'document' => '52998224725', 'phone' => '11999990000', 'email' => 'ana@example.com',
        'starts_on' => '2024-03-01', 'ends_on' => null, 'billing_by_email' => true, 'notices_opt_out' => false, 'notes' => 'Prefere <WhatsApp>', 'has_portal_account' => false,
        'other_units' => [['unit_id' => 30, 'label' => 'Sala 7', 'condominium_name' => 'Edifício Beta', 'relationship' => 'tenant']]]],
    'finance' => ['overdue' => [['id' => 3, 'description' => 'Taxa <outubro>', 'competence' => '2026-10', 'due_on' => '2026-10-10', 'amount_cents' => 80000, 'days_late' => 30, 'bucket' => '1-30']],
        'overdue_cents' => 80000, 'charges_cents' => 2400, 'max_days_late' => 30,
        'upcoming' => [['id' => 4, 'description' => 'Taxa novembro', 'competence' => '2026-11', 'due_on' => '2026-11-10', 'amount_cents' => 80000]],
        'agreements' => [['id' => 2, 'status' => 'breached', 'total_cents' => 150000, 'installments' => 3, 'first_due_on' => '2026-08-10']]],
    'documents' => [['id' => 5, 'kind_label' => 'Certidão de débitos', 'verification_display' => 'ABCD-EFGH', 'issued_at' => '2026-11-01 10:00:00', 'status' => 'issued']],
    'operations' => ['deliveries_waiting' => 1, 'reservations_upcoming' => 2, 'occurrences_open' => 1, 'vehicles' => 1, 'pets' => 0]];
$unitData = static fn (array $over = []): array => $over + ['unitPanelReady' => true, 'unitPanel' => $unitPanel, 'unitPanelUnits' => [['id' => 9, 'condominium_id' => 7, 'label' => 'A-101'], ['id' => 10, 'condominium_id' => 7, 'label' => 'A-102']], 'unitPanelSelected' => 9, 'unitPanelError' => null];
Source\Support\Erp\CondominiumContext::use([['id' => 7, 'name' => 'Residencial Exemplo']], 7);
$html = $agreementPage('AP-003', 'pages/condominiums/unit-panel', $unitData(), 'real');
$common($html, 'AP-003', 'Unidade A-101');
$assert(str_contains($html, 'data-erp-unit-panel') && str_contains($html, 'R$ 824,00') && str_contains($html, 'Taxa &lt;outubro&gt;') && str_contains($html, 'Ana &lt;Souza&gt;') && str_contains($html, 'Proprietário')
    && str_contains($html, 'Quebrado') && str_contains($html, 'ABCD-EFGH') && str_contains($html, '<option value="9" selected>') && str_contains($html, 'data-erp-autosubmit')
    && str_contains($html, '1 entrega(s) · 1 ocorrência(s) · 2 reserva(s)'), 'AP-003: painel da unidade');
$assert(str_contains($html, 'data-erp-modal-open="person-card-1"') && str_contains($html, '<dialog class="erp-modal erp-modal--wide erp-person-card" id="person-card-1"')
    && str_contains($html, '529.982.247-25') && str_contains($html, 'href="tel:+5511999990000"') && str_contains($html, '(11) 99999-0000') && str_contains($html, '01/03/2024')
    && str_contains($html, 'Sala 7') && str_contains($html, 'Edifício Beta') && str_contains($html, 'Prefere &lt;WhatsApp&gt;') && str_contains($html, 'Rua das Flores, 10')
    && str_contains($html, '/cadastros/proprietarios-e-inquilinos/1') && str_contains($html, 'data-move-term-link="saida"') && str_contains($html, 'pessoa=1&amp;tipo=entrada') && !preg_match('/<dialog[^>]*person-card-1.*?<(input|select|textarea|form)\b.*?<\/dialog>/s', $html), 'AP-003: ficha da pessoa somente leitura');
$html = $agreementPage('AP-003', 'pages/condominiums/unit-panel', $unitData(['unitPanel' => null, 'unitPanelSelected' => null]));
$assert(str_contains($html, 'Escolha uma unidade') && !str_contains($html, 'data-erp-unit-panel'), 'AP-003: sem unidade escolhida pede a escolha');
$html = $agreementPage('AP-003', 'pages/condominiums/unit-panel', $unitData(['unitPanel' => null, 'unitPanelSelected' => 99, 'unitPanelError' => 'Unidade não encontrada no seu escopo de condomínios.']));
$assert(str_contains($html, 'Unidade não encontrada') && !str_contains($html, 'Escolha uma unidade'), 'AP-003: unidade fora do escopo');
$html = $agreementPage('AP-003', 'pages/condominiums/unit-panel', $unitData(['unitPanel' => null, 'unitPanelUnits' => [], 'unitPanelSelected' => null]));
$assert(str_contains($html, 'Nenhuma unidade cadastrada'), 'AP-003: sem unidades');
$html = $agreementPage('AP-003', 'pages/condominiums/unit-panel', $unitData(['unitPanel' => null, 'unitPanelSelected' => null]));
$assert(str_contains($html, 'data-unit-occupancy') === false && str_contains($html, 'Unidade(s) neste condomínio') === false, 'AP-003: sem painel, sem marca de ocupação');
$html = $agreementPage('AP-003', 'pages/condominiums/unit-panel', $unitData(['unitPanel' => ['unit' => ['is_vacant' => true] + $unitPanel['unit']] + $unitPanel]));
$assert(str_contains($html, 'data-unit-occupancy="vazia"') && str_contains($html, 'Unidade vazia'), 'AP-003: unidade marcada como vazia (ADR 0310)');
Source\Support\Erp\CondominiumContext::reset();
$html = $agreementPage('AP-003', 'pages/condominiums/unit-panel', $unitData(['unitPanel' => null, 'unitPanelUnits' => [], 'unitPanelSelected' => null]));
$assert(str_contains($html, 'data-needs-condominium') && !str_contains($html, 'name="unidade"') && !str_contains($html, 'Nenhuma unidade cadastrada'), 'AP-003: sem condomínio na barra superior, sem filtro de unidade (ADR 0310)');

// Lista de unidades com filtro Ocupação e paginação (revisão de 15/11, ADR 0310).
if (is_file($vendor . '/movescode/pager/src/Pager.php')) require_once $vendor . '/movescode/pager/src/Pager.php';
$unitsDef = Source\Services\Erp\Registry\Definitions::all()['units'];
$unitRow = static fn (int $id, string $n, bool $vacant): array => ['id' => $id, 'condominium_id' => 7, 'condominium_name' => 'Residencial Exemplo', 'block' => null, 'number' => $n, 'type' => 'apartamento', 'floor' => null,
    'ideal_fraction' => null, 'private_area' => null, 'is_vacant' => $vacant, 'notes' => null, 'status' => 'active', 'label' => $n, 'owners' => ['Ana'], 'tenants' => []];
foreach ([['ocupadas', false], ['vazias', true]] as [$flagValue, $vacant]) {
    $unitFilters = ['condominium_id' => 7, 'include_standard' => true, 'status' => null, 'filter' => null, 'q' => 'homepage', 'page' => 2, 'flag' => $flagValue, 'per_page' => 100];
    $html = $render('pages/registry/index', $layoutData->invoke($panel, $user, 'AP-006', ['definition' => $unitsDef, 'result' => ['data' => [$unitRow(1, '101', $vacant)], 'total' => 250, 'page' => 2, 'per_page' => 100, 'pages' => 3],
        'filters' => $unitFilters, 'filterField' => 'type', 'condominiums' => [['id' => 7, 'name' => 'Residencial Exemplo']], 'canManage' => true, 'flash' => null], 'Unidades'));
    $assert(str_contains($html, 'name="ocupacao"') && str_contains($html, '<option value="' . $flagValue . '" selected>') && str_contains($html, '<th scope="col">Ocupação</th>')
        && str_contains($html, '>' . ($vacant ? 'Vazia' : 'Ocupada') . '</td>') && str_contains($html, 'Exibindo <strong>101–200</strong> de <strong>250</strong> itens')
        && str_contains($html, '<option value="100" selected>100</option>') && str_contains($html, 'ocupacao=' . $flagValue) && str_contains($html, 'q=homepag%65'), "AP-006: lista com Ocupação {$flagValue} e itens por página (ADR 0310)");
}
// Configuração em massa (ADR 0311): marcação e modal com "Manter como está"; sem gravar ou sem condomínio, nada.
$assert(str_contains($html, 'data-unit-bulk-item') && str_contains($html, 'data-unit-bulk-all') && str_contains($html, 'id="unit-bulk-settings"') && str_contains($html, 'data-condominium="7"')
    && substr_count($html, 'Manter como está</option>') === 10 && str_contains($html, 'name="due_day__clear"') && str_contains($html, 'name="postage_cents" inputmode="decimal" data-erp-money')
    && str_contains($html, 'Nenhuma (tirar)'), 'AP-006: configuração das unidades em massa (ADR 0311)');
foreach ([['canManage' => false], ['filters' => ['condominium_id' => null] + $unitFilters]] as $variant) {
    $html = $render('pages/registry/index', $layoutData->invoke($panel, $user, 'AP-006', $variant + ['definition' => $unitsDef, 'result' => ['data' => [$unitRow(1, '101', false)], 'total' => 1, 'page' => 1, 'per_page' => 50, 'pages' => 1],
        'filters' => $unitFilters, 'filterField' => 'type', 'condominiums' => [['id' => 7, 'name' => 'Residencial Exemplo']], 'canManage' => true, 'flash' => null], 'Unidades'));
    $assert(!str_contains($html, 'data-unit-bulk') && !str_contains($html, 'unit-bulk-settings'), 'AP-006: sem permissão ou sem condomínio, sem configuração em massa');
}

// Atalhos da lista de lançamentos (ADR 0313, modelo 7): marcar, copiar e excluir só com condomínio; links sempre.
$entriesDef = Source\Services\Erp\Registry\Definitions::all()['entries'];
$entryRow = ['id' => 31, 'condominium_id' => 7, 'condominium_name' => 'Residencial Exemplo', 'nature' => 'despesa', 'competence' => '2026-11', 'description' => 'Copasa <água>', 'amount_cents' => 171308,
    'due_on' => '2026-11-10', 'paid_on' => null, 'unit_id' => null, 'status' => 'active'];
$entryList = static fn (array $over): string => $render('pages/registry/index', $layoutData->invoke($panel, $user, 'AP-020', $over + ['definition' => $entriesDef, 'result' => ['data' => [$entryRow], 'total' => 1, 'page' => 1, 'per_page' => 50, 'pages' => 1],
    'filters' => ['condominium_id' => 7, 'include_standard' => true, 'status' => null, 'filter' => null, 'q' => null, 'page' => 1, 'per_page' => 50], 'filterField' => 'nature',
    'condominiums' => [['id' => 7, 'name' => 'Residencial Exemplo']], 'canManage' => true, 'flash' => null], 'Lançamentos'));
$html = $entryList([]);
$save('page-ap-020-shortcuts', $html);
$assert(str_contains($html, 'data-entry-shortcuts') && str_contains($html, '/financeiro/lancar-receita"') && str_contains($html, '/financeiro/lancar-despesa"') && str_contains($html, '/importacoes/lancamentos-planilha"')
    && str_contains($html, 'situacao=inactive') && str_contains($html, 'data-entry-pick') && str_contains($html, 'value="31" data-entry-pick') && str_contains($html, 'id="entry-copy-dialog"') && str_contains($html, '/api/v1/entries/copy')
    && str_contains($html, '/api/v1/entries/cancel') && str_contains($html, 'Marcar o lançamento Copasa &lt;água&gt;'), 'AP-020: atalhos, marcação, copiar e excluir (ADR 0313)');
$assert(preg_match("~data-entry-shortcuts[^>]*>\\s*<input type='hidden' name='csrf' value='[0-9a-f]{64}'/>~", $html) === 1, 'AP-020: barra de atalhos leva o token CSRF que copiar e excluir mandam no cabeçalho (ADR 0784)');
$html = $entryList(['filters' => ['condominium_id' => null, 'include_standard' => true, 'status' => null, 'filter' => null, 'q' => null, 'page' => 1, 'per_page' => 50]]);
$assert(str_contains($html, 'data-entry-shortcuts') && !str_contains($html, 'data-entry-pick') && !str_contains($html, 'entry-copy-dialog') && str_contains($html, 'escolha um condomínio na barra superior'), 'AP-020: sem condomínio, atalhos sem marcação');
$assert(!str_contains($entryList(['canManage' => false]), 'data-entry-shortcuts'), 'AP-020: só consulta, sem atalhos');
// Download das listas (ADR 0314, modelo 3): PDF, Excel e CSV com os filtros da tela; lista vazia sem botão.
$html = $entryList(['filters' => ['condominium_id' => 7, 'include_standard' => true, 'status' => 'active', 'filter' => 'despesa', 'q' => 'Copasa', 'page' => 2, 'per_page' => 50]]);
$assert(str_contains($html, 'erp-download') && str_contains($html, '>Download</summary>') && str_contains($html, 'baixar=pdf') && str_contains($html, 'baixar=xlsx') && str_contains($html, 'baixar=csv')
    && str_contains($html, 'condominio=7&amp;situacao=active&amp;tipo=despesa&amp;q=Copasa&amp;baixar=pdf') && !str_contains($html, 'pagina=2&amp;baixar'), 'listas: Download com os filtros (ADR 0314)');
$assert(!str_contains($entryList(['result' => ['data' => [], 'total' => 0, 'page' => 1, 'per_page' => 50, 'pages' => 0]]), 'erp-download'), 'listas: sem linhas, sem Download');

// Termo de entrada e de saída (ADR 0311): edição com palavras-chave e termo para imprimir.
$termCurrent = ['condominium_id' => 7, 'kind' => 'saida', 'body' => "Texto <b>@morador</b>", 'source' => 'general', 'updated_at' => null];
$html = $render('pages/condominiums/move-terms', $layoutData->invoke($panel, $user, 'AP-006', ['termCondominiums' => [['id' => 7, 'name' => 'Residencial Exemplo']], 'termCondominium' => 7,
    'termKind' => 'saida', 'termGlobal' => true, 'termCurrent' => $termCurrent, 'termDraft' => null, 'termError' => null, 'flash' => null], 'Termo de entrada/saída'));
$assert(str_contains($html, 'data-erp-move-term') && str_contains($html, '<option value="geral">Geral (Connect)</option>') && str_contains($html, '<option value="saida" selected>')
    && str_contains($html, 'Texto &lt;b&gt;@morador&lt;/b&gt;</textarea>') && str_contains($html, 'data-move-term-keyword="@linhaAssinatura"') && str_contains($html, 'usa o texto geral da Connect')
    && str_contains($html, 'name="condominium_id" value="7"'), 'AP-006: texto do termo de entrada/saída (ADR 0311)');
$html = $render('pages/condominiums/move-terms', $layoutData->invoke($panel, $user, 'AP-006', ['termCondominiums' => [], 'termCondominium' => null,
    'termKind' => 'entrada', 'termGlobal' => false, 'termCurrent' => null, 'termDraft' => null, 'termError' => null, 'flash' => null], 'Termo de entrada/saída'));
$assert(!str_contains($html, 'data-erp-move-term') && !str_contains($html, 'Geral (Connect)</option>') && str_contains($html, 'Escolha um condomínio'), 'AP-006: termo sem condomínio e sem acesso geral');
$html = $render('pages/condominiums/move-term', $layoutData->invoke($panel, $user, 'AP-006', ['moveTerm' => ['kind' => 'entrada', 'title' => 'Termo de entrada', 'source' => 'default',
    'html' => Source\Services\Erp\UnitMoveTerms::fill("Eu, @morador.\n\n@linhaAssinatura", ['morador' => 'Ana <i>']), 'condominium' => 'Residencial <Exemplo>', 'unit' => '101', 'person' => 'Ana', 'created_on' => '2026-11-16'],
    'moveTermError' => null, 'moveTermUnit' => 5], 'Termo de entrada'));
$assert(str_contains($html, 'data-erp-print') && str_contains($html, '<p>Eu, Ana &lt;i&gt;.</p>') && str_contains($html, 'erp-move-term__sign') && str_contains($html, 'Residencial &lt;Exemplo&gt;')
    && str_contains($html, 'painel-da-unidade?unidade=5'), 'AP-006: termo de entrada para imprimir');
$html = $render('pages/condominiums/move-term', $layoutData->invoke($panel, $user, 'AP-006', ['moveTerm' => null, 'moveTermError' => 'Unidade não encontrada no seu acesso.', 'moveTermUnit' => null], 'Termo'));
$assert(!str_contains($html, 'data-erp-print') && str_contains($html, 'Unidade não encontrada no seu acesso.'), 'AP-006: termo fora do escopo');

// Cadastro rápido de unidades e fração ideal/área em grade (ADR 0140).
$html = $render('pages/condominiums/unit-batch', $layoutData->invoke($panel, $user, 'AP-006', ['batchCondominiums' => [['id' => 7, 'name' => 'Residencial <Exemplo>']], 'batchSelected' => 7, 'batchTypes' => Source\Services\Erp\UnitBatch::TYPES], 'Cadastro rápido de unidades'));
$save('unit-batch', $html);
$common($html, 'cadastro rápido', 'Cadastro rápido de unidades');
$assert(str_contains($html, 'data-erp-unit-batch data-api="https://' . $smokeHost . '/api/v1/unit-batches"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, '<option value="7" selected>Residencial &lt;Exemplo&gt;</option>')
    && str_contains($html, 'name="units_per_floor"') && str_contains($html, 'data-unit-batch-preview hidden'), 'cadastro rápido: formulário, API e CSRF');
$html = $render('pages/condominiums/unit-batch', $layoutData->invoke($panel, $user, 'AP-006', ['batchCondominiums' => [], 'batchSelected' => null, 'batchTypes' => Source\Services\Erp\UnitBatch::TYPES], 'Cadastro rápido de unidades'));
$assert(str_contains($html, 'Nenhum condomínio no seu acesso') && !str_contains($html, 'data-unit-batch-form'), 'cadastro rápido: sem condomínio');
$measureUnit = static fn (int $id, string $label, ?float $f, ?float $a): array => ['id' => $id, 'label' => $label, 'block' => null, 'number' => $label, 'floor' => '1', 'type' => 'apartamento', 'ideal_fraction' => $f, 'private_area' => $a];
$measures = ['condominium_id' => 7, 'units' => [$measureUnit(1, '101', 0.25, 50.0), $measureUnit(2, '<102>', null, 72.5), $measureUnit(3, '103', null, null)], 'fraction_sum' => 0.25, 'area_sum' => 122.5, 'missing_fraction' => 2, 'missing_area' => 1, 'complete' => false];
$measuresData = static fn (array $over = []): array => $over + ['measuresReady' => true, 'measures' => $measures, 'measuresError' => null, 'canManageMeasures' => true];
Source\Support\Erp\CondominiumContext::use([['id' => 7, 'name' => 'Residencial Exemplo']], 7);
$html = $agreementPage('AP-167', 'pages/condominiums/unit-measures', $measuresData(), 'real');
$assert(str_contains($html, 'data-erp-unit-measures data-api="https://' . $smokeHost . '/api/v1/unit-measures" data-condominium="7"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, '&lt;102&gt;') && !str_contains($html, '<102>')
    && substr_count($html, 'name="ideal_fraction"') === 3 && str_contains($html, 'value="0,250000"') && str_contains($html, 'value="72,50"') && str_contains($html, 'data-unit-measures-distribute="area"') && str_contains($html, '25,0000%'), 'AP-167: grade editável, escapada, com API e CSRF');
$html = $agreementPage('AP-167', 'pages/condominiums/unit-measures', $measuresData(['canManageMeasures' => false]));
$assert(!str_contains($html, 'name="ideal_fraction"') && !str_contains($html, 'data-unit-measures-distribute') && str_contains($html, '0,250000'), 'AP-167: só leitura sem permissão de alterar');
$html = $agreementPage('AP-167', 'pages/condominiums/unit-measures', $measuresData(['measures' => ['units' => []] + $measures]));
$assert(str_contains($html, 'Nenhuma unidade ativa') && str_contains($html, 'cadastro rápido'), 'AP-167: sem unidades sugere o cadastro rápido');
Source\Support\Erp\CondominiumContext::reset();
$html = $agreementPage('AP-167', 'pages/condominiums/unit-measures', $measuresData(['measures' => null]));
$assert(str_contains($html, 'Escolha um condomínio'), 'AP-167: sem condomínio na barra superior');

// Segurança da conta (2FA no próprio ERP): estados ativa com códigos novos, configuração e servidor sem chave.
$security = static fn (array $state): string => $render('pages/auth/security', $layoutData->invoke($panel, $user, null, $state + ['twoFactorEnabled' => false, 'twoFactorConfigured' => true, 'twoFactorEnforced' => false, 'twoFactorSetup' => null, 'recoveryCodes' => [], 'recoveryRemaining' => 0], 'Segurança da conta'));
$html = $security(['twoFactorEnabled' => true, 'recoveryCodes' => ['AAAA-BBBB', '<b>x</b>'], 'recoveryRemaining' => 8]);
$assert(str_contains($html, 'AAAA-BBBB') && str_contains($html, '&lt;b&gt;x&lt;/b&gt;') && str_contains($html, 'value="recovery"') && str_contains($html, 'value="disable"'), 'segurança: 2FA ativo, códigos escapados, renovar e desativar');
$assert(!str_contains($security(['twoFactorEnabled' => true, 'twoFactorEnforced' => true]), 'value="disable"'), 'segurança: 2FA obrigatório não oferece desativar');
$html = $security(['twoFactorSetup' => ['secret' => 'JBSWY3DPEHPK3PXP', 'uri' => 'otpauth://totp/Connect%20ERP:ana?secret=JBSWY3DPEHPK3PXP']]);
$assert(str_contains($html, 'JBSW Y3DP EHPK 3PXP') && str_contains($html, 'value="confirm"') && (bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html), 'segurança: configuração com chave, código e CSRF');
$uri = 'otpauth://totp/Connect%20ERP:ana?secret=JBSWY3DPEHPK3PXP';
$html = $security(['twoFactorSetup' => ['secret' => 'JBSWY3DPEHPK3PXP', 'uri' => $uri, 'qr' => Source\Support\QrCode::svg($uri, 196, 'QR code para o aplicativo autenticador')]]);
$assert(str_contains($html, '<figure class="erp-qr"><svg role="img" aria-label="QR code para o aplicativo autenticador"') && !str_contains($html, '<?xml'), 'segurança: QR code do 2FA gerado no servidor, em SVG embutido');
$assert(!str_contains($security(['twoFactorSetup' => ['secret' => 'JBSWY3DPEHPK3PXP', 'uri' => $uri, 'qr' => null]]), 'erp-qr'), 'segurança: sem a biblioteca de QR a tela segue só com a chave');
$assert(str_contains($security(['twoFactorConfigured' => false]), 'CONNECT_2FA_KEY'), 'segurança: servidor sem chave avisa o administrador');
// Foto do perfil em Minha conta (ADR 0699): envio com CSRF, iniciais sem foto e Remover só quando há foto.
$html = $security([]);
$assert(str_contains($html, 'id="foto"') && str_contains($html, 'value="photo"') && str_contains($html, 'enctype="multipart/form-data"') && !str_contains($html, 'value="photo_remove"') && str_contains($html, 'cx-avatar erp-avatar erp-avatar--head') && str_contains($html, 'cx-photo-edit__cam') && str_contains($html, 'Colocar uma foto'), 'minha conta: câmera no avatar, sem foto mostra as iniciais e o envio (ADR 0730)');
$html = $security(['photo' => 'https://erp.connect.lab/storage/cache/p.jpg']);
$assert(str_contains($html, '<img src="https://erp.connect.lab/storage/cache/p.jpg"') && str_contains($html, 'value="photo_remove"') && str_contains($html, 'Trocar a foto'), 'minha conta: com foto mostra a foto, trocar e remover');

// Demonstração desligada: dashboard mostra estado vazio
putenv('ERP_DEMO_DATA=false');
$data = $layoutData->invoke($panel, $user, 'AP-001', []);
$html = $render('pages/dashboard/index', $data);
$assert(str_contains($html, 'Indicadores ainda indisponíveis') && !str_contains($html, 'R$ 1.284.530'), 'sem banco: estado vazio sem números');
[$template, $data] = $panel->pageView($user, 'AP-022');
$html = $render($template, $data);
$assert(str_contains($html, 'Nenhum registro ainda') && !str_contains($html, 'data-erp-table data-per-page'), 'demo off: listagem sem linhas fictícias');
putenv('ERP_DEMO_DATA=true');

// Login (view do Studio reaproveitada)
$studio = static fn (): Source\Core\View => new Source\Core\View($root . '/container/cms/studio/v1/', 'php');
$html = $studio()->render('components/login/login', ['head' => '<title>Entrar</title>', 'cookie' => null, 'adminBase' => $erpPrefix, 'loginEnvironment' => 'erp', 'forgotUrl' => erp_url('/recuperar-senha')]);
$assert(str_contains($html, 'action="' . $erpRoot . '/login"'), 'login: envia para o login do ERP');
$assert(str_contains($html, 'ERP CONNECT CONDOMÍNIOS') && str_contains($html, 'Esqueci minha senha'), 'login: identidade ERP e recuperação');
$assert((bool)preg_match('~name=[\x27"]csrf[\x27"]~', $html) && str_contains($html, 'type="password"'), 'login: CSRF e senha');
$save('login', $html);
$html = $studio()->render('components/login/login', ['head' => '', 'cookie' => null, 'adminBase' => '/studio', 'loginEnvironment' => 'studio']);
$assert(str_contains($html, 'MOVESOS') && str_contains($html, 'Área restrita'), 'login do Studio inalterado');

// Registro das rotas (sem despachar): grupo certo para o host e nenhuma rota repetida.
$route = new class {
    public array $paths = [];
    private string $group = '';
    public function __call(string $name, array $args): void
    {
        if ($name === 'group') { $this->group = (string)($args[0] ?? ''); return; }
        if (in_array($name, ['get', 'post'], true)) { $this->paths[] = strtoupper($name) . ' ' . ($this->group . ($args[0] === '/' && $this->group !== '' ? '' : $args[0])); }
    }
};
require $theme . 'routes.php';
$dupes = array_keys(array_filter(array_count_values($route->paths), static fn (int $n): bool => $n > 1));
$assert($dupes === [], 'rotas repetidas: ' . implode(', ', $dupes));
$expected = erp_host() ? ['GET /', 'GET /dashboard', 'GET /login', 'POST /sair', 'GET /condominios/{id}', 'GET /financeiro/contas-a-pagar', 'GET /erp/dashboard', 'GET /erp/login'] : ['GET /erp', 'GET /erp/dashboard', 'GET /erp/login', 'GET /erp/condominios/{id}', 'GET /erp/financeiro/contas-a-pagar'];
foreach ($expected as $path) $assert(in_array($path, $route->paths, true), "rota registrada: $path");
if (!erp_host()) $assert(!in_array('GET /dashboard', $route->paths, true), 'fora do host do ERP não há rotas na raiz');
$idShow = array_search((erp_host() ? '' : '/erp') . '/condominios/{id}', array_map(static fn (string $p): string => substr($p, 4), $route->paths), true);
$idUnits = array_search((erp_host() ? '' : '/erp') . '/condominios/unidades', array_map(static fn (string $p): string => substr($p, 4), $route->paths), true);
$assert($idShow !== false && $idUnits !== false && $idUnits < $idShow, '/condominios/{id} registrada depois de /condominios/unidades');
$idBatch = array_search((erp_host() ? '' : '/erp') . '/condominios/unidades/cadastro-rapido', array_map(static fn (string $p): string => substr($p, 4), $route->paths), true);
$idUnitShow = array_search((erp_host() ? '' : '/erp') . '/condominios/unidades/{id}', array_map(static fn (string $p): string => substr($p, 4), $route->paths), true);
$assert($idBatch !== false && $idUnitShow !== false && $idBatch < $idUnitShow, 'cadastro rápido registrado antes de /condominios/unidades/{id}');
echo 'Rotas registradas: ' . count($route->paths) . "\n";

ksort($kinds);
echo "Páginas por tipo: " . json_encode($kinds, JSON_UNESCAPED_UNICODE) . "\n";
printf("%d verificações, %d falhas\n", $checks, count($failures));
foreach ($failures as $f) echo "FALHA: $f\n";
exit($failures ? 1 : 0);

<?php
/**
 * Ponto dos funcionários (CN-015, ADR 0697): quem bate ponto no condomínio da barra superior (ou na equipe da Connect,
 * ?quem=equipe), o celular de cada um, o espelho do mês, os pedidos de ajuste, o QR code da portaria e o escritório.
 * Ações são POST com CSRF (TimeClockScreens). Controle interno: sem registro no INPI nem assinatura ICP-Brasil ainda.
 * @var array $currentPage @var bool $clockTeam @var ?int $clockCondo @var list<array> $clockWorkers @var list<array> $clockAdjustments
 * @var ?array $clockMirror @var ?array $clockPerson @var string $clockMonth @var list<array> $clockOffices @var ?array $clockQr
 * @var ?string $clockError @var bool $canManage @var bool $canTeam
 */
use Source\Services\Erp\TimeClockRules;

$this->layout('default');
$route = erp_url($currentPage['route']);
$who = $clockTeam ? '?quem=equipe' : '';
$link = static function (array $params) use ($route, $clockTeam): string {
    $params = array_filter(($clockTeam ? ['quem' => 'equipe'] : []) + $params, static fn ($v): bool => $v !== null && $v !== '');
    return $route . ($params === [] ? '' : '?' . http_build_query($params));
};
$zone = TimeClockRules::zone();
$time = static fn (?string $v): string => $v ? (new DateTimeImmutable($v))->setTimezone($zone)->format('H:i') : '—';
$stamp = static fn (?string $v): string => $v ? (new DateTimeImmutable($v, $zone))->setTimezone($zone)->format('d/m/Y H:i') : '—';
$weekday = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
$months = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$monthLabel = static fn (string $m): string => $months[(int)substr($m, 5, 2)] . ' de ' . substr($m, 0, 4);
$shift = static fn (string $m, int $delta): string => (new DateTimeImmutable($m . '-01'))->modify(($delta > 0 ? '+' : '') . $delta . ' month')->format('Y-m');
$methods = ['gps' => 'GPS', 'qr' => 'QR da portaria', 'adjustment' => 'Ajuste aprovado'];
$pending = array_values(array_filter($clockAdjustments, static fn (array $a): bool => $a['status'] === 'pending'));
$decided = array_slice(array_values(array_filter($clockAdjustments, static fn (array $a): bool => $a['status'] !== 'pending')), 0, 10);

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Ponto pelo app Connect Ponto: cada pessoa usa o próprio celular, ativado aqui, e só consegue bater dentro do prédio (ou do escritório, para a equipe). Localização falsa é recusada.',
    'pageActions' => $canTeam ? '<nav class="erp-disk-folders" aria-label="De quem"><a class="erp-disk-folder' . (!$clockTeam ? ' is-active' : '') . '" href="' . $this->e($route) . '">Funcionários do condomínio</a><a class="erp-disk-folder' . ($clockTeam ? ' is-active' : '') . '" href="' . $this->e($route . '?quem=equipe') . '">Equipe da Connect</a></nav>' : '',
]);
?>
<?php if (($flash ?? null) !== null): $ok = str_contains((string)$flash->getType(), 'success'); ?>
    <div class="erp-alert erp-alert--<?= $ok ? 'success' : (str_contains((string)$flash->getType(), 'warning') ? 'warning' : 'danger') ?>" role="<?= $ok ? 'status' : 'alert' ?>" data-clock-flash><?= $icon($ok ? 'check' : 'alert') ?><div><?= $flash->getText() ?></div></div>
<?php endif; ?>
<?php if ($clockError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($clockError) ?></div></div>
<?php endif; ?>

<?php if (!$clockTeam && $clockCondo === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('clock') ?></span><strong>Escolha o condomínio</strong><p>O ponto mostra os funcionários do condomínio escolhido na barra de cima.<?= $canTeam ? ' Para a equipe da Connect, use "Equipe da Connect".' : '' ?></p></div></section>
<?php else: ?>
<div class="erp-grid<?= $clockMirror !== null ? ' erp-grid--main' : '' ?>">
    <section class="erp-card" aria-labelledby="clock-workers-title">
        <div class="erp-card__head"><div><h2 id="clock-workers-title"><?= $clockTeam ? 'Equipe da Connect' : 'Funcionários' ?></h2>
            <p><?= count($clockWorkers) ?> pessoa(s). <?= $clockTeam ? 'Batem no escritório ou em qualquer prédio que atendem.' : 'Batem só no prédio deste condomínio.' ?></p></div></div>
        <?php if ($clockWorkers === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('user') ?></span><strong>Ninguém para bater ponto</strong><p><?= $clockTeam ? 'A equipe aparece aqui pelo perfil de acesso.' : 'Cadastre os funcionários em Cadastros › Funcionários.' ?></p></div>
        <?php else: ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="clock-workers-title" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Pessoa</th><th scope="col">Celular</th><th scope="col">Última marcação</th><th scope="col" class="is-num">Ações</th></tr></thead>
                <tbody><?php foreach ($clockWorkers as $w): $key = $w['type'] . ':' . $w['id']; $device = $w['device']; ?><tr<?= $clockPerson !== null && $clockPerson[0] . ':' . $clockPerson[1] === $key ? ' class="is-selected"' : '' ?>>
                    <td><strong><?= $this->e($w['name']) ?></strong><br><span class="erp-muted"><?= $this->e(trim(($w['job'] ?? '') . ($w['shift'] ? ' · ' . $w['shift'] : '')) ?: 'Equipe') ?> · CPF <?= $this->e($w['document_masked']) ?></span></td>
                    <td><?php if ($device === null): ?><span class="erp-badge erp-badge--plain">Sem celular</span>
                        <?php elseif ($device['state'] === 'active'): ?><span class="erp-badge erp-badge--success">Ativo</span><br><span class="erp-muted"><?= $this->e((string)($device['name'] ?? 'Celular')) ?></span>
                        <?php elseif (!empty($device['code_expired'])): ?><span class="erp-badge erp-badge--warning">Código vencido</span><br><span class="erp-muted">Gere um código novo.</span>
                        <?php else: ?><span class="erp-badge erp-badge--info">Código gerado</span><?php if (!empty($device['code'])): ?><br><strong class="erp-clock-code" aria-label="Código de ativação <?= $this->e(implode(' ', str_split((string)$device['code']))) ?>"><?= $this->e(substr((string)$device['code'], 0, 3) . ' ' . substr((string)$device['code'], 3)) ?></strong><?php endif; ?><br><span class="erp-muted">vale até <?= $this->e($stamp($device['code_expires_at'])) ?></span><?php endif; ?>
                        <?php if ($w['refused_7d'] > 0): ?><br><span class="erp-badge erp-badge--warning" title="Fora do local, GPS fraco ou localização falsa"><?= (int)$w['refused_7d'] ?> recusa(s) em 7 dias</span><?php endif; ?></td>
                    <td class="erp-nowrap"><?= $this->e($stamp($w['last_punch_at'])) ?></td>
                    <td class="is-num"><div class="erp-table__actions">
                        <a class="erp-btn erp-btn--sm" href="<?= $this->e($link(['pessoa' => $key, 'mes' => $clockMonth])) ?>#espelho">Espelho</a>
                        <?php if ($canManage): ?>
                            <form method="post" action="<?= $this->e($route . '/celular') ?>" data-erp-confirm="Gerar um código de ativação para <?= $this->e($w['name']) ?>? Ao ativar, o celular anterior desta pessoa para de funcionar." data-confirm-tone="primary"><?= csrf_input() ?><input type="hidden" name="tipo" value="<?= $this->e($w['type']) ?>"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><input type="hidden" name="quem" value="<?= $clockTeam ? 'equipe' : '' ?>"><button type="submit" class="erp-btn erp-btn--sm erp-btn--primary"><?= $device === null ? 'Ativar celular' : 'Novo código' ?></button></form>
                            <?php if ($device !== null && $device['state'] === 'active'): ?><form method="post" action="<?= $this->e($route . '/celular/' . (int)$device['id'] . '/desligar') ?>" data-erp-confirm="Desligar o celular de <?= $this->e($w['name']) ?>? A pessoa só volta a bater ponto com um código novo." data-confirm-tone="danger"><?= csrf_input() ?><input type="hidden" name="quem" value="<?= $clockTeam ? 'equipe' : '' ?>"><button type="submit" class="erp-btn erp-btn--sm erp-btn--ghost">Desligar</button></form><?php endif; ?>
                        <?php endif; ?>
                    </div></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>

    <?php if ($clockMirror !== null): $m = $clockMirror; ?>
        <aside class="erp-card" id="espelho" tabindex="-1" aria-labelledby="clock-mirror-title" data-clock-mirror>
            <div class="erp-card__head"><div><h2 id="clock-mirror-title">Espelho de <?= $this->e($m['worker']['name']) ?></h2><p><?= $this->e($monthLabel($m['month'])) ?> · <?= $this->e($m['hours']) ?> trabalhadas<?= $m['incomplete_days'] > 0 ? ' · ' . (int)$m['incomplete_days'] . ' dia(s) com marcação sem par' : '' ?></p></div></div>
            <nav class="erp-disk-folders" aria-label="Mês">
                <a class="erp-disk-folder" href="<?= $this->e($link(['pessoa' => $clockPerson[0] . ':' . $clockPerson[1], 'mes' => $shift($m['month'], -1)])) ?>#espelho">← <?= $this->e($monthLabel($shift($m['month'], -1))) ?></a>
                <a class="erp-disk-folder" href="<?= $this->e($link(['pessoa' => $clockPerson[0] . ':' . $clockPerson[1], 'mes' => $shift($m['month'], 1)])) ?>#espelho"><?= $this->e($monthLabel($shift($m['month'], 1))) ?> →</a>
            </nav>
            <?php
            // Férias marcadas no mês (ADR 0809): os dias entram no espelho como Férias, mesmo sem marcação.
            $vacationDates = array_flip($m['vacation_dates'] ?? []);
            $mirrorDays = [];
            foreach ($m['days'] as $d) { $mirrorDays[$d['date']] = $d; }
            foreach (array_keys($vacationDates) as $vd) { $mirrorDays[$vd] ??= ['date' => $vd, 'punches' => [], 'minutes' => 0, 'hours' => '—', 'incomplete' => false]; }
            ksort($mirrorDays);
            ?>
            <?php foreach ($m['vacations'] ?? [] as $vac): ?>
                <div class="erp-alert erp-alert--info" role="note" data-clock-vacation><?= $icon('calendar') ?><div>Férias de <?= $this->e(date('d/m/Y', (int)strtotime($vac['starts_on']))) ?> a <?= $this->e(date('d/m/Y', (int)strtotime($vac['ends_on']))) ?> (<?= (int)$vac['days'] ?> dias).</div></div>
            <?php endforeach; ?>
            <?php if ($mirrorDays === []): ?>
                <p class="erp-field__hint">Nenhuma marcação neste mês.</p>
            <?php else: ?>
                <div class="erp-table-wrap" role="region" aria-labelledby="clock-mirror-title" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Dia</th><th scope="col">Marcações</th><th scope="col" class="is-num">Horas</th></tr></thead>
                    <tbody><?php foreach ($mirrorDays as $d): $date = new DateTimeImmutable($d['date']); ?><tr<?= isset($vacationDates[$d['date']]) ? ' class="is-vacation"' : '' ?>>
                        <td class="erp-nowrap"><strong><?= $date->format('d/m') ?></strong> <span class="erp-muted"><?= $weekday[(int)$date->format('w')] ?></span></td>
                        <td><?php foreach ($d['punches'] as $i => $p): ?><span class="erp-badge erp-badge--<?= $p['method'] === 'adjustment' ? 'info' : 'plain' ?>" title="NSR <?= (int)$p['nsr'] ?> · <?= $this->e($methods[$p['method']] ?? $p['method']) ?><?= $p['offline'] ? ' · sem internet' : '' ?>"><?= $i % 2 === 0 ? 'E' : 'S' ?> <?= $this->e($time($p['punched_at'])) ?></span> <?php endforeach; ?>
                            <?php if ($d['incomplete']): ?><span class="erp-badge erp-badge--warning">sem saída</span><?php endif; ?>
                            <?php if (isset($vacationDates[$d['date']])): ?><span class="erp-badge erp-badge--info">Férias</span><?php endif; ?></td>
                        <td class="is-num"><?= $this->e($d['hours']) ?></td>
                    </tr><?php endforeach; ?></tbody>
                    <tfoot><tr><th scope="row" colspan="2">Total do mês</th><td class="is-num"><strong><?= $this->e($m['hours']) ?></strong></td></tr></tfoot>
                </table></div>
            <?php endif; ?>
            <p class="erp-field__hint">E = entrada, S = saída, na ordem do relógio. A jornada da noite conta no dia em que começou. Marcação nunca é apagada: o ajuste aprovado inclui uma nova ou tira uma das horas, e a original fica guardada.</p>
            <?php if ($canManage): $monthPunches = array_merge(...array_map(static fn (array $d): array => $d['punches'], $m['days'] ?: [['punches' => []]])); ?>
                <form method="post" action="<?= $this->e($route . '/ajustar') ?>" class="erp-form" aria-labelledby="clock-fix-title" style="margin:16px 0" data-clock-adjust><?= csrf_input() ?>
                    <h3 id="clock-fix-title">Ajustar batida</h3>
                    <p class="erp-field__hint">Para quando a pessoa esqueceu de bater ou bateu errado. O motivo é obrigatório e o ajuste fica registrado com o seu nome. A batida original nunca é apagada.</p>
                    <input type="hidden" name="pessoa" value="<?= $this->e($clockPerson[0] . ':' . $clockPerson[1]) ?>"><input type="hidden" name="mes" value="<?= $this->e($m['month']) ?>"><input type="hidden" name="quem" value="<?= $clockTeam ? 'equipe' : '' ?>">
                    <div class="erp-form__grid">
                        <label class="erp-field erp-col-12"><span>O que fazer</span><select class="erp-select" name="acao" required>
                            <option value="incluir">Incluir batida esquecida</option>
                            <option value="corrigir"<?= $monthPunches === [] ? ' disabled' : '' ?>>Corrigir o horário de uma batida</option>
                            <option value="desconsiderar"<?= $monthPunches === [] ? ' disabled' : '' ?>>Desconsiderar uma batida errada</option>
                        </select></label>
                        <label class="erp-field erp-col-12"><span>Batida (para corrigir ou desconsiderar)</span><select class="erp-select" name="marcacao">
                            <option value="">—</option>
                            <?php foreach ($monthPunches as $p): ?><option value="<?= (int)$p['id'] ?>"><?= $this->e((new DateTimeImmutable($p['punched_at']))->setTimezone($zone)->format('d/m H:i')) ?> · NSR <?= (int)$p['nsr'] ?></option><?php endforeach; ?>
                        </select></label>
                        <label class="erp-field erp-col-6"><span>Dia certo</span><input class="erp-input" type="date" name="data" max="<?= $this->e((new DateTimeImmutable('now', $zone))->format('Y-m-d')) ?>"></label>
                        <label class="erp-field erp-col-6"><span>Hora certa</span><input class="erp-input" type="time" name="hora"></label>
                        <label class="erp-field erp-col-12"><span>Motivo</span><input class="erp-input" name="motivo" required minlength="5" maxlength="255" placeholder="Ex.: esqueceu de bater a saída; confirmado com o síndico"></label>
                    </div>
                    <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary">Salvar ajuste</button></div>
                </form>
            <?php endif; ?>
            <a class="erp-btn erp-btn--block" href="<?= $this->e($link([])) ?>">Fechar o espelho</a>
        </aside>
    <?php endif; ?>
</div>

<section class="erp-card" aria-labelledby="clock-adjust-title">
    <div class="erp-card__head"><div><h2 id="clock-adjust-title">Pedidos de ajuste</h2><p><?= count($pending) ?> esperando decisão. A pessoa pede pelo app quando esqueceu de bater ou bateu errado; o gestor também pode ajustar direto no espelho da pessoa.</p></div></div>
    <?php if ($pending === [] && $decided === []): ?>
        <p class="erp-field__hint">Nenhum pedido de ajuste.</p>
    <?php else: ?>
        <ul class="erp-list">
            <?php foreach (array_merge($pending, $decided) as $a): ?>
                <li><span class="erp-list__icon"><?= $icon('clock', 'erp-icon--sm') ?></span><div class="erp-list__body">
                    <strong><?= $this->e((string)$a['worker_name']) ?> · <?= $a['kind'] === 'include' ? 'incluir marcação em ' . $this->e($stamp($a['requested_at'])) : 'desconsiderar a marcação de ' . $this->e($stamp($a['punch_at'])) ?></strong>
                    <small>“<?= $this->e((string)$a['reason']) ?>” · <?= !empty($a['by_manager']) ? 'feito no ERP por ' . $this->e((string)$a['requested_by_name']) . ' em' : 'pedido em' ?> <?= $this->e($stamp($a['created_at'])) ?><?= $a['status'] !== 'pending' ? ' · ' . ($a['status'] === 'approved' ? 'aprovado' : 'recusado') . ' em ' . $this->e($stamp($a['decided_at'])) . ($a['decision_note'] ? ' (' . $this->e((string)$a['decision_note']) . ')' : '') : '' ?></small>
                    <?php if ($a['status'] === 'pending' && $canManage): ?>
                        <form method="post" action="<?= $this->e($route . '/ajustes/' . (int)$a['id']) ?>" class="erp-form__actions" style="margin-top:8px"><?= csrf_input() ?><input type="hidden" name="quem" value="<?= $clockTeam ? 'equipe' : '' ?>">
                            <input class="erp-input" name="nota" maxlength="255" placeholder="Observação (opcional)" aria-label="Observação do ajuste de <?= $this->e((string)$a['worker_name']) ?>">
                            <button type="submit" name="decisao" value="aprovar" class="erp-btn erp-btn--sm erp-btn--primary">Aprovar</button>
                            <button type="submit" name="decisao" value="recusar" class="erp-btn erp-btn--sm erp-btn--ghost">Recusar</button>
                        </form>
                    <?php endif; ?>
                </div><span class="erp-list__meta"><span class="erp-badge erp-badge--<?= ['pending' => 'info', 'approved' => 'success', 'rejected' => 'plain'][$a['status']] ?>"><?= ['pending' => 'Pendente', 'approved' => 'Aprovado', 'rejected' => 'Recusado'][$a['status']] ?></span></span></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php if (!$clockTeam && $clockQr !== null): ?>
<section class="erp-card" aria-labelledby="clock-place-title">
    <div class="erp-card__head"><div><h2 id="clock-place-title">Local de trabalho</h2>
        <p><?= $clockQr['has_point'] ? 'O ponto do prédio no mapa é o mesmo da vistoria. O ponto vale a até ' . (int)$clockQr['radius_m'] . ' m dele (mais a folga da precisão do GPS, até 30 m).' : 'Este prédio ainda não tem ponto no mapa: ninguém consegue bater o ponto aqui.' ?></p></div></div>
    <?php if (!$clockQr['has_point']): ?>
        <div class="erp-alert erp-alert--warning" role="note"><?= $icon('alert') ?><div>Marque o ponto do prédio numa vistoria (check-in) ou pelo app Leituras ("Estou aqui").</div></div>
    <?php endif; ?>
    <p class="erp-field__hint">QR code da portaria: reserva para quando o GPS fica fraco dentro do prédio. Só vale a até 300 m do prédio.</p>
    <div class="erp-form__actions">
        <a class="erp-btn" href="<?= $this->e($route . '?qr=1') ?>" target="_blank" rel="noopener">Imprimir o QR code</a>
        <?php if ($canManage): ?><form method="post" action="<?= $this->e($route . '/qr') ?>" data-erp-confirm="Trocar o QR code? O impresso hoje na portaria deixa de valer." data-confirm-tone="danger"><?= csrf_input() ?><button type="submit" class="erp-btn erp-btn--ghost">Trocar o QR code</button></form><?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($clockTeam): ?>
<section class="erp-card" aria-labelledby="clock-office-title">
    <div class="erp-card__head"><div><h2 id="clock-office-title">Escritório da Connect</h2><p>A equipe bate ponto no escritório ou em qualquer prédio que atende. Copie a latitude e a longitude do Google Maps (clique com o botão direito no lugar).</p></div></div>
    <?php foreach (array_merge($clockOffices, $canManage ? [null] : []) as $o): ?>
        <form method="post" action="<?= $this->e($route . '/escritorio') ?>" class="erp-form" style="margin-bottom:16px"><?= csrf_input() ?>
            <?php if ($o !== null): ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><?php endif; ?>
            <div class="erp-form__grid">
                <label class="erp-field erp-col-4"><span>Nome</span><input class="erp-input" name="nome" maxlength="80" required value="<?= $this->e((string)($o['name'] ?? '')) ?>" placeholder="Escritório"<?= $canManage ? '' : ' disabled' ?>></label>
                <label class="erp-field erp-col-3"><span>Latitude</span><input class="erp-input" name="latitude" inputmode="decimal" required value="<?= $o !== null ? $this->e((string)$o['latitude']) : '' ?>" placeholder="-25.4284"<?= $canManage ? '' : ' disabled' ?>></label>
                <label class="erp-field erp-col-3"><span>Longitude</span><input class="erp-input" name="longitude" inputmode="decimal" required value="<?= $o !== null ? $this->e((string)$o['longitude']) : '' ?>" placeholder="-49.2733"<?= $canManage ? '' : ' disabled' ?>></label>
                <label class="erp-field erp-col-2"><span>Raio (m)</span><input class="erp-input" name="raio" type="number" min="30" max="300" value="<?= (int)($o['radius_m'] ?? \Source\Services\Erp\TimeClockRules::DEFAULT_RADIUS_M) ?>"<?= $canManage ? '' : ' disabled' ?>></label>
            </div>
            <?php if ($canManage): ?><div class="erp-form__actions"><label><input type="checkbox" name="ativo" value="1"<?= $o === null || $o['active'] ? ' checked' : '' ?>> Ativo</label><button type="submit" class="erp-btn erp-btn--primary"><?= $o === null ? 'Cadastrar escritório' : 'Salvar' ?></button></div><?php endif; ?>
        </form>
    <?php endforeach; ?>
</section>
<?php endif; ?>
<?php endif; ?>
<p class="erp-muted erp-trace">Ficha: <?= $this->e($currentPage['spec']) ?></p>

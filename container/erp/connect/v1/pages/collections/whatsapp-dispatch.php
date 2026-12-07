<?php
/**
 * Cobrança › Envio pelo WhatsApp (CN-026, ADR 0800): agendar o envio dos boletos do mês, que o Connect Talk faz pelo
 * número da API oficial na hora marcada, e acompanhar o resultado. Agendar e cancelar pela API /api/v1/billing-dispatches
 * (erp.js, data-erp-api-forms, CSRF no cabeçalho); a API confere de novo permissão e escopo.
 * Dados de BillingDispatchScreens::data().
 * @var array $currentPage @var ?int $dispatchContext @var string $dispatchCompetence @var list<array> $dispatchList
 * @var ?array $dispatchPreview @var ?array $dispatchDetail @var ?string $dispatchError @var bool $dispatchCanManage
 */
use Source\Services\Erp\BillingDispatches;

$this->layout('default');
$route = erp_url($currentPage['route']);
$api = static fn (string $path): string => url('/api/v1' . $path);
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$month = static fn (string $value): string => substr($value, 5, 2) . '/' . substr($value, 0, 4);
$when = static fn (?string $value): string => $value ? date('d/m/Y H:i', (int)strtotime($value)) : '—';
$date = static fn (?string $value): string => $value ? date('d/m/Y', (int)strtotime($value)) : '—';
$tone = static fn (string $status): string => match ($status) {
    'scheduled' => 'info', 'sending' => 'warning', 'done', 'read', 'delivered' => 'success', 'sent' => 'plain', 'failed' => 'danger', default => 'plain',
};
$registry = erp_url($catalog['pages']['AP-005']['route'] ?? '/cadastros/proprietarios-e-inquilinos');
$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'] . ($currentPage['section'] ? ' · ' . $currentPage['section'] : ''),
    'pageTitle' => $currentPage['name'],
    'pageLead' => 'Agende o envio dos boletos do mês pelo WhatsApp oficial da Connect. Na hora marcada, o Connect Talk manda o PDF e o link de cada boleto para quem autorizou e mostra aqui o que foi entregue e lido.',
    'pageActions' => '',
]);
?>
<div class="erp-stack" data-erp-api-forms data-condominium="<?= (int)($dispatchContext ?? 0) ?>">
    <?= csrf_input() ?>
<?php if ($dispatchContext === null): ?>
    <section class="erp-card"><div class="erp-empty"><span class="erp-empty__icon"><?= $icon('building') ?></span><strong>Escolha um condomínio</strong><p>Selecione o condomínio na barra superior para agendar e ver os envios.</p></div></section>
<?php elseif ($dispatchError !== null): ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><?= $this->e($dispatchError) ?></div></div>
<?php else: $p = $dispatchPreview; ?>
    <form class="erp-filters" method="get" action="<?= $this->e($route) ?>" aria-label="Competência da prévia">
        <div class="erp-field erp-field--compact"><label for="wd-month">Competência</label><input class="erp-input" type="month" id="wd-month" name="competencia" value="<?= $this->e($dispatchCompetence) ?>" required></div>
        <div class="erp-field erp-field--actions"><button type="submit" class="erp-btn"><?= $icon('filter', 'erp-icon--sm') ?>Ver prévia</button></div>
    </form>

    <?php if ($p !== null): ?>
    <section class="erp-grid erp-grid--kpi" aria-label="Prévia de <?= $this->e($month($p['competence'])) ?>">
        <?php foreach ([
            ['Boletos em aberto', (string)$p['charges'], 'Registrados no banco em ' . $month($p['competence']), 'barcode', ''],
            ['Vão pelo WhatsApp', (string)$p['ready'], 'Com alguém que autorizou e telefone válido', 'chat', $p['ready'] > 0 ? 'success' : ''],
            ['Sem autorização', (string)count($p['without_consent']), 'Ninguém da unidade marcou "Recebe boleto pelo WhatsApp"', 'alert', $p['without_consent'] !== [] ? 'warning' : ''],
            ['Já enviados', (string)$p['already_sent'], 'Saíram num envio anterior deste mês e não vão de novo', 'check', ''],
        ] as $i => [$label, $value, $meta, $ico, $kpiTone]): $this->insert('components/cards/kpi', ['kpi' => ['label' => $label, 'value' => $value, 'meta' => $meta, 'icon' => $ico, 'tone' => $kpiTone, 'trend' => null], 'delay' => $i * 40]); endforeach; ?>
    </section>
    <?php if ($p['without_consent'] !== [] || $p['invalid_phone'] !== []): ?>
        <div class="erp-alert erp-alert--warning" role="note"><?= $icon('alert') ?><div>
            <?php if ($p['without_consent'] !== []): ?><p><strong>Sem autorização:</strong> <?= $this->e(implode(', ', array_slice($p['without_consent'], 0, 30))) ?><?= count($p['without_consent']) > 30 ? '…' : '' ?>.</p><?php endif; ?>
            <?php if ($p['invalid_phone'] !== []): ?><p><strong>Telefone inválido:</strong> <?= $this->e(implode(', ', array_slice($p['invalid_phone'], 0, 30))) ?>.</p><?php endif; ?>
            <p>Marque "Recebe boleto pelo WhatsApp" no cadastro do responsável financeiro ou do proprietário, só com a autorização dele, em <a href="<?= $this->e($registry) ?>">Proprietários e inquilinos</a>. Quem fica de fora continua recebendo pelo e-mail e pelo app.</p></div></div>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($dispatchCanManage): ?>
    <form class="erp-card erp-form" data-access-form data-condo-field data-api="<?= $this->e($api('/billing-dispatches')) ?>" data-done="Envio agendado. O Talk começa na hora marcada." aria-labelledby="wd-new-title" novalidate>
        <div class="erp-card__head"><div><h2 id="wd-new-title">Agendar envio</h2><p>Os boletos que estiverem em aberto na hora marcada saem pelo número oficial, com o PDF e o botão Ver boleto. Se a lista passar do limite do dia da Meta, o Talk continua no dia seguinte.</p></div></div>
        <div class="erp-form__grid">
            <div class="erp-field erp-col-4"><label for="wd-competence">Competência</label><input class="erp-input" type="month" id="wd-competence" name="competence" value="<?= $this->e($dispatchCompetence) ?>" required></div>
            <div class="erp-field erp-col-4"><label for="wd-send-at">Dia e hora do envio</label><input class="erp-input" type="datetime-local" id="wd-send-at" name="send_at" value="<?= $this->e(date('Y-m-d', strtotime('+1 day')) . 'T09:00') ?>" min="<?= $this->e(date('Y-m-d\TH:i')) ?>" required><span class="erp-field__hint">Prefira horário comercial, de segunda a sexta</span></div>
        </div>
        <div data-form-error aria-live="assertive"></div>
        <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('calendar', 'erp-icon--sm') ?>Agendar</button></div>
    </form>
    <?php endif; ?>

    <?php if ($dispatchDetail !== null): $d = $dispatchDetail; ?>
    <section class="erp-card" aria-labelledby="wd-detail">
        <div class="erp-card__head"><div><h2 id="wd-detail">Envio de <?= $this->e($month($d['competence'])) ?> · <?= $this->e($when($d['send_at'])) ?></h2>
            <p><?= (int)$d['totals']['sent'] ?> enviado(s), <?= (int)$d['totals']['delivered'] ?> entregue(s), <?= (int)$d['totals']['read'] ?> lido(s), <?= (int)$d['totals']['failed'] ?> com falha e <?= (int)$d['totals']['skipped'] ?> não enviado(s)<?= $d['created_by_name'] !== null ? '. Agendado por ' . $this->e($d['created_by_name']) : '' ?>. Quem não recebeu pode ir por um novo agendamento: o que já saiu não vai de novo.</p></div>
            <a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '?' . http_build_query(['competencia' => $dispatchCompetence])) ?>"><?= $icon('close', 'erp-icon--sm') ?>Fechar</a></div>
        <?php if ($d['items'] === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('clock') ?></span><strong><?= $d['status'] === 'scheduled' ? 'A lista sai na hora do envio' : 'Nenhum boleto neste envio' ?></strong><p><?= $d['status'] === 'scheduled' ? 'Na hora marcada o Talk pega os boletos que estiverem em aberto. Veja a prévia acima.' : 'Não havia boleto registrado em aberto nesta competência.' ?></p></div>
        <?php else: ?>
        <div class="erp-table-wrap" role="region" aria-labelledby="wd-detail" tabindex="0"><table class="erp-table">
            <thead><tr><th scope="col">Unidade</th><th scope="col">Para</th><th scope="col">Telefone</th><th scope="col">Vencimento</th><th scope="col" class="is-num">Valor</th><th scope="col">Situação</th></tr></thead>
            <tbody><?php foreach ($d['items'] as $it): ?>
                <tr><th scope="row" class="erp-nowrap"><?= $this->e($it['unit']) ?></th><td><?= $this->e($it['resident_name'] ?? '—') ?></td><td class="erp-nowrap"><?= $this->e($it['phone'] ?? '—') ?></td>
                    <td class="erp-nowrap"><?= $this->e($date($it['due_on'])) ?></td><td class="is-num erp-nowrap"><?= $this->e($brl($it['amount_cents'])) ?></td>
                    <td><span class="erp-badge erp-badge--<?= $tone($it['status']) ?>"><?= $this->e(BillingDispatches::ITEM_STATUSES[$it['status']] ?? $it['status']) ?></span><?php if ($it['reason'] !== null): ?> <span class="erp-muted"><?= $this->e($it['reason']) ?></span><?php endif; ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="erp-card" aria-labelledby="wd-list">
        <div class="erp-card__head"><div><h2 id="wd-list">Envios deste condomínio</h2><p>Clique na competência para ver cada boleto. Agendado ainda pode ser cancelado; depois que o Talk começa, pause ou cancele no Talk.</p></div></div>
        <?php if ($dispatchList === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('chat') ?></span><strong>Nenhum envio ainda</strong><p>Agende o primeiro envio acima.</p></div>
        <?php else: ?>
        <div class="erp-table-wrap" role="region" aria-labelledby="wd-list" tabindex="0"><table class="erp-table">
            <thead><tr><th scope="col">Competência</th><th scope="col">Envio</th><th scope="col">Situação</th><th scope="col" class="is-num">Boletos</th><th scope="col" class="is-num">Enviados</th><th scope="col" class="is-num">Entregues</th><th scope="col" class="is-num">Lidos</th><th scope="col" class="is-num">Falhas</th><th scope="col"><span class="erp-sr-only">Ações</span></th></tr></thead>
            <tbody><?php foreach ($dispatchList as $row): $t = $row['totals']; ?>
                <tr<?= $dispatchDetail !== null && $dispatchDetail['id'] === $row['id'] ? ' aria-current="true"' : '' ?>>
                    <th scope="row"><a href="<?= $this->e($route . '?' . http_build_query(['competencia' => $dispatchCompetence, 'envio' => $row['id']])) ?>#wd-detail"><?= $this->e($month($row['competence'])) ?></a></th>
                    <td class="erp-nowrap"<?= $row['created_by_name'] !== null ? ' title="' . $this->e('Agendado por ' . $row['created_by_name']) . '"' : '' ?>><?= $this->e($when($row['send_at'])) ?></td>
                    <td><span class="erp-badge erp-badge--<?= $tone($row['status']) ?>"><?= $this->e($row['status_label']) ?></span></td>
                    <td class="is-num"><?= $row['status'] === 'scheduled' ? '<span class="erp-muted">—</span>' : (int)$t['items'] ?></td>
                    <td class="is-num"><?= (int)$t['sent'] ?></td><td class="is-num"><?= (int)$t['delivered'] ?></td><td class="is-num"><?= (int)$t['read'] ?></td>
                    <td class="is-num"><?= $t['failed'] + $t['skipped'] > 0 ? '<span class="erp-badge erp-badge--warning">' . (int)($t['failed'] + $t['skipped']) . '</span>' : '0' ?></td>
                    <td class="erp-nowrap"><?php if ($dispatchCanManage && $row['status'] === 'scheduled'): ?><button type="button" class="erp-btn erp-btn--sm" data-access-post data-api="<?= $this->e($api('/billing-dispatches/' . (int)$row['id'] . '/cancel')) ?>" data-confirm="Cancelar o envio de <?= $this->e($month($row['competence'])) ?> marcado para <?= $this->e($when($row['send_at'])) ?>?" data-done="Envio cancelado."><?= $icon('close', 'erp-icon--sm') ?>Cancelar</button><?php endif; ?></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
</div>

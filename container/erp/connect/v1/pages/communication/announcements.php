<?php
/**
 * Comunicação com dados reais (ADR 0059, 0065 e 0075): AP-111 comunicado geral, AP-137 aviso de
 * cobrança e AP-138 envios agendados. Cada unidade vira um aviso na outbox, que a fila entrega; fora de
 * produção nada sai para morador. Enviar: POST /api/v1/announcements ou /announcements/collection;
 * cancelar: POST /api/v1/announcements/{id}/cancel. ?comunicado=ID abre o detalhe com a situação da
 * entrega. erp.js: data-erp-communication.
 * @var array $currentPage @var string $currentPageId @var ?string $commKind @var ?int $commContext @var ?string $commError @var bool $commCanManage
 * @var array $announcements @var ?array $announcementDetail @var list<array> $commUnits
 * @var string $collectionAsOf @var ?list<array> $collectionUnits @var array<int, true> $collectionReminded @var ?array<int, int> $collectionBilling
 */
use Source\Controllers\Erp\Connect\CommunicationScreens;
use Source\Services\Erp\Announcements;

$this->layout('default');
$page = (string)$currentPageId;
$route = erp_url($currentPage['route']);
$brl = static fn (int $cents): string => 'R$ ' . number_format($cents / 100, 2, ',', '.');
$date = static fn (?string $value): string => $value ? date('d/m/Y', (int)strtotime($value)) : '—';
$stamp = static fn (?string $value): string => $value ? date('d/m/Y H:i', (int)strtotime($value)) : '—';
$rows = $announcements['data'] ?? [];
$commUnits ??= [];
$general = $page === 'AP-111';
$collection = $page === 'AP-137';
$scheduledPage = $page === 'AP-138';
$kindLabel = static fn (string $kind): string => $kind === 'collection' ? 'Aviso de cobrança' : 'Comunicado';
$minSend = date('Y-m-d\TH:i');
$maxSend = date('Y-m-d\TH:i', strtotime('+' . Announcements::MAX_SCHEDULE_DAYS . ' days'));
$leads = [
    'AP-111' => 'Comunicado para as unidades do condomínio. Aparece no app e no portal do morador; por e-mail, só quando marcado.',
    'AP-137' => 'Unidades com conta vencida. O aviso de atraso por e-mail sai sozinho, com 10, 15, 30, 45 e 60 dias, para quem autorizou a cobrança por e-mail.',
    'AP-138' => 'Comunicados e avisos de cobrança que ainda vão sair. Cancelar para o que ainda não saiu.',
];
$sendWhen = static function (string $prefix) use ($minSend, $maxSend): string {
    return '<fieldset class="erp-field erp-col-12 erp-comm-when"><legend>Quando enviar</legend>'
        . '<label class="erp-check"><input type="radio" name="when" value="now" checked> Agora</label>'
        . '<label class="erp-check"><input type="radio" name="when" value="later"> Agendar</label>'
        . '<div class="erp-comm-when__at" data-comm-send-at hidden><label for="' . $prefix . '-send-at">Data e hora do envio</label>'
        . '<input class="erp-input" type="datetime-local" id="' . $prefix . '-send-at" name="send_at" min="' . $minSend . '" max="' . $maxSend . '" aria-describedby="' . $prefix . '-send-at-hint">'
        . '<small class="erp-muted" id="' . $prefix . '-send-at-hint">Até ' . Announcements::MAX_SCHEDULE_DAYS . ' dias à frente. Até lá, dá para cancelar em Agendada.</small></div></fieldset>';
};

// Formulário do comunicado no modelo dos prints do Djalma (ADR 0735): o mesmo para o novo e o "Alterar comunicado".
$commCondominiums ??= [];
$commEditing ??= false;
$accept = '.pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx,.odt,.ods,.csv,.txt,.xml';
$announceFields = function (string $prefix, ?array $a) use ($accept): string {
    $e = fn (string $t): string => $this->e($t);
    $groups = $a === null ? [] : explode(',', (string)($a['groups'] ?? ''));
    $html = '<div class="erp-field erp-col-12"><label for="' . $prefix . '-subject">Título</label><input class="erp-input" id="' . $prefix . '-subject" name="subject" minlength="5" maxlength="120" required data-comm-count="' . $prefix . '-subject-count" aria-describedby="' . $prefix . '-subject-count" value="' . $e((string)($a['subject'] ?? '')) . '"><small class="erp-muted" id="' . $prefix . '-subject-count">0 de 120</small></div>'
        . '<div class="erp-field erp-col-12"><label for="' . $prefix . '-body">Texto</label><textarea class="erp-textarea erp-comm-textarea" data-moves-editor="basic" data-editor-height="320" id="' . $prefix . '-body" name="body" minlength="10" maxlength="' . Announcements::MAX_BODY . '" required data-comm-count="' . $prefix . '-body-count" aria-describedby="' . $prefix . '-body-count">' . $e((string)($a['body_source'] ?? '')) . '</textarea><small class="erp-muted" id="' . $prefix . '-body-count">0 de ' . number_format(Announcements::MAX_BODY, 0, ',', '.') . '</small></div>';
    if ($a !== null && ($a['attachments'] ?? []) !== []) {
        $html .= '<div class="erp-field erp-col-12"><span class="erp-field__label">Anexos do comunicado</span><ul class="erp-comm-files">';
        foreach ($a['attachments'] as $f) {
            $html .= '<li><span>' . $e($f['name']) . ' <small class="erp-muted">(' . number_format($f['size_bytes'] / 1048576, 1, ',', '.') . ' MB)</small></span>'
                . '<button type="button" class="erp-btn erp-btn--sm" data-comm-detach="' . (int)$f['id'] . '" data-label="' . $e($f['name']) . '">Tirar</button></li>';
        }
        $html .= '</ul></div>';
    }
    $html .= '<div class="erp-field erp-col-12"><label for="' . $prefix . '-files">' . ($a === null ? 'Anexos' : 'Mais anexos') . '</label><input class="erp-input" type="file" id="' . $prefix . '-files" name="files" multiple accept="' . $accept . '" data-max-bytes="' . \Source\Services\Erp\AnnouncementAttachments::MAX_BYTES . '" data-cx-upload-label="Clique ou arraste o arquivo (PDF, imagem, planilha). Até 10 MB cada, até ' . \Source\Services\Erp\AnnouncementAttachments::MAX_FILES . ' anexos." aria-describedby="' . $prefix . '-files-hint"><small class="erp-field__hint" id="' . $prefix . '-files-hint">O arquivo fica guardado no Disco Virtual do condomínio, na pasta Comunicados. PDF e imagem entram no fim do PDF do comunicado.</small></div>'
        . '<div class="erp-field erp-col-12"><label class="erp-check"><input type="checkbox" name="print_attachments_only" value="1"' . (!empty($a['print_attachments_only']) ? ' checked' : '') . '> No PDF, imprimir só os anexos (sem a folha do comunicado)</label></div>'
        . '<fieldset class="erp-field erp-col-12 erp-comm-when"><legend>Para quem</legend><div class="erp-comm-groups">';
    foreach (Announcements::GROUPS as $value => $label) {
        $html .= '<label class="erp-check"><input type="checkbox" name="groups" value="' . $value . '"' . (in_array($value, $groups, true) ? ' checked' : '') . '> ' . $e($label) . '</label>';
    }
    $html .= '</div><small class="erp-field__hint">Nenhum marcado = todos veem. Síndico e conselho = quem está no cadastro Síndico e conselho com mandato em dia.</small></fieldset>'
        . '<div class="erp-field erp-col-4"><label for="' . $prefix . '-until">Fica no app até</label><input class="erp-input" type="date" id="' . $prefix . '-until" name="visible_until" min="' . date('Y-m-d') . '" max="' . date('Y-m-d', strtotime('+' . Announcements::MAX_VISIBLE_DAYS . ' days')) . '" value="' . $e((string)($a['visible_until'] ?? '')) . '" aria-describedby="' . $prefix . '-until-hint"><small class="erp-field__hint" id="' . $prefix . '-until-hint">Remoção automática: no dia seguinte some do app e do portal. Vazio = fica.</small></div>';
    return $html;
};

$this->insert('components/layout/page-head', [
    'pageEyebrow' => $catalog['groups'][$currentPage['group']]['label'],
    'pageTitle' => $announcementDetail !== null ? $kindLabel($announcementDetail['kind']) . ' nº ' . (int)$announcementDetail['id'] : $currentPage['name'],
    'pageLead' => $announcementDetail !== null ? $announcementDetail['subject'] : ($leads[$page] ?? ''),
    'pageActions' => $announcementDetail !== null ? '<a class="erp-btn" href="' . $this->e($route) . '">Voltar</a>' : '',
]);
?>
<?php $commMode = $commMode ?? 'log'; $commNotice = CommunicationScreens::deliveryNotice($commMode); ?>
<div class="erp-stack" data-erp-communication data-route="<?= $this->e($route) ?>" data-cancel-api="<?= $this->e(url('/api/v1/announcements/__ID__/cancel')) ?>" data-attach-api="<?= $this->e(url('/api/v1/announcements/__ID__/attachments')) ?>" data-delivery-mode="<?= $this->e($commMode) ?>">
    <?= csrf_input() ?>
    <?php if ($commNotice !== null): ?>
        <div class="erp-alert" role="note" data-comm-delivery-notice><?= $icon('info') ?><div><strong><?= $this->e($commNotice) ?></strong><a href="<?= $this->e(erp_url('/configuracoes/fila-de-avisos')) ?>">Ver na Fila de avisos</a></div></div>
    <?php endif; ?>
    <?php if ($general || $collection): ?>
        <div class="erp-alert" role="note" data-resident-email-policy><?= $icon('info') ?><div><strong><?= $this->e($general ? Announcements::EMAIL_OFF_NOTICE : Announcements::COLLECTION_DISABLED) ?></strong>O morador só recebe por e-mail: o boleto no dia do vencimento, o aviso de atraso com 10, 15, 30, 45 e 60 dias, a prestação de contas do mês (dias 5 a 10), o convite de cadastro e a recuperação de senha.</div></div>
    <?php endif; ?>
    <?php if ($commError !== null): ?>
        <div class="erp-alert erp-alert--warning" role="alert"><?= $icon('alert') ?><div><strong><?= $this->e($commError) ?></strong><a href="<?= $this->e($route) ?>">Voltar à lista</a></div></div>
    <?php endif; ?>

    <?php if ($announcementDetail !== null): $a = $announcementDetail; $d = $a['delivery']; [$label, $tone] = CommunicationScreens::statusOf($a); ?>
        <section class="erp-card" aria-labelledby="comm-detail-title">
            <div class="erp-card__head"><div><h2 id="comm-detail-title">Entrega</h2><p><?= $this->e($a['condominium_name'] ?? '') ?> · criado em <?= $this->e($stamp($a['created_at'])) ?></p></div><span class="erp-badge erp-badge--<?= $tone ?>"><?= $label ?></span></div>
            <dl class="erp-import-facts">
                <div><dt><?= $a['scheduled'] ? 'Sai em' : 'Envio' ?></dt><dd><?= $this->e($stamp($a['send_at'])) ?></dd></div>
                <div><dt>Unidades</dt><dd><?= (int)$a['units_count'] ?><?= $a['audience'] === 'units' ? ' (escolhidas)' : '' ?></dd></div>
                <div><dt>Destinatários</dt><dd><?= (int)$d['recipients'] ?></dd></div>
                <div><dt>Enviados</dt><dd><?= (int)$d['sent'] ?></dd></div>
                <div><dt>Na fila</dt><dd><?= (int)$d['pending'] + (int)$d['processing'] ?></dd></div>
                <div><dt>Com falha</dt><dd><?= (int)$d['failed'] ?></dd></div>
                <div><dt>Cancelados</dt><dd><?= (int)$d['cancelled'] ?></dd></div>
            </dl>
            <?php if ($a['status'] === 'cancelled'): ?>
                <div class="erp-alert" role="note"><?= $icon('info') ?><div><strong>Cancelado em <?= $this->e($stamp($a['cancelled_at'])) ?>.</strong><?= $this->e((string)$a['cancel_reason']) ?></div></div>
            <?php endif; ?>
            <?php if ($a['kind'] === 'general'): ?>
                <dl class="erp-import-facts">
                    <div><dt>Para quem</dt><dd><?= $this->e(($a['group_labels'] ?? []) === [] ? 'Todos' : implode(', ', $a['group_labels'])) ?></dd></div>
                    <div><dt>Fica no app até</dt><dd><?= !empty($a['visible_until']) ? $this->e($date($a['visible_until'])) . (!empty($a['removed']) ? ' (já saiu do app)' : '') : 'Sem data' ?></dd></div>
                    <div><dt>Por e-mail</dt><dd><?= !empty($a['send_email']) ? 'Sim' : 'Não' ?></dd></div>
                    <?php if (!empty($a['edited_at'])): ?><div><dt>Editado em</dt><dd><?= $this->e($stamp($a['edited_at'])) ?></dd></div><?php endif; ?>
                </dl>
            <?php endif; ?>
            <?php if ($a['kind'] === 'general' && ($a['body'] ?? null) !== null): ?>
                <h3 class="erp-comm-subtitle">Texto</h3>
                <div class="erp-comm-body erp-rich-text"><?= (string)($a['body_html'] ?? \Source\Support\RichText::html((string)($a['body'] ?? ''))) /* já limpo (ADR 0610) */ ?></div>
                <?php if (($a['attachments'] ?? []) !== []): ?>
                    <h3 class="erp-comm-subtitle">Anexos</h3>
                    <ul class="erp-comm-files"><?php foreach ($a['attachments'] as $f): ?><li><?php if ($f['downloadable']): ?><a href="<?= $this->e(url('/api/v1/announcements/' . (int)$a['id'] . '/attachments/' . (int)$f['id'] . '/file')) ?>"><?= $this->e($f['name']) ?></a><?php else: ?><span><?= $this->e($f['name']) ?></span> <span class="erp-badge erp-badge--danger">Bloqueado pelo antivírus</span><?php endif; ?> <small class="erp-muted">(<?= number_format($f['size_bytes'] / 1048576, 1, ',', '.') ?> MB)</small></li><?php endforeach; ?></ul>
                <?php endif; ?>
            <?php else: ?>
                <p class="erp-muted">Cada unidade recebe a quantidade de contas vencidas, o valor sem encargos e o vencimento mais antigo, como estavam na data do aviso.</p>
            <?php endif; ?>
            <p class="erp-field__hint">A entrega segue a fila de avisos. Fora de produção, os e-mails vão só para o log ou para a caixa de teste.</p>
            <div class="erp-form__actions">
                <?php if ($a['kind'] === 'general'): ?><a class="erp-btn" href="<?= $this->e(url('/api/v1/announcements/' . (int)$a['id'] . '/pdf')) ?>" target="_blank" rel="noopener"><?= $icon('printer', 'erp-icon--sm') ?>Ver o PDF</a><?php endif; ?>
                <?php if ($general && $commCanManage && $a['status'] === 'active' && !$commEditing): ?><a class="erp-btn erp-btn--primary" href="<?= $this->e($route . '?comunicado=' . (int)$a['id'] . '&editar=1') ?>">Editar</a><?php endif; ?>
            </div>
            <?php if ($commCanManage && CommunicationScreens::cancellable($a)): ?>
                <div class="erp-form__actions"><button type="button" class="erp-btn erp-btn--danger" data-cancel-open data-api="<?= $this->e(url('/api/v1/announcements/' . (int)$a['id'] . '/cancel')) ?>" data-label="<?= $this->e($kindLabel($a['kind']) . ' nº ' . (int)$a['id'] . ': ' . $a['subject']) ?>">Cancelar o que não saiu</button></div>
            <?php endif; ?>
        </section>
        <?php if ($commEditing): $editScheduled = !empty($a['scheduled']); ?>
            <form class="erp-card erp-form" data-announce-edit data-api="<?= $this->e(url('/api/v1/announcements/' . (int)$a['id'])) ?>" data-detail="<?= $this->e($route . '?comunicado=' . (int)$a['id']) ?>" aria-labelledby="announce-edit-title" novalidate>
                <div class="erp-card__head"><div><h2 id="announce-edit-title">Alterar comunicado</h2></div></div>
                <div class="erp-alert erp-alert--warning" role="note"><?= $icon('alert') ?><div><strong>Editar não avisa de novo.</strong>O texto novo aparece no app e no portal, mas o sininho não toca outra vez. Para avisar de novo, faça um comunicado novo.</div></div>
                <div class="erp-form__grid">
                    <?= $announceFields('announce-edit', $a) ?>
                    <?php if ($editScheduled): ?>
                        <div class="erp-field erp-col-4"><label for="announce-edit-send-at">Publicar em</label><input class="erp-input" type="datetime-local" id="announce-edit-send-at" name="send_at" min="<?= $minSend ?>" max="<?= $maxSend ?>" value="<?= $this->e(str_replace(' ', 'T', substr((string)$a['send_at'], 0, 16))) ?>"><small class="erp-field__hint">Ainda não saiu: dá para mudar.</small></div>
                    <?php endif; ?>
                </div>
                <div data-form-error aria-live="assertive"></div>
                <div class="erp-form__actions"><a class="erp-btn" href="<?= $this->e($route . '?comunicado=' . (int)$a['id']) ?>">Desistir</a><button type="submit" class="erp-btn erp-btn--primary">Salvar</button></div>
            </form>
        <?php endif; ?>
    <?php else: ?>
        <?php if ($commCanManage && !$scheduledPage): ?>
            <?php if ($commContext === null): ?>
                <div class="erp-alert" role="note"><?= $icon('info') ?><div><strong>Escolha um condomínio na barra superior para enviar.</strong>A lista abaixo mostra todos os condomínios do seu escopo.</div></div>
            <?php elseif ($general && $commUnits === []): ?>
                <div class="erp-alert erp-alert--warning" role="note"><?= $icon('alert') ?><div><strong>O condomínio não tem unidade ativa.</strong>Cadastre as unidades em Cadastros › Unidades.</div></div>
            <?php elseif ($general): $currentName = ''; foreach ($commCondominiums as $c) { if ((int)$c['id'] === (int)$commContext) { $currentName = $c['name']; } } ?>
                <form class="erp-card erp-form" data-announce-form data-api="<?= $this->e(url('/api/v1/announcements')) ?>" data-condominium="<?= (int)$commContext ?>" aria-labelledby="announce-title" novalidate>
                    <div class="erp-card__head"><div><h2 id="announce-title">Novo comunicado</h2><p>Aparece no app e no portal do morador, com aviso no sininho. Por e-mail, só se você marcar.</p></div><a class="erp-btn erp-btn--sm" href="#comm-list-title">Ir para a lista</a></div>
                    <div class="erp-form__grid">
                        <?php if (count($commCondominiums) > 1): ?>
                            <?php /* Enviar para (ADR 0774): "Escolher condomínios" com o campo de tags (o condomínio da barra já vem
                                     escolhido) ou "Todos os condomínios", que o servidor resolve pelo escopo. Sem JavaScript, as caixas
                                     continuam funcionando. */ ?>
                            <div class="erp-field erp-col-12 erp-comm-target" data-comm-target>
                                <div class="erp-comm-target__head">
                                    <span class="erp-field__label" id="comm-target-label">Enviar para <span class="erp-muted" data-comm-condos-count></span></span>
                                    <div class="erp-segmented" role="radiogroup" aria-labelledby="comm-target-label">
                                        <label class="erp-segmented__option"><input type="radio" name="comm_target" value="pick" checked><span>Escolher condomínios</span></label>
                                        <label class="erp-segmented__option"><input type="radio" name="comm_target" value="all"><span>Todos os condomínios (<?= count($commCondominiums) ?>)</span></label>
                                    </div>
                                </div>
                                <fieldset class="erp-charge-units erp-comm-target__pick" data-comm-condos data-erp-tags data-erp-tags-placeholder="Digite o nome de outro condomínio…" data-erp-tags-empty="Nenhum condomínio com esse nome.">
                                    <legend class="erp-sr-only">Condomínios do comunicado</legend>
                                    <div class="erp-charge-units__grid"><?php foreach ($commCondominiums as $c): ?><label class="erp-check"><input type="checkbox" name="condominium_ids" value="<?= (int)$c['id'] ?>"<?= (int)$c['id'] === (int)$commContext ? ' checked' : '' ?>> <?= $this->e($c['name']) ?></label><?php endforeach; ?></div>
                                </fieldset>
                                <div class="erp-comm-all" data-comm-all hidden>
                                    <span class="erp-comm-all__icon" aria-hidden="true"><?= $icon('check') ?></span>
                                    <div><strong>Vai para todos os <?= count($commCondominiums) ?> condomínios do seu acesso</strong><small class="erp-field__hint">Todas as unidades ativas de cada um. Condomínio sem unidade ativa fica de fora. Antes de enviar, o sistema pede confirmação.</small></div>
                                </div>
                                <small class="erp-field__hint" data-comm-target-hint>Já vem com o condomínio da barra de cima. Com um só condomínio, dá para escolher unidades; com dois ou mais, sai um comunicado igual para cada um, para todas as unidades, cada um com os seus anexos.</small>
                            </div>
                        <?php else: ?>
                            <div class="erp-field erp-col-12"><span class="erp-field__label">Condomínio</span><p class="erp-comm-condo"><strong><?= $this->e($currentName) ?></strong></p></div>
                        <?php endif; ?>
                        <?= $announceFields('announce', null) ?>
                        <fieldset class="erp-field erp-col-12 erp-comm-when" data-comm-audience><legend>Unidades</legend>
                            <label class="erp-check"><input type="radio" name="audience" value="all" checked> Todas as unidades ativas (<?= count($commUnits) ?>)</label>
                            <label class="erp-check"><input type="radio" name="audience" value="units"> Só as unidades escolhidas</label>
                        </fieldset>
                        <fieldset class="erp-field erp-col-12 erp-charge-units" data-comm-units hidden>
                            <legend>Unidades <span class="erp-muted" data-comm-units-count>(0 de <?= count($commUnits) ?>)</span></legend>
                            <div class="erp-charge-units__grid"><?php foreach ($commUnits as $u): ?><label class="erp-check"><input type="checkbox" name="unit_ids" value="<?= (int)$u['id'] ?>"> <?= $this->e($u['label']) ?></label><?php endforeach; ?></div>
                        </fieldset>
                        <?= $sendWhen('announce') ?>
                        <div class="erp-field erp-col-12"><label class="erp-check"><input type="checkbox" name="send_email" value="1" aria-describedby="announce-email-hint"> Também enviar por e-mail</label>
                            <small class="erp-field__hint" id="announce-email-hint">Vai para as pessoas dos grupos escolhidos que têm e-mail e não recusaram comunicado. Cada e-mail leva o link para descadastrar. Os anexos ficam no app.</small></div>
                    </div>
                    <div data-form-error aria-live="assertive"></div>
                    <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('megaphone', 'erp-icon--sm') ?>Salvar e publicar</button></div>
                </form>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($collection && $commContext !== null && $collectionUnits !== null): $eligible = 0; ?>
            <section class="erp-card" aria-labelledby="collection-units-title">
                <div class="erp-card__head"><div><h2 id="collection-units-title">Unidades em atraso</h2><p><?= count($collectionUnits) ?> unidade(s) com conta vencida em <?= $this->e($date($collectionAsOf)) ?>. Valores sem multa e juros.</p></div>
                    <form method="get" action="<?= $this->e($route) ?>" class="erp-comm-asof"><label for="collection-asof">Data de referência</label><input class="erp-input" type="date" id="collection-asof" name="referencia" value="<?= $this->e($collectionAsOf) ?>" max="<?= date('Y-m-d') ?>"><button type="submit" class="erp-btn erp-btn--sm">Atualizar</button></form></div>
                <?php if ($collectionUnits === []): ?>
                    <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('check') ?></span><strong>Nenhuma unidade em atraso</strong><p>Não há conta a receber vencida e em aberto nesta data.</p></div>
                <?php else: ?>
                    <form data-collection-form data-api="<?= $this->e(url('/api/v1/announcements/collection')) ?>" data-condominium="<?= (int)$commContext ?>" data-as-of="<?= $this->e($collectionAsOf) ?>" aria-labelledby="collection-units-title" novalidate>
                        <div class="erp-table-wrap" role="region" aria-labelledby="collection-units-title" tabindex="0"><table class="erp-table">
                            <thead><tr><th scope="col">Unidade</th><th scope="col" class="is-num">Contas</th><th scope="col" class="is-num">Em aberto</th><th scope="col">Vencimento mais antigo</th><th scope="col" class="is-num">Atraso</th><th scope="col">Aviso</th></tr></thead>
                            <tbody><?php foreach ($collectionUnits as $u): $uid = (int)$u['unit_id']; $reminded = isset($collectionReminded[$uid]); $billing = $collectionBilling === null ? null : (int)($collectionBilling[$uid] ?? 0); $eligible += $reminded ? 0 : 1; ?><tr data-days="<?= (int)$u['max_days_late'] ?>"<?= $reminded ? ' class="erp-muted"' : '' ?>>
                                
                                <td><?= $this->e($u['unit_label']) ?></td>
                                <td class="is-num"><?= count($u['entries']) ?></td>
                                <td class="is-num erp-nowrap"><?= $this->e($brl((int)$u['amount_cents'])) ?></td>
                                <td class="erp-nowrap"><?= $this->e($date($u['oldest_due_on'])) ?></td>
                                <td class="is-num erp-nowrap"><?= (int)$u['max_days_late'] ?> dia(s)</td>
                                <td><?php if ($reminded): ?><span class="erp-badge erp-badge--plain">Avisada nos últimos <?= Announcements::COLLECTION_COOLDOWN_DAYS ?> dias</span><?php elseif ($billing === 0): ?><span class="erp-badge erp-badge--warning">Ninguém recebe cobrança por e-mail</span><?php elseif ($billing !== null): ?><span class="erp-badge erp-badge--success"><?= $billing ?> pessoa(s)</span><?php else: ?><span class="erp-muted">—</span><?php endif; ?></td>
                            </tr><?php endforeach; ?></tbody>
                        </table></div>
                        <p class="erp-field__hint">O aviso de atraso por e-mail é automático (10, 15, 30, 45 e 60 dias). Para falar com a unidade, use o Atendimento de cobrança.</p>
                    </form>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="erp-card" aria-labelledby="comm-list-title">
            <div class="erp-card__head"><div><h2 id="comm-list-title"><?= $scheduledPage ? 'Ainda vão sair' : ($collection ? 'Avisos enviados' : 'Comunicados') ?></h2><p><?= (int)($announcements['total'] ?? 0) ?> registro(s)<?= $commContext === null ? ', em todos os condomínios' : '' ?>.</p></div></div>
            <?php if ($rows === []): ?>
                <div class="erp-empty"><span class="erp-empty__icon"><?= $icon($scheduledPage ? 'calendar' : 'megaphone') ?></span><strong><?= $scheduledPage ? 'Nenhum envio agendado' : 'Nada enviado ainda' ?></strong><p><?= $scheduledPage ? 'Agende um comunicado em Comunicados gerais ou um aviso em Cobrança.' : 'Os envios aparecem aqui com a situação da entrega.' ?></p></div>
            <?php else: ?>
                <div class="erp-table-wrap" role="region" aria-labelledby="comm-list-title" tabindex="0"><table class="erp-table">
                    <thead><tr><th scope="col">Assunto</th><?php if ($commContext === null): ?><th scope="col">Condomínio</th><?php endif; ?><th scope="col"><?= $scheduledPage ? 'Sai em' : 'Envio' ?></th><th scope="col" class="is-num">Unidades</th><th scope="col">Entrega</th><th scope="col">Situação</th><?php if ($general): ?><th scope="col">Para quem</th><?php endif; ?><th scope="col" class="is-num">Ações</th></tr></thead>
                    <tbody><?php foreach ($rows as $r): [$label, $tone] = CommunicationScreens::statusOf($r); $d = $r['delivery']; ?><tr>
                        <td><a href="<?= $this->e($route . '?comunicado=' . (int)$r['id']) ?>"><?= $this->e($r['subject']) ?></a><?php if ($scheduledPage): ?><br><span class="erp-muted"><?= $kindLabel($r['kind']) ?></span><?php endif; ?></td>
                        <?php if ($commContext === null): ?><td><?= $this->e((string)$r['condominium_name']) ?></td><?php endif; ?>
                        <td class="erp-nowrap"><?= $this->e($stamp($r['send_at'])) ?></td>
                        <td class="is-num"><?= (int)$r['units_count'] ?></td>
                        <td class="erp-nowrap"><?= (int)$d['sent'] ?> de <?= (int)$r['units_count'] ?> enviado(s)<?= (int)$d['failed'] > 0 ? ' · <span class="erp-panel-negative">' . (int)$d['failed'] . ' com falha</span>' : '' ?></td>
                        <td><span class="erp-badge erp-badge--<?= $tone ?>"><?= $label ?></span><?= !empty($r['removed']) ? ' <span class="erp-badge erp-badge--plain">Saiu do app</span>' : '' ?></td>
                        <?php if ($general): ?><td><?= $this->e(($r['group_labels'] ?? []) === [] ? 'Todos' : implode(', ', $r['group_labels'])) ?></td><?php endif; ?>
                        <td class="is-num erp-nowrap"><?php if ($r['kind'] === 'general'): ?><a class="erp-btn erp-btn--sm" href="<?= $this->e(url('/api/v1/announcements/' . (int)$r['id'] . '/pdf')) ?>" target="_blank" rel="noopener" aria-label="PDF do comunicado <?= $this->e($r['subject']) ?>">PDF</a><?php if ($general && $commCanManage && $r['status'] === 'active'): ?> <a class="erp-btn erp-btn--sm" href="<?= $this->e($route . '?comunicado=' . (int)$r['id'] . '&editar=1') ?>" aria-label="Editar o comunicado <?= $this->e($r['subject']) ?>">Editar</a><?php endif; ?> <?php endif; ?><?php if ($commCanManage && CommunicationScreens::cancellable($r)): ?><button type="button" class="erp-btn erp-btn--sm" data-cancel-open data-api="<?= $this->e(url('/api/v1/announcements/' . (int)$r['id'] . '/cancel')) ?>" data-label="<?= $this->e($kindLabel($r['kind']) . ' nº ' . (int)$r['id'] . ': ' . $r['subject']) ?>" aria-label="Cancelar <?= $this->e($kindLabel($r['kind']) . ' nº ' . (int)$r['id']) ?>">Cancelar</button><?php else: ?><a class="erp-btn erp-btn--sm erp-btn--ghost" href="<?= $this->e($route . '?comunicado=' . (int)$r['id']) ?>" aria-label="Ver <?= $this->e($kindLabel($r['kind']) . ' nº ' . (int)$r['id']) ?>">Ver</a><?php endif; ?></td>
                    </tr><?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php $this->insert('components/cards/shortcut-cancel', ['canManage' => $commCanManage, 'title' => 'Cancelar envio', 'hint' => 'Os avisos que ainda não saíram são cancelados. Os já enviados ficam como estão.']); ?>
</div>

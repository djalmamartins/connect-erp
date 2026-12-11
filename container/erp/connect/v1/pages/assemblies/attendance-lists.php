<?php
/**
 * Lista de presença da assembleia (ADR 0826), na Assembleia Virtual e na Listagem de presenças:
 *  - Lista para assinar: PDF em papel timbrado com os dados da assembleia, Unidade, Nome e Assinatura;
 *  - Presença pelo Google Meet (virtual e híbrida, aberta ou encerrada): envia o relatório de presença do Meet em CSV,
 *    liga cada participante ao morador ou à unidade e gera a lista online no modelo da ata.
 * Toda mudança vai pela API /api/v1/assemblies/{id}/meet (erp.js, dentro do data-erp-assemblies).
 * @var array $a @var ?array $meet @var bool $canManageAssembly @var callable $api @var callable $icon
 */
use Source\Controllers\Erp\Connect\AssemblyScreens as Screens;
use Source\Services\Erp\AssemblyAttendance;
use Source\Services\Erp\MeetAttendanceFile;

if (!AssemblyAttendance::hasSignatureSheet($a)) {
    return;
}
$id = (int)$a['id'];
$online = in_array($a['mode'], ['virtual', 'hibrida'], true);
$acceptsMeet = AssemblyAttendance::acceptsMeet($a);
$rows = $meet['rows'] ?? [];
$selected = static fn (array $r): string => $r['resident_id'] !== null ? 'r:' . $r['resident_id'] : ($r['unit_id'] !== null ? 'u:' . $r['unit_id'] : '');
?>
<section class="erp-card" aria-labelledby="as-lists-title">
    <div class="erp-card__head"><div><h2 id="as-lists-title">Lista de presença</h2>
        <p><?= $online ? 'Para a parte presencial, a lista para assinar. Para quem entrou pelo Google Meet, envie o relatório de presença do Meet e a lista sai no modelo da ata, com o tempo de cada um e se votou.' : 'Imprima a lista e leve para a assembleia: os dados da assembleia no alto, cada unidade com o nome do proprietário e do inquilino e o espaço para assinar.' ?></p></div>
        <a class="erp-btn<?= $online && $a['mode'] === 'virtual' ? '' : ' erp-btn--primary' ?>" href="<?= $this->e($api('/' . $id . '/attendance-sheet/pdf')) ?>" target="_blank" rel="noopener"><?= $icon('printer', 'erp-icon--sm') ?>Lista para assinar</a></div>

    <?php if ($online && !$acceptsMeet): ?>
        <p class="erp-field__hint">Depois de abrir a assembleia, envie aqui o relatório de presença do Meet. O Meet manda esse relatório por e-mail a quem organizou a reunião, logo depois que ela termina.</p>
    <?php elseif ($online): ?>
        <?php if ($canManageAssembly): ?>
            <form class="erp-form" data-assembly-meet-import data-api="<?= $this->e($api('/' . $id . '/meet')) ?>" data-replace="<?= $rows === [] ? '' : '1' ?>" data-replace-confirm="Trocar a lista do Meet? O arquivo novo substitui a lista desta assembleia, inclusive as ligações feitas à mão." data-confirm-action="Trocar a lista" novalidate>
                <div class="erp-form__grid">
                    <div class="erp-field erp-col-8"><label for="as-meet-file">Relatório de presença do Google Meet</label>
                        <input class="erp-input" type="file" id="as-meet-file" name="file" accept=".csv,text/csv,text/plain" required aria-describedby="as-meet-hint">
                        <small class="erp-field__hint" id="as-meet-hint">Abra a planilha que o Meet mandou por e-mail e baixe em CSV (Arquivo › Fazer download › Valores separados por vírgula). Cada pessoa é ligada ao morador pelo e-mail ou pelo nome; confira abaixo o que ficou sem unidade.<?= $rows !== [] ? ' Enviar de novo troca a lista atual.' : '' ?></small></div>
                    <div class="erp-field erp-field--actions erp-col-4"><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('upload', 'erp-icon--sm') ?>Enviar o relatório</button></div>
                </div>
                <div data-form-error aria-live="assertive"></div>
            </form>
        <?php endif; ?>

        <?php if ($rows === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('users') ?></span><strong>Nenhum relatório do Meet enviado</strong><p><?= $canManageAssembly ? 'Envie o arquivo acima.' : 'Quem cuida da assembleia envia o relatório do Meet.' ?></p></div>
        <?php else: $t = $meet['totals']; ?>
            <dl class="erp-import-facts">
                <div><dt>Participantes no Meet</dt><dd><?= (int)$t['participants'] ?></dd></div>
                <div><dt>Ligados a uma unidade</dt><dd><?= (int)$t['linked'] ?></dd></div>
                <div><dt>Sem unidade</dt><dd><?= (int)$t['unlinked'] ?></dd></div>
                <div><dt>Itens votados</dt><dd><?= (int)$meet['items_voted'] ?></dd></div>
            </dl>
            <div class="erp-form__actions">
                <a class="erp-btn erp-btn--primary" href="<?= $this->e($api('/' . $id . '/meet/pdf')) ?>" target="_blank" rel="noopener"><?= $icon('printer', 'erp-icon--sm') ?>Lista de presença online</a>
                <?php $this->insert('components/tables/download', ['downloadUrl' => $api('/' . $id . '/meet'), 'downloadTitle' => 'Presença no Google Meet - ' . (string)$a['title'], 'downloadTone' => '']); ?>
                <?php if ($canManageAssembly && $a['status'] === 'open'): ?>
                    <button type="button" class="erp-btn" data-assembly-action data-api="<?= $this->e($api('/' . $id . '/meet/check-in')) ?>" data-confirm="Registrar a presença das unidades ligadas que ainda não estão presentes? Unidade com conta vencida fica presente, mas não vota." data-done="Presenças registradas."><?= $icon('check', 'erp-icon--sm') ?>Registrar presença das unidades</button>
                <?php endif; ?>
            </div>
            <?php if ((int)$t['unlinked'] > 0): ?>
                <div class="erp-alert erp-alert--warning" role="note"><?= $icon('alert') ?><div><strong><?= (int)$t['unlinked'] ?> participante(s) sem unidade.</strong><?= $canManageAssembly ? 'Escolha o morador ou a unidade na coluna Unidade. Quem não é condômino (a equipe, um convidado) pode ficar sem unidade.' : 'Quem cuida da assembleia liga cada um à unidade.' ?></div></div>
            <?php endif; ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="as-lists-title" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Nome no Meet</th><th scope="col">Unidade</th><th scope="col">Entrada</th><th scope="col">Tempo de chamada</th><th scope="col">Presença</th><th scope="col">Votou</th></tr></thead>
                <tbody><?php foreach ($rows as $r): ?><tr>
                    <td><?= $this->e($r['participant_name']) ?><?php if (($r['email'] ?? null) !== null): ?><br><span class="erp-muted"><?= $this->e((string)$r['email']) ?></span><?php endif; ?></td>
                    <td><?php if ($canManageAssembly): ?>
                        <label class="erp-sr-only" for="as-meet-link-<?= (int)$r['id'] ?>">Unidade de <?= $this->e($r['participant_name']) ?></label>
                        <select class="erp-select" id="as-meet-link-<?= (int)$r['id'] ?>" data-assembly-meet-link data-api="<?= $this->e($api('/' . $id . '/meet/' . (int)$r['id'])) ?>">
                            <option value="">Sem unidade</option>
                            <optgroup label="Moradores"><?php foreach ($meet['residents'] as $o): ?><option value="r:<?= (int)$o['id'] ?>"<?= $selected($r) === 'r:' . (int)$o['id'] ? ' selected' : '' ?>><?= $this->e($o['label']) ?></option><?php endforeach; ?></optgroup>
                            <optgroup label="Só a unidade (procurador, outro)"><?php foreach ($meet['units'] as $o): ?><option value="u:<?= (int)$o['id'] ?>"<?= $selected($r) === 'u:' . (int)$o['id'] ? ' selected' : '' ?>><?= $this->e($o['label']) ?></option><?php endforeach; ?></optgroup>
                        </select>
                        <?php if ($r['match_reason'] === 'email' || $r['match_reason'] === 'name'): ?><small class="erp-field__hint">Ligado pelo <?= $r['match_reason'] === 'email' ? 'e-mail' : 'nome' ?>.</small><?php endif; ?>
                    <?php else: ?>
                        <?= $r['unit_label'] === null ? '<span class="erp-badge erp-badge--warning">Sem unidade</span>' : $this->e($r['unit_label'] . ($r['resident_name'] !== null ? ' · ' . $r['resident_name'] : '')) ?>
                    <?php endif; ?></td>
                    <td class="erp-nowrap"><?= $this->e(Screens::stamp($r['joined_at'])) ?><?php if ($r['sessions'] > 1): ?><br><span class="erp-muted">entrou <?= (int)$r['sessions'] ?> vezes</span><?php endif; ?></td>
                    <td class="erp-nowrap"><?= $this->e(MeetAttendanceFile::clock((int)$r['duration_seconds'])) ?></td>
                    <td><?= $r['unit_id'] === null ? '<span class="erp-muted">—</span>' : ($r['checked_in'] ? '<span class="erp-badge erp-badge--success">Registrada</span>' : '<span class="erp-badge">Não registrada</span>') ?></td>
                    <td><?= $r['unit_id'] === null || (int)$meet['items_voted'] === 0 ? '<span class="erp-muted">—</span>' : ($r['votes'] > 0 ? '<span class="erp-badge erp-badge--success">Sim, ' . (int)$r['votes'] . ' de ' . (int)$meet['items_voted'] . '</span>' : '<span class="erp-badge erp-badge--warning">Não votou</span>') ?></td>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    <?php endif; ?>
</section>

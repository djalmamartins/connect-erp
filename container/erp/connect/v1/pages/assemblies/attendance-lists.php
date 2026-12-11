<?php
/**
 * Lista de presença da assembleia (ADR 0826), na Assembleia Virtual e na Listagem de presenças:
 *  - Lista para assinar: PDF em papel timbrado com os dados da assembleia, Unidade, Nome e Assinatura;
 *  - Lista online (virtual e híbrida, convocada, aberta ou encerrada): a equipe adiciona cada participante (morador ou
 *    procurador com a unidade, data, hora, tempo de chamada e votação) e gera a lista no modelo da ata. Importar o
 *    relatório de presença do Google Meet (CSV) é opcional.
 * Toda mudança vai pela API /api/v1/assemblies/{id}/online (erp.js, dentro do data-erp-assemblies).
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
$acceptsOnline = AssemblyAttendance::acceptsMeet($a) && $meet !== null;
$rows = $meet['rows'] ?? [];
$selected = static fn (array $r): string => $r['resident_id'] !== null ? 'r:' . $r['resident_id'] : ($r['unit_id'] !== null ? 'u:' . $r['unit_id'] : '');
$listed = array_filter(array_column($rows, 'resident_id'));
$day = substr((string)($a['opened_at'] ?? $a['first_call_at']), 0, 10);
$hasMeet = in_array('meet', array_column($rows, 'source'), true);
?>
<section class="erp-card" aria-labelledby="as-lists-title">
    <div class="erp-card__head"><div><h2 id="as-lists-title">Lista de presença</h2>
        <p><?= $online ? 'Monte aqui a lista de presença online: adicione cada pessoa que participou, com a hora em que entrou, o tempo de chamada e se votou. A lista sai no modelo da ata. Para a parte presencial, use a lista para assinar.' : 'Imprima a lista e leve para a assembleia: os dados da assembleia no alto, cada unidade com o nome do proprietário e do inquilino e o espaço para assinar.' ?></p></div>
        <a class="erp-btn<?= $online ? '' : ' erp-btn--primary' ?>" href="<?= $this->e($api('/' . $id . '/attendance-sheet/pdf')) ?>" target="_blank" rel="noopener"><?= $icon('printer', 'erp-icon--sm') ?>Lista para assinar</a></div>

    <?php if ($online && !$acceptsOnline): ?>
        <p class="erp-field__hint">A lista de presença online abre depois de convocar a assembleia.</p>
    <?php elseif ($online): ?>
        <?php if ($canManageAssembly): ?>
            <form class="erp-form" data-assembly-online-add data-api="<?= $this->e($api('/' . $id . '/online')) ?>" aria-labelledby="as-online-add-title" novalidate>
                <h3 id="as-online-add-title">Adicionar participante</h3>
                <div class="erp-form__grid">
                    <div class="erp-field erp-col-6"><label for="as-online-who">Quem participou</label>
                        <select class="erp-select" id="as-online-who" name="who" required data-assembly-online-who>
                            <option value="">Escolha o morador</option>
                            <optgroup label="Moradores"><?php foreach ($meet['residents'] as $o): if (in_array($o['id'], $listed, true)) { continue; } ?><option value="r:<?= (int)$o['id'] ?>"><?= $this->e($o['label']) ?></option><?php endforeach; ?></optgroup>
                            <optgroup label="Outra pessoa pela unidade (procurador)"><?php foreach ($meet['units'] as $o): ?><option value="u:<?= (int)$o['id'] ?>"><?= $this->e($o['label']) ?> · outra pessoa</option><?php endforeach; ?></optgroup>
                        </select></div>
                    <div class="erp-field erp-col-3"><label for="as-online-date">Data</label><input class="erp-input" type="date" id="as-online-date" name="date" value="<?= $this->e($day) ?>"></div>
                    <div class="erp-field erp-col-3"><label for="as-online-time">Hora de entrada</label><input class="erp-input" type="time" id="as-online-time" name="time"></div>
                    <div class="erp-field erp-col-6" data-assembly-online-other hidden><label for="as-online-name">Nome</label><input class="erp-input" id="as-online-name" name="name" minlength="3" maxlength="160"></div>
                    <div class="erp-field erp-col-6" data-assembly-online-other hidden><label for="as-online-doc">CPF</label><input class="erp-input" id="as-online-doc" name="document" inputmode="numeric" maxlength="18" placeholder="000.000.000-00"></div>
                    <div class="erp-field erp-col-3"><label for="as-online-duration">Tempo de chamada</label><input class="erp-input" id="as-online-duration" name="duration" placeholder="01:28:27" aria-describedby="as-online-duration-hint"><small class="erp-field__hint" id="as-online-duration-hint">HH:MM:SS ou minutos.</small></div>
                    <div class="erp-field erp-col-3"><label for="as-online-voted">Votação</label><select class="erp-select" id="as-online-voted" name="voted"><option value="">Em branco</option><option value="sim">Sim</option><option value="nao">Não</option></select></div>
                    <div class="erp-field erp-field--actions erp-col-6"><button type="submit" class="erp-btn erp-btn--primary"><?= $icon('plus', 'erp-icon--sm') ?>Adicionar</button></div>
                </div>
                <div data-form-error aria-live="assertive"></div>
            </form>
        <?php endif; ?>

        <?php if ($rows === []): ?>
            <div class="erp-empty"><span class="erp-empty__icon"><?= $icon('users') ?></span><strong>Ninguém na lista online ainda</strong><p><?= $canManageAssembly ? 'Adicione cada participante acima.' : 'Quem cuida da assembleia adiciona os participantes.' ?></p></div>
        <?php else: $t = $meet['totals']; ?>
            <dl class="erp-import-facts">
                <div><dt>Participantes</dt><dd><?= (int)$t['participants'] ?></dd></div>
                <div><dt>Com unidade</dt><dd><?= (int)$t['linked'] ?></dd></div>
                <div><dt>Sem unidade</dt><dd><?= (int)$t['unlinked'] ?></dd></div>
            </dl>
            <div class="erp-form__actions">
                <a class="erp-btn erp-btn--primary" href="<?= $this->e($api('/' . $id . '/online/pdf')) ?>" target="_blank" rel="noopener"><?= $icon('printer', 'erp-icon--sm') ?>Lista de presença online</a>
                <?php $this->insert('components/tables/download', ['downloadUrl' => $api('/' . $id . '/online'), 'downloadTitle' => 'Lista de presença online - ' . (string)$a['title'], 'downloadTone' => '']); ?>
                <?php if ($canManageAssembly && $a['status'] === 'open'): ?>
                    <button type="button" class="erp-btn" data-assembly-action data-api="<?= $this->e($api('/' . $id . '/online/check-in')) ?>" data-confirm="Registrar a presença na assembleia das unidades da lista que ainda não estão presentes? Unidade com conta vencida fica presente, mas não vota." data-done="Presenças registradas."><?= $icon('check', 'erp-icon--sm') ?>Registrar presença das unidades</button>
                <?php endif; ?>
            </div>
            <?php if ((int)$t['unlinked'] > 0): ?>
                <div class="erp-alert erp-alert--warning" role="note"><?= $icon('alert') ?><div><strong><?= (int)$t['unlinked'] ?> participante(s) sem unidade.</strong><?= $canManageAssembly ? 'Escolha o morador ou a unidade na coluna Unidade. Quem não é condômino (a equipe, um convidado) pode ficar sem unidade.' : 'Quem cuida da assembleia liga cada um à unidade.' ?></div></div>
            <?php endif; ?>
            <div class="erp-table-wrap" role="region" aria-labelledby="as-lists-title" tabindex="0"><table class="erp-table">
                <thead><tr><th scope="col">Nome</th><th scope="col">Unidade</th><th scope="col">Entrada</th><th scope="col">Tempo de chamada</th><th scope="col">Votação</th><th scope="col">Presença</th><?php if ($canManageAssembly): ?><th scope="col"><span class="erp-sr-only">Ações</span></th><?php endif; ?></tr></thead>
                <tbody><?php foreach ($rows as $r): $auto = $r['unit_id'] === null || (int)$meet['items_voted'] === 0 ? null : ($r['votes'] > 0 ? 'Sim' : 'Não'); ?><tr>
                    <td><?= $this->e($r['participant_name']) ?><?php if (($r['email'] ?? null) !== null): ?><br><span class="erp-muted"><?= $this->e((string)$r['email']) ?></span><?php endif; ?><?php if ($r['source'] === 'meet'): ?><br><span class="erp-badge">do Meet</span><?php endif; ?></td>
                    <td><?php if ($canManageAssembly): ?>
                        <label class="erp-sr-only" for="as-online-link-<?= (int)$r['id'] ?>">Unidade de <?= $this->e($r['participant_name']) ?></label>
                        <select class="erp-select" id="as-online-link-<?= (int)$r['id'] ?>" data-assembly-online-link data-api="<?= $this->e($api('/' . $id . '/online/' . (int)$r['id'])) ?>">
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
                    <td><?php if ($canManageAssembly): ?>
                        <label class="erp-sr-only" for="as-online-vote-<?= (int)$r['id'] ?>">Votação de <?= $this->e($r['participant_name']) ?></label>
                        <select class="erp-select" style="min-width:11rem" id="as-online-vote-<?= (int)$r['id'] ?>" data-assembly-online-vote data-api="<?= $this->e($api('/' . $id . '/online/' . (int)$r['id'] . '/vote')) ?>">
                            <option value=""<?= $r['voted'] === null ? ' selected' : '' ?>><?= $auto === null ? 'Em branco' : 'Pelo sistema: ' . $auto ?></option>
                            <option value="sim"<?= $r['voted'] === 1 ? ' selected' : '' ?>>Sim</option>
                            <option value="nao"<?= $r['voted'] === 0 ? ' selected' : '' ?>>Não</option>
                        </select>
                    <?php else: $shown = $r['voted'] !== null ? ($r['voted'] === 1 ? 'Sim' : 'Não') : $auto; ?>
                        <?= $shown === null ? '<span class="erp-muted">—</span>' : '<span class="erp-badge erp-badge--' . ($shown === 'Sim' ? 'success' : 'warning') . '">' . $shown . '</span>' ?>
                    <?php endif; ?></td>
                    <td><?= $r['unit_id'] === null ? '<span class="erp-muted">—</span>' : ($r['checked_in'] ? '<span class="erp-badge erp-badge--success">Registrada</span>' : '<span class="erp-badge">Não registrada</span>') ?></td>
                    <?php if ($canManageAssembly): ?><td><button type="button" class="erp-btn erp-btn--sm erp-btn--danger" data-assembly-action data-api="<?= $this->e($api('/' . $id . '/online/' . (int)$r['id'] . '/delete')) ?>" data-confirm="Tirar <?= $this->e($r['participant_name']) ?> da lista online?" data-done="Participante tirado da lista." aria-label="Tirar <?= $this->e($r['participant_name']) ?> da lista"><?= $icon('trash', 'erp-icon--sm') ?></button></td><?php endif; ?>
                </tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>

        <?php if ($canManageAssembly): ?>
            <details class="erp-assembly-cancel">
                <summary class="erp-btn"><?= $icon('upload', 'erp-icon--sm') ?>Importar do Google Meet (opcional)</summary>
                <form class="erp-form" data-assembly-meet-import data-api="<?= $this->e($api('/' . $id . '/online/import')) ?>" data-replace="<?= $hasMeet ? '1' : '' ?>" data-replace-confirm="Trocar as linhas do Meet? O arquivo novo substitui as linhas que vieram do Meet; as adicionadas à mão ficam." data-confirm-action="Trocar" novalidate>
                    <div class="erp-form__grid">
                        <div class="erp-field erp-col-8"><label for="as-meet-file">Relatório de presença do Google Meet (CSV)</label>
                            <input class="erp-input" type="file" id="as-meet-file" name="file" accept=".csv,text/csv,text/plain" required aria-describedby="as-meet-hint">
                            <small class="erp-field__hint" id="as-meet-hint">Só nas contas Google Workspace que recebem o relatório de presença por e-mail. Baixe a planilha em CSV; cada pessoa é ligada ao morador pelo e-mail ou pelo nome.</small></div>
                        <div class="erp-field erp-field--actions erp-col-4"><button type="submit" class="erp-btn"><?= $icon('upload', 'erp-icon--sm') ?>Importar</button></div>
                    </div>
                    <div data-form-error aria-live="assertive"></div>
                </form>
            </details>
        <?php endif; ?>
    <?php endif; ?>
</section>

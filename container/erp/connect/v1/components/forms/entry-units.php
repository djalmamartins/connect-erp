<?php
/**
 * Unidades do lançamento novo, conta a pagar ou a receber (ADR 0313; janela "Selecionar unidades" do ADR 0829, pedido do
 * Djalma em 11/12/2026). O campo mostra o resumo do que foi escolhido e o botão da casinha abre a janela com todas as
 * unidades do condomínio (unidade, bloco, proprietário / inquilino), busca e "Selecionar todas". Ao confirmar, o erp.js
 * (data-entry-units) grava a primeira em unit_id e as outras em extra_unit_ids[]; cada unidade vira um lançamento com
 * os mesmos dados (EntryUnits). Com duas ou mais aparece "Forma de divisão". O servidor confere unidade e condomínio.
 * @var array $field @var list<array{id:int, condominium_id:int, label:string, block:string, owner:string, tenant:string}> $rows
 * @var array $values @var ?string $error @var ?string $extraError
 */
use Source\Services\Erp\EntryUnits;

$main = (int)(filter_var($values['unit_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
$extra = EntryUnits::extraIds($values['extra_unit_ids'] ?? null, $main ?: null);
$chosen = array_values(array_filter(array_merge([$main], $extra)));
$mode = is_string($values['unit_amount_mode'] ?? null) && isset(EntryUnits::MODES[$values['unit_amount_mode']]) ? $values['unit_amount_mode'] : 'each';
$labels = array_column($rows, 'label', 'id');
$chosenLabels = array_values(array_filter(array_map(static fn (int $id): ?string => $labels[$id] ?? null, $chosen)));
$summary = match (count($chosenLabels)) {
    0 => '',
    1, 2, 3 => implode(', ', $chosenLabels),
    default => implode(', ', array_slice($chosenLabels, 0, 3)) . ' e mais ' . (count($chosenLabels) - 3),
};
$message = $error ?? $extraError;
$hasNames = array_filter($rows, static fn (array $r): bool => $r['owner'] !== '' || $r['tenant'] !== '') !== [];
$hasBlocks = array_filter($rows, static fn (array $r): bool => $r['block'] !== '') !== [];
?>
<div class="erp-field erp-col-6 erp-entry-units<?= $message ? ' is-invalid' : '' ?>" id="f-extra_unit_ids" data-entry-units data-max="<?= EntryUnits::MAX_UNITS ?>">
    <span class="erp-field__label" id="f-unit_id-label">Unidades</span>
    <div class="erp-unit-picker">
        <button type="button" class="erp-input erp-unit-picker__field" id="f-unit_id" aria-haspopup="dialog" aria-controls="entry-units-dialog"
            aria-labelledby="f-unit_id-label f-unit_id" aria-describedby="f-unit_id-hint<?= $message ? ' f-unit_id-error' : '' ?>" data-entry-units-open>
            <span data-entry-units-summary data-empty="Nenhuma unidade"><?= $this->e($summary !== '' ? $summary : 'Nenhuma unidade') ?></span>
            <span class="erp-unit-picker__count" data-entry-units-count<?= count($chosenLabels) < 2 ? ' hidden' : '' ?>><?= count($chosenLabels) ?></span>
        </button>
        <button type="button" class="erp-icon-button erp-unit-picker__button" aria-label="Selecionar unidades" aria-controls="entry-units-dialog" data-entry-units-open><?= $icon('home', 'erp-icon--sm') ?></button>
    </div>
    <span class="erp-field__hint" id="f-unit_id-hint" data-entry-units-hint>Uma, várias ou todas. Com várias, sai um lançamento para cada unidade, com os mesmos dados.</span>
    <?php if ($message): ?><span class="erp-field__error" id="f-unit_id-error" role="alert"><?= $this->e($message) ?></span><?php endif; ?>
    <div data-entry-units-hidden hidden>
        <input type="hidden" name="unit_id" value="<?= $main > 0 ? $main : '' ?>">
        <?php foreach ($extra as $extraId): ?><input type="hidden" name="extra_unit_ids[]" value="<?= (int)$extraId ?>"><?php endforeach; ?>
    </div>

    <dialog class="erp-modal erp-modal--wide erp-units-dialog" id="entry-units-dialog" aria-labelledby="entry-units-dialog-title">
        <div class="erp-modal__head"><h2 id="entry-units-dialog-title">Selecionar unidades</h2><button type="button" class="erp-btn erp-btn--ghost erp-btn--sm" data-entry-units-cancel aria-label="Fechar"><?= $icon('close', 'erp-icon--sm') ?></button></div>
        <div class="erp-modal__body">
            <?php if ($rows === []): ?>
                <p class="erp-muted">Nenhuma unidade cadastrada.</p>
            <?php else: ?>
                <div class="erp-units-dialog__tools">
                    <label class="erp-check erp-units-dialog__all"><input type="checkbox" data-entry-units-all> <span data-entry-units-all-label>Selecionar todas</span></label>
                    <input class="erp-input erp-units-dialog__search" type="search" placeholder="Buscar unidade, bloco ou nome" aria-label="Buscar unidade, bloco ou nome" data-entry-units-search autocomplete="off">
                </div>
                <div class="erp-table-wrap erp-units-dialog__table" role="region" aria-label="Unidades" tabindex="0">
                    <table class="erp-table">
                        <thead><tr><th scope="col" class="erp-units-dialog__check"><span class="erp-sr-only">Marcar</span></th><th scope="col">Unidade</th><?php if ($hasBlocks): ?><th scope="col">Bloco</th><?php endif; ?><?php if ($hasNames): ?><th scope="col">Proprietário / inquilino</th><?php endif; ?></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $row): $rid = 'entry-unit-' . (int)$row['id']; ?>
                            <tr data-condominium="<?= (int)$row['condominium_id'] ?>" data-entry-unit-row data-search="<?= $this->e(mb_strtolower($row['label'] . ' ' . $row['block'] . ' ' . $row['owner'] . ' ' . $row['tenant'])) ?>">
                                <td class="erp-units-dialog__check"><input type="checkbox" id="<?= $rid ?>" value="<?= (int)$row['id'] ?>" data-label="<?= $this->e($row['label']) ?>" data-entry-unit<?= in_array((int)$row['id'], $chosen, true) ? ' checked' : '' ?>></td>
                                <td><label for="<?= $rid ?>"><?= $this->e($row['label']) ?></label></td>
                                <?php if ($hasBlocks): ?><td><?= $this->e($row['block'] !== '' ? $row['block'] : '—') ?></td><?php endif; ?>
                                <?php if ($hasNames): ?><td><?= $this->e($row['owner'] !== '' ? $row['owner'] : '—') ?><?php if ($row['tenant'] !== ''): ?><small class="erp-units-dialog__tenant">Inquilino: <?= $this->e($row['tenant']) ?></small><?php endif; ?></td><?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="erp-muted" data-entry-units-empty hidden>Escolha o condomínio para ver as unidades.</p>
                <p class="erp-muted" data-entry-units-none hidden>Nenhuma unidade encontrada.</p>
            <?php endif; ?>
        </div>
        <div class="erp-modal__foot">
            <span class="erp-units-dialog__picked" data-entry-units-picked aria-live="polite"></span>
            <button type="button" class="erp-btn" data-entry-units-cancel>Cancelar</button>
            <button type="button" class="erp-btn erp-btn--primary" data-entry-units-confirm>Confirmar</button>
        </div>
    </dialog>
</div>
<div class="erp-field erp-col-6" data-entry-units-mode<?= count($chosen) < 2 ? ' hidden' : '' ?>>
    <label for="f-unit_amount_mode">Forma de divisão</label>
    <select class="erp-select" id="f-unit_amount_mode" name="unit_amount_mode">
        <?php foreach (EntryUnits::MODES as $value => $label): ?><option value="<?= $value ?>"<?= $value === $mode ? ' selected' : '' ?>><?= $this->e($label) ?></option><?php endforeach; ?>
    </select>
    <span class="erp-field__hint">Dividir: o valor é o total e cada unidade paga uma parte igual.</span>
</div>

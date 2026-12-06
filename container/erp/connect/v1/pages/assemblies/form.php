<?php
/**
 * Formulário da assembleia (ADR 0780), o mesmo para Nova assembleia ($a = null) e Editar (rascunho ou convocada).
 * erp.js (data-assembly-form) manda para formApi: POST /api/v1/assemblies na criação e /api/v1/assemblies/{id}/edit
 * na edição. A pauta da edição vem pronta em data-items.
 * @var ?array $a @var array{normal:int, urgent:int} $noticeDays @var string $formApi @var callable $icon
 */
use Source\Controllers\Erp\Connect\AssemblyScreens as Screens;
use Source\Services\Erp\Assemblies;

$edit = $a !== null;
$p = $edit ? 'as-edit' : 'as';
$val = static fn (string $key): string => $edit ? (string)($a[$key] ?? '') : '';
$local = static fn (?string $at): string => $at === null || $at === '' ? '' : str_replace(' ', 'T', substr($at, 0, 16));
$items = $edit ? array_map(static fn (array $i): array => ['title' => (string)$i['title'], 'description' => $i['description'], 'vote_basis' => (string)$i['vote_basis'],
    'quorum' => (string)$i['quorum']], $a['items']) : [];
$urgent = $edit && !empty($a['urgent']);
?>
<form class="<?= $edit ? '' : 'erp-card ' ?>erp-form" data-assembly-form data-api="<?= $this->e($formApi) ?>" data-mode="<?= $edit ? 'edit' : 'create' ?>"<?= $edit ? ' data-items="' . $this->e((string)json_encode($items, JSON_UNESCAPED_UNICODE)) . '"' : '' ?> aria-labelledby="<?= $p ?>-form-title" novalidate>
    <?php if ($edit): ?>
        <h3 id="<?= $p ?>-form-title" class="erp-sr-only">Editar a assembleia</h3>
        <?php if ($a['status'] === 'convened'): ?>
            <div class="erp-alert erp-alert--warning" role="note"><?= $icon('alert') ?><div><strong>A assembleia já foi convocada.</strong>Mudar a data, o horário, o local, o formato, o tipo, a urgência ou a pauta cancela o edital anterior e publica um <strong>edital retificado</strong>: todos são convocados de novo, com o prazo da convenção (<?= Assemblies::days($noticeDays['normal']) ?>, ou <?= Assemblies::days($noticeDays['urgent']) ?> na urgência) contado de hoje (Código Civil, art. 1.354). Só o título muda sem novo edital.</div></div>
        <?php endif; ?>
    <?php else: ?>
        <div class="erp-card__head"><div><h2 id="<?= $p ?>-form-title">Nova assembleia</h2><p>Fica em rascunho até a convocação. O edital sai com pelo menos <?= Assemblies::days($noticeDays['normal']) ?> de antecedência (<?= Assemblies::days($noticeDays['urgent']) ?> na convocação de urgência), como está no cadastro do condomínio.</p></div></div>
    <?php endif; ?>
    <div class="erp-form__grid">
        <div class="erp-field erp-col-12"><label for="<?= $p ?>-title">Título</label><input class="erp-input" id="<?= $p ?>-title" name="title" minlength="5" maxlength="160" required value="<?= $this->e($val('title')) ?>"></div>
        <div class="erp-field erp-col-4"><label for="<?= $p ?>-kind">Tipo</label><select class="erp-select" id="<?= $p ?>-kind" name="kind" required><?php foreach (Screens::KINDS as $value => $label): ?><option value="<?= $value ?>"<?= $val('kind') === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
        <div class="erp-field erp-col-4"><label for="<?= $p ?>-mode">Formato</label><select class="erp-select" id="<?= $p ?>-mode" name="mode" required><?php foreach (Screens::MODES as $value => $label): ?><option value="<?= $value ?>"<?= $val('mode') === $value ? ' selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
        <div class="erp-field erp-col-4"><label for="<?= $p ?>-location">Local ou link da sala</label><input class="erp-input" id="<?= $p ?>-location" name="location" minlength="3" maxlength="255" required value="<?= $this->e($val('location')) ?>"></div>
        <div class="erp-field erp-col-6"><label for="<?= $p ?>-first">Primeira convocação</label><input class="erp-input" type="datetime-local" id="<?= $p ?>-first" name="first_call_at" min="<?= date('Y-m-d\TH:i') ?>" required value="<?= $this->e($local($edit ? $a['first_call_at'] : null)) ?>"></div>
        <div class="erp-field erp-col-6"><label for="<?= $p ?>-second">Segunda convocação</label><input class="erp-input" type="datetime-local" id="<?= $p ?>-second" name="second_call_at" aria-describedby="<?= $p ?>-second-hint" value="<?= $this->e($local($edit ? $a['second_call_at'] : null)) ?>"><small class="erp-field__hint" id="<?= $p ?>-second-hint" data-second-hint>Opcional. Pelo menos 30 minutos depois da primeira (15 minutos na virtual).</small></div>
        <div class="erp-field erp-col-12"><label class="erp-check"><input type="checkbox" name="urgent" value="1" data-urgent-toggle aria-controls="<?= $p ?>-urgent-box"<?= $urgent ? ' checked' : '' ?>> Convocação de urgência (prazo de <?= Assemblies::days($noticeDays['urgent']) ?>)</label><small class="erp-field__hint">Só para assembleia extraordinária e se a convenção do condomínio permitir. O motivo sai no edital.</small></div>
        <div class="erp-field erp-col-12" id="<?= $p ?>-urgent-box" data-urgent-box<?= $urgent ? '' : ' hidden' ?>><label for="<?= $p ?>-urgent-reason">Motivo da urgência</label><textarea class="erp-textarea" id="<?= $p ?>-urgent-reason" name="urgent_reason" rows="2" minlength="10" maxlength="500"<?= $urgent ? ' required' : '' ?> placeholder="Ex.: rompimento da prumada de água do bloco B, com obra que não pode esperar."><?= $this->e($val('urgent_reason')) ?></textarea></div>
    </div>
    <fieldset class="erp-assembly-agenda"><legend>Pauta (de 1 a <?= Assemblies::MAX_ITEMS ?> itens)</legend>
        <ol class="erp-assembly-agenda__list" data-agenda-list></ol>
        <button type="button" class="erp-btn erp-btn--sm" data-agenda-add data-max="<?= Assemblies::MAX_ITEMS ?>"><?= $icon('plus', 'erp-icon--sm') ?>Adicionar item</button>
    </fieldset>
    <template data-agenda-template><li class="erp-assembly-agenda__item" data-agenda-item><div class="erp-form__grid">
        <div class="erp-field erp-col-6"><label>Assunto</label><input class="erp-input" name="item_title" minlength="3" maxlength="160" required></div>
        <div class="erp-field erp-col-3"><label>Base do voto</label><select class="erp-select" name="vote_basis" required><?php foreach (Screens::BASES as $value => $label): ?><option value="<?= $value ?>"><?= $label ?></option><?php endforeach; ?></select></div>
        <div class="erp-field erp-col-3"><label>Quórum</label><select class="erp-select" name="quorum" required><?php foreach (Assemblies::QUORUM_LABELS as $value => $label): ?><option value="<?= $value ?>"><?= $this->e(ucfirst($label)) ?></option><?php endforeach; ?></select></div>
        <div class="erp-field erp-col-10"><label>Descrição</label><input class="erp-input" name="item_description" maxlength="2000"></div>
        <div class="erp-field erp-field--actions erp-col-2"><button type="button" class="erp-btn erp-btn--sm erp-btn--ghost" data-agenda-remove>Remover</button></div>
    </div></li></template>
    <div data-form-error aria-live="assertive"></div>
    <div class="erp-form__actions"><button type="submit" class="erp-btn erp-btn--primary"><?= $edit ? 'Salvar as mudanças' : 'Criar rascunho' ?></button></div>
</form>

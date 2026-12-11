<?php
/**
 * Cadastro/edição de um registro real, com histórico (auditoria) e exclusão confirmada.
 * Sem a permissão manage, mostra os dados somente para leitura.
 * @var array $definition @var ?int $recordId @var array $values @var array<string,string> $errors
 * @var list<array> $history @var list<array> $condominiums @var bool $canManage
 */
$this->layout('default');
$route = $definition['route'];
$isNew = $recordId === null;
$readonly = !$canManage;
$action = erp_url($isNew ? $route : $route . '/' . (int)$recordId);
$actionLabels = ['create' => 'Cadastro criado', 'update' => 'Cadastro alterado', 'delete' => 'Cadastro excluído'];
$this->insert('components/layout/page-head', [
    'pageEyebrow' => ($catalog['groups'][$definition['group'] ?? 'cadastros']['label'] ?? 'Cadastros') . ' · ' . $definition['label'],
    'pageTitle' => $title,
    'pageLead' => $isNew ? 'Preencha os dados e salve. Campos com * são obrigatórios.' : ($readonly ? 'Você tem acesso somente para consulta.' : 'Altere os dados e salve. Toda alteração fica registrada no histórico.'),
]);
?>
<?php if ($errors !== []):
    // ADR 0152: diz quais campos e o porquê, sem obrigar a procurar o destaque no formulário.
    $fieldErrors = array_diff_key($errors, ['_form' => 1]); ?>
    <div class="erp-alert erp-alert--danger" role="alert"><?= $icon('alert') ?><div><strong><?= $this->e($errors['_form'] ?? 'Não foi possível salvar. Revise os campos abaixo.') ?></strong>
        <?php if ($fieldErrors !== []): ?><ul class="erp-alert__list"><?php foreach ($fieldErrors as $errorField => $errorText): ?><li><a href="#f-<?= $this->e((string)$errorField) ?>"><?= $this->e((string)($definition['fields'][$errorField]['label'] ?? (['status' => 'Situação', 'extra_unit_ids' => 'Unidades'][$errorField] ?? $errorField))) ?></a>: <?= $this->e((string)$errorText) ?></li><?php endforeach; ?></ul><?php endif; ?>
    </div></div>
<?php endif; ?>
<?php if ($definition['scope'] !== 'none' && $condominiums === [] && $isNew): ?>
    <div class="erp-alert erp-alert--warning" role="note"><?= $icon('info') ?><div><?php if ($user->can('erp.condominiums.manage')): ?>Nenhum condomínio ativo cadastrado. <a href="<?= erp_url('/condominios/novo') ?>">Cadastre um condomínio</a> antes de continuar.<?php else: ?>Você ainda não tem acesso a nenhum condomínio ativo. Solicite o vínculo ao administrador do sistema.<?php endif; ?></div></div>
<?php endif; ?>

<div class="erp-grid erp-grid--main">
    <form class="erp-card erp-form" method="post" action="<?= $action ?>"<?= ($entryFiles ?? null) !== null ? ' enctype="multipart/form-data"' : '' ?> data-erp-validate novalidate aria-labelledby="reg-form-title">
        <?= csrf_input() ?>
        <?php if (is_string($values['_return'] ?? null) && $values['_return'] !== ''): // volta para o checklist de chegada (ADR 0724) ?>
            <input type="hidden" name="_return" value="<?= $this->e($values['_return']) ?>">
        <?php endif; ?>
        <div class="erp-card__head"><div><h2 id="reg-form-title">Dados <?= $definition['gender'] === 'a' ? 'da' : 'do' ?> <?= $this->e($definition['entity']) ?></h2></div></div>
        <div class="erp-form__grid">
            <?php foreach ($definition['fields'] as $name => $field) {
                if ($name === 'unit_id' && ($entryUnits ?? false) === true) {
                    // ADR 0833: no lançamento novo a unidade sai da janela "Selecionar unidades" (uma, várias ou todas).
                    $this->insert('components/forms/entry-units', ['field' => $field, 'rows' => $entryUnitRows ?? [], 'values' => $values,
                        'error' => $errors['unit_id'] ?? null, 'extraError' => $errors['extra_unit_ids'] ?? null]);
                    continue;
                }
                $this->insert('components/forms/registry-field', [
                    'field' => $field, 'value' => $values[$name] ?? null, 'error' => $errors[$name] ?? null,
                    'condominiums' => $condominiums, 'units' => $units ?? [], 'refOptions' => ($refs ?? [])[$name] ?? [], 'readonly' => $readonly,
                    'attachment' => (($registryAttachment ?? null)['field'] ?? null) === $name ? $registryAttachment : null,
                ]);
            } ?>
            <?php if ($definition['slug'] === 'tariffs' && !$readonly) {
                $this->insert('components/forms/gas-kg-converter');   // ADR 0787: preço do GLP por kg → valor por m³
            } ?>
            <?php if (($entryFiles ?? null) !== null) {
                // ADR 0749: conta ou nota fiscal e comprovante já no lançamento novo.
                $this->insert('components/forms/entry-files', ['files' => $entryFiles, 'hadErrors' => $errors !== []]);
            } ?>
            <?php $this->insert('components/forms/registry-field', [
                'field' => ['name' => 'status', 'label' => 'Situação', 'type' => 'select', 'required' => true, 'span' => 4, 'options' => $definition['status'], 'hint' => null],
                'value' => $values['status'] ?? 'active', 'error' => $errors['status'] ?? null, 'condominiums' => [], 'readonly' => $readonly, 'attachment' => null,
            ]); ?>
        </div>
        <?php if (($welcomeOnSave ?? false) === true): $welcomeChoice = (string)($values['send_welcome'] ?? ''); ?>
            <?php // ADR 0710: boas-vindas ao salvar, desmarcado de começo (ninguém recebe nada sem a equipe decidir). ?>
            <fieldset class="erp-field" aria-describedby="f-send-welcome-hint"><legend>Boas-vindas</legend>
                <label class="erp-check"><input type="radio" name="send_welcome" value=""<?= $welcomeChoice === '' ? ' checked' : '' ?>> Não enviar agora</label>
                <label class="erp-check"><input type="radio" name="send_welcome" value="email"<?= $welcomeChoice === 'email' ? ' checked' : '' ?>> Enviar por e-mail ao salvar</label>
                <label class="erp-check"><input type="radio" name="send_welcome" value="whatsapp"<?= $welcomeChoice === 'whatsapp' ? ' checked' : '' ?>> Enviar pelo WhatsApp ao salvar</label>
                <p class="erp-field__hint" id="f-send-welcome-hint">O convite do app vale 7 dias. Precisa de e-mail e CPF/CNPJ; pelo WhatsApp, também do telefone marcado como WhatsApp. Dá para mandar depois pela ficha ou pela lista.</p>
            </fieldset>
        <?php endif; ?>
        <div class="erp-form__actions">
            <a class="erp-btn" href="<?= erp_url($route) ?>"><?= $readonly ? 'Voltar' : 'Cancelar' ?></a>
            <?php if (!$readonly): ?><button type="submit" class="erp-btn erp-btn--primary">Salvar</button><?php endif; ?>
        </div>
    </form>

    <div class="erp-stack">
    <?php if ($definition['slug'] === 'residents' && $canManage) {
        // ADR 0162: reaproveitar a pessoa e vinculá-la a várias unidades (inclusive de outros condomínios).
        $this->insert('components/cards/person-link', [
            'person' => $isNew ? null : ['id' => (int)$recordId, 'name' => (string)($values['name'] ?? '')],
            'units' => $units ?? [], 'condominiums' => $condominiums,
        ]);
    } ?>
    <?php if (($residentWelcome ?? null) !== null) {
        // ADR 0710: boas-vindas por e-mail ou pelo WhatsApp, com a situação do acesso ao app.
        $this->insert('components/cards/resident-welcome', ['welcome' => $residentWelcome]);
    } ?>
    <?php if (($boardPicker ?? null) !== null) {
        // ADR 0686: moradores do prédio e síndicos profissionais para o síndico e o conselho.
        $this->insert('components/cards/board-picker', ['picker' => $boardPicker]);
    } ?>
    <?php if (($unitOccupants ?? null) !== null) {
        // ADR 0311: inquilino e proprietário da unidade, com busca, cadastro rápido e troca com datas e faturas.
        $this->insert('components/cards/unit-occupants', ['occupants' => $unitOccupants]);
    } ?>
    <?php if (($entrySettlement ?? null) !== null) {
        $this->insert('components/cards/entry-settlement', ['settlement' => $entrySettlement]);
    } ?>
    <?php if (($entryAttachments ?? null) !== null) {
        // ADR 0174: nota fiscal, comprovante e recibo do lançamento, numerados no livro caixa.
        $this->insert('components/cards/entry-attachments', ['attachments' => $entryAttachments]);
    } ?>
    <?php if (($serviceReceipt ?? null) !== null) {
        // ADR 0827: recibo do prestador que não emite nota fiscal, para imprimir e assinar.
        $this->insert('components/cards/service-receipt', ['receipt' => $serviceReceipt]);
    } ?>
    <?php if (($occurrenceTicket ?? null) !== null) {
        $this->insert('components/cards/occurrence-ticket', ['ticket' => $occurrenceTicket]);
    } ?>
    <?php if (($recordAction ?? null) !== null) {
        $this->insert('components/cards/record-action', ['action' => $recordAction]);
    } ?>
    <aside class="erp-card" aria-labelledby="reg-history-title">
        <div class="erp-card__head"><div><h2 id="reg-history-title">Histórico</h2><p>Registro de auditoria deste cadastro</p></div></div>
        <?php if ($isNew || $history === []): ?>
            <p class="erp-field__hint"><?= $isNew ? 'O histórico começa quando o cadastro for salvo.' : 'Sem alterações registradas.' ?></p>
        <?php else: ?>
            <ul class="erp-list">
                <?php foreach ($history as $entry): ?>
                    <li><span class="erp-list__icon<?= $entry['action'] === 'delete' ? ' erp-list__icon--danger' : '' ?>"><?= $icon($entry['action'] === 'create' ? 'plus' : 'edit', 'erp-icon--sm') ?></span>
                        <div class="erp-list__body"><strong><?= $this->e($actionLabels[$entry['action']] ?? $entry['action']) ?></strong>
                            <small><?= $this->e($entry['user'] ?? 'Sistema') ?><?= $entry['action'] === 'update' && $entry['fields'] !== [] ? ' · ' . $this->e(implode(', ', $entry['fields'])) : '' ?></small></div>
                        <span class="erp-list__meta"><?= $this->e(date_fmt($entry['created_at'], 'd/m/Y H:i')) ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (!$isNew && !$readonly): ?>
            <div style="margin-top:16px"><button type="button" class="erp-btn erp-btn--danger erp-btn--block" data-erp-modal-open="reg-delete"><?= $icon('trash', 'erp-icon--sm') ?>Excluir <?= $this->e($definition['entity']) ?></button></div>
        <?php endif; ?>
    </aside>
    </div>
</div>

<?php if (!$isNew && !$readonly): ?>
    <dialog class="erp-modal" id="reg-delete" aria-labelledby="reg-delete-title">
        <form method="post" action="<?= erp_url($route . '/' . (int)$recordId . '/excluir') ?>">
            <?= csrf_input() ?>
            <div class="erp-modal__head">
                <h2 id="reg-delete-title">Excluir <?= $this->e($definition['entity']) ?></h2>
                <button type="button" class="erp-icon-button" data-erp-modal-close aria-label="Fechar"><?= $icon('close') ?></button>
            </div>
            <div class="erp-modal__body">
                <div class="erp-alert erp-alert--danger"><?= $icon('alert') ?><div><strong>O registro sai das listagens e da API.</strong>O histórico de auditoria é mantido. Se a pessoa ainda tiver vínculo, prefira mudar a situação para inativo.</div></div>
            </div>
            <div class="erp-modal__foot">
                <button type="button" class="erp-btn" data-erp-modal-close>Cancelar</button>
                <button type="submit" class="erp-btn erp-btn--danger">Excluir</button>
            </div>
        </form>
    </dialog>
<?php endif; ?>

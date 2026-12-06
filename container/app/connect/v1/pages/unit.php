<?php
/** Unidade (revisão de 15/11): atalhos da unidade, veículos e pets. Os dados da pessoa ficam no Perfil. @var array $link @var array{pets:list<array>, vehicles:list<array>, can_manage:bool} $petsVehicles (ResidentPetsVehicles::list; cadastro e retirada desde o ADR 0775) */
use Source\Services\Resident\ResidentPetsVehicles as PV;

$this->layout('default');
$species = ['cao' => 'Cão', 'gato' => 'Gato', 'ave' => 'Ave', 'outro' => 'Outro'];
?>
<header class="app-page-head"><?php if (!empty($link)): ?><span class="app-eyebrow"><?= $this->e($link["condominium_name"]) ?></span><?php endif; ?><h1>Unidade</h1><p><?= $this->e($link['unit_label']) ?> · <?= $this->e($link['condominium_name']) ?></p></header>
<?php
$on = static fn (string $feature): bool => in_array($feature, $link['features'], true);
$count = static fn (int $n): string => $n === 0 ? 'Nenhum cadastrado' : ($n === 1 ? '1 cadastrado' : $n . ' cadastrados');
$this->insert('partials/actions', ['label' => 'Unidade', 'items' => array_values(array_filter([
    $on('household') ? ['Moradores', app_url('/minha-unidade/moradores'), 'users', 'Família e inquilinos'] : null,
    ['Veículos', '#veiculos', 'car', $count(count($petsVehicles['vehicles']))],
    $on('deliveries') ? ['Correspondências', app_url('/encomendas'), 'box', 'Encomendas na portaria'] : null,
    ['Pets', '#pets', 'paw', $count(count($petsVehicles['pets']))],
    $on('visitors') ? ['Autorizar entrada', app_url('/visitantes'), 'user-check', 'Visitantes e prestadores'] : null,
    $on('occurrences') ? ['Chamados', app_url('/ocorrencias'), 'alert', 'Consultar e abrir'] : null,
]))]);
?>
<?php
$canManage = !empty($petsVehicles['can_manage']);
$novo = (string)($_GET['novo'] ?? '');
$remove = function (string $path, string $what): string {
    return '<form method="post" action="' . app_url($path) . '" data-app-confirm="Tirar ' . $this->e($what) . ' da unidade?" data-confirm-undo="nao"'
        . ' data-confirm-undo-text="Para voltar, cadastre de novo." data-confirm-action="Tirar">' . csrf_input() . '<button class="app-link-button" type="submit">Tirar</button></form>';
};
?>
<section class="app-section" id="veiculos">
    <h2>Veículos</h2>
    <?php if ($canManage): ?>
    <details class="app-card app-form-card"<?= $novo === 'veiculo' ? ' open' : '' ?>>
        <summary><h2>Cadastrar veículo</h2></summary>
        <form method="post" action="<?= app_url('/minha-unidade/veiculos') ?>" class="app-form">
            <?= csrf_input() ?>
            <div class="app-field-row">
                <label class="app-field">Placa <input type="text" name="plate" maxlength="8" required autocomplete="off" autocapitalize="characters" placeholder="ABC1D23"></label>
                <label class="app-field">Tipo <select name="kind" required><?php foreach (PV::KINDS as $key => $label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach; ?></select></label>
            </div>
            <div class="app-field-row">
                <label class="app-field">Marca e modelo (opcional) <input type="text" name="model" maxlength="80" autocomplete="off" placeholder="Fiat Argo"></label>
                <label class="app-field">Cor (opcional) <input type="text" name="color" maxlength="30" autocomplete="off"></label>
            </div>
            <button class="app-button" type="submit">Cadastrar veículo</button>
            <p class="app-hint">A portaria e a administração veem o veículo no ERP. A vaga é definida pela administração.</p>
        </form>
    </details>
    <?php endif; ?>
    <?php if ($petsVehicles['vehicles'] === []): ?><?php $this->insert('partials/empty', ['icon' => 'car', 'text' => 'Nenhum veículo cadastrado.']) ?><?php endif; ?>
    <ul class="app-items">
    <?php foreach ($petsVehicles['vehicles'] as $v):
        $line = trim(($v['kind_label'] ?? '') . ' · ' . trim(($v['model'] ?? '') . ' ' . ($v['color'] ?? '')), ' ·') . ($v['parking_spot'] ? ' · vaga ' . $v['parking_spot'] : '');
        $this->insert('partials/item', ['icon' => 'car', 'title' => $v['plate'], 'lines' => [$line],
            'actions' => $canManage ? $remove('/minha-unidade/veiculos/' . $v['id'] . '/remover', 'o veículo ' . $v['plate']) : null]);
    endforeach; ?>
    </ul>
</section>
<section class="app-section" id="pets">
    <h2>Pets</h2>
    <?php if ($canManage): ?>
    <details class="app-card app-form-card"<?= $novo === 'pet' ? ' open' : '' ?>>
        <summary><h2>Cadastrar pet</h2></summary>
        <form method="post" action="<?= app_url('/minha-unidade/pets') ?>" class="app-form">
            <?= csrf_input() ?>
            <div class="app-field-row">
                <label class="app-field">Nome <input type="text" name="name" maxlength="80" required autocomplete="off"></label>
                <label class="app-field">Espécie <select name="species" required><?php foreach (PV::SPECIES as $key => $label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach; ?></select></label>
            </div>
            <div class="app-field-row">
                <label class="app-field">Porte (opcional) <select name="size"><option value="">—</option><?php foreach (PV::SIZES as $key => $label): ?><option value="<?= $key ?>"><?= $label ?></option><?php endforeach; ?></select></label>
                <label class="app-field">Raça (opcional) <input type="text" name="breed" maxlength="80" autocomplete="off"></label>
            </div>
            <label class="app-check"><input type="checkbox" name="vaccinated" value="1"> Vacinação em dia</label>
            <button class="app-button" type="submit">Cadastrar pet</button>
            <p class="app-hint">A administração vê o pet no ERP.</p>
        </form>
    </details>
    <?php endif; ?>
    <?php if ($petsVehicles['pets'] === []): ?><?php $this->insert('partials/empty', ['icon' => 'paw', 'text' => 'Nenhum pet cadastrado.']) ?><?php endif; ?>
    <ul class="app-items">
    <?php foreach ($petsVehicles['pets'] as $p):
        $this->insert('partials/item', ['icon' => 'paw', 'title' => $p['name'], 'lines' => [($species[$p['species']] ?? $p['species']) . ($p['breed'] ? ' · ' . $p['breed'] : '')],
            'badge' => $p['vaccinated'] ? ['Vacinado', 'success'] : ['Vacina pendente', 'warning'],
            'actions' => $canManage ? $remove('/minha-unidade/pets/' . $p['id'] . '/remover', $p['name']) : null]);
    endforeach; ?>
    </ul>
    <?php if (!$canManage): ?><p class="app-hint">Veículos e pets são cadastrados pelo proprietário, pelo inquilino ou pelo morador.</p><?php endif; ?>
</section>

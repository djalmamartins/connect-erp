<?php
/**
 * Quem está com o item do que ficou para trás (ADR 0772, desenho B escolhido pelo Djalma em 06/12/2026): a foto (ou as
 * iniciais) e o nome. $place 'top' = só o círculo, no canto direito; 'foot' = círculo pequeno + papel + nome, na linha
 * de baixo, antes dos botões.
 * @var array{id:?int, name:string, role:string}|null $responsible MyDay::withResponsible()
 * @var string $place top|foot
 */
if (!is_array($responsible ?? null)) {
    return;
}
$name = (string)$responsible['name'];
$circle = \Source\Support\Avatar::forUser($responsible['id'] ?? null, $name, 'erp-avatar md-owner__avatar' . (($place ?? 'foot') === 'top' ? '' : ' md-owner__avatar--sm'), $name);
if (($place ?? 'foot') === 'top'): ?>
    <span class="md-owner md-owner--top" aria-hidden="true"><?= $circle ?></span>
<?php else: ?>
    <span class="md-owner"><?= $circle ?><small><?= $this->e((string)$responsible['role']) ?>:</small> <strong><?= $this->e($name) ?></strong></span>
<?php endif;

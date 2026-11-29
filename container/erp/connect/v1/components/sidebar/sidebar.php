<?php
/**
 * Sidebar do ERP: grupos do catálogo em <details>, item ativo e modo recolhido.
 * Grupos longos (mais de 14 páginas) mostram cada seção como submenu recolhível com
 * todas as suas páginas, para o menu caber na tela sem esconder nenhuma página.
 *
 * @var array $catalog
 * @var ?string $currentGroup
 * @var ?array $nav       grupos do menu (ErpNav::build), ADR 0398
 * @var ?string $navMode   'novo' ou 'atual'
 * @var ?string $navGroup  grupo do menu da página atual
 * @var ?string $currentPageId
 * @var callable $icon
 * @var callable $anchor
 * @var callable $canSee  esconde páginas sem a permissão própria (a rota valida de novo)
 * @var ?array<string,int> $navBadges  número ao lado do item (ADR 0644: propostas novas do site)
 */
// Menu novo ou atual (ADR 0398): os grupos vêm de ErpNav; o catálogo continua dando nome e endereço de cada página.
$navMode ??= \Source\Services\Erp\ErpNav::mode();
$nav ??= \Source\Services\Erp\ErpNav::build($catalog, $navMode);
$navGroup ??= \Source\Services\Erp\ErpNav::groupOf($nav, $currentPageId) ?? (isset($nav[(string)$currentGroup]) ? $currentGroup : null);
$pagesByGroup = [];
foreach ($nav as $groupKey => $group) {
    foreach ($group['items'] as [$id, $section]) {
        if (isset($catalog['pages'][$id]) && $canSee($id)) {
            $pagesByGroup[$groupKey][$id] = ['section' => $section] + $catalog['pages'][$id];
        }
    }
}
$currentSection = $currentPageId !== null ? \Source\Services\Erp\ErpNav::sectionOf($nav, $currentPageId) : null;
$navBadges ??= [];
// Selo do item e do grupo (ADR 0644): o número aparece no item e, com o grupo fechado, no nome do grupo.
$badge = static fn (int $count, string $what): string => $count > 0
    ? '<span class="erp-nav__badge"><span aria-hidden="true">' . ($count > 99 ? '99+' : $count) . '</span><span class="erp-sr-only">, ' . $count . ' ' . $what . '</span></span>' : '';
// Foto do perfil ou as iniciais (avatar único, ADR 0699).
$avatar = \Source\Support\Avatar::forUser((int)($user->id ?? 0), trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')), 'erp-avatar');
?>
<aside class="erp-sidebar" id="erp-sidebar" aria-label="Navegação do ERP">
    <div class="erp-sidebar__head">
        <a class="erp-brand" href="<?= erp_url('/dashboard') ?>" aria-label="ERP Connect Condomínios — início">
            <img class="erp-brand__logo" src="<?= $this->e(function_exists('site_logo_url') ? site_logo_url() : theme('/assets/images/logo-connect-condominios.svg')) ?>" alt="Connect Condomínios" width="186" height="62">
            <img class="erp-brand__mark" src="<?= theme('/assets/images/marca_connect.svg') ?>" alt="" width="40" height="40">
        </a>
        <button type="button" class="erp-sidebar__collapse" data-erp-collapse aria-label="Recolher menu" aria-controls="erp-sidebar" aria-expanded="true"><?= $icon('chevron-left') ?></button>
        <button type="button" class="erp-sidebar__close" data-erp-nav-close aria-label="Fechar menu"><?= $icon('close') ?></button>
    </div>
    <?php /* Alternador de ambientes único (ADR 0627): o mesmo do Studio e do Help Desk; lista em Source\Services\Environments (ADR 0034). */ ?>
    <div class="erp-sidebar__envswitch"><?= \Source\Support\EnvironmentSwitcher::render($user, 'erp', 'ERP', 'Connect Condomínios') ?></div>
    <nav class="erp-nav" aria-label="Menu principal">
        <?php foreach ($nav as $groupKey => $group):
            $pages = $pagesByGroup[$groupKey] ?? [];
            if ($pages === [] && $groupKey !== 'dashboard') {
                continue;
            }
            $isActive = $navGroup === $groupKey;
            $groupBadge = array_sum(array_intersect_key($navBadges, $pages));
            if ($groupKey === 'dashboard'): ?>
                <a class="erp-nav__link" href="<?= erp_url('/dashboard') ?>"<?= $currentPageId === 'AP-001' ? ' aria-current="page"' : '' ?> title="Dashboard"><?= $icon($group['icon']) ?><span class="erp-nav__label">Dashboard</span></a>
                <?php if (isset($pages['CN-010'])): // Meu Dia (ADR 0630): link direto logo abaixo do Dashboard ?>
                    <a class="erp-nav__link" href="<?= erp_url('/meu-dia') ?>"<?= $currentPageId === 'CN-010' ? ' aria-current="page"' : '' ?> title="Meu Dia"><?= $icon('clock') ?><span class="erp-nav__label">Meu Dia</span><?php $late = (int)($navBadges['CN-010'] ?? 0); if ($late > 0): // ADR 0658: tarefas atrasadas, em vermelho ?><span class="erp-nav__badge" style="background:var(--erp-danger);color:#fff"><span aria-hidden="true"><?= $late > 99 ? '99+' : $late ?></span><span class="erp-sr-only">, <?= $late ?> tarefa(s) atrasada(s)</span></span><?php endif; ?></a>
                <?php endif; ?>
                <?php if (\Source\Services\Environments::canAccess($user, 'email')): // E-mail (ADR 0719): o webmail da Connect, com login próprio, numa aba nova ?>
                    <a class="erp-nav__link" href="<?= $this->e((string)\Source\Services\Environments::webmailUrl()) ?>" target="_blank" rel="noopener" title="E-mail (abre em outra aba)"><?= $icon('mail') ?><span class="erp-nav__label">E-mail</span><span class="erp-sr-only"> (abre em outra aba)</span></a>
                <?php endif; ?>
                <?php continue;
            endif;
            $long = count($pages) > 14;
            // Visão geral só nos grupos que também são módulo do catálogo (Agenda, Portaria e Leituras não têm).
            $hubHref = $group['hub'];
            $hasHub = $hubHref !== null && !in_array($hubHref, array_column($catalog['pages'], 'route'), true); ?>
            <details class="erp-nav__group" data-erp-group="<?= $this->e($groupKey) ?>"<?= $isActive ? ' open' : '' ?>>
                <summary<?= $isActive ? ' class="is-active"' : '' ?> title="<?= $this->e($group['label']) ?>"><?= $icon($group['icon']) ?><span class="erp-nav__label"><?= $this->e($group['label']) ?></span><?= $badge((int)$groupBadge, 'proposta(s) nova(s)') ?></summary>
                <div class="erp-nav__sub">
                    <?php if ($hasHub): ?>
                        <a href="<?= erp_url($hubHref) ?>"<?= $isActive && $currentPageId === null ? ' aria-current="page"' : '' ?>>Visão geral</a>
                    <?php endif; ?>
                    <?php if ($long):
                        // Grupos longos: cada seção vira um submenu recolhível com todas as páginas dela,
                        // para nenhuma página ficar escondida atrás da visão geral (teste do Djalma, 09/11).
                        $bySection = [];
                        foreach ($pages as $id => $page) {
                            $bySection[$page['section'] !== '' ? $page['section'] : 'Outras'][$id] = $page;
                        }
                        foreach ($bySection as $section => $sectionPages):
                            $sectionActive = $isActive && $currentSection === $section; ?>
                            <details class="erp-nav__section"<?= $sectionActive ? ' open' : '' ?>>
                                <summary><?= $this->e($section) ?></summary>
                                <?php foreach ($sectionPages as $id => $page): ?>
                                    <a href="<?= erp_url($page['route']) ?>"<?= $currentPageId === $id ? ' aria-current="page"' : '' ?>><?= $this->e($page['name']) ?><?= $badge((int)($navBadges[$id] ?? 0), 'nova(s)') ?></a>
                                <?php endforeach; ?>
                            </details>
                        <?php endforeach;
                    else:
                        $lastSection = '';
                        foreach ($pages as $id => $page):
                            if ($page['section'] !== '' && $page['section'] !== $lastSection):
                                $lastSection = $page['section']; ?>
                                <span class="erp-nav__heading"><?= $this->e($lastSection) ?></span>
                            <?php endif; ?>
                            <a href="<?= erp_url($page['route']) ?>"<?= $currentPageId === $id ? ' aria-current="page"' : '' ?>><?= $this->e($page['name']) ?><?= $badge((int)($navBadges[$id] ?? 0), 'nova(s)') ?></a>
                        <?php endforeach;
                    endif; ?>
                </div>
            </details>
        <?php endforeach; ?>
    </nav>
    <div class="erp-sidebar__foot">
        <form class="erp-sidebar__menu-mode" method="post" action="<?= erp_url('/preferencias/menu') ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="back" value="<?= $this->e(\Source\Support\Erp\CondominiumContext::relativePath()) ?>">
            <input type="hidden" name="menu" value="<?= $navMode === 'atual' ? 'novo' : 'atual' ?>">
            <button type="submit" title="<?= $navMode === 'atual' ? 'Voltar para o menu novo, com Agenda, Portaria e Leituras' : 'Usar o menu de antes, com o grupo Operacional' ?>"><?= $icon('menu', 'erp-icon--sm') ?><span class="erp-nav__label"><?= $navMode === 'atual' ? 'Usar o menu novo' : 'Usar o menu antigo' ?></span></button>
        </form>
        <a class="erp-sidebar__profile" href="<?= erp_url('/seguranca') . '#foto' ?>" title="Minha conta">
            <?= $avatar ?>
            <div><strong><?= $this->e(trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''))) ?></strong><small>Connect · administradora</small></div>
        </a>
    </div>
</aside>
<div class="erp-backdrop" data-erp-nav-close></div>

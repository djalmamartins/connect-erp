# 0713 — Logo da Connect um pouco maior no menu do ERP

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** identidade do ERP (sidebar verde-escura, logo dourada, decisão de 08/11), 0627 (alternador de ambientes).

## Contexto

O Djalma achou a logo dourada da Connect pequena no topo do menu lateral do ERP e pediu que ela ficasse
"um pouquinho mais visível". A logo é 3:1; com `width: 152px` e `max-height: 44px` ela aparecia, na prática,
com cerca de 132×44 px, sobrando espaço ao lado do botão de recolher o menu.

## Decisão

- `.erp-brand__logo` passa a `width: 168px; max-height: 56px`, o que dá 168×56 px: a largura livre do topo do
  menu (250 px menos margens, menos o botão de recolher de 34 px). Cerca de 27% maior, sem empurrar o botão.
- O topo do menu (`.erp-sidebar__head`) passa a `min-height: 56px` para a logo não encostar no alternador.
- Menu recolhido: a marca (`.erp-brand__mark`) vai de 34 para 40 px, cabendo nos 76 px da coluna.
- Celular: o menu abre por cima com 300 px; a logo usa as mesmas medidas e cabe ao lado do botão de fechar.
- `width`/`height` do `<img>` no `sidebar.php` acompanham as novas medidas, para não pular o layout ao carregar.

## Consequências

- Só CSS e atributos de imagem; nenhuma rota, dado ou permissão muda. `erp.min.css` regerado.
- Se a logo do site (`site_logo_url()`) for trocada por uma de outra proporção, ela continua limitada a 168×56.

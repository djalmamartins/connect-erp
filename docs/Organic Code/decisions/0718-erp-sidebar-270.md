# 0718 — Menu do ERP com 270 px para a logo ficar maior

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** 0713 (logo um pouco maior no menu do ERP).

## Contexto

Depois da ADR 0713 a logo já ocupava toda a largura livre ao lado do botão de recolher (168×56 px num menu de
250 px). O Djalma escolheu, no cartão de decisão de 29/11, alargar o menu um pouco para a logo crescer mais.

## Decisão

- `--erp-sidebar-width` vai de 250 para 270 px (só desktop; no celular o menu continua com até 300 px).
- `.erp-brand__logo` passa a `width: 186px; max-height: 62px` (186×62 px) e o topo do menu a `min-height: 62px`.
- Menu recolhido sem mudança (76 px, marca de 40 px).

## Consequências

- A área das telas fica 20 px mais estreita no desktop com o menu aberto. `erp.min.css` regerado.
- Studio e Help Desk usam a mesma medida (`--cx-sidebar-width` em `connect-shell.css`, conferida pelo `StudioErpShellTest`), então o menu deles também passa a 270 px.

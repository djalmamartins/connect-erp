# 0716 — Filtro de um campo só fica numa linha

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** formulários padronizados (inputs 40px, PR #98), 0703 (Minha empresa).

## Contexto

Em Minha empresa → Lançamentos, o filtro "Mês" fica no cabeçalho do quadro, ao lado do título. O `.erp-filters`
quebra linha (`flex-wrap: wrap`) e, como item do cabeçalho, encolhia até a largura mínima: o campo e o botão
"Ver" apareciam em duas linhas. O Djalma pediu que ficassem numa linha só.

## Decisão

- Regra única no `erp.css`: todo `.erp-filters` com **um campo e o botão** (`.erp-field--actions` por último,
  nenhum terceiro `div`) usa `flex-wrap: nowrap` e o campo fica com 240 px (encolhe até 160 px). Campos ocultos
  (`input type="hidden"`) não contam.
- Vale para todos os filtros iguais sem mudar o HTML: Painel e Lançamentos de Minha empresa, Fechamento do mês,
  Livro caixa, Balanço patrimonial e Previsão orçamentária, entre outros.
- No celular esse filtro também fica numa linha (os filtros com vários campos continuam empilhados).
- Campo e botão alinhados pela base (`align-items: flex-end`, já padrão), ambos com 40 px.

## Consequências

- Só CSS; nenhuma rota, dado ou permissão muda. `erp.min.css` regerado.
- Filtro com dois campos ou mais segue como antes.

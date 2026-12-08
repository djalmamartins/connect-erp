# 0753 — Filtro Pagas / Em aberto em Lançamentos (ERP 1.9.12)

- Status: Aceito
- Data: 04/12/2026
- Origem: Djalma perguntou como ver as contas já pagas (02/12/2026) e aprovou o filtro ("pode colocar", 04/12/2026).
- Relacionadas: ADR 0310 (filtro de marca `flag_filter`), ADR 0745 (vencimento de/até e baixa na lista).

## Contexto

Contas a pagar e Contas a receber mostram só o que está em aberto (`paid_on` vazio). As pagas ficam em
Financeiro › Lançamentos, que não tinha como separar pagas de abertas.

## Decisão

- Lançamentos ganha `flag_filter` em `paid_on` (`?pagamento=pagas|em-aberto`), rótulo "Pagamento".
- O `flag_filter` passa a aceitar, além de um número (igualdade), os valores `filled` (campo preenchido, `IS NOT NULL`)
  e `empty` (`IS NULL`). Sem parâmetro na consulta; o campo vem da definição, nunca da URL.
- Junta com Natureza, Condomínio e Vencimento de/até.

## Consequências

- ERP 1.9.12 (migration `20261204_1910_versions_paid_filter`). Teste em `ManualTestFixesTest`.

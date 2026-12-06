# CN-025 — Prévia da cobrança do mês

- Rota: `/erp/financeiro/previa-da-cobranca` (Panel + `BillingPreviewScreens`, template `pages/finance/billing-preview`)
- API: `GET /api/v1/reports/monthly-billing-preview?condominium_id=&competence=AAAA-MM` (`MonthlyBillingPreview::build`)
- Situação: CONFIRMADA (pedido do Djalma em 06/12/2026; ADR 0786)
- Permissões: `erp.access` + `erp.entries.view`.

## Conteúdo

Filtro: competência (padrão: o mês de hoje). Exige um condomínio na barra superior.

- Cartões: total do mês, já emitido, falta emitir, unidades sem cobrança e unidades que mudaram mais de 20%.
- Tabela: uma linha por unidade, uma coluna por fatura (tipo), Água, Gás, Energia e demais receitas (pela conta do
  plano); Total, Falta emitir e o mês anterior com a variação quando passa de 20%. Rodapé com as somas.
- Detalhe (`?unidade=ID`): cada item da unidade com a origem, a descrição, a situação e o vencimento, e o total.

## Regras

- Fontes: contas a receber ativas e não excluídas da competência com unidade; itens de faturas em preparação;
  leituras com valor e sem conta a receber. Cada valor entra uma vez só.
- Unidade ativa sempre aparece (zero = "Sem cobrança"); inativa só com cobrança.
- Só condomínios do escopo (ADR-002); fora = 404 na API e aviso na tela. Somente leitura, nada é gravado.

## Testes

- `tests/legacy/Unit/MonthlyBillingPreviewTest.php`, `tests/legacy/Integration/MonthlyBillingPreviewIntegrationTest.php`,
  `tests/erp/render-smoke.php`.

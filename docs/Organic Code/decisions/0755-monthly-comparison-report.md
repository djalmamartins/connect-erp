# 0755 — Comparativo mês a mês (ERP 1.9.14)

- Status: Aceito
- Data: 04/12/2026
- Origem: Djalma mandou o PDF "relatório comparativo de contas de 01/2026 até 10/2026" do sistema que a Connect usa
  hoje. Na conferência do ADR 0751 o "Comparativo" ficou como parcial: o AP-050 compara duas faixas inteiras, mas não
  abre mês a mês. O PDF serviu só como lista de conteúdo; nada de marca, visual ou texto do outro sistema foi copiado.
- Relacionadas: ADR 0082 (relatórios gerenciais), ADR 0143 (tela única dos relatórios), ADR 0314 (download em PDF,
  Excel e CSV), ADR 0635 (Imprimir como folha A4), ADR 0751 (conferência dos relatórios).

## Decisão

Relatório novo **CN-023 Comparativo mês a mês** na tela única (`ReportScreens`), em Relatórios › Financeiros, com
`GET /api/v1/reports/monthly-comparison?from=AAAA-MM&to=AAAA-MM` (`ManagementReports::monthlyComparison`):

- Uma coluna por mês da faixa (no máximo 12; acima disso, 422 na API e aviso na tela), depois Total e Média.
- Quatro blocos de linhas: **(*) Saldo anterior** por conta bancária, **(+) Receitas** e **(−) Despesas** por conta do
  plano e **(=) Saldo atual** por conta bancária, cada um com a linha Total.
- **Pelo caixa**: receitas e despesas pela data de pagamento (lançamentos ativos e não excluídos). Os saldos usam a
  mesma regra do Saldo das contas (AP-073, `AccountingReports::accountBalances`), mês a mês.
- Total e média só nas receitas e despesas; a média divide pelo número de meses da faixa (mês sem movimento conta
  como zero). Saldos não têm total nem média.
- Exige `erp.entries.view`, `erp.chart.view` e `erp.bank_accounts.view`; só condomínios do escopo (ADR-002). Sem
  condomínio na barra, soma o escopo e o nome da conta bancária leva o condomínio.
- Download auditado (CSV, PDF no papel timbrado, Excel) com as mesmas colunas da tela.

## Consequências

- O AP-050 continua para comparar duas faixas inteiras (este ano × ano passado).
- Saldo anterior + receitas − despesas = saldo atual em cada mês, salvo transferências entre contas e ajustes de
  saldo, que mexem no saldo bancário sem ser receita nem despesa (o artigo da Central de Ajuda avisa).

## Testes

`tests/legacy/Unit/MonthlyComparisonTest.php`, `tests/legacy/Integration/MonthlyComparisonIntegrationTest.php` e
`tests/erp/render-smoke.php`.

# CN-023 — Comparativo mês a mês

- Rota: `/erp/relatorios/comparativo-mes-a-mes` (Panel + `ReportScreens`, template `pages/reports/report`)
- API: `GET /api/v1/reports/monthly-comparison?from=AAAA-MM&to=AAAA-MM` (`ManagementReports::monthlyComparison`), com `format=csv|pdf|xlsx` no papel timbrado
- Situação: CONFIRMADA (conferência dos relatórios do sistema anterior, 04/12/2026; ADR 0755)
- Permissões: `erp.access` + `erp.entries.view` + `erp.chart.view` + `erp.bank_accounts.view`.

## Conteúdo

Uma coluna por mês da faixa (até 12), depois Total e Média. Linhas em quatro blocos, pelo caixa (data de pagamento):

1. **(*) Saldo anterior**: cada conta bancária no início do mês e o total.
2. **(+) Receitas**: receitas pagas no mês por conta do plano e o total.
3. **(−) Despesas**: despesas pagas no mês por conta do plano e o total.
4. **(=) Saldo atual**: cada conta bancária no fim do mês e o total.

Total e média só nas receitas e despesas; a média divide pelo número de meses da faixa (mês sem movimento conta como zero). Saldos não têm total nem média.

## Regras

- Só condomínios do escopo (ADR-002); sem condomínio na barra, soma todos e o nome da conta bancária leva o condomínio.
- Saldos pela mesma regra do Saldo das contas (AP-073); lançamentos ativos, não excluídos, com data de pagamento na faixa.
- Mais de 12 meses: erro de validação na tela e na API (422).
- Imprimir pela base única (`?imprimir=1`); download auditado e limitado a 30 por hora.

## Testes

- `tests/legacy/Unit/MonthlyComparisonTest.php`, `tests/legacy/Integration/MonthlyComparisonIntegrationTest.php`, `tests/erp/render-smoke.php`.

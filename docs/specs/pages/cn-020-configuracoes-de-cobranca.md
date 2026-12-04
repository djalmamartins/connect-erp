# CN-020 — Configurações de cobrança

- Rota: `/erp/relatorios/configuracoes-de-cobranca` (Panel + `ReportScreens`, template `pages/reports/report`)
- API: `GET /api/v1/reports/billing-settings` (`RegistryReports`), com `format=csv|pdf|xlsx` no papel timbrado
- Situação: CONFIRMADA (conferência dos relatórios do sistema anterior, 04/12/2026; ADR 0751)
- Permissões: `erp.access` + `erp.condominiums.view` + `erp.settings.view`; todos os condomínios do escopo.

## Conteúdo

Condomínio, bairro, cidade, situação, dia de vencimento, multa, juros ao mês, correção, quebra do acordo (dias e parcelas), regra (própria ou padrão).

## Regras

- Só condomínios do escopo (ADR-002); até 5.000 linhas.
- Imprimir pela base única (`?imprimir=1`); download auditado e limitado a 30 por hora.

## Testes

- `tests/legacy/Unit/RegistryReportsMissingTest.php`, `tests/legacy/Integration/MissingReportsIntegrationTest.php`, `tests/erp/render-smoke.php`.

# CN-022 — Avisos de atraso enviados

- Rota: `/erp/relatorios/avisos-de-atraso-enviados` (Panel + `ReportScreens`, template `pages/reports/report`)
- API: `GET /api/v1/reports/overdue-notices?from=&to=` (`RegistryReports`), com `format=csv|pdf|xlsx` no papel timbrado
- Situação: CONFIRMADA (conferência dos relatórios do sistema anterior, 04/12/2026; ADR 0751)
- Permissões: `erp.access` + `erp.notifications.view` + `erp.entries.view`.

## Conteúdo

Data do aviso, condomínio, unidade, cobrança, descrição, vencimento, valor, dias de atraso (10/15/30/45/60), situação do envio, enviado em, e-mail mascarado. Sem lido/visualizado (sem rastreador, LGPD).

## Regras

- Só condomínios do escopo (ADR-002); até 5.000 linhas.
- Imprimir pela base única (`?imprimir=1`); download auditado e limitado a 30 por hora.

## Testes

- `tests/legacy/Unit/RegistryReportsMissingTest.php`, `tests/legacy/Integration/MissingReportsIntegrationTest.php`, `tests/erp/render-smoke.php`.

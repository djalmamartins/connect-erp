# CN-021 — Lista de protocolo

- Rota: `/erp/relatorios/lista-de-protocolo` (Panel + `ReportScreens`, template `pages/reports/report`)
- API: `GET /api/v1/reports/protocol?condominium_id=&relationship=` (`RegistryReports`), com `format=csv|pdf|xlsx` no papel timbrado
- Situação: CONFIRMADA (conferência dos relatórios do sistema anterior, 04/12/2026; ADR 0751)
- Permissões: `erp.access` + `erp.residents.view`; exige condomínio na barra.

## Conteúdo

Bloco, unidade, vínculo, nome, documento mascarado (2 últimos números), assinatura e data em branco. Filtros: quem assina (padrão proprietários e inquilinos) e assunto (vai no título).

## Regras

- Só condomínios do escopo (ADR-002); até 5.000 linhas.
- Imprimir pela base única (`?imprimir=1`); download auditado e limitado a 30 por hora.

## Testes

- `tests/legacy/Unit/RegistryReportsMissingTest.php`, `tests/legacy/Integration/MissingReportsIntegrationTest.php`, `tests/erp/render-smoke.php`.

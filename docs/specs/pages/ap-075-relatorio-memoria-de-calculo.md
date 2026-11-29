# AP-075 — Relatório Memória de Cálculo

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 12
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0089 e 0113, 0143, 0635 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: relatório somente leitura. Correção, multa e juros de cada conta vencida na data de referência, pela regra de cobrança do condomínio.

## Campos, controles, filtros, colunas e links
FEITO (tela única dos relatórios, `ReportScreens` e `pages/reports/report.php`, ADR 0143):
- Filtros (GET): data de referência; unidade.
- Tabela com os totais; "Exportar CSV" pela própria API (`format=csv`, célula que começa com `=`, `+`, `-` ou `@`
  ganha apóstrofo); "Imprimir" abre a folha A4 da base única de relatório (`?imprimir=1`, ADR 0635).
- Exige um condomínio escolhido na barra superior.

## Modelo de dados e dependências
FEITO: serviço `PaymentReports`, calculado na hora, sem tabela própria (ADR 0089 e 0113).
- API: `GET /api/v1/reports/calculation`.

## Permissões e segurança
FEITO: exige `erp.entries.view` e `erp.agreements.view`; escopo por condomínio (404 fora dele); consultas parametrizadas. A tela
some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Relatório implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações e testes revisados (`tests/legacy/Unit/PaymentReportsTest.php` e `ErpReportScreensTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.

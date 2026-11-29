# AP-065 — Rateio Analítico

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 11
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0082, 0143, 0635 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: relatório somente leitura com cada despesa da competência para uma unidade.

## Campos, controles, filtros, colunas e links
FEITO (tela única dos relatórios, `ReportScreens` e `pages/reports/report.php`, condomínio da barra superior ou todos
do escopo; ADR 0143):
- Filtros (GET): competência; unidade (obrigatória).
- Tabela com o rodapé das somas; "Exportar CSV" pela própria API (`format=csv`); "Imprimir" abre a folha A4 da base
  única de relatório (`?imprimir=1`, ADR 0635).

## Modelo de dados e dependências
FEITO: serviço `ManagementReports`, calculado dos lançamentos válidos (ativos e não excluídos), das leituras, dos
boletos e das transferências, sem tabela nem migration (ADR 0082).
- Unidade ativa sem fração ideal bloqueia o rateio: a tela lista as unidades sem fração e nada é calculado. Cada
  despesa é dividida por `Invoices::apportion` (centavo pelo maior resto) e a soma das partes é sempre a despesa. O
  rateio é só informativo, não gera fatura. Exige um condomínio escolhido.
- Limites: até 24 competências ou 366 dias e até 5.000 linhas; acima disso o relatório pede para reduzir a faixa.
- CSV igual ao dos relatórios de cobrança (ADR 0081): célula que começa com `=`, `+`, `-` ou `@` ganha apóstrofo;
  exportação auditada.
- API: `GET /api/v1/reports/apportionment?view=unit_entries` (com `format=csv` para exportar).

## Permissões e segurança
FEITO: exige `erp.entries.view` e `erp.units.view`; escopo por condomínio (404 fora dele); consultas parametrizadas. A tela some do menu de quem não
tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Relatório implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações e testes revisados (`tests/legacy/Unit/ManagementReportsTest.php` e
  `ErpReportScreensTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.

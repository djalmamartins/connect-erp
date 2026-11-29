# AP-056 — Extrato Conta

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 11
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0082, 0143, 0635 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: relatório somente leitura com extrato da conta bancária: saldo anterior, os lançamentos pagos e as transferências do período, com o saldo corrido e o saldo final.

## Campos, controles, filtros, colunas e links
FEITO (tela única dos relatórios, `ReportScreens` e `pages/reports/report.php`, condomínio da barra superior ou todos
do escopo; ADR 0143):
- Filtros (GET): conta bancária; período por data (até 366 dias).
- Tabela com o rodapé das somas; "Exportar CSV" pela própria API (`format=csv`); "Imprimir" abre a folha A4 da base
  única de relatório (`?imprimir=1`, ADR 0635).

## Modelo de dados e dependências
FEITO: serviço `ManagementReports`, calculado dos lançamentos válidos (ativos e não excluídos), das leituras, dos
boletos e das transferências, sem tabela nem migration (ADR 0082).
- Exige a conta bancária de um condomínio do escopo.
- Limites: até 24 competências ou 366 dias e até 5.000 linhas; acima disso o relatório pede para reduzir a faixa.
- CSV igual ao dos relatórios de cobrança (ADR 0081): célula que começa com `=`, `+`, `-` ou `@` ganha apóstrofo;
  exportação auditada.
- API: `GET /api/v1/reports/account-statement` (com `format=csv` para exportar).

## Permissões e segurança
FEITO: exige `erp.entries.view` e `erp.bank_accounts.view`; escopo por condomínio (404 fora dele); consultas parametrizadas. A tela some do menu de quem não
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

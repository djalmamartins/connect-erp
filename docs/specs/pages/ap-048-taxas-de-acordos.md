# AP-048 — Taxas de Acordos

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0077, 0081, 0635 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: relatório somente leitura com por condomínio, a dívida original, os encargos, os descontos, os encargos líquidos (encargos − desconto) e o total dos acordos do período; cancelados só entram na contagem.

## Campos, controles, filtros, colunas e links
FEITO (tela única dos relatórios de cobrança, `pages/reports/collection-report`, condomínio da barra superior ou
todos do escopo; ADR 0077):
- Filtros (GET): `de` e `ate` (padrão: 1º de janeiro até hoje, até 366 dias). Período ou data inválidos mostram o erro do serviço, sem a tabela.
- Tabela escapada, com o rodapé somando as colunas de valor.
- "Exportar CSV" (só com linhas) aponta para a API com a mesma consulta e `format=csv`; "Imprimir" abre a folha A4 da
  base única de relatório (`?imprimir=1`, ADR 0635).

## Modelo de dados e dependências
FEITO: serviço `CollectionReports`, calculado na hora, sem tabela nem migration (ADR 0081).
- CSV com BOM UTF-8, separador `;`, valores em reais e datas DD/MM/AAAA; toda célula que começa com `=`, `+`, `-`, `@`,
  tab ou CR ganha um apóstrofo (`CollectionReports::csvCell`). A exportação fica na auditoria.
- API: `GET /api/v1/reports/agreement-fees` (com `format=csv` para exportar).

## Permissões e segurança
FEITO: exige `erp.agreements.view`; escopo por condomínio (404 fora dele); consultas parametrizadas. A tela some do menu de quem não
tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Relatório implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações e testes revisados (`tests/legacy/Unit/CollectionReportsTest.php` e
  `ErpCollectionReportScreensTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.

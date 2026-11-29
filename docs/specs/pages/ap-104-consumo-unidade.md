# AP-104 — Consumo (Unidade)

- **Domínio:** dashboards
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/graficos/grafico-con`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0078, 0083, 0635 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: gráfico mensal, somente leitura, com o consumo de uma unidade por tipo (água, gás e energia, um painel para cada).

## Campos, controles, filtros, colunas e links
FEITO (tela única dos gráficos, `ChartScreens` e `pages/reports/chart.php`, condomínio da barra superior ou todos do
escopo; ADR 0078):
- Filtros (GET): `de` e `ate` em AAAA-MM (padrão: últimos 12 meses, até 24); `unidade` (obrigatória; sem ela a tela pede a unidade antes de consultar). Faixa inválida mostra o erro do
  serviço, sem o gráfico.
- Um eixo por painel, nunca dois; linha do zero quando há valor negativo. Abaixo do gráfico, a tabela com os mesmos
  números. Desenhado sem biblioteca de gráficos.
- "Imprimir" abre a folha A4 da base única de relatório (`?imprimir=1`, ADR 0635).

## Modelo de dados e dependências
FEITO: serviço `ChartReports` (ADR 0083), no formato `{labels, unit, series}`, um valor por mês e zero no mês sem dado.
Sem CSV: os mesmos números saem em CSV pelos relatórios (ADR 0081 e 0082).
- API: `GET /api/v1/charts/consumption?unit_id=`.

## Permissões e segurança
FEITO: exige `erp.meter_readings.view`; escopo por condomínio (404 fora dele); consultas parametrizadas. A tela some do menu de quem não
tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Gráfico implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações e testes revisados (`tests/legacy/Unit/ChartReportsTest.php` e `ErpChartScreensTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.

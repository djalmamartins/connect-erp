# AP-163 — Previsão Orçamentária

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/financ`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0031, 0085, 0144, 0180, 0187, 0189 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: montar a previsão orçamentária do ano do condomínio, conta por conta e mês a mês, e comparar com o realizado.

## Campos, controles, filtros, colunas e links
FEITO (tela `pages/settings/budget`, ADR 0144): pede um condomínio na barra superior; edita os 12 meses de uma conta
analítica no ano, com "Editar" na linha.

## Modelo de dados e dependências
FEITO: tabela `erp_budget_lines` (migration `20261108_0540_settings.sql`, ADR 0085). Competência fechada não muda
(ADR 0031). API: `GET /api/v1/budgets` (previsto contra lançado por competência, com a diferença) e
`POST /api/v1/budgets`.
- Proposta a partir do realizado (ADR 0187): `GET/POST /api/v1/budgets/proposal`, com os últimos 12 meses e um reajuste
  de −50% a +100%; só contas analíticas ativas.
- Simulação da taxa condominial (ADR 0189): `GET /api/v1/budgets/fee-simulation`, com reserva, inadimplência e rateio
  pela fração ideal (bloqueado se alguma unidade não tem fração); não traz dado de morador.
- A prestação de contas mensal mostra o previsto contra o realizado (ADR 0180), e o relatório AP-084 usa a mesma API.

## Permissões e segurança
FEITO: `erp.settings.view` para ver e `erp.settings.manage` para gravar; a proposta e a simulação exigem também
`erp.entries.view`; escopo por condomínio; gravações auditadas, com CSRF no cabeçalho. A tela some do menu de quem não
tem a permissão (ADR 0685).

## UI e estados
FEITO: sem condomínio na barra, a tela pede para escolher um; sem permissão ou sem banco mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpSettingsScreensTest.php`, `BudgetProposalTest.php`, `FeeSimulationTest.php` e
  `tests/legacy/Integration/SettingsScreensIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A proposta a partir do realizado e a simulação da taxa existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.

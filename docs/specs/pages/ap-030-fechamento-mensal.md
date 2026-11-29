# AP-030 — Fechamento Mensal

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/fechament`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0031, 0032, 0100,
  0181, 0205, 0313, 0642 e 0685. O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: fechar a competência (mês) de um condomínio, guardando a foto dos totais e travando os lançamentos daquele mês,
e reabrir com motivo quando for preciso corrigir (ADR 0031).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/modules/closing.php`, condomínio da barra superior ou todos do escopo;
ADR 0032):
- Escolha da competência (`?competencia=AAAA-MM`).
- Tabela: Condomínio, Lançamentos, Receitas, Despesas, Resultado, Em aberto e Situação (aberta, fechada, reaberta).
- "Fechar competência" e "Reabrir" (motivo de 5 a 255 caracteres), só com um condomínio escolhido.
- Mês anterior em aberto: alerta vermelho com o link de cada mês pendente e o botão Fechar travado; em "Todos", alerta
  com os condomínios que têm mês anterior aberto (ADR 0313).

## Modelo de dados e dependências
FEITO: `erp_month_closings`, uma linha por condomínio e competência, com a foto dos totais (receitas, despesas, em
aberto, resumo por conta e por conta bancária), quem fechou e quando, quem reabriu, quando e por quê.
- Trava no motor (`closing_lock`): não se cria, altera, exclui nem move lançamento para dentro ou para fora de
  competência fechada (409 `closed_competence` na API). Leitura travada na transação para evitar corrida (ADR 0100).
- Os meses são fechados em ordem: com mês anterior em aberto (com lançamento ou reaberto), fechar é recusado (ADR 0313).
- Acordo nunca reabre mês fechado (ADR 0642).
- API: `GET /api/v1/closings`, `POST /api/v1/closings`, `POST /api/v1/closings/reopen`, a conferência
  `GET /api/v1/closings/readiness` (erros, avisos e informação, só leitura, ADR 0181), o fechamento em lote
  `POST /api/v1/closings/batch` (tudo ou nada, com prévia, até 100 condomínios, ADR 0205) e o relatório
  `GET /api/v1/reports/closings` (AP-094).

## Permissões e segurança
FEITO: `erp.closing.view` para ver e `erp.closing.manage` para fechar e reabrir; escopo por condomínio (404 fora
dele); fechar e reabrir são auditados; CSRF nos formulários. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração (checklist de
exemplo, sem fechar nada).

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos (condomínios de teste do rateio, ADR 0640/0642)
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/MonthClosingTest.php`,
  `ErpMonthClosingScreenTest.php`, `MonthClosingBatchTest.php`, `ClosingReadinessTest.php` e os testes de integração
  `MonthClosingIntegrationTest.php` e `MonthClosingBatchTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE: a conferência antes de fechar (ADR 0181) e o fechamento em lote (ADR 0205) existem só na API; a tela ainda
  não os mostra.

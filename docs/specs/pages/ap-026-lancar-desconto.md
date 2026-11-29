# AP-026 — Lançar Desconto

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/lancament`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0057, 0073 e 0290.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: dar desconto numa conta a receber em aberto, com motivo e trilha do antes e depois (ADR 0057).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/discount.php`):
- Lista das contas a receber em aberto do condomínio da barra superior, com busca.
- Botão "Desconto": diálogo com o valor e o motivo (obrigatório), mostrando como a conta fica.

## Modelo de dados e dependências
FEITO: o valor da conta muda e `erp_entry_adjustments` guarda o antes, o depois e o motivo, além da auditoria.
- O desconto é menor que o valor e nunca zera a conta (para perdoar, cancela-se o lançamento).
- Recusa parcela ou original de acordo, conta com boleto ativo e competência fechada.
- API: `POST /api/v1/entries/{id}/discount`, `GET /api/v1/entries/{id}/adjustments` e o resumo
  `GET /api/v1/reports/discounts` (ADR 0290).

## Permissões e segurança
FEITO: `erp.entries.view` para ver e `erp.entries.manage` para dar o desconto; escopo por condomínio (404 fora dele); a API confere de novo permissão, escopo e regras; gravações
auditadas, com CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; gravar exige um condomínio na barra superior (em "Todos" a lista mostra o
escopo e o formulário pede a escolha); erro do servidor no próprio formulário com `role="alert"`; sem permissão ou sem
banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador (ADR 0073).

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/EntryShortcutsTest.php`, `ErpEntryShortcutScreensTest.php`, `DiscountOverviewTest.php` e os testes de integração `EntryShortcutsIntegrationTest.php` e `DiscountOverviewTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE (ADR 0073): o histórico de descontos não aparece na tela; está na API `adjustments`.
- PENDENTE (ADR 0057): não há estorno de desconto; corrige-se com novo lançamento ou cancelando a conta.

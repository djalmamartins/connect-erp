# AP-028 — Cobranças Extras

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/cobranca-`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0057, 0073, 0288 e 0289.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: lançar uma cobrança extra para uma ou mais unidades, gerando uma conta a receber por unidade travada pela origem (ADR 0057).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/extra-charges.php`, modelo único com AP-027):
- Formulário: unidades ("Todas" já vem marcado), conta analítica de receita, competência, vencimento (nunca no passado), descrição e
  o cálculo: valor fixo por unidade, total dividido igual (o centavo que sobra vai para as primeiras) ou rateio pela
  fração ideal (`Invoices::apportion`).
- Lista com filtro por situação; `?cobranca=ID` mostra as contas geradas por unidade.
- Cancelamento com motivo, um a um ou em lote com prévia (ADR 0289).

## Modelo de dados e dependências
FEITO: `erp_extra_charges` com `kind = 'extra'`; cada conta gerada leva `extra_charge_id`, que entra no `origin_lock`
(só a baixa continua livre). Competência fechada recusa.
- Cancelar só se nenhuma conta estiver paga, em acordo ou com boleto ativo, e com a competência aberta.
- API: `GET/POST /api/v1/extra-charges`, `GET /api/v1/extra-charges/{id}`, `POST /api/v1/extra-charges/{id}/cancel`,
  `POST /api/v1/extra-charges/cancel-batch` e o resumo `GET /api/v1/reports/extra-charges` (ADR 0288).

## Permissões e segurança
FEITO: `erp.invoices.view` para ver e `erp.invoices.manage` para lançar e cancelar; escopo por condomínio (404 fora dele); a API confere de novo permissão, escopo e regras; gravações
auditadas, com CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; gravar exige um condomínio na barra superior (em "Todos" a lista mostra o
escopo e o formulário pede a escolha); erro do servidor no próprio formulário com `role="alert"`; sem permissão ou sem
banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador (ADR 0073).

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/EntryShortcutsTest.php`, `ErpEntryShortcutScreensTest.php`, `ExtraChargeCancellationTest.php`, `ExtraChargeOverviewTest.php` e os testes de integração de mesmo nome)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE (ADR 0057): não há aviso por e-mail da cobrança extra; ela chega ao morador pelo boleto da fatura.

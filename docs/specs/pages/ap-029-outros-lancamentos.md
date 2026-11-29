# AP-029 — Outros Lançamentos

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/lancament`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0057 e 0073.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: registrar transferência entre duas contas bancárias do mesmo condomínio. Não é receita nem despesa (ADR 0057).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/bank-transfers.php`):
- Formulário: conta de origem e de destino (contas bancárias ativas do condomínio ou do padrão da Connect), valor, data
  (até hoje) e descrição.
- Lista com filtro por situação e cancelamento com motivo.

## Modelo de dados e dependências
FEITO: `erp_bank_transfers`. Não aparece no balancete; entra no saldo das contas (`BankBalances`) e na
conciliação da prestação de contas como entrada numa conta e saída na outra, somando zero no condomínio. Competência
fechada recusa; o cancelamento tira a transferência dos saldos.
- API: `GET/POST /api/v1/bank-transfers`, `GET /api/v1/bank-transfers/{id}` e `POST /api/v1/bank-transfers/{id}/cancel`.

## Permissões e segurança
FEITO: `erp.entries.view` para ver e `erp.entries.manage` para registrar e cancelar; escopo por condomínio (404 fora dele); a API confere de novo permissão, escopo e regras; gravações
auditadas, com CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; gravar exige um condomínio na barra superior (em "Todos" a lista mostra o
escopo e o formulário pede a escolha); erro do servidor no próprio formulário com `role="alert"`; sem permissão ou sem
banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador (ADR 0073).

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/EntryShortcutsTest.php`, `ErpEntryShortcutScreensTest.php` e `tests/legacy/Integration/EntryShortcutsIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.

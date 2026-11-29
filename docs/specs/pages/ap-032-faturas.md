# AP-032 — Faturas

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/fatura/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0020, 0033, 0311,
  0331, 0400, 0401, 0600, 0640 e 0685. O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: cobrar um tipo de fatura (AP-168, ADR 0020) das unidades de um condomínio numa competência, gerando uma conta a
receber por unidade, sem duplicar, e emitir os boletos da fatura (ADR 0033).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/finance/invoices.php`, condomínio da barra superior ou todos do escopo):
- Filtros por competência (`competencia`) e situação (`situacao`: em preparação, emitida, cancelada).
- Tabela: Condomínio, Tipo, Competência, Valor, Situação e Ações.
- Preparar: tipo, competência, forma de rateio e participantes (ADR 0640):
  - formas: valor fixo por unidade, total dividido igual, fração ideal, percentual definido da unidade (soma 100), vagas
    e personalizado; centavos pelo maior resto, a soma sempre fecha com o total;
  - participantes: todas menos as isentas de rateio (ADR 0311), só alguns blocos ou só as unidades escolhidas.
- Em preparação: ver e ajustar o valor de cada unidade.
- Emitir, cancelar com motivo (5 a 255 caracteres) e, na fatura emitida, "Gerar boletos" de todas as unidades em
  aberto, em lotes.

## Modelo de dados e dependências
FEITO: `erp_invoices` (estados `draft`, `issued`, `cancelled`; forma, participantes, blocos e valor informado gravados)
e `erp_invoice_items`, um item por unidade.
- Uma fatura ativa por condomínio, tipo e competência (`active_key`); a segunda responde 409.
- Emitir é tudo ou nada: uma conta a receber por item pelo `RegistryService` (conta de receita do tipo, trava do
  fechamento), ligada por `erp_entries.invoice_item_id` (chave única).
- A conta gerada fica travada pela origem (`origin_lock`); só a baixa, o número do documento e as notas ficam livres.
- Cancelar a emitida recusa se alguma conta foi paga ou a competência está fechada; senão as contas ficam inativas.
- Boleto único: o rateio da Nova Receita com o tipo da fatura entra no boleto da fatura da unidade (ADR 0331) e, com a
  chave `merge_owner_units` da regra de cobrança, as unidades do mesmo responsável podem ter um boleto só (ADR 0600).
- API: `GET/POST /api/v1/invoices`, `GET /api/v1/invoices/{id}`, ajuste do item `/api/v1/invoices/{id}/items/{item}`,
  `POST /api/v1/invoices/{id}/issue`, `POST /api/v1/invoices/{id}/cancel`, `POST /api/v1/invoices/{id}/bank-charges`, a
  conferência `GET /api/v1/reports/invoice-reconciliation` (ADR 0400) e a limpeza em lote
  `POST /api/v1/invoices/deactivate-cancelled-entries` (ADR 0401).

## Permissões e segurança
FEITO: `erp.invoices.view` para ver e `erp.invoices.manage` para preparar, ajustar, emitir e cancelar; "Gerar boletos"
exige `erp.bank_charges.manage`. Escopo por condomínio (404 fora dele); preparar, ajustar, emitir e cancelar são
auditados; a API confere de novo permissão, escopo e CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos (9 condomínios de teste do rateio, ADR 0640)
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/InvoicesTest.php`,
  `ErpInvoicesScreenTest.php`, `InvoiceReconciliationTest.php`, `InvoiceEntryCleanupTest.php` e os testes de
  integração das faturas)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- PENDENTE: emissão real de boletos depende da homologação do Banco Inter em produção (hoje só sandbox).

# AP-168 — Tipos de Faturas

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/divers`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0020, 0163, 0296, 0297 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: cadastrar os tipos de fatura (taxa condominial, fundo, etc.) com a conta de receita, a recorrência e o valor padrão, usados nas faturas (AP-032).

## Campos, controles, filtros, colunas e links
FEITO (lista e formulário do motor de cadastros, rota `/configuracoes/tipos-de-faturas`):
- Campos: condomínio (vazio = padrão da Connect), nome (único por plano), conta de receita (conta analítica de receita do
  plano), recorrência (mensal ou avulsa), valor padrão (opcional) e observações.
- Inativar em lote os tipos próprios sem uso (sem fatura no período, sem rascunho e sem encobrir padrão), com prévia e
  motivo (ADR 0297).

## Modelo de dados e dependências
FEITO: `erp_invoice_types`, escopo opcional; a API devolve o padrão da Connect junto do condomínio (ADR 0163).
Tipo apontado por registro ativo não pode ser excluído (409).
- Situação dos tipos, só leitura: à mão por recorrência, padrões encobertos, sem fatura no período e conta que não vale
  (ADR 0296).
- API: `GET/POST /api/v1/invoice-types`, `GET/PUT/DELETE /api/v1/invoice-types/{id}` (motor de cadastros),
  `POST /api/v1/invoice-types/deactivate-unused` e `GET /api/v1/reports/invoice-types`.

## Permissões e segurança
FEITO: `erp.invoice_types.view` para ver e `erp.invoice_types.manage` para cadastrar; só quem acessa todos os condomínios cria ou altera os tipos padrão; escopo por condomínio (404 fora dele); tudo auditado; CSRF nas gravações. A tela some do menu
de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; quem só vê tem os campos desabilitados e sem botões; sem permissão ou
sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/InvoiceTypesDefinitionTest.php`, `InvoiceTypesStandardListTest.php`, `InvoiceTypeOverviewTest.php`, `InvoiceTypeDeactivationTest.php` e os testes de integração dos tipos)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.

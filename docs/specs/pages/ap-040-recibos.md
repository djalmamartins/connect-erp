# AP-040 — Recibos

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/recibo/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 10
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0044, 0057, 0062,
  0073, 0098, 0115 e 0292. O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: emitir recibo das contas a receber já pagas de uma unidade, com código de verificação, como um tipo dos
documentos da unidade (`receipt`, ADR 0057).

## Campos, controles, filtros, colunas e links
FEITO (mesma tela dos documentos da unidade, ADR 0044 e 0073):
- `?unidade=` escolhe a unidade; a lista traz as contas pagas sem recibo válido, até 120, das mais recentes
  (`ReceiptCandidates`).
- O usuário marca as contas (até 60 por recibo) e vê o total.
- O recibo impresso lista as contas e o código de verificação (16 caracteres, em grupos `ABCD-EFGH-JKMN-PQRS`).
- Lista dos documentos emitidos e cancelamento com motivo, que libera as contas para outro recibo.

## Modelo de dados e dependências
FEITO: documentos da unidade com o tipo `receipt` (em `UnitDocuments::ALL_KINDS`) e `erp_unit_document_entries`, que
garante um só recibo válido por conta. A conta com recibo válido não tem a baixa estornada nem alterada e não é
excluída (`Definitions::RECEIPT_LOCK`: "Cancele o recibo antes de estornar ou alterar a baixa").
- O recibo só busca contas do condomínio da unidade; um id de outro condomínio responde como inexistente (ADR 0062).
- O morador vê o recibo da conta paga no app, com leitura auditada.
- API: `GET/POST /api/v1/unit-documents`, `GET /api/v1/unit-documents/{id}`, `POST /api/v1/unit-documents/{id}/cancel`,
  `GET /api/v1/unit-documents/verify/{code}` e o resumo `GET /api/v1/reports/unit-documents` (ADR 0292).

## Permissões e segurança
FEITO: `erp.unit_documents.view` para ver e `erp.unit_documents.manage` para emitir e cancelar; escopo por
condomínio (404 fora dele); a verificação do código pela API exige sessão e respeita o escopo; gravações auditadas, com CSRF.
A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem
permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/UnitDocumentsTest.php`,
  `ErpUnitDocumentsScreensTest.php`, `UnitDocumentOverviewTest.php` e os testes de integração
  `UnitDocumentsIntegrationTest.php` e `UnitDocumentOverviewTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual. A verificação pública do código, sem login, já existe em
  `/verificar-certidao-debitos` e vale para o recibo (só autêntico, tipo, data e condomínio; ADR 0098 e 0115).

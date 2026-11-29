# AP-128 — Empenhos

- **Domínio:** documentos
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/documento/empenho/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0047, 0050, 0052, 0238, 0239, 0253 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: reservar a despesa antes do pagamento (empenho) e liquidá-la depois com a data e, se houver, o lançamento que a pagou.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Fornecedor (ativo, opcional), Descrição (obrigatória, até 160), Valor (positivo), Empenhado
  em (obrigatório), Liquidado em (não antes do empenho), Lançamento (opcional), Documento (nota, contrato) pelo Disco
  Virtual e Observações.
- Situação: Empenhado, Liquidado ou Cancelado. Lista: Fornecedor, Descrição, Valor e Empenhado em; a busca procura a
  descrição.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0529_document_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/commitments` e `GET/PUT/PATCH/DELETE /api/v1/commitments/{id}`.
- Posição (ADR 0238): `GET /api/v1/reports/commitments` com o empenhado por situação no período, o tempo de liquidação
  e os em aberto por idade (até 30, 31 a 60, 61 a 90, mais de 90 dias), sem descrição nem fornecedor.
- Cancelamento em lote (ADR 0239): `POST /api/v1/commitments/cancel-stale` cancela os em aberto há mais de N dias (padrão
  90), com motivo, tudo ou nada e prévia; os que têm lançamento ficam de fora.
- Liquidação em lote (ADR 0253): `POST /api/v1/commitments/settle-paid` liquida os que têm o lançamento já pago, com a
  data do pagamento.
- Um lançamento ligado a um empenho não pode ser excluído; fornecedor com empenho em aberto não é inativado.

## Permissões e segurança
FEITO: `erp.commitments.view` para ver e `erp.commitments.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. O anexo é conferido no servidor: o arquivo do Disco Virtual precisa existir e ser do
mesmo condomínio, e só é baixado pela API do Disco Virtual, com permissão (ADR 0047 e 0052). A tela some do menu de
quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. O anexo usa o seletor do Disco Virtual: escolher um arquivo do condomínio
ou enviar um novo no mesmo modal (ADR 0052). Sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/DocumentRegistriesTest.php`,
  `ErpRegistryAttachmentFieldTest.php`, `CommitmentsPositionTest.php`, `CommitmentCancellationTest.php` e `CommitmentSettlementTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A posição e as ações em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.

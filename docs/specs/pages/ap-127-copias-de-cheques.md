# AP-127 — Cópias de Cheques

- **Domínio:** documentos
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/documento/copia-cheq`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0047, 0050, 0052, 0214, 0249 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar a cópia de cada cheque emitido pelo condomínio, com a imagem no Disco Virtual e, quando houver, o lançamento pago com ele.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Conta bancária (ativa, do condomínio, obrigatória), Número do cheque (obrigatório), Data
  (obrigatória), Favorecido (obrigatório, até 160), Valor (positivo), Imagem do cheque (obrigatória, pelo Disco Virtual),
  Lançamento (opcional, do mesmo condomínio) e Observações.
- O mesmo número na mesma conta não repete. Situação: Emitido ou Cancelado. Lista: Conta, Número, Data, Favorecido e
  Valor; a busca procura número e favorecido.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0529_document_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/check-copies` e `GET/PUT/PATCH/DELETE /api/v1/check-copies/{id}`.
- Conferência (ADR 0214): `GET /api/v1/reports/check-copy-review` aponta os números que faltam no talão e os cheques
  que não batem com o lançamento (sem lançamento, valor diferente, outra conta, em aberto, cancelado mas pago), sem o
  favorecido no JSON.
- Vínculo em lote (ADR 0249): `POST /api/v1/check-copies/link-entries` liga cada cheque ao único lançamento pago que
  confere (mesma conta, mesmo valor, até 30 dias depois), tudo ou nada, com prévia; os duvidosos ficam para o formulário.
- Um lançamento ligado a um cheque não pode ser excluído (ADR 0020).

## Permissões e segurança
FEITO: `erp.check_copies.view` para ver e `erp.check_copies.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. O anexo é conferido no servidor: o arquivo do Disco Virtual precisa existir e ser do
mesmo condomínio, e só é baixado pela API do Disco Virtual, com permissão (ADR 0047 e 0052). A tela some do menu de
quem não tem a permissão (ADR 0685). O favorecido pode ser pessoa física: fica só no cadastro e não sai na conferência.

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. O anexo usa o seletor do Disco Virtual: escolher um arquivo do condomínio
ou enviar um novo no mesmo modal (ADR 0052). Sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/DocumentRegistriesTest.php`,
  `ErpRegistryAttachmentFieldTest.php`, `CheckCopyMatchingTest.php` e `CheckCopyReviewTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A conferência do talão e o vínculo em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.

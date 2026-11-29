# AP-134 — Achados e Perdidos

- **Domínio:** portaria
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/portaria/achado-perd`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0042, 0232, 0233, 0696 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar os itens encontrados no condomínio e registrar a quem foram devolvidos ou o destino dado.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Item (obrigatório, até 160), Local (até 120), Encontrado em (obrigatório), Encontrado por,
  Devolvido em (não antes do achado; exige "Devolvido a"), Devolvido a e Observações.
- Situação: Guardado, Devolvido ou Descartado. Lista: Item, Local e Encontrado em; a busca procura item e a quem foi
  devolvido.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0525_gatehouse.sql` (ADR 0042), com API REST gerada pelo motor: `GET/POST /api/v1/lost-found` e
`GET/PUT/PATCH/DELETE /api/v1/lost-found/{id}`.
- Resumo (ADR 0232): `GET /api/v1/reports/lost-found` por situação e período.
- Destino em lote dos fora do prazo (ADR 0233): `POST /api/v1/lost-found/dispose`, guardados há mais de N dias (padrão
  90), com motivo, tudo ou nada e prévia.
- App Portaria (ADR 0696): o tablet da portaria, ativado na tela App da portaria e usado pelo porteiro com PIN, grava os achados nesta mesma tabela, com a origem "App Portaria" e o porteiro na auditoria.

## Permissões e segurança
FEITO: `erp.lost_found.view` para ver e `erp.lost_found.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. O destino em lote não devolve item, local, quem achou nem observação. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`, `LostFoundSummaryTest.php`, `LostFoundDisposalTest.php` e
  `GatehouseAppTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- O resumo e o destino em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.

# AP-132 — Previsão de Visita

- **Domínio:** portaria
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/portaria/visita/list`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0042, 0230, 0231, 0696 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: registrar as visitas avisadas pela unidade, para a portaria liberar na data.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Unidade (obrigatória), Visitante (obrigatório, até 160), Documento (CPF ou RG, opcional), Data
  (obrigatória), Até (não antes da data; vazio = só no dia), Autorizado por e Observações.
- Situação: Prevista, Realizada ou Cancelada. Lista: Unidade, Visitante, Data e Autorizado por; a busca procura
  visitante e documento.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0525_gatehouse.sql` (ADR 0042), com API REST gerada pelo motor: `GET/POST /api/v1/visit-forecasts` e
`GET/PUT/PATCH/DELETE /api/v1/visit-forecasts/{id}`.
- O registro de acessos (AP-133) pode apontar a visita prevista; uma visita apontada por acesso ativo não sai.
- Baixa em lote das vencidas (ADR 0231): `POST /api/v1/visit-forecasts/expire`; as que têm acesso registrado ficam de
  fora.
- Movimento da portaria (ADR 0230): `GET /api/v1/reports/gatehouse-traffic`.
- App Portaria (ADR 0696): o tablet da portaria, ativado na tela App da portaria e usado pelo porteiro com PIN, grava a entrada da visita, que passa a Realizada, nesta mesma tabela, com a origem "App Portaria" e o porteiro na auditoria.

## Permissões e segurança
FEITO: `erp.visit_forecasts.view` para ver e `erp.visit_forecasts.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. A baixa em lote não devolve visitante, documento, unidade nem autorizador. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`, `VisitForecastExpiryTest.php`, `GatehouseTrafficTest.php` e
  `GatehouseAppTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- O morador pedir ou liberar a visita pelo app, com aviso no celular, fica para depois (ADR 0696, fora desta etapa).
- A baixa em lote existe só na API; ainda não há botão na tela.
- Verificação manual no Mac.

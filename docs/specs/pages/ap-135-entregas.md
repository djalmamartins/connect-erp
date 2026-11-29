# AP-135 — Entregas

- **Domínio:** portaria
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/portaria/corresponde`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0042, 0166, 0696 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: registrar as encomendas recebidas pela portaria e dar baixa na retirada.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Unidade (obrigatória), Destinatário (obrigatório, até 160), Transportadora (Correios, Mercado
  Livre, Amazon ou Outra), Código de rastreio, Recebida em (obrigatória) e Hora, Retirada em (não antes do recebimento;
  exige "Retirada por"), Retirada por, Portaria e Observações.
- Situação: Aguardando retirada, Retirada ou Cancelada. Lista: Unidade, Destinatário, Transportadora (com filtro),
  Recebida em e Retirada em; a busca procura destinatário e rastreio.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0525_gatehouse.sql` (ADR 0042), com API REST gerada pelo motor: `GET/POST /api/v1/deliveries` e
`GET/PUT/PATCH/DELETE /api/v1/deliveries/{id}`.
- As retiradas e a baixa rápida ficam em Registros de Entregas (AP-136, ADR 0166).
- A encomenda aparece no app do morador (`GET /api/v1/resident/deliveries`).
- App Portaria (ADR 0696): o tablet da portaria, ativado na tela App da portaria e usado pelo porteiro com PIN, grava a encomenda e a retirada nesta mesma tabela, com a origem "App Portaria" e o porteiro na auditoria.

## Permissões e segurança
FEITO: `erp.deliveries.view` para ver e `erp.deliveries.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`, `AccountabilityDeliveriesOpeningsTest.php` e `GatehouseAppTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Aviso por push no celular do morador quando chega encomenda e código de retirada pelo app ficam para depois
  (ADR 0696, fora desta etapa).
- Verificação manual no Mac.

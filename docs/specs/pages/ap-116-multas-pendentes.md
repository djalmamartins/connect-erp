# AP-116 — Multas Pendentes

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/multas-area-c`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0057, 0066, 0076, 0080 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: ver as multas avulsas ainda não pagas, com a situação e a origem (ocorrência ou reserva que a motivou).

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/collections/pending-fines.php`, condomínio da barra superior):
- Totais: multas, em aberto e vencidas; filtro "com as pagas".
- Tabela: Multa, Unidade, Origem (link para a ocorrência ou a reserva, ou "Não registrada"), Vencimento, Valor e
  Situação (em aberto, vencida, paga).
- A multa nova é lançada em AP-027.

## Modelo de dados e dependências
FEITO: lê as multas avulsas (`erp_extra_charges` com `kind = 'fine'`, ADR 0057) com `occurrence_id` e
`reservation_id` (migration 20261108_0538), conferidos ao lançar.
- API: `GET /api/v1/pending-fines` (com `include_paid` para trazer as pagas).

## Permissões e segurança
FEITO: `erp.collections.view` para ver; escopo por condomínio (404 fora dele); gravações auditadas, com
CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpCollectionScreensTest.php` e
  `CollectionsTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.

# AP-113 — Reservas Áreas Comuns

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/agendamento-a`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0051, 0053, 0056, 0070, 0212, 0221, 0228, 0229, 0263 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: reservar as áreas comuns do condomínio pelas regras de cada área (modo, antecedência, horário e taxa), com
aprovação, aviso ao morador e cobrança da taxa.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Área comum (ativa, obrigatória), Unidade (obrigatória), Morador (obrigatório, até 160), Data
  (obrigatória), Das e Até (o fim não antes do início), Taxa (vazio = taxa da área) e Observações.
- Situação: Aguardando aprovação, Confirmada ou Cancelada. Lista: Área, Unidade, Morador, Data e Taxa; a busca procura o
  morador. As que aguardam aprovação também aparecem em Agendamentos Pendentes (AP-114).

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0530_operational_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/reservations` e `GET/PUT/PATCH/DELETE /api/v1/reservations/{id}`.
- Regras da área (`RegistryService::reservationRules`): área bloqueada ou que não aceita reserva recusa (ADR 0229); data a
  partir de hoje, dentro da antecedência mínima e máxima e do horário da área; sem sobreposição de horário na mesma área
  e dia (a cancelada não conta); sem taxa no formulário, vale a da área.
- Em área livre a administradora confirma na hora; o pedido do morador pelo app sempre espera aprovação (pedido do
  Djalma, 14/11). App: `GET/POST /api/v1/resident/reservations` e `POST /api/v1/resident/reservations/{id}/cancel`.
- A aprovação (aguardando → confirmada) avisa a unidade pela outbox (`reservation.approved`, ADR 0056); cancelar não
  envia aviso.
- Reserva cancelada: **Chamar lista de espera** (`POST /api/v1/reservations/{id}/call-waitlist`, ADR 0053) chama o
  primeiro da fila (AP-115), sem reservar sozinho.
- Em lote, tudo ou nada e com prévia: cobrança das taxas como cobrança extra da unidade, sem cobrar duas vezes
  (`POST /api/v1/reservations/bill-fees`, ADR 0212); baixa das que passaram sem aprovação
  (`POST /api/v1/reservations/expire-pending`, ADR 0221); cancelamento por área interditada
  (`POST /api/v1/reservations/cancel-for-closure`, ADR 0263).
- Relatórios: `GET /api/v1/reports/reservations` e o uso das áreas `GET /api/v1/reports/common-area-usage` (ADR 0228).

## Permissões e segurança
FEITO: `erp.reservations.view` para ver e `erp.reservations.manage` para gravar; escopo por condomínio (404 fora dele);
exclusão lógica; gravações auditadas, com CSRF. O uso das áreas e as ações em lote não devolvem morador, unidade nem
observação. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário; na reserva cancelada, o card **Chamar lista de espera** mostra quem foi chamado (ADR 0070). Sem permissão ou
sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`, `CommonAreaBookingModeTest.php`,
  `ReservationFeeBillingTest.php`, `ReservationExpiryTest.php`, `ReservationClosureTest.php` e `CommonAreaUsageTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A cobrança das taxas, a baixa e o cancelamento em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.

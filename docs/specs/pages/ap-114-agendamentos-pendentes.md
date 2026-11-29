# AP-114 — Agendamentos Pendentes

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/agendamento-a`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0051, 0056, 0070, 0221 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: aprovar ou recusar, numa fila só, as reservas de áreas comuns que aguardam aprovação no condomínio.

## Campos, controles, filtros, colunas e links
FEITO (tela `container/erp/connect/v1/pages/operational/pending-reservations.php`, condomínio da barra superior):
- Cada linha mostra a data, o dia da semana, o horário ou "Dia inteiro", a área comum, a unidade, o morador e a taxa,
  com paginação.
- **Confirmar** e **Recusar** (`POST /operacional/agendamentos-pendentes/{id}/confirmar|recusar`, `PendingReservations`);
  recusar pede confirmação no modal do sistema.

## Modelo de dados e dependências
FEITO: sem tabela própria. Lê as reservas "Aguardando aprovação" do cadastro AP-113 (`OperationScreens::pendingReservationData`,
mesma listagem, escopo e paginação do motor). Confirmar ou recusar regrava a reserva pelo `RegistryService::save`, então
valem as regras da área, a sobreposição de horário e a auditoria; uma reserva já decidida não muda de novo.
- Confirmar avisa a unidade pela outbox (`reservation.approved`, ADR 0056).
- As que passaram sem decisão podem ser baixadas em lote pela API (`POST /api/v1/reservations/expire-pending`, ADR 0221).

## Permissões e segurança
FEITO: o item do menu exige `erp.reservations.view`; confirmar e recusar exigem `erp.reservations.manage`; escopo por
condomínio; CSRF e padrão PRG. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: componentes do design system do ERP; lista vazia com estado próprio; sem permissão ou sem banco a tela mostra a
demonstração; modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpOperationalScreensTest.php` e `ReservationExpiryTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.

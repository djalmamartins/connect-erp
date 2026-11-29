# AP-115 — Lista de espera

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/app/agenda/agendamen`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0051, 0053, 0070, 0237, 0260 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: inscrever quem quer uma área comum numa data já reservada e chamar o primeiro da fila quando a reserva é cancelada.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Área comum (ativa, obrigatória), Unidade (obrigatória), Morador (obrigatório, até 160), Data
  desejada (obrigatória) e Observações.
- A mesma unidade não se inscreve duas vezes na mesma área e data. A posição é a ordem de inscrição. Situação:
  Aguardando, Atendida ou Desistiu. Lista: Área, Unidade, Morador e Data desejada; a busca procura o morador.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0530_operational_registries.sql`, com quem foi chamado e quando
(`20261108_0531_operational_followups.sql`), e API REST gerada pelo motor: `GET/POST /api/v1/waitlist` e
`GET/PUT/PATCH/DELETE /api/v1/waitlist/{id}`.
- Chamada (ADR 0053): na reserva cancelada (AP-113), `POST /api/v1/reservations/{id}/call-waitlist` marca o primeiro da
  fila como chamado e mostra o nome; não cria reserva.
- App do morador: `POST /api/v1/resident/waitlist` inscreve a unidade.
- Baixa em lote (ADR 0237): `POST /api/v1/waitlist/expire` marca como "Desistiu" as inscrições com a data desejada já
  passada, com motivo, tudo ou nada e prévia; nenhum aviso vai ao morador.
- Procura pelas áreas (ADR 0260): `GET /api/v1/reports/waitlist-demand`.

## Permissões e segurança
FEITO: usa as permissões das reservas, `erp.reservations.view` e `erp.reservations.manage`; escopo por condomínio (404
fora dele); exclusão lógica; gravações auditadas, com CSRF. A baixa em lote e a procura não devolvem morador, unidade nem
observação. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. Sem permissão ou sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do
navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/OperationalRegistriesTest.php`, `WaitlistExpiryTest.php` e `WaitlistDemandTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- A baixa em lote e a procura pelas áreas existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.

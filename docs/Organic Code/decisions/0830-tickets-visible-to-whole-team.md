# 0830 — Chamados para toda a equipe que atende, com o filtro "Meus" (ERP 1.11.17)

Data: 11/12/2026 · Situação: Aceito

## Contexto
Na produção (ERP 1.11.12), o Djalma via em SAC › Chamados só os chamados que chegaram pelo Talk, e a Jordane (equipe,
nível 2) não via os chamados atribuídos a ela. Pedido do Djalma (11/12/2026): "todos os chamados deviam aparecer para
todo mundo, se está atribuído, se não está atribuído; se a pessoa quiser só o dela, ela marca o dela".

Causa (`TicketService::listFor`/`findFor`): a lista mostrava só os chamados dos condomínios da conta e os que a pessoa
abriu ou pediu. O chamado do Talk sem condomínio tem `created_by` = usuário da integração, então só ele via. O
responsável (`assigned_to`) não contava. Os números do alto (`TicketDesk::metrics`) seguiam a mesma régua.

Na revisão das outras listas apareceu o mesmo tipo de falha nos avisos: chamado novo e resposta em chamado sem
responsável iam só para `users.level >= 5`; o Atendente, o Operador e o Financeiro (nível 2 desde a ADR 0682) não
recebiam (sininho, push do app do SAC e e-mail).

## Decisão
1. `TicketService::attends($user)`: `support.manage` (toda a equipe desde a ADR 0691) e não é imobiliária (ADR 0343).
2. Lista e chamado: além do escopo de condomínios e do que a pessoa abriu ou pediu, aparecem o chamado em que ela é
   responsável (qualquer condomínio) e, para quem atende, todos os chamados sem condomínio (Talk, site).
3. Chamado de condomínio fora do escopo da conta continua oculto no ERP e na API (ADR-002; o teste de acesso cruzado
   segue valendo). Quem precisa ver tudo recebe todos os condomínios na ficha da equipe ou é Admin global. O Help Desk
   do Studio segue mostrando a fila inteira, como antes.
4. Filtro "Meus" (`?responsavel=mine`, `TicketService::MINE`): contador no alto e opção "Meus chamados" no filtro de
   responsável. `TicketDesk::metrics` ganhou `mine` e soma os chamados sem condomínio para quem atende; o resumo do
   app do SAC (`GET /api/v1/sac/summary`) usa a mesma conta.
5. Avisos de chamado: `supportTeamIds()` = equipe (`TeamMembers::sql()`) que atende, mais o nível 5+ de antes.

Sem migration de dados. Migration de versão `20261211_2215`.

## Consequências
- Testes: `TicketIntakeTest::testAttendantSeesTalkTicketsAndAssignedOnesAndMineFilters`.
- O Talk (`TalkConversation::ticketScope`) não mudou: o usuário da integração continua vendo só os chamados dele e os do
  escopo.

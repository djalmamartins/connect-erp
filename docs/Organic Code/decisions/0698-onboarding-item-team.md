# 0698 — Equipe no item do checklist de chegada e menu da situação por cima da tabela

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 28/11/2026 21:21 (Brasília), depois de aprovar o quadro (ADR 0694): "precisa conseguir colocar
  mais de uma pessoa trabalhando no mesmo projeto [...] CNPJ, quem está fazendo? [...] como se fosse uma equipe";
  e "esse menuzinho que abre [...] precisava ficar em z-index 9999 [...] está gerando barra de rolagem".

## Decisão

1. **Equipe do item**: além do responsável (`responsible_user_id`, quem responde pelo item), o item tem uma
   equipe em `condominium_onboarding_item_members` (item, pessoa, `calendar_event_id`; única por item e pessoa;
   até 10 pessoas). O responsável não entra de novo na equipe.
2. **Meu Dia de cada um**: `OnboardingSchedule::sync` aplica as mesmas regras da ADR 0694 a cada pessoa, cada uma
   com a própria tarefa (`studio_calendar_events`, 08:00) no mesmo dia de trabalho. Com só a equipe (sem
   responsável), o dia automático (3 dias antes do prazo) também vale. Quem sai da equipe tem a tarefa agendada
   cancelada; item Em dia/Não se aplica conclui a tarefa de todos.
3. **Tela**: rostos empilhados na coluna Responsável (o responsável com anel dourado, até 3 e "+n"); na ficha,
   "Equipe do item" com fichas para marcar (o marcador `team_present` permite tirar todos); o aviso do Meu Dia
   cita todos; o filtro "Comigo" inclui quem está na equipe.
4. **API**: `PATCH .../onboarding/items/{item}` aceita `team_user_ids` (lista vazia tira todos); o item traz `team`
   com `id`, `name` e `in_my_day`.
5. **Menu da situação**: a lista abre em `position: fixed` junto do botão (comportamento genérico
   `details[data-erp-float]` no `erp.js`), com `z-index: 9999`, fora do corte da tabela com rolagem; um aberto
   por vez, fecha com clique fora, Esc ou mudança de tamanho da janela. Sem JavaScript, continua abrindo no lugar.

Migration `20261129_0900_onboarding_item_team` (só cria a tabela; `.down.sql` a remove e as tarefas já criadas
ficam na agenda). Auditoria: a mudança do item registra a equipe antes e depois; cada tarefa criada, movida,
concluída ou cancelada é auditada.

## Testes

- Integração `OnboardingBoardTest`: tarefa de cada pessoa, mover o dia de todos, tirar da equipe cancela, concluir
  conclui todos, equipe sem responsável, validação (id inválido, pessoa inexistente, não lista, repetidos).
- Unitário `OnboardingChecklistViewTest` (rostos, aviso do Meu Dia, ficha, filtro Comigo) e
  `CondominiumChecklistControllerTest` (equipe na ficha e menu flutuante).
- Central de Ajuda: artigo `condominios/checklist-de-chegada` atualizado, prints refeitos.

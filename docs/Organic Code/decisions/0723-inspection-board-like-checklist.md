# 0723 — Vistoria em quadro, igual ao checklist de chegada, com problemas até Resolvido

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 15:45 (Brasília): "A parte de vistoria podia ser igual o checklist do condomínio, para
  trabalhar da mesma forma." Prévia aprovada na thread "Deixar a vistoria igual ao checklist de chegada"
  (`/mnt/project-files/vistoria-quadro/previa/`); escolha do Djalma no cartão: "Sim, seguem até Resolvido".

## Decisão

1. **Tela da vistoria em quadro** (`pages/inspections/show.php`), com o CSS do quadro do checklist (ADR 0694/0698):
   tabela por seção do modelo (cor por seção), colunas Item, Equipe, Situação, Resolver até / Meu Dia, Fotos e
   Observação; anel "% verificado", equipe no topo, filtros (`?ver=`: a verificar, problemas, conforme, falta foto,
   comigo), barrinha por grupo e "x de y com foto". Ficha do item ao lado (`?item=ID`): situação, observação,
   foto, responsável, equipe do item, Resolver até, Fazer em (Meu Dia), fotos e conversa da equipe.
2. **Seis situações** no menu flutuante (`details[data-erp-float]`): A verificar, Conforme, Com problema, Em
   andamento, Resolvido, Não se aplica. Por baixo, `inspection_answers.result` continua sendo o que foi visto na
   visita (o relatório e o PDF não mudam) e o andamento fica em `follow_up` (`in_progress`/`resolved`, só com
   `result = issue`). Em andamento e Resolvido pedem a descrição do problema, como Com problema.
3. **Quem mexe**: na vistoria em andamento, o vistoriador, quem configura vistorias e quem está na equipe do item
   (só naquele item, inclusive foto). Concluída, os itens com problema seguem no quadro: qualquer pessoa com
   `erp.inspections.perform` no condomínio troca entre Com problema, Em andamento e Resolvido e mexe em equipe,
   prazo e dia. Cancelada, tudo trava.
4. **Meu Dia de cada um** (`InspectionSchedule`, mesmas regras do `OnboardingSchedule`): responsável e equipe
   (`inspection_answer_members`, até 10) recebem tarefa 08:00 em `studio_calendar_events`; problema em aberto sem
   dia ganha o dia sozinho (3 dias antes do Resolver até, nunca antes de hoje); A verificar só com dia escolhido;
   Conforme, Não se aplica ou Resolvido concluem a tarefa; vistoria cancelada cancela; quem sai da equipe tem a
   tarefa cancelada; problema reaberto ganha tarefa nova.
5. **Chamado das pendências**: `InspectionTickets::completed` guarda o chamado em `inspections.issues_ticket_id`;
   quando o último problema fica Resolvido, o chamado é resolvido sozinho (falha não desfaz a alteração, só log).
6. **API** (OpenAPI): `PUT /inspections/{id}/items/{item}/board` e `GET|POST /inspections/{id}/items/{item}/comments`;
   `GET /inspections/{id}` traz por item `situation`, `responsible`, `team`, `due_date`, `work_date`, `in_my_day`,
   `editable`, `comments_count` e, no topo, `situations` e `issues_ticket_id`.
7. **App Meu Dia**: as mesmas situações e cores no cartão do item, quem cuida, Resolver até e dia no Meu Dia;
   concluída, filtro "Problemas em aberto" e troca para Em andamento/Resolvido. Servidor antigo sem `situation`
   continua pela rota de resposta de antes. A equipe é escolhida na ficha do ERP.

Migration `20261129_1900_inspection_board` (colunas novas em `inspection_answers` e `inspections`, tabelas
`inspection_answer_members` e `inspection_answer_comments`; idempotente; `.down.sql` desfaz, tarefas criadas ficam na
agenda). Auditoria em cada alteração do item, da conversa e das tarefas. VERSION_ERP 1.3.0.

## Testes

`InspectionBoardTest` (integração: equipe, Meu Dia, permissões, concluída até Resolvido, chamado fechado, escopo
por condomínio, cancelamento), `InspectionBoardRulesTest` (regras puras), `tests/erp/render-smoke.php` (quadro,
ficha, escape, CSRF) e `__tests__/inspection.test.ts` no app.

## Fica para depois

Escolher a equipe pelo app; lista geral "Problemas para resolver" de todas as vistorias na tela Vistorias
(`InspectionBoard::openIssues` já existe, sem tela).

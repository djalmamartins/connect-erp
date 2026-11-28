# ADR 0689 — Tarefas que se repetem e visitas da quinzena no Meu Dia

- **Status:** Aceito
- **Data:** 28/11/2026

## Contexto
O Djalma testou o app Meu Dia e pediu (28/11/2026):

1. **Tarefa recorrente ao agendar.** Ex.: o Financeiro marca "emissão dos boletos todo dia 28"; o síndico ou o
   zelador marca "leitura de água e gás todo dia 28". Todo mês a tarefa entra sozinha, no app e no ERP.
2. **Visitas aos prédios a cada 15 dias.** De 15 em 15 dias é preciso passar em todos os prédios: agendar todos e
   "dar fechamento", vendo o que foi feito e o que falta.

Já existiam: a agenda (`studio_calendar_events`) com Concluir, Adiar, push e o "ficou para trás" (ADR 0630, 0658,
0659, 0668); os planos de vistoria por condomínio com periodicidade (`inspection_plans`, `Schedule`) e a vistoria
pelo app (ADR 0663).

## Decisão

### Tarefas que se repetem
- Nova tabela `my_day_recurrences` (migration `20261128_1100_my_day_recurring_visits`) guarda a regra:
  `daily` (todo dia), `weekdays` (segunda a sexta), `weekly`, `biweekly` (a cada 2 semanas, contando do primeiro
  dia) e `monthly` (mesmo dia do mês; 29, 30 e 31 caem no último dia do mês mais curto), com data final opcional.
- **Cada ocorrência é um compromisso comum** em `studio_calendar_events`, com `recurrence_id` e `occurs_on`. Assim
  Concluir, Cancelar, Adiar, lembrete 15 minutos antes, Semana, sem internet e "ficou para trás" valem sem mudança.
  A chave única `(recurrence_id, occurs_on)` impede duplicar e impede recriar uma ocorrência adiada.
- As ocorrências ficam criadas **62 dias à frente** (`MyDayRecurrence::HORIZON_DAYS`): ao salvar, ao abrir o Meu Dia
  da pessoa e pela rotina diária `tools/my-day-recurrences.php` (cron `dia` da hospedagem e scheduler do lab). Com o
  primeiro dia no passado, as datas que já passaram não entram.
- **Não acumula vermelho:** uma ocorrência que passou sem ser feita fica em "ficou para trás" só até a próxima
  ocorrência da mesma regra chegar. A tarefa de todo dia não vira 30 itens vermelhos.
- **Parar de repetir** (responsável, quem criou ou `erp.myday.team`): encerra hoje e apaga só as ocorrências de
  amanhã em diante ainda em aberto. O que já foi feito ou já passou fica no histórico. Auditado.
- Horário de chamado (`ticket_id`) não se repete.
- Push "nova tarefa para você" (ADR 0659) só na primeira ocorrência.
- API: `repeat` e `repeat_until` em `POST /my-day/events` (resposta com `recurrence_id` e `created`),
  `GET /my-day/recurrences`, `POST /my-day/recurrences/{id}/stop`. Cada compromisso traz `recurrence_id` e
  `repeat_label` ("Todo dia 28 do mês").
- ERP (`/meu-dia`): campos **Repetir** e **Repetir até** no Novo compromisso, selo da regra no compromisso e a lista
  **Tarefas que se repetem** com Parar de repetir. App: Repetir e Repetir até na aba Nova, a lista embaixo dela e
  Parar de repetir no menu do compromisso.

### Visitas da quinzena
- **Quinzena do calendário**: dias 1 a 15 e 16 ao fim do mês (fecha sempre no mesmo dia, fácil de conferir).
- `VisitCycle::overview` mostra todos os condomínios ativos do acesso de quem vê (`CondominiumScope`), com a situação:
  **Feita** (vistoria concluída no condomínio na quinzena, ou visita concluída), **Em andamento** (vistoria aberta,
  só na quinzena atual), **Agendada**, **Agendada, atrasada** (o dia passou), **Falta** e, na quinzena encerrada,
  **Ficou sem visita** (o fechamento).
- Novo tipo de compromisso **Visita** (`type = 'visit'`).
- **Agendar os que faltam** (`VisitCycle::schedule`) marca uma Visita por condomínio que falta no Meu Dia de quem vai,
  nos dias úteis que restam da quinzena (sem fim de semana nem feriado nacional, `AccountabilityDeadline`), N por dia a
  partir de um horário, com 30 minutos de deslocamento entre elas; se não couber, põe mais por dia. Para outra pessoa
  exige `erp.myday.team`; ela recebe **um** push só (o push por compromisso pula as visitas). Auditado.
- Concluir a vistoria (`InspectionService::complete`) conclui a visita marcada do condomínio na quinzena.
- API: `GET /my-day/visit-cycle?period=AAAA-MM-1|2` e `POST /my-day/visit-cycle/schedule`.
- ERP: tela **Visitas da quinzena** em `/meu-dia/visitas` (mesma tela CN-010, botão no topo do Meu Dia), com
  navegação entre quinzenas. App: tela **Visitas da quinzena** aberta por Hoje, cada prédio abre o Painel da visita.

### Fora desta decisão
- Agendar as visitas sozinho a cada quinzena (hoje é um toque em "Agendar os que faltam").
- Feriado estadual e municipal na distribuição das visitas (só os nacionais).
- Mudar a regra de uma tarefa que se repete já criada (para mudar: parar e criar outra).

## Consequências
- Migration nova `20261128_1100_my_day_recurring_visits` (com `.down.sql`): rodar `bash tools/lab-atualizar.sh` no Mac.
- Testes: `MyDayRecurrenceRulesTest` (unidade: datas, rótulos, quinzena, dias úteis, horários),
  `MyDayRecurringVisitsTest` (integração no MariaDB: todo dia 28, rotina sem duplicar, adiada não volta, sem acumular
  vermelho, parar, permissões, push só na primeira, quinzena com agendar, atrasada, fechamento e vistoria que conclui a
  visita), `tests/erp/render-smoke.php` (Repetir, lista, tela das visitas, escape e CSRF), app `npx jest`
  (`repeat.test.ts`) e `npx tsc --noEmit`.

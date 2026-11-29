# 0701 — Repetir simplificado no Meu Dia: Todo dia, de 15 em 15 e de 30 em 30 dias, a partir do dia de início

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 07:41 (Brasília), sobre a Nova tarefa do app Meu Dia: "Não repetir, todo dia, de 15 em
  15, de 30 em 30 dias. E aí eu tenho que marcar qual é o dia, a partir de que dia que começa. Então, se eu marcar lá
  dia 20, vai contar 15 dias a partir do dia 20. Eu acho que ficaria mais honesto."
- Altera: ADR 0689 (tarefas que se repetem). Número: 0700 ficou com a conferência dos arquivos dos apps (PR #804).

## Contexto

A ADR 0689 oferecia cinco regras cujo texto dependia do dia escolhido ("De segunda a sexta", "Todo domingo",
"Domingo sim, domingo não", "Todo dia 29 do mês"). Quem marcava a tarefa não via que o campo **Dia** era o começo da
contagem, e as opções mudavam conforme o dia, o que confundia.

## Decisão

1. **Quatro opções fixas**, nos dois lugares (app Meu Dia e Novo compromisso do ERP): **Não repetir** (padrão),
   **Todo dia** (`daily`), **De 15 em 15 dias** (`every_15_days`) e **De 30 em 30 dias** (`every_30_days`).
   `MyDayRecurrence::FREQUENCIES` só tem essas três regras; a API recusa as outras numa tarefa nova (422 em `repeat`).
2. **Dia de início obrigatório e visível**: é o próprio campo Dia (já obrigatório). No app, ao escolher uma repetição,
   ele vira **A partir do dia** e mostra as três próximas datas (`nextDates`, mesma conta do servidor). No ERP, a dica
   do Repetir explica que conta a partir do Dia. A conta é sempre a partir do dia de início, não do mês:
   início 20/11 de 15 em 15 = 20/11, 05/12, 20/12, 04/01...; de 30 em 30 = 20/11, 20/12, 19/01...
3. **Regras antigas, migração segura**: nenhuma regra existente é alterada. Converter "de segunda a sexta" ou "todo dia
   28" para 15/30 dias mudaria as datas (boletos do dia 28 andariam um dia por mês), então elas continuam gerando a
   agenda como foram criadas, com o mesmo rótulo, até alguém **Parar de repetir** (`LEGACY_FREQUENCIES`). Para trocar,
   para-se a antiga e marca-se de novo.
4. **Migration `20261129_1100_my_day_repeat_every_days`**: só acrescenta `every_15_days` e `every_30_days` ao enum
   `my_day_recurrences.frequency`. O `.down` encerra hoje as regras novas (sem apagar as ocorrências já criadas) antes
   de voltar o enum.
5. OpenAPI (`POST /my-day/events` e `GET /my-day/recurrences`), artigos da Central de Ajuda (Meu Dia e app Meu Dia) e
   testes atualizados.

## Consequências

- Mais simples e previsível: a pessoa escolhe o dia e vê as próximas datas antes de salvar.
- "De 30 em 30 dias" não é "todo mês no mesmo dia": em meses de 31 dias a data anda um dia. Foi o pedido; quem precisa do
  mesmo dia do mês (boletos no dia 28) mantém a regra antiga já criada.
- Testes: `MyDayRecurrenceRulesTest` (contagem de 15 e 30 a partir do início, opções novas, antigas recusadas),
  `MyDayRecurringVisitsTest` (15 em 15 pela API, rotina sem duplicar, regra antiga "todo dia 28" ainda gerando),
  `apps/meu-dia/__tests__/repeat.test.ts`.

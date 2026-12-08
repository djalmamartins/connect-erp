# ADR 0771 — Fim de semana e feriado no Meu Dia

- Situação: Aceito
- Data: 06/12/2026
- Pedido: Djalma (06/12/2026): "tudo que cair no sábado e domingo tem que ser resolvido na sexta-feira; se precisar, o agente muda para segunda. Conta que cair no sábado ou domingo passa a ser na segunda."

## Decisão

`Source\Services\Erp\WeekendShift` (regras puras sobre `AccountabilityDeadline::isBusinessDay`):

1. **Tarefas e compromissos** (`studio_calendar_events`): ao marcar, dia que não é útil vai para o dia útil anterior; a coluna nova `shifted_from` guarda o dia original (migration `20261206_1530_my_day_weekend_shift`). Exceção: se o dia anterior já passou (marcou no sábado para o sábado), fica no dia escolhido.
2. **Tarefas que se repetem** (`MyDayRecurrence::businessDays`): "Todo dia" e "De segunda a sexta" pulam o dia não útil; as outras regras vão para o dia útil anterior. `occurs_on` continua o dia previsto (chave única), `starts_at` o dia de fazer.
3. **Passar para o próximo dia útil**: `MyDay::pushForward`, `POST /api/v1/my-day/events/{id}/next-business-day`, ERP `POST /meu-dia/compromissos/{id}/proximo-dia-util`, app (primeiro atalho do Adiar). Vai para o primeiro dia útil depois do dia original. Adiar à mão continua livre (pode marcar sábado de propósito).
4. **Manutenções** (ADR 0750): lembradas no dia útil anterior, só na exibição.
5. **Contas a pagar** (ADR 0706/0707): aparecem no próximo dia útil; guia de imposto no anterior (lei do FGTS/INSS/DARF). Só na exibição (`due_on` = dia de pagar, `shifted_from` = vencimento gravado); nada muda o lançamento. A conta só fica atrasada depois do dia útil.
6. **Feriados**: nacionais, dias sem expediente bancário e os do estado e da cidade do condomínio (LocalHolidays, ADR 0306). Contas da Connect: só nacionais e bancários.

Campos novos na API do Meu Dia: eventos `shifted_from`, `shift_label` ("Era sáb 12/12"), `can_push_forward`, `push_to`; contas e manutenções `shifted_from`/`shift_label`.

## Consequências

- Compromissos já marcados antes desta versão não são movidos (só o que for marcado ou gerado daqui em diante).
- Rotinas automáticas por papel (ADR 0758) já usavam dias úteis e não mudam.
- ERP 1.9.34.
- Junto (pedido do Djalma, 06/12): no Meu Dia do ERP, as setas e a faixa dos dias guardam a rolagem da página (sessionStorage `erp.myday.scroll`), para a tela não voltar ao topo a cada dia.

## Correção (06/12/2026, ERP 1.9.37)
No Mac do Djalma a migration `20261206_1600` não rodou (o teste da main parou antes) e o Meu Dia deu 500 por falta da coluna
`shifted_from`. `WeekendShift::stored()` confere a coluna uma vez por conexão: sem ela, o Meu Dia lê `NULL AS shifted_from` e
grava sem o dia original, até a migration rodar. Teste: `MyDayRecurringVisitsTest::testMyDayKeepsWorkingBeforeTheWeekendMigrationRuns`.

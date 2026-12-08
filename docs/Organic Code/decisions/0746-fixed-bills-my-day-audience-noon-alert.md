# 0746 — Contas fixas no Meu Dia de quem está no checklist, mês previsto e aviso do meio-dia

- Status: Aceito
- Data: 02/12/2026
- Origem: relato do Djalma (02/12/2026): contas fixas cadastradas no checklist de chegada (salário no 5º dia útil,
  água dia 15, gás dia 18, energia dia 20, FGTS dia 20), com ele e o Felipe marcados no item "Contas fixas" de
  Financeiro e fiscal, não apareciam no Meu Dia de nenhum dos dois, nem andando para os dias à frente.
- Relacionadas: ADR 0706 (contas da semana no Meu Dia), ADR 0724 (contas fixas no checklist), ADR 0698 (equipe do item),
  ADR 0744 (Auxiliar administrativo), ADR 0745 (geração ao gravar).

## Contexto

O Meu Dia (`MyDayBills`) só mostrava as contas ao responsável financeiro do prédio (`condominiums.finance_user_id`) e,
em prédio sem responsável, ao papel Financeiro. Quem estava marcado no item do checklist não contava, e o papel
Financeiro sumia do prédio assim que alguém virava responsável. Além disso, só aparecia conta já gerada em
`erp_entries`: sem a rotina da madrugada (lab sem o scheduler) ou em mês ainda não gerado, o dia ficava vazio.

## Decisão

1. **Quem vê** (`MyDayBills::condominiumsFor`): o responsável financeiro do prédio, quem é responsável ou está na
   equipe do item `contas_fixas` do checklist do prédio, e todos do Financeiro e do Auxiliar administrativo em todos os
   prédios do seu alcance (com ou sem responsável). O que vem do checklist e do papel respeita o `CondominiumScope`.
   Pagar continua exigindo `erp.entries.manage` e o prédio no escopo.
2. **Mês sem a rotina**: ao abrir o Meu Dia, se falta a conta de algum lançamento fixo nos meses que a rotina diária
   geraria hoje (o mês e, a partir do dia 20, o seguinte), `RecurringEntries::generateFor()` gera sem duplicar, em nome
   do responsável financeiro ou de quem cadastrou (as mesmas regras e auditoria). `missing()` evita gerar à toa.
3. **Meses à frente**: o que ainda não foi gerado aparece no dia certo como **Conta fixa prevista** (`source: forecast`,
   id negativo `-(2.000.000.000 + modelo×1000 + mês)`), sem baixa e com link para o lançamento fixo. Nunca entra nas
   atrasadas. O app Meu Dia não oferece ação para ela.
4. **Salário no 5º dia útil** (escolha do Djalma no cartão de decisão): lançamento fixo de salário (descrição com
   salário/folha) com "Dia útil do mês" conta o sábado como dia útil, como na CLT (domingo e feriado não). Se o prazo cair
   no sábado, a conta vem para o dia útil bancário anterior. Dez/2026: 5º dia útil sábado 05/12, conta na sexta 04/12.
   As outras contas por dia útil seguem de segunda a sexta.
5. **Aviso do meio-dia** (`MyDayNoonBills`, `tools/my-day-noon-bills.php`, de hora em hora no scheduler do lab e no
   grupo `hora` do `cron.sh`): a partir das 12h de São Paulo, conta de condomínio que vence hoje ou venceu nos últimos
   30 dias e segue sem baixa gera "Contas sem baixa ao meio-dia" no sininho de Gerente e Administrador global que
   alcançam o prédio. Um aviso por pessoa por dia (o link `contas-a-pagar?ate=AAAA-MM-DD` marca o dia), com as primeiras
   contas e o total. Só avisa; nada muda na conta.

## Consequências

- O Financeiro passa a ver contas de prédios que têm responsável; o Meu Dia dele fica maior, mas nenhuma conta fica sem
  dono. A tela do checklist diz quem recebe.
- Abrir o Meu Dia pode gerar as contas do mês (mesmo efeito da rotina diária, idempotente).
- Nenhuma tabela muda. A versão entra na ERP 1.10.0 (ADR 0804), sem migration própria.

## Testes

- `tests/legacy/Integration/FixedBillsMyDayTest.php`: o caso do Djalma (responsável e equipe do item, Auxiliar
  administrativo, responsável financeiro; geração ao abrir, sem duplicar; dia 15 com a água; janeiro previsto; aviso do
  meio-dia só depois das 12h, uma vez por dia, só para a administração do prédio).
- `tests/legacy/Unit/MyDayBillsRulesTest.php`: salário com sábado; `MyDayBillsTest` ajustado ao novo alcance do papel.
- `apps/meu-dia/__tests__/bills.test.ts`: conta prevista sem ação.

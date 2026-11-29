# 0704 — Contas da semana no Meu Dia do Financeiro, com débito automático conferido no dia

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 08:08 (Brasília): "cadastrar o vencimento de contas recorrentes dos condomínios, como água,
  telefone, internet, dia de pagamento do funcionário, valor dos pagamentos, data das guias de impostos [...] ver tudo
  que vence dentro de uma semana, a partir de segunda-feira até o domingo [...] aparece no meu dia de quem é responsável
  pelo financeiro [...] Mesmo se for débito automático numa conta de água, ela aparece para a pessoa poder conferir se
  realmente caiu no dia. [...] para a gente cortar erros." Proposta com prévia aprovada ("ok", 08:12), com um
  responsável financeiro por condomínio e todos do papel Financeiro quando o prédio não tiver um.
- Usa: ADR 0027 (lançamentos fixos), 0024 (contas a pagar), 0191 (baixa em lote), 0306 (feriados locais), 0630/0658
  (Meu Dia e o que ficou para trás), 0682 (papéis). Número: 0702 é dos arquivos dos apps regravados (PR #806) e 0703 está em branch aberto.

## Contexto

As contas fixas do condomínio já podiam ser cadastradas em **Lançamentos fixos** (AP-021), mas a conta do mês só nascia
quando alguém clicava em gerar, nada avisava o vencimento e o débito automático não tinha conferência: a conta que não
caía só aparecia quando a concessionária cortava ou cobrava multa.

## Decisão

1. **Sem cadastro paralelo.** A conta fixa continua sendo o Lançamento fixo e a conta do mês continua sendo a conta a pagar
   (`erp_entries`). Campos novos (migration `20261129_1300_bills_my_day`):
   - lançamento fixo: **Como paga** (`payment_method`: boleto, débito automático, Pix, guia de imposto, transferência),
     **Valor muda todo mês** (`amount_varies`) e **Conta o dia** (`due_rule`: dia do mês ou N-ésimo dia útil);
   - lançamento: `payment_method` (copiado do modelo, editável em qualquer conta a pagar) e o "Não caiu" do débito
     (`debit_failed_at`, `debit_failed_by`, `debit_failed_note`);
   - condomínio: **Responsável financeiro** (`finance_user_id`), em Contrato de administração.
2. **Vencimento.** Dia útil conta feriados nacionais, dias sem expediente bancário e os feriados do estado e da cidade
   do condomínio (5º dia útil do salário). Com forma de pagamento informada, vencimento em fim de semana ou feriado
   muda: **guia de imposto vem para o dia útil anterior**, as outras contas vão para o seguinte. Modelo sem forma de
   pagamento (os antigos) mantém o dia de sempre.
3. **A conta do mês nasce sozinha.** `tools/recurring-entries.php` na rotina diária (cron `dia` e scheduler do lab,
   antes do aviso das 7h) gera o mês corrente e, a partir do dia 20, o seguinte. Sem duplicar (a chave do ADR 0027).
   Gera em nome do responsável financeiro do condomínio ou, sem ele, de quem cadastrou o modelo, com as mesmas
   validações e auditoria do cadastro.
4. **De quem é a conta** (`MyDayBills::condominiumsFor`): do responsável financeiro do condomínio; prédio sem
   responsável, de todos do papel **Financeiro** (`financial`) que alcançam o condomínio. Administrador sem papel
   Financeiro e sem prédio não recebe as contas no Meu Dia (continua vendo tudo em Contas a pagar).
5. **No Meu Dia** (ERP, API `GET /my-day` e app): as despesas válidas do condomínio com vencimento na semana de segunda a
   domingo (`bills`), as do dia (`day_bills`) e o resumo (`summary.week_bills`). Conta vencida e não paga entra no que
   ficou para trás (`kind: bill`, até 30 dias). Valor que muda todo mês ganha aviso quando passa 30% da média dos 3
   últimos pagamentos (`above_average_pct`).
6. **Ações** (exigem `erp.entries.manage` e o condomínio no escopo; fora do escopo = 404):
   - **Paguei** (`POST /my-day/bills/{id}/pay`, `POST /meu-dia/contas/{id}/paguei`): a mesma baixa da Baixa em lote
     (`BatchSettlement`), hoje e na conta bancária sugerida, ou outra data/conta;
   - **Débito automático** (`POST /my-day/bills/{id}/debit`, `POST /meu-dia/contas/{id}/debito`), só a partir do
     vencimento: **Caiu, conferido** baixa na data do vencimento; **Não caiu** registra quem, quando e o motivo, avisa no
     sininho os gerentes e administradores que alcançam o prédio, e a conta continua em aberto e em vermelho.
7. **Aviso de segunda.** O `MyDayAlerts` das 7h, na segunda-feira, avisa "Contas da semana" com quantas vencem, o total e
   quantas são débito automático, uma vez por semana por pessoa.

## Consequências

- Uma conta só, em um lugar: pagar pelo Meu Dia é o mesmo que dar baixa em Contas a pagar, com as mesmas travas (mês do
  pagamento fechado, conta bancária do condomínio, data não futura).
- A conta digitada à mão (sem lançamento fixo) também aparece no dia do vencimento.
- Pendente (etapas seguintes da proposta): item "Contas fixas do condomínio" no checklist de chegada, que cria os
  lançamentos fixos; ligação com as contas da própria Connect (Minha empresa), que devem usar o mesmo tipo de item.
- Testes: `MyDayBillsRulesTest` (vencimento, dia útil com feriado de BH, média, textos), `MyDayBillsTest` (de quem é a
  conta, semana, atrasada, Paguei, Caiu, Não caiu com aviso aos gerentes, escopo e permissão, geração automática e aviso
  de segunda), `MyDayTest` (resumo), `apps/meu-dia/__tests__/bills.test.ts`.

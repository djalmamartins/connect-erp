# 0709 — Minha empresa: saída que se repete todo mês, mudança só de um mês, botões com cor e acesso do Gerente

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 10:14 (Brasília), ao testar Minha empresa: "O botão de entrada [...] ficar em verde. E [...]
  mais saída [...] vermelho bem clarinho [...] deveria ter recorrência [...] o salário do funcionário eu posso cadastrar
  ele para ir todo mês, os impostos [...] se tiver uma variação no imposto [...] só naquele mês ali eu entrar e editar
  ele [...] conta de água e luz, ela pode variar, mas pode ser também que não, condomínio, da onde é o escritório [...]
  essa parte minha empresa, só a administração tem acesso, tá? Gerente e administração."
- Usa: ADR 0703 (Minha empresa), 0707 (contas da Connect no Meu Dia), 0682 (papéis). Número: 0708 está em uso em branch
  aberto (envio de arquivos).

## Decisão

1. **Botões.** Em Entradas e saídas, **+ Entrada** em verde (`erp-btn--income`, cor de sucesso) e **+ Saída** em vermelho
   bem claro (`erp-btn--expense`, fundo `--erp-danger-soft`).
2. **Repetir todo mês.** O formulário da saída ganha "Repetir todo mês, no mesmo dia" e "O valor muda de um mês para o
   outro". Marcado, a saída vira uma conta fixa (`company_bills`, a mesma de Contas fixas e impostos): o dia de todo mês
   é o dia do vencimento, começa no mês do vencimento e, sem forma de pagamento, fica boleto. O lançamento do mês nasce
   da conta fixa (mesma `source_key`, sem duplicar), com o valor digitado, pago se marcado. Entrada não repete (conta
   fixa é só de saída; honorários já se repetem pelo contrato). A API aceita `repeat` e `variable_amount` no mesmo POST.
3. **Mudar só um mês.** Lançamento de conta fixa alterado à mão ganha `adjusted = 1` (migration
   `20261129_1500_company_finance_manager`); mudar a conta fixa depois não o sobrescreve (pausar ou encerrar ainda
   cancela). A tela mostra "Mudado só neste mês".
4. **Sugestões.** A descrição da saída sugere as contas comuns (Condomínio do escritório, Cemig, Copasa, Gasmig, IPTU da
   PBH, impostos, CRA-MG, vale-transporte etc.).
5. **Acesso: Administrador global e Gerente.** A migration dá `erp.company_finance.view` e `.manage` ao papel Gerente
   (`manager`). A trava passa a ser só a permissão: sai a exigência de acesso a todos os condomínios (o Gerente costuma
   ter só os condomínios ligados). Vale para as telas, a API e as contas da Connect no Meu Dia (ADR 0707). Financeiro,
   Operador, Atendente, Morador e Imobiliária continuam sem acesso.

## Consequências

- O Gerente passa a ver o caixa da Connect inteiro, inclusive os honorários de condomínios que não são dele: pedido
  explícito do proprietário.
- Rollback: o `.down.sql` tira as permissões do Gerente e a coluna `adjusted`.
- Testes: `CompanyFinanceTest::testExpenseThatRepeatsEveryMonthAndChangesOnlyOneMonth`,
  `::testAdministratorAndManagerOpenMinhaEmpresa`, `ErpCompanyFinanceTest::testRepeatFlagFromTheForm`,
  `ErpCompanyFinanceScreensTest` (migration e trava sem `hasGlobalAccess`) e `MyDayBillsTest` (Gerente no Meu Dia).

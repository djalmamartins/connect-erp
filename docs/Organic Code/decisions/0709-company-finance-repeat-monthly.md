# 0709 — Minha empresa: saída que se repete todo mês, mudança só de um mês e botões com cor

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 10:14 (Brasília), ao testar Minha empresa: "O botão de entrada [...] ficar em verde. E [...]
  mais saída [...] vermelho bem clarinho [...] deveria ter recorrência [...] o salário do funcionário eu posso cadastrar
  ele para ir todo mês, os impostos [...] se tiver uma variação no imposto [...] só naquele mês ali eu entrar e editar
  ele [...] conta de água e luz, ela pode variar, mas pode ser também que não, condomínio, da onde é o escritório [...]
  essa parte minha empresa, só a administração tem acesso, tá? Gerente e administração." Às 11:25: "tira o gerente".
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
   `20261129_1500_company_entries_adjusted`); mudar a conta fixa depois não o sobrescreve (pausar ou encerrar ainda
   cancela). A tela mostra "Mudado só neste mês".
4. **Sugestões.** A descrição da saída sugere as contas comuns (Condomínio do escritório, Cemig, Copasa, Gasmig, IPTU da
   PBH, impostos, CRA-MG, vale-transporte etc.).
5. **Acesso continua só do Administrador global.** No mesmo pedido o Djalma falou em "Gerente e administração", mas às
   11:25 pediu "tira o gerente". Nada muda no acesso da ADR 0703 (permissão + acesso a todos os condomínios).

## Consequências

- Migration `20261129_1500_company_entries_adjusted` só acrescenta a coluna `adjusted`; o `.down.sql` a remove.
- Testes: `CompanyFinanceTest::testExpenseThatRepeatsEveryMonthAndChangesOnlyOneMonth`,
  `::testOnlyWhoReachesEveryCondominiumOpensMinhaEmpresa`, `ErpCompanyFinanceTest::testRepeatFlagFromTheForm` e
  `ErpCompanyFinanceScreensTest` (trava com `hasGlobalAccess`, migration sem o Gerente).

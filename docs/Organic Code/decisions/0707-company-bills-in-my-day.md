# 0707 — Contas da própria Connect no Meu Dia de quem cuida de Minha empresa

- Status: Aceito
- Data: 29/11/2026
- Pedido: combinado entre a thread "Controlar o financeiro da própria Connect" (ADR 0703) e a thread "Levar contas
  recorrentes dos condomínios ao Meu Dia" (ADR 0706): as contas da casa usam o mesmo cartão "conta" do Meu Dia.
- Usa: ADR 0703 (Minha empresa, `company_entries`), 0706 (contas da semana no Meu Dia), 0658 (o que ficou para trás).
  Número: 0706 é das contas da semana (PR #812).

## Contexto

O Meu Dia mostra as contas a pagar dos condomínios (`erp_entries`) no dia do vencimento. As contas da própria Connect
(aluguel, Cemig, Copasa, telefone, CRA-MG, ISS) ficam em Minha empresa (`company_entries`), que só o Admin global abre,
e não apareciam em lugar nenhum no dia em que vencem.

## Decisão

1. **Quem vê.** Quem tem `erp.access`, `erp.company_finance.view`, `erp.company_finance.manage` e alcança todos os
   condomínios (as mesmas travas de gravar em Minha empresa). Só ver Minha empresa não basta.
2. **O que aparece.** As saídas da Connect em aberto ou pagas com vencimento no intervalo, junto com as contas dos
   prédios, no cartão de sempre, com o nome "Connect (Minha empresa)". Vencida e não paga entra no que ficou para trás
   (até 30 dias), como as dos prédios. Antes de ler, gera sem duplicar as contas fixas dos meses do intervalo (o mesmo
   `prepare` que o painel de Minha empresa faz ao abrir), porque ninguém precisa abrir o painel para a conta nascer.
3. **Sem ação no Meu Dia.** A baixa da Connect é em Minha empresa › Lançamentos (o cartão traz o link). Para não
   confundir com as contas dos prédios: `source = company`, **id negativo** (o lançamento é o `-id`), `condominium_id`
   0, `automatic` false e `bank_account_id` null. As rotas `/my-day/bills/{id}/pay` e `/debit` só leem `erp_entries`
   com id positivo, então nunca alcançam uma conta da Connect (404).
4. **Conta que varia sem valor do mês** (luz, água): `amount_pending` true, sem valor no cartão e o aviso "Falta o valor
   do mês"; o botão leva a Minha empresa para informar.
5. **App Meu Dia.** O tipo `Bill` ganha `source`, `link` e `amount_pending` (opcionais); conta da Connect não oferece
   Paguei nem Caiu/Não caiu e explica que a baixa é no ERP.

## Consequências

- O Admin global vê no Meu Dia as contas da Connect sem abrir Minha empresa; o resumo da semana e o aviso de segunda
  passam a contar essas contas para ele.
- Nenhuma tabela nova nem migration; a API documenta os campos novos em `MyDayBill` (OpenAPI).
- Testes: `MyDayBillsRulesTest::testCompanyBillIsShownWithNegativeIdAndNoInlineAction` (unidade),
  `MyDayBillsTest::testCompanyBillsReachWhoManagesMinhaEmpresa` (integração), `apps/meu-dia/__tests__/bills.test.ts`.

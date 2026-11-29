---
codigo: CN-017
titulo: Lançar, confirmar e pagar as entradas e saídas da Connect
resumo: Confira os honorários e as contas do mês da Connect, confirme os valores que variam, marque o que foi pago ou recebido e lance receitas e despesas, inclusive as que se repetem todo mês.
categoria: minha-empresa
rota: /minha-empresa/lancamentos
menu: Minha empresa > Entradas e saídas
icone: receipt-outline
situacao: funciona
relacionados: painel-do-mes, contas-fixas-e-impostos, honorarios
palavras: minha empresa, contas a pagar da Connect, recebimento, pagamento, despesa, receita, CN-017
rascunho: nao
---

Confira os honorários e as contas do mês da Connect, confirme os valores que variam, marque o que foi pago ou recebido e lance receitas e despesas avulsas.

## Onde fica

No menu lateral, abra [[Minha empresa > Entradas e saídas]]. Escolha o **Mês** e clique em {{Ver}}. Use **Tudo**, **Entradas** ou **Saídas** para filtrar a lista.

```tela minha-empresa-lancamentos
rota: /minha-empresa/lancamentos
legenda: Entradas e saídas do mês
1: menu | Entradas e saídas no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Saída") | Botões {{Entrada}} (verde) e {{Saída}} (vermelho claro)
3: main form[method=get] | Escolha do mês
4: main table .erp-table__actions :is(a,button):has-text("Abrir") >> nth=0 | Botão {{Abrir}} do lançamento
```

## De onde vêm os lançamentos

- **Honorários**: cada condomínio com contrato ativo em [[Condomínios > Honorários]] vira uma entrada no mês, com o valor e o dia de vencimento do contrato.
- **Contas fixas e impostos**: cada conta ativa em [[Minha empresa > Contas fixas e impostos]] vira a conta do mês.
- **Lançados à mão**: o que você lança pelos botões {{Entrada}} (verde) e {{Saída}} (vermelho claro).

## Confirmar o valor de uma conta que varia

1. Na linha da conta (aparece "a confirmar"), clique em {{Abrir}}.
2. Digite o **Valor** da fatura do mês e clique em {{Salvar}}.

## Marcar como pago ou recebido

- Para pagar hoje com o valor da linha, clique em {{Pago}} (ou {{Recebido}}, numa entrada) e confirme.
- Para outra data ou outro valor, clique em {{Abrir}}, preencha a **Data** e o **Valor pago** e clique em {{Registrar pagamento}}.

Errou? Abra o lançamento e clique em {{Desfazer pagamento}}. Ele volta para em aberto com o mesmo valor.

## Lançar uma receita ou despesa

1. Clique em {{Entrada}} (verde) ou {{Saída}} (vermelho claro).
2. Escolha a **Categoria**, escreva a **Descrição** e preencha o **Valor** e o **Vencimento**. Na saída, a descrição sugere as contas mais comuns, como Condomínio do escritório, Cemig e Copasa.
3. Se já foi pago ou recebido, marque a opção. Clique em {{Lançar}}.

## Saída que se repete todo mês

Salário, impostos, aluguel e condomínio do escritório se repetem. Na saída, marque **Repetir todo mês, no mesmo dia**:

- A saída vira uma conta fixa em [[Minha empresa > Contas fixas e impostos]], vencendo todo mês no dia do vencimento que você escolheu. Os próximos meses aparecem sozinhos.
- Se o valor muda de um mês para o outro (luz e água, por exemplo), marque também **O valor muda de um mês para o outro**. Este mês fica com o valor digitado e os próximos aparecem para confirmar o valor.
- Num mês com valor diferente (um imposto maior, por exemplo), abra o lançamento daquele mês, mude o **Valor** e clique em {{Salvar}}. Vale só para aquele mês, que ganha o aviso "Mudado só neste mês". Para mudar todos os meses, mude a conta fixa.

## Cancelar um lançamento

Abra o lançamento, escreva o **Motivo** e clique em {{Cancelar lançamento}}. Um lançamento pago precisa ter o pagamento desfeito antes.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- O mês de cada lançamento é o mês do vencimento. Mudar o vencimento para outro mês muda o lançamento de mês.
- Saída com "Repetir todo mês" vira uma conta fixa no dia do vencimento, e os próximos meses aparecem sozinhos. Mudar o lançamento de um mês vale só para aquele mês: mudar a conta fixa depois não desfaz essa mudança.
- O honorário acompanha o valor do contrato enquanto estiver em aberto. Se o contrato deixa de estar ativo, o honorário em aberto do mês é cancelado.
- Um lançamento pago não muda: desfaça o pagamento antes. Cancelar pede o motivo, e a conta fixa ou o honorário cancelado não volta a aparecer naquele mês.
- Toda gravação entra no histórico (auditoria).
- Só o Administrador global, com acesso a todos os condomínios, abre estas telas.

## Quem pode usar

Consultar exige **Visualizar Minha empresa**. Lançar, pagar, desfazer e cancelar exige **Gerenciar Minha empresa**. As duas são só do Administrador global.

---
codigo: CN-016
titulo: Acompanhar o financeiro da Connect no painel do mês
resumo: Veja quanto a própria Connect recebeu, quanto pagou e quanto sobrou no mês, o que ainda falta receber e pagar e como foram os últimos 6 meses.
categoria: minha-empresa
rota: /minha-empresa
menu: Minha empresa > Painel do mês
icone: bar-chart-outline
situacao: funciona
relacionados: entradas-e-saidas, contas-fixas-e-impostos, honorarios
palavras: minha empresa, financeiro da Connect, lucro, sobra, balanço, caixa, CN-016
rascunho: nao
---

Veja quanto a própria Connect recebeu, quanto pagou e quanto sobrou no mês, o que ainda falta receber e pagar e como foram os últimos 6 meses.

## Onde fica

No menu lateral, abra [[Minha empresa > Painel do mês]]. O menu Minha empresa só aparece para o Administrador global. Escolha o **Mês** no alto e clique em {{Ver}}.

```tela minha-empresa-painel
rota: /minha-empresa
legenda: Painel do mês da Connect
1: menu | Minha empresa no menu lateral
2: main form[method=get] | Escolha do mês
3: main [data-company-summary] | Entrou, saiu, sobrou e o previsto no mês
4: main #company-att-title | Precisa de atenção
```

## O que o painel mostra

- **Entrou**: tudo o que foi marcado como recebido no mês, com quantos honorários já foram recebidos.
- **Saiu**: contas, impostos e equipe já pagos.
- **Sobrou**: entrou menos saiu, e quanto isso representa do que entrou.
- **Previsto no mês**: o resultado se tudo do mês for recebido e pago, com o que ainda falta receber e pagar.
- **Por categoria**: honorários, outras receitas, contas da casa, impostos, equipe, serviços e outras despesas, com o previsto, o pago e o que falta. Clique na categoria para ver os lançamentos.
- **Precisa de atenção**: o que está atrasado, o que vence nos próximos 7 dias e as contas sem valor. Clique no nome para abrir o lançamento.
- **Últimos 6 meses**: o que entrou, saiu e sobrou de fato em cada mês. Clique no mês para abrir o painel dele.

> Os honorários vêm de [[Condomínios > Honorários]] e as contas de [[Minha empresa > Contas fixas e impostos]]. Mantenha os dois em dia e o painel se monta sozinho.

>! O painel é o controle de caixa da Connect. Ele não substitui a contabilidade oficial feita pelo escritório de contabilidade.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- Ao abrir o mês, o sistema cria sozinho as contas das contas fixas ativas e as entradas dos honorários ativos, sem repetir. Isso vai só até o mês seguinte ao atual.
- Entrou e saiu contam só o que foi marcado como recebido ou pago. Lançamentos cancelados não entram em nenhum total.
- Conta sem valor (luz e água, quando o valor varia) aparece em "Precisa de atenção" até alguém confirmar o valor.
- É o dinheiro da própria Connect, separado do dinheiro dos condomínios: nada daqui aparece no financeiro, na prestação de contas nem no app do morador.
- Só o Administrador global, com acesso a todos os condomínios, abre estas telas.

## Quem pode usar

Só o **Administrador global**, com a permissão **Visualizar Minha empresa** e acesso a todos os condomínios.

---
codigo: CN-023
titulo: Comparativo mês a mês
resumo: Mês a mês, pelo pagamento: o saldo anterior de cada conta bancária, as receitas e as despesas por conta do plano (com o total e a média do período) e o saldo atual. Até 12 meses.
categoria: relatorios
rota: /relatorios/comparativo-mes-a-mes
menu: Relatórios > Financeiros > Comparativo mês a mês
icone: document-text-outline
situacao: funciona
relacionados: comparativo, saldos-de-contas, relatorio-de-lancamentos
palavras: comparativo de contas, comparativo mensal, mês a mês, receitas por mês, despesas por mês, média mensal, saldo anterior, saldo atual, prestação de contas, CN-023
manual: sim
rascunho: nao
---

O **Comparativo mês a mês** mostra, lado a lado, como o dinheiro do condomínio entrou e saiu em cada mês. Serve para a prestação de contas ao síndico e ao conselho e para ver, por exemplo, em que mês a conta da Copasa ou da Cemig pesou mais.

## Onde fica

No menu lateral, abra [[Relatórios > Financeiros > Comparativo mês a mês]]. Com um condomínio na barra superior, a tela mostra só os números dele; sem condomínio, soma todos os condomínios do seu escopo, e cada conta bancária aparece com o nome do condomínio na frente.

```tela comparativo-mes-a-mes
rota: /relatorios/comparativo-mes-a-mes
condominio: residencial-jardim-das-acacias
legenda: Comparativo mês a mês do Residencial Jardim das Acácias, em Belo Horizonte
1: menu | Comparativo mês a mês no menu lateral
2: main form[method=get] | Competências: de e até (no máximo 12 meses)
3: main .erp-page-head__actions :is(a,button):has-text("Imprimir") | Botão {{Imprimir}}
4: main table thead | Um mês por coluna, depois Total e Média
```

## O que o relatório mostra

Escolha as competências (**De** e **Até**, no máximo 12 meses) e clique em {{Gerar}}. O padrão é de janeiro até o mês atual. Cada mês vira uma coluna (01/26, 02/26…), e no fim vêm **Total** e **Média**.

As linhas vêm em quatro blocos:

1. **(*) Saldo anterior**: quanto cada conta bancária tinha no começo do mês, e o total.
2. **(+) Receitas**: o que entrou no mês em cada conta do plano (taxa condominial, fundo de reserva, multas e juros…), e o total.
3. **(−) Despesas**: o que foi pago no mês em cada conta do plano (Copasa, Cemig, Gasmig, folha, manutenção do elevador…), e o total.
4. **(=) Saldo atual**: quanto cada conta bancária tinha no fim do mês, e o total.

Como conferir: o saldo anterior mais as receitas, menos as despesas, dá o saldo atual de cada mês (quando não houve transferência ou ajuste de saldo no meio).

- O relatório é **pelo caixa**: conta o lançamento no mês em que foi **pago** ou recebido, não no mês da competência. Conta em aberto não entra.
- A **Média** divide o total pelo número de meses escolhidos; um mês sem movimento conta como zero. Exemplo: Cemig com R$ 1.200,00 no total em 10 meses dá média de R$ 120,00.
- Os saldos não têm total nem média, porque não faz sentido somar saldos de meses diferentes.
- Para comparar duas faixas inteiras (este ano contra o ano passado), use o [Comparativo](artigo:comparativo).

## Imprimir ou exportar

- {{Imprimir}} abre a versão para impressão no papel timbrado. Com muitos meses, escolha a página **deitada** (paisagem) na janela de impressão. Para guardar em PDF, escolha **Salvar como PDF**.
- {{Download}} baixa o relatório em PDF no papel timbrado da Connect, em Excel ou em CSV, com as mesmas colunas da tela.

## Quem pode usar

Quem vê os lançamentos, o plano de contas e as contas bancárias. Cada pessoa só vê os condomínios vinculados à própria conta, e o download fica registrado na auditoria.

>> Veja também: [Comparativo](artigo:comparativo) e [Saldos de contas](artigo:saldos-de-contas).

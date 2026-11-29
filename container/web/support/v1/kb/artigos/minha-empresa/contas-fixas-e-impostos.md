---
codigo: CN-018
titulo: Cadastrar as contas fixas e os impostos da Connect
resumo: Cadastre uma vez o aluguel, a Cemig, a Copasa, o telefone, o contador, a folha e os impostos da Connect. Cada conta aparece sozinha todo mês em Entradas e saídas.
categoria: minha-empresa
rota: /minha-empresa/contas-fixas
menu: Minha empresa > Contas fixas e impostos
icone: wallet-outline
situacao: funciona
relacionados: entradas-e-saidas, painel-do-mes
palavras: minha empresa, conta fixa, imposto, DAS, ISS, INSS, FGTS, Cemig, Copasa, aluguel, CN-018
rascunho: nao
---

Cadastre uma vez o aluguel, a Cemig, a Copasa, o telefone, o contador, a folha e os impostos da Connect. Cada conta aparece sozinha todo mês em Entradas e saídas.

## Onde fica

No menu lateral, abra [[Minha empresa > Contas fixas e impostos]]. A lista mostra os impostos primeiro, depois as contas da casa, a equipe e os serviços. No alto aparecem quantas contas estão ativas e quanto elas somam por mês.

## Como cadastrar uma conta

1. Clique em {{Nova conta fixa}}.
2. Escreva o **Nome**. Ao digitar, o sistema sugere nomes comuns em Minas Gerais, como "Energia (Cemig)", "Água (Copasa)", "DAS (Simples Nacional)" e "ISS do município".
3. Escolha a **Categoria**: contas da casa, impostos, equipe, serviços e sistemas ou outras despesas.
4. Preencha o **Valor de todo mês**. Se o valor muda todo mês, como luz e água, marque **O valor varia**: a conta nasce sem valor, para você confirmar quando a fatura chegar.
5. Informe o **Dia de vencimento**, a **Forma de pagamento** e o **Primeiro mês**. O **Último mês** é opcional.
6. Clique em {{Cadastrar conta}}.

> Débito automático também entra aqui: escolha **Débito automático** na forma de pagamento e marque como pago quando cair na conta.

```tela minha-empresa-nova-conta
rota: /minha-empresa/contas-fixas?nova=1
legenda: Cadastro de uma conta fixa
recorte: main form.erp-form
1: main form.erp-form [name="name"] | Nome, com sugestões de Minas Gerais
2: main form.erp-form [name="amount"] | Valor de todo mês
3: main form.erp-form [name="variable_amount"] | O valor varia
4: main form.erp-form [name="due_day"] | Dia de vencimento
5: main form.erp-form button[type=submit] | Botão {{Cadastrar conta}}
```

## Alterar, pausar ou encerrar

Clique em {{Abrir}} na linha da conta, mude o que precisar e clique em {{Salvar conta}}. Para parar de gerar a conta, mude a **Situação** para **Pausada** ou preencha o **Último mês**.

>! Os impostos dependem do regime tributário da Connect. Confira com o escritório de contabilidade quais guias cadastrar e em que dia vence cada uma.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- A conta de valor que varia nasce todo mês sem valor, para confirmar quando a fatura chegar.
- Vencimento no dia 29, 30 ou 31 cai no último dia dos meses mais curtos.
- Mudar a conta atualiza as contas em aberto deste mês em diante, menos as que foram mudadas à mão só naquele mês. Pausar ou encerrar cancela as em aberto desses meses; as já pagas ficam como estão.
- Os nomes sugeridos são de Minas Gerais e servem só de ajuda: cada imposto é cadastrado conforme a guia que a Connect recebe.
- Só o Administrador global, com acesso a todos os condomínios, abre estas telas.

## Quem pode usar

Consultar exige **Visualizar Minha empresa**. Cadastrar e alterar exige **Gerenciar Minha empresa**. As duas são só do Administrador global.

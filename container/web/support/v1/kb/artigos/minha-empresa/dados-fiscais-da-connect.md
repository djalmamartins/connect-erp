---
codigo: CN-031
titulo: Preencher os dados fiscais da Connect para a nota
resumo: Preencha a inscrição municipal, o regime tributário, as alíquotas e os códigos que vão em cada nota da Connect, e ligue a emissão sozinha todo mês.
categoria: minha-empresa
rota: /minha-empresa/dados-fiscais
menu: Minha empresa > Dados fiscais
icone: document-text-outline
situacao: funciona
relacionados: nota-fiscal-da-connect, emitir-notas-do-mes, certificado-digital-da-connect
palavras: dados fiscais, inscrição municipal, Simples Nacional, ISS, cTribNac, NBS, IBS, CBS, Conselheiro Lafaiete, emitir todo mês, minha empresa, CN-031
rascunho: nao
---

Preencha a inscrição municipal, o regime tributário, as alíquotas e os códigos que vão em cada nota da Connect, e ligue a emissão sozinha todo mês.

## Onde fica

No menu lateral, abra [[Minha empresa > Dados fiscais]]. O aviso do alto mostra o que ainda falta para emitir. O CNPJ e a razão social não ficam aqui: vêm de [[Studio > Configurações]].

```tela minha-empresa-dados-fiscais
rota: /minha-empresa/dados-fiscais
legenda: Dados fiscais da Connect
recorte: main form.erp-form
1: main form.erp-form [name="municipal_registration"] | Inscrição municipal
2: main form.erp-form [name="tax_regime"] | Regime tributário
3: main form.erp-form [name="monthly_enabled"] | Emitir sozinha todo mês
4: main form.erp-form button[type=submit] | Botão {{Salvar dados fiscais}}
```

## Como preencher

1. Em **A Connect**, preencha a **Inscrição municipal** e escolha o **Regime tributário**. A alíquota do Simples e a do ISS são opcionais; pergunte ao contador.
2. Em **Códigos da nota**, o **Código IBGE** já vem com 3118304 (Conselheiro Lafaiete) e o **Código do serviço** com 171201 (administração de bens de terceiros). Só mude se o contador pedir.
3. Os códigos do IBS/CBS (cIndOp, CST e cClassTrib) são opcionais: preencha os três juntos ou deixe os três vazios.
4. Em **Todo mês**, marque **Emitir sozinha todo mês** e escolha o **Dia de emitir** para a nota de cada condomínio sair sozinha.
5. Clique em {{Salvar dados fiscais}}.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- O código IBGE vem com 3118304 (Conselheiro Lafaiete) e o código do serviço com 171201 (administração de bens de terceiros). Confira com o contador antes de mudar.
- Os códigos do IBS/CBS (cIndOp, CST e cClassTrib) vão os três juntos ou nenhum.
- O CNPJ e a razão social não ficam aqui: vêm de Studio › Configurações.
- Só o Administrador global, com acesso a todos os condomínios, abre estas telas.

## Quem pode usar

Consultar exige **Visualizar Minha empresa**. Gravar exige **Gerenciar Minha empresa**. As duas são só do Administrador global. Toda alteração fica registrada na auditoria.

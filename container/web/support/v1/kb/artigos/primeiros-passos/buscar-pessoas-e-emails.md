---
codigo:
titulo: Buscar pessoas e e-mails enquanto digita
resumo: Nos campos de nome e de e-mail do ERP, do Studio e do Help Desk, o sistema sugere quem já está cadastrado a partir da 3ª letra. Quem não está na lista é digitado inteiro, normalmente.
categoria: primeiros-passos
rota: /operacional/chamados
menu:
icone: people-outline
situacao: guia
relacionados: como-o-sistema-funciona, enviar-arquivos-e-escolher-datas, escolher-o-condominio, proprietarios-e-inquilinos
palavras: buscar, pessoa, nome, e-mail, email, sugestão, autocompletar, digitar, morador, proprietário, inquilino, equipe, solicitante, responsável, destinatário
rascunho: nao
manual: sim
---

Em todo o sistema, quando um campo pede **uma pessoa** ou **um e-mail**, basta começar a digitar: a partir da **3ª letra** aparece uma lista com quem já está cadastrado. Aprendeu numa tela, sabe usar em todas.

```tela erp-sugestao-pessoa
rota: /operacional/chamados
condominio: residencial-jardim-das-acacias
legenda: Sugestão de pessoa ao digitar o nome
antes: clicar main .erp-page-head__actions :is(a,button):has-text("Abrir chamado")
antes: esperar 500
antes: clicar dialog[open] input[name=requester][value=other]
antes: preencher dialog[open] #tk-rname => Mar
antes: esperar 1200
recorte: dialog[open]
1: dialog[open] #tk-rname | Comece a digitar o nome (a partir da 3ª letra)
2: .cx-suggest >> nth=0 | Lista de quem já está cadastrado
3: dialog[open] #tk-remail | O e-mail vem junto
```

## Como usar

1. Comece a digitar o nome (ou o e-mail) no campo.
2. A lista aparece logo embaixo, com a inicial, o nome e de onde a pessoa é: **Proprietário · Apto 101 · Residencial Alpha**, por exemplo. Quem é da equipe da Connect leva a etiqueta **Equipe**.
3. Clique na pessoa, ou use as **setas** do teclado e aperte **Enter**.
4. Pronto: o nome entra no campo. Quando a tela tem também o campo de e-mail (como no chamado), ele é preenchido junto.

> A pessoa não está na lista? **Continue digitando normalmente.** A sugestão só ajuda; o campo aceita qualquer nome ou e-mail.

Para fechar a lista sem escolher, aperte **Esc** ou clique fora dela. **Tab** segue para o próximo campo sem escolher ninguém.

## Onde aparece

- **Chamados** (ERP e Help Desk): nome e e-mail de quem pediu. Se a pessoa escolhida tem conta no app, o chamado aparece para ela no app do morador. No Help Desk, o **Responsável** também é escolhido digitando o nome de alguém da equipe.
- **Síndico e conselho**: moradores do prédio e, para síndico e subsíndico, os síndicos profissionais.
- **Proprietários e inquilinos**: ao cadastrar alguém que já existe em outra unidade, escolha na lista e o e-mail vem junto.
- **Encomendas** (quem retirou), **Assembleias** (quem está presente, filtrado pela unidade escolhida) e **Atendimento de cobrança** (com quem falou, filtrado pela unidade).
- **Vistorias**: os destinatários do relatório. Dá para escolher vários e-mails, um depois do outro; o sistema põe a vírgula sozinho.
- **Configurações › Usuários do ERP**: o e-mail da conta que vai receber acesso, entre as pessoas da equipe.

## Quem aparece na lista

- **Moradores** (proprietários, inquilinos, moradores e responsáveis financeiros) só dos **condomínios a que você tem acesso**, e só para quem pode ver o cadastro de moradores. Quando a tela já tem um condomínio escolhido (na barra superior ou no próprio formulário), a lista fica só nesse condomínio.
- **Equipe da Connect**: as contas que entram no ERP.

>! Pela LGPD, a lista mostra só o necessário: nome, unidade e condomínio, e o e-mail apenas nos campos que vão usar o e-mail. CPF, CNPJ e telefone nunca aparecem. Cada busca fica registrada na auditoria, sem o texto digitado.

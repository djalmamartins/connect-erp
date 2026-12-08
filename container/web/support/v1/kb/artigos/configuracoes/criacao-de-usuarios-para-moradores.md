---
codigo: AP-152
titulo: Criação de usuários para moradores
resumo: Convidar moradores por e-mail para criarem a própria conta, marcar todos de uma vez, cadastrar um morador novo ali mesmo e acompanhar os convites.
categoria: configuracoes
rota: /configuracoes/criacao-de-usuarios-para-moradores
menu: Configurações > Acesso > Criação de usuários para moradores
icone: create-outline
situacao: funciona
relacionados: permissoes-de-moradores, usuarios-de-imobiliarias
palavras: convite, morador, criar usuário, conta do morador, portal, marcar todos, novo morador, AP-152
rascunho: nao
---

## Para que serve

O morador não recebe senha da administradora: ele recebe um **convite por e-mail** e cria a própria conta. O convite vale 7 dias e só pode ser usado uma vez.

## Onde fica

No menu lateral, abra [[Configurações > Acesso > Criação de usuários para moradores]].

```tela criacao-de-usuarios-para-moradores
rota: /configuracoes/criacao-de-usuarios-para-moradores
condominio: residencial-jardim-das-acacias
legenda: Tela Criação de usuários para moradores
1: menu | Criação de usuários para moradores no menu lateral
2: [data-erp-modal-open="ac-new-resident"] | Novo morador: cadastra sem sair da tela
3: [data-access-check="all"] | Marcar todos de uma vez
4: main [data-erp-access] .erp-access-invite-list | Lista dos moradores do condomínio
```

>! Os convites são de **um condomínio**. Escolha o condomínio na barra superior.

## Como convidar

1. Em **Convidar moradores**, os moradores aparecem em lista, com unidade, nome, vínculo, e-mail e situação. Marque um a um ou clique em {{Marcar todos}} (a caixa no alto da lista faz o mesmo). {{Desmarcar todos}} limpa a seleção. Quem não tem e-mail no cadastro fica cinza e não pode ser convidado.
2. Clique em {{Enviar convites}}. O convite sai pela fila de avisos; fora de produção, os e-mails vão só para o log ou para a caixa de teste.
3. Acompanhe a situação em **Convites**: aguardando aceite, aceito, revogado ou vencido.

Um convite novo para o mesmo morador substitui o pendente. Para cancelar, clique em {{Revogar}}. O morador precisa ter CPF ou CNPJ válido no cadastro, e o condomínio pode enviar até 200 convites por dia.

## Cadastrar um morador sem sair da tela

Se a pessoa ainda não está no cadastro, clique em {{Novo morador}}. Escolha a unidade e o vínculo (proprietário, inquilino, morador ou responsável financeiro) e preencha nome, CPF/CNPJ, e-mail e telefone. Clique em {{Cadastrar morador}}: a pessoa entra em Cadastros › Proprietários e inquilinos e volta **já marcada** na lista, pronta para o convite.

## Quem pode usar

Quem cuida dos moradores: o papel precisa de **erp.residents.view** e **erp.residents.manage** (Operador, Gerente e Administrador global). O Financeiro não vê esta tela. O e-mail aparece mascarado e o convite fica na auditoria, sem o e-mail.

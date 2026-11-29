---
codigo:
titulo: Aceitar o convite e ativar a conta de morador
resumo: Como o morador ativa a conta pelo convite que a administração do condomínio manda por e-mail, confirmando o CPF ou CNPJ do cadastro, criando a senha e aceitando os Termos de Uso e a Política de Privacidade.
categoria: site-e-atendimento
rota:
menu: E-mail de convite > Ativar conta
icone: mail-open-outline
situacao: guia
relacionados: entrar-no-app-do-morador, primeiro-acesso-no-app-do-morador, recuperar-a-senha
palavras: convite, ativar conta, primeiro acesso, morador, criar senha, CPF, CNPJ, termos de uso, política de privacidade
rascunho: nao
---

O morador entra no app e no portal **por convite**: a administração do condomínio cadastra a pessoa no ERP e manda o convite por e-mail. Não existe cadastro aberto.

```tela site-convite
rota: /!/convite#b198b25df75b7258a532d75283491df4fddb6dea8a3eacd579001f7eb16259f4
sessao: nenhuma
host: app
legenda: Ative sua conta
1: input[name=document] | CPF ou CNPJ do seu cadastro
2: input[name=password] | Crie uma senha
3: input[name=password_re] | Repita a senha
4: input[name=terms] | Aceite dos Termos e da Política
```

## Passo a passo

1. Abra o e-mail de **convite** e clique no botão para ativar a conta.
2. Confira o seu nome e o e-mail da conta na tela **Ative sua conta**.
3. Digite o **CPF ou CNPJ** que está no cadastro do condomínio. Ele confirma que o convite é seu.
4. Crie a **senha** e repita.
5. Marque que leu e aceita os **Termos de Uso** e a **Política de Privacidade**. Receber novidades é opcional.
6. Clique em {{Ativar conta}}. Depois é só entrar no app do morador com o e-mail e a senha.

>! O convite vale por um prazo e uma vez só. Se aparecer **Este convite não é válido**, peça um novo à administração do condomínio.

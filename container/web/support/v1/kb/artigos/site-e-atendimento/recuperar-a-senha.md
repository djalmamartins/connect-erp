---
codigo:
titulo: Esqueci a senha: criar uma senha nova
resumo: Como morador, síndico ou equipe cria uma senha nova quando esquece a atual, pedindo o link pelo e-mail ou CPF na página Recuperar senha, e o que fazer se o e-mail não chegar.
categoria: site-e-atendimento
rota:
menu: Site > Entrar > Esqueceu a senha
icone: key-outline
situacao: guia
relacionados: entrar-no-app-do-morador, entrar-no-sistema, aceitar-o-convite-do-morador
palavras: esqueci a senha, recuperar senha, trocar senha, link, e-mail, CPF, não chegou, spam
rascunho: nao
---

```tela site-senha
rota: /!/forget
sessao: nenhuma
legenda: Recuperar senha
1: input[name=email] | E-mail ou CPF da conta
2: .connect-login__submit | Botão {{Enviar link →}}
```

## Passo a passo

1. Na tela de entrada (do app, do ERP ou do site), clique em **Esqueceu a senha?**.
2. Digite o **e-mail** ou o **CPF** da sua conta.
3. Clique em {{Enviar link →}}.
4. Abra o e-mail **Troca de senha** e clique no link. Crie a senha nova e entre de novo.

> O e-mail chega em poucos minutos. Veja também a caixa de **spam** e de **promoções**. O link vale por pouco tempo e só pode ser usado uma vez.

Não pediu a troca? Ignore o e-mail: a sua senha atual continua valendo.

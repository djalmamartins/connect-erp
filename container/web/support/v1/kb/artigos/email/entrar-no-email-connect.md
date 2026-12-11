---
codigo:
titulo: Entrar no E-mail Connect
resumo: Como abrir o webmail da Connect pelo item E-mail do ERP, entrar só com o usuário (o @connectcondominios.com.br entra sozinho) e a senha da caixa.
categoria: email
rota:
menu: E-mail
icone: mail-outline
situacao: guia
relacionados: caixa-de-entrada-e-pastas-do-email, contatos-e-agenda-do-email
palavras: webmail, e-mail, email, login, senha, hostinger, roundcube
rascunho: nao
---

O **E-mail Connect** é o webmail da equipe, em `email.connectcondominios.com.br`. Ele abre as mesmas caixas de e-mail da Connect que ficam na Hostinger, com o visual do ERP: o que você lê, envia ou apaga aqui aparece igual no celular e no Outlook.

## Onde fica

- No ERP, no menu da esquerda, logo abaixo de [[Meu Dia]]: [[E-mail]]. Ele abre em outra aba.
- Na troca de sistemas (o nome do sistema no topo do menu), em **Ambientes Connect** > **E-mail**.
- Direto no navegador: `email.connectcondominios.com.br`.

## Entrar

```tela email-login
sistema: webmail
rota: /
sessao: nenhuma
legenda: Tela de entrada do E-mail Connect
1: #rcmloginuser | Só o usuário, sem o @
2: #rcmloginpwd | A senha da caixa de e-mail
3: #rcmloginsubmit | Botão {{Entrar}}
```

1. Em **Usuário**, digite só a parte antes do @. Exemplo: `ana.moreira`. O sistema completa `@connectcondominios.com.br` sozinho e mostra embaixo do campo como vai entrar.
2. Em **Senha**, use a senha da sua caixa de e-mail (a mesma da Hostinger).
3. Toque em {{Entrar}}.

> Só entram caixas da Connect. Mesmo que alguém digite um endereço de outro domínio, o sistema troca pelo `@connectcondominios.com.br`.

>! Depois de **3 tentativas erradas**, a entrada fica travada por alguns minutos. Esqueceu a senha? Quem troca é o administrador das caixas, no painel da Hostinger.

## Sair e voltar ao ERP

No menu da esquerda, **ERP** (a seta) leva de volta ao sistema e **Sair** fecha a caixa. A sessão também fecha sozinha depois de 30 minutos parada.

---
codigo:
titulo: Entrar no E-mail Connect
resumo: Como abrir o webmail da Connect pelo item E-mail do ERP, entrar só com o usuário (o @connectcondominios.com.br entra sozinho) e cadastrar a verificação em duas etapas no primeiro acesso.
categoria: email
rota:
menu: E-mail
icone: mail-outline
situacao: guia
relacionados: caixa-de-entrada-e-pastas-do-email, contatos-e-agenda-do-email
palavras: webmail, e-mail, email, login, senha, hostinger, duas etapas, autenticador, código, roundcube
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

## Verificação em duas etapas (primeiro acesso)

No primeiro acesso, o webmail pede o cadastro da **verificação em duas etapas**. Sem ela, a caixa não abre. Você vai precisar de um app autenticador no celular (Google Authenticator, Microsoft Authenticator ou outro).

```tela email-duas-etapas
sistema: webmail
rota: /?_task=settings&_action=plugin.twofactor_gauthenticator
legenda: Cadastro da verificação em duas etapas
1: [id="2FA_activate"] | Ativar
2: [id="2FA_create_secret"] | Criar contra senha
3: [id="2FA_check_code"] | Validar QR Code com o código do app
```

1. Marque **Ativar** e toque em **Criar contra senha**.
2. Toque em {{Salvar}}: o código QR aparece na tela.
3. No app autenticador do celular, leia o código QR.
4. Digite o código de 6 números que o app mostra ao lado de **Validar QR Code**, toque nele e depois em {{Salvar}}.

Daqui para a frente, depois da senha, o webmail pede o código do app. Ele muda a cada 30 segundos.

>! Toque em **Mostrar códigos de recuperação** e guarde os códigos em lugar seguro. Eles servem se você trocar ou perder o celular. Sem eles, peça ao administrador para zerar a verificação da sua caixa.

## Sair e voltar ao ERP

No menu da esquerda, **ERP** (a seta) leva de volta ao sistema e **Sair** fecha a caixa. A sessão também fecha sozinha depois de 30 minutos parada.

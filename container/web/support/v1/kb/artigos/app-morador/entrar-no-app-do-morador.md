---
codigo:
titulo: Entrar no app do morador
resumo: Como o morador recebe o convite, cria a senha e entra no app Connect Morador pelo celular ou pelo computador, com e-mail ou CPF, Face ID ou digital, e o que fazer quando esquece a senha.
categoria: app-morador
rota:
menu: App do morador > Entrar
icone: log-in-outline
situacao: guia
relacionados: primeiro-acesso-no-app-do-morador, perfil-seguranca-e-privacidade, aceitar-o-convite-do-morador
palavras: login, entrar, senha, convite, CPF, e-mail, esqueci a senha, Face ID, digital, biometria, morador, aplicativo, app
rascunho: nao
---

O **Connect Morador** é o aplicativo do condomínio para quem mora ou é dono de uma unidade. Ele funciona no **celular** (iPhone e Android) e no **computador**, pelo navegador, com a mesma conta e as mesmas telas.

## Antes de entrar: o convite

A conta do morador é criada pela administração. Você não precisa se cadastrar sozinho.

1. A administração do condomínio convida você pelo e-mail cadastrado na unidade.
2. Abra o e-mail **Convite para o app do morador** e toque no link. O link vale **7 dias**.
3. Crie a sua senha e confirme. Pronto, a conta está ativa.

> Não recebeu o convite ou o link venceu? Peça um novo à administração pelo [canal de atendimento](artigo:abrir-um-chamado-pelo-site). Confira também a caixa de spam.

>> Passo a passo do link do e-mail: [Aceitar o convite do morador](artigo:aceitar-o-convite-do-morador)

## Entrar

```tela app-morador-login
app: morador
rota: /login
sessao: nenhuma
legenda: Tela de entrada do app do morador
1: input >> nth=0 | Seu **e-mail** ou **CPF**
2: input >> nth=1 | A senha que você criou pelo convite
3: text=Esqueci minha senha | Esqueceu? Pede um link novo por e-mail
4: text=Entrar >> nth=-1 | Botão {{Entrar}}
```

1. Abra o app (ou o endereço do app no navegador).
2. Digite o **e-mail ou o CPF** e a **senha**.
3. Toque em {{Entrar}}.

Se você ligou a **verificação em duas etapas**, o app pede o código de 6 números do seu aplicativo autenticador logo depois da senha.

## Entrar com Face ID ou digital

No celular com Face ID, Touch ID ou digital cadastrada, aparece a opção **Entrar com Face ID** (ou digital) abaixo da senha. Deixe marcada: nas próximas vezes o app abre só com o rosto ou o dedo, sem digitar a senha.

> O app não vê nem guarda o seu rosto ou a sua digital. Quem confere é o próprio celular.

## Esqueci a senha

1. Na tela de entrada, toque em {{Esqueci minha senha}}.
2. Digite o e-mail ou o CPF e toque em {{Enviar link}}.
3. Abra o e-mail e crie a senha nova pelo link.

Por segurança, o app sempre mostra a mesma mensagem, com conta ou sem conta, e aceita poucos pedidos seguidos.

## Tenho mais de uma unidade

Quem tem apartamento em dois prédios (por exemplo, um no Sion e outro na Pampulha) entra uma vez só. Para trocar, toque no nome do condomínio no **Início** ou em **Perfil > Trocar de unidade**.

>! Quem deixa de ser morador da unidade (vínculo encerrado pela administração) perde o acesso ao app na hora.

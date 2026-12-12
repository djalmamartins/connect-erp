---
codigo:
titulo: Verificação em duas etapas no app
resumo: Como o morador liga no celular a verificação em duas etapas, com um código do app autenticador além da senha, e guarda os códigos de recuperação.
categoria: app-morador
rota:
menu: App do morador > Perfil > Verificação em duas etapas
icone: lock-closed-outline
situacao: guia
relacionados: perfil-seguranca-e-privacidade, entrar-no-app-do-morador
palavras: duas etapas, 2FA, autenticador, Google Authenticator, Microsoft Authenticator, código, segurança, recuperação
rascunho: nao
---

É opcional para o morador. Ligada, além da senha o app pede um código de 6 números que muda a cada 30 segundos, gerado por um app autenticador (Google Authenticator, Microsoft Authenticator e outros).

```tela app-morador-duas-etapas
app: morador
rota: /seguranca
legenda: Verificação em duas etapas
1: text=Ligar em 3 passos | O passo a passo para ligar
```

## Ligar em 3 passos

1. Instale um app autenticador no celular.
2. Em **Perfil > Verificação em duas etapas**, toque em {{Abrir no autenticador}} (ou {{Copiar a chave}} e cole no autenticador).
3. Digite o **código do autenticador** e toque em {{Ligar a verificação}}.

## Códigos de recuperação

Ao ligar, aparecem os **códigos de recuperação**. Cada um vale uma entrada se você perder ou trocar de celular. Toque em {{Copiar os códigos}}, guarde num lugar seguro e toque em {{Já guardei}}.

>! Os códigos só aparecem nessa hora. Perdeu? Entre e toque em {{Gerar novos códigos de recuperação}}.

## Desligar

Toque em {{Desligar a verificação}}. Você volta a entrar só com a senha.

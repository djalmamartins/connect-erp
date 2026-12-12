---
codigo:
titulo: Moradores da unidade: cadastrar morador e inquilino
resumo: Como o proprietário e o inquilino veem quem mora na unidade e cadastram moradores e inquilinos pelo app, e como o proprietário bloqueia o inquilino que saiu.
categoria: app-morador
rota:
menu: App do morador > Unidade > Moradores
icone: people-outline
situacao: guia
relacionados: resolva-facil-e-unidade, autorizar-entrada-no-app, veiculos-no-app, pets-no-app
palavras: moradores, inquilino, proprietário, cadastrar morador, bloquear inquilino, família, aluguel
rascunho: nao
---

Em **Unidade > Moradores** aparece quem mora na unidade, com o vínculo e a data de entrada. A lista mostra só nome e vínculo: sem CPF, e-mail ou telefone.

```tela app-morador-moradores
app: morador
rota: /moradores
legenda: Moradores da unidade
1: text=Novo morador | Cadastra quem mora com você
2: text=Novo inquilino | Só para o proprietário
3: text=Lúcia Andrade (você) | Você aparece marcado
```

## Quem pode cadastrar

- **Proprietário**: cadastra moradores e inquilinos e bloqueia o inquilino.
- **Inquilino**: cadastra moradores.
- **Morador**: só consulta.

## Cadastrar

1. Toque em {{Novo morador}} (ou {{Novo inquilino}}).
2. Preencha o **nome completo**. CPF, e-mail e celular são opcionais; com o e-mail, a pessoa pode ser convidada para o app.
3. Informe **Mora desde** e toque em {{Cadastrar}}.

## O inquilino saiu

O proprietário toca no inquilino e em {{Bloquear inquilino}}. O app pede confirmação, o vínculo termina no mesmo dia e o inquilino perde o acesso ao app. Em seguida aparece {{Cadastrar novo inquilino}}.

> Essa parte depende do condomínio ligar a função **Moradores da unidade**. Se não aparecer no seu app, fale com a administração.

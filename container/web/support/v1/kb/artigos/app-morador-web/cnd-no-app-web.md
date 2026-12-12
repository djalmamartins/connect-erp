---
codigo:
titulo: CND (certidão negativa de débitos) no app web
resumo: Como pedir pelo computador a certidão negativa de débitos da unidade para venda, aluguel ou financiamento, e por que ela não sai com conta vencida.
categoria: app-morador-web
rota:
menu: App do morador web > CND
icone: ribbon-outline
situacao: guia
relacionados: boletos-e-pix-no-app-web, pedir-a-cnd-pelo-app, conferir-uma-certidao-de-debitos
palavras: CND, certidão negativa, nada consta, débito, venda, financiamento, aluguel, quitação
rascunho: nao
---

```tela app-web-cnd
rota: /!/app/cnd
sessao: morador
legenda: CND da unidade
1: .app-main h1 | A certidão da unidade
2: text=Ver boletos >> nth=0 | Com débito, primeiro pague a conta vencida
3: text=Certidões emitidas | As certidões dos últimos 12 meses
```

## Como funciona

1. Clique em **CND** no menu.
2. Sem conta vencida, peça a certidão. A equipe da Connect confere e emite; a certidão em PDF aparece em **Certidões emitidas**.
3. Com conta vencida, a tela avisa **Há débito em aberto** e mostra quanto. A certidão não é emitida enquanto houver débito: pague pelo botão **Ver boletos** e peça de novo depois da baixa.

> Quem recebe a certidão pode conferir se ela é verdadeira no site, em [Conferir uma certidão](artigo:conferir-uma-certidao-de-debitos).

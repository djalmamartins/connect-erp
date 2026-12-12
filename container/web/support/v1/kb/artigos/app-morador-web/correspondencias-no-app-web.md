---
codigo:
titulo: Correspondências e encomendas no app web
resumo: Como ver pelo computador as encomendas e cartas que chegaram na portaria, quem retirou e quando.
categoria: app-morador-web
rota:
menu: App do morador web > Correspondências
icone: mail-outline
situacao: guia
relacionados: autorizar-entrada-no-app-web, correspondencias-no-app
palavras: encomenda, correspondência, carta, Correios, Mercado Livre, portaria, retirada
rascunho: nao
---

```tela app-web-encomendas
rota: /!/app/encomendas
sessao: morador
legenda: Encomendas na portaria
1: text=Aguardando retirada >> nth=0 | Chegou e ainda está na portaria
2: text=Retirada >> nth=-1 | Já retirada, com o dia e quem levou
```

## O que aparece

- A transportadora e o código de rastreio, **para quem** é e o **dia e a hora** em que chegou.
- **Aguardando retirada**: está na portaria. **Retirada**: já saiu, com o dia e o nome de quem levou.

> Encomenda nova também aparece no sino do Início.

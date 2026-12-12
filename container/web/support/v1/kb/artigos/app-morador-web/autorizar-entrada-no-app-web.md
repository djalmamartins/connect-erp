---
codigo:
titulo: Autorizar entrada no app web
resumo: Como avisar a portaria pelo computador que um visitante, prestador de serviço ou obra vai chegar, e cancelar o aviso.
categoria: app-morador-web
rota:
menu: App do morador web > Autorizar entrada
icone: shield-checkmark-outline
situacao: guia
relacionados: correspondencias-no-app-web, autorizar-entrada-no-app, chegou-visitante-ou-prestador
palavras: visitante, autorizar entrada, portaria, prestador, técnico, obra, liberar
rascunho: nao
---

```tela app-web-visitantes
rota: /!/app/visitantes
sessao: morador
legenda: Avisar a portaria
1: input[name=visitor_name] | Nome do visitante
2: input[name=expected_on] | Dia da visita
3: text=Avisar a portaria >> nth=-1 | Envia o aviso
4: text=Avisadas | As visitas avisadas, com Cancelar
```

## Avisar a portaria

1. Clique em **Autorizar entrada** no menu.
2. Digite o **nome do visitante** (ex.: "Técnico da internet"). CPF ou RG é opcional.
3. Escolha o **dia** e, para uma obra de vários dias, **até quando**. Escreva uma **observação** se ajudar ("chega à tarde").
4. Clique em {{Avisar a portaria}}. O porteiro vê o aviso no app da portaria.

## Cancelar

Em **Avisadas**, clique em {{Cancelar}} na visita.

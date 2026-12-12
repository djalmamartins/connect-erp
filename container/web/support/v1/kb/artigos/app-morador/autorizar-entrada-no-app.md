---
codigo:
titulo: Autorizar a entrada de visitante ou prestador
resumo: Como avisar a portaria pelo app que um visitante, um prestador de serviço ou uma obra vai chegar, e cancelar o aviso.
categoria: app-morador
rota:
menu: App do morador > Unidade > Autorizar entrada
icone: shield-checkmark-outline
situacao: guia
relacionados: correspondencias-no-app, moradores-da-unidade-no-app, chegou-visitante-ou-prestador
palavras: visitante, autorizar entrada, portaria, prestador, eletricista, obra, liberar, porteiro
rascunho: nao
---

Avise a portaria antes de quem vem: o porteiro vê o nome no app da portaria e libera mais rápido.

```tela app-morador-visitantes
app: morador
rota: /visitantes
legenda: Avisar a portaria
1: input >> nth=0 | Nome do visitante ou prestador
2: input >> nth=1 | Documento (opcional)
3: input >> nth=2 | Dia da visita
4: text=Avisar a portaria | Envia o aviso
```

## Avisar a portaria

1. Toque em **Unidade > Autorizar entrada**.
2. Digite o **nome** (por exemplo, "Marcos Pereira, eletricista"). O documento (RG ou CPF) é opcional, para a portaria conferir.
3. Informe o **dia** e, se a visita durar mais de um dia (uma obra, por exemplo), **até quando**.
4. Toque em {{Avisar a portaria}}. A visita aparece em **Visitas avisadas** como **Prevista**.

## Cancelar

Não vem mais? Toque em {{Cancelar}} na visita. A portaria deixa de ver o aviso.

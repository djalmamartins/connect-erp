---
codigo:
titulo: Visitantes, encomendas, veículos e pets
resumo: Como o morador avisa a portaria de um visitante ou prestador, vê as encomendas que chegaram e quem retirou, e confere os veículos e pets cadastrados da unidade.
categoria: app-morador
rota:
menu: App do morador > Unidade
icone: shield-checkmark-outline
situacao: guia
relacionados: resolva-facil-e-unidade, moradores-da-unidade-no-app, chegou-visitante-ou-prestador
palavras: visitante, autorizar entrada, portaria, prestador, encomenda, correspondência, entrega, veículo, carro, placa, pet, cachorro
rascunho: nao
---

## Autorizar entrada de visitante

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

1. Em **Unidade > Autorizar entrada**, digite o **nome**. Documento (RG ou CPF) é opcional, para a portaria conferir.
2. Informe o **dia** e, se a visita durar mais de um dia (uma obra, por exemplo), **até quando**.
3. Toque em {{Avisar a portaria}}. A visita aparece em **Visitas avisadas** como **Prevista**. Dá para {{Cancelar}}.

## Encomendas

Quando o porteiro registra uma encomenda, ela aparece em **Unidade > Correspondências** como **Aguardando retirada**, e você recebe uma notificação.

```tela app-morador-encomendas
app: morador
rota: /encomendas
legenda: Encomendas na portaria
1: text=Mercado Livre >> nth=0 | Transportadora, para quem é e quando chegou
```

Depois da retirada, a encomenda fica como **Retirada**, com o dia e o nome de quem levou.

## Veículos e pets

Em **Unidade > Veículos** e **Unidade > Pets** ficam os carros, motos e animais cadastrados da unidade. Algo errado ou faltando? Peça a correção à administração pelo [Chamado](artigo:abrir-chamado-ou-ocorrencia-no-app).

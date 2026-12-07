---
codigo:
titulo: Visitas da quinzena e vistoria pelo Meu Dia
resumo: Como acompanhar as visitas da quinzena a todos os prédios, agendar as que faltam, abrir o painel da visita antes de entrar no prédio e fazer a vistoria item por item, com foto, pelo app Meu Dia.
categoria: app-meu-dia
rota:
menu: App Meu Dia > Visitas
icone: clipboard-outline
situacao: guia
relacionados: o-meu-dia-no-celular, app-meu-dia
palavras: visita, quinzena, vistoria, em andamento, resolvido, equipe, check-in, checklist de chegada, conforme, com problema, foto, chamado, agendar visitas
rascunho: nao
---

## Visitas da quinzena

```tela app-meu-dia-visitas
app: meu-dia
rota: /visitas
legenda: Visitas da quinzena
1: text=50% visitados | Quantos prédios já foram visitados
2: text=Falta marcar | Cada prédio com a visita marcada ou o que falta
3: [aria-label="Agendar os que faltam"] | Escolhe quem vai e quantas por dia
```

1. Na tela Hoje, toque no bloco **Visitas**, em Também hoje.
2. O anel mostra quantos prédios já foram visitados e quantos faltam. Cada prédio aparece com um selo: a visita marcada (por exemplo, "Hoje 14:00" e quem vai), **Visitado** ou **Falta marcar**.
3. Na barra de baixo, toque em {{Agendar}}, escolha **quem vai** e quantas **visitas por dia** e toque em {{Agendar}} de novo. As visitas entram no Meu Dia.

## Painel da visita

```tela app-meu-dia-painel
app: meu-dia
rota: /visita/13
legenda: Painel da visita
1: text=O que acompanhar | Chamados, vencimentos e pendências do prédio
2: text=Como chegar | Abre o mapa
3: text=Checklist de chegada | O que fazer ao chegar
```

Antes de entrar no prédio, toque na visita da agenda e escolha {{Painel da visita}} (ou toque no prédio, nas Visitas da quinzena). Ele mostra os chamados abertos, os documentos que vencem e as pendências da última vistoria. Siga o **checklist de chegada** e toque em {{Iniciar vistoria}}: o app faz o check-in com a localização do celular.

## A vistoria

```tela app-meu-dia-vistoria
app: meu-dia
rota: /vistoria/42
legenda: Vistoria item por item
1: text=4 de 8 itens respondidos | Progresso da vistoria
2: text="Conforme" >> nth=0 | Resposta de cada item
3: text=O que está errado | Descreva o problema
```

1. Em cada item, toque na situação, as mesmas do quadro do ERP: **Conforme**, **Com problema**, **Em andamento**, **Resolvido** ou **Não se aplica**.
2. Com problema, escreva **o que está errado** e tire a **foto** quando o item pedir.
3. Embaixo do nome do item aparece quem cuida dele, o **resolver até** e o dia no **Meu Dia**. A equipe de cada item é escolhida na ficha do item, no ERP.
4. No fim, escreva um resumo, se quiser, e toque em {{Concluir vistoria}}.

Depois de concluída, os problemas continuam na vistoria: abra de novo, filtre **Problemas em aberto** e troque para **Em andamento** ou **Resolvido**. Quando o último fica resolvido, o chamado "Pendências da vistoria" fecha sozinho.

> Achou algo para resolver? No painel, {{＋ Abrir chamado com foto no SAC}} abre o chamado na hora. Se a vistoria não puder ser feita, toque em {{Não dá para fazer a vistoria}} e diga o motivo.

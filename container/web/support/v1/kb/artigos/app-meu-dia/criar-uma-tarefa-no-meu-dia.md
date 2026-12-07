---
codigo:
titulo: Criar uma tarefa ou compromisso no Meu Dia
resumo: Como criar uma tarefa, reunião, atendimento, prazo ou visita pela aba Nova tarefa do app Meu Dia, escolher se ela se repete (todo dia, de 15 em 15 ou de 30 em 30 dias) e para quem ela vai.
categoria: app-meu-dia
rota:
menu: App Meu Dia > Nova tarefa
icone: add-circle-outline
situacao: guia
relacionados: o-meu-dia-no-celular, semana-e-contas-no-meu-dia
palavras: nova tarefa, compromisso, reunião, atendimento, prazo, visita, repetir, todo dia, 15 em 15, 30 em 30, para quem
rascunho: nao
---

```tela app-meu-dia-nova
app: meu-dia
rota: /nova
legenda: Nova tarefa
1: input >> nth=0 | O que fazer
2: [aria-label="Tarefa"] | Tipo do compromisso
3: text="Amanhã" >> nth=0 | Quando: o dia e a hora
4: [aria-label="Não repetir"] | Se a tarefa se repete
5: text=Salvar para | Salva e diz para quando
```

## Passo a passo

1. Toque na aba **Nova tarefa**.
2. Escreva **o que fazer** ("Ligar para o síndico do Mirante da Pampulha").
3. Escolha o **tipo** nos ícones: Tarefa, Compromisso, Atendimento, Prazo ou Visita.
4. Em **Quando**, toque em **Hoje**, **Amanhã**, no dia da semana que vem ou em **Outro dia** para digitar a data. Escreva a hora em que começa e, se quiser, a hora em que termina.
5. Em **Para quem**, toque na sua foto ou na de outra pessoa da equipe, se tiver essa permissão.
6. Em **Repetir**, escolha **Não**, **Todo dia**, **15 em 15** ou **30 em 30** dias. A repetição conta a partir do dia de início. Se quiser, informe até quando repete.
7. Para escrever mais, toque em **Detalhes**.
8. Toque no botão de baixo, que diz para quando vai (por exemplo, {{Salvar para amanhã, 09:00}}). A tarefa entra no Meu Dia de quem vai fazer. {{Limpar}}, no topo, apaga o que foi preenchido.

> Para parar uma tarefa que se repete, toque nela na agenda e escolha {{Parar de repetir}}. As que já passaram continuam no histórico.

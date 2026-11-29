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
2: text="Tarefa" | Tipo do compromisso
3: text="Não repetir" | Se a tarefa se repete
4: text="Amanhã" >> nth=0 | Atalhos para o dia
```

## Passo a passo

1. Toque na aba **Nova tarefa**.
2. Escreva **o que fazer** ("Ligar para o síndico do Mirante da Pampulha").
3. Escolha o **tipo**: Tarefa, Compromisso, Atendimento, Prazo ou Visita.
4. Em **Repetir**, escolha **Não repetir**, **Todo dia**, **De 15 em 15 dias** ou **De 30 em 30 dias**. A repetição conta a partir do dia de início. Se quiser, informe até quando repete.
5. Escolha o **dia** (ou os atalhos **Hoje**, **Amanhã** e **Daqui a 1 semana**) e o horário.
6. Em **Para quem**, escolha você ou outra pessoa da equipe, se tiver essa permissão.
7. Toque em {{Salvar tarefa}}. Ela entra no Meu Dia de quem vai fazer.

> Para parar uma tarefa que se repete, toque nela na agenda e escolha {{Parar de repetir}}. As que já passaram continuam no histórico.

---
codigo:
titulo: O seu dia no app Meu Dia
resumo: Como a equipe da Connect usa a tela Hoje do app Meu Dia: a faixa de dias, as tarefas atrasadas em vermelho, o progresso do dia, a agenda e o menu de cada compromisso para concluir, cancelar ou adiar.
categoria: app-meu-dia
rota:
menu: App Meu Dia > Hoje
icone: calendar-outline
situacao: guia
relacionados: criar-uma-tarefa-no-meu-dia, semana-e-contas-no-meu-dia, visitas-e-vistorias-no-meu-dia, app-meu-dia
palavras: meu dia, hoje, agenda, atrasada, concluir, cancelar, adiar, compromisso, tarefa, lembrete, equipe
rascunho: nao
---

O **Meu Dia** é o app da equipe da Connect com a agenda de cada pessoa: compromissos, chamados com prazo, visitas aos prédios e contas a pagar. O login é o **mesmo do ERP**.

```tela app-meu-dia-hoje
app: meu-dia
rota: /
legenda: Tela Hoje
1: [aria-label*="30/11"] >> nth=0 | Faixa de dias: toque para ver outro dia
2: text=1 tarefa atrasada | Atrasadas ficam aqui até serem fechadas
3: text=1 de 5 feitos | Progresso do dia
4: text=Agenda do dia | Os compromissos, por horário
```

## Passo a passo

1. Entre com o **e-mail ou CPF** e a **senha** do ERP (e o código de dois fatores, se pedir).
2. A tela **Hoje** mostra o dia de hoje. Toque em outro dia na faixa de cima para ver a agenda dele; o botão {{Hoje}} volta.
3. Confira o quadro vermelho das **tarefas atrasadas**. O que ficou para trás continua aparecendo todo dia até alguém fechar.
4. Toque num compromisso da agenda para abrir o menu dele.

## O menu do compromisso

```tela app-meu-dia-menu
app: meu-dia
rota: /
antes: clicar [aria-label^="09:30, Visita de rotina"]
legenda: Menu de um compromisso
1: text="Concluir" | Marca como feito
2: text=Adiar ou mudar o horário | Leva para outro dia ou hora
3: text=Painel da visita | Só nas visitas a um prédio
```

- {{Concluir}} marca como feito, e {{Cancelar}} tira da agenda.
- {{Adiar ou mudar o horário}} abre a tela **Adiar**, com os atalhos **Hoje**, **Amanhã** e **Daqui a 1 semana**.
- {{Repetir em outro dia}} cria uma cópia em outra data.
- Na tarefa que se repete, {{Parar de repetir}} acaba com as próximas.

> Um chamado com prazo no dia aparece em **Prazos de chamados neste dia**. Toque nele para abrir no app do SAC ou marcar um horário para atender.

## Conta e lembretes

Em **Conta**, quem pode ver a equipe escolhe em **Ver o dia de** a pessoa cujo dia quer acompanhar. Os **lembretes neste celular** avisam 15 minutos antes de cada compromisso e mandam um resumo às 7h com as atrasadas. {{Sair}} desliga o app neste celular.

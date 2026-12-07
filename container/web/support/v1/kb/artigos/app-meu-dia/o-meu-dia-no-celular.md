---
codigo:
titulo: O seu dia no app Meu Dia
resumo: Como a equipe da Connect usa a tela Hoje do app Meu Dia: a faixa de dias, o cartão azul com o andamento e o próximo compromisso, as atrasadas em vermelho, a agenda com a linha do agora, os blocos Também hoje e o menu de cada compromisso.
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
2: [aria-label*="de 5 feitos"] | Quantos já foram feitos e o próximo
3: text=1 atrasada | Atrasadas ficam aqui até serem fechadas
4: text="Agenda" | Os compromissos, por horário
```

## Passo a passo

1. Entre com o **e-mail ou CPF** e a **senha** do ERP (e o código de dois fatores, se pedir).
2. A tela **Hoje** abre com "Bom dia" e o seu nome. Toque em outro dia na faixa de cima para ver a agenda dele; o botão {{Hoje}} volta. A sua foto, no canto, abre a **Conta**.
3. O **cartão azul** mostra quantos compromissos do dia já foram feitos (por exemplo, 2 de 5) e qual é o próximo, com quanto tempo falta.
4. Confira o quadro vermelho das **atrasadas**: uma linha para cada uma, com quem está com ela e há quantos dias. O que ficou para trás continua aparecendo todo dia até alguém fechar.
5. Na **Agenda**, a linha dourada marca a hora de agora. O círculo à direita fica verde quando o compromisso foi feito. Toque num compromisso para abrir o menu dele.

## Também hoje

Embaixo da agenda, o resto do dia aparece em blocos: **contas**, **rotinas**, **vistorias**, **manutenções**, **chamados** (com prazo, para agendar, aguardando o cliente e sem responsável), **na equipe** (quem tem atrasadas, para o Gerente) e **vencimentos** dos condomínios. Cada bloco mostra quantos são e um resumo. Toque nele para abrir a lista logo abaixo; toque de novo para fechar. O bloco **Visitas** abre as visitas da quinzena.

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

> Um chamado com prazo no dia fica no bloco **chamados**, em **Prazo neste dia**. Toque nele para abrir no app do SAC ou marcar um horário para atender.

## Conta e lembretes

Em **Conta**, o cartão azul mostra a sua foto, o e-mail e o seu papel. Quem pode ver a equipe toca na foto de uma pessoa em **Ver o dia de** para acompanhar o dia dela. Na lista:

- **Lembretes neste celular** avisam 15 minutos antes de cada compromisso e mandam um resumo às 7h com as atrasadas.
- **Abrir com Face ID** (ou digital) pede o rosto ao abrir o app e ao voltar depois de 5 minutos fora. Na trava aparecem "Olá de novo", o seu nome e o botão {{Abrir com Face ID}}; {{Entrar com e-mail e senha}} sai e pede o login de novo.
- **Abrir o SAC** abre a fila no app do SAC, para quem atende chamados.

{{Sair deste aparelho}} desliga o app neste celular.

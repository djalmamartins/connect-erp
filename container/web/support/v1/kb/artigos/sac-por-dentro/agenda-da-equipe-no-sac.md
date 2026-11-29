---
codigo:
titulo: A agenda da equipe no SAC
resumo: Como usar a Agenda do Moves SAC para ver o mês da equipe, filtrar por tipo, status e responsável e marcar reuniões, atendimentos, tarefas e prazos, que também aparecem no Meu Dia de cada pessoa.
categoria: sac-por-dentro
rota:
menu: Moves SAC > Atendimento > Agenda da equipe
icone: calendar-outline
situacao: funciona
relacionados: o-meu-dia-no-celular, criar-uma-tarefa-no-meu-dia
palavras: agenda, equipe, calendário, reunião, atendimento, tarefa, prazo, evento, responsável
rascunho: nao
---

```tela sac-agenda
rota: /!/helpdesk/agenda
legenda: Agenda da equipe
1: label:has-text("Tipo") select | Reunião, Atendimento, Tarefa ou Prazo
2: label:has-text("Responsável") select >> nth=0 | De quem é o compromisso
3: .studio-page-actions >> text=Novo evento | Marca um compromisso
```

## Passo a passo

1. Em **Atendimento**, abra **Agenda da equipe**. O calendário mostra o mês.
2. Filtre por **tipo**, **status** (Agendado, Concluído ou Cancelado) e **responsável** e clique em {{Aplicar}}.
3. Para marcar, clique em {{Novo evento}}. Preencha **título**, **descrição**, **início**, **fim**, **tipo**, **status** e **responsável** e clique em {{Salvar evento}}.
4. Clique num evento do calendário para mudar ou {{Excluir}}.

> O que é marcado aqui entra no **Meu Dia** do responsável, no celular e no ERP.

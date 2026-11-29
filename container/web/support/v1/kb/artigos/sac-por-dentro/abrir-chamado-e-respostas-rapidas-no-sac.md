---
codigo:
titulo: Abrir um chamado e cadastrar respostas rápidas no SAC
resumo: Como a equipe registra um chamado novo no Moves SAC em nome de um morador ou síndico, com condomínio, unidade, área e prioridade, e como cadastrar as respostas rápidas que toda a equipe usa no computador e no app do SAC.
categoria: sac-por-dentro
rota:
menu: Moves SAC > Fila de chamados > Novo chamado
icone: add-circle-outline
situacao: funciona
relacionados: fila-de-chamados-do-sac, atender-um-chamado-no-sac, abrir-um-chamado-pelo-app-do-sac
palavras: novo chamado, abrir chamado, solicitante, condomínio, unidade, área, prioridade, resposta rápida, modelo de resposta
rascunho: nao
---

## Novo chamado

```tela sac-novo-chamado
rota: /!/helpdesk/tickets
antes: clicar .studio-page-actions >> text=Novo chamado
legenda: Novo chamado
altura: janela
1: #ticket-create-modal input[name=subject] | Assunto
2: #ticket-create-modal .moves-editor-host | O que a pessoa pediu
3: #ticket-create-modal button.primary | Botão {{Criar chamado}}
```

1. Na **Fila de chamados**, clique em {{Novo chamado}}.
2. Escreva o **assunto** e a **mensagem** com o que a pessoa pediu.
3. Informe o **solicitante**, com **e-mail** e **telefone**.
4. Escolha o **responsável**, o **condomínio** e a **unidade** (ou **Sem unidade**, para área comum), a **área** (Geral, Técnico ou Financeiro) e a **prioridade**.
5. Clique em {{Criar chamado}}. O protocolo SAC é gerado na hora.

## Respostas rápidas

1. Na fila, clique em {{Respostas rápidas}}.
2. Dê um **título** e escreva a **mensagem**.
3. Clique em {{Salvar resposta rápida}}.

A resposta aparece em **Inserir resposta rápida…** na tela de atendimento e no botão **Resposta rápida** do app do SAC.

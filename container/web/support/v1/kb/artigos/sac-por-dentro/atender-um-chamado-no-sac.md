---
codigo:
titulo: Atender um chamado no SAC
resumo: Como responder a quem pediu, escrever nota interna, usar resposta rápida e artigo da Central de Ajuda, anexar arquivos, mudar status, categoria, prioridade, responsável e equipe, e resolver o chamado na tela Atendimento do Moves SAC.
categoria: sac-por-dentro
rota:
menu: Moves SAC > Fila de chamados > Atendimento
icone: chatbubbles-outline
situacao: funciona
relacionados: fila-de-chamados-do-sac, abrir-chamado-e-respostas-rapidas-no-sac, atender-um-chamado-pelo-celular
palavras: responder, nota interna, resposta rápida, artigo, anexo, status, prioridade, responsável, equipe, tags, resolver, tempo
rascunho: nao
---

```tela sac-atendimento
rota: /!/helpdesk/tickets?ticket=1
legenda: Tela Atendimento
altura: janela
1: .studio-ticket-thread | O pedido e a conversa
2: .studio-ticket-timer | Tempo dedicado
3: .studio-ticket-kb | Artigos da Central para mandar
4: .studio-ticket-inspector | Propriedades do chamado
```

## Responder

1. Na fila, clique no chamado. A tela **Atendimento** mostra o pedido, a conversa e, à direita, as propriedades.
2. Escolha **Responder** (vai para quem pediu) ou **Nota interna** (só a equipe vê).
3. Se quiser, comece por **Inserir resposta rápida…** ou clique num **artigo da Central** sugerido para mandar o link do passo a passo.
4. Escreva, junte arquivos em {{Escolher arquivos}} e clique em {{Enviar resposta}}. {{Enviar e continuar}} manda e deixa a tela aberta para seguir.
5. Marque **Resolver após enviar** quando a resposta encerra o assunto.

> O relógio ao lado de **Nota interna** conta o **tempo dedicado** ao chamado enquanto a tela está aberta.

## Propriedades

Em **Propriedades do chamado**, mude **Status**, **Categoria**, **Prioridade**, **Responsável**, **Equipe** e **Tags**, e clique em {{Salvar alterações}}. Quem passa a ser responsável recebe o aviso no app do SAC.

Em **Detalhes do chamado** ficam o solicitante, o condomínio, a unidade e a origem. Para encerrar sem responder, escreva a resolução e clique em {{Resolver chamado}}.

>! A nota interna nunca chega ao morador. Prioridade, categoria e tags também não aparecem para ele.

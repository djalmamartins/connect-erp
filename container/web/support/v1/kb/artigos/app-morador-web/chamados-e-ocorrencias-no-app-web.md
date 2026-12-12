---
codigo:
titulo: Chamados e ocorrências no app web
resumo: Como abrir pelo computador um chamado (pedido ou dúvida) ou uma ocorrência (problema no condomínio), acompanhar e responder a administração.
categoria: app-morador-web
rota:
menu: App do morador web > Chamados
icone: chatbubbles-outline
situacao: guia
relacionados: abrir-um-chamado-pelo-app, registrar-uma-ocorrencia-pelo-app, acompanhar-um-chamado-pelo-protocolo
palavras: chamado, ocorrência, protocolo, SAC, OCO, barulho, vazamento, pedido, dúvida, responder, acompanhar
rascunho: nao
---

```tela app-web-chamados
rota: /!/app/ocorrencias
sessao: morador
legenda: Chamados e ocorrências
1: text=O que você quer registrar? | Chamado ou Ocorrência
2: input[name=subject] | Assunto
3: textarea >> nth=0 | Descreva com detalhes
4: text=Meus registros | Os que você abriu, com a situação
```

## Abrir

1. Clique em **Chamados** no menu (ou em **Chamado** / **Ocorrência** no Resolva fácil).
2. Escolha **Chamado** (pedido ou dúvida, protocolo **SAC**) ou **Ocorrência** (barulho, vazamento, dano, protocolo **OCO**).
3. Preencha o **assunto**, a **descrição**, a **data** (na ocorrência) e a **urgência**, e clique em {{Enviar}}.

## Acompanhar e responder

Em **Meus registros**, filtre por **Todos**, **Chamados** ou **Ocorrências** e clique no registro para abrir a conversa. Escreva a resposta embaixo e envie. Cada resposta da administração aparece no sino.

- **Aguardando você**: a administração espera a sua resposta.
- **Resolvido** e **Fechado**: terminou. Para continuar o assunto, abra outro.

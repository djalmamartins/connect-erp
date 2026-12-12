---
codigo:
titulo: Consultar e responder os seus chamados
resumo: Onde o morador acompanha os chamados e ocorrências que abriu, lê as respostas da administração e responde pelo app.
categoria: app-morador
rota:
menu: App do morador > Unidade > Consultar chamados
icone: chatbubbles-outline
situacao: guia
relacionados: abrir-um-chamado-pelo-app, registrar-uma-ocorrencia-pelo-app, acompanhar-um-chamado-pelo-protocolo
palavras: consultar chamado, acompanhar, responder, protocolo, resposta, situação, resolvido, fechado
rascunho: nao
---

Em **Unidade > Consultar chamados** fica a lista **Meus registros**, com os chamados e as ocorrências. Filtre por **Todos**, **Chamados** ou **Ocorrências**.

```tela app-morador-meus-registros
app: morador
rota: /chamados
legenda: Meus registros
1: text=Novo chamado | Abre um chamado novo
2: text=Nova ocorrência | Registra uma ocorrência
3: text=Vazamento no teto da garagem | Toque para abrir a conversa
```

## Ler e responder

```tela app-morador-conversa
app: morador
rota: /chamados/611
legenda: Conversa do chamado
1: textarea >> nth=0 | Escreva a sua resposta
2: text=Enviar resposta | Envia para a administração
```

1. Toque no chamado. As suas mensagens ficam à direita, em verde, e as da administração à esquerda.
2. Escreva a resposta e toque em {{Enviar resposta}}.

Cada resposta da administração aparece também no sino do **Início**.

## Situações

- **Em atendimento**: a equipe está cuidando.
- **Aguardando você**: a administração espera uma resposta sua.
- **Resolvido** e **Fechado**: o chamado terminou. Chamado fechado não aceita mensagem; para continuar o assunto, abra outro.

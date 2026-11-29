---
codigo:
titulo: Abrir um chamado ou registrar uma ocorrência pelo app
resumo: Como o morador pede ajuda à administração (chamado SAC) ou avisa um problema no condomínio (ocorrência OCO) pelo app, e como acompanha a conversa e responde em Consultar chamados.
categoria: app-morador
rota:
menu: App do morador > Resolva fácil > Chamado
icone: chatbubbles-outline
situacao: guia
relacionados: resolva-facil-e-unidade, acompanhar-um-chamado-pelo-protocolo, abrir-um-chamado-pelo-site
palavras: chamado, ocorrência, protocolo, SAC, OCO, reclamação, barulho, vazamento, pedido, dúvida, acompanhar, responder
rascunho: nao
---

O app tem dois jeitos de falar com a administração:

- **Chamado**: um pedido ou uma dúvida (2ª via, cópia de ata, mudança de cadastro). O protocolo começa com **SAC**.
- **Ocorrência**: um problema no condomínio (barulho, vazamento, lâmpada queimada, algo quebrado). O protocolo começa com **OCO**.

Os dois caem no SAC da Connect e são respondidos dentro do próprio app.

## Abrir

```tela app-morador-novo-chamado
app: morador
rota: /chamados/novo
legenda: Abrir chamado
1: input >> nth=0 | Assunto curto
2: textarea >> nth=0 | Conte com detalhes
3: text=Média | Urgência: Baixa, Média ou Alta
4: [role=button]:has-text("Abrir chamado") >> nth=-1 | Botão {{Abrir chamado}}
```

1. Em **Resolva fácil**, toque em **Chamado** (ou **Ocorrência**).
2. Escreva o **assunto** e a **descrição**. Na ocorrência, informe também **quando aconteceu**.
3. Escolha a **urgência** e toque em {{Abrir chamado}} (ou {{Registrar ocorrência}}).
4. O protocolo aparece na hora, por exemplo **SAC202611290004**.

## Acompanhar e responder

Em **Unidade > Consultar chamados** fica a lista **Meus registros**. Filtre por **Todos**, **Chamados** ou **Ocorrências**.

```tela app-morador-meus-registros
app: morador
rota: /chamados
legenda: Meus registros
1: text=Novo chamado | Abre um chamado novo
2: text=Nova ocorrência | Registra uma ocorrência
3: text=Vazamento no teto da garagem | Toque para abrir a conversa
```

```tela app-morador-conversa
app: morador
rota: /chamados/611
legenda: Conversa do chamado
1: textarea >> nth=0 | Escreva a sua resposta
2: text=Enviar resposta | Envia para a administração
```

As suas mensagens ficam à direita, em verde, e as da administração à esquerda. Cada resposta da administração aparece também no sino de notificações.

- **Aguardando você**: a administração espera uma resposta sua.
- **Resolvido** e **Fechado**: o chamado terminou. Chamado fechado não aceita mensagem; para continuar o assunto, abra outro.

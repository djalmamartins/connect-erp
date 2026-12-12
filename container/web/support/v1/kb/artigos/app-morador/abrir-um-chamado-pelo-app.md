---
codigo:
titulo: Abrir um chamado pelo app
resumo: Como o morador pede algo ou tira uma dúvida com a administração pelo celular (chamado SAC): 2ª via, cópia de ata, mudança de cadastro.
categoria: app-morador
rota:
menu: App do morador > Resolva fácil > Chamado
icone: chatbubbles-outline
situacao: guia
relacionados: registrar-uma-ocorrencia-pelo-app, consultar-chamados-no-app, abrir-um-chamado-pelo-site
palavras: chamado, protocolo, SAC, pedido, dúvida, administração, atendimento, ajuda
rascunho: nao
---

**Chamado** é um pedido ou uma dúvida para a administração: 2ª via, cópia de ata, mudança de cadastro. O protocolo começa com **SAC**. Para avisar um problema no prédio, use a [Ocorrência](artigo:registrar-uma-ocorrencia-pelo-app).

```tela app-morador-novo-chamado
app: morador
rota: /chamados/novo
legenda: Abrir chamado
1: input >> nth=0 | Assunto curto
2: textarea >> nth=0 | Conte com detalhes
3: text=Média | Urgência: Baixa, Média ou Alta
4: [role=button]:has-text("Abrir chamado") >> nth=-1 | Botão {{Abrir chamado}}
```

## Passo a passo

1. Toque em **Resolva fácil > Chamado**.
2. Escreva o **assunto** (ex.: "Dúvida sobre o boleto de dezembro") e conte com detalhes na **descrição**.
3. Escolha a **urgência** e toque em {{Abrir chamado}}.
4. O protocolo aparece na hora, por exemplo **SAC202612120004**. A resposta chega no app, em [Consultar chamados](artigo:consultar-chamados-no-app).

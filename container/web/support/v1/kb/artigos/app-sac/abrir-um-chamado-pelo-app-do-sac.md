---
codigo:
titulo: Abrir um chamado pelo app do SAC
resumo: Como a equipe registra no app Connect SAC um pedido que chegou por telefone, WhatsApp ou pessoalmente, escolhendo o condomínio, a unidade, quem pediu, o assunto, a prioridade e as fotos.
categoria: app-sac
rota:
menu: App do SAC > Novo
icone: add-circle-outline
situacao: guia
relacionados: a-fila-do-app-do-sac, atender-um-chamado-pelo-celular
palavras: novo chamado, abrir chamado, telefone, WhatsApp, presencial, quem pediu, unidade, área comum, prioridade, fotos
rascunho: nao
---

```tela app-sac-novo
app: sac
rota: /novo
legenda: Novo chamado
1: text=Escolha o condomínio | Condomínio
2: text="Telefone" >> nth=0 | Como o pedido chegou
3: input >> nth=0 | Quem pediu
4: input >> nth=3 | Assunto
```

## Passo a passo

1. Toque na aba **Novo**.
2. Escolha o **condomínio** e, se for de uma unidade, a **unidade**. Sem unidade, o chamado é da área comum.
3. Em **Como chegou**, escolha **Telefone**, **WhatsApp** ou **Presencial**.
4. Informe **quem pediu**, com o **telefone** ou o **e-mail** (um dos dois basta).
5. Escreva o **assunto** ("Vazamento no teto da garagem") e a **descrição** com o que a pessoa contou.
6. Junte até **5 fotos**, se tiver, e escolha a **prioridade**.
7. Toque em {{Abrir chamado}}. O app mostra o protocolo, e o chamado entra na fila e no Help Desk do ERP.

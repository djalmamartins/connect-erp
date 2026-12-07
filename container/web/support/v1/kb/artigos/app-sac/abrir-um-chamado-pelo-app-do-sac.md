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
2. No bloco **Onde**, escolha o **condomínio** e toque na **unidade** (ou em **Área comum**). Se a unidade não aparecer nos botões, toque em **todas** e busque.
3. No bloco **Quem pediu**, escolha como chegou: **Telefone**, **WhatsApp** ou **Presencial**.
4. Informe **quem pediu**, com o **telefone** ou o **e-mail** (um dos dois basta).
5. No bloco **O pedido**, escreva o **assunto** ("Vazamento no teto da garagem") e a **descrição** com o que a pessoa contou. Junte até **5 fotos**, se tiver.
6. Escolha a **prioridade** (a bolinha mostra a cor que o chamado terá na fila).
7. Na barra de baixo, deixe **Fica comigo** ligado para o chamado já ser seu, e toque em {{Abrir chamado}}. O app mostra o protocolo, e o chamado entra na fila e no Help Desk do ERP.

---
codigo:
titulo: Ver a prestação de contas pelo link do e-mail
resumo: Como o morador abre a prestação de contas do condomínio pelo link que chega por e-mail, sem login, vê o livro do mês com os documentos e baixa o PDF.
categoria: site-e-atendimento
rota:
menu: E-mail da prestação de contas > Ver
icone: document-text-outline
situacao: guia
relacionados: prestacao-de-contas-no-app, notificacoes-da-prestacao-de-contas
palavras: prestação de contas, balancete, link, e-mail, PDF, comprovante, nota fiscal, mês, morador
rascunho: nao
---

Todo mês, entre os dias 5 e 10, o morador recebe por e-mail o aviso da **prestação de contas** do mês anterior, com um link. O link abre a prestação **sem login**.

```tela site-prestacao-link
rota: /!/prestacao/611092d735551f44d0c715ba5ed33af5
sessao: nenhuma
legenda: A prestação de contas aberta pelo link do e-mail
1: :is(a,button):has-text("PDF") >> nth=0 | Baixar o PDF
```

## Passo a passo

1. Abra o e-mail **Prestação de contas** e clique no botão do e-mail.
2. A página mostra o livro do mês: receitas, despesas e o saldo, com a identidade da Connect.
3. Clique num lançamento com documento para ver o **comprovante**, a **conta** ou a **nota fiscal**.
4. Para guardar, clique em **Baixar PDF**.

> O mesmo conteúdo está no app do morador, em **Prestação de contas**, com os meses anteriores.

>! O link é pessoal do condomínio. Não publique em redes sociais nem em grupos abertos.

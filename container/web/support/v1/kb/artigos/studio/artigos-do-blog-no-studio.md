---
codigo:
titulo: Escrever e publicar um artigo no blog
resumo: Como escrever um artigo do blog do site da Connect no Moves Studio, com título, resumo, conteúdo, categoria, imagem de capa e vídeo, salvar como rascunho, agendar a data e publicar.
categoria: studio
rota:
menu: Moves Studio > Conteúdo > Artigos
icone: newspaper-outline
situacao: funciona
relacionados: painel-do-studio, paginas-do-site-no-studio, biblioteca-de-midia-do-studio
palavras: blog, artigo, post, publicar, rascunho, categoria, capa, vídeo, YouTube, agendar
rascunho: nao
---

```tela studio-artigos
rota: /!/studio/blog/home
legenda: Lista de artigos
1: a.studio-btn.primary:has-text("Novo artigo") | Botão {{Novo artigo}}
2: .studio-table-wrap | Artigos, com status e data
```

## Passo a passo

1. Em **Conteúdo**, abra **Artigos** e clique em {{Novo artigo}}.
2. Escreva o **título** (até 140 caracteres) e o **resumo** (até 300).
3. Escreva o **conteúdo** no editor. Para pôr imagem no meio do texto, clique em {{Inserir imagem da biblioteca}}.
4. Em **Classificação**, escolha a **categoria**.
5. Em **Imagem de capa**, envie um arquivo ou {{Escolher da biblioteca}}. Se tiver vídeo, cole o endereço do YouTube.
6. Em **Status e data**, escolha **Publicar em** (pode ser uma data futura).
7. Clique em {{Salvar rascunho}} para continuar depois ou em {{Publicar}}.

```tela studio-artigo-novo
rota: /!/studio/blog/post
legenda: Novo artigo
1: input[name=title] | Título
2: textarea[name=subtitle] | Resumo
3: text=Classificação | Categoria
4: text=Imagem de capa | Capa do artigo
```

> Para criar ou renomear categorias, clique em {{Categorias}} na lista de artigos.

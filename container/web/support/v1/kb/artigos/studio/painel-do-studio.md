---
codigo:
titulo: O painel do Studio
resumo: O que aparece no Dashboard do Moves Studio, o sistema do site da Connect: números de páginas, artigos, usuários e acessos, o resumo do atendimento, as ações rápidas, a busca e o sino de notificações.
categoria: studio
rota:
menu: Moves Studio > Dashboard
icone: grid-outline
situacao: funciona
relacionados: artigos-do-blog-no-studio, paginas-do-site-no-studio, central-de-notificacoes-do-studio, fila-de-chamados-do-sac
palavras: studio, painel, dashboard, site, acessos, atendimento, ações rápidas, busca, notificações
rascunho: nao
---

O **Moves Studio** é onde a equipe cuida do site da Connect: páginas, blog, banners, depoimentos, perguntas frequentes, mídia, propostas e configurações. Entra quem tem acesso ao Studio, com o mesmo login do ERP.

```tela studio-painel
rota: /!/studio/dash
legenda: Dashboard do Studio
1: a.studio-btn.primary:has-text("Novo artigo") | Escrever um artigo
2: text=Páginas vistas >> nth=0 | Números do site
3: #cx-support-title | Resumo do atendimento
4: #studio-global-search-input | Busca no Studio
```

## Passo a passo

1. Entre no Studio pelo alternador de ambientes do ERP.
2. No **Dashboard**, confira os números: **páginas**, **artigos** publicados, **usuários** online e **páginas vistas** nos últimos dias.
3. Em **Atendimento**, veja os chamados novos, os de SLA vencido e os que aguardam o cliente. {{Fila do SAC}} abre o Moves SAC.
4. Use as **ações rápidas** para escrever um artigo, abrir o ERP ou ver os relatórios.

> A busca no alto procura páginas, artigos, categorias e usuários. O sino mostra as notificações do sistema.

---
codigo:
titulo: Páginas do site no Studio
resumo: Como criar uma página no Studio e abri-la no site, e como editar a Política de Privacidade e os Termos de Uso sem perder o registro do que cada morador aceitou.
categoria: configuracoes
rota: /studio/pages
menu: Studio > Conteúdo > Páginas do site
icone: document-text-outline
situacao: guia
relacionados: configuracao-geral-do-sistema, propostas-do-site, dados-pessoais
palavras: página, site, política de privacidade, termos de uso, LGPD, aceite, versão, quem somos, institucional, endereço
manual: sim
rascunho: nao
---

Em [[Studio > Conteúdo > Páginas do site]] ficam as páginas fixas do site, como **Política de Privacidade**, **Termos de Uso** ou uma página **Quem somos**. A página publicada abre no site, no endereço mostrado na coluna **Endereço** (por exemplo `www.connectcondominios.com.br/quem-somos`).

```tela studio-paginas-config
rota: /!/studio/pages
legenda: Páginas do site no Studio
```

## Criar uma página

1. Clique em {{Nova página}}.
2. Escreva o **título**. O **endereço amigável** é gerado pelo título; embaixo do campo aparece o endereço completo no site.
3. Escreva o conteúdo. Se quiser, escolha uma imagem de capa.
4. Clique em {{Publicar}}. Com {{Salvar rascunho}} a página fica guardada, mas não aparece no site.

>! Alguns endereços já são do sistema (`artigos`, `suporte`, `solicite-sua-proposta`, `erp`, `app`, `studio` e outros). O Studio avisa e pede outro endereço, porque nesses a página não abriria.

## Abrir a página no site

Na lista, o ícone de abrir (seta para fora) leva à página **no site, em uma aba nova**. Dentro da página, o botão {{Ver no site}} faz o mesmo. Em rascunho o ícone fica apagado: publique primeiro.

## Política de Privacidade e Termos de Uso

O texto que aparece no site em `/politica-de-privacidade` e `/termos-de-uso` é o desta tela. Elas têm cuidados próprios, porque cada morador aceita uma versão delas no aplicativo e cada pedido de proposta registra a versão aceita:

- O endereço é fixo e as duas não podem ser excluídas.
- O quadro **Versão do texto** mostra a versão em vigor (por exemplo 20/11/2026).
- Para corrigir uma palavra ou a formatação, só salve: a versão continua a mesma e ninguém precisa aceitar de novo.
- Para uma **mudança importante** (dado novo, finalidade nova, novo fornecedor, novo prazo), marque **Mudança importante** antes de salvar. A versão passa a ser a data de hoje e todos os moradores aceitam de novo na próxima entrada do aplicativo.
- Todo texto salvo fica guardado no histórico, com a data e quem salvou, para provar o que estava no ar quando alguém aceitou.

Algumas marcações são trocadas no site pelos dados de [[Studio > Configurações]]: `{{empresa}}` (nome da administradora), `{{identificacao}}` (razão social, CNPJ, endereço e encarregado de dados) e `{{cookies-opcionais}}` (os cookies opcionais ligados no site). Um link para `#cookies` reabre o quadro de cookies.

>! Os textos de 20/11/2026 são um rascunho técnico. Antes de mudar o sentido de uma cláusula, passe pelo advogado. Se a política ou os termos ficarem em rascunho, o site volta a mostrar o texto padrão de 20/11/2026.

> O texto antigo que estava no Studio antes de 29/11/2026 continua guardado como rascunho, com o nome terminado em "(texto antigo do Studio)". Pode apagar quando não precisar mais.

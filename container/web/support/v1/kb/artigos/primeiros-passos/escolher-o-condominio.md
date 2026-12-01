---
codigo:
titulo: Escolher o condomínio em que você vai trabalhar
resumo: O seletor de condomínio na barra superior define de qual condomínio são as telas, listas e relatórios. Veja como trocar e como voltar à visão de todos.
categoria: primeiros-passos
rota: /dashboard
menu:
icone: business-outline
situacao: guia
relacionados: entrar-no-sistema, encontrar-uma-tela, dashboard
palavras: condomínio, trocar condomínio, pesquisar condomínio, procurar condomínio, todos os condomínios, contexto, barra superior
manual: sim
rascunho: nao
---

A Connect administra vários condomínios. Para você não misturar dados de um com os de outro, o sistema trabalha sempre **no condomínio escolhido na barra superior**.

## Onde fica

No alto de qualquer tela, ao lado do título, fica o campo **Condomínio**.

```tela condominio-seletor
rota: /dashboard
condominio: residencial-jardim-das-acacias
legenda: Seletor de condomínio na barra superior
1: .erp-condo-switch | Condomínio em que você está trabalhando
2: main h1 | A tela mostra os dados só desse condomínio
```

## Como trocar de condomínio

1. Clique no campo **Condomínio**. Abre uma lista com a barra **Pesquisar condomínio** em cima.
2. Digite parte do nome, por exemplo `belas`. A lista filtra enquanto você digita, sem precisar de acento nem de maiúscula.
3. Clique no condomínio. Só aparecem os condomínios vinculados à sua conta.
4. A tela recarrega com os dados do condomínio escolhido. O nome dele também aparece no endereço da página, então você pode salvar o link nos favoritos.

> Pelo teclado: com a lista aberta, use as setas para descer e subir, **Enter** para escolher e **Esc** para limpar a pesquisa ou fechar a lista.

```tela condominio-pesquisa
rota: /dashboard
condominio: residencial-jardim-das-acacias
antes: clicar .erp-condo-switch__button
antes: preencher .erp-condo-picker__search input => pa
legenda: Lista de condomínios com a pesquisa
1: .erp-condo-picker__search | Digite parte do nome do condomínio
2: .erp-condo-picker__list | Clique no condomínio para trocar
```

> O sistema lembra o último condomínio escolhido. Ao entrar de novo, você continua de onde parou.

## Ver todos os condomínios

Escolha **Todos os condomínios** no mesmo campo. O [Dashboard](artigo:dashboard) passa a mostrar o resumo da carteira inteira.

Algumas telas só funcionam com um condomínio escolhido, como cadastrar uma unidade ou emitir uma fatura. Nesse caso o sistema mostra o aviso **Escolha um condomínio** e espera você selecionar um na barra superior.

>! Antes de gravar, confira o nome do condomínio na barra superior. Tudo o que você cadastrar entra no condomínio que estiver selecionado.

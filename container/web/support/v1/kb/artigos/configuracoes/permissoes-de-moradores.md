---
codigo: AP-153
titulo: Configurar permissões de Moradores
resumo: Ligar ou desligar cada função do aplicativo do morador no condomínio: boletos, reservas, ocorrências, comunicados, documentos, encomendas, visitantes e mais.
categoria: configuracoes
rota: /configuracoes/permissoes-de-moradores
menu: Configurações > Acesso > Permissões de Moradores
icone: options-outline
situacao: funciona
relacionados: criacao-de-usuarios-para-moradores, aplicativo-do-morador
palavras: permissões de moradores, portal do morador, funções, AP-153
rascunho: nao
---

## Para que serve

Define o que o portal do morador mostra em cada condomínio. **Tudo começa ligado**: o morador vê todas as funções até alguém desligar aqui.

## Onde fica

No menu lateral, abra [[Configurações > Acesso > Permissões de Moradores]].

```tela permissoes-de-moradores
rota: /configuracoes/permissoes-de-moradores
condominio: residencial-jardim-das-acacias
legenda: Tela Permissões de Moradores
1: menu | Permissões de Moradores no menu lateral
2: [data-portal-all="1"] | Ligar todas ou desligar todas de uma vez
3: main [data-erp-access] .erp-table-wrap | Funções do portal do morador
```

>! A configuração é de **um condomínio**. Escolha o condomínio na barra superior.

## Como usar

1. Marque a caixa da função para **ligar** ou desmarque para **desligar**. A mudança vale na hora.
2. Para mudar todas de uma vez, use {{Ligar todas}} ou {{Desligar todas}}. Desligar todas pede confirmação, e dá para ligar de novo depois.
3. A coluna **Alterado em** mostra a última mudança.

As funções são: Boletos e segunda via, Reservas de áreas comuns, Ocorrências, Comunicados, Documentos do condomínio, Prestação de contas, Encomendas, Visitantes, Assembleias e Moradores da unidade. Elas aparecem no aplicativo do morador (app.connect.lab).

>> Tudo sobre o [Aplicativo do morador](artigo:aplicativo-do-morador)

## Quem pode usar

Ver exige **erp.access_admin.view**; ligar e desligar, **erp.access_admin.manage**. Cada mudança fica na auditoria com o antes e o depois.

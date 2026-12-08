---
codigo: AP-046
titulo: Relatório de consumo por unidade
resumo: Consumo de cada unidade mês a mês, por relógio, com a leitura anterior, a atual, o consumo e o valor.
categoria: relatorios
rota: /relatorios/consumo-unidade
menu: Relatórios > Financeiros > Consumo (Unidade)
icone: document-text-outline
situacao: funciona
relacionados: consumo-geral, relatorio-de-acordos, taxas-de-acordos, relatorio-de-centros-de-custo
palavras: consumo (unidade), consumo por unidade, consumo do mês, leitura anterior, leitura atual, água, gás, Copasa, Gasmig, relógio, hidrômetro, relatórios, AP-046
rascunho: nao
---

Consumo de cada unidade **mês a mês**, por relógio: a leitura anterior, a leitura atual, o consumo e o valor cobrado.

## Onde fica

No menu lateral, abra [[Relatórios > Financeiros > Consumo (Unidade)]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela consumo-unidade
rota: /relatorios/consumo-unidade
condominio: residencial-jardim-das-acacias
legenda: Tela Consumo (Unidade)
1: menu | Consumo (Unidade) no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Imprimir") | Botão {{Imprimir}}
3: main :is(form[method=get], .erp-filters) | Filtros: Competência inicial e Competência final
```

## Escolher o período e os filtros

Use os filtros no alto da lista: **Competência inicial** e **Competência final**.
Depois clique em {{Gerar}}. O relatório mostra só o que os filtros pedem, e a impressão sai igual à tela.

## O que o relatório mostra

Uma linha por relógio de cada unidade em cada competência. Colunas: **Condomínio**, **Bloco**, **Unidade**, **Tipo** (água, gás ou energia), **Relógio**, **Competência**, **Leitura anterior**, **Leitura atual**, **Consumo**, **Valor** e **Cobrada** (se a leitura já entrou na fatura da unidade).

- **O ano inteiro de cada unidade:** escolha de janeiro a dezembro. As linhas de cada unidade saem em sequência, mês a mês, como a conta de água da Copasa.
- **O consumo geral de um mês:** escolha a mesma competência no início e no fim (por exemplo, 12/2026). Sai uma linha por unidade, com a leitura anterior, a atual e o consumo do mês.

## Imprimir ou exportar

- {{Imprimir}} abre a versão para impressão, com o cabeçalho do condomínio. Para guardar em PDF, escolha **Salvar como PDF** na janela de impressão.
- {{Download}} baixa os dados filtrados em PDF no papel timbrado da Connect, em Excel ou em CSV.

> Na tela: *Nada neste filtro Não há registros para os filtros escolhidos.*

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Relatórios**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Relatório de consumo geral](artigo:consumo-geral), [Relatório de acordos](artigo:relatorio-de-acordos) e [Taxas de acordos](artigo:taxas-de-acordos).

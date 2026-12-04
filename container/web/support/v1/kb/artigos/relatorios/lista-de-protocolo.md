---
codigo: CN-021
titulo: Lista de protocolo
resumo: Lista das pessoas de cada unidade com espaço para assinatura e data, para imprimir e colher o recebido de uma entrega ou convocação.
categoria: relatorios
rota: /relatorios/lista-de-protocolo
menu: Relatórios > Gerais > Lista de protocolo
icone: document-text-outline
situacao: funciona
relacionados: listagem-de-pessoas, listagem-de-presencas, relatorio-de-unidades
palavras: protocolo, lista de assinatura, listagem de inquilinos e proprietários, recebido, entrega, convocação, assinatura, CN-021
manual: sim
rascunho: nao
---

A **lista de protocolo** sai com uma linha por pessoa de cada unidade e os espaços em branco para a **assinatura** e a **data**. Imprima e leve ao condomínio para colher o recebido, por exemplo na entrega do convite da assembleia, do novo regulamento ou das chaves da área de lazer.

## Onde fica

No menu lateral, abra [[Relatórios > Gerais > Lista de protocolo]]. Escolha antes o **condomínio** na barra superior: a lista é sempre de um condomínio só.

```tela lista-de-protocolo
rota: /relatorios/lista-de-protocolo
condominio: residencial-jardim-das-acacias
legenda: Lista de protocolo do Residencial Jardim das Acácias, em Belo Horizonte
1: menu | Lista de protocolo no menu lateral
2: main form[method=get] | Quem assina e o assunto
3: main .erp-page-head__actions :is(a,button):has-text("Imprimir") | Botão {{Imprimir}}
4: main table thead | Colunas da lista
```

## Montar a lista

1. Em **Quem assina**, escolha **Proprietários e inquilinos** (o padrão), só proprietários, só inquilinos, os moradores, os responsáveis financeiros ou todas as pessoas.
2. Em **Assunto**, escreva o motivo, por exemplo *Entrega do convite da assembleia de dezembro*. O assunto sai no título da lista e do arquivo.
3. Clique em {{Gerar}}.

Colunas: **Bloco**, **Unidade**, **Vínculo**, **Nome**, **Documento**, **Assinatura** e **Data**. O documento sai com só os 2 últimos números, para não expor o CPF de ninguém na folha que circula pelo prédio.

## Imprimir ou exportar

- {{Imprimir}} abre a folha A4 pronta para assinar. Para guardar em PDF, escolha **Salvar como PDF** na janela de impressão.
- {{Download}} baixa a lista em PDF no papel timbrado da Connect, em Excel ou em CSV.

## Quem pode usar

Quem vê o cadastro de moradores. Cada pessoa só vê os condomínios vinculados à própria conta, e o download fica registrado na auditoria.

>> Veja também: [Listagem de pessoas](artigo:listagem-de-pessoas) e [Listagem de presenças](artigo:listagem-de-presencas).

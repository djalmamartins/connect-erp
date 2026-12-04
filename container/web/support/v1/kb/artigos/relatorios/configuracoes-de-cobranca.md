---
codigo: CN-020
titulo: Configurações de cobrança
resumo: A regra de cobrança de todos os condomínios lado a lado: dia de vencimento, multa, juros ao mês, correção e quando o acordo quebra.
categoria: relatorios
rota: /relatorios/configuracoes-de-cobranca
menu: Relatórios > Gerais > Configurações de cobrança
icone: document-text-outline
situacao: funciona
relacionados: relatorio-de-condominios, financeiro, relatorio-memoria-de-calculo
palavras: configurações dos condomínios, configurações de cobrança, vencimento, dia de vencimento, multa, juros, correção, IPCA, quebra de acordo, CN-020
manual: sim
rascunho: nao
---

Este relatório junta numa folha só **a regra de cobrança de cada condomínio**: o dia de vencimento das faturas, a multa, os juros ao mês, o índice de correção e quando um acordo é considerado quebrado. Serve para conferir se todos os condomínios estão com a regra certa antes de gerar as faturas do mês.

## Onde fica

No menu lateral, abra [[Relatórios > Gerais > Configurações de cobrança]]. O relatório mostra **todos os condomínios do seu escopo**, mesmo com um condomínio escolhido na barra superior.

```tela configuracoes-de-cobranca
rota: /relatorios/configuracoes-de-cobranca
condominio: residencial-jardim-das-acacias
legenda: Configurações de cobrança dos condomínios de Belo Horizonte
1: menu | Configurações de cobrança no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Imprimir") | Botão {{Imprimir}}
3: main table thead | Colunas do relatório
```

## O que o relatório mostra

Colunas: **Condomínio**, **Bairro**, **Cidade**, **Situação**, **Vencimento (dia)**, **Multa**, **Juros ao mês**, **Correção**, **Quebra do acordo (dias)**, **Quebra (parcelas)** e **Regra**.

- **Vencimento (dia):** o dia de vencimento padrão das faturas do condomínio, de [[Configurações > Financeiro]].
- **Multa**, **Juros ao mês** e **Correção:** a regra usada no boleto atrasado e na memória de cálculo. O padrão da Connect é multa de 2%, juros de 1% ao mês (pro rata) e correção pelo IPCA.
- **Quebra do acordo:** com quantos dias de atraso, ou quantas parcelas em aberto, o acordo é considerado quebrado.
- **Regra:** **Própria** quando o condomínio tem regra só dele; **Padrão** quando usa a regra padrão da Connect.

## Imprimir ou exportar

- {{Imprimir}} abre a versão para impressão. Para guardar em PDF, escolha **Salvar como PDF** na janela de impressão.
- {{Download}} baixa o relatório em PDF no papel timbrado da Connect, em Excel ou em CSV.

## Quem pode usar

Quem vê os condomínios e as configurações do ERP. Cada pessoa só vê os condomínios vinculados à própria conta. Para mudar a regra de um condomínio, abra [[Configurações > Financeiro]] com ele na barra superior.

>> Veja também: [Relatório de condomínios](artigo:relatorio-de-condominios) e [Relatório memória de cálculo](artigo:relatorio-memoria-de-calculo).

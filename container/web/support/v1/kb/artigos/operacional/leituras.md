---
codigo: AP-042
titulo: Lançar as leituras do mês
resumo: Lance as leituras do mês de todos os relógios de uma vez, confira o consumo e o valor de cada unidade e gere as contas a receber do consumo.
categoria: operacional
rota: /operacional/leituras
menu: Leituras > Leituras
icone: list-outline
situacao: funciona
relacionados: importacao-de-leituras, relogios, tarifas, configuracoes, app-leituras
palavras: leituras, operacional, AP-042
rascunho: nao
---

Lance as leituras do mês de todos os relógios de uma vez, confira o consumo e o valor de cada unidade e gere as contas a receber do consumo.

## Onde fica

No menu lateral, abra [[Leituras > Leituras]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela leituras
rota: /operacional/leituras
condominio: residencial-jardim-das-acacias
legenda: Tela Leituras
1: menu | Leituras no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Tarifas") | Botão {{Tarifas}}
3: main .erp-page-head__actions :is(a,button):has-text("Relógios") | Botão {{Relógios}}
4: main :is(form[method=get], .erp-filters) | Filtros: Competência e Tipo
```

## Faturar: um boleto só por unidade

Depois de lançar as leituras do mês, clique em **Faturar**. Cada leitura vira a conta a receber da **própria unidade**.

- Em **Boleto**, deixe a fatura do mês (por exemplo, **No boleto da fatura Taxa condominial**). A água ou o gás vai junto no boleto da taxa, com o mesmo vencimento: cada unidade recebe **um boleto só**, com valor diferente conforme o consumo. **Boleto separado** gera a conta sem juntar.
- Se ainda não houver fatura do mês, pode faturar assim mesmo: a água e o gás entram no boleto da fatura quando ela for emitida. Só não mudam um boleto que já foi gerado.
- **Tarifa fixa mais o consumo**: o valor de cada leitura é a tarifa fixa mais as faixas do consumo, como na conta da Copasa ([Tarifas](artigo:tarifas)). A unidade com relógio que ficou **sem leitura no mês** aparece como **Sem leitura · tarifa fixa** e o Faturar cobra só a tarifa fixa dela. O consumo não lido entra na leitura do mês seguinte, e a leitura daquele mês não muda mais depois de cobrada.
- **Não cobra duas vezes**: se uma unidade tem duas leituras do mesmo tipo no mês em relógios ativos, o Faturar para e mostra qual é. Exclua o relógio cadastrado errado em [Relógios](artigo:relogios) (a leitura dele sai junto da cobrança) e fature de novo.
- **Dividir a conta do prédio pelo consumo** (opcional): digite o total da conta da Gasmig, do GLP ou da Copasa e cada unidade paga a parte do consumo dela, fechando no centavo. Exemplo: conta de R$ 1.000,00, a 101 gastou 3 m³ e a 102 gastou 1 m³: a 101 paga R$ 750,00 e a 102 paga R$ 250,00. No GLP é a forma mais segura, porque a distribuidora cobra em kg e a conversão para m³ muda com a pressão e a temperatura. Vazio: vale o valor da tarifa (o valor do m³ cadastrado em [Tarifas](artigo:tarifas)).

## Outros botões da tela

- {{Relógios}}: abre o cadastro dos medidores.
- {{Tarifas}}: abre as faixas de tarifa usadas no cálculo do valor.

## Pesquisar e filtrar

Use os filtros no alto da lista: **Competência** e **Tipo**.
Depois clique em {{Mostrar}}. Para voltar à lista completa, limpe os filtros.

## O que a tela mostra

- **Relógios lidos**
- **Consumo**
- **Valor**
- **Cobradas**
- **Leituras de água · 11/2026**

Na frente de cada unidade aparece o ícone do tipo escolhido: **gota azul** para água, **chama vermelha** para gás e **raio** para energia. Assim fica fácil ver de relance qual leitura você está lançando.

> Leitura menor que a anterior é sinal de erro de digitação ou troca de relógio: confira antes de cobrar.

> Leituras feitas pelo app Leituras no celular chegam aqui com o link Foto do app. As que fogem do normal (muito acima ou abaixo da média, consumo zero) aparecem com o aviso na coluna Situação: abra a foto e confira antes de faturar.

> Na tela: *Cadastre os relógios das unidades em Relógios ou escolha outro condomínio na barra superior.*

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Operacional**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Importar leituras de consumo](artigo:importacao-de-leituras), [Cadastrar relógios (medidores)](artigo:relogios), [Tarifas de consumo](artigo:tarifas) e [App Leituras no celular](artigo:app-leituras).

---
codigo: AP-088
titulo: Relatório Listagem de presenças
resumo: As unidades presentes na assembleia, com procuração e direito a voto, a lista para assinar e a lista de presença online pelo Google Meet.
categoria: relatorios
rota: /relatorios/listagem-de-presencas
menu: Relatórios > Gerais > Listagem de presenças
icone: document-text-outline
situacao: funciona
relacionados: assembleia-virtual, parecer
palavras: listagem de presenças, lista de presença, presença, assembleia, procuração, assinatura, Google Meet, online, relatórios, AP-088
rascunho: nao
---

## Para que serve

Lista a presença registrada na assembleia: a unidade, quem esteve presente, se foi por procuração, se a unidade vota e a hora da entrada. Unidade com conta vencida em aberto na hora da presença aparece como **Não vota**.

## Onde fica

No menu lateral, abra [[Relatórios > Gerais > Listagem de presenças]].

```tela listagem-de-presencas
rota: /relatorios/listagem-de-presencas
condominio: residencial-jardim-das-acacias
legenda: Tela Listagem de presenças
1: menu | Listagem de presenças no menu lateral
2: main [data-erp-assemblies] | Assembleia escolhida e as presenças
```

## Como usar

1. Em **Assembleia**, escolha a assembleia (convocada, em andamento ou encerrada) e clique em {{Abrir}}. A mais recente em andamento já vem escolhida.
2. Confira os totais: unidades, procurações e unidades sem direito a voto.
3. Use {{Imprimir}} ou {{Download}} (PDF, Excel ou CSV).
4. No cartão **Lista de presença**, {{Lista para assinar}} gera o PDF para a assembleia presencial. Na virtual ou híbrida, o mesmo cartão recebe o relatório do Google Meet e gera a {{Lista de presença online}}, com o tempo de cada um e se votou: veja o passo a passo em [Assembleia Virtual](artigo:assembleia-virtual).

O valor vencido de cada unidade só aparece para quem tem a permissão **erp.agreements.view**, a mesma que mostra a inadimplência.

## Quem pode usar

Exige **erp.assemblies.view**. A exportação fica na auditoria e tem limite de exportações por hora.

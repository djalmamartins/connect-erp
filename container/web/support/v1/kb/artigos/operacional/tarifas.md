---
codigo: AP-043
titulo: Tarifas de consumo
resumo: Faixas progressivas de tarifa por tipo de medidor e vigência, usadas para calcular o valor das leituras. Sem condomínio vale o padrão da Connect; a tarifa do condomínio substitui o padrão.
categoria: operacional
rota: /operacional/tarifas
menu: Leituras > Tarifas
icone: list-outline
situacao: funciona
relacionados: leituras, relogios, gerenciamento, previsao-de-visita
palavras: tarifas, operacional, AP-043
rascunho: nao
---

Faixas progressivas de tarifa por tipo de medidor e vigência, usadas para calcular o valor das leituras. Sem condomínio vale o padrão da Connect; a tarifa do condomínio substitui o padrão.

## Onde fica

No menu lateral, abra [[Leituras > Tarifas]]. Confira o condomínio na barra superior: a tela mostra só os dados dele.

```tela tarifas
rota: /operacional/tarifas
condominio: residencial-jardim-das-acacias
legenda: Tela Tarifas
1: menu | Tarifas no menu lateral
2: main .erp-page-head__actions :is(a,button):has-text("Nova faixa de tarifa") | Botão {{Nova faixa de tarifa}}
3: main :is(form[method=get], .erp-filters) | Filtros: Pesquisar, Condomínio, Tipo e Situação
```

## Como cadastrar

1. Clique em {{Nova faixa de tarifa}}, no alto da lista.
2. Escolha o **Tipo** e a **Faixa** pronta (por exemplo, **Tarifa fixa**, **0 a 5** ou **5 a 10**) e informe só o **Valor** e a **Vigência a partir de**. O sistema preenche o De, o Até e o nome. Em **Outra faixa**, digite o De e o Até.
3. Clique em {{Salvar}}.
4. O registro aparece na lista. Se faltar algo, o campo fica marcado em vermelho com a explicação.

```tela tarifas-nova-faixa-de-tarifa
rota: /operacional/tarifas/novo
condominio: residencial-jardim-das-acacias
legenda: Formulário: nova faixa de tarifa
recorte: main form:not([method=get])
1: main form:not([method=get]) [name="kind"] | Tipo (obrigatório)
2: main form:not([method=get]) [name="band"] | Faixa pronta
3: main form:not([method=get]) [name="from_amount"] | De (só em Outra faixa)
4: main form:not([method=get]) [name="price_cents"] | Valor por m³ (ou kWh) (obrigatório)
5: main form:not([method=get]) [name="valid_from"] | Vigência a partir de (obrigatório)
6: main form:not([method=get]) button:has-text("Salvar") | Botão {{Salvar}}
```

### O que preencher

- **Condomínio**: Vazio: tarifa padrão da Connect.
- **Tipo** (obrigatório): Opções: Água, Gás e Energia.
- **Faixa (m³ ou kWh)**: Tarifa fixa (cobrança mínima do mês), 0 a 5, 5 a 10, 10 a 15, 15 a 20, 20 a 30 e de 10 em 10 até 90 a 100, Acima de 100 ou Outra faixa.
- **Nome**: Vazio: o nome da faixa.
- **De (m³ ou kWh)**: só em Outra faixa. Pode ser o "Até" da faixa anterior (10) ou o número seguinte (10,001): os dois cobram igual.
- **Até**: só em Outra faixa. Vazio = sem limite.
- **Valor** (obrigatório): por m³ (ou kWh); na tarifa fixa, o valor do mês.
- **Vigência a partir de** (obrigatório).
- **Observações**.
- **Situação** (obrigatório): Opções: Ativo e Inativo.

## Tarifa fixa

A **tarifa fixa** é o valor que a unidade paga todo mês, mesmo sem consumo, como a tarifa fixa da conta da Copasa. As faixas de consumo somam por cima.

Exemplo no Residencial Jardim das Acácias, em Belo Horizonte: tarifa fixa de R$ 35,00, **0 a 5** a R$ 4,00 e **5 a 10** a R$ 6,00. Quem gastou 8 m³ paga 35,00 + 5 × 4,00 + 3 × 6,00 = **R$ 73,00**. Quem não gastou nada paga **R$ 35,00**.

A unidade que ficou **sem leitura no mês** também paga a tarifa fixa: a [Prévia da cobrança do mês](artigo:previa-da-cobranca-do-mes) já mostra os R$ 35,00, a tela [Leituras](artigo:leituras) mostra **Sem leitura · tarifa fixa** e o **Faturar** cobra esse valor. O consumo que não foi lido entra na leitura do mês seguinte. Ao dividir a conta do prédio pelo consumo, a tarifa fixa não entra.

## Gás vendido por kg: conversor para m³

O gás de botijão ou cilindro (GLP) costuma vir cobrado por **kg**, mas a tarifa do sistema é por **m³**. Com o **Tipo** em **Gás**, aparece o botão **Conversor de kg para m³**: informe o **Valor por kg** e o **Peso por m³** (o número de kg em 1 m³, que vem na nota ou no contrato da distribuidora) e clique em **Aplicar**. O sistema multiplica os dois e preenche o **Valor**.

Exemplo: R$ 5,75 por kg × 2,50 kg por m³ = R$ 14,375 por m³, que vai como **R$ 14,38**. Gás encanado da Gasmig já vem em m³ e não precisa do conversor.

## Como as faixas se encadeiam

O consumo é cobrado por partes: cada faixa cobra só o que cai entre o **De** e o **Até** dela, pelo preço dela.

| Faixa | De | Até | Preço |
|---|---|---|---|
| Faixa 1 | 0 | 10 | R$ 5,00 |
| Faixa 2 | 10 (ou 10,001) | 20 | R$ 8,00 |
| Faixa 3 | 20 (ou 20,001) | vazio | R$ 12,00 |

Quem gastou 23 m³ paga 10 × 5,00 + 10 × 8,00 + 3 × 12,00 = **R$ 166,00**.

- A faixa seguinte pode começar no mesmo número em que a anterior termina (10) ou logo depois (10,001 ou 10,01), como vem na conta da concessionária. O sistema entende os dois jeitos como continuação e cobra todo o consumo, sem sobra entre as faixas.
- Diferença maior que isso (por exemplo, de 20 para 25) é um buraco: o consumo entre 20 e 25 fica sem preço. Confira as faixas ao cadastrar.
- Deixe o **Até** da última faixa vazio, senão o consumo acima dela fica sem preço.

## Pesquisar e filtrar

Use os filtros no alto da lista: **Pesquisar**, **Condomínio**, **Tipo** e **Situação**.
Depois clique em {{Filtrar}}. Para voltar à lista completa, limpe os filtros.

## O que a tela mostra

- **Tarifas**

> Na tela: *Cadastre o primeiro registro para começar.*

## Quem pode usar

A tela aparece para quem tem acesso ao módulo **Operacional**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]]. Cada pessoa só vê os condomínios vinculados à própria conta, e toda gravação fica registrada no histórico (quem fez, quando e o que mudou).

>> Veja também: [Lançar as leituras do mês](artigo:leituras), [Cadastrar relógios (medidores)](artigo:relogios) e [Portarias](artigo:gerenciamento).

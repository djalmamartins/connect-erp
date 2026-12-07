# ADR 0803 — Tarifa fixa da água também para a unidade sem leitura no mês

- Status: Aceito
- Data: 07/12/2026
- Relacionados: ADR 0045 (leituras), ADR 0786 (Prévia da cobrança), ADR 0787 (tarifa fixa), ADR 0792 (boleto único com a água)

## Contexto

Em 07/12/2026 o Djalma perguntou se a Prévia da cobrança leva a água de cada unidade como "a tarifa fixa mais o valor do
consumo mensal" (leituras do app Leituras). Conferência no código:

- Com leitura no mês, já soma: `MeterReadings::charge()` calcula tarifa fixa + faixas do consumo (ADR 0787), esse é o
  `amount_cents` da leitura, que aparece na coluna Água da prévia e vira a conta da unidade no Faturar.
- Sem leitura no mês, nada aparecia: a unidade com relógio que ficou sem leitura não pagava a tarifa fixa, que o
  ADR 0787 define como cobrada todo mês, mesmo sem consumo.

## Decisão

- `MeterReadings::fixedOnly()` lista os relógios ativos, de unidade ativa, instalados até o fim do mês, sem leitura do
  mesmo tipo na unidade no mês (relógio trocado no mês não paga a fixa duas vezes) e com tarifa fixa vigente. Só lê.
- A Prévia da cobrança mostra cada um como "Leitura ainda não cobrada": "relógio X, sem leitura no mês: só a tarifa fixa".
- O Faturar (sem dividir a conta do prédio) grava, na mesma transação, a leitura do mês igual à anterior, consumo zero,
  valor = tarifa fixa e a observação `MeterReadings::FIXED_ONLY_NOTE`, e cobra pelo mesmo caminho das outras leituras
  (uma conta por leitura, `entry_id` único, boleto da fatura). O consumo não lido entra na leitura do mês seguinte,
  porque a anterior continua a mesma.
- Depois de cobrada, a leitura só com a tarifa fixa não muda; lançar a leitura daquele mês explica que o consumo entra
  no mês seguinte. A tela Leituras mostra "Sem leitura · tarifa fixa R$ …" e conta essas unidades no botão Faturar.
- Ao dividir a conta do prédio pelo consumo (`split_total_cents`), a tarifa fixa não entra, como antes.

## Consequências

- Nenhuma migration de estrutura: usa a coluna `notes` da leitura (ADR 0695).
- O Faturar passa a gerar contas também para unidades sem leitura quando há tarifa fixa. Quem não quer cobrar a fixa
  de uma unidade sem leitura deve lançar a leitura antes ou deixar o relógio inativo.

## Testes

- `MonthlyBillingPreviewIntegrationTest::testWaterIsFixedTariffPlusConsumptionAndUnitWithoutReadingPaysTheFixedTariff`:
  fixa + consumo na unidade lida, só a fixa na unidade sem leitura, relógio trocado paga a fixa uma vez, prévia igual
  antes e depois do Faturar, Faturar de novo não cobra de novo e a leitura cobrada só com a fixa não muda.

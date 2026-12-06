# 0787 — Tarifa fixa e faixa pronta nas Tarifas, água e gás no boleto da fatura e divisão da conta do prédio

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.51 (mesma entrega da ADR 0786)
- Relacionadas: 0045 (leituras e tarifas), 0331 e 0600 (boleto único), 0640 (rateio), 0642 (faixa 10,001), 0786 (prévia do mês)

## Contexto

Pedidos do Djalma em 06/12/2026, depois de não achar a água da leitura para cobrar:

1. "Em tarifa, eu preciso ter uma tarifa fixa, que é a cobrança mínima que a Copasa faz aqui em Minas", e as faixas
   num select pronto (0 a 5, 5 a 10, 10 a 20... até 100 m³) para só marcar a faixa e pôr o valor.
2. "Na hora que a gente manda emitir a fatura, deveria já cair dentro do boleto. Um boleto só, não 2 boletos, indo
   dentro da própria fatura, individual para cada um. O valor da fatura vai ficar diferente por causa da leitura."
3. "Isso serve para o gás também. No gás eu preciso cadastrar o valor do metro cúbico e que seja feita a divisão
   para o consumo. Pesquisa como isso é feito certinho para não ter erro."

CONFIRMADO (código): a leitura já virava a conta a receber da própria unidade (`MeterReadings::bill`), mas sem
`bundle_invoice_type_id`, então não entrava no boleto único da fatura (ADR 0331) e podia sair num segundo boleto.
`erp_tariffs` só tinha faixas digitadas (De/Até), sem parte fixa; `charge()` devolvia zero sem consumo.

INFERIDO (pesquisa, sem tabela oficial lida): a conta da Copasa tem uma tarifa fixa mensal, cobrada mesmo sem
consumo, mais a tarifa variável por faixas progressivas a partir do primeiro m³ (o antigo "consumo mínimo" foi
substituído pela tarifa fixa). As faixas residenciais usuais são 0–5, 5–10, 10–15, 15–20, 20–40 e acima. No gás com
medição individual, as distribuidoras (ex.: planilha de rateio da Cegás) orientam dividir a conta do prédio
proporcionalmente ao consumo medido de cada unidade, para a administração arrecadar exatamente o valor da conta. No GLP
a distribuidora cobra em kg e a conversão para m³ depende de pressão e temperatura; dividir a conta evita esse erro.

## Decisão

1. **Faixa pronta** (`erp_tariffs.band`, migration `20261206_2320`): select com Tarifa fixa, 0–5, 5–10, 10–15,
   15–20, 20–30 e de 10 em 10 até 90–100, Acima de 100 e Outra. A faixa preenche De, Até e o nome antes de validar
   (`MeterReadings::applyBand`, ligado pelo novo `prepare` da definição do cadastro). Outra/vazio: vale o digitado,
   como antes. 15–20 e 10–15 seguem a Copasa; 20–40 da Copasa cabe em "Outra" ou em 20–30 + 30–40 com o mesmo preço.
2. **Tarifa fixa** (`band = 'fixa'`): `charge()` soma o valor fixo sempre, mesmo com consumo zero, e as faixas por
   cima. Fica fora da Cobertura das tarifas (não é faixa de consumo) e é copiada no Reajuste de tarifas.
3. **Um boleto só**: no Faturar das Leituras, a conta de cada leitura recebe `bundle_invoice_type_id` da fatura da
   competência (escolhida na janela; padrão: a fatura não cancelada do mês, a mensal primeiro) e o vencimento dela.
   O boleto da fatura da unidade leva a água/gás junto (ADR 0331). "Boleto separado" continua possível. É preciso
   faturar a leitura antes de gerar os boletos da fatura (boleto já gerado não muda).
4. **Divisão da conta do prédio** (`split_total_cents`, opcional, água, gás ou energia): cada leitura ainda não cobrada
   paga total × consumo ÷ soma dos consumos, com o centavo pelo maior resto (`Invoices::apportion`), e esse valor fica
   gravado na leitura. Consumo zero paga zero. Sem divisão, vale o valor da tarifa (valor do m³).
5. Faturas avisa também leitura com consumo e sem valor (sem tarifa: "divida a conta do prédio ao faturar").
6. **Conversor de kg para m³** no formulário de Tarifas, só no tipo Gás (GLP vendido por kg): valor por kg × peso por m³
   preenche o Valor, arredondado a 2 casas. É só uma calculadora no navegador; nada novo é gravado.

## Consequências

- A tarifa fixa vale por relógio (por unidade). Condomínio com tarifa fixa por economia na conta geral deve conferir.
- A conta de água/gás continua uma conta a receber separada da taxa (conta do plano própria), só que no mesmo boleto:
  a prestação de contas segue separando taxa e consumo.
- Faturar depois de gerar os boletos da fatura: a conta fica sem boleto e precisa de boleto próprio em Boletos.

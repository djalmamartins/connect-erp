# 0786 — Prévia da cobrança do mês por unidade (CN-025)

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.51
- Relacionadas: 0033 (faturas), 0045 (leituras), 0057 e 0073 (cobranças extras), 0184 (extrato da unidade),
  0198 (conferência do faturamento), 0331 e 0600 (boleto único), 0640 (formas de rateio), 0635 (base única de relatório)

## Contexto

O Djalma (06/12/2026) perguntou: "Como que eu faço para ver quanto uma unidade vai pagar de condomínio no mês?".

CONFIRMADO (código, main d857619): não havia tela que juntasse por unidade o que ela paga no mês.
- Faturas (AP-032) mostram o valor de cada unidade, mas uma fatura (um tipo) por vez.
- A água, o gás e a energia vêm das Leituras (`MeterReadings::bill` cria a conta a receber com `document_number` LEI-n
  e grava `erp_meter_readings.entry_id`).
- Cobranças extras, multas e acordos viram contas a receber direto.
- O total só aparecia depois de emitir, em Contas a Receber ou Boletos, buscando pela unidade.
- Relatórios › Rateio (AP-062 a AP-067) é só o rateio informativo das despesas, não o que a unidade paga.
- `UnitStatement` (ADR 0184) e `BillingCheck` (ADR 0198) já existiam, mas só na API e no app do morador.

O Djalma escolheu, no cartão de decisão, "Sim, fazer a prévia do mês".

## Decisão

Nova tela **Financeiro › Contas e pagamentos › Prévia da cobrança do mês** (`/erp/financeiro/previa-da-cobranca`,
CN-025) e a API `GET /api/v1/reports/monthly-billing-preview?condominium_id=&competence=AAAA-MM`, as duas pelo
serviço `MonthlyBillingPreview` (somente leitura, sem tabela nova).

- Uma linha por unidade ativa do condomínio da barra superior (inativa só se tiver cobrança), uma coluna por origem:
  o tipo da fatura (pela ligação `invoice_item_id`), Água, Gás ou Energia (pela leitura) ou, nas demais receitas da
  unidade, o nome da conta do plano. Total, quanto falta emitir e o total emitido no mês anterior.
- Três fontes, sem contar duas vezes: contas a receber válidas da competência (emitidas); itens de faturas **em
  preparação**; leituras com valor e **ainda não cobradas**. Fatura emitida e leitura cobrada já são conta a receber.
- Alertas: unidade ativa sem nada no mês e unidade com mais de 20% de diferença do mês anterior (a mesma conta de
  variação do `BillingCheck`).
- `?unidade=ID` abre o detalhe da unidade com cada item, a situação (emitida, paga, em preparação, leitura não
  cobrada) e o vencimento.
- Permissão `erp.entries.view` (a mesma da conferência do faturamento); escopo do condomínio (fora = 404). Só o rótulo
  da unidade, nenhum dado de morador.
- Imprimir pela base única (`?imprimir=1`).
- Água em Faturas: no mesmo dia o Djalma fez a leitura de água e não a achou para cobrar ("na hora que a gente lançar na
  fatura a leitura de água, ela deveria ir para aquela unidade"). A regra continua: a leitura já é cobrada só da
  própria unidade, pelo Faturar da tela Leituras (ADR 0045), e não vira tipo de fatura. Para não se perder, a tela
  Faturas mostra no topo um aviso por competência e tipo com leitura de valor ainda não faturada (unidades, valor e o
  link para as Leituras daquele mês e tipo), com `erp.meter_readings.view` e um condomínio na barra. Na prévia, a
  leitura não cobrada aparece como "falta emitir", com o link "Faturar em Leituras".

Conferência antes dos boletos (Djalma, 06/12): a prévia aponta sozinha o que olhar (sem cobrança, falta emitir,
variação acima de 20% e possível cobrança em dobro: mesma coluna e mesmo valor, fora água/gás/energia) e leva para
Faturas ou Boletos. A conferência não é obrigatória unidade a unidade, para não travar a rotina com muitos condomínios.

## Consequências

- O operador confere o mês inteiro antes de emitir os boletos, sem abrir fatura por fatura.
- O valor é o que vai para o boleto único da unidade quando todas as contas têm o mesmo vencimento; vencimentos
  diferentes podem sair em boletos separados (regra do ADR 0331, sem mudança).
- Descontos de pontualidade e multa/juros de atraso não entram (só aparecem no pagamento).
- Sem migration de estrutura; só a linha 1.9.51 de Studio › Versões (`20261206_2310`).

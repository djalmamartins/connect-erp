# 0727 — Conta 2.92 "Cotas renegociadas em acordo" no plano padrão

- Status: Aceito
- Data: 29/11/2026
- Origem: lista de melhorias do lançamento (29/11/2026) e pendência da ficha AP-160. O Djalma pediu em 29/11 para
  fazer na versão 1.3 o que der da lista.

## Contexto

O acordo com conta de mês fechado quita a conta antiga por compensação na despesa 2.92, sem reabrir o mês
(ADR 0642). A conta só existia nos dados de exemplo: num banco novo de produção, o primeiro acordo desse tipo era
recusado com o aviso para cadastrar a 2.92. Nos dados de exemplo do ano (`LabSampleYear`), o código 2.92 era
"Limpeza e conservação" do condomínio, e o acordo acharia essa conta como compensação.

## Decisão

1. Migration `20261129_2300_chart_agreement_offset` cria a 2.92 no plano padrão (condomínio vazio), analítica de
   despesa, só se ela ainda não existir e se a mãe 2 for sintética de despesa. Idempotente.
2. A reversão apaga só a conta criada por ela (pela nota) e sem uso, como a do ADR 0152.
3. Nos dados de exemplo do ano, a limpeza passa para a 2.94.

## Testes

`tests/legacy/Integration/ChartAgreementOffsetTest.php`: a conta entra uma vez só, o acordo acha a conta do plano
padrão, e a reversão apaga só a que a migration criou.

## Para o Mac

Rodar `composer db:migrate`. Quem já tinha os dados de exemplo do ano continua com a 2.92 "Limpeza" do condomínio
Residencial Aurora até gerar os dados de novo.

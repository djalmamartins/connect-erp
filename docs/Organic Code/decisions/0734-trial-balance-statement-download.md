# 0734 — Download do Balancete de verificação e do Demonstrativo

- Status: Aceito
- Data: 30/11/2026
- Origem: lista de melhorias do lançamento (29/11/2026) e pendências das fichas AP-079 e AP-051 ("não há
  exportação CSV deste relatório"). O Djalma pediu em 29/11 para fazer na versão 1.3 o que der da lista.

## Decisão

1. `GET /api/v1/reports/trial-balance` e `GET /api/v1/reports/statement` aceitam `format=csv|pdf|xlsx`, pelo
   mesmo `ListDocument` das listas (ADR 0314): mesmas permissões, escopo, limite de 30 downloads por hora
   (ADR 0087, 429 acima disso) e registro `export` na auditoria.
2. `FinancialReports::trialBalanceTable` monta o balancete: código, conta (sintéticas com o nome recuado), natureza,
   tipo, previsto, realizado e em aberto, com os totais e o resultado no fim.
3. `FinancialReports::statementTable` monta o demonstrativo: as contas do plano com o total do período, os totais,
   a conciliação e cada conta bancária com saldo anterior, entradas, saídas e saldo final.
4. As duas telas ganham o botão Download ao lado do Imprimir, com o período e o condomínio da tela; os artigos da
   Central de Ajuda explicam o botão.

## Testes

`tests/legacy/Unit/FinancialReportsTableTest.php`: colunas, recuo das sintéticas, texto protegido contra fórmula,
totais, conciliação e contas bancárias, e o download ligado na API e nas duas telas.

# AP-081 — Balanço Patrimonial

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 12
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0148, 0165, 0167, 0169, 0170, 0176 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Mostrar o Balanço Patrimonial de um condomínio numa data: ativo, passivo e patrimônio líquido, calculados na
leitura a partir dos saldos bancários, das contas a receber e a pagar, do saldo inicial e da DRE, com a diferença
exposta em vez de forçada.

## Campos, controles, filtros, colunas e links
- Pede o condomínio da barra superior (o balanço é de um condomínio só).
- Filtro "Data do balanço", padrão hoje; data inválida ou futura volta para hoje.
- Selo "Fechado" ou "Diferença de R$ …", os avisos do serviço e o aviso de corte por limite.
- Totais de ativo, passivo, patrimônio líquido, passivo + PL e diferença.
- Uma tabela por grupo com a árvore do plano (sintéticas em negrito), as contas bancárias logo abaixo do Disponível (com a marca de aplicação ou poupança) e a coluna "Vencido" em contas a receber e a pagar.
- As limitações do cálculo, com link para o saldo inicial (AP-161).
- "Exportar CSV" e "Imprimir" (folha A4).
- API REST: `GET /api/v1/reports/balance-sheet?condominium_id=&date=` e `format=csv`.

## Modelo de dados e dependências
- Calculado na leitura, sem lançamento físico (`BalanceSheet::compose`, regra pura):
  - 7.1 Disponível = saldos bancários na data, uma linha por conta, com corrente, poupança e aplicação separadas (ADR 0170);
  - 7.2 Contas a receber e 8.1 Contas a pagar = receitas e despesas com competência até o mês da data e não pagas até a data, com o vencido à parte;
  - 9.2 Resultado do exercício = DRE por competência de 1º de janeiro até a data;
  - 9.1 Resultados acumulados = saldo inicial da 9.1 mais o resultado dos anos anteriores; a virada do ano é virtual;
  - fundos (8.2, 8.3) e demais contas patrimoniais = saldo inicial (AP-161) mais os lançamentos patrimoniais até a data (ADR 0169).
- Diferença = ativo − (passivo + PL), com `balanced` e o aviso `unbalanced`; a causa mais comum é faltar o saldo inicial da 9.1.
- Depende do Plano de contas (AP-160), do Saldo inicial (AP-161), dos lançamentos e das contas bancárias.

## Permissões e segurança
- `erp.entries.view` e `erp.chart.view`, as mesmas do Razão e da DRE; o menu usa `erp.entries.view` e esconde a tela de quem não tem a permissão (ADR 0685).
- Sem condomínio ou com data inválida, a API responde 422; condomínio fora do escopo, 404.
- Até 2000 contas, com `truncated`.
- CSV com fórmula neutralizada, limite de 30 por hora e auditoria `export`.

## UI e estados
- Sem condomínio, a tela pede para escolher um.
- Sem lançamentos, os totais aparecem zerados com o selo de fechado ou a diferença.

## Critérios de aceite
- [x] Cálculo, diferença, virada do ano e limitações cobertos por `BalanceSheetTest`
- [x] Lançamentos patrimoniais e aplicações no balanço cobertos por `PatrimonialEntriesTest` e `InvestmentsTest`
- [x] Tela e coerência com Razão e DRE cobertas por `BalanceSheetScreensIntegrationTest` e `AccountingCoherenceTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Contas a receber e a pagar seguem a competência: pagamento adiantado entra no Disponível e não no resultado.
- Lançamento pago sem conta bancária entra no resultado e não no Disponível.
- Na implantação de cada condomínio, registrar o saldo inicial da 9.1 para o balanço fechar (AP-161).
- Conferir com o contador da Connect antes de usar o balanço na prestação de contas.
